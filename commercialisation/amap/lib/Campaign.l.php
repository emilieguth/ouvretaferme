<?php
namespace amap;

/**
 * Les campagnes d'e-mails qu'une AMAP, ou le producteur d'un de ses contrats, écrit à une famille de
 * destinataires (G9-41, planche glacon-9 thème 11). Les campagnes de la vente y lisent les destinataires et la
 * légitimité d'une source de l'AMAP (`selling\Campaign::isAmapSource()`).
 *
 * Toutes les lectures se font dans la base commune, où vivent l'AMAP, ses fiches et ses contacts.
 */
class CampaignLib {

	/**
	 * La source vaut pour cette structure : une AMAP pour ses adhérents, un contrat que l'AMAP accueille
	 * ou que le producteur tient, une distribution ou un point de retrait actif de l'AMAP. Les adhérents
	 * dont l'adhésion n'est pas renouvelée supposent un collectif qui demande l'adhésion. Une sélection
	 * d'adhérents ne vaut que dans une AMAP.
	 */
	public static function acceptSource(\selling\Campaign $eCampaign): bool {

		$eCampaign->expects(['structure', 'source', 'sourceContract', 'sourceDistribution', 'sourcePoint']);

		$eStructure = $eCampaign['structure'];

		return match($eCampaign['source']) {
			\selling\Campaign::AMAP_MEMBER, \selling\Campaign::AMAP_SELECTION => $eStructure->isAmap(),
			\selling\Campaign::AMAP_LAPSED => (
				$eStructure->isAmap() and
				ConfigurationLib::readByStructure($eStructure)->hasFeature('membership')
			),
			\selling\Campaign::AMAP_CONTRACT => self::getContract($eCampaign)->notEmpty(),
			\selling\Campaign::AMAP_DISTRIBUTION => self::getDistribution($eCampaign)->notEmpty(),
			\selling\Campaign::AMAP_POINT => self::getPoint($eCampaign)->notEmpty()
		};

	}

	/**
	 * Les adresses de la famille, en minuscules comme les contacts les portent. Une fiche sans adresse
	 * n'en donne pas. La famille d'une sélection est celle des adhérents (`getMembers()`) : elle borne
	 * les destinataires que la sélection choisit (`selling\CampaignLib::getContacts()`).
	 */
	public static function getEmails(\selling\Campaign $eCampaign): array {

		$eCampaign->expects(['structure', 'source', 'sourceContract', 'sourceDistribution', 'sourcePoint']);

		$customers = match($eCampaign['source']) {
			\selling\Campaign::AMAP_MEMBER, \selling\Campaign::AMAP_SELECTION => self::getMembers($eCampaign['structure']),
			\selling\Campaign::AMAP_LAPSED => self::getLapsed($eCampaign['structure']),
			\selling\Campaign::AMAP_CONTRACT => self::getSubscribers($eCampaign['structure'], self::getContract($eCampaign)),
			\selling\Campaign::AMAP_DISTRIBUTION => self::getVolunteers(self::getDistribution($eCampaign)),
			\selling\Campaign::AMAP_POINT => self::getPointSubscribers($eCampaign['structure'], self::getPoint($eCampaign))
		};

		if($customers === []) {
			return [];
		}

		$emails = \selling\Customer::model()
			->whereId('IN', $customers)
			->whereEmail('!=', NULL)
			->getColumn('email');

		return array_values(array_unique(array_map(mb_strtolower(...), $emails)));

	}

	/**
	 * Les adresses des fiches cochées dans la liste des adhérents, en minuscules et sans doublon. Une
	 * fiche d'une autre structure ou sans adresse n'en donne pas ; un adhérent sorti de l'AMAP est
	 * écarté par la famille, que la sélection croise (`selling\CampaignLib::getContacts()`).
	 */
	public static function getSelectedEmails(\structure\Structure $eStructure, array $customers): array {

		if($customers === []) {
			return [];
		}

		$emails = \selling\Customer::model()
			->whereId('IN', $customers)
			->whereStructure($eStructure)
			->whereEmail('!=', NULL)
			->getColumn('email');

		return array_values(array_unique(array_map(mb_strtolower(...), $emails)));

	}

	/**
	 * Les familles que le panneau « Programmer une campagne » propose à une AMAP, une campagne non
	 * enregistrée par bouton : tous les adhérents, chaque contrat ouvert qui n'est pas terminé, chaque
	 * point de retrait actif quand l'AMAP en a plus d'un (seul, il servirait tous les adhérents), les
	 * permanenciers des deux prochaines distributions puis de celles qui suivent et ont un inscrit
	 * (`isOtherDate`) quand l'AMAP tient des permanences, et les adhérents dont l'adhésion n'est pas
	 * renouvelée quand elle demande l'adhésion. Aucune pour une autre structure.
	 */
	public static function getSources(\structure\Structure $eStructure): \Collection {

		$cCampaign = new \Collection();

		if($eStructure->isAmap() === FALSE) {
			return $cCampaign;
		}

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$cCampaign[] = self::getSource($eStructure, \selling\Campaign::AMAP_MEMBER);

		$cContract = Contract::model()
			->select(['id', 'name'])
			->whereProducer('IN', new ProducerModel()->select('id')->whereAmap($eStructure)->getSql())
			->whereStatus(Contract::OPEN)
			->or(
				fn() => $this->whereEndAt(NULL),
				fn() => $this->whereEndAt('>=', \Clock::date())
			)
			->sort(['startAt' => SORT_ASC, 'name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		foreach($cContract as $eContract) {
			$cCampaign[] = self::getSource($eStructure, \selling\Campaign::AMAP_CONTRACT, eContract: $eContract);
		}

		$cPoint = ProducerLib::getPointsByAmap($eStructure);

		if($cPoint->count() > 1) {

			foreach($cPoint as $ePoint) {
				$cCampaign[] = self::getSource($eStructure, \selling\Campaign::AMAP_POINT, ePoint: $ePoint);
			}

		}

		if($eConfiguration->hasFeature('duties')) {

			$cDistributionNear = self::getUpcomingDistributions($eStructure)->getCollection(0, 2);

			// Au-delà des deux prochaines, « Autre date » ne propose que les distributions qui ont déjà
			// un permanencier : chaque date proposée coûte le compte de ses destinataires, et une date
			// sans inscrit n'a personne à qui écrire.
			$cDistributionOther = self::getUpcomingDistributions($eStructure)
				->where('m1.id', 'NOT IN', $cDistributionNear, if: $cDistributionNear->notEmpty())
				->where(new VolunteerModel()
					->join(Duty::model(), 's1.duty = s2.id')
					->where('s2.distribution', new \Sql('m1.id'))
					->existsSql())
				->getCollection();

			foreach($cDistributionNear as $eDistribution) {
				$cCampaign[] = self::getSource($eStructure, \selling\Campaign::AMAP_DISTRIBUTION, eDistribution: $eDistribution);
			}

			foreach($cDistributionOther as $eDistribution) {

				$eCampaign = self::getSource($eStructure, \selling\Campaign::AMAP_DISTRIBUTION, eDistribution: $eDistribution);
				$eCampaign['isOtherDate'] = TRUE;

				$cCampaign[] = $eCampaign;

			}

		}

		if($eConfiguration->hasFeature('membership')) {
			$cCampaign[] = self::getSource($eStructure, \selling\Campaign::AMAP_LAPSED);
		}

		return $cCampaign;

	}

	/** Les distributions actives de l'AMAP qui n'ont pas encore eu lieu, de la plus proche à la plus lointaine. */
	private static function getUpcomingDistributions(\structure\Structure $eStructure): DistributionModel {

		return Distribution::model()
			->select(['id', 'shopDate' => ['deliveryDate']])
			->join(\shop\Date::model(), 'm1.shopDate = m2.id AND m2.deliveryDate >= '.Distribution::model()->format(\Clock::date()))
			->whereAmap($eStructure)
			->where('m1.status', Distribution::ACTIVE)
			->sort(new \Sql('m2.deliveryDate ASC, m1.id ASC'));

	}

	/**
	 * La campagne aux permanenciers d'une distribution, que propose son disque, et le nombre de ses
	 * destinataires, compté comme le panneau le compte (`selling\CampaignLib::getAmapSources()`).
	 */
	public static function getByDistribution(\structure\Structure $eStructure, Distribution $eDistribution): \selling\Campaign {
		return self::getWithRecipients(self::getSource($eStructure, \selling\Campaign::AMAP_DISTRIBUTION, eDistribution: $eDistribution));
	}

	/**
	 * La campagne aux souscripteurs d'un contrat, que propose sa fiche, et le nombre de ses
	 * destinataires. Vide quand la structure ne peut pas y écrire (`acceptSource()`). Un contrat
	 * archivé la garde : ses souscriptions courent jusqu'à leur fin.
	 */
	public static function getByContract(\structure\Structure $eStructure, Contract $eContract): \selling\Campaign {
		return self::getWithRecipients(self::getSource($eStructure, \selling\Campaign::AMAP_CONTRACT, eContract: $eContract));
	}

	private static function getWithRecipients(\selling\Campaign $eCampaign): \selling\Campaign {

		if(self::acceptSource($eCampaign) === FALSE) {
			return new \selling\Campaign();
		}

		$eCampaign['recipients'] = \selling\CampaignLib::getContacts($eCampaign)->count();

		return $eCampaign;

	}

	private static function getSource(\structure\Structure $eStructure, string $source, Contract $eContract = new Contract(), Distribution $eDistribution = new Distribution(), \shop\Point $ePoint = new \shop\Point()): \selling\Campaign {

		return new \selling\Campaign([
			'isOtherDate' => FALSE,
			'structure' => $eStructure,
			'source' => $source,
			'sourceGroup' => new \selling\CustomerGroup(),
			'sourceShop' => new \shop\Shop(),
			'sourcePeriod' => NULL,
			'sourceContract' => $eContract->empty() ? NULL : $eContract['id'],
			'sourceDistribution' => $eDistribution->empty() ? NULL : $eDistribution['id'],
			'sourcePoint' => $ePoint->empty() ? NULL : $ePoint['id'],
			'eContract' => $eContract,
			'eDistribution' => $eDistribution,
			'ePoint' => $ePoint
		]);

	}

	/**
	 * Pose sur chaque campagne d'une source AMAP le contrat, la distribution ou le point de retrait
	 * qu'elle vise, pour la nommer. Un contrat ou une distribution supprimé depuis laisse un élément
	 * vide ; un point supprimé garde son nom, sa ligne restant en base (`Point::DELETED`).
	 */
	public static function fillSources(\Collection $cCampaign): void {

		$contracts = [];
		$distributions = [];
		$points = [];

		foreach($cCampaign as $eCampaign) {

			if($eCampaign['sourceContract'] !== NULL) {
				$contracts[] = $eCampaign['sourceContract'];
			}

			if($eCampaign['sourceDistribution'] !== NULL) {
				$distributions[] = $eCampaign['sourceDistribution'];
			}

			if($eCampaign['sourcePoint'] !== NULL) {
				$points[] = $eCampaign['sourcePoint'];
			}

		}

		$cContract = ($contracts === []) ? new \Collection() : Contract::model()
			->select(['id', 'name'])
			->whereId('IN', $contracts)
			->getCollection(NULL, NULL, 'id');

		$cDistribution = ($distributions === []) ? new \Collection() : Distribution::model()
			->select(['id', 'shopDate' => ['deliveryDate']])
			->whereId('IN', $distributions)
			->getCollection(NULL, NULL, 'id');

		$cPoint = ($points === []) ? new \Collection() : \shop\Point::model()
			->select(['id', 'name'])
			->whereId('IN', $points)
			->getCollection(NULL, NULL, 'id');

		foreach($cCampaign as $eCampaign) {

			if(\selling\Campaign::isAmapSource($eCampaign['source']) === FALSE) {
				continue;
			}

			$eCampaign['eContract'] = ($eCampaign['sourceContract'] !== NULL and $cContract->offsetExists($eCampaign['sourceContract'])) ? $cContract[$eCampaign['sourceContract']] : new Contract();
			$eCampaign['eDistribution'] = ($eCampaign['sourceDistribution'] !== NULL and $cDistribution->offsetExists($eCampaign['sourceDistribution'])) ? $cDistribution[$eCampaign['sourceDistribution']] : new Distribution();
			$eCampaign['ePoint'] = ($eCampaign['sourcePoint'] !== NULL and $cPoint->offsetExists($eCampaign['sourcePoint'])) ? $cPoint[$eCampaign['sourcePoint']] : new \shop\Point();

		}

	}

	/**
	 * Le contrat de la campagne, vide s'il n'existe pas, s'il est en brouillon, que personne n'a encore
	 * signé, ou si la structure n'est ni l'AMAP qui l'accueille ni le producteur qui le tient. Le producteur n'y écrit que tant que sa relation avec l'AMAP est
	 * active : hors limite est un droit du collectif en cours, pas un reste d'historique (H5).
	 */
	private static function getContract(\selling\Campaign $eCampaign): Contract {

		if($eCampaign['sourceContract'] === NULL) {
			return new Contract();
		}

		$eContract = Contract::model()
			->select([
				'id',
				'producer' => ['amap', 'producer', 'status']
			])
			->whereId($eCampaign['sourceContract'])
			->whereStatus('!=', Contract::DRAFT)
			->get();

		if(
			$eContract->empty() or (
				$eContract['producer']['amap']->is($eCampaign['structure']) === FALSE and (
					$eContract['producer']['producer']->is($eCampaign['structure']) === FALSE or
					$eContract['producer']['status'] !== Producer::ACTIVE
				)
			)
		) {
			return new Contract();
		}

		return $eContract;

	}

	/** La distribution de la campagne, vide si elle n'existe pas ou n'est pas celle de cette AMAP. */
	private static function getDistribution(\selling\Campaign $eCampaign): Distribution {

		if($eCampaign['sourceDistribution'] === NULL) {
			return new Distribution();
		}

		return Distribution::model()
			->select(['id'])
			->whereId($eCampaign['sourceDistribution'])
			->whereAmap($eCampaign['structure'])
			->get();

	}

	/**
	 * Le point de retrait de la campagne, vide s'il n'existe pas, s'il est supprimé ou s'il n'est pas
	 * un point de cette AMAP : un producteur n'écrit pas aux paniers d'un point du collectif.
	 */
	private static function getPoint(\selling\Campaign $eCampaign): \shop\Point {

		if($eCampaign['sourcePoint'] === NULL or $eCampaign['structure']->isAmap() === FALSE) {
			return new \shop\Point();
		}

		return \shop\Point::model()
			->select(['id'])
			->whereId($eCampaign['sourcePoint'])
			->whereStructure($eCampaign['structure'])
			->whereStatus(\shop\Point::ACTIVE)
			->get();

	}

	/**
	 * Les adhérents actifs, la population de l'onglet par défaut de la liste (`CsvLib::getExportCustomers()`),
	 * sans ceux dont l'adhésion a expiré quand l'AMAP demande l'adhésion : ceux-là sont la famille
	 * `AMAP_LAPSED`, qui reste sous les limites d'envoi (décidé le 2026-11-25). Une fiche sans
	 * adhésion reste ici, aucune autre famille ne la reprenant.
	 */
	private static function getMembers(\structure\Structure $eStructure): array {

		$customers = \selling\Customer::model()
			->whereStructure($eStructure)
			->whereStatus(\selling\Customer::ACTIVE)
			->getColumn('id');

		return array_values(array_diff($customers, self::getLapsed($eStructure)));

	}

	/**
	 * Pose `lapsed` sur chaque adhérent de la liste : son adhésion a expiré et la famille `AMAP_LAPSED`
	 * le reprend, donc « Écrire un e-mail » ne le compte pas, la sélection ne lui écrivant pas (`getMembers()`).
	 */
	public static function fillLapsed(\structure\Structure $eStructure, \Collection $cCustomer): void {

		$lapsed = ($cCustomer->empty()) ? [] : array_flip(self::getLapsed($eStructure));

		foreach($cCustomer as $eCustomer) {
			$eCustomer['lapsed'] = isset($lapsed[$eCustomer['id']]);
		}

	}

	/**
	 * Les adhérents actifs dont la dernière adhésion a expiré, sans adhésion qui attende son règlement
	 * ou coure encore. Aucun quand l'AMAP ne demande pas l'adhésion : une adhésion expirée d'avant n'y
	 * retire personne des adhérents (`acceptSource()`).
	 *
	 * ⚠️ La sous-requête part de `new MembershipModel()` : elle cite le module de la requête qui la
	 * contient, et le singleton `Membership::model()` se viderait de ses propres conditions.
	 */
	private static function getLapsed(\structure\Structure $eStructure): array {

		if(self::acceptSource(self::getSource($eStructure, \selling\Campaign::AMAP_LAPSED)) === FALSE) {
			return [];
		}

		$mMembershipRunning = new MembershipModel()
			->where('s1.customer', new \Sql('m1.customer'))
			->where('s1.status', Membership::VALID);

		$customers = Membership::model()
			->whereAmap($eStructure)
			->whereStatus(Membership::EXPIRED)
			->where('NOT '.$mMembershipRunning->existsSql())
			->getColumn('customer')
			->getIds();

		if($customers === []) {
			return [];
		}

		return \selling\Customer::model()
			->whereId('IN', $customers)
			->whereStatus(\selling\Customer::ACTIVE)
			->getColumn('id');

	}

	/**
	 * Le titulaire et le second adhérent de chaque souscription signée qui court encore, qu'ils soient
	 * encore adhérents ou non : leur contrat les engage jusqu'à sa fin. Le producteur qui écrit depuis sa
	 * structure écrit à ses propres fiches (`customerProducer`) : un second adhérent n'en a pas chez lui.
	 */
	private static function getSubscribers(\structure\Structure $eStructure, Contract $eContract): array {

		$cSubscription = Subscription::model()
			->select(['customer', 'customerProducer', 'customerSecond'])
			->whereContract($eContract)
			->whereStatus(Subscription::SIGNED)
			->whereEndAt('>=', \Clock::date())
			->getCollection();

		$customers = [];

		foreach($cSubscription as $eSubscription) {

			if($eContract['producer']['producer']->is($eStructure)) {
				$customers[] = $eSubscription['customerProducer']['id'];
			} else {

				$customers[] = $eSubscription['customer']['id'];

				if($eSubscription['customerSecond']->notEmpty()) {
					$customers[] = $eSubscription['customerSecond']['id'];
				}

			}

		}

		return array_values(array_unique($customers));

	}

	/**
	 * Le titulaire et le second adhérent de chaque souscription signée qui court encore et porte ce
	 * point, tous contrats de l'AMAP confondus, comme `getSubscribers()` pour un contrat ; les
	 * permanenciers n'en sont pas (arbitrage du 15/10). La requête passe par les contrats de
	 * l'AMAP pour que l'index `(contract, status)` la serve.
	 */
	private static function getPointSubscribers(\structure\Structure $eStructureAmap, \shop\Point $ePoint): array {

		$cSubscription = Subscription::model()
			->select(['customer', 'customerSecond'])
			->whereContract('IN', Contract::model()
				->select('id')
				->whereProducer('IN', Producer::model()
					->select('id')
					->whereAmap($eStructureAmap)
					->getSql('t'))
				->getSql())
			->whereShopPoint($ePoint)
			->whereStatus(Subscription::SIGNED)
			->whereEndAt('>=', \Clock::date())
			->getCollection();

		$customers = [];

		foreach($cSubscription as $eSubscription) {

			$customers[] = $eSubscription['customer']['id'];

			if($eSubscription['customerSecond']->notEmpty()) {
				$customers[] = $eSubscription['customerSecond']['id'];
			}

		}

		return array_values(array_unique($customers));

	}

	/** Les adhérents inscrits aux postes de la distribution. */
	private static function getVolunteers(Distribution $eDistribution): array {

		$customers = Volunteer::model()
			->join(Duty::model(), 'm1.duty = m2.id')
			->where('m2.distribution', $eDistribution)
			->getColumn('customer')
			->getIds();

		return array_values(array_unique($customers));

	}

}
?>
