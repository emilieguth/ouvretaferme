<?php
namespace series;

/**
 * Les écritures en lot des interventions par l'API, `POST task/plannedIncrement` et `POST task/plannedUsers`
 * (production/series/api/Task_0_1beta.a.php) : les gestes « Décaler » et « Affecter » d'une sélection de l'écran,
 * bornés à SeriesSetting::TASK_BATCH_LIMIT interventions, refusés en entier avant toute écriture, et qui rendent ce
 * qu'ils ont changé.
 *
 * Les interventions sont celles du décor (`SeriesFixtureTest`), dans la transaction de la méthode. La personne
 * affectée est le membre du décor, mis dans l'équipe depuis le début de la saison comme le fait le décor du planning.
 * Qu'une erreur au milieu du lot ne laisse rien d'écrit se joue hors de la transaction du test, dans
 * `TaskBatchApiRollBack`.
 *
 * Lancement : dev/test package=series file=TaskBatchApi
 */
class TaskBatchApiTest extends SeriesFixtureTest {

	private function requireDecor(): bool {

		return ($this->requireMember() and $this->requireAction(ACTION_PLANTATION));

	}

	/** Deux plantations à faire, en semaines 10 et 11 de la saison, la première avec son jour prévu. */
	private function createTasks(): \Collection {

		$season = $this->getSeason();

		$eTaskFirst = $this->createTask(week: $season.'-W10', date: date('Y-m-d', strtotime($season.'-W10-3')));
		$eTaskSecond = $this->createTask(week: $season.'-W11');

		return new \Collection([$eTaskFirst['id'] => $eTaskFirst, $eTaskSecond['id'] => $eTaskSecond]);

	}

	/** @return Task[] */
	private function split(\Collection $cTask): array {

		$tasks = [];

		foreach($cTask as $eTask) {
			$tasks[] = $eTask;
		}

		return $tasks;

	}

	private function reload(Task $eTask): Task {

		return Task::model()
			->select('id', 'plannedWeek', 'plannedDate', 'plannedUsers', 'status')
			->whereId($eTask)
			->get();

	}

	/**
	 * Une présence ouverte depuis le début de la saison : une personne ne s'affecte qu'aux semaines où elle est dans
	 * l'équipe (\planning\TaskBatchLib::getUser()).
	 */
	private function addPresence(\user\User $eUser): void {

		// Sans `build()` : la personne vient du décor, déjà rattachée à la structure, seul contrôle de l'étape `member`
		if(\hr\TeammateLib::isTeammate($this->eStructure, $eUser) === FALSE) {
			\hr\TeammateLib::create(new \hr\Teammate([
				'structure' => $this->eStructure,
				'user' => $eUser
			]));
		}

		// Sans `build()`, qui vérifierait les dates d'un formulaire : le décor veut une présence ouverte depuis le début de
		// la saison, quelle que soit la semaine où le test se place
		\hr\PresenceLib::create(new \hr\Presence([
			'structure' => $this->eStructure,
			'user' => $eUser,
			'from' => $this->getSeason().'-01-01',
			'to' => NULL,
		]));

	}

	private function getCodes(array $response): array {

		return array_column($response['body'] ?? [], 'code');

	}

	public function testIncrement(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$cTask = $this->createTasks();
		[$eTaskFirst, $eTaskSecond] = $this->split($cTask);

		$response = $this->callApi('POST', 'task/plannedIncrement', ['tasks' => [$eTaskSecond['id'], $eTaskFirst['id'], $eTaskFirst['id']], 'increment' => 1]);

		if($this->assertEquals(200, $response['status'], json_encode($response['body'])) === FALSE) {
			return;
		}

		$this->assertEquals([$eTaskFirst['id'], $eTaskSecond['id']], array_column($response['body']['list'], 'id'), 'le lot relu, par référence, sans doublon');
		$this->assertEquals([$eTaskFirst['id'], $eTaskSecond['id']], $response['body']['changed'], 'un décalage change tout le lot');

		$season = $this->getSeason();

		$this->assertEquals([$season.'-W11', date('Y-m-d', strtotime($season.'-W11-3'))], [$this->reload($eTaskFirst)['plannedWeek'], $this->reload($eTaskFirst)['plannedDate']], 'la semaine et le jour se décalent ensemble');
		$this->assertEquals([$season.'-W12', NULL], [$this->reload($eTaskSecond)['plannedWeek'], $this->reload($eTaskSecond)['plannedDate']], 'un jour nul reste nul');
		$this->assertEquals($season.'-W11', $response['body']['list'][0]['plannedWeek'], 'la réponse porte la semaine écrite');

		$response = $this->callApi('POST', 'task/plannedIncrement', ['tasks' => $cTask->getIds(), 'increment' => -1]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals([$season.'-W10', $season.'-W11'], [$this->reload($eTaskFirst)['plannedWeek'], $this->reload($eTaskSecond)['plannedWeek']], 'l\'opposé sur les mêmes interventions défait le décalage');

	}

	/**
	 * Un corps qui ne se lit pas, une borne dépassée, un lot qui ne se décale pas en entier : refusés, et rien n'est écrit.
	 */
	public function testIncrementRefused(): void {

		if($this->requireDecor() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		$cTask = $this->createTasks();
		$ids = $cTask->getIds();

		$eTaskDone = $this->createTask(status: Task::DONE, week: $this->getSeason().'-W09');
		$eTaskForeign = $this->createTaskForeign();

		$cases = [
			'liste absente' => [['increment' => 1], 'Task::tasks.check'],
			'liste vide' => [['tasks' => [], 'increment' => 1], 'Task::tasks.check'],
			'objet au lieu d\'une liste' => [['tasks' => ['a' => $ids[0]], 'increment' => 1], 'Task::tasks.check'],
			'référence en chaîne' => [['tasks' => [(string)$ids[0]], 'increment' => 1], 'Task::tasks.check'],
			'référence nulle' => [['tasks' => [0], 'increment' => 1], 'Task::tasks.check'],
			'une de plus que la borne' => [['tasks' => range(1, SeriesSetting::TASK_BATCH_LIMIT + 1), 'increment' => 1], 'Task::tasks.tooMany'],
			'mille' => [['tasks' => array_fill(0, 1000, $ids[0]), 'increment' => 1], 'Task::tasks.tooMany'],
			'décalage absent' => [['tasks' => $ids], 'Task::planned.increment'],
			'décalage décimal' => [['tasks' => $ids, 'increment' => 1.5], 'Task::planned.increment'],
			'décalage en chaîne' => [['tasks' => $ids, 'increment' => '1'], 'Task::planned.increment'],
			'décalage nul' => [['tasks' => $ids, 'increment' => 0], 'Task::planned.increment'],
			'décalage hors borne' => [['tasks' => $ids, 'increment' => 27], 'Task::planned.season'],
			'référence inconnue' => [['tasks' => [...$ids, max($ids) + 1000000], 'increment' => 1], 'Task::tasks.unknown'],
			'intervention d\'une autre structure' => [['tasks' => [...$ids, $eTaskForeign['id']], 'increment' => 1], 'Task::tasks.unknown'],
			'intervention faite dans le lot' => [['tasks' => [...$ids, $eTaskDone['id']], 'increment' => 1], 'Task::tasks.postpone'],
		];

		foreach($cases as $case => [$body, $code]) {

			$response = $this->callApi('POST', 'task/plannedIncrement', $body);

			$this->assertEquals([400, [$code]], [$response['status'], $this->getCodes($response)], $case.' : '.json_encode($response['body']));

		}

		foreach($cTask as $eTask) {
			$this->assertEquals($eTask['plannedWeek'], $this->reload($eTask)['plannedWeek'], 'rien n\'est décalé');
		}

		$this->assertEquals(\Clock::week(), Task::model()->select('plannedWeek')->whereId($eTaskForeign)->get()['plannedWeek'], 'l\'intervention de l\'autre structure n\'est pas décalée');

	}

	/** Une série clôturée ne se décale pas, comme à l'écran (Task::acceptPostpone()). */
	public function testIncrementRefusedOnClosedSeries(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$cTask = $this->createTasks();

		$this->closeSeries($this->getCultivation()['series']);

		$response = $this->callApi('POST', 'task/plannedIncrement', ['tasks' => $cTask->getIds(), 'increment' => 1]);

		$this->assertEquals([400, ['Task::tasks.postpone']], [$response['status'], $this->getCodes($response)], json_encode($response['body']));

	}

	public function testUsers(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->getMember();
		$this->addPresence($eUser);

		$cTask = $this->createTasks();
		[$eTaskFirst, $eTaskSecond] = $this->split($cTask);

		TaskLib::updateUser(new \Collection([$eTaskFirst]), $eUser, 'add');

		$response = $this->callApi('POST', 'task/plannedUsers', ['tasks' => $cTask->getIds(), 'user' => $eUser['id'], 'action' => 'add']);

		if($this->assertEquals(200, $response['status'], json_encode($response['body'])) === FALSE) {
			return;
		}

		$this->assertEquals([$eTaskSecond['id']], $response['body']['changed'], 'seule l\'intervention qui ne portait pas la personne a changé');

		foreach([$eTaskFirst, $eTaskSecond] as $eTask) {
			$this->assertEquals([$eUser['id']], $this->reload($eTask)['plannedUsers'], 'la personne est affectée');
		}

		$this->assertEquals([[$eUser['id']], [$eUser['id']]], array_column($response['body']['list'], 'plannedUsers'), 'la réponse porte l\'affectation');

		// Le geste inverse sur `changed` défait ce geste seul
		$response = $this->callApi('POST', 'task/plannedUsers', ['tasks' => $response['body']['changed'], 'user' => $eUser['id'], 'action' => 'delete']);

		$this->assertEquals([200, [$eTaskSecond['id']]], [$response['status'], $response['body']['changed'] ?? NULL], json_encode($response['body']));
		$this->assertEquals([$eUser['id']], $this->reload($eTaskFirst)['plannedUsers'], 'l\'affectation d\'avant reste');
		$this->assertEquals([], $this->reload($eTaskSecond)['plannedUsers'], 'l\'affectation du geste est défaite');

		// Retirer la première de deux personnes laisse une liste, que l'API rend en liste JSON et non en objet
		$userOther = 2000000000;
		TaskLib::updateUser(new \Collection([$this->reload($eTaskSecond)]), $eUser, 'add');
		TaskLib::updateUser(new \Collection([$this->reload($eTaskSecond)]), new \user\User(['id' => $userOther]), 'add');

		$response = $this->callApi('POST', 'task/plannedUsers', ['tasks' => [$eTaskSecond['id']], 'user' => $eUser['id'], 'action' => 'delete']);

		$this->assertEquals([200, [$eTaskSecond['id']]], [$response['status'], $response['body']['changed'] ?? NULL], json_encode($response['body']));
		$this->assertEquals('{"plannedUsers":['.$userOther.']}', json_encode(['plannedUsers' => $response['body']['list'][0]['plannedUsers']]), 'une liste, pas un objet');
		$this->assertEquals([$userOther], $this->reload($eTaskSecond)['plannedUsers'], 'la liste écrite est renumérotée');

	}

	public function testUsersRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eUser = $this->getMember();
		$this->addPresence($eUser);

		$cTask = $this->createTasks();
		$ids = $cTask->getIds();

		$eTaskDone = $this->createTask(status: Task::DONE, week: $this->getSeason().'-W09');

		$eUserForeign = \user\User::model()
			->select('id')
			->whereId('NOT IN', new \structure\MemberModel()->whereStructure($this->eStructure)->getColumn('user')->getIds())
			->sort(['id' => SORT_ASC])
			->get();

		if($this->assertDecorPresent($eUserForeign->notEmpty(), 'la base porte un compte hors de l\'équipe') === FALSE) {
			return;
		}

		$cases = [
			'action inconnue' => [['tasks' => $ids, 'user' => $eUser['id'], 'action' => 'set'], 'Task::plannedUsers.action'],
			'action absente' => [['tasks' => $ids, 'user' => $eUser['id']], 'Task::plannedUsers.action'],
			'compte inexistant' => [['tasks' => $ids, 'user' => 2000000000, 'action' => 'add'], 'Task::plannedUsers.member'],
			'compte hors de l\'équipe' => [['tasks' => $ids, 'user' => $eUserForeign['id'], 'action' => 'add'], 'Task::plannedUsers.member'],
			'personne en chaîne' => [['tasks' => $ids, 'user' => (string)$eUser['id'], 'action' => 'add'], 'Task::plannedUsers.member'],
			'une de plus que la borne' => [['tasks' => range(1, SeriesSetting::TASK_BATCH_LIMIT + 1), 'user' => $eUser['id'], 'action' => 'add'], 'Task::tasks.tooMany'],
			'intervention faite dans le lot' => [['tasks' => [...$ids, $eTaskDone['id']], 'user' => $eUser['id'], 'action' => 'add'], 'Task::tasks.todo'],
		];

		foreach($cases as $case => [$body, $code]) {

			$response = $this->callApi('POST', 'task/plannedUsers', $body);

			$this->assertEquals([400, [$code]], [$response['status'], $this->getCodes($response)], $case.' : '.json_encode($response['body']));

		}

		// Absente de l'équipe la semaine prévue : deux saisons avant, la présence n'est pas ouverte
		$eTaskBefore = $this->createTask(week: ($this->getSeason() - 2).'-W20');

		$response = $this->callApi('POST', 'task/plannedUsers', ['tasks' => [$eTaskBefore['id']], 'user' => $eUser['id'], 'action' => 'add']);

		$this->assertEquals([400, ['Task::plannedUsers.absent']], [$response['status'], $this->getCodes($response)], json_encode($response['body']));

		foreach([...$this->split($cTask), $eTaskBefore] as $eTask) {
			$this->assertEquals([], $this->reload($eTask)['plannedUsers'], 'rien n\'est affecté');
		}

	}

	/** Le droit et le scope de la route sont ceux des écritures des interventions. */
	public function testScope(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$cTask = $this->createTasks();

		\api\ApiSetting::$devScopes = ['production.tasks:read'];

		try {

			foreach([
				'task/plannedIncrement' => ['tasks' => $cTask->getIds(), 'increment' => 1],
				'task/plannedUsers' => ['tasks' => $cTask->getIds(), 'user' => $this->getMember()['id'], 'action' => 'add'],
			] as $route => $body) {

				$response = $this->callApi('POST', $route, $body);

				$this->assertEquals([403, ['scope_not_allowed']], [$response['status'], $this->getCodes($response)], $route.' : '.json_encode($response['body']));

			}

		} finally {
			\api\ApiSetting::$devScopes = NULL;
		}

		foreach($cTask as $eTask) {
			$this->assertEquals($eTask['plannedWeek'], $this->reload($eTask)['plannedWeek'], 'rien n\'est décalé');
		}

	}

}
?>
