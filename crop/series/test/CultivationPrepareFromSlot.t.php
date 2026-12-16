<?php
namespace series;

/**
 * Ce qu'un créneau de la bibliothèque préremplit dans une série neuve, depuis le formulaire ouvert
 * sur ce créneau : le mode, l'origine du plant et l'implantation, la pépinière et la récolte se
 * reprenant ensuite du même créneau (\plant\CommunitySlotCreate). Rien n'est écrit, les éléments se
 * montent ici.
 *
 * Lancement : dev/test package=series file=CultivationPrepareFromSlot
 */
class CultivationPrepareFromSlotTest extends \Test {

	private function getSlot(array $values = []): array {

		return $values + [
			'modes' => [Series::OPEN_FIELD => 8, Series::GREENHOUSE => 2],
			'startWeek' => ['median' => 12],
		];

	}

	private function prepare(array $slot, string $action, ?string $seedling, \plant\Variety $eVariety = new \plant\Variety()): array {

		$eSeries = new Series(['season' => 2027]);
		$eCultivation = new Cultivation();

		CultivationLib::prepareFromSlot($eSeries, $eCultivation, $slot, $action, $seedling, $eVariety);

		return [$eSeries, $eCultivation];

	}

	public function testSowing(): void {

		[$eSeries, $eCultivation] = $this->prepare($this->getSlot(), Cultivation::SOWING, NULL);

		$this->assertEquals(Series::OPEN_FIELD, $eSeries['mode']);
		$this->assertEquals(Cultivation::SOWING, $eCultivation['seedling']);
		$this->assertEquals([ACTION_SEMIS_DIRECT => '2027-W12'], $eCultivation['actions']);
		$this->assertFalse($eCultivation->offsetExists('harvestWeeksExpected'), 'la récolte du créneau, en semaines absolues, ne se pose plus');

	}

	public function testPlantingGivesOnlyItsPlantation(): void {

		[, $eCultivation] = $this->prepare($this->getSlot(), Cultivation::PLANTING, Cultivation::YOUNG_PLANT);

		$this->assertEquals(Cultivation::YOUNG_PLANT, $eCultivation['seedling']);
		$this->assertEquals([ACTION_PLANTATION => '2027-W12'], $eCultivation['actions'], 'la pépinière se compte depuis la plantation');

	}

	public function testBoughtPlant(): void {

		[, $eCultivation] = $this->prepare($this->getSlot(), Cultivation::PLANTING, Cultivation::YOUNG_PLANT_BOUGHT);

		$this->assertEquals(Cultivation::YOUNG_PLANT_BOUGHT, $eCultivation['seedling'], 'le plant vient des filtres de la page, le plus pratiqué de l\'espèce à son ouverture');
		$this->assertEquals([ACTION_PLANTATION => '2027-W12'], $eCultivation['actions']);

	}

	public function testGreenhouseWhenItIsTheMostPractised(): void {

		[$eSeries] = $this->prepare($this->getSlot(['modes' => [Series::GREENHOUSE => 5]]), Cultivation::SOWING, NULL);

		$this->assertEquals(Series::GREENHOUSE, $eSeries['mode']);

	}

	public function testVarietyNamedOrAbsent(): void {

		[, $eCultivation] = $this->prepare($this->getSlot(), Cultivation::SOWING, NULL, new \plant\Variety(['name' => 'Nantaise']));

		$this->assertEquals('Nantaise', $eCultivation['cSlice']->first()['variety']['name']);
		$this->assertEquals(100, $eCultivation['cSlice']->first()['partPercent']);

		[, $eCultivation] = $this->prepare($this->getSlot(), Cultivation::SOWING, NULL);

		$this->assertFalse($eCultivation->offsetExists('cSlice'), 'sans variété, la culture garde sa répartition vide');

	}

	public function testWeekOfSeasonBounds(): void {

		$this->assertEquals('2027-W01', CultivationLib::getWeekOfSeason(2027, 1));
		$this->assertEquals('2027-W52', CultivationLib::getWeekOfSeason(2027, 52));
		$this->assertEquals('2028-W01', CultivationLib::getWeekOfSeason(2027, 53));
		$this->assertEquals('2026-W52', CultivationLib::getWeekOfSeason(2027, 0));
		$this->assertEquals('2026-W01', CultivationLib::getWeekOfSeason(2027, -51));

	}

}
?>
