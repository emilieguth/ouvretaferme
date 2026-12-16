<?php
namespace amap;

/**
 * G9-05 : les postes à pourvoir de « Mes permanences ».
 *
 * Ce qui s'y prouve :
 * 1. chaque poste à pourvoir compte ses places libres ;
 * 2. un jour où l'adhérent a posé une absence ne propose aucun poste à prendre ;
 * 3. les cinq premières dates se montrent, les suivantes attendent « Voir les … distributions
 *    suivantes » ;
 * 4. le foyer est absent un jour quand chacune de ses lignes y est une absence et qu'il n'y reçoit
 *    aucun panier reporté. Une ligne retenue, ou un panier accueilli, l'y fait venir ;
 * 5. un « Je m'inscris » depuis cet écran répond sans recharger la page ;
 * 6. une date d'une autre année que l'année en cours porte son année ;
 * 7. une permanence prise un an plus loin se voit et se défait depuis la page ;
 * 8. la carte de l'AMAP du tableau de bord de l'adhérent et la grille du bureau disent aussi l'année
 *    d'une date d'une autre année que l'année en cours ;
 * 9. l'accueil du bureau et les panneaux d'un poste la disent de même.
 *
 * Lancement : dev/test package=amap file=VolunteerOpenList
 */
class VolunteerOpenListTest extends SubscriptionFixtureTest {

	public function testTheOpenListIsFlat(): void {

		$eCustomer = new \selling\Customer(['id' => 1]);

		$cDistribution = new \Collection();

		for($rank = 0; $rank < 7; $rank++) {
			$cDistribution[$rank + 1] = $this->openDistribution($rank + 1, '2026-10-'.(15 + $rank * 2), absent: ($rank === 1));
		}

		$cDutyOpen = new \Collection();

		foreach($cDistribution as $eDistribution) {
			foreach($eDistribution['cDutyOpen'] as $eDuty) {
				$cDutyOpen[$eDuty['id']] = $eDuty;
			}
		}

		[$cDistributionOpen, $distributionsLater] = VolunteerLib::groupOpenByDistributions($cDutyOpen);

		foreach($cDistributionOpen as $eDistributionOpen) {
			$eDistributionOpen['absent'] = $cDistribution[$eDistributionOpen['id']]['absent'];
		}

		$html = new VolunteerUi()->getOpenInside($eCustomer, $cDistributionOpen, new \Collection(), $distributionsLater);

		$this->assertFalse(str_contains($html, 'post-duty="21"'), 'un poste du jour d\'absence est proposé');

		$this->assertEquals(2, $distributionsLater, 'les deux dates au-delà des cinq premières ne sont pas retenues derrière le bouton');
		$this->assertEquals([6, 7], array_keys(array_filter($cDistributionOpen->makeArray(fn(Distribution $eDistribution) => $eDistribution['later'], TRUE))), 'les dates retenues derrière le bouton ne sont pas celles qui suivent les cinq premières');

	}

	public function testAHouseholdIsAbsentWhenEveryLineIsAnAbsence(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Inès');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionAbsent = $this->nth($cDistribution, 1);
		$eDistributionHost = $this->nth($cDistribution, 3);

		$this->setAbsent($eSubscription, $eDistributionAbsent, new Distribution());
		$this->setAbsent($eSubscription, $eDistributionHost, new Distribution());

		$cDistributionRead = $this->distributions($cDistribution);
		SubscriptionDistributionLib::fillAbsent($cDistributionRead, SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer));

		$this->assertFalse($cDistributionRead[$this->nth($cDistribution, 0)['id']]['absent'], 'un jour retenu passe pour une absence');
		$this->assertTrue($cDistributionRead[$eDistributionAbsent['id']]['absent'], 'le jour d\'absence n\'est pas vu');
		$this->assertTrue($cDistributionRead[$eDistributionHost['id']]['absent'], 'le second jour d\'absence n\'est pas vu');

		// Le panier du premier jour d'absence reporté sur le second : le foyer y vient le chercher.
		$this->setAbsent($eSubscription, $eDistributionAbsent, $eDistributionHost);

		$cDistributionRead = $this->distributions($cDistribution);
		SubscriptionDistributionLib::fillAbsent($cDistributionRead, SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer));

		$this->assertFalse($cDistributionRead[$eDistributionHost['id']]['absent'], 'un jour qui accueille un panier reporté passe pour une absence');

		$cDistributionRead = $this->distributions($cDistribution);
		SubscriptionDistributionLib::fillAbsent($cDistributionRead, SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $this->customer($eStructureAmap, 'Hugo')));

		$this->assertFalse($cDistributionRead[$eDistributionAbsent['id']]['absent'], 'un adhérent sans souscription passe pour absent');

	}

	public function testSignupAnswersWithoutReload(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , , $cDistribution] = $this->scene();

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['duties'];
		$eConfiguration['dutyMode'] = Configuration::FREE;
		$eConfiguration['dutySignupDays'] = NULL;

		// Sans `build()` : le test pose les permanences et le mode d'inscription que le bureau choisit sur
		// ses réglages, et n'éprouve pas ces réglages.
		ConfigurationLib::update($eConfiguration, ['features', 'dutyMode', 'dutySignupDays']);

		// `ConfigurationLib::getByStructure()` mémoïse par structure : sans purge, les droits liraient les
		// réglages d'avant.
		$this->forgetSeed();

		$eDuty = new Duty([
			'distribution' => $this->nth($cDistribution, 0),
			'name' => 'zzTest Accueil',
			'places' => 2
		]);

		// Sans `build()`, pour la même raison : le poste est celui que le bureau compose sur son planning.
		DutyLib::create($eDuty);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\ViewAction::class, NULL],
			$this->executePage('amap/volunteer:doCreate', ['duty' => $eDuty['id'], 'customer' => $eCustomer['id'], 'origin' => 'volunteer']),
			'l\'inscription depuis la liste recharge la page'
		);

		$this->connect(self::USER);

	}

	/**
	 * L'accueil du bureau, carrousel des distributions et bloc des permanences, dit l'année des mêmes
	 * dates que la grille de la page Permanences. Les trois panneaux d'un poste, ouverts depuis la
	 * grille, disent l'année d'une date de l'année suivante, et taisent celle d'une date de l'année en
	 * cours.
	 */
	public function testTheBureauSaysTheYearOfAnotherYear(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $datesFirst, $datesSecond] = $this->twoSummers();

		$this->setClock($datesFirst[2].' 10:00:00');
		$this->connect(self::USER);

		$expected = [$datesFirst[2] => FALSE, $datesFirst[3] => FALSE, $datesSecond[0] => TRUE, $datesSecond[1] => TRUE];

		$distributions = DashboardLib::load('amap-distributions', $eStructureAmap)['distributions'];

		$this->assertEquals($expected, array_column($distributions, 'withYear', 'date'), 'le carrousel de l\'accueil ne pose pas l\'année sur les seules dates de l\'année suivante');

		$duties = DashboardLib::load('amap-duties', $eStructureAmap);

		$this->assertEquals($expected, array_column($duties['dates'], 'withYear', 'date'), 'le bloc des permanences de l\'accueil ne pose pas l\'année sur les seules dates de l\'année suivante');
		$this->assertTrue($duties['untilWithYear'], '« jusqu\'au » de l\'accueil ne dit pas l\'année de la dernière date');

		foreach([$datesFirst[3] => FALSE, $datesSecond[0] => TRUE] as $date => $withYear) {

			$eDuty = $this->dutyOn($eStructureAmap, $date);

			$panels = [
				'Ajouter un poste' => ['amap/duty:create', ['distribution' => $eDuty['distribution']['id']], fn(\stdClass $data) => $data->e['distribution']],
				'le poste' => ['amap/duty:update', ['id' => $eDuty['id']], fn(\stdClass $data) => $data->e['distribution']],
				'Inscrire quelqu\'un' => ['amap/volunteer:create', ['duty' => $eDuty['id'], 'origin' => 'duty'], fn(\stdClass $data) => $data->e['duty']['distribution']]
			];

			foreach($panels as $panel => [$page, $input, $distribution]) {

				$action = $this->executePageAction($page, $input, 'GET');

				if(($action instanceof \ViewAction) === FALSE) {
					throw new \Exception('le panneau « '.$panel.' » ne s\'ouvre pas');
				}

				$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

				$this->assertEquals($withYear, $distribution($data)['withYear'], 'le panneau « '.$panel.' » du '.$date.' ne suit pas la règle de l\'année en cours');

			}

		}

	}

	/**
	 * Deux étés un an l'un après l'autre : la liste, qui les enchaîne, lirait deux fois le même mois sans
	 * dire lequel vient d'abord. Seules les dates du second, qui n'est pas l'année en cours, portent
	 * l'année.
	 */
	public function testADateOfAnotherYearSaysItsYear(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $datesFirst, $datesSecond] = $this->twoSummers();

		$data = $this->pageData($eStructureAmap);

		$this->connect(self::USER);

		$withYear = [];

		foreach($data->cDistributionOpen as $eDistributionOpen) {
			$withYear[$eDistributionOpen['shopDate']['deliveryDate']] = $eDistributionOpen['withYear'];
		}

		$this->assertEquals(
			array_fill_keys($datesFirst, FALSE) + array_fill_keys($datesSecond, TRUE),
			$withYear,
			'l\'année ne se pose pas sur les seules dates de l\'année suivante'
		);

	}

	/**
	 * Un poste pris un an plus loin, depuis « Où il manque du monde » : sans adhésion, la période court
	 * sur tout ce qui vient (arbitrage A1 du 21/11), donc la permanence y compte. La carte de tête la prend
	 * quand rien ne la précède, avec son année ; pris aussi un poste de cet été, la carte passe à lui, et
	 * la première se défait depuis sa ligne.
	 */
	public function testAPermanenceAYearAheadIsSeenAndUndone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $datesFirst, $datesSecond, $eCustomer] = $this->twoSummers();

		$eDutySecond = $this->dutyOn($eStructureAmap, $datesSecond[1]);
		$eDutyFirst = $this->dutyOn($eStructureAmap, $datesFirst[2]);

		$this->assertTrue($this->executePageAction('amap/volunteer:doCreate', ['duty' => $eDutySecond['id'], 'customer' => $eCustomer['id'], 'origin' => 'volunteer']) instanceof \ViewAction, 'l\'inscription un an plus loin ne répond pas sans recharger');

		$data = $this->pageData($eStructureAmap);

		$this->assertEquals($datesSecond[1], $data->eVolunteerNext->empty() ? NULL : $data->eVolunteerNext['duty']['distribution']['shopDate']['deliveryDate'], 'la carte de tête ne montre pas la permanence un an plus loin');
		$this->assertTrue($data->eVolunteerNext['withYear'], 'la carte de tête ne dit pas l\'année suivante');
		$this->assertTrue($data->eVolunteerNext['duty']['distribution']['withYear'], 'sa ligne ne dit pas l\'année suivante');
		$this->assertTrue($data->eVolunteerNext->assertDelete(), 'la permanence un an plus loin ne se défait pas depuis la carte');
		$this->assertEquals([1, 0], [$data->cVolunteer->count(), $data->cVolunteerAfter->count()], 'la permanence un an plus loin ne compte pas dans la période');

		$eVolunteerSecond = $data->eVolunteerNext;

		$this->executePageAction('amap/volunteer:doCreate', ['duty' => $eDutyFirst['id'], 'customer' => $eCustomer['id'], 'origin' => 'volunteer']);

		$data = $this->pageData($eStructureAmap);

		$this->assertEquals($datesFirst[2], $data->eVolunteerNext['duty']['distribution']['shopDate']['deliveryDate'], 'la carte de tête ne passe pas à la permanence de cet été');
		$this->assertFalse($data->eVolunteerNext['withYear'], 'la carte d\'une date de l\'année en cours porte l\'année');
		$this->assertTrue($data->cVolunteer[$eVolunteerSecond['id']]->assertDelete(), 'la ligne un an plus loin ne se défait pas');

		$action = $this->executePageAction('amap/volunteer:doDelete', ['id' => $eVolunteerSecond['id'], 'origin' => 'volunteer']);

		$this->assertTrue($action instanceof \ViewAction, 'la désinscription un an plus loin ne répond pas sans recharger');

		$dataDeleted = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($dataDeleted->inPeriod, 'la ligne quittée n\'est pas cherchée dans la période');
		$this->assertEquals(1, $dataDeleted->cVolunteer->count(), 'la période garde la permanence quittée');
		$this->assertEquals(0, Volunteer::model()->whereId($eVolunteerSecond['id'])->count(), 'l\'inscription n\'est pas défaite');

		$this->connect(self::USER);

	}

	/**
	 * L'accueil de l'adhérent : la porte « S'inscrire à la permanence » tait l'année d'une date de cet
	 * été, puis la dit quand l'adhérent a pris toutes ses places et que la porte passe à l'été suivant.
	 * « À faire » la dit sur sa permanence de l'année suivante, et seulement là.
	 */
	public function testTheHomeSaysTheYearOfAnotherYear(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $datesFirst, $datesSecond, $eCustomer] = $this->twoSummers();

		$data = $this->homeData($eStructureAmap);

		$this->assertEquals([$datesFirst[0], FALSE], $this->dutyOpen($data), 'la porte d\'une date de l\'année en cours porte l\'année');

		foreach([...$datesFirst, $datesSecond[0]] as $date) {
			$this->executePageAction('amap/volunteer:doCreate', ['duty' => $this->dutyOn($eStructureAmap, $date)['id'], 'customer' => $eCustomer['id'], 'origin' => 'volunteer']);
		}

		$data = $this->homeData($eStructureAmap);

		$this->assertEquals([$datesSecond[1], TRUE], $this->dutyOpen($data), 'la porte d\'une date de l\'année suivante ne dit pas son année');

		$this->connect(self::USER);

	}

	/**
	 * À la fin d'un été, la grille du bureau porte des dates de l'été suivant : elles y disent leur
	 * année, à la page comme dans la réponse d'une inscription faite par le bureau, et les dates de l'été
	 * en cours la taisent.
	 */
	public function testPlanningSaysTheYearOfAnotherYear(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $datesFirst, $datesSecond, $eCustomer] = $this->twoSummers();

		$this->setClock($datesFirst[2].' 10:00:00');
		$this->connect(self::USER);

		$action = $this->executePageAction('ferme/'.$eStructureAmap['id'].'/permanences', [], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('la page Permanences ne s\'ouvre pas');
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$expected = [$datesFirst[2] => FALSE, $datesFirst[3] => FALSE, $datesSecond[0] => TRUE, $datesSecond[1] => TRUE];

		$this->assertEquals($expected, $this->planningYears($data->cDistribution, array_keys($expected)), 'la grille ne pose pas l\'année sur les seules dates de l\'année suivante');

		$action = $this->executePageAction('amap/volunteer:doCreate', ['duty' => $this->dutyOn($eStructureAmap, $datesSecond[1])['id'], 'customer' => $eCustomer['id'], 'origin' => 'duty']);

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('l\'inscription par le bureau ne répond pas sans recharger');
		}

		$dataDone = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals($expected, $this->planningYears($dataDone->cDistribution, array_keys($expected)), 'la réponse du geste ne pose pas l\'année comme la page');
		$this->assertTrue($dataDone->eDistribution['withYear'], 'la ligne rendue par le geste tait l\'année, que le rechargement dit');

	}

	/**
	 * Deux saisons d'été un an l'une après l'autre, chacune dans une seule année, un poste à une place
	 * sur chaque date, l'inscription libre, et un adhérent qui a souscrit, connecté pour la suite du test.
	 *
	 * @return array{\structure\Structure, list<string>, list<string>, \selling\Customer}
	 */
	private function twoSummers(): array {

		$this->connect(self::USER);

		// `period()` part du jour : figé en juin, la scène tient en juillet, et sa saison dans une année.
		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->connect(self::USER);

		$datesFirst = $cDistribution->makeArray(fn(Distribution $eDistribution) => $this->getDeliveryDate($eDistribution));
		$datesSecond = array_map(fn(string $date) => new \DateTimeImmutable($date)->modify('+52 weeks')->format('Y-m-d'), $datesFirst);

		$fw = new \FailWatch();

		$cDate = $this->prepare($eStructureAmap, $this->shop($eStructureAmap), $datesSecond[0], end($datesSecond), $datesSecond);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('seconde saison refusée : '.json_encode($fw->get())));

		DistributionLib::createCollection($eStructureAmap, $cDate);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['duties'];
		$eConfiguration['dutyMode'] = Configuration::FREE;
		$eConfiguration['dutySignupDays'] = NULL;

		// Sans `build()`, comme `testSignupAnswersWithoutReload()` : le test pose les réglages du bureau et
		// n'éprouve pas ces réglages.
		ConfigurationLib::update($eConfiguration, ['features', 'dutyMode', 'dutySignupDays']);

		$this->forgetSeed();

		foreach(DistributionLib::getByAmap($eStructureAmap) as $eDistribution) {

			// Sans `build()`, pour la même raison : le poste est celui que le bureau compose sur son planning.
			DutyLib::create(new Duty([
				'distribution' => $eDistribution,
				'name' => 'zzTest Accueil',
				'places' => 1
			]));

		}

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		// L'adhérent souscrit lui-même : la page des permanences ne s'ouvre qu'à qui passe la porte de l'accueil.
		$this->connect($this->userEmployee);
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->forgetSeed();

		return [$eStructureAmap, $datesFirst, $datesSecond, $eCustomer];

	}

	/** Ce que « Mes permanences » prépare pour l'adhérent connecté. */
	private function pageData(\structure\Structure $eStructureAmap): \stdClass {

		$action = $this->executePageAction('amap/'.$eStructureAmap['id'].'/permanences', [], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('« Mes permanences » ne s\'ouvre pas');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Ce que l'accueil prépare pour l'adhérent connecté. */
	private function homeData(\structure\Structure $eStructureAmap): \stdClass {

		$action = $this->executePageAction('amap/'.$eStructureAmap['id'], [], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('l\'accueil ne s\'ouvre pas');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La date de la porte « S'inscrire à la permanence » et si elle porte l'année. */
	private function dutyOpen(\stdClass $data): array {

		if($data->eDutyOpen->empty()) {
			return [];
		}

		return [$data->eDutyOpen['distribution']['shopDate']['deliveryDate'], $data->eDutyOpen['distribution']['withYear']];

	}

	/** Les dates demandées de la grille du bureau et si chacune porte l'année. */
	private function planningYears(\Collection $cDistribution, array $dates): array {

		$withYear = [];

		foreach($cDistribution as $eDistribution) {

			if(in_array($eDistribution['shopDate']['deliveryDate'], $dates)) {
				$withYear[$eDistribution['shopDate']['deliveryDate']] = $eDistribution['withYear'];
			}

		}

		return $withYear;

	}

	/** Le poste de la date, et sa distribution. */
	private function dutyOn(\structure\Structure $eStructureAmap, string $date): Duty {

		return Duty::model()
			->select(['id', 'distribution'])
			->join(Distribution::model(), 'm1.distribution = m2.id AND m2.amap = '.$eStructureAmap['id'])
			->join(\shop\Date::model(), 'm2.shopDate = m3.id AND m3.deliveryDate = '.\shop\Date::model()->format($date))
			->get();

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	/** Une date et deux postes libres, construits en mémoire comme `getOpenByCustomer()` les rend. */
	private function openDistribution(int $id, string $date, bool $absent): Distribution {

		$eDistribution = new Distribution([
			'id' => $id,
			'shopDate' => new \shop\Date(['deliveryDate' => $date]),
			'withYear' => FALSE,
			'absent' => $absent,
			'cDutyOpen' => new \Collection()
		]);

		foreach([1, 2] as $rank) {

			$eDistribution['cDutyOpen'][$id * 10 + $rank] = new Duty([
				'id' => $id * 10 + $rank,
				'distribution' => $eDistribution,
				'name' => 'zzTest Accueil '.$rank,
				'places' => 3,
				'filled' => 1,
				'free' => 2,
				'signupOpen' => TRUE
			]);

		}

		return $eDistribution;

	}

	/**
	 * La ligne d'engagement posée en absence, avec ou sans date d'accueil. Sans `build()` : le test pose
	 * l'état que le geste d'absence laisse, et n'éprouve pas ce geste (`SubscriptionAbsenceTest`).
	 */
	private function setAbsent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['id'])
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;

		SubscriptionDistribution::model()->select(['status', 'postponedTo'])->update($eSubscriptionDistribution);

	}

	/** Les dates relues sans état posé, pour qu'un passage de `fillAbsent()` ne voie pas le précédent. */
	private function distributions(\Collection $cDistribution): \Collection {

		return Distribution::model()
			->select(['id'])
			->whereId('IN', $cDistribution)
			->getCollection(NULL, NULL, 'id');

	}

}
?>
