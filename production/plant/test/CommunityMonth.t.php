<?php
namespace plant;

/**
 * Les espèces d'un mois sur un tableau écrit à la main, le retour de la page d'une espèce, et le verrou de ceux que la
 * bibliothèque ne sert pas.
 *
 * Lancement : dev/test package=plant file=CommunityMonth
 */
class CommunityMonthTest extends \Test {

	private function getTable(array $plants): array {

		return [
			'total' => array_fill(1, 12, 100),
			'plants' => $plants,
		];

	}

	private function getMonths(int $month, int $structures): array {
		return array_replace(array_fill(1, 12, 0), [$month => $structures]);
	}

	private function getPlants(array $names): \Collection {

		$cPlant = new \Collection();

		foreach($names as $id => $name) {
			$cPlant[$id] = new \reference\Plant(['id' => $id, 'name' => $name, 'fqn' => strtolower($name)]);
		}

		return $cPlant;

	}

	public function testBackReturnsToThePanelOnlyWithASeason(): void {

		$eStructure = new \structure\Structure(['id' => 1]);

		$this->assertEquals('/series/series:createFrom?structure=1&season=2026', CommunityMonthUi::urlBack($eStructure, ['seasonCreate' => 2026, 'month' => 3]));
		$this->assertEquals(CommunityUi::urlHome($eStructure, ['month' => 3]), CommunityMonthUi::urlBack($eStructure, ['seasonCreate' => NULL, 'month' => 3]));

	}

	public function testHomeKeepsTheSeasonOfThePanel(): void {

		$eStructure = new \structure\Structure(['id' => 1]);

		$this->assertTrue(str_contains(CommunityUi::urlHome($eStructure, ['month' => 3, 'seasonCreate' => 2027]), 'seasonCreate=2027'));
		$this->assertFalse(str_contains(CommunityUi::urlHome($eStructure, ['month' => 3, 'seasonCreate' => NULL]), 'seasonCreate'));

	}

	public function testPlantsAreSortedByStructuresThenName(): void {

		$cPlant = CommunityMonthLib::getPlants([
			1 => $this->getMonths(3, 20),
			2 => $this->getMonths(3, 50),
			3 => $this->getMonths(3, 20),
		], $this->getPlants([1 => 'Navet', 2 => 'Laitue', 3 => 'Carotte']), 3);

		$this->assertEquals(['Laitue', 'Carotte', 'Navet'], array_values($cPlant->getColumn('name')));
		$this->assertEquals(50, $cPlant->first()['structures']);

	}

	public function testPlantOutOfTheMonthOrOutOfTheListHasNoCard(): void {

		$cPlant = CommunityMonthLib::getPlants([
			1 => $this->getMonths(3, 20),
			2 => $this->getMonths(4, 50),
			3 => $this->getMonths(3, 90),
		], $this->getPlants([1 => 'Navet', 2 => 'Laitue']), 3);

		$this->assertEquals(['Navet'], array_values($cPlant->getColumn('name')));

	}

	public function testCardsStopAtTheLimit(): void {

		$plants = [];
		$names = [];

		for($id = 1; $id <= PlantSetting::COMMUNITY_MONTH_PLANTS + 3; $id++) {
			$plants[$id] = $this->getMonths(3, 100 + $id);
			$names[$id] = 'Espèce '.$id;
		}

		$plan = CommunityMonthLib::buildPlan($this->getTable($plants), $this->getPlants($names), 3);

		$this->assertEquals(PlantSetting::COMMUNITY_MONTH_PLANTS, $plan['cPlant']->count());
		$this->assertEquals(100 + PlantSetting::COMMUNITY_MONTH_PLANTS + 3, $plan['cPlant']->first()['structures']);

	}

	public function testBarsAreScaledOnTheirOwnLine(): void {

		$months = array_replace(array_fill(1, 12, 0), [3 => 20, 4 => 40]);

		$plan = CommunityMonthLib::buildPlan($this->getTable([1 => $months]), $this->getPlants([1 => 'Navet']), 3);

		$bars = $plan['cPlant']->first()['bars'];

		$this->assertEquals(0.5, $bars[3]);
		$this->assertEquals(1.0, $bars[4]);
		$this->assertEquals(0.0, $bars[5]);

	}

	public function testMonthWithoutPlantKeepsTheYear(): void {

		$plan = CommunityMonthLib::buildPlan($this->getTable([1 => $this->getMonths(4, 20)]), $this->getPlants([1 => 'Navet']), 3);

		$this->assertTrue($plan['cPlant']->empty());
		$this->assertEquals(12, count($plan['bars']));

	}

	public function testEmptyTableHasNoPlan(): void {

		$plan = CommunityMonthLib::buildPlan([
			'total' => array_fill(1, 12, 0),
			'plants' => [],
		], new \Collection(), 3);

		$this->assertEquals([], $plan);

	}

	/**
	 * Les productions se lisent dans l'élément (`cProduction`, Structure::productions()) : c'est l'état de la
	 * structure que le test éprouve, sans rien écrire. L'adhésion et le consentement n'y changent rien.
	 */
	public function testStructureWithoutVegetablesHasNoPlanAndNoQuery(): void {

		$queries = \Database::getQueryCount();

		foreach(['arboriculture', 'grande-culture'] as $production) {

			$eStructure = new \structure\Structure([
				'id' => 1,
				'type' => \structure\Structure::PRODUCER,
				'membership' => TRUE,
				'consentData' => TRUE,
				'cProduction' => new \Collection([new \structure\Production(['fqn' => $production])]),
			]);

			$this->assertEquals([], CommunityMonthLib::getPlan($eStructure, 3));

		}

		$this->assertEquals($queries, \Database::getQueryCount());

	}

}
?>
