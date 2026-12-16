<?php
namespace series;

/**
 * Ce qu'une intervention faite émet vers les abonnements aux webhooks (`TaskLib::emitDone()`,
 * `TaskLib::emitDoneCollection()`) : un événement `series.task.done` par intervention, sous la structure de
 * l'intervention, quand elle est cochée (`TaskLib::updateDoneCollection()`, une émission pour tout le geste, la
 * saisie de temps d'un lot comprise) et quand elle nait faite (`TaskLib::create()`, `TaskLib::createFromRepeat()`),
 * écrit dans la transaction du geste.
 * Une intervention remise à faire n'émet rien, et refaite avant l'envoi de son annonce, elle part dans celle-ci.
 *
 * Décor : les couches de `SeriesFixtureTest`, et un abonnement actif au type pour la structure du décor, porté
 * par une clé personnelle. Sans abonné, `emit()` n'écrit rien. Les envois ne partent pas : la file ne tourne
 * pas dans un test.
 *
 * Lancement : dev/test package=series file=TaskWebhook
 */
class TaskWebhookTest extends SeriesFixtureTest {

	const URL = 'https://93.184.215.14/hook';

	/** Le dernier événement d'avant le cas : la dev en porte d'autres sous la même structure */
	private int $eventLast = 0;

	private \api\Webhook $eWebhook;
	private \api\AccessToken $eAccessToken;

	/** Ce dont `tearDown()` relit, la transaction du cas annulée, qu'il ne reste rien : l'intervention, ses envois */
	private Task $eTaskRolledBack;
	private array $deliveriesRolledBack = [];

	public function setUp(): void {

		parent::setUp();

		$this->eTaskRolledBack = new Task();

	}

	public function tearDown(): void {

		parent::tearDown();

		if($this->eTaskRolledBack->notEmpty()) {

			$eTask = $this->eTaskRolledBack;
			$this->eTaskRolledBack = new Task();

			$this->assertEquals(
				[0, 0, 0, 0],
				[
					Task::model()->whereId($eTask['id'])->count(),
					\api\WebhookEvent::model()->whereResource('task')->whereElement($eTask['id'])->count(),
					\api\WebhookDelivery::model()->whereId('IN', $this->deliveriesRolledBack)->count(),
					\queue\Task::model()->whereAction(\api\WebhookDeliveryLib::ACTION)->whereElement('IN', $this->deliveriesRolledBack)->count(),
				],
				'l\'annulation du geste emporte l\'intervention, son événement, ses envois et leurs tâches'
			);

		}

	}

	/**
	 * Plusieurs interventions cochées d'un geste : un événement chacune. Remises à faire, elles n'annoncent rien.
	 * Refaites avant l'envoi de leur annonce, elles partent dans cette annonce, relue au moment de l'envoi ; refaites
	 * après que le runner l'a prise, elles sont annoncées de nouveau.
	 */
	public function testDoneByCheck(): void {

		if($this->subscribe() === FALSE) {
			return;
		}

		$eTaskFirst = $this->createTask(week: \Clock::week());
		$eTaskSecond = $this->createTask(week: \Clock::week());

		$this->assertEquals([], $this->getEvents(), 'une intervention créée à faire n\'annonce rien');

		$expected = [
			[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTaskFirst['id']],
			[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTaskSecond['id']],
		];

		TaskLib::updateDoneCollection($this->getTasks([$eTaskFirst, $eTaskSecond]), \Clock::week());

		if($this->assertDecorPresent($this->getStatuses([$eTaskFirst, $eTaskSecond]) === [Task::DONE, Task::DONE], 'les deux interventions sont faites') === FALSE) {
			return;
		}

		$this->assertEquals($expected, $this->getEvents(), 'un événement par intervention faite, sous sa structure');

		TaskLib::updateTodoCollection($this->getTasks([$eTaskFirst, $eTaskSecond]));

		$this->assertEquals([Task::TODO, Task::TODO], $this->getStatuses([$eTaskFirst, $eTaskSecond]), 'témoin : les deux interventions sont remises à faire');
		$this->assertEquals($expected, $this->getEvents(), 'une intervention remise à faire n\'annonce rien');

		TaskLib::updateDoneCollection($this->getTasks([$eTaskFirst]), \Clock::week());

		$this->assertEquals($expected, $this->getEvents(), 'refaite avant l\'envoi de son annonce, elle part dans celle-ci');

		$this->reserveDeliveries($eTaskFirst);

		TaskLib::updateTodoCollection($this->getTasks([$eTaskFirst]));
		TaskLib::updateDoneCollection($this->getTasks([$eTaskFirst]), \Clock::week());

		$this->assertEquals([...$expected, $expected[0]], $this->getEvents(), 'refaite après que le runner a pris son annonce, elle est annoncée de nouveau');

	}

	/**
	 * Deux coches de la même intervention, chacune lue à faire avant sa transaction comme le font les pages : la
	 * seconde ne réécrit pas l'annonce de la première, qui attend son envoi.
	 */
	public function testDoneTwiceBeforeSending(): void {

		if($this->subscribe() === FALSE) {
			return;
		}

		$eTask = $this->createTask(week: \Clock::week());

		$cTaskFirst = $this->getTasks([$eTask]);
		$cTaskSecond = $this->getTasks([$eTask]);

		TaskLib::updateDoneCollection($cTaskFirst, \Clock::week());
		TaskLib::updateDoneCollection($cTaskSecond, \Clock::week());

		$this->assertEquals(
			[[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTask['id']]],
			$this->getEvents(),
			'deux coches avant l\'envoi écrivent une annonce'
		);

	}

	/**
	 * Un geste de 65 interventions face au plafond de 20 abonnements : la coche lit les abonnements et les envois en
	 * attente une fois, écrit un événement par intervention, les 1 300 envois en une instruction et leurs tâches en
	 * deux ; recochées avant leur envoi, les 65 n'écrivent rien. Le cout de l'annonce se lit par différence avec le
	 * même geste sans abonnement, dont l'annonce coute la seule lecture des abonnements.
	 */
	public function testDoneCollectionCost(): void {

		if($this->subscribe() === FALSE) {
			return;
		}

		// Les abonnements que la dev porte sous la structure du décor, coupés dans la transaction du cas
		\api\Webhook::model()
			->whereReference($this->eStructure['id'])
			->update(['status' => \api\Webhook::DISABLED]);

		$tasksSilent = [];
		$tasks = [];

		for($i = 0; $i < 65; $i++) {
			$tasksSilent[] = $this->createTask(week: \Clock::week());
			$tasks[] = $this->createTask(week: \Clock::week());
		}

		$queriesSilent = $this->countQueries(fn() => TaskLib::updateDoneCollection($this->getTasks($tasksSilent), \Clock::week()));

		for($i = 0; $i < \api\ApiSetting::WEBHOOK_LIMIT; $i++) {
			$this->subscribe();
		}

		$this->eventLast = $this->getEventLast();

		$queriesFirst = $this->countQueries(fn() => TaskLib::updateDoneCollection($this->getTasks($tasks), \Clock::week()));

		if($this->assertDecorPresent(array_unique($this->getStatuses($tasks)) === [Task::DONE], 'les 65 interventions sont faites') === FALSE) {
			return;
		}

		$this->assertEquals([65, 1300], [count($this->getEvents()), $this->countDeliveriesSince()], 'un événement par intervention, un envoi par intervention et par abonnement');

		TaskLib::updateTodoCollection($this->getTasks($tasks));

		$queriesAgain = $this->countQueries(fn() => TaskLib::updateDoneCollection($this->getTasks($tasks), \Clock::week()));

		$this->assertEquals([65, 1300], [count($this->getEvents()), $this->countDeliveriesSince()], 'recochées avant leur envoi, les 65 n\'écrivent rien de plus');

		$this->assertEquals(
			[70, 4],
			[$queriesFirst - $queriesSilent, $queriesAgain - $queriesSilent],
			'l\'annonce coute 70 requêtes de plus que sans abonné au premier passage ('.$queriesFirst.' contre '.$queriesSilent.'), 4 à la recoche ('.$queriesAgain.')'
		);

	}

	/**
	 * Le temps saisi sur un lot (`\planning\TaskBatchLib::writeTimes()`) coche les interventions à faire qui en
	 * reçoivent en une seule coche, après avoir écrit tout le temps : une émission pour le geste, que le cout dit
	 * (comme `testDoneCollectionCost()`, cinq requêtes et une par intervention de plus que sans abonné, quand une
	 * coche par intervention en couterait six chacune). Chaque intervention garde ce que sa coche seule lui donnait :
	 * faite la semaine du lot au jour de son temps, ce qui ne se lit qu'une fois le temps écrit (`getDoneSql()`),
	 * son historique dans l'ordre temps puis fait, la récolte recalculée sur sa culture. Celle qui était déjà faite
	 * reçoit son temps sans être recochée, celle sans part reste à faire.
	 */
	public function testDoneByTime(): void {

		if($this->subscribe() === FALSE or $this->requireMember() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$week = toWeek(\Clock::shift('-7 days'));
		$date = week_date_day($week, 2);

		// Les abonnements que la dev porte sous la structure du décor, coupés dans la transaction du cas
		\api\Webhook::model()
			->whereReference($this->eStructure['id'])
			->update(['status' => \api\Webhook::DISABLED]);

		$tasksSilent = [];
		$tasksCost = [];

		for($i = 0; $i < 4; $i++) {
			$tasksSilent[] = $this->createTask(week: $week);
			$tasksCost[] = $this->createTask(week: $week);
		}

		$queriesSilent = $this->countQueries(fn() => \planning\TaskBatchLib::writeTimes($this->eStructure, $this->getTasksTimed($tasksSilent, $date), $week));

		$this->subscribe();

		$queries = $this->countQueries(fn() => \planning\TaskBatchLib::writeTimes($this->eStructure, $this->getTasksTimed($tasksCost, $date), $week));

		$this->assertEquals(
			[4, 9],
			[count($this->getEvents()), $queries - $queriesSilent],
			'quatre interventions cochées par leur temps s\'annoncent en une émission, qui coute 9 requêtes de plus que sans abonné ('.$queries.' contre '.$queriesSilent.')'
		);

		$eCultivation = $this->getCultivation();

		$eTaskFirst = $this->createTask($eCultivation, week: $week);
		$eTaskSecond = $this->createTask($eCultivation, week: $week);
		$eTaskHarvest = $this->createTask($eCultivation, ACTION_RECOLTE, week: $week);
		$eTaskDone = $this->createTask($eCultivation, status: Task::DONE, week: $week);
		$eTaskIdle = $this->createTask($eCultivation, week: $week);

		$tasks = [$eTaskFirst, $eTaskSecond, $eTaskHarvest, $eTaskDone, $eTaskIdle];

		if($this->assertDecorPresent(Cultivation::model()->select('harvestWeeks')->whereId($eCultivation['id'])->getValue('harvestWeeks') === NULL, 'la culture du décor n\'a encore aucune récolte faite') === FALSE) {
			return;
		}

		$this->eventLast = $this->getEventLast();
		$historyLast = History::model()->select('id')->sort(['id' => SORT_DESC])->get()['id'] ?? 0;

		\planning\TaskBatchLib::writeTimes($this->eStructure, $this->getTasksTimed($tasks, $date, [$eTaskIdle]), $week);

		$this->assertEquals(
			[
				[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTaskFirst['id']],
				[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTaskSecond['id']],
				[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTaskHarvest['id']],
			],
			$this->getEvents(),
			'les interventions à faire qui reçoivent du temps sont annoncées, dans l\'ordre du lot, et elles seules'
		);

		$cTask = Task::model()
			->select(['id', 'status', 'doneWeek', 'doneDate'])
			->whereId('IN', array_map(fn(Task $e) => $e['id'], $tasks))
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertEquals(
			[
				[Task::DONE, $week, $date],
				[Task::DONE, $week, $date],
				[Task::DONE, $week, $date],
				[Task::DONE, $week, NULL],
				[Task::TODO, NULL, NULL],
			],
			$cTask->makeArray(fn(Task $e) => [$e['status'], $e['doneWeek'], $e['doneDate']]),
			'chaque intervention à faire qui reçoit du temps est faite au jour de son temps, la faite et celle sans part sont inchangées'
		);

		$cHistory = History::model()
			->select(['task', 'event'])
			->whereId('>', $historyLast)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$events = array_fill_keys(array_map(fn(Task $e) => $e['id'], $tasks), []);

		foreach($cHistory as $eHistory) {
			$events[$eHistory['task']['id']][] = $eHistory['event'];
		}

		$this->assertEquals(
			[
				[History::TIME, History::DONE],
				[History::TIME, History::DONE],
				[History::TIME, History::DONE],
				[History::TIME],
				[],
			],
			array_values($events),
			'l\'historique de chaque intervention porte son temps puis sa coche'
		);

		$this->assertEquals(
			[$week],
			Cultivation::model()->select('harvestWeeks')->whereId($eCultivation['id'])->getValue('harvestWeeks'),
			'la récolte cochée par son temps est recalculée sur sa culture, à la semaine du lot'
		);

	}

	/**
	 * Le geste d'un membre connecté sous une autre structure que celle de l'intervention, comme la passe des
	 * répétitions qui n'en a aucune : l'événement part sous la structure de l'intervention.
	 */
	public function testEventIsUnderTheStructureOfTheTask(): void {

		if($this->subscribe() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		$eTask = $this->createTask(week: \Clock::week());
		$cTask = $this->getTasks([$eTask]);

		$eStructureConnected = \structure\Structure::getConnected();
		\structure\Structure::setConnected($this->getStructureForeign());

		try {
			TaskLib::updateDoneCollection($cTask, \Clock::week());
		} finally {
			\structure\Structure::setConnected($eStructureConnected);
		}

		$this->assertEquals(
			[[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTask['id']]],
			$this->getEvents(),
			'l\'événement part sous la structure de l\'intervention, pas sous la structure connectée'
		);

	}

	/** Une intervention créée déjà faite, une récolte comprise, est annoncée à sa création. */
	public function testBornDone(): void {

		if($this->subscribe() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$eTask = $this->createTask(status: Task::DONE);
		$eTaskHarvest = $this->createTaskHarvest();

		$this->assertEquals([
			[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTask['id']],
			[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTaskHarvest['id']],
		], $this->getEvents(), 'une intervention née faite est annoncée une fois');

	}

	/**
	 * Une répétition d'interventions faites : chaque intervention que la passe en tire nait faite et est
	 * annoncée, sans structure connectée.
	 */
	public function testBornDoneFromRepeat(): void {

		if($this->subscribe() === FALSE) {
			return;
		}

		$week = \Clock::week();
		$weekNext = toWeek(\Clock::shift('+7 days'));

		$eTask = new Task([
			'structure' => $this->eStructure,
			'series' => new Series(),
			'cultivation' => new Cultivation(),
			'plant' => $this->getPlant(),
			'action' => $this->getAction(ACTION_PLANTATION),
			'methods' => [],
			'category' => $this->getCategoryCulture(),
			'status' => Task::DONE,
			'doneWeek' => $week,
			'doneDate' => NULL,
			'repeatMaster' => new Repeat([
				'frequency' => Repeat::W1,
				'stop' => toWeek(\Clock::shift('+28 days'))
			]),
		]);

		TaskLib::create($eTask);

		$eRepeat = Repeat::model()
			->select(Repeat::getSelection() + ['action' => ['fqn']])
			->whereId($eTask['repeat'])
			->get();

		if($this->assertDecorPresent($eRepeat->notEmpty() and $eRepeat['status'] === Task::DONE, 'la répétition du décor porte des interventions faites') === FALSE) {
			return;
		}

		$this->eventLast = $this->getEventLast();

		$eStructureConnected = \structure\Structure::getConnected();
		\structure\Structure::setConnected($this->getStructureForeign());

		try {
			TaskLib::createFromRepeat($eRepeat, $weekNext);
		} finally {
			\structure\Structure::setConnected($eStructureConnected);
		}

		$eTaskRepeated = Task::model()
			->select(['id', 'status'])
			->whereRepeat($eRepeat)
			->whereDoneWeek($weekNext)
			->get();

		if($this->assertDecorPresent($eTaskRepeated->notEmpty() and $eTaskRepeated['status'] === Task::DONE, 'la répétition pose une intervention faite la semaine suivante') === FALSE) {
			return;
		}

		$this->assertEquals(
			[[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTaskRepeated['id']]],
			$this->getEvents(),
			'l\'intervention née d\'une répétition est annoncée sous sa structure'
		);

	}

	/**
	 * Un traitement qui porte un produit et que la coche laisserait sans jour n'est pas fait
	 * (`TaskLib::updateDoneCollection()`) : il n'annonce rien, et l'intervention cochée du même geste, si.
	 */
	public function testTreatmentLeftWithoutDayStaysSilent(): void {

		if($this->subscribe() === FALSE or $this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		$weekPast = toWeek(\Clock::shift('-14 days'));

		$eTask = $this->createTask(week: $weekPast);
		$eTaskTreatment = $this->createTask(actionFqn: ACTION_TRAITEMENT, week: $weekPast);

		$eTool = \work\ToolLib::getNewTool($this->eStructure, 'phyto');
		$eTool->merge([
			'name' => 'Produit '.uniqid(),
			'routineValue' => ['amm' => NULL, 'dose' => 1.0, 'unit' => 'kg/ha', 'water' => NULL, 'functions' => NULL, 'formulation' => NULL, 'organic' => FALSE, 'readyToUse' => FALSE]
		]);

		\work\ToolLib::create($eTool);

		// Décor : le produit posé tel quel sur l'intervention, que `build()` construirait par le formulaire du
		// traitement ; c'est la coche qui est éprouvée ici, pas la saisie
		Task::model()->update($eTaskTreatment, ['products' => [$eTool['id']]]);

		TaskLib::updateDoneCollection($this->getTasks([$eTask, $eTaskTreatment]), $weekPast);

		if($this->assertDecorPresent($this->getStatuses([$eTask, $eTaskTreatment]) === [Task::DONE, Task::TODO], 'la coche fait l\'intervention et écarte le traitement sans jour') === FALSE) {
			return;
		}

		$this->assertEquals(
			[[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTask['id']]],
			$this->getEvents(),
			'le traitement écarté n\'annonce rien'
		);

	}

	/**
	 * Une récolte saisie sur une intervention à faire la termine (`TaskLib::writeHarvestForWeek()`), par la même coche :
	 * elle est annoncée une fois.
	 */
	public function testDoneByHarvest(): void {

		if($this->subscribe() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$eTask = $this->createTask(actionFqn: ACTION_RECOLTE, week: \Clock::week());

		$eTaskHarvested = $this->getTasks([$eTask])->first();
		$eTaskHarvested['harvestMore'] = 3.0;

		TaskLib::writeHarvestForWeek($eTaskHarvested, new \Collection(), \Clock::date(), 'add');

		if($this->assertDecorPresent($this->getStatuses([$eTask]) === [Task::DONE], 'la récolte termine l\'intervention') === FALSE) {
			return;
		}

		$this->assertEquals(
			[[$this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $eTask['id']]],
			$this->getEvents(),
			'l\'intervention que sa récolte termine est annoncée une fois'
		);

	}

	/**
	 * Sans abonnement, un geste de dix interventions n'écrit ni événement ni envoi, et chaque annonce n'y ajoute
	 * qu'une requête.
	 */
	public function testNoSubscriberWritesNothing(): void {

		$this->eventLast = $this->getEventLast();
		$deliveryLast = \api\WebhookDelivery::model()->select('id')->sort(['id' => SORT_DESC])->get()['id'] ?? 0;

		// Les abonnements que la dev porte sous la structure du décor, coupés dans la transaction du cas
		\api\Webhook::model()
			->whereReference($this->eStructure['id'])
			->update(['status' => \api\Webhook::DISABLED]);

		$tasks = [];

		for($i = 0; $i < 10; $i++) {
			$tasks[] = $this->createTask(week: \Clock::week());
		}

		TaskLib::updateDoneCollection($this->getTasks($tasks), \Clock::week());

		if($this->assertDecorPresent(array_unique($this->getStatuses($tasks)) === [Task::DONE], 'les dix interventions sont faites') === FALSE) {
			return;
		}

		$this->assertEquals(
			1,
			$this->countQueries(fn() => \api\WebhookEventLib::emit($this->eStructure['id'], ApiObserverLib::WEBHOOK_TASK_DONE, 'task', $tasks[0]['id'])),
			'sans abonné, l\'annonce d\'une intervention coute la seule lecture des abonnements de sa structure'
		);

		$this->assertEquals(
			[[], 0],
			[$this->getEvents(), \api\WebhookDelivery::model()->whereId('>', $deliveryLast)->count()],
			'sans abonné, rien n\'est écrit'
		);

	}

	/**
	 * Le type se souscrit sous une clé qui relit une intervention, et sous elle seulement. La clé qui perd ce
	 * droit après la souscription voit son envoi clos sans partir.
	 */
	public function testScope(): void {

		if($this->subscribe() === FALSE) {
			return;
		}

		$this->assertEquals(
			'production.tasks:read',
			\api\WebhookLib::getTypeScopes(\api\ApiSetting::getVersionLatest())[ApiObserverLib::WEBHOOK_TASK_DONE] ?? NULL,
			'le type demande le scope de la lecture d\'une intervention'
		);

		foreach([
			'commercialisation:read' => TRUE,
			'production:read' => FALSE,
			'production.tasks:read' => FALSE,
		] as $scope => $refused) {

			$eAccessToken = $this->createKey([$scope]);

			$fw = new \FailWatch();

			new \api\Webhook(['reference' => $this->eStructure['id']])->build(\api\WebhookLib::getPropertiesCreate(), [
				'url' => self::URL,
				'types' => [ApiObserverLib::WEBHOOK_TASK_DONE],
				'token' => $eAccessToken['id']
			]);

			$this->assertEquals($refused, $fw->has('Webhook::token.scope'), 'une clé qui ne porte que '.$scope.' : '.$fw);

		}

		$eTask = $this->createTask(status: Task::DONE);

		$eWebhookDelivery = \api\WebhookDelivery::model()
			->select(\api\WebhookDelivery::getSelection())
			->whereWebhook($this->eWebhook)
			->whereKind(\api\WebhookDelivery::EVENT)
			->get();

		if($this->assertDecorPresent($eWebhookDelivery->notEmpty(), 'l\'intervention née faite a son envoi') === FALSE) {
			return;
		}

		$this->assertEquals(
			$eTask['id'],
			\ApiRoute::read(\api\ApiSetting::getVersionLatest(), 'task', $eTask['id'], $this->eAccessToken, $this->eStructure['id'])['id'] ?? NULL,
			'témoin : la clé de l\'abonnement relit l\'intervention de l\'événement'
		);

		// Écriture directe : la clé change après la création de l'abonnement, que build() jugerait sous elle
		\api\AccessToken::model()->whereId($this->eAccessToken['id'])->update(['scopes' => ['commercialisation:read']]);

		$sent = 0;
		$transport = \api\WebhookDeliveryLib::setTransport(function() use (&$sent): array {
			$sent++;
			return ['error' => NULL, 'code' => 200, 'body' => ''];
		});

		try {
			\api\WebhookDeliveryLib::sendByTask(new \queue\Task(['reference' => $eWebhookDelivery['reference'], 'element' => $eWebhookDelivery['id']]));
		} finally {
			\api\WebhookDeliveryLib::setTransport($transport);
		}

		$eWebhookDelivery = \api\WebhookDelivery::model()
			->select(['status', 'error', 'tries'])
			->whereId($eWebhookDelivery['id'])
			->get();

		$this->assertEquals(
			[\api\WebhookDelivery::SKIPPED, \api\WebhookDelivery::ACCESS, 0, 0],
			[$eWebhookDelivery['status'], $eWebhookDelivery['error'], $eWebhookDelivery['tries'], $sent],
			'la clé qui a perdu le droit de relire une intervention ne reçoit rien'
		);

	}

	/**
	 * L'événement est écrit dans la transaction du geste : annulée, il n'en reste ni événement, ni envoi, ni tâche
	 * de la file (`tearDown()`).
	 */
	public function testRolledBackCheckLeavesNoEvent(): void {

		if($this->subscribe() === FALSE) {
			return;
		}

		$eTask = $this->createTask(week: \Clock::week());

		$states = \ModuleModel::getTransactionStates();

		TaskLib::updateDoneCollection($this->getTasks([$eTask]), \Clock::week());

		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'la coche ne valide rien de la transaction qui la porte');

		$this->deliveriesRolledBack = \api\WebhookDelivery::model()
			->select('id')
			->whereWebhook($this->eWebhook)
			->getCollection()
			->getIds();

		$this->assertEquals(
			[1, 1, 1],
			[
				count($this->getEvents()),
				count($this->deliveriesRolledBack),
				\queue\Task::model()->whereAction(\api\WebhookDeliveryLib::ACTION)->whereElement('IN', $this->deliveriesRolledBack)->count(),
			],
			'témoin : la coche écrit son événement, son envoi et sa tâche'
		);

		$this->eTaskRolledBack = $eTask;

	}

	// ---- Décor

	/**
	 * Une clé personnelle de la structure, portée par un de ses administrateurs. Insertion directe : l'émission
	 * signe un JWT avec une paire RSA qui n'est pas versionnée, et rien de ce que le cas mesure n'en dépend.
	 */
	private function createKey(array $scopes): \api\AccessToken {

		$eAccessToken = new \api\AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'name' => 'zzTest clé',
			'client' => \api\ClientLib::getPersonalClient(),
			'user' => $this->getAdmin(),
			'reference' => $this->eStructure['id'],
			'scopes' => $scopes,
			'expiryDateTime' => '2036-01-01 00:00:00',
			'revoked' => FALSE,
		]);

		\api\AccessToken::model()->insert($eAccessToken);

		return $eAccessToken;

	}

	/**
	 * Un abonnement actif au type pour la structure du décor. Insertion directe : `WebhookLib::issue()` ferait
	 * partir un défi, et rien de ce que le cas mesure n'en dépend.
	 */
	private function subscribe(): bool {

		if($this->assertDecorPresent(\api\ClientLib::getPersonalClient()->notEmpty(), 'le client des clés personnelles existe') === FALSE) {
			return FALSE;
		}

		$this->eAccessToken = $this->createKey(\api\ApiSetting::PERSONAL_SCOPE_NAMES);

		$this->eWebhook = new \api\Webhook([
			'reference' => $this->eStructure['id'],
			'token' => $this->eAccessToken,
			'url' => self::URL,
			'version' => \api\ApiSetting::getVersionLatest(),
			'types' => array_keys(ApiObserverLib::getWebhookTypes()),
			'secret' => 'chiffre-de-test',
			'status' => \api\Webhook::ACTIVE,
			'statusAt' => \Clock::datetime(),
			'createdBy' => $this->getAdmin(),
		]);

		\api\Webhook::model()->insert($this->eWebhook);

		$this->eventLast = $this->getEventLast();

		return TRUE;

	}

	/**
	 * Le runner prend les annonces d'une intervention : il réserve la tâche de chaque envoi en attente de son
	 * dernier événement, comme le fait `\queue\QueueLib::run()` avant d'envoyer.
	 */
	private function reserveDeliveries(Task $eTask): void {

		$deliveries = \api\WebhookDelivery::model()
			->select('id')
			->join(new \api\WebhookEventModel(), 'm1.event = m2.id')
			->where('m1.status', \api\WebhookDelivery::PENDING)
			->where('m2.reference', $this->eStructure['id'])
			->where('m2.resource', 'task')
			->where('m2.element', $eTask['id'])
			->getColumn('id');

		foreach(\queue\TaskLib::getByElements($this->eStructure['id'], \api\WebhookDeliveryLib::ACTION, $deliveries) as $eTaskQueue) {
			$this->assertTrue(\queue\TaskLib::reserve($eTaskQueue)->notEmpty(), 'témoin : le runner prend la tâche de l\'envoi '.$eTaskQueue['element']);
		}

	}

	private function countDeliveriesSince(): int {

		return \api\WebhookDelivery::model()
			->join(new \api\WebhookEventModel(), 'm1.event = m2.id')
			->where('m2.id', '>', $this->eventLast)
			->count();

	}

	private function getEventLast(): int {

		return \api\WebhookEvent::model()
			->select('id')
			->sort(['id' => SORT_DESC])
			->get()['id'] ?? 0;

	}

	/** Les événements du cas, toutes structures confondues, dans l'ordre d'émission. */
	private function getEvents(): array {

		return \api\WebhookEvent::model()
			->select(['id', 'reference', 'type', 'resource', 'element'])
			->whereId('>', $this->eventLast)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\api\WebhookEvent $eWebhookEvent) => [$eWebhookEvent['reference'], $eWebhookEvent['type'], $eWebhookEvent['resource'], $eWebhookEvent['element']]);

	}

	/**
	 * Les interventions telles que `\planning\TaskBatchLib::prepareTimes()` les rend à `writeTimes()` : une part
	 * d'une demi-heure du membre le jour `$date` sur chacune, sauf sur celles de `$tasksIdle`, cochées sans part.
	 */
	private function getTasksTimed(array $tasks, string $date, array $tasksIdle = []): \Collection {

		$idle = array_map(fn(Task $e) => $e['id'], $tasksIdle);

		$cTask = $this->getTasks($tasks);

		foreach($cTask as $eTask) {

			$eTask['cTimesheet'] = new \Collection();

			if(in_array($eTask['id'], $idle, TRUE) === FALSE) {
				$eTask['cTimesheet'][] = new Timesheet([
					'structure' => $this->eStructure,
					'user' => $this->getMember(),
					'date' => $date,
					'time' => 0.5,
				]);
			}

		}

		return $cTask;

	}

	/** Les interventions relues comme les pages les chargent avant de les cocher. */
	private function getTasks(array $tasks): \Collection {

		return Task::model()
			->select(Task::getSelection())
			->whereId('IN', array_map(fn(Task $e) => $e['id'], $tasks))
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	private function getStatuses(array $tasks): array {

		return Task::model()
			->select(['id', 'status'])
			->whereId('IN', array_map(fn(Task $e) => $e['id'], $tasks))
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getColumn('status');

	}

}
?>
