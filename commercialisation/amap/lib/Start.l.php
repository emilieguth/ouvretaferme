<?php
namespace amap;

/**
 * Le démarrage de base d'une AMAP : six étapes, chacune lue sur la donnée (planche C7, règles de
 * l'architecte). Seul le report est enregistré, celui des deux étapes que le bureau peut remettre à
 * plus tard (`Configuration::START_POSTPONABLE`) : ce qui est fait ne l'est jamais, et un point de
 * retrait archivé rouvre le lieu, ce qui est exact.
 */
class StartLib {

	/**
	 * Ce que le bloc de l'accueil lit pour dire où en est la mise en route : les comptes, l'état de
	 * chaque étape, les étapes remises et celle qui s'ouvre, ou `NULL` quand la mise en route est faite
	 * (`isDone()`). Les rôles passent par leur id et les formulaires des étapes par leurs valeurs : un
	 * bloc ne rend que des scalaires et des tableaux, parce que le socle peut mettre ce qu'il rend au
	 * cache (`base/dashboard/CLAUDE.md`, « Ajouter un bloc »).
	 *
	 * Le formulaire des dates ne se prépare que pour une étape à faire dont rien ne manque : sinon la
	 * rangée dit ce qui manque (`seasonMissing`), et le calendrier n'a pas de jour où tomber. Le nom
	 * proposé au site ne se lit que tant que l'AMAP n'en a aucun.
	 *
	 * @return ?array{counts: array, done: array, distributionsReady: bool, postponed: string[], open: ?string, roleAdmin: int, roleProducer: int, collection: ?array, websiteName: ?string}
	 */
	public static function getByAmap(\structure\Structure $eStructure): ?array {

		$eStructure->expects(['id']);

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$counts = self::getCounts($eStructure, $eConfiguration);
		$done = self::getDone($counts);

		if(self::isDone($done, $eConfiguration['startPostponed'])) {
			return NULL;
		}

		return [
			'counts' => $counts,
			'done' => $done,
			'distributionsReady' => self::isDistributionsReady($counts),
			'postponed' => $eConfiguration['startPostponed'],
			'open' => self::getOpen($done, $eConfiguration['startPostponed'], $counts),
			'roleAdmin' => \structure\RoleLib::getOne($eStructure, 'admin')['id'],
			'roleProducer' => \structure\RoleLib::getOne($eStructure, 'producer')['id'],
			'collection' => ($done['distributions'] === FALSE and $counts['seasonMissing'] === NULL) ? self::getCollection($eStructure, $eConfiguration) : NULL,
			'websiteName' => ($counts['website'] === NULL) ? \website\WebsiteLib::getNameProposed($eStructure) : NULL,
		];

	}

	/**
	 * Si les pastilles d'aide des écrans d'une AMAP paraissent (`HelpUi::getButton()`) : sous le drapeau
	 * de l'AMAP, comme les autres liens du package vers l'aide, et pendant ses trois premiers mois
	 * (décidé le 2026-12-07). Les leçons restent en ligne ensuite, seule la pastille s'éteint, sans
	 * réglage. La date est celle de la structure, que rien ne réécrit : une AMAP naît AMAP.
	 */
	public static function hasHelp(\structure\Structure $eStructureAmap): bool {

		$eStructureAmap->expects(['createdAt']);

		if(AmapSetting::isEnabled(\user\ConnectionLib::getOnline()) === FALSE) {
			return FALSE;
		}

		return (\Clock::date() < self::getHelpEnd($eStructureAmap['createdAt']));

	}

	/**
	 * Le jour où les pastilles s'éteignent, trois mois après la création, de date à date. Une AMAP née un
	 * jour que le troisième mois n'a pas (un 30 novembre) s'arrête au dernier jour de ce mois, et non au
	 * début du suivant comme le ferait `+3 months`.
	 */
	public static function getHelpEnd(string $createdAt): string {

		$created = new \DateTimeImmutable(substr($createdAt, 0, 10));
		$month = $created->modify('first day of +3 months');

		return $month->format('Y-m-').sprintf('%02d', min((int)$created->format('j'), (int)$month->format('t')));

	}

	/**
	 * L'étape qui s'ouvre (décidé le 2026-11-23) : la première qui n'est ni faite, ni remise à plus
	 * tard, ni en attente de producteurs qui ont reçu leur invitation. Les autres se replient sur leur
	 * phrase ou leur état, et le chevron les rouvre. `NULL` quand il ne reste que des étapes remises ou
	 * en attente.
	 *
	 * @param string[] $postponed `Configuration::startPostponed`
	 */
	public static function getOpen(array $done, array $postponed, array $counts): ?string {

		// Lue à travers la déclaration, comme dans `isDone()`.
		$postponed = array_intersect($postponed, Configuration::START_POSTPONABLE);

		foreach($done as $key => $isDone) {

			if(
				$isDone or
				in_array($key, $postponed, TRUE) or
				($key === 'producer' and $counts['invitesProducer'] !== [])
			) {
				continue;
			}

			return $key;

		}

		return NULL;

	}

	/**
	 * Ce que « Poser les dates » propose dans l'étape, comme le panneau
	 * (`amap/distribution:createCollection`) : le point que chaque date neuve reçoit, le jour, la
	 * fermeture des commandes, et le calendrier de la période proposée. L'étape n'est à faire qu'avant
	 * la première date, donc la période part d'aujourd'hui (`DistributionLib::getCollectionStart()`).
	 *
	 * @return array{calendar: array, weekday: int, point: string, orderEndWeekday: int, orderEndDays: int, orderEndTime: string, window: bool, producers: int}
	 */
	protected static function getCollection(\structure\Structure $eStructure, Configuration $eConfiguration): array {

		$eShop = \shop\ShopLib::getByAmap($eStructure);
		$cPoint = DistributionLib::getCollectionPoints($eStructure);

		$periodStart = DistributionLib::getCollectionStart(NULL);

		ConfigurationLib::fillOrdersByDate($eConfiguration);

		return [
			'calendar' => DistributionLib::getCollectionCalendar($eConfiguration, $eShop, $cPoint, $periodStart, DistributionLib::getCollectionEnd($periodStart), Producer::W1, NULL),
			'weekday' => DistributionLib::getWeekday($eConfiguration),
			'point' => ConfigurationLib::getPointDefault($eConfiguration, $cPoint)['name'],
			'orderEndWeekday' => $eConfiguration->getOrderWeekday('orderEnd'),
			'orderEndDays' => $eConfiguration['orderEndDays'],
			'orderEndTime' => $eConfiguration['orderEndTime'],
			'window' => $eConfiguration->acceptUpdateWindow(),
			// La case « Prévenir les producteurs » ne se montre qu'à une AMAP qui en a à prévenir.
			'producers' => ProducerLib::getByAmap($eStructure, properties: ['id'])->count(),
		];

	}

	/**
	 * Ce que les étapes lisent. Ce qui manque pour poser des dates se juge sur la ligne de réglages
	 * que l'appelant a déjà chargée.
	 *
	 * Les invitations sont rendues en tableaux et non en collections : le tableau de bord sérialise ce
	 * que rend un bloc et refuse un objet (`DashboardLib::assertScalars()`).
	 *
	 * ⚠️ **Un seul fait pour le lieu et les distributions.** Les points se comptent sur la liste que
	 * `DistributionLib::getCollectionPoints()` rend, et cette même collection part dans
	 * `getCollectionMissing()` : une seconde lecture serait un second fait. La liste ne garde que les
	 * `PLACE`, donc compter ici tous les types ferait dire à l'étape du lieu qu'elle est faite pendant
	 * que celle des distributions annonce qu'il manque un point.
	 */
	public static function getCounts(\structure\Structure $eStructure, Configuration $eConfiguration): array {

		$eConfiguration->expects(['day']);

		$cPoint = DistributionLib::getCollectionPoints($eStructure);
		$eWebsite = \website\WebsiteLib::getByStructure($eStructure);

		return [
			'points' => $cPoint->count(),
			'seasonMissing' => DistributionLib::getCollectionMissing($cPoint, $eConfiguration),
			'distributions' => DistributionLib::countByAmap($eStructure),
			'producers' => ProducerLib::getCountsByAmap($eStructure)[Producer::ACTIVE],
			'admins' => \structure\MemberLib::countAdminsByStructure($eStructure),
			'adminInvites' => \structure\InviteLib::countAdminsByStructure($eStructure),
			'customers' => \selling\CustomerLib::getCountsByStructure($eStructure)[\selling\Customer::ACTIVE],
			'website' => $eWebsite->notEmpty() ? $eWebsite['eWebsiteDomain']['status'] : NULL,
			'invitesProducer' => self::getInvitesProducer($eStructure),
		];

	}

	/**
	 * Les invitations de producteurs que personne n'a encore utilisées, comme le compte du tableau de
	 * bord (`DashboardLib::getInvites()`), que l'étape « Les producteurs » lit sur l'accueil.
	 */
	public static function getInvitesProducer(\structure\Structure $eStructure): array {

		return \structure\InviteLib::getWaitingByRoleFqn($eStructure, 'producer')
			->makeArray(fn(\structure\Invite $eInvite) => [
				'email' => $eInvite['email'],
			]);

	}

	/**
	 * L'état de chaque étape, dans l'ordre du parcours (décidé le 2026-11-23) : le bureau monte l'AMAP,
	 * le lieu, les dates, son administration et son site, avant d'y faire entrer les producteurs et les
	 * adhérents, qui trouvent alors le site prêt.
	 *
	 * ⚠️ **Administration ne compte pas les membres.** Depuis ADM, un producteur est membre de
	 * l'AMAP sans l'administrer, et l'invitation d'un producteur est une invitation `MEMBER` : la
	 * règle des groupes (`members > 1 or invites > 0`) compterait l'étape faite pour une mauvaise
	 * raison. Seuls comptent un second administrateur, ou une invitation à l'être.
	 *
	 * ⚠️ **Le lieu se juge sur ses points, les distributions sur les dates posées.** Le lieu est fait
	 * avec un point de retrait actif. Les distributions sont faites dès qu'une date existe, passée ou
	 * annulée comprise, et le restent quand le dernier point est retiré (décidé le 2026-11-21). Le jour
	 * et la fenêtre de commande ne font pas l'étape, aucune distribution ne naissant sans eux.
	 *
	 * Le site est fait quand il est en ligne : un site hors ligne ne montre rien aux adhérents.
	 *
	 * @return array{place: bool, distributions: bool, admin: bool, website: bool, producer: bool, customer: bool}
	 */
	public static function getDone(array $counts): array {

		return [
			'place' => ($counts['points'] > 0),
			'distributions' => ($counts['distributions'] > 0),
			'admin' => ($counts['admins'] > 1 or $counts['adminInvites'] > 0),
			'website' => ($counts['website'] === \reference\WebsiteDomain::ACTIVE),
			'producer' => ($counts['producers'] > 0),
			'customer' => ($counts['customers'] > 0),
		];

	}

	/**
	 * Les distributions tournent : des dates sont posées et rien ne manque à la pose des suivantes.
	 * L'étape est faite dès la première date (`getDone()`), mais Paramètres laisse encore vider le jour :
	 * une AMAP qui a des dates lit alors le manque sur une rangée qui n'est pas cochée.
	 */
	public static function isDistributionsReady(array $counts): bool {
		return ($counts['distributions'] > 0 and $counts['seasonMissing'] === NULL);
	}

	/**
	 * Ce que Paramètres dit de chaque réglage qui suit la mise en route (`configuration.p.php`), dans
	 * l'ordre de `Configuration::FEATURES`.
	 *
	 * `charterMissing` : le formulaire demande la charte, allumée, et elle n'a ni texte ni PDF, donc la
	 * case n'est proposée à personne. Charte éteinte, rien ne manque : le bureau ne la veut pas.
	 *
	 * @return array{duties: array{active: bool, posts: int, places: int}, membership: array{active: bool, priceFrom: ?float, priceTo: ?float}, form: array{active: bool, capacity: ?int, charterMissing: bool}}
	 */
	public static function getSettings(Configuration $eConfiguration): array {

		$eConfiguration->expects(['features', 'duties', 'membershipPriceFrom', 'membershipPriceTo', 'formFields', 'formCapacity', 'charter']);

		return [
			'duties' => [
				'active' => $eConfiguration->hasFeature('duties'),
				'posts' => count($eConfiguration['duties']),
				'places' => array_sum(array_column($eConfiguration['duties'], 'places')),
			],
			'membership' => [
				'active' => $eConfiguration->hasFeature('membership'),
				'priceFrom' => $eConfiguration['membershipPriceFrom'],
				'priceTo' => $eConfiguration['membershipPriceTo'],
			],
			'form' => [
				'active' => $eConfiguration->hasFeature('form'),
				'capacity' => $eConfiguration['formCapacity'],
				'charterMissing' => (
					in_array(MembershipRequest::FIELD_CHARTER, $eConfiguration['formFields'], TRUE) and
					$eConfiguration->hasFeature('charter') and
					$eConfiguration->isCharterWritten() === FALSE
				),
			],
		];

	}

	/**
	 * La mise en route est faite quand chaque étape est faite ou remise à plus tard (décidé le
	 * 2026-11-23) : une AMAP tenue par une seule personne, ou sans site, le dit par « Plus tard ».
	 *
	 * L'état reste dérivé de la donnée : sur une AMAP en route dont le site repasse hors ligne, ou dont
	 * le second administrateur part, l'étape redevient à faire et le bloc revient, jusqu'à ce que « Plus
	 * tard » la remette.
	 *
	 * @param string[] $postponed `Configuration::startPostponed`
	 */
	public static function isDone(array $done, array $postponed): bool {

		// La liste se lit à travers la déclaration, comme `features` : une étape retirée de
		// `START_POSTPONABLE` après l'écriture de la ligne ne se tient plus pour remise.
		$postponed = array_intersect($postponed, Configuration::START_POSTPONABLE);

		foreach($done as $key => $isDone) {

			if($isDone === FALSE and in_array($key, $postponed, TRUE) === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * La mise en route du producteur dans chaque AMAP qu'il livre (décidé le 2026-11-20) : ses dates,
	 * puis son contrat. `start` sur chaque rattachement, `NULL` quand elle est finie ou
	 * qu'elle n'a pas lieu, sinon l'état de chaque étape et son dernier contrat, dont la carte dit le
	 * nom tant qu'il est en brouillon (`ContractLib::getLastByProducers()`).
	 *
	 * Elle finit à la première souscription signée sur l'un de ses contrats, et ne revient jamais :
	 * `signedAt` n'est jamais remis à vide (`SubscriptionLib::getSignedProducers()`). Un rattachement
	 * retiré, ou une AMAP fermée, n'ouvre plus rien de neuf (`Contract::acceptCreate()`) : rien ne s'y
	 * met en route.
	 *
	 * Chaque étape se juge seule sur la donnée, comme celles du bureau : un contrat publié reste fait si
	 * les dates partent ensuite, et l'étape des dates se rouvre. Les dates se lisent sur
	 * `eDistributionNext`, la prochaine date tenue, que la liste de ses AMAP lit avant d'appeler, et la
	 * carte de chaque AMAP dit la première qui reste à faire (`StartUi::getProducerState()`).
	 */
	public static function fillByProducers(\Collection $cProducer): void {

		$cProducer->expects(['status', 'amap' => ['status'], 'eDistributionNext']);

		$cProducerStarting = $cProducer->find(fn(Producer $eProducer) => (
			$eProducer['status'] === Producer::ACTIVE and
			$eProducer['amap']->active()
		));

		$signed = SubscriptionLib::getSignedProducers($cProducerStarting);

		$cProducerStarting = $cProducerStarting->find(fn(Producer $eProducer) => in_array($eProducer['id'], $signed, TRUE) === FALSE);

		$cContractLast = ContractLib::getLastByProducers($cProducerStarting);

		foreach($cProducer as $eProducer) {

			if($cProducerStarting->offsetExists($eProducer['id']) === FALSE) {
				$eProducer['start'] = NULL;
				continue;
			}

			$eContract = $cContractLast->offsetExists($eProducer['id']) ? $cContractLast[$eProducer['id']] : new Contract();

			$done = [
				'held' => $eProducer['eDistributionNext']->notEmpty(),
				'contract' => ($eContract->notEmpty() and $eContract['status'] === Contract::OPEN),
			];

			$eProducer['start'] = [
				'done' => $done,
				'eContract' => $eContract,
			];

		}

	}

}
?>
