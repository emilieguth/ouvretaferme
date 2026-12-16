<?php
namespace structure;

/**
 * `\ApiRoute::read()` rend une ressource à une clé hors de toute requête HTTP, pour l'envoi des webhooks,
 * qui rejoue la lecture à chaque essai. Trois contrats que rien d'autre ne tient :
 *
 * - le corps est celui de `GET <ressource>/{id}`, sans ligne de journal ni quota ;
 * - la clé se juge à chaque lecture sur sa ligne en base, et seule une clé personnelle valable de la
 *   structure demandée lit, sous les contrôles d'un appel HTTP (offre, rôle du porteur, scope) ;
 * - un processus lit pour plusieurs structures à la suite, et aucune ne lit la base d'une autre.
 *
 * La ressource éprouvée est le pluviomètre, dont la table vit dans la base de chaque structure : un même
 * numéro y désigne deux lignes sans rapport.
 *
 * Le fichier vit ici et non avec les tests du cadriciel, qui ne nomme pas le paquet des structures : les cas
 * lisent pour deux structures du décor.
 *
 * Lancement : dev/test package=structure file=ApiRead
 */
class ApiReadTest extends \dev\ApiTest {

	const RESOURCE = 'gauge';

	/** Une route de même forme qu'une lecture, écrite à la main : elle ne porte pas la marque de `ModuleApi::read()`. */
	const ROUTE_UNMARKED = 'devReadUnmarkedProbeAi/{id}';

	/** Une route marquée sous un nom à deux segments : `ApiRoute::read()` ne nomme une ressource que par des lettres. */
	const ROUTE_NESTED = 'devReadNestedProbeAi/sub/{id}';

	/** Une route marquée et sans référence, qui sert la personne d'un jeton officiel et non une structure. */
	const ROUTE_PERSON = 'devReadPersonProbeAi/{id}';

	/** Une route marquée dont le callback lève une action web. */
	const ROUTE_NOT_ACTION = 'devReadNotActionProbeAi/{id}';

	private \structure\Structure $eStructureOther;

	protected function getTransactionModel(): \ModuleModel {
		return new \api\AccessTokenModel();
	}

	/**
	 * Les deux structures se migrent ici, avant toute transaction : `ApiData::authorized()` connecte la
	 * structure de la clé en migrant sa base, et une instruction DDL validerait les clés que le cas vient
	 * d'insérer.
	 */
	public function init(): void {

		$this->eStructureOther = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F2)
			->get();

		if($this->eStructureOther->empty()) {
			throw new \Exception('Structure de référence #'.\structure\FixtureLib::F2.' introuvable : sème le décor par structure/configure/fixtureAi write=1');
		}

		\structure\StructureLib::connectDatabase($this->eStructureOther, migrate: TRUE);

		parent::init();

	}

	public function testReadReturnsTheBodyOfTheHttpCall(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$eAccessToken = $this->createKey($this->eStructure);

		$response = $this->callApi('GET', 'gauge/{id}', get: ['id' => $eGauge['id']]);

		$this->assertEquals(200, $response['status'], 'l\'appel HTTP de référence rend le pluviomètre');

		$output = \ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $eAccessToken, $this->eStructure['id']);

		$this->assertEquals($response['body'], $output, 'la lecture rend le tableau de l\'appel HTTP');
		$this->assertEquals(json_encode($response['body']), json_encode($output), 'et le même JSON, à l\'octet');
		$this->assertEquals($eGauge['id'], $output['id'], 'le pluviomètre demandé');

	}

	public function testReadLeavesNoLogAndNoQuota(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$eAccessToken = $this->createKey($this->eStructure);

		$logs = \api\Log::model()->count();
		$counter = $this->getAccessCounter($this->eStructure['id']);

		\ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $eAccessToken, $this->eStructure['id']);

		$this->assertEquals($logs, \api\Log::model()->count(), 'aucune ligne de journal');
		$this->assertEquals($counter, $this->getAccessCounter($this->eStructure['id']), 'aucun appel compté au quota de la structure');
		$this->assertTrue(\ApiRoute::getLog()->empty(), 'aucun journal en cours après la lecture');

		// Le témoin : le même pluviomètre lu par HTTP laisse sa ligne, sans quoi les égalités ci-dessus ne prouvent rien
		$this->callApi('GET', 'gauge/{id}', get: ['id' => $eGauge['id']]);

		$this->assertEquals($logs + 1, \api\Log::model()->count(), 'l\'appel HTTP, lui, laisse une ligne');

	}

	public function testIdComesFromTheArgumentAndNotFromTheRequest(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$eGaugeOfTheRequest = $this->createGauge($this->eStructure);
		$eAccessToken = $this->createKey($this->eStructure);

		$get = $_GET;

		try {

			$_GET = ['id' => (string)$eGaugeOfTheRequest['id']];

			$output = \ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $eAccessToken, $this->eStructure['id']);

			$this->assertEquals($eGauge['id'], $output['id'], 'le pluviomètre de l\'argument, pas celui de la requête en cours');
			$this->assertEquals(['id' => (string)$eGaugeOfTheRequest['id']], $_GET, 'la requête en cours reste intacte');

		} finally {
			$_GET = $get;
		}

	}

	/** Les arguments d'un appel HTTP passent désormais par `ApiData::$query` : une liste filtrée le reste. */
	public function testHttpArgumentsStillComeFromTheQueryString(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$this->createGauge($this->eStructure);

		$response = $this->callApi('GET', 'gaugeList', get: ['ids' => [(string)$eGauge['id']]]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eGauge['id']], array_column($response['body']['list'], 'id'), 'la liste ne rend que le pluviomètre demandé');

	}

	/**
	 * Le même numéro dans les deux bases, posé exprès : sans la connexion de la structure de la clé à chaque
	 * lecture, la seconde clé lirait la ligne de la première. Le statut distingue les deux lignes.
	 */
	public function testEachKeyReadsItsOwnStructure(): void {

		$id = $this->getFreeGaugeId();

		$this->createGauge($this->eStructure, $id, \toolbox\Gauge::ACTIVE);
		$this->createGauge($this->eStructureOther, $id, \toolbox\Gauge::INACTIVE);

		$eGaugeOnlyOther = $this->createGauge($this->eStructureOther, $id + 1, \toolbox\Gauge::INACTIVE);

		$eAccessToken = $this->createKey($this->eStructure);
		$eAccessTokenOther = $this->createKey($this->eStructureOther);

		$output = \ApiRoute::read(self::VERSION, self::RESOURCE, $id, $eAccessToken, $this->eStructure['id']);
		$this->assertEquals('active', $output['status'], 'la clé de la première structure lit sa ligne');

		$output = \ApiRoute::read(self::VERSION, self::RESOURCE, $id, $eAccessTokenOther, $this->eStructureOther['id']);
		$this->assertEquals('inactive', $output['status'], 'la clé de la seconde lit la sienne, sous le même numéro');
		$this->assertEquals($this->eStructureOther['id'], \structure\Structure::getConnected()['id'], 'et sa structure est connectée');

		$output = \ApiRoute::read(self::VERSION, self::RESOURCE, $id, $eAccessToken, $this->eStructure['id']);
		$this->assertEquals('active', $output['status'], 'la première relit la sienne après la seconde');

		$this->assertEquals(
			[404, 'not_found'],
			$this->getRefusal($eGaugeOnlyOther['id'], $eAccessToken, $this->eStructure['id']),
			'un numéro qui n\'existe que dans l\'autre structure n\'existe pas pour cette clé'
		);

	}

	public function testOnlyALivePersonalKeyReads(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$this->connectOther();

		$keys = [
			'révoquée' => $this->createKey($this->eStructure, ['revoked' => TRUE]),
			'd\'une application tierce' => $this->createKey($this->eStructure, eClient: $this->createClient(isPersonal: FALSE, isOfficial: FALSE)),
			// Personnel et officiel à la fois, ce qu'aucun client n'est : la seule ligne qui isole le refus du client officiel
			'd\'une application officielle' => $this->createKey($this->eStructure, eClient: $this->createClient(isPersonal: TRUE, isOfficial: TRUE)),
			'inconnue' => new \api\AccessToken(['tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0')]),
		];

		foreach($keys as $name => $eAccessToken) {

			$this->assertEquals(
				[401, 'invalid_token'],
				$this->getRefusal($eGauge['id'], $eAccessToken, $this->eStructure['id']),
				'une clé '.$name.' ne lit pas'
			);

			$this->assertEquals($this->eStructureOther['id'], \structure\Structure::getConnected()['id'], 'une clé '.$name.' ne connecte aucune structure');

		}

		$eAccessToken = $this->createKey($this->eStructure);

		$this->assertEquals($eGauge['id'], \ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $eAccessToken, $this->eStructure['id'])['id'], 'la clé lit tant qu\'elle est valable');

		$this->setClock('2037-01-01 00:00:00');

		$this->assertEquals(
			[401, 'invalid_token'],
			$this->getRefusal($eGauge['id'], $eAccessToken, $this->eStructure['id']),
			'la même clé ne lit plus une fois expirée'
		);

	}

	/** Le jeton d'une application officielle nomme sa structure par un en-tête : hors HTTP, un en-tête resté posé ne lui ouvre rien. */
	public function testOfficialTokenIsRefusedEvenWithAStructureHeader(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$this->connectOther();

		$eAccessToken = $this->createKey($this->eStructure, ['reference' => NULL], $this->createClient(isPersonal: FALSE, isOfficial: TRUE));

		try {

			$_SERVER['HTTP_X_STRUCTURE'] = (string)$this->eStructure['id'];

			$this->assertEquals(
				[401, 'invalid_token'],
				$this->getRefusal($eGauge['id'], $eAccessToken, $this->eStructure['id']),
				'le jeton officiel ne lit pas'
			);

		} finally {
			unset($_SERVER['HTTP_X_STRUCTURE']);
		}

		$this->assertEquals($this->eStructureOther['id'], \structure\Structure::getConnected()['id'], 'et ne connecte pas la structure de l\'en-tête');

	}

	public function testKeyIsJudgedAsAnHttpCallIs(): void {

		$eGauge = $this->createGauge($this->eStructure);

		$this->assertEquals(
			[403, 'scope_not_allowed'],
			$this->getRefusal($eGauge['id'], $this->createKey($this->eStructure, ['scopes' => ['commercialisation:read']]), $this->eStructure['id']),
			'une clé sans le scope de la ressource ne la lit pas'
		);

		// L'administrateur de l'autre structure n'est pas de l'équipe de celle-ci
		$eUserForeign = (\api\ApiSetting::$devAccessTokenUser)($this->eStructureOther['id']);

		$this->assertEquals(
			[403, 'user_not_allowed'],
			$this->getRefusal($eGauge['id'], $this->createKey($this->eStructure, ['user' => $eUserForeign]), $this->eStructure['id']),
			'une clé dont le porteur n\'administre pas la structure ne lit pas'
		);

	}

	/** L'élément reçu peut dater d'un essai précédent : c'est la ligne en base qui est jugée. */
	public function testKeyIsReadAgainFromTheDatabase(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$eAccessToken = $this->createKey($this->eStructure);

		\api\AccessTokenLib::revoke($eAccessToken);

		$this->assertFalse($eAccessToken['revoked'], 'l\'élément en mémoire dit encore la clé valable');

		$this->assertEquals(
			[401, 'invalid_token'],
			$this->getRefusal($eGauge['id'], $eAccessToken, $this->eStructure['id']),
			'la clé révoquée depuis ne lit plus'
		);

	}

	public function testKeyOfAnotherStructureIsRefused(): void {

		$id = $this->getFreeGaugeId();

		$this->createGauge($this->eStructure, $id, \toolbox\Gauge::ACTIVE);
		$this->createGauge($this->eStructureOther, $id, \toolbox\Gauge::INACTIVE);

		$this->connectOther();

		$this->assertEquals(
			[400, 'structure_mismatch'],
			$this->getRefusal($id, $this->createKey($this->eStructure), $this->eStructureOther['id']),
			'une clé valable d\'une structure ne lit pas pour une autre'
		);

		$this->assertEquals($this->eStructureOther['id'], \structure\Structure::getConnected()['id'], 'et sa structure n\'est pas connectée');

		// Le code par lequel l'appelant coupe un abonnement dont la clé est morte ne dépend pas de la structure demandée
		$this->assertEquals(
			[401, 'invalid_token'],
			$this->getRefusal($id, $this->createKey($this->eStructure, ['revoked' => TRUE]), $this->eStructureOther['id']),
			'une clé révoquée sort en 401 sous une autre structure aussi'
		);

	}

	public function testOnlyTheReadRouteOfAResourceIsRead(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$eAccessToken = $this->createKey($this->eStructure);

		$this->registerProbeRoute(self::ROUTE_UNMARKED, fn(\ApiData $data) => $data->push('probe', TRUE), read: FALSE);
		$this->registerProbeRoute(self::ROUTE_NESTED, fn(\ApiData $data) => $data->push('probe', TRUE), read: TRUE);
		$this->registerProbeRoute(self::ROUTE_PERSON, fn(\ApiData $data) => $data->push('probe', TRUE), read: TRUE, reference: FALSE);

		try {

			$resources = [
				'gaugeList' => 'une liste',
				'gauge/{id}' => 'un motif de route',
				'gauge/{id}/x' => 'une sous-route',
				'gauge/'.$eGauge['id'] => 'une adresse',
				'devRouteThatDoesNotExist' => 'un nom inconnu',
				'' => 'un nom vide',
				explode('/', self::ROUTE_UNMARKED)[0] => 'une route de même forme sans la marque d\'une lecture',
				substr(self::ROUTE_NESTED, 0, -strlen('/{id}')) => 'une lecture posée sous un nom à deux segments',
				explode('/', self::ROUTE_PERSON)[0] => 'une lecture sans référence',
			];

			foreach($resources as $resource => $name) {

				$this->assertEquals(
					[403, 'route_not_allowed'],
					$this->getRefusal($eGauge['id'], $eAccessToken, $this->eStructure['id'], (string)$resource),
					$name.' ne se lit pas'
				);

			}

		} finally {
			$this->forgetProbeRoutes();
		}

	}

	public function testMissingResourceIsNotFound(): void {

		$eAccessToken = $this->createKey($this->eStructure);

		$this->assertEquals(
			[404, 'not_found'],
			$this->getRefusal($this->getFreeGaugeId(), $eAccessToken, $this->eStructure['id']),
			'un numéro que la structure ne porte pas'
		);

		$this->registerProbeRoute(self::ROUTE_NOT_ACTION, fn(\ApiData $data) => throw new \NotExistsAction('Interne'), read: TRUE);

		try {

			$this->assertEquals(
				[404, 'not_found'],
				$this->getRefusal(1, $eAccessToken, $this->eStructure['id'], explode('/', self::ROUTE_NOT_ACTION)[0]),
				'une action web levée par la ressource sort dans le contrat de l\'API'
			);

		} finally {
			$this->forgetProbeRoutes();
		}

	}

	/**
	 * `ApiSetting::VERSIONS` ne porte qu'une version : une seconde se simule en disant les routes chargées
	 * sous une autre, par l'état que lit la garde.
	 */
	public function testRoutesLoadedUnderAnotherVersionAreNotServed(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$eAccessToken = $this->createKey($this->eStructure);

		// Une première lecture charge les routes : l'état à remettre est celui d'un processus qui a déjà servi
		\ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $eAccessToken, $this->eStructure['id']);

		$versionLoaded = new \ReflectionProperty(\ApiRoute::class, 'versionLoaded');
		$version = new \ReflectionProperty(\ApiRoute::class, 'version');

		$this->assertEquals(self::VERSION, $versionLoaded->getValue(), 'la version des routes chargées est retenue');

		// Des ressources exposées une à une (`ApiRoute::expose()`) ne laissent rien à charger au premier appel, qui retient la version quand même
		$versionLoaded->setValue(NULL, NULL);

		\ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $eAccessToken, $this->eStructure['id']);

		$this->assertEquals(self::VERSION, $versionLoaded->getValue(), 'elle l\'est aussi quand il ne restait rien à charger');

		try {

			$versionLoaded->setValue(NULL, '0.0zz');

			$this->assertEquals(
				[500, 'internal_error'],
				$this->getRefusal($eGauge['id'], $eAccessToken, $this->eStructure['id']),
				'la lecture refuse des routes chargées sous une autre version'
			);

			$this->assertEquals(500, $this->callApi('GET', 'gauge/{id}', get: ['id' => $eGauge['id']])['status'], 'l\'appel HTTP aussi');

		} finally {
			$versionLoaded->setValue(NULL, self::VERSION);
			$version->setValue(NULL, self::VERSION);
		}

		$this->assertEquals($eGauge['id'], \ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $eAccessToken, $this->eStructure['id'])['id'], 'la version des routes se lit de nouveau');

	}

	/** Chaque lecture instancie la ressource : ses éléments ne se déclarent qu'une fois, pour un processus qui lit sans fin. */
	public function testReadingAgainDeclaresNoElementAgain(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$eAccessToken = $this->createKey($this->eStructure);

		\ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $eAccessToken, $this->eStructure['id']);

		$elements = new \ReflectionProperty(\Api::class, 'elements');
		$declared = count($elements->getValue()['toolbox\\Gauge']);

		\ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $eAccessToken, $this->eStructure['id']);
		$this->callApi('GET', 'gauge/{id}', get: ['id' => $eGauge['id']]);

		$this->assertEquals(1, $declared, 'le pluviomètre déclare un élément');
		$this->assertEquals($declared, count($elements->getValue()['toolbox\\Gauge']), 'une lecture et un appel de plus n\'en déclarent pas d\'autre');

	}

	/** Le statut et le code du refus d'une lecture, qui doit refuser. */
	private function getRefusal(int $id, \api\AccessToken $eAccessToken, int $reference, string $resource = self::RESOURCE): array {

		try {

			\ApiRoute::read(self::VERSION, $resource, $id, $eAccessToken, $reference);

		} catch(\ApiException $e) {

			return [$e->getStatusCode(), $e->getCode()];

		}

		return [200, ''];

	}

	/** Connecte l'autre structure par une lecture valable, pour qu'un refus qui suit montre s'il a changé la connexion. */
	private function connectOther(): void {

		$eGauge = $this->createGauge($this->eStructureOther);

		\ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $this->createKey($this->eStructureOther), $this->eStructureOther['id']);

		if(\structure\Structure::getConnected()['id'] !== $this->eStructureOther['id']) {
			throw new \Exception('La lecture valable n\'a pas connecté la structure #'.$this->eStructureOther['id']);
		}

	}

	/**
	 * Une clé personnelle valable de la structure, portée par un de ses administrateurs, que `$values` abîme
	 * d'une colonne.
	 *
	 * La clé s'insère directement : `PersonalAccessTokenLib::issue()` signe un JWT avec la paire RSA, qui n'est
	 * pas versionnée, et rien de ce que le test mesure ne dépend de la signature. Hors `build()`, qui jugerait le
	 * nom et les scopes postés par l'écran des clés : le cas veut exactement ces colonnes, dont celles qu'aucun
	 * formulaire ne poste (`revoked`, le client, une référence vide).
	 */
	private function createKey(\structure\Structure $eStructure, array $values = [], \api\Client $eClient = new \api\Client()): \api\AccessToken {

		if($eClient->empty()) {
			$eClient = \api\ClientLib::getPersonalClient();
		}

		$eAccessToken = new \api\AccessToken($values + [
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => $eClient,
			'user' => (\api\ApiSetting::$devAccessTokenUser)($eStructure['id']),
			'reference' => $eStructure['id'],
			'name' => 'zzTest clé',
			'scopes' => \api\ApiSetting::PERSONAL_SCOPE_NAMES,
			'expiryDateTime' => '2036-01-01 00:00:00',
			'revoked' => FALSE,
		]);

		\api\AccessToken::model()->insert($eAccessToken);

		return $eAccessToken;

	}

	private function createClient(bool $isPersonal, bool $isOfficial): \api\Client {

		$eClient = new \api\Client([
			'clientId' => 'zzTest-read-'.bin2hex(random_bytes(8)),
			'name' => 'zzTest application',
			'secret' => bin2hex(random_bytes(16)),
			'redirectUris' => ['https://example.org/callback'],
			'isConfidential' => TRUE,
			'isPersonal' => $isPersonal,
			'isOfficial' => $isOfficial,
		]);

		// Insertion directe : build() refuserait un clientId qu'aucun formulaire ne poste, et le décor veut
		// exactement ces valeurs, dont une paire qu'aucun client réel ne porte
		\api\Client::model()->insert($eClient);

		return $eClient;

	}

	/**
	 * Un pluviomètre de la ferme entière, écrit dans la base de sa structure, sous un numéro choisi quand le cas
	 * en demande un.
	 *
	 * Par le modèle, hors `build()` et hors Lib : `build()` ne vérifierait que la zone, que le pluviomètre n'a
	 * pas, et `GaugeLib::create()` inscrirait la pluviométrie parmi les outils de la structure, que le cas ne
	 * lit pas.
	 */
	private function createGauge(\structure\Structure $eStructure, ?int $id = NULL, string $status = \toolbox\Gauge::ACTIVE): \toolbox\Gauge {

		return \structure\StructureLib::runByStructures(new \Collection([$eStructure]), function(\structure\Structure $eStructure) use ($id, $status): \toolbox\Gauge {

			$eGauge = new \toolbox\Gauge([
				'structure' => $eStructure,
				'zone' => new \map\Zone(),
				'status' => $status,
			]);

			if($id !== NULL) {
				$eGauge['id'] = $id;
			}

			\toolbox\Gauge::model()->insert($eGauge);

			return $eGauge;

		})[$eStructure['id']];

	}

	/** Un numéro que ni l'une ni l'autre base ne porte, pas plus que le suivant. */
	private function getFreeGaugeId(): int {

		$maximums = \structure\StructureLib::runByStructures(
			new \Collection([$this->eStructure, $this->eStructureOther]),
			fn() => (int)\toolbox\Gauge::model()->getValue(new \Sql('MAX(id)', 'int'))
		);

		return max($maximums) + 1;

	}

	private function getAccessCounter(int $reference): int {

		return (int)\api\Access::model()
			->whereReference($reference)
			->getValue(new \Sql('SUM(counter)', 'int'));

	}

	/**
	 * \Api::$routes est privée, et la documentation la lit déjà par réflexion
	 * (\dev\ApiDocLib::getRouteInfoForClass()). L'y écrire est le seul moyen d'éprouver une route que le produit
	 * n'expose pas.
	 */
	private function registerProbeRoute(string $route, \Closure $callback, bool $read, bool $reference = TRUE): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');

		$routes = $property->getValue();

		$routes['GET'][$route] = [
			'requestMethod' => 'GET',
			'requestRoute' => $route,
			'class' => ApiReadProbe::class,
			'id' => FALSE,
			'callback' => $callback,
			'arguments' => [],
			'scope' => 'production:read',
			'reference' => $reference,
			'read' => $read
		];

		$property->setValue(NULL, $routes);

	}

	/** Les routes ne survivent pas au cas : le registre est statique, les tests suivants les verraient. */
	private function forgetProbeRoutes(): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');

		$routes = $property->getValue();

		unset($routes['GET'][self::ROUTE_UNMARKED], $routes['GET'][self::ROUTE_NESTED], $routes['GET'][self::ROUTE_PERSON], $routes['GET'][self::ROUTE_NOT_ACTION]);

		$property->setValue(NULL, $routes);

	}

}

/**
 * La ressource des sondes. Elle étend \Api et non \ModuleApi : les cas ne portent sur aucun module, et
 * \ApiData en a seulement besoin pour instancier la classe de la route et lui faire lire ses arguments,
 * qu'elle n'a pas.
 */
class ApiReadProbe extends \Api {

	public string $scopeName = 'production';

}
?>
