<?php
namespace api;

/**
 * L'envoi d'un webhook par la file : ce qui autorise un envoi se relit en base à chaque essai, rien ne part
 * sans cela, et chaque essai écrit son résultat sur l'envoi et sur l'abonnement.
 *
 * Aucun cas n'envoie rien : le transport est remplacé par une closure qui note ce qu'elle reçoit et rend la
 * réponse que le cas a préparée. L'envoi d'un événement, qui relit une ressource d'une structure, s'éprouve
 * dans `base/structure/test/WebhookSend.t.php` : ici, aucune route ne lit `RESOURCE`.
 *
 * Lancement : dev/test package=api file=WebhookDelivery
 */
class WebhookDeliveryTest extends WebhookFixtureTest {

	const TYPE = 'api.test.delivery.created';

	const TYPES = [self::TYPE];

	const RESOURCE = 'testResource';
	const ELEMENT = 4242;

	const HOST = '93.184.215.14';
	const URL_OTHER = 'https://93.184.215.16/hook';

	const NOW = '2026-12-01 10:00:00';

	/** Plus d'une heure avant `NOW`. */
	const BEFORE = '2026-12-01 08:00:00';

	private array $sent = [];
	private array $answers = [];
	private array $mails = [];
	private array $mailStates = [];
	private array $warnings = [];

	private ?\Closure $transportPrevious = NULL;
	private ?\Closure $mailerPrevious = NULL;
	private ?\Closure $resolverPrevious = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->sent = [];
		$this->answers = [];
		$this->mails = [];
		$this->mailStates = [];
		$this->warnings = [];

		$this->transportPrevious = WebhookDeliveryLib::setTransport(function(string $url, string $ip, array $headers, string $body): array {

			$this->sent[] = ['url' => $url, 'ip' => $ip, 'headers' => $headers, 'body' => $body];

			return array_shift($this->answers) ?? ['error' => NULL, 'code' => 200, 'body' => ''];

		});

		$this->mailerPrevious = ApiSetting::setMailer(function(string $to, array $format): void {

			$this->mails[] = ['to' => $to] + $format;
			$this->mailStates[] = \ModuleModel::getTransactionStates();

		});

		// Aucune méthode ne rend le résolveur en place : le test le lit pour le remettre
		$resolver = new \ReflectionProperty(ApiSetting::class, 'webhookAdminEmailsResolver');
		$this->resolverPrevious = $resolver->getValue();

		ApiSetting::setWebhookAdminEmailsResolver(fn(int $reference): array => ['admin-'.$reference.'@example.org']);

		$this->setClock(self::NOW);

	}

	public function tearDown(): void {

		WebhookDeliveryLib::setTransport($this->transportPrevious);
		ApiSetting::setMailer($this->mailerPrevious);

		new \ReflectionProperty(ApiSetting::class, 'webhookAdminEmailsResolver')->setValue(NULL, $this->resolverPrevious);

		parent::tearDown();

	}

	/**
	 * Un passage de la file sur l'envoi : les minutes de son report, ou NULL quand la tâche est finie.
	 */
	private function serve(WebhookDelivery $e, ?int $reference = NULL): ?int {

		$eTask = new \queue\Task([
			'reference' => $reference ?? $e['reference'],
			'element' => $e['id']
		]);

		try {
			WebhookDeliveryLib::sendByTask($eTask);
		} catch(\queue\TaskPostponed $postponed) {
			return $postponed->minutes;
		}

		return NULL;

	}

	/**
	 * Un passage dont les avertissements sont gardés dans `$this->warnings` au lieu de partir au journal.
	 */
	private function serveWithWarnings(WebhookDelivery $e, ?int $reference = NULL): ?int {

		set_error_handler(function(int $code, string $message): bool {
			$this->warnings[] = $message;
			return TRUE;
		});

		try {
			return $this->serve($e, $reference);
		} finally {
			restore_error_handler();
		}

	}

	private function getDelivery(WebhookDelivery $e): WebhookDelivery {

		return WebhookDelivery::model()
			->select(WebhookDelivery::getSelection())
			->whereId($e['id'])
			->get();

	}

	private function getWebhook(Webhook $e): Webhook {

		return Webhook::model()
			->select(Webhook::getSelection())
			->whereId($e['id'])
			->get();

	}

	private function getVerify(Webhook $e): WebhookDelivery {

		return WebhookDelivery::model()
			->select(WebhookDelivery::getSelection())
			->whereWebhook($e)
			->whereKind(WebhookDelivery::VERIFY)
			->get();

	}

	private function countTasks(int $reference, array $ids): int {
		return \queue\TaskLib::getByElements($reference, WebhookDeliveryLib::ACTION, $ids)->count();
	}

	/**
	 * Un abonnement en attente et son défi, écrit par le Lib sans passer par le plafond horaire d'`issue()`.
	 */
	private function createPending(array $input = [], int $reference = self::REFERENCE): array {

		$eWebhook = $this->createWebhook(Webhook::PENDING, $input, $reference);

		WebhookDeliveryLib::createVerify($eWebhook);

		// Écriture directe : le plafond horaire ne doit pas compter les défis du décor
		WebhookDelivery::model()->whereWebhook($eWebhook)->update(['createdAt' => self::BEFORE]);

		return [$this->getWebhook($eWebhook), $this->getVerify($eWebhook)];

	}

	/**
	 * Un message d'essai en attente, posé sans tâche, à une date que le plafond horaire ne compte pas.
	 */
	private function createTest(Webhook $eWebhook, array $values = []): WebhookDelivery {
		return $this->createDelivery($eWebhook, WebhookDelivery::TEST, $values + ['host' => self::HOST, 'nextTryAt' => self::NOW, 'createdAt' => self::BEFORE]);
	}

	private function createEvent(int $reference = self::REFERENCE): WebhookEvent {

		$eWebhookEvent = new WebhookEvent([
			'reference' => $reference,
			'type' => self::TYPE,
			'resource' => self::RESOURCE,
			'element' => self::ELEMENT
		]);

		WebhookEventLib::create($eWebhookEvent);

		return $eWebhookEvent;

	}

	/**
	 * Écrit des colonnes telles quelles. Écriture directe : le décor veut des états que seuls le temps, un
	 * autre passage ou un défaut du logiciel produisent.
	 */
	private function setWebhook(Webhook $e, array $values): void {
		Webhook::model()->whereId($e['id'])->update($values);
	}

	private function setDelivery(WebhookDelivery $e, array $values): void {
		WebhookDelivery::model()->whereId($e['id'])->update($values);
	}

	/**
	 * Écrit le résultat d'un essai sur l'envoi et l'abonnement tels qu'ils sont en base.
	 */
	private function record(WebhookDelivery $e, array $response): ?int {

		$eStored = $this->getDelivery($e);

		return WebhookDeliveryLib::record($eStored, $this->getWebhook($eStored['webhook']), $response + ['error' => NULL, 'code' => NULL, 'body' => '', 'time' => 0.2]);

	}

	private function assertClosed(WebhookDelivery $e, string $status, ?string $error, string $message): void {

		$eStored = $this->getDelivery($e);

		$this->assertEquals([$status, $error, NULL], [$eStored['status'], $eStored['error'], $eStored['nextTryAt']], $message);

	}

	public function testConsumerIsDeclared(): void {

		$this->assertTrue(\queue\QueueLib::getConsumer(WebhookDeliveryLib::ACTION) !== NULL, 'la file connait l\'action des envois');

	}

	public function testIssueWritesItsChallengeAndItsTask(): void {

		$states = \ModuleModel::getTransactionStates();

		$e = $this->build();
		WebhookLib::issue($e);

		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'issue() referme la transaction qu\'il ouvre');

		$cWebhookDelivery = WebhookDelivery::model()
			->select(WebhookDelivery::getSelection())
			->whereReference(self::REFERENCE)
			->getCollection();

		$this->assertEquals(1, $cWebhookDelivery->count(), 'un abonnement nait avec un envoi');

		$eWebhookDelivery = $cWebhookDelivery->first();

		$this->assertEquals(
			[$e['id'], TRUE, WebhookDelivery::VERIFY, WebhookDelivery::PENDING, 0, self::HOST, self::NOW, NULL],
			[$eWebhookDelivery['webhook']['id'], $eWebhookDelivery['event']->empty(), $eWebhookDelivery['kind'], $eWebhookDelivery['status'], $eWebhookDelivery['tries'], $eWebhookDelivery['host'], $eWebhookDelivery['nextTryAt'], $eWebhookDelivery['sentAt']],
			'son défi, en attente, dû tout de suite, sous l\'hôte de son adresse'
		);
		$this->assertEquals(1, $this->countTasks(self::REFERENCE, [$eWebhookDelivery['id']]), 'et la tâche qui l\'envoie');

	}

	public function testHostIsWrittenAsItIsCompared(): void {

		$eWebhook = $this->createWebhook(Webhook::PENDING);

		// Écriture directe : build() résoudrait ce nom par le réseau
		$this->setWebhook($eWebhook, ['url' => 'https://Exemple.ORG/hook']);
		$eWebhook = $this->getWebhook($eWebhook);

		WebhookDeliveryLib::createVerify($eWebhook);

		$eWebhookDelivery = $this->getVerify($eWebhook);

		$this->assertEquals('exemple.org', $eWebhookDelivery['host'], 'l\'hôte d\'un défi s\'écrit en minuscules, comme il se compare');

		$message = WebhookDeliveryLib::prepare(new \queue\Task(['reference' => self::REFERENCE, 'element' => $eWebhookDelivery['id']]));

		$this->assertTrue($message !== NULL, 'et le défi d\'une adresse écrite en capitales part');
		$this->assertEquals(WebhookDelivery::PENDING, $this->getDelivery($eWebhookDelivery)['status'], 'sans être clos');

	}

	public function testChallengeLimit(): void {

		$eAccessToken = $this->createKey(self::REFERENCE);
		$eAccessTokenOther = $this->createKey(self::REFERENCE_OTHER);

		$eWebhookActive = $this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]);
		$eWebhookPending = $this->createWebhook(Webhook::PENDING, ['token' => $eAccessToken['id']]);

		// Des envois d'événements ne comptent pas
		for($count = 0; $count < ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR + 1; $count++) {
			$this->createDelivery($eWebhookActive, WebhookDelivery::EVENT);
		}

		for($count = 0; $count < ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR - 1; $count++) {

			$fw = new \FailWatch();
			WebhookLib::issue($this->build(['token' => $eAccessToken['id']]));

			$this->assertTrue($fw->ok(), 'le défi '.($count + 1).' de l\'heure passe : '.$fw);

		}

		$fw = new \FailWatch();

		$this->assertFalse(WebhookDeliveryLib::createTest($eWebhookPending), 'un abonnement qui n\'a pas répondu à son défi ne reçoit pas de message d\'essai');
		$this->assertTrue($fw->has('Webhook::changed'), 'l\'écran, qui ne l\'offrait pas, demande de recharger la page : '.$fw);
		$this->assertEquals(0, $this->countDeliveries(self::REFERENCE, WebhookDelivery::TEST), 'ni envoi écrit');

		$this->assertTrue(WebhookDeliveryLib::createTest($eWebhookActive), 'un abonnement actif reçoit un message d\'essai');

		$eWebhookDelivery = WebhookDelivery::model()
			->select(WebhookDelivery::getSelection())
			->whereWebhook($eWebhookActive)
			->whereKind(WebhookDelivery::TEST)
			->get();

		$this->assertEquals(
			[WebhookDelivery::PENDING, self::HOST, self::NOW, self::REFERENCE],
			[$eWebhookDelivery['status'], $eWebhookDelivery['host'], $eWebhookDelivery['nextTryAt'], $eWebhookDelivery['reference']],
			'en attente, dû tout de suite, sous l\'hôte de son adresse'
		);
		$this->assertEquals(1, $this->countTasks(self::REFERENCE, [$eWebhookDelivery['id']]), 'avec sa tâche');

		$this->assertEquals(ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR, WebhookDeliveryLib::countChallengesByReference(self::REFERENCE), 'les défis et le message d\'essai de l\'heure font le plafond, sans les événements');

		$count = Webhook::model()->whereReference(self::REFERENCE)->count();
		$states = \ModuleModel::getTransactionStates();

		$fw = new \FailWatch();
		$secret = WebhookLib::issue($this->build(['token' => $eAccessToken['id']]));

		$this->assertTrue($fw->has('Webhook::challengeLimit'), 'un abonnement de plus dans l\'heure est refusé : '.$fw);
		$this->assertEquals([NULL, $count], [$secret, Webhook::model()->whereReference(self::REFERENCE)->count()], 'sans secret ni ligne écrite');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'et le refus referme la transaction d\'issue()');

		$fw = new \FailWatch();

		$this->assertFalse(WebhookDeliveryLib::createTest($eWebhookActive), 'un message d\'essai de plus aussi');
		$this->assertTrue($fw->has('Webhook::challengeLimit'), 'sous le même refus : '.$fw);

		$fw = new \FailWatch();
		WebhookLib::issue($this->build(['token' => $eAccessTokenOther['id']], self::REFERENCE_OTHER));

		$this->assertTrue($fw->ok(), 'le plafond d\'une structure ne retient pas une autre : '.$fw);

		$this->setClock('2026-12-01 11:00:01');

		$fw = new \FailWatch();
		WebhookLib::issue($this->build(['token' => $eAccessToken['id']]));

		$this->assertTrue($fw->ok(), 'une heure après, la structure crée de nouveau : '.$fw);

	}

	public function testLimitRefusalClosesItsTransaction(): void {

		$eAccessToken = $this->createKey(self::REFERENCE);

		for($count = 0; $count < ApiSetting::WEBHOOK_LIMIT; $count++) {
			$this->createWebhook(Webhook::PENDING, ['token' => $eAccessToken['id']]);
		}

		$states = \ModuleModel::getTransactionStates();

		$fw = new \FailWatch();
		WebhookLib::issue($this->build(['token' => $eAccessToken['id']]));

		$this->assertTrue($fw->has('Webhook::limit'), 'la limite d\'abonnements refuse : '.$fw);
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'et le refus referme la transaction d\'issue()');
		$this->assertEquals(0, $this->countDeliveries(self::REFERENCE), 'sans défi écrit');

	}

	public function testVerifyActivates(): void {

		$e = $this->build();
		$secret = WebhookLib::issue($e);

		$eWebhook = $this->getWebhook($e);
		$eWebhookDelivery = $this->getVerify($e);

		$this->answers[] = ['error' => NULL, 'code' => 200, 'body' => json_encode(['challenge' => $eWebhook['challenge'], 'more' => TRUE])];

		$this->assertEquals(NULL, $this->serve($eWebhookDelivery), 'un défi renvoyé finit la tâche');
		$this->assertEquals(1, count($this->sent), 'après un seul envoi');

		$sent = $this->sent[0];

		$this->assertEquals([self::URL, self::HOST], [$sent['url'], $sent['ip']], 'à l\'adresse de l\'abonnement, sur l\'IP jugée');

		$body = json_decode($sent['body'], TRUE);

		$this->assertEquals(
			['type' => WebhookDeliveryLib::TYPE_VERIFY, 'timestamp' => date('c', strtotime(self::NOW)), 'data' => ['challenge' => $eWebhook['challenge']]],
			$body,
			'le corps porte le type du défi, sa date et son jeton'
		);

		$this->assertEquals('application/json', $sent['headers']['Content-Type'], 'en JSON');
		$this->assertEquals(
			WebhookSignatureLib::getHeaders($eWebhookDelivery['messageId'], strtotime(self::NOW), $sent['body'], $secret) + ['Content-Type' => 'application/json'],
			$sent['headers'],
			'signé du secret de l\'abonnement, sous l\'identifiant de l\'envoi'
		);

		$eStored = $this->getDelivery($eWebhookDelivery);

		$this->assertEquals(
			[WebhookDelivery::SUCCESS, 1, NULL, 200, NULL, self::NOW],
			[$eStored['status'], $eStored['tries'], $eStored['nextTryAt'], $eStored['code'], $eStored['error'], $eStored['sentAt']],
			'l\'envoi est clos en succès'
		);
		$this->assertTrue($eStored['time'] !== NULL, 'avec sa durée');

		$eWebhook = $this->getWebhook($e);

		$this->assertEquals([Webhook::ACTIVE, NULL], [$eWebhook['status'], $eWebhook['challenge']], 'l\'abonnement devient actif et son défi est vidé');
		$this->assertEquals([], $this->mails, 'sans e-mail');

		$this->assertEquals(NULL, $this->serve($eWebhookDelivery), 'un second passage sur l\'envoi clos finit sans rien faire');
		$this->assertEquals(1, count($this->sent), 'ni rien envoyer');

	}

	public function testVerifyAnswerNeverRaises(): void {

		$bodies = [
			'un corps vide' => '',
			'un corps qui n\'est pas du JSON' => '<html>ok</html>',
			'un JSON coupé' => '{"challenge":"abc',
			'un nombre sous la clé' => '{"challenge":1}',
			'une liste sous la clé' => '{"challenge":["a"]}',
			'un objet sous la clé' => '{"challenge":{"a":"b"}}',
			'une liste' => '["challenge"]',
			'un texte nu' => '"challenge"',
			'null' => 'null',
			'un autre jeton' => '{"challenge":"'.str_repeat('0', 64).'"}',
			'des octets hors UTF-8' => "{\"challenge\":\"\xff\xfe\"}",
		];

		foreach($bodies as $case => $body) {

			[$eWebhook, $eWebhookDelivery] = $this->createPending();

			$this->sent = [];
			$this->answers = [['error' => NULL, 'code' => 200, 'body' => $body]];

			try {
				$minutes = $this->serve($eWebhookDelivery);
			} catch(\Throwable $throwable) {
				$this->assertFail($case.' fait lever l\'essai, que la file rejouerait : '.$throwable->getMessage());
				continue;
			}

			$eStored = $this->getDelivery($eWebhookDelivery);

			$this->assertEquals(
				[1, WebhookDelivery::PENDING, 1, 200, WebhookDelivery::CHALLENGE, 1],
				[count($this->sent), $eStored['status'], $eStored['tries'], $eStored['code'], $eStored['error'], $minutes],
				$case.' compte pour un essai échoué, envoyé une fois, à refaire dans une minute'
			);
			$this->assertEquals(Webhook::PENDING, $this->getWebhook($eWebhook)['status'], $case.' laisse l\'abonnement en attente');

			// Écriture directe : deux délais dépassés avant cette réponse
			$this->setWebhook($eWebhook, ['timeouts' => 2]);
			$this->answers = [['error' => NULL, 'code' => 200, 'body' => $body]];
			$this->serve($eWebhookDelivery);

			$this->assertEquals(0, $this->getWebhook($eWebhook)['timeouts'], $case.' est une réponse de l\'adresse : les délais dépassés ne sont plus de suite');

		}

	}

	public function testVerifyHasThreeTries(): void {

		[$eWebhook, $eWebhookDelivery] = $this->createPending();

		$this->answers = array_fill(0, 4, ['error' => NULL, 'code' => 500, 'body' => 'x']);

		$minutes = $this->serve($eWebhookDelivery);
		$eStored = $this->getDelivery($eWebhookDelivery);

		$this->assertEquals([1, 1, WebhookDelivery::PENDING, '2026-12-01 10:01:00'], [$minutes, $eStored['tries'], $eStored['status'], $eStored['nextTryAt']], 'un premier échec reporte d\'une minute');

		$minutes = $this->serve($eWebhookDelivery);
		$eStored = $this->getDelivery($eWebhookDelivery);

		$this->assertTrue(in_array($minutes, [5, 6], TRUE), 'un deuxième de cinq minutes, à dix pour cent près : '.$minutes);
		$this->assertEquals(date('Y-m-d H:i:s', strtotime(self::NOW) + $minutes * 60), $eStored['nextTryAt'], 'la date du prochain essai est celle du report');

		$this->assertEquals(NULL, $this->serve($eWebhookDelivery), 'le troisième finit la tâche');
		$this->assertClosed($eWebhookDelivery, WebhookDelivery::FAILED, NULL, 'et clôt le défi en échec');
		$this->assertEquals([3, 500, 3], [$this->getDelivery($eWebhookDelivery)['tries'], $this->getDelivery($eWebhookDelivery)['code'], count($this->sent)], 'après trois envois');

		$eWebhook = $this->getWebhook($eWebhook);

		$this->assertEquals([Webhook::PENDING, NULL], [$eWebhook['status'], $eWebhook['failingSince']], 'l\'abonnement reste en attente, sans série d\'échecs');
		$this->assertEquals([], $this->mails, 'sans e-mail');

	}

	public function testEventHasEightTriesOnItsCalendar(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookDelivery = $this->createDelivery($eWebhook, WebhookDelivery::EVENT, ['event' => $this->createEvent()]);

		$this->assertEquals(7, count(WebhookDeliveryLib::DELAYS), 'sept délais séparent huit essais');
		$this->assertEquals(27 * 60 + 36, array_sum(WebhookDeliveryLib::DELAYS), 'sur 27 h 36');

		foreach(WebhookDeliveryLib::DELAYS as $try => $delay) {

			$minutes = $this->record($eWebhookDelivery, ['code' => 503]);

			$this->assertTrue($minutes >= $delay * 0.9 and $minutes <= $delay * 1.1 + 0.5, 'l\'essai '.($try + 1).' reporte de '.$delay.' minutes à dix pour cent près : '.var_export($minutes, TRUE));
			$this->assertEquals(WebhookDelivery::PENDING, $this->getDelivery($eWebhookDelivery)['status'], 'et laisse l\'envoi en attente');

		}

		$this->assertEquals(NULL, $this->record($eWebhookDelivery, ['code' => 503]), 'le huitième essai est le dernier');
		$this->assertClosed($eWebhookDelivery, WebhookDelivery::FAILED, NULL, 'et clôt l\'envoi en échec');
		$this->assertEquals(WebhookDeliveryLib::TRIES, $this->getDelivery($eWebhookDelivery)['tries'], 'au rang huit');

	}

	public function testDelayIsJittered(): void {

		$delays = [];

		for($count = 0; $count < 300; $count++) {
			$delays[] = WebhookDeliveryLib::getDelay(5);
		}

		$this->assertTrue(min($delays) >= 270 and max($delays) <= 330, 'un délai de cinq heures reste à dix pour cent près : '.min($delays).' à '.max($delays));
		$this->assertTrue(count(array_unique($delays)) > 10, 'et change d\'un tirage à l\'autre');
		$this->assertEquals(1, WebhookDeliveryLib::getDelay(1), 'un délai ne descend pas sous la minute');

	}

	public function testWriteIsBoundToWhatWasRead(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$success = ['error' => NULL, 'code' => 200, 'body' => '', 'time' => 0.1];
		$failure = ['error' => NULL, 'code' => 500, 'body' => '', 'time' => 0.1];

		// Un autre passage a écrit un essai entre la lecture et l'écriture
		$eWebhookDelivery = $this->createTest($eWebhook);
		$eRead = $this->getDelivery($eWebhookDelivery);

		$this->record($eWebhookDelivery, $failure);
		$failingSince = $this->getWebhook($eWebhook)['failingSince'];

		$this->assertEquals(NULL, WebhookDeliveryLib::record($eRead, $this->getWebhook($eWebhook), $success), 'un résultat lu sur un rang dépassé ne reporte rien');

		$eStored = $this->getDelivery($eWebhookDelivery);

		$this->assertEquals([WebhookDelivery::PENDING, 1, 500], [$eStored['status'], $eStored['tries'], $eStored['code']], 'ni n\'écrit sur l\'envoi');
		$this->assertEquals([$failingSince, NULL], [$this->getWebhook($eWebhook)['failingSince'], $this->getWebhook($eWebhook)['lastSuccessAt']], 'ni sur l\'abonnement');

		// Un autre passage a clos l'envoi au même rang
		$eWebhookOther = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookDelivery = $this->createTest($eWebhookOther);
		$eRead = $this->getDelivery($eWebhookDelivery);

		$this->setDelivery($eWebhookDelivery, ['status' => WebhookDelivery::SUCCESS, 'nextTryAt' => NULL]);

		$this->assertEquals(NULL, WebhookDeliveryLib::record($eRead, $this->getWebhook($eWebhookOther), $failure), 'un résultat lu sur un envoi clos depuis ne reporte rien');

		$eStored = $this->getDelivery($eWebhookDelivery);

		$this->assertEquals([WebhookDelivery::SUCCESS, 0, NULL], [$eStored['status'], $eStored['tries'], $eStored['code']], 'ni n\'écrit sur l\'envoi');
		$this->assertEquals(NULL, $this->getWebhook($eWebhookOther)['failingSince'], 'ni n\'ouvre de série d\'échecs');

	}

	public function testActivationIsBoundToTheChallengeRead(): void {

		[$eWebhook, $eWebhookDelivery] = $this->createPending();

		$this->assertFalse(WebhookLib::activate($eWebhook, str_repeat('0', 64)), 'un autre jeton que celui de l\'abonnement n\'active rien');
		$this->assertEquals(Webhook::PENDING, $this->getWebhook($eWebhook)['status'], 'l\'abonnement reste en attente');

		// Le défi a changé entre la lecture et l'écriture, comme après un changement d'adresse
		$challenge = str_repeat('a', 64);
		$this->setWebhook($eWebhook, ['challenge' => $challenge]);

		WebhookDeliveryLib::record($this->getDelivery($eWebhookDelivery), $eWebhook, ['error' => NULL, 'code' => 200, 'body' => json_encode(['challenge' => $eWebhook['challenge']]), 'time' => 0.1]);

		$this->assertEquals([Webhook::PENDING, $challenge], [$this->getWebhook($eWebhook)['status'], $this->getWebhook($eWebhook)['challenge']], 'la réponse à un défi remplacé n\'active pas l\'abonnement');

	}

	public function testSubscriptionNoLongerAwaitsTheDelivery(): void {

		$eAccessToken = $this->createKey(self::REFERENCE);
		$input = ['token' => $eAccessToken['id']];

		$cases = [];

		[$eWebhook, $eWebhookDelivery] = $this->createPending($input);
		WebhookLib::delete($eWebhook);
		$cases['le défi d\'un abonnement supprimé'] = [$eWebhookDelivery, NULL];

		foreach([Webhook::ACTIVE, Webhook::PAUSED, Webhook::DISABLED] as $status) {

			[$eWebhook, $eWebhookDelivery] = $this->createPending($input);
			$this->setWebhook($eWebhook, ['status' => $status]);
			$cases['le défi d\'un abonnement '.$status] = [$eWebhookDelivery, $eWebhook];

		}

		[$eWebhook, $eWebhookDelivery] = $this->createPending($input);
		$this->setWebhook($eWebhook, ['challenge' => NULL]);
		$cases['le défi d\'un abonnement sans jeton'] = [$eWebhookDelivery, $eWebhook];

		[$eWebhook, $eWebhookDelivery] = $this->createPending($input);
		$this->setWebhook($eWebhook, ['url' => self::URL_OTHER]);
		$cases['le défi d\'une adresse qui a changé d\'hôte'] = [$eWebhookDelivery, $eWebhook];

		$eWebhook = $this->createWebhook(Webhook::ACTIVE, $input);
		$eWebhookDelivery = $this->createTest($eWebhook);
		$this->setWebhook($eWebhook, ['url' => self::URL_OTHER]);
		$cases['le message d\'essai d\'une adresse qui a changé d\'hôte'] = [$eWebhookDelivery, $eWebhook];

		foreach([Webhook::PENDING, Webhook::PAUSED, Webhook::DISABLED] as $status) {

			$eWebhook = $this->createWebhook($status, $input);
			$cases['le message d\'essai d\'un abonnement '.$status] = [$this->createTest($eWebhook), $eWebhook];

			$eWebhook = $this->createWebhook($status, $input);
			$cases['l\'événement d\'un abonnement '.$status] = [$this->createDelivery($eWebhook, WebhookDelivery::EVENT, ['event' => $this->createEvent()]), $eWebhook];

		}

		foreach($cases as $case => [$eWebhookDelivery, $eWebhook]) {

			$status = ($eWebhook === NULL) ? NULL : $this->getWebhook($eWebhook)['status'];

			$this->assertEquals(NULL, $this->serve($eWebhookDelivery), $case.' finit sa tâche');
			$this->assertClosed($eWebhookDelivery, WebhookDelivery::SKIPPED, WebhookDelivery::SUBSCRIPTION, $case.' est clos sans être parti');
			$this->assertEquals(0, $this->getDelivery($eWebhookDelivery)['tries'], $case.' ne compte aucun essai');

			if($eWebhook !== NULL) {
				$this->assertEquals($status, $this->getWebhook($eWebhook)['status'], $case.' laisse l\'abonnement dans son état');
			}

		}

		$this->assertEquals([[], []], [$this->sent, $this->mails], 'rien n\'est envoyé, ni message ni e-mail');

	}

	public function testKeyThatNoLongerReadsDisablesTheSubscription(): void {

		$keys = [
			'révoquée' => fn(AccessToken $eAccessToken) => AccessToken::model()->whereId($eAccessToken['id'])->update(['revoked' => TRUE]),
			'expirée' => fn(AccessToken $eAccessToken) => AccessToken::model()->whereId($eAccessToken['id'])->update(['expiryDateTime' => '2026-12-01 09:59:59']),
			'supprimée' => fn(AccessToken $eAccessToken) => AccessToken::model()->whereId($eAccessToken['id'])->delete(),
			'passée à une application tierce' => fn(AccessToken $eAccessToken) => AccessToken::model()->whereId($eAccessToken['id'])->update(['client' => $this->createClient(isPersonal: FALSE, isOfficial: FALSE)]),
		];

		foreach($keys as $name => $break) {

			foreach([WebhookDelivery::VERIFY, WebhookDelivery::TEST] as $kind) {

				$case = 'une clé '.$name.', '.$kind;

				$eAccessToken = $this->createKey(self::REFERENCE);

				if($kind === WebhookDelivery::VERIFY) {
					[$eWebhook, $eWebhookDelivery] = $this->createPending(['token' => $eAccessToken['id']]);
				} else {
					$eWebhook = $this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]);
					$eWebhookDelivery = $this->createTest($eWebhook);
				}

				// Écriture directe : la clé tombe après la création de l'abonnement, que build() refuserait sous elle
				$break($eAccessToken);

				$this->mails = [];
				$states = \ModuleModel::getTransactionStates();

				$this->assertEquals(NULL, $this->serve($eWebhookDelivery), $case.' : la tâche finit');
				$this->assertClosed($eWebhookDelivery, WebhookDelivery::FAILED, WebhookDelivery::ACCESS, $case.' : l\'envoi échoue sans partir');

				$eStored = $this->getWebhook($eWebhook);

				$this->assertEquals([Webhook::DISABLED, Webhook::TOKEN], [$eStored['status'], $eStored['disabledReason']], $case.' : l\'abonnement est coupé pour sa clé');
				$this->assertEquals(['admin-'.self::REFERENCE.'@example.org'], array_column($this->mails, 'to'), $case.' : ses administrateurs reçoivent un e-mail');
				$this->assertEquals([$states], $this->mailStates === [] ? [] : [end($this->mailStates)], $case.' : parti après la validation de la coupure');

			}

		}

		$this->assertEquals([], $this->sent, 'aucun message ne part sous une clé tombée');

	}

	public function testReferencesMustAllAgree(): void {

		$cases = [];

		foreach([WebhookDelivery::VERIFY, WebhookDelivery::TEST] as $kind) {

			$create = function() use ($kind): array {

				$eAccessToken = $this->createKey(self::REFERENCE);

				if($kind === WebhookDelivery::VERIFY) {
					[$eWebhook, $eWebhookDelivery] = $this->createPending(['token' => $eAccessToken['id']]);
				} else {
					$eWebhook = $this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]);
					$eWebhookDelivery = $this->createTest($eWebhook);
				}

				return [$eAccessToken, $eWebhook, $eWebhookDelivery];

			};

			[, $eWebhook, $eWebhookDelivery] = $create();
			$cases[$kind.', la tâche d\'une autre structure'] = [$eWebhookDelivery, $eWebhook, self::REFERENCE_OTHER];

			// Écritures directes : aucun geste du produit ne range un envoi, un abonnement ou une clé sous une autre structure
			[, $eWebhook, $eWebhookDelivery] = $create();
			$this->setDelivery($eWebhookDelivery, ['reference' => self::REFERENCE_OTHER]);
			$cases[$kind.', l\'envoi rangé sous une autre structure'] = [$eWebhookDelivery, $eWebhook, self::REFERENCE];

			[, $eWebhook, $eWebhookDelivery] = $create();
			$this->setWebhook($eWebhook, ['reference' => self::REFERENCE_OTHER]);
			$cases[$kind.', l\'abonnement rangé sous une autre structure'] = [$eWebhookDelivery, $eWebhook, self::REFERENCE];

			[$eAccessToken, $eWebhook, $eWebhookDelivery] = $create();
			AccessToken::model()->whereId($eAccessToken['id'])->update(['reference' => self::REFERENCE_OTHER]);
			$cases[$kind.', la clé d\'une autre structure'] = [$eWebhookDelivery, $eWebhook, self::REFERENCE];

		}

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$cases['un événement d\'une autre structure'] = [$this->createDelivery($eWebhook, WebhookDelivery::EVENT, ['event' => $this->createEvent(self::REFERENCE_OTHER)]), $eWebhook, self::REFERENCE];

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookEvent = $this->createEvent();
		$eWebhookDelivery = $this->createDelivery($eWebhook, WebhookDelivery::EVENT, ['event' => $eWebhookEvent]);
		WebhookEvent::model()->whereId($eWebhookEvent['id'])->delete();
		$cases['un événement disparu'] = [$eWebhookDelivery, $eWebhook, self::REFERENCE];

		foreach($cases as $case => [$eWebhookDelivery, $eWebhook, $reference]) {

			$status = $this->getWebhook($eWebhook)['status'];
			$this->warnings = [];

			$this->assertEquals(NULL, $this->serveWithWarnings($eWebhookDelivery, $reference), $case.' : la tâche finit');
			$this->assertClosed($eWebhookDelivery, WebhookDelivery::FAILED, WebhookDelivery::STRUCTURE, $case.' : l\'envoi échoue sans partir');
			$this->assertEquals($status, $this->getWebhook($eWebhook)['status'], $case.' : l\'abonnement garde son état');
			$this->assertEquals(1, count($this->warnings), $case.' : le défaut part une fois au journal');
			$this->assertTrue(str_contains($this->warnings[0] ?? '', 'Webhook delivery #'.$eWebhookDelivery['id'].' '), $case.' : sous le numéro de l\'envoi');
			$this->assertFalse(str_contains($this->warnings[0] ?? '', 'hook') and str_contains($this->warnings[0] ?? '', '93.184'), $case.' : sans son adresse');

		}

		$this->assertEquals([[], []], [$this->sent, $this->mails], 'rien n\'est envoyé, ni message ni e-mail');

	}

	public function testEventWhoseResourceCanNotBeReadIsSkipped(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookDelivery = $this->createDelivery($eWebhook, WebhookDelivery::EVENT, ['event' => $this->createEvent()]);

		$this->assertEquals(NULL, $this->serve($eWebhookDelivery), 'un événement dont aucune route ne lit la ressource finit sa tâche');
		$this->assertClosed($eWebhookDelivery, WebhookDelivery::SKIPPED, WebhookDelivery::ACCESS, 'clos sans être parti');
		$this->assertEquals(Webhook::ACTIVE, $this->getWebhook($eWebhook)['status'], 'l\'abonnement reste actif');
		$this->assertEquals([[], []], [$this->sent, $this->mails], 'rien n\'est envoyé');

	}

	public function testTestMessageCarriesNoData(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookDelivery = $this->createTest($eWebhook, ['createdAt' => '2026-12-01 09:58:00']);

		$this->answers[] = ['error' => NULL, 'code' => 204, 'body' => ''];

		$this->assertEquals(NULL, $this->serve($eWebhookDelivery), 'un message d\'essai reçu finit sa tâche');
		$this->assertEquals(1, count($this->sent), 'après un envoi');
		$this->assertEquals(
			'{"type":"'.WebhookDeliveryLib::TYPE_TEST.'","timestamp":"'.date('c', strtotime('2026-12-01 09:58:00')).'","data":{}}',
			$this->sent[0]['body'],
			'au corps fictif, daté de sa demande, sans donnée de la structure'
		);
		$this->assertClosed($eWebhookDelivery, WebhookDelivery::SUCCESS, NULL, 'clos en succès sur une réponse 204');

		$eStored = $this->getWebhook($eWebhook);

		$this->assertEquals([Webhook::ACTIVE, self::NOW, NULL], [$eStored['status'], $eStored['lastSuccessAt'], $eStored['failingSince']], 'l\'abonnement note son dernier succès');

	}

	/** La file rejoue une tâche dont le consommateur a levé après l'écriture, par exemple sur l'e-mail d'une coupure. */
	public function testClosedDeliveryIsNotSentAgain(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);

		$eWebhookDeliverySuccess = $this->createTest($eWebhook);
		$eWebhookDeliveryFailed = $this->createTest($eWebhook, ['tries' => WebhookDeliveryLib::VERIFY_TRIES - 1]);

		$this->answers = [
			['error' => NULL, 'code' => 200, 'body' => ''],
			['error' => NULL, 'code' => 500, 'body' => ''],
		];

		$this->serve($eWebhookDeliverySuccess);
		$this->serve($eWebhookDeliveryFailed);

		$this->assertEquals(
			[WebhookDelivery::SUCCESS, WebhookDelivery::FAILED, Webhook::ACTIVE, 2],
			[$this->getDelivery($eWebhookDeliverySuccess)['status'], $this->getDelivery($eWebhookDeliveryFailed)['status'], $this->getWebhook($eWebhook)['status'], count($this->sent)],
			'un envoi clos en succès et un autre en échec, vers un abonnement resté actif'
		);

		$this->assertEquals([NULL, NULL], [$this->serve($eWebhookDeliverySuccess), $this->serve($eWebhookDeliveryFailed)], 'leur tâche rejouée finit');
		$this->assertEquals(2, count($this->sent), 'sans que rien reparte');
		$this->assertEquals([1, WebhookDeliveryLib::VERIFY_TRIES], [$this->getDelivery($eWebhookDeliverySuccess)['tries'], $this->getDelivery($eWebhookDeliveryFailed)['tries']], 'ni qu\'un essai soit compté');

	}

	public function testRedirectIsAFailure(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookDelivery = $this->createTest($eWebhook);

		$this->answers[] = ['error' => NULL, 'code' => 302, 'body' => ''];

		$this->assertEquals(1, $this->serve($eWebhookDelivery), 'une redirection reporte l\'envoi');

		$eStored = $this->getDelivery($eWebhookDelivery);

		$this->assertEquals([WebhookDelivery::PENDING, 302, NULL], [$eStored['status'], $eStored['code'], $eStored['error']], 'comme un échec, sous son code');
		$this->assertEquals(self::NOW, $this->getWebhook($eWebhook)['failingSince'], 'qui ouvre la série d\'échecs');

	}

	public function testPostponedSubscriptionSendsNothing(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookDelivery = $this->createTest($eWebhook);

		$this->setWebhook($eWebhook, ['postponedUntil' => '2026-12-01 10:12:01']);

		$this->assertEquals(13, $this->serve($eWebhookDelivery), 'un abonnement mis à l\'écart reporte la tâche jusqu\'à la fin de l\'écart');
		$this->assertEquals([0, WebhookDelivery::PENDING, []], [$this->getDelivery($eWebhookDelivery)['tries'], $this->getDelivery($eWebhookDelivery)['status'], $this->sent], 'sans essai compté ni envoi');

		$this->setWebhook($eWebhook, ['postponedUntil' => '2026-12-01 10:00:00']);

		$this->assertEquals(NULL, $this->serve($eWebhookDelivery), 'l\'écart passé, l\'envoi part');
		$this->assertEquals(1, count($this->sent), 'une fois');

	}

	public function testRateLimit(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookOther = $this->createWebhook(Webhook::ACTIVE);

		for($count = 0; $count < ApiSetting::WEBHOOK_RATE_LIMIT_MINUTE - 1; $count++) {
			$this->createTest($eWebhook, ['status' => WebhookDelivery::SUCCESS, 'tries' => 1, 'sentAt' => '2026-12-01 09:59:30', 'nextTryAt' => NULL]);
		}

		// Parti il y a plus d'une minute, et parti vers un autre abonnement
		$this->createTest($eWebhook, ['status' => WebhookDelivery::SUCCESS, 'tries' => 1, 'sentAt' => '2026-12-01 09:58:59', 'nextTryAt' => NULL]);
		$this->createTest($eWebhookOther, ['status' => WebhookDelivery::SUCCESS, 'tries' => 1, 'sentAt' => '2026-12-01 09:59:30', 'nextTryAt' => NULL]);

		$eWebhookDelivery = $this->createTest($eWebhook);
		$eWebhookDeliveryNext = $this->createTest($eWebhook);

		$this->assertEquals(NULL, $this->serve($eWebhookDelivery), 'le dernier envoi de la minute part');
		$this->assertEquals(1, count($this->sent), 'une fois');

		$this->assertEquals(1, $this->serve($eWebhookDeliveryNext), 'le suivant est reporté d\'une minute');
		$this->assertEquals([0, WebhookDelivery::PENDING, 1], [$this->getDelivery($eWebhookDeliveryNext)['tries'], $this->getDelivery($eWebhookDeliveryNext)['status'], count($this->sent)], 'sans essai compté ni envoi');

	}

	public function testTimeoutsSetTheSubscriptionAside(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);

		$timeout = ['error' => CURLE_OPERATION_TIMEDOUT, 'code' => 0, 'body' => ''];

		for($count = 1; $count <= ApiSetting::WEBHOOK_TIMEOUTS; $count++) {

			$eWebhookDelivery = $this->createTest($eWebhook);
			$this->answers = [$timeout];

			$this->assertEquals(1, $this->serve($eWebhookDelivery), 'le délai dépassé '.$count.' reporte l\'envoi');

			$eStored = $this->getDelivery($eWebhookDelivery);

			$this->assertEquals([WebhookDelivery::TIMEOUT, NULL, self::NOW], [$eStored['error'], $eStored['code'], $eStored['sentAt']], 'sous la classe du délai dépassé, sans code');

			$eStoredWebhook = $this->getWebhook($eWebhook);

			$this->assertEquals(
				[$count, ($count === ApiSetting::WEBHOOK_TIMEOUTS) ? '2026-12-01 10:30:00' : NULL],
				[$eStoredWebhook['timeouts'], $eStoredWebhook['postponedUntil']],
				'l\'abonnement compte '.$count.' délai(s) dépassé(s) de suite'
			);

		}

		$sent = count($this->sent);
		$eWebhookDelivery = $this->createTest($eWebhook);

		$this->assertEquals(30, $this->serve($eWebhookDelivery), 'après trois délais dépassés de suite, rien ne part pendant trente minutes');
		$this->assertEquals($sent, count($this->sent), 'aucune connexion');

		$this->setClock('2026-12-01 10:31:00');
		$this->answers = [$timeout];

		$this->serve($eWebhookDelivery);

		$eStoredWebhook = $this->getWebhook($eWebhook);

		$this->assertEquals([ApiSetting::WEBHOOK_TIMEOUTS, '2026-12-01 11:01:00'], [$eStoredWebhook['timeouts'], $eStoredWebhook['postponedUntil']], 'un délai dépassé de plus repousse d\'autant, le compte restant au seuil');

		$this->setClock('2026-12-01 11:02:00');
		$this->answers = [['error' => NULL, 'code' => 500, 'body' => '']];

		$this->serve($this->createTest($eWebhook));

		$this->assertEquals(0, $this->getWebhook($eWebhook)['timeouts'], 'une réponse, même de refus, remet le compte à zéro');

		$eWebhookPaused = $this->createWebhook(Webhook::PAUSED);
		WebhookLib::recordTimeout($eWebhookPaused);

		$this->assertEquals(0, $this->getWebhook($eWebhookPaused)['timeouts'], 'un abonnement suspendu ne compte pas un délai dépassé');

	}

	public function testErrorClasses(): void {

		$this->assertEquals(WebhookDelivery::TIMEOUT, WebhookDeliveryLib::getCurlError(28), 'curl 28 est un délai dépassé');

		foreach([35, 53, 54, 58, 59, 60, 77, 90, 51, 66, 80, 82, 83, 91] as $error) {
			$this->assertEquals(WebhookDelivery::TLS, WebhookDeliveryLib::getCurlError($error), 'curl '.$error.' est un défaut de TLS');
		}

		foreach([1, 6, 7, 18, 52, 56] as $error) {
			$this->assertEquals(WebhookDelivery::CONNECT, WebhookDeliveryLib::getCurlError($error), 'curl '.$error.' est un défaut de connexion');
		}

		$this->assertEquals(WebhookDelivery::ADDRESS, WebhookDeliveryLib::getResolveError(FALSE, 5.0), 'une adresse refusée');
		$this->assertEquals(WebhookDelivery::DNS, WebhookDeliveryLib::getResolveError(TRUE, 2.9), 'un nom qui ne se résout pas');
		$this->assertEquals(WebhookDelivery::TIMEOUT, WebhookDeliveryLib::getResolveError(TRUE, 3.0), 'un nom qui ne se résout pas, après le temps d\'une connexion');

		$message = ['url' => 'https://127.0.0.1/hook', 'headers' => [], 'body' => '{}'];

		$response = WebhookDeliveryLib::send($message);

		$this->assertEquals([WebhookDelivery::ADDRESS, NULL, ''], [$response['error'], $response['code'], $response['body']], 'une adresse de la machine est refusée');

		$response = WebhookDeliveryLib::send(['url' => 'https://'.self::IP_HOST.'/hook'] + $message);

		$this->assertEquals(WebhookDelivery::ADDRESS, $response['error'], 'l\'hôte du produit aussi');

		$this->answers = [['error' => CURLE_COULDNT_CONNECT, 'code' => 0, 'body' => '']];

		$response = WebhookDeliveryLib::send(['url' => self::URL] + $message);

		$this->assertEquals([WebhookDelivery::CONNECT, NULL], [$response['error'], $response['code']], 'une connexion refusée sort sans code');

		$this->setSealed(TRUE);
		WebhookDeliveryLib::setTransport(WebhookDeliveryLib::setTransport(NULL));

		$response = WebhookDeliveryLib::send(['url' => self::URL] + $message);

		$this->assertEquals(WebhookDelivery::ADDRESS, $response['error'], 'une installation scellée n\'envoie à aucune adresse');
		$this->assertEquals(1, count($this->sent), 'seule l\'adresse publique a vu une connexion');

	}

	public function testUnreadableSecretSendsNothingAndBlamesNoAddress(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookDelivery = $this->createTest($eWebhook);

		// Écriture directe : un chiffré que le résolveur du décor ne lit pas, comme après un changement de passe
		$this->setWebhook($eWebhook, ['secret' => 'illisible', 'failingSince' => '2026-11-20 10:00:00']);

		foreach([1, 2] as $try) {

			$this->warnings = [];

			$this->assertTrue($this->serveWithWarnings($eWebhookDelivery) !== NULL, 'un secret illisible reporte l\'essai '.$try);

			$eStored = $this->getDelivery($eWebhookDelivery);

			$this->assertEquals([WebhookDelivery::PENDING, $try, WebhookDelivery::SECRET, NULL, NULL], [$eStored['status'], $eStored['tries'], $eStored['error'], $eStored['sentAt'], $eStored['time']], 'qui compte sans être parti');
			$this->assertEquals(1, count($this->warnings), 'et part une fois au journal');
			$this->assertFalse(str_contains($this->warnings[0] ?? '', '93.184') or str_contains($this->warnings[0] ?? '', 'illisible'), 'sans adresse ni secret');

		}

		$this->assertEquals(NULL, $this->serveWithWarnings($eWebhookDelivery), 'le dernier essai finit la tâche');
		$this->assertClosed($eWebhookDelivery, WebhookDelivery::FAILED, WebhookDelivery::SECRET, 'et clôt l\'envoi sous la classe du secret');

		$eStoredWebhook = $this->getWebhook($eWebhook);

		$this->assertEquals([Webhook::ACTIVE, '2026-11-20 10:00:00'], [$eStoredWebhook['status'], $eStoredWebhook['failingSince']], 'l\'abonnement n\'est pas coupé, même après cinq jours d\'échecs');
		$this->assertEquals([[], []], [$this->sent, $this->mails], 'rien n\'est envoyé, ni message ni e-mail');

		$eWebhookFresh = $this->createWebhook(Webhook::ACTIVE);
		$this->setWebhook($eWebhookFresh, ['secret' => 'illisible']);

		$this->serveWithWarnings($this->createTest($eWebhookFresh));

		$this->assertEquals(NULL, $this->getWebhook($eWebhookFresh)['failingSince'], 'un secret illisible n\'ouvre pas de série d\'échecs');
		$this->assertEquals(2, WebhookDeliveryLib::getUnreadable()->find(fn(WebhookDelivery $e) => $e['reference'] === self::REFERENCE)->count(), 'le contrôle d\'intégrité nomme les deux envois non signés');

	}

	public function testFailureSeries(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$failure = ['code' => 500];

		$eWebhookDelivery = $this->createTest($eWebhook);

		$this->record($eWebhookDelivery, $failure);

		$this->assertEquals(self::NOW, $this->getWebhook($eWebhook)['failingSince'], 'le premier échec ouvre la série');

		$this->setClock('2026-12-01 11:00:00');
		$this->record($eWebhookDelivery, $failure);

		$this->assertEquals(self::NOW, $this->getWebhook($eWebhook)['failingSince'], 'le suivant n\'en change pas la date');

		$this->record($this->createTest($eWebhook), ['code' => 200]);

		$eStored = $this->getWebhook($eWebhook);

		$this->assertEquals([NULL, '2026-12-01 11:00:00'], [$eStored['failingSince'], $eStored['lastSuccessAt']], 'un succès ferme la série');

	}

	public function testFailureDisablesAfterFiveDaysOnTheClosingTry(): void {

		$this->assertEquals(5, ApiSetting::WEBHOOK_FAILURE_DAYS, 'les dates du cas sont écrites pour cinq jours');

		$failure = ['code' => 500];

		// La série a commencé il y a cinq jours : seul l'essai qui clôt un envoi coupe
		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$this->setWebhook($eWebhook, ['failingSince' => '2026-11-26 10:00:00']);

		$eWebhookDelivery = $this->createTest($eWebhook);

		$this->record($eWebhookDelivery, $failure);
		$this->record($eWebhookDelivery, $failure);

		$this->assertEquals([Webhook::ACTIVE, []], [$this->getWebhook($eWebhook)['status'], $this->mails], 'un essai qui ne clôt pas l\'envoi ne coupe pas');

		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals(NULL, $this->record($eWebhookDelivery, $failure), 'le dernier essai clôt l\'envoi');

		$eStored = $this->getWebhook($eWebhook);

		$this->assertEquals([Webhook::DISABLED, Webhook::FAILURE], [$eStored['status'], $eStored['disabledReason']], 'et coupe l\'abonnement pour échec continu');
		$this->assertEquals(1, count($this->mails), 'avec un e-mail');
		$this->assertEquals([$states], $this->mailStates, 'parti après la validation de la coupure');

		// Un jour de moins
		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$this->setWebhook($eWebhook, ['failingSince' => '2026-11-26 10:00:01']);

		$eWebhookDelivery = $this->createTest($eWebhook, ['tries' => WebhookDeliveryLib::VERIFY_TRIES - 1]);

		$this->assertEquals(NULL, $this->record($eWebhookDelivery, $failure), 'un envoi clos en échec');
		$this->assertEquals(Webhook::ACTIVE, $this->getWebhook($eWebhook)['status'], 'ne coupe pas une série de moins de cinq jours');

		// Un abonnement suspendu depuis
		$eWebhook = $this->createWebhook(Webhook::PAUSED);
		$this->setWebhook($eWebhook, ['failingSince' => '2026-11-20 10:00:00']);

		$eWebhookDelivery = $this->createTest($eWebhook, ['tries' => WebhookDeliveryLib::VERIFY_TRIES - 1]);

		$this->record($eWebhookDelivery, $failure);

		$this->assertEquals(Webhook::PAUSED, $this->getWebhook($eWebhook)['status'], 'ni un abonnement suspendu');

		// Un événement à son huitième essai
		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$this->setWebhook($eWebhook, ['failingSince' => '2026-11-20 10:00:00']);

		$eWebhookDelivery = $this->createDelivery($eWebhook, WebhookDelivery::EVENT, ['event' => $this->createEvent(), 'tries' => WebhookDeliveryLib::TRIES - 1]);

		$this->record($eWebhookDelivery, ['error' => WebhookDelivery::CONNECT]);

		$this->assertEquals([Webhook::DISABLED, Webhook::FAILURE], [$this->getWebhook($eWebhook)['status'], $this->getWebhook($eWebhook)['disabledReason']], 'un événement clos sur une connexion refusée coupe de même');
		$this->assertEquals(2, count($this->mails), 'avec son e-mail');

	}

	public function testGoneDisablesAtOnce(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookDelivery = $this->createTest($eWebhook);

		$this->answers[] = ['error' => NULL, 'code' => 410, 'body' => 'https://example.org/secret-path'];

		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals(NULL, $this->serve($eWebhookDelivery), 'une réponse 410 finit la tâche au premier essai');

		$eStored = $this->getDelivery($eWebhookDelivery);

		$this->assertEquals([WebhookDelivery::FAILED, 1, 410, NULL, NULL], [$eStored['status'], $eStored['tries'], $eStored['code'], $eStored['error'], $eStored['nextTryAt']], 'l\'envoi est clos en échec sous son code');

		$eStoredWebhook = $this->getWebhook($eWebhook);

		$this->assertEquals([Webhook::DISABLED, Webhook::GONE], [$eStoredWebhook['status'], $eStoredWebhook['disabledReason']], 'et l\'abonnement coupé');
		$this->assertEquals(1, count($this->mails), 'ses administrateurs reçoivent un e-mail');
		$this->assertEquals([$states], $this->mailStates, 'parti après la validation de la coupure');

		$mail = json_encode($this->mails[0], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		$this->assertTrue(str_contains($mail, self::HOST), 'qui nomme l\'hôte de l\'abonnement');
		$this->assertFalse(str_contains($mail, '/hook') or str_contains($mail, 'https://'.self::HOST) or str_contains($mail, 'secret-path'), 'sans son adresse entière ni la réponse reçue');

		[$eWebhookPending, $eWebhookDelivery] = $this->createPending();

		$this->answers[] = ['error' => NULL, 'code' => 410, 'body' => ''];
		$this->serve($eWebhookDelivery);

		$this->assertEquals([Webhook::DISABLED, Webhook::GONE], [$this->getWebhook($eWebhookPending)['status'], $this->getWebhook($eWebhookPending)['disabledReason']], 'un défi qui reçoit 410 coupe aussi l\'abonnement en attente');

		$this->assertFalse(WebhookLib::disable($eWebhookPending, Webhook::TOKEN), 'un abonnement déjà coupé ne l\'est pas une seconde fois');
		$this->assertEquals(Webhook::GONE, $this->getWebhook($eWebhookPending)['disabledReason'], 'et garde sa raison');

	}

	public function testPreviousSecretSignsUntilItsEnd(): void {

		$e = $this->build();
		$secret = WebhookLib::issue($e);

		$this->setWebhook($e, ['status' => Webhook::ACTIVE, 'challenge' => NULL]);

		$secretNew = WebhookLib::rotate(WebhookLib::getById($e['id']));

		$this->setClock('2026-12-02 09:59:59');

		$eWebhookDelivery = $this->createTest($e, ['nextTryAt' => '2026-12-02 09:59:59']);
		$this->serve($eWebhookDelivery);

		$this->assertEquals(
			WebhookSignatureLib::getHeaders($eWebhookDelivery['messageId'], strtotime('2026-12-02 09:59:59'), $this->sent[0]['body'], $secretNew, $secret)['webhook-signature'],
			$this->sent[0]['headers']['webhook-signature'],
			'jusqu\'à la fin de la rotation, le message porte les deux signatures'
		);
		$this->assertEquals(2, count(explode(' ', $this->sent[0]['headers']['webhook-signature'])), 'celle du secret neuf et celle du précédent');

		$this->setClock('2026-12-02 10:00:00');

		$eWebhookDelivery = $this->createTest($e, ['nextTryAt' => '2026-12-02 10:00:00']);
		$this->serve($eWebhookDelivery);

		$this->assertTrue($this->getWebhook($e)['secretPrevious'] !== NULL, 'la purge n\'a pas encore vidé le secret précédent');
		$this->assertEquals(
			WebhookSignatureLib::getHeaders($eWebhookDelivery['messageId'], strtotime('2026-12-02 10:00:00'), $this->sent[1]['body'], $secretNew)['webhook-signature'],
			$this->sent[1]['headers']['webhook-signature'],
			'la rotation finie, le secret précédent ne signe plus'
		);

	}

	public function testOverdueDeliveriesAreNamed(): void {

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);

		$eOrphan = $this->createTest($eWebhook, ['nextTryAt' => '2026-11-30 09:59:59']);
		$eStuck = $this->createTest($eWebhook, ['nextTryAt' => '2026-11-30 09:59:59']);
		$eRecent = $this->createTest($eWebhook, ['nextTryAt' => '2026-11-30 10:00:00']);
		$eClosed = $this->createTest($eWebhook, ['nextTryAt' => '2026-11-30 09:59:59', 'status' => WebhookDelivery::FAILED]);

		\queue\QueueLib::push(self::REFERENCE, WebhookDeliveryLib::ACTION, $eStuck['id']);

		$mine = fn(\Collection $cWebhookDelivery): array => array_values(array_intersect($cWebhookDelivery->getIds(), [$eOrphan['id'], $eStuck['id'], $eRecent['id'], $eClosed['id']]));

		$this->assertEquals([$eOrphan['id']], $mine(WebhookDeliveryLib::getOrphans()), 'un envoi dû depuis plus d\'un jour et sans tâche est nommé perdu');
		$this->assertEquals([$eStuck['id']], $mine(WebhookDeliveryLib::getStuck()), 'le même avec sa tâche est nommé en retard');

	}

}
?>
