<?php
namespace series;
/**
 * Les autres interventions, en petits points sur la frise de Séries (`CultivationLib::fillOtherTasks()`,
 * `CultivationLib::getOtherTasksWeeks()`), et la liste de leurs actions, que l'adhésion garde (`Member::viewSeriesActions`).
 * La liste part vide ; elle ne prend que les actions de la structure hors semis, plantation et récolte, que la frise
 * dessine déjà, chacune une fois, `Member::SERIES_ACTIONS_MAX` au plus. Une liste plus longue, enregistrée avant la limite,
 * se lit sur ses premières actions.
 *
 * Décor : la série et la mise en culture de `SeriesFixtureTest`, des interventions de fertilisation et de traitement,
 * dans la transaction du cas.
 *
 * Lancement : dev/test package=series file=SeriesPlanTasks
 */
class SeriesPlanTasksTest extends SeriesFixtureTest {

	public function testFill(): void {

		if(
			$this->requireAction(ACTION_FERTILISATION) === FALSE or
			$this->requireAction(ACTION_TRAITEMENT) === FALSE or
			$this->requireAction(ACTION_PLANTATION) === FALSE
		) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$season = $eCultivation['season'];

		$this->createTask($eCultivation, ACTION_FERTILISATION, Task::DONE, $season.'-W20');
		$this->createTask($eCultivation, ACTION_FERTILISATION, Task::TODO, $season.'-W21');
		$this->createTask($eCultivation, ACTION_TRAITEMENT, Task::TODO, $season.'-W21');
		$this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $season.'-W18');

		$eActionFertilisation = $this->getAction(ACTION_FERTILISATION);
		$eActionTraitement = $this->getAction(ACTION_TRAITEMENT);

		$cActionOther = CultivationLib::getOtherActions($this->eStructure);

		$this->assertTrue($cActionOther->offsetExists($eActionFertilisation['id']), 'la fertilisation est proposée');
		$this->assertFalse($cActionOther->offsetExists($this->getAction(ACTION_PLANTATION)['id']), 'la plantation reste sur la frise');

		// Sans liste : rien sur la frise
		$cActionShown = CultivationLib::fillOtherTasks(new \Collection([$eCultivation['id'] => $eCultivation]), $cActionOther, NULL);

		$this->assertEquals(0, $cActionShown->count(), 'la liste part vide');
		$this->assertEquals([], $eCultivation['otherTasks'], 'aucun point');

		// Avec les deux actions
		$cActionShown = CultivationLib::fillOtherTasks(new \Collection([$eCultivation['id'] => $eCultivation]), $cActionOther, [$eActionFertilisation['id'], $eActionTraitement['id']]);

		$this->assertEquals(2, $cActionShown->count(), 'les deux actions de la liste');
		$this->assertEquals(3, $this->getTasks($eCultivation)->count(), 'trois interventions, la plantation à part');
		$this->assertEquals([1, 2], array_map(count(...), array_values($eCultivation['otherTasks'])), 'un point en semaine 20, deux en semaine 21');

		// Avec une liste : la seule fertilisation
		$cActionShown = CultivationLib::fillOtherTasks(new \Collection([$eCultivation['id'] => $eCultivation]), $cActionOther, [$eActionFertilisation['id']]);

		$this->assertEquals([$eActionFertilisation['id']], $cActionShown->getIds(), 'la liste enregistrée');
		$this->assertEquals(2, $this->getTasks($eCultivation)->count(), 'les deux fertilisations');

		// Une liste de plus de trois actions, enregistrée avant la limite : ses trois premières
		$others = $cActionOther->find(fn($eAction) => $eAction->is($eActionTraitement) === FALSE)->getIds();
		$cActionShown = CultivationLib::fillOtherTasks(new \Collection([$eCultivation['id'] => $eCultivation]), $cActionOther, [...array_slice($others, 0, \structure\Member::SERIES_ACTIONS_MAX), $eActionTraitement['id']]);

		$this->assertEquals(\structure\Member::SERIES_ACTIONS_MAX, $cActionShown->count(), 'trois actions au plus');
		$this->assertFalse($cActionShown->offsetExists($eActionTraitement['id']), 'la quatrième tombe');

	}

	/**
	 * Les points d'une culture, semaine par semaine (`CultivationLib::getOtherTasksWeeks()`) : une intervention sur trois
	 * semaines fait un point par semaine, une semaine qui en porte deux a deux points, dans l'ordre de leur nom, et deux
	 * fois la même action au même état ne font qu'un point.
	 */
	public function testWeeks(): void {

		if($this->requireAction(ACTION_FERTILISATION) === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$eCultivation = $this->getCultivation();
		$season = $eCultivation['season'];

		foreach([
			[ACTION_TRAITEMENT, Task::TODO, 11],
			[ACTION_FERTILISATION, Task::TODO, 10],
			[ACTION_FERTILISATION, Task::TODO, 11],
			[ACTION_FERTILISATION, Task::TODO, 12],
			[ACTION_FERTILISATION, Task::TODO, 12],
			[ACTION_TRAITEMENT, Task::DONE, 30],
			[ACTION_TRAITEMENT, Task::TODO, 30],
		] as [$action, $status, $week]) {
			$this->createTask($eCultivation, $action, $status, $season.'-W'.$week);
		}

		CultivationLib::fillOtherTasks(new \Collection([$eCultivation['id'] => $eCultivation]), CultivationLib::getOtherActions($this->eStructure), [$this->getAction(ACTION_FERTILISATION)['id'], $this->getAction(ACTION_TRAITEMENT)['id']]);

		$weeks = $eCultivation['otherTasks'];
		$week = fn(int $week) => strtotime($season.'-W'.sprintf('%02d', $week));

		$this->assertEquals([$week(10), $week(11), $week(12), $week(30)], array_keys($weeks), 'un point par semaine de la fertilisation, puis en semaine 30');
		$this->assertEquals([1, 2, 1, 2], array_map(count(...), array_values($weeks)), 'deux points en semaine 11 et en semaine 30, un seul pour la fertilisation saisie deux fois en semaine 12');
		$this->assertEquals([TRUE, TRUE], [strcmp($weeks[$week(11)][0]['action']['name'], $weeks[$week(11)][1]['action']['name']) < 0, $weeks[$week(30)][0]['status'] === Task::DONE], 'dans l\'ordre du nom, puis faite avant à faire');

	}

	public function testBuild(): void {

		if($this->requireAction(ACTION_FERTILISATION) === FALSE) {
			return;
		}

		$eActionFertilisation = $this->getAction(ACTION_FERTILISATION);
		$cActionOther = CultivationLib::getOtherActions($this->eStructure);

		foreach([
			'une action de la structure' => [[$eActionFertilisation['id']], TRUE],
			'une liste vide' => [[], TRUE],
			'une action inconnue' => [[0], FALSE],
			'la plantation, dessinée par la frise' => [[$this->getAction(ACTION_PLANTATION)['id']], FALSE],
			'deux fois la même' => [[$eActionFertilisation['id'], $eActionFertilisation['id']], FALSE],
			'un texte' => [['fertilisation'], FALSE],
			'trois actions' => [array_slice($cActionOther->getIds(), 0, \structure\Member::SERIES_ACTIONS_MAX), TRUE],
			'quatre actions' => [array_slice($cActionOther->getIds(), 0, \structure\Member::SERIES_ACTIONS_MAX + 1), FALSE],
		] as $case => [$actions, $expected]) {

			$eMember = new \structure\Member([
				'cAction' => $cActionOther
			]);

			$fw = new \FailWatch();
			$eMember->build(['viewSeriesActions'], ['viewSeriesActions' => $actions]);

			$this->assertEquals($expected, $fw->ok(), $case);

		}

	}

	private function getTasks(Cultivation $eCultivation): \Collection {
		return $eCultivation['cTaskOther'];
	}

}
?>
