<?php
namespace map;

/**
 * Une espèce exclue du suivi des rotations (`Configuration.rotationExclude`) ne déclenche pas l'alerte de la page
 * Rotations (`BedLib::getFamilyReturns()`) : un chou-fleur posé après des radis botte exclus, de la même famille, ne
 * revient pas sur sa famille. Les éléments sont montés en mémoire, sans base.
 *
 * Les familles se comptent par année d'implantation (`\series\Cultivation::getRotationYear()`), que `startWeek` donne
 * depuis la saison : un chou de la saison 2026 planté en 2025 (`startWeek` négatif) compte en 2025.
 *
 * Lancement : dev/test package=map file=RotationExclude
 */
class RotationExcludeTest extends \Test {

	private const BRASSICA = 19;
	private const RADISH = 60;
	private const CAULIFLOWER = 61;

	private function getPlace(int $seriesId, int $season, int $plantId, ?int $startWeek = NULL, string $cycle = \series\Series::ANNUAL): \series\Place {

		return new \series\Place([
			'series' => new \series\Series([
				'id' => $seriesId,
				'cycle' => $cycle,
				'perennialFirst' => new \series\Series(),
				'cCultivation' => new \Collection([
					new \series\Cultivation([
						'season' => $season,
						'startWeek' => $startWeek,
						'plant' => new \plant\Plant([
							'id' => $plantId,
							'family' => new \reference\PlantFamily(['id' => self::BRASSICA]),
						]),
					]),
				]),
			]),
		]);

	}

	private function getPlaces(): \Collection {

		return new \Collection([
			$this->getPlace(1, 2025, self::RADISH),
			$this->getPlace(2, 2026, self::CAULIFLOWER),
		]);

	}

	public function testExcludedPlantDoesNotAlert(): void {

		$this->assertEquals([], BedLib::getFamilyReturns($this->getPlaces(), 2026, 4, [self::RADISH]));

	}

	public function testPlantAlertsWhenNotExcluded(): void {

		$this->assertEquals([2026 => ['gap' => 1, 'families' => [self::BRASSICA => 1]]], BedLib::getFamilyReturns($this->getPlaces(), 2026, 4, []));

	}

	public function testRotationYearIsTheYearOfImplantation(): void {

		$getYear = fn(\series\Place $ePlace) => $ePlace['series']['cCultivation']->first()->getRotationYear($ePlace['series']);

		$this->assertEquals(2025, $getYear($this->getPlace(1, 2026, self::CAULIFLOWER, -60)), 'semaine 40 de l\'année d\'avant');
		$this->assertEquals(2025, $getYear($this->getPlace(1, 2026, self::CAULIFLOWER, -100)), 'semaine 0 de l\'année d\'avant');
		$this->assertEquals(2024, $getYear($this->getPlace(1, 2026, self::CAULIFLOWER, -101)), 'semaine 52 de deux ans avant');
		$this->assertEquals(2026, $getYear($this->getPlace(1, 2026, self::CAULIFLOWER, 12)), 'semaine 12 de la saison');
		$this->assertEquals(2026, $getYear($this->getPlace(1, 2026, self::CAULIFLOWER)), 'une culture sans implantation reste à sa saison');
		$this->assertEquals(2026, $getYear($this->getPlace(1, 2026, self::CAULIFLOWER, -60, \series\Series::PERENNIAL)), 'une pérenne reste à sa saison');

	}

	public function testReturnIsCountedOnTheYearOfImplantation(): void {

		// Un chou-fleur de la saison 2026 planté en 2025, après des radis de 2024 : le retour tombe en 2025, à un an
		$cPlace = new \Collection([
			$this->getPlace(1, 2024, self::RADISH),
			$this->getPlace(2, 2026, self::CAULIFLOWER, -60),
		]);

		$this->assertEquals([2025 => ['gap' => 1, 'families' => [self::BRASSICA => 1]]], BedLib::getFamilyReturns($cPlace, 2026, 4, []));

		// Planté en 2026, le même chou-fleur revient deux ans après les radis
		$cPlace = new \Collection([
			$this->getPlace(1, 2024, self::RADISH),
			$this->getPlace(2, 2026, self::CAULIFLOWER, 12),
		]);

		$this->assertEquals([2026 => ['gap' => 2, 'families' => [self::BRASSICA => 2]]], BedLib::getFamilyReturns($cPlace, 2026, 4, []));

	}

}
?>
