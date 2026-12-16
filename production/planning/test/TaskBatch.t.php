<?php
namespace planning;

/**
 * Les gestes de lot de la Semaine et du Jour (L5d, `TaskBatchUi`) : chacun écrit ce qu'écrit le geste
 * de l'ancien planning, par la même méthode de `\series\TaskLib`, et refuse ce qu'il refuse. Ce que la
 * réponse redessine se vérifie dans `FingerprintTest`.
 *
 * Lancement : dev/test package=planning file=TaskBatch
 */
class TaskBatchTest extends HarvestFixtureTest {

	public function testDone(): void {

		$cTask = $this->createTasks();

		[$data, , $action] = $this->callBatch('doBatchDone', $cTask);

		if($this->assertTrue($action instanceof \ViewAction, 'le lot « Fait » est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals('batch', $data->gesture, 'le lot « Fait » ne vide pas la sélection');

		foreach($this->reload($cTask) as $eTask) {
			$this->assertEquals(\series\Task::DONE, $eTask['status'], 'une intervention du lot « Fait » n\'est pas faite');
		}

	}

	public function testTodo(): void {

		$cTask = $this->createTasks();
		$this->callBatch('doBatchDone', $cTask);

		[, , $action] = $this->callBatch('doBatchTodo', $cTask);

		$this->assertTrue($action instanceof \ViewAction, 'le lot « À faire » est refusé : '.implode(', ', $this->getFails($action)));

		foreach($this->reload($cTask) as $eTask) {
			$this->assertEquals(\series\Task::TODO, $eTask['status'], 'une intervention du lot « À faire » n\'est pas à faire');
		}

	}

	public function testDoneRefusedOnDone(): void {

		$cTask = $this->createTasks();
		$this->callBatch('doBatchDone', $cTask);

		[, , $action] = $this->callBatch('doBatchDone', $cTask);

		$this->assertTrue(($action instanceof \ViewAction) === FALSE, 'le lot « Fait » accepte des interventions déjà faites');

	}

	public function testPlannedDate(): void {

		$cTask = $this->createTasks();
		$thursday = week_date_day(\Clock::week(), 4);

		[, , $action] = $this->callBatch('doBatchPlannedDate', $cTask, ['plannedDate' => $thursday]);

		$this->assertTrue($action instanceof \ViewAction, 'le lot « Planifier » sur un jour est refusé : '.implode(', ', $this->getFails($action)));

		foreach($this->reload($cTask) as $eTask) {
			$this->assertEquals($thursday, $eTask['plannedDate'], 'une intervention du lot n\'est pas posée sur le jour choisi');
		}

	}

	public function testPlannedWeek(): void {

		$cTask = $this->createTasks();
		$next = TaskDayLib::getNextWeek(\Clock::week());

		// Une intervention faite que le lot ne touche pas : sans elle, le lot viderait l'écran, qui se rendrait
		// entier pour retirer la rangée des outils (R-Retours-0410, point 18).
		$this->createTask($this->getCultivation(), ACTION_FERTILISATION, \series\Task::DONE, \Clock::week());

		[$data, , $action] = $this->callBatch('doBatchPlannedWeek', $cTask, ['plannedWeek' => $next]);

		if($this->assertTrue($action instanceof \ViewAction, 'le lot « Planifier » sur une semaine est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		foreach($this->reload($cTask) as $eTask) {
			$this->assertEquals($next, $eTask['plannedWeek'], 'une intervention du lot n\'est pas reportée à la semaine choisie');
		}

		// Une intervention qui vide son bloc le retire seul (`emptied`, R-Retours-0810, 222), les autres retirent leur carte.
		$this->assertTrue(
			$data->change === 'board' or (
				is_array($data->change) and
				array_keys($data->change) === $cTask->getIds() and
				array_diff($data->change, ['remove', 'emptied']) === []
			),
			'les interventions parties de la semaine ne se retirent pas de l\'écran'
		);

	}

	public function testIncrement(): void {

		$cTask = $this->createTasks();

		[, , $action] = $this->callBatch('doBatchIncrement', $cTask, ['increment' => 1]);

		$this->assertTrue($action instanceof \ViewAction, 'le lot « Décaler » est refusé : '.implode(', ', $this->getFails($action)));

		foreach($this->reload($cTask) as $eTask) {
			$this->assertEquals(TaskDayLib::getNextWeek(\Clock::week()), $eTask['plannedWeek'], 'une intervention du lot n\'est pas décalée d\'une semaine');
		}

	}

	/**
	 * Décalée à la semaine suivante, une intervention où l'on a saisi du temps reste dans la semaine, et sa
	 * carte redessinée dit sa semaine prévue (FZ, `TaskCardUi::hasOtherWeek()`). Sans temps, elle part. La
	 * voisine restée dans le bloc fait de chaque réponse la seule attendue : seule, l'intervention viderait son
	 * bloc (`emptied`) ou l'écran (`board`).
	 */
	public function testIncrementStarted(): void {

		$this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week());

		$eTaskStarted = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week());
		$this->createTimesheet($eTaskStarted, 0.5);

		$eTaskIdle = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week());

		$next = TaskDayLib::getNextWeek(\Clock::week());

		foreach([
			[$eTaskStarted, 'card', 'commencée dans la semaine'],
			[$eTaskIdle, 'remove', 'sans temps dans la semaine'],
		] as [$eTask, $change, $label]) {

			[$data, , $action] = $this->callBatch('doBatchIncrement', new \Collection([$eTask['id'] => $eTask]), ['increment' => 1]);

			if($this->assertTrue($action instanceof \ViewAction, 'le lot « Décaler » est refusé sur l\'intervention '.$label.' : '.implode(', ', $this->getFails($action))) === FALSE) {
				continue;
			}

			$this->assertEquals($next, $this->reload(new \Collection([$eTask]))->first()['plannedWeek'], 'l\'intervention '.$label.' n\'est pas décalée d\'une semaine');
			$this->assertEquals([$eTask['id'] => $change], $data->change, 'l\'intervention '.$label.' n\'a pas la réponse attendue');

			if($change === 'card') {
				$this->assertTrue(TaskCardUi::hasOtherWeek($data->ccTask[$eTask['action']['id']][$eTask['id']], \Clock::week()), 'la carte redessinée de l\'intervention décalée ne dit pas sa semaine prévue');
			}

		}

	}

	/**
	 * Le glissement à droite (retour du 2026-11-08, « si on décale une intervention d'une semaine donnée, elle va
	 * uniquement en semaine suivante ») : une intervention de la semaine, gardée à l'écran par son temps, va à la
	 * semaine suivante avec son jour de semaine, et y reste quand on rejoue le geste. Une intervention en retard y
	 * va d'un saut, une intervention déjà prévue plus tard ne recule pas.
	 */
	public function testPostpone(): void {

		$week = \Clock::week();
		$next = TaskDayLib::getNextWeek($week);
		$thursday = week_date_day($week, 4);

		$eTaskStarted = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, $week, $thursday);
		$this->createTimesheet($eTaskStarted, 0.5);

		$eTaskLate = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, toWeek(week_date_starts($week).' - 21 DAYS'));

		$later = toWeek(week_date_starts($week).' + 21 DAYS');
		$eTaskLater = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, $later);

		for($gesture = 1; $gesture <= 3; $gesture++) {

			[, , $action] = $this->callBatch('doBatchPostpone', new \Collection([$eTaskStarted['id'] => $eTaskStarted]));

			if($this->assertTrue($action instanceof \ViewAction, 'le glissement '.$gesture.' est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
				return;
			}

			$eTaskReloaded = $this->reload(new \Collection([$eTaskStarted]))->first();

			$this->assertEquals($next, $eTaskReloaded['plannedWeek'], 'après le glissement '.$gesture.', l\'intervention n\'est pas à la semaine suivante');
			$this->assertEquals(week_date_day($next, 4), $eTaskReloaded['plannedDate'], 'après le glissement '.$gesture.', l\'intervention ne garde pas son jeudi');

		}

		$this->callBatch('doBatchPostpone', new \Collection([$eTaskLate['id'] => $eTaskLate, $eTaskLater['id'] => $eTaskLater]));

		$this->assertEquals($next, $this->reload(new \Collection([$eTaskLate]))->first()['plannedWeek'], 'l\'intervention en retard ne va pas à la semaine suivante');
		$this->assertEquals($later, $this->reload(new \Collection([$eTaskLater]))->first()['plannedWeek'], 'l\'intervention prévue plus tard recule');

	}

	/**
	 * Une intervention faite ne se décale pas (`Task::acceptPostpone()`), et le lot qui la porte est
	 * refusé entier, comme dans l'ancien planning.
	 */
	public function testIncrementRefusedOnDone(): void {

		$cTask = $this->createTasks();
		$this->callBatch('doBatchDone', new \Collection([$cTask->first()['id'] => $cTask->first()]));

		[, , $action] = $this->callBatch('doBatchIncrement', $cTask, ['increment' => 1]);

		$this->assertTrue(($action instanceof \ViewAction) === FALSE, 'le lot « Décaler » accepte une intervention faite');

		foreach($this->reload($cTask) as $eTask) {
			$this->assertEquals(\Clock::week(), $eTask['plannedWeek'], 'le lot refusé a décalé une intervention');
		}

	}

	public function testUser(): void {

		$cTask = $this->createTasks();
		$eUser = $this->getMember();

		[, $instructions, $action] = $this->callBatch('doBatchUser', $cTask, ['user' => $eUser['id'], 'action' => 'add']);

		if($this->assertTrue($action instanceof \ViewAction, 'le lot « Affecter » est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertTrue($this->clearsSelection($instructions), 'le lot « Affecter » de la Semaine garde la sélection, que toute action de la barre vide (retour 253)');

		foreach($this->reload($cTask) as $eTask) {
			$this->assertTrue(in_array($eUser['id'], $eTask['plannedUsers'] ?? [], TRUE), 'une intervention du lot n\'est pas affectée');
		}

		$this->callBatch('doBatchUser', $cTask, ['user' => $eUser['id'], 'action' => 'delete']);

		foreach($this->reload($cTask) as $eTask) {
			$this->assertFalse(in_array($eUser['id'], $eTask['plannedUsers'] ?? [], TRUE), 'une intervention du lot reste affectée après le retrait');
		}

	}

	public function testDayUser(): void {

		$cTask = $this->createTasks();
		$eUser = $this->getMember();

		[, $instructions, $action] = $this->callDay('doBatchUser', ['ids' => $cTask->getIds(), 'user' => $eUser['id'], 'action' => 'add']);

		if($this->assertTrue($action instanceof \ViewAction, 'le lot « Affecter » du Jour est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertTrue($this->clearsSelection($instructions), 'le lot « Affecter » du Jour garde la sélection, que toute action de la barre vide (retour 253)');

	}

	public function testUserRefusedOutsideStructure(): void {

		$cTask = $this->createTasks();

		// Un compte du décor qui n'appartient à aucune structure (`FixtureLib::USERS`).
		$eUser = \user\User::model()
			->select('id')
			->whereEmail('decor.sans.structure@example.org')
			->get();

		if($this->assertTrue($eUser->notEmpty() and \structure\MemberLib::isMember($eUser, $this->eStructure) === FALSE, 'le décor n\'a plus de compte hors de toute structure') === FALSE) {
			return;
		}

		[, , $action] = $this->callBatch('doBatchUser', $cTask, ['user' => $eUser['id'], 'action' => 'add']);

		$this->assertTrue($action instanceof \NotExpectedAction, 'le lot « Affecter » accepte une personne hors de la structure');

	}

	/**
	 * Une personne partie de la structure dont la période de présence court encore reste dans les listes de
	 * l'équipe, mais « Affecter » ne la propose plus (`fillMember()`) : l'action la refuserait (`getUser()`).
	 */
	public function testUserMenuMembersOnly(): void {

		$eUser = $this->getMemberPlanning();
		$this->addPresence($eUser);

		// Le départ se pose sans `MemberLib` : le test veut seulement un membre parti, et la transaction du test
		// l'annule.
		\structure\Member::model()
			->whereUser($eUser)
			->whereStructure($this->eStructure)
			->update(['status' => \structure\Member::OUT]);

		$cUser = \hr\TeammateLib::getUsersForPlanning($this->eStructure);

		if($this->assertTrue($cUser->offsetExists($eUser['id']), 'le décor ne garde pas la personne partie dans l\'équipe par sa présence') === FALSE) {
			return;
		}

		TaskBatchLib::fillMember($this->eStructure, $cUser);

		$this->assertFalse($cUser[$eUser['id']]['isMember'], '« Affecter » propose une personne partie de la structure');
		$this->assertTrue($cUser[$this->getMember()['id']]['isMember'], '« Affecter » ne propose plus un membre');

		$action = $this->executePage('series/task:doUpdateUserCollection', ['structure' => $this->eStructure['id'], 'ids' => $this->createTasks()->getIds(), 'user' => $eUser['id'], 'action' => 'add'], 'POST');
		$this->assertTrue($action instanceof \NotExpectedAction, 'l\'action accepte la personne que le menu ne propose plus');

	}

	/**
	 * La page d'une intervention du planning porte, sans suivi du temps, le même menu « Affecter » que la barre de
	 * lot (`TaskUi::getAssign()`) : sa liste de l'équipe est marquée par `TaskDetailLib::getUsers()`, et une
	 * personne partie de la structure n'y est pas proposée.
	 */
	public function testUserMenuMembersOnlyOnTaskPage(): void {

		$eUser = $this->getMemberPlanning();
		$this->addPresence($eUser);
		$this->addPresence($this->getMember());

		\structure\Member::model()
			->whereUser($eUser)
			->whereStructure($this->eStructure)
			->update(['status' => \structure\Member::OUT]);

		$eTask = $this->createTasks()->first();

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/intervention/'.$eTask['id'], [], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la page de l\'intervention ne se rend pas') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$html = new \series\TaskUi()->getAssign($data->eTask, $data->cUser);

		$this->assertTrue(str_contains($html, 'post-user="'.$this->getMember()['id'].'"'), '« Affecter » ne propose pas un membre présent la semaine de l\'intervention');
		$this->assertFalse(str_contains($html, 'post-user="'.$eUser['id'].'"'), '« Affecter » propose une personne partie de la structure');

	}

	/**
	 * Une personne qui garde son accès à la structure mais n'était pas dans l'équipe la semaine planifiée d'une
	 * intervention du lot, partie depuis ou pas encore arrivée, ne s'y affecte pas, comme depuis la fiche
	 * (`TaskDetailLib::getUsers()`, `canAssign`). Le retrait reste permis : il défait une affectation passée.
	 */
	public function testUserRefusedOutsidePresence(): void {

		$this->addPresenceTeam();

		$eUser = $this->getMember();

		$eTaskNow =$this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week());
		// Le décor met l'équipe en place depuis le début de la saison précédente : deux saisons avant, personne n'y est.
		$eTaskBefore = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, ($this->getSeason() - 2).'-W20');
		$cTask = new \Collection([$eTaskNow['id'] => $eTaskNow, $eTaskBefore['id'] => $eTaskBefore]);

		$cUser = \hr\TeammateLib::getUsersForPlanning($this->eStructure, withPresenceAbsence: TRUE);

		if($this->assertTrue(
			$cUser->offsetExists($eUser['id']) and
			\hr\Presence::isWeekPresent($cUser[$eUser['id']]['cPresence'], $eTaskBefore['plannedWeek'])->empty(),
			'le décor met le membre dans l\'équipe la semaine '.$eTaskBefore['plannedWeek']
		) === FALSE) {
			return;
		}

		[, , $action] = $this->callBatch('doBatchUser', $cTask, ['user' => $eUser['id'], 'action' => 'add']);
		$this->assertEquals(['Task::plannedUsers.absent'], $this->getFails($action), 'le lot « Affecter » affecte une personne absente de l\'équipe la semaine planifiée');

		[, , $action] = $this->callDay('doBatchUser', ['ids' => $cTask->getIds(), 'user' => $eUser['id'], 'action' => 'add']);
		$this->assertEquals(['Task::plannedUsers.absent'], $this->getFails($action), 'le lot « Affecter » du Jour affecte une personne absente de l\'équipe la semaine planifiée');

		$action = $this->executePage('series/task:doUpdateUserCollection', ['structure' => $this->eStructure['id'], 'ids' => $cTask->getIds(), 'user' => $eUser['id'], 'action' => 'add'], 'POST');
		$this->assertEquals(['Task::plannedUsers.absent'], $this->getFails($action), 'le lot « Affecter » de l\'ancien planning affecte une personne absente de l\'équipe la semaine planifiée');

		foreach($this->reload($cTask) as $eTask) {
			$this->assertEquals([], $eTask['plannedUsers'], 'un lot « Affecter » refusé écrit');
		}

		\series\TaskLib::updateUser($cTask, $eUser, 'add');

		[, , $action] = $this->callBatch('doBatchUser', $cTask, ['user' => $eUser['id'], 'action' => 'delete']);
		$this->assertTrue($action instanceof \ViewAction, 'le lot ne retire pas une personne absente de l\'équipe la semaine planifiée : '.implode(', ', $this->getFails($action)));

		\series\TaskLib::updateUser($cTask, $eUser, 'add');

		$action = $this->executePage('series/task:doUpdateUserCollection', ['structure' => $this->eStructure['id'], 'ids' => $cTask->getIds(), 'user' => $eUser['id'], 'action' => 'delete'], 'POST');
		$this->assertTrue($action instanceof \ViewAction, 'l\'ancien planning ne retire pas une personne absente de l\'équipe la semaine planifiée : '.implode(', ', $this->getFails($action)));

	}

	public function testDelete(): void {

		$cTask = $this->createTasks();

		[$data, , $action] = $this->callBatch('doBatchDelete', $cTask);

		if($this->assertTrue($action instanceof \ViewAction, 'le lot « Supprimer » est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals(0, $this->reload($cTask)->count(), 'une intervention du lot « Supprimer » est restée');

	}

	/**
	 * Une intervention d'une autre structure, postée sur l'adresse de la nôtre : le lot est refusé avant
	 * toute écriture.
	 */
	public function testForeignRefused(): void {

		$eTaskForeign = $this->createTaskForeign();

		[, , $action] = $this->callBatch('doBatchDone', new \Collection([$eTaskForeign['id'] => $eTaskForeign]));

		$this->assertTrue(($action instanceof \ViewAction) === FALSE, 'le lot accepte une intervention d\'une autre structure');
		$this->assertEquals(\series\Task::TODO, \series\Task::model()->select('status')->whereId($eTaskForeign['id'])->getValue('status'), 'le lot refusé a écrit sur l\'intervention d\'une autre structure');

	}

	/**
	 * Le Jour : les mêmes routes, rendues par la vue de ses gestes.
	 */
	public function testDayDone(): void {

		$cTask = $this->createTasks();

		[$data, , $action] = $this->callDay('doBatchDone', ['ids' => $cTask->getIds()]);

		if($this->assertTrue($action instanceof \ViewAction, 'le lot « Fait » du Jour est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals([TaskDayLib::NONE, \Clock::date()], $data->change, 'le lot « Fait » du Jour ne redessine pas « Sans jour » et aujourd\'hui');

	}

	/**
	 * « Temps » sur un lot (R-Retours-1210, lot BG) : un total pour la journée, partagé entre les interventions
	 * cochées. Deux plantations d'une série sans surface n'ont que le partage égalitaire : 1h30 donne 45 minutes
	 * à chacune, qui remplacent le temps déjà saisi ce jour-là (décision du 12/12, « Le lot remplace »). Celle à faire
	 * passe faite.
	 */
	public function testTime(): void {

		$eTaskTodo = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week());
		$eTaskDone = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());

		$this->createTimesheet($eTaskDone, 0.5);

		$cTask = new \Collection([$eTaskTodo['id'] => $eTaskTodo, $eTaskDone['id'] => $eTaskDone]);

		[$data, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1.5')]);

		if($this->assertTrue($action instanceof \ViewAction, '« Temps » est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals('batchTime', $data->gesture, '« Temps » ne ferme pas son panneau');

		$this->assertEquals([\Clock::date() => 0.75], $this->getTimes($eTaskTodo), 'l\'intervention à faire ne reçoit pas la moitié du total');
		$this->assertEquals([\Clock::date() => 0.75], $this->getTimes($eTaskDone), 'la part de l\'intervention faite ne remplace pas son temps du jour');

		$this->assertEquals(\series\Task::DONE, \series\Task::model()->select('status')->whereId($eTaskTodo['id'])->getValue('status'), 'l\'intervention à faire qui a reçu du temps n\'est pas passée faite');

	}

	/**
	 * Des récoltes de la même unité se partagent le total à la quantité récoltée le jour choisi (arbitrage de
	 * du 12/10), sans clé postée : 1, 2 et 3 kg pour 1h30 donnent 15, 30 et 45 minutes, et une récolte
	 * cochée sans quantité ce jour ne reçoit rien. Celle-ci est à faire et n'a encore rien reçu, donc pas d'unité,
	 * le cas le plus courant : elle ne fait pas perdre la quantité aux autres. Les parts relues en base font le
	 * total.
	 */
	public function testTimeHarvest(): void {

		if($this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$cTask = new \Collection();

		foreach([1.0, 2.0, 3.0] as $quantity) {
			$eTask = $this->createTaskHarvest($this->getCultivation(), \Clock::week(), \Clock::date());
			$this->createHarvest($eTask, $quantity, \Clock::date());
			$cTask[$eTask['id']] = $eTask;
		}

		$eTaskEmpty = $this->createTask($this->getCultivation(), ACTION_RECOLTE, \series\Task::TODO, \Clock::week());

		if($this->assertDecorPresent(\series\TaskLib::getById($eTaskEmpty['id'])['harvestUnit'] === NULL, 'une récolte à faire sans quantité n\'a pas d\'unité') === FALSE) {
			return;
		}

		$cTask[$eTaskEmpty['id']] = $eTaskEmpty;

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1.5'), 'distribution' => 'fair']);

		if($this->assertTrue($action instanceof \ViewAction, '« Temps » sur des récoltes est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$times = [];

		foreach($cTask as $eTask) {
			$times[] = $this->getTimes($eTask)[\Clock::date()] ?? 0.0;
		}

		$this->assertEquals([0.25, 0.5, 0.75, 0.0], $times, 'les récoltes ne se partagent pas le total à la quantité du jour');

		$total = \series\Timesheet::model()
			->whereTask('IN', $cTask->getIds())
			->whereUser(\user\ConnectionLib::getOnline())
			->getValue(new \Sql('SUM(time)', 'float'));

		$this->assertEquals(1.5, round($total, 2), 'les parts écrites ne font pas le total');

	}

	/**
	 * Des récoltes cochées dont aucune n'a de quantité le jour choisi n'ont rien pour départager le total : le
	 * lot est refusé sans rien écrire.
	 */
	public function testTimeHarvestless(): void {

		if($this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$eTask = $this->createTaskHarvest($this->getCultivation(), \Clock::week(), \Clock::date());
		$this->createHarvest($eTask, 2.0, week_date_day(\Clock::week(), 1));

		$cTask = new \Collection([$eTask['id'] => $eTask]);

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1')]);

		$this->assertEquals(['Timesheet::time.harvestless'], $this->getFails($action), 'des récoltes sans quantité ce jour ne refusent pas le total');
		$this->assertEquals([], $this->getTimes($eTask), 'le lot refusé a écrit du temps');

	}

	/**
	 * Des plantations de séries qui ont une surface, sur des cultures qui ont une densité, offrent la surface, le
	 * nombre de plants et les parts égales, plants d'office. Le partage suit la clé postée, et une clé que la
	 * sélection n'offre pas est refusée.
	 */
	public function testTimeDistribution(): void {

		$cTask = new \Collection();

		foreach([[30, 4.0], [60, 1.0]] as [$area, $density]) {

			$eCultivation = $this->createCultivation($this->createSeries('Série de '.$area.' m²'));

			// La surface d'une série se calcule de ses emplacements, que le décor ne pose pas : elle s'écrit
			// ici telle que le calcul l'aurait laissée, seule base que lit le partage.
			$eCultivation['series']['area'] = $area;
			\series\SeriesLib::update($eCultivation['series'], ['area']);

			$eCultivation['series'] = \series\SeriesLib::getById($eCultivation['series']['id']);
			$eCultivation['distance'] = \series\Cultivation::DENSITY;
			$eCultivation['density'] = $density;
			\series\CultivationLib::update($eCultivation, ['distance', 'density', 'rows', 'rowSpacing', 'plantSpacing']);

			$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());
			$cTask[$eTask['id']] = $eTask;

		}

		$action = $this->executePage('planning/taskWeek:batchTime', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'ids' => $cTask->getIds(),
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau « Temps » est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(['area', 'plant', 'fair'], $data->distributions, 'des plantations sur des séries mesurées n\'offrent pas les trois clés');
		$this->assertEquals('plant', $data->distribution, 'des plantations ne se partagent pas d\'office au nombre de plants');

		$eTaskSmall = $cTask->first();
		$eTaskLarge = $cTask->last();

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1.5'), 'distribution' => 'area']);

		$this->assertTrue($action instanceof \ViewAction, '« Temps » à la surface est refusé : '.implode(', ', $this->getFails($action)));
		$this->assertEquals([\Clock::date() => 0.5], $this->getTimes($eTaskSmall), 'la série de 30 m² ne reçoit pas le tiers du total');
		$this->assertEquals([\Clock::date() => 1.0], $this->getTimes($eTaskLarge), 'la série de 60 m² ne reçoit pas les deux tiers du total');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1'), 'distribution' => 'plant']);

		$this->assertTrue($action instanceof \ViewAction, '« Temps » au nombre de plants est refusé : '.implode(', ', $this->getFails($action)));
		// Le temps s'écrit en `float32` : il se compare à la minute. L'heure remplace l'heure et demie du premier envoi.
		$this->assertEquals(40, (int)round($this->getTimes($eTaskSmall)[\Clock::date()] * 60), '120 plants sur 180 ne reçoivent pas les deux tiers de l\'heure');
		$this->assertEquals(20, (int)round($this->getTimes($eTaskLarge)[\Clock::date()] * 60), '60 plants sur 180 ne reçoivent pas le tiers de l\'heure');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1'), 'distribution' => 'harvest']);

		$this->assertTrue($action instanceof \NotExpectedAction, 'une clé que la sélection n\'offre pas est acceptée');

	}

	/**
	 * Une intervention hors culture dans le lot : le partage égalitaire seul, comme l'ancien formulaire, quelle
	 * que soit la clé postée.
	 */
	public function testTimeOutside(): void {

		$eCategoryOther = \work\CategoryLib::getByStructure($this->eStructure, fqn: CATEGORIE_ADMINISTRATION);

		if($this->assertDecorPresent($eCategoryOther->notEmpty(), 'la structure '.static::STRUCTURE.' a une catégorie d\'administration') === FALSE) {
			return;
		}

		$eTaskOutside = new \series\Task([
			'structure' => $this->eStructure,
			'series' => new \series\Series(),
			'cultivation' => new \series\Cultivation(),
			'plant' => new \plant\Plant(),
			'action' => $this->getAction(ACTION_PLANTATION),
			'category' => $eCategoryOther,
			'status' => \series\Task::DONE,
			'doneWeek' => \Clock::week(),
			'doneDate' => \Clock::date(),
			'repeatMaster' => new \series\Repeat(),
		]);

		// Sans build(), qui refuserait l'action de culture dans la catégorie d'administration : le partage ne lit
		// que la catégorie, et le décor évite de chercher une action propre à cette catégorie.
		\series\TaskLib::create($eTaskOutside);

		$eTask = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());

		$cTask = new \Collection([$eTask['id'] => $eTask, $eTaskOutside['id'] => $eTaskOutside]);

		$document = $this->getTimePanel($cTask);

		if($document === NULL) {
			return;
		}

		$this->assertEquals(NULL, $document->querySelector('input[type="radio"][name="distribution"]'), 'une sélection hors culture offre un choix de clé');
		$this->assertEquals('fair', $document->querySelector('input[type="hidden"][name="distribution"]')?->getAttribute('value'), 'une sélection hors culture ne poste pas les parts égales');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1'), 'distribution' => 'area']);

		$this->assertTrue($action instanceof \ViewAction, '« Temps » hors culture est refusé : '.implode(', ', $this->getFails($action)));
		$this->assertEquals([\Clock::date() => 0.5], $this->getTimes($eTaskOutside), 'l\'intervention hors culture ne reçoit pas la moitié');
		$this->assertEquals([\Clock::date() => 0.5], $this->getTimes($eTask), 'l\'intervention de culture ne reçoit pas la moitié');

	}

	/**
	 * Le panneau : les jours passés et aujourd'hui à choisir, aujourd'hui choisi, le champ du temps de la
	 * personne connectée (R-SaisieEquipe), et aucune ligne fondée sur la quantité récoltée hors d'une récolte.
	 */
	public function testTimePanel(): void {

		$cTask = $this->createTasks();

		$document = $this->getTimePanel($cTask);

		if($document === NULL) {
			return;
		}

		$this->assertEquals(0, $document->querySelectorAll('[data-basis^="harvest-"]')->length, 'une ligne qui n\'est pas une récolte se fonde sur la quantité récoltée');

		$this->assertEquals(\Clock::date(), $document->querySelector('input[type="hidden"][name="date"]')?->getAttribute('value'), 'le panneau ne choisit pas aujourd\'hui');
		$this->assertEquals(4, $document->querySelectorAll('[data-planning-batch-time-day]')->length, 'les jours passés et aujourd\'hui ne se choisissent pas tous');

		$this->assertTrue($document->querySelector('input[type="hidden"][name="time['.\user\ConnectionLib::getOnline()['id'].']"]') !== NULL, 'le temps de la personne connectée n\'a pas le champ que lit `doBatchTime`');

	}

	/**
	 * Une seule intervention cochée (retour 295) : le panneau n'a rien à répartir. Une plantation d'une série
	 * qui a une surface et des plants, où deux lignes auraient à choisir leur clé, ne montre pas de boutons
	 * radios, la clé part cachée, et le total va entier à l'intervention, qui passe faite.
	 */
	public function testTimePanelOne(): void {

		$eCultivation = $this->createCultivation($this->createSeries('Série de 30 m²'));

		// Même écriture que `testTimeDistribution()` : la surface telle que le calcul l'aurait laissée.
		$eCultivation['series']['area'] = 30;
		\series\SeriesLib::update($eCultivation['series'], ['area']);

		$eCultivation['series'] = \series\SeriesLib::getById($eCultivation['series']['id']);
		$eCultivation['distance'] = \series\Cultivation::DENSITY;
		$eCultivation['density'] = 4.0;
		\series\CultivationLib::update($eCultivation, ['distance', 'density', 'rows', 'rowSpacing', 'plantSpacing']);

		$eTask = $this->createTask($eCultivation, ACTION_PLANTATION, \series\Task::TODO, \Clock::week());
		$cTask = new \Collection([$eTask['id'] => $eTask]);

		$document = $this->getTimePanel($cTask);

		if($document === NULL) {
			return;
		}

		$this->assertEquals(0, $document->querySelectorAll('[data-wrapper~="distribution"], input[type="radio"][name="distribution"]')->length, 'une seule intervention a une répartition à choisir');
		$this->assertTrue(in_array($document->querySelector('input[type="hidden"][name="distribution"]')?->getAttribute('value'), ['area', 'plant'], TRUE), 'la clé d\'une seule intervention ne part pas cachée');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1.5'), 'distribution' => $document->querySelector('input[type="hidden"][name="distribution"]')?->getAttribute('value')]);

		if($this->assertTrue($action instanceof \ViewAction, '« Temps » sur une seule intervention est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals([\Clock::date() => 1.5], $this->getTimes($eTask), 'une seule intervention ne reçoit pas le total entier');
		$this->assertTrue(\series\TaskLib::getById($eTask['id'])->isDone(), 'l\'intervention seule qui a reçu du temps n\'est pas passée faite');

	}

	/**
	 * La barre selon ce qui est coché (retour 295), `PlanningTaskSelection.updateMenu()` joué dans node sur la
	 * barre que chaque rôle reçoit : « Temps » se montre à une carte comme à deux, « Fait ! » à deux seulement.
	 * Bruno, au planning limité, ne donne pas de temps à une intervention à faire : « Temps » se cache tant
	 * qu'aucune carte faite n'est cochée, une comme plusieurs. Une récolte sans quantité dans la semaine, cochée
	 * seule, n'a aucun jour où recevoir du temps : « Temps » se cache, et revient dès qu'une autre carte la rejoint.
	 */
	public function testMenuTime(): void {

		$this->createTasks();

		$cases = [
			'une à faire' => [['todo']],
			'une faite' => [['done']],
			'deux à faire' => [['todo'], ['todo']],
			'une à faire et une faite' => [['todo'], ['done']],
			'une récolte sans quantité' => [['todo', 'not-time']],
			'une récolte sans quantité et une à faire' => [['todo', 'not-time'], ['todo']],
		];

		foreach($this->renderMenuScreens() as $name => $document) {

			$hidden = $this->playMenu($document, $cases);

			if($hidden !== NULL) {

				$this->assertEquals(
					['une à faire' => FALSE, 'une faite' => FALSE, 'deux à faire' => FALSE, 'une à faire et une faite' => FALSE, 'une récolte sans quantité' => TRUE, 'une récolte sans quantité et une à faire' => FALSE],
					array_map(fn(array $case) => $case['time'], $hidden),
					'au planning complet, « Temps » ne se cache pas pour la seule récolte sans quantité cochée seule, dans '.$name
				);
				$this->assertEquals(
					['une à faire' => TRUE, 'une faite' => TRUE, 'deux à faire' => FALSE, 'une à faire et une faite' => TRUE, 'une récolte sans quantité' => TRUE, 'une récolte sans quantité et une à faire' => FALSE],
					array_map(fn(array $case) => $case['done'], $hidden),
					'« Fait ! » ne se montre pas à plusieurs cartes à faire seulement, dans '.$name
				);

			}

		}

		\user\ConnectionLib::setOnline($this->getMemberPlanning());

		foreach($this->renderMenuScreens() as $name => $document) {

			$hidden = $this->playMenu($document, $cases);

			if($hidden !== NULL) {

				$this->assertEquals(
					['une à faire' => TRUE, 'une faite' => FALSE, 'deux à faire' => TRUE, 'une à faire et une faite' => FALSE, 'une récolte sans quantité' => TRUE, 'une récolte sans quantité et une à faire' => TRUE],
					array_map(fn(array $case) => $case['time'], $hidden),
					'au planning limité, « Temps » ne suit pas la présence d\'une carte faite, dans '.$name
				);

			}

		}

	}

	/**
	 * La marque que le menu lit (`not-time`) : la case d'une récolte la porte tant que la semaine ne lui connaît
	 * aucune quantité, à la Semaine comme au Jour, et jamais celle d'une autre intervention. Au Jour, la case
	 * d'une récolte est sur la carte de sa première colonne, qui peut n'avoir rien récolté ce jour-là : elle
	 * juge la semaine (`harvestWeekTotal`), pas la quantité du jour que la carte montre (retour 360).
	 */
	public function testCheckboxTime(): void {

		if($this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$eTaskPlanted = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week());
		$eTaskEmpty = $this->createTask($this->getCultivation(), ACTION_RECOLTE, \series\Task::TODO, \Clock::week());
		$eTaskHarvested = $this->createTaskHarvest($this->getCultivation(), \Clock::week(), \Clock::date());
		$this->createHarvest($eTaskHarvested, 2.0, \Clock::date());
		$eTaskHarvestedLater = $this->createTaskHarvest($this->getCultivation(), \Clock::week(), week_date_day(\Clock::week(), 2));
		$this->createTimesheet($eTaskHarvestedLater, 0.5, week_date_day(\Clock::week(), 1));
		$this->createHarvest($eTaskHarvestedLater, 1.0, week_date_day(\Clock::week(), 2));

		foreach($this->renderMenuScreens() as $name => $document) {

			$marked = [];

			foreach([$eTaskPlanted, $eTaskEmpty, $eTaskHarvested, $eTaskHarvestedLater] as $eTask) {

				$checkbox = $document->querySelector('input[name="batch[]"][value="'.$eTask['id'].'"]');

				if($this->assertTrue($checkbox !== NULL, 'l\'intervention '.$eTask['id'].' n\'a pas de case dans '.$name) === FALSE) {
					continue 2;
				}

				$marked[] = in_array('not-time', explode(' ', $checkbox->getAttribute('data-batch')), TRUE);

			}

			$this->assertEquals([FALSE, TRUE, FALSE, FALSE], $marked, 'la plantation, la récolte sans quantité, la récolte de 2 kg et celle récoltée mardi, dont la case est lundi, ne portent pas la marque attendue dans '.$name);

		}

	}

	/**
	 * Les deux écrans qui portent la barre, rendus pour la personne connectée.
	 */
	private function renderMenuScreens(): array {

		[$documentWeek] = $this->renderTasks();
		[$documentDay] = $this->renderTaskDay();

		return ['la Semaine' => $documentWeek, 'le Jour' => $documentDay];

	}

	/**
	 * Pour chaque sélection, si « Temps » et « Fait ! » sortent cachés d'`updateMenu()`. L'entrée « Temps » porte
	 * la marque que la barre rendue lui donne ; `NULL` quand la barre n'a pas d'entrée « Temps ».
	 */
	private function playMenu(\Dom\HTMLDocument $document, array $cases): ?array {

		$time = $document->querySelector('#planning-batch .planning-batch-time');

		if($this->assertTrue($time !== NULL, 'la barre ne rend pas « Temps »') === FALSE) {
			return NULL;
		}

		$class = $this->getSelectionClass();

		if($class === NULL) {
			return NULL;
		}

		$script = '
			const vm = require("vm");

			const hidden = {};
			const entry = (name, marked) => ({
				classList: {toggle: (className, on) => { hidden[name] = on; }},
				hasAttribute: attribute => marked && attribute === "data-planning-batch-time-done"
			});
			const entries = {
				".planning-batch-time": entry("time", '.json_encode($time->hasAttribute('data-planning-batch-time-done')).'),
				".planning-batch-done": entry("done", false)
			};

			const context = vm.createContext({
				qsa: (selector, each) => { if(entries[selector]) { each(entries[selector]); } }
			});

			vm.runInContext('.json_encode($class).' + ";globalThis.PlanningTaskSelection = PlanningTaskSelection;", context);

			const results = {};

			for(const [name, cards] of Object.entries('.json_encode($cases).')) {

				const selection = cards.map((batch, index) => ({value: String(index + 1), batch: batch}));
				selection.filter = selector => Array.prototype.filter.call(selection, card => card.batch.includes(/~="([^"]+)"/.exec(selector)[1]));

				context.PlanningTaskSelection.updateMenu(selection);
				results[name] = {time: hidden.time, done: hidden.done};

			}

			process.stdout.write(JSON.stringify(results));
		';

		[$results, $trace] = $this->runNode($script);

		if($this->assertTrue(is_array($results) and count($results) === count($cases), 'node ne rend pas son résultat : '.$trace) === FALSE) {
			return NULL;
		}

		return $results;

	}

	/**
	 * Bruno, au planning limité, saisit son propre temps (décision du 04/10, voie ii). Une
	 * intervention à faire lui reste en lecture, puisque recevoir du temps la passerait faite : sa ligne dit
	 * « À faire » et le total va aux seules interventions faites.
	 */
	public function testTimeLimited(): void {

		$eTaskDone = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());
		$eTaskTodo = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week(), \Clock::date());

		\user\ConnectionLib::setOnline($this->getMemberPlanning());

		$cTask = new \Collection([$eTaskDone['id'] => $eTaskDone, $eTaskTodo['id'] => $eTaskTodo]);

		$document = $this->getTimePanel($cTask);

		if($document === NULL) {
			return;
		}

		$this->assertEquals(NULL, $document->querySelector('[data-planning-batch-time-task="'.$eTaskTodo['id'].'"]'), 'la ligne à faire de Bruno reçoit une part');
		$this->assertTrue($document->querySelector('[data-planning-batch-time-task="'.$eTaskDone['id'].'"]') !== NULL, 'la ligne faite de Bruno ne reçoit pas de part');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1.5')]);

		$this->assertTrue($action instanceof \ViewAction, 'le temps de Bruno est refusé : '.implode(', ', $this->getFails($action)));
		$this->assertEquals([\Clock::date() => 1.5], $this->getTimes($eTaskDone), 'le temps de Bruno ne va pas entier à l\'intervention faite');
		$this->assertEquals([], $this->getTimes($eTaskTodo), 'le temps de Bruno est écrit sur l\'intervention à faire');
		$this->assertFalse(\series\TaskLib::getById($eTaskTodo['id'])->isDone(), 'le temps de Bruno passe l\'intervention faite');

	}

	/**
	 * Au planning limité, une faite et une à faire cochées ne laissent qu'une ligne recevoir une part : comme à une
	 * seule intervention, le panneau ne propose pas de répartition, et la clé part cachée. La série a sa surface
	 * et sa densité, pour que deux lignes ouvertes aient eu le choix.
	 */
	public function testTimeLimitedOne(): void {

		$eCultivation = $this->createCultivation($this->createSeries('Série de 30 m²'));

		// Même écriture que `testTimeDistribution()` : la surface telle que le calcul l'aurait laissée.
		$eCultivation['series']['area'] = 30;
		\series\SeriesLib::update($eCultivation['series'], ['area']);

		$eCultivation['series'] = \series\SeriesLib::getById($eCultivation['series']['id']);
		$eCultivation['distance'] = \series\Cultivation::DENSITY;
		$eCultivation['density'] = 4.0;
		\series\CultivationLib::update($eCultivation, ['distance', 'density', 'rows', 'rowSpacing', 'plantSpacing']);

		$eTaskDone = $this->createTask($eCultivation, ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());
		$eTaskTodo = $this->createTask($eCultivation, ACTION_PLANTATION, \series\Task::TODO, \Clock::week(), \Clock::date());
		$cTask = new \Collection([$eTaskDone['id'] => $eTaskDone, $eTaskTodo['id'] => $eTaskTodo]);

		$document = $this->getTimePanel($cTask);

		if($document !== NULL) {
			$this->assertTrue($document->querySelectorAll('input[type="radio"][name="distribution"]')->length > 1, 'au planning complet, deux lignes ouvertes d\'une série mesurée n\'ont pas de répartition à choisir');
		}

		\user\ConnectionLib::setOnline($this->getMemberPlanning());

		$document = $this->getTimePanel($cTask);

		if($document === NULL) {
			return;
		}

		$this->assertEquals(0, $document->querySelectorAll('[data-wrapper~="distribution"], input[type="radio"][name="distribution"]')->length, 'une seule ligne ouverte a une répartition à choisir');

		$distribution = $document->querySelector('input[type="hidden"][name="distribution"]')?->getAttribute('value');

		$this->assertTrue(in_array($distribution, ['area', 'plant'], TRUE), 'la clé d\'une seule ligne ouverte ne part pas cachée');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1.5'), 'distribution' => $distribution]);

		$this->assertTrue($action instanceof \ViewAction, 'le temps de Bruno est refusé : '.implode(', ', $this->getFails($action)));
		$this->assertEquals([\Clock::date() => 1.5], $this->getTimes($eTaskDone), 'le temps de Bruno ne va pas entier à l\'intervention faite');
		$this->assertEquals([], $this->getTimes($eTaskTodo), 'le temps de Bruno est écrit sur l\'intervention à faire');

	}

	/**
	 * Au rôle planning limité, une intervention à faire qui n'est pas une récolte reste verrouillée, et ne compte pas
	 * dans le choix de la clé : les récoltes faites se partagent le total à la quantité du jour, 1 et 2 kg pour
	 * 1h30 donnant 30 minutes et 1 heure.
	 */
	public function testTimeLimitedHarvest(): void {

		if($this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$cTask = new \Collection();

		foreach([1.0, 2.0] as $quantity) {
			$eTask = $this->createTaskHarvest($this->getCultivation(), \Clock::week(), \Clock::date());
			$this->createHarvest($eTask, $quantity, \Clock::date());
			$cTask[$eTask['id']] = $eTask;
		}

		$eTaskTodo = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week(), \Clock::date());
		$cTask[$eTaskTodo['id']] = $eTaskTodo;

		\user\ConnectionLib::setOnline($this->getMemberPlanning());

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1.5')]);

		if($this->assertTrue($action instanceof \ViewAction, 'le temps de Bruno sur ses récoltes est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$times = [];

		foreach($cTask as $eTask) {
			$times[] = $this->getTimes($eTask)[\Clock::date()] ?? 0.0;
		}

		$this->assertEquals([0.5, 1.0, 0.0], $times, 'une ligne verrouillée qui n\'est pas une récolte prive les récoltes de leur quantité');

	}

	/**
	 * Le plafond de 24 heures se juge sur le jour entier, total compris : refusé, le lot n'écrit rien et ne
	 * coche rien. Aucune durée postée et un jour hors de la semaine affichée sont refusés de même. Un total nul sur
	 * des lignes sans temps ne change rien : il passe, et n'écrit ni ne coche rien.
	 */
	public function testTimeRefused(): void {

		$cTask = $this->createTasks();

		$this->createTimesheet($this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date()), 20.0);

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('5')]);
		$this->assertEquals(['Timesheet::time.tooLong'], $this->getFails($action), 'un total qui passe 24 heures dans la journée n\'est pas refusé');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => []]);
		$this->assertEquals(['Timesheet::time.missing'], $this->getFails($action), 'un envoi sans durée n\'est pas refusé');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('0')]);
		$this->assertTrue($action instanceof \ViewAction, 'un total nul sur des lignes sans temps est refusé : '.implode(', ', $this->getFails($action)));

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => week_date_day(\Clock::week(), 1).' - 1 DAY', 'time' => $this->getTimePosted('1')]);
		$this->assertTrue($this->getFails($action) !== [], 'un jour invalide n\'est pas refusé');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => toDate(\Clock::date().' - 7 DAYS'), 'time' => $this->getTimePosted('1')]);
		$this->assertEquals(['Timesheet::date.week'], $this->getFails($action), 'un jour d\'une autre semaine n\'est pas refusé');

		foreach($cTask as $eTask) {
			$this->assertEquals([], $this->getTimes($eTask), 'un lot refusé a écrit du temps');
		}

		foreach($this->reload($cTask) as $eTask) {
			$this->assertEquals(\series\Task::TODO, $eTask['status'], 'un lot refusé a passé une intervention faite');
		}

	}

	/**
	 * Deux personnes (R-SaisieEquipe) : le temps de chacune se partage par la clé sur ses propres lignes de temps,
	 * et ne se répète pas sur chaque intervention. 1h30 et 1 heure sur deux plantations sans surface donnent 45 et
	 * 30 minutes à chacune. Le panneau propose la personne connectée en tête, et une personne présente.
	 */
	public function testTimeTeam(): void {

		$this->addPresenceTeam();

		$eUserOnline = \user\ConnectionLib::getOnline();
		$eUserBruno = $this->getMemberPlanning();

		$cTask = $this->createTasks();

		$action = $this->executePage('planning/taskWeek:batchTime', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'ids' => $cTask->getIds(),
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau « Temps » est refusé : '.implode(', ', $this->getFails($action)))) {

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			$this->assertEquals($eUserOnline['id'], $data->cUserTime->first()['id'], 'le panneau ne montre pas la personne connectée en tête');
			$this->assertTrue($data->cUserTime->offsetExists($eUserBruno['id']), 'le panneau ne propose pas une personne présente dans la semaine');

		}

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => [$eUserOnline['id'] => '1.5', $eUserBruno['id'] => '1']]);

		if($this->assertTrue($action instanceof \ViewAction, '« Temps » pour deux est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		foreach($cTask as $eTask) {
			$this->assertEquals([$eUserOnline['id'] => 0.75, $eUserBruno['id'] => 0.5], $this->getTimeByUser($eTask), 'une intervention ne reçoit pas la moitié du temps de chacun');
		}

		foreach($this->reload($cTask) as $eTask) {
			$this->assertTrue($eTask->isDone(), 'une intervention à faire qui a reçu du temps n\'est pas passée faite');
		}

	}

	/**
	 * Plus de 24 heures dans la journée d'une personne se refusent sous sa ligne, une personne d'une autre
	 * structure sous le temps de l'équipe, et une personne que le rôle limité ne peut pas écrire de même : rien ne
	 * s'écrit, ni le temps de l'autre personne, ni la coche.
	 */
	public function testTimeTeamRefused(): void {

		$this->addPresenceTeam();

		$eUserOnline = \user\ConnectionLib::getOnline();
		$eUserBruno = $this->getMemberPlanning();

		$cTask = $this->createTasks();

		$this->createTimesheet($this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date()), 20.0);

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => [$eUserOnline['id'] => '5', $eUserBruno['id'] => '1']]);
		$this->assertEquals(['Timesheet::time.tooLong' => 'time['.$eUserOnline['id'].']'], $this->getFailWrappers($action), '25 heures pour la personne connectée ne sont pas refusées sous sa ligne');

		$eUserStranger = \user\User::model()
			->select('id')
			->whereEmail('decor.f2.admin@example.org')
			->get();

		if($this->assertDecorPresent($eUserStranger->notEmpty(), 'le décor porte le compte decor.f2.admin@example.org')) {

			[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => [$eUserBruno['id'] => '1', $eUserStranger['id'] => '0.5']]);
			$this->assertEquals(['Timesheet::user.check' => 'timeTeam'], $this->getFailWrappers($action), 'le temps d\'un membre d\'une autre structure n\'est pas refusé');

		}

		// Le rôle limité ne passe pas faite une intervention à faire (`TaskBatchLib::fillTimes()`) : son cas porte
		// sur des interventions faites.
		$eTaskDone = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());

		\user\ConnectionLib::setOnline($eUserBruno);

		[, , $action] = $this->callBatch('doBatchTime', new \Collection([$eTaskDone['id'] => $eTaskDone]), ['date' => \Clock::date(), 'time' => [$eUserBruno['id'] => '1', $eUserOnline['id'] => '1']]);
		$this->assertEquals(['Timesheet::user.check' => 'timeTeam'], $this->getFailWrappers($action), 'le planning limité écrit le temps d\'une autre personne');

		$cTask[$eTaskDone['id']] = $eTaskDone;

		foreach($cTask as $eTask) {
			$this->assertEquals([], $this->getTimeByUser($eTask), 'un lot refusé a écrit du temps');
		}

		foreach($this->reload($cTask->find(fn(\series\Task $eTask) => $eTask->isTodo())) as $eTask) {
			$this->assertEquals(\series\Task::TODO, $eTask['status'], 'un lot refusé a passé une intervention faite');
		}

	}

	/**
	 * Le lot remplace (décision du 12/12) : une case retapée plus petite retire du temps à chaque ligne, et 0 efface
	 * le jour de chacune, sans passer faite une intervention à faire.
	 */
	public function testTimeReplaceLower(): void {

		$eTaskTodo = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week());
		$eTaskDone = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());

		$this->createTimesheet($eTaskTodo, 0.5);
		$this->createTimesheet($eTaskDone, 0.5);

		$cTask = new \Collection([$eTaskTodo['id'] => $eTaskTodo, $eTaskDone['id'] => $eTaskDone]);

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('0.5')]);

		if($this->assertTrue($action instanceof \ViewAction, 'une heure retapée en une demi-heure est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals([\Clock::date() => 0.25], $this->getTimes($eTaskTodo), 'la ligne à faire ne descend pas au quart d\'heure');
		$this->assertEquals([\Clock::date() => 0.25], $this->getTimes($eTaskDone), 'la ligne faite ne descend pas au quart d\'heure');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('0')]);

		if($this->assertTrue($action instanceof \ViewAction, '0 sur le lot est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals([], $this->getTimes($eTaskTodo), '0 n\'efface pas le jour de la ligne à faire');
		$this->assertEquals([], $this->getTimes($eTaskDone), '0 n\'efface pas le jour de la ligne faite');

	}

	/**
	 * Une ligne sans part selon la clé et le jour garde son temps, ni compté ni touché (réponse du 12/12, « Elle le
	 * garde ») : deux récoltes, l'une récoltée le jour choisi, l'autre non mais avec une demi-heure ce jour-là. Une
	 * heure retapée va entière à la première, et la seconde garde sa demi-heure.
	 */
	public function testTimeKeepsUnshared(): void {

		if($this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$eTaskShared = $this->createTaskHarvest($this->getCultivation(), \Clock::week(), \Clock::date());
		$this->createHarvest($eTaskShared, 2.0, \Clock::date());

		$eTaskKept = $this->createTaskHarvest($this->getCultivation(), \Clock::week(), \Clock::date());
		$this->createHarvest($eTaskKept, 1.0, week_date_starts(\Clock::week()));
		$this->createTimesheet($eTaskKept, 0.5);

		$cTask = new \Collection([$eTaskShared['id'] => $eTaskShared, $eTaskKept['id'] => $eTaskKept]);

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1')]);

		if($this->assertTrue($action instanceof \ViewAction, '« Temps » sur deux récoltes est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals([\Clock::date() => 1.0], $this->getTimes($eTaskShared), 'la récolte du jour ne reçoit pas l\'heure entière');
		$this->assertEquals([\Clock::date() => 0.5], $this->getTimes($eTaskKept), 'la récolte sans quantité ce jour perd sa demi-heure');

	}

	/**
	 * Au planning limité, une ligne à faire verrouillée garde le temps que Bruno y a déjà : son heure retapée va
	 * entière à la ligne faite.
	 */
	public function testTimeKeepsLocked(): void {

		$eUserBruno = $this->getMemberPlanning();

		$eTaskDone = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());
		$eTaskTodo = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week(), \Clock::date());

		$this->createTimesheetFor($eTaskTodo, $eUserBruno, 0.5, \Clock::date());

		\user\ConnectionLib::setOnline($eUserBruno);

		$cTask = new \Collection([$eTaskDone['id'] => $eTaskDone, $eTaskTodo['id'] => $eTaskTodo]);

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1')]);

		if($this->assertTrue($action instanceof \ViewAction, 'le temps de Bruno est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals([\Clock::date() => 1.0], $this->getTimes($eTaskDone), 'l\'heure de Bruno ne va pas entière à la ligne faite');
		$this->assertEquals([\Clock::date() => 0.5], $this->getTimes($eTaskTodo), 'la ligne verrouillée de Bruno perd sa demi-heure');

	}

	/**
	 * Le panneau poste toute case montrée : la personne connectée, dont la case vaut encore son heure du jour,
	 * répartie à la main sur une seule ligne, n'est pas touchée, et son heure ne se repartage pas. Le temps de Bruno,
	 * posté à côté, se partage.
	 */
	public function testTimeUntouched(): void {

		$this->addPresenceTeam();

		$eUserOnline = \user\ConnectionLib::getOnline();
		$eUserBruno = $this->getMemberPlanning();

		$cTask = $this->createTasks();

		$this->createTimesheet($cTask->first(), 1.0);

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => [$eUserOnline['id'] => '1', $eUserBruno['id'] => '1']]);

		if($this->assertTrue($action instanceof \ViewAction, '« Temps » pour deux est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals([$eUserOnline['id'] => 1.0, $eUserBruno['id'] => 0.5], $this->getTimeByUser($cTask->first()), 'la première ligne ne garde pas l\'heure de la personne connectée, ou ne reçoit pas la moitié de Bruno');
		$this->assertEquals([$eUserBruno['id'] => 0.5], $this->getTimeByUser($cTask->last()), 'l\'heure de la personne connectée est repartagée');

	}

	/**
	 * Une baisse n'est jamais refusée, même sur une journée déjà au-delà de 24 heures, écrite avant la borne : 23
	 * heures ailleurs et une heure sur chacune des deux lignes, retapées en une heure pour les deux.
	 */
	public function testTimeLowerOverDay(): void {

		$cTask = $this->createTasks();

		$this->createTimesheet($this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date()), 23.0);

		foreach($cTask as $eTask) {
			$this->createTimesheet($eTask, 1.0);
		}

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1')]);

		if($this->assertTrue($action instanceof \ViewAction, 'une baisse sur une journée de 25 heures est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		foreach($cTask as $eTask) {
			$this->assertEquals([\Clock::date() => 0.5], $this->getTimes($eTask), 'une ligne ne descend pas à la demi-heure');
		}

	}

	/**
	 * La borne se juge une fois, sur l'écart net (cas de l'architecte) : une journée de 25 heures, deux lignes à 1 h 30
	 * et 30 minutes, retapées à 1 h 36 en parts égales. L'une descend de 42 minutes, l'autre monte de 18 : la journée
	 * baisse de 24 minutes, et le geste passe.
	 */
	public function testTimeMixedOverDay(): void {

		$cTask = $this->createTasks();

		$this->createTimesheet($this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date()), 23.0);

		$this->createTimesheet($cTask->first(), 1.5);
		$this->createTimesheet($cTask->last(), 0.5);

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1.6')]);

		if($this->assertTrue($action instanceof \ViewAction, 'une baisse nette qui monte une ligne est refusée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		foreach($cTask as $eTask) {
			$this->assertEquals(48, (int)round($this->getTimes($eTask)[\Clock::date()] * 60), 'une ligne ne finit pas à 48 minutes');
		}

	}

	/**
	 * Au bord des 24 heures, une ligne qui monte et une qui descend : 22 heures ailleurs, 1 h 30 et 30 minutes sur les
	 * lignes. Trois minutes de plus au total passent la journée et sont refusées sans rien écrire, trois de moins
	 * passent.
	 */
	public function testTimeEdgeOfDay(): void {

		$cTask = $this->createTasks();

		$this->createTimesheet($this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date()), 22.0);

		$this->createTimesheet($cTask->first(), 1.5);
		$this->createTimesheet($cTask->last(), 0.5);

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('2.05')]);

		$this->assertEquals(['Timesheet::time.tooLong' => 'time['.\user\ConnectionLib::getOnline()['id'].']'], $this->getFailWrappers($action), 'trois minutes de trop sur une journée pleine ne sont pas refusées sous la ligne de la personne');
		$this->assertEquals([\Clock::date() => 1.5], $this->getTimes($cTask->first()), 'le refus a changé la première ligne');
		$this->assertEquals([\Clock::date() => 0.5], $this->getTimes($cTask->last()), 'le refus a changé la seconde ligne');

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('1.95')]);

		if($this->assertTrue($action instanceof \ViewAction, 'trois minutes de moins sur une journée pleine sont refusées : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$minutes = 0;

		foreach($cTask as $eTask) {
			$minutes += (int)round(array_sum($this->getTimes($eTask)) * 60);
		}

		$this->assertEquals(117, $minutes, 'les deux lignes ne font pas 1 h 57');

	}

	/**
	 * Le contrat de `\series\TimesheetLib::writeByTasks()` ne change pas pour ses autres appelants (l'API) : un ajout
	 * qui passe 24 heures dans la journée est toujours refusé.
	 */
	public function testTimeWriteByTasksBound(): void {

		$cTask = $this->createTasks();

		$this->createTimesheet($this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date()), 23.5);

		$fw = new \FailWatch();

		\series\TimesheetLib::writeByTasks($cTask, new \series\Timesheet([
			'structure' => $this->eStructure,
			'user' => \user\ConnectionLib::getOnline(),
			'date' => \Clock::date(),
		]), 1.0, 'fair');

		$this->assertTrue(str_ends_with($fw->getLast() ?? '', 'time.tooLong'), 'un ajout qui passe 24 heures est accepté par writeByTasks()');

		foreach($cTask as $eTask) {
			$this->assertEquals([], $this->getTimes($eTask), 'l\'ajout refusé a écrit du temps');
		}

	}

	/**
	 * Le temps de la personne dans une autre structure, le même jour, ne compte pas dans sa journée : 23 heures
	 * ailleurs n'empêchent pas deux heures ici.
	 */
	public function testTimeOtherStructure(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$eTaskForeign = $this->createTaskForeign();

		// Écrite par le modèle : `TimesheetLib::create()` recalculerait l'intervention dans la structure connectée, et le
		// témoin n'a besoin que d'une ligne de la même personne, le même jour, sous une autre structure.
		$eTimesheetForeign = new \series\Timesheet([
			'structure' => $this->getStructureForeign(),
			'user' => \user\ConnectionLib::getOnline(),
			'series' => $eTaskForeign['series'],
			'cultivation' => $eTaskForeign['cultivation'],
			'plant' => $eTaskForeign['plant'],
			'task' => $eTaskForeign,
			'time' => 23.0,
			'date' => \Clock::date(),
			'week' => \Clock::week(),
		]);

		\series\Timesheet::model()->insert($eTimesheetForeign);

		$cTask = $this->createTasks();

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted('2')]);

		if($this->assertTrue($action instanceof \ViewAction, 'le temps d\'une autre structure compte dans la journée : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		foreach($cTask as $eTask) {
			$this->assertEquals([\Clock::date() => 1.0], $this->getTimes($eTask), 'une ligne ne reçoit pas son heure');
		}

	}

	/**
	 * Le partage se compte à la minute : deux minutes sur trois lignes en donnent une aux deux premières, et la
	 * troisième, qui reçoit 0, voit son temps du jour effacé.
	 */
	public function testTimeRemainderErases(): void {

		$cTask = $this->createTasks();

		$eTaskThird = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::TODO, \Clock::week());
		$cTask[$eTaskThird['id']] = $eTaskThird;

		foreach($cTask as $eTask) {
			$this->createTimesheet($eTask, 0.5);
		}

		[, , $action] = $this->callBatch('doBatchTime', $cTask, ['date' => \Clock::date(), 'time' => $this->getTimePosted((string)(2 / 60))]);

		if($this->assertTrue($action instanceof \ViewAction, 'deux minutes sur trois lignes sont refusées : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$minutes = [];

		foreach($cTask as $eTask) {
			$minutes[] = (int)round(array_sum($this->getTimes($eTask)) * 60);
		}

		$this->assertEquals([1, 1, 0], $minutes, 'les deux minutes ne vont pas aux deux premières lignes');
		$this->assertEquals([], $this->getTimes($eTaskThird), 'la troisième ligne garde une ligne de temps à zéro');

	}

	/**
	 * Une ligne qui change entre `prepareTimes()` et `writeTimes()` finit à sa part : l'écriture part de la valeur
	 * lue sous verrou, pas de celle de la préparation. Ce cas ne joue pas deux connexions : c'est l'ordre des
	 * lectures dans la transaction qui garde le cas concurrent. Le refus dans la transaction (une journée remplie
	 * entre les deux) ne se joue pas ici : son `rollBack()` vide toute la pile, celle du test comprise.
	 */
	public function testTimeChangedBetween(): void {

		$cTask = $this->createTasks();

		$eTimesheet = $this->createTimesheet($cTask->first(), 0.5);

		$cUser = TimeTeamLib::getUsersForWeek($this->eStructure, \Clock::week(), $cTask);

		$cTaskPrepared = \series\TaskLib::getByIds($cTask->getIds(), properties: \series\Task::getSelection());

		TaskBatchLib::fillTimes($cTaskPrepared, \Clock::week(), $cUser);
		TaskBatchLib::prepareTimes($this->eStructure, $cTaskPrepared, \Clock::week(), $cUser, ['date' => \Clock::date(), 'time' => $this->getTimePosted('2')]);

		\series\Timesheet::model()
			->whereId($eTimesheet['id'])
			->update(['time' => 1.25]);

		TaskBatchLib::writeTimes($this->eStructure, $cTaskPrepared, \Clock::week());

		foreach($cTask as $eTask) {
			$this->assertEquals([\Clock::date() => 1.0], $this->getTimes($eTask), 'une ligne ne finit pas à sa part');
		}

	}

	/**
	 * Au planning limité, Bruno ne retire pas le temps d'une autre personne en lui postant 0 (sécurité, plan T3) : le
	 * lot est refusé, rien ne s'efface.
	 */
	public function testTimeLimitedEraseOther(): void {

		$eUserOnline = \user\ConnectionLib::getOnline();
		$eUserBruno = $this->getMemberPlanning();

		$eTaskDone = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());

		$this->createTimesheet($eTaskDone, 1.0);

		\user\ConnectionLib::setOnline($eUserBruno);

		[, , $action] = $this->callBatch('doBatchTime', new \Collection([$eTaskDone['id'] => $eTaskDone]), ['date' => \Clock::date(), 'time' => [$eUserBruno['id'] => '1', $eUserOnline['id'] => '0']]);

		$this->assertEquals(['Timesheet::user.check' => 'timeTeam'], $this->getFailWrappers($action), 'le planning limité efface le temps d\'une autre personne');
		$this->assertEquals([$eUserOnline['id'] => 1.0], $this->getTimeByUser($eTaskDone), 'le lot refusé a touché le temps');

	}

	/**
	 * Le panneau part du temps de chaque personne le jour choisi, sur les lignes partagées : la case de la personne
	 * connectée porte sa demi-heure, Bruno, qui a un quart d'heure ce jour-là, est ouvert, et chaque ligne porte le
	 * temps de chacune. Au planning limité, Bruno ne lit que le sien.
	 */
	public function testTimePanelReplace(): void {

		$this->addPresenceTeam();

		$eUserOnline = \user\ConnectionLib::getOnline();
		$eUserBruno = $this->getMemberPlanning();

		$eTask = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());
		$eTaskOther = $this->createTask($this->getCultivation(), ACTION_PLANTATION, \series\Task::DONE, \Clock::week(), \Clock::date());

		$this->createTimesheet($eTask, 0.5);
		$this->createTimesheetFor($eTask, $eUserBruno, 0.25, \Clock::date());

		$cTask = new \Collection([$eTask['id'] => $eTask, $eTaskOther['id'] => $eTaskOther]);

		$document = $this->getTimePanel($cTask);

		if($document === NULL) {
			return;
		}

		$hidden = $document->querySelector('input[type="hidden"][name="time['.$eUserOnline['id'].']"]');

		$this->assertEquals(['0.5', FALSE], [$hidden?->getAttribute('value'), $hidden?->hasAttribute('disabled')], 'la case de la personne connectée ne part pas de sa demi-heure');

		$person = $document->querySelector('[data-planning-harvest-person="'.$eUserBruno['id'].'"]');

		$this->assertTrue($person !== NULL and $person->hasAttribute('data-planning-harvest-worked') and str_contains($person->getAttribute('class'), 'hide') === FALSE, 'Bruno, qui a du temps ce jour-là, n\'est pas ouvert');
		$this->assertTrue($document->querySelector('.planning-harvest-time[data-planning-harvest-replace]') !== NULL, 'le panneau ne remplace pas');

		$spent = json_decode($document->querySelector('[data-planning-batch-time-task="'.$eTask['id'].'"]')?->getAttribute('data-spent') ?? '{}', TRUE);

		$this->assertEquals($this->sortKeys([$eUserBruno['id'] => TRUE, $eUserOnline['id'] => TRUE]), $this->sortKeys($spent), 'la ligne ne porte pas le temps des deux personnes');

		\user\ConnectionLib::setOnline($eUserBruno);

		$document = $this->getTimePanel($cTask);

		if($document === NULL) {
			return;
		}

		$spent = json_decode($document->querySelector('[data-planning-batch-time-task="'.$eTask['id'].'"]')?->getAttribute('data-spent') ?? '{}', TRUE);

		$this->assertEquals([$eUserBruno['id']], array_keys($spent), 'au planning limité, la ligne porte le temps d\'une autre personne');

	}

	private function sortKeys(array $values): array {

		$keys = array_keys($values);
		sort($keys);

		return $keys;

	}

	/**
	 * Le temps d'une autre personne, posé par le modèle : sans `build()`, qui jugerait le temps saisi pour la
	 * personne connectée.
	 */
	private function createTimesheetFor(\series\Task $eTask, \user\User $eUser, float $time, string $date): void {

		\series\TimesheetLib::create(new \series\Timesheet([
			'structure' => $this->eStructure,
			'user' => $eUser,
			'series' => $eTask['series'],
			'cultivation' => $eTask['cultivation'],
			'plant' => $eTask['plant'],
			'task' => $eTask,
			'time' => $time,
			'date' => $date,
			'week' => toWeek($date),
		]));

	}

	/**
	 * Le Jour : la même route, rendue par la vue de ses gestes.
	 */
	public function testDayTime(): void {

		$cTask = $this->createTasks();

		[$data, , $action] = $this->callDay('doBatchTime', ['ids' => $cTask->getIds(), 'date' => \Clock::date(), 'time' => $this->getTimePosted('0.5')]);

		if($this->assertTrue($action instanceof \ViewAction, '« Temps » du Jour est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return;
		}

		$this->assertEquals('batchTime', $data->gesture, '« Temps » du Jour ne ferme pas son panneau');

		foreach($cTask as $eTask) {
			$this->assertEquals([\Clock::date() => 0.25], $this->getTimes($eTask), '« Temps » du Jour ne partage pas le total');
		}

	}

	/**
	 * Une semaine à venir n'a aucun jour où poser du temps : la barre ne propose pas « Temps », qui ouvrirait
	 * un panneau dont l'envoi ne pourrait qu'être refusé. La semaine en cours et une semaine passée le proposent.
	 */
	public function testTimeFutureWeek(): void {

		if($this->assertDecorPresent($this->eStructure->hasTime(), 'la structure suit le temps de travail') === FALSE) {
			return;
		}

		foreach([
			'la semaine en cours' => [\Clock::week(), TRUE],
			'une semaine passée' => [toWeek(\Clock::date().' - 7 DAYS'), TRUE],
			'une semaine à venir' => [toWeek(\Clock::date().' + 7 DAYS'), FALSE],
		] as $case => [$week, $expected]) {

			$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.new TaskBatchUi()->get($this->eStructure, 'taskWeek', $week, [], new \Collection()).'</body>', LIBXML_NOERROR);

			$this->assertEquals($expected, $document->querySelector('.planning-batch-time') !== NULL, $case.', « Temps » '.($expected ? 'manque à' : 'est proposé dans').' la barre');

		}

	}

	/**
	 * Le panneau « Temps » de la Semaine pour un lot, rendu comme sa vue le rend.
	 */
	private function getTimePanel(\Collection $cTask): ?\Dom\HTMLDocument {

		$action = $this->executePage('planning/taskWeek:batchTime', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'ids' => $cTask->getIds(),
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau « Temps » est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return NULL;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		$panel = new TaskBatchUi()->getTime($data->eStructure, $data->page, $data->week, $data->post, $data->cTaskBatch, $data->cUserTime, $data->days, $data->date, $data->distributions, $data->distribution);

		return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$panel->dialogOpen.$panel->body.$panel->dialogClose.'</body>', LIBXML_NOERROR);

	}

	/**
	 * Le temps de chaque personne sur une intervention, tous jours confondus.
	 */
	private function getTimeByUser(\series\Task $eTask): array {

		$time = [];

		foreach(\series\Timesheet::model()->select(['user', 'time'])->whereTask($eTask)->getCollection() as $eTimesheet) {
			$time[$eTimesheet['user']['id']] = ($time[$eTimesheet['user']['id']] ?? 0.0) + (float)$eTimesheet['time'];
		}

		return $time;

	}

	/**
	 * Le temps de la personne connectée sur une intervention, par jour.
	 */
	private function getTimes(\series\Task $eTask): array {

		$times = [];

		foreach(\series\Timesheet::model()
			->select(['date', 'time'])
			->whereTask($eTask)
			->whereUser(\user\ConnectionLib::getOnline())
			->getCollection() as $eTimesheet) {
			$times[$eTimesheet['date']] = ($times[$eTimesheet['date']] ?? 0.0) + $eTimesheet['time'];
		}

		return $times;

	}

	/**
	 * Le mode de sélection (R-Selection) vit dans le navigateur : le serveur rend « Sélectionner » et
	 * « Terminé » ensemble, avec « + Intervention » (R-Retours-0410-soir, I2), et jamais le mode ouvert ni une carte choisie. Chaque
	 * écran et chaque colonne du Jour le reposent en arrivant, pour qu'une réponse qui les redessine sans
	 * case le retrouve.
	 */
	public function testSelectMode(): void {

		$this->createTasks();

		[$document] = $this->renderTasks();
		$this->assertSelectMode($document, '#planning-week', 'la Semaine');

		[$document] = $this->renderTaskDay();
		$this->assertSelectMode($document, '#planning-day', 'le Jour');

		$columns = $document->querySelectorAll('#planning-day .planning-day-column');
		$this->assertTrue($columns->length > 0, 'le Jour ne rend aucune colonne');

		foreach($columns as $column) {
			$this->assertTrue(str_contains($column->getAttribute('onrender') ?? '', 'PlanningTaskSelection.apply()'), 'la colonne '.$column->getAttribute('data-column').' du Jour ne repose pas le mode en arrivant');
		}

		$none = $document->querySelector('#planning-day-'.TaskDayLib::NONE);

		if($none === NULL) {
			$this->assertFail('le Jour ne rend pas la colonne « Sans jour »');
			return;
		}

		$this->assertTrue(str_contains($none->getAttribute('onrender'), 'PlanningTaskDay.renderNone(this)'), '« Sans jour » perd son rendu de rail');

	}

	/**
	 * Modifier, Commenter, Une autre semaine et Décaler davantage écrivent par les routes de l'ancien planning,
	 * qui rechargent l'écran entier (retour 253) : la Semaine et le Jour rendus entiers vident la sélection par
	 * le nœud qui porte toutes leurs cases, que `parseRender()` passe avant elles. La réponse ciblée d'un geste
	 * ne rend jamais ce nœud, et garde ainsi la sélection qu'elle doit garder.
	 */
	public function testScreenClearsSelection(): void {

		$this->createTasks();

		[$document] = $this->renderTasks();
		$this->assertScreenClearsSelection($document, '#planning-week', 'la Semaine');

		[$document] = $this->renderTaskDay();
		$this->assertScreenClearsSelection($document, '#planning-day', 'le Jour');

	}

	private function assertScreenClearsSelection(\Dom\HTMLDocument $document, string $screen, string $name): void {

		$board = $document->querySelector('#planning-board');

		if($this->assertTrue($board !== NULL, $name.' ne rend pas #planning-board') === FALSE) {
			return;
		}

		$this->assertEquals('PlanningTaskSelection.reset()', $board->getAttribute('onrender'), 'après un rechargement, '.$name.' revient avec les cases cochées avant lui');

		$fields = $document->querySelectorAll($screen.' .planning-task [name="batch[]"]')->length;

		$this->assertTrue($fields > 0, $name.' ne rend aucune case à choisir');
		$this->assertEquals($fields, $board->querySelectorAll($screen.' .planning-task [name="batch[]"]')->length, $name.' rend des cases hors du nœud qui vide la sélection');

	}

	/**
	 * Un menu de la barre s'ouvre vers le haut, là où le titre de la barre porte le × : sa liste se pose
	 * au-dessus du × et non sur lui, faute de quoi le clic qui annule tombe sur une entrée qui écrit (lot CG).
	 * Le haut du × est 2.7rem au-dessus du haut du bouton, mesuré dans Chrome à la Semaine et au Jour : un
	 * décalage plus court laisse la liste sur lui.
	 */
	public function testMenuClearsHide(): void {

		// « Affecter » ne propose que l'équipe de la semaine : sans elle, la barre n'a pas ce menu à éprouver.
		$this->addPresenceTeam();
		$this->createTasks();

		[$document] = $this->renderTasks();
		$this->assertMenuClearsHide($document, 'la Semaine');

		[$document] = $this->renderTaskDay();
		$this->assertMenuClearsHide($document, 'le Jour');

	}

	private function assertMenuClearsHide(\Dom\HTMLDocument $document, string $name): void {

		$buttons = $document->querySelectorAll('#planning-batch [data-dropdown]');

		if($this->assertTrue($buttons->length > 0, $name.' ne rend aucun menu dans la barre') === FALSE) {
			return;
		}

		foreach($buttons as $button) {

			$label = trim($button->textContent);

			$this->assertEquals('top-start', $button->getAttribute('data-dropdown'), 'le menu « '.$label.' » de '.$name.' ne s\'ouvre plus vers le haut');
			$this->assertTrue($button->hasAttribute('data-dropdown-offset-y') and (float)$button->getAttribute('data-dropdown-offset-y') <= -2.7, 'la liste de « '.$label.' », dans '.$name.', se pose sur le × de la barre');

		}

	}

	/**
	 * Le × de la barre vide la sélection, ferme un menu ouvert depuis la barre et ferme le mode Sélectionner,
	 * dont les cases repartent (13/10, qui défait le retour 288) : il fait comme « Terminé ». Le × se lit
	 * sur la barre rendue par chaque écran et se joue dans node, `PlanningTaskSelection` extraite de
	 * `planning.js`.
	 */
	public function testHideLeavesSelectMode(): void {

		$this->createTasks();

		[$document] = $this->renderTasks();
		$this->assertHideLeavesSelectMode($document, 'la Semaine');

		[$document] = $this->renderTaskDay();
		$this->assertHideLeavesSelectMode($document, 'le Jour');

	}

	private function assertHideLeavesSelectMode(\Dom\HTMLDocument $document, string $name): void {

		$hide = $document->querySelector('#planning-batch .batch-hide');

		if($this->assertTrue($hide !== NULL, $name.' ne rend pas le × de la barre') === FALSE) {
			return;
		}

		$class = $this->getSelectionClass();

		if($class === NULL) {
			return;
		}

		$script = '
			const vm = require("vm");

			let purged = 0;
			const context = vm.createContext({
				Lime: {Dropdown: {purge: () => purged++}},
				qsa: (selector, each) => []
			});

			vm.runInContext('.json_encode($class).' + ";globalThis.PlanningTaskSelection = PlanningTaskSelection;", context);

			const selection = context.PlanningTaskSelection;
			selection.change = () => {};

			const play = code => {
				selection.selection = new Set(["1", "2"]);
				selection.selecting = true;
				purged = 0;
				vm.runInContext(code, context);
				return {selection: Array.from(selection.selection), selecting: selection.selecting, purged: purged};
			};

			process.stdout.write(JSON.stringify({hide: play('.json_encode($hide->getAttribute('onclick')).'), clear: play("PlanningTaskSelection.clear()")}));
		';

		[$results, $trace] = $this->runNode($script);

		if($this->assertTrue(is_array($results) and isset($results['hide'], $results['clear']), 'node ne rend pas son résultat : '.$trace) === FALSE) {
			return;
		}

		$this->assertEquals([], $results['hide']['selection'], 'le × de la barre ne vide pas la sélection dans '.$name);
		$this->assertFalse($results['hide']['selecting'], 'le × de la barre laisse ouvert le mode Sélectionner dans '.$name);
		$this->assertEquals(1, $results['hide']['purged'], 'le × de la barre laisse ouvert le menu de la barre dans '.$name);
		$this->assertFalse($results['clear']['selecting'], '« Terminé » ne ferme plus le mode Sélectionner dans '.$name);

	}

	/**
	 * La source de la classe `PlanningTaskSelection`, que node joue hors du navigateur ; `NULL`, après un
	 * échec nommé, quand `planning.js` ne la déclare plus.
	 */
	private function getSelectionClass(): ?string {

		$source = file_get_contents(LIME_DIRECTORY.'/production/planning/static/js/planning.js');

		$start = strpos($source, "\nclass PlanningTaskSelection {");
		$end = ($start === FALSE) ? FALSE : strpos($source, "\n}\n", $start);

		if($this->assertTrue($start !== FALSE and $end !== FALSE, 'planning.js ne déclare plus la classe PlanningTaskSelection') === FALSE) {
			return NULL;
		}

		return substr($source, $start, $end - $start + 2);

	}

	private function clearsSelection(array $instructions): bool {

		return str_contains(json_encode($instructions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'PlanningTaskSelection.clear()');

	}

	private function assertSelectMode(\Dom\HTMLDocument $document, string $screen, string $name): void {

		$this->assertEquals('PlanningTaskSelection.apply()', $document->querySelector($screen)->getAttribute('onrender'), $name.' ne repose pas le mode en arrivant');

		$open = $document->querySelectorAll($screen.' > .planning-tools .util-gestures-bar-search > .planning-select-open[data-planning-select-mode]');
		$close = $document->querySelectorAll($screen.' > .planning-tools .util-gestures-bar-search > .planning-select-close[data-planning-select-mode]');

		if($this->assertTrue($open->length === 1 and $close->length === 1, $name.' ne rend pas « Sélectionner » et « Terminé » une fois chacun dans la rangée des outils') === FALSE) {
			return;
		}

		$this->assertTrue($document->querySelector($screen.' > .planning-tools a[href*=":create"]') !== NULL, $name.' ne pose pas « + Intervention » dans la rangée des outils');
		$this->assertFalse($open->item(0)->classList->contains('hide') or $close->item(0)->classList->contains('hide'), $name.' masque un des deux libellés par `hide`, que le JS devrait lever');

		$this->assertEquals(0, $document->querySelectorAll('.planning-selecting, .planning-task-selected, '.$screen.' [name="batch[]"]:checked')->length, $name.' est rendu avec le mode ouvert ou une carte choisie');
		$this->assertTrue($document->querySelectorAll($screen.' .planning-task [name="batch[]"]')->length > 0, $name.' ne rend aucune case à choisir');

		foreach(['.planning-batch-todo', '.batch-item-delete'] as $selector) {

			$node = $document->querySelector('#planning-batch '.$selector);

			if($this->assertTrue($node !== NULL, $name.' ne rend pas '.$selector.' dans la barre') === FALSE) {
				continue;
			}

			$this->assertTrue($node->getAttribute('data-confirm-one') !== NULL and $node->getAttribute('data-confirm-many') !== NULL, $name.' ne rend pas les deux questions de '.$selector.', au singulier et au pluriel');

		}

	}

	private function createTasks(): \Collection {

		$cTask = new \Collection();

		foreach([ACTION_PLANTATION, ACTION_PLANTATION] as $fqn) {
			$eTask = $this->createTask($this->getCultivation(), $fqn, \series\Task::TODO, \Clock::week());
			$cTask[$eTask['id']] = $eTask;
		}

		return $cTask;

	}

	private function reload(\Collection $cTask): \Collection {

		return \series\Task::model()
			->select(['id', 'status', 'plannedWeek', 'plannedDate', 'plannedUsers'])
			->whereId('IN', $cTask->getIds())
			->getCollection();

	}

	/**
	 * Le temps de la personne connectée tel que la table des personnes le poste (`time[<user>]`).
	 */
	private function getTimePosted(string $time): array {

		return [\user\ConnectionLib::getOnline()['id'] => $time];

	}

	/**
	 * Un geste de lot de la Semaine, rendu par sa vue `doBatch`.
	 */
	private function callBatch(string $route, \Collection $cTask, array $input = []): array {

		$action = $this->executePage('planning/taskWeek:'.$route, $input + [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'ids' => $cTask->getIds(),
		], 'POST');

		if(($action instanceof \ViewAction) === FALSE) {
			return [NULL, [], $action];
		}

		[$data, $template] = $this->runView('doBatch', $action, 'taskWeek');

		return [$data, $template->formatInstructions(), $action];

	}

}
?>
