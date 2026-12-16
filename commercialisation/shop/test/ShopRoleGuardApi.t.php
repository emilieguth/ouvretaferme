<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';
require_once __DIR__.'/ShareFixture.php';

/**
 * Une route d'écriture des boutiques et des catalogues refuse ce que sa page refuse au rôle de la personne.
 * `ModuleApi` juge pour la personne du jeton le `can*` du geste sur l'élément (`ModuleApi::validateGesture()`),
 * après la lecture d'une route à identifiant et le `load()` d'une création : gérer la structure, que `Catalog`,
 * `Point`, `Shop` et `Date` lisent sur la structure de l'élément, `Department` sur celle de sa boutique, `Range` et
 * `Share` sur celle de la boutique ou de l'élément, l'API ne servant que ceux dont l'une des deux est la structure
 * du jeton. Une offre de catalogue s'écrit par qui vend (`Offer::canWrite()`). Les lectures restent à qui vend.
 *
 * Aucun appel de bout en bout n'atteint ces refus aujourd'hui : `authorized()` ne sert une clé ou un jeton
 * tiers qu'à un administrateur, et le jeton de la caisse ne porte pas les boutiques. Le test lit donc la route
 * lui-même, comme `ApiRoute::run()` avant le callback, sous un jeton qui n'est pas une clé et que borne le scope des
 * boutiques, chaque route sur un élément de F1 et avec le corps que lit sa création. La personne du planning de
 * F1 reçoit, le temps du cas, le droit de vendre, pour que le refus juge la gestion et non la vente.
 *
 * Les routes d'écriture du scope des boutiques sont classées ici, sauf celles que
 * `ApiRouteGuardSentinelTest::AUTHORIZED` ouvre à qui vend : une route qui y entre se classe, ou le test rougit.
 *
 * Lancement : dev/test package=shop file=ShopRoleGuardApi
 */
class ShopRoleGuardApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;
	use ShareFixture;

	const EMAIL_PLANNING = 'decor.f1.planning@example.org';

	const SCOPES = ['commercialisation.shops:read', 'commercialisation.shops:write'];

	/** Les routes que la page réserve à qui gère la structure (`Structure::canManage()`). */
	const ROUTES_MANAGE = [
		'POST catalog', 'PUT catalog/{id}', 'DELETE catalog/{id}',
		'PUT shop/{id}',
		'POST shopDate', 'PUT shopDate/{id}',
		'POST shopDepartment', 'PUT shopDepartment/{id}', 'DELETE shopDepartment/{id}',
		'POST point', 'PUT point/{id}', 'DELETE point/{id}',
		'POST shopRange', 'PUT shopRange/{id}', 'DELETE shopRange/{id}',
		'PUT shopShare/{id}',
	];

	/** Les routes que la page ouvre à qui vend (`Structure::canWriteSelling()`). */
	const ROUTES_SELLING = [
		'POST catalogOffer', 'PUT catalogOffer/{id}', 'DELETE catalogOffer/{id}',
	];

	protected function getTransactionModel(): \ModuleModel {
		return new ShopModel();
	}

	public function tearDown(): void {

		\user\ConnectionLib::unrestrict();
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	/** La description de la route `<méthode> <route>`. */
	private function getRouteInfo(string $key): array {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		[$method, $route] = explode(' ', $key, 2);

		return new \ReflectionProperty(\Api::class, 'routes')->getValue()[$method][$route];

	}

	/** La personne en ligne sous un jeton que bornent F1 et le scope des boutiques, comme le pose `connect()`. */
	private function connectByToken(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], self::SCOPES);
		\structure\MemberLib::clearCache();

	}

	/** La personne du planning de F1, à qui le rôle donne le droit de vendre le temps du cas. */
	private function getSeller(): \user\User {

		$eUser = \user\UserLib::getByEmail(self::EMAIL_PLANNING);

		if($eUser->empty()) {
			return $eUser;
		}

		$eRole = \structure\Member::model()
			->select('role')
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->get()['role'];

		// Sans build() : le cas ne veut que le droit de vendre donné au rôle, que la page des rôles change après avoir
		// vérifié qui le pose, et la transaction du cas l'annule ; les rôles se relisent dans un cache redis, vidé ici
		\structure\Role::model()->update($eRole, ['selling' => TRUE]);
		\structure\RoleLib::deleteCache($this->eStructure);

		return $eUser;

	}

	private function getData(array $routeInfo, array $query = [], array $body = []): \ApiData {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE]),
			'user' => \user\ConnectionLib::getOnline()
		]));
		$data->eStructure = $this->eStructure;
		$data->query = $query;
		$data->body = $body;

		return $data;

	}

	/**
	 * Le code du refus que lève la lecture de la route, comme `ApiRoute::run()` la fait avant le callback, ou `NULL`
	 * si elle la laisse passer : le `load()` de la ressource, où `ModuleApi` juge le geste d'une route à identifiant,
	 * puis le jugement d'une route sans identifiant.
	 */
	private function getLoadRefusal(array $routeInfo, array $query = [], array $body = []): ?string {

		$data = $this->getData($routeInfo, $query, $body);

		// `Api::load()` relit le corps d'une écriture sur l'entrée de la requête, comme sous `callApi()`
		\dev\ApiTestInput::set(json_encode($body));

		try {
			new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
		} catch(\ApiException $e) {
			return $e->getCode();
		} finally {
			\dev\ApiTestInput::restore();
		}

		return NULL;

	}

	/**
	 * Ce que rend la lecture de chaque route déclarée pour la personne en ligne, sur l'élément et le corps de
	 * `$inputs` : un code de refus, `NULL` si elle passe, ou l'exception qu'elle lève, qui vient avant le droit et le
	 * cacherait.
	 */
	private function getRouteRefusals(array $inputs): array {

		$refusals = [];

		foreach([...self::ROUTES_MANAGE, ...self::ROUTES_SELLING] as $key) {

			[$query, $body] = $inputs[$key];

			try {
				$refusals[$key] = $this->getLoadRefusal($this->getRouteInfo($key), $query, $body);
			} catch(\Throwable $e) {
				$refusals[$key] = get_class($e).' : '.$e->getMessage();
			}

		}

		return $refusals;

	}

	/** `$refused` refusées, toutes les autres routes déclarées ouvertes. */
	private function getExpected(array $refused): array {

		$expected = [];

		foreach([...self::ROUTES_MANAGE, ...self::ROUTES_SELLING] as $key) {
			$expected[$key] = in_array($key, $refused, TRUE) ? 'user_not_allowed' : NULL;
		}

		return $expected;

	}

	/** Une boutique de `$eStructure`, écrite et relue sous sa structure. */
	private function createShop(\structure\Structure $eStructure, bool $shared): Shop {

		// `createdBy` se date de l'utilisateur en ligne, que la colonne exige
		\user\ConnectionLib::setOnline($this->getAdmin());

		$eShop = new Shop([
			'name' => 'zzTest boutique des droits',
			'fqn' => 'zztest-droits-'.uniqid(),
			'structure' => $eStructure,
			'type' => Shop::PRIVATE,
			'shared' => $shared,
			'hasPoint' => FALSE
		]);

		return $this->inStructure($eStructure, function() use($eShop) {

			// Sans build() : il jugerait l'adresse (fqn), le paiement et le partage que règle le gérant ; le cas ne veut
			// qu'une boutique à nommer, et la transaction l'annule
			ShopLib::create($eShop);

			return Shop::model()
				->select(Shop::getSelection())
				->whereId($eShop['id'])
				->get();

		});

	}

	/** Une date ouverte de `$eShop`, écrite sous la structure qui tient la boutique. */
	private function createDate(Shop $eShop): Date {

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $eShop['structure'],
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', \Clock::shift('+1 day')),
			'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift('+7 days')),
			'deliveryDate' => date('Y-m-d', \Clock::shift('+10 days')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		return $this->inStructure($eShop['structure'], function() use($eDate) {

			// Sans build() : il jugerait l'ordre des bornes de commande et la livraison que saisit le gérant ; le cas les
			// pose dans l'ordre, et la transaction l'annule
			DateLib::create($eDate);

			return $eDate;

		});

	}

	/**
	 * Pour chaque route déclarée, l'identifiant d'un élément de F1 et le corps que lit le `load()` d'une création,
	 * posés par la clé, qui agit au nom d'un administrateur, ou sans build() pour ce que l'API n'écrit pas : la
	 * boutique personnelle de F1 et sa date, sa boutique collective et son rayon, et la boutique collective de F2
	 * qu'elle a rejointe, avec sa participation et son rattachement.
	 *
	 * @return array<string, array{0: array, 1: array}>
	 */
	private function getRouteInputs(): array {

		$catalog = $this->callApi('POST', 'catalog', body: [
			'name' => 'zzTest catalogue des droits',
			'type' => \catalog\Catalog::PRO,
			'availability' => \catalog\Catalog::CUSTOM
		]);

		$point = $this->callApi('POST', 'point', body: [
			'type' => Point::PLACE,
			'name' => 'zzTest point des droits',
			'description' => NULL,
			'place' => 'Place du marché',
			'address' => '1 rue du Test, 63450 Tallende'
		]);

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'name' => 'zzTest produit des droits',
			'profile' => \product\Product::OTHER,
			'distribution' => \product\Product::PRODUCTION,
			'pro' => TRUE,
			'private' => FALSE,
			'proPrice' => 10.0,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'vat' => \product\ProductSetting::VAT_UNKNOWN,
			'discountable' => TRUE,
			'duplicateOf' => new \product\Product()
		]);

		// Sans build() : il jugerait les prix et les étiquettes que saisit le gérant ; le cas ne veut qu'un produit à
		// mettre au catalogue, et la transaction l'annule
		\product\ProductLib::create($eProduct);

		$offer = $this->callApi('POST', 'catalogOffer', body: [
			'catalog' => $catalog['body']['id'], 'product' => $eProduct['id'], 'price' => 10.0, 'priceInitial' => NULL,
			'packaging' => NULL, 'promotion' => 'none', 'promotionCustom' => NULL,
			'limitMin' => NULL, 'limitMax' => NULL, 'limitStartAt' => NULL, 'limitEndAt' => NULL
		]);

		$eShop = $this->createShop($this->eStructure, FALSE);
		$eShopShared = $this->createShop($this->eStructure, TRUE);
		$eShopJoined = $this->createShop(\structure\StructureLib::getById(\structure\FixtureLib::F2), TRUE);

		$this->joinAsProducer($eShopJoined, $this->eStructure);

		$eDate = $this->createDate($eShop);

		$department = $this->callApi('POST', 'shopDepartment', body: [
			'shop' => $eShopShared['id'],
			'name' => 'zzTest rayon des droits',
			'icon' => NULL
		]);

		$eRange = new Range([
			'shop' => $eShopJoined,
			'structure' => $this->eStructure,
			'catalog' => new \catalog\Catalog(['id' => $catalog['body']['id']]),
			'status' => Range::MANUAL,
			'cDate' => new \Collection()
		]);

		// Sans build() : il jugerait le catalogue et les créneaux que poste le formulaire ; le cas veut un
		// rattachement sans créneau, et la transaction l'annule
		RangeLib::create($eRange);

		$eShare = Share::model()
			->select('id')
			->whereShop($eShopJoined)
			->whereStructure($this->eStructure)
			->get();

		$this->assertEquals(
			[201, 201, 201, 201, TRUE, TRUE],
			[$catalog['status'], $point['status'], $offer['status'], $department['status'], $eRange->exists(), $eShare->notEmpty()],
			'contrôle : un catalogue, un point, une offre, un rayon, un rattachement et une participation de F1'
		);

		return [
			'POST catalog' => [[], []],
			'PUT catalog/{id}' => [['id' => $catalog['body']['id']], []],
			'DELETE catalog/{id}' => [['id' => $catalog['body']['id']], []],
			'PUT shop/{id}' => [['id' => $eShop['id']], []],
			'POST shopDate' => [[], ['shop' => $eShop['id']]],
			'PUT shopDate/{id}' => [['id' => $eDate['id']], []],
			'POST shopDepartment' => [[], ['shop' => $eShopShared['id']]],
			'PUT shopDepartment/{id}' => [['id' => $department['body']['id']], []],
			'DELETE shopDepartment/{id}' => [['id' => $department['body']['id']], []],
			'POST point' => [[], ['type' => Point::PLACE]],
			'PUT point/{id}' => [['id' => $point['body']['id']], []],
			'DELETE point/{id}' => [['id' => $point['body']['id']], []],
			'POST shopRange' => [[], ['shop' => $eShopJoined['id']]],
			'PUT shopRange/{id}' => [['id' => $eRange['id']], []],
			'DELETE shopRange/{id}' => [['id' => $eRange['id']], []],
			'PUT shopShare/{id}' => [['id' => $eShare['id']], []],
			'POST catalogOffer' => [[], []],
			'PUT catalogOffer/{id}' => [['id' => $offer['body']['id']], []],
			'DELETE catalogOffer/{id}' => [['id' => $offer['body']['id']], []],
		];

	}

	/** Chaque route d'écriture du scope des boutiques est dans ROUTES_MANAGE, ROUTES_SELLING ou `AUTHORIZED` de la sentinelle, une seule fois. */
	public function testDeclared(): void {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		$authorized = array_map(fn(string $key) => substr($key, strpos($key, ':') + 1), array_keys(\main\ApiRouteGuardSentinelTest::AUTHORIZED));

		$inventory = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $method => $routesByMethod) {

			if(in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], TRUE) === FALSE) {
				continue;
			}

			foreach($routesByMethod as $route => $routeInfo) {
				if(
					str_starts_with($routeInfo['scope'], 'commercialisation.shops:') and
					in_array($method.' '.$route, $authorized, TRUE) === FALSE
				) {
					$inventory[] = $method.' '.$route;
				}
			}

		}

		$declared = [...self::ROUTES_MANAGE, ...self::ROUTES_SELLING];

		sort($declared);
		sort($inventory);

		$this->assertEquals($inventory, $declared, 'les routes d\'écriture du scope commercialisation.shops, chacune dans ROUTES_MANAGE, ROUTES_SELLING ou ApiRouteGuardSentinelTest::AUTHORIZED');

	}

	/**
	 * Un identifiant qu'aucun élément ne porte se lit avant le droit, comme à l'écran (« 404 avant 403 », décidé le
	 * 2026-12-09) : la route le refuse introuvable, et une création, la boutique inconnue qu'elle nomme. La personne
	 * est membre de F1, la seule structure que borne son jeton, et ne lit donc que l'existence d'identifiants de F1.
	 */
	public function testAbsentIsNotFound(): void {

		$eUser = $this->getSeller();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$this->connectByToken($eUser);

		$absent = 2000000000;

		$refusals = [];

		foreach(['PUT catalog/{id}', 'DELETE catalog/{id}', 'PUT point/{id}', 'PUT shop/{id}', 'POST shopDate', 'POST shopDepartment', 'POST shopRange'] as $key) {
			$refusals[$key] = $this->getLoadRefusal($this->getRouteInfo($key), ['id' => $absent], ['shop' => $absent]);
		}

		$this->assertEquals([
			'PUT catalog/{id}' => 'not_found',
			'DELETE catalog/{id}' => 'not_found',
			'PUT point/{id}' => 'not_found',
			'PUT shop/{id}' => 'not_found',
			'POST shopDate' => 'unknown_shop',
			'POST shopDepartment' => 'unknown_shop',
			'POST shopRange' => 'unknown_shop',
		], $refusals);

	}

	/** La personne qui vend sans gérer ne passe aucune route d'écriture que la page réserve à qui gère, et passe celles de la vente. */
	public function testSellerIsRefused(): void {

		$eUser = $this->getSeller();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$inputs = $this->getRouteInputs();

		$this->connectByToken($eUser);

		$this->assertEquals(TRUE, $this->eStructure->canSelling(), 'prémisse : la personne vend pour F1');
		$this->assertEquals(FALSE, $this->eStructure->canManage(), 'prémisse : la personne ne gère pas F1');

		$this->assertEquals($this->getExpected(self::ROUTES_MANAGE), $this->getRouteRefusals($inputs));

	}

	/**
	 * La garde ne vaut que pour l'écriture : la personne qui vend lit encore chaque ressource du lot, par chaque
	 * route de lecture des classes de ROUTES_MANAGE, et lit sans aucun refus un catalogue et un point de F1.
	 */
	public function testSellerReads(): void {

		$eUser = $this->getSeller();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$catalog = $this->callApi('POST', 'catalog', body: [
			'name' => 'zzTest catalogue des lectures',
			'type' => \catalog\Catalog::PRIVATE,
			'availability' => \catalog\Catalog::CUSTOM
		]);

		$point = $this->callApi('POST', 'point', body: [
			'type' => Point::PLACE,
			'name' => 'zzTest point des lectures',
			'description' => NULL,
			'place' => 'Place du marché',
			'address' => '1 rue du Test, 63450 Tallende'
		]);

		$this->assertEquals([201, 201], [$catalog['status'], $point['status']], 'contrôle : la clé écrit un catalogue et un point de retrait');

		$this->connectByToken($eUser);

		$this->assertEquals(NULL, $this->getLoadRefusal($this->getRouteInfo('GET catalog/{id}'), ['id' => $catalog['body']['id']]), 'GET catalog/{id}, un catalogue de F1');
		$this->assertEquals(NULL, $this->getLoadRefusal($this->getRouteInfo('GET point/{id}'), ['id' => $point['body']['id']]), 'GET point/{id}, un point de F1');

		$classes = array_unique(array_map(fn(string $key) => $this->getRouteInfo($key)['class'], self::ROUTES_MANAGE));

		$refused = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue()['GET'] as $route => $routeInfo) {

			if(in_array($routeInfo['class'], $classes, TRUE) === FALSE) {
				continue;
			}

			try {
				$code = $this->getLoadRefusal($routeInfo, ['id' => $point['body']['id']]);
			} catch(\Throwable) {
				// Tout autre échec vient après la garde : la lecture l'a passée
				$code = NULL;
			}

			if($code === 'user_not_allowed') {
				$refused[] = 'GET '.$route;
			}

		}

		$this->assertEquals([], $refused, 'les lectures des ressources du lot, refusées à qui vend : '.implode(', ', $refused));

	}

	/** L'administrateur passe toutes les gardes, sous le même jeton. */
	public function testAdministratorPasses(): void {

		$inputs = $this->getRouteInputs();

		$this->connectByToken($this->getAdmin());

		$this->assertEquals(TRUE, $this->eStructure->canManage(), 'prémisse : l\'administrateur gère F1');

		$this->assertEquals($this->getExpected([]), $this->getRouteRefusals($inputs));

	}

	/**
	 * Une boutique rejointe et sa date ne se modifient que par la structure qui tient la boutique, et le refus dit qui
	 * l'a jugé : sous un jeton, `ModuleApi` refuse le droit de la personne, même administratrice de F1 ; sous une clé,
	 * qu'il ne juge pas, `getPropertiesUpdate()` refuse l'élément.
	 */
	public function testJoinedShopIsRefused(): void {

		$eShop = $this->createShop(\structure\StructureLib::getById(\structure\FixtureLib::F2), TRUE);

		$this->joinAsProducer($eShop, $this->eStructure);

		$calls = [
			'shop/{id}' => [['id' => $eShop['id']], ['properties' => ['name'], 'name' => 'zzTest renommée']],
			'shopDate/{id}' => [['id' => $this->createDate($eShop)['id']], ['properties' => ['orderEndAt'], 'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift('+8 days'))]],
		];

		$byKey = [];

		foreach($calls as $route => [$query, $body]) {

			$response = $this->callApi('PUT', $route, $body, $query);
			$byKey[$route] = [$response['status'], $response['body'][0]['code'] ?? NULL];

		}

		$this->assertEquals(['shop/{id}' => [403, 'accept_update'], 'shopDate/{id}' => [403, 'accept_update']], $byKey, 'sous une clé');

		$this->connectByToken($this->getAdmin());

		$this->assertEquals(TRUE, $this->eStructure->canManage(), 'prémisse : l\'administrateur gère F1');

		$byToken = [];

		foreach($calls as $route => [$query, $body]) {
			$byToken[$route] = $this->getLoadRefusal($this->getRouteInfo('PUT '.$route), $query, $body);
		}

		$this->assertEquals(['shop/{id}' => 'user_not_allowed', 'shopDate/{id}' => 'user_not_allowed'], $byToken, 'sous un jeton');

	}

}
?>
