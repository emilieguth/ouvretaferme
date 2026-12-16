<?php
namespace series;

/**
 * L'axe des frises de la fiche d'une série (`CultivationUi::getSheetWeeks()`) n'est jamais vide. Un axe vide fait
 * prendre à getListSeason() et getListGrid() la branche de l'axe configuré, sur une `\map\Configuration` qui ne porte
 * aucune propriété. Une culture datée hors des saisons n-1 à n+1 de sa série, par une intervention ou une récolte
 * saisie sur une autre année, se montre là où elle est. Aucun test ne touche la base.
 */
class SheetWeeksOutOfSeasonTest extends \Test {

	public function testBefore(): void {

		$weekMonths = $this->getWeeks(2026, ['2019-W04', '2019-W11'], ['2019-W39']);

		$this->assertTrue($weekMonths !== [], 'Axe vide pour une culture de 2019 sur une série de 2026');
		$this->assertCovers($weekMonths, ['2019-01', '2019-03', '2019-09']);

	}

	public function testAfter(): void {

		$weekMonths = $this->getWeeks(2026, ['2031-W10'], ['2031-W30']);

		$this->assertTrue($weekMonths !== [], 'Axe vide pour une culture de 2031 sur une série de 2026');
		$this->assertCovers($weekMonths, ['2031-03', '2031-07']);

	}

	public function testMarginOnlyTouchesTheSeasons(): void {

		// Un mois de marge de chaque côté atteindrait la fenêtre : la culture, elle, n'y touche pas
		$weekMonths = $this->getWeeks(2026, ['2028-W02', '2028-W03'], []);
		$this->assertCovers($weekMonths, ['2028-01']);

		$weekMonths = $this->getWeeks(2026, ['2024-W50', '2024-W51'], []);
		$this->assertCovers($weekMonths, ['2024-12']);

	}

	public function testRendered(): void {

		// Sur un axe vide, la configuration vide se lit (Undefined array key) et la grille des semaines divise par zéro
		new CultivationUi()->getSheetAxis(2026, $this->getWeeks(2026, ['2019-W04'], ['2019-W39']), '');
		$this->assertPass();

	}

	public function testInSeasonUnchanged(): void {

		$weekMonths = $this->getWeeks(2026, ['2026-W10'], ['2026-W30']);

		$this->assertEquals('2026-02', reset($weekMonths));
		$this->assertEquals('2026-08', end($weekMonths));

	}

	public function testStillBoundedAroundTheSeason(): void {

		$weekMonths = $this->getWeeks(2026, ['2019-W10', '2026-W10'], ['2026-W30']);

		$this->assertEquals('2025-01', reset($weekMonths), 'Une culture qui touche la saison garde l\'axe des saisons n-1 à n+1');
		$this->assertEquals('2026-08', end($weekMonths));

	}

	private function getWeeks(int $season, array $tasks, array $harvest): array {

		$eSeries = new Series([
			'season' => $season,
			'cycle' => Series::ANNUAL,
		]);

		$eCultivation = new Cultivation([
			'harvestWeeks' => NULL,
			'harvestWeeksExpected' => ($harvest === []) ? NULL : $harvest,
		]);

		$cTask = new \Collection();

		foreach($tasks as $week) {
			$cTask[] = new Task([
				'plannedWeek' => $week,
				'doneWeek' => NULL,
			]);
		}

		return new CultivationUi()->getSheetWeeks($season, [[$eSeries, $eCultivation, $cTask]]);

	}

	private function assertCovers(array $weekMonths, array $months): void {

		foreach($months as $month) {
			$this->assertTrue(in_array($month, $weekMonths, TRUE), 'Mois '.$month.' absent de l\'axe');
		}

	}

}
?>
