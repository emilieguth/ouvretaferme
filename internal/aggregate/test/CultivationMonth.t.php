<?php
namespace aggregate;

require_once __DIR__.'/ClimateStructuresFixture.php';

/**
 * Le tableau espèce par mois : ses seuils, qui sont ceux d'un créneau de la bibliothèque, le nombre de la page que sa carte ouvre, et son cache.
 *
 * Le décor passe par compute(), jamais par get() : le redis est partagé et aucune transaction ne le défait,
 * un décor mis en cache serait servi pendant deux jours à toutes les sessions de dev.
 *
 * Lancement : dev/test package=aggregate file=CultivationMonth
 */
class CultivationMonthTest extends \dev\TransactionTest {

	use ClimateStructuresFixture;

	// Hors du référentiel, pour ne se mêler à aucune ligne de la copie de production.
	private const PLANT = 90000001;
	private const PLANT_RARE = 90000002;
	private const STRUCTURE_FIRST = 90000000;

	protected function getTransactionModel(): \ModuleModel {
		return Cultivation::model();
	}

	/**
	 * Le décor écrit la table directement : une ligne de l'agrégat n'a pas de chemin d'écriture du produit
	 * hors de la projection, donc pas de build() qui l'aurait vérifiée, et le test veut précisément des
	 * valeurs que la projection n'écrit pas toutes ensemble.
	 */
	private function seed(int $plantId, int $month, int $structures, int $structureSeries = 11, bool $online = TRUE, int $structureFirst = self::STRUCTURE_FIRST, string $startAction = \series\Cultivation::PLANTING, ?string $seedling = \series\Cultivation::YOUNG_PLANT, array $harvestWeeks = [], string $mode = \series\Series::OPEN_FIELD, ?int $altitude = NULL): void {

		for($index = 0; $index < $structures; $index++) {

			$eCultivation = new Cultivation([
				'plant' => new \reference\Plant(['id' => $plantId]),
				'seriesCultivation' => 1,
				'structure' => new \structure\Structure(['id' => $structureFirst + $index]),
				'season' => 2026,
				'startAction' => $startAction,
				'seedling' => $seedling,
				'mode' => $mode,
				'altitude' => $altitude,
				'use' => \series\Series::BED,
				'startWeek' => 10,
				'month' => $month,
				'harvestPeriod' => \series\Cultivation::WEEK,
				'harvestWeeks' => $harvestWeeks,
				'structureSeries' => $structureSeries,
				'online' => $online,
			]);

			Cultivation::model()->insert($eCultivation);

		}

	}

	/**
	 * Une espèce dont la page lit ensemble ses deux saisies n'a qu'une vue, qui les compte toutes sous le nom de plantation.
	 */
	public function testMergedPlantHasOneViewOfBothActions(): void {

		$this->seed(self::PLANT, 3, 6, startAction: \series\Cultivation::SOWING, seedling: \series\Cultivation::SOWING);
		$this->seed(self::PLANT, 3, 6, structureFirst: self::STRUCTURE_FIRST + 100, seedling: \series\Cultivation::YOUNG_PLANT_BOUGHT);

		$ePlant = new \reference\Plant(['id' => self::PLANT]);

		$views = CultivationCropPlanLib::getViews($ePlant, [], TRUE)[''];

		$this->assertEquals(1, count($views));
		$this->assertEquals(\series\Cultivation::PLANTING, $views[0]['action']);
		$this->assertEquals(12, $views[0]['structures']);
		$this->assertEquals(12, $views[0]['slots'][3], 'douze fermes ensemble passent le seuil d\'un créneau, six de chaque côté non');

		$this->assertEquals([6, 6], array_column(CultivationCropPlanLib::getViews($ePlant, [], FALSE)[''], 'structures'), 'une vue par saisie hors de la liste');

	}

	/**
	 * Le tableau reconnaît les espèces de la liste par leur fqn : l'ail n'y a qu'une conduite.
	 */
	public function testMergedPlantIsFoundByItsFqn(): void {

		$plantId = \reference\Plant::model()->whereFqn('ail')->getValue('id');

		if($this->assertDecorPresent($plantId !== NULL, 'l\'ail du référentiel') === FALSE) {
			return;
		}

		$this->seed($plantId, 3, 12, startAction: \series\Cultivation::SOWING, seedling: \series\Cultivation::SOWING);
		$this->seed($plantId, 3, 12, structureFirst: self::STRUCTURE_FIRST + 100, seedling: \series\Cultivation::YOUNG_PLANT_BOUGHT);

		$this->assertEquals([['action' => \series\Cultivation::PLANTING]], CultivationMonthLib::compute()['']['views'][$plantId]);

	}

	public function testBelowTenStructuresTheCellIsZero(): void {

		$this->seed(self::PLANT, 3, 10);
		$this->seed(self::PLANT, 4, 9);

		$table = CultivationMonthLib::compute()[''];

		$this->assertEquals(10, $table['plants'][self::PLANT][3]);
		$this->assertEquals(0, $table['plants'][self::PLANT][4]);

	}

	public function testStructureCountedOnce(): void {

		$this->seed(self::PLANT, 3, 10);
		$this->seed(self::PLANT, 3, 10);

		$this->assertEquals(10, CultivationMonthLib::compute()['']['plants'][self::PLANT][3]);

	}

	public function testStructureWithTenSeriesIsLeftOut(): void {

		$this->seed(self::PLANT, 3, 12, structureSeries: 10);

		$table = CultivationMonthLib::compute()[''];

		$this->assertFalse(array_key_exists(self::PLANT, $table['plants']));

	}

	public function testOfflineIsLeftOut(): void {

		$this->seed(self::PLANT, 3, 12, online: FALSE);

		$this->assertFalse(array_key_exists(self::PLANT, CultivationMonthLib::compute()['']['plants']));

	}

	public function testBelowTheShareOfThePlantTheCellIsZero(): void {

		$this->seed(self::PLANT, 3, 400);
		$this->seed(self::PLANT, 4, 11, structureFirst: self::STRUCTURE_FIRST + 1000);

		$table = CultivationMonthLib::compute()[''];

		$this->assertEquals(400, $table['plants'][self::PLANT][3]);
		$this->assertEquals(0, $table['plants'][self::PLANT][4], '11 fermes sur 411, sous la part d\'un créneau');

	}

	// Le panneau « Ajouter une série » lit `plants`, aux seuils d'un créneau ; l'accueil lit `plantsHome`, à ceux d'une variété.
	public function testTheHomeCountsAMonthFromFiveStructures(): void {

		$this->seed(self::PLANT, 3, 400);
		$this->seed(self::PLANT, 4, 5, structureFirst: self::STRUCTURE_FIRST + 1000);
		$this->seed(self::PLANT, 5, 4, structureFirst: self::STRUCTURE_FIRST + 2000);
		$this->seed(self::PLANT_RARE, 3, 9);

		$table = CultivationMonthLib::compute()[''];

		$this->assertEquals(0, $table['plants'][self::PLANT][4], 'le panneau garde ses seuils');
		$this->assertEquals(5, $table['plantsHome'][self::PLANT][4], 'sans la part d\'un créneau');
		$this->assertEquals(0, $table['plantsHome'][self::PLANT][5]);
		$this->assertEquals(5, $table['summaries'][self::PLANT][\series\Cultivation::PLANTING]['slots'][4]);
		$this->assertEquals(array_fill(1, 12, 0), $table['plantsHome'][self::PLANT_RARE], '9 fermes dans l\'échantillon');

	}

	public function testTheCellCountsTheMostPracticedActionOfTheMonth(): void {

		$this->seed(self::PLANT, 3, 12, seedling: \series\Cultivation::YOUNG_PLANT_BOUGHT);
		$this->seed(self::PLANT, 3, 20, structureFirst: self::STRUCTURE_FIRST + 100);
		$this->seed(self::PLANT, 3, 15, structureFirst: self::STRUCTURE_FIRST + 200, startAction: \series\Cultivation::SOWING, seedling: \series\Cultivation::SOWING);

		$table = CultivationMonthLib::compute()[''];

		$this->assertEquals(32, $table['plants'][self::PLANT][3], 'plant acheté et plant autoproduit se comptent ensemble');
		$this->assertEquals(['action' => \series\Cultivation::PLANTING], $table['conductsHome'][self::PLANT][3]);

	}

	public function testAPlantingWithoutPlantHasNoCell(): void {

		$this->seed(self::PLANT, 3, 15, startAction: \series\Cultivation::SOWING, seedling: \series\Cultivation::SOWING);
		$this->seed(self::PLANT_RARE, 3, 15, seedling: NULL);

		$table = CultivationMonthLib::compute()[''];

		$this->assertEquals(['action' => \series\Cultivation::SOWING], $table['conductsHome'][self::PLANT][3]);
		$this->assertFalse(array_key_exists(self::PLANT_RARE, $table['plants']));

	}

	private function seedStructures(int $plantId, int $month, array $structures): void {

		foreach($structures as $structureId) {
			$this->seed($plantId, $month, 1, structureFirst: $structureId);
		}

	}

	public function testAClimateCountsItsStructuresOnly(): void {

		$oceanic = $this->getStructuresOfClimate(Calendar::OCEANIC, 12);
		$continental = $this->getStructuresOfClimate(Calendar::CONTINENTAL, 14);

		$this->seedStructures(self::PLANT, 3, [...$oceanic, ...$continental]);
		$this->seedStructures(self::PLANT_RARE, 3, $oceanic);

		$this->assertEquals(26, CultivationMonthLib::compute()['']['plants'][self::PLANT][3]);
		$this->assertEquals(12, CultivationMonthLib::compute()[Calendar::OCEANIC]['plants'][self::PLANT][3]);
		$this->assertEquals(14, CultivationMonthLib::compute()[Calendar::CONTINENTAL]['plants'][self::PLANT][3]);
		$this->assertEquals(12, CultivationMonthLib::compute()[Calendar::OCEANIC]['plants'][self::PLANT_RARE][3]);
		$this->assertFalse(array_key_exists(self::PLANT_RARE, CultivationMonthLib::compute()[Calendar::CONTINENTAL]['plants']));

	}

	public function testOneRefreshWritesEveryClimate(): void {

		$oceanic = $this->getStructuresOfClimate(Calendar::OCEANIC, 12);
		$continental = $this->getStructuresOfClimate(Calendar::CONTINENTAL, 14);

		$this->seedStructures(self::PLANT, 3, [...$oceanic, ...$continental]);

		// Sous préfixe, le décor de la transaction n'atteint pas la clé que lit toute la dev.
		\RedisCache::setPrefix('aggregate-cultivation-month-test-'.getmypid().':');

		try {

			$this->deleteKeys();

			CultivationMonthLib::refresh();

			$this->assertEquals(26, CultivationMonthLib::get()['plants'][self::PLANT][3]);

			foreach([NULL, ...CultivationSetting::CLIMATES] as $climate) {
				$this->assertTrue((bool)\Cache::redis()->exists(CultivationMonthLib::CACHE_KEY.$climate), 'clé absente : '.$climate);
			}

			$this->assertEquals(12, CultivationMonthLib::get(Calendar::OCEANIC)['plants'][self::PLANT][3]);
			$this->assertEquals(14, CultivationMonthLib::get(Calendar::CONTINENTAL)['plants'][self::PLANT][3]);

		} finally {
			$this->deleteKeys();
			\RedisCache::setPrefix('');
		}

	}

	private function deleteKeys(): void {

		// refresh() écrit un tableau par jeu de filtres : chacun s'efface, sans quoi le préfixe du test reste sept jours en Redis.
		foreach(\aggregate\CultivationCropPlanLib::getViewFilters() as [$climate, $altitude, $mode]) {
			\Cache::redis()->delete(CultivationMonthLib::CACHE_KEY.CultivationMonthLib::getKey($climate, $altitude, $mode));
		}

	}

	private function getCropPlan(?string $climate, array $conduct): array {

		$ePlant = new \reference\Plant(['id' => self::PLANT]);

		return CultivationCropPlanLib::getCropPlan($ePlant, $conduct + [
			'climate' => $climate,
			'altitude' => NULL,
			'mode' => NULL,
			'dominant' => CultivationLib::getDominantByPlant($ePlant),
		], NULL);

	}

	public function testACardGivesTheNumberOfThePageItOpens(): void {

		$oceanic = $this->getStructuresOfClimate(Calendar::OCEANIC, 23);

		$planting = ['action' => \series\Cultivation::PLANTING];
		$sowing = ['action' => \series\Cultivation::SOWING];

		foreach(array_slice($oceanic, 0, 12) as $structureId) {
			$this->seed(self::PLANT, 3, 1, structureFirst: $structureId, startAction: $planting['action'], seedling: \series\Cultivation::YOUNG_PLANT, harvestWeeks: [24]);
		}

		// La seconde conduite a moins de fermes en juin, mais plus en juillet : chaque mois ouvre la sienne.
		foreach(array_slice($oceanic, 12, 11) as $structureId) {
			$this->seed(self::PLANT, 4, 1, structureFirst: $structureId, startAction: $sowing['action'], seedling: NULL, harvestWeeks: [24, 28]);
		}

		$table = CultivationMonthLib::compute()[Calendar::OCEANIC];

		foreach([[6, $planting, 12], [7, $sowing, 11]] as [$month, $conduct, $structures]) {
			$this->assertEquals($structures, $table['harvests'][self::PLANT][$month]);
			$this->assertEquals($conduct, $table['harvestConducts'][self::PLANT][$month]);
			$this->assertEquals($structures, $this->getCropPlan(Calendar::OCEANIC, $conduct)['harvests'][$month]);
		}

		$this->assertEquals(12, $table['plants'][self::PLANT][3]);
		$this->assertEquals(12, $this->getCropPlan(Calendar::OCEANIC, $planting)['slots'][0]['structures']);

	}

	/**
	 * Le cas du fenouil en méditerranéen : la conduite la plus pratiquée de tous les climats n'y a que trois fermes.
	 */
	public function testAConductThatFallsBackIsNotCountedUnderTheClimate(): void {

		$mountain = $this->getStructuresOfClimate(Calendar::MOUNTAIN, 15);
		$oceanic = $this->getStructuresOfClimate(Calendar::OCEANIC, 30);

		$planting = ['action' => \series\Cultivation::PLANTING];
		$sowing = ['action' => \series\Cultivation::SOWING];

		foreach(array_slice($mountain, 0, 12) as $structureId) {
			$this->seed(self::PLANT, 3, 1, structureFirst: $structureId, startAction: $planting['action'], seedling: \series\Cultivation::YOUNG_PLANT, harvestWeeks: [24]);
		}

		foreach([...array_slice($mountain, 12, 3), ...$oceanic] as $structureId) {
			$this->seed(self::PLANT, 3, 1, structureFirst: $structureId, startAction: $sowing['action'], seedling: NULL, harvestWeeks: [24]);
		}

		$tables = CultivationMonthLib::compute();

		$this->assertEquals(33, $tables['']['plants'][self::PLANT][3]);
		$this->assertEquals($sowing, $tables['']['conductsHome'][self::PLANT][3]);

		$this->assertEquals(12, $tables[Calendar::MOUNTAIN]['plants'][self::PLANT][3]);
		$this->assertEquals($planting, $tables[Calendar::MOUNTAIN]['conductsHome'][self::PLANT][3]);
		$this->assertEquals(12, $tables[Calendar::MOUNTAIN]['harvests'][self::PLANT][6]);
		$this->assertEquals($planting, $tables[Calendar::MOUNTAIN]['dominants'][self::PLANT]);

		$this->assertFalse($this->getCropPlan(Calendar::MOUNTAIN, $planting)['climateFallback']);
		$this->assertTrue($this->getCropPlan(Calendar::MOUNTAIN, $sowing)['climateFallback']);

	}

	/**
	 * Quinze fermes récoltent en juin en semis direct, mais leurs implantations éparpillées ne font aucun créneau :
	 * la page de cette conduite retombe sur tous les climats, sa carte ne se compte donc pas sous ce climat.
	 */
	public function testAConductWithoutSlotIsNotCountedUnderTheClimate(): void {

		$mountain = $this->getStructuresOfClimate(Calendar::MOUNTAIN, 27);

		$planting = ['action' => \series\Cultivation::PLANTING];

		foreach(array_slice($mountain, 0, 12) as $structureId) {
			$this->seed(self::PLANT, 3, 1, structureFirst: $structureId, startAction: $planting['action'], seedling: \series\Cultivation::YOUNG_PLANT, harvestWeeks: [24]);
		}

		foreach(array_slice($mountain, 12) as $position => $structureId) {
			$this->seed(self::PLANT, 1 + $position % 3, 1, structureFirst: $structureId, startAction: \series\Cultivation::SOWING, seedling: NULL, harvestWeeks: [24]);
		}

		$table = CultivationMonthLib::compute()[Calendar::MOUNTAIN];

		$this->assertEquals(12, $table['harvests'][self::PLANT][6]);
		$this->assertEquals($planting, $table['harvestConducts'][self::PLANT][6]);
		$this->assertEquals($planting, $table['dominants'][self::PLANT]);

	}

	public function testASummaryGivesTheNumbersOfThePageItOpens(): void {

		$oceanic = $this->getStructuresOfClimate(Calendar::OCEANIC, 24);
		$planting = ['action' => \series\Cultivation::PLANTING];

		foreach(array_slice($oceanic, 0, 12) as $index => $structureId) {
			$this->seed(self::PLANT, 3, 1, structureFirst: $structureId, harvestWeeks: [24], mode: ($index < 9) ? \series\Series::OPEN_FIELD : \series\Series::GREENHOUSE);
		}

		foreach(array_slice($oceanic, 12) as $structureId) {
			$this->seed(self::PLANT, 7, 1, structureFirst: $structureId, harvestWeeks: [28], mode: \series\Series::GREENHOUSE);
		}

		$summary = CultivationMonthLib::compute()[Calendar::OCEANIC]['summaries'][self::PLANT][$planting['action']];
		$cropPlan = $this->getCropPlan(Calendar::OCEANIC, $planting);

		$this->assertEquals($cropPlan['structures'], $summary['structures']);
		$this->assertEquals([\series\Series::OPEN_FIELD => 38, \series\Series::GREENHOUSE => 62], $summary['modes']);

		foreach($cropPlan['slots'] as $slot) {
			$this->assertEquals($slot['modes'], $summary['slotModes'][$slot['month']]);
		}

		$this->assertEquals([3, 7], array_column($cropPlan['slots'], 'month'));
		$this->assertEquals([\series\Series::OPEN_FIELD => 0, \series\Series::GREENHOUSE => 100], $summary['harvestModes'][7], 'les seules cultures qui récoltent en juillet');

	}

	/**
	 * Chaque tableau filtré donne, conduite par conduite, les fermes et les créneaux de la page sous les mêmes filtres,
	 * et n'a pas la conduite dont la page retombe sur tous les climats ou ne garde aucune culture. Le mélange plein
	 * champ et abri compte dans les deux modes, une altitude non renseignée dans aucun palier.
	 */
	public function testAFilteredTableGivesTheNumbersOfThePageUnderTheSameFilters(): void {

		$oceanic = $this->getStructuresOfClimate(Calendar::OCEANIC, 33);
		$mountain = $this->getStructuresOfClimate(Calendar::MOUNTAIN, 4);

		foreach(array_slice($oceanic, 0, 12) as $structureId) {
			$this->seed(self::PLANT, 3, 1, structureFirst: $structureId, harvestWeeks: [24], altitude: 200);
		}

		foreach(array_slice($oceanic, 12, 9) as $structureId) {
			$this->seed(self::PLANT, 7, 1, structureFirst: $structureId, harvestWeeks: [28], mode: \series\Series::MIX, altitude: 250);
		}

		foreach([...array_slice($oceanic, 21), ...$mountain] as $index => $structureId) {
			$this->seed(self::PLANT, 3, 1, structureFirst: $structureId, startAction: \series\Cultivation::SOWING, seedling: NULL, harvestWeeks: [20], mode: \series\Series::GREENHOUSE, altitude: ($index < 10) ? 800 : NULL);
		}

		$tables = CultivationMonthLib::compute();
		$ePlant = new \reference\Plant(['id' => self::PLANT]);
		$checked = [];

		foreach([NULL, Calendar::OCEANIC, Calendar::MOUNTAIN] as $climate) {
			foreach([NULL, '0-400', '700-1000'] as $altitude) {
				foreach([NULL, \series\Series::GREENHOUSE, \series\Series::OPEN_FIELD] as $mode) {
					foreach([\series\Cultivation::PLANTING, \series\Cultivation::SOWING] as $action) {

						$name = ($climate ?? 'tous').' / '.($altitude ?? 'toutes').' / '.($mode ?? 'tous').' / '.$action;

						$cropPlan = CultivationCropPlanLib::getCropPlan($ePlant, [
							'climate' => $climate,
							'altitude' => $altitude,
							'mode' => $mode,
							'action' => $action,
							'dominant' => CultivationLib::getDominantByPlant($ePlant),
						], NULL);

						$summary = $tables[CultivationMonthLib::getKey($climate, $altitude, $mode)]['summaries'][self::PLANT][$action] ?? NULL;

						if($cropPlan['climateFallback'] or $cropPlan['structures'] === 0) {
							$this->assertEquals(NULL, $summary, $name.' : pas de ligne');
							$checked[$cropPlan['climateFallback'] ? 'repli' : 'vide'] = TRUE;
							continue;
						}

						$this->assertEquals($cropPlan['structures'], $summary['structures'], $name);
						// L'accueil montre un mois dès 5 fermes, la page un créneau dès 10 : chaque créneau de la page est un mois de la ligne, au même nombre.
						$slotsPage = array_column($cropPlan['slots'], 'structures', 'month');
						$this->assertEquals($slotsPage, array_intersect_key($summary['slots'], $slotsPage), $name.' : créneaux');

						foreach(array_diff_key($summary['slots'], $slotsPage) as $structures) {
							$this->assertTrue($structures >= CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN and $summary['structures'] >= CultivationSetting::VARIETY_STRUCTURES_MIN, $name.' : mois de l\'accueil aux seuils d\'une variété');
						}

						foreach($cropPlan['slots'] as $slot) {
							$this->assertEquals($slot['modes'], $summary['slotModes'][$slot['month']], $name.' : abri du créneau '.$slot['month']);
						}

						$checked['ligne'] = TRUE;

					}
				}
			}
		}

		ksort($checked);

		$this->assertEquals(['ligne' => TRUE, 'repli' => TRUE, 'vide' => TRUE], $checked, 'le décor passe par une ligne, un repli de climat et un échantillon vide');

		$this->assertEquals(21, $tables[CultivationMonthLib::getKey(NULL, NULL, \series\Series::OPEN_FIELD)]['summaries'][self::PLANT][\series\Cultivation::PLANTING]['structures'], 'le mélange compte en plein champ');
		$this->assertEquals(9, $tables[CultivationMonthLib::getKey(NULL, NULL, \series\Series::GREENHOUSE)]['summaries'][self::PLANT][\series\Cultivation::PLANTING]['structures'], 'et sous abri');
		$this->assertEquals(10, $tables[CultivationMonthLib::getKey(NULL, '700-1000', NULL)]['summaries'][self::PLANT][\series\Cultivation::SOWING]['structures'], 'une altitude non renseignée n\'est dans aucun palier');

	}

	public function testTheDominantConductHasTheMostStructures(): void {

		$oceanic = $this->getStructuresOfClimate(Calendar::OCEANIC, 25);

		foreach(array_slice($oceanic, 0, 11) as $structureId) {
			$this->seed(self::PLANT, 3, 1, structureFirst: $structureId);
		}

		foreach(array_slice($oceanic, 11) as $structureId) {
			$this->seed(self::PLANT, 3, 1, structureFirst: $structureId, startAction: \series\Cultivation::SOWING, seedling: NULL);
		}

		$this->assertEquals(['action' => \series\Cultivation::SOWING], CultivationMonthLib::compute()[Calendar::OCEANIC]['dominants'][self::PLANT]);

	}

	public function testAClimateWithoutStructureLeavesThePlantOut(): void {

		$this->seed(self::PLANT, 3, 15);

		// Les structures du décor n'existent pas : aucune n'a de climat.
		$this->assertFalse(array_key_exists(self::PLANT, CultivationMonthLib::compute()[Calendar::MOUNTAIN]['plants']));
		$this->assertFalse(array_key_exists(self::PLANT, CultivationMonthLib::compute()[Calendar::MOUNTAIN]['harvests']));

	}

	/**
	 * La valeur rendue est celle que get() met en cache : rien sous le seuil n'y entre.
	 */
	public function testNoCellBelowTheThreshold(): void {

		$this->seed(self::PLANT, 3, 10);
		$this->seed(self::PLANT_RARE, 3, 3);

		$table = CultivationMonthLib::compute()[''];

		foreach($table['plants'] as $months) {
			foreach($months as $structures) {
				$this->assertTrue($structures === 0 or $structures >= CultivationSetting::SLOT_STRUCTURES_MIN);
			}
		}

		foreach($table['total'] as $structures) {
			$this->assertTrue($structures === 0 or $structures >= CultivationSetting::SLOT_STRUCTURES_MIN);
		}

	}

	/**
	 * Aucun décor ici : la transaction n'y change rien, et la valeur mise en cache est celle de la base.
	 * Sans préfixe, l'effacement viderait la clé que lit toute la dev.
	 */
	public function testAReadWithoutKeyComputesNothing(): void {

		\RedisCache::setPrefix('aggregate-cultivation-month-test-'.getmypid().':');

		try {

			$this->deleteKeys();

			$queries = \Database::getQueryCount();

			foreach([NULL, ...CultivationSetting::CLIMATES] as $climate) {

				$table = CultivationMonthLib::get($climate);

				$this->assertEquals([], $table['plants']);
				$this->assertEquals([], $table['harvests']);
				$this->assertEquals(0, array_sum($table['total']));
				$this->assertFalse((bool)\Cache::redis()->exists(CultivationMonthLib::CACHE_KEY.$climate), 'une lecture n\'écrit pas la clé : '.$climate);

			}

			$this->assertEquals($queries, \Database::getQueryCount());

		} finally {
			$this->deleteKeys();
			\RedisCache::setPrefix('');
		}

	}

	public function testAReadComesFromTheCache(): void {

		\RedisCache::setPrefix('aggregate-cultivation-month-test-'.getmypid().':');

		try {

			$this->deleteKeys();

			CultivationMonthLib::refresh();

			$queries = \Database::getQueryCount();

			CultivationMonthLib::get();

			$this->assertEquals($queries, \Database::getQueryCount());

		} finally {
			$this->deleteKeys();
			\RedisCache::setPrefix('');
		}

	}

}
?>
