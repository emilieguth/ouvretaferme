<?php
namespace api;

/**
 * Un événement ne s'écrit que pour une structure qui a un abonné actif à son type, avec un envoi par
 * abonné et la tâche de chaque envoi, dans la transaction de l'appelant.
 *
 * Lancement : dev/test package=api file=WebhookEvent
 */
class WebhookEventTest extends WebhookFixtureTest {

	const TYPE = 'api.test.event.created';
	const TYPE_OTHER = 'api.test.event.updated';

	const TYPES = [self::TYPE, self::TYPE_OTHER];

	const RESOURCE = self::RESOURCE_READABLE;
	const ELEMENT = 4242;

	// Posé par le cas qui relit la base après l'annulation de sa transaction
	private bool $rolledBack = FALSE;

	private function getDeliveries(int $reference): \Collection {

		return WebhookDelivery::model()
			->select(WebhookDelivery::getSelection())
			->whereReference($reference)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function countTasks(): int {

		return \queue\Task::model()
			->whereReference(self::REFERENCE)
			->whereAction(WebhookDeliveryLib::ACTION)
			->count();

	}

	public function testEmitWithoutSubscriber(): void {

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$this->assertEquals(0, $this->countEvents(self::REFERENCE), 'sans abonnement, rien ne s\'écrit');

		$eAccessToken = $this->createKey(self::REFERENCE);

		$this->createWebhook(Webhook::PENDING, ['token' => $eAccessToken['id']]);
		$this->createWebhook(Webhook::PAUSED, ['token' => $eAccessToken['id']]);
		$this->createWebhook(Webhook::DISABLED, ['token' => $eAccessToken['id']]);
		$this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id'], 'types' => [self::TYPE_OTHER]]);
		$this->createWebhook(Webhook::ACTIVE, reference: self::REFERENCE_OTHER);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$this->assertEquals(0, $this->countEvents(self::REFERENCE), 'un abonnement en attente, suspendu, coupé, ou actif sur un autre type ne fait écrire aucun événement');
		$this->assertEquals(0, $this->countDeliveries(self::REFERENCE), 'ni aucun envoi');
		$this->assertEquals(0, $this->countEvents(self::REFERENCE_OTHER) + $this->countDeliveries(self::REFERENCE_OTHER), 'et l\'abonné actif d\'une autre structure ne reçoit rien');

	}

	public function testEmit(): void {

		$this->setClock('2026-12-01 10:00:00');

		$eAccessToken = $this->createKey(self::REFERENCE);

		$eWebhook = $this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]);
		$eWebhookBoth = $this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id'], 'types' => [self::TYPE_OTHER, self::TYPE]]);
		$this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id'], 'types' => [self::TYPE_OTHER]]);
		$this->createWebhook(Webhook::PAUSED, ['token' => $eAccessToken['id']]);
		$this->createWebhook(Webhook::ACTIVE, reference: self::REFERENCE_OTHER);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$cWebhookEvent = WebhookEvent::model()
			->select(WebhookEvent::getSelection())
			->whereReference(self::REFERENCE)
			->getCollection();

		$this->assertEquals(1, $cWebhookEvent->count(), 'un seul événement pour deux abonnés');

		$eWebhookEvent = $cWebhookEvent->first();

		$this->assertEquals([self::TYPE, self::RESOURCE, self::ELEMENT], [$eWebhookEvent['type'], $eWebhookEvent['resource'], $eWebhookEvent['element']], 'qui dit le type, la route de lecture et l\'id de la ressource');

		$cWebhookDelivery = $this->getDeliveries(self::REFERENCE);

		$this->assertEquals([$eWebhook['id'], $eWebhookBoth['id']], $cWebhookDelivery->getColumnCollection('webhook')->getIds(), 'un envoi par abonné actif qui a souscrit ce type, et pas un de plus');

		$messageIds = [];

		foreach($cWebhookDelivery as $eWebhookDelivery) {

			$this->assertEquals(
				[$eWebhookEvent['id'], self::REFERENCE, WebhookDelivery::EVENT, WebhookDelivery::PENDING, 0, NULL, NULL, '2026-12-01 10:00:00'],
				[$eWebhookDelivery['event']['id'], $eWebhookDelivery['reference'], $eWebhookDelivery['kind'], $eWebhookDelivery['status'], $eWebhookDelivery['tries'], $eWebhookDelivery['host'], $eWebhookDelivery['sentAt'], $eWebhookDelivery['nextTryAt']],
				'l\'envoi attend, dû tout de suite, rattaché à l\'événement et à sa structure'
			);
			$this->assertEquals(1, preg_match('/^[0-9a-f]{32}\z/', $eWebhookDelivery['messageId']), 'sous un identifiant de message de 32 caractères hexadécimaux');

			$messageIds[] = $eWebhookDelivery['messageId'];

		}

		$this->assertEquals(2, count(array_unique($messageIds)), 'propre à chaque envoi');

		$cTask = \queue\TaskLib::getByElements(self::REFERENCE, WebhookDeliveryLib::ACTION, $cWebhookDelivery->getIds());

		$this->assertEquals($cWebhookDelivery->getIds(), array_keys($cTask->getArrayCopy()), 'chaque envoi a sa tâche dans la file, sous la structure de l\'événement');
		$this->assertEquals(0, \queue\Task::model()->whereReference(self::REFERENCE_OTHER)->whereAction(WebhookDeliveryLib::ACTION)->count(), 'aucune tâche pour une autre structure');
		$this->assertEquals(0, $this->countEvents(self::REFERENCE_OTHER) + $this->countDeliveries(self::REFERENCE_OTHER), 'l\'abonné d\'une autre structure ne reçoit rien');

	}

	/**
	 * Le geste métier est joué ici par la transaction du test, que `tearDown()` annule : le cas y relit
	 * ensuite que rien n'est resté, ce qu'`emit()` aurait empêché en validant quoi que ce soit.
	 */
	public function testEmitFollowsTheCallerTransaction(): void {

		$this->createWebhook(Webhook::ACTIVE);

		$states = \ModuleModel::getTransactionStates();

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'emit() n\'ouvre ni ne ferme aucune transaction');
		$this->assertEquals([1, 1, 1], [$this->countEvents(self::REFERENCE), $this->countDeliveries(self::REFERENCE), $this->countTasks()], 'l\'événement, son envoi et sa tâche sont écrits dans celle de l\'appelant');

		$this->rolledBack = TRUE;

	}

	/** Un processus dont les demandes ne doivent pas être servies écrit l'événement et ses envois, sans tâche. */
	public function testEmitUnderADiscardingQueue(): void {

		$this->createWebhook(Webhook::ACTIVE);

		$messages = [];

		// emit() retient toute levée et la porte au journal : c'est là qu'elle se lirait
		set_error_handler(function(int $code, string $message) use (&$messages): bool {
			$messages[] = $message;
			return TRUE;
		});

		\queue\QueueLib::setDiscard(TRUE);

		try {
			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);
		} finally {
			\queue\QueueLib::setDiscard(FALSE);
			restore_error_handler();
		}

		$this->assertEquals([], $messages, 'une file qui ne garde rien ne fait rien lever dans emit()');
		$this->assertEquals([1, 1, 0], [$this->countEvents(self::REFERENCE), $this->countDeliveries(self::REFERENCE), $this->countTasks()], 'une file qui ne garde rien ne fait pas lever emit(), qui écrit l\'événement et son envoi');

	}

	public function tearDown(): void {

		parent::tearDown();

		if($this->rolledBack) {

			$this->rolledBack = FALSE;

			$this->assertEquals([0, 0, 0], [$this->countEvents(self::REFERENCE), $this->countDeliveries(self::REFERENCE), $this->countTasks()], 'l\'annulation du geste emporte l\'événement, son envoi et sa tâche');

		}

	}

	/**
	 * Le couple type et ressource est écrit en dur chez l'émetteur : un type que personne ne déclare, ou une
	 * ressource qui n'est pas celle du type, lève avant toute écriture, hors du filet qui retient les autres levées.
	 */
	public function testEmitRefusesWhatTheCatalogDoesNotDeclare(): void {

		$this->createWebhook(Webhook::ACTIVE, ['types' => [self::TYPE, self::TYPE_OTHER]]);

		try {
			WebhookEventLib::emit(self::REFERENCE, 'api.test.event.absent', self::RESOURCE, self::ELEMENT);
			$this->assertFail('un type hors catalogue est émis');
		} catch(\Exception $exception) {
			$this->assertEquals('Webhook type api.test.event.absent is not declared', $exception->getMessage());
		}

		try {
			WebhookEventLib::emit(self::REFERENCE, self::TYPE, 'zzAutre', self::ELEMENT);
			$this->assertFail('une ressource qui n\'est pas celle du type est émise');
		} catch(\Exception $exception) {
			$this->assertEquals('Webhook type '.self::TYPE.' sends resource '.self::RESOURCE.', not zzAutre', $exception->getMessage());
		}

		$this->assertEquals([0, 0, 0], [$this->countEvents(self::REFERENCE), $this->countDeliveries(self::REFERENCE), $this->countTasks()], 'sans rien écrire');

	}

	/**
	 * Un même geste émet pour deux structures : chacune ne reçoit que l'événement émis sous sa référence.
	 */
	public function testEmitUnderTwoReferences(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookOther = $this->createWebhook(Webhook::ACTIVE, [], self::REFERENCE_OTHER);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);
		WebhookEventLib::emit(self::REFERENCE_OTHER, self::TYPE, self::RESOURCE, self::ELEMENT + 1);

		$cWebhookDelivery = $this->getDeliveries(self::REFERENCE);
		$cWebhookDeliveryOther = $this->getDeliveries(self::REFERENCE_OTHER);

		$this->assertEquals([1, 1], [$cWebhookDelivery->count(), $cWebhookDeliveryOther->count()], 'un envoi par structure');
		$this->assertEquals([$eWebhook['id'], $eWebhookOther['id']], [$cWebhookDelivery->first()['webhook']['id'], $cWebhookDeliveryOther->first()['webhook']['id']], 'chacun vers l\'abonnement de sa structure');

		$elements = WebhookEvent::model()
			->select(['reference', 'element'])
			->whereReference('IN', [self::REFERENCE, self::REFERENCE_OTHER])
			->sort(['reference' => SORT_ASC])
			->getCollection()
			->makeArray(fn(WebhookEvent $eWebhookEvent) => [$eWebhookEvent['reference'], $eWebhookEvent['element']]);

		$this->assertEquals([[self::REFERENCE, self::ELEMENT], [self::REFERENCE_OTHER, self::ELEMENT + 1]], $elements, 'et chaque événement porte l\'élément de sa structure');

	}

	public function testEmitNeverBreaksTheCaller(): void {

		$this->createWebhook(Webhook::ACTIVE);

		$messages = [];

		set_error_handler(function(int $code, string $message) use (&$messages): bool {
			$messages[] = $message;
			return TRUE;
		});

		// Un id négatif, que la colonne refuse : la première écriture d'emit() lève
		try {
			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, -1);
			$this->assertPass();
		} catch(\Throwable $throwable) {
			$this->assertFail('une levée d\'emit() remonte au geste métier : '.$throwable->getMessage());
		} finally {
			restore_error_handler();
		}

		$this->assertEquals(1, count($messages), 'la levée part une fois au journal d\'erreurs');
		$this->assertTrue(str_starts_with($messages[0] ?? '', 'Webhook event '.self::TYPE.' of reference '.self::REFERENCE.' could not be recorded: '), 'sous le type et la structure de l\'événement : '.($messages[0] ?? ''));
		$this->assertEquals([0, 0], [$this->countEvents(self::REFERENCE), $this->countDeliveries(self::REFERENCE)], 'sans rien écrire');

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$this->assertEquals([1, 1], [$this->countEvents(self::REFERENCE), $this->countDeliveries(self::REFERENCE)], 'et la transaction du geste écrit encore après elle');

	}

	/**
	 * L'interblocage est simulé : un `SIGNAL` de code 1213 joué dans la transaction du cas, que `Database`
	 * note comme une transaction défaite sans que MySQL ait rien défait. Un vrai demande une seconde
	 * connexion et des lignes validées (`framework/dev/test/TransactionAborted.t.php`), que la transaction de
	 * `TransactionTest` n'admet pas. `tearDown()` annule ensuite la transaction, ce qui ôte le refus.
	 */
	public function testEmitRaisesWhenTheTransactionIsLost(): void {

		$this->createWebhook(Webhook::ACTIVE);

		try {
			WebhookEvent::model()->pdo()->exec('SIGNAL SQLSTATE \'40001\' SET MYSQL_ERRNO = 1213, MESSAGE_TEXT = \'WebhookEventTest\'');
			$this->assertFail('le signal 1213 ne lève pas');
		} catch(\DeadLockException) {
			$this->assertPass();
		}

		try {
			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);
			$this->assertFail('emit() avale la levée d\'une transaction défaite, et le geste continue');
		} catch(\TransactionAbortedException) {
			$this->assertPass();
		}

		$exceptionDeadlock = new \PDOException('Deadlock found when trying to get lock');
		$exceptionDeadlock->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

		$exceptionGone = new \PDOException('MySQL server has gone away');
		$exceptionGone->errorInfo = ['HY000', 2006, 'MySQL server has gone away'];

		$exceptionLost = new \PDOException('Lost connection to MySQL server during query');
		$exceptionLost->errorInfo = ['HY000', 2013, 'Lost connection to MySQL server during query'];

		// 1205 : une attente de verrou dépassée ne défait que l'instruction
		$exceptionTimeout = new \PDOException('Lock wait timeout exceeded');
		$exceptionTimeout->errorInfo = ['HY000', 1205, 'Lock wait timeout exceeded'];

		$raised = [
			'un interblocage sur une écriture' => new \DeadLockException('Deadlock found when trying to get lock'),
			'une connexion perdue sur une écriture' => new \LostServerException('MySQL server has gone away'),
			'le refus d\'une requête après une transaction défaite' => new \TransactionAbortedException('Transaction rolled back by MySQL'),
			'une connexion perdue qui ne se rouvre pas' => new \ConnectionDatabaseException('SQLSTATE[HY000] [2002] Connection refused', 9992002),
			'un interblocage sur une lecture' => $exceptionDeadlock,
			'un serveur parti sur une lecture' => $exceptionGone,
			'une connexion perdue sur une lecture' => $exceptionLost,
		];

		foreach($raised as $case => $throwable) {
			$this->assertTrue(WebhookEventLib::losesTransaction($throwable), $case.' remonte au geste');
		}

		$swallowed = [
			'une requête refusée' => new \QueryDatabaseException('Incorrect string value', 1366),
			'une attente de verrou dépassée' => $exceptionTimeout,
			'une exception de PDO sans code' => new \PDOException('SQLSTATE'),
			'une erreur de PHP' => new \TypeError('in_array()'),
		];

		foreach($swallowed as $case => $throwable) {
			$this->assertFalse(WebhookEventLib::losesTransaction($throwable), $case.' part au journal sans toucher au geste');
		}

	}

	public function testCreateByEventsIsAllOrNothing(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);

		$cWebhookEvent = new \Collection();

		foreach([self::ELEMENT, self::ELEMENT + 1] as $element) {

			$eWebhookEvent = new WebhookEvent([
				'reference' => self::REFERENCE,
				'type' => self::TYPE,
				'resource' => self::RESOURCE,
				'element' => $element
			]);

			WebhookEventLib::create($eWebhookEvent);

			$eWebhookEvent['cWebhook'] = new \Collection([$eWebhook]);

			$cWebhookEvent[] = $eWebhookEvent;

		}

		// Le second événement porte un abonnement sans id : sa ligne est refusée par la base
		$cWebhookEvent->last()['cWebhook'] = new \Collection([$eWebhook, new Webhook()]);

		try {
			WebhookDeliveryLib::createByEvents($cWebhookEvent);
			$this->assertFail('un abonnement sans id reçoit un envoi');
		} catch(\Exception) {
			$this->assertPass();
		}

		$this->assertEquals(0, $this->countDeliveries(self::REFERENCE), 'un abonnement invalide sur le second événement n\'écrit aucun envoi, ni pour le premier');

		$cWebhookEvent->last()['cWebhook'] = new \Collection([$eWebhook]);

		$this->assertEquals(2, count(WebhookDeliveryLib::createByEvents($cWebhookEvent)), 'les abonnements valides reçoivent chacun le leur');
		$this->assertEquals(2, $this->countDeliveries(self::REFERENCE), 'en une instruction pour les deux événements');

	}

	// ---- Fusion

	/**
	 * Le second fait d'un élément dont l'envoi attend encore son premier essai n'écrit rien : l'envoi partira avec
	 * l'état relu au moment de l'envoi, daté du premier fait. La lecture coute cinq requêtes : les abonnements,
	 * les envois en attente, l'envoi relu sous verrou, et les deux lectures de sa tâche.
	 */
	public function testSecondFactMerges(): void {

		$this->createWebhook(Webhook::ACTIVE);
		$this->createWebhook(Webhook::ACTIVE);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$this->assertEquals([1, 2, 2], $this->countAll(), 'témoin : le premier fait écrit son événement, un envoi par abonné et leurs tâches');

		$queries = $this->countQueries(fn() => WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT));

		$this->assertEquals([1, 2, 2], $this->countAll(), 'le second fait n\'écrit ni événement, ni envoi, ni tâche');
		$this->assertEquals(5, $queries, 'en cinq lectures');

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT + 1);

		$this->assertEquals([2, 4, 4], $this->countAll(), 'un autre élément de la même ressource reçoit les siens');

	}

	/**
	 * Une liste d'éléments lit les abonnements et les envois en attente une fois, écrit un événement par élément,
	 * tous les envois en une instruction et leurs tâches en deux : chaque élément de plus coute la seule écriture
	 * de son événement. Une liste vide ne lit rien, un élément donné deux fois n'est émis qu'une fois.
	 */
	public function testEmitByElements(): void {

		$this->createWebhook(Webhook::ACTIVE);
		$this->createWebhook(Webhook::ACTIVE);

		$this->assertEquals(0, $this->countQueries(fn() => WebhookEventLib::emitByElements(self::REFERENCE, self::TYPE, self::RESOURCE, [])), 'une liste vide ne lit rien');

		$queriesThree = $this->countQueries(fn() => WebhookEventLib::emitByElements(self::REFERENCE, self::TYPE, self::RESOURCE, [self::ELEMENT, self::ELEMENT + 1, self::ELEMENT + 2, self::ELEMENT]));

		$this->assertEquals([3, 6, 6], $this->countAll(), 'un événement par élément, un envoi par élément et par abonné, chacun sa tâche, le doublon retiré');

		$queriesSix = $this->countQueries(fn() => WebhookEventLib::emitByElements(self::REFERENCE, self::TYPE, self::RESOURCE, range(self::ELEMENT + 10, self::ELEMENT + 15)));

		$this->assertEquals([9, 18, 18], $this->countAll(), 'six éléments de plus');
		$this->assertEquals([9, 12], [$queriesThree, $queriesSix], 'trois éléments coutent 9 requêtes, six en coutent 12 : un événement de plus par élément');

		$queriesMerged = $this->countQueries(fn() => WebhookEventLib::emitByElements(self::REFERENCE, self::TYPE, self::RESOURCE, range(self::ELEMENT + 10, self::ELEMENT + 15)));

		$this->assertEquals([9, 18, 18], $this->countAll(), 'refaits avant leur envoi, les six n\'écrivent rien');
		$this->assertEquals(5, $queriesMerged, 'en cinq lectures pour les douze envois');

	}

	/**
	 * La relecture sous verrou (`WebhookDeliveryLib::lockUntried()`) passe par la clé primaire, quoi qu'en pense
	 * l'optimiseur : lue par l'index des états ou en entier, elle tiendrait jusqu'à la fin du geste les envois en
	 * attente de toutes les structures. Le choix de l'optimiseur dépend du volume de la table, qu'un décor ne
	 * reproduit pas : le cas lit donc la requête rendue, par le mode debug (modèle : `framework/dev/test/QueryCount.t.php`).
	 */
	public function testLockUntriedReadsByPrimaryKey(): void {

		$this->createWebhook(Webhook::ACTIVE);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$ids = $this->getDeliveries(self::REFERENCE)->getIds();
		$debug = \Database::getDebug();

		\Database::setDebug(TRUE);
		ob_start();

		try {
			$idsLocked = WebhookDeliveryLib::lockUntried($ids);
		} finally {
			$output = ob_get_clean();
			\Database::setDebug($debug);
		}

		$this->assertEquals($ids, $idsLocked, 'l\'envoi qui attend son premier essai est rendu');

		$lines = preg_grep('/'.preg_quote(WebhookDelivery::model()->getTable(), '/').'/', explode("\n", $output));

		$this->assertEquals(1, count($lines), 'une seule lecture des envois : '.$output);
		$this->assertTrue(str_contains(implode('', $lines), 'FORCE INDEX(PRIMARY)'), 'elle force la clé primaire : '.implode('', $lines));

	}

	/**
	 * Un envoi que le runner a pris, déjà essayé, clos, sans tâche ou né la veille de la purge ne reçoit pas le fait
	 * suivant : un envoi neuf s'écrit à côté de lui.
	 */
	public function testWhatDoesNotMerge(): void {

		$this->setClock('2026-12-01 10:00:00');

		$this->createWebhook(Webhook::ACTIVE);

		$cases = [
			'une tâche que le runner a prise' => fn(WebhookDelivery $e) => \queue\Task::model()
				->whereReference(self::REFERENCE)
				->whereAction(WebhookDeliveryLib::ACTION)
				->whereElement($e['id'])
				->update(['status' => \queue\Task::RUNNING]),
			'un envoi déjà essayé, en attente du suivant' => fn(WebhookDelivery $e) => WebhookDelivery::model()->update($e, ['tries' => 1]),
			'un envoi parti' => fn(WebhookDelivery $e) => WebhookDelivery::model()->update($e, ['status' => WebhookDelivery::SUCCESS, 'tries' => 1]),
			'un envoi en échec' => fn(WebhookDelivery $e) => WebhookDelivery::model()->update($e, ['status' => WebhookDelivery::FAILED, 'tries' => 8]),
			'un envoi clos sans partir' => fn(WebhookDelivery $e) => WebhookDelivery::model()->update($e, ['status' => WebhookDelivery::SKIPPED]),
			'un envoi sans tâche' => fn(WebhookDelivery $e) => \queue\TaskLib::deleteByReference(self::REFERENCE, WebhookDeliveryLib::ACTION, [$e['id']]),
			'un envoi né la veille de la purge' => fn(WebhookDelivery $e) => WebhookDelivery::model()->update($e, ['createdAt' => date('Y-m-d H:i:s', \Clock::shift('-'.(ApiSetting::WEBHOOK_RETENTION_DAYS - 1).' days'))]),
		];

		$element = self::ELEMENT;

		foreach($cases as $case => $change) {

			$element++;

			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, $element);

			$change($this->getDeliveries(self::REFERENCE)->last());

			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, $element);

			$this->assertEquals(2, $this->countEventsOf($element), $case.' : le second fait écrit son événement');

		}

		$this->assertEquals([14, 14], [$this->countDeliveries(self::REFERENCE), $this->countEvents(self::REFERENCE)], 'et son envoi, dans chaque cas');

		// Témoin de la borne : un jour plus tard que la veille de la purge, l'envoi reçoit encore le fait
		$element++;

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, $element);
		WebhookDelivery::model()->update($this->getDeliveries(self::REFERENCE)->last(), ['createdAt' => date('Y-m-d H:i:s', \Clock::shift('-'.(ApiSetting::WEBHOOK_RETENTION_DAYS - 2).' days'))]);
		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, $element);

		$this->assertEquals(1, $this->countEventsOf($element), 'né deux jours avant la purge, l\'envoi reçoit le fait suivant');

	}

	/**
	 * Un envoi plus ancien qu'un envoi parti, remis en attente par un renvoi (`WebhookDeliveryLib::resend()`), est le
	 * dernier envoi en attente de l'élément : il reçoit le fait suivant.
	 */
	public function testResentDeliveryReceivesTheFact(): void {

		$this->createWebhook(Webhook::ACTIVE);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$eWebhookDeliveryFirst = $this->getDeliveries(self::REFERENCE)->last();

		// Écritures directes : les essais et le renvoi que le runner et la page des envois écriraient
		WebhookDelivery::model()->update($eWebhookDeliveryFirst, ['status' => WebhookDelivery::FAILED, 'tries' => 8]);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$eWebhookDeliverySecond = $this->getDeliveries(self::REFERENCE)->last();

		WebhookDelivery::model()->update($eWebhookDeliverySecond, ['status' => WebhookDelivery::SUCCESS, 'tries' => 1]);
		WebhookDelivery::model()->update($eWebhookDeliveryFirst, ['status' => WebhookDelivery::PENDING, 'tries' => 0]);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$this->assertEquals([2, 2], [$this->countEventsOf(self::ELEMENT), $this->countDeliveries(self::REFERENCE)], 'le troisième fait part dans l\'envoi renvoyé, pas derrière l\'envoi parti');

	}

	/**
	 * Le fait se fusionne par abonnement : un abonnement né entre deux faits reçoit seul un envoi, sous un
	 * événement neuf. Le défi en attente d'un abonnement ne porte aucune ressource et ne reçoit rien.
	 */
	public function testSubscriptionBornBetweenTwoFacts(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$eWebhookNew = $this->createWebhook(Webhook::ACTIVE);

		WebhookDeliveryLib::createVerify($eWebhookNew);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$cWebhookDelivery = $this->getDeliveries(self::REFERENCE)->find(fn(WebhookDelivery $e) => $e['kind'] === WebhookDelivery::EVENT);

		$this->assertEquals([$eWebhook['id'], $eWebhookNew['id']], $cWebhookDelivery->getColumnCollection('webhook')->getIds(), 'un envoi pour chaque abonnement, celui du second fait au seul abonnement né entre les deux');
		$this->assertEquals(2, $this->countEvents(self::REFERENCE), 'sous un événement neuf');

	}

	/**
	 * Le même id d'élément sous une autre structure, ou d'une autre ressource, n'est pas le même élément.
	 * L'événement d'une autre ressource est écrit à la main : chaque type du catalogue de ce fichier envoie la
	 * même ressource.
	 */
	public function testOnlyTheSameElementMerges(): void {

		$this->createWebhook(Webhook::ACTIVE);
		$this->createWebhook(Webhook::ACTIVE, [], self::REFERENCE_OTHER);

		WebhookEventLib::emit(self::REFERENCE_OTHER, self::TYPE, self::RESOURCE, self::ELEMENT);
		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$this->assertEquals([1, 1], [$this->countEvents(self::REFERENCE), $this->countEvents(self::REFERENCE_OTHER)], 'le même élément sous une autre structure ne reçoit pas le fait');

		$eWebhookEvent = new WebhookEvent([
			'reference' => self::REFERENCE,
			'type' => self::TYPE,
			'resource' => 'zzAutre',
			'element' => self::ELEMENT + 1
		]);

		WebhookEventLib::create($eWebhookEvent);
		$eWebhookEvent['cWebhook'] = WebhookLib::getActiveByReference(self::REFERENCE);

		\queue\QueueLib::pushByElements(self::REFERENCE, WebhookDeliveryLib::ACTION, WebhookDeliveryLib::getByMessageIds(WebhookDeliveryLib::createByEvents(new \Collection([$eWebhookEvent])))->getIds());

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT + 1);

		$this->assertEquals(2, $this->countEventsOf(self::ELEMENT + 1), 'ni le même id d\'une autre ressource');

	}

	/**
	 * Seul le dernier envoi en attente d'un élément reçoit le fait, et s'il porte son type : une commande
	 * confirmée, annulée puis confirmée avant tout envoi finit sur un message de confirmation.
	 */
	public function testOrderBetweenTypes(): void {

		$this->createWebhook(Webhook::ACTIVE, ['types' => [self::TYPE, self::TYPE_OTHER]]);

		foreach([self::TYPE, self::TYPE_OTHER, self::TYPE] as $type) {
			WebhookEventLib::emit(self::REFERENCE, $type, self::RESOURCE, self::ELEMENT);
		}

		$this->assertEquals([self::TYPE, self::TYPE_OTHER, self::TYPE], $this->getTypes(self::ELEMENT), 'A, B puis A écrivent trois envois, le dernier de type A');

		foreach([self::TYPE, self::TYPE, self::TYPE_OTHER, self::TYPE_OTHER] as $type) {
			WebhookEventLib::emit(self::REFERENCE, $type, self::RESOURCE, self::ELEMENT + 1);
		}

		$this->assertEquals([self::TYPE, self::TYPE_OTHER], $this->getTypes(self::ELEMENT + 1), 'A, A, B puis B en écrivent deux');

	}

	/**
	 * Une levée dans les lectures de la fusion ne fait perdre aucun fait : elle part au journal, et l'envoi s'écrit
	 * comme s'il n'y avait rien à fusionner. La levée est une requête du modèle des envois laissée inachevée, que
	 * la première lecture de la fusion hérite.
	 */
	public function testMergeFailureWritesTheFact(): void {

		$this->createWebhook(Webhook::ACTIVE);

		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

		$messages = [];

		set_error_handler(function(int $code, string $message) use (&$messages): bool {
			$messages[] = $message;
			return TRUE;
		});

		WebhookDelivery::model()->where('m1.colonneInexistante IS NULL');

		try {
			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals(1, count($messages), 'la levée part une fois au journal');
		$this->assertTrue(str_starts_with($messages[0] ?? '', 'Webhook event '.self::TYPE.' of reference '.self::REFERENCE.' could not merge into a pending delivery'), 'en disant que le fait n\'a pas été fusionné : '.($messages[0] ?? ''));
		$this->assertEquals([2, 2, 2], $this->countAll(), 'et le second fait s\'écrit avec son envoi et sa tâche');

	}

	private function countAll(): array {

		return [$this->countEvents(self::REFERENCE), $this->countDeliveries(self::REFERENCE), $this->countTasks()];

	}

	private function countEventsOf(int $element): int {

		return WebhookEvent::model()
			->whereReference(self::REFERENCE)
			->whereElement($element)
			->count();

	}

	/** Les types des envois d'un élément, dans l'ordre de leur écriture. */
	private function getTypes(int $element): array {

		return WebhookDelivery::model()
			->select(['event' => ['type', 'element']])
			->whereReference(self::REFERENCE)
			->whereKind(WebhookDelivery::EVENT)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->find(fn(WebhookDelivery $e) => $e['event']['element'] === $element)
			->makeArray(fn(WebhookDelivery $e) => $e['event']['type']);

	}

}
?>
