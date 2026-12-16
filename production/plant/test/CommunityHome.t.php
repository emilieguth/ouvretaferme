<?php
namespace plant;

/**
 * L'arrivée de la bibliothèque sur un tableau écrit à la main, et ce qu'elle lit dans l'adresse.
 *
 * Lancement : dev/test package=plant file=CommunityHome
 */
class CommunityHomeTest extends \Test {

	private const PLANTING = ['action' => \series\Cultivation::PLANTING];
	private const SOWING = ['action' => \series\Cultivation::SOWING];

	private function getMonths(array $values): array {
		return array_replace(array_fill(1, 12, 0), $values);
	}

	private function getPlants(array $names): \Collection {

		$cPlant = new \Collection();

		foreach($names as $id => $name) {
			$cPlant[$id] = new \reference\Plant(['id' => $id, 'name' => $name, 'fqn' => strtolower($name)]);
		}

		return $cPlant;

	}

	private function getModes(int $greenhouse): array {
		return [\series\Series::OPEN_FIELD => 100 - $greenhouse, \series\Series::GREENHOUSE => $greenhouse];
	}

	private function getSummary(int $structures, array $modes, array $slotModes = [], array $harvestModes = [], array $slots = [], array $harvests = []): array {
		return [
			'structures' => $structures,
			'slots' => $slots,
			'harvests' => $harvests,
			'modes' => $modes,
			'slotModes' => array_replace(array_fill(1, 12, $modes), $slotModes),
			'harvestModes' => array_replace(array_fill(1, 12, $modes), $harvestModes),
		];
	}

	/**
	 * Les filtres de l'arrivée, sans rien de choisi sauf $filters.
	 */
	private function getFilters(array $filters): array {
		return $filters + ['month' => NULL, 'harvest' => NULL, 'seasonCreate' => NULL, 'altitude' => NULL, 'climate' => NULL, 'climateRequested' => NULL, 'mode' => NULL, 'actionHome' => NULL, 'sortHome' => NULL];
	}

	private function getSearch(?string $sort = NULL): \Search {
		return CommunityHomeLib::getSearch($sort);
	}

	/**
	 * Un tableau de CultivationMonthLib écrit à la main : chaque espèce de $plants en semis direct tous les mois,
	 * à 40 fermes sur sa page et 20 % sous abri, sauf ce que $table précise.
	 */
	private function getTable(array $plants, array $table = []): array {

		$conducts = [];
		$summaries = [];

		foreach($plants as $plantId => $months) {
			$conducts[$plantId] = array_fill(1, 12, self::SOWING);
			$summaries[$plantId] = [\series\Cultivation::SOWING => $this->getSummary(40, $this->getModes(20))];
		}

		return $table + [
			'total' => array_fill(1, 12, 0),
			'plantsHome' => $plants,
			'conductsHome' => $conducts,
			'harvests' => $plants,
			'harvestConducts' => $conducts,
			'dominants' => array_fill_keys(array_keys($plants), self::SOWING),
			'summaries' => $summaries,
			'views' => array_fill_keys(array_keys($plants), [self::SOWING]),
		];

	}

	public function testHomeOpensOnTheYearAndReadsTheChosenTable(): void {

		$cPlant = $this->getPlants([1 => 'Navet', 2 => 'Laitue']);

		// Sous préfixe, ce tableau écrit à la main n'atteint pas la clé que lit toute la dev.
		\RedisCache::setPrefix('plant-community-home-test-'.getmypid().':');

		try {

			\Cache::redis()->set(\aggregate\CultivationMonthLib::CACHE_KEY, $this->getTable([1 => $this->getMonths([6 => 20])], [
				'harvests' => [2 => $this->getMonths([6 => 30])],
				'dominants' => [1 => self::SOWING, 2 => self::SOWING],
				'summaries' => [
					1 => [\series\Cultivation::SOWING => $this->getSummary(41, [])],
					2 => [\series\Cultivation::SOWING => $this->getSummary(52, [])],
				],
			]));

			$homePlanting = CommunityHomeLib::getHome($cPlant, $this->getFilters(['month' => NULL, 'harvest' => NULL]), $this->getSearch());
			$homeHarvest = CommunityHomeLib::getHome($cPlant, $this->getFilters(['month' => NULL, 'harvest' => 1]), $this->getSearch());

			$this->assertEquals(NULL, $homePlanting['month'], 'sans mois dans l\'adresse, l\'année');
			$this->assertEquals([1], $homePlanting['cPlant']->getIds());
			$this->assertEquals([2], $homeHarvest['cPlant']->getIds());
			$this->assertEquals(52, $homeHarvest['cPlant'][2]['structures']);

			$this->assertEquals(6, CommunityHomeLib::getHome($cPlant, $this->getFilters(['month' => 6, 'harvest' => NULL]), $this->getSearch())['month']);

		} finally {

			\Cache::redis()->delete(\aggregate\CultivationMonthLib::CACHE_KEY);
			\RedisCache::setPrefix('');

		}

	}

	// Le nombre de la page d'espèce, pas le plus fort de ses mois : la planche montrait la tomate à 362 contre 247 sur sa page.
	public function testYearCountsThePageOfTheDominantConduct(): void {

		$cPlant = $this->getPlants([1 => 'Tomate', 2 => 'Carotte']);

		$table = $this->getTable([1 => $this->getMonths([5 => 300, 6 => 120]), 2 => $this->getMonths([4 => 80])], [
			'dominants' => [1 => self::PLANTING, 2 => self::SOWING],
			'summaries' => [
				1 => [\series\Cultivation::PLANTING => $this->getSummary(247, $this->getModes(69)), \series\Cultivation::SOWING => $this->getSummary(12, $this->getModes(0))],
				2 => [\series\Cultivation::SOWING => $this->getSummary(336, $this->getModes(23))],
			],
		]);

		$home = CommunityHomeLib::buildHome($cPlant, $table, NULL, TRUE, NULL, $this->getSearch());

		$this->assertEquals([2, 1], $home['cPlant']->getIds(), 'les fermes de la page décident de l\'ordre');
		$this->assertEquals(247, $home['cPlant'][1]['structures']);
		$this->assertEquals(self::PLANTING, $home['cPlant'][1]['conduct']);
		$this->assertEquals(69, $home['cPlant'][1]['greenhouse']);
		$this->assertEquals([0.0, 0.0, 0.0, 0.0, 1.0, 0.4, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0], array_values($home['cPlant'][1]['bars']), 'l\'échelle de la ligne');

	}

	// Sur un mois, la ligne ouvre la conduite de ce mois et en donne la part sous abri.
	public function testMonthCountsTheMonthAndOpensItsConduct(): void {

		$cPlant = $this->getPlants([1 => 'Tomate']);

		$table = $this->getTable([1 => $this->getMonths([3 => 15, 7 => 200])], [
			'harvestConducts' => [1 => array_replace(array_fill(1, 12, self::PLANTING), [3 => self::SOWING])],
			'dominants' => [1 => self::PLANTING],
			'summaries' => [1 => [\series\Cultivation::PLANTING => $this->getSummary(247, $this->getModes(69)), \series\Cultivation::SOWING => $this->getSummary(30, $this->getModes(5))]],
		]);

		$homeJuly = CommunityHomeLib::buildHome($cPlant, $table, 7, TRUE, NULL, $this->getSearch());

		$this->assertEquals(200, $homeJuly['cPlant'][1]['structures'], 'les fermes du mois');
		$this->assertEquals(self::PLANTING, $homeJuly['cPlant'][1]['conduct']);

		$homeMarch = CommunityHomeLib::buildHome($cPlant, $table, 3, TRUE, NULL, $this->getSearch());

		$this->assertEquals(self::SOWING, $homeMarch['cPlant'][1]['conduct']);
		$this->assertEquals(NULL, $homeMarch['cPlant'][1]['greenhouse'], 'la part de la conduite que la ligne ouvre, tue à 5 %');
		$this->assertFalse($homeMarch['hasGreenhouse'], 'aucune espèce n\'écrit sa part : la colonne part');
		$this->assertTrue($homeJuly['hasGreenhouse']);

		// Sous « récoltent », la part sous abri est celle des cultures qui récoltent ce mois.
		$table['summaries'][1][\series\Cultivation::SOWING] = $this->getSummary(30, $this->getModes(5), harvestModes: [3 => $this->getModes(83)]);
		$this->assertEquals(83, CommunityHomeLib::buildHome($cPlant, $table, 3, TRUE, NULL, $this->getSearch())['cPlant'][1]['greenhouse']);

		$this->assertTrue(CommunityHomeLib::buildHome($cPlant, $table, 1, TRUE, NULL, $this->getSearch())['cPlant']->empty(), 'seules les espèces du mois');

		// Sous « implantent », la ligne d'un mois ouvre son créneau : la part sous abri est celle du créneau.
		$table['conductsHome'] = [1 => array_fill(1, 12, self::PLANTING)];
		$table['summaries'][1][\series\Cultivation::PLANTING] = $this->getSummary(247, $this->getModes(69), [7 => $this->getModes(90)]);

		$this->assertEquals(90, CommunityHomeLib::buildHome($cPlant, $table, 7, FALSE, NULL, $this->getSearch())['cPlant'][1]['greenhouse']);
		$this->assertEquals(69, CommunityHomeLib::buildHome($cPlant, $table, NULL, FALSE, NULL, $this->getSearch())['cPlant'][1]['greenhouse'], 'sur l\'année, la part de l\'année');

	}

	public function testPlantsOfTheMonthAreThoseOfTheReference(): void {

		$home = CommunityHomeLib::buildHome($this->getPlants([1 => 'Navet', 2 => 'Laitue']), $this->getTable([
			1 => $this->getMonths([3 => 20, 4 => 30]),
			2 => $this->getMonths([3 => 50]),
			3 => $this->getMonths([3 => 90, 5 => 90]),
		]), 3, FALSE, NULL, $this->getSearch());

		$this->assertEquals(3, $home['month']);
		$this->assertEquals(['Laitue', 'Navet'], array_values($home['cPlant']->getColumn('name')), 'une espèce hors référentiel n\'a pas de ligne');

	}

	public function testAllPlantsOfTheMonthAreKept(): void {

		$plants = [];
		$names = [];

		for($id = 1; $id <= 18; $id++) {
			$plants[$id] = $this->getMonths([3 => 100 + $id]);
			$names[$id] = 'Espèce '.$id;
		}

		$this->assertEquals(18, CommunityHomeLib::buildHome($this->getPlants($names), $this->getTable($plants), 3, FALSE, NULL, $this->getSearch())['cPlant']->count());
		$this->assertEquals(18, CommunityHomeLib::buildHome($this->getPlants($names), $this->getTable($plants), NULL, FALSE, NULL, $this->getSearch())['cPlant']->count());

	}

	public function testTheRowOpensTheConductItCounts(): void {

		$cPlant = $this->getPlants([1 => 'Navet']);

		$table = $this->getTable([1 => $this->getMonths([3 => 20])], [
			'conductsHome' => [1 => array_fill(1, 12, self::PLANTING)],
			'summaries' => [1 => [\series\Cultivation::PLANTING => $this->getSummary(40, [])]],
		]);

		$home = CommunityHomeLib::buildHome($cPlant, $table, 3, FALSE, NULL, $this->getSearch());

		$html = new CommunityHomeUi()->get(new \structure\Structure(['id' => 77]), $home, $this->getFilters(['month' => 3]), $this->getSearch());

		$this->assertTrue(str_contains($html, '/ferme/77/bibliotheque/navet?actionShown=planting&month=3&tab=slots#community-slot-3'));

	}

	public function testHomeUnderClimateTakesItsPlantsAndKeepsTheOthers(): void {

		$cPlant = $this->getPlants([1 => 'Navet', 2 => 'Radis', 3 => 'Pois', 4 => 'Carotte']);

		$conductAll = self::SOWING;
		$conductOther = self::PLANTING;
		$conductClimate = self::PLANTING;

		$summary = fn(int $structures) => [
			\series\Cultivation::SOWING => $this->getSummary($structures, []),
			\series\Cultivation::PLANTING => $this->getSummary($structures + 1, []),
		];

		$climate = \aggregate\Calendar::MOUNTAIN;
		$keys = [\aggregate\CultivationMonthLib::CACHE_KEY, \aggregate\CultivationMonthLib::CACHE_KEY.$climate];

		// Sous préfixe, ces tableaux écrits à la main n'atteignent pas les clés que lit toute la dev.
		\RedisCache::setPrefix('plant-community-home-test-'.getmypid().':');

		try {

			\Cache::redis()->set($keys[0], [
				'plantsHome' => [1 => $this->getMonths([3 => 20]), 2 => $this->getMonths([3 => 30]), 3 => $this->getMonths([3 => 25]), 4 => $this->getMonths([3 => 22])],
				'conductsHome' => [1 => [3 => $conductAll], 2 => [3 => $conductOther], 3 => [3 => $conductOther], 4 => [3 => $conductOther]],
				'harvests' => [1 => $this->getMonths([3 => 40]), 2 => $this->getMonths([3 => 50]), 3 => $this->getMonths([]), 4 => $this->getMonths([])],
				'harvestConducts' => [1 => [3 => $conductAll], 2 => [3 => $conductOther]],
				'dominants' => [1 => $conductAll, 2 => $conductOther, 3 => $conductOther, 4 => $conductOther],
				'summaries' => [1 => $summary(100), 2 => $summary(200), 3 => $summary(300), 4 => $summary(400)],
				'views' => [],
			]);
			// Le pois et la carotte sont sous ce climat par une autre conduite que celle de leur ligne de tous les climats,
			// la carotte aussi par celle-ci, mais sous le seuil en mars : sa page reste sur le climat.
			\Cache::redis()->set($keys[1], [
				'plantsHome' => [1 => $this->getMonths([3 => 12]), 3 => $this->getMonths([5 => 11]), 4 => $this->getMonths([5 => 11])],
				'conductsHome' => [1 => [3 => $conductClimate], 3 => [5 => self::SOWING], 4 => [5 => self::SOWING]],
				'harvests' => [1 => $this->getMonths([3 => 15]), 3 => $this->getMonths([]), 4 => $this->getMonths([])],
				'harvestConducts' => [1 => [3 => $conductClimate]],
				'dominants' => [1 => $conductClimate, 3 => self::SOWING, 4 => self::SOWING],
				'summaries' => [1 => $summary(10), 3 => $summary(11), 4 => $summary(11)],
				'views' => [1 => [$conductClimate], 3 => [self::SOWING], 4 => [self::SOWING, $conductOther]],
			]);

			$home = CommunityHomeLib::getHome($cPlant, $this->getFilters(['month' => 3, 'harvest' => NULL, 'climate' => $climate]), $this->getSearch());

			$this->assertEquals($climate, $home['climate'], 'le premier bloc se titre du climat lu');
			$this->assertEquals(12, $home['cPlant'][1]['structures']);
			$this->assertEquals($conductClimate, $home['cPlant'][1]['conduct']);
			$this->assertEquals(30, $home['cPlant'][2]['structures'], 'une espèce absente du climat garde ses chiffres');
			$this->assertEquals($conductOther, $home['cPlant'][2]['conduct']);
			$this->assertEquals(25, $home['cPlant'][3]['structures'], 'une espèce du climat dont la page retombe sur tous les climats vient au repli');
			$this->assertTrue($home['cPlant'][3]['isFallback']);
			$this->assertFalse($home['cPlant']->offsetExists(4), 'une page restée sur le climat n\'a pas de ligne de repli');
			$this->assertEquals([1, 2, 3], $home['cPlant']->getIds(), 'une espèce en repli ne passe pas devant une espèce du climat');

			$home = CommunityHomeLib::getHome($cPlant, $this->getFilters(['month' => NULL, 'harvest' => NULL, 'climate' => $climate]), $this->getSearch());

			$this->assertEquals(11, $home['cPlant'][1]['structures'], 'sur l\'année, les fermes de la page sous ce climat');
			$this->assertEquals(201, $home['cPlant'][2]['structures'], 'une espèce absente du climat garde ses chiffres');
			$this->assertTrue($home['cPlant'][2]['isFallback']);
			$this->assertEquals([4, 1, 3, 2], $home['cPlant']->getIds(), 'le pois et la carotte ont leur année sous ce climat, à égalité de fermes par leur nom');

			$home = CommunityHomeLib::getHome($cPlant, $this->getFilters(['month' => 3, 'harvest' => NULL]), $this->getSearch());

			$this->assertEquals(NULL, $home['climate']);
			$this->assertEquals(20, $home['cPlant'][1]['structures']);
			$this->assertEquals($conductAll, $home['cPlant'][1]['conduct']);
			$this->assertEquals([2, 3, 4, 1], $home['cPlant']->getIds(), 'tous climats, rien n\'est en repli');

			$home = CommunityHomeLib::getHome($cPlant, $this->getFilters(['month' => 3, 'harvest' => 1, 'climate' => $climate]), $this->getSearch());

			$this->assertEquals(15, $home['cPlant'][1]['structures']);
			$this->assertEquals($conductClimate, $home['cPlant'][1]['conduct'], 'la ligne de récolte ouvre la conduite qu\'elle compte');
			$this->assertEquals(50, $home['cPlant'][2]['structures']);
			$this->assertEquals([1, 2], $home['cPlant']->getIds());

		} finally {

			foreach($keys as $key) {
				\Cache::redis()->delete($key);
			}

			\RedisCache::setPrefix('');

		}

	}

	public function testEmptyMonth(): void {

		$home = CommunityHomeLib::buildHome($this->getPlants([1 => 'Navet']), $this->getTable([1 => $this->getMonths([4 => 30])]), 3, FALSE, NULL, $this->getSearch());

		$this->assertTrue($home['cPlant']->empty());

	}

	public function testFilters(): void {

		$eConfiguration = new \map\Configuration(['seasonFirst' => 2020, 'seasonLast' => 2027]);

		$this->assertEquals(['month' => NULL, 'harvest' => NULL, 'seasonCreate' => NULL], CommunityHomeLib::getFilters([], $eConfiguration));
		$this->assertEquals(['month' => 11, 'harvest' => 1, 'seasonCreate' => 2026], CommunityHomeLib::getFilters(['month' => '11', 'harvest' => '1', 'seasonCreate' => '2026'], $eConfiguration));

		foreach(['0', '13', '-1', 'mars', ''] as $month) {
			$this->assertEquals(NULL, CommunityHomeLib::getFilters(['month' => $month], $eConfiguration)['month'], 'mois '.$month);
		}

		// `harvest=0` est « implantent » choisi dans le menu : il reste écrit dans les liens de la page.
		$this->assertEquals(0, CommunityHomeLib::getFilters(['harvest' => '0'], $eConfiguration)['harvest']);

		foreach(['2', 'oui'] as $harvest) {
			$this->assertEquals(NULL, CommunityHomeLib::getFilters(['harvest' => $harvest], $eConfiguration)['harvest'], 'bascule '.$harvest);
		}

	}

	public function testSeasonClosedByTheStructureIsDropped(): void {

		$eConfiguration = new \map\Configuration(['seasonFirst' => 2020, 'seasonLast' => 2027]);

		foreach(['2019', '2028', 'mars'] as $season) {
			$this->assertEquals(NULL, CommunityHomeLib::getFilters(['seasonCreate' => $season], $eConfiguration)['seasonCreate'], 'saison '.$season);
		}

	}

	// Le lien porte le contrat : sans la saison, la fiche repropose celle que chaque créneau calcule.
	public function testLinksOfTheHomeKeepTheSeasonOfThePanel(): void {

		$cPlant = $this->getPlants([1 => 'Navet']);
		$cPlant[1]['structures'] = 20;
		$cPlant[1]['conduct'] = self::SOWING;
		$cPlant[1]['isConductDefault'] = FALSE;
		$cPlant[1]['greenhouse'] = NULL;
		$cPlant[1]['bars'] = $this->getMonths([3 => 1.0]);
		$cPlant[1]['isFallback'] = FALSE;

		$html = new CommunityHomeUi()->get(
			new \structure\Structure(['id' => 77]),
			['month' => 3, 'climate' => NULL, 'isAvailable' => TRUE, 'cPlant' => $cPlant, 'hasGreenhouse' => FALSE, 'structuresPeak' => 20],
			$this->getFilters(['month' => 3, 'seasonCreate' => 2026]),
			$this->getSearch()
		);

		// Les jetons de la phrase posent leurs adresses par attr(), qui encode l'esperluette : on lit les adresses décodées.
		$html = html_entity_decode($html, ENT_QUOTES);

		$this->assertTrue(str_contains($html, '/ferme/77/bibliotheque/navet?actionShown=sowing&month=3&seasonCreate=2026&tab=slots'), 'la ligne');
		$this->assertTrue(str_contains($html, '/ferme/77/bibliotheque?month=4&seasonCreate=2026'), 'un autre mois');
		$this->assertTrue(str_contains($html, '/ferme/77/bibliotheque?seasonCreate=2026"'), 'l\'année');
		$this->assertTrue(str_contains($html, '/ferme/77/bibliotheque?month=3&harvest=1&seasonCreate=2026'), 'le verbe');

	}

	// L'échantillon revient de l'espèce ; sa conduite et le tri de ses variétés n'y reviennent pas, ceux de l'arrivée si.
	public function testUrlHomeKeepsTheSampleAndTheChoicesOfTheHome(): void {

		$eStructure = new \structure\Structure(['id' => 77]);

		$url = CommunityUi::urlHome($eStructure, [
			'month' => 3, 'harvest' => 1, 'plant' => 'laitue', 'mode' => 'greenhouse', 'altitude' => '0-400', 'climateRequested' => 'all',
			'action' => \series\Cultivation::PLANTING, 'bedWidth' => 80, 'from' => 3, 'to' => 6, 'series' => 1, 'storage' => 1,
			'actionHome' => \series\Cultivation::SOWING, 'sortHome' => 'name',
		]);

		$this->assertEquals('/ferme/77/bibliotheque?altitude=0-400&mode=greenhouse&action=sowing&month=3&harvest=1&sort=name&climate=all', $url);
		$this->assertEquals('/ferme/77/bibliotheque', CommunityUi::urlHome($eStructure, ['month' => NULL, 'harvest' => NULL, 'plant' => 'laitue', 'action' => \series\Cultivation::PLANTING]));

	}

	// Une ligne de l'arrivée emmène son implantation et son tri sous leur nom d'espèce, pour que ← les rende.
	public function testRowCarriesTheChoicesOfTheHome(): void {

		$ePlant = new \reference\Plant(['fqn' => 'navet', 'conduct' => self::SOWING, 'isConductDefault' => FALSE]);

		$url = CommunityMonthUi::urlPlant(new \structure\Structure(['id' => 77]), $ePlant, $this->getFilters(['actionHome' => \series\Cultivation::SOWING, 'sortHome' => 'name', 'mode' => 'greenhouse']));

		$this->assertEquals('/ferme/77/bibliotheque/navet?mode=greenhouse&action=sowing&actionHome=sowing&sortHome=name', $url);

	}

	// Sur l'année, sans implantation choisie, une ligne compte la conduite que la page ouvre d'elle-même : son lien ne la
	// nomme pas. Sur un mois ou en repli, il la fait ouvrir sous `actionShown`, et le jeton Implantation de la page reste
	// au repos dans les deux cas. Sous une implantation choisie à l'arrivée, il la demande.
	public function testRowOfTheYearLeavesTheDefaultConductToThePage(): void {

		$eStructure = new \structure\Structure(['id' => 77]);
		$cPlant = $this->getPlants([1 => 'Navet']);
		$cPlant[1]['fqn'] = 'navet';
		$table = $this->getTable([1 => $this->getMonths([3 => 20])], [
			'summaries' => [1 => [\series\Cultivation::SOWING => $this->getSummary(20, [], slots: $this->getMonths([3 => 20]))]],
		]);

		$url = fn(?int $month, ?string $action) => CommunityMonthUi::urlPlant($eStructure, CommunityHomeLib::buildHome($cPlant, $table, $month, FALSE, $action, $this->getSearch())['cPlant']->first(), $this->getFilters(['month' => $month, 'actionHome' => $action]));

		$this->assertEquals('/ferme/77/bibliotheque/navet', $url(NULL, NULL), 'l\'année');
		$this->assertTrue(str_starts_with($url(3, NULL), '/ferme/77/bibliotheque/navet?actionShown=sowing&month=3'), 'un mois, sans demander l\'implantation');
		$this->assertEquals('/ferme/77/bibliotheque/navet?action=sowing&actionHome=sowing', $url(NULL, \series\Cultivation::SOWING), 'une implantation choisie');

		$fallback = CommunityHomeLib::buildHome($cPlant, $table, NULL, FALSE, NULL, $this->getSearch(), [1 => TRUE])['cPlant']->first();
		$this->assertEquals('/ferme/77/bibliotheque/navet?actionShown=sowing', CommunityMonthUi::urlPlant($eStructure, $fallback, $this->getFilters([])), 'une espèce en repli, sans demander l\'implantation');

	}

	public function testSortIsReadInOnePlace(): void {

		$this->assertEquals(NULL, CommunityHomeLib::getSortHome($this->getSearch()), 'le défaut ne s\'écrit pas');
		$this->assertEquals(NULL, CommunityHomeLib::getSortHome($this->getSearch('structures-')));
		$this->assertEquals(NULL, CommunityHomeLib::getSortHome($this->getSearch('ratingOverall')), 'une clé inconnue retombe sur le défaut');
		$this->assertEquals('name-', CommunityHomeLib::getSortHome($this->getSearch('name-')));

		$table = $this->getTable([1 => $this->getMonths([3 => 20]), 2 => $this->getMonths([3 => 30]), 3 => $this->getMonths([3 => 30])]);
		$cPlant = $this->getPlants([1 => 'Épinard', 2 => 'Navet', 3 => 'Ail']);

		$sorted = fn(?string $sort) => CommunityHomeLib::buildHome($cPlant, $table, 3, FALSE, NULL, $this->getSearch($sort))['cPlant']->getIds();

		$this->assertEquals([3, 2, 1], $sorted(NULL), 'les fermes d\'abord, le nom à égalité');
		$this->assertEquals([3, 1, 2], $sorted('name'), 'l\'accent ne déplace pas l\'épinard');
		$this->assertEquals([2, 1, 3], $sorted('name-'));
		$this->assertEquals([1, 3, 2], $sorted('structures'));

	}

	// Sous une implantation choisie, chaque ligne compte cette conduite, même quand l'autre a plus de fermes ce mois-là.
	public function testChosenActionCountsItsOwnConduct(): void {

		$cPlant = $this->getPlants([1 => 'Navet', 2 => 'Radis']);

		$table = $this->getTable([1 => $this->getMonths([3 => 50]), 2 => $this->getMonths([3 => 40])], [
			'summaries' => [
				1 => [
					\series\Cultivation::SOWING => $this->getSummary(60, $this->getModes(10), slots: [3 => 50]),
					\series\Cultivation::PLANTING => $this->getSummary(25, $this->getModes(80), [3 => $this->getModes(70)], slots: [3 => 12, 4 => 20]),
				],
				2 => [\series\Cultivation::SOWING => $this->getSummary(45, $this->getModes(0), slots: [3 => 40])],
			],
		]);

		$home = CommunityHomeLib::buildHome($cPlant, $table, 3, FALSE, \series\Cultivation::PLANTING, $this->getSearch());

		$this->assertEquals([1], $home['cPlant']->getIds(), 'le radis ne se plante pas');
		$this->assertEquals(12, $home['cPlant'][1]['structures']);
		$this->assertEquals(self::PLANTING, $home['cPlant'][1]['conduct']);
		$this->assertEquals(70, $home['cPlant'][1]['greenhouse']);
		$this->assertEquals(0.6, $home['cPlant'][1]['bars'][3], 'les barres sont celles de la plantation');

		$this->assertEquals(25, CommunityHomeLib::buildHome($cPlant, $table, NULL, FALSE, \series\Cultivation::PLANTING, $this->getSearch())['cPlant'][1]['structures'], 'sur l\'année, la page de la plantation');

	}

	public function testPlantOfTheAddressIsInThePath(): void {

		$eStructure = new \structure\Structure(['id' => 77]);

		$this->assertEquals('/ferme/77/bibliotheque/pomme-de-terre', CommunityUi::urlCropPlan($eStructure, [], ['plant' => 'pomme-de-terre']));
		$this->assertEquals('/ferme/77/bibliotheque/laitue?mode=greenhouse', CommunityUi::urlCropPlan($eStructure, ['plant' => 'laitue', 'mode' => 'greenhouse'], []), 'l\'espèce des filtres');
		$this->assertEquals('/ferme/77/bibliotheque?mode=greenhouse', CommunityUi::urlCropPlan($eStructure, ['plant' => 'laitue', 'mode' => 'greenhouse'], ['plant' => NULL]), 'sans espèce, l\'accueil');

	}

	public function testSuggestionsWithoutPlantKeepTheMonth(): void {

		$suggestions = CommunityUi::getSuggestions(
			new \structure\Structure(['id' => 77]),
			$this->getPlants([1 => 'Navet', 2 => 'Carotte']),
			['month' => 3, 'harvest' => 1],
			''
		);

		$this->assertEquals(['Navet', 'Carotte'], array_column($suggestions, 'label'), 'la carotte reste proposée');
		$this->assertEquals('/ferme/77/bibliotheque/navet?month=3&harvest=1', $suggestions[0]['url']);

	}

	public function testSuggestionsKeepThePlantsOfTheQuery(): void {

		$suggestions = CommunityUi::getSuggestions(
			new \structure\Structure(['id' => 77]),
			$this->getPlants([1 => 'Navet', 2 => 'Carotte']),
			[],
			'NAV'
		);

		$this->assertEquals(['Navet'], array_column($suggestions, 'label'), 'la frappe se compare sans la casse');

	}

}
?>
