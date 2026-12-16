<?php
namespace series;
/**
 * Récoltes semaine par semaine : ce que chaque culture a récolté, unité par unité, que lisent les barres de ses séries
 * et le cumul de son espèce, et ce qu'elle attend chaque semaine.
 *
 * Le décor est monté dans la transaction du cas (`SeriesFixtureTest`).
 *
 * Lancement : dev/test package=series file=SeriesHarvestByWeek
 */
class SeriesHarvestByWeekTest extends SeriesFixtureTest {

	public function testHarvestedByWeek(): void {

		if($this->assertDecorPresent($this->requireAction(ACTION_RECOLTE), 'l\'action de récolte de la structure du décor') === FALSE) {
			return;
		}

		$season = $this->getSeason();
		$first = $season.'-06-01';
		$second = $season.'-06-08';

		$eCultivation = $this->createCultivation($this->createSeries('Série récoltée'), $this->createPlant());
		$eCultivationIdle = $this->createCultivation($this->createSeries('Série sans récolte'), $this->createPlant());

		$this->createHarvest($this->createTaskHarvest($eCultivation, toWeek($first), $first), 5.0, $first);
		$this->createHarvest($this->createTaskHarvest($eCultivation, toWeek($first), $first), 2.0, $first);
		$this->createHarvest($this->createTaskHarvest($eCultivation, toWeek($second), $second), 3.0, $second);

		// Une récolte datée loin de la semaine de son intervention, que la culture ne compte pas dans `harvestWeeks`
		$late = $season.'-09-07';
		$this->createHarvest($this->createTaskHarvest($eCultivation, toWeek($first), $first), 1.0, $late);

		// Une récolte saisie en bottes sur une culture en kilos, comme l'intervention le permet : posée par le modèle,
		// `createTaskHarvest()` reprenant l'unité de la culture
		$eTaskBunch = $this->createTaskHarvest($eCultivation, toWeek($first), $first);
		Task::model()->update($eTaskBunch, ['harvestUnit' => Task::BUNCH]);
		$this->createHarvest($eTaskBunch, 4.0, $first);

		$harvested = [];

		foreach(CultivationLib::getForHarvesting($this->eStructure, $season) as $cCultivation) {
			foreach($cCultivation as $eCultivationRead) {
				$harvested[$eCultivationRead['id']] = $eCultivationRead['harvestedByWeek'];
			}
		}

		$this->assertEquals([
			Cultivation::BUNCH => [toWeek($first) => 4.0],
			Cultivation::KG => [toWeek($first) => 7.0, toWeek($second) => 3.0, toWeek($late) => 1.0],
		], $this->sortWeeks($harvested[$eCultivation['id']] ?? NULL), 'deux récoltes de la même semaine s\'additionnent, chaque unité à part, et une récolte compte à sa semaine, pas à celle de son intervention');

		$this->assertEquals([], $harvested[$eCultivationIdle['id']] ?? NULL, 'une culture sans récolte n\'a aucune semaine');

	}

	public function testExpectedByWeek(): void {

		$weeks = ['2026-W10', '2026-W11', '2026-W12', '2026-W13'];

		$build = fn(?float $expected, ?float $target, ?array $weeks) => new Cultivation([
			'harvestExpected' => $expected,
			'harvestExpectedTarget' => $target,
			'harvestWeeksExpected' => $weeks,
		]);

		$this->assertEquals(array_fill_keys($weeks, 3.0), $build(12.0, 40.0, $weeks)->getHarvestExpectedByWeek(), 'l\'objectif de la culture, réparti sur ses semaines');
		$this->assertEquals(array_fill_keys($weeks, 10.0), $build(NULL, 40.0, $weeks)->getHarvestExpectedByWeek(), 'à défaut, celui de la surface visée');
		$this->assertEquals([], $build(NULL, NULL, $weeks)->getHarvestExpectedByWeek(), 'sans objectif, rien d\'attendu');
		$this->assertEquals([], $build(0.0, 40.0, $weeks)->getHarvestExpectedByWeek(), 'un objectif nul, rien d\'attendu');
		$this->assertEquals([], $build(12.0, NULL, NULL)->getHarvestExpectedByWeek(), 'sans semaine prévue, rien d\'attendu');

	}

	public function testHarvestedByWeekOnTheThreeYearsOfTheAxis(): void {

		if($this->assertDecorPresent($this->requireAction(ACTION_RECOLTE), 'l\'action de récolte de la structure du décor') === FALSE) {
			return;
		}

		$season = $this->getSeason();
		$planted = $season.'-10-01';

		$eCultivation = $this->createCultivation($this->createSeries('Série récoltée jusqu\'à l\'hiver suivant'), $this->createPlant());

		// La barre des années ouvre Récoltes au-delà de décembre quand les récoltes s'y prolongent : janvier n+1 compte,
		// comme décembre n-1, et rien au-delà des trois années de l'axe
		$before = ($season - 1).'-12-14';
		$after = ($season + 1).'-01-18';
		$outside = ($season + 2).'-01-17';

		// Une récolte ne se date pas dans le futur
		$this->setClock(($season + 2).'-02-01 12:00:00');

		foreach([$before, $after, $outside] as $date) {
			$this->createHarvest($this->createTaskHarvest($eCultivation, toWeek($planted), $planted), 1.0, $date);
		}

		$harvested = NULL;

		foreach(CultivationLib::getForHarvesting($this->eStructure, $season) as $cCultivation) {
			foreach($cCultivation as $eCultivationRead) {
				if($eCultivationRead->is($eCultivation)) {
					$harvested = $eCultivationRead['harvestedByWeek'];
				}
			}
		}

		$this->assertEquals([
			Cultivation::KG => [toWeek($before) => 1.0, toWeek($after) => 1.0],
		], $this->sortWeeks($harvested), 'une récolte compte sur les trois années de l\'axe, janvier n+1 compris, pas au-delà');

	}

	private function sortWeeks(?array $harvested): ?array {

		if($harvested === NULL) {
			return NULL;
		}

		ksort($harvested);

		foreach($harvested as $unit => $weeks) {
			ksort($harvested[$unit]);
		}

		return $harvested;

	}

}
?>
