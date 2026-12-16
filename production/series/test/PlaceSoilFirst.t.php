<?php
namespace series;

/**
 * Le mois où le panneau de placement d'une série ouvre l'axe de trente-six mois (`PlaceLib::getSoilFirst()`), compté
 * depuis janvier de l'année qui précède la saison.
 *
 * Signalé le 2026-12-11 : des patates douces de la saison 2028, plantées en octobre 2027, ne se voyaient pas depuis le
 * panneau, qui ne montrait que les douze mois de 2028. Le panneau court désormais sur l'axe de la Liste et s'ouvre sur
 * le mois où la série prend sa planche.
 *
 * Le test est pur : les séries sont construites en mémoire. La semaine calculée vaut « semaine ISO + (année ISO -
 * saison) × 100 » (`Series::calculatedBed()`).
 *
 * Lancement : dev/test package=series file=PlaceSoilFirst
 */
class PlaceSoilFirstTest extends \Test {

	private const SEASON = 2028;

	private function series(?int $start, ?int $stop, string $cycle = Series::ANNUAL, ?int $perennialSeason = NULL, ?int $perennialLifetime = NULL, int $season = self::SEASON): Series {

		return new Series([
			'season' => $season,
			'cycle' => $cycle,
			'perennialSeason' => $perennialSeason,
			'perennialLifetime' => $perennialLifetime,
			'bedStartCalculated' => $start,
			'bedStopCalculated' => $stop,
		]);

	}

	// Semaine 12 de 2028, jeudi 23 mars : mars de la saison, douze mois après janvier de 2027
	public function testASeriesOfTheSeasonOpensOnItsMonth(): void {
		$this->assertEquals(14, PlaceLib::getSoilFirst($this->series(12, 30)));
	}

	// Semaine 41 de 2027, jeudi 14 octobre : octobre de la saison d'avant
	public function testASeriesPlantedTheAutumnBeforeOpensInTheSeasonBefore(): void {
		$this->assertEquals(9, PlaceLib::getSoilFirst($this->series(-59, 20)));
	}

	// Semaine 1 de 2028, jeudi 6 janvier : janvier de la saison
	public function testASeriesOfTheFirstWeekOpensOnJanuary(): void {
		$this->assertEquals(12, PlaceLib::getSoilFirst($this->series(1, 20)));
	}

	// Semaine 36 de 2026, du lundi 31 août au dimanche 6 septembre, pour la saison 2027 : septembre, le mois de son jeudi
	public function testAWeekStartingAtTheEndOfAMonthOpensOnTheMonthOfItsThursday(): void {
		$this->assertEquals(8, PlaceLib::getSoilFirst($this->series(-64, 12, season: 2027)));
	}

	// Une pérenne installée tient sa planche dès la semaine 1 de la saison, quelle que soit sa semaine calculée
	public function testAnInstalledPerennialOpensOnJanuary(): void {
		$this->assertEquals(12, PlaceLib::getSoilFirst($this->series(NULL, NULL, Series::PERENNIAL, 2, 5)));
	}

	// La semaine 1 de 2026 commence le lundi 29 décembre 2025 : son jeudi est le 1er janvier
	public function testAnInstalledPerennialOpensOnJanuaryWhenTheFirstWeekStartsInDecember(): void {
		$this->assertEquals(12, PlaceLib::getSoilFirst($this->series(NULL, 40, Series::PERENNIAL, 2, 5, season: 2026)));
	}

	public function testASeriesWithoutDatesOpensOnJanuaryLikeTheList(): void {
		$this->assertEquals(12, PlaceLib::getSoilFirst($this->series(NULL, NULL)));
	}

	// Un seul bout daté ne borne pas la série (`getBedDates()`)
	public function testASeriesWithoutStopOpensOnJanuary(): void {
		$this->assertEquals(12, PlaceLib::getSoilFirst($this->series(-59, NULL)));
	}

	// Semaine 48 de 2026 : avant l'axe, qui commence en janvier 2027
	public function testASeriesStartedBeforeTheAxisOpensOnItsFirstMonth(): void {
		$this->assertEquals(0, PlaceLib::getSoilFirst($this->series(-152, 10)));
	}

	// Semaine 30 de 2029, jeudi 19 juillet : juillet de la saison d'après
	public function testASeriesOfTheSeasonAfterOpensInTheSeasonAfter(): void {
		$this->assertEquals(30, PlaceLib::getSoilFirst($this->series(130, 140)));
	}

	// Semaine 5 de 2030 : après le dernier mois de l'axe, décembre 2029
	public function testASeriesStartedAfterTheAxisOpensOnItsLastMonth(): void {
		$this->assertEquals(35, PlaceLib::getSoilFirst($this->series(205, 240)));
	}

}
?>
