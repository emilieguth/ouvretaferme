<?php
namespace aggregate;

require_once __DIR__.'/ClimateStructuresFixture.php';

/**
 * Le tableau espèce par mois de récolte de l'accueil : ses seuils, qui sont ceux d'une variété, 10 fermes dans l'échantillon
 * et 5 dans le mois, sans la part minimale d'un créneau.
 *
 * Le décor passe par compute(), jamais par get() ni refresh() : le redis est partagé et aucune transaction
 * ne le défait, un décor mis en cache serait servi à toutes les sessions de dev.
 *
 * Lancement : dev/test package=aggregate file=CultivationHarvestMonth
 */
class CultivationHarvestMonthTest extends \dev\TransactionTest {

	use ClimateStructuresFixture;

	// Hors du référentiel, pour ne se mêler à aucune ligne de la copie de production.
	private const PLANT = 90000001;
	private const STRUCTURE_FIRST = 90000000;

	protected function getTransactionModel(): \ModuleModel {
		return Cultivation::model();
	}

	/**
	 * Le décor écrit la table directement : une ligne de l'agrégat n'a pas de chemin d'écriture du produit
	 * hors de la projection, donc pas de build() qui l'aurait vérifiée, et le test veut précisément des
	 * valeurs que la projection n'écrit pas toutes ensemble.
	 */
	private function seed(array $harvestWeeks, int $structures, int $structureSeries = 11, bool $online = TRUE, int $structureFirst = self::STRUCTURE_FIRST): void {

		for($index = 0; $index < $structures; $index++) {

			$eCultivation = new Cultivation([
				'plant' => new \reference\Plant(['id' => self::PLANT]),
				'seriesCultivation' => 1,
				'structure' => new \structure\Structure(['id' => $structureFirst + $index]),
				'season' => 2026,
				'startAction' => \series\Cultivation::PLANTING,
				'seedling' => \series\Cultivation::YOUNG_PLANT,
				'mode' => \series\Series::OPEN_FIELD,
				'use' => \series\Series::BED,
				'startWeek' => 10,
				'month' => 3,
				'harvestPeriod' => \series\Cultivation::WEEK,
				'harvestWeeks' => $harvestWeeks,
				'structureSeries' => $structureSeries,
				'online' => $online,
			]);

			Cultivation::model()->insert($eCultivation);

		}

	}

	public function testAClimateCountsItsStructuresOnly(): void {

		$oceanic = $this->getStructuresOfClimate(Calendar::OCEANIC, 12);
		$continental = $this->getStructuresOfClimate(Calendar::CONTINENTAL, 14);

		foreach([...$oceanic, ...$continental] as $structureId) {
			$this->seed([$this->getWeek(6)], 1, structureFirst: $structureId);
		}

		$this->assertEquals(26, CultivationMonthLib::compute()['']['harvests'][self::PLANT][6]);
		$this->assertEquals(12, CultivationMonthLib::compute()[Calendar::OCEANIC]['harvests'][self::PLANT][6]);
		$this->assertEquals(14, CultivationMonthLib::compute()[Calendar::CONTINENTAL]['harvests'][self::PLANT][6]);

	}

	public function testRefreshRewritesEveryClimate(): void {

		$climates = [NULL, ...CultivationSetting::CLIMATES];

		// Sous préfixe : ni le décor ni ce refresh() n'atteignent les clés que lit toute la dev.
		\RedisCache::setPrefix('aggregate-cultivation-harvest-month-test-'.getmypid().':');

		try {

			foreach($climates as $climate) {
				\Cache::redis()->delete(CultivationMonthLib::CACHE_KEY.$climate);
			}

			CultivationMonthLib::refresh();

			foreach($climates as $climate) {
				$this->assertTrue((bool)\Cache::redis()->exists(CultivationMonthLib::CACHE_KEY.$climate), 'clé absente : '.$climate);
			}

		} finally {

			// refresh() écrit un tableau par jeu de filtres : chacun s'efface, sans quoi le préfixe du test reste sept jours en Redis.
			foreach(CultivationCropPlanLib::getViewFilters() as [$climate, $altitude, $mode]) {
				\Cache::redis()->delete(CultivationMonthLib::CACHE_KEY.CultivationMonthLib::getKey($climate, $altitude, $mode));
			}

			\RedisCache::setPrefix('');

		}

	}

	private function getWeek(int $month, int $rank = 0): int {

		$weeks = [];

		for($week = 1; $week <= 52; $week++) {
			if(CultivationProjectionLib::getMonth($week) === $month) {
				$weeks[] = $week;
			}
		}

		return $weeks[$rank];

	}

	public function testBelowFiveStructuresTheCellIsZero(): void {

		$this->seed([$this->getWeek(3)], 10);
		$this->seed([$this->getWeek(4)], 5, structureFirst: self::STRUCTURE_FIRST + 100);
		$this->seed([$this->getWeek(5)], 4, structureFirst: self::STRUCTURE_FIRST + 200);

		$plants = CultivationMonthLib::compute()['']['harvests'];

		$this->assertEquals(10, $plants[self::PLANT][3]);
		$this->assertEquals(5, $plants[self::PLANT][4]);
		$this->assertEquals(0, $plants[self::PLANT][5]);

	}

	public function testBelowTenStructuresInTheSampleNoCell(): void {

		$this->seed([$this->getWeek(3)], 9);

		$this->assertEquals(array_fill(1, 12, 0), CultivationMonthLib::compute()['']['harvests'][self::PLANT]);

	}

	public function testTwoWeeksOfAMonthCountOnce(): void {

		$this->seed([$this->getWeek(3), $this->getWeek(3, 1)], 10);

		$this->assertEquals(10, CultivationMonthLib::compute()['']['harvests'][self::PLANT][3]);

	}

	public function testHarvestOverSeveralMonthsCountsInEach(): void {

		$this->seed([$this->getWeek(3), $this->getWeek(4)], 10);

		$plants = CultivationMonthLib::compute()['']['harvests'];

		$this->assertEquals(10, $plants[self::PLANT][3]);
		$this->assertEquals(10, $plants[self::PLANT][4]);
		$this->assertEquals(0, $plants[self::PLANT][5]);

	}

	public function testStructureWithTenSeriesIsLeftOut(): void {

		$this->seed([$this->getWeek(3)], 10, structureSeries: 10);

		$this->assertEquals(FALSE, array_key_exists(self::PLANT, CultivationMonthLib::compute()['']['harvests']));

	}

	public function testOfflineIsLeftOut(): void {

		$this->seed([$this->getWeek(3)], 10, online: FALSE);

		$this->assertEquals(FALSE, array_key_exists(self::PLANT, CultivationMonthLib::compute()['']['harvests']));

	}

	public function testNoShareOnTheHome(): void {

		$this->seed([$this->getWeek(3)], 340);
		$this->seed([$this->getWeek(4)], 5, structureFirst: self::STRUCTURE_FIRST + 1000);

		$plants = CultivationMonthLib::compute()['']['harvests'];

		$this->assertEquals(340, $plants[self::PLANT][3]);
		$this->assertEquals(5, $plants[self::PLANT][4], '5 fermes sur 345 passent, sous les 3 % d\'un créneau');

	}

	public function testShareIgnoresStructuresWithoutHarvest(): void {

		// 10 fermes sur 10 qui récoltent, quel que soit le nombre de celles qui n'ont rien prévu.
		$this->seed([$this->getWeek(3)], 10);
		$this->seed([], 400, structureFirst: self::STRUCTURE_FIRST + 1000);

		$this->assertEquals(10, CultivationMonthLib::compute()['']['harvests'][self::PLANT][3]);

	}

	public function testNoCellBelowTheThresholds(): void {

		$this->seed([$this->getWeek(3)], 10);
		$this->seed([$this->getWeek(4)], 4, structureFirst: self::STRUCTURE_FIRST + 100);

		$cells = array_merge(...array_values(CultivationMonthLib::compute()['']['harvests']));
		$cellsBelow = array_filter($cells, fn(int $structures) => ($structures > 0 and $structures < CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN));

		$this->assertEquals([], $cellsBelow);

	}

	public function testEveryWeekFallsInAMonth(): void {

		$weeks = [];

		for($month = 1; $month <= 12; $month++) {
			$weeks[] = $this->getWeek($month);
		}

		$this->seed($weeks, 10);

		$this->assertEquals(array_fill(1, 12, 10), CultivationMonthLib::compute()['']['harvests'][self::PLANT]);

	}

}
?>
