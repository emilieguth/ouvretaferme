<?php
namespace api;

/**
 * `\ApiRoute::writeRoute()` : l'écriture par une route de l'API sous un jeton, pour un appelant qui sert déjà la
 * requête de ce jeton (le serveur MCP). Le corps se passe à l'appel, jamais lu dans `php://input`, la route se cherche
 * sous la méthode demandée, et l'appel laisse sa ligne de journal sous la méthode et l'adresse de la route, comme
 * `run()`.
 *
 * Le jeton est celui d'une application tierce, porté par un administrateur de F1 : la personne agit sous ses
 * droits, ramenés aux scopes du jeton (`ApiData::getUserActing()`). Le refus levé après une écriture, que la
 * transaction de l'appel défait, se joue hors de la transaction du test, dans `ApiWriteRouteUndo`.
 *
 * Lancement : dev/test package=api file=ApiWriteRoute
 */
class ApiWriteRouteTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new AccessTokenModel();
	}

	public function tearDown(): void {

		parent::tearDown();

		\user\ConnectionLib::unrestrict();

	}

	public function testWritesUnderAPostRequest(): void {

		$ePlant = $this->createPlant();

		$output = $this->writeRoute('PUT', 'plant/{id}', $ePlant['id'], ['properties' => ['name'], 'name' => 'Espèce renommée par writeRoute']);

		$this->assertEquals('Espèce renommée par writeRoute', $output['name']);
		$this->assertEquals('Espèce renommée par writeRoute', \plant\Plant::model()->select('name')->whereId($ePlant['id'])->get()['name']);

		$eLog = $this->getLastLog('plant/{id}');

		$this->assertEquals(['put', '/'.self::VERSION.'/plant/'.$ePlant['id'], Log::SUCCESS, 200], [$eLog['requestMethod'], $eLog['requestUrl'], $eLog['status'], $eLog['responseStatusCode']], 'la ligne nomme la route, pas la requête servie');

		$this->assertEquals(NULL, \ApiRoute::getOrigin(), 'le journal de l\'appel ne survit pas à l\'appel');

	}

	/**
	 * Une suppression vise un élément, sans corps ; sa ligne de journal porte la méthode et l'adresse de l'élément.
	 */
	public function testDeletesAnElement(): void {

		$ePlant = $this->createPlant();

		$this->writeRoute('DELETE', 'plant/{id}', $ePlant['id'], '');

		$this->assertTrue(\plant\Plant::model()->whereId($ePlant['id'])->exists() === FALSE, 'l\'espèce est supprimée');

		$eLog = $this->getLastLog('plant/{id}');

		$this->assertEquals(['delete', '/'.self::VERSION.'/plant/'.$ePlant['id'], Log::SUCCESS], [$eLog['requestMethod'], $eLog['requestUrl'], $eLog['status']], 'la ligne nomme la méthode et l\'élément');

	}

	/**
	 * Une route sans identifiant, une création ou une écriture en lot, s'écrit avec un identifiant NULL ; sa ligne de
	 * journal porte l'adresse de la route telle quelle.
	 */
	public function testWritesARouteWithoutId(): void {

		$name = 'Espèce créée par writeRoute '.uniqid();

		$output = $this->writeRoute('POST', 'plant', NULL, ['name' => $name, 'color' => '#2b8a3e', 'family' => NULL, 'cycle' => \plant\Plant::ANNUAL, 'plantsSafetyMargin' => NULL, 'seedsSafetyMargin' => NULL]);

		$this->assertEquals($name, $output['name'] ?? NULL, json_encode($output));
		$this->assertEquals(1, \plant\Plant::model()->whereStructure($this->eStructure)->whereName($name)->count(), 'l\'espèce est créée');

		$eLog = $this->getLastLog('plant');

		$this->assertEquals(['post', '/'.self::VERSION.'/plant', Log::SUCCESS], [$eLog['requestMethod'], $eLog['requestUrl'], $eLog['status']], 'la ligne nomme la route sans identifiant');

	}

	public function testRefusals(): void {

		$ePlant = $this->createPlant();

		// [méthode, route, identifiant, scopes, code]
		$cases = [
			'GET' => ['GET', 'plant/{id}', $ePlant['id'], NULL, 'method_not_allowed'],
			'DELETE sans identifiant' => ['DELETE', 'plant', NULL, NULL, 'method_not_allowed'],
			'DELETE avec un corps' => ['DELETE', 'plant/{id}', $ePlant['id'], NULL, 'body_not_allowed'],
			'route sans identifiant appelée avec un identifiant' => ['POST', 'plant', $ePlant['id'], NULL, 'route_not_allowed'],
			'route à identifiant appelée sans identifiant' => ['PUT', 'plant/{id}', NULL, NULL, 'route_not_allowed'],
			'route inconnue' => ['PATCH', 'nothing/{id}', $ePlant['id'], NULL, 'unknown_route'],
			'méthode d\'une autre route' => ['PATCH', 'plant/{id}', $ePlant['id'], NULL, 'method_not_allowed'],
			'scope absent' => ['PUT', 'plant/{id}', $ePlant['id'], ['production.library:read'], 'scope_not_allowed'],
		];

		foreach($cases as $case => [$method, $route, $id, $scopes, $code]) {

			try {
				$this->writeRoute($method, $route, $id, ['properties' => ['name'], 'name' => 'Refusé'], $scopes);
				$this->assertTrue(FALSE, $case.' est refusé');
			} catch(\ApiException $e) {
				$this->assertEquals($code, $e->getCode(), $case);
			}

		}

		$this->assertEquals([Log::ERROR, 403, 'scope_not_allowed'], [$this->getLastLog('plant/{id}')['status'], $this->getLastLog('plant/{id}')['responseStatusCode'], $this->getLastLog('plant/{id}')['responseBody'][0]['code'] ?? NULL], 'un refus clôt sa ligne');

		$this->assertTrue(\plant\Plant::model()->select('name')->whereId($ePlant['id'])->get()['name'] !== 'Refusé', 'rien d\'écrit');

	}

	/**
	 * Le corps se juge comme celui d'une requête : une liste JSON n'est pas un objet.
	 */
	public function testBodyIsJudgedLikeARequest(): void {

		$ePlant = $this->createPlant();

		try {
			\ApiRoute::writeRoute(self::VERSION, 'PUT', 'plant/{id}', $ePlant['id'], '[1]', $this->getAccessToken(), $this->getScopes());
			$this->assertTrue(FALSE, 'une liste est refusée');
		} catch(\ApiException $e) {
			$this->assertEquals('body_not_object', $e->getCode());
		}

	}

	/**
	 * Un appel englobant sous `run()` retrouve son jeton et son journal après l'écriture, qu'elle rende ou qu'elle
	 * refuse.
	 */
	public function testEnclosingCallIsKept(): void {

		$ePlant = $this->createPlant();

		$propertyToken = new \ReflectionProperty(\ApiRoute::class, 'eAccessToken');
		$propertyLog = new \ReflectionProperty(\ApiRoute::class, 'eLog');

		$previousToken = $propertyToken->isInitialized() ? $propertyToken->getValue() : NULL;
		$previousLog = $propertyLog->isInitialized() ? $propertyLog->getValue() : NULL;

		$eAccessTokenEnclosing = new AccessToken(['id' => 1]);
		$eLogEnclosing = new Log(['id' => 1]);

		$propertyToken->setValue(NULL, $eAccessTokenEnclosing);
		$propertyLog->setValue(NULL, $eLogEnclosing);

		try {

			$this->writeRoute('PUT', 'plant/{id}', $ePlant['id'], ['properties' => ['name'], 'name' => 'Espèce de l\'appel englobant']);
			$this->assertTrue(\ApiRoute::getAccessToken() === $eAccessTokenEnclosing and \ApiRoute::getLog() === $eLogEnclosing, 'après une écriture');

			try {
				$this->writeRoute('PUT', 'plant/{id}', $ePlant['id'], ['properties' => ['name'], 'name' => 'Refusé'], ['production.library:read']);
			} catch(\ApiException) {
			}

			$this->assertTrue(\ApiRoute::getAccessToken() === $eAccessTokenEnclosing and \ApiRoute::getLog() === $eLogEnclosing, 'après un refus');

		} finally {
			$propertyToken->setValue(NULL, $previousToken ?? new AccessToken());
			$propertyLog->setValue(NULL, $previousLog ?? new Log());
		}

	}

	private function createPlant(): \plant\Plant {

		$ePlant = new \plant\Plant([
			'name' => 'Espèce de writeRoute '.uniqid(),
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\plant\PlantLib::create($ePlant);

		return $ePlant;

	}

	private function getLastLog(string $route): Log {

		return Log::model()
			->select('requestMethod', 'requestUrl', 'status', 'responseStatusCode', 'responseBody')
			->whereReference($this->eStructure['id'])
			->whereRoute($route)
			->sort(['id' => SORT_DESC])
			->get();

	}

	private function getAccessToken(): AccessToken {

		$eAccessToken = $this->getDevAccessToken($this->eStructure['id']);
		$eAccessToken['client'] = new Client(['isOfficial' => FALSE, 'isPersonal' => FALSE]);

		return $eAccessToken;

	}

	private function getScopes(): array {
		return ScopeLib::getNamesWithRead(ApiSetting::PERSONAL_SCOPE_NAMES);
	}

	/**
	 * L'écriture jouée sous une requête POST, comme sous `/mcp`, dont `php://input` n'est pas le corps de la route.
	 */
	private function writeRoute(string $method, string $route, ?int $id, array|string $body, ?array $scopes = NULL): array {

		$routeProperty = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethod = $routeProperty->getValue();
		$routeProperty->setValue(NULL, 'POST');

		try {
			return \ApiRoute::writeRoute(self::VERSION, $method, $route, $id, is_string($body) ? $body : json_encode($body), $this->getAccessToken(), $scopes ?? $this->getScopes());
		} finally {
			$routeProperty->setValue(NULL, $requestMethod);
		}

	}

}
?>
