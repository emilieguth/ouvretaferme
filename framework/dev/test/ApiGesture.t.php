<?php
namespace dev;

/**
 * Le droit du geste d'une route d'écriture (`ModuleApi::validateGesture()`), jugé sur l'élément pour la personne du
 * jeton : après la lecture par identifiant, donc 404 avant 403 ; après le `load()` de la ressource pour une route
 * sans identifiant, avant son callback ; de nouveau sur la ligne verrouillée d'une modification conditionnelle ;
 * refusé en 403 `user_not_allowed`. Une clé personnelle passe sans jugement (`ApiData::validateElement()`), et une
 * route posée en `validate: []` n'a pas de droit à juger.
 *
 * Une sonde sur la ressource des produits juge chaque route par une closure qui note ce qu'elle voit et répond ce
 * que le cas lui dicte. Le jeton tiers est celui de l'administrateur de la structure : seule la closure de la sonde
 * refuse.
 *
 * Lancement : dev/test package=dev file=ApiGesture
 */
class ApiGestureTest extends ApiTest {

	const PROBE = 'apiGestureProbeAi';

	const UNKNOWN = 999999999;

	protected function getTransactionModel(): \ModuleModel {
		return new \product\ProductModel();
	}

	public function setUp(): void {

		parent::setUp();

		ApiGestureProbeApi::reset();

		new ApiGestureProbeApi();

	}

	public function tearDown(): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');

		$routes = $property->getValue();

		foreach($routes as $method => $routesByMethod) {

			foreach(array_keys($routesByMethod) as $route) {

				if(str_starts_with($route, self::PROBE)) {
					unset($routes[$method][$route]);
				}

			}

		}

		$property->setValue(NULL, $routes);

		ApiGestureProbeApi::reset();

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);

		parent::tearDown();

	}

	/** Le jeton d'une application tierce, au nom de l'administrateur de la structure : il n'est pas une clé. */
	private function useThirdParty(): void {

		$eAccessToken = new \api\AccessToken([
			'client' => new \api\Client(['isOfficial' => FALSE, 'isPersonal' => FALSE]),
			'reference' => $this->eStructure['id'],
			'user' => $this->getAdmin(),
		]);

		\api\ApiSetting::$devAccessToken = fn() => $eAccessToken;

	}

	private function createProduct(): int {

		$response = $this->callApi('POST', 'product', body: [
			'unit' => NULL, 'name' => 'Geste API', 'category' => NULL, 'profile' => 'other',
			'reference' => NULL, 'compositionVisibility' => NULL, 'plant' => NULL,
			'variety' => NULL, 'packaging' => NULL, 'ingredients' => NULL,
			'frozen' => NULL, 'allergens' => NULL, 'distribution' => 'production', 'origin' => NULL,
			'additional' => NULL, 'description' => NULL, 'organic' => 'no', 'qualities' => [],
			'duplicateOf' => NULL, 'pro' => TRUE, 'private' => FALSE, 'proOrPrivate' => NULL,
			'proPrice' => 15.0, 'proPriceDiscount' => NULL, 'proPackaging' => NULL, 'privatePrice' => NULL,
			'privatePriceDiscount' => NULL, 'vat' => 'FR_VAT_NORMAL', 'proOrPrivatePrice' => NULL,
			'proAccountNumber' => NULL, 'privateAccountNumber' => NULL
		]);

		if($response['status'] !== 201) {
			throw new \Exception('produit refusé : '.json_encode($response['body']));
		}

		return $response['body']['id'];

	}

	private function getName(int $id): string {
		return \product\Product::model()->whereId($id)->getValue('name');
	}

	private function assertRefusal(int $status, string $code, array $response, string $message): void {
		$this->assertEquals([$status, $code], [$response['status'], $response['body'][0]['code'] ?? NULL], $message.' : '.json_encode($response['body']));
	}

	/** Le défaut de chaque geste, comme `ModulePage`, et `addValidate` qui le complète. */
	public function testDefaults(): void {

		$this->callApi('GET', 'product/{id}', get: ['id' => self::UNKNOWN]);

		$routes = new \ReflectionProperty(\Api::class, 'routes')->getValue();

		$this->assertEquals([['canCreate'], 'create'], [$routes['POST']['product']['validate'], $routes['POST']['product']['declaredBy']], 'création');
		$this->assertEquals([['canUpdate'], 'update'], [$routes['PUT']['product/{id}']['validate'], $routes['PUT']['product/{id}']['declaredBy']], 'modification');
		$this->assertEquals([['canDelete'], 'delete'], [$routes['DELETE']['product/{id}']['validate'], $routes['DELETE']['product/{id}']['declaredBy']], 'suppression');
		$this->assertEquals([[], 'read'], [$routes['GET']['product/{id}']['validate'], $routes['GET']['product/{id}']['declaredBy']], 'lecture, sans droit');

		$added = $routes['PUT'][self::PROBE.'/{id}/added'];

		$this->assertEquals(['canWrite', 'requestPut'], [$added['validate'][0], $added['declaredBy']], 'route posée à la main');
		$this->assertTrue(count($added['validate']) === 2 and $added['validate'][1] instanceof \Closure, 'addValidate complète le défaut');

	}

	/** Une route à identifiant juge l'élément lu, refuse en 403 et n'appelle pas son callback ; l'absent sort en 404 sans jugement. */
	public function testJudgedAfterRead(): void {

		$id = $this->createProduct();

		$this->useThirdParty();

		ApiGestureProbeApi::$granted = FALSE;

		$this->assertRefusal(403, 'user_not_allowed', $this->callApi('PATCH', self::PROBE.'/{id}/touch', get: ['id' => $id]), 'droit refusé');
		$this->assertEquals([['id' => $id, 'loaded' => FALSE]], ApiGestureProbeApi::$judged, 'jugé une fois, sur l\'élément lu, avant le reste du load()');
		$this->assertEquals([], ApiGestureProbeApi::$called, 'callback non appelé');

		ApiGestureProbeApi::reset();
		ApiGestureProbeApi::$granted = FALSE;

		$this->assertRefusal(404, 'not_found', $this->callApi('PATCH', self::PROBE.'/{id}/touch', get: ['id' => self::UNKNOWN]), 'identifiant absent');
		$this->assertEquals([], ApiGestureProbeApi::$judged, '404 avant tout jugement');

		ApiGestureProbeApi::reset();

		$response = $this->callApi('PATCH', self::PROBE.'/{id}/touch', get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'droit accordé : '.json_encode($response['body']));
		$this->assertEquals(['touch'], ApiGestureProbeApi::$called, 'callback appelé');

	}

	/** Une route sans identifiant juge l'élément neuf une fois le load() de la ressource fini, et n'appelle pas son callback si le droit manque. */
	public function testJudgedAfterLoad(): void {

		$this->useThirdParty();

		ApiGestureProbeApi::$granted = FALSE;

		$this->assertRefusal(403, 'user_not_allowed', $this->callApi('POST', self::PROBE), 'droit refusé');
		$this->assertEquals([['id' => NULL, 'loaded' => TRUE]], ApiGestureProbeApi::$judged, 'jugé une fois, sur l\'élément neuf, après le load() de la ressource');
		$this->assertEquals([], ApiGestureProbeApi::$called, 'callback non appelé');

		ApiGestureProbeApi::reset();

		$response = $this->callApi('POST', self::PROBE);

		$this->assertEquals(200, $response['status'], 'droit accordé : '.json_encode($response['body']));
		$this->assertEquals(['post'], ApiGestureProbeApi::$called, 'callback appelé');

	}

	/**
	 * Un élément neuf sans aucune propriété se juge comme un autre, comme à l'écran (`ModulePage::doCreate()`) : sans
	 * quoi `Element::validate()` le tiendrait pour absent et refuserait la route à tous.
	 */
	public function testBareElementJudged(): void {

		$this->useThirdParty();

		ApiGestureProbeApi::$bare = TRUE;

		$response = $this->callApi('POST', self::PROBE);

		$this->assertEquals(200, $response['status'], 'droit accordé sur l\'élément nu : '.json_encode($response['body']));
		$this->assertEquals([['id' => NULL, 'loaded' => TRUE]], ApiGestureProbeApi::$judged, 'jugé une fois');
		$this->assertEquals(['post'], ApiGestureProbeApi::$called, 'callback appelé');

		ApiGestureProbeApi::reset();
		ApiGestureProbeApi::$bare = TRUE;
		ApiGestureProbeApi::$granted = FALSE;

		$this->assertRefusal(403, 'user_not_allowed', $this->callApi('POST', self::PROBE), 'droit refusé sur l\'élément nu');
		$this->assertEquals([], ApiGestureProbeApi::$called, 'callback non appelé');

	}

	/** La modification conditionnelle rejoue le jugement sur la ligne verrouillée : un droit perdu entre les deux lectures refuse. */
	public function testReplayedUnderLock(): void {

		$id = $this->createProduct();

		$this->useThirdParty();

		$body = ['properties' => ['name'], 'name' => 'Geste écrit', 'expected' => ['name' => 'Geste API']];

		ApiGestureProbeApi::$answers = [TRUE, FALSE];

		$this->assertRefusal(403, 'user_not_allowed', $this->callApi('PUT', self::PROBE.'/{id}', body: $body, get: ['id' => $id]), 'refus au rejeu');
		$this->assertEquals(2, count(ApiGestureProbeApi::$judged), 'jugé à la lecture puis sous verrou');
		$this->assertEquals('Geste API', $this->getName($id), 'rien écrit');

		ApiGestureProbeApi::reset();

		$response = $this->callApi('PUT', self::PROBE.'/{id}', body: $body, get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'écrit : '.json_encode($response['body']));
		$this->assertEquals(2, count(ApiGestureProbeApi::$judged), 'deux jugements, aucun pour la réponse');
		$this->assertEquals('Geste écrit', $this->getName($id), 'nom écrit');

	}

	/** Une clé personnelle agit au nom d'un administrateur : la route ne juge rien. */
	public function testPersonalKeyAdmitted(): void {

		$id = $this->createProduct();

		ApiGestureProbeApi::$granted = FALSE;

		$response = $this->callApi('PATCH', self::PROBE.'/{id}/touch', get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'clé admise : '.json_encode($response['body']));
		$this->assertEquals([], ApiGestureProbeApi::$judged, 'aucun jugement');
		$this->assertEquals(['touch'], ApiGestureProbeApi::$called, 'callback appelé');

		$response = $this->callApi('POST', self::PROBE);

		$this->assertEquals(200, $response['status'], 'clé admise sans identifiant : '.json_encode($response['body']));
		$this->assertEquals([], ApiGestureProbeApi::$judged, 'aucun jugement sans identifiant');

	}

	/** Une route posée en `validate: []` n'a pas de droit à juger, même sous un jeton tiers. */
	public function testEmptyNotJudged(): void {

		$id = $this->createProduct();

		$this->useThirdParty();

		$response = $this->callApi('PATCH', self::PROBE.'/{id}/free', get: ['id' => $id]);

		$this->assertEquals(200, $response['status'], 'aucun jugement : '.json_encode($response['body']));
		$this->assertEquals(['free'], ApiGestureProbeApi::$called, 'callback appelé');

		$this->assertEquals([], new \ReflectionProperty(\Api::class, 'routes')->getValue()['PATCH'][self::PROBE.'/{id}/free']['validate'], 'liste vide, sans le défaut du geste');

	}

}

/**
 * La ressource des produits, dont chaque route juge une closure : elle note l'élément qu'elle voit et si le `load()`
 * de la ressource était fini, puis répond ce que le cas lui dicte, `$answers` d'abord, `$granted` ensuite.
 */
class ApiGestureProbeApi extends \product\Product_0_1betaApi {

	public static bool $granted = TRUE;
	public static array $answers = [];
	public static array $judged = [];
	public static array $called = [];
	public static bool $loaded = FALSE;

	/** `getNewElement()` rend un élément sans aucune propriété */
	public static bool $bare = FALSE;

	public function __construct() {

		$route = ApiGestureTest::PROBE;
		$judge = fn(\product\Product $e) => self::judge($e);

		$this->update($route.'/{id}', validate: [$judge]);
		$this->delete($route.'/{id}');

		$this->requestPatch($route.'/{id}/touch', [], function(\ApiData $data) {
			self::$called[] = 'touch';
		}, validate: [$judge]);

		$this->requestPatch($route.'/{id}/free', [], function(\ApiData $data) {
			self::$called[] = 'free';
		}, validate: []);

		$this->requestPost($route, [], function(\ApiData $data) {
			self::$called[] = 'post';
		}, validate: [$judge]);

		$this->requestPut($route.'/{id}/added', [], function(\ApiData $data) {
			self::$called[] = 'added';
		}, addValidate: [$judge]);

	}

	public static function reset(): void {

		self::$granted = TRUE;
		self::$answers = [];
		self::$judged = [];
		self::$called = [];
		self::$loaded = FALSE;
		self::$bare = FALSE;

	}

	#[\Override]
	public function getNewElement(\ApiData $data): \product\Product {
		return self::$bare ? new \product\Product() : parent::getNewElement($data);
	}

	public static function judge(\product\Product $e): bool {

		self::$judged[] = ['id' => $e->exists() ? $e['id'] : NULL, 'loaded' => self::$loaded];

		return array_shift(self::$answers) ?? self::$granted;

	}

	#[\Override]
	public function load(\ApiData $data, array $routeInfo): void {

		self::$loaded = FALSE;

		parent::load($data, $routeInfo);

		self::$loaded = TRUE;

	}

}
?>
