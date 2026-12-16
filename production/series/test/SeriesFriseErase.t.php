<?php
namespace series;

/**
 * Une étape vidée dans la frise du formulaire de série (poubelle de sa tuile, SeriesWrite.erase()) poste sa semaine
 * vide. En modification, l'intervention d'implantation qui la portait perd sa semaine et garde son matériel : la tuile
 * revient à « À choisir », et une semaine reposée la replanifie sans en créer une deuxième. Une étape que le POST ne
 * nomme pas, une étape faite et une étape portée par deux interventions ne changent pas, et l'étape de départ vidée
 * est refusée (Cultivation.e.php, `actionsCleared`, puis CultivationLib::writeTasks()).
 *
 * Lancement : dev/test package=series file=SeriesFriseErase
 */
class SeriesFriseEraseTest extends SeriesFixtureTest {

	/** La saisie d'une production comme la frise la poste, plant élevé, pépinière en semaine 10 et plantation en 15. */
	private function getProduction(\plant\Plant $ePlant, array $fields = []): array {

		return $fields + [
			'plant' => (string)$ePlant['id'],
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => '',
			'varieties' => ['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']],
			'distance' => Cultivation::SPACING,
			'density' => '',
			'rows' => '',
			'plantSpacing' => '',
			'rowSpacing' => '',
			'seedling' => Cultivation::YOUNG_PLANT,
			'seedlingSeeds' => '1',
			'yieldExpected' => '',
			'mainUnit' => Cultivation::KG,
			'actions' => [ACTION_SEMIS_PEPINIERE => $this->getSeason().'-W10', ACTION_PLANTATION => $this->getSeason().'-W15'],
			'actionsTools' => [],
			'harvestWeeksExpected' => [],
		];

	}

	private function update(Cultivation $eCultivation, array $fields): \FailWatch {

		$eSeries = SeriesLib::getById($eCultivation['series']['id']);
		$eSeries['structure'] = $this->eStructure;

		$input = [
			'name' => $eSeries['name'],
			'season' => (string)$eSeries['season'],
			'mode' => $eSeries['mode'],
			'use' => $eSeries['use'],
			'sequence' => '',
			'areaTarget' => (string)$eSeries['areaTarget'],
			'lengthTarget' => '',
			'bedWidth' => '',
			'alleyWidth' => '',
		];

		$production = $this->getProduction($eCultivation['plant'], $fields);
		$production['cultivation'] = (string)$eCultivation['id'];

		foreach($production as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareUpdate($eSeries, $input, harvestFromForm: TRUE);

		if($fw->ok()) {
			SeriesLib::updateWithCultivations($eSeries, ...$prepare);
		}

		return $fw;

	}

	private function readTask(Task $eTask): Task {
		return Task::model()->select(['plannedWeek', 'doneWeek', 'tools', 'status'])->whereId($eTask['id'])->get();
	}

	private function countTasks(Cultivation $eCultivation, string $fqn): int {
		return Task::model()->whereSeries($eCultivation['series'])->whereAction($this->getAction($fqn))->count();
	}

	private function requireActions(): bool {
		return $this->requireAction(ACTION_SEMIS_PEPINIERE) and $this->requireAction(ACTION_PLANTATION);
	}

	public function testErasedNurseryLosesItsWeekAndKeepsItsTask(): void {

		if($this->requireActions() === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$eTaskNursery = $this->createTask($eCultivation, ACTION_SEMIS_PEPINIERE, Task::TODO, $this->getSeason().'-W10');
		$eTaskPlantation = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W15');

		$fw = $this->update($eCultivation, ['actions' => [ACTION_SEMIS_PEPINIERE => '', ACTION_PLANTATION => $this->getSeason().'-W15']]);

		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.$fw);
		$this->assertEquals(NULL, $this->readTask($eTaskNursery)['plannedWeek'], 'la pépinière vidée n\'a plus de semaine');
		$this->assertEquals(Task::TODO, $this->readTask($eTaskNursery)['status'], 'son intervention reste à faire');
		$this->assertEquals($this->getSeason().'-W15', $this->readTask($eTaskPlantation)['plannedWeek'], 'la plantation ne bouge pas');

		$fw = $this->update($eCultivation, ['actions' => [ACTION_SEMIS_PEPINIERE => $this->getSeason().'-W09', ACTION_PLANTATION => $this->getSeason().'-W15']]);

		$this->assertTrue($fw->ok(), 'la semaine reposée s\'enregistre : '.$fw);
		$this->assertEquals($this->getSeason().'-W09', $this->readTask($eTaskNursery)['plannedWeek'], 'la semaine reposée replanifie la même intervention');
		$this->assertEquals(1, $this->countTasks($eCultivation, ACTION_SEMIS_PEPINIERE), 'sans en créer une deuxième');

	}

	public function testMissingStepIsNotErased(): void {

		if($this->requireActions() === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$eTaskNursery = $this->createTask($eCultivation, ACTION_SEMIS_PEPINIERE, Task::TODO, $this->getSeason().'-W10');
		$this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W15');

		$fw = $this->update($eCultivation, ['actions' => [ACTION_PLANTATION => $this->getSeason().'-W15']]);

		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.$fw);
		$this->assertEquals($this->getSeason().'-W10', $this->readTask($eTaskNursery)['plannedWeek'], 'une étape que le POST ne nomme pas garde sa semaine');

	}

	public function testErasedStepWithoutTaskCreatesNothing(): void {

		if($this->requireActions() === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W15');

		$fw = $this->update($eCultivation, ['actions' => [ACTION_SEMIS_PEPINIERE => '', ACTION_PLANTATION => $this->getSeason().'-W15']]);

		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.$fw);
		$this->assertEquals(0, $this->countTasks($eCultivation, ACTION_SEMIS_PEPINIERE), 'une étape vidée sans intervention n\'en crée pas');

	}

	public function testErasedStartIsRefused(): void {

		if($this->requireActions() === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$eTaskPlantation = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W15');

		// L'écran refuse la plantation vidée avant l'envoi : ce POST est forgé
		$fw = $this->update($eCultivation, ['actions' => [ACTION_SEMIS_PEPINIERE => $this->getSeason().'-W10', ACTION_PLANTATION => '']]);

		$this->assertTrue($fw->has('Cultivation::actions.start'), 'la plantation vidée est refusée');
		$this->assertEquals($this->getSeason().'-W15', $this->readTask($eTaskPlantation)['plannedWeek'], 'elle garde sa semaine');

	}

	public function testDoneOrSplitStepIsNotErased(): void {

		if($this->requireActions() === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$eTaskDone = $this->createTask($eCultivation, ACTION_SEMIS_PEPINIERE, Task::DONE, $this->getSeason().'-W10');
		$eTaskFirst = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W15');
		$eTaskSecond = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W16');

		// Un POST forgé : l'écran ne donne de poubelle ni à une étape faite ni à une étape portée par deux interventions
		$this->update($eCultivation, ['actions' => [ACTION_SEMIS_PEPINIERE => '', ACTION_PLANTATION => '']]);

		$this->assertEquals($this->getSeason().'-W10', $this->readTask($eTaskDone)['doneWeek'], 'la pépinière faite garde sa semaine');
		$this->assertEquals($this->getSeason().'-W15', $this->readTask($eTaskFirst)['plannedWeek'], 'la première plantation garde sa semaine');
		$this->assertEquals($this->getSeason().'-W16', $this->readTask($eTaskSecond)['plannedWeek'], 'la seconde aussi');

	}

}
?>
