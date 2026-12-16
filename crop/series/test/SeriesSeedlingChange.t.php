<?php
namespace series;

/**
 * Une production qui change de mode d'implantation dans « Modifier la série » perd l'intervention de l'étape que le
 * nouveau mode n'a pas : un semis direct passé en plant autoproduit perd son semis direct, un plant passé en semis
 * direct perd sa pépinière et sa plantation. Une intervention faite ou qui porte du temps reste
 * (CultivationLib::writeTasks()).
 *
 * Lancement : dev/test package=series file=SeriesSeedlingChange
 */
class SeriesSeedlingChangeTest extends SeriesFixtureTest {

	private function update(Cultivation $eCultivation, string $seedling, array $actions): \FailWatch {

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

		$production = [
			'cultivation' => (string)$eCultivation['id'],
			'plant' => (string)$eCultivation['plant']['id'],
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => '',
			'varieties' => ['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']],
			'distance' => Cultivation::SPACING,
			'density' => '',
			'rows' => '',
			'plantSpacing' => '',
			'rowSpacing' => '',
			'seedling' => $seedling,
			'seedlingSeeds' => '1',
			'yieldExpected' => '',
			'mainUnit' => Cultivation::KG,
			'actions' => $actions,
			'actionsTools' => [],
			'harvestWeeksExpected' => [],
		];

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

	private function readTasks(Cultivation $eCultivation, string $fqn): \Collection {

		return Task::model()
			->select(['status', 'plannedWeek', 'doneWeek'])
			->whereSeries($eCultivation['series'])
			->whereAction($this->getAction($fqn))
			->getCollection();

	}

	private function requireActions(): bool {
		return $this->requireAction(ACTION_SEMIS_DIRECT) and $this->requireAction(ACTION_SEMIS_PEPINIERE) and $this->requireAction(ACTION_PLANTATION);
	}

	public function testSowingToYoungPlantRemovesDirectSowing(): void {

		if($this->requireActions() === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();

		$fw = $this->update($eCultivation, Cultivation::SOWING, [ACTION_SEMIS_DIRECT => $this->getSeason().'-W14']);

		$this->assertTrue($fw->ok(), 'le semis direct s\'enregistre : '.$fw);
		$this->assertEquals(1, $this->readTasks($eCultivation, ACTION_SEMIS_DIRECT)->count(), 'le semis direct a son intervention');

		$fw = $this->update($eCultivation, Cultivation::YOUNG_PLANT, [ACTION_SEMIS_PEPINIERE => $this->getSeason().'-W10', ACTION_PLANTATION => $this->getSeason().'-W15']);

		$this->assertTrue($fw->ok(), 'le plant autoproduit s\'enregistre : '.$fw);
		$this->assertEquals(0, $this->readTasks($eCultivation, ACTION_SEMIS_DIRECT)->count(), 'le semis direct quitté n\'a plus d\'intervention');
		$this->assertEquals($this->getSeason().'-W10', $this->readTasks($eCultivation, ACTION_SEMIS_PEPINIERE)->first()['plannedWeek'], 'la pépinière se crée à sa semaine');
		$this->assertEquals($this->getSeason().'-W15', $this->readTasks($eCultivation, ACTION_PLANTATION)->first()['plannedWeek'], 'la plantation se crée à sa semaine');

	}

	public function testYoungPlantToSowingRemovesNurseryAndPlantation(): void {

		if($this->requireActions() === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();

		$fw = $this->update($eCultivation, Cultivation::YOUNG_PLANT, [ACTION_SEMIS_PEPINIERE => $this->getSeason().'-W10', ACTION_PLANTATION => $this->getSeason().'-W15']);

		$this->assertTrue($fw->ok(), 'le plant autoproduit s\'enregistre : '.$fw);
		$this->assertEquals(1, $this->readTasks($eCultivation, ACTION_PLANTATION)->count(), 'la plantation a son intervention');

		$fw = $this->update($eCultivation, Cultivation::SOWING, [ACTION_SEMIS_DIRECT => $this->getSeason().'-W14']);

		$this->assertTrue($fw->ok(), 'le semis direct s\'enregistre : '.$fw);
		$this->assertEquals(0, $this->readTasks($eCultivation, ACTION_SEMIS_PEPINIERE)->count(), 'la pépinière quittée n\'a plus d\'intervention');
		$this->assertEquals(0, $this->readTasks($eCultivation, ACTION_PLANTATION)->count(), 'la plantation quittée non plus');
		$this->assertEquals($this->getSeason().'-W14', $this->readTasks($eCultivation, ACTION_SEMIS_DIRECT)->first()['plannedWeek'], 'le semis direct se crée à sa semaine');

	}

	public function testDoneOrTimedStepIsKept(): void {

		if($this->requireActions() === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$this->createTask($eCultivation, ACTION_SEMIS_PEPINIERE, Task::DONE, $this->getSeason().'-W10');
		$eTaskPlantation = $this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $this->getSeason().'-W15');
		$this->createTimesheet($eTaskPlantation, 1.5);

		$fw = $this->update($eCultivation, Cultivation::YOUNG_PLANT, [ACTION_PLANTATION => $this->getSeason().'-W15']);
		$this->assertTrue($fw->ok(), 'le plant autoproduit s\'enregistre : '.$fw);

		$fw = $this->update($eCultivation, Cultivation::SOWING, [ACTION_SEMIS_DIRECT => $this->getSeason().'-W14']);

		$this->assertTrue($fw->ok(), 'le semis direct s\'enregistre : '.$fw);
		$this->assertEquals(Task::DONE, $this->readTasks($eCultivation, ACTION_SEMIS_PEPINIERE)->first()['status'], 'la pépinière faite reste');
		$this->assertEquals($this->getSeason().'-W15', $this->readTasks($eCultivation, ACTION_PLANTATION)->first()['plannedWeek'], 'la plantation qui porte du temps reste');

	}

}
?>
