<?php
namespace series;

/**
 * Une méthode supprimée quitte les répétitions qui la portent, comme elle quitte les interventions et
 * les flux (`work\MethodLib::delete()`). Une répétition recopie ses méthodes sur chaque intervention
 * qu'elle pose : gardée, la méthode revenait sur les interventions à venir, et la Semaine comme le
 * Jour du planning levaient sur une méthode introuvable.
 *
 * Relevé le 11/11 sur une structure qui avait supprimé une méthode encore portée par une répétition
 * hebdomadaire : chaque semaine ouverte en créait l'intervention avec la méthode supprimée.
 *
 * Isolation : la transaction de `SeriesFixtureTest`, annulée en tearDown().
 *
 * Lancement : dev/test package=series file=RepeatMethodDelete
 */
class RepeatMethodDeleteTest extends SeriesFixtureTest {

	public function testADeletedMethodLeavesTheRepeat(): void {

		if($this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eAction = $this->getAction(ACTION_PLANTATION);

		$eMethodDeleted = new \work\Method([
			'name' => 'Méthode supprimée '.uniqid(),
			'action' => $eAction,
			'structure' => $this->eStructure
		]);

		$eMethodKept = new \work\Method([
			'name' => 'Méthode gardée '.uniqid(),
			'action' => $eAction,
			'structure' => $this->eStructure
		]);

		// Sans build(), qui vérifierait le nom et l'action postés depuis le formulaire des méthodes : le
		// décor pose un nom unique et une action de la structure, rien qu'un formulaire refuserait.
		\work\MethodLib::create($eMethodDeleted);
		\work\MethodLib::create($eMethodKept);

		$eTask = $this->createTaskRepeated([$eMethodDeleted['id'], $eMethodKept['id']]);

		\work\MethodLib::delete($eMethodDeleted);

		$eRepeat = Repeat::model()
			->select(['methods'])
			->whereId($eTask['repeat'])
			->get();

		$this->assertEquals([$eMethodKept['id']], $eRepeat['methods'], 'la répétition ne garde que la méthode qui existe encore');

	}

	/** Une intervention à faire cette semaine, répétée chaque semaine pendant trois semaines, avec les méthodes données. */
	private function createTaskRepeated(array $methods): Task {

		$eCultivation = $this->getCultivation();

		$eTask = new Task([
			'structure' => $this->eStructure,
			'series' => $eCultivation['series'],
			'cultivation' => $eCultivation,
			'plant' => $eCultivation['plant'],
			'action' => $this->getAction(ACTION_PLANTATION),
			'methods' => $methods,
			'category' => $this->getCategoryCulture(),
			'status' => Task::TODO,
			'plannedWeek' => \Clock::week(),
			'plannedDate' => NULL,
			// Une répétition de série s'arrête toujours : `RepeatLib::createForSeries()` pose toutes ses
			// interventions d'un coup, jusqu'à la fin, et n'en trouverait aucune sans elle.
			'repeatMaster' => new Repeat([
				'frequency' => Repeat::W1,
				'stop' => toWeek(\Clock::shift('+ 2 WEEK'))
			]),
		]);

		TaskLib::create($eTask);

		return $eTask;

	}

}
?>
