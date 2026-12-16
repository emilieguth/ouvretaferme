<?php
namespace series;
/**
 * L'historique d'une espèce dans une structure (\aggregate\CultivationCropPlanLib::getStructureHistory()),
 * lu dans ses propres tables : saisons closes seulement, la série éditée exclue, l'itinéraire et l'origine
 * du plant demandés seuls.
 *
 * Lancement : dev/test package=series file=StructureHistory
 */
class StructureHistoryTest extends SeriesFixtureTest {

	/**
	 * Une culture passée d'une série à elle, aux colonnes que la projection lit. Les colonnes se posent par le
	 * modèle et non par `build()` : la semaine d'implantation et l'itinéraire se calculent depuis les
	 * interventions, que le test n'a pas besoin de monter pour éprouver la lecture de l'historique.
	 */
	private function createPast(\plant\Plant $ePlant, int $season, string $seedling, int $startWeek, array $harvestWeeks, ?array $harvestWeeksDone = NULL): Cultivation {

		$eSeries = $this->createSeries('Série passée '.uniqid(), $season);
		$eCultivation = $this->createCultivation($eSeries, $ePlant);

		Cultivation::model()->update($eCultivation, [
			'season' => $season,
			'startWeek' => $startWeek,
			'startAction' => ($seedling === Cultivation::SOWING) ? Cultivation::SOWING : Cultivation::PLANTING,
			'seedling' => $seedling,
			'harvestPeriodExpected' => Cultivation::WEEK,
			'harvestWeeksExpected' => $harvestWeeks,
			'harvestWeeks' => $harvestWeeksDone,
		]);

		return $eCultivation;

	}

	private function getPlantWithoutReference(): \plant\Plant {

		$ePlant = $this->createPlant();
		$ePlant['reference'] = new \reference\Plant();

		return $ePlant;

	}

	public function testPastSeasonsOnly(): void {

		$this->setClock('2027-06-15 10:00:00');

		$ePlant = $this->getPlantWithoutReference();

		$this->createPast($ePlant, 2026, Cultivation::YOUNG_PLANT_BOUGHT, 12, ['2026-W24', '2026-W25', '2026-W26']);
		$this->createPast($ePlant, 2027, Cultivation::YOUNG_PLANT_BOUGHT, 14, ['2027-W24']);

		$history = \aggregate\CultivationCropPlanLib::getStructureHistory($this->eStructure, $ePlant, Cultivation::PLANTING, Cultivation::YOUNG_PLANT_BOUGHT, new Series());

		$this->assertEquals([
			['week' => 12, 'season' => 2026, 'seedling' => NULL, 'growth' => 12, 'harvest' => 3],
		], $history, 'la saison en cours dit un plan, pas une pratique ; une espèce sans référence a son historique');

	}

	public function testActionAndSeedlingFilter(): void {

		$this->setClock('2027-06-15 10:00:00');

		$ePlant = $this->getPlantWithoutReference();

		$this->createPast($ePlant, 2026, Cultivation::YOUNG_PLANT_BOUGHT, 12, ['2026-W24']);
		$this->createPast($ePlant, 2025, Cultivation::YOUNG_PLANT, 13, ['2025-W30']);
		$this->createPast($ePlant, 2024, Cultivation::SOWING, 15, ['2024-W30']);

		$weeks = fn(string $action, ?string $seedling) => array_column(\aggregate\CultivationCropPlanLib::getStructureHistory($this->eStructure, $ePlant, $action, $seedling, new Series()), 'week');

		$this->assertEquals([12], $weeks(Cultivation::PLANTING, Cultivation::YOUNG_PLANT_BOUGHT));
		$this->assertEquals([13], $weeks(Cultivation::PLANTING, Cultivation::YOUNG_PLANT));
		$this->assertEquals([15], $weeks(Cultivation::SOWING, NULL));

	}

	public function testEditedSeriesExcluded(): void {

		$this->setClock('2027-06-15 10:00:00');

		$ePlant = $this->getPlantWithoutReference();

		$eCultivation = $this->createPast($ePlant, 2026, Cultivation::YOUNG_PLANT_BOUGHT, 12, ['2026-W24']);
		$this->createPast($ePlant, 2025, Cultivation::YOUNG_PLANT_BOUGHT, 13, ['2025-W24']);

		$history = \aggregate\CultivationCropPlanLib::getStructureHistory($this->eStructure, $ePlant, Cultivation::PLANTING, Cultivation::YOUNG_PLANT_BOUGHT, $eCultivation['series']);

		$this->assertEquals([13], array_column($history, 'week'));

	}

	public function testOtherPlantIgnored(): void {

		$this->setClock('2027-06-15 10:00:00');

		$ePlant = $this->getPlantWithoutReference();

		$this->createPast($this->getPlantWithoutReference(), 2026, Cultivation::YOUNG_PLANT_BOUGHT, 12, ['2026-W24']);

		$this->assertEquals([], \aggregate\CultivationCropPlanLib::getStructureHistory($this->eStructure, $ePlant, Cultivation::PLANTING, Cultivation::YOUNG_PLANT_BOUGHT, new Series()));

	}

	public function testDoneHarvestBeforeExpected(): void {

		$this->setClock('2027-06-15 10:00:00');

		$ePlant = $this->getPlantWithoutReference();

		$this->createPast($ePlant, 2026, Cultivation::YOUNG_PLANT_BOUGHT, 12, ['2026-W24', '2026-W25', '2026-W26'], ['2026-W27', '2026-W28']);

		$history = \aggregate\CultivationCropPlanLib::getStructureHistory($this->eStructure, $ePlant, Cultivation::PLANTING, Cultivation::YOUNG_PLANT_BOUGHT, new Series());

		$this->assertEquals([15, 2], [$history[0]['growth'], $history[0]['harvest']], 'ce que la structure a récolté passe avant ce qu\'elle avait prévu');

	}

}
?>
