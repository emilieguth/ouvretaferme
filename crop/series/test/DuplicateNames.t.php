<?php
namespace series;

/**
 * Le nom de chaque copie quand plusieurs séries se dupliquent ensemble (décidé le 2026-12-16).
 *
 * Chaque copie porte le nom tapé sous sa série, posté en `name[série][0]` comme pour une série seule, et validé par le
 * même build() : un nom vide ou trop long refuse toute la duplication.
 *
 * Lancement : dev/test package=series file=DuplicateNames
 */
class DuplicateNamesTest extends \planning\HarvestFixtureTest {

	/**
	 * @param array $names Par nom de série, le nom posté pour sa copie
	 * @return array L'action de la route, puis les noms des copies par nom de série
	 */
	private function post(array $names): array {

		$cSeries = [];

		foreach(array_keys($names) as $name) {
			$cSeries[$name] = $this->createSeries($name);
		}

		$input = [
			'structure' => $this->eStructure['id'],
			'ids' => array_map(fn(Series $eSeries) => $eSeries['id'], array_values($cSeries)),
			'season' => $this->getSeason(),
			'name' => [],
			'taskInterval' => [],
			'copyPlaces' => 0,
		];

		foreach($names as $name => $copyName) {
			$input['name'][$cSeries[$name]['id']] = [$copyName];
			$input['taskInterval'][$cSeries[$name]['id']] = [0];
		}

		$action = $this->executePage('series/series:doDuplicate', $input, 'POST');

		$copies = [];

		foreach($cSeries as $name => $eSeries) {
			$copies[$name] = Series::model()
				->select('name')
				->whereDuplicateOf($eSeries)
				->getColumn('name');
		}

		return [$action, $copies];

	}

	public function testSeveralSeriesRenamed(): void {

		[$action, $copies] = $this->post(['Annuelle A' => 'Annuelle A tardive', 'Annuelle B' => 'Annuelle B sous abri']);

		$this->assertFalse($action instanceof \NotExpectedAction or $action instanceof \FailAction, 'deux séries renommées passent');
		$this->assertEquals(['Annuelle A' => ['Annuelle A tardive'], 'Annuelle B' => ['Annuelle B sous abri']], $copies, 'chaque copie prend le nom tapé sous sa série');

	}

	public function testEmptyNameRefused(): void {

		[$action, $copies] = $this->post(['Annuelle A' => 'Annuelle A tardive', 'Annuelle B' => '']);

		$this->assertTrue($action instanceof \FailAction, 'un nom vide refuse la duplication');
		$this->assertEquals(['Annuelle A' => [], 'Annuelle B' => []], $copies, 'aucune copie, pas même celle qui a un nom');

	}

	public function testLongNameRefused(): void {

		$length = Series::model()->getPropertyRange('name')[1];

		[$action, $copies] = $this->post(['Annuelle A' => str_repeat('a', $length + 1), 'Annuelle B' => 'Annuelle B sous abri']);

		$this->assertTrue($action instanceof \FailAction, 'un nom de '.($length + 1).' caractères refuse la duplication');
		$this->assertEquals(['Annuelle A' => [], 'Annuelle B' => []], $copies, 'aucune copie');

	}

}
?>
