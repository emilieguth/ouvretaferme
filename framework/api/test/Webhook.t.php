<?php
namespace api;

/**
 * Un abonnement aux webhooks ne s'enregistre que par `WebhookLib::issue()`, sur une adresse publique en
 * https, des types du catalogue et une clé personnelle valable de la même structure, et son secret ne
 * s'écrit que chiffré.
 *
 * Lancement : dev/test package=api file=Webhook
 */
class WebhookTest extends WebhookFixtureTest {

	const TYPE = 'api.test.webhook.created';
	const TYPE_OTHER = 'api.test.webhook.updated';
	const TYPE_LATE = 'api.test.webhook.late';

	const TYPES = [self::TYPE, self::TYPE_OTHER];

	private function assertRefused(string $fail, array $input, string $message): void {

		$fw = new \FailWatch();
		$this->build($input);

		$this->assertTrue($fw->has($fail), $message.' : '.$fw);

	}

	public function testIssue(): void {

		$fw = new \FailWatch();

		$e = $this->build(['types' => [self::TYPE, self::TYPE_OTHER]]);
		$secret = WebhookLib::issue($e);

		$this->assertTrue($fw->ok(), 'l\'abonnement passe : '.$fw);

		$eStored = WebhookLib::getById($e['id']);

		$this->assertTrue(str_starts_with($secret, WebhookSignatureLib::SECRET_PREFIX), 'le secret rendu porte le préfixe du format');
		$this->assertEquals(WebhookSignatureLib::SECRET_SIZE, strlen(base64_decode(substr($secret, strlen(WebhookSignatureLib::SECRET_PREFIX)), TRUE)), 'et 32 octets');
		$this->assertDiffer($secret, $eStored['secret'], 'la base ne porte pas le secret en clair');
		$this->assertFalse(str_contains($eStored['secret'], $secret), 'ni dans une partie de la colonne');
		$this->assertEquals($secret, ApiSetting::decryptWebhookSecret($eStored['secret']), 'le chiffré relu rend le secret');
		$this->assertDiffer($secret, $e['secret'], 'l\'élément ne garde pas le clair après l\'enregistrement');

		$this->assertEquals(1, preg_match('/^[0-9a-f]{64}\z/', $eStored['challenge']), 'un défi de 64 caractères hexadécimaux');
		$this->assertEquals(Webhook::PENDING, $eStored['status'], 'un abonnement nait en attente de son défi');
		$this->assertEquals(ApiSetting::getVersionLatest(), $eStored['version'], 'sous la dernière version de l\'API');
		$this->assertEquals(self::REFERENCE, $eStored['reference'], 'pour la structure posée par l\'appelant');
		$this->assertEquals([self::TYPE, self::TYPE_OTHER], $eStored['types'], 'avec ses types');
		$this->assertEquals($this->eUser['id'], $eStored['createdBy']['id'], 'au nom du compte connecté');

		$secretOther = WebhookLib::issue($this->build());

		$this->assertDiffer($secret, $secretOther, 'deux abonnements ne partagent pas leur secret');

	}

	public function testCreateIsClosed(): void {

		$e = $this->build();

		try {
			WebhookLib::create($e);
			$this->assertFail('WebhookLib::create() enregistre sans limite, sans secret chiffré et sans défi');
		} catch(\UnsupportedException) {
			$this->assertPass();
		}

		$this->assertEquals(0, Webhook::model()->whereReference(self::REFERENCE)->count(), 'rien ne s\'écrit par la porte héritée');

	}

	public function testEncrypter(): void {

		$cases = [
			'sans chiffrement branché' => NULL,
			'un chiffrement qui lève' => fn(string $secret): string => throw new \Exception('Missing secret'),
			'un chiffrement qui rend le clair' => fn(string $secret): string => $secret,
			'un chiffrement qui rend une chaine vide' => fn(string $secret): string => '',
		];

		foreach($cases as $case => $encrypter) {

			$e = $this->build();

			$encrypterTest = ApiSetting::setWebhookEncrypter($encrypter);

			try {
				WebhookLib::issue($e);
				$this->assertFail($case.' : l\'abonnement s\'enregistre');
			} catch(\Exception) {
				$this->assertPass();
			} finally {
				ApiSetting::setWebhookEncrypter($encrypterTest);
			}

		}

		$this->assertEquals(0, Webhook::model()->whereReference(self::REFERENCE)->count(), 'aucun abonnement ne s\'écrit sans secret chiffré');

	}

	public function testDecrypter(): void {

		$e = $this->build();
		$secret = WebhookLib::issue($e);

		$this->assertEquals($secret, ApiSetting::decryptWebhookSecret($e['secret']), 'le chiffré se relit');
		$this->assertEquals(NULL, ApiSetting::decryptWebhookSecret('x'.$e['secret']), 'un chiffré altéré ne rend rien');

		$decrypterTest = ApiSetting::setWebhookDecrypter(fn(string $encrypted): ?string => throw new \Exception('Missing secret '.$encrypted));

		$decrypted = 'non lu';

		$this->assertError(function() use ($e, &$decrypted) {
			$decrypted = ApiSetting::decryptWebhookSecret($e['secret']);
		}, FALSE, 'Webhook secret could not be decrypted (Exception)');

		$this->assertEquals(NULL, $decrypted, 'un déchiffrement qui lève ne rend rien, et son message ne porte pas le chiffré');

		// Une erreur de PHP n'est pas une exception, et ne monte pas davantage à l'appelant : un déchiffrement
		// qui rend un tableau lève une \TypeError
		ApiSetting::setWebhookDecrypter(fn(string $encrypted): ?string => throw new \TypeError('Missing secret '.$encrypted));

		$decrypted = 'non lu';

		$this->assertError(function() use ($e, &$decrypted) {
			$decrypted = ApiSetting::decryptWebhookSecret($e['secret']);
		}, FALSE, 'Webhook secret could not be decrypted (TypeError)');

		$this->assertEquals(NULL, $decrypted, 'une erreur du déchiffrement ne monte pas à l\'appelant');

		ApiSetting::setWebhookDecrypter(NULL);

		$decrypted = 'non lu';

		$this->assertError(function() use ($e, &$decrypted) {
			$decrypted = ApiSetting::decryptWebhookSecret($e['secret']);
		}, FALSE, 'ApiSetting::$webhookDecrypter is not configured');

		$this->assertEquals(NULL, $decrypted, 'sans déchiffrement branché, rien n\'est rendu');

		ApiSetting::setWebhookDecrypter($decrypterTest);

	}

	public function testToken(): void {

		$this->setClock('2026-12-01 10:00:00');

		$eClientThird = $this->createClient(FALSE, FALSE);
		$eClientOfficial = $this->createClient(FALSE, TRUE);

		$fw = new \FailWatch();
		$this->build(['token' => $this->createKey(self::REFERENCE)['id']]);
		$this->assertTrue($fw->ok(), 'une clé personnelle valable de la structure passe : '.$fw);

		$fw = new \FailWatch();
		$this->build(['token' => $this->createKey(self::REFERENCE, ['expiryDateTime' => '2026-12-01 10:00:01'])['id']]);
		$this->assertTrue($fw->ok(), 'une clé qui expire dans une seconde passe encore : '.$fw);

		$refused = [
			'la clé d\'une autre structure' => $this->createKey(self::REFERENCE_OTHER)['id'],
			'le jeton d\'une application tierce' => $this->createKey(self::REFERENCE, [], $eClientThird)['id'],
			'le jeton d\'une application officielle' => $this->createKey(self::REFERENCE, [], $eClientOfficial)['id'],
			'une clé révoquée' => $this->createKey(self::REFERENCE, ['revoked' => TRUE])['id'],
			'une clé échue' => $this->createKey(self::REFERENCE, ['expiryDateTime' => '2026-12-01 10:00:00'])['id'],
			'une clé qui n\'existe pas' => 2147483600,
			'aucune clé' => '',
			'un identifiant qui n\'est pas un nombre' => 'abc',
		];

		foreach($refused as $case => $token) {

			$fw = new \FailWatch();
			$this->build(['token' => $token]);

			$this->assertTrue(($fw->has('Webhook::token.check') or $fw->has('Webhook::token.cast')), $case.' est refusé : '.$fw);

		}

		// Une clé introuvable se refuse par l'élément vide, sans rien lire dessus
		$messages = [];

		set_error_handler(function(int $code, string $message) use (&$messages): bool {
			$messages[] = $message;
			return TRUE;
		});

		try {
			$fw = new \FailWatch();
			$this->build(['token' => 2147483600]);
		} finally {
			restore_error_handler();
		}

		$this->assertTrue($fw->has('Webhook::token.check'), 'une clé qui n\'existe pas est refusée : '.$fw);
		$this->assertEquals([], $messages, 'sans avertissement de PHP');

		// Sans structure posée par l'appelant, l'étape ne compare à rien : elle lève plutôt que de laisser passer
		try {
			new Webhook()->build(['token'], ['token' => $this->createKey(self::REFERENCE)['id']]);
			$this->assertFail('une clé se juge sans la structure de l\'abonnement');
		} catch(\ElementException) {
			$this->assertPass();
		}

	}

	public function testUrl(): void {

		$fw = new \FailWatch();
		$this->build(['url' => 'https://93.184.215.14/hook?source=otf']);
		$this->assertTrue($fw->ok(), 'une adresse publique en https passe : '.$fw);

		$refused = [
			'http' => 'http://93.184.215.14/hook',
			'le port 8443' => 'https://93.184.215.14:8443/hook',
			// Le type `url` du schéma n'admet aucun port écrit, pas même celui de https
			'le port 443 écrit' => 'https://93.184.215.14:443/hook',
			'une IP privée' => 'https://10.0.0.8/hook',
			'la boucle locale' => 'https://127.0.0.1/hook',
			'la machine elle-même, par l\'adresse de l\'hôte du produit' => 'https://'.self::IP_HOST.'/hook',
			'un identifiant dans l\'adresse' => 'https://compte:passe@93.184.215.14/hook',
			'une adresse relative' => '/hook',
		];

		foreach($refused as $case => $url) {

			$fw = new \FailWatch();
			$this->build(['url' => $url]);

			$this->assertTrue(($fw->has('Webhook::url.outside') or $fw->has('Webhook::url.check')), $case.' est refusé : '.$fw);

		}

		foreach(['http', 'la machine elle-même, par l\'adresse de l\'hôte du produit', 'une IP privée'] as $case) {

			$fw = new \FailWatch();
			$this->build(['url' => $refused[$case]]);

			$this->assertTrue($fw->has('Webhook::url.outside'), $case.' passe le schéma, et c\'est l\'étape qui refuse : '.$fw);

		}

	}

	public function testSealed(): void {

		// L'abonnement est construit avant le sceau : scellé, `url.outside` le refuserait déjà
		$e = $this->build();

		$this->setSealed(TRUE);

		$fw = new \FailWatch();
		$secret = WebhookLib::issue($e);

		$this->assertTrue($fw->has('Webhook::sealed'), 'une installation scellée n\'enregistre aucun abonnement : '.$fw);
		$this->assertEquals(NULL, $secret, 'et ne rend aucun secret');
		$this->assertEquals(0, Webhook::model()->whereReference(self::REFERENCE)->count(), 'rien ne s\'écrit');

		$this->assertRefused('Webhook::url.outside', [], 'scellée, l\'étape de l\'adresse refuse aussi');

	}

	public function testTypes(): void {

		$refused = [
			'Webhook::types.unknown' => [
				'un booléen, que in_array() large prendrait pour tout nom' => [TRUE],
				'une liste imbriquée' => [[self::TYPE]],
				'un type hors catalogue' => [self::TYPE, 'api.test.webhook.absent'],
				'un nombre' => [0],
			],
			'Webhook::types.duplicate' => [
				'un type deux fois' => [self::TYPE, self::TYPE],
			],
			'Webhook::types.empty' => [
				'une liste vide' => [],
			],
			'Webhook::types.cast' => [
				'un texte' => self::TYPE,
				'une carte à clés' => ['a' => self::TYPE],
			],
		];

		foreach($refused as $fail => $cases) {

			foreach($cases as $case => $types) {
				$this->assertRefused($fail, ['types' => $types], $case.' est refusé par '.$fail);
			}

		}

		$fw = new \FailWatch();
		$e = $this->build(['types' => [self::TYPE_OTHER, self::TYPE]]);
		$this->assertTrue($fw->ok(), 'deux types du catalogue passent : '.$fw);
		$this->assertEquals([self::TYPE_OTHER, self::TYPE], $e['types'], 'dans l\'ordre reçu');

	}

	public function testCatalog(): void {

		$property = new \ReflectionProperty(WebhookLib::class, 'types');
		$types = $property->getValue();

		$this->assertEquals([], array_values(array_diff(self::TYPES, array_keys(WebhookLib::getTypes()))), 'le catalogue porte les types déclarés par le fichier');
		$this->assertFalse(array_key_exists(self::TYPE_LATE, WebhookLib::getTypes()), 'un type non déclaré n\'y est pas');

		try {

			// Déclaré après une première lecture : la mémoire du catalogue repart de zéro
			WebhookLib::autoload(fn() => [self::TYPE_LATE => self::RESOURCE_READABLE]);

			$this->assertEquals(self::RESOURCE_READABLE, WebhookLib::getTypes()[self::TYPE_LATE] ?? NULL, 'un type déclaré après la première lecture entre au catalogue, avec sa ressource');
			$this->assertRefused('Webhook::types.unknown', ['types' => ['api.test.webhook.absent']], 'et un nom absent reste refusé');

			$fw = new \FailWatch();
			$this->build(['types' => [self::TYPE_LATE]]);
			$this->assertTrue($fw->ok(), 'un abonnement peut le souscrire : '.$fw);

			WebhookLib::autoload(fn() => [self::TYPE_LATE => self::RESOURCE_READABLE]);

			try {
				WebhookLib::getTypes();
				$this->assertFail('un type déclaré deux fois passe');
			} catch(\Exception $e) {
				$this->assertEquals('Webhook type '.self::TYPE_LATE.' is declared twice', $e->getMessage());
			}

			$property->setValue(NULL, $types);

			[, $length] = WebhookEvent::model()->getPropertyRange('type');
			$typeLong = str_pad('api.test.webhook.', $length + 1, 'x');

			WebhookLib::autoload(fn() => [$typeLong => self::RESOURCE_READABLE]);

			try {
				WebhookLib::getTypes();
				$this->assertFail('un nom plus long que la colonne passe');
			} catch(\Exception $e) {
				$this->assertEquals('Webhook type '.$typeLong.' exceeds '.$length.' characters, the size of the column that stores it', $e->getMessage());
			}

			$property->setValue(NULL, $types);

			[, $lengthResource] = WebhookEvent::model()->getPropertyRange('resource');
			$resourceLong = str_pad('resource', $lengthResource + 1, 'x');

			WebhookLib::autoload(fn() => [self::TYPE_LATE => $resourceLong]);

			try {
				WebhookLib::getTypes();
				$this->assertFail('une ressource plus longue que la colonne passe');
			} catch(\Exception $e) {
				$this->assertEquals('Resource '.$resourceLong.' of webhook type '.self::TYPE_LATE.' exceeds '.$lengthResource.' characters, the size of the column that stores it', $e->getMessage());
			}

		} finally {

			// La liste des déclarations vit le temps du processus : elle retrouve celle d'avant le cas, et
			// autoload() vide la mémoire qu'un refus a pu laisser
			$property->setValue(NULL, $types);
			new \ReflectionProperty(WebhookLib::class, 'catalog')->setValue(NULL, NULL);

		}

		$this->assertFalse(array_key_exists(self::TYPE_LATE, WebhookLib::getTypes()), 'le catalogue est revenu à celui du fichier');

	}

	/**
	 * Le catalogue ne charge aucune route : qu'une ressource déclarée par un package ait sa route de lecture
	 * se juge ici, sur le catalogue du produit. Une ressource sans route lève `route_not_allowed`.
	 */
	public function testCatalogIsReadable(): void {

		$types = WebhookLib::getTypes();

		try {
			$typeScopes = WebhookLib::getTypeScopes(ApiSetting::getVersionLatest());
		} catch(\ApiException $exception) {
			$this->assertFail('une ressource du catalogue n\'a pas de route de lecture : '.$exception->getMessage());
			return;
		}

		$this->assertEquals(array_keys($types), array_keys($typeScopes), 'chaque type du catalogue a le scope de sa route de lecture');

		// Le champ des événements nomme un type sans libellé par son nom technique, sans lever
		$field = new \util\FormUi()->dynamicField(new Webhook(['typeScopes' => ['api.test.webhook.unlabeled' => reset($typeScopes)], 'typesClosed' => []]), 'types');

		$this->assertEquals(2, substr_count($field, 'api.test.webhook.unlabeled</span>') + substr_count($field, '>api.test.webhook.unlabeled <span'), 'un type sans libellé est proposé sous son nom technique');

		foreach($typeScopes as $type => $scope) {
			$this->assertTrue(str_ends_with($scope, ':read'), $type.' se relit sous un scope de lecture : '.$scope);
		}

		$this->assertEquals(\ApiRoute::getReadScope(ApiSetting::getVersionLatest(), self::RESOURCE_READABLE), $typeScopes[self::TYPE], 'celui de la route de sa ressource');

		try {
			\ApiRoute::getReadScope(ApiSetting::getVersionLatest(), 'zzAbsent');
			$this->assertFail('une ressource sans route de lecture rend un scope');
		} catch(\ApiException $exception) {
			$this->assertPass();
		}

	}

	/**
	 * La clé choisie doit pouvoir relire ce que chaque type coché envoie : le scope de la route de lecture,
	 * ou un scope qui l'englobe.
	 */
	public function testTokenScope(): void {

		$scope = WebhookLib::getTypeScopes(ApiSetting::getVersionLatest())[self::TYPE];
		$scopeEnclosing = array_values(array_diff(ApiSetting::getEnclosingScopes($scope), [$scope]));
		$scopesForeign = array_values(array_filter(ApiSetting::PERSONAL_SCOPE_NAMES, fn(string $name) => ApiSetting::hasScope([$name], $scope) === FALSE));

		if($this->assertDecorPresent($scopeEnclosing !== [] and $scopesForeign !== [], 'un scope qui englobe celui de la ressource du décor, et des scopes qui ne l\'ouvrent pas') === FALSE) {
			return;
		}

		$fw = new \FailWatch();
		$this->build(['token' => $this->createKey(self::REFERENCE, ['scopes' => [$scope]])['id']]);
		$this->assertTrue($fw->ok(), 'une clé qui porte le scope de la route passe : '.$fw);

		$fw = new \FailWatch();
		$this->build(['token' => $this->createKey(self::REFERENCE, ['scopes' => [$scopeEnclosing[0]]])['id']]);
		$this->assertTrue($fw->ok(), 'une clé qui porte un scope englobant passe : '.$fw);

		$this->assertRefused('Webhook::token.scope', ['token' => $this->createKey(self::REFERENCE, ['scopes' => $scopesForeign])['id']], 'une clé qui porte tous les autres scopes est refusée');
		$this->assertRefused('Webhook::token.scope', ['token' => $this->createKey(self::REFERENCE, ['scopes' => []])['id']], 'une clé sans scope est refusée');
		$this->assertRefused('Webhook::token.scope', ['types' => [self::TYPE, self::TYPE_OTHER], 'token' => $this->createKey(self::REFERENCE, ['scopes' => []])['id']], 'sur deux types aussi');

		// Le refus nomme le droit qui manque et les types qui le demandent, que le message écrit
		$fw = new \FailWatch();
		$this->build(['types' => [self::TYPE, self::TYPE_OTHER], 'token' => $this->createKey(self::REFERENCE, ['scopes' => []])['id']]);

		$typeScopes = WebhookLib::getTypeScopes(ApiSetting::getVersionLatest());

		$this->assertEquals(
			[['api', 'Webhook::token.scope', ['scope' => $scope, 'types' => array_keys(array_intersect_key($typeScopes, array_flip([self::TYPE, self::TYPE_OTHER])), $scope, TRUE)], 'token']],
			$fw->get(),
			'le refus porte le premier droit manquant et les types cochés qui le demandent'
		);

		$this->assertEquals(
			[self::TYPE => $scope],
			WebhookLib::getTypesUnreadable([self::TYPE], [], ApiSetting::getVersionLatest()),
			'un type que la clé ne lit pas est rendu avec le droit qui lui manque'
		);
		$this->assertEquals([], WebhookLib::getTypesUnreadable([self::TYPE], [$scope], ApiSetting::getVersionLatest()), 'et un type lu n\'est pas rendu');

		// Des types refusés ont leur message, la clé n'en ajoute pas un second
		$fw = new \FailWatch();
		$this->build(['types' => ['api.test.webhook.absent'], 'token' => $this->createKey(self::REFERENCE, ['scopes' => []])['id']]);
		$this->assertTrue($fw->has('Webhook::types.unknown'), 'un type hors catalogue garde son refus : '.$fw);
		$this->assertFalse($fw->has('Webhook::token.scope'), 'sans celui de la clé : '.$fw);

		// La clé d'une autre structure s'arrête à l'étape d'avant
		$fw = new \FailWatch();
		$this->build(['token' => $this->createKey(self::REFERENCE_OTHER, ['scopes' => []])['id']]);
		$this->assertTrue($fw->has('Webhook::token.check'), 'une clé d\'une autre structure garde son refus : '.$fw);
		$this->assertFalse($fw->has('Webhook::token.scope'), 'et ses scopes ne sont pas jugés : '.$fw);

	}

	public function testLimit(): void {

		$eAccessToken = $this->createKey(self::REFERENCE);
		$eAccessTokenOther = $this->createKey(self::REFERENCE_OTHER);

		$statuses = [Webhook::PENDING, Webhook::ACTIVE, Webhook::PAUSED, Webhook::DISABLED];

		for($count = 0; $count < ApiSetting::WEBHOOK_LIMIT; $count++) {
			$this->createWebhook($statuses[$count % 4], ['token' => $eAccessToken['id']]);
		}

		$this->assertEquals(ApiSetting::WEBHOOK_LIMIT, Webhook::model()->whereReference(self::REFERENCE)->count(), 'la structure tient sa limite d\'abonnements, dans les quatre états');

		$fw = new \FailWatch();
		$secret = WebhookLib::issue($this->build(['token' => $eAccessToken['id']]));

		$this->assertTrue($fw->has('Webhook::limit'), 'un abonnement de plus est refusé : '.$fw);
		$this->assertEquals(NULL, $secret, 'sans secret rendu');
		$this->assertEquals(ApiSetting::WEBHOOK_LIMIT, Webhook::model()->whereReference(self::REFERENCE)->count(), 'ni ligne écrite');

		$fw = new \FailWatch();
		WebhookLib::issue($this->build(['token' => $eAccessTokenOther['id']], self::REFERENCE_OTHER));

		$this->assertTrue($fw->ok(), 'la limite d\'une structure ne retient pas une autre : '.$fw);

	}

	public function testActiveSelection(): void {

		$eActive = $this->createWebhook(Webhook::ACTIVE);
		$this->createWebhook(Webhook::PENDING);
		$this->createWebhook(Webhook::PAUSED);
		$this->createWebhook(Webhook::DISABLED);
		$this->createWebhook(Webhook::ACTIVE, reference: self::REFERENCE_OTHER);

		$cWebhook = WebhookLib::getActiveByReference(self::REFERENCE);

		$this->assertEquals([$eActive['id']], $cWebhook->getIds(), 'seul l\'abonnement actif de la structure est rendu');

		foreach(['secret', 'secretPrevious', 'challenge'] as $property) {
			$this->assertFalse($cWebhook->first()->offsetExists($property), 'la sélection de l\'émission ne charge pas '.$property);
		}

	}

	public function testRotate(): void {

		$this->setClock('2026-12-01 10:00:00');

		$e = $this->createWebhook(Webhook::ACTIVE);
		$encrypted = $e['secret'];

		$secretNew = WebhookLib::rotate(WebhookLib::getById($e['id']));

		$eStored = WebhookLib::getById($e['id']);

		$this->assertDiffer(ApiSetting::decryptWebhookSecret($encrypted), $secretNew, 'la rotation tire un secret neuf');
		$this->assertEquals($secretNew, ApiSetting::decryptWebhookSecret($eStored['secret']), 'que la base porte chiffré');
		$this->assertEquals($encrypted, $eStored['secretPrevious'], 'le secret d\'avant est gardé, chiffré tel qu\'il l\'était');
		$this->assertEquals(ApiSetting::decryptWebhookSecret($encrypted), ApiSetting::decryptWebhookSecret($eStored['secretPrevious']), 'et se déchiffre en celui que l\'intégrateur a posé, et non en le neuf');
		$this->assertEquals('2026-12-02 10:00:00', $eStored['secretPreviousUntil'], 'pour vingt-quatre heures');

	}

	/**
	 * Une seconde rotation retirerait son délai à l'ancien secret : elle attend qu'il ne signe plus. Un
	 * abonnement qui n'est pas actif ne change pas de secret.
	 */
	public function testRotateRefused(): void {

		$this->setClock('2026-12-01 10:00:00');

		$e = $this->createWebhook(Webhook::ACTIVE);
		WebhookLib::rotate(WebhookLib::getById($e['id']));

		$eStored = WebhookLib::getById($e['id']);

		$fw = new \FailWatch();

		$this->assertEquals(NULL, WebhookLib::rotate($eStored), 'une seconde rotation dans les vingt-quatre heures est refusée');
		$this->assertTrue($fw->has('Webhook::rotation'), 'par le fail qui le dit');
		$this->assertEquals($eStored['secret'], WebhookLib::getById($e['id'])['secret'], 'sans rien écrire');

		$this->setClock('2026-12-02 10:00:00');
		$fw = new \FailWatch();

		$this->assertDiffer(NULL, WebhookLib::rotate($eStored), 'l\'ancien secret ne signant plus, le secret change de nouveau');
		$this->assertTrue($fw->ok(), 'sans fail : '.$fw);

		$ePaused = $this->createWebhook(Webhook::PAUSED);
		$fw = new \FailWatch();

		$this->assertEquals(NULL, WebhookLib::rotate(WebhookLib::getById($ePaused['id'])), 'un abonnement suspendu ne change pas de secret');
		$this->assertTrue($fw->has('Webhook::changed'), 'l\'écran demande de recharger la page');

	}

	public function testDeleteKeepsVerifyAndTest(): void {

		$eAccessToken = $this->createKey(self::REFERENCE);

		$e = $this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]);
		$eKept = $this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]);

		$this->createDelivery($e, WebhookDelivery::VERIFY, ['host' => '93.184.215.14']);
		$this->createDelivery($e, WebhookDelivery::TEST, ['host' => '93.184.215.14']);
		$this->createDelivery($e, WebhookDelivery::EVENT);
		$this->createDelivery($eKept, WebhookDelivery::EVENT);

		WebhookLib::delete($e);

		$this->assertTrue(WebhookLib::getById($e['id'])->empty(), 'l\'abonnement est supprimé');
		$this->assertEquals(1, $this->countDeliveries(self::REFERENCE, WebhookDelivery::EVENT), 'ses envois d\'événements partent avec lui, ceux d\'un autre abonnement restent');
		$this->assertEquals(1, $this->countDeliveries(self::REFERENCE, WebhookDelivery::VERIFY), 'son défi reste, que le plafond de la structure compte');
		$this->assertEquals(1, $this->countDeliveries(self::REFERENCE, WebhookDelivery::TEST), 'son test aussi');

		$this->assertEquals(2, WebhookDeliveryLib::countChallengesByReference(self::REFERENCE), 'le plafond horaire de la structure compte encore le défi et le test de l\'abonnement supprimé');

		WebhookLib::issue($this->build(['token' => $eAccessToken['id']]));

		$this->assertEquals(3, WebhookDeliveryLib::countChallengesByReference(self::REFERENCE), 'recréer un abonnement ne remet pas ce compte à zéro');

	}

}
?>
