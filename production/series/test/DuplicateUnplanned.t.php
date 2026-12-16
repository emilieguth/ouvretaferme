<?php
namespace series;

/**
 * Dupliquer une série dont une étape d'implantation n'est pas planifiée.
 *
 * Un semis ou une plantation « Non planifié » n'a ni semaine prévue ni semaine faite. La fenêtre Dupliquer levait
 * sur une telle série (`SeriesUi::getDuplicateWeekLabel()` recevait NULL, signalé en production le 2026-12-11) :
 * `CultivationLib::getForDuplicate()` rangeait l'étape avec les étapes datées de la frise, alors que les autres
 * interventions (`cTaskDuplicate`) et les étapes d'un itinéraire n'y entrent qu'avec une semaine. L'étape sans
 * semaine reste hors de la frise et des numéros de semaine, et la copie la reprend toujours, sans semaine.
 *
 * Lancement : dev/test package=series file=DuplicateUnplanned
 */
class DuplicateUnplannedTest extends \planning\HarvestFixtureTest {

	/** Une série semée en pépinière à la semaine 10, dont la plantation est à faire sans semaine. */
	private function createSeriesUnplanned(): Series {

		$season = $this->getSeason();

		$eSeries = $this->createSeries('Série à plantation non planifiée');
		$eCultivation = $this->createCultivation($eSeries);

		$this->createTask($eCultivation, ACTION_SEMIS_PEPINIERE, Task::TODO, $season.'-W10');
		$this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO);

		return $eSeries;

	}

	private function getInput(Series $eSeries, int $season, int $interval): array {

		return [
			'structure' => $this->eStructure['id'],
			'ids' => [$eSeries['id']],
			'season' => $season,
			'name' => [$eSeries['id'] => ['Copie']],
			'taskInterval' => [$eSeries['id'] => [$interval]],
			'copyPlaces' => 0,
		];

	}

	/** Les étapes d'implantation d'une série, par action, avec leurs semaines et leur état. */
	private function getImplantation(Series $eSeries): array {

		$tasks = [];

		$cTask = Task::model()
			->select(['action' => ['fqn'], 'plannedWeek', 'doneWeek', 'status'])
			->whereSeries($eSeries)
			->getCollection();

		foreach($cTask as $eTask) {
			$tasks[$eTask['action']['fqn']] = [$eTask['plannedWeek'], $eTask['doneWeek'], $eTask['status']];
		}

		ksort($tasks);

		return $tasks;

	}

	/**
	 * La fenêtre s'ouvre par sa route et se dessine comme sa vue : la frise et les numéros de semaine portent le semis,
	 * pas la plantation sans semaine.
	 */
	public function testPreviewOpens(): void {

		foreach([ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION] as $fqn) {
			if($this->assertDecorPresent($this->requireAction($fqn), 'l\'action '.$fqn.' de la structure du décor') === FALSE) {
				return;
			}
		}

		$season = $this->getSeason();
		$eSeries = $this->createSeriesUnplanned();

		$action = $this->executePage('series/series:duplicate', $this->getInput($eSeries, $season, 0), 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la route ouvre la fenêtre') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$fqns = $data->ccCultivation[$eSeries['id']]->first()['cTask']->getColumnCollection('action')->getColumn('fqn');
		$this->assertEquals([ACTION_SEMIS_PEPINIERE], $fqns, 'la frise ne reçoit que l\'étape datée');

		$html = new SeriesUi()->duplicate($data->eStructure, $data->c, $data->cTaskMetadata, $data->hasPlaces, $data->ccCultivation, $data->weekMonths, $data->weekWindow, $data->copiesMax)->body;

		// seriesDuplicate.js récrit le numéro de chaque étape à partir de cet attribut
		$this->assertTrue(str_contains($html, 'data-series-duplicate-week="'.$season.'-W10"'), 'la semaine du semis est écrite');

	}

	/**
	 * La copie reprend la plantation sans semaine, à faire, sur place comme décalée et sur une autre saison ; le semis
	 * suit le décalage.
	 */
	public function testDuplicateKeepsUnplanned(): void {

		foreach([ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION] as $fqn) {
			if($this->assertDecorPresent($this->requireAction($fqn), 'l\'action '.$fqn.' de la structure du décor') === FALSE) {
				return;
			}
		}

		$season = $this->getSeason();
		$eSeries = $this->createSeriesUnplanned();

		// Une copie sur une autre saison avance la semaine d'un an de calendrier, qui ne tombe pas toujours sur le même
		// numéro de semaine (SeriesLib::duplicateTasks())
		$cases = [
			'sur place' => [$season, 0, $season.'-W10'],
			'décalée de 3 semaines' => [$season, 3, $season.'-W13'],
			'sur la saison suivante' => [$season + 1, 0, toWeek(strtotime($season.'-W10 +1 YEAR'))],
		];

		foreach($cases as $case => [$seasonCopy, $interval, $weekSowing]) {

			$action = $this->executePage('series/series:doDuplicate', $this->getInput($eSeries, $seasonCopy, $interval), 'POST');

			if($this->assertTrue($action instanceof \FailAction === FALSE, $case.' : la copie est acceptée') === FALSE) {
				continue;
			}

			$eSeriesNew = Series::model()
				->select('id')
				->whereDuplicateOf($eSeries)
				->sort(['id' => SORT_DESC])
				->get();

			if($this->assertTrue($eSeriesNew->notEmpty(), $case.' : la copie existe') === FALSE) {
				continue;
			}

			$this->assertEquals([
				ACTION_PLANTATION => [NULL, NULL, Task::TODO],
				ACTION_SEMIS_PEPINIERE => [$weekSowing, NULL, Task::TODO],
			], $this->getImplantation($eSeriesNew), $case);

		}

	}

}
?>
