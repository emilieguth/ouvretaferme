<?php
namespace series;
/**
 * Ce qu'une duplication de séries copie, depuis la duplication sur la frise (décidés le 2026-12-01 et le 2026-12-03).
 *
 * Le temps de travail n'est jamais copié, ni l'intervention Récolte, même cochée, et les semis et la plantation le sont
 * toujours, même décochés. Le formulaire lit les cultures de chaque série avec, par culture, les interventions que la
 * copie peut porter. Le nombre de copies et les bornes du décalage sont dans DuplicateBounds.
 *
 * Lancement : dev/test package=series file=DuplicateContent
 */
class DuplicateContentTest extends \planning\HarvestFixtureTest {

	private function duplicate(Series $eSeries, array $fqns, int $interval): Series {

		$cAction = new \Collection();

		foreach($fqns as $fqn) {
			$cAction[] = $this->getAction($fqn);
		}

		$cSeriesNew = SeriesLib::duplicateCollection(
			Series::model()->select(Series::getSelection())->whereId($eSeries)->getCollection(),
			$eSeries['season'],
			$cAction,
			1,
			[
				'name' => [$eSeries['id'] => ['Copie du décor']],
				'taskInterval' => [$eSeries['id'] => [$interval]],
			],
			FALSE
		);

		return $cSeriesNew->empty() ? new Series() : $cSeriesNew->first();

	}

	/**
	 * Une série de la saison, sa plantation faite en semaine 10 avec du temps de travail et sa récolte faite en semaine
	 * 20 avec une quantité. Seule la récolte est demandée : la copie porte la plantation et pas la récolte.
	 */
	public function testImplantationAlwaysAndHarvestNever(): void {

		$eSeries = $this->createDecor();

		if($eSeries->empty()) {
			return;
		}

		$eSeriesNew = $this->duplicate($eSeries, [ACTION_RECOLTE], 0);

		if($this->assertDecorPresent($eSeriesNew->notEmpty(), 'la duplication rend sa copie') === FALSE) {
			return;
		}

		$this->assertCopy($eSeries, $eSeriesNew);

	}

	/** La même règle par la route, quoi que poste le formulaire : la récolte cochée, la plantation décochée. */
	public function testPageImplantationAlwaysAndHarvestNever(): void {

		$eSeries = $this->createDecor();

		if($eSeries->empty()) {
			return;
		}

		$action = $this->executePage('series/series:doDuplicate', [
			'structure' => $this->eStructure['id'],
			'ids' => [$eSeries['id']],
			'season' => $this->getSeason(),
			'name' => [$eSeries['id'] => ['Copie du décor']],
			'taskInterval' => [$eSeries['id'] => [0]],
			'copyActions' => [$this->getAction(ACTION_RECOLTE)['id']],
			'copyPlaces' => 0,
		], 'POST');

		$this->assertFalse($action instanceof \NotExpectedAction or $action instanceof \FailAction, 'la duplication passe');

		$eSeriesNew = Series::model()
			->select('id')
			->whereDuplicateOf($eSeries)
			->get();

		if($this->assertDecorPresent($eSeriesNew->notEmpty(), 'la route rend sa copie') === FALSE) {
			return;
		}

		$this->assertCopy($eSeries, $eSeriesNew);

	}

	private function createDecor(): Series {

		foreach([ACTION_PLANTATION, ACTION_RECOLTE] as $fqn) {
			if($this->requireAction($fqn) === FALSE) {
				return new Series();
			}
		}

		if($this->requireMember() === FALSE) {
			return new Series();
		}

		$eSeries = $this->createSeries('Série à dupliquer');
		$eCultivation = $this->createCultivation($eSeries);

		$eTaskPlanting = $this->createTask($eCultivation, ACTION_PLANTATION, Task::DONE, $this->getSeason().'-W10');
		$this->createTimesheet($eTaskPlanting, 2.0, $this->getSeason().'-03-05');

		$eTaskHarvest = $this->createTaskHarvest($eCultivation, $this->getSeason().'-W20');
		$this->createHarvest($eTaskHarvest, 12.0, $this->getSeason().'-05-12');

		return $eSeries;

	}

	private function assertCopy(Series $eSeries, Series $eSeriesNew): void {

		$cTask = Task::model()
			->select(['action' => ['fqn'], 'status', 'time'])
			->whereSeries($eSeriesNew)
			->getCollection();

		$this->assertEquals([ACTION_PLANTATION], $cTask->getColumnCollection('action')->getColumn('fqn'), 'la copie porte la plantation et pas la récolte');

		// Une plantation faite aux mêmes semaines reste faite, comme avant ; seul son temps ne suit plus
		$this->assertEquals(Task::DONE, $cTask->first()['status'], 'la plantation faite reste faite');
		$this->assertEquals(NULL, $cTask->first()['time'], 'le temps de la plantation n\'est pas copié');

		$this->assertEquals(0, Harvest::model()->whereSeries($eSeriesNew)->count(), 'aucune quantité récoltée copiée');
		$this->assertEquals(0, Timesheet::model()->whereSeries($eSeriesNew)->count(), 'aucun temps de travail copié');

		// La série dupliquée n'est pas touchée
		$this->assertEquals(1, Harvest::model()->whereSeries($eSeries)->count(), 'la série dupliquée garde sa récolte');
		$this->assertEquals(1, Timesheet::model()->whereSeries($eSeries)->count(), 'la série dupliquée garde son temps');

	}

	/** Le décalage que propose le champ est accepté jusqu'à ses bornes (SeriesSetting::DUPLICATE_INTERVAL). */
	public function testIntervalBounds(): void {

		['min' => $min, 'max' => $max] = SeriesSetting::DUPLICATE_INTERVAL;

		foreach([$min => TRUE, $max => TRUE, 0 => TRUE, $max + 1 => FALSE, $min - 1 => FALSE] as $interval => $accepted) {

			$fw = new \FailWatch();

			$eSeries = new Series(['duplicateMany' => FALSE]);
			$eSeries->build(['taskInterval'], ['taskInterval' => $interval]);

			$this->assertEquals($accepted, $fw->ok(), 'décalage de '.$interval.' semaines');

		}

	}

	/**
	 * Les cultures du formulaire, par série et par culture : semis et plantation dans `cTask`, les autres interventions
	 * dans `cTaskDuplicate`, sans la récolte, une intervention sans culture sur chacune. L'axe couvre la première semaine
	 * et va au-delà de la dernière.
	 */
	public function testForDuplicate(): void {

		foreach([ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION, ACTION_RECOLTE, ACTION_FERTILISATION] as $fqn) {
			if($this->requireAction($fqn) === FALSE) {
				return;
			}
		}

		$season = $this->getSeason();

		$eSeries = $this->createSeries('Série à deux cultures');
		$eCultivationA = $this->createCultivation($eSeries);
		$eCultivationB = $this->createCultivation($eSeries, $this->createPlant());

		$this->createTask($eCultivationA, ACTION_SEMIS_PEPINIERE, Task::DONE, $season.'-W05');
		$this->createTask($eCultivationA, ACTION_PLANTATION, Task::TODO, $season.'-W12');
		$this->createTask($eCultivationA, ACTION_FERTILISATION, Task::TODO, $season.'-W14');
		$this->createTask($eCultivationB, ACTION_PLANTATION, Task::TODO, $season.'-W16');
		$this->createTaskHarvest($eCultivationB, $season.'-W30');

		$cSeries = Series::model()
			->select(Series::getSelection())
			->whereId($eSeries)
			->getCollection(NULL, NULL, 'id');

		$ccCultivation = CultivationLib::getForDuplicate($this->eStructure, $cSeries);
		$cCultivation = $ccCultivation[$eSeries['id']];

		$this->assertEquals(2, $cCultivation->count(), 'deux cultures');

		$fqns = fn(\Collection $cTask) => $cTask->getColumnCollection('action')->getColumn('fqn');

		$this->assertEquals([ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION], $fqns($cCultivation[$eCultivationA['id']]['cTask']), 'semis et plantation de la première culture');
		$this->assertEquals([ACTION_FERTILISATION], $fqns($cCultivation[$eCultivationA['id']]['cTaskDuplicate']), 'la fertilisation de la première culture');
		$this->assertEquals([ACTION_PLANTATION], $fqns($cCultivation[$eCultivationB['id']]['cTask']), 'la plantation de la seconde culture');
		$this->assertEquals([], $fqns($cCultivation[$eCultivationB['id']]['cTaskDuplicate']), 'ni récolte ni intervention de la première sur la seconde');

		$weekMonths = SeriesLib::getDuplicateWeekMonths($this->eStructure, $cSeries, $ccCultivation);
		$weeks = array_keys($weekMonths);
		$eConfiguration = $this->eStructure->conf(\map\Configuration::class);

		$this->assertTrue($weeks[0] <= toWeek(strtotime($season.'-W05 '.($eConfiguration['seasonFirst'] - $season).' YEAR '.SeriesSetting::DUPLICATE_INTERVAL['min'].' WEEK')), 'l\'axe couvre la copie la plus tôt');
		$this->assertTrue(end($weeks) >= toWeek(strtotime($season.'-W30 +'.max(0, $eConfiguration['seasonLast'] - $season).' YEAR + '.SeriesSetting::DUPLICATE_INTERVAL['max'].' WEEK')), 'l\'axe couvre la copie la plus tard');

		$window = SeriesLib::getDuplicateWindow($ccCultivation, $weekMonths);

		$this->assertTrue($weeks[$window['from']] < $season.'-W05', 'l\'ouverture commence avant le semis');
		$this->assertEquals($weekMonths[$weeks[$window['to']]], date('Y-m', strtotime(\util\DateLib::convertWeeksToMonths([$weeks[$window['last']]])[0].'-01 + '.SeriesSetting::DUPLICATE_MONTHS_AFTER.' MONTH')), 'l\'ouverture finit six mois après le mois de la dernière semaine');
		$this->assertTrue($window['from'] <= $window['first'] and $window['last'] <= $window['to'], 'l\'ouverture contient les séries');

	}

}
?>
