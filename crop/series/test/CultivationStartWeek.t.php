<?php
namespace series;

/**
 * La semaine de début d'une culture (`Cultivation::getStartWeek()`) lue depuis `startWeek`, qui compte
 * les semaines de la saison et déborde des deux côtés, cent par année d'écart : moins cent pour l'année
 * d'avant, plus cent pour l'année d'après, comme le lit l'itinéraire (`sequence\CropUi`, `$years[1]`).
 *
 * Relevé le 11/11 : une semaine de l'année d'après rendait celle de l'année d'avant, deux ans d'écart,
 * pour une plantation de la saison 2026 faite en 2027-W05. Relevé le 12/11 : au-delà d'un an d'écart,
 * l'année restait à un an de la saison et la semaine sortait négative (-162 rendait 2025-W-62).
 * Aucun test ne touche la base.
 */
class CultivationStartWeekTest extends \Test {

	public function testTheStartWeekFollowsTheSeasonOnBothSides(): void {

		$this->assertEquals('2026-W12', new Cultivation(['startWeek' => 12])->getStartWeek(2026), 'une semaine de la saison');
		$this->assertEquals('2025-W50', new Cultivation(['startWeek' => -50])->getStartWeek(2026), "moins cent, l'année d'avant");
		$this->assertEquals('2027-W05', new Cultivation(['startWeek' => 105])->getStartWeek(2026), "plus cent, l'année d'après");
		$this->assertEquals('2024-W38', new Cultivation(['startWeek' => -162])->getStartWeek(2026), 'moins deux cents, deux ans avant');
		$this->assertEquals('2024-W52', new Cultivation(['startWeek' => -148])->getStartWeek(2026), 'deux ans avant, fin d\'année');
		$this->assertEquals('2023-W52', new Cultivation(['startWeek' => -248])->getStartWeek(2026), 'trois ans avant');
		$this->assertEquals('2028-W05', new Cultivation(['startWeek' => 205])->getStartWeek(2026), 'deux ans après');
		$this->assertEquals('2029-W05', new Cultivation(['startWeek' => 305])->getStartWeek(2026), 'trois ans après');

	}

}
?>
