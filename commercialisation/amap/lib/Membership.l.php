<?php
namespace amap;

class MembershipLib extends MembershipCrud {

	/**
	 * Le tarif se choisit dès que l'AMAP en propose un, et l'adhésion en fige le nom comme celle d'une
	 * demande acceptée (`Membership::priceName.offered`). Le montant reste posté, pour qu'un bureau
	 * puisse exonérer ou ajuster.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['customer', 'priceName', 'amount', 'startAt', 'endAt'];
	}

	/**
	 * Le montant se modifie tant que la vente de la cotisation peut le suivre. La liste dépend donc de
	 * l'élément, et ce qui n'y est pas n'est jamais construit : un POST forgé ne peut pas déplacer le
	 * montant d'une cotisation déjà réglée ou déjà facturée.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return function(Membership $e) {

			$e->expects(['sale', 'eConfiguration' => ['cMembershipPrice']]);

			$properties = ['startAt', 'endAt'];

			if(
				$e['eConfiguration']->hasMembershipPrice() and
				$e['sale']->notEmpty() and
				$e->acceptSaleChange()
			) {
				$properties[] = 'amount';
			}

			return $properties;

		};

	}

	/**
	 * L'adhésion que renouvelle la signature d'une invitation à re-souscrire, construite comme
	 * celle qu'accepte le bureau (`MembershipRequestLib::prepareMembership()`) : valide, du formulaire,
	 * à partir du lendemain de la précédente, et sa vente reste à régler. Le tarif et le moyen de la
	 * dernière adhésion sont ceux que la page coche, quand le collectif les propose encore.
	 *
	 * Elle couvre `$date`, la première distribution de la souscription
	 * (`SubscriptionLib::getMembershipDate()`) : quand la période ordinaire s'arrête avant, ce qui
	 * arrive avec une date fixe passée entre l'engagement et la saison, elle court jusqu'à la fin de la
	 * période où tombe cette date.
	 */
	public static function getNewRenewal(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer, string $date): Membership {

		// La vente de la cotisation lit la structure entière (`buildSale()`), comme la demande acceptée
		// la porte.
		$eStructureAmap = \structure\StructureLib::getById($eStructureAmap['id']);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['cMethodAccepted'] = ConfigurationLib::getMembershipMethods($eConfiguration);

		$eMembershipLast = Membership::model()
			->select(['priceName', 'method'])
			->whereAmap($eStructureAmap)
			->whereCustomer($eCustomer)
			->whereStatus('!=', Membership::CANCELED)
			->sort(['endAt' => SORT_DESC, 'id' => SORT_DESC])
			->get();

		$cMembershipPrice = $eConfiguration['cMembershipPrice'];
		$cMethod = $eConfiguration['cMethodAccepted'];

		// `first()` rend NULL sur une liste vide. Un collectif peut exiger l'adhésion sans aucun tarif, la
		// cotisation se réglant alors hors du logiciel, et un moyen ne se demande que pour une cotisation
		// payante : la page ne coche alors rien.
		$eMembershipPriceChecked = $cMembershipPrice->find(fn(MembershipPrice $eMembershipPrice) => (
			$eMembershipLast->notEmpty() and
			$eMembershipPrice['name'] === $eMembershipLast['priceName']
		))->first() ?? $cMembershipPrice->first() ?? new MembershipPrice();

		$eMethodChecked = ($eMembershipLast->notEmpty() and $eMembershipLast['method']->notEmpty() and $cMethod->offsetExists($eMembershipLast['method']['id']))
			? $cMethod[$eMembershipLast['method']['id']]
			: ($cMethod->first() ?? new \payment\Method());

		$startAt = self::getDefaultStartAt($eCustomer);
		$endAt = self::getDefaultEndAt($eConfiguration, $startAt);

		if($endAt < $date) {
			$endAt = self::getDefaultEndAt($eConfiguration, $date);
		}

		return new Membership([
			'amap' => $eStructureAmap,
			'customer' => $eCustomer,
			'eConfiguration' => $eConfiguration,
			'eMembershipPriceChecked' => $eMembershipPriceChecked,
			'eMethodChecked' => $eMethodChecked,
			'eMembershipLast' => $eMembershipLast,
			'renewed' => $eMembershipLast->notEmpty(),
			'priceName' => NULL,
			'method' => new \payment\Method(),
			'sale' => new \selling\Sale(),
			'startAt' => $startAt,
			'endAt' => $endAt,
			'status' => Membership::VALID,
			'source' => Membership::FORM
		]);

	}

	/**
	 * Le choix de l'adhérent qui renouvelle, et le montant du tarif choisi, que l'adhésion fige avec son
	 * nom. Le montant ne se lit qu'une fois le choix validé : un tarif refusé n'en a pas.
	 */
	public static function buildRenewal(Membership $e, array $input): void {

		$fw = new \FailWatch();

		$e->build(self::getPropertiesRenewal($e), $input);

		$fw->validate();

		$e['amount'] = self::getRenewalAmount($e);

	}

	/**
	 * Le renouvellement que le bureau enregistre depuis la liste des adhérents, pour chacun de ceux dont
	 * l'adhésion arrive à son terme (`whereRenewable()`). Il se construit comme celui de l'adhérent qui
	 * renouvelle en signant (`getNewRenewal()`), au tarif que la page de l'adhérent cocherait : celui de
	 * sa dernière adhésion, ou le premier quand l'AMAP ne le propose plus. Le moyen n'est repris que
	 * s'il est celui de la dernière adhésion et que l'AMAP l'accepte encore : le bureau n'en choisit pas
	 * à la place de l'adhérent. La cotisation reste à régler.
	 *
	 * Tout se pèse avant la première écriture, et un adhérent retiré ou dont l'adhésion ne s'achève pas
	 * encore arrête le lot en se nommant (`selling\Customer::acceptAmapRenew()`). Les adhésions
	 * s'écrivent ensuite toutes ou aucune.
	 */
	public static function renewCollection(\structure\Structure $eStructureAmap, \Collection $cCustomer): void {

		self::fillForCustomers($eStructureAmap, $cCustomer);

		$cMembership = new \Collection();

		foreach($cCustomer as $eCustomer) {

			if($eCustomer->acceptAmapRenew() === FALSE) {
				throw new \FailAction('amap\Membership::renewCollection', ['eCustomer' => $eCustomer]);
			}

			$eMembership = self::getNewRenewal($eStructureAmap, $eCustomer, \Clock::date());
			$eMembership['source'] = Membership::OFFICE;

			self::buildRenewalOffice($eMembership);

			$cMembership[] = $eMembership;

		}

		Membership::model()->beginTransaction();

		foreach($cMembership as $eMembership) {
			self::create($eMembership);
		}

		Membership::model()->commit();

	}

	/**
	 * La première adhésion que le bureau enregistre en lot, depuis la barre de la liste des adhérents :
	 * la même pour chaque fiche, sur la période, le tarif, le moyen et « Réglée » du
	 * panneau du lot (`MembershipUi::createCollection()`).
	 *
	 * Tout se pèse une fois, avant la première écriture, sur une adhésion sans adhérent : le tarif, la
	 * période, le montant de ce tarif, que `amount.saleable` et `amount.vat` doivent avoir accepté avant
	 * la transaction où `create()` construit la vente, puis « Réglée » et le moyen, dont les étapes
	 * lisent ce montant. Chaque fiche en reçoit une copie, et sa propre étape `customer.owned`. Le
	 * montant et la fiche sont ceux que le serveur pose.
	 *
	 * Sous le verrou de l'AMAP, une fiche qui a une adhésion sur cette période arrête le lot
	 * (`lockOverlapping()`), et rien ne s'écrit. Rend les adhésions enregistrées : la page marque leur
	 * cotisation payée après le COMMIT, quand le bureau l'a dite réglée.
	 */
	public static function createCollection(\structure\Structure $eStructureAmap, \Collection $cCustomer, array $input): \Collection {

		$fw = new \FailWatch();

		$eMembershipModel = self::getNew($eStructureAmap);

		$eMembershipModel->build(['priceName', 'startAt', 'endAt'], $input, new \PropertyList('create'));

		$fw->validate();

		$amount = self::getRenewalAmount($eMembershipModel);

		$eMembershipModel->build(['amount'], [
			'amount' => ($amount === NULL) ? '' : (string)$amount
		], new \PropertyList('create'));

		$fw->validate();

		self::buildPaid($eMembershipModel, $input);

		$fw->validate();

		$cMembership = new \Collection();

		foreach($cCustomer as $eCustomer) {

			$eMembership = clone $eMembershipModel;

			$eMembership->build(['customer'], [
				'customer' => (string)$eCustomer['id']
			], new \PropertyList('create'));

			$fw->validate();

			$cMembership[] = $eMembership;

		}

		Membership::model()->beginTransaction();

			self::lockOverlapping($eStructureAmap, $cMembership);

			foreach($cMembership as $eMembership) {
				self::create($eMembership);
			}

		Membership::model()->commit();

		return $cMembership;

	}

	/**
	 * L'adhésion que le bureau enregistre depuis le panneau « Enregistrer une adhésion », sous la règle
	 * du lot : sous le verrou de l'AMAP, une adhésion de cette fiche sur cette période l'arrête
	 * (`lockOverlapping()`).
	 */
	public static function createOffice(Membership $e): void {

		Membership::model()->beginTransaction();

			self::lockOverlapping($e['amap'], new \Collection([$e]));

			self::create($e);

		Membership::model()->commit();

	}

	/**
	 * « Réglée » et le moyen du panneau d'enregistrement, construits ensemble : les étapes `method.paid`
	 * et `method.sumup` ne jouent que dans le `build()` qui construit `paid`. Le moyen se construit
	 * quand il est posté, ou que « Réglée » l'exige, et seulement pour une AMAP qui a un tarif.
	 */
	public static function buildPaid(Membership $e, array $input): void {

		$e->expects(['eConfiguration']);

		if($e['eConfiguration']->hasMembershipPrice() === FALSE) {
			return;
		}

		self::fillPay($e['eConfiguration']);

		// La configuration de l'élément est relue pour cet enregistrement : la liste du bureau n'atteint ni `conf()` ni « Marquer payées »
		$e['eConfiguration']['cMethodAccepted'] = ConfigurationLib::getMembershipMethodsOffice($e['eConfiguration']);

		$properties = ['paid'];

		if(
			($input['method'] ?? '') !== '' or
			($input['paid'] ?? '') === '1'
		) {
			$properties[] = 'method';
		}

		$e->build($properties, $input, new \PropertyList('create'));

	}

	/**
	 * Le chevauchement, relu sous le verrou de l'AMAP pour que deux enregistrements simultanés ne
	 * passent pas tous les deux : une fiche qui a une adhésion sur la période de la sienne
	 * (`whereOverlapping()`) refuse tout, sous la période du panneau, en nommant chaque fiche. Rien n'est
	 * encore écrit : la transaction se referme avant le refus, comme dans `DistributionLib::createCollection()`.
	 * Toutes les adhésions ont la même période : le panneau du lot en pose une seule.
	 */
	private static function lockOverlapping(\structure\Structure $eStructureAmap, \Collection $cMembership): void {

		$fw = new \FailWatch();

		DistributionLib::lockAmap($eStructureAmap);

		$eMembershipFirst = $cMembership->first();

		$customers = self::whereOverlapping(Membership::model(), $eStructureAmap, $eMembershipFirst['startAt'], $eMembershipFirst['endAt'])
			->whereCustomer('IN', $cMembership->getColumnCollection('customer'))
			->option('for-update')
			->getColumn('customer')
			->getIds();

		if($customers === []) {
			return;
		}

		Membership::model()->commit();

		// La fiche que `customer.owned` a pesée ne porte que son identifiant : le refus relit les noms.
		$cCustomer = \selling\CustomerLib::getByIds($customers, sort: ['lastName' => SORT_ASC, 'firstName' => SORT_ASC]);

		Membership::fail('endAt.overlap', ['cCustomer' => $cCustomer], wrapper: 'endAt');

		$fw->validate();

	}

	private static function buildRenewalOffice(Membership $e): void {

		$e->expects(['eConfiguration', 'eMembershipPriceChecked', 'eMembershipLast']);

		$properties = [];
		$input = [];

		if($e['eConfiguration']->hasMembershipPrice()) {
			$properties[] = 'priceName';
			$input['price'] = (string)$e['eMembershipPriceChecked']['id'];
		}

		// Une adhésion qui arrive à son terme précède toujours le renouvellement : la dernière existe.
		$eMethodLast = $e['eMembershipLast']['method'];

		if(
			$e['eConfiguration']->asksMembershipMethod() and
			$eMethodLast->notEmpty() and
			$e['eConfiguration']['cMethodAccepted']->offsetExists($eMethodLast['id'])
		) {
			$properties[] = 'method';
			$input['method'] = (string)$eMethodLast['id'];
		}

		$fw = new \FailWatch();

		$e->build($properties, $input);

		$fw->validate();

		$e['amount'] = self::getRenewalAmount($e);

	}

	/** Le montant du tarif choisi, que l'adhésion fige avec son nom. */
	public static function getRenewalAmount(Membership $e): ?float {

		return $e['eConfiguration']->hasMembershipPrice()
			? $e['eConfiguration']['cMembershipPrice']->find(fn(MembershipPrice $eMembershipPrice) => $eMembershipPrice['name'] === $e['priceName'])->first()['amount']
			: NULL;

	}

	/** Ce que l'adhérent choisit en renouvelant : le tarif quand il y en a, le moyen quand on le lui demande. */
	public static function getPropertiesRenewal(Membership $e): array {

		$e->expects(['eConfiguration']);

		$properties = [];

		if($e['eConfiguration']->hasMembershipPrice()) {
			$properties[] = 'priceName';
		}

		if($e['eConfiguration']->asksMembershipMethod()) {
			$properties[] = 'method';
		}

		return $properties;

	}

	/**
	 * Le bureau peut-il enregistrer une adhésion ici ? La question des deux routes de création
	 * (`Membership::assertCreate()`), que les écrans posent sans l'élément. La configuration vient de
	 * `conf()`, qui la garde pour la requête.
	 */
	public static function isCreatable(\structure\Structure $eStructure): bool {

		return new Membership([
			'amap' => $eStructure,
			'eConfiguration' => $eStructure->conf(Configuration::class)
		])->assertCreate();

	}

	public static function getNew(\structure\Structure $eStructure, \selling\Customer $eCustomer = new \selling\Customer()): Membership {

		return new Membership([
			'amap' => $eStructure,
			'customer' => $eCustomer,
			'eConfiguration' => ConfigurationLib::readByStructure($eStructure),
			'priceName' => NULL,
			'method' => new \payment\Method(),
			'paid' => FALSE,
			'sale' => new \selling\Sale(),
			'status' => Membership::VALID,
			'source' => Membership::OFFICE
		]);

	}

	public static function fillDefaults(Membership $e): void {

		$e->expects(['customer', 'eConfiguration' => ['cMembershipPrice', 'membershipRenewAt', 'membershipRenewDate']]);

		// Le premier tarif, celui que le formulaire public coche : choisir un autre tarif reporte son
		// montant dans le champ (`membership.js`), que le bureau peut encore ajuster.
		$e['eMembershipPriceChecked'] = $e['eConfiguration']->hasMembershipPrice() ? $e['eConfiguration']['cMembershipPrice']->first() : new MembershipPrice();
		$e['amount'] = $e['eMembershipPriceChecked']->empty() ? NULL : $e['eMembershipPriceChecked']['amount'];
		$e['startAt'] = self::getDefaultStartAt($e['customer']);
		$e['endAt'] = self::getDefaultEndAt($e['eConfiguration'], $e['startAt']);

	}

	public static function getDefaultStartAt(\selling\Customer $eCustomer): string {

		if($eCustomer->empty()) {
			return \Clock::date();
		}

		$endAt = Membership::model()
			->whereCustomer($eCustomer)
			->whereStatus(Membership::VALID)
			->whereEndAt('>=', \Clock::date())
			->getValue(new \Sql('MAX(endAt)'));

		return ($endAt === NULL) ? \Clock::date() : date('Y-m-d', strtotime($endAt.' + 1 day'));

	}

	public static function getDefaultEndAt(Configuration $eConfiguration, string $startAt): string {

		return match($eConfiguration['membershipRenewAt']) {
			Configuration::ANNIVERSARY => date('Y-m-d', strtotime($startAt.' + 1 year - 1 day')),
			Configuration::FIXED_DATE => self::getNextFixedDate($eConfiguration['membershipRenewDate'], $startAt)
		};

	}

	/** Seuls le jour et le mois de la date fixe comptent, son année est celle de sa saisie. */
	private static function getNextFixedDate(string $renewDate, string $startAt): string {

		[$month, $day] = array_map(intval(...), explode('-', substr($renewDate, 5)));
		$year = (int)substr($startAt, 0, 4);

		$endAt = self::getDate($year, $month, $day);

		return ($endAt < $startAt) ? self::getDate($year + 1, $month, $day) : $endAt;

	}

	/** Un 29 février tombe le 28 les années qui n'en ont pas, là où `mktime()` passerait au 1er mars. */
	private static function getDate(int $year, int $month, int $day): string {

		$days = (int)date('t', mktime(0, 0, 0, $month, 1, $year));

		return sprintf('%04d-%02d-%02d', $year, $month, min($day, $days));

	}

	/**
	 * Les adhésions qui couvrent une date, une par client au plus (la dernière), indexées par client.
	 * Une adhésion à venir couvre la date dès qu'elle l'atteint : c'est celle qu'une signature vient
	 * de renouveler (`SubscriptionLib::sign()`).
	 */
	public static function getCoveringByCustomers(\structure\Structure $eStructureAmap, \Collection $cCustomer, string $date): \Collection {

		if($cCustomer->empty()) {
			return new \Collection();
		}

		return self::whereCovering(Membership::model(), $eStructureAmap, $date)
			->select(['id', 'customer', 'endAt'])
			->whereCustomer('IN', $cCustomer)
			->sort(['endAt' => SORT_ASC])
			->getCollection(NULL, NULL, 'customer');

	}

	/**
	 * Une adhésion de la fiche qui couvre cette date, lue en verrouillant : une lecture verrouillante
	 * lit la dernière version validée, là où une lecture nue rendrait l'instantané de la transaction,
	 * posé avant le verrou que l'appelant vient d'attendre.
	 *
	 * Celle qui finit le plus tard, comme `getCoveringByCustomers()`, dont l'index par fiche garde la
	 * dernière lue : le panneau du bureau montre cette échéance, et l'acceptation reprend cette adhésion.
	 */
	public static function getCoveringForUpdate(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer, string $date): Membership {

		return self::whereCovering(Membership::model(), $eStructureAmap, $date)
			->select(['id', 'endAt'])
			->whereCustomer($eCustomer)
			->sort(['endAt' => SORT_DESC])
			->getForUpdate();

	}

	/**
	 * Les adhésions qui couvrent cette date ou commencent après : valides et pas encore finies. Une
	 * fiche qui n'en a aucune au jour est sans adhésion (jeton `withoutMembership` de la liste des
	 * adhérents, `CustomerLib::getForList()`).
	 */
	public static function whereCovering(MembershipModel $mMembership, \structure\Structure $eStructureAmap, string $date): MembershipModel {

		return $mMembership
			->whereAmap($eStructureAmap)
			->whereStatus(Membership::VALID)
			->whereEndAt('>=', $date);

	}

	/**
	 * Les adhésions qu'une nouvelle adhésion du bureau chevaucherait : celles qui ont un jour commun avec
	 * la période, expirées comprises, parce qu'une adhésion échue passe expirée la nuit qui suit sa fin
	 * (`expireFrom()`). Seule une adhésion annulée libère sa période.
	 */
	public static function whereOverlapping(MembershipModel $mMembership, \structure\Structure $eStructureAmap, string $startAt, string $endAt): MembershipModel {

		return $mMembership
			->whereAmap($eStructureAmap)
			->whereStatus('!=', Membership::CANCELED)
			->whereStartAt('<=', $endAt)
			->whereEndAt('>=', $startAt);

	}

	public static function getByCustomer(\selling\Customer $eCustomer): \Collection {

		$cMembership = Membership::model()
			->select(Membership::getSelection())
			->whereCustomer($eCustomer)
			->whereStatus('!=', Membership::CANCELED)
			->sort(['endAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

		self::fillDue($cMembership);

		return $cMembership;

	}

	/**
	 * L'adhésion qu'on retient de chaque fiche, indexée par client : celle qui court aujourd'hui, sinon
	 * celle qui finit le plus tard, donc un renouvellement à venir avant une adhésion échue. Une fiche
	 * sans adhésion non annulée n'a pas de clé. La liste des adhérents et le compte des permanences
	 * (`VolunteerLib::getPeriodsByCustomers()`) retiennent ainsi la même.
	 */
	public static function getRetainedByCustomers(\structure\Structure $eStructure, \Collection $cCustomer, array $properties = []): \Collection {

		if($cCustomer->empty()) {
			return new \Collection();
		}

		// Indexée par client, une ligne remplace la précédente (`ModuleModel::addToCollection()`) : le tri
		// croissant laisse donc à chacun sa dernière adhésion. L'adhésion qui court passe en dernier, pour
		// que le renouvellement déjà enregistré ne la cache pas ; entre les autres, la fin la plus lointaine
		// l'emporte.
		$today = Membership::model()->format(\Clock::date());

		return Membership::model()
			->select(array_merge(['id', 'customer', 'status', 'startAt', 'endAt'], $properties))
			->whereAmap($eStructure)
			->whereCustomer('IN', $cCustomer)
			->whereStatus('!=', Membership::CANCELED)
			->sort(new \Sql('(startAt <= '.$today.' AND endAt >= '.$today.') ASC, endAt ASC, id ASC'))
			->getCollection(NULL, NULL, 'customer');

	}

	public static function fillForCustomers(\structure\Structure $eStructure, \Collection $cCustomer, array $properties = []): void {

		$cMembership = self::getRetainedByCustomers($eStructure, $cCustomer, array_merge(['amount'], $properties));

		$cMembershipNext = self::getNextByMembership($eStructure, $cMembership);

		self::fillDue(new \Collection()->mergeCollection($cMembership)->mergeCollection($cMembershipNext));
		self::fillRenewable($eStructure->conf(Configuration::class), $cMembership);

		foreach($cCustomer as $eCustomer) {
			$eCustomer['eMembership'] = $cMembership->offsetExists($eCustomer['id']) ? $cMembership[$eCustomer['id']] : new Membership();
			$eCustomer['eMembershipNext'] = $cMembershipNext->offsetExists($eCustomer['id']) ? $cMembershipNext[$eCustomer['id']] : new Membership();
		}

	}

	/**
	 * L'adhésion qui suit chacune de celles que `fillForCustomers()` retient, quand elle est déjà
	 * enregistrée, par le bureau ou par l'adhérent qui renouvelle en signant ; indexée par client.
	 * La lecture de `fillForCustomers()` est indexée par client et n'en garde qu'une par adhérent, d'où
	 * celle-ci. « Qui suit » est le critère de `whereRenewable()` : en attente ou valide, et finie plus
	 * tard, pour qu'une adhésion annulée ne s'annonce jamais comme un renouvellement.
	 */
	private static function getNextByMembership(\structure\Structure $eStructure, \Collection $cMembershipKept): \Collection {

		$cMembershipNext = new \Collection();

		if($cMembershipKept->empty()) {
			return $cMembershipNext;
		}

		$cMembershipLater = Membership::model()
			->select(['id', 'customer', 'endAt'])
			->whereAmap($eStructure)
			->whereCustomer('IN', $cMembershipKept->getKeys())
			->whereStatus(Membership::VALID)
			->sort(['endAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		foreach($cMembershipLater as $eMembership) {

			$customerId = $eMembership['customer']['id'];

			if(
				$cMembershipNext->offsetExists($customerId) === FALSE and
				$eMembership['endAt'] > $cMembershipKept[$customerId]['endAt']
			) {
				$cMembershipNext[$customerId] = $eMembership;
			}

		}

		return $cMembershipNext;

	}

	/**
	 * Le règlement de chaque adhérent de la liste du bureau, après `fillForCustomers()`, qui a posé
	 * l'adhésion retenue et la suivante. Sur chaque adhérent :
	 * - `cMembershipDue`, ses cotisations dues (`whereDue()`), la plus proche en tête, chacune avec ce
	 *   qui en reste (`remaining`) et si un règlement en a couvert une part (`partial`) ;
	 * - `membershipRemaining`, leur somme : la colonne Reste dû lit toutes les cotisations dues de
	 *   l'adhérent, et non les deux adhésions de la ligne, pour que les lignes de toutes les pages
	 *   fassent le chiffre « à encaisser » (`getDueAmountByAmap()`), qui lit la même règle ;
	 * - `membershipPayment`, l'état de la colonne Règlement (`Membership::PAYMENT_*`), `NULL` sans
	 *   adhésion ou quand l'adhésion retenue est échue ;
	 * - `membershipMethod`, le moyen de la colonne Moyen : celui que la première cotisation due attend,
	 *   ou celui du règlement reçu sur l'adhésion retenue, sinon le moyen annoncé à l'adhésion.
	 *
	 * L'adhésion retenue, la suivante et chaque cotisation due reçoivent la vente, ses règlements et
	 * `$eConfiguration` (`getPayConfiguration()`), que lisent les gestes de la roue et de la barre
	 * (`Membership::acceptPay()`, `acceptUpdateMethod()`, `assertDelete()`). Deux lectures, quel que soit
	 * le nombre d'adhérents de la page.
	 */
	public static function fillPaymentForCustomers(\structure\Structure $eStructure, \Collection $cCustomer, Configuration $eConfiguration): void {

		$cMembershipKept = new \Collection();

		foreach($cCustomer as $eCustomer) {
			foreach([$eCustomer['eMembership'], $eCustomer['eMembershipNext']] as $eMembership) {
				if($eMembership->notEmpty()) {
					$cMembershipKept[$eMembership['id']] = $eMembership;
				}
			}
		}

		$dueIds = $cCustomer->empty() ? [] : self::whereDue(new MembershipModel())
			->select('id')
			->whereAmap($eStructure)
			->whereCustomer('IN', $cCustomer)
			->getColumn('id');

		$ids = array_values(array_unique(array_merge($cMembershipKept->getIds(), $dueIds)));

		// La vente d'une cotisation est une vente de l'AMAP, que la page a déjà lue : la relire avec
		// chaque vente serait une requête en double.
		$selection = Membership::getSelection();
		unset($selection['sale']['structure']);

		$cMembership = ($ids === []) ? new \Collection() : Membership::model()
			->select($selection)
			->whereId('IN', $ids)
			->sort(['endAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$cMembershipDueByCustomer = [];

		foreach($cMembership as $eMembership) {

			if($eMembership['sale']->notEmpty()) {
				$eMembership['sale']['structure'] = $eStructure;
			}

			$eMembership['due'] = in_array($eMembership['id'], $dueIds, TRUE);
			$eMembership['eConfiguration'] = $eConfiguration;

			if($eMembership['due']) {
				$eMembership['remaining'] = \payment\PaymentTransactionLib::getOwedByElement($eMembership['sale']);
				$eMembership['partial'] = ($eMembership['sale']['paymentStatus'] === \selling\Sale::PARTIAL_PAID);
				$cMembershipDueByCustomer[$eMembership['customer']['id']][$eMembership['id']] = $eMembership;
			}

		}

		// L'adhésion retenue et la suivante gardent ce que `fillForCustomers()` y a posé (`renewable`,
		// lu par le renouvellement), et reçoivent la vente et ses règlements.
		foreach($cMembershipKept as $eMembership) {
			$eMembership->add($cMembership[$eMembership['id']]->getArrayCopy());
		}

		foreach($cCustomer as $eCustomer) {

			$cMembershipDue = new \Collection($cMembershipDueByCustomer[$eCustomer['id']] ?? []);
			$eMembership = $eCustomer['eMembership'];

			$eCustomer['cMembershipDue'] = $cMembershipDue;
			$eCustomer['membershipRemaining'] = round($cMembershipDue->sum('remaining'), 2);

			if(
				$eMembership->empty() or
				$eMembership->isEnded()
			) {
				$eCustomer['membershipPayment'] = NULL;
				$eCustomer['membershipMethod'] = new \payment\Method();
			} else if($cMembershipDue->notEmpty()) {
				$eCustomer['membershipPayment'] = Membership::PAYMENT_DUE;
				$eCustomer['membershipMethod'] = self::getMethodShown($cMembershipDue->first(), \payment\Payment::NOT_PAID);
			} else if(self::isSettled($eMembership)) {
				$eCustomer['membershipPayment'] = Membership::PAYMENT_PAID;
				$eCustomer['membershipMethod'] = self::getMethodShown($eMembership, \payment\Payment::PAID);
			} else {
				$eCustomer['membershipPayment'] = Membership::PAYMENT_NONE;
				$eCustomer['membershipMethod'] = new \payment\Method();
			}

		}

	}

	/**
	 * Une cotisation que l'AMAP perçoit : une vente qui n'est ni annulée ni « Ne sera pas payée ». Hors
	 * d'elle, une adhésion sans vente, gratuite ou enregistrée avant la cotisation, n'a rien à régler.
	 */
	private static function isSettled(Membership $eMembership): bool {

		return (
			$eMembership['sale']->notEmpty() and
			$eMembership['sale']['preparationStatus'] !== \selling\Sale::CANCELED and
			$eMembership->getSalePaymentStatus() !== \selling\Sale::NEVER_PAID
		);

	}

	/**
	 * Le moyen d'une cotisation : celui du dernier règlement de la vente dans l'état demandé, attendu
	 * pour une cotisation due, reçu pour une cotisation réglée, sinon le moyen annoncé à l'adhésion.
	 */
	private static function getMethodShown(Membership $eMembership, string $status): \payment\Method {

		if($eMembership['sale']->notEmpty()) {

			$cPayment = $eMembership['sale']['cPayment']->find(fn(\payment\Payment $ePayment) => $ePayment['status'] === $status);

			if(
				$cPayment->notEmpty() and
				$cPayment->last()['method']->notEmpty()
			) {
				return $cPayment->last()['method'];
			}

		}

		return $eMembership['method'];

	}

	/**
	 * La configuration que lisent les gestes de règlement d'une liste : ses moyens acceptés et le lien de
	 * l'AMAP à SumUp (`fillPay()`), posés sur une copie, pour ne modifier celle de la structure pour
	 * personne d'autre.
	 */
	public static function getPayConfiguration(\structure\Structure $eStructure): Configuration {

		$eConfiguration = clone $eStructure->conf(Configuration::class);
		self::fillPay($eConfiguration);

		return $eConfiguration;

	}

	/**
	 * Les cotisations dues des adhérents choisis dans la liste du bureau, la plus proche en tête, pour
	 * « Marquer réglées » et « Changer le moyen de règlement ».
	 */
	public static function getDueByCustomers(\structure\Structure $eStructure, \Collection $cCustomer): \Collection {

		return self::whereDue(new MembershipModel())
			->select(Membership::getSelection())
			->whereAmap($eStructure)
			->whereCustomer('IN', $cCustomer)
			->sort(['endAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Chaque adhérent choisi doit encore une cotisation au moins : un adhérent qui a tout réglé depuis
	 * l'affichage de la liste refuse le lot, sous le message `$fail`.
	 */
	public static function validateDueByCustomers(\Collection $cCustomer, \Collection $cMembership, string $fail): void {

		$customers = array_unique($cMembership->makeArray(fn(Membership $eMembership) => $eMembership['customer']['id']));

		if(count($customers) !== $cCustomer->count()) {
			throw new \FailAction($fail);
		}

	}

	/**
	 * Vrai quand l'adhérent de la requête qui cite, sous l'alias `m1`, doit une cotisation de cette AMAP
	 * (`whereDue()`) : le jeton « Cotisation à régler » de la liste et le chiffre du tableau de bord
	 * comptent ainsi des adhérents, et un adhérent qui en doit deux compte une fois.
	 */
	public static function getDueSql(\structure\Structure $eStructure): \Sql {

		return self::whereDue(new MembershipModel())
			->whereAmap($eStructure)
			->whereCustomer(new \Sql('m1.id'))
			->existsSql('t');

	}

	/**
	 * Ce qui reste à encaisser sur les cotisations dues de l'AMAP, le chiffre de la tête de la liste des
	 * adhérents : la somme de ce qui reste sur chaque vente (`PaymentTransactionLib::getOwedByElement()`),
	 * en une requête. La vente vit dans la base commune, comme l'adhésion.
	 */
	public static function getDueAmountByAmap(\structure\Structure $eStructure): float {

		$mMembership = self::whereDue(new MembershipModel())
			->select('sale')
			->whereAmap($eStructure);

		$eSale = \selling\Sale::model()
			->select([
				'remaining' => new \Sql('SUM(COALESCE(priceIncludingVat, 0) - COALESCE(paymentAmount, 0))', 'float')
			])
			->whereId('IN', $mMembership->getSql('t'))
			->get();

		// Sans cotisation due, `SUM()` rend `NULL`.
		return round($eSale['remaining'] ?? 0.0, 2);

	}

	/**
	 * Une adhésion dont la cotisation reste à régler (G9-16) : valide et pas échue, avec une vente de
	 * cotisation qui n'est ni annulée ni réglée. Le règlement vide compte comme non payé, comme le lit
	 * `Membership::getSalePaymentStatus()`, et un règlement partiel ou en échec laisse un reste dû.
	 * `NEVER_PAID` n'est pas dû : l'AMAP a renoncé à le percevoir. Une adhésion sans vente, gratuite ou
	 * enregistrée avant la cotisation, n'est jamais due.
	 *
	 * La seule écriture de la règle : l'état des écrans (`fillDue()`), le compte de l'accueil du bureau
	 * (`countDueByAmap()`) et l'avis de l'adhérent (`getDueByCustomer()`) passent tous par elle. Elle
	 * se pose en SQL parce que le compte ne charge aucune adhésion. La vente vit dans la base commune,
	 * comme l'adhésion, et la sous-requête ne traverse donc aucune base de structure.
	 *
	 * Une cotisation n'est due que d'un adhérent encore dans l'AMAP (décidé le 2026-11-14) : le retrait
	 * l'ôte des comptes du bureau dès qu'il est fait, et non le lendemain, quand `expire()` passe
	 * l'adhésion échue. La fiche vit, elle aussi, dans la base commune.
	 *
	 * `$ended` lève ces deux bornes pour l'avis de l'adhérent que le bureau a retiré : le retrait termine
	 * son adhésion le jour même, et `expire()` la passe échue le lendemain, sans rien régler de sa vente.
	 */
	private static function whereDue(MembershipModel $mMembership, bool $ended = FALSE): MembershipModel {

		$mSale = \selling\Sale::model()
			->select('id')
			->wherePreparationStatus('!=', \selling\Sale::CANCELED)
			->or(
				fn() => $this->wherePaymentStatus(NULL),
				fn() => $this->wherePaymentStatus('IN', [\selling\Sale::NOT_PAID, \selling\Sale::PARTIAL_PAID, \selling\Sale::FAILED])
			);

		if($ended) {
			$mMembership->whereStatus('IN', [Membership::VALID, Membership::EXPIRED]);
		} else {

			$mCustomer = \selling\Customer::model()
				->select('id')
				->whereStatus(\selling\Customer::ACTIVE);

			$mMembership
				->whereStatus(Membership::VALID)
				->whereEndAt('>=', \Clock::date())
				->whereCustomer('IN', $mCustomer->getSql());

		}

		return $mMembership->whereSale('IN', $mSale->getSql());

	}

	/** `due` sur chaque adhésion de la liste, en une requête (`whereDue()`). */
	public static function fillDue(\Collection $cMembership): void {

		if($cMembership->empty()) {
			return;
		}

		$due = self::whereDue(new MembershipModel())
			->select('id')
			->whereId('IN', $cMembership->getIds())
			->getColumn('id');

		foreach($cMembership as $eMembership) {
			$eMembership['due'] = in_array($eMembership['id'], $due, TRUE);
		}

	}

	/** `isAmapMembership` sur chaque vente de la liste, en une requête : la vente règle-t-elle une cotisation ? */
	public static function fillBySales(\Collection $cSale): void {

		if($cSale->empty()) {
			return;
		}

		$saleIds = Membership::model()
			->select('sale')
			->whereSale('IN', $cSale)
			->getColumn('sale')
			->getIds();

		foreach($cSale as $eSale) {
			$eSale['isAmapMembership'] = in_array($eSale['id'], $saleIds, TRUE);
		}

	}

	/**
	 * Combien d'adhérents de l'AMAP doivent une cotisation, le chiffre du tableau de bord : celui du jeton
	 * « Cotisation à régler » de la liste des adhérents (`CustomerLib::countWithout()`), sur la même règle.
	 */
	public static function countDueByAmap(\structure\Structure $eStructure): int {

		$eStructure->expects(['id']);

		return \selling\Customer::model()
			->whereStructure($eStructure)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->where(self::getDueSql($eStructure))
			->count();

	}

	/**
	 * L'adhésion de ce client dont la cotisation reste à régler, vide quand il n'en doit aucune, avec ce
	 * qu'il en reste à régler (`remaining`) et si un règlement en a déjà couvert une part (`partial`).
	 * Le reste se lit sur la vente, à laquelle se rapportent les règlements. Le moyen annoncé dit au
	 * rappel de ce qui reste à régler s'il demande un chèque ou donne l'IBAN, et le nom de l'adhérent
	 * complète le libellé du virement sur l'accueil. `$ended` est celui de `whereDue()`.
	 */
	public static function getDueByCustomer(\structure\Structure $eStructure, \selling\Customer $eCustomer, bool $ended = FALSE): Membership {

		$eMembership = self::whereDue(new MembershipModel(), $ended)
			->select([
				'id', 'amount', 'priceName', 'startAt', 'endAt',
				'method' => ['fqn', 'name'],
				'customer' => ['type', 'destination', 'firstName', 'lastName', 'name'],
				'sale' => ['priceIncludingVat', 'paymentAmount']
			])
			->whereAmap($eStructure)
			->whereCustomer($eCustomer)
			->sort(['endAt' => SORT_ASC])
			->get();

		if($eMembership->notEmpty()) {

			// `paymentAmount` est nul tant qu'aucun règlement n'est payé.
			$paid = (float)$eMembership['sale']['paymentAmount'];

			$eMembership['remaining'] = round($eMembership['sale']['priceIncludingVat'] - $paid, 2);
			$eMembership['partial'] = ($paid > 0.0);

		}

		return $eMembership;

	}

	/**
	 * Les moyens dont l'accueil explique le règlement : celui que l'adhérent a annoncé, ou chacun de
	 * ceux que l'AMAP accepte quand il n'en a annoncé aucun, ou un que l'AMAP n'accepte plus. Le
	 * virement ne s'explique que si l'AMAP peut le recevoir, comme dans le rappel.
	 */
	public static function fillSettleMethods(Membership $eMembership, Configuration $eConfiguration): void {

		$eMembership->expects(['method']);

		$cMethod = ConfigurationLib::getMembershipMethods($eConfiguration)
			->find(fn(\payment\Method $eMethod) => (
				$eMethod['fqn'] !== \payment\MethodLib::TRANSFER or
				$eConfiguration->acceptsMembershipTransferBy($eMethod)
			));

		$eMembership['cMethodSettle'] = (
			$eMembership['method']->notEmpty() and
			$cMethod->offsetExists($eMembership['method']['id'])
		)
			? new \Collection([$eMembership['method']['id'] => $cMethod[$eMembership['method']['id']]])
			: $cMethod;

	}

	/**
	 * ⚠️ La vente se construit avant la transaction : un refus de son `build()` lève la `FailAction`
	 * avant toute écriture, et un `return` dans la transaction ouverte n'en validerait jamais le COMMIT.
	 */
	public static function create(Membership $e): void {

		$e->expects(['amap', 'customer', 'amount', 'startAt', 'endAt', 'status', 'source', 'eConfiguration' => ['membershipProduct']]);

		// Une adhésion que ne précède aucune demande n'a pas de moyen annoncé.
		$e->add(['method' => new \payment\Method()]);

		if(
			$e['status'] === Membership::VALID and
			$e['endAt'] < \Clock::date()
		) {
			$e['status'] = Membership::EXPIRED;
		}

		$eSale = ($e['amount'] !== NULL and $e['amount'] > 0.0) ? self::buildSale($e) : new \selling\Sale();

		// Le moyen annoncé, par l'adhérent ou par le bureau, devient le règlement attendu de la vente, que
		// le pointage ouvre sur ce moyen au lieu de le faire choisir. Rien ne le marque payé ici : la
		// transaction peut être celle d'un lot, et « Réglée » paie après le COMMIT (`payCollection()`).
		$eMethodNotPaid = self::getAnnouncedMethod($e);

		Membership::model()->beginTransaction();

			if($eSale->notEmpty()) {

				\selling\SaleLib::create($eSale);

				if($eMethodNotPaid->notEmpty()) {

					\selling\Sale::model()
						->select(['paymentStatus'])
						->get($eSale);

					\payment\PaymentTransactionLib::updateNotPaidMethod($eSale, $eMethodNotPaid);

				}

			}

			$e['sale'] = $eSale;

			parent::create($e);

		Membership::model()->commit();

	}

	/**
	 * Ce que les gestes de règlement lisent sur chaque adhésion, affichée ou cochée : `due`, et la
	 * configuration de l'AMAP avec ses moyens acceptés (`Membership::getPayMethod()`,
	 * `Membership::method.accepted`) et le lien de l'AMAP à SumUp (`Membership::acceptPaySumup()`). La
	 * configuration est celle d'une seule AMAP : une sélection n'en mêle jamais deux, une page n'en
	 * montrant qu'une.
	 */
	public static function fillCollection(\Collection $cMembership): void {

		if($cMembership->empty()) {
			return;
		}

		if($cMembership->getColumnCollection('amap', 'amap')->count() > 1) {
			throw new \NotExpectedAction('Memberships of several AMAP');
		}

		// La configuration mémorisée par la structure sert toute la requête : les moyens et SumUp se
		// posent sur une copie, pour ne la modifier pour personne d'autre.
		$eConfiguration = clone $cMembership->first()['amap']->conf(Configuration::class);
		self::fillPay($eConfiguration);

		self::fillDue($cMembership);

		foreach($cMembership as $eMembership) {
			$eMembership['eConfiguration'] = $eConfiguration;
		}

	}

	/** Ce que le règlement d'une cotisation lit sur la configuration : les moyens acceptés et le lien de l'AMAP à SumUp. */
	public static function fillPay(Configuration $eConfiguration): void {

		$eConfiguration['cMethodAccepted'] = ConfigurationLib::getMembershipMethods($eConfiguration);
		$eConfiguration['sumupTransactions'] = \payment\TerminalLib::acceptTransactions($eConfiguration['amap']);

	}

	/**
	 * Les deux refus de « Marquer payées », sur des adhésions passées par `fillCollection()` : une carte
	 * SumUp d'une AMAP reliée à SumUp, puis une cotisation qui ne se marque plus payée d'ici.
	 */
	public static function validatePay(\Collection $cMembership): void {

		$cMembership->validate('acceptPaySumup', onFail: fn() => throw new \FailAction('amap\Membership::payCollectionSumup'));
		$cMembership->validate('acceptPay', onFail: fn() => throw new \FailAction('amap\Membership::payCollection'));

	}

	/**
	 * « Réglée » du panneau d'enregistrement, après le COMMIT : les adhésions que le bureau vient
	 * d'enregistrer se marquent payées comme par « Marquer payées ». Elles se relisent, leur vente et
	 * son règlement attendu n'existant qu'en base (`create()`). Les étapes `paid.*` et `method.*` ont
	 * refusé d'avance ce que `validatePay()` refuserait : un refus n'y vient que d'un geste fait entre
	 * l'enregistrement et cette relecture, et l'adhésion reste enregistrée, sa cotisation à encaisser.
	 */
	public static function payCreated(\Collection $cMembership): void {

		$cMembership = Membership::model()
			->select(Membership::getSelection())
			->whereId('IN', $cMembership->getIds())
			->getCollection();

		self::fillCollection($cMembership);
		self::validatePay($cMembership);

		self::payCollection($cMembership);

	}

	/**
	 * « Marquer payées » : chaque cotisation se règle comme par le pointage d'une vente seule
	 * (`PaymentPageLib::doUpdatePaymentStatusCollection()`), sous le moyen que `getPayMethod()` a pesé
	 * avant la première écriture. Une vente qui n'attendait aucun règlement reçoit d'abord celui du
	 * moyen annoncé à l'adhésion. Une carte SumUp d'une AMAP reliée à SumUp n'arrive pas jusqu'ici
	 * (`Membership::acceptPaySumup()`) : sa transaction se cherche depuis la vente.
	 *
	 * Les refus de `validatePay()` se rejugent sous les verrous de `lockDue()` : un second envoi du même
	 * lot, un double clic par exemple, attend le premier et trouve ses cotisations réglées, au lieu de
	 * poser un second règlement sur chaque vente.
	 */
	public static function payCollection(\Collection $cMembership): void {

		Membership::model()->beginTransaction();

			$cMembershipLocked = self::lockDue($cMembership);

			// Chaque refus tombe avant la première écriture : `commit()` referme la transaction et lâche
			// les verrous, et `rollBack()` viderait la pile de l'appelant.
			if($cMembershipLocked->contains(fn(Membership $eMembership) => $eMembership->acceptPaySumup() === FALSE)) {
				Membership::model()->commit();
				throw new \FailAction('amap\Membership::payCollectionSumup');
			}

			if(
				$cMembershipLocked->count() !== $cMembership->count() or
				$cMembershipLocked->contains(fn(Membership $eMembership) => $eMembership->acceptPay() === FALSE)
			) {
				Membership::model()->commit();
				throw new \FailAction('amap\Membership::payCollection');
			}

			$cSale = self::getSalesByCollection($cMembershipLocked);

			foreach($cMembershipLocked as $eMembership) {

				$eSale = $cSale[$eMembership['sale']['id']];
				$eMethod = $eMembership->getPayMethod();

				if($eMembership->getSalePaymentNotPaid()->empty()) {
					\payment\PaymentTransactionLib::updateNotPaidMethod($eSale, $eMethod);
				}

				self::pay($eSale);

			}

		Membership::model()->commit();

	}

	/**
	 * Les ventes des cotisations verrouillées, puis les cotisations encore dues relues derrière elles
	 * (`whereDue()`) et passées par `fillCollection()`. Le verrou des ventes est la première lecture de
	 * la transaction : la relecture qui suit voit donc ce qu'un envoi concurrent vient de valider, alors
	 * qu'une lecture de l'adhésion verrouillée d'abord jugerait sa vente sur l'instantané pris avant
	 * l'attente.
	 */
	private static function lockDue(\Collection $cMembership): \Collection {

		\selling\Sale::model()
			->select('id')
			->whereId('IN', $cMembership->getColumnCollection('sale')->getIds())
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection();

		$cMembershipLocked = self::whereDue(new MembershipModel())
			->select(Membership::getSelection())
			->whereId('IN', $cMembership->getIds())
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		self::fillCollection($cMembershipLocked);

		return $cMembershipLocked;

	}

	/**
	 * Les ventes des cotisations, relues par la sélection de `selling` : c'est elle qui dit ce que le
	 * règlement d'une vente lit, comme pour l'annulation (`getSaleCanceled()`).
	 */
	private static function getSalesByCollection(\Collection $cMembership): \Collection {

		return \selling\SaleLib::getByIds($cMembership->getColumnCollection('sale')->getIds(), index: 'id');

	}

	/** Le moyen posté, construit sur chaque adhésion : l'étape `method.accepted` le borne aux moyens de l'AMAP. */
	public static function buildMethodCollection(\Collection $cMembership, array $input): void {

		foreach($cMembership as $eMembership) {
			$eMembership->build(['method'], $input);
		}

	}

	/**
	 * « Changer le moyen de règlement » : le moyen construit sur chaque adhésion (`method.accepted`)
	 * devient le règlement attendu de sa vente, sous la règle d'une vente seule
	 * (`PaymentPageLib::doUpdatePaymentNotPaidCollection()`), et le moyen annoncé de l'adhésion, que la
	 * page affiche avec le tarif. `acceptUpdateMethod()` se rejuge sous les verrous de `lockDue()`.
	 */
	public static function updateMethodCollection(\Collection $cMembership): void {

		Membership::model()->beginTransaction();

			$cMembershipLocked = self::lockDue($cMembership);

			if(
				$cMembershipLocked->count() !== $cMembership->count() or
				$cMembershipLocked->contains(fn(Membership $eMembership) => $eMembership->acceptUpdateMethod() === FALSE)
			) {
				Membership::model()->commit();
				throw new \FailAction('amap\Membership::updateMethodCollection');
			}

			$cSale = self::getSalesByCollection($cMembershipLocked);

			foreach($cMembership as $eMembership) {

				$eMembership->expects(['sale', 'method', 'eConfiguration' => ['cMethodAccepted']]);

				// `build()` ne pose que l'identifiant du moyen, que l'étape `accepted` a trouvé parmi les
				// moyens chargés : c'est d'eux que la vente lit l'état et la clé du moyen.
				$eMethod = $eMembership['eConfiguration']['cMethodAccepted'][$eMembership['method']['id']];

				\payment\PaymentTransactionLib::updateNotPaidMethod($cSale[$eMembership['sale']['id']], $eMethod);

				parent::update($eMembership, ['method']);

			}

		Membership::model()->commit();

	}

	/**
	 * Un moyen que l'AMAP a retiré depuis la demande, ou qui ne se pointe pas à la main, laisse le
	 * bureau le choisir au pointage.
	 */
	private static function getAnnouncedMethod(Membership $e): \payment\Method {

		$e->expects(['method']);

		if($e['method']->empty()) {
			return new \payment\Method();
		}

		$eMethod = \payment\MethodLib::getById($e['method']['id'], ['id', 'fqn', 'name', 'status']);

		return $eMethod->acceptManualUpdate() ? $eMethod : new \payment\Method();

	}

	private static function buildSale(Membership $e): \selling\Sale {

		$eStructure = $e['amap'];
		$eProduct = \product\ProductLib::getById($e['eConfiguration']['membershipProduct']['id'], \product\Product::getSelection());

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'customer' => $e['customer'],
			'profile' => \selling\Sale::SALE,
		]);

		$fw = new \FailWatch();

		$eSale->build(\selling\SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $e['customer']['id'],
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => \selling\Sale::DELIVERED,
		], new \PropertyList('create'));

		$fw->validate();

		$eSale['cItemCreate'] = new \Collection([
			new \selling\Item([
				'sale' => $eSale,
				'structure' => $eStructure,
				'name' => $eProduct['name'],
				'product' => $eProduct,
				'unitPrice' => $e['amount'],
				'unitPriceInitial' => NULL,
				'number' => 1,
				'vatRate' => \product\ProductSetting::getVatRate($eStructure, $eProduct['vat']),
				'organic' => \selling\Item::NO,
				'qualities' => new \Set(),
				'locked' => \selling\Item::PRICE,
				'packaging' => NULL,
			])
		]);

		return $eSale;

	}

	/**
	 * Le règlement que `updateNotPaidMethod()` a posé à la place de celui de `SaleLib::create()` se marque payé comme
	 * par « Marquer payé » : une carte SumUp d'une structure reliée à SumUp cherche sa transaction (`searchPaid()`),
	 * hors de la transaction SQL de l'adhésion. Sans transaction trouvée, l'adhésion reste enregistrée et sa carte à
	 * payer.
	 */
	private static function pay(\selling\Sale $eSale): void {

		$transaction = \payment\PaymentTransactionLib::searchPaid($eSale);

		if($transaction !== NULL) {
			\payment\PaymentTransactionLib::updatePaid($eSale, $transaction);
		}

	}

	/**
	 * ⚠️ La ligne de la vente se construit avant la transaction, comme la vente dans `create()` : un
	 * refus de son `build()` lève la `FailAction` avant toute écriture, et un `return` posé dans la
	 * transaction ouverte laisserait le compteur à 1 sans jamais émettre le COMMIT.
	 */
	public static function update(Membership $e, array $properties): void {

		$e->expects(['sale', 'status', 'endAt']);

		if(
			in_array('endAt', $properties) and
			$e['status'] === Membership::VALID and
			$e['endAt'] < \Clock::date()
		) {
			$e['status'] = Membership::EXPIRED;
			$properties[] = 'status';
		}

		$eItem = in_array('amount', $properties) ? self::buildSaleItem($e) : new \selling\Item();

		Membership::model()->beginTransaction();

			parent::update($e, $properties);

			if($eItem->notEmpty()) {
				// `preparePricing()` ajoute `price` lui-même, et c'est cet ajout qui fait recalculer la vente.
				\selling\ItemLib::update($eItem, ['unitPrice']);
			}

		Membership::model()->commit();

	}

	/**
	 * Supprimer une adhésion la passe `CANCELED` et la laisse en base (décision du 23/09) : sa vente et la
	 * demande du formulaire qui la portent continuent de la désigner, et les trois lecteurs de l'écran
	 * l'écartent déjà. Le précédent est `ProductLib::delete()`. Ni la demande ni le client ne sont
	 * écrits.
	 *
	 * ⚠️ La vente à annuler se juge avant la transaction : son refus lève la `FailAction` avant toute
	 * écriture, et un `return` dans la transaction ouverte n'en validerait jamais le COMMIT.
	 */
	public static function delete(Membership $e): void {

		$e->expects(['status', 'sale']);

		$fw = new \FailWatch();

		$eSale = self::getSaleCanceled($e);

		$fw->validate();

		Membership::model()->beginTransaction();

			// La vente d'abord : elle se verrouille et relit l'attente au TPE avant de répondre, et une adhésion ne passe pas
			// annulée quand sa vente refuse de l'être
			if(
				$eSale->notEmpty() and
				\selling\SaleLib::updatePreparationStatus($eSale, \selling\Sale::CANCELED) === FALSE
			) {
				Membership::model()->commit();
				return;
			}

			$e['status'] = Membership::CANCELED;

			parent::update($e, ['status']);

		Membership::model()->commit();

	}

	/**
	 * La vente de cotisation s'annule avec l'adhésion, par le geste de l'écran des ventes
	 * (`selling/page/sale.p.php`, `doUpdateCanceledCollection`), et ne se supprime jamais :
	 * `SaleLib::delete()` refuse sans rien dire toute vente livrée. Décision prise sous mandat
	 * (Q3 de l'architecte), à valider parce qu'elle sort la vente de la comptabilité du
	 * mois où elle est née. Retirer cette méthode, ses deux usages et la clé `Membership::saleClosed`
	 * rend la vente à l'écran des ventes.
	 *
	 * Une vente close refuse l'annulation, et l'adhésion la suppression. Une vente dont un règlement
	 * attend au TPE de même, tant que la carte peut encore la payer (D7 du chantier sumup).
	 */
	private static function getSaleCanceled(Membership $e): \selling\Sale {

		if($e->hasSaleToCancel() === FALSE) {
			return new \selling\Sale();
		}

		// La vente repart dans `SaleLib::update()`, qui la recalcule quand elle est sécurisée : c'est
		// `selling` qui dit ce que ce calcul lit, et la vente se relit donc par sa propre sélection.
		$eSale = \selling\SaleLib::getById($e['sale']['id']);

		if($eSale->acceptStatusCanceled() === FALSE) {
			Membership::fail('saleClosed');
		} else if(\payment\TerminalLib::isSentBySale($eSale)) {
			Membership::fail('saleReaderCheckout');
		}

		return $eSale;

	}

	private static function buildSaleItem(Membership $e): \selling\Item {

		$eItem = \selling\ItemLib::getBySale($e['sale'])->first();

		if($eItem === NULL) {
			return new \selling\Item();
		}

		$fw = new \FailWatch();

		$eItem->build(['unitPrice'], ['unitPrice' => $e['amount']]);

		$fw->validate();

		return $eItem;

	}

	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		Membership::model()
			->whereCustomer($eCustomerFrom)
			->whereAmap($eCustomerFrom['structure'])
			->update(['customer' => $eCustomerTo]);

	}

	/**
	 * La relance avant l'échéance, une fois par adhésion. Une adhésion saisie dans sa fenêtre de
	 * relance n'est jamais relancée, et un adhérent sans e-mail ou retiré est passé sans rien écrire :
	 * la relance part la nuit suivante si l'e-mail est ajouté entre-temps.
	 */
	public static function remind(): int {

		$selection = Configuration::getSelection();

		$cConfiguration = Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'features', 'emailMembershipDays', 'cMembershipPrice' => $selection['cMembershipPrice'], 'membershipPriceFrom' => $selection['membershipPriceFrom'], 'membershipPriceTo' => $selection['membershipPriceTo']])
			->whereEmailMembership(TRUE)
			->getCollection()
			// Une AMAP fermée ne prend plus d'adhésion : la relancer inviterait à un renouvellement
			// qu'elle refusera.
			->find(fn(Configuration $eConfiguration) => (
				$eConfiguration->hasFeature('membership') and
				$eConfiguration['amap']['status'] === \structure\Structure::ACTIVE
			));

		$sent = 0;

		foreach($cConfiguration as $eConfiguration) {
			$sent += self::remindByAmap($eConfiguration);
		}

		return $sent;

	}

	/**
	 * La relance d'une seule AMAP, que `remind()` joue pour chacune. Appelée seule, elle n'écrit que
	 * sur les adhésions de cette AMAP : c'est ce qui permet de la jouer sous une horloge réglée.
	 */
	public static function remindByAmap(Configuration $eConfiguration): int {

		$sent = 0;

		$eCustomize = \mail\CustomizeLib::getByType($eConfiguration['amap'], Membership::CUSTOMIZE_RENEW);

		foreach(self::getRemindable($eConfiguration) as $eMembership) {

			$eMembership['eConfiguration'] = $eConfiguration;

			if(
				$eMembership['customer']['email'] === NULL or
				$eMembership['customer']['status'] !== \selling\Customer::ACTIVE
			) {
				continue;
			}

			new \mail\SendLib()
				->setStructure($eConfiguration['amap'])
				->setCustomer($eMembership['customer'])
				->setFromName($eConfiguration['amap']['name'])
				->setTo($eMembership['customer']['email'])
				->setReplyTo($eConfiguration['amap']['legalEmail'])
				->setContent(...MembershipUi::getRenewMail($eMembership, $eCustomize))
				->send();

			$eMembership['renewEmailedAt'] = \Clock::datetime();

			Membership::model()
				->select(['renewEmailedAt'])
				->update($eMembership);

			$sent++;

		}

		return $sent;

	}

	/**
	 * Les adhésions valides d'une AMAP dont la fenêtre de relance est ouverte, jamais relancées,
	 * saisies avant l'ouverture de leur fenêtre et qu'aucune adhésion plus longue du même adhérent ne suit
	 * (`whereRenewable()`).
	 */
	public static function getRemindable(Configuration $eConfiguration): \Collection {

		$days = $eConfiguration['emailMembershipDays'];

		return self::whereRenewable(Membership::model(), $eConfiguration)
			->select([
				'id', 'endAt',
				'customer' => ['name', 'email', 'status']
			])
			->whereAmap($eConfiguration['amap'])
			->whereRenewEmailedAt(NULL)
			->where('m1.createdAt < DATE_SUB(m1.endAt, INTERVAL '.$days.' DAY)')
			->getCollection();

	}

	/**
	 * Une adhésion qui arrive à son terme : valide, finie avant la fin de la fenêtre de relance
	 * (`emailMembershipDays`), et qu'aucune adhésion plus longue du même adhérent ne suit. La seule
	 * écriture de la règle : la relance (`getRemindable()`) et le renouvellement par le bureau
	 * (`fillRenewable()`) passent par elle.
	 *
	 * ⚠️ La sous-requête part de `new MembershipModel()` : elle cite le module de la requête qui la
	 * contient, et le singleton `Membership::model()` se viderait de ses propres conditions.
	 */
	private static function whereRenewable(MembershipModel $mMembership, Configuration $eConfiguration): MembershipModel {

		$mMembershipNext = new MembershipModel()
			->where('s1.customer', new \Sql('m1.customer'))
			->where('s1.status', Membership::VALID)
			->where('s1.endAt', '>', new \Sql('m1.endAt'));

		return $mMembership
			->whereStatus(Membership::VALID)
			->whereEndAt('<=', date('Y-m-d', strtotime(\Clock::date().' + '.$eConfiguration['emailMembershipDays'].' days')))
			->where('NOT '.$mMembershipNext->existsSql());

	}

	/** `renewable` sur chaque adhésion de la liste, en une requête (`whereRenewable()`). */
	public static function fillRenewable(Configuration $eConfiguration, \Collection $cMembership): void {

		if($cMembership->empty()) {
			return;
		}

		$renewable = self::whereRenewable(new MembershipModel(), $eConfiguration)
			->select('id')
			->whereId('IN', $cMembership->getIds())
			->getColumn('id');

		foreach($cMembership as $eMembership) {
			$eMembership['renewable'] = in_array($eMembership['id'], $renewable, TRUE);
		}

	}

	/**
	 * Les e-mails de l'AMAP que la structure personnalise, déclarés au registre de `base/mail` par
	 * `amap/lib/Mail.o.php`. L'aperçu porte sur la dernière adhésion, ou sur une adhésion jamais écrite.
	 */
	public static function getCustomizeTypes(): array {

		return [
			Membership::CUSTOMIZE_RENEW => [
				'variables' => ['customer', 'structure', 'endDate', 'amount'],
				'blocks' => ['membership'],
				'accept' => fn(\structure\Structure $eStructure): bool => (
					$eStructure->conf(Configuration::class)->notEmpty() and
					$eStructure->conf(Configuration::class)->hasFeature('membership')
				),
				'example' => fn(\structure\Structure $eStructure): Membership => self::getRenewExample($eStructure),
				'ui' => MembershipUi::class
			]
		];

	}

	public static function getRenewExample(\structure\Structure $eStructure): Membership {

		// L'e-mail lit l'AMAP entière sur sa configuration (nom, logo, signature), que la configuration
		// mémorisée par la structure ne porte qu'en id : la copie évite de la modifier pour tous.
		$eConfiguration = clone $eStructure->conf(Configuration::class);
		$eConfiguration['amap'] = $eStructure;

		$eMembership = Membership::model()
			->select(['id', 'endAt', 'customer' => ['name']])
			->whereAmap($eStructure)
			->sort(['id' => SORT_DESC])
			->get();

		if($eMembership->empty()) {
			$eMembership = new Membership([
				'endAt' => self::getDefaultEndAt($eConfiguration, \Clock::date()),
				'customer' => new \selling\Customer()
			]);
		}

		$eMembership['eConfiguration'] = $eConfiguration;

		return $eMembership;

	}

	public static function expire(): int {
		return self::expireFrom(Membership::model());
	}

	/** L'expiration d'une seule AMAP, pour la même raison que `remindByAmap()`. */
	public static function expireByAmap(\structure\Structure $eStructureAmap): int {

		$eStructureAmap->expects(['id']);

		return self::expireFrom(Membership::model()->whereAmap($eStructureAmap));
	}

	private static function expireFrom(MembershipModel $mMembership): int {

		// Écriture de masse : un tableau de valeurs, car un élément porteur d'un id réduirait la
		// portée de l'UPDATE à sa seule ligne (`Module::getUpdateCondition()`).
		return $mMembership
			->whereStatus(Membership::VALID)
			->whereEndAt('<', \Clock::date())
			->update([
				'status' => Membership::EXPIRED
			]);

	}

}
?>
