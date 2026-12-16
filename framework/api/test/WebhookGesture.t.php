<?php
namespace api;

/**
 * Les gestes de l'écran des abonnements : relancer la vérification, réactiver, suspendre, reprendre,
 * renvoyer un envoi, et ce que l'écran lit. Chaque geste ne vaut que dans l'état d'où il part, porté par
 * sa requête, et ceux qui tirent un défi ou un renvoi comptent au plafond horaire de la structure.
 *
 * Lancement : dev/test package=api file=WebhookGesture
 */
class WebhookGestureTest extends WebhookFixtureTest {

	const TYPES = ['api.test.gesture.created'];

	const NOW = '2026-12-01 10:00:00';

	public function testIssueDatesTheStatus(): void {

		$this->setClock(self::NOW);

		$e = $this->build();
		WebhookLib::issue($e);

		$this->assertEquals([Webhook::PENDING, self::NOW], $this->read($e, ['status', 'statusAt']), 'la création date l\'état en attente');

		$this->setClock('2026-12-01 10:05:00');
		WebhookLib::activate($e, $e['challenge']);

		$this->assertEquals([Webhook::ACTIVE, '2026-12-01 10:05:00'], $this->read($e, ['status', 'statusAt']), 'l\'activation aussi');

		$this->setClock('2026-12-01 10:10:00');
		WebhookLib::disable($e, Webhook::GONE);

		$this->assertEquals([Webhook::DISABLED, '2026-12-01 10:10:00'], $this->read($e, ['status', 'statusAt']), 'et la coupure');

	}

	public function testVerify(): void {

		$this->setClock(self::NOW);

		$e = $this->createWebhook();
		$eStored = WebhookLib::getById($e['id']);

		$this->createDelivery($e, WebhookDelivery::VERIFY, ['status' => WebhookDelivery::FAILED, 'host' => '93.184.215.14', 'createdAt' => '2026-12-01 08:00:00']);

		$fw = new \FailWatch();

		$this->assertTrue(WebhookLib::verify($this->load($e)), 'un abonnement en attente dont le défi a échoué relance sa vérification');
		$this->assertTrue($fw->ok(), 'sans fail : '.$fw);

		$eVerified = WebhookLib::getById($e['id']);

		$this->assertDiffer($eStored['challenge'], $eVerified['challenge'], 'avec un jeton neuf');
		$this->assertEquals($eStored['secret'], $eVerified['secret'], 'sans changer le secret');
		$this->assertEquals(Webhook::PENDING, $eVerified['status'], 'toujours en attente');

		$eWebhookDelivery = WebhookDelivery::model()
			->select(['id', 'status', 'host'])
			->whereWebhook($e)
			->whereKind(WebhookDelivery::VERIFY)
			->whereStatus(WebhookDelivery::PENDING)
			->get();

		$this->assertEquals('93.184.215.14', $eWebhookDelivery['host'], 'un défi part, sous l\'hôte de l\'adresse');
		$this->assertEquals(1, \queue\TaskLib::getByElements(self::REFERENCE, WebhookDeliveryLib::ACTION, [$eWebhookDelivery['id']])->count(), 'avec sa tâche');

		$fw = new \FailWatch();

		$this->assertFalse(WebhookLib::verify($this->load($e)), 'tant que ce défi attend, la vérification ne se relance pas une seconde fois');
		$this->assertTrue($fw->has('Webhook::changed'), 'l\'écran demande de recharger la page : '.$fw);
		$this->assertEquals(2, $this->countDeliveries(self::REFERENCE, WebhookDelivery::VERIFY), 'sans défi de plus');

		$eActive = $this->createWebhook(Webhook::ACTIVE);
		$fw = new \FailWatch();

		$this->assertFalse(WebhookLib::verify($this->load($eActive)), 'un abonnement actif n\'a pas de vérification à relancer');
		$this->assertTrue($fw->has('Webhook::changed'), 'même refus : '.$fw);

	}

	public function testVerifyCountsTheHourlyLimit(): void {

		$this->setClock(self::NOW);

		$e = $this->createWebhook();

		foreach(range(1, ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR) as $count) {
			$this->createDelivery($e, WebhookDelivery::VERIFY, ['status' => WebhookDelivery::FAILED, 'host' => '93.184.215.14', 'createdAt' => '2026-12-01 09:30:00']);
		}

		$fw = new \FailWatch();

		$this->assertFalse(WebhookLib::verify($this->load($e)), 'le plafond horaire atteint, la vérification ne se relance pas');
		$this->assertTrue($fw->has('Webhook::challengeLimit'), 'par le fail du plafond : '.$fw);

		$this->setSealed(TRUE);
		$fw = new \FailWatch();

		$this->assertFalse(WebhookLib::verify($this->load($e)), 'une installation scellée ne relance rien');
		$this->assertTrue($fw->has('Webhook::sealed'), 'et le dit : '.$fw);

	}

	/**
	 * Une installation scellée n'appelle personne : l'essai, la reprise et le changement de secret y sont refusés
	 * sans rien écrire.
	 */
	public function testSealedGestures(): void {

		$this->setClock(self::NOW);

		$e = $this->createWebhook(Webhook::ACTIVE);
		$eStored = WebhookLib::getById($e['id']);

		$this->setSealed(TRUE);

		$fw = new \FailWatch();
		$this->assertFalse(WebhookDeliveryLib::createTest($this->load($e)), 'aucun essai ne part');
		$this->assertTrue($fw->has('Webhook::sealed'), 'et l\'écran le dit : '.$fw);
		$this->assertEquals(0, $this->countDeliveries(self::REFERENCE, WebhookDelivery::TEST), 'aucun envoi écrit');

		$fw = new \FailWatch();
		$this->assertEquals(NULL, WebhookLib::rotate($this->load($e)), 'le secret ne change pas');
		$this->assertTrue($fw->has('Webhook::sealed'), 'pour la même raison : '.$fw);
		$this->assertEquals($eStored['secret'], WebhookLib::getById($e['id'])['secret'], 'le secret en base reste le même');

		$this->setSealed(FALSE);
		$this->assertTrue(WebhookLib::pause($this->load($e)), 'contrôle : l\'abonnement se suspend');
		$this->setSealed(TRUE);

		$fw = new \FailWatch();
		$this->assertFalse(WebhookLib::resume($this->load($e)), 'un abonnement suspendu ne reprend pas');
		$this->assertTrue($fw->has('Webhook::sealed'), 'et l\'écran le dit : '.$fw);
		$this->assertEquals(Webhook::PAUSED, WebhookLib::getById($e['id'])['status'], 'il reste suspendu');

	}

	public function testEnable(): void {

		$this->setClock(self::NOW);

		$e = $this->createWebhook(Webhook::ACTIVE);

		// Écriture directe : le décor veut un abonnement coupé pour échec, avec sa série et sa mise à l'écart
		Webhook::model()->whereId($e['id'])->update(['status' => Webhook::DISABLED, 'disabledReason' => Webhook::FAILURE, 'failingSince' => '2026-11-20 10:00:00', 'timeouts' => 3, 'postponedUntil' => '2026-12-01 10:30:00']);

		$eStored = WebhookLib::getById($e['id']);

		$fw = new \FailWatch();

		$this->assertTrue(WebhookLib::enable($this->load($e)), 'un abonnement coupé se réactive');
		$this->assertTrue($fw->ok(), 'sans fail : '.$fw);

		$eEnabled = WebhookLib::getById($e['id']);

		$this->assertEquals(
			[Webhook::PENDING, self::NOW, NULL, NULL, 0, NULL],
			[$eEnabled['status'], $eEnabled['statusAt'], $eEnabled['disabledReason'], $eEnabled['failingSince'], $eEnabled['timeouts'], $eEnabled['postponedUntil']],
			'il repart en attente, daté, sans raison de coupure ni série d\'échecs'
		);
		$this->assertTrue($eEnabled['challenge'] !== NULL, 'avec un jeton neuf');
		$this->assertEquals($eStored['secret'], $eEnabled['secret'], 'et le même secret');
		$this->assertEquals(1, $this->countDeliveries(self::REFERENCE, WebhookDelivery::VERIFY), 'son défi part');

		$fw = new \FailWatch();

		$this->assertFalse(WebhookLib::enable($this->load($e)), 'un abonnement qui n\'est plus coupé ne se réactive pas');
		$this->assertTrue($fw->has('Webhook::changed'), 'l\'écran demande de recharger la page : '.$fw);

	}

	/**
	 * La clé que l'abonnement réactivé portera est rejugée dans la transaction : une clé tombée entre
	 * l'écran et le geste, ou celle d'une autre structure, ne relit rien pour lui.
	 */
	public function testEnableJudgesTheToken(): void {

		$this->setClock(self::NOW);

		$eAccessToken = $this->createKey(self::REFERENCE);

		$e = $this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]);
		WebhookLib::disable($e, Webhook::TOKEN);

		// Écriture directe : la clé tombe après la construction de l'élément, que `build()` a déjà jugé
		AccessToken::model()->whereId($eAccessToken['id'])->update(['revoked' => TRUE]);

		$fw = new \FailWatch();

		$this->assertFalse(WebhookLib::enable($this->load($e)), 'sous sa clé révoquée, l\'abonnement ne se réactive pas');
		$this->assertTrue($fw->has('Webhook::token.check'), 'le refus est celui du champ de la clé : '.$fw);
		$this->assertEquals(Webhook::DISABLED, WebhookLib::getById($e['id'])['status'], 'il reste coupé');

		$eOther = $this->createKey(self::REFERENCE_OTHER);

		$eWebhook = $this->load($e);
		$eWebhook['token'] = $eOther;

		$fw = new \FailWatch();

		$this->assertFalse(WebhookLib::enable($eWebhook), 'ni sous la clé d\'une autre structure');
		$this->assertTrue($fw->has('Webhook::token.check'), 'même refus : '.$fw);

		$eNew = $this->createKey(self::REFERENCE);

		$eWebhook = $this->load($e);
		$eWebhook['token'] = $eNew;

		$fw = new \FailWatch();

		$this->assertTrue(WebhookLib::enable($eWebhook), 'une autre clé de la structure le réactive');
		$this->assertEquals($eNew['id'], WebhookLib::getById($e['id'])['token']['id'], 'et il la porte désormais');

	}

	/**
	 * Un abonnement coupé pour sa clé ne repart pas sous elle, même redevenue valable : la raison de la
	 * coupure est relue sous le verrou, quoi que l'élément de l'appelant en dise.
	 */
	public function testEnableRefusesTheTokenThatCutIt(): void {

		$this->setClock(self::NOW);

		$eAccessToken = $this->createKey(self::REFERENCE);

		$e = $this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]);
		WebhookLib::disable($e, Webhook::TOKEN);

		$fw = new \FailWatch();

		$this->assertFalse(WebhookLib::enable($this->load($e)), 'coupé pour sa clé, l\'abonnement ne repart pas sous elle, encore valable');
		$this->assertTrue($fw->has('Webhook::token.check'), 'le refus est celui du champ de la clé : '.$fw);
		$this->assertEquals(Webhook::DISABLED, WebhookLib::getById($e['id'])['status'], 'il reste coupé');

		// Écriture directe : le décor veut la même clé sous une coupure pour échecs, que le geste ne refuse pas
		Webhook::model()->whereId($e['id'])->update(['disabledReason' => Webhook::FAILURE]);

		$fw = new \FailWatch();

		$this->assertTrue(WebhookLib::enable($this->load($e)), 'coupé pour ses échecs, il repart sous sa clé');
		$this->assertTrue($fw->ok(), 'sans fail : '.$fw);

	}

	/**
	 * La réactivation sous une autre clé ne construit que la clé : l'étape `token.scope` lit les types et la
	 * version de l'abonnement chargé.
	 */
	public function testEnableBuildsTheTokenAgainstTheTypes(): void {

		$e = $this->createWebhook(Webhook::ACTIVE);
		WebhookLib::disable($e, Webhook::TOKEN);

		$eWebhook = WebhookLib::getById($e['id'], Webhook::getSelectionScreen());

		$fw = new \FailWatch();
		$eWebhook->build(['token'], ['token' => $this->createKey(self::REFERENCE, ['scopes' => []])['id']]);
		$this->assertTrue($fw->has('Webhook::token.scope'), 'une clé qui ne relit pas les types souscrits est refusée : '.$fw);

		$eWebhook = WebhookLib::getById($e['id'], Webhook::getSelectionScreen());
		$eNew = $this->createKey(self::REFERENCE);

		$fw = new \FailWatch();
		$eWebhook->build(['token'], ['token' => $eNew['id']]);
		$this->assertTrue($fw->ok(), 'une clé qui les relit passe : '.$fw);
		$this->assertEquals($eNew['id'], $eWebhook['token']['id'], 'et l\'élément la porte');

		// Sans les types de l'abonnement, l'étape refuse plutôt que de laisser passer
		$fw = new \FailWatch();
		new Webhook(['reference' => self::REFERENCE])->build(['token'], ['token' => $this->createKey(self::REFERENCE)['id']]);
		$this->assertTrue($fw->has('Webhook::types.empty'), 'une clé se refuse sur un élément sans types : '.$fw);

		// Un abonnement enregistré se rejuge sous sa version : chargé sans elle, l'étape lève plutôt que de
		// prendre la dernière
		try {
			new Webhook(['id' => $e['id'], 'reference' => self::REFERENCE, 'types' => $eWebhook['types']])->build(['token'], ['token' => $this->createKey(self::REFERENCE)['id']]);
			$this->assertFail('un abonnement enregistré, chargé sans sa version, est jugé sous la dernière');
		} catch(\ElementException) {
			$this->assertPass();
		}

	}

	public function testPauseAndResume(): void {

		$this->setClock(self::NOW);

		$e = $this->createWebhook(Webhook::ACTIVE);

		$fw = new \FailWatch();

		$this->assertTrue(WebhookLib::pause($this->load($e)), 'un abonnement actif se suspend');
		$this->assertEquals([Webhook::PAUSED, self::NOW], $this->read($e, ['status', 'statusAt']), 'daté');

		$this->assertFalse(WebhookLib::pause($this->load($e)), 'une seconde fois, non');
		$this->assertTrue($fw->has('Webhook::changed'), 'l\'écran demande de recharger la page : '.$fw);

		// Écriture directe : le décor veut une série d'échecs et une mise à l'écart d'avant la suspension
		Webhook::model()->whereId($e['id'])->update(['failingSince' => '2026-11-30 10:00:00', 'timeouts' => 3, 'postponedUntil' => '2026-12-01 10:30:00']);

		$this->setClock('2026-12-01 11:00:00');
		$fw = new \FailWatch();

		$this->assertTrue(WebhookLib::resume($this->load($e)), 'un abonnement suspendu reprend');
		$this->assertTrue($fw->ok(), 'sans fail : '.$fw);
		$this->assertEquals(
			[Webhook::ACTIVE, '2026-12-01 11:00:00', NULL, 0, NULL],
			$this->read($e, ['status', 'statusAt', 'failingSince', 'timeouts', 'postponedUntil']),
			'daté, la série d\'échecs et la mise à l\'écart d\'avant la suspension effacées'
		);

		$fw = new \FailWatch();

		$this->assertFalse(WebhookLib::resume($this->load($e)), 'un abonnement actif ne reprend pas');
		$this->assertTrue($fw->has('Webhook::changed'), 'même refus : '.$fw);

	}

	public function testResend(): void {

		$this->setClock(self::NOW);

		$e = $this->createWebhook(Webhook::ACTIVE);

		$eWebhookDelivery = $this->createDelivery($e, WebhookDelivery::EVENT, ['status' => WebhookDelivery::FAILED, 'tries' => WebhookDeliveryLib::TRIES, 'code' => 500, 'time' => 1.25, 'error' => WebhookDelivery::TIMEOUT, 'createdAt' => '2026-11-30 10:00:00']);
		$eWebhookDeliveryRead = WebhookDeliveryLib::getByIdAndReference($eWebhookDelivery['id'], self::REFERENCE);

		$this->assertTrue($eWebhookDeliveryRead->acceptResend(), 'un envoi d\'événement en échec se renvoie');

		$fw = new \FailWatch();

		$this->assertTrue(WebhookDeliveryLib::resend($eWebhookDeliveryRead), 'le renvoi passe');
		$this->assertTrue($fw->ok(), 'sans fail : '.$fw);

		$eResent = WebhookDelivery::model()
			->select(['status', 'tries', 'nextTryAt', 'resentAt', 'code', 'time', 'error'])
			->whereId($eWebhookDelivery['id'])
			->get();

		$this->assertEquals([WebhookDelivery::PENDING, 0, self::NOW, self::NOW], [$eResent['status'], $eResent['tries'], $eResent['nextTryAt'], $eResent['resentAt']], 'il repart pour tous ses essais, tout de suite, daté');
		$this->assertEquals([NULL, NULL, NULL], [$eResent['code'], $eResent['time'], $eResent['error']], 'sans la réponse du dernier essai');
		$this->assertEquals(1, \queue\TaskLib::getByElements(self::REFERENCE, WebhookDeliveryLib::ACTION, [$eWebhookDelivery['id']])->count(), 'avec sa tâche');
		$this->assertEquals(1, WebhookDeliveryLib::countChallengesByReference(self::REFERENCE), 'et compte au plafond horaire de la structure');

		// Écriture directe : l'envoi renvoyé échoue de nouveau dans l'heure, sans jouer ses essais
		WebhookDelivery::model()->whereId($eWebhookDelivery['id'])->update(['status' => WebhookDelivery::FAILED]);

		$eWebhookDeliveryRead = WebhookDeliveryLib::getByIdAndReference($eWebhookDelivery['id'], self::REFERENCE);

		$this->assertFalse($eWebhookDeliveryRead->acceptResend(), 'dans l\'heure de son renvoi, l\'écran ne le propose plus');

		$fw = new \FailWatch();

		$this->assertFalse(WebhookDeliveryLib::resend($eWebhookDeliveryRead), 'et la requête le refuse');
		$this->assertTrue($fw->has('WebhookDelivery::resentRecently'), 'par le fail qui le dit : '.$fw);

		$this->setClock('2026-12-01 10:59:59');

		$this->assertFalse($eWebhookDeliveryRead->acceptResend(), 'jusqu\'à la fin de l\'heure');

		$this->setClock('2026-12-01 11:00:01');

		$this->assertTrue($eWebhookDeliveryRead->acceptResend(), 'une heure après, l\'écran le propose');
		$this->assertTrue(WebhookDeliveryLib::resend($eWebhookDeliveryRead), 'et il se renvoie de nouveau');

	}

	public function testResendRefused(): void {

		$this->setClock(self::NOW);

		$e = $this->createWebhook(Webhook::PAUSED);
		$eWebhookDelivery = $this->createDelivery($e, WebhookDelivery::EVENT, ['status' => WebhookDelivery::FAILED, 'createdAt' => '2026-11-30 10:00:00']);

		$fw = new \FailWatch();

		$this->assertFalse(WebhookDeliveryLib::resend(WebhookDeliveryLib::getByIdAndReference($eWebhookDelivery['id'], self::REFERENCE)), 'l\'envoi d\'un abonnement suspendu ne se renvoie pas');
		$this->assertTrue($fw->has('Webhook::changed'), 'l\'écran demande de recharger la page : '.$fw);

		$eActive = $this->createWebhook(Webhook::ACTIVE);
		$eWebhookDelivery = $this->createDelivery($eActive, WebhookDelivery::EVENT, ['status' => WebhookDelivery::FAILED, 'createdAt' => '2026-11-30 10:00:00']);

		foreach(range(1, ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR) as $count) {
			$this->createDelivery($eActive, WebhookDelivery::TEST, ['status' => WebhookDelivery::SUCCESS, 'host' => '93.184.215.14', 'createdAt' => '2026-12-01 09:30:00']);
		}

		$fw = new \FailWatch();

		$this->assertFalse(WebhookDeliveryLib::resend(WebhookDeliveryLib::getByIdAndReference($eWebhookDelivery['id'], self::REFERENCE)), 'le plafond horaire atteint, rien ne se renvoie');
		$this->assertTrue($fw->has('Webhook::challengeLimit'), 'par le fail du plafond : '.$fw);

		$this->assertTrue(WebhookDeliveryLib::getByIdAndReference($eWebhookDelivery['id'], self::REFERENCE_OTHER)->empty(), 'un envoi ne se lit que sous la structure de son abonnement');

	}

	public function testAcceptResend(): void {

		$this->setClock(self::NOW);

		$e = $this->createWebhook(Webhook::ACTIVE);

		// Le refus de chaque envoi, NULL quand il repart. La fenêtre d'une heure se termine à 09:00:00 compris
		$cases = [
			'un envoi en attente' => [WebhookDelivery::EVENT, WebhookDelivery::PENDING, '2026-11-30 10:00:00', NULL, 'notResendable'],
			'un envoi réussi' => [WebhookDelivery::EVENT, WebhookDelivery::SUCCESS, '2026-11-30 10:00:00', NULL, 'notResendable'],
			'un message d\'essai en échec' => [WebhookDelivery::TEST, WebhookDelivery::FAILED, '2026-11-30 10:00:00', NULL, 'notResendable'],
			'un défi en échec' => [WebhookDelivery::VERIFY, WebhookDelivery::FAILED, '2026-11-30 10:00:00', NULL, 'notResendable'],
			'un envoi de la veille de la purge' => [WebhookDelivery::EVENT, WebhookDelivery::FAILED, '2026-11-18 09:00:00', NULL, 'notResendable'],
			'un envoi en échec de la semaine' => [WebhookDelivery::EVENT, WebhookDelivery::FAILED, '2026-11-25 10:00:00', NULL, NULL],
			'un envoi reparti dans l\'heure, de nouveau en échec' => [WebhookDelivery::EVENT, WebhookDelivery::FAILED, '2026-11-30 10:00:00', '2026-12-01 09:00:00', 'resentRecently'],
			'un envoi reparti dans l\'heure, qui attend' => [WebhookDelivery::EVENT, WebhookDelivery::PENDING, '2026-11-30 10:00:00', '2026-12-01 09:30:00', 'resentRecently'],
			'un envoi reparti dans l\'heure, livré depuis' => [WebhookDelivery::EVENT, WebhookDelivery::SUCCESS, '2026-11-30 10:00:00', '2026-12-01 09:30:00', 'notResendable'],
			'un envoi reparti dans l\'heure, écarté depuis' => [WebhookDelivery::EVENT, WebhookDelivery::SKIPPED, '2026-11-30 10:00:00', '2026-12-01 09:30:00', 'notResendable'],
			'un envoi reparti il y a plus d\'une heure, de nouveau en échec' => [WebhookDelivery::EVENT, WebhookDelivery::FAILED, '2026-11-30 10:00:00', '2026-12-01 08:59:59', NULL],
		];

		foreach($cases as $case => [$kind, $status, $createdAt, $resentAt, $refusal]) {

			$eWebhookDelivery = $this->createDelivery($e, $kind, ['status' => $status, 'createdAt' => $createdAt, 'resentAt' => $resentAt, 'host' => ($kind === WebhookDelivery::EVENT) ? NULL : '93.184.215.14']);

			$eWebhookDeliveryRead = WebhookDeliveryLib::getByIdAndReference($eWebhookDelivery['id'], self::REFERENCE);

			$this->assertEquals([$refusal, $refusal === NULL], [$eWebhookDeliveryRead->getResendRefusal(), $eWebhookDeliveryRead->acceptResend()], $case);

		}

		foreach([Webhook::PENDING, Webhook::ACTIVE, Webhook::PAUSED, Webhook::DISABLED] as $status) {
			$this->assertEquals($status === Webhook::ACTIVE, new Webhook(['status' => $status])->acceptResend(), 'un abonnement '.$status);
		}

	}

	/**
	 * Coupé pour sa clé, un abonnement ne repart que sous une autre ; coupé pour une autre raison, il
	 * repart sous la sienne tant qu'elle est valable, et sous une autre quand elle a expiré ou été révoquée.
	 */
	public function testAcceptEnable(): void {

		$this->setClock(self::NOW);

		$valid = ['revoked' => FALSE, 'expiryDateTime' => '2027-12-01 10:00:00'];
		$revoked = ['revoked' => TRUE, 'expiryDateTime' => '2027-12-01 10:00:00'];
		$expired = ['revoked' => FALSE, 'expiryDateTime' => '2026-11-30 10:00:00'];

		$cases = [
			'un abonnement actif' => [Webhook::ACTIVE, NULL, $valid, FALSE, FALSE, 'notDisabled'],
			'un abonnement suspendu' => [Webhook::PAUSED, NULL, $valid, FALSE, FALSE, 'notDisabled'],
			'un abonnement coupé pour sa clé' => [Webhook::DISABLED, Webhook::TOKEN, $revoked, FALSE, TRUE, 'enableWithToken'],
			'un abonnement coupé pour sa clé, rendue valable depuis' => [Webhook::DISABLED, Webhook::TOKEN, $valid, FALSE, TRUE, 'enableWithToken'],
			'un abonnement coupé pour ses échecs' => [Webhook::DISABLED, Webhook::FAILURE, $valid, TRUE, FALSE, NULL],
			'un abonnement coupé pour ses échecs, sa clé révoquée depuis' => [Webhook::DISABLED, Webhook::FAILURE, $revoked, FALSE, TRUE, 'enableWithToken'],
			'un abonnement coupé pour une adresse disparue, sa clé expirée depuis' => [Webhook::DISABLED, Webhook::GONE, $expired, FALSE, TRUE, 'enableWithToken'],
			'un abonnement coupé faute de l\'offre' => [Webhook::DISABLED, Webhook::FEATURE, $valid, TRUE, FALSE, NULL],
			'un abonnement coupé faute de l\'offre, sa clé expirée depuis' => [Webhook::DISABLED, Webhook::FEATURE, $expired, FALSE, TRUE, 'enableWithToken'],
		];

		foreach($cases as $case => [$status, $disabledReason, $token, $enable, $enableWithToken, $refusal]) {

			$e = new Webhook(['status' => $status, 'disabledReason' => $disabledReason, 'token' => new AccessToken(['id' => 1] + $token)]);

			$this->assertEquals([$enable, $enableWithToken, $refusal], [$e->acceptEnable(), $e->acceptEnableWithToken(), $e->getEnableRefusal()], $case);

		}

	}

	/**
	 * Un changement de secret ne part que d'un abonnement actif, et attend que l'ancien secret ne signe plus.
	 */
	public function testRotateRefusal(): void {

		$this->setClock(self::NOW);

		$cases = [
			'un abonnement actif, sans ancien secret' => [Webhook::ACTIVE, NULL, NULL],
			'un abonnement actif, l\'ancien secret échu à l\'instant' => [Webhook::ACTIVE, self::NOW, NULL],
			'un abonnement actif, l\'ancien secret signant encore' => [Webhook::ACTIVE, '2026-12-01 10:00:01', 'rotation'],
			'un abonnement suspendu' => [Webhook::PAUSED, NULL, 'notActive'],
			'un abonnement en attente, l\'ancien secret signant encore' => [Webhook::PENDING, '2026-12-01 12:00:00', 'notActive'],
		];

		foreach($cases as $case => [$status, $secretPreviousUntil, $refusal]) {

			$e = new Webhook(['status' => $status, 'secretPreviousUntil' => $secretPreviousUntil]);

			$this->assertEquals([$refusal, $refusal === NULL], [$e->getRotateRefusal(), $e->acceptRotate()], $case);

		}

	}

	/**
	 * Une vérification ne se relance que sur un abonnement en attente dont le dernier défi n'attend plus d'essai.
	 */
	public function testVerifyRefusal(): void {

		$cases = [
			'un abonnement en attente, sans défi' => [Webhook::PENDING, new WebhookDelivery(), NULL],
			'un abonnement en attente, son défi en échec' => [Webhook::PENDING, new WebhookDelivery(['id' => 1, 'status' => WebhookDelivery::FAILED]), NULL],
			'un abonnement en attente, son défi en cours' => [Webhook::PENDING, new WebhookDelivery(['id' => 1, 'status' => WebhookDelivery::PENDING]), 'challengePending'],
			'un abonnement actif' => [Webhook::ACTIVE, new WebhookDelivery(), 'notPending'],
			'un abonnement coupé, son défi en cours' => [Webhook::DISABLED, new WebhookDelivery(['id' => 1, 'status' => WebhookDelivery::PENDING]), 'notPending'],
		];

		foreach($cases as $case => [$status, $eWebhookDeliveryVerify, $refusal]) {

			$e = new Webhook(['status' => $status, 'eWebhookDeliveryVerify' => $eWebhookDeliveryVerify]);

			$this->assertEquals([$refusal, $refusal === NULL], [$e->getVerifyRefusal(), $e->acceptVerify()], $case);

		}

	}

	public function testIsFailing(): void {

		$this->setClock(self::NOW);

		$cases = [
			'actif, sans échec' => [Webhook::ACTIVE, NULL, FALSE],
			'actif, en échec depuis moins d\'un jour' => [Webhook::ACTIVE, '2026-11-30 10:00:01', FALSE],
			'actif, en échec depuis un jour' => [Webhook::ACTIVE, '2026-11-30 10:00:00', TRUE],
			'suspendu, en échec depuis deux jours' => [Webhook::PAUSED, '2026-11-29 10:00:00', FALSE],
		];

		foreach($cases as $case => [$status, $failingSince, $expected]) {
			$this->assertEquals($expected, new Webhook(['status' => $status, 'failingSince' => $failingSince])->isFailing(), $case);
		}

		$this->assertEquals('2026-12-04 10:00:00', new Webhook(['failingSince' => '2026-11-29 10:00:00'])->getFailureDate(), 'il peut être coupé cinq jours après le premier échec');

	}

	/**
	 * L'écran ne charge ni secret ni défi, et ne lit que les abonnements et les envois de sa structure.
	 */
	public function testScreenReads(): void {

		$this->setClock(self::NOW);

		$e = $this->createWebhook(Webhook::ACTIVE);
		$eOther = $this->createWebhook(Webhook::ACTIVE, [], self::REFERENCE_OTHER);

		$cWebhook = WebhookLib::getByReference(self::REFERENCE);

		$this->assertEquals([$e['id']], $cWebhook->getIds(), 'les abonnements de la structure');

		foreach(['secret', 'secretPrevious', 'challenge'] as $property) {
			$this->assertFalse($cWebhook->first()->offsetExists($property), 'sans '.$property);
		}

		$this->assertTrue(WebhookLib::getByIdAndReference($eOther['id'], self::REFERENCE)->empty(), 'l\'abonnement d\'une autre structure ne se lit pas par son id');
		$this->assertFalse(WebhookLib::getByIdAndReference($e['id'], self::REFERENCE)->offsetExists('secret'), 'ni le secret de l\'abonnement lu par son id');

		$this->createDelivery($e, WebhookDelivery::VERIFY, ['status' => WebhookDelivery::SUCCESS, 'host' => '93.184.215.14', 'createdAt' => '2026-11-30 09:00:00']);
		$eLast = $this->createDelivery($e, WebhookDelivery::VERIFY, ['status' => WebhookDelivery::FAILED, 'host' => '93.184.215.14', 'createdAt' => '2026-11-30 10:00:00']);
		$this->createDelivery($e, WebhookDelivery::EVENT, ['status' => WebhookDelivery::FAILED]);
		$this->createDelivery($e, WebhookDelivery::EVENT, ['status' => WebhookDelivery::SUCCESS]);

		$cWebhookDeliveryVerify = WebhookDeliveryLib::getLastVerifyByWebhooks($cWebhook);

		$this->assertEquals($eLast['id'], $cWebhookDeliveryVerify[$e['id']]['id'], 'le dernier défi de chaque abonnement');

		[$cWebhookDelivery, $nWebhookDelivery] = WebhookDeliveryLib::getByWebhook($e, FALSE, 0, 2);

		$this->assertEquals([2, 4], [$cWebhookDelivery->count(), $nWebhookDelivery], 'une page des envois, et le nombre de tous');

		[$cWebhookDelivery, $nWebhookDelivery] = WebhookDeliveryLib::getByWebhook($e, TRUE, 0, 50);

		$this->assertEquals(2, $nWebhookDelivery, 'les seuls échecs : le défi et l\'événement');

	}

	public function testUpdateIsClosed(): void {

		$e = $this->createWebhook(Webhook::ACTIVE);

		try {
			WebhookLib::update($e, ['url']);
			$this->assertFail('la modification héritée est fermée');
		} catch(\UnsupportedException) {
			$this->assertEquals(self::URL, WebhookLib::getById($e['id'])['url'], 'la modification héritée est fermée, sans rien écrire');
		}

		try {
			WebhookLib::updateCollection(new \Collection([$e]), $e, ['url']);
			$this->assertFail('celle d\'une collection aussi');
		} catch(\UnsupportedException) {
			$this->assertEquals(self::URL, WebhookLib::getById($e['id'])['url'], 'celle d\'une collection aussi');
		}

	}

	private function load(Webhook $e): Webhook {
		return WebhookLib::getById($e['id'], ['id', 'reference', 'url', 'token', 'status']);
	}

	private function read(Webhook $e, array $properties): array {

		$eStored = WebhookLib::getById($e['id']);

		return array_map(fn(string $property) => $eStored[$property], $properties);

	}

}
?>
