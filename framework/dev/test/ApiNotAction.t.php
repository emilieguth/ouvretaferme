<?php
namespace dev;

/**
 * \ApiRoute::run() ne connaissait que les ApiException. Un Lib qui refuse une donnée lève une action
 * web — NotExpectedAction, NotExistsAction —, dont la requête est `error:404` : l'appelant recevait
 * une page d'erreur HTML là où il décode du JSON, et se cassait au décodage plutôt que de lire le
 * refus. 57 de ces levées vivent dans les Libs, dont huit fichiers de modules exposés.
 *
 * Le cas passe par une route sonde plutôt que par une route du produit : celles qui pourraient y
 * mener portent toutes une garde qui refuse avant, et une garde de plus les rendrait à leur tour
 * intestables. La sonde lève depuis son callback, exactement là où un Lib lèverait.
 *
 * Lancement : dev/test package=dev file=ApiNotAction
 */
class ApiNotActionTest extends ApiTest {

	const ROUTE = 'devNotActionProbeAi';

	protected function getTransactionModel(): \ModuleModel {
		return new \api\LogModel();
	}

	public function tearDown(): void {

		$this->forgetProbeRoutes();

		parent::tearDown();

	}

	/** Une donnée refusée par un Lib se lit comme une erreur d'API, pas comme une page introuvable. */
	public function testNotExpectedActionIsRenderedAsApiError(): void {

		$this->registerProbeRoute('PATCH', fn(\ApiData $data) => throw new \NotExpectedAction('sonde'));

		$response = $this->callProbe();

		if($response === NULL) {
			return;
		}

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('unexpected_data', $response['body'][0]['code'] ?? NULL);

		// Le message d'une NotAction est documenté comme interne : il ne part pas chez l'appelant.
		$this->assertDiffer('sonde', $response['body'][0]['message'] ?? NULL);

	}

	/** Les deux sous-classes ne disent pas la même chose et ne rendent donc pas le même code. */
	public function testNotExistsActionIsRenderedAsApiError(): void {

		$this->registerProbeRoute('PATCH', fn(\ApiData $data) => throw new \NotExistsAction('sonde'));

		$response = $this->callProbe();

		if($response === NULL) {
			return;
		}

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une ressource qui lève hors du contrat (ici une TypeError, comme un build() qui reçoit NULL)
	 * rend le contrat d'erreur en JSON et ferme sa ligne du journal, au lieu d'un 500 sans corps.
	 */
	public function testThrowableIsRenderedAsApiError(): void {

		$this->registerProbeRoute('PATCH', fn(\ApiData $data) => throw new \TypeError('sonde'));

		try {
			$response = $this->callApi('PATCH', self::ROUTE, body: []);
		} catch(\TypeError) {
			$this->assertFail('l\'erreur traverse ApiRoute::run() au lieu d\'être rendue en JSON');
			return;
		}

		$this->assertEquals(500, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('internal_error', $response['body'][0]['code'] ?? NULL);

		// Le message d'une erreur PHP nomme du code : il ne part pas chez l'appelant.
		$this->assertDiffer('sonde', $response['body'][0]['message'] ?? NULL);

		$eLog = \api\Log::model()
			->select('status', 'responseStatusCode')
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals(\api\Log::ERROR, $eLog['status'] ?? NULL, 'la ligne du journal reste ouverte');
		$this->assertEquals(500, $eLog['responseStatusCode'] ?? NULL);

	}

	/**
	 * Un Lib qui refuse par `$fw->validate()` lève une FailAction, que \ApiRoute::run() relançait comme la
	 * réponse elle-même : l'appelant recevait 200 et une ligne de texte, et croyait le geste réussi. Le
	 * refus sort comme celui d'une propriété, en 400, une erreur par fail. Relevé par les glaçons de
	 * l'API le 26/11 sur `PATCH sale/{id}/deliver` et `PATCH sale/{id}/payments`.
	 */
	public function testFailActionIsRenderedAsResourceError(): void {

		$this->registerProbeRoute('PATCH', function(\ApiData $data) {

			$fw = new \FailWatch();

			\Fail::log('dev\\Probe::value.check');
			\Fail::log('dev\\Probe::other.check');

			$fw->validate();

		});

		$response = $this->callFailProbe();

		if($response === NULL) {
			return;
		}

		$this->assertEquals(400, $response['status']);
		$this->assertEquals(['resource_error', 'resource_error'], array_column($response['body'], 'type'), json_encode($response['body']));
		$this->assertEquals(['Probe::value.check', 'Probe::other.check'], array_column($response['body'], 'code'), json_encode($response['body']));
		$this->assertEquals(\api\AlertUi::getError('Api::property.check', ['property' => 'value']), $response['body'][0]['message'] ?? NULL);

		$eLog = \api\Log::model()
			->select('status', 'responseStatusCode')
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals(\api\Log::ERROR, $eLog['status'] ?? NULL, 'la ligne du journal reste ouverte');
		$this->assertEquals(400, $eLog['responseStatusCode'] ?? NULL);

	}

	/**
	 * Un argument que la route lit sans que l'appel l'ait posé, ou posé à null, rendait 500
	 * `missing_argument` : l'appelant lisait une erreur interne là où son appel manquait d'une valeur.
	 * Relevé par les glaçons de l'API le 26/11 sur les filtres vides et sur `POST catalogOffer`.
	 */
	public function testMissingArgumentIsRefusedWithItsName(): void {

		// L'argument est facultatif pour que le socle laisse passer l'appel qui ne le porte pas, et
		// accepte null pour que celui qui le pose à null arrive aussi jusqu'à la route
		$this->registerProbeRoute('PATCH', fn(\ApiData $data) => $data->push('probe', $data->get('value')), ['?value' => new \FilterValidator('?int32')]);

		foreach([[], ['value' => NULL]] as $body) {

			$response = $this->callApi('PATCH', self::ROUTE, body: $body);

			$this->assertEquals(400, $response['status'], json_encode($body));
			$this->assertEquals('missing_argument', $response['body'][0]['code'] ?? NULL, json_encode($body));
			$this->assertEquals(\api\AlertUi::getError('Api::missing_argument', ['argument' => 'value']), $response['body'][0]['message'] ?? NULL);

		}

	}

	/** La forme courte, `new FailAction('<fail>')`, sort de même. */
	public function testFailActionWithNameIsRenderedAsResourceError(): void {

		$this->registerProbeRoute('PATCH', fn(\ApiData $data) => throw new \FailAction('dev\\Probe::value.check'));

		$response = $this->callFailProbe();

		if($response === NULL) {
			return;
		}

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('Probe::value.check', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Contrôle du contrôle : les deux cas passeraient si la sonde ne levait plus rien. Une route qui
	 * rend normalement doit continuer de rendre 200.
	 */
	public function testProbeRouteAnswersWhenNothingIsThrown(): void {

		$this->registerProbeRoute('PATCH', fn(\ApiData $data) => $data->push('probe', TRUE));

		$response = $this->callApi('PATCH', self::ROUTE, body: []);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(TRUE, $response['body']['probe'] ?? NULL);

	}

	/**
	 * L'appel de la sonde, dont l'échec attendu est justement que rien ne soit levé jusqu'ici : sans le
	 * filet, l'action web traverse \ApiRoute::run() et interrompt le cas sans qu'aucune assertion ne
	 * soit comptée — le test resterait vert sur la régression qu'il est censé voir.
	 */
	private function callProbe(): ?array {

		try {
			return $this->callApi('PATCH', self::ROUTE, body: []);
		} catch(\NotAction) {
			$this->assertFail('l\'action web traverse ApiRoute::run() au lieu d\'être rendue en JSON');
			return NULL;
		}

	}

	/**
	 * L'appel d'une sonde qui lève une FailAction : sans le filet, l'action traverse \ApiRoute::run(), que
	 * callApi() ne rattrape pas, et le cas s'interromprait sans assertion comptée.
	 */
	private function callFailProbe(): ?array {

		try {
			return $this->callApi('PATCH', self::ROUTE, body: []);
		} catch(\FailAction) {
			$this->assertFail('la FailAction traverse ApiRoute::run() au lieu d\'être rendue en JSON');
			return NULL;
		}

	}

	/**
	 * \Api::$routes est privée, et la documentation la lit déjà par réflexion
	 * (\dev\ApiDocLib::getRouteInfoForClass). L'y écrire est le seul moyen de faire passer un callback
	 * par le vrai \ApiRoute::run() sans exposer une ressource pour de bon.
	 */
	private function registerProbeRoute(string $requestMethod, \Closure $callback, array $arguments = []): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');

		$routes = $property->getValue();

		$routes[$requestMethod][self::ROUTE] = [
			'requestMethod' => $requestMethod,
			'requestRoute' => self::ROUTE,
			'class' => ApiNotActionProbe::class,
			'id' => FALSE,
			'callback' => $callback,
			'arguments' => $arguments,
			'scope' => 'general:write',
			'reference' => TRUE
		];

		$property->setValue(NULL, $routes);

	}

	/** La route ne survit pas au cas : le registre est statique, les tests suivants la verraient. */
	private function forgetProbeRoutes(): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');

		$routes = $property->getValue();

		foreach($routes as $requestMethod => $cRoute) {
			unset($routes[$requestMethod][self::ROUTE]);
		}

		$property->setValue(NULL, $routes);

	}

}

/**
 * La ressource de la sonde. Elle étend \Api et non \ModuleApi : le cas ne porte sur aucun module, et
 * \ApiData en a seulement besoin pour instancier la classe de la route et lui faire lire ses
 * arguments, qu'elle n'a pas.
 */
class ApiNotActionProbe extends \Api {

	public string $scopeName = 'general';

}
?>
