<?php
namespace api;

/**
 * Le jeton de l'appel en cours (`\ApiRoute::getAccessToken()`) : la ressource lit celui que `run()` a authentifié,
 * et toute sortie de l'appel le rend vide, y compris une action qu'une ressource lève exprès et que `run()` relance
 * sans la rendre en JSON. Une ligne de commande enchaîne les appels et les écritures hors API dans un même processus :
 * un jeton resté posé ferait juger une écriture suivante sous le porteur d'un appel fini.
 *
 * Le cas passe par une route sonde (forme de `dev\ApiNotActionTest`), aucune route du produit ne levant d'action.
 *
 * Lancement : dev/test package=api file=AccessTokenCurrent
 */
class AccessTokenCurrentTest extends \dev\ApiTest {

	const ROUTE = 'apiAccessTokenCurrentProbeAi';

	protected function getTransactionModel(): \ModuleModel {
		return new LogModel();
	}

	public function tearDown(): void {

		$this->forgetProbeRoute();
		ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);

		parent::tearDown();

	}

	/** La ressource lit le jeton de l'appel, et il est vide dès que l'appel a répondu. */
	public function testTheResourceReadsTheTokenOfTheCall(): void {

		$eAccessToken = $this->getDevAccessToken($this->eStructure['id']);
		ApiSetting::$devAccessToken = fn() => $eAccessToken;

		$eAccessTokenRead = new AccessToken();

		$this->registerProbeRoute(function(\ApiData $data) use (&$eAccessTokenRead) {
			$eAccessTokenRead = \ApiRoute::getAccessToken();
			$data->push('probe', TRUE);
		});

		$response = $this->callApi('PATCH', self::ROUTE, body: []);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertTrue($eAccessTokenRead === $eAccessToken, 'la ressource lit le jeton que run() a authentifié');
		$this->assertTrue($eAccessTokenRead['user']->is($this->getAdmin()), 'et son porteur');

		$this->assertTrue(\ApiRoute::getAccessToken()->empty(), 'le jeton est vide après une réponse');
		$this->assertTrue(\ApiRoute::getLog()->empty(), 'le journal aussi');

	}

	/** Une action levée par la ressource sort de run() sans réponse JSON, et rend aussi le jeton vide. */
	public function testAnActionThrownByTheResourceLeavesNoToken(): void {

		$eAccessTokenRead = new AccessToken();

		$this->registerProbeRoute(function(\ApiData $data) use (&$eAccessTokenRead) {
			$eAccessTokenRead = \ApiRoute::getAccessToken();
			throw new \VoidAction();
		});

		$this->callApi('PATCH', self::ROUTE, body: []);

		$this->assertTrue($eAccessTokenRead->notEmpty(), 'la ressource a lu un jeton avant de lever');
		$this->assertTrue(\ApiRoute::getAccessToken()->empty(), 'le jeton est vide après une action levée par la ressource');
		$this->assertTrue(\ApiRoute::getLog()->empty(), 'le journal aussi');

	}

	/** Un refus rend le jeton vide comme une réponse. */
	public function testARefusalLeavesNoToken(): void {

		$this->registerProbeRoute(fn(\ApiData $data) => throw new \ApiException('Sonde', 'probe', 400, []));

		$response = $this->callApi('PATCH', self::ROUTE, body: []);

		$this->assertEquals(400, $response['status']);
		$this->assertTrue(\ApiRoute::getAccessToken()->empty(), 'le jeton est vide après un refus');
		$this->assertTrue(\ApiRoute::getLog()->empty(), 'le journal aussi');

	}

	/** Écrite dans le registre privé de `\Api`, comme `dev\ApiNotActionTest::registerProbeRoute()`. */
	private function registerProbeRoute(\Closure $callback): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');

		$routes = $property->getValue();

		$routes['PATCH'][self::ROUTE] = [
			'requestMethod' => 'PATCH',
			'requestRoute' => self::ROUTE,
			'class' => AccessTokenCurrentProbe::class,
			'id' => FALSE,
			'callback' => $callback,
			'arguments' => [],
			'scope' => 'general:write',
			'reference' => TRUE
		];

		$property->setValue(NULL, $routes);

	}

	/** Le registre est statique : les tests suivants verraient la sonde. */
	private function forgetProbeRoute(): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');

		$routes = $property->getValue();
		unset($routes['PATCH'][self::ROUTE]);

		$property->setValue(NULL, $routes);

	}

}

/** La ressource de la sonde, sans module, comme `dev\ApiNotActionProbe`. */
class AccessTokenCurrentProbe extends \Api {

	public string $scopeName = 'general';

}
?>
