<?php
namespace api;

/**
 * Test bout-en-bout des abonnements aux webhooks par l'API (`framework/api/api/Webhook_0_1beta.a.php`) : une clé
 * personnelle lit les siens, dans la forme de la carte de l'écran et sans rien de ce que l'écran tait, en crée, en
 * change le secret, en supprime, fait les gestes des boutons de la carte et renvoie un envoi en échec
 * (`WebhookDelivery_0_1beta.a.php`) ; le secret sort une fois et le journal des appels le masque ;
 * l'abonnement d'une autre clé, de la même structure ou d'une autre, lui répond comme un abonnement qui n'existe
 * pas ; le jeton d'une application est refusé avant toute lecture ; l'usage `general.webhooks` s'ouvre par lui-même
 * comme par son domaine.
 *
 * Les clés, les abonnements et leurs envois s'insèrent directement : une clé nait d'un jeton signé que `build()` ne construit pas,
 * et `WebhookLib::issue()` écrirait un défi et sa tâche que la lecture n'a pas à connaitre (la pose d'un abonnement
 * est éprouvée par `Webhook.t.php`). L'autre structure est une référence sans structure derrière, comme dans
 * `WebhookFixture.t.php` : aucune lecture ne la connecte. Les créations de clé et d'application recopient celles
 * de `WebhookFixture.t.php` plutôt que de les appeler : `WebhookFixtureTest` étend `TransactionTest`, pas `ApiTest`.
 *
 * Lancement : dev/test package=api file=WebhookApi
 */
class WebhookApiTest extends \dev\ApiTest {

	const REFERENCE_OTHER = 999999973;

	/** Une adresse qui porte un jeton de l'intégrateur dans sa requête, et ce qu'en montre la carte de l'écran */
	const URL = 'https://93.184.215.14/hook?jeton=integrateur#suite';
	const ADDRESS = 'https://93.184.215.14/hook';

	const FIELDS = ['id', 'url', 'types', 'status', 'disabledReason', 'statusAt', 'lastSuccessAt'];

	const FIELDS_DELIVERY = ['id', 'kind', 'type', 'status', 'code', 'error', 'tries', 'time', 'resentAt', 'createdAt'];

	/** La clé qui appelle, relue à chaque appel par `getDevAccessToken()` */
	private AccessToken $eAccessToken;

	private array $types = [];

	private ?array $devScopes = NULL;

	private ?\Closure $encrypterPrevious = NULL;

	protected function getTransactionModel(): \ModuleModel {
		return new WebhookModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->devScopes = ApiSetting::$devScopes;
		$this->types = array_slice(array_keys(WebhookLib::getTypes()), 0, 2);

		$this->eAccessToken = $this->createKey($this->eStructure['id']);

		// Le chiffreur du produit lit une clé du secret de l'installation, qu'un test n'a pas à connaitre
		$this->encrypterPrevious = ApiSetting::setWebhookEncrypter(fn(string $secret): string => 'chiffre-de-test:'.strrev($secret));

	}

	public function tearDown(): void {

		ApiSetting::$devScopes = $this->devScopes;
		ApiSetting::setWebhookEncrypter($this->encrypterPrevious);

		parent::tearDown();

	}

	/**
	 * La clé du cas relue comme `AccessTokenLib::getByTokenId()` la relit à chaque appel, avec ce que juge
	 * `AccessToken::acceptWebhook()` : sa révocation, son expiration et son client.
	 */
	protected function getDevAccessToken(int $reference): AccessToken {
		return AccessTokenLib::getByTokenId($this->eAccessToken['tokenId']);
	}

	public function testListReadsOwnSubscriptions(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhookActive = $this->createWebhook($this->eAccessToken, Webhook::ACTIVE);
		$eWebhookPending = $this->createWebhook($this->eAccessToken, Webhook::PENDING);
		$this->createWebhook($this->createKey($this->eStructure['id']), Webhook::ACTIVE);
		$this->createWebhook($this->createKey(self::REFERENCE_OTHER), Webhook::ACTIVE);

		$response = $this->callApi('GET', 'webhookList');

		$this->assertEquals(200, $response['status'], 'la clé personnelle du décor passe ApiData::authorized() : '.json_encode($response['body']));

		$list = $response['body']['list'] ?? [];

		$this->assertEquals([$eWebhookActive['id'], $eWebhookPending['id']], array_column($list, 'id'), 'la clé ne liste que ses abonnements, ni ceux d\'une autre clé de la structure, ni ceux d\'une autre structure');

		foreach($list as $item) {
			$this->assertEquals(self::FIELDS, array_keys($item), 'un abonnement sort sans secret, sans défi et sans clé');
			$this->assertEquals(self::ADDRESS, $item['url'], 'l\'adresse sort sans sa requête ni son fragment, comme sur la carte de l\'écran');
			$this->assertEquals($this->types, $item['types']);
		}

		$this->assertEquals([Webhook::ACTIVE, Webhook::PENDING], array_column($list, 'status'));

	}

	public function testReadOwnSubscription(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhook = $this->createWebhook($this->eAccessToken, Webhook::PENDING);

		$response = $this->callApi('GET', 'webhook/{id}', get: ['id' => $eWebhook['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(self::FIELDS, array_keys($response['body']), 'la fiche sort sans secret, sans défi et sans clé');
		$this->assertEquals($eWebhook['id'], $response['body']['id']);
		$this->assertEquals(self::ADDRESS, $response['body']['url'], 'l\'adresse sort sans sa requête ni son fragment');
		$this->assertEquals($response['body'], $this->callApi('GET', 'webhookList')['body']['list'][0] ?? NULL, 'la fiche et la liste rendent le même abonnement');

	}

	/**
	 * Un abonnement qui n'existe pas, celui d'une autre clé de la même structure et celui d'une autre structure
	 * rendent la même réponse : rien ne dit à la clé que l'identifiant est porté.
	 */
	public function testOtherSubscriptionIsNotFound(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhookSameStructure = $this->createWebhook($this->createKey($this->eStructure['id']), Webhook::ACTIVE);
		$eWebhookOtherStructure = $this->createWebhook($this->createKey(self::REFERENCE_OTHER), Webhook::ACTIVE);

		$idUnknown = (Webhook::model()->select('id')->sort(['id' => SORT_DESC])->get()['id'] ?? 0) + 1000;

		$unknown = $this->callApi('GET', 'webhook/{id}', get: ['id' => $idUnknown]);

		$this->assertEquals(404, $unknown['status']);
		$this->assertEquals('not_found', $unknown['body'][0]['code'] ?? NULL);

		$this->assertEquals($unknown, $this->callApi('GET', 'webhook/{id}', get: ['id' => $eWebhookSameStructure['id']]), 'l\'abonnement d\'une autre clé de la structure répond comme un abonnement inconnu');
		$this->assertEquals($unknown, $this->callApi('GET', 'webhook/{id}', get: ['id' => $eWebhookOtherStructure['id']]), 'l\'abonnement d\'une autre structure répond comme un abonnement inconnu');

	}

	/**
	 * Le journal d'un abonnement de la clé : ses envois seuls, dans la forme d'une ligne du journal de l'écran, et
	 * ses seuls échecs définitifs sous `failed`, comme le filtre de l'écran.
	 */
	public function testDeliveryListReadsOwnJournal(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhook = $this->createWebhook($this->eAccessToken, Webhook::ACTIVE);

		$eWebhookDeliveryVerify = $this->createDelivery($eWebhook, WebhookDelivery::VERIFY, WebhookDelivery::SUCCESS);
		$eWebhookDeliveryFailed = $this->createDelivery($eWebhook, WebhookDelivery::EVENT, WebhookDelivery::FAILED);
		$eWebhookDeliveryPending = $this->createDelivery($eWebhook, WebhookDelivery::EVENT, WebhookDelivery::PENDING);
		$this->createDelivery($this->createWebhook($this->eAccessToken, Webhook::ACTIVE), WebhookDelivery::EVENT, WebhookDelivery::FAILED);

		$response = $this->callApi('GET', 'webhook/{id}/deliveryList', get: ['id' => $eWebhook['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(3, $response['body']['count'] ?? NULL);

		$list = $response['body']['list'] ?? [];

		$this->assertEquals([$eWebhookDeliveryVerify['id'], $eWebhookDeliveryFailed['id'], $eWebhookDeliveryPending['id']], array_column($list, 'id'), 'le journal ne rend que les envois de cet abonnement');

		foreach($list as $item) {
			$this->assertEquals(self::FIELDS_DELIVERY, array_keys($item), 'un envoi sort sans le corps envoyé ni la réponse lue');
		}

		$this->assertEquals([NULL, $this->types[0], $this->types[0]], array_column($list, 'type'), 'un envoi d\'événement dit son nom, une vérification n\'en a pas');

		$failed = $this->callApi('GET', 'webhook/{id}/deliveryList', get: ['id' => $eWebhook['id'], 'failed' => 1]);

		$this->assertEquals(200, $failed['status'], json_encode($failed['body']));
		$this->assertEquals(1, $failed['body']['count'] ?? NULL);
		$this->assertEquals([$eWebhookDeliveryFailed['id']], array_column($failed['body']['list'] ?? [], 'id'), 'failed ne rend que les échecs définitifs');

	}

	/**
	 * Le journal d'un abonnement d'une autre clé, de la même structure ou d'une autre, répond comme celui d'un
	 * abonnement inconnu.
	 */
	public function testDeliveryListOfOtherSubscriptionIsNotFound(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhookSameStructure = $this->createWebhook($this->createKey($this->eStructure['id']), Webhook::ACTIVE);
		$this->createDelivery($eWebhookSameStructure, WebhookDelivery::EVENT, WebhookDelivery::FAILED);

		$eWebhookOtherStructure = $this->createWebhook($this->createKey(self::REFERENCE_OTHER), Webhook::ACTIVE);
		$this->createDelivery($eWebhookOtherStructure, WebhookDelivery::EVENT, WebhookDelivery::FAILED);

		$idUnknown = (Webhook::model()->select('id')->sort(['id' => SORT_DESC])->get()['id'] ?? 0) + 1000;

		$unknown = $this->callApi('GET', 'webhook/{id}/deliveryList', get: ['id' => $idUnknown]);

		$this->assertEquals(404, $unknown['status']);
		$this->assertEquals('not_found', $unknown['body'][0]['code'] ?? NULL);

		$this->assertEquals($unknown, $this->callApi('GET', 'webhook/{id}/deliveryList', get: ['id' => $eWebhookSameStructure['id']]), 'le journal d\'une autre clé de la structure répond comme celui d\'un abonnement inconnu');
		$this->assertEquals($unknown, $this->callApi('GET', 'webhook/{id}/deliveryList', get: ['id' => $eWebhookOtherStructure['id']]), 'le journal d\'une autre structure répond comme celui d\'un abonnement inconnu');

	}

	/**
	 * La création : 201, l'abonnement et son secret, qui ne sort plus ensuite, ni de la fiche ni du journal des
	 * appels. L'abonnement est porté par la clé qui appelle, jamais par celle que le corps nomme, même une autre clé
	 * de la même structure.
	 */
	public function testCreate(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eAccessTokenOther = $this->createKey($this->eStructure['id']);

		$response = $this->callApi('POST', 'webhook', [
			'url' => self::URL,
			'types' => $this->types,
			'token' => $eAccessTokenOther['id']
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals([...self::FIELDS, 'secret'], array_keys($response['body'] ?? []), 'la création rend l\'abonnement et son secret');
		$this->assertTrue(str_starts_with($response['body']['secret'] ?? '', WebhookSignatureLib::SECRET_PREFIX), 'le secret sort en clair');
		$this->assertEquals(Webhook::PENDING, $response['body']['status'] ?? NULL);
		$this->assertEquals(self::ADDRESS, $response['body']['url'] ?? NULL);

		$responseBody = $this->getLoggedResponse();

		$this->assertEquals(\dev\ErrorPhpLib::HIDDEN_VALUE, $responseBody['secret'] ?? NULL, 'le journal des appels masque le secret');
		$this->assertEquals($response['body']['id'] ?? NULL, $responseBody['id'] ?? NULL, 'le journal garde le reste de la réponse');

		$eWebhook = Webhook::model()
			->select('id', 'token')
			->whereId($response['body']['id'] ?? 0)
			->get();

		$this->assertTrue($eWebhook['token']->is($this->eAccessToken), 'l\'abonnement est porté par la clé qui appelle, pas par celle que le corps nomme');

		$this->assertEquals(self::FIELDS, array_keys($this->callApi('GET', 'webhook/{id}', get: ['id' => $eWebhook['id']])['body']), 'la fiche ne rend plus le secret');

	}

	/**
	 * Le corps que la documentation donne en exemple (`DevObserverUi::apiRoutes()`, POST webhook) crée un abonnement,
	 * son adresse remplacée par une IP : un intégrateur qui le recopie n'essuie pas de 400 sur sa forme.
	 */
	public function testDocumentedExampleIsAccepted(): void {

		$body = array_map(fn(array $property) => $property['example'], DevObserverUi::apiRoutes()['POST webhook']['body']['properties']);

		// L'adresse de l'exemple se juge sur sa forme, puis l'IP du test la remplace : la résoudre demanderait au DNS public
		$this->assertTrue(\util\CrawlLib::getHostOutside($body['url']) !== NULL, 'l\'adresse de l\'exemple a la forme d\'une adresse où un envoi part');
		$body['url'] = self::URL;

		$response = $this->callApi('POST', 'webhook', $body);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals($body['types'], $response['body']['types'] ?? NULL);

	}

	/**
	 * Des événements que la clé ne lit pas, une adresse privée ou une liste vide sont refusés par les étapes de
	 * l'écran, et rien n'est enregistré.
	 */
	public function testCreateRefused(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$this->eAccessToken = $this->createKey($this->eStructure['id'], scopes: ['general:read', 'general:write']);

		$count = Webhook::model()->count();

		foreach([
			'token.scope' => ['url' => self::URL, 'types' => $this->types],
			'url.outside' => ['url' => 'https://127.0.0.1/hook', 'types' => $this->types],
			'types.empty' => ['url' => self::URL, 'types' => []],
		] as $fail => $body) {

			$response = $this->callApi('POST', 'webhook', $body);

			$this->assertEquals(400, $response['status'], $fail.' : '.json_encode($response['body']));
			$this->assertTrue(str_contains(json_encode($response['body']), $fail), $fail.' : '.json_encode($response['body']));

		}

		$this->assertEquals($count, Webhook::model()->count(), 'aucun abonnement enregistré');

	}

	/**
	 * Le plafond d'abonnements d'une structure compte ceux de toutes ses clés : la vingt-et-unième création est
	 * refusée par le fail `limit` de `WebhookLib::issue()`.
	 */
	public function testCreateLimit(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eAccessTokenOther = $this->createKey($this->eStructure['id']);

		for($count = Webhook::model()->whereReference($this->eStructure['id'])->count(); $count < ApiSetting::WEBHOOK_LIMIT; $count++) {
			$this->createWebhook($eAccessTokenOther, Webhook::ACTIVE);
		}

		$response = $this->callApi('POST', 'webhook', ['url' => self::URL, 'types' => $this->types]);

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertTrue(str_contains(json_encode($response['body']), 'Webhook::limit'), json_encode($response['body']));
		$this->assertEquals(ApiSetting::WEBHOOK_LIMIT, Webhook::model()->whereReference($this->eStructure['id'])->count(), 'aucun abonnement de plus');

	}

	/**
	 * La rotation rend l'abonnement et le nouveau secret, que le journal masque ; une seconde rotation, tant que
	 * l'ancien secret signe encore, est refusée en 400 comme celle d'un abonnement suspendu, et l'abonnement d'une autre clé répond comme un inconnu.
	 */
	public function testRotate(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhook = $this->createWebhook($this->eAccessToken, Webhook::ACTIVE);

		$response = $this->callApi('PATCH', 'webhook/{id}/rotate', get: ['id' => $eWebhook['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals([...self::FIELDS, 'secret'], array_keys($response['body'] ?? []), 'la rotation rend l\'abonnement et son nouveau secret');
		$this->assertTrue(str_starts_with($response['body']['secret'] ?? '', WebhookSignatureLib::SECRET_PREFIX));

		$this->assertEquals(\dev\ErrorPhpLib::HIDDEN_VALUE, $this->getLoggedResponse()['secret'] ?? NULL, 'le journal des appels masque le nouveau secret');

		$again = $this->callApi('PATCH', 'webhook/{id}/rotate', get: ['id' => $eWebhook['id']]);

		$this->assertRefused('Webhook::rotation', $again, 'l\'ancien secret signe encore');

		$eWebhookPaused = $this->createWebhook($this->eAccessToken, Webhook::PAUSED);

		$this->assertRefused('Webhook::notActive', $this->callApi('PATCH', 'webhook/{id}/rotate', get: ['id' => $eWebhookPaused['id']]), 'un abonnement suspendu ne change pas de secret');

		$eWebhookOther = $this->createWebhook($this->createKey($this->eStructure['id']), Webhook::ACTIVE);

		$this->assertEquals(404, $this->callApi('PATCH', 'webhook/{id}/rotate', get: ['id' => $eWebhookOther['id']])['status'], 'l\'abonnement d\'une autre clé de la structure répond comme un inconnu');

	}

	/**
	 * La suppression retire l'abonnement et son journal ; celui d'une autre clé répond comme un inconnu et reste.
	 */
	public function testDelete(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhook = $this->createWebhook($this->eAccessToken, Webhook::ACTIVE);
		$this->createDelivery($eWebhook, WebhookDelivery::EVENT, WebhookDelivery::FAILED);

		$response = $this->callApi('DELETE', 'webhook/{id}', get: ['id' => $eWebhook['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(0, Webhook::model()->whereId($eWebhook['id'])->count(), 'l\'abonnement est supprimé');
		$this->assertEquals(0, WebhookDelivery::model()->whereWebhook($eWebhook)->count(), 'son journal aussi');

		$eWebhookOther = $this->createWebhook($this->createKey($this->eStructure['id']), Webhook::ACTIVE);

		$other = $this->callApi('DELETE', 'webhook/{id}', get: ['id' => $eWebhookOther['id']]);

		$this->assertEquals(404, $other['status'], json_encode($other['body']));
		$this->assertEquals(1, Webhook::model()->whereId($eWebhookOther['id'])->count(), 'l\'abonnement d\'une autre clé reste');

	}

	/**
	 * Chaque geste d'un bouton de la carte : un succès qui rend l'abonnement dans son nouvel état, puis le même
	 * geste refusé en 400 par l'`accept*` que l'écran juge, sous le code qui nomme l'état, l'état n'étant plus celui d'où il part. Un message
	 * d'essai ne change pas l'état : son refus s'éprouve sur un abonnement en attente de son défi.
	 */
	public function testGestures(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		foreach([
			'pause' => [Webhook::ACTIVE, Webhook::PAUSED, NULL, 'notActive'],
			'resume' => [Webhook::PAUSED, Webhook::ACTIVE, NULL, 'notPaused'],
			'test' => [Webhook::ACTIVE, Webhook::ACTIVE, Webhook::PENDING, 'notActive'],
			'verify' => [Webhook::PENDING, Webhook::PENDING, NULL, 'challengePending'],
			'enable' => [Webhook::DISABLED, Webhook::PENDING, NULL, 'notDisabled'],
		] as $action => [$statusBefore, $statusAfter, $statusRefused, $refusal]) {

			$eWebhook = $this->createWebhook($this->eAccessToken, $statusBefore, ($statusBefore === Webhook::DISABLED) ? Webhook::FAILURE : NULL);

			$response = $this->callApi('PATCH', 'webhook/{id}/'.$action, get: ['id' => $eWebhook['id']]);

			$this->assertEquals(200, $response['status'], $action.' : '.json_encode($response['body']));
			$this->assertEquals(self::FIELDS, array_keys($response['body'] ?? []), $action.' rend l\'abonnement');
			$this->assertEquals($statusAfter, $response['body']['status'] ?? NULL, $action);

			if($statusRefused !== NULL) {
				$eWebhook = $this->createWebhook($this->eAccessToken, $statusRefused);
			}

			$again = $this->callApi('PATCH', 'webhook/{id}/'.$action, get: ['id' => $eWebhook['id']]);

			$this->assertRefused('Webhook::'.$refusal, $again, $action.' refait');

		}

		$eWebhookActive = $this->createWebhook($this->eAccessToken, Webhook::ACTIVE);

		$this->assertRefused('Webhook::notPending', $this->callApi('PATCH', 'webhook/{id}/verify', get: ['id' => $eWebhookActive['id']]), 'un abonnement actif n\'attend pas de vérification');

	}

	/**
	 * Un geste refusé par l'état de l'abonnement ou de l'envoi : 400, sous le code du module et avec sa phrase.
	 */
	private function assertRefused(string $refusal, array $response, string $label): void {

		$this->assertEquals(400, $response['status'], $label.' : '.json_encode($response['body']));
		$this->assertEquals($refusal, $response['body'][0]['code'] ?? NULL, $label);
		$this->assertEquals(AlertUi::getError($refusal, []), $response['body'][0]['message'] ?? NULL, $label);

	}

	/**
	 * Le message d'essai et le défi partent en file, comme depuis l'écran.
	 */
	public function testTestAndVerifyQueueTheirMessage(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		foreach([
			'test' => [Webhook::ACTIVE, WebhookDelivery::TEST],
			'verify' => [Webhook::PENDING, WebhookDelivery::VERIFY],
		] as $action => [$status, $kind]) {

			$eWebhook = $this->createWebhook($this->eAccessToken, $status);

			$this->callApi('PATCH', 'webhook/{id}/'.$action, get: ['id' => $eWebhook['id']]);

			$this->assertEquals(1, WebhookDelivery::model()->whereWebhook($eWebhook)->whereKind($kind)->whereStatus(WebhookDelivery::PENDING)->count(), $action.' écrit son envoi');

		}

	}

	/**
	 * Un abonnement coupé pour sa clé ne repart qu'avec une autre, que l'API ne propose pas : 400, et il reste coupé.
	 */
	public function testEnableCutForItsKeyIsRefused(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhook = $this->createWebhook($this->eAccessToken, Webhook::DISABLED, Webhook::TOKEN);

		$response = $this->callApi('PATCH', 'webhook/{id}/enable', get: ['id' => $eWebhook['id']]);

		$this->assertRefused('Webhook::enableWithToken', $response, 'coupé pour sa clé');
		$this->assertEquals(Webhook::DISABLED, Webhook::model()->select('status')->whereId($eWebhook['id'])->get()['status']);

	}

	/**
	 * Le plafond horaire des défis, des messages d'essai et des renvois de la structure tient pour l'API comme pour
	 * l'écran (`WebhookLib::acceptChallenge()`), quelle que soit la clé qui les a demandés.
	 */
	public function testChallengeLimit(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhookOther = $this->createWebhook($this->createKey($this->eStructure['id']), Webhook::ACTIVE);

		for($count = WebhookDeliveryLib::countChallengesByReference($this->eStructure['id']); $count < ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR; $count++) {
			$this->createDelivery($eWebhookOther, WebhookDelivery::TEST, WebhookDelivery::SUCCESS);
		}

		$eWebhookActive = $this->createWebhook($this->eAccessToken, Webhook::ACTIVE);
		$eWebhookPending = $this->createWebhook($this->eAccessToken, Webhook::PENDING);
		$eWebhookDisabled = $this->createWebhook($this->eAccessToken, Webhook::DISABLED, Webhook::FAILURE);
		$eWebhookDelivery = $this->createDelivery($eWebhookActive, WebhookDelivery::EVENT, WebhookDelivery::FAILED);

		foreach([
			'webhook/{id}/test' => $eWebhookActive,
			'webhook/{id}/verify' => $eWebhookPending,
			'webhook/{id}/enable' => $eWebhookDisabled,
			'webhookDelivery/{id}/resend' => $eWebhookDelivery,
		] as $route => $e) {

			$response = $this->callApi('PATCH', $route, get: ['id' => $e['id']]);

			$this->assertEquals(400, $response['status'], $route.' : '.json_encode($response['body']));
			$this->assertTrue(str_contains(json_encode($response['body']), 'Webhook::challengeLimit'), $route.' : '.json_encode($response['body']));

		}

		$this->assertEquals(ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR, WebhookDeliveryLib::countChallengesByReference($this->eStructure['id']), 'rien ne part de plus');

	}

	/**
	 * Le renvoi d'un envoi d'événement en échec : 200, l'envoi repart, puis 400 dans l'heure. Un envoi qui n'est pas
	 * un événement est refusé en 400, comme l'envoi d'un abonnement qui n'est pas actif.
	 */
	public function testResend(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhook = $this->createWebhook($this->eAccessToken, Webhook::ACTIVE);
		$eWebhookDelivery = $this->createDelivery($eWebhook, WebhookDelivery::EVENT, WebhookDelivery::FAILED);

		$response = $this->callApi('PATCH', 'webhookDelivery/{id}/resend', get: ['id' => $eWebhookDelivery['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(self::FIELDS_DELIVERY, array_keys($response['body'] ?? []), 'le renvoi rend l\'envoi');
		$this->assertEquals(WebhookDelivery::PENDING, $response['body']['status'] ?? NULL, 'l\'envoi repart');
		$this->assertTrue(($response['body']['resentAt'] ?? NULL) !== NULL);

		$again = $this->callApi('PATCH', 'webhookDelivery/{id}/resend', get: ['id' => $eWebhookDelivery['id']]);

		$this->assertRefused('WebhookDelivery::resentRecently', $again, 'renvoyé depuis moins d\'une heure');

		// Livré depuis son renvoi, l'envoi ne repartira plus, même une heure après
		WebhookDelivery::model()->update($eWebhookDelivery, ['status' => WebhookDelivery::SUCCESS]);

		$this->assertRefused('WebhookDelivery::notResendable', $this->callApi('PATCH', 'webhookDelivery/{id}/resend', get: ['id' => $eWebhookDelivery['id']]), 'livré depuis son renvoi');

		$eWebhookDeliveryTest = $this->createDelivery($eWebhook, WebhookDelivery::TEST, WebhookDelivery::FAILED);

		$this->assertRefused('WebhookDelivery::notResendable', $this->callApi('PATCH', 'webhookDelivery/{id}/resend', get: ['id' => $eWebhookDeliveryTest['id']]), 'un message d\'essai ne se renvoie pas');

		// L'écran ne propose le renvoi que sous un abonnement actif (`structure\WebhookUi`), et un abonnement coupé
		// après des jours d'échecs garde justement les envois qu'on voudrait renvoyer
		foreach([
			'en pause' => [Webhook::PAUSED, NULL],
			'coupé' => [Webhook::DISABLED, Webhook::FAILURE],
		] as $label => [$status, $disabledReason]) {

			$eWebhookClosed = $this->createWebhook($this->eAccessToken, $status, $disabledReason);
			$eWebhookDeliveryClosed = $this->createDelivery($eWebhookClosed, WebhookDelivery::EVENT, WebhookDelivery::FAILED);

			$refused = $this->callApi('PATCH', 'webhookDelivery/{id}/resend', get: ['id' => $eWebhookDeliveryClosed['id']]);

			$this->assertRefused('Webhook::notActive', $refused, $label);
			$this->assertEquals(WebhookDelivery::FAILED, WebhookDelivery::model()->whereId($eWebhookDeliveryClosed['id'])->getValue('status'), $label.', l\'envoi reste en échec');

		}

	}

	/**
	 * L'envoi d'un abonnement d'une autre clé de la structure, ou d'une autre structure, répond comme un envoi qui
	 * n'existe pas, et ne repart pas. Les gestes sur l'abonnement d'une autre clé, de même.
	 */
	public function testOtherKeyGesturesAreNotFound(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$idUnknown = WebhookDelivery::model()->getValue(new \Sql('MAX(id)', 'int')) + 1;
		$unknown = $this->callApi('PATCH', 'webhookDelivery/{id}/resend', get: ['id' => $idUnknown]);

		$this->assertEquals(404, $unknown['status'], json_encode($unknown['body']));

		foreach([
			'autre clé de la structure' => $this->createKey($this->eStructure['id']),
			'autre structure' => $this->createKey(self::REFERENCE_OTHER),
		] as $case => $eAccessTokenOther) {

			$eWebhookOther = $this->createWebhook($eAccessTokenOther, Webhook::ACTIVE);
			$eWebhookDeliveryOther = $this->createDelivery($eWebhookOther, WebhookDelivery::EVENT, WebhookDelivery::FAILED);

			$this->assertEquals($unknown, $this->callApi('PATCH', 'webhookDelivery/{id}/resend', get: ['id' => $eWebhookDeliveryOther['id']]), $case.' : le renvoi répond comme pour un envoi inconnu');
			$this->assertEquals(WebhookDelivery::FAILED, WebhookDelivery::model()->select('status')->whereId($eWebhookDeliveryOther['id'])->get()['status'], $case.' : l\'envoi ne repart pas');

		}

		$eWebhookOther = $this->createWebhook($this->createKey($this->eStructure['id']), Webhook::ACTIVE);

		foreach(['pause', 'resume', 'test', 'verify', 'enable'] as $action) {
			$this->assertEquals(404, $this->callApi('PATCH', 'webhook/{id}/'.$action, get: ['id' => $eWebhookOther['id']])['status'], $action.' sur l\'abonnement d\'une autre clé');
		}

		$this->assertEquals(Webhook::ACTIVE, Webhook::model()->select('status')->whereId($eWebhookOther['id'])->get()['status']);

	}

	/**
	 * Le jeton de dev d'un poste, réduit à ce que son secret.c.php écrit : la structure et son porteur, sans
	 * identifiant, révocation, expiration ni client. `ApiSetting::getDevAccessToken()` complète ce que lit
	 * `AccessToken::acceptWebhook()`, et `Webhook_0_1betaApi::validateToken()` refuse le jeton faute d'identifiant :
	 * il ne désigne aucune clé, à laquelle un abonnement s'accrocherait. La liste comme la création répondent 403,
	 * sans erreur interne.
	 */
	public function testPostDevTokenWithoutKeyIsRefused(): void {

		$tokenInitial = ApiSetting::$devAccessToken;

		ApiSetting::$devAccessToken = fn() => new AccessToken([
			'reference' => $this->eStructure['id'],
			'user' => (ApiSetting::$devAccessTokenUser)($this->eStructure['id'])
		]);

		try {
			$responses = [
				'webhookList' => $this->callApi('GET', 'webhookList'),
				'webhook' => $this->callApi('POST', 'webhook', ['url' => self::URL, 'types' => $this->types])
			];
		} finally {
			ApiSetting::$devAccessToken = $tokenInitial;
		}

		foreach($responses as $route => $response) {
			$this->assertEquals(403, $response['status'], $route.' : '.json_encode($response['body']));
			$this->assertEquals('token_not_allowed', $response['body'][0]['code'] ?? NULL, $route);
		}

	}

	/**
	 * Le jeton d'une application porte `general:*` sans être une clé personnelle : il est refusé sur chaque route,
	 * lecture comme écriture, même pour un abonnement de sa structure. Les routes à `{id}` refusent par
	 * `getNewModel()`, la création par `getNewElement()`. Les routes sont celles que déclare l'usage
	 * `general.webhooks` : une route neuve est jouée sans s'inscrire ici, une ressource neuve donne l'élément que
	 * désigne son `{id}`.
	 */
	public function testApplicationTokenIsRefused(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhook = $this->createWebhook($this->eAccessToken, Webhook::ACTIVE);
		$eWebhookDelivery = $this->createDelivery($eWebhook, WebhookDelivery::EVENT, WebhookDelivery::FAILED);

		$this->eAccessToken = $this->createKey($this->eStructure['id'], $this->createClient());

		$ids = [
			WebhookDelivery_0_1betaApi::class => $eWebhookDelivery['id'],
			Webhook_0_1betaApi::class => $eWebhook['id'],
		];

		$routes = $this->getRoutes();

		$classes = array_unique(array_column($routes, 'class'));
		sort($classes);

		$this->assertEquals(array_keys($ids), $classes, 'chaque ressource de l\'usage a son élément dans le décor');

		foreach($routes as $key => $routeInfo) {

			$response = $this->callApi(
				$routeInfo['requestMethod'],
				$routeInfo['requestRoute'],
				($routeInfo['requestMethod'] === 'POST') ? ['url' => self::URL, 'types' => $this->types] : [],
				$routeInfo['id'] ? ['id' => $ids[$routeInfo['class']]] : []
			);

			$this->assertEquals(403, $response['status'], $key.' : '.json_encode($response['body']));
			$this->assertEquals('token_not_allowed', $response['body'][0]['code'] ?? NULL, $key);

		}

	}

	/**
	 * L'usage s'ouvre par son scope et par celui de son domaine (`ApiSetting::getDomainScope()`), et se ferme à une
	 * clé qui n'a ni l'un ni l'autre.
	 */
	public function testScope(): void {

		if($this->assertDecorPresent(count($this->types) === 2, 'le catalogue des webhooks déclare au moins deux types') === FALSE) {
			return;
		}

		$eWebhook = $this->createWebhook($this->eAccessToken, Webhook::ACTIVE);

		ApiSetting::$devScopes = ['general.webhooks:read'];
		$this->assertEquals(200, $this->callApi('GET', 'webhook/{id}', get: ['id' => $eWebhook['id']])['status'], 'general.webhooks:read ouvre la fiche');

		ApiSetting::$devScopes = ['general:read'];
		$this->assertEquals(200, $this->callApi('GET', 'webhookList')['status'], 'general:read ouvre la liste');

		ApiSetting::$devScopes = ['general.webhooks:read'];

		$response = $this->callApi('POST', 'webhook', ['url' => self::URL, 'types' => $this->types]);

		$this->assertEquals(403, $response['status'], 'general.webhooks:read n\'ouvre pas la création');
		$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL);

		ApiSetting::$devScopes = ['production:read', 'production:write', 'general.notes:read'];

		foreach(['webhookList' => [], 'webhook/{id}' => ['id' => $eWebhook['id']]] as $route => $get) {

			$response = $this->callApi('GET', $route, get: $get);

			$this->assertEquals(403, $response['status'], $route);
			$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, $route);

		}

	}

	/** Les routes de l'usage `general.webhooks`, lectures comprises, `<méthode> <route>` vers leur description. */
	private function getRoutes(): array {

		\ApiRoute::getDeclaredRoutes(ApiSetting::getVersionLatest());

		$routes = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $method => $routesByMethod) {

			foreach($routesByMethod as $route => $routeInfo) {

				if(str_starts_with($routeInfo['scope'], 'general.webhooks:')) {
					$routes[$method.' '.$route] = $routeInfo;
				}

			}

		}

		return $routes;

	}

	/**
	 * Insertion directe, voir l'en-tête du fichier. Le porteur est l'administrateur que `ApiData::authorized()`
	 * exige pour la structure du décor.
	 */
	private function createKey(int $reference, Client $eClient = new Client(), array $scopes = ApiSetting::PERSONAL_SCOPE_NAMES): AccessToken {

		$eAccessToken = new AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => $eClient->empty() ? ClientLib::getPersonalClient() : $eClient,
			'user' => $this->getAdmin(),
			'reference' => $reference,
			'name' => 'zzTest clé',
			'scopes' => $scopes,
			'expiryDateTime' => '2036-01-01 00:00:00',
			'revoked' => FALSE,
		]);

		AccessToken::model()->insert($eAccessToken);

		return $eAccessToken;

	}

	/**
	 * Une application ni personnelle ni officielle. Insertion directe : `build()` refuserait un `clientId`
	 * qu'aucun formulaire ne poste.
	 */
	private function createClient(): Client {

		$eClient = new Client([
			'clientId' => 'zzTest-webhook-api-'.bin2hex(random_bytes(8)),
			'name' => 'zzTest application',
			'secret' => bin2hex(random_bytes(16)),
			'redirectUris' => ['https://example.org/callback'],
			'isConfidential' => TRUE,
			'isPersonal' => FALSE,
			'isOfficial' => FALSE,
		]);

		Client::model()->insert($eClient);

		return $eClient;

	}

	/**
	 * Insertion directe, voir l'en-tête du fichier. Un abonnement en attente porte son défi et l'ancien secret
	 * d'une rotation, pour que leur absence en sortie se lise.
	 */
	private function createWebhook(AccessToken $eAccessToken, string $status, ?string $disabledReason = NULL): Webhook {

		$eWebhook = new Webhook([
			'reference' => $eAccessToken['reference'],
			'token' => $eAccessToken,
			'url' => self::URL,
			'version' => ApiSetting::getVersionLatest(),
			'types' => $this->types,
			'secret' => 'chiffre-de-test',
			'secretPrevious' => 'chiffre-de-test-ancien',
			'challenge' => ($status === Webhook::PENDING) ? str_repeat('c', 64) : NULL,
			'status' => $status,
			'statusAt' => \Clock::datetime(),
			'disabledReason' => $disabledReason,
			'createdBy' => $this->getAdmin(),
		]);

		Webhook::model()->insert($eWebhook);

		return $eWebhook;

	}

	/**
	 * Le corps de réponse que le journal des appels a gardé du dernier appel de la clé.
	 */
	private function getLoggedResponse(): array {

		return Log::model()
			->select('responseBody')
			->whereToken($this->eAccessToken)
			->sort(['id' => SORT_DESC])
			->get()['responseBody'] ?? [];

	}

	/**
	 * Insertion directe : le décor veut un état clos que seuls les essais d'envoi écrivent. Un envoi d'événement
	 * porte un événement du premier type de l'abonnement.
	 */
	private function createDelivery(Webhook $eWebhook, string $kind, string $status): WebhookDelivery {

		$eWebhookEvent = new WebhookEvent();

		if($kind === WebhookDelivery::EVENT) {

			$eWebhookEvent = new WebhookEvent([
				'reference' => $eWebhook['reference'],
				'type' => $this->types[0],
				'resource' => 'zzTest',
				'element' => 1
			]);

			WebhookEvent::model()->insert($eWebhookEvent);

		}

		$eWebhookDelivery = new WebhookDelivery([
			'webhook' => $eWebhook,
			'event' => $eWebhookEvent,
			'reference' => $eWebhook['reference'],
			'kind' => $kind,
			'messageId' => bin2hex(random_bytes(16)),
			'status' => $status,
			'tries' => ($status === WebhookDelivery::PENDING) ? 0 : 1,
			'code' => ($status === WebhookDelivery::SUCCESS) ? 200 : NULL,
		]);

		WebhookDelivery::model()->insert($eWebhookDelivery);

		return $eWebhookDelivery;

	}

}
?>
