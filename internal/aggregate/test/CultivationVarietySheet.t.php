<?php
namespace aggregate;

/**
 * La liste des variétés d'une espèce et la fiche d'une variété.
 *
 * Le contrat est d'anonymat : à l'échelle d'une variété, une structure pèse lourd, et une courbe
 * redonne ses effectifs. D'où les cas à un de part et d'autre de chaque seuil, et ce que les retours
 * ne doivent jamais porter.
 *
 * Aucune base : les cultures sont construites à la main et aucune n'est écrite.
 *
 * Lancement : dev/test package=aggregate file=CultivationVarietySheet
 */
class CultivationVarietySheetTest extends \Test {

	private int $id = 0;

	private const FILTERS = ['altitude' => NULL, 'climate' => NULL, 'mode' => NULL, 'action' => \series\Cultivation::SOWING];

	private function invoke(string $method, mixed ...$arguments): mixed {
		return new \ReflectionMethod(CultivationCropPlanLib::class, $method)->invoke(NULL, ...$arguments);
	}

	private function getCultivation(int $structureId, int $month = 4, int $startWeek = 14, array $values = []): Cultivation {

		$this->id++;

		return new Cultivation($values + [
			'id' => $this->id,
			'seriesCultivation' => $this->id,
			'structure' => new \structure\Structure(['id' => $structureId]),
			'startAction' => \series\Cultivation::SOWING,
			'mode' => \series\Series::OPEN_FIELD,
			'startWeek' => $startWeek,
			'month' => $month,
			'use' => \series\Series::BED,
			'bedWidth' => 80,
			'alleyWidth' => 20,
			'rows' => 4,
			'plantSpacing' => 10.0,
			'density' => 40.0,
			'seedlingIndex' => NULL,
			'harvestPeriod' => \series\Cultivation::WEEK,
			'harvestFrom' => $startWeek + 10,
			'harvestTo' => $startWeek + 12,
			'harvestCount' => 3,
			'harvestWeeks' => [$startWeek + 10, $startWeek + 11, $startWeek + 12],
			'yieldExpected' => NULL,
			'mainUnit' => Cultivation::KG,
			'altitude' => 100,
			'structureSeries' => 50,
			'season' => 2025,
		]);

	}

	private function getCollection(array $cultivations): \Collection {

		$cCultivation = new \Collection();

		foreach($cultivations as $eCultivation) {
			$cCultivation[$eCultivation['id']] = $eCultivation;
		}

		return $cCultivation;

	}

	/**
	 * Des cultures de structures toutes différentes, le même mois et la même semaine.
	 */
	private function getCultivations(int $number, int $firstStructureId = 1, int $month = 4, int $startWeek = 14, array $values = []): array {

		$cultivations = [];

		for($structureId = $firstStructureId; $structureId < $firstStructureId + $number; $structureId++) {
			$cultivations[] = $this->getCultivation($structureId, $month, $startWeek, $values);
		}

		return $cultivations;

	}

	private function getSheet(array $cultivations, array $filters = [], ?int $bedWidth = 80): array {
		return $this->invoke('getVarietySheetOn', $this->getCollection($cultivations), $filters + ['bedWidth' => $bedWidth] + self::FILTERS, $bedWidth);
	}

	/**
	 * Une part par culture, pour une variété.
	 */
	private function getParts(array $cultivations, int $varietyId, string $name): array {

		$parts = [];

		foreach($cultivations as $eCultivation) {
			$parts[] = new CultivationVariety([
				'cultivation' => new Cultivation(['id' => $eCultivation['id']]),
				'structure' => $eCultivation['structure'],
				'variety' => new \reference\PlantVariety(['id' => $varietyId]),
				'name' => $name,
			]);
		}

		return $parts;

	}

	private function getList(array $cultivations, array $parts): array {
		return $this->invoke('getVarietyList', $this->getCollection($cultivations), new \Collection($parts));
	}

	public function testListShowsAVarietyFromTenStructures(): void {

		$cultivations = $this->getCultivations(10);

		$list = $this->getList($cultivations, $this->getParts($cultivations, 1, 'Napoli'));

		$this->assertEquals(1, count($list['rows']));
		$this->assertEquals(10, $list['rows'][0]['structures']);
		$this->assertEquals(0, $list['under']);

		$cultivations = $this->getCultivations(9);

		$list = $this->getList($cultivations, $this->getParts($cultivations, 1, 'Napoli'));

		$this->assertEquals([], $list['rows']);
		$this->assertEquals(1, $list['under']);

	}

	public function testListHidesAMonthUnderFiveStructures(): void {

		$cultivations = [...$this->getCultivations(5, 1, 4), ...$this->getCultivations(4, 6, 5), ...$this->getCultivations(1, 10, 6)];

		$row = $this->getList($cultivations, $this->getParts($cultivations, 1, 'Napoli'))['rows'][0];

		$this->assertEquals(5, $row['months'][4]);
		$this->assertEquals(0, $row['months'][5]);
		$this->assertEquals(0, $row['months'][6]);

	}

	/**
	 * Une culture de deux variétés compte pour chacune.
	 */
	public function testCultivationOfTwoVarietiesCountsForEach(): void {

		$shared = $this->getCultivations(10);
		$other = $this->getCultivations(2, 20);

		$parts = [
			...$this->getParts($shared, 1, 'Napoli'),
			...$this->getParts([...$shared, ...$other], 2, 'Dolciva'),
		];

		$cultivations = [...$shared, ...$other];

		$all = $this->getList($cultivations, $parts);

		$this->assertEquals(['Dolciva', 'Napoli'], array_column($all['rows'], 'name'));
		$this->assertEquals(12, $all['rows'][0]['structures']);
		$this->assertEquals(10, $all['rows'][1]['structures']);

	}

	public function testSheetIsShownFromTenStructures(): void {

		$this->assertEquals(['shown' => FALSE], $this->getSheet($this->getCultivations(9)));
		$this->assertTrue($this->getSheet($this->getCultivations(10))['shown']);

	}

	public function testMonthUnderFiveStructuresHasNoSlot(): void {

		$sheet = $this->getSheet([...$this->getCultivations(10, 1, 4, 14), ...$this->getCultivations(4, 11, 9, 36)]);

		$this->assertEquals([4], array_column($sheet['slots'], 'month'));
		$this->assertEquals(14, $sheet['cultivations']);
		$this->assertEquals(10, $sheet['structuresPeak']);

	}

	public function testSlotsFollowTheMonths(): void {

		$sheet = $this->getSheet([...$this->getCultivations(5, 1, 9, 36), ...$this->getCultivations(5, 6, 4, 14)]);

		$this->assertEquals([4, 9], array_column($sheet['slots'], 'month'));

	}

	public function testSheetWithoutMonthOverThresholdHasNoSlot(): void {

		$sheet = $this->getSheet([
			...$this->getCultivations(4, 1, 3, 10),
			...$this->getCultivations(4, 5, 5, 19),
			...$this->getCultivations(4, 9, 7, 28),
		]);

		$this->assertTrue($sheet['shown']);
		$this->assertEquals([], $sheet['slots']);
		$this->assertEquals(0, $sheet['structuresPeak']);

	}

	/**
	 * Quatre écarts de 2 semaines et trois de 30 : la médiane des écarts dirait 2, l'écart des
	 * médianes est celui que la frise dessine entre ses deux repères.
	 */
	public function testDelayIsTheGapOfMedians(): void {

		$cultivations = [];

		foreach([[10, 12], [11, 13], [12, 14], [13, 15], [14, 44], [15, 45], [16, 46]] as $position => [$startWeek, $harvestFrom]) {
			$cultivations[] = $this->getCultivation($position + 1, 4, $startWeek, [
				'harvestFrom' => $harvestFrom,
				'harvestTo' => $harvestFrom + 2,
				'harvestWeeks' => [$harvestFrom, $harvestFrom + 1, $harvestFrom + 2],
			]);
		}

		$slot = $this->invoke('getVarietySheetOn', $this->getCollection([...$cultivations, ...$this->getCultivations(3, 8, 8, 32)]), ['bedWidth' => 80] + self::FILTERS, 80)['slots'][0];

		$this->assertEquals(13, $slot['medianStart']);
		$this->assertEquals($slot['medianHarvestFrom'] - $slot['medianStart'], $slot['delay']);
		$this->assertEquals($slot['medianHarvestFrom'] + 2, $slot['medianHarvestTo']);

	}

	/**
	 * Une récolte ne se date qu'à cinq structures qui la déclarent à la semaine.
	 */
	public function testHarvestNeedsFiveDatedStructures(): void {

		$month = ['harvestPeriod' => \series\Cultivation::MONTH, 'harvestFrom' => 40, 'harvestTo' => 43, 'harvestCount' => 4, 'harvestWeeks' => [40, 41, 42, 43]];

		$slot = $this->getSheet([...$this->getCultivations(4), ...$this->getCultivations(6, 5, 4, 14, $month)])['slots'][0];

		$this->assertEquals(14, $slot['medianStart']);
		$this->assertEquals(NULL, $slot['medianHarvestFrom']);
		$this->assertEquals(NULL, $slot['medianHarvestTo']);
		$this->assertEquals(NULL, $slot['delay']);

		$slot = $this->getSheet([...$this->getCultivations(5), ...$this->getCultivations(5, 6, 4, 14, $month)])['slots'][0];

		$this->assertEquals(24, $slot['medianHarvestFrom']);
		$this->assertEquals(26, $slot['medianHarvestTo']);
		$this->assertEquals(10, $slot['delay']);

	}

	/**
	 * Une culture à cheval sur deux années garde sa semaine sur l'axe continu : ramenée en tête de
	 * l'année, sa récolte précéderait son implantation.
	 */
	public function testHarvestOverNewYearStaysOnContinuousAxis(): void {

		$slot = $this->getSheet($this->getCultivations(10, 1, 10, 42))['slots'][0];

		$this->assertEquals(52, $slot['medianHarvestFrom']);
		$this->assertEquals(54, $slot['medianHarvestTo']);

	}

	/**
	 * La fiche se lit aussi sous un palier d'altitude ou un mode. Une différence entre deux vues y
	 * borne au mieux la semaine d'une ferme écartée, et aucune semaine n'y porte d'effectif.
	 */
	public function testSlotsCarryNoWeeklyCount(): void {

		foreach([['mode' => \series\Series::OPEN_FIELD], ['altitude' => array_key_first(CultivationSetting::ALTITUDES)], []] as $filters) {

			$sheet = $this->getSheet($this->getCultivations(10), $filters);

			$this->assertTrue($sheet['shown']);
			$this->assertEquals(['month', 'structures', 'modes', 'greenhouse', 'medianSeedling', 'medianStart', 'medianHarvestFrom', 'medianHarvestTo', 'delay'], array_keys($sheet['slots'][0]));

		}

	}

	/**
	 * Une médiane tombée entre deux nombres de rangs s'arrondit : un demi-rang ne se sème pas.
	 */
	public function testConductRowsIsWhole(): void {

		$cultivations = [];

		foreach(range(1, 6) as $structureId) {
			$cultivations[] = $this->getCultivation($structureId, 4, 14, ['rows' => ($structureId <= 3) ? 3 : 4]);
		}

		$this->assertEquals(4, $this->getSheet([...$cultivations, ...$this->getCultivations(4, 7, 4, 14, ['bedWidth' => 120])])['conduct']['rows']);

	}

	/**
	 * La fiche a un créneau par semaine d'implantation au seuil du mois d'une variété, sa récolte datée au même seuil,
	 * sans cultures ni part sous abri.
	 */
	public function testWeekSlotFollowsTheMonthThreshold(): void {

		$sheet = $this->getSheet([
			...$this->getCultivations(CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN, 1, 4, 14),
			...$this->getCultivations(CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN - 1, 20, 4, 15),
			...$this->getCultivations(CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN, 40, 4, 16, ['harvestPeriod' => \series\Cultivation::MONTH]),
		]);

		if($this->assertDecorPresent(CultivationProjectionLib::getMonth(14) === 4 and CultivationProjectionLib::getMonth(16) === 4, 'les semaines 14 à 16 en avril') === FALSE) {
			return;
		}

		$this->assertEquals([14, 16], array_column($sheet['weeks'], 'week'), 'une semaine sous le seuil n\'a pas de créneau');
		$this->assertEquals([24, NULL], array_column($sheet['weeks'], 'medianHarvestFrom'), 'une récolte déclarée au mois ne se date pas, à la semaine comme au mois');

		foreach($sheet['weeks'] as $slot) {
			$this->assertEquals([], array_intersect(['cultivations', 'varieties', 'greenhouse'], array_keys($slot)), 's'.$slot['week']);
		}

	}

	public function testConductNeedsFiveStructuresAtWidth(): void {

		$elsewhere = ['bedWidth' => 120];

		$this->assertEquals(NULL, $this->getSheet([...$this->getCultivations(4), ...$this->getCultivations(6, 5, 4, 14, $elsewhere)])['conduct']);

		$conduct = $this->getSheet([...$this->getCultivations(5), ...$this->getCultivations(5, 6, 4, 14, $elsewhere)])['conduct'];

		$this->assertEquals(5, $conduct['structures']);
		$this->assertEquals(4, $conduct['rows']);
		$this->assertEquals(40.0, $conduct['density']);
		$this->assertTrue($conduct['isStructureBedWidth']);

	}

	/**
	 * La pépinière ne se dit qu'en plantation, à cinq structures qui la portent : ni cinq cultures
	 * de moins de cinq structures, ni cinq structures dont l'une ne doit sa place qu'à une culture
	 * que l'élagage écarte. Sa médiane ne se prend que sur les cultures qui en ont une.
	 */
	public function testSeedlingNeedsFiveStructures(): void {

		$getSeedling = fn(array $cultivations, array $filtersSheet = ['action' => \series\Cultivation::PLANTING]) => $this->getSheet($cultivations, $filtersSheet)['slots'][0]['medianSeedling'];
		$nursery = ['seedlingIndex' => 8];

		$this->assertEquals(NULL, $getSeedling([...$this->getCultivations(4, 1, 4, 14, $nursery), ...$this->getCultivations(6, 5)]));
		$this->assertEquals(8, $getSeedling([...$this->getCultivations(5, 1, 4, 14, $nursery), ...$this->getCultivations(5, 6)]));
		$this->assertEquals(NULL, $getSeedling($this->getCultivations(10, 1, 4, 14, $nursery), []));

		$cultivationsTwoStructures = [
			...$this->getCultivations(2, 1, 4, 14, $nursery),
			...$this->getCultivations(2, 1, 4, 14, $nursery),
			...$this->getCultivations(2, 1, 4, 14, $nursery),
			...$this->getCultivations(8, 3),
		];

		$this->assertEquals(NULL, $getSeedling($cultivationsTwoStructures));

		// Vingt et une cultures : l'élagage en retire une, la plus longue pépinière, seule culture de la cinquième structure.
		$cultivationsTrimmed = [$this->getCultivation(5, 4, 14, ['seedlingIndex' => 1])];

		for($round = 0; $round < 5; $round++) {
			$cultivationsTrimmed = [...$cultivationsTrimmed, ...$this->getCultivations(4, 1, 4, 14, $nursery)];
		}

		$this->assertEquals(21, count($cultivationsTrimmed));
		$this->assertEquals(NULL, $getSeedling([...$cultivationsTrimmed, ...$this->getCultivations(5, 6)]));

		$cultivationsMedian = $this->getCultivations(5, 6);

		foreach([2, 4, 6, 8, 10] as $position => $seedlingIndex) {
			$cultivationsMedian[] = $this->getCultivation($position + 1, 4, 14, ['seedlingIndex' => $seedlingIndex]);
		}

		$this->assertEquals(6, $getSeedling($cultivationsMedian));

	}

	/**
	 * La légende de la fiche ne nomme la pépinière que lorsqu'un créneau la trace : le seuil est
	 * celui de `testSeedlingNeedsFiveStructures()`, quatre structures n'en tracent aucune.
	 */
	public function testLegendNamesSeedlingOnlyWhenTraced(): void {

		$nursery = ['seedlingIndex' => 8];
		$filtersSheet = ['action' => \series\Cultivation::PLANTING];

		$this->assertFalse($this->getSheet([...$this->getCultivations(4, 1, 4, 14, $nursery), ...$this->getCultivations(6, 5)], $filtersSheet)['hasSeedling']);
		$this->assertTrue($this->getSheet([...$this->getCultivations(5, 1, 4, 14, $nursery), ...$this->getCultivations(5, 6)], $filtersSheet)['hasSeedling']);
		$this->assertFalse($this->getSheet($this->getCultivations(10), [])['hasSeedling'], 'un semis direct n\'a pas de pépinière');

	}

	/**
	 * Sur le Calendrier de l'espèce, la jauge du nombre de fermes d'un créneau se rapporte au créneau
	 * le plus suivi, et non au total de l'espèce.
	 */
	public function testSlotGaugeIsRelativeToTheBusiestSlot(): void {

		$cultivations = [
			...$this->getCultivations(20, 1, 4, 14),
			...$this->getCultivations(12, 21, 5, 18),
		];

		$cropPlan = $this->invoke('getCropPlanOn', $this->getCollection($cultivations), new \Collection($this->getParts($cultivations, 1, 'Napoli')), self::FILTERS + ['dominant' => ['action' => \series\Cultivation::SOWING]], 80);

		if($this->assertDecorPresent(count($cropPlan['slots']) === 2, 'un créneau d\'avril de vingt structures et un de mai de douze') === FALSE) {
			return;
		}

		$this->assertEquals([20, 12], array_column($cropPlan['slots'], 'structures'));
		$this->assertEquals(20, $cropPlan['structuresPeak']);

		$cropPlan = $this->invoke('getCropPlanOn', new \Collection(), new \Collection(), self::FILTERS + ['dominant' => ['action' => \series\Cultivation::SOWING]], 80);

		$this->assertEquals(0, $cropPlan['structuresPeak'], 'sans créneau, la jauge n\'a rien à quoi se rapporter');

	}

	/**
	 * Le calendrier de la vue simplifiée d'une espèce a la forme de la fiche d'une variété, sur les créneaux de l'espèce : un
	 * mois que le seuil d'une variété garde (cinq fermes) mais pas celui de l'espèce (dix) n'y a pas de créneau, et chaque
	 * créneau reprend les variétés du créneau de l'espèce.
	 */
	public function testSpeciesCalendarFollowsTheSpeciesSlots(): void {

		$april = $this->getCultivations(20, 1, 4, 14);
		$may = $this->getCultivations(7, 21, 5, 18);
		$cultivations = [...$april, ...$may];

		$parts = [
			...$this->getParts($april, 1, 'Napoli'),
			...$this->getParts($may, 2, 'Nantaise'),
		];

		$cropPlan = $this->invoke('getCropPlanOn', $this->getCollection($cultivations), new \Collection($parts), self::FILTERS + ['dominant' => ['action' => \series\Cultivation::SOWING]], 80);
		$sheet = $this->getSheet($cultivations);

		if($this->assertDecorPresent(array_column($sheet['slots'], 'month') === [4, 5], 'la fiche garde avril et mai') === FALSE) {
			return;
		}

		$calendar = $cropPlan['calendar'];

		$this->assertEquals([4], array_column($calendar['slots'], 'month'), 'mai, sous le seuil de l\'espèce, n\'a pas de créneau');
		$this->assertEquals(array_column($cropPlan['slots'], 'varieties'), array_column($calendar['slots'], 'varieties'), 'les variétés du créneau de l\'espèce');
		$this->assertEquals(20, $calendar['structuresPeak']);
		$this->assertEquals(array_keys($calendar), array_keys(array_diff_key($sheet, array_flip(['shown', 'structures', 'cultivations', 'conduct', 'bedWidths']))), 'la forme de la fiche');
		$this->assertEquals(array_diff_key($calendar['slots'][0], ['varieties' => TRUE]), $sheet['slots'][0], 'le créneau d\'avril, comme sur la fiche');

		$cropPlan = $this->invoke('getCropPlanOn', new \Collection(), new \Collection(), self::FILTERS + ['dominant' => ['action' => \series\Cultivation::SOWING]], 80);

		$this->assertEquals(NULL, $cropPlan['calendar'], 'sans culture, pas de calendrier');

	}

	public function testConductNearestBedWidth(): void {

		$conduct = $this->getSheet($this->getCultivations(10), [], 90)['conduct'];

		$this->assertEquals([75, 80], $conduct['bedWidths']);
		$this->assertFalse($conduct['isStructureBedWidth']);
		$this->assertTrue($conduct['isNearestBedWidth']);

	}

	/**
	 * Les liens de la page portent le groupe résolu : une structure à 90 arrive avec 75, et le groupe
	 * reste le plus proche d'elle. Un autre groupe ne l'est pas, ni aucun sans réglage.
	 */
	public function testConductNearestComesFromTheStructure(): void {

		$cultivations = [...$this->getCultivations(5), ...$this->getCultivations(5, 6, 4, 14, ['bedWidth' => 120])];

		$getConduct = fn(int $bedWidth, ?int $bedWidthStructure) => $this->invoke('getVarietySheetOn', $this->getCollection($cultivations), ['bedWidth' => $bedWidth] + self::FILTERS, $bedWidthStructure)['conduct'];

		$this->assertTrue($getConduct(75, 90)['isNearestBedWidth']);
		$this->assertFalse($getConduct(120, 90)['isNearestBedWidth']);

		$conduct = $getConduct(75, NULL);

		$this->assertFalse($conduct['isNearestBedWidth']);
		$this->assertFalse($conduct['isStructureBedWidth']);
		$this->assertFalse($conduct['isMostPracticed']);

	}

	/**
	 * Le tri de la liste ne prend que le nom ou le nombre de fermes, l'accent ne le dérange pas, et
	 * le nom départage deux variétés du même nombre de fermes.
	 */
	public function testVarietyListSort(): void {

		$rows = [
			['name' => 'Rose de Berne', 'structures' => 12],
			['name' => 'Énorme', 'structures' => 12],
			['name' => 'Ananas', 'structures' => 30],
		];

		$sorted = fn(?string $sort) => array_column(\aggregate\CultivationCropPlanLib::sortVarietyList($rows, new \Search(sort: $sort)->validateSort(['structures', 'name'], 'structures-')), 'name');

		$this->assertEquals(['Ananas', 'Énorme', 'Rose de Berne'], $sorted(NULL));
		$this->assertEquals(['Énorme', 'Rose de Berne', 'Ananas'], $sorted('structures'));
		$this->assertEquals(['Ananas', 'Énorme', 'Rose de Berne'], $sorted('name'));
		$this->assertEquals(['Rose de Berne', 'Énorme', 'Ananas'], $sorted('name-'));
		$this->assertEquals(['Ananas', 'Énorme', 'Rose de Berne'], $sorted('ratingOverall'));

	}

	/**
	 * « Toutes les largeurs » ne désigne aucune planche : la fiche revient à celle de la structure.
	 */
	public function testConductAllBedWidthsFallsBackToTheStructure(): void {

		$cultivations = [...$this->getCultivations(5), ...$this->getCultivations(5, 6, 4, 14, ['bedWidth' => 120, 'rows' => 6])];

		$filters = ['bedWidth' => CultivationSetting::BED_WIDTH_ALL] + self::FILTERS;

		$this->assertTrue($this->invoke('getVarietySheetOn', $this->getCollection($cultivations), $filters, 120)['conduct']['isStructureBedWidth']);
		$this->assertEquals(6, $this->invoke('getVarietySheetOn', $this->getCollection($cultivations), $filters, 120)['conduct']['rows']);

		$this->assertTrue($this->invoke('getVarietySheetOn', $this->getCollection($cultivations), $filters, NULL)['conduct']['isMostPracticed']);

	}

	/**
	 * Sous le seuil à cette largeur, la fiche n'a plus de conduite mais sait de quelle planche elle parle.
	 */
	public function testConductUnderThresholdKeepsItsBedWidths(): void {

		$sheet = $this->invoke('getVarietySheetOn', $this->getCollection($this->getCultivations(10)), ['bedWidth' => 120] + self::FILTERS, 80);

		$this->assertEquals(NULL, $sheet['conduct']);
		$this->assertTrue(in_array(120, $sheet['bedWidths'], TRUE));

		$this->assertEquals(NULL, $this->invoke('getVarietySheetOn', $this->getCollection($this->getCultivations(10)), ['bedWidth' => NULL] + self::FILTERS, NULL)['bedWidths']);

	}

	/**
	 * La fiche suit la planche de la page, et ne dit « comme la vôtre » que de celle de la structure.
	 */
	public function testConductFollowsThePageBedWidth(): void {

		$cultivations = [...$this->getCultivations(5), ...$this->getCultivations(5, 6, 4, 14, ['bedWidth' => 120, 'rows' => 6])];

		$conduct = $this->invoke('getVarietySheetOn', $this->getCollection($cultivations), ['bedWidth' => 120] + self::FILTERS, 80)['conduct'];

		$this->assertEquals(6, $conduct['rows']);
		$this->assertTrue(in_array(120, $conduct['bedWidths'], TRUE));
		$this->assertFalse($conduct['isStructureBedWidth']);
		$this->assertFalse($conduct['isNearestBedWidth']);
		$this->assertFalse($conduct['isMostPracticed']);

		$conduct = $this->invoke('getVarietySheetOn', $this->getCollection($cultivations), ['bedWidth' => 80] + self::FILTERS, 80)['conduct'];

		$this->assertEquals(4, $conduct['rows']);
		$this->assertTrue($conduct['isStructureBedWidth']);

	}

	/**
	 * Une structure sans réglage voit la largeur la plus pratiquée, et la fiche ne dit pas « comme la
	 * vôtre », même sans aucune conduite au seuil.
	 */
	public function testConductWithoutStructureBedWidth(): void {

		$cultivations = [];

		foreach(range(1, 10) as $structureId) {
			$cultivations[] = $this->getCultivation($structureId, 4, 14, ['rows' => $structureId]);
		}

		$conduct = $this->getSheet($cultivations, [], NULL)['conduct'];

		$this->assertEquals([75, 80], $conduct['bedWidths']);
		$this->assertFalse($conduct['isStructureBedWidth']);
		$this->assertFalse($conduct['isNearestBedWidth']);
		$this->assertTrue($conduct['isMostPracticed']);

	}

	/**
	 * Ce qui sort d'ici ne se rattache à aucune culture ni structure.
	 */
	public function testReturnsCarryNothingOfAStructure(): void {

		$cultivations = $this->getCultivations(10);

		$values = [
			$this->getSheet($cultivations),
			$this->getList($cultivations, $this->getParts($cultivations, 1, 'Napoli')),
		];

		$forbidden = ['structure', 'structureId', 'structureIds', 'seriesCultivation', 'seriesCultivationId', 'cultivationId', 'counts', 'harvestWeeks', 'startWeek', 'densityValues', 'yieldValues', 'ratingComment'];

		foreach($values as $value) {
			$this->assertEquals([], array_values(array_intersect($this->getKeys($value), $forbidden)));
		}

	}

	private function getKeys(array $value): array {

		$keys = array_keys($value);

		foreach($value as $child) {

			if(is_array($child)) {
				$keys = [...$keys, ...$this->getKeys($child)];
			}

		}

		return array_unique(array_filter($keys, is_string(...)));

	}


	/**
	 * La tête de la page compte les variétés que l'onglet Variétés populaires liste, au seuil de
	 * VARIETY_STRUCTURES_MIN fermes et sous les mêmes filtres, et non toutes celles de l'échantillon
	 * (glaçon du 2026-11-06 : topinambour 3 annoncées pour aucune listée, ail à 700-1000 m 5 pour aucune,
	 * carotte 50 pour 23 rangées et 27 sous le seuil).
	 */
	public function testHeadCountsTheListedVarieties(): void {

		$listed = $this->getCultivations(CultivationSetting::VARIETY_STRUCTURES_MIN);
		$under = $this->getCultivations(CultivationSetting::VARIETY_STRUCTURES_MIN - 1, 101);
		$high = $this->getCultivations(3, 201, values: ['altitude' => 800]);

		$cultivations = array_merge($listed, $under, $high);
		$parts = array_merge(
			$this->getParts($listed, 1, 'Napoli'),
			$this->getParts($under, 2, 'Nantaise'),
			$this->getParts($high, 3, 'Touchon'),
		);

		$getCropPlan = fn(array $filters) => $this->invoke('getCropPlanOn', $this->getCollection($cultivations), new \Collection($parts), $filters + self::FILTERS + ['dominant' => ['action' => \series\Cultivation::SOWING]], 80);

		$cropPlan = $getCropPlan([]);

		$this->assertEquals(1, count($cropPlan['varietyList']['rows']), 'seule Napoli passe le seuil');
		$this->assertEquals(2, $cropPlan['varietyList']['under']);
		$this->assertEquals(1, $cropPlan['varieties'], 'la tête compte la rangée listée, pas les variétés sous le seuil');

		$cropPlan = $getCropPlan(['altitude' => '700-1000']);

		$this->assertEquals(3, $cropPlan['structures'], 'le filtre garde les trois fermes en altitude');
		$this->assertEquals([], $cropPlan['varietyList']['rows']);
		$this->assertEquals(0, $cropPlan['varieties'], 'sous un filtre, la tête ne compte que ce que l\'onglet liste');

	}


}
?>
