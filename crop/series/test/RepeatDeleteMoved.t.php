<?php
namespace series;

/**
 * « Cette intervention et toutes les suivantes » arrête la répétition sans la rouvrir, même quand
 * l'intervention a été reportée après la dernière occurrence que la répétition a posée.
 *
 * `TaskLib::deleteRepeat()` arrêtait la répétition à la semaine de l'intervention supprimée. Reportée
 * plus tard que la dernière occurrence, elle repoussait la fin, et la répétition repassait à « non
 * terminée ». Une répétition de série pose toutes ses interventions à sa création : rouverte, elle
 * était reprise par `RepeatLib::createForWeek()` à l'ouverture d'une semaine du planning, qui levait
 * sur la saison de la série.
 *
 * Isolation : la transaction de `SeriesFixtureTest`, annulée en tearDown().
 *
 * Lancement : dev/test package=series file=RepeatDeleteMoved
 */
class RepeatDeleteMovedTest extends SeriesFixtureTest {

	public function testDeletingAMovedTaskKeepsTheRepeatCompleted(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$week = \Clock::week();

		$eTaskFirst = $this->createTaskRepeated($week, toWeek(\Clock::shift('+ 2 WEEK')));

		$eRepeat = Repeat::model()
			->select(['current', 'completed'])
			->whereId($eTaskFirst['repeat'])
			->get();

		$this->assertTrue($eRepeat['completed'], 'une répétition de série pose toutes ses interventions et se termine');

		$eTaskMoved = Task::model()
			->select(Task::getSelection())
			->whereId($eTaskFirst['id'])
			->get();

		// Reportée deux semaines après la dernière occurrence, puis supprimée avec ses suivantes
		$weekMoved = toWeek(\Clock::shift('+ 4 WEEK'));

		TaskLib::postponePlannedCollection(new \Collection([$eTaskMoved]), $weekMoved);

		$eTaskMoved = Task::model()
			->select(Task::getSelection())
			->whereId($eTaskFirst['id'])
			->get();

		$this->assertEquals($weekMoved, $eTaskMoved['plannedWeek'], 'le décor reporte l\'intervention');

		TaskLib::deleteRepeat($eTaskMoved);

		$eRepeatAfter = Repeat::model()
			->select(['stop', 'completed'])
			->whereId($eTaskFirst['repeat'])
			->get();

		$this->assertTrue($eRepeatAfter['completed'], 'la répétition reste terminée');
		$this->assertEquals(toWeek($eRepeat['current']), $eRepeatAfter['stop'], 'la répétition s\'arrête à sa dernière occurrence, pas à la semaine reportée');

		// Le chemin de la trace : ouvrir une semaine du planning entre la dernière occurrence et la semaine reportée
		RepeatLib::createForWeek($this->eStructure, toWeek(\Clock::shift('+ 3 WEEK')));

		$this->assertEquals(2, Task::model()->whereRepeat($eTaskFirst['repeat'])->count(), 'les deux autres interventions restent, et aucune n\'est reposée');

	}

	public function testDeletingATaskBeforeTheLastStopsAtItsWeek(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$week = \Clock::week();
		$weekSecond = toWeek(\Clock::shift('+ 1 WEEK'));

		$eTaskFirst = $this->createTaskRepeated($week, toWeek(\Clock::shift('+ 2 WEEK')));

		$eTaskSecond = Task::model()
			->select(Task::getSelection())
			->whereRepeat($eTaskFirst['repeat'])
			->wherePlannedWeek($weekSecond)
			->get();

		TaskLib::deleteRepeat($eTaskSecond);

		$eRepeatAfter = Repeat::model()
			->select(['stop', 'completed'])
			->whereId($eTaskFirst['repeat'])
			->get();

		$this->assertTrue($eRepeatAfter['completed']);
		$this->assertEquals($weekSecond, $eRepeatAfter['stop'], 'la répétition s\'arrête à la semaine de l\'intervention supprimée');
		$this->assertEquals(1, Task::model()->whereRepeat($eTaskFirst['repeat'])->count(), 'seule la première intervention reste');

	}

	/** Une intervention de série à faire à `$week`, répétée chaque semaine jusqu'à `$stop`. */
	private function createTaskRepeated(string $week, string $stop): Task {

		$eCultivation = $this->getCultivation();

		$eTask = new Task([
			'structure' => $this->eStructure,
			'series' => $eCultivation['series'],
			'cultivation' => $eCultivation,
			'plant' => $eCultivation['plant'],
			'action' => $this->getAction(ACTION_PLANTATION),
			'methods' => [],
			'category' => $this->getCategoryCulture(),
			'status' => Task::TODO,
			'plannedWeek' => $week,
			'plannedDate' => NULL,
			'repeatMaster' => new Repeat([
				'frequency' => Repeat::W1,
				'stop' => $stop
			]),
		]);

		TaskLib::create($eTask);

		return $eTask;

	}

}
?>
