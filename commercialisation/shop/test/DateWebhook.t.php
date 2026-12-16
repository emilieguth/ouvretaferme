<?php
namespace shop;

/**
 * Ce que la fin des commandes d'une date émet vers les abonnements aux webhooks (`DateLib::end()`) : un
 * événement `shop.date.ordersClosed` pour la structure de la date et pour chaque producteur d'une boutique
 * collective, une fois chacun et une fois par fin des commandes, écrit dans la transaction qui marque la date.
 *
 * Décor : les producteurs de `ShopSharedFixtureTest`, et un abonnement actif à tous les types de la boutique
 * par structure abonnée. `end()` parcourt toute la base : les dates que la dev emprunte à la production et
 * que la passe n'a pas traitées sont marquées dans la transaction, comme dans `DateEndEmailTest`.
 *
 * Lancement : dev/test package=shop file=DateWebhook
 */
class DateWebhookTest extends ShopSharedFixtureTest {

	private array $devSendOnly = [];

	/** Le dernier événement d'avant le cas : la dev en porte d'autres sous les mêmes structures */
	private int $eventLast = 0;

	/** L'abonnement et la clé de chaque structure abonnée du cas */
	private array $webhooks = [];
	private array $tokens = [];

	/** Ce dont `tearDown()` relit, la transaction du cas annulée, qu'il ne reste rien : la date, ses envois */
	private Date $eDateRolledBack;
	private array $deliveriesRolledBack = [];

	public function setUp(): void {

		parent::setUp();

		$this->eDateRolledBack = new Date();
		$this->webhooks = [];
		$this->tokens = [];

		// Aucun mail ne sort du poste : en dev, une adresse absente de cette liste n'est ni envoyée ni enregistrée
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

		// Écriture de masse du décor, dans la transaction du cas : `end()` saute une date dont la marque ne change pas
		Date::model()
			->where('orderEndAt BETWEEN NOW() - INTERVAL 6 HOUR AND NOW()')
			->update(['orderEndEmailedAt' => new \Sql('orderEndAt')]);

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

		if($this->eDateRolledBack->notEmpty()) {

			$eDate = $this->eDateRolledBack;
			$this->eDateRolledBack = new Date();

			$this->assertEquals(
				[0, 0, 0, 0],
				[
					Date::model()->whereId($eDate['id'])->count(),
					\api\WebhookEvent::model()->whereResource('shopDate')->whereElement($eDate['id'])->count(),
					\api\WebhookDelivery::model()->whereId('IN', $this->deliveriesRolledBack)->count(),
					\queue\Task::model()->whereAction(\api\WebhookDeliveryLib::ACTION)->whereElement('IN', $this->deliveriesRolledBack)->count(),
				],
				'l\'annulation de la passe emporte la date, son événement, ses envois et leurs tâches'
			);

		}

	}

	/**
	 * Une boutique qui n'est pas collective : la structure de la date apprend la fin des commandes, une fois.
	 * La passe suivante de la même heure, puis celle d'une autre heure du même jour, ne l'annoncent plus. Une fin
	 * reculée à un autre jour est annoncée de nouveau, et reculée encore avant l'envoi de cette annonce, elle part
	 * dans celle-ci, datée de la première.
	 */
	public function testShopOwnerIsToldOnce(): void {

		if($this->subscribe([$this->eStructure, $this->eStructureA, $this->eStructureB]) === FALSE) {
			return;
		}

		$this->setClock(\Clock::datetime());

		$eShop = $this->createShop();
		$eDate = $this->createEndedDate($eShop, $this->eStructure);

		DateLib::end();

		$expected = [[$this->eStructure['id'], ApiObserverLib::WEBHOOK_DATE_ORDERS_CLOSED, 'shopDate', $eDate['id']]];

		$this->assertEquals($expected, $this->getEvents(), 'la structure de la date apprend la fin des commandes, et elle seule');

		$this->reserveDeliveries();

		DateLib::end();

		$this->assertEquals($expected, $this->getEvents(), 'l\'annonce prise par le runner, la passe suivante n\'annonce rien');

		// Décor : la fin des commandes reculée dans la même journée, que la sélection de `end()` reprend. Bornée à la
		// dernière seconde de son jour : la date finit une heure avant le NOW() de MySQL, et vingt minutes de plus la
		// porteraient au lendemain quand la passe tourne entre minuit quarante et une heure
		Date::model()->update($eDate, ['orderEndAt' => new \Sql('LEAST(orderEndAt + INTERVAL 20 MINUTE, DATE(orderEndAt) + INTERVAL 1 DAY - INTERVAL 1 SECOND)')]);

		DateLib::end();

		$this->assertEquals($expected, $this->getEvents(), 'une fin des commandes reculée dans la journée n\'annonce rien de plus');

		// Décor : la marque d'une fin des commandes d'un autre jour, comme la laisse une date reculée au lendemain
		Date::model()->update($eDate, ['orderEndEmailedAt' => new \Sql('DATE(orderEndAt) - INTERVAL 1 DAY')]);

		$eventBeforeOtherDay = $this->getEventLast();
		$closedAt = \Clock::datetime();

		DateLib::end();

		$this->assertEquals([$expected[0], $expected[0]], $this->getEvents(), 'l\'annonce de la première fin prise par le runner, une fin des commandes reculée à un autre jour est annoncée de nouveau');

		// Décor : la même date reculée encore à un autre jour, une minute plus tard, avant l'envoi de cette annonce
		Date::model()->update($eDate, ['orderEndEmailedAt' => new \Sql('DATE(orderEndAt) - INTERVAL 1 DAY')]);

		$this->setClock(date('Y-m-d H:i:s', \Clock::shift('+1 minute')));

		DateLib::end();

		$this->assertEquals([$expected[0], $expected[0]], $this->getEvents(), 'reculée encore avant l\'envoi de cette annonce, la fin des commandes n\'écrit aucun événement');
		$this->assertEquals(
			[[$this->eStructure['id'], ApiObserverLib::WEBHOOK_DATE_ORDERS_CLOSED, $eDate['id'], \api\WebhookDelivery::PENDING, 0, \queue\Task::PENDING, $closedAt]],
			$this->getDeliveries($eventBeforeOtherDay),
			'les deux fins reculées partent dans un seul envoi en attente, daté de la première des deux'
		);

	}

	/**
	 * Une boutique collective : la structure qui la tient, participante elle aussi, et chaque producteur
	 * l'apprennent une fois chacun, sous leur structure. Un producteur qui n'y participe pas n'apprend rien,
	 * même connecté pendant la passe.
	 */
	public function testEachProducerOfASharedShopIsToldOnce(): void {

		if($this->subscribe([$this->eStructure, $this->eStructureA, $this->eStructureB]) === FALSE) {
			return;
		}

		$eShop = $this->createShop(TRUE);

		ShopLib::joinShared($eShop, $this->eStructure);
		$this->joinAsProducer($eShop, $this->eStructureA);

		if($this->assertDecorPresent(ShareLib::getByShop($eShop)->getColumnCollection('structure')->getIds() === [$this->eStructure['id'], $this->eStructureA['id']], 'la boutique a deux participantes, dont celle qui la tient') === FALSE) {
			return;
		}

		$eDate = $this->createEndedDate($eShop, $this->eStructure);

		// La passe horaire n'a pas de structure connectée : le cas en pose une qui ne participe pas
		\structure\Structure::setConnected($this->eStructureB);

		try {
			DateLib::end();
		} finally {
			\structure\Structure::resetConnected();
		}

		$this->assertEquals([
			[$this->eStructure['id'], ApiObserverLib::WEBHOOK_DATE_ORDERS_CLOSED, 'shopDate', $eDate['id']],
			[$this->eStructureA['id'], ApiObserverLib::WEBHOOK_DATE_ORDERS_CLOSED, 'shopDate', $eDate['id']],
		], $this->getEvents(), 'la structure qui tient la boutique une seule fois, chaque participante, et pas la structure connectée');

	}

	/** La date d'une boutique supprimée n'annonce rien. */
	public function testDeletedShopStaysSilent(): void {

		if($this->subscribe([$this->eStructure]) === FALSE) {
			return;
		}

		$eShop = $this->createShop();
		$eDate = $this->createEndedDate($eShop, $this->eStructure);

		// Écriture directe : `ShopLib::delete()` emporterait aussi la date, que la passe ne lirait plus
		Shop::model()->update($eShop, ['status' => Shop::DELETED]);

		DateLib::end();

		$this->assertEquals([], $this->getEvents(), 'la date d\'une boutique supprimée n\'annonce rien');
		$this->assertEquals(NULL, Date::model()->select('orderEndEmailedAt')->whereId($eDate)->get()['orderEndEmailedAt'], 'témoin : la passe ne l\'a pas marquée');

	}

	/**
	 * Un producteur d'une boutique collective tenue par une autre structure : il apprend la fin des commandes,
	 * relit la date sous sa clé, et les ventes de la date lui restent fermées. Sa participation retirée avant
	 * l'envoi, la lecture est refusée et l'envoi est clos sans partir.
	 */
	public function testProducerReadsTheDateAndNotItsSales(): void {

		if($this->subscribe([$this->eStructure]) === FALSE) {
			return;
		}

		$eStructureHost = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureHost->notEmpty(), 'la seconde structure du décor existe') === FALSE) {
			return;
		}

		$eShop = new Shop([
			'name' => 'Boutique webhook '.uniqid(),
			'fqn' => 'test-webhook-date-'.uniqid(),
			'structure' => $eStructureHost,
			'type' => Shop::PRIVATE,
			'shared' => TRUE,
			'hasPoint' => FALSE
		]);

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		// La boutique est une ligne de la structure qui la tient, qui l'écrit
		$this->inStructure($eStructureHost, fn() => ShopLib::create($eShop));
		$this->joinAsProducer($eShop, $this->eStructure);

		$eDate = $this->createEndedDate($eShop, $eStructureHost);

		DateLib::end();

		$this->assertEquals(
			[[$this->eStructure['id'], ApiObserverLib::WEBHOOK_DATE_ORDERS_CLOSED, 'shopDate', $eDate['id']]],
			$this->getEvents(),
			'le producteur apprend la fin des commandes d\'une date qu\'il ne tient pas'
		);

		$response = $this->callApi('GET', 'shopDate/{id}', get: ['id' => $eDate['id']]);

		$this->assertEquals(200, $response['status'], 'il relit la date sous sa clé');
		$this->assertEquals(
			json_encode($response['body']),
			json_encode(\ApiRoute::read(\api\ApiSetting::getVersionLatest(), 'shopDate', $eDate['id'], $this->tokens[$this->eStructure['id']], $this->eStructure['id'])),
			'la ressource de l\'événement, relue pour la clé de l\'abonnement, est la date que rend GET shopDate/{id}'
		);

		foreach(['shopDate/{id}/salesList', 'shopDate/{id}/itemsList'] as $route) {
			$this->assertEquals(403, $this->callApi('GET', $route, get: ['id' => $eDate['id']])['status'], $route.' lui reste fermée');
		}

		$eWebhookDelivery = \api\WebhookDelivery::model()
			->select(\api\WebhookDelivery::getSelection())
			->whereWebhook($this->webhooks[$this->eStructure['id']])
			->whereKind(\api\WebhookDelivery::EVENT)
			->get();

		if($this->assertDecorPresent($eWebhookDelivery->notEmpty(), 'l\'événement a son envoi') === FALSE) {
			return;
		}

		ShopLib::leaveShared($eShop, $this->eStructure);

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
			'sa participation retirée avant l\'envoi, l\'envoi est clos sans partir'
		);

	}

	/**
	 * L'événement est écrit dans la transaction de la passe : annulée, il n'en reste ni événement, ni envoi, ni
	 * tâche de la file (`tearDown()`).
	 */
	public function testRolledBackPassLeavesNoEvent(): void {

		if($this->subscribe([$this->eStructure]) === FALSE) {
			return;
		}

		$eShop = $this->createShop();
		$eDate = $this->createEndedDate($eShop, $this->eStructure);

		$states = \ModuleModel::getTransactionStates();

		DateLib::end();

		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'la passe ne valide rien de la transaction qui la porte');

		$this->deliveriesRolledBack = \api\WebhookDelivery::model()
			->select('id')
			->whereWebhook($this->webhooks[$this->eStructure['id']])
			->getCollection()
			->getIds();

		$this->assertEquals(
			[1, 1, 1],
			[
				count($this->getEvents()),
				count($this->deliveriesRolledBack),
				\queue\Task::model()->whereAction(\api\WebhookDeliveryLib::ACTION)->whereElement('IN', $this->deliveriesRolledBack)->count(),
			],
			'témoin : la passe écrit son événement, son envoi et sa tâche'
		);

		$this->eDateRolledBack = $eDate;

	}

	// ---- Décor

	/**
	 * Une date dont les commandes ont fini il y a une heure, que la passe n'a pas marquée.
	 */
	private function createEndedDate(Shop $eShop, \structure\Structure $eStructure): Date {

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => NULL,
			'orderEndAt' => NULL,
			'deliveryDate' => date('Y-m-d', \Clock::shift('+1 day')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		// La date est une ligne de la structure qui tient la boutique, qui l'écrit
		$this->inStructure($eStructure, function() use($eDate) {

			// Sans build() : il jugerait les bornes de commande que saisit le gérant, et le cas éprouve la passe
			DateLib::create($eDate);

			// Décor : `end()` compare `orderEndAt` au NOW() de MySQL, que `\Clock` ne fige pas, et aucun formulaire ne
			// poste une date relative à l'horloge de la base
			Date::model()->update($eDate, [
				'orderEndAt' => new \Sql('NOW() - INTERVAL 1 HOUR'),
				'orderEndEmailedAt' => NULL
			]);

		});

		return $eDate;

	}

	/**
	 * Un abonnement actif à tous les types de la boutique pour chaque structure de `$structures`, porté par une
	 * clé personnelle. Insertions directes : `WebhookLib::issue()` ferait partir un défi, et rien de ce que le
	 * cas mesure n'en dépend.
	 */
	private function subscribe(array $structures): bool {

		if($this->assertSeed() === FALSE) {
			return FALSE;
		}

		$eClient = \api\ClientLib::getPersonalClient();

		if($this->assertDecorPresent($eClient->notEmpty(), 'le client des clés personnelles existe') === FALSE) {
			return FALSE;
		}

		$eUser = \user\UserLib::getById($this->getAdmin()['id'], \user\User::getSelection());

		foreach($structures as $eStructure) {

			$eAccessToken = new \api\AccessToken([
				'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
				'name' => 'zzTest clé',
				'client' => $eClient,
				'user' => $eUser,
				'reference' => $eStructure['id'],
				'scopes' => \api\ApiSetting::PERSONAL_SCOPE_NAMES,
				'expiryDateTime' => '2036-01-01 00:00:00',
				'revoked' => FALSE,
			]);

			\api\AccessToken::model()->insert($eAccessToken);

			$eWebhook = new \api\Webhook([
				'reference' => $eStructure['id'],
				'token' => $eAccessToken,
				'url' => 'https://93.184.215.14/hook',
				'version' => \api\ApiSetting::getVersionLatest(),
				'types' => array_keys(ApiObserverLib::getWebhookTypes()),
				'secret' => 'chiffre-de-test',
				'status' => \api\Webhook::ACTIVE,
				'statusAt' => \Clock::datetime(),
				'createdBy' => $eUser,
			]);

			\api\Webhook::model()->insert($eWebhook);

			$this->tokens[$eStructure['id']] = $eAccessToken;
			$this->webhooks[$eStructure['id']] = $eWebhook;

		}

		$this->eventLast = $this->getEventLast();

		return TRUE;

	}

	private function getEventLast(): int {

		return \api\WebhookEvent::model()
			->select('id')
			->sort(['id' => SORT_DESC])
			->get()['id'] ?? 0;

	}

	/**
	 * Les envois des événements écrits après `$eventLast`, tels que les abonnements du cas les recevront, rangés par
	 * structure dans l'ordre du décor puis par ordre d'écriture : chacun avec le type et l'élément de son événement,
	 * son état, ses essais, l'état de sa tâche dans la file (NULL sans tâche) et la date de son événement, celle que
	 * porte le message.
	 */
	private function getDeliveries(int $eventLast): array {

		$references = [$this->eStructure['id'], $this->eStructureA['id'], $this->eStructureB['id']];

		$cWebhookDelivery = \api\WebhookDelivery::model()
			->select([
				'id', 'reference', 'status', 'tries',
				'event' => ['type', 'element', 'createdAt']
			])
			->whereWebhook('IN', new \Collection($this->webhooks))
			->whereEvent('>', $eventLast)
			->sort(['id' => SORT_ASC])
			->getCollection();

		if($cWebhookDelivery->empty()) {
			return [];
		}

		$cTaskQueue = \queue\Task::model()
			->select(['element', 'status'])
			->whereReference('IN', $references)
			->whereAction(\api\WebhookDeliveryLib::ACTION)
			->whereElement('IN', $cWebhookDelivery->getIds())
			->getCollection(index: 'element');

		$deliveries = [];

		foreach($cWebhookDelivery as $eWebhookDelivery) {

			$deliveries[] = [
				$eWebhookDelivery['reference'],
				$eWebhookDelivery['event']['type'],
				$eWebhookDelivery['event']['element'],
				$eWebhookDelivery['status'],
				$eWebhookDelivery['tries'],
				$cTaskQueue->offsetExists($eWebhookDelivery['id']) ? $cTaskQueue[$eWebhookDelivery['id']]['status'] : NULL,
				$eWebhookDelivery['event']['createdAt']
			];

		}

		usort($deliveries, fn(array $a, array $b) => array_search($a[0], $references, TRUE) <=> array_search($b[0], $references, TRUE));

		return $deliveries;

	}

	/**
	 * Le runner prend les envois en attente du cas : il réserve la tâche de chacun, comme `\queue\QueueLib::run()`
	 * avant d'envoyer. Un fait suivant ne peut plus y partir : il s'écrit, et un fait de trop se voit, qui partirait
	 * sinon sans événement dans l'envoi en attente.
	 */
	private function reserveDeliveries(): void {

		foreach($this->webhooks as $reference => $eWebhook) {

			$deliveries = \api\WebhookDelivery::model()
				->select('id')
				->whereWebhook($eWebhook)
				->whereStatus(\api\WebhookDelivery::PENDING)
				->getColumn('id');

			if($deliveries === []) {
				continue;
			}

			$cTaskQueue = \queue\TaskLib::getByElements($reference, \api\WebhookDeliveryLib::ACTION, $deliveries)
				->find(fn(\queue\Task $eTaskQueue) => $eTaskQueue['status'] === \queue\Task::PENDING);

			foreach($cTaskQueue as $eTaskQueue) {
				$this->assertTrue(\queue\TaskLib::reserve($eTaskQueue)->notEmpty(), 'témoin : le runner prend la tâche de l\'envoi '.$eTaskQueue['element']);
			}

		}

	}

	/** Les événements du cas, rangés par structure dans l'ordre du décor puis par ordre d'émission. */
	private function getEvents(): array {

		$references = [$this->eStructure['id'], $this->eStructureA['id'], $this->eStructureB['id']];

		$events = \api\WebhookEvent::model()
			->select(['id', 'reference', 'type', 'resource', 'element'])
			->whereId('>', $this->eventLast)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\api\WebhookEvent $eWebhookEvent) => [$eWebhookEvent['reference'], $eWebhookEvent['type'], $eWebhookEvent['resource'], $eWebhookEvent['element']]);

		usort($events, fn(array $a, array $b) => array_search($a[0], $references, TRUE) <=> array_search($b[0], $references, TRUE));

		return $events;

	}

}
?>
