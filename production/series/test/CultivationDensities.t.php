<?php
namespace series;

/**
 * Les densités que le menu « Reprendre une densité » propose depuis les séries de la structure : celles de
 * cette espèce, à cette largeur et dans ce mode, les plus employées d'abord, trois au plus.
 *
 * Lancement : dev/test package=series file=CultivationDensities
 */
class CultivationDensitiesTest extends SeriesFixtureTest {

	private function createDensity(\plant\Plant $ePlant, int $rows, float $plantSpacing, int $season = 0, string $name = 'Série'): Series {

		$eSeries = $this->createSeriesBed($name);

		if($season !== 0) {
			// Une saison passée n'est pas ce que le formulaire vérifie ici, et le décor n'a que faire de ses bornes.
			Series::model()->update($eSeries, ['season' => $season]);
		}

		$eCultivation = $this->createCultivation($eSeries, $ePlant);

		// `build()` calculerait la densité, que cette lecture ignore : seules ces deux colonnes la fondent.
		Cultivation::model()->update($eCultivation, ['rows' => $rows, 'plantSpacing' => $plantSpacing]);

		return $eSeries;

	}

	private function getQuery(array $values = []): Series {

		return new Series($values + [
			'structure' => $this->eStructure,
			'bedWidth' => 80,
			'mode' => Series::OPEN_FIELD,
		]);

	}

	public function testMostUsedFirstThenMostRecent(): void {

		$ePlant = $this->createPlant();

		$this->createDensity($ePlant, 3, 30.0, $this->getSeason() - 2);
		$this->createDensity($ePlant, 5, 10.0);
		$this->createDensity($ePlant, 5, 10.0);
		$this->createDensity($ePlant, 2, 40.0);

		$this->assertEquals([
			['rows' => 5, 'plantSpacing' => 10.0, 'series' => 2],
			['rows' => 2, 'plantSpacing' => 40.0, 'series' => 1],
			['rows' => 3, 'plantSpacing' => 30.0, 'series' => 1],
		], CultivationLib::getDensitiesByPlant($this->getQuery(), $ePlant));

	}

	public function testBoundedToTheTop(): void {

		$ePlant = $this->createPlant();

		foreach([1, 2, 3, 4] as $rows) {
			$this->createDensity($ePlant, $rows, 10.0);
		}

		$this->assertEquals(SeriesSetting::DENSITIES_TOP, count(CultivationLib::getDensitiesByPlant($this->getQuery(), $ePlant)));

	}

	public function testOtherWidthModeAndPlantAreLeftOut(): void {

		$ePlant = $this->createPlant();

		$this->createDensity($ePlant, 5, 10.0);
		$this->createDensity($this->createPlant(), 4, 12.0);

		$this->assertEquals([], CultivationLib::getDensitiesByPlant($this->getQuery(['bedWidth' => 120]), $ePlant));
		$this->assertEquals([], CultivationLib::getDensitiesByPlant($this->getQuery(['mode' => Series::GREENHOUSE]), $ePlant));
		$this->assertEquals([5], array_column(CultivationLib::getDensitiesByPlant($this->getQuery(), $ePlant), 'rows'));

	}

	public function testOtherStructureIsLeftOut(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$ePlant = $this->createPlant();

		$this->createDensity($ePlant, 5, 10.0);

		$this->assertEquals([], CultivationLib::getDensitiesByPlant($this->getQuery(['structure' => $this->getStructureForeign()]), $ePlant));

	}

	public function testDensityWrittenOrWithoutRowsIsLeftOut(): void {

		$ePlant = $this->createPlant();

		$this->createCultivation($this->createSeriesBed(), $ePlant);

		$this->assertEquals([], CultivationLib::getDensitiesByPlant($this->getQuery(), $ePlant));

	}

}
?>
