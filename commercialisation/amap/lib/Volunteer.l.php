<?php
namespace amap;

/**
 * Les inscriptions aux postes de permanence : qui tient quoi, sur quelle distribution.
 *
 * Une ligne `amapVolunteer` ne porte ni `amap` ni `structure` : elle ne tient que le couple
 * (poste, adhérent). **La borne multi-tenant passe donc toujours par le poste ou par la fiche
 * d'adhérent**, jamais par la ligne elle-même. C'est la règle de lecture de ce Lib, et toutes les
 * requêtes qui partent de l'adhérent joignent le poste pour l'appliquer.
 */
class VolunteerLib extends VolunteerCrud {

	/** Combien de dates « Où il manque du monde » montre d'emblée ; les suivantes attendent son bouton. */
	public const OPEN_DISTRIBUTIONS = 5;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['customer'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return [];
	}

	public static function getNew(Duty $eDuty): Volunteer {

		return new Volunteer([
			'duty' => $eDuty
		]);

	}

	/**
	 * Les inscrits de plusieurs postes, un groupe par poste, tous servis : l'écran parcourt les postes
	 * et lit le groupe de chacun, y compris de ceux que personne ne tient. Un poste absent du résultat
	 * obligerait chaque lecteur à s'en garder.
	 *
	 * Une lecture pour toutes les dates : `DutyLib::applyStaffing()` la pose sur les dates à venir d'un
	 * coup, là où une lecture par poste en coûterait une par ligne d'écran.
	 *
	 * L'adresse voyage avec le nom : `DutyLib::remind()` écrit à chaque inscrit et lit la même pile que
	 * l'écran, une seconde lecture des mêmes lignes pour une colonne de plus n'étant pas un gain.
	 */
	public static function getByDuties(\Collection $cDuty): \Collection {

		$ccVolunteer = new \Collection();

		foreach($cDuty as $eDuty) {
			$ccVolunteer[$eDuty['id']] = new \Collection();
		}

		if($cDuty->empty()) {
			return $ccVolunteer;
		}

		$cVolunteer = Volunteer::model()
			->select([
				'id',
				'duty',
				'customer' => ['user', 'firstName', 'lastName', 'name', 'email', 'status'],
				'createdAt'
			])
			->whereDuty('IN', $cDuty)
			->getCollection();

		foreach($cVolunteer as $eVolunteer) {
			$ccVolunteer[$eVolunteer['duty']['id']][$eVolunteer['id']] = $eVolunteer;
		}

		foreach($ccVolunteer as $duty => $cVolunteerDuty) {
			$ccVolunteer[$duty] = $cVolunteerDuty->sort(['customer' => ['lastName']], natural: TRUE);
		}

		return $ccVolunteer;

	}

	/**
	 * Les inscrits d'un seul poste, tels que le panneau du poste les rend.
	 *
	 * ⚠️ Le poste est **reposé** sur chaque ligne au lieu d'être relu : `Volunteer::canWrite()` et
	 * `acceptWrite()` lisent la distribution, son AMAP et sa date de boutique, que le délégué chargé par
	 * sa clé étrangère ne porterait pas. L'appelant tient déjà le poste entier, le recharger sous chaque
	 * inscrit coûterait une requête par ligne pour la même valeur.
	 */
	public static function getByDuty(Duty $eDuty): \Collection {

		$eDuty->expects(['id', 'distribution' => ['amap', 'status', 'shopDate' => ['deliveryDate']]]);

		$cVolunteer = Volunteer::model()
			->select([
				'id',
				'customer' => ['user', 'firstName', 'lastName', 'name', 'status'],
				'createdAt'
			])
			->whereDuty($eDuty)
			->getCollection(NULL, NULL, 'id')
			->sort(['customer' => ['lastName']], natural: TRUE);

		foreach($cVolunteer as $eVolunteer) {
			$eVolunteer['duty'] = $eDuty;
		}

		return $cVolunteer;

	}

	/**
	 * Combien de personnes tiennent ce poste. Lu par `Duty::acceptDelete()`, qui ne peut pas se fier à
	 * ce que l'écran a posé : l'élément de `doDelete` vient du `getById()` par défaut de `ModulePage`.
	 */
	public static function countByDuty(Duty $eDuty): int {

		return Volunteer::model()
			->whereDuty($eDuty)
			->count();

	}

	/**
	 * Combien de permanences cette personne a tenues et combien il lui en reste, par fiche d'adhérent.
	 *
	 * Une seule lecture pour toutes les fiches, rangée ensuite en PHP : chaque fiche se compte sur sa
	 * propre période (`getPeriodsByCustomers()`), qu'aucune borne SQL commune ne dirait. La jointure
	 * borne la lecture à l'AMAP même si la liste de fiches venait d'ailleurs. Sans période donnée pour
	 * une fiche, le compte court sur toutes les dates de l'AMAP.
	 *
	 * Rend `[<id de fiche> => ['past' => n, 'upcoming' => n], …]`, toutes les fiches servies.
	 */
	public static function countByAmapAndCustomers(\structure\Structure $eStructureAmap, \Collection $cCustomer, array $periods = []): array {

		$eStructureAmap->expects(['id']);

		$counts = [];

		foreach($cCustomer as $eCustomer) {
			$counts[$eCustomer['id']] = ['past' => 0, 'upcoming' => 0];
		}

		if($cCustomer->empty()) {
			return $counts;
		}

		$today = \Clock::date();

		// `deliveryDate` est un alias de colonne jointe, posé à plat sur l'inscription.
		$cVolunteer = Volunteer::model()
			->select([
				'customer',
				'deliveryDate' => new \Sql('m4.deliveryDate')
			])
			->join(Duty::model(), 'm1.duty = m2.id')
			->join(Distribution::model(), 'm2.distribution = m3.id AND m3.amap = '.$eStructureAmap['id'].' AND m3.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm3.shopDate = m4.id')
			->where('m1.customer', 'IN', $cCustomer)
			->getCollection();

		foreach($cVolunteer as $eVolunteer) {

			$customer = $eVolunteer['customer']['id'];
			$deliveryDate = $eVolunteer['deliveryDate'];

			if(isset($periods[$customer]) and self::isInPeriod($deliveryDate, $periods[$customer]) === FALSE) {
				continue;
			}

			$counts[$customer][($deliveryDate < $today) ? 'past' : 'upcoming']++;

		}

		return $counts;

	}

	/**
	 * La période sur laquelle se comptent les permanences de chaque adhérent, indexée par fiche, toutes
	 * les fiches servies : `start`, `end` (nulle quand elle court sans fin), et `over`, vrai pour une
	 * adhésion échue, que les écrans disent au passé.
	 *
	 * C'est l'adhésion que retient la liste des adhérents (`MembershipLib::getRetainedByCustomers()`) :
	 * celle qui court aujourd'hui, sinon celle à venir qui finit le plus tard, sinon la dernière échue.
	 * Sans adhésion, dans une AMAP sans cotisation, ou pour l'invité d'un foyer, que l'adhésion du foyer
	 * couvre sans ligne à lui, ce sont les douze derniers mois et tout ce qui vient : la charte demande
	 * un nombre de permanences par an (arbitrages A1, A3 et A7 du 21/11).
	 *
	 * @return array<int, array{start: string, end: ?string, over: bool, membership: bool, startWithYear: bool, endWithYear: bool}>
	 */
	public static function getPeriodsByCustomers(Configuration $eConfiguration, \Collection $cCustomer): array {

		$cMembership = $eConfiguration->hasFeature('membership')
			? MembershipLib::getRetainedByCustomers($eConfiguration['amap'], $cCustomer)
			: new \Collection();

		$periods = [];

		foreach($cCustomer as $eCustomer) {
			$periods[$eCustomer['id']] = self::getPeriodByMembership($cMembership->offsetExists($eCustomer['id']) ? $cMembership[$eCustomer['id']] : new Membership());
		}

		return $periods;

	}

	/**
	 * La période que donne l'adhésion retenue d'une fiche, vide quand elle n'en a pas : la règle de
	 * `getPeriodsByCustomers()`, que la fiche du bureau applique à l'adhésion qu'elle a déjà lue
	 * (`MembershipLib::fillForCustomers()`) plutôt que de la relire.
	 *
	 * Une adhésion qui n'a pas commencé court dès aujourd'hui : une permanence prise avant son premier
	 * jour, sans adhésion qui coure, n'aurait sinon aucune place sur la page, ni dans la période ni après
	 * elle, et compterait pour personne.
	 *
	 * Les deux bornes portent leur drapeau d'année (`startWithYear`, `endWithYear`), sur la règle des dates
	 * de distribution (`DistributionLib::isOutsideYear()`) : l'écran les dit sans relire l'horloge.
	 */
	public static function getPeriodByMembership(Membership $eMembership): array {

		$today = \Clock::date();

		if($eMembership->notEmpty()) {

			$start = min($eMembership['startAt'], $today);

			return [
				'start' => $start,
				'end' => $eMembership['endAt'],
				'over' => ($eMembership['endAt'] < $today),
				'membership' => TRUE,
				'startWithYear' => DistributionLib::isOutsideYear($start, $today),
				'endWithYear' => DistributionLib::isOutsideYear($eMembership['endAt'], $today)
			];

		}

		$start = date('Y-m-d', strtotime($today.' + 1 day - 1 year'));

		return [
			'start' => $start,
			'end' => NULL,
			'over' => FALSE,
			'membership' => FALSE,
			'startWithYear' => DistributionLib::isOutsideYear($start, $today),
			'endWithYear' => FALSE
		];

	}

	/** La période d'un seul adhérent (`getPeriodsByCustomers()`). */
	public static function getPeriodByCustomer(Configuration $eConfiguration, \selling\Customer $eCustomer): array {
		return self::getPeriodsByCustomers($eConfiguration, new \Collection([$eCustomer['id'] => $eCustomer]))[$eCustomer['id']];
	}

	/** Si une date de distribution tombe dans la période. */
	public static function isInPeriod(string $date, array $period): bool {

		return (
			$date >= $period['start'] and
			($period['end'] === NULL or $date <= $period['end'])
		);

	}

	/**
	 * Ce qu'un adhérent tient dans son AMAP sur sa période (`getPeriodByCustomer()`), de la première date
	 * à la dernière : c'est le bloc compté de « Mes permanences ».
	 *
	 * La période est celle de l'adhésion, et non celle d'un contrat : une permanence se tient sans
	 * souscrire de contrat, et la borner à un contrat écarterait des permanences réellement tenues.
	 * C'est aussi la période sur laquelle le panneau du bureau et la fiche comptent : la liste et le
	 * compte disent la même chose.
	 */
	public static function getInPeriodByCustomer(Configuration $eConfiguration, \selling\Customer $eCustomer, array $period): \Collection {
		return self::getByCustomerAndDates($eConfiguration, $eCustomer, $period['start'], $period['end']);
	}

	/**
	 * Ce que l'adhérent tient après la fin de sa période, rien quand elle court sans fin : « Où il manque
	 * du monde » propose toutes les dates à venir, et le bureau inscrit sur toutes depuis son planning, donc
	 * un poste pris au-delà de l'adhésion doit se voir et se défaire sur la même page. Il ne compte pas
	 * contre la charte, qui se lit sur l'adhésion.
	 */
	public static function getAfterPeriodByCustomer(Configuration $eConfiguration, \selling\Customer $eCustomer, array $period): \Collection {

		if($period['end'] === NULL) {
			return new \Collection();
		}

		return self::getByCustomerAndDates($eConfiguration, $eCustomer, date('Y-m-d', strtotime($period['end'].' + 1 day')), NULL);

	}

	/**
	 * Les inscriptions d'un adhérent sur les distributions actives de son AMAP entre deux dates, la
	 * seconde ouverte quand elle est nulle, avec ce que « Mes permanences » écrit de chacune.
	 *
	 * Le tri se pose en SQL sur la table jointe : la date de distribution n'est pas une colonne de
	 * l'inscription, et une propriété déléguée part en requête séparée, sans alias dans celle-ci.
	 *
	 * `signupDeadline` accompagne chaque ligne parce que l'écran le dit en toutes lettres (« jusqu'au
	 * 28 sept. ») : il se déduit de la configuration et de la date, et se calcule donc ici, pas au
	 * moment de l'écrire. `signupOpen` dit si ce terme est encore devant, ce qui n'est pas la même
	 * question que le droit d'écrire : un membre du bureau adhérent de son AMAP se désinscrit après le
	 * terme, et l'écran ne doit pas lui promettre une échéance passée.
	 *
	 * `cVolunteerOther` porte les autres inscrits du même poste, que l'écran nomme sous « Avec » : une
	 * seule lecture pour toute la liste, là où une lecture par ligne en coûterait une par permanence.
	 *
	 * `days` compte des **jours de calendrier** et non des secondes : une distribution du jour même
	 * rend 0, et non un écart négatif de quelques heures que l'écran écrirait « dans -1 jour ».
	 */
	protected static function getByCustomerAndDates(Configuration $eConfiguration, \selling\Customer $eCustomer, string $start, ?string $end): \Collection {

		$dates = 'm4.deliveryDate >= '.\shop\Date::model()->format($start);

		if($end !== NULL) {
			$dates .= ' AND m4.deliveryDate <= '.\shop\Date::model()->format($end);
		}

		$cVolunteer = Volunteer::model()
			->select(Volunteer::getSelection())
			->join(Duty::model(), 'm1.duty = m2.id')
			->join(Distribution::model(), 'm2.distribution = m3.id AND m3.amap = '.$eConfiguration['amap']['id'].' AND m3.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm3.shopDate = m4.id AND '.$dates)
			->where('m1.customer', $eCustomer)
			->sort(new \Sql('m4.deliveryDate ASC, m2.id ASC'))
			->getCollection(NULL, NULL, 'id');

		$cDuty = $cVolunteer->getColumnCollection('duty');
		$ccVolunteer = self::getByDuties($cDuty);
		$today = \Clock::date();

		$cDistribution = $cDuty->getColumnCollection('distribution');

		DistributionLib::fillWithYear($cDistribution);
		DistributionLib::fillPoints($cDistribution);
		DutyLib::fillPoint($cDuty);

		foreach($cVolunteer as $eVolunteer) {

			$deliveryDate = $eVolunteer['duty']['distribution']['shopDate']['deliveryDate'];

			$eVolunteer['past'] = ($deliveryDate < $today);
			$eVolunteer['days'] = (int)round(\util\DateLib::interval($deliveryDate, $today) / 86400);
			$eVolunteer['signupDeadline'] = $eConfiguration->getSignupDeadline($deliveryDate);
			$eVolunteer['signupOpen'] = $eConfiguration->isSignupOpen($deliveryDate);
			$eVolunteer['cVolunteerOther'] = $ccVolunteer[$eVolunteer['duty']['id']]->find(
				fn(Volunteer $eVolunteerSame) => $eVolunteerSame->is($eVolunteer) === FALSE
			);

		}

		return $cVolunteer;

	}

	/**
	 * Les permanences de l'adhérent sur sa période, que l'onglet Permanences et la tuile du tableau de bord
	 * comptent de la même façon : la période, les postes qu'il y tient, le total que la charte demande et le
	 * compte (`countPeriod()`).
	 *
	 * Un adhérent que le bureau dispense ne doit rien à la charte : il se compte comme dans une AMAP qui ne
	 * fixe aucun nombre, et le compte le dit dispensé (`exempt`).
	 *
	 * @return array{0: array, 1: \Collection, 2: ?int, 3: array}
	 */
	public static function getPeriodForSpace(Configuration $eConfiguration, \selling\Customer $eCustomer): array {

		$period = self::getPeriodByCustomer($eConfiguration, $eCustomer);
		$cVolunteer = self::getInPeriodByCustomer($eConfiguration, $eCustomer, $period);
		$exempt = DutyExemptionLib::isExempt($eCustomer);
		$dutiesRequired = $exempt ? NULL : $eConfiguration->getDutiesRequired();

		$counts = self::countPeriod($cVolunteer, $dutiesRequired);
		$counts['exempt'] = $exempt;

		return [$period, $cVolunteer, $dutiesRequired, $counts];

	}

	/**
	 * Ce que l'écran de l'adhérent compte sur sa période : ce qu'il a tenu, ce qu'il lui reste.
	 *
	 * Le compte se dérive de la liste déjà lue plutôt que de `countByAmapAndCustomers()`, qui rendrait
	 * les deux mêmes nombres au prix de deux requêtes : c'est la même borne et le même partage, `past`
	 * étant posé par la lecture qui précède.
	 *
	 * `kept` réunit les deux : c'est ce que la charte compte contre son engagement, une permanence
	 * prévue valant une permanence faite. `reached` dit que l'engagement est tenu, et reste faux quand
	 * le collectif n'en fixe aucun. `exempt` ne se sait que de l'adhérent (`getPeriodForSpace()`).
	 */
	public static function countPeriod(\Collection $cVolunteer, ?int $dutiesRequired): array {

		$counts = ['past' => 0, 'upcoming' => 0];

		foreach($cVolunteer as $eVolunteer) {
			$counts[$eVolunteer['past'] ? 'past' : 'upcoming']++;
		}

		$counts['kept'] = $counts['past'] + $counts['upcoming'];
		$counts['reached'] = ($dutiesRequired !== NULL and $counts['kept'] >= $dutiesRequired);
		$counts['exempt'] = FALSE;

		return $counts;

	}

	/**
	 * La prochaine permanence de l'adhérent, celle que l'écran met en carte de tête : la première qui ne
	 * soit pas derrière lui, sur sa période puis après elle (`getAfterPeriodByCustomer()`), chaque liste
	 * étant déjà dans l'ordre des dates.
	 *
	 * La carte porte l'année comme sa ligne, celle d'une date qui ne tombe pas l'année en cours
	 * (`DistributionLib::fillWithYear()`) : son drapeau (`withYear`) se recopie.
	 */
	public static function getNext(\Collection $cVolunteer, \Collection $cVolunteerAfter): Volunteer {

		foreach([$cVolunteer, $cVolunteerAfter] as $cVolunteerList) {

			foreach($cVolunteerList as $eVolunteer) {

				if($eVolunteer['past'] === FALSE) {

					$eVolunteer['withYear'] = $eVolunteer['duty']['distribution']['withYear'];

					return $eVolunteer;

				}

			}

		}

		return new Volunteer();

	}

	/**
	 * Ce que l'accueil de l'AMAP écrit sous « Mes permanences » : les postes que l'adhérent tient sur
	 * les distributions à venir de cette AMAP, la plus proche en tête.
	 *
	 * Une seule lecture rend les deux réponses du bloc, la prochaine permanence et combien il y en a :
	 * les jointures qui bornent à l'AMAP et aux dates devant sont déjà celles qu'un compte
	 * demanderait, et porter deux colonnes de plus à travers elles ne coûte pas de requête.
	 *
	 * ⚠️ `dutyName` et `deliveryDate` sont des alias de colonnes jointes : ils atterrissent à plat sur
	 * l'inscription, jamais sous `duty` ni sous `shopDate`. La forme nestée rendrait les mêmes deux
	 * scalaires au prix de quatre requêtes, une propriété déléguée partant en requête séparée.
	 * `withYear` se pose donc à plat lui aussi : une date qui ne tombe pas l'année en cours porte son
	 * année, comme « Où il manque du monde » (`DistributionLib::isOutsideYear()`).
	 *
	 * Le poste, lui, se relit entier avec sa distribution, et seulement quand l'adhérent en tient un :
	 * le point où il se tient et ses heures se lisent sur les points de la date (`DutyLib::fillPoint()`),
	 * que l'accueil d'une AMAP de plusieurs points écrit à côté du nom du poste (G11-11).
	 */
	public static function getUpcomingByCustomer(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): \Collection {

		$cVolunteer = Volunteer::model()
			->select([
				'id',
				'duty',
				'dutyName' => new \Sql('m2.name'),
				'deliveryDate' => new \Sql('m4.deliveryDate')
			])
			->join(Duty::model(), 'm1.duty = m2.id')
			->join(Distribution::model(), 'm2.distribution = m3.id AND m3.amap = '.$eStructureAmap['id'].' AND m3.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm3.shopDate = m4.id AND m4.deliveryDate >= \''.\Clock::date().'\'')
			->where('m1.customer', $eCustomer)
			->sort(new \Sql('m4.deliveryDate ASC, m2.id ASC'))
			->getCollection();

		$today = \Clock::date();

		$cDuty = $cVolunteer->empty()
			? new \Collection()
			: Duty::model()
				->select(Duty::getSelection())
				->whereId('IN', $cVolunteer->getColumnCollection('duty'))
				->getCollection(NULL, NULL, 'id');

		DistributionLib::fillPoints($cDuty->getColumnCollection('distribution'));
		DutyLib::fillPoint($cDuty);

		foreach($cVolunteer as $eVolunteer) {
			$eVolunteer['duty'] = $cDuty[$eVolunteer['duty']['id']];
			$eVolunteer['withYear'] = DistributionLib::isOutsideYear($eVolunteer['deliveryDate'], $today);
		}

		return $cVolunteer;

	}

	/**
	 * Les permanences à venir que l'accueil d'un adhérent montre, aucune quand l'AMAP n'a pas allumé les
	 * permanences : un poste tenu avant l'extinction ne se montre plus nulle part. Elle prend la structure et non
	 * la configuration, parce que la bande de l'espace client l'appelle pour chaque AMAP du client, sans en avoir
	 * lu la configuration (`local/page/space.p.php`).
	 */
	public static function getUpcomingForHome(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): \Collection {

		if($eStructureAmap->conf(Configuration::class)->hasFeature('duties') === FALSE) {
			return new \Collection();
		}

		return self::getUpcomingByCustomer($eStructureAmap, $eCustomer);

	}

	/**
	 * Parmi les permanences à venir (`getUpcomingByCustomer()`), celles du jour d'une distribution : la bande de
	 * permanence de sa carte. Une distribution vide n'en a aucune.
	 */
	public static function findByDistribution(\Collection $cVolunteer, Distribution $eDistribution): \Collection {

		if($eDistribution->empty()) {
			return new \Collection();
		}

		return $cVolunteer->find(fn(Volunteer $eVolunteer) => $eVolunteer['deliveryDate'] === $eDistribution['shopDate']['deliveryDate']);

	}

	/**
	 * La prochaine permanence de chaque adhérent de la liste du bureau, une lecture pour toute la page.
	 *
	 * Indexée par adhérent, une ligne remplace la précédente (`ModuleModel::addToCollection()`) : le
	 * tri décroissant laisse donc à chacun la plus proche.
	 */
	public static function fillNextForCustomers(\structure\Structure $eStructureAmap, \Collection $cCustomer): void {

		$cVolunteer = $cCustomer->empty()
			? new \Collection()
			: Volunteer::model()
				->select([
					'customer',
					'duty' => ['name', 'distribution' => ['shopDate' => ['deliveryDate']]]
				])
				->join(Duty::model(), 'm1.duty = m2.id')
				->join(Distribution::model(), 'm2.distribution = m3.id AND m3.amap = '.$eStructureAmap['id'].' AND m3.status = '.Distribution::model()->format(Distribution::ACTIVE))
				->join(\shop\Date::model(), 'm3.shopDate = m4.id AND m4.deliveryDate >= \''.\Clock::date().'\'')
				->where('m1.customer', 'IN', $cCustomer)
				->sort(new \Sql('m4.deliveryDate DESC, m2.id DESC'))
				->getCollection(NULL, NULL, 'customer');

		DistributionLib::fillWithYear($cVolunteer->getColumnCollection('duty')->getColumnCollection('distribution'));

		foreach($cCustomer as $eCustomer) {
			$eCustomer['eVolunteerNext'] = $cVolunteer->offsetExists($eCustomer['id']) ? $cVolunteer[$eCustomer['id']] : new Volunteer();
		}

	}

	/**
	 * Les permanences d'un adhérent sur sa fiche, vue du bureau : celles à venir d'abord, la plus proche
	 * en tête, puis celles qu'il a tenues, la plus récente en tête. Le bureau cherche d'abord ce qui
	 * vient, et l'historique se lit à rebours.
	 */
	public static function getByAmapAndCustomer(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): \Collection {

		$eStructureAmap->expects(['id']);

		$cVolunteer = Volunteer::model()
			->select([
				'id',
				'duty' => ['name', 'distribution' => ['shopDate' => ['deliveryDate']]]
			])
			->join(Duty::model(), 'm1.duty = m2.id')
			->join(Distribution::model(), 'm2.distribution = m3.id AND m3.amap = '.$eStructureAmap['id'].' AND m3.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm3.shopDate = m4.id')
			->where('m1.customer', $eCustomer)
			->sort(new \Sql('m4.deliveryDate ASC, m2.id ASC'))
			->getCollection(NULL, NULL, 'id');

		$today = \Clock::date();

		DistributionLib::fillWithYear($cVolunteer->getColumnCollection('duty')->getColumnCollection('distribution'));

		foreach($cVolunteer as $eVolunteer) {
			$eVolunteer['past'] = ($eVolunteer['duty']['distribution']['shopDate']['deliveryDate'] < $today);
		}

		return $cVolunteer
			->find(fn(Volunteer $eVolunteer) => $eVolunteer['past'] === FALSE)
			->appendCollection($cVolunteer->find(fn(Volunteer $eVolunteer) => $eVolunteer['past'])->reverse(preserveKeys: TRUE));

	}

	/**
	 * Ce que « Où il manque du monde » propose à un adhérent : les postes des distributions à venir
	 * qu'il ne tient pas déjà et où il reste une place.
	 *
	 * La place restante se compte en PHP et non en SQL : l'écran a déjà les inscrits sous chaque poste
	 * pour les nommer, et un `HAVING COUNT(…)` relirait la même table pour la même réponse.
	 */
	public static function getOpenByCustomer(Configuration $eConfiguration, \selling\Customer $eCustomer): \Collection {

		$today = \Clock::date();

		$cDistribution = DutyLib::getStaffable(DistributionLib::getByAmap($eConfiguration['amap']), $today);

		DistributionLib::fillWithYear($cDistribution);

		$ccDuty = DutyLib::getByDistributions($cDistribution);

		DutyLib::applyStaffing($cDistribution, $ccDuty, self::getByDuties(DutyLib::flatten($ccDuty)));

		DistributionLib::fillPoints($cDistribution);

		$cDutyOpen = new \Collection();

		foreach($cDistribution as $eDistribution) {

			foreach($eDistribution['cDuty'] as $eDuty) {

				if($eDuty['free'] <= 0) {
					continue;
				}

				foreach($eDuty['cVolunteer'] as $eVolunteer) {

					if($eVolunteer['customer']->is($eCustomer)) {
						continue 2;
					}

				}

				$eDuty['distribution'] = $eDistribution;
				$eDuty['signupOpen'] = $eConfiguration->isSignupOpen($eDistribution['shopDate']['deliveryDate']);

				$cDutyOpen[$eDuty['id']] = $eDuty;

			}

		}

		return $cDutyOpen;

	}

	/**
	 * Ce que « Où il manque du monde » rend, dans l'ordre où il le rend : les postes ouverts, leurs dates
	 * avec l'absence du foyer (`SubscriptionDistributionLib::fillAbsent()`) et le nombre de celles qui
	 * attendent leur bouton, puis, dans une AMAP de plusieurs points, les points de l'adhérent en tête
	 * (`groupOpenByPoints()`). Rien hors inscription libre : l'adhérent ne peut rien prendre.
	 *
	 * La page des permanences et l'accueil le lisent ici l'un comme l'autre, pour que le poste que
	 * l'accueil propose soit celui que la page met en tête.
	 *
	 * @return array{\Collection, \Collection, int, \Collection}
	 */
	public static function getOpenListByCustomer(Configuration $eConfiguration, \selling\Customer $eCustomer, \Collection $cSubscription): array {

		$cDutyOpen = ($eConfiguration['dutyMode'] === Configuration::FREE)
			? self::getOpenByCustomer($eConfiguration, $eCustomer)
			: new \Collection();

		[$cDistributionOpen, $distributionsLater] = self::groupOpenByDistributions($cDutyOpen);

		SubscriptionDistributionLib::fillAbsent($cDistributionOpen, $cSubscription);

		$cPointOpen = self::groupOpenByPoints($cDistributionOpen, self::getPointsBySubscriptions($cSubscription));

		return [$cDutyOpen, $cDistributionOpen, $distributionsLater, $cPointOpen];

	}

	/**
	 * Le premier poste de « Où il manque du monde » dont les inscriptions ne sont pas closes, que l'accueil
	 * propose à l'adhérent (`getOpenListByCustomer()`) : rien un jour d'absence du foyer, et dans une AMAP
	 * de plusieurs points, ceux où il retire ses paniers d'abord. Le poste porte alors son point
	 * (`ePoint`), que la porte nomme. Vide sans permanences, en mode bureau et quand tout est assuré.
	 *
	 * Les souscriptions sont celles que lit la page des permanences
	 * (`SubscriptionLib::getRunningByAmapAndCustomer()`).
	 *
	 * Sa date porte l'année quand ce n'est pas l'année en cours, comme sur la page des permanences
	 * (`getOpenByCustomer()`).
	 */
	public static function getOpenNextForHome(Configuration $eConfiguration, \selling\Customer $eCustomer, \Collection $cSubscription): Duty {

		if($eConfiguration->hasFeature('duties') === FALSE) {
			return new Duty();
		}

		[, $cDistributionOpen, , $cPointOpen] = self::getOpenListByCustomer($eConfiguration, $eCustomer, $cSubscription);

		if($cPointOpen->empty()) {

			foreach($cDistributionOpen as $eDistribution) {

				if($eDistribution['absent']) {
					continue;
				}

				foreach($eDistribution['cDutyOpen'] as $eDuty) {

					if($eDuty['signupOpen']) {
						$eDuty['ePoint'] = new \shop\Point();
						return $eDuty;
					}

				}

			}

		} else {

			foreach($cPointOpen as $ePointOpen) {

				foreach($ePointOpen['cDutyOpen'] as $eDuty) {

					if($eDuty['signupOpen']) {
						$eDuty['ePoint'] = $ePointOpen;
						return $eDuty;
					}

				}

			}

		}

		return new Duty();

	}

	/**
	 * Ce que « Où il manque du monde » liste : les postes encore ouverts rangés sous leur date, chacun
	 * avec ses places libres (`free`), et les dates qui attendent « Voir les … distributions
	 * suivantes » (`later`), rendues avec leur nombre.
	 *
	 * La borne porte sur les **dates** et non sur les postes : couper au N-ième poste montrerait une
	 * date à moitié, et l'adhérent croirait qu'elle n'a pas d'autre poste à prendre.
	 *
	 * `cDutyOpen` et non `cDuty`, que `DutyLib::getByDistributions()` a déjà posé sur la même
	 * distribution avec tous ses postes : les deux listes ne disent pas la même chose, celle-ci ne
	 * gardant que ce que l'adhérent peut encore prendre.
	 */
	public static function groupOpenByDistributions(\Collection $cDutyOpen): array {

		$cDistribution = new \Collection();
		$later = 0;

		foreach($cDutyOpen as $eDuty) {

			$eDistribution = $eDuty['distribution'];

			if($cDistribution->offsetExists($eDistribution['id']) === FALSE) {

				$eDistribution['cDutyOpen'] = new \Collection();
				$eDistribution['later'] = ($cDistribution->count() >= self::OPEN_DISTRIBUTIONS);

				if($eDistribution['later']) {
					$later++;
				}

				$cDistribution[$eDistribution['id']] = $eDistribution;

			}

			$eDistribution['cDutyOpen'][$eDuty['id']] = $eDuty;

		}

		return [$cDistribution, $later];

	}

	/**
	 * « Où il manque du monde » d'une AMAP de plusieurs points (G11-11) : un point cloné par point des
	 * dates ouvertes, chacun portant ses postes (`cDutyOpen`) dans l'ordre des dates. Les points où
	 * l'adhérent retire ses paniers (`$points`, `getPointsBySubscriptions()`) passent devant, puis les
	 * autres dans l'ordre des dates ; un point sans poste ouvert ne se rend pas.
	 *
	 * Un poste se range au point où il se tient (`Duty::getPointAmong()`), et une date d'absence à
	 * aucun : elle tient au foyer et non à un point, l'écran la garde en tête.
	 *
	 * `later` dit qu'aucun des postes du point n'est sur l'une des premières dates : son intertitre
	 * attend alors « Voir les … distributions suivantes » avec ses lignes.
	 *
	 * L'intertitre donne les heures du point à sa première date ouverte (`slot`). Une date où une
	 * distribution pose un autre créneau marque ses postes de `slotRepeated`, et leur ligne redit
	 * l'heure : l'intertitre l'annoncerait faux pour ce jour-là.
	 *
	 * Rend une collection vide quand les dates ouvertes ne servent qu'un point : l'écran garde sa
	 * liste par date, celle d'une AMAP d'un seul point.
	 */
	public static function groupOpenByPoints(\Collection $cDistributionOpen, array $points): \Collection {

		$cPointAll = new \Collection();

		foreach($cDistributionOpen as $eDistribution) {

			foreach($eDistribution['cPoint'] as $ePoint) {
				$cPointAll[$ePoint['id']] = $ePoint;
			}

		}

		if($cPointAll->count() <= 1) {
			return new \Collection();
		}

		$cPointOpen = new \Collection();

		foreach([TRUE, FALSE] as $isCustomerPoint) {

			foreach($cPointAll as $ePoint) {

				if(in_array($ePoint['id'], $points, TRUE) === $isCustomerPoint) {

					$ePointOpen = clone $ePoint;
					$ePointOpen['cDutyOpen'] = new \Collection();
					$ePointOpen['later'] = TRUE;

					$cPointOpen[$ePoint['id']] = $ePointOpen;

				}

			}

		}

		foreach($cDistributionOpen as $eDistribution) {

			if($eDistribution['absent']) {
				continue;
			}

			foreach($eDistribution['cDutyOpen'] as $eDuty) {

				// Une date qui ne sert aucun point range ses postes au premier, comme le planning
				// (`DutyLib::applyPoints()`).
				$ePoint = $eDuty->getPointAmong($eDistribution['cPoint']);
				$ePointOpen = $ePoint->empty() ? $cPointOpen->first() : $cPointOpen[$ePoint['id']];

				$slot = $eDistribution->getPointSlot($ePointOpen);

				if($ePointOpen['cDutyOpen']->empty()) {
					$ePointOpen['slot'] = $slot;
				}

				$eDuty['slotRepeated'] = ($slot !== $ePointOpen['slot'] and $slot[0] !== NULL);

				$ePointOpen['cDutyOpen'][$eDuty['id']] = $eDuty;
				$ePointOpen['later'] = ($ePointOpen['later'] and $eDistribution['later']);

			}

		}

		return $cPointOpen->find(fn(\shop\Point $ePointOpen) => $ePointOpen['cDutyOpen']->notEmpty());

	}

	/**
	 * Les points de retrait où l'adhérent retire ses paniers, lus sur ses souscriptions en cours
	 * (`SubscriptionLib::getRunningByAmapAndCustomer()`) : ceux que « Où il manque du monde » lui
	 * montre d'abord.
	 */
	public static function getPointsBySubscriptions(\Collection $cSubscription): array {

		$points = [];

		foreach($cSubscription as $eSubscription) {

			if($eSubscription['shopPoint']->notEmpty()) {
				$points[] = $eSubscription['shopPoint']['id'];
			}

		}

		return array_values(array_unique($points));

	}

	/**
	 * Pose ce que `Volunteer::properties()` interroge : les fiches d'adhérent que cet acteur peut
	 * inscrire sur ce poste, indexées par identifiant, et celles qui le tiennent déjà, pour qu'un
	 * doublon soit nommé comme tel plutôt que refusé sous « pas adhérent ». Le POST est contournable.
	 *
	 * ⚠️ **C'est ici, et nulle part ailleurs, qu'un adhérent est borné à sa propre fiche.**
	 * `Volunteer::canCreate()` ne pèse pas la personne inscrite, qui n'arrive qu'à `build()` : sans
	 * cette réduction, l'inscription libre laisserait n'importe quel adhérent en inscrire un autre,
	 * voire le désinscrire en le réinscrivant ailleurs. `Customer::canPublic()` ne pèse que
	 * l'utilisateur connecté et non la structure, donc la liste est aussi la seule borne inter-AMAP.
	 *
	 * Modèle de `ReferentLib::prepareCreate()`, à une différence près : le geste vise une **fiche
	 * d'adhérent** et non un compte, donc une personne sans compte s'inscrit comme les autres : tenir
	 * une permanence ne demande pas de se connecter.
	 */
	public static function prepareCreate(Volunteer $e): void {

		$e->expects(['duty' => ['distribution' => ['amap']]]);

		$eStructureAmap = $e['duty']['distribution']['amap'];

		$mCustomer = \selling\Customer::model()
			->select(['id', 'firstName', 'lastName', 'name', 'status'])
			->whereStructure($eStructureAmap)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL);

		if($eStructureAmap->canManage() === FALSE) {
			$mCustomer->whereUser(\user\ConnectionLib::getOnline());
		}

		$cCustomerRegistrable = $mCustomer->getCollection(NULL, NULL, 'id');

		$e['registered'] = self::getCustomerIdsByDuty($e['duty']);

		foreach($e['registered'] as $customer) {
			$cCustomerRegistrable->offsetUnset($customer);
		}

		$e['cCustomerRegistrable'] = $cCustomerRegistrable;

	}

	public static function getCustomerIdsByDuty(Duty $eDuty): array {

		return Volunteer::model()
			->select(['customer'])
			->whereDuty($eDuty)
			->getCollection()
			->getColumnCollection('customer')
			->getIds();

	}

	/**
	 * Les adhérents que la complétion du panneau propose, du moins sollicité au plus sollicité : le
	 * bureau cherche qui n'a pas encore tenu de poste, jamais qui en a tenu le plus (H-8).
	 *
	 * ⚠️ La lecture n'emprunte pas `selling\CustomerLib::getByStructure()`, qui pagine par cent
	 * (`Customer.l.php`, `$number = 100`) : le plus grand collectif du parc porte 129 adhérents, et la
	 * complétion en perdrait une partie sans que rien ne le dise. Même raison que
	 * `ReferentLib::getDesignablesByProducer()`.
	 *
	 * Le compte de chacun se borne à sa période du jour, celle que lit « Mes permanences »
	 * (`getPeriodsByCustomers()`), et non à celle qui couvre la date du poste : la fiche, le panneau et
	 * l'adhérent disent le même chiffre (arbitrage A4 du 21/11). Sans engagement fixé par la charte
	 * (`$withPeriod`), le compte court sur toutes les dates. `volunteerOver` dit une adhésion échue. Le
	 * tri suit le compte affiché.
	 */
	public static function getRegistrablesByDuty(Duty $eDuty, string $query, bool $withPeriod): \Collection {

		$eDuty->expects(['id', 'distribution' => ['amap']]);

		$eStructureAmap = $eDuty['distribution']['amap'];
		$registered = self::getCustomerIdsByDuty($eDuty);

		$cCustomer = \selling\Customer::model()
			->select(['id', 'firstName', 'lastName', 'name', 'status'])
			->whereStructure($eStructureAmap)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->whereName('LIKE', '%'.$query.'%')
			->getCollection(NULL, NULL, 'id')
			->find(fn(\selling\Customer $eCustomer) => in_array($eCustomer['id'], $registered, TRUE) === FALSE);

		$periods = $withPeriod
			? self::getPeriodsByCustomers($eStructureAmap->conf(Configuration::class), $cCustomer)
			: [];

		$counts = self::countByAmapAndCustomers($eStructureAmap, $cCustomer, $periods);

		foreach($cCustomer as $eCustomer) {
			$eCustomer['volunteerPast'] = $counts[$eCustomer['id']]['past'];
			$eCustomer['volunteerUpcoming'] = $counts[$eCustomer['id']]['upcoming'];
			$eCustomer['volunteerOver'] = ($withPeriod and $periods[$eCustomer['id']]['over']);
			$eCustomer['volunteerSameDay'] = '';
		}

		// Les autres postes du jour sont ceux de la même distribution : `Distribution.shopDate` est
		// UNIQUE, donc une distribution est le jour, et non un moment du jour.
		foreach(self::getByDistributionAndCustomers($eDuty, $cCustomer) as $eVolunteerSameDay) {
			$cCustomer[$eVolunteerSameDay['customer']['id']]['volunteerSameDay'] = $eVolunteerSameDay['duty']['name'];
		}

		return $cCustomer->sort(fn(\selling\Customer $first, \selling\Customer $second) => (
			[$first['volunteerPast'] + $first['volunteerUpcoming'], mb_strtolower($first->getName())]
			<=>
			[$second['volunteerPast'] + $second['volunteerUpcoming'], mb_strtolower($second->getName())]
		));

	}

	/**
	 * Ce que ces adhérents tiennent déjà sur la même distribution, hors le poste visé : le panneau
	 * l'annote et éteint son raccourci, le produit continuant d'accepter deux postes le même jour.
	 */
	public static function getByDistributionAndCustomers(Duty $eDuty, \Collection $cCustomer): \Collection {

		if($cCustomer->empty()) {
			return new \Collection();
		}

		// La citation pose sa colonne : `getSql()` rend le SELECT de la requête telle qu'elle est posée,
		// et sans `select()` elle ne rend rien du tout, donc un `IN` qui n'appartient à personne.
		$mDuty = Duty::model()
			->select(['id'])
			->whereDistribution($eDuty['distribution'])
			->whereId('!=', $eDuty);

		return Volunteer::model()
			->select(['customer', 'duty' => ['name']])
			->whereCustomer('IN', $cCustomer)
			->whereDuty('IN', $mDuty->getSql())
			->getCollection();

	}

	/**
	 * Les permanences que ces adhérents tiennent sur ces distributions, un groupe par fiche : le panneau
	 * qui pose une absence le dit, l'absence ne touchant pas à l'inscription
	 * (`SubscriptionDistributionLib::absent()`).
	 *
	 * Le lecteur n'apprend que ce que `Volunteer::canRead()` lui ouvre : sa propre inscription, ou toutes
	 * s'il est du bureau ou référent. Le producteur et l'autre adhérent de la souscription ouvrent le même
	 * panneau sans être du collectif, et la permanence d'autrui ne leur est pas due.
	 *
	 * `signupDeadline` et `signupOpen` sont ceux de « Mes permanences » (`getInPeriodByCustomer()`), parce
	 * que le panneau reprend sa règle quand le bouton « Me désinscrire » ne s'y rend pas. `mine` dit si
	 * la fiche est celle du connecté, le panneau lui parlant à la deuxième personne, et ses permanences
	 * viennent en tête.
	 */
	public static function getByCustomersAndDistributions(Configuration $eConfiguration, \Collection $cCustomer, \Collection $cDistribution): \Collection {

		if(
			$cCustomer->empty() or
			$cDistribution->empty() or
			$eConfiguration->hasFeature('duties') === FALSE
		) {
			return new \Collection();
		}

		$cVolunteer = Volunteer::model()
			->select(Volunteer::getSelection())
			->join(Duty::model(), 'm1.duty = m2.id')
			->join(Distribution::model(), 'm2.distribution = m3.id AND m3.status = '.Distribution::model()->format(Distribution::ACTIVE))
			->join(\shop\Date::model(), 'm3.shopDate = m4.id')
			->where('m1.customer', 'IN', $cCustomer)
			->where('m2.distribution', 'IN', $cDistribution)
			->sort(new \Sql('m4.deliveryDate ASC, m2.id ASC'))
			->getCollection(NULL, NULL, 'id')
			->find(fn(Volunteer $eVolunteer) => $eVolunteer->canRead());

		DistributionLib::fillWithYear($cVolunteer->getColumnCollection('duty')->getColumnCollection('distribution'));

		$ccVolunteerMine = new \Collection();
		$ccVolunteerOther = new \Collection();

		foreach($cVolunteer as $eVolunteer) {

			$deliveryDate = $eVolunteer['duty']['distribution']['shopDate']['deliveryDate'];

			$eVolunteer['signupDeadline'] = $eConfiguration->getSignupDeadline($deliveryDate);
			$eVolunteer['signupOpen'] = $eConfiguration->isSignupOpen($deliveryDate);
			$eVolunteer['mine'] = $eVolunteer['customer']->canPublic();

			$ccVolunteerSide = $eVolunteer['mine'] ? $ccVolunteerMine : $ccVolunteerOther;
			$customerId = $eVolunteer['customer']['id'];

			if($ccVolunteerSide->offsetExists($customerId) === FALSE) {
				$ccVolunteerSide[$customerId] = new \Collection();
			}

			$ccVolunteerSide[$customerId][$eVolunteer['id']] = $eVolunteer;

		}

		return $ccVolunteerMine->appendCollection($ccVolunteerOther);

	}

	/**
	 * L'inscription, refusée quand le poste est complet.
	 *
	 * ⚠️ Le plafond est relu ici, et pas dans `acceptCreate()` ni dans une étape de `build()` : les deux
	 * s'exécutent avant l'écriture et hors transaction, donc aucun des deux ne ferme la course de deux
	 * adhérents sur la dernière place. Posé ici, le refus est aussi sur le chemin de l'API, qui appelle
	 * ce Lib puis teste `$fw->ko()` (`framework/core/Api.php:498-502`).
	 *
	 * Le doublon est rattrapé en base plutôt que relu : l'étape `duplicate` de `Volunteer::properties()`
	 * le nomme déjà sur le chemin du formulaire, et `UNIQUE (duty, customer)` tranche la course.
	 */
	public static function create(Volunteer $e): void {

		$e->expects(['duty', 'customer']);

		Volunteer::model()->beginTransaction();

			// Le plafond se relit derrière le verrou de la ligne du poste, qui sérialise ses candidats :
			// deux adhérents qui visent la dernière place comptent sinon la même place libre.
			$eDuty = Duty::model()
				->select(['places'])
				->whereId($e['duty'])
				->getForUpdate();

			// Pas de `return` avant le `commit()` : il laisserait le compteur de transactions à 1 et le
			// COMMIT ne partirait jamais.
			if($eDuty->empty()) {

				Volunteer::fail('duty.deleted');

			} else if(self::countByDuty($e['duty']) >= $eDuty['places']) {

				Volunteer::fail('customer.full', [$eDuty['places']]);

			} else {

				try {
					parent::create($e);
				} catch(\DuplicateException) {
					Volunteer::fail('customer.duplicate');
				}

			}

		Volunteer::model()->commit();

	}

	/**
	 * Les inscriptions ne survivent pas au poste qui les porte : appelée depuis `DutyLib::delete()`,
	 * l'ORM ne posant aucune contrainte étrangère et la ligne n'ayant rien pour être retrouvée ensuite.
	 *
	 * ⚠️ La suppression porte sa condition au lieu de lire puis de boucler sur `self::delete()`, contre
	 * la règle du CLAUDE.md. L'instantané de REPEATABLE READ s'ouvre au premier SELECT nu de la
	 * transaction, que l'appelant a déjà pu poser avant de prendre ses verrous (`DutyLib::
	 * synchronizeUpcoming()`) : aucune lecture faite ici ne peut voir une inscription née pendant
	 * l'attente du verrou, et elle resterait orpheline. Un `DELETE` lit la version courante, lui.
	 * Ce que la règle protège, ce sont les règles du module, et `amap/test/VolunteerDeleteSentinel.t.php`
	 * refuse qu'on en pose une dans `delete()` sans revenir ici : la suppression par condition ne peut
	 * donc pas en ignorer une en silence.
	 */
	public static function deleteByDuty(Duty $eDuty): void {

		Volunteer::model()->whereDuty($eDuty)->delete();

	}

	/**
	 * Le retrait d'une permanence part en annonce quand plus personne ne peut reprendre le poste en
	 * ligne : la règle de `notifyWithdrawal()`.
	 */
	public static function isWithdrawalAnnounced(Configuration $eConfiguration, string $deliveryDate): bool {

		return (
			$eConfiguration->notEmpty() and
			$eConfiguration->hasFeature('duties') and
			$deliveryDate >= \Clock::date() and
			$eConfiguration->isSignupOpen($deliveryDate) === FALSE
		);

	}

	/**
	 * Marque `announced` les permanences dont le retrait part en annonce (`notifyWithdrawal()`), pour
	 * que le panneau qui les libère le dise.
	 */
	public static function fillWithdrawalAnnounced(\structure\Structure $eStructureAmap, \Collection $cVolunteer): void {

		if($cVolunteer->empty()) {
			return;
		}

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		foreach($cVolunteer as $eVolunteer) {
			$eVolunteer['announced'] = self::isWithdrawalAnnounced($eConfiguration, $eVolunteer['deliveryDate']);
		}

	}

	/**
	 * L'annonce au collectif quand un désistement libère un poste que plus personne ne peut reprendre
	 * en ligne : un courriel au bureau, un à chaque adhérent joignable.
	 *
	 * Elle vit hors de `delete()`, et c'est une décision : deux des trois chemins de suppression
	 * devraient l'éteindre. `deleteByDuty()` retire un poste entier, ce qui est le report du bureau et
	 * non un désistement, et `updateCustomer()` dédoublonne deux fiches fusionnées **sous transaction
	 * ouverte**, où `SendLib::send()` insère dans `mailEmail` et laisse le COMMIT décider si les
	 * courriels partent. Une règle que deux appelants sur trois doivent couper n'est pas une règle du
	 * module, c'est la conséquence d'un geste : elle s'appelle donc depuis le geste qui libère un poste
	 * tenu, une fois sa transaction validée. Le gestionnaire `doDelete()` de `page/volunteer.p.php` pour
	 * une désinscription, que les deux acteurs partagent, et `CustomerLib::retire()` pour le retrait d'un
	 * adhérent par le bureau, qui libère chacune de ses permanences à venir.
	 *
	 * Rien ne part tant que les inscriptions sont ouvertes : le poste se reprend en ligne, et le
	 * collectif n'a pas à être dérangé pour ça. C'est le sens de H-7, le désistement de dernière minute.
	 *
	 * Elle rend le nombre de courriels remis à `SendLib`, comme `DutyLib::remind()` et `DutyLib::alert()`
	 * rendent celui de leur passe. Le gestionnaire de page n'en fait rien : c'est la seule mesure d'une
	 * annonce, en dev comme en test, `SendLib::send()` n'écrivant aucune ligne pour une adresse hors de
	 * `MailSetting::$devSendOnly`.
	 */
	public static function notifyWithdrawal(Volunteer $eVolunteer): int {

		$eVolunteer->expects(['duty' => ['distribution' => ['amap', 'shopDate' => ['deliveryDate']]]]);

		$eDuty = $eVolunteer['duty'];
		$eDistribution = $eDuty['distribution'];
		$deliveryDate = $eDistribution['shopDate']['deliveryDate'];

		// `ConfigurationLib::readByStructure()` ne charge de l'AMAP que son identifiant : le courriel part au
		// nom du collectif et répond à son adresse légale, que cette sélection-là porte.
		$eConfiguration = Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'features', 'dutySignupDays'])
			->whereAmap($eDistribution['amap'])
			->get();

		if(self::isWithdrawalAnnounced($eConfiguration, $deliveryDate) === FALSE) {
			return 0;
		}

		$eStructureAmap = $eConfiguration['amap'];

		// Les points de retrait portent le créneau que la distribution ne pose pas elle-même, et le Lib
		// les pose ici parce que `\amap\MailUi` ne va pas les chercher : une UI reçoit sa donnée.
		DistributionLib::fillPoints(new \Collection([$eDistribution]));
		DistributionLib::fillWithYear(new \Collection([$eDistribution]));
		DutyLib::fillPoint(new \Collection([$eDuty]));

		// Un seul rendu pour les deux destinataires : le texte est le même, et c'est voulu.
		$content = MailUi::getDutyWithdrawalMail($eConfiguration, $eDuty);

		// `setReplyTo` sur les deux envois parce que ce corps-ci dit « répondez à cet e-mail » : sans
		// lui, la réponse partirait à `MailSetting::EMAIL_FROM`, qui ne reçoit pas.
		new \mail\SendLib()
			->setStructure($eStructureAmap)
			->setFromName($eStructureAmap['name'])
			->setTo($eStructureAmap['legalEmail'])
			->setReplyTo($eStructureAmap['legalEmail'])
			->setContent(...$content)
			->send();

		$sent = 1;

		foreach(self::getNotifiables($eStructureAmap) as $eCustomer) {

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setCustomer($eCustomer)
				->setFromName($eStructureAmap['name'])
				->setTo($eCustomer['email'])
				->setReplyTo($eStructureAmap['legalEmail'])
				->setContent(...$content)
				->send();

			$sent++;

		}

		return $sent;

	}

	/**
	 * Les adhérents du collectif à qui une annonce peut partir : actifs, non fusionnés, porteurs d'une
	 * adresse.
	 *
	 * ⚠️ La lecture n'emprunte pas `selling\CustomerLib::getByStructure()`, qui pagine par cent : le
	 * plus grand collectif du parc porte 129 adhérents, et l'annonce en perdrait une partie sans que
	 * rien ne le dise. Même raison que `getRegistrablesByDuty()`.
	 */
	public static function getNotifiables(\structure\Structure $eStructureAmap): \Collection {

		return \selling\Customer::model()
			->select(['id', 'firstName', 'lastName', 'name', 'email', 'status'])
			->whereStructure($eStructureAmap)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->whereEmail('!=', NULL)
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * La fusion de deux fiches d'adhérent, côté permanences : ce que la fiche absorbée tenait passe à
	 * la fiche conservée.
	 *
	 * ⚠️ Supprime avant de déplacer, sur le modèle de `GridLib::updateCustomer()` : `UNIQUE (duty,
	 * customer)` refuse la seconde ligne quand les deux fiches tenaient le même poste, et le poste ne
	 * se tient pas deux fois pour autant.
	 */
	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		$duties = Volunteer::model()
			->select('duty')
			->whereCustomer($eCustomerTo)
			->getColumn('duty')
			->getIds();

		$cVolunteer = Volunteer::model()
			->select(['id', 'duty'])
			->whereCustomer($eCustomerFrom)
			->getCollection();

		Volunteer::model()->beginTransaction();

			foreach($cVolunteer as $eVolunteer) {

				if(in_array($eVolunteer['duty']['id'], $duties, TRUE)) {
					self::delete($eVolunteer);
				} else {
					$eVolunteer['customer'] = $eCustomerTo;
					self::update($eVolunteer, ['customer']);
				}

			}

		Volunteer::model()->commit();

	}

}
?>
