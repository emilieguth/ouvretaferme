<?php
class ApiRoute {

	private static ?string $version = NULL;

	private static array $autoloadCallback = [];

	/**
	 * La version sous laquelle les ressources du processus ont posé leurs routes, que `$version` ne dit pas :
	 * `setVersion()` la réécrit à chaque appel, et le registre des routes ne se charge qu'une fois.
	 */
	private static ?string $versionLoaded = NULL;

	// PHP n'admet pas de new dans l'initialiseur d'une propriété : elles restent non initialisées jusqu'au premier appel d'API
	private static \api\Log $eLog;
	private static \api\AccessToken $eAccessToken;

	public static function getVersion(): string {
		return self::$version ?? throw new ApiException('Missing API version', 'missing_api_version', 500, []);
	}

	public static function getOrigin(): ?string {
		return self::getLog()->notEmpty() ? 'api' : NULL;
	}

	public static function getLog(): \api\Log {
		return self::$eLog ?? new \api\Log();
	}

	/**
	 * Le jeton de l'appel en cours, authentifié par `run()`, vide hors d'un appel. Sous une clé personnelle, il est
	 * le seul à nommer la personne qui a délégué l'appel : le compte en ligne est alors le compte d'API
	 * (`ApiData::getUserActing()`).
	 */
	public static function getAccessToken(): \api\AccessToken {
		return self::$eAccessToken ?? new \api\AccessToken();
	}

	public static function setVersion(string $version): void {
		if(in_array($version, \api\ApiSetting::VERSIONS)) {
			self::$version = $version;
		} else {
			throw new ApiException('Unknown version', 'invalid_api_version', 400, []);
		}
	}

	public static function autoload(Closure $autoloadCallback): void {
		self::$autoloadCallback[] = $autoloadCallback;
	}

	public static function expose(string $class): void {

		$newClass = $class.'_'.str_replace('.', '_', self::getVersion()).'Api';
		new $newClass();

	}

	public static function run(string $version, string $route): void {

		$errors = [];
		$eLog = new \api\Log();
		$routeInfo = NULL;

		$inTransaction = self::isInTransaction();

		try {

			if($version === '') {
				throw new ApiException('Bad request', 'bad_request', 400, []);
			}

			self::loadRoutes($version);

			if($route === '') {
				throw new ApiException('Missing route', 'missing_route', 400, []);
			}

			$routeInfo = Api::getRoute($route, GET('id'));

			if(\user\ThrottleLib::acceptApi() === FALSE) {
				throw new RateLimitApiException('Too many failed authentications from this address, retry later', 'rate_limit_authentication', [], \user\ThrottleLib::WINDOW_API);
			}

			[
				$eAccessToken,
				$authorizedScopes
			] = self::getAuthorization();

			$data = new ApiData(
				$routeInfo,
				$eAccessToken,
				$authorizedScopes
			);
			$data->query = $_GET;

			$eLog = \api\LogLib::createFromRoute($routeInfo, $eAccessToken);
			self::$eLog = $eLog;
			self::$eAccessToken = $eAccessToken;

			\api\RateLimitLib::validateAccessToken($eAccessToken);

			// Une route sans référence (`Api::setRoute()`) sert la personne du jeton et non une structure : seul
			// un jeton officiel, qui n'en porte aucune, l'ouvre. Une clé de structure y lirait ce que sa personne
			// voit dans d'autres structures que la sienne.
			if(
				$routeInfo['reference'] === FALSE and
				$eAccessToken->isOfficial() === FALSE
			) {
				throw new ApiException('Route \''.$routeInfo['requestRoute'].'\' is reserved', 'route_not_allowed', 403, ['route' => $routeInfo['requestRoute']]);
			}

			$data->authorized();

			self::validateScope($data, $routeInfo['scope']);
			self::loadInput($data, $routeInfo);

			($routeInfo['callback'])($data);

			$file = $data->getFile();

			if($file !== NULL) {

				// Le journal garde le nom du fichier, pas son contenu, qu'une colonne JSON ne porte pas.
				\api\LogLib::updateResponse($eLog, \api\Log::SUCCESS, ['filename' => $file['filename']], $data->httpCode);

				if($file['contentType'] === NULL) {
					$action = new PdfAction($file['content'], $file['filename']);
				} else {
					header('X-Content-Type-Options: nosniff');
					$action = new DataAction($file['content'], $file['contentType'], $file['filename']);
				}

			} else {

				$output = $data->getOutput();

				\api\LogLib::updateResponse($eLog, \api\Log::SUCCESS, $data->getLoggedOutput(), $data->httpCode);

				if($output) {
					$action = new JsonAction($output);
				} else {
					$action = new VoidAction();
				}

			}

			$action->setStatusCode($data->httpCode);

			throw $action;

		} catch(AuthentificationApiException $e) {

			\user\ThrottleLib::failApi();

			$errors[] = [
				'type' => 'authentication_error',
				'code' => $e->getCode(),
				'message' => $e->getOutputMessage()
			];

			// Un refus d'authentification précède la création du journal : sans cette ligne, un appel
			// refusé ne laisse aucune trace sur l'écran de clés de la structure dont il employait la
			// clé. L'exception ne porte un jeton que si le serveur l'a signé lui-même.
			$eLog = self::logRefusal($e->eAccessToken, $routeInfo, $route);

			$errorStatus = \api\Log::ERROR;

		} catch(ResourceApiException $e) {

			$errors = self::getResourceErrors($e->fw);

			$errorStatus = \api\Log::ERROR;

		} catch(RateLimitApiException $e) {

			$errors[] = [
				'type' => 'api_error',
				'code' => $e->getCode(),
				'message' => $e->getOutputMessage()
			];

			$errorStatus = \api\Log::RATE_LIMIT;

		} catch(ApiException $e) {

			// Un refus sans détail garde sa forme, type, code et message : la clé data n'apparaît pas à null
			$errors[] = [
				'type' => 'api_error',
				'code' => $e->getCode(),
				'message' => $e->getOutputMessage()
			] + ($e->getData() === NULL ? [] : ['data' => $e->getData()]);

			// Version vide ou inconnue, route vide ou inconnue, clés du serveur absentes : ces refus
			// tombent avant que le journal existe, et l'appel ne laissait alors aucune trace sur
			// l'écran de clés de la structure dont il employait la clé. Les refus postérieurs ont déjà
			// leur ligne, que ce garde préserve.
			if($eLog->empty()) {
				$eLog = self::logRefusal(self::getRefusalAccessToken(), $routeInfo, $route);
			}

			$errorStatus = \api\Log::ERROR;

		} catch(NotAction $notAction) {

			$e = self::getNotActionException($notAction);

			$errors[] = [
				'type' => 'api_error',
				'code' => $e->getCode(),
				'message' => $e->getOutputMessage()
			];

			$errorStatus = \api\Log::ERROR;

		} catch(FailAction $failAction) {

			// Un Lib qui refuse par `$fw->validate()` : l'action se rendait telle quelle, en 200 et en
			// texte, et l'appelant tenait pour fait un geste refusé. Ses fails sortent comme ceux d'une
			// propriété. La transaction que le Lib a laissée ouverte emporterait la ligne du journal.
			self::rollBackOwnTransaction($inTransaction);

			$e = new ResourceApiException($failAction->getFailWatch());

			$errors = self::getResourceErrors($e->fw);

			$errorStatus = \api\Log::ERROR;

		} catch(Action $action) {

			// La réponse elle-même, levée plus haut, et toute action qu'une ressource lève exprès.
			throw $action;

		} catch(\Throwable $throwable) {

			// Une ressource qui lève hors du contrat (TypeError, ElementException) : sans ce catch,
			// l'erreur remontait au gestionnaire de Route.php, l'appelant recevait un 500 sans corps et
			// la ligne du journal restait à `created`. L'erreur reste tracée, et son message, interne,
			// ne sort pas d'ici.
			// Une transaction que la ressource a laissée ouverte emporterait la trace et la ligne du
			// journal : elle se défait d'abord, comme le fait ce gestionnaire.
			self::rollBackOwnTransaction($inTransaction);

			\dev\ErrorPhpLib::handle($throwable);

			$e = new ApiException('Internal error', 'internal_error', 500, []);

			$errors[] = [
				'type' => 'api_error',
				'code' => $e->getCode(),
				'message' => $e->getOutputMessage()
			];

			$errorStatus = \api\Log::ERROR;

		} finally {

			// Toute sortie de l'appel, réponse, refus ou action qu'une ressource lève exprès, rend l'appel et son
			// jeton au processus vides : une ligne de commande qui enchaîne les appels lirait sinon le précédent.
			self::$eLog = new \api\Log();
			self::$eAccessToken = new \api\AccessToken();

		}

		$action = new JsonAction($errors);
		$action->setStatusCode($e->getStatusCode());

		if($e instanceof RateLimitApiException) {
			header('Retry-After: '.$e->retryAfter);
		}

		if($eLog->notEmpty()) {
			\api\LogLib::updateResponse($eLog, $errorStatus, $errors, $e->getStatusCode());
		}

		throw $action;

	}

	/**
	 * Le corps que rendrait `GET <resource>/{id}` à la clé `$eAccessToken`, pour un appelant qui n'est pas une
	 * requête HTTP : l'envoi d'un webhook, qui rejoue la lecture à chaque essai. Ne se lisent ainsi que les routes
	 * posées par `ModuleApi::read()`, sans ligne de journal ni quota, l'appel n'étant pas celui d'un client.
	 *
	 * La clé se relit en base, l'élément reçu pouvant dater d'un essai précédent, et se juge comme `run()` juge
	 * un appel (`authorizeKey()`). `$reference` est la structure pour laquelle l'appelant lit : une clé d'une
	 * autre structure est refusée ici, pour que l'égalité ne repose sur aucun appelant.
	 *
	 * Rend le tableau que `run()` encode en JSON, ou lève une `ApiException` qui porte le statut du refus et son
	 * code, vide pour un identifiant qui n'en est pas un ou pour une lecture que le module refuse par une
	 * `FailAction` (`ResourceApiException`), que le même essai refuserait encore. Toute autre erreur monte
	 * telle quelle, l'appelant décidant de ce qu'un essai en fait.
	 *
	 * Comme un appel HTTP, une lecture qui passe le contrôle de la clé laisse sa structure connectée et le
	 * compte de l'API en ligne, et la première connexion d'une structure migre sa base, ce qui valide une
	 * transaction ouverte. Elle s'appelle donc d'un processus qui ne sert personne et hors de toute transaction,
	 * jamais d'une requête : `authorized()` y lirait aussi l'en-tête `X-Structure` de celle-ci.
	 */
	public static function read(string $version, string $resource, int $id, \api\AccessToken $eAccessToken, int $reference): array {

		$eAccessToken->expects(['tokenId']);

		self::loadRoutes($version);

		$routeInfo = Api::getReadRoute($resource);

		$eAccessTokenRead = \api\AccessTokenLib::getByTokenId($eAccessToken['tokenId']);

		if($eAccessTokenRead->empty()) {
			throw new AuthentificationApiException('Invalid token', 'invalid_token', 401, []);
		}

		$data = new ApiData(
			$routeInfo,
			$eAccessTokenRead,
			$eAccessTokenRead['scopes']
		);
		$data->query = ['id' => (string)$id];

		return self::execute($data, fn() => self::authorizeKey($data, $reference));

	}

	/**
	 * Le corps que rendrait la route `GET <route>` au jeton OAuth `$eAccessToken`, pour un appelant qui sert déjà une
	 * requête que ce jeton a ouverte et qui en a validé la signature : le serveur MCP, dont chaque outil lit une route
	 * de l'API. `$query` tient lieu de query string, des chaînes comme `$_GET`, l'identifiant d'une route
	 * `<resource>/{id}` sous `id` ; `$scopes` sont ceux que porte le jeton signé.
	 *
	 * Seules se lisent les routes GET d'une structure qui rendent un corps, sans quota : l'appelant compte l'appel qu'il
	 * sert. Une route qui rend un fichier se joue, puis se refuse en `route_not_allowed`. Le jeton se juge comme `run()`
	 * juge un appel (`ApiData::authorized()`), à chaque lecture, puis le scope de la route. Sous la requête de
	 * l'appelant, `authorized()` relit aussi son en-tête `X-Structure`, qui ne peut y rendre qu'un refus
	 * `structure_mismatch`, et la première connexion d'une structure migre sa base, ce qui valide une transaction
	 * ouverte.
	 *
	 * Comme sous `run()`, la lecture d'une route résolue laisse une ligne de journal close sur toute sortie, à l'adresse
	 * `/<version>/<route>?<query>` que l'appel nomme, pour que la structure voie ce que lit l'application qu'elle a
	 * reliée. La ligne ne garde le corps que d'un refus : une lecture réussie ne laisse rien à relire, et son corps
	 * pèse jusqu'à des centaines de Ko, plusieurs fois par question d'un agent. Le journal et le jeton d'un appel
	 * englobant se retrouvent en sortant.
	 *
	 * Rend le tableau que `run()` encode en JSON, ou lève une `ApiException` qui porte le statut du refus et son
	 * code, comme `read()`. Toute autre erreur monte telle quelle.
	 */
	public static function readRoute(string $version, string $route, array $query, \api\AccessToken $eAccessToken, array $scopes): array {

		$inTransaction = self::isInTransaction();

		self::loadRoutes($version);

		$routeInfo = Api::getRoute($route, (string)($query['id'] ?? ''), 'GET');

		if($routeInfo['reference'] === FALSE) {
			throw new ApiException('Route \''.$routeInfo['requestRoute'].'\' is reserved', 'route_not_allowed', 403, ['route' => $routeInfo['requestRoute']]);
		}

		$data = new ApiData(
			$routeInfo,
			$eAccessToken,
			$scopes
		);
		$data->query = $query;

		$previousLog = self::getLog();
		$previousAccessToken = self::getAccessToken();

		// Composée et non concaténée : une valeur de l'agent qui porte `&` ou `=` ne doit pas se lire comme un paramètre
		$queryString = http_build_query(array_diff_key($query, ['id' => TRUE]), '', '&', PHP_QUERY_RFC3986);
		$requestUrl = '/'.$version.'/'.str_replace('{id}', (string)($query['id'] ?? ''), $routeInfo['requestRoute']).($queryString === '' ? '' : '?'.$queryString);

		$eLog = \api\LogLib::createFromRoute($routeInfo, $eAccessToken, $requestUrl);

		self::$eLog = $eLog;
		self::$eAccessToken = $eAccessToken;

		try {

			$output = self::execute($data, function() use($data) {
				$data->authorized();
				self::validateScope($data, $data->routeInfo['scope']);
			});

			// Un fichier (`pushPdf()`, `pushFile()`) ne se rend pas en tableau
			if($data->getFile() !== NULL) {
				throw new ApiException('Route \''.$routeInfo['requestRoute'].'\' returns a file', 'route_not_allowed', 403, ['route' => $routeInfo['requestRoute']]);
			}

			\api\LogLib::updateResponse($eLog, \api\Log::SUCCESS, NULL, $data->httpCode);

			return $output;

		} catch(\Throwable $e) {

			// Une transaction qu'un Lib laisse ouverte sur son refus emporterait sinon la clôture du journal
			self::rollBackOwnTransaction($inTransaction);

			\api\LogLib::updateResponse($eLog, \api\Log::ERROR, self::getErrors($e), ($e instanceof ApiException) ? $e->getStatusCode() : 500);

			throw $e;

		} finally {
			self::$eLog = $previousLog;
			self::$eAccessToken = $previousAccessToken;
		}

	}

	/**
	 * L'écriture que ferait `<method> <route>` au jeton OAuth `$eAccessToken`, pour un appelant qui sert déjà une requête
	 * que ce jeton a ouverte et qui en a validé la signature : le serveur MCP, dont un outil écrit par une route de
	 * l'API. `$route` est une route `<resource>/{id}…` et `$id` son identifiant, ou une route sans identifiant et `$id`
	 * NULL, comme une écriture en lot ; `$body` est le corps JSON qu'un client enverrait, jugé comme celui d'une requête
	 * et jamais lu dans `php://input`, qui porte la requête de l'appelant ; `$scopes` sont ceux que porte le jeton signé.
	 *
	 * Seules s'écrivent les routes POST, PUT et PATCH d'une structure, et DELETE sur un élément, sans corps : un DELETE
	 * sans identifiant viserait une collection entière, et la route d'un élément ne lit aucun corps, qu'un appelant
	 * croirait appliqué. Comme sous `run()`, l'appel laisse une ligne de journal close sur toute sortie, à l'adresse
	 * `/<version>/<route>` que l'appel nomme, et les traces de l'écriture la citent (`getOrigin()`) ; le jeton se juge
	 * par `ApiData::authorized()`, puis le scope de la route. Sans quota : l'appelant compte l'appel qu'il sert. Le
	 * journal et le jeton d'un appel englobant se retrouvent en sortant.
	 *
	 * La route d'un `ModuleApi` s'écrit dans une transaction ouverte une fois le jeton jugé, validée au succès et
	 * défaite sur toute erreur, y compris un refus qu'une route lève après avoir écrit ; sous la transaction d'un
	 * appelant, elle se rend au niveau d'entrée sans rien défaire. Une autre route n'en tient pas, et un refus levé
	 * après son écriture la laisse écrite, comme sous `run()`. Une route qui rend un fichier se refuse après s'être
	 * jouée.
	 *
	 * Rend le tableau que `run()` encode en JSON, ou lève l'exception du refus, que `getErrors()` met dans le contrat
	 * d'erreur de l'API.
	 */
	public static function writeRoute(string $version, string $method, string $route, ?int $id, string $body, \api\AccessToken $eAccessToken, array $scopes): array {

		$inTransaction = self::isInTransaction();

		if(
			in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], TRUE) === FALSE or
			($method === 'DELETE' and $id === NULL)
		) {
			throw new ApiException('Method '.$method.' not allowed on route \''.$route.'\'', 'method_not_allowed', 405, ['route' => $route, 'method' => $method]);
		}

		if($method === 'DELETE' and $body !== '') {
			throw new ApiException('Method DELETE takes no body on route \''.$route.'\'', 'body_not_allowed', 400, ['route' => $route]);
		}

		// Avant `getRoute()`, qui rendrait la route à `{id}` pour un identifiant vide
		if(str_contains($route, '{id}') !== ($id !== NULL)) {
			throw new ApiException('Route \''.$route.'\' is reserved', 'route_not_allowed', 403, ['route' => $route]);
		}

		self::loadRoutes($version);

		$routeInfo = Api::getRoute($route, (string)$id, $method);

		if(
			$routeInfo['reference'] === FALSE or
			$routeInfo['id'] !== ($id !== NULL)
		) {
			throw new ApiException('Route \''.$routeInfo['requestRoute'].'\' is reserved', 'route_not_allowed', 403, ['route' => $routeInfo['requestRoute']]);
		}

		$data = new ApiData(
			$routeInfo,
			$eAccessToken,
			$scopes
		);
		$data->query = ($id === NULL) ? [] : ['id' => (string)$id];
		$data->requestBody = $body;

		$previousLog = self::getLog();
		$previousAccessToken = self::getAccessToken();

		$eLog = \api\LogLib::createFromRoute($routeInfo, $eAccessToken, '/'.$version.'/'.str_replace('{id}', (string)$id, $routeInfo['requestRoute']));

		self::$eLog = $eLog;
		self::$eAccessToken = $eAccessToken;

		$transaction = NULL;

		try {

			$output = self::execute($data, function() use($data, &$transaction) {

				$data->authorized();
				self::validateScope($data, $data->routeInfo['scope']);

				if($data->api instanceof ModuleApi) {
					$transaction = self::beginTransactionOf($data->api->getNewModel($data)) ?? throw new Exception('The transaction of the write is not found');
				}

			});

			// Un fichier (`pushPdf()`, `pushFile()`) ne se rend pas en tableau
			if($data->getFile() !== NULL) {
				throw new ApiException('Route \''.$routeInfo['requestRoute'].'\' returns a file', 'route_not_allowed', 403, ['route' => $routeInfo['requestRoute']]);
			}

			self::endTransactionOf($transaction, TRUE);

			\api\LogLib::updateResponse($eLog, \api\Log::SUCCESS, $data->getLoggedOutput(), $data->httpCode);

			return $output;

		} catch(\Throwable $e) {

			self::endTransactionOf($transaction, FALSE);

			// Une transaction qu'un Lib laisse ouverte sur son refus emporterait sinon la clôture du journal
			self::rollBackOwnTransaction($inTransaction);

			\api\LogLib::updateResponse($eLog, \api\Log::ERROR, self::getErrors($e), ($e instanceof ApiException) ? $e->getStatusCode() : 500);

			throw $e;

		} finally {
			self::$eLog = $previousLog;
			self::$eAccessToken = $previousAccessToken;
		}

	}

	/**
	 * Ouvre une transaction sur le modèle d'une ressource et note sur quel serveur, avec sa pile d'avant : le modèle ne
	 * le dit pas, seule la pile qui monte le désigne. Sert l'écriture de `writeRoute()` et le verrou d'une
	 * modification (`ModuleApi::beginLock()`), d'où sa visibilité publique. NULL si aucune pile n'a monté.
	 */
	public static function beginTransactionOf(ModuleModel $m): ?array {

		$states = ModuleModel::getTransactionStates();

		$m->beginTransaction();

		foreach(ModuleModel::getTransactionStates() as $server => $state) {

			// Un serveur sans connexion avant `beginTransaction()` n'apparait qu'après, sa pile partant de 0
			$stack = $states[$server]['stack'] ?? 0;

			if($state['stack'] > $stack) {
				return ['model' => $m, 'server' => $server, 'stack' => $stack];
			}

		}

		return NULL;

	}

	/**
	 * Valide la transaction de `beginTransactionOf()`, ou la défait quand l'écriture a échoué. La défaite ne touche que
	 * ce que la transaction a ouvert : sous la transaction d'un appelant (un test), la pile redescend à celle de
	 * l'entrée par `commit()`, `rollBack()` vidant toute la pile.
	 */
	public static function endTransactionOf(?array $transaction, bool $success): void {

		if($transaction === NULL) {
			return;
		}

		[
			'model' => $m,
			'server' => $server,
			'stack' => $entry
		] = $transaction;

		if($success) {
			$m->commit();
			return;
		}

		$stack = ModuleModel::getTransactionStates()[$server]['stack'];

		if($stack <= $entry) {
			return;
		}

		if($entry === 0) {
			$m->rollBack();
		} else {

			for($depth = $stack; $depth > $entry; $depth--) {
				$m->commit();
			}

		}

	}

	/**
	 * La lecture d'une route hors d'une requête HTTP, `$authorize` jugeant le jeton : les refus d'un Lib rendus dans
	 * le contrat d'erreur de l'API, comme `run()` les rend.
	 */
	private static function execute(ApiData $data, Closure $authorize): array {

		try {

			$authorize();
			self::loadInput($data, $data->routeInfo);

			($data->routeInfo['callback'])($data);

		} catch(NotAction $notAction) {
			throw self::getNotActionException($notAction);
		} catch(FailAction $failAction) {
			throw new ResourceApiException($failAction->getFailWatch());
		}

		return $data->getOutput();

	}

	/**
	 * Le scope que demande la route de lecture d'une ressource (`Api::getReadRoute()`), pour qui doit dire ou
	 * juger ce qu'une clé relit sans appeler la route : la souscription d'un abonnement à un type d'événement.
	 *
	 * Charge les routes de `$version`, comme `read()`. Deux conséquences pour l'appelant :
	 * - la version du processus est verrouillée à celle-ci (`loadRoutes()`) : un second appel sous une autre
	 *   version lève. `$version` est donc celle que l'abonnement porte ou portera, lue à un seul endroit,
	 *   jamais une constante récrite ;
	 * - le premier appel du processus joue tous les autoload de l'API et instancie chaque ressource exposée.
	 *
	 * Ne lit ni clé ni structure, et ne connecte personne. Une ressource sans route de lecture lève
	 * `route_not_allowed`, comme dans `read()`.
	 */
	public static function getReadScope(string $version, string $resource): string {

		self::loadRoutes($version);

		return Api::getReadRoute($resource)['scope'];

	}

	/**
	 * Les motifs de route déclarés sous `$version` (`Api::getDeclaredRoutes()`), pour qui juge une route lue
	 * ailleurs qu'à l'appel : le journal des appels garde la route brute d'un appel refusé avant d'être résolu,
	 * et un chemin qui n'est pas un motif déclaré ne sort pas de ce journal.
	 *
	 * Charge les routes de `$version` comme `getReadScope()` : la version du processus est verrouillée à
	 * celle-ci, et l'appel lève si une autre version est déjà chargée.
	 */
	public static function getDeclaredRoutes(string $version): array {

		self::loadRoutes($version);

		return Api::getDeclaredRoutes();

	}

	/**
	 * La version puis les ressources, qui ne posent leurs routes qu'au premier appel du processus. Un appel sous
	 * une autre version que celle de ce premier appel lirait les routes de la première sous le nom de la
	 * seconde : il est refusé, et la version du processus reste celle de ses routes.
	 */
	private static function loadRoutes(string $version): void {

		self::setVersion($version);

		if(
			self::$versionLoaded !== NULL and
			self::$versionLoaded !== $version
		) {

			self::$version = self::$versionLoaded;

			throw new ApiException('Routes are already loaded for another version', 'internal_error', 500, []);

		}

		foreach(self::$autoloadCallback as $autoload) {
			($autoload)();
		}
		self::$autoloadCallback = [];

		// Posée même quand il ne restait rien à charger : les ressources s'exposent aussi une à une (`expose()`)
		self::$versionLoaded = $version;

	}

	/**
	 * Le contrôle d'une clé lue hors d'une requête HTTP, dans l'ordre où ses refus se lisent : l'état de la clé
	 * d'abord, pour qu'une clé révoquée ou un jeton d'application sortent en 401 quelle que soit la structure
	 * demandée, puis la structure, puis ce que `run()` contrôle à chaque appel. Les deux premiers refus précèdent
	 * toute lecture d'une structure.
	 */
	private static function authorizeKey(ApiData $data, int $reference): void {

		if($data->eAccessToken->acceptWebhook() === FALSE) {
			throw new AuthentificationApiException('Invalid token', 'invalid_token', 401, []);
		}

		if($data->eAccessToken['reference'] !== $reference) {
			throw new ApiException('The key does not belong to this structure', 'structure_mismatch', 400);
		}

		$data->authorized();

		self::validateScope($data, $data->routeInfo['scope']);

	}

	/**
	 * Un Lib qui refuse une donnée lève une action web : NotExpectedAction et NotExistsAction portent
	 * `error:404`, une page d'erreur HTML, là où l'appelant attend le contrat d'erreur de l'API. Leur message
	 * est documenté comme interne (cf NotAction::__construct) et ne sort donc pas d'ici.
	 */
	private static function getNotActionException(NotAction $notAction): ApiException {

		return new ApiException(
			$notAction instanceof NotExpectedAction ? 'Unexpected data' : 'Not found',
			$notAction instanceof NotExpectedAction ? 'unexpected_data' : 'not_found',
			404,
			[]
		);

	}

	/**
	 * Défait la transaction que la requête a ouverte, sauf quand l'appelant en tenait déjà une à l'entrée,
	 * qui n'est pas à cette requête.
	 */
	private static function rollBackOwnTransaction(bool $inTransaction): void {

		if($inTransaction === FALSE) {

			try {
				ModuleModel::rollBackEverything();
			}
			catch(Exception) {
			}

		}

	}

	/**
	 * Les erreurs d'un refus de données, une par fail, telles que `run()` les rend, et que rend aussi un appelant de
	 * `readRoute()`.
	 */
	public static function getResourceErrors(FailWatch $fw): array {

		$errors = [];

		foreach($fw->get() as [$namespace, $failName, $arguments, $wrapper]) {

			$errors[] = [
				'type' => 'resource_error',
				'code' => $failName,
				'message' => self::getTextMessage($fw->getMessage($namespace, $failName, $arguments)) ?? self::getCoreFailMessage($failName, $arguments),
			];

		}

		return $errors;

	}

	/**
	 * Le contrat d'erreur de l'API pour une exception levée par `readRoute()` ou `writeRoute()`, comme `run()` le rend :
	 * les fails d'un refus de données, sinon le type, le code et le message du refus. Une erreur hors du contrat ne
	 * rend que `internal_error`, son message étant interne ; l'appelant la trace.
	 */
	public static function getErrors(\Throwable $e): array {

		if($e instanceof ResourceApiException) {
			return self::getResourceErrors($e->fw);
		}

		if($e instanceof ApiException) {

			return [
				[
					'type' => ($e instanceof AuthentificationApiException) ? 'authentication_error' : 'api_error',
					'code' => $e->getCode(),
					'message' => $e->getOutputMessage()
				] + ($e->getData() === NULL ? [] : ['data' => $e->getData()])
			];

		}

		return [
			[
				'type' => 'api_error',
				'code' => 'internal_error',
				'message' => 'Internal error'
			]
		];

	}

	/**
	 * Une transaction est-elle ouverte sur l'un des serveurs connectés
	 */
	private static function isInTransaction(): bool {

		foreach(ModuleModel::getTransactionStates() as $state) {

			if($state['stack'] > 0) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Un message de package est écrit pour l'écran : il peut porter du balisage et un bouton qui mène
	 * au formulaire à corriger, un geste qu'aucun client d'API ne peut faire. Le bouton tombe avec son
	 * libellé, le reste du texte garde ses mots.
	 */
	private static function getTextMessage(?string $message): ?string {

		if($message === NULL) {
			return NULL;
		}

		$message = preg_replace('/<a\b[^>]*\bclass="[^"]*\bbtn\b[^"]*"[^>]*>.*?<\/a>/is', '', $message);
		$message = preg_replace('/<br\s*\/?>/i', ' ', $message);
		$message = html_entity_decode(strip_tags($message), ENT_QUOTES | ENT_HTML5, 'UTF-8');

		return trim(preg_replace('/\s+/u', ' ', $message));

	}

	/**
	 * Le message d'un fail que son package ne traduit pas. Le socle en lève lui-même qu'aucun package
	 * ne connaît (`.missing`, `.input`, et les refus des validateurs d'argument, globaux, dont le nom
	 * ne porte pas de module), et un refus du schéma peut n'avoir jamais été atteint par l'écran qui
	 * aurait demandé son message.
	 */
	private static function getCoreFailMessage(string $failName, array $arguments): ?string {

		if(str_contains($failName, '::')) {

			[, $name] = explode('::', $failName, 2);
			// Un fail peut ne pas porter d'étape (`Module::internal`)
			[$property, $step] = explode('.', $name, 2) + [1 => NULL];

			return match($step) {
				'missing' => \api\AlertUi::getError('Api::property.missing', ['property' => $property]),
				'html' => \api\AlertUi::getError('Api::property.html', ['property' => $property]),
				default => \api\AlertUi::getError('Api::property.check', ['property' => $property])
			};

		} else {

			// Une paire de bornes inversée nomme ses deux arguments : `dateFrom.after.dateTo`
			[$argument, $step, $other] = explode('.', $failName, 3) + [1 => NULL, 2 => NULL];

			[$message, $values] = match($step) {
				'max' => ['Api::argument.max', ['argument' => $argument, 'max' => $arguments['max']]],
				'after' => ['Api::argument.after', ['from' => $argument, 'to' => $other]],
				default => ['Api::argument.check', ['argument' => $argument]]
			};

			return \api\AlertUi::getError($message, $values);

		}

	}

	/**
	 * La ligne de journal d'un appel refusé, vide quand rien n'autorise à l'écrire.
	 *
	 * Le limiteur garde cette écriture au lieu de la suivre : le chemin d'un refus ne passe jamais par
	 * le point où run() l'appelle, et un jeton mort écrirait donc sans consommer de quota. Au-delà du
	 * plafond, l'appel garde le code de son propre refus, qui dit à l'appelant ce qu'il a à corriger,
	 * là où un 429 l'enverrait seulement ralentir.
	 */
	private static function logRefusal(\api\AccessToken $eAccessToken, ?array $routeInfo, string $route): \api\Log {

		if($eAccessToken->empty()) {
			return new \api\Log();
		}

		try {
			\api\RateLimitLib::validateAccessToken($eAccessToken);
		} catch(RateLimitApiException) {
			return new \api\Log();
		}

		if($routeInfo === NULL) {
			return \api\LogLib::createFromRequest($eAccessToken, $route);
		}

		return \api\LogLib::createFromRoute($routeInfo, $eAccessToken);

	}

	/**
	 * La clé à qui imputer un appel refusé avant que l'authentification ait eu lieu : celle que porte
	 * un jeton signé par le serveur, ou, en dev, celle que getAuthorization() aurait rendue.
	 */
	private static function getRefusalAccessToken(): \api\AccessToken {

		if(
			LIME_ENV === ENV_DEV and
			\api\ApiSetting::$devAccessToken !== NULL
		) {
			return \api\ApiSetting::getDevAccessToken();
		}

		return \api\AccessTokenLib::getFromSignedRequest(\api\ServerLib::getRequestFromGlobals());

	}

	private static function getAuthorization(): array {

		if(
			LIME_ENV === ENV_DEV and
			\api\ApiSetting::$devAccessToken !== NULL
		) {

			$eAccessToken = \api\ApiSetting::getDevAccessToken();
			$scopes = \api\ApiSetting::$devScopes ?? \api\ApiSetting::PERSONAL_SCOPE_NAMES;

		} else {


			$request = \api\ServerLib::getRequestFromGlobals();

			try {

				$request = \api\ServerLib::getResourceServer()->validateAuthenticatedRequest($request);

			} catch(\League\OAuth2\Server\Exception\OAuthServerException $exception) {

				$response = $exception->generateHttpResponse(\api\ServerLib::getResponse());
				$responseArray = json_decode((string)$response->getBody(), TRUE);

				throw new AuthentificationApiException(
					$responseArray['error_description'].' ('.$responseArray['hint'].')',
					$responseArray['error'],
					401,
					NULL,
					\api\AccessTokenLib::getFromSignedRequest($request)
				);

			} catch(\LogicException $exception) {

				throw new ApiException('API keys are missing or invalid on the server', 'invalid_server_keys', 500, []);

			}

			$eAccessToken = \api\AccessTokenLib::getByTokenId($request->getAttribute('oauth_access_token_id'));

			// Un client enregistré seul (RFC 7591) naît sans la revue de l'équipe : son jeton ne sert que la ressource
			// qui l'a fait enregistrer, jamais l'API
			if(
				$eAccessToken->empty() or
				$eAccessToken['client']['isDynamic']
			) {
				throw new AuthentificationApiException('Invalid token', 'invalid_token', 401, []);
			}

			$scopes = $request->getAttribute('oauth_scopes');

		}

		return [
			$eAccessToken,
			$scopes
		];

	}

	/**
	 * Une route d'usage (`production.parcel:read`) s'ouvre aussi au scope de son domaine
	 * (`production:read`), qui la contenait avant que l'usage existe, et à ses anciens noms
	 * (`ApiSetting::getEnclosingScopes()`). L'ouverture se juge sur le scope de la route, jamais sur celui
	 * que porte le jeton, pour qu'un usage neuf ne passe pas à côté des portes que l'application pose, et
	 * qu'un usage qui a la sienne (les justificatifs) la garde sous le scope de son domaine ; les refus
	 * citent le scope de la route, celui qu'un client doit demander.
	 */
	private static function validateScope(ApiInternalData $data, string $scope): void {

		if($data->acceptScope($scope) === FALSE) {
			throw new ApiException('Scope \''.$scope.'\' is not open yet', 'scope_not_open', 403, ['scope' => $scope]);
		}

		if($data->hasScope($scope) === FALSE) {
			throw new ApiException('Scope \''.$scope.'\' is required', 'scope_not_allowed', 403, ['scope' => $scope]);
		}
	}

	private static function loadInput(ApiData $data, array $routeInfo): void {

		$fw = new FailWatch();

		$data->api->load($data, $routeInfo);

		if($fw->ko()) {
			throw new ResourceApiException($fw);
		}

		// Une route sans identifiant juge son geste sur l'élément neuf une fois le `load()` de la ressource fini, qui
		// lui pose souvent le parent nommé par le corps ; une route à identifiant l'a jugé dès sa lecture
		// (`ModuleApi::load()`).
		if(
			$data->api instanceof ModuleApi and
			$routeInfo['id'] === FALSE
		) {
			$data->api->validateGesture($data, $routeInfo);
		}

	}

}

abstract class Api {

	public string $scopeName;

	/**
	 * L'usage qui resserre le domaine de la ressource (`parcel`), vide pour une ressource que seul son
	 * domaine ouvre. Ses routes demandent alors `<scopeName>.<scopeUsage>:<mode>`, que la liste
	 * `ApiSetting::OAUTH_SCOPE_NAMES` doit porter.
	 */
	public string $scopeUsage = '';

	private static array $routes = [
		'POST' => [], // CREATE
		'GET' => [], // READ
		'PUT' => [], // UPDATE
		'DELETE' => [], // DELETE
		'PATCH' => [], // ACTION
	];

	private static array $elements = [
	];

	/** La première instance de chaque ressource, par classe (`element()`). */
	private static array $elementOwners = [];

	public function getScope(string $mode): string {
		return $this->scopeName.($this->scopeUsage === '' ? '' : '.'.$this->scopeUsage).':'.$mode;
	}

	public function requestGet(string $route, array $arguments, Closure $callback, ?string $scope = NULL, bool $reference = TRUE): void {
		$this->setRoute('GET', $route, $arguments, $callback, $scope ?? $this->getScope('read'), $reference);
	}

	public function requestPost(string $route, array $arguments, Closure $callback, ?string $scope = NULL, bool $reference = TRUE): void {
		$this->setRoute('POST', $route, $arguments, $callback, $scope ?? $this->getScope('write'), $reference);
	}

	public function requestPut(string $route, array $arguments, Closure $callback, ?string $scope = NULL, bool $reference = TRUE): void {
		$this->setRoute('PUT', $route, $arguments, $callback, $scope ?? $this->getScope('write'), $reference);
	}

	public function requestPatch(string $route, array $arguments, Closure $callback, ?string $scope = NULL, bool $reference = TRUE): void {
		$this->setRoute('PATCH', $route, $arguments, $callback, $scope ?? $this->getScope('write'), $reference);
	}

	public function requestDelete(string $route, array $arguments, Closure $callback, ?string $scope = NULL, bool $reference = TRUE): void {
		$this->setRoute('DELETE', $route, $arguments, $callback, $scope ?? $this->getScope('write'), $reference);
	}

	/**
	 * `$reference` dit que la route sert une structure, celle de la clé ou celle que nomme l'appel d'un jeton
	 * officiel. Une route qui ne sert que la personne du jeton s'écrit sans, et ne s'ouvre qu'à un jeton officiel
	 * (`ApiRoute::run()`). `$read` marque la route de lecture d'une ressource, que seul `ModuleApi::read()` pose
	 * (`getReadRoute()`). `$validate` est le droit du geste que `ModuleApi::validateGesture()` juge sur l'élément ;
	 * `declaredBy` garde la méthode qui a posé la route, dont le défaut de `$validate` dit si la route le remplace.
	 */
	public static function setRoute(string $requestMethod, string $route, array $arguments, Closure $callback, string $scope, bool $reference = TRUE, bool $read = FALSE, array $validate = []): void {

		$backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
		$class = $backtrace[2]['class'];

		self::$routes[$requestMethod][$route] = [
			'requestMethod' => $requestMethod,
			'requestRoute' => $route,
			'class' => $class,
			'id' => str_contains($route, '/{id}'),
			'callback' => $callback,
			'arguments' => $arguments,
			'scope' => $scope,
			'reference' => $reference,
			'read' => $read,
			'validate' => $validate,
			'declaredBy' => $backtrace[1]['function']
		];

	}

	/**
	 * La route `<resource>/{id}` qui rend une ressource par son identifiant, pour `ApiRoute::read()`. Elle se
	 * reconnait à la marque de `ModuleApi::read()` et non à sa forme : une route écrite à la main sous le même
	 * motif peut rendre autre chose que la ressource. Le nom ne porte que des lettres, l'appelant ne pouvant
	 * ainsi nommer ni liste, ni action d'une ressource, et la table est celle de `GET`, quelle que soit la
	 * méthode de la requête en cours (`getRoute()` suit celle-ci). Une route sans référence sert la personne
	 * d'un jeton officiel et non une structure (`setRoute()`) : elle ne se lit pas pour une clé.
	 */
	public static function getReadRoute(string $resource): array {

		$routeInfo = (preg_match('/^[a-zA-Z]+$/', $resource) === 1) ? (self::$routes['GET'][$resource.'/{id}'] ?? NULL) : NULL;

		if(
			$routeInfo === NULL or
			$routeInfo['read'] !== TRUE or
			$routeInfo['reference'] === FALSE
		) {
			throw new ApiException('Resource \''.$resource.'\' can not be read', 'route_not_allowed', 403, ['route' => $resource]);
		}

		return $routeInfo;

	}

	/**
	 * La réécriture du serveur lit tout second segment comme un identifiant (main/conf/rewrite) :
	 * timesheet/distribution arrive en timesheet/{id}. Une route déclarée sous ce nom littéral passe
	 * donc avant, un identifiant étant toujours numérique (ModuleApi::load()).
	 */
	public static function getRoute(string $route, string $id = '', ?string $requestMethod = NULL): array {

		$requestMethod ??= Route::getRequestMethod();

		$routes = self::$routes[$requestMethod];
		$routeLiteral = str_replace('{id}', $id, $route);

		if($id !== '' and array_key_exists($routeLiteral, $routes)) {
			return $routes[$routeLiteral];
		}

		if(array_key_exists($route, $routes)) {
			return $routes[$route];
		}

		foreach(self::$routes as $routesOther) {

			if(
				array_key_exists($route, $routesOther) or
				($id !== '' and array_key_exists($routeLiteral, $routesOther))
			) {
				throw new ApiException('Method '.$requestMethod.' not allowed on route \''.$route.'\'', 'method_not_allowed', 405, ['route' => $route, 'method' => $requestMethod]);
			}

		}

		throw new ApiException('Unknown route \''.$route.'\'', 'unknown_route', 404, ['route' => $route]);

	}

	/**
	 * Les motifs des routes posées par `setRoute()`, toutes méthodes confondues et sans doublon, tels qu'ils
	 * sont déclarés : `customers/{id}`, jamais un chemin appelé. Un chemin du journal des appels qui n'est pas
	 * l'un d'eux ne sort pas, car il peut porter ce que le client a écrit, un identifiant comme un nom. Ne
	 * charge rien : `ApiRoute::getDeclaredRoutes()` charge d'abord les routes d'une version.
	 */
	public static function getDeclaredRoutes(): array {

		return array_values(array_unique(array_merge(...array_map(array_keys(...), array_values(self::$routes)))));

	}

	public static function element(string $module, Closure $properties, array $correlations = [], ?Closure $application = NULL): void {

		$caller = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1];

		// Une ressource s'instancie à chaque appel (`ApiInternalData::__construct()`), et un processus qui en
		// sert plusieurs (`ApiRoute::read()`) redéclarerait ses éléments à chaque fois : seule la première
		// instance d'une classe déclare. Deux formes d'appel sortent de cette garde : depuis une méthode héritée
		// par deux sous-classes, la seconde ne déclarerait rien, et un appel statique n'a pas de
		// `$caller['object']` à lire. Une ressource déclare dans le constructeur de sa classe finale.
		self::$elementOwners[$caller['class']] ??= $caller['object'];

		if(self::$elementOwners[$caller['class']] !== $caller['object']) {
			return;
		}

		self::$elements[$module][] = [
			'module' => $module,
			'class' => $caller['class'],
			'properties' => $properties,
			'correlations' => $correlations,
			'application' => $application,
		];

	}

	/** Les champs calculés que rendent les éléments déclarés pour le module, toutes variantes confondues. */
	public static function getCorrelations(string $module): array {
		return array_merge([], ...array_map(fn(array $element) => array_keys($element['correlations']), self::$elements[$module] ?? []));
	}

	public static function getElement(string $module, Element $e): array {

		$list = self::$elements[$module] ?? throw new ApiException('No element for module \''.$module.'\'', 'internal_error', 500, []);

		$default = NULL;

		foreach($list as $element) {

			if($element['application'] === NULL) {
				$default ??= $element;
			} else if(($element['application'])($e)) {
				return $element;
			}

		}

		return $default ?? throw new ApiException('No element applies to this '.$module, 'internal_error', 500, []);

	}

	public function load(ApiData $data, array $routeInfo): void {

		$arguments = $routeInfo['arguments'];

		if(array_key_exists('id', $arguments)) {
			throw new ApiException('Argument \'id\' must be used in route only', 'internal_error', 500, []);
		}

		switch($routeInfo['requestMethod']) {

			// Ni l'un ni l'autre n'a de corps : leurs arguments sont dans la query string.
			case 'GET' :
			case 'DELETE' :

				// Un filtre vide vaut un filtre absent, comme le laisse un formulaire envoyé sans rien
				// choisir, sauf quand son validateur donne un sens à la valeur vide (`ids=` ne rend rien)
				$query = $data->query;

				foreach($arguments as $name => $validator) {

					$name = ltrim($name, '?');

					if(($query[$name] ?? NULL) === '' and $validator->getEmpty() === NULL) {
						unset($query[$name]);
					}

				}

				foreach($arguments as $name => $validator) {
					$this->getArgument($data, $query, $name, $validator);
				}

				break;

			case 'POST' :
			case 'PUT' :
			case 'PATCH' :

				// Une action sans argument n'a rien à envoyer : un corps vide vaut l'objet vide, et une
				// route qui attend des champs les refuse alors un par un, en nommant ceux qui manquent.
				$bodyJson = $data->requestBody ?? file_get_contents('php://input');

				$body = ($bodyJson === '') ? [] : json_decode($bodyJson, TRUE);

				// `null` se décode comme une syntaxe fausse, seule l'erreur du décodeur les distingue
				if($body === NULL and json_last_error() !== JSON_ERROR_NONE) {
					throw new ApiException('Body must be valid JSON', 'syntax_error', 400, []);
				}

				// Un tableau JSON se décode lui aussi en tableau : seul son premier caractère le sépare
				// d'un objet. Le tableau vide passe pour l'objet vide, que `json_encode()` de PHP écrit `[]`.
				if(
					is_array($body) === FALSE or
					($body !== [] and str_starts_with(ltrim($bodyJson), '['))
				) {
					throw new ApiException('Body must be a JSON object', 'body_not_object', 400, []);
				}

				$data->body = $body;

				if($arguments) {

					foreach($arguments as $name => $validator) {
						$this->getArgument($data, $data->body, $name, $validator);
					}

				}

				break;

		}

		$this->validateRanges($data, $arguments);

	}

	/**
	 * Une borne `<nom>From` qui suit sa borne `<nom>To` ne désigne aucune période : la liste répondait 200
	 * et vide, et l'appelant croyait la période sans élément. La paire se lit dans les arguments que la
	 * route déclare, jamais dans la requête : un `updatedAtFrom` sans `updatedAtTo` déclaré ne se juge
	 * pas. Deux bornes égales désignent un jour ou une semaine, et passent.
	 *
	 * Seules se jugent deux bornes du même type que leur validateur a acceptées : une borne refusée a
	 * déjà son propre refus.
	 */
	private function validateRanges(ApiData $data, array $arguments): void {

		$names = array_map(fn(string $name) => ltrim($name, '?'), array_keys($arguments));

		foreach($names as $from) {

			if(str_ends_with($from, 'From') === FALSE) {
				continue;
			}

			$to = substr($from, 0, -4).'To';

			if(
				in_array($to, $names, TRUE) === FALSE or
				$data->exists($from) === FALSE or
				$data->exists($to) === FALSE
			) {
				continue;
			}

			$rangeFrom = self::getRangeStart($data->get('?'.$from));
			$rangeTo = self::getRangeStart($data->get('?'.$to));

			if(
				$rangeFrom !== NULL and
				$rangeTo !== NULL and
				$rangeFrom['type'] === $rangeTo['type'] and
				$rangeFrom['time'] > $rangeTo['time']
			) {
				Fail::log($from.'.after.'.$to);
			}

		}

	}

	/**
	 * Le type d'une borne et l'instant où elle commence, ou NULL pour une valeur qui n'est pas une date.
	 * Une semaine se compare par son lundi et non comme une chaîne, et une date-heure écrite
	 * `2026-01-01T10:00` comme celle écrite `2026-01-01 10:00:00`. Une date et une date-heure ne sont
	 * pas du même type : une paire mixte ne se juge pas, comme une paire que la route ne déclare pas.
	 */
	private static function getRangeStart(mixed $value): ?array {

		if(is_string($value) === FALSE) {
			return NULL;
		}

		foreach(['week', 'date', 'datetime', 'month'] as $type) {

			if(Filter::check($type, $value)) {
				return [
					'type' => $type,
					'time' => strtotime($value)
				];
			}

		}

		return NULL;

	}

	public function getArgument(ApiData $data, array $source, string $name, Validator $validator): void {

		$fw = new FailWatch();

		if(str_starts_with($name, '?')) {
			$name = substr($name, 1);
			$optional = TRUE;
		} else {
			$optional = FALSE;
		}

		if(array_key_exists($name, $source) === FALSE) {

			if($optional) {
				return;
			} else {
				Fail::log($name.'.check');
			}

		}

		if($fw->ok()) {

			$value = $source[$name];
			$validator->validate($name, $value);

			if($fw->ok()) {
				$data->set($name, $value);
			}

		}

	}

	/**
	 * Convertit le corps de la requête vers les noms et valeurs attendus par Element::build(),
	 * en appliquant les corrélations déclarées par element().
	 *
	 * Porté par Api et non par ApiData pour être redéfinissable : ApiData est instancié en dur par
	 * ApiRoute::run(), un module ne peut donc pas y substituer sa propre classe.
	 *
	 * Hors d'une modification qui nomme ses properties, la liste est tout getPropertiesCreate() ou
	 * getPropertiesUpdate() du Lib : y ajouter une propriété la rend obligatoire pour chaque client.
	 */
	public function convertProperties(ApiData $data, array $properties, \PropertyList $l): array {

		$module = $data->module;
		$input = $data->body;

		$correlations = Api::getElement($module, $data->e)['correlations'];

		foreach($properties as $property) {

			if(array_key_exists($property, $input) === FALSE) {
				$module::fail($property.'.missing');
				continue;
			}

			$correlation = $correlations[$property] ?? NULL;

			if($correlation === NULL) {
				continue;
			}

			$value = $input[$property];

			if(is_array($correlation)) {

				$key = array_search($value, $correlation);

				if($key === FALSE) {
					$module::fail($property.'.input');
				} else {
					$input[$property] = $key;
				}

			} else if($correlation instanceof Closure) {
				$input[$property] = $correlation($data, $value, 'in');
			}

		}

		return $input;

	}

}

// Chaque route d'écriture juge le droit de son geste sur l'élément, comme `ModulePage` à l'écran (`validateGesture()`),
// puis son `accept*`. L'application admet une clé sans juger de droit : une règle d'état rangée dans un can* ne
// protège pas l'API.
abstract class ModuleApi extends Api {

	/**
	 * Les champs et les routes que la référence publie (`dev\ApiUi::getFields()`, `getRoutes()`), lus une fois par
	 * requête, ou par processus en ligne de commande : chaque lecture réveille tous les observateurs de la
	 * documentation. Les clés et les gestes qu'ils déclarent ne dépendent d'aucune structure ni d'aucun compte,
	 * seules les descriptions suivent la langue, et elles ne sont pas lues ici.
	 */
	private static ?array $fieldsPublished = NULL;
	private static ?array $routesPublished = NULL;

	public function create(string $route, ?Closure $build = NULL, array $validate = ['canCreate'], array $addValidate = []): void {

		$this->setRoute('POST', $route, [], function(ApiData $data) use ($build) {

			if($data->e->acceptCreate() === FALSE) {
				throw new \ApiException('Can not create', 'accept_create', 412, []);
			}

			$propertiesCreate = $this->getPropertiesCreate($data);

			$properties = is_closure($propertiesCreate) ?
				$propertiesCreate->call($this, $data->e) :
				$propertiesCreate;

			$this->validateBodyProperties($data, $properties, propertiesReadOnly: $this->getPropertiesReadOnly($data, $propertiesCreate));

			$fw = new FailWatch();

			$build ??= function(ApiData $data, $properties) use ($fw) {

				$l = new \PropertyList('create', 'api');

				$body = $this->convertProperties($data, $properties, $l);

				if($fw->ko()) {
					throw new ResourceApiException($fw);
				}

				$data->e->build($properties, $body, $l);

			};

			$build($data, $properties);

			if($fw->ko()) {
				throw new ResourceApiException($fw);
			}

			($data->module.'Lib')::create($data->e);

			if($fw->ko()) {
				throw new ResourceApiException($fw);
			}

			$this->afterCreate($data);

			$this->pushCreated($data);

		}, $this->getScope('write'), validate: array_merge($validate, $addValidate));

	}

	public function read(string $route): void {
		$this->setRoute('GET', $route, [], function(ApiData $data) {
			$data->pushObject(NULL, $data->e);
		}, $this->getScope('read'), read: TRUE);
	}

	public function list(string $route, array $moreArguments = [], ?Closure $get = NULL): void {

		$arguments = array_merge([
			'?start' => new \FilterValidator(['int32', 'min' => 1]),
			'?limit' => new \FilterValidator(['int32', 'min' => 0, 'max' => 500]),
			'?ids' => new \ArrayValidator(new \FilterValidator('serial'), max: 100),
			'?afterId' => new \FilterValidator('serial'),
			'?beforeId' => new \FilterValidator('serial')
		], $moreArguments);

		$get ??= fn($data) => $this->getList($data);

		$this->setRoute('GET', $route, $arguments, function(ApiData $data) use ($get) {

			$n = $get($data)
				->where('id', 'IN', fn() => $data->get('ids'), if: $data->exists('ids'))
				->count();

			$c = $get($data)
				->select($data->e::getSelection())
				->where('id', 'IN', fn() => $data->get('ids'), if: $data->exists('ids'))
				->where('id', '>', fn() => $data->get('afterId'), if: $data->exists('afterId'))
				->where('id', '<', fn() => $data->get('beforeId'), if: $data->exists('beforeId'))
				->sort([
					'id' => SORT_ASC
				])
				->getCollection(
					$data->get('?start', 1) - 1,
					$data->get('?limit', 100),
				);

			$this->afterList($data, $c);

			$data->push('count', $n);
			$data->pushCollection('list', $c);

		}, $this->getScope('read'));
	}

	/**
	 * La liste d'une sous-collection, cadrée par la ressource qui la porte : market/{id}/itemsList rend
	 * les articles du marché {id}. C'est $data->e — la ressource de cette classe, chargée par son id —
	 * qui cadre la requête, et les éléments listés relèvent d'un autre module, exporté par sa propre
	 * déclaration element().
	 *
	 * Le cadrage est ici structurel plutôt que laissé à un filtre : une sous-collection n'a pas de sens
	 * hors de son parent, et l'oublier ne peut donc plus déverser toute la table.
	 */
	public function listBy(string $route, Closure $get, array $moreArguments = []): void {

		$arguments = array_merge([
			'?start' => new \FilterValidator(['int32', 'min' => 1]),
			'?limit' => new \FilterValidator(['int32', 'min' => 0, 'max' => 500]),
		], $moreArguments);

		$this->setRoute('GET', $route, $arguments, function(ApiData $data) use ($get) {

			$data->push('count', $get($data)->count());

			$data->pushCollection('list', $get($data)
				->select(($get($data)->getModule())::getSelection())
				->sort(['id' => SORT_ASC])
				->getCollection(
					$data->get('?start', 1) - 1,
					$data->get('?limit', 100),
				));

		}, $this->getScope('read'));

	}

	public function update(string $route, ?Closure $build = NULL, bool $allowStandalone = TRUE, array $validate = ['canUpdate'], array $addValidate = []): void {

		$this->setRoute('PUT', $route, [], function(ApiData $data) use ($build, $allowStandalone) {

			// Une écriture conditionnelle tient sa transaction de la relecture verrouillée jusqu'à l'écriture, et la
			// ferme avant que `ApiRoute::run()` écrive la ligne du journal, qu'elle n'emporte donc jamais
			try {

				$expected = $this->lockExpected($data);

				if($data->e->acceptUpdate() === FALSE) {
					throw new \ApiException('Can not update', 'accept_update', 412, []);
				}

				$data->body['properties'] ??= NULL;

				$baseProperties = $this->getPropertiesUpdate($data);

				if(is_closure($baseProperties)) {
					$baseProperties = $baseProperties->call($this, $data->e);
				}

				$isStandalone = (
					$allowStandalone and
					$data->body['properties'] !== NULL
				);

				if($isStandalone) {

					$bodyProperties = $data->body['properties'];

					if(
						is_array($bodyProperties) === FALSE or
						array_is_list($bodyProperties) === FALSE or
						array_filter($bodyProperties, fn($property) => is_string($property) === FALSE) !== []
					) {
						throw new ApiException('Properties must be a list of property names', 'properties_not_list', 400, []);
					}

					// Une liste vide ne modifie rien, et l'écriture partirait en UPDATE sans aucune colonne
					if($bodyProperties === []) {
						throw new ApiException('Properties must be a non-empty list', 'properties_empty', 400, []);
					}

					$this->validateStandalonePropertiesUpdate($data, $baseProperties, $bodyProperties);
					$selectedProperties = $bodyProperties;

				} else {

					// Une liste de base vide ne laisse rien à modifier par l'API : la refuser comme une liste envoyée vide,
					// plutôt que de répondre 200 sans avoir rien écrit
					if($baseProperties === []) {
						throw new ApiException('No property can be updated', 'properties_empty', 400, []);
					}

					$selectedProperties = $baseProperties;

				}

				// Une propriété de la liste que `properties` ne nomme pas n'est pas écrite, et se juge comme une propriété en
				// lecture. Un champ que la référence publie pour la modification hors des listes est lu par la route.
				$this->validateBodyProperties($data, [...$selectedProperties, ...self::getPropertiesPublished($data->module, 'update'), 'properties', 'expected'], $data->e);

				if($expected !== NULL) {
					$this->validateExpected($data, $expected);
				}

				$fw = new FailWatch();

				$build ??= function(ApiData $data, $selectedProperties) use ($isStandalone, $fw) {

					$l = new \PropertyList('update', 'api');
					$body = $this->convertProperties($data, $selectedProperties, $l);

					// Comme à la création : une propriété absente du corps est refusée sous son nom, et
					// la construire ensuite y ajouterait le refus de sa valeur, qui n'a pas été envoyée.
					$fw->validate(onKo: fn(FailWatch $fw) => throw new ResourceApiException($fw));

					if($isStandalone) {
						($this->getStandalonePropertiesUpdate($data)['addBuildOnly'])($selectedProperties);
					}

					$data->e->build($selectedProperties, $body, $l);

				};

				$build($data, $selectedProperties);

				if($fw->ko()) {
					throw new ResourceApiException($fw);
				}

				($data->module.'Lib')::update($data->e, $selectedProperties);

				if($fw->ko()) {
					throw new ResourceApiException($fw);
				}

				$this->afterUpdate($data, $selectedProperties);

			} catch(\Throwable $throwable) {

				$this->endLock($data, FALSE);

				throw $throwable;

			}

			$this->endLock($data, TRUE);

			$data->httpCode = 200;
			$data->set('id', $data->e['id']);

			$data->pushObject(NULL, $this->getById($data));

		}, $this->getScope('write'), validate: array_merge($validate, $addValidate));

	}

	public function delete(string $route, array $validate = ['canDelete'], array $addValidate = []): void {

		$this->setRoute('DELETE', $route, [], function(ApiData $data) {

			if($data->e->acceptDelete() === FALSE) {
				throw new \ApiException('Can not delete', 'accept_delete', 412, []);
			}

			$fw = new FailWatch();

			($data->module.'Lib')::delete($data->e);

			if($fw->ko()) {
				throw new ResourceApiException($fw);
			}

			$this->afterDelete($data);

		}, $this->getScope('write'), validate: array_merge($validate, $addValidate));

	}

	/**
	 * Les quatre routes posées à la main jugent `canWrite()`, comme `ModulePage::write()`, que la route porte un
	 * identifiant ou non. Elles appellent `setRoute()` elles-mêmes : la classe qui pose la route se lit deux
	 * appels plus haut.
	 */
	#[\Override]
	public function requestPost(string $route, array $arguments, Closure $callback, ?string $scope = NULL, bool $reference = TRUE, array $validate = ['canWrite'], array $addValidate = []): void {
		$this->setRoute('POST', $route, $arguments, $callback, $scope ?? $this->getScope('write'), $reference, validate: array_merge($validate, $addValidate));
	}

	#[\Override]
	public function requestPut(string $route, array $arguments, Closure $callback, ?string $scope = NULL, bool $reference = TRUE, array $validate = ['canWrite'], array $addValidate = []): void {
		$this->setRoute('PUT', $route, $arguments, $callback, $scope ?? $this->getScope('write'), $reference, validate: array_merge($validate, $addValidate));
	}

	#[\Override]
	public function requestPatch(string $route, array $arguments, Closure $callback, ?string $scope = NULL, bool $reference = TRUE, array $validate = ['canWrite'], array $addValidate = []): void {
		$this->setRoute('PATCH', $route, $arguments, $callback, $scope ?? $this->getScope('write'), $reference, validate: array_merge($validate, $addValidate));
	}

	#[\Override]
	public function requestDelete(string $route, array $arguments, Closure $callback, ?string $scope = NULL, bool $reference = TRUE, array $validate = ['canWrite'], array $addValidate = []): void {
		$this->setRoute('DELETE', $route, $arguments, $callback, $scope ?? $this->getScope('write'), $reference, validate: array_merge($validate, $addValidate));
	}

	/**
	 * Le droit du geste de la route, jugé sur `$data->e` pour la personne du jeton, après le refus d'un élément
	 * absent (404 avant 403, comme `ModulePage::write()`). `ApiInternalData::validateElement()` laisse à
	 * l'application dire quel appel n'a personne à juger.
	 *
	 * Une route sans identifiant se juge après le `load()` de sa ressource (`ApiRoute::loadInput()`). Celui qui écrit, ou
	 * dont un refus dit l'état de la structure, l'appelle lui-même avant, dès que l'élément porte ce que lit le droit.
	 * Une ressource fermée en entier, lecture comprise, se refuse avant tout jugement et avant de lire l'élément, pour
	 * qu'un 404 ne dise pas quel identifiant existe.
	 */
	public function validateGesture(ApiData $data, array $routeInfo): void {

		if($routeInfo['validate'] === []) {
			return;
		}

		// L'élément neuf d'une route sans identifiant peut n'avoir aucune propriété, et `Element::validate()` tient un
		// élément vide pour absent : il porte un identifiant nul, comme celui que juge `ModulePage::doCreate()`
		if(
			$routeInfo['id'] === FALSE and
			$data->e->empty()
		) {
			$data->e['id'] = NULL;
		}

		$data->validateElement(function() use ($data, $routeInfo): bool {

			// Sans `onFail`, un droit refusé lèverait `NotAllowedAction`, que `ApiRoute::run()` rend en 404
			$data->e->validate(...$routeInfo['validate'], onFail: fn() => throw new ApiException('The user can not write this element', 'user_not_allowed', 403));

			return TRUE;

		});

	}

	/**
	 * Ce qu'une ressource fait après l'écriture, une fois l'élément porteur de son id. Un module qui
	 * confie un effet à sa page plutôt qu'à son Lib, parce que d'autres chemins appellent ce Lib sans
	 * avoir de geste à raconter, n'a aucun autre endroit où le produire pour une clé sans page.
	 */
	public function afterCreate(ApiData $data): void {}

	public function afterUpdate(ApiData $data, array $properties): void {}

	public function afterDelete(ApiData $data): void {}

	/**
	 * Ce qu'une ressource pose sur les éléments lus avant de les rendre, quand ce que l'écran en montre
	 * se calcule hors de leur requête. Une closure de correspondance ne fait que lire, et tourne par élément.
	 */
	public function afterList(ApiData $data, Collection $c): void {}

	/**
	 * Ce qu'une création rend, et sous quel code. Une ressource dont l'écriture ne produit pas
	 * toujours une ligne neuve la remplace : elle seule sait par quoi désigner ce que l'écriture a
	 * laissé, là où le défaut ci-dessous relit l'élément par son id.
	 */
	public function pushCreated(ApiData $data): void {

		// Un Lib qui écrit en `add-ignore` laisse l'élément sans id quand la ligne existe déjà : la relecture
		// par l'id levait alors un 500, là où rien n'a été écrit parce que l'appel crée un doublon.
		if($data->e->exists() === FALSE) {
			throw new ApiException('Element already exists', 'duplicate', 400, []);
		}

		$data->httpCode = 201;
		$data->set('id', $data->e['id']);

		$data->pushObject(NULL, $this->getById($data));

	}

	#[\Override]
	public function load(ApiData $data, array $routeInfo): void {

		if($routeInfo['id']) {

			$fw = new FailWatch();

			$this->getArgument($data, $data->query, 'id', new FilterValidator('serial'));

			$fw->validate(onKo: fn(FailWatch $fw) => throw new ResourceApiException($fw));

			$data->e = $this->getById($data);

			// L'instantané se prend sur l'élément tel que la base le rend, avant que le `load()` de la ressource
			// le retouche d'après le corps (`selling\Customer_0_1betaApi::load()`)
			if($data->lockForUpdate) {

				if($data->lockedForUpdate === FALSE) {
					throw new Exception(get_class($this).'::getById() does not read through ModuleApi::getById(), which locks the element of a conditional update');
				}

				$data->expectedSnapshot = $this->getExpectedSnapshot($data, $data->e);
				$data->lockForUpdate = FALSE;

			}

			// Avant le corps et la suite du `load()` de la ressource, qui retouche parfois l'élément ; le rejeu sous
			// verrou d'une modification conditionnelle repasse ici, sur la ligne verrouillée
			$this->validateGesture($data, $routeInfo);

		} else {
			$data->e = $this->getNewElement($data);
		}

		$data->module = $data->e->getModule();

		parent::load($data, $routeInfo);

	}

	public function getById(\ApiData $data): Element {

		$m = $this->getNewModel($data);

		$m
			->select($this->getSelection($m))
			->whereId($data->get('id'));

		if($data->lockForUpdate) {

			$this->beginLock($data, $m);

			$e = $m->getForUpdate();

			$data->lockedForUpdate = TRUE;

		} else {
			$e = $m->get();
		}

		if($e->empty()) {
			throw new \ApiException('Not found', 'not_found', 404, []);
		}

		return $e;

	}

	/**
	 * Ouvre la transaction qui tiendra le verrou jusqu'à l'écriture.
	 */
	private function beginLock(\ApiData $data, ModuleModel $m): void {
		$data->lockTransaction = ApiRoute::beginTransactionOf($m);
	}

	/**
	 * Valide la transaction du verrou, ou la défait quand l'écriture a échoué ; une garde levée avant le verrou n'a
	 * rien ouvert.
	 */
	private function endLock(\ApiData $data, bool $success): void {

		$data->lockForUpdate = FALSE;

		$transaction = $data->lockTransaction;
		$data->lockTransaction = NULL;

		ApiRoute::endTransactionOf($transaction, $success);

	}

	/**
	 * La condition d'écriture d'une modification, quand le corps en porte une. Elle se refuse sur une route sans
	 * identifiant, où l'élément se lit sans `ModuleApi::getById()` et donc sans verrou. Sinon l'élément se relit
	 * sous verrou par le `load()` de la ressource, qui repasse ses gardes sur la ligne verrouillée.
	 *
	 * Rend `expected`, ou NULL sans condition, comme pour `properties`.
	 */
	private function lockExpected(\ApiData $data): ?array {

		$expected = $data->body['expected'] ?? NULL;

		if($expected === NULL) {
			return NULL;
		}

		if($data->routeInfo['id'] === FALSE) {
			throw new ApiException('Expected values need a route with an id', 'expected_not_supported', 400, []);
		}

		if(
			is_array($expected) === FALSE or
			$expected === [] or
			array_is_list($expected)
		) {
			throw new ApiException('Expected must be an object of property names and values', 'expected_not_object', 400, []);
		}

		$data->lockForUpdate = TRUE;

		$fw = new FailWatch();

		$data->api->load($data, $data->routeInfo);

		$fw->validate(onKo: fn(FailWatch $fw) => throw new ResourceApiException($fw));

		return $expected;

	}

	/**
	 * Les champs qu'`expected` peut nommer : ceux que la lecture rend à cet appelant, s'ils sont des colonnes du
	 * module. Une correspondance par closure en sort : elle lit souvent une autre ligne, que le verrou ne tient pas.
	 * Une valeur que la lecture rend en objet (une colonne `set`) en sort aussi : son JSON ne porte pas sa valeur,
	 * et le client ne pourrait renvoyer qu'un tableau, jamais identique à l'objet.
	 */
	private function getExpectedSnapshot(\ApiData $data, Element $e): array {

		$correlations = Api::getElement($e->getModule(), $e)['correlations'];
		$columns = ($e->getModule())::model()->getProperties();

		return array_filter(
			$data->exportElement($e),
			fn(mixed $value, string $property) => (
				in_array($property, $columns, TRUE) and
				($correlations[$property] ?? NULL) instanceof Closure === FALSE and
				is_object($value) === FALSE
			),
			ARRAY_FILTER_USE_BOTH
		);

	}

	/**
	 * Compare `expected` à l'instantané pris sous verrou. Un champ que l'instantané ne porte pas se refuse, sans
	 * dire s'il existe, puisque la lecture ne le rend pas. Un nombre se compare en valeur (`15` vaut `15.0`), le
	 * reste à l'identique, une référence par son identifiant comme la lecture la rend.
	 */
	private function validateExpected(\ApiData $data, array $expected): void {

		$current = [];

		$isNumber = fn(mixed $value) => (is_int($value) or is_float($value));

		foreach($expected as $property => $value) {

			// Une clé numérique d'un objet JSON (`{"0": …}`) se décode en entier
			$property = (string)$property;

			if(array_key_exists($property, $data->expectedSnapshot) === FALSE) {

				$e = new ApiException('Property \''.$property.'\' can not be expected', 'expected_unknown_property', 400, ['property' => $property]);
				$e->setData(['property' => $property]);

				throw $e;

			}

			$snapshot = $data->expectedSnapshot[$property];

			$same = ($isNumber($snapshot) and $isNumber($value)) ?
				((float)$snapshot === (float)$value) :
				($snapshot === $value);

			if($same === FALSE) {
				$current[$property] = $snapshot;
			}

		}

		if($current !== []) {

			$e = new ApiException('The element has changed since it was read', 'expected_mismatch', 409, []);
			$e->setData(['current' => $current]);

			throw $e;

		}

	}

	public function getList(\ApiData $data): ModuleModel {

		return $this->getNewModel($data);

	}

	public function getSelection(ModuleModel $m): array {

		return ($m->getModule())::getSelection();

	}

	abstract public function getNewModel(\ApiData $data): ModuleModel;
	abstract public function getNewElement(\ApiData $data): Element;

	public function getPropertiesCreate(ApiData $data): array|Closure {
		return ($data->module.'Lib')::getPropertiesCreate('api');
	}

	public function getPropertiesUpdate(ApiData $data): array|Closure {
		return ($data->module.'Lib')::getPropertiesUpdate('api');
	}

	/**
	 * Les clés du corps qu'une ressource lit hors de ses listes de propriétés, dans sa closure de création ou
	 * de modification : sans elles, `validateBodyProperties()` les refuserait comme inconnues.
	 */
	public function getPropertiesBody(ApiData $data): array {
		return [];
	}

	/** Les champs que la ressource rend, pour cet élément et pour les autres variantes de son module. */
	protected function getPropertiesReadable(ApiData $data): array {

		return array_merge(
			(Api::getElement($data->module, $data->e)['properties'])($data, $data->e),
			Api::getCorrelations($data->module)
		);

	}

	/**
	 * Les noms que la ressource connaît, hors de ce que la route écrit : les champs qu'elle rend, les
	 * colonnes et les propriétés que le module décrit, les clés que la ressource lit d'elle-même. Les
	 * listes de propriétés qui dépendent de l'élément envoyé (`selling\CustomerLib::getPropertiesUpdate()`
	 * selon la catégorie) sont publiées par leur union : une clé d'une autre branche reste connue, et un
	 * client qui envoie l'exemple publié n'est pas refusé.
	 */
	protected function getPropertiesKnown(ApiData $data): array {

		return array_merge(
			$this->getPropertiesReadable($data),
			($data->module)::model()->getProperties(),
			array_keys(\Element::declaredFor($data->module)),
			$this->getPropertiesBody($data)
		);

	}

	/**
	 * Les champs que la ressource rend et que sa création n'écrit dans aucun cas : ceux de son schéma de
	 * lecture que son schéma de création ne publie pas.
	 *
	 * Seule une liste fixe, celle du Lib, se publie telle quelle. Une liste en closure dépend de l'élément
	 * envoyé, et la référence publie l'union de ses branches, qu'elle tire de sondes que l'appel ne peut pas
	 * rejouer (`dev\ApiDocLib::getWritablePropertiesUnion()`). Une liste que la classe API redéfinit se publie
	 * de même (`dev\ApiDocLib::getUnionKind()`). Dans ces deux cas, la référence dit que les champs dépendent
	 * de l'élément envoyé, aucune clé n'est en lecture seule, et la création ignore celles qu'elle n'écrit pas.
	 */
	protected function getPropertiesReadOnly(ApiData $data, array|Closure $propertiesCreate): array {

		if(
			is_closure($propertiesCreate) or
			new \ReflectionMethod($this, 'getPropertiesCreate')->getDeclaringClass()->getName() !== ModuleApi::class
		) {
			return [];
		}

		return array_values(array_diff(
			$this->getPropertiesReadable($data),
			$propertiesCreate,
			$this->getPropertiesBody($data),
			self::getPropertiesPublished($data->module, 'create')
		));

	}

	/**
	 * Une création que la route écrit elle-même (`requestPost()`, sans `create()`) refuse les mêmes champs en
	 * lecture seule. Quand la référence publie le corps de la route (`dev\ApiUi::getRoutes()`), c'est lui que
	 * le client lit, et non la liste du module : `POST marketSale` publie une liste fermée alors que celle de
	 * `selling\Sale` est une closure, et `POST marketDevice` lit `market`, que la lecture du service rend aussi.
	 * Les autres clés restent à la route, qui dit seule ce qu'elle lit.
	 */
	protected function validateCreateReadOnly(ApiData $data): void {

		self::$routesPublished ??= \dev\ApiUi::getRoutes();

		$route = self::$routesPublished[$data->routeInfo['requestMethod'].' '.$data->routeInfo['requestRoute']] ?? [];

		if(isset($route['body']['properties'])) {
			$propertiesReadOnly = array_values(array_diff(
				$this->getPropertiesReadable($data),
				array_keys($route['body']['properties']),
				$this->getPropertiesBody($data)
			));
		} else {
			$propertiesReadOnly = $this->getPropertiesReadOnly($data, $this->getPropertiesCreate($data));
		}

		$properties = array_diff(array_map(strval(...), array_keys($data->body)), $propertiesReadOnly);

		$this->validateBodyProperties($data, $properties, propertiesReadOnly: $propertiesReadOnly);

	}

	/**
	 * Les champs que la référence publie pour un geste hors des listes de propriétés, ceux qu'une route lit
	 * dans le corps sans les construire (`series\Task` lit `status` à la création, `sequence\Crop` lit
	 * `sequence`) : leur déclaration (`dev\ApiUi::getFields()`) les ouvre au geste par `writeOnly` ou par
	 * `gestures`, comme le schéma d'écriture que la référence en tire (`dev\ApiDocLib::buildResourceSchemas()`).
	 */
	private static function getPropertiesPublished(string $module, string $gesture): array {

		self::$fieldsPublished ??= \dev\ApiUi::getFields();

		$fields = self::$fieldsPublished[$module] ?? [];

		return array_keys(array_filter($fields, fn(array $field) => (
			(
				($field['writeOnly'] ?? FALSE) === TRUE or
				array_key_exists('gestures', $field)
			) and
			in_array($gesture, $field['gestures'] ?? ['create', 'update'], TRUE)
		)));

	}

	/**
	 * Une clé du corps que la ressource ne connaît pas se refuse : une faute de frappe ne s'écrirait nulle
	 * part, derrière un 2xx. Une clé connue que la route n'écrit pas se juge ensuite selon le geste, pour
	 * qu'un client qui attend qu'elle s'écrive l'apprenne (décidé le 2026-12-05).
	 *
	 * En modification, une clé que l'élément rend (`$eRead`) passe quand elle reprend la valeur rendue : un
	 * client renvoie l'élément tel qu'il l'a lu. Une clé que l'élément ne rend pas vient d'une autre branche
	 * du corps publié, qui réunit celles de toutes les variantes (un client professionnel n'a pas de prénom),
	 * et reste ignorée : la refuser, c'était refuser l'exemple publié. En création, rien n'est encore lu :
	 * seuls se refusent les champs en lecture seule (`getPropertiesReadOnly()`), et une autre clé connue
	 * reste ignorée.
	 */
	protected function validateBodyProperties(ApiData $data, array $properties, ?Element $eRead = NULL, array $propertiesReadOnly = []): void {

		// Une clé que la closure de la route lit hors de ses listes de propriétés est écrite par elle
		$properties = [...$properties, ...$this->getPropertiesBody($data)];
		$propertiesKnown = $this->getPropertiesKnown($data);
		$read = NULL;

		foreach(array_keys($data->body) as $property) {

			// Une clé numérique d'un objet JSON (`{"0": …}`) se décode en entier
			$property = (string)$property;

			if(in_array($property, $properties, TRUE)) {
				continue;
			}

			if(in_array($property, $propertiesKnown, TRUE) === FALSE) {
				throw new ApiException('Unknown property \''.$property.'\'', 'property_unknown', 400, ['property' => $property]);
			}

			if($eRead === NULL) {

				if(in_array($property, $propertiesReadOnly, TRUE)) {
					throw new ApiException('Property \''.$property.'\' is not written', 'property_not_written', 400, ['property' => $property, 'update' => FALSE]);
				}

				continue;

			}

			$read ??= $data->exportElement($eRead);

			if(
				array_key_exists($property, $read) and
				self::isSameValue($data->body[$property], $read[$property]) === FALSE
			) {
				throw new ApiException('Property \''.$property.'\' is not written', 'property_not_written', 400, ['property' => $property, 'update' => TRUE]);
			}

		}

	}

	// Un nombre se relit parfois en décimal (2.0 pour 2), et une colonne en float32 à quelques décimales près. Un objet
	// vide se lit `{}` et revient décodé en tableau vide : la comparaison se fait sur ce que le JSON transporte.
	private static function isSameValue(mixed $value, mixed $read): bool {

		if(is_object($read)) {
			$read = json_decode(json_encode($read), TRUE);
		}

		if((is_int($value) or is_float($value)) and (is_int($read) or is_float($read))) {
			return (round((float)$value, 4) === round((float)$read, 4));
		}

		// Une liste garde son ordre, un objet JSON n'en a pas : ses clés se comparent quel que soit leur rang
		if(is_array($value) and is_array($read)) {

			if(array_is_list($value) !== array_is_list($read)) {
				return FALSE;
			}

			$keys = array_keys($value);
			$keysRead = array_keys($read);

			if(array_is_list($value) === FALSE) {
				sort($keys, SORT_STRING);
				sort($keysRead, SORT_STRING);
			}

			if($keys !== $keysRead) {
				return FALSE;
			}

			foreach($value as $key => $item) {
				if(self::isSameValue($item, $read[$key]) === FALSE) {
					return FALSE;
				}
			}

			return TRUE;

		}

		return ($value === $read);

	}

	public function getStandalonePropertiesUpdate(ApiData $data): array {
		return [
			'exclude' => [],
			'group' => [],
			'addBuildOnly' => function(&$properties) {

			}
		];
	}

	public function validateStandalonePropertiesUpdate(ApiData $data, array $baseProperties, array &$bodyProperties): void {

		$rules = $this->getStandalonePropertiesUpdate($data);

		foreach($bodyProperties as $property) {

			if(in_array($property, $baseProperties) === FALSE) {

				// Un nom que la ressource connaît est admis et ignoré dans un corps complet : nommé seul, le
				// refus dit qu'il ne se modifie pas, et non qu'il n'existe pas.
				if(in_array($property, $this->getPropertiesKnown($data), TRUE)) {
					throw new ApiException('Property \''.$property.'\' can not be updated', 'property_not_allowed', 400, ['property' => $property, 'standalone' => FALSE]);
				} else {
					throw new ApiException('Unknown property \''.$property.'\'', 'property_unknown', 400, ['property' => $property]);
				}

			}

			if(in_array($property, $rules['exclude'])) {
				throw new ApiException('Property \''.$property.'\' can not be updated standalone', 'property_not_allowed', 400, ['property' => $property, 'standalone' => TRUE]);
			}

			foreach($rules['group'] as $group) {

				if(
					in_array($property, $group) and
					count(array_intersect($group, $bodyProperties)) !== count($group)
				) {
					throw new ApiException('Properties \''.implode('\', \'', $group).'\' must be updated together', 'property_together', 400, ['properties' => implode(', ', $group)]);
				}

			}

		}

		// On réordonne les propriétés par rapport à $baseProperties
		$bodyProperties = array_intersect($baseProperties, $bodyProperties);

	}

}


/**
 * Une exception du socle passe les arguments de son message, même vides : le message rendu est
 * alors celui de \api\AlertUi sous la clé `Api::<code>`, le texte anglais n'étant qu'un repli.
 * Une ressource qui lève la sienne n'en passe pas, son message sort tel qu'elle l'a écrit, et le
 * code qu'elle réemploie ne lui impose pas le message générique du socle.
 */
class ApiException extends Exception {

	/**
	 * Le détail qu'une ressource joint à son refus, rendu sous `data` dans l'entrée de l'erreur. Hors du
	 * constructeur, que les exceptions filles redéfinissent sans appeler celui-ci.
	 */
	protected ?array $data = NULL;

	public function __construct(
		protected $message,
		protected $code,
		protected int $statusCode,
		protected ?array $arguments = NULL
	) {
	}

	public function getStatusCode(): int {
		return $this->statusCode;
	}

	public function setData(array $data): void {
		$this->data = $data;
	}

	public function getData(): ?array {
		return $this->data;
	}

	public function getOutputMessage(): ?string {

		if($this->arguments === NULL) {
			return $this->message;
		}

		return \api\AlertUi::getError('Api::'.$this->code, $this->arguments) ?? $this->message;

	}

}

class RateLimitApiException extends ApiException {

	protected int $statusCode = 429;

	public function __construct(
		protected $message,
		protected $code,
		protected ?array $arguments = NULL,
		public readonly int $retryAfter = 1
	) {

	}

}

class AuthentificationApiException extends ApiException {

	public function __construct(
		protected $message,
		protected $code,
		protected int $statusCode,
		protected ?array $arguments = NULL,
		public readonly \api\AccessToken $eAccessToken = new \api\AccessToken()
	) {
	}

}

class ResourceApiException extends ApiException {

	protected int $statusCode = 400;

	public function __construct(
		public readonly FailWatch $fw
	) {

	}

}


abstract class ApiInternalData {

	public array $body = [];

	/**
	 * Le corps JSON d'un appel qui n'est pas une requête HTTP (`ApiRoute::writeRoute()`), que `Api::load()` lit à la
	 * place de `php://input`, où se trouve alors la requête de l'appelant. NULL sous `run()`.
	 */
	public ?string $requestBody = NULL;

	/** Les arguments de l'adresse : la query string d'une requête, ou l'identifiant passé à `ApiRoute::read()`. */
	public array $query = [];

	protected array $input = [];
	protected array $output = [];
	protected ?array $file = NULL;

	/** Les clés de la sortie que le journal des appels masque (`pushSecret()`) */
	private array $secrets = [];

	public int $httpCode = 200;

	public Api $api;
	public Element $e;
	public string $module;

	/**
	 * Les marques d'une modification conditionnelle (`ModuleApi::update()`, clé `expected`). `update()` pose
	 * `lockForUpdate` avant de relire l'élément ; `ModuleApi::getById()` la lit pour lire sous verrou, et pose
	 * `lockedForUpdate` quand il l'a fait ; `ModuleApi::load()` exige la seconde, prend l'instantané et retire la
	 * première, pour que la relecture de la réponse ne verrouille rien. Deux marques et non une : une surcharge de
	 * `getById()` qui n'appelle pas le socle ne verrouille rien, et seule la seconde le dit.
	 */
	public bool $lockForUpdate = FALSE;
	public bool $lockedForUpdate = FALSE;

	/**
	 * La transaction que `ModuleApi::getById()` a ouverte pour verrouiller : le modèle qui la porte, son serveur
	 * et la pile de ce serveur avant elle, la seule que `update()` puisse rendre à son appelant.
	 *
	 * @var array{model: ModuleModel, server: string, stack: int}|null
	 */
	public ?array $lockTransaction = NULL;

	/** Les champs de l'élément relu sous verrou que `expected` peut nommer, au format de la lecture. */
	public ?array $expectedSnapshot = NULL;

	public function __construct(
		public readonly array $routeInfo,
		public readonly \api\AccessToken $eAccessToken,
		public readonly array $authorizedScopes = []
	) {

		$this->api = new $this->routeInfo['class'];

	}

	/**
	 * Le scope s'ouvre-t-il à la référence du jeton ? Le cadriciel ne connaît que l'ouverture
	 * générale de l'écriture ; l'application qui ouvre un domaine à certaines références seulement
	 * redéfinit la méthode, et la page qui propose les scopes d'une clé doit répondre par la même
	 * règle, sans quoi elle proposerait un accès que l'appel refuse.
	 */
	public function acceptScope(string $scope): bool {
		return \api\ApiSetting::isScopeOpen($scope, \api\ApiSetting::IS_API_WRITE_ACTIVE);
	}

	/**
	 * Le droit d'un élément pour la personne du jeton : `$can` répond, ou lève son propre refus. Le cadriciel juge
	 * chaque appel ; l'application qui sait qu'un jeton agit au nom de qui a tous les droits de sa structure
	 * redéfinit la méthode pour l'admettre sans juger.
	 */
	public function validateElement(\Closure $can): void {

		if($can() === FALSE) {
			throw new ApiException('The user can not write this element', 'user_not_allowed', 403);
		}

	}

	/**
	 * Le jeton porte-t-il ce scope, ou un scope qui l'englobe, comme le contrôle d'une route
	 * (`ApiSetting::getEnclosingScopes()`) ? Pour une route qu'un autre scope ouvre et dont la réponse
	 * dépend de celui-ci. Le contrôle d'une route reste `validateScope()`.
	 */
	public function hasScope(string $scope): bool {
		return \api\ApiSetting::hasScope($this->authorizedScopes, $scope);
	}

	public function get(string $key, mixed $default = NULL): mixed {

		if(str_starts_with($key, '?')) {
			return $this->input[substr($key, 1)] ?? $default;
		} else {
			return $this->input[$key] ?? throw new ApiException('Key \''.$key.'\' not found', 'missing_argument', 400, ['argument' => $key]);
		}

	}

	public function set(string $key, mixed $value): void {
		$this->input[$key] = $value;
	}

	public function exists(string $key): mixed {
		return array_key_exists($key, $this->input);
	}

	public function getOutput(): array {
		return $this->output;
	}

	/** Une route qui rend un document PDF plutôt que du JSON : le corps de la réponse est le fichier. */
	public function pushPdf(string $content, string $filename): void {
		$this->file = ['content' => $content, 'filename' => $filename, 'contentType' => NULL];
	}

	/**
	 * Une route qui rend un fichier d'un autre type, une image déposée par exemple. Le type est celui
	 * que le fichier a reçu au dépôt, jamais celui que son nom suggère, et la réponse porte
	 * `X-Content-Type-Options: nosniff`, pour qu'un navigateur n'en devine pas un autre sur le contenu.
	 */
	public function pushFile(string $content, string $filename, string $contentType): void {
		$this->file = ['content' => $content, 'filename' => $filename, 'contentType' => $contentType];
	}

	public function getFile(): ?array {
		return $this->file;
	}

	public function push(string $key, int|float|string|bool|array|null $value): self {
		$this->output[$key] = $value;
		return $this;
	}

	/**
	 * Une valeur que le client reçoit une seule fois, et que le journal des appels, lu par tout administrateur de
	 * la structure, ne garde pas (`getLoggedOutput()`). Le masque tient à la clé et non à la valeur : une clé
	 * réécrite ensuite reste masquée.
	 *
	 * Un secret ne passe jamais par `setData()` d'une exception : la voie d'erreur journalise ses données telles
	 * quelles.
	 */
	public function pushSecret(string $key, string $value): self {

		$this->output[$key] = $value;
		$this->secrets[] = $key;

		return $this;

	}

	/**
	 * La sortie telle que le journal des appels la garde, chaque valeur de `pushSecret()` remplacée. Une clé
	 * de la sortie ne se retire jamais, aucune écriture de `ApiInternalData` n'en supprime.
	 */
	public function getLoggedOutput(): array {

		$output = $this->output;

		foreach($this->secrets as $key) {
			$output[$key] = \dev\ErrorPhpLib::HIDDEN_VALUE;
		}

		return $output;

	}

	public function pushObject(?string $key, Element $e): self {

		$value = $this->exportElement($e);

		if($key === NULL) {
			$this->output = array_merge($this->output, $value);
		} else {
			$this->output[$key] = $value;
		}

		return $this;

	}

	public function pushCollection(?string $key, Collection $c): self {

		$values = $this->exportCollection($c);

		if($key === NULL) {
			$this->output = array_merge($this->output, $values);
		} else {
			$this->output[$key] = $values;
		}

		return $this;
	}

	public function exportCollection(Collection $c): array {

		$values = [];

		foreach($c as $e) {
			$values[] = $this->exportElement($e);
		}

		return $values;

	}

	public function exportElement(Element $e): array {

		$module = $e->getModule();

		[
			'properties' => $properties,
			'correlations' => $correlations
		] = Api::getElement($module, $e);

		$output = [];

		foreach($properties($this, $e) as $property) {

			$correlation = $correlations[$property] ?? NULL;

			if($correlation instanceof Closure) {
				$newValue = $correlation($this, $e, 'out');
			} else {

				if($e->offsetExists($property) === FALSE) {
					continue;
				}

				$value = $e->offsetGet($property);

				if(is_array($correlation)) {
					$newValue = $correlation[$value] ?? throw new Exception('Missing value');
				} else if($correlation instanceof Closure) {
					$newValue = $correlation($this, $value, 'out');
				} else if($value instanceof Element) {
					$newValue = $value->empty() ? NULL : $value['id'];
				} else {
					$newValue = $value;
				}

			}

			$output[$property] = $newValue;

		}

		return $output;

	}

}
?>
