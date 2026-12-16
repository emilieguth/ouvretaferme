<?php
namespace selling;

/**
 * Toutes les routes que le jeton de la caisse mobile ouvre hors du marché (`ApiData::OFFICIAL_SCOPE_PREFIXES`,
 * main/Lime.s.php), avec le droit de la page que chacune reprend : SELLING pour qui vend, MANAGE pour qui gère la
 * structure (`ApiData::validateManage()`). L'inventaire est lu sur les routes déclarées, pour qu'une route ajoutée à
 * l'un de ces usages se voie ici avant d'être ouverte au vendeur sans que personne ait pesé son droit.
 *
 * Le parcours appelle chaque route deux fois, sous le jeton du vendeur puis sous celui de l'administrateur, avec un
 * corps vide. `ModuleApi` lit l'élément d'une route à identifiant avant d'en juger le geste (« 404 avant 403 », décidé
 * le 2026-12-09) : le vendeur appelle donc une route que la page réserve à qui gère sur un élément de F1, que la
 * liste de sa ressource rend à l'administrateur, ou sur une vente du décor pour les deux routes du bon de commande,
 * et le refus tombe avant le callback, sans rien écrire. Toute autre route à identifiant s'appelle sur un id qui
 * n'existe pas, où rien ne s'écrit : le vendeur y reçoit 404, que ce parcours ne compte pas pour un refus, et son
 * admission se prouve sur de vrais éléments par `testSellerPassesOnElements()`.
 *
 * Lancement : dev/test package=selling file=MarketMobileRouteApi
 */
class MarketMobileRouteApiTest extends MarketMobileFixtureTest {

	const SELLING = 'selling';
	const MANAGE = 'manage';

	/** Un id qu'aucun élément ne porte. */
	const ID_UNKNOWN = 2000000000;

	const ON_A_SALE = ['PATCH sale/{id}/orderForm', 'PATCH sale/{id}/sendOrderForm'];

	const ROUTES = [
		'commercialisation.customers' => [
			'GET customerList' => self::SELLING,
			'POST customer' => self::SELLING,
			'GET customer/{id}' => self::SELLING,
			'PUT customer/{id}' => self::SELLING,
			'DELETE customer/{id}' => self::MANAGE,
			'GET customerGroupList' => self::MANAGE,
			'POST customerGroup' => self::MANAGE,
			'GET customerGroup/{id}' => self::MANAGE,
			'PUT customerGroup/{id}' => self::MANAGE,
			'DELETE customerGroup/{id}' => self::MANAGE,
			'GET customerPriceList' => self::MANAGE,
			'POST customerPrice' => self::MANAGE,
			'GET customerPrice/{id}' => self::MANAGE,
			'PUT customerPrice/{id}' => self::MANAGE,
			'DELETE customerPrice/{id}' => self::MANAGE,
		],
		'commercialisation.sales' => [
			'GET invoiceList' => self::SELLING,
			'POST invoice' => self::MANAGE,
			'GET invoice/{id}' => self::SELLING,
			'POST invoice/deposit' => self::MANAGE,
			'PUT invoice/{id}' => self::MANAGE,
			'DELETE invoice/{id}' => self::MANAGE,
			'GET invoice/{id}/download' => self::SELLING,
			'PATCH invoice/{id}/cancel' => self::MANAGE,
			'PATCH invoice/{id}/confirm' => self::MANAGE,
			'PATCH invoice/{id}/neverPaid' => self::MANAGE,
			'PATCH invoice/{id}/payments' => self::MANAGE,
			'PATCH invoice/{id}/regenerate' => self::MANAGE,
			'PATCH invoice/{id}/remind' => self::MANAGE,
			'PATCH invoice/{id}/send' => self::MANAGE,
			'GET paymentList' => self::SELLING,
			'GET payment/{id}' => self::SELLING,
			'GET paymentMethodList' => self::SELLING,
			'POST paymentMethod' => self::MANAGE,
			'GET paymentMethod/{id}' => self::SELLING,
			'PUT paymentMethod/{id}' => self::MANAGE,
			'DELETE paymentMethod/{id}' => self::MANAGE,
			'GET saleList' => self::SELLING,
			'POST sale' => self::SELLING,
			'GET sale/{id}' => self::SELLING,
			'PUT sale/{id}' => self::SELLING,
			'DELETE sale/{id}' => self::SELLING,
			'GET sale/{id}/deliveryNote' => self::SELLING,
			'GET sale/{id}/itemsList' => self::SELLING,
			'GET sale/{id}/orderForm' => self::SELLING,
			'PATCH sale/{id}/addProducts' => self::SELLING,
			'PATCH sale/{id}/cancel' => self::SELLING,
			'PATCH sale/{id}/confirm' => self::SELLING,
			'PATCH sale/{id}/customer' => self::SELLING,
			'PATCH sale/{id}/deliver' => self::SELLING,
			'PATCH sale/{id}/deliveryNote' => self::SELLING,
			'PATCH sale/{id}/draft' => self::SELLING,
			'PATCH sale/{id}/neverPaid' => self::SELLING,
			'PATCH sale/{id}/orderForm' => self::MANAGE,
			'PATCH sale/{id}/payments' => self::SELLING,
			'PATCH sale/{id}/prepare' => self::SELLING,
			'PATCH sale/{id}/sendDeliveryNote' => self::SELLING,
			'PATCH sale/{id}/sendOrderForm' => self::MANAGE,
			'POST saleItem' => self::SELLING,
			'GET saleItem/{id}' => self::SELLING,
			'PUT saleItem/{id}' => self::SELLING,
			'DELETE saleItem/{id}' => self::SELLING,
			'GET sellingConfiguration' => self::MANAGE,
			'PUT sellingConfiguration' => self::MANAGE,
		],
		'commercialisation.products' => [
			'GET compositionList' => self::SELLING,
			'POST composition' => self::SELLING,
			'GET composition/{id}' => self::SELLING,
			'PUT composition/{id}' => self::SELLING,
			'DELETE composition/{id}' => self::SELLING,
			'GET composition/{id}/itemsList' => self::SELLING,
			'PATCH composition/{id}/addProducts' => self::SELLING,
			'POST compositionItem' => self::SELLING,
			'GET compositionItem/{id}' => self::SELLING,
			'PUT compositionItem/{id}' => self::SELLING,
			'DELETE compositionItem/{id}' => self::SELLING,
			'GET productList' => self::SELLING,
			'POST product' => self::MANAGE,
			'GET product/{id}' => self::SELLING,
			'PUT product/{id}' => self::MANAGE,
			'DELETE product/{id}' => self::MANAGE,
			'PUT product/{id}/vignette' => self::MANAGE,
			'PATCH product/{id}/disableStock' => self::SELLING,
			'PATCH product/{id}/enableStock' => self::SELLING,
			'PATCH product/{id}/stock' => self::SELLING,
			'DELETE product/{id}/vignette' => self::MANAGE,
			'GET productCategoryList' => self::SELLING,
			'POST productCategory' => self::MANAGE,
			'GET productCategory/{id}' => self::SELLING,
			'PUT productCategory/{id}' => self::MANAGE,
			'DELETE productCategory/{id}' => self::MANAGE,
			'GET stockList' => self::SELLING,
			'GET stock/{id}' => self::SELLING,
			'GET unitList' => self::SELLING,
			'POST unit' => self::MANAGE,
			'GET unit/{id}' => self::SELLING,
			'PUT unit/{id}' => self::MANAGE,
			'DELETE unit/{id}' => self::MANAGE,
		],
		'production.library' => [
			'GET plantList' => self::SELLING,
			'POST plant' => self::MANAGE,
			'GET plant/{id}' => self::SELLING,
			'PUT plant/{id}' => self::MANAGE,
			'DELETE plant/{id}' => self::MANAGE,
			'PUT plant/{id}/vignette' => self::MANAGE,
			'DELETE plant/{id}/vignette' => self::MANAGE,
			'GET plantFamilyList' => self::SELLING,
			'GET plantFamily/{id}' => self::SELLING,
			'GET plantListGlobal' => self::SELLING,
			'GET plantSizeList' => self::SELLING,
			'POST plantSize' => self::MANAGE,
			'GET plantSize/{id}' => self::SELLING,
			'PUT plantSize/{id}' => self::MANAGE,
			'DELETE plantSize/{id}' => self::MANAGE,
			'GET plantTagList' => self::SELLING,
			'GET plantTag/{id}' => self::SELLING,
			'GET plantVarietyList' => self::SELLING,
			'POST plantVariety' => self::MANAGE,
			'GET plantVariety/{id}' => self::SELLING,
			'PUT plantVariety/{id}' => self::MANAGE,
			'DELETE plantVariety/{id}' => self::MANAGE,
			'GET plantVarietyListGlobal' => self::SELLING,
			'GET supplierList' => self::MANAGE,
			'POST supplier' => self::MANAGE,
			'GET supplier/{id}' => self::MANAGE,
			'PUT supplier/{id}' => self::MANAGE,
			'DELETE supplier/{id}' => self::MANAGE,
		],
	];

	public function setUp(): void {

		parent::setUp();

		\api\ApiSetting::$devScopes = self::SCOPES_OFFICIAL;

	}

	public function testRoutesInventory(): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');
		$routes = $property->getValue();

		try {

			\ApiRoute::setVersion('0.1beta');

			foreach(\dev\ApiDocLib::getExposedModules() as $module) {
				\ApiRoute::expose($module);
			}

			$declared = $property->getValue();

		} finally {
			$property->setValue(NULL, $routes);
		}

		$found = [];

		foreach($declared as $requestMethod => $routesForMethod) {

			foreach($routesForMethod as $route => $routeInfo) {

				[$usage] = explode(':', $routeInfo['scope']);

				if(array_key_exists($usage, self::ROUTES)) {
					$found[$usage][] = $requestMethod.' '.$route;
				}

			}

		}

		foreach(self::ROUTES as $usage => $rights) {

			$expected = array_keys($rights);
			sort($expected);

			$routesFound = $found[$usage] ?? [];
			sort($routesFound);

			$this->assertEquals($expected, $routesFound, 'les routes de '.$usage.' ouvertes au jeton de caisse');

		}

	}

	public function testEachRouteAsksTheRightOfItsPage(): void {

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$eSale = $this->createSale($this->getCustomerOther(), ['preparationStatus' => Sale::CONFIRMED]);

		$wrong = [];

		foreach(self::ROUTES as $rights) {

			foreach($rights as $call => $right) {

				[$method, $route] = explode(' ', $call);

				$get = str_contains($route, '{id}') ? ['id' => in_array($call, self::ON_A_SALE) ? $eSale['id'] : self::ID_UNKNOWN] : [];

				$getSeller = ($get !== [] and $right === self::MANAGE and in_array($call, self::ON_A_SALE) === FALSE) ?
					['id' => $this->getElementId($eUserAdmin, $route)] :
					$get;

				$seller = $this->isRefusedToManage($this->callAs($eUserSeller, $method, $route, get: $getSeller));
				$admin = $this->isRefusedToManage($this->callAs($eUserAdmin, $method, $route, get: $get));

				if($seller !== ($right === self::MANAGE)) {
					$wrong[] = $call.' : vendeur '.($seller ? 'refusé' : 'admis').', attendu '.$right;
				}

				if($admin) {
					$wrong[] = $call.' : administrateur refusé';
				}

			}

		}

		$this->assertEquals([], $wrong, 'chaque route demande le droit de sa page');

	}

	/**
	 * Le vendeur passe chaque route d'écriture à identifiant que la page ouvre à qui vend, marché compris, sur un
	 * élément de F1. La route se lit comme `ApiRoute::run()` avant le callback : `ModuleApi` y lit l'élément et y
	 * juge le geste, et rien ne s'écrit. Les refus qu'un callback pose ensuite sur une personne nommée, rendre le
	 * service d'un autre ou le déclarer perdu, ne se jugent pas ici.
	 */
	public function testSellerPassesOnElements(): void {

		$eUserSeller = $this->getSeller(self::SELLER);

		$elements = $this->getElementsSelling();

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());
		$routes = new \ReflectionProperty(\Api::class, 'routes')->getValue();

		\user\ConnectionLib::setOnline($eUserSeller, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], self::SCOPES_OFFICIAL);
		\structure\MemberLib::clearCache();

		$resources = [];
		$refusals = [];

		try {

			$this->assertEquals([TRUE, FALSE], [$this->eStructure->canWriteSelling(), $this->eStructure->canManage()], 'prémisse : la personne vend pour F1 et ne la gère pas');

			foreach($this->getRoutesSelling($routes) as $call) {

				[$method, $route] = explode(' ', $call);

				$resource = strtok($route, '/');
				$resources[$resource] = TRUE;

				try {
					$this->loadInput($eUserSeller, $routes[$method][$route], $elements[$resource]);
				} catch(\Throwable $e) {
					$refusals[] = $call.' : '.get_class($e).' '.$e->getCode().' '.$e->getMessage();
				}

			}

		} finally {
			\user\ConnectionLib::unrestrict();
			\structure\MemberLib::clearCache();
			$this->setAdminOnline();
		}

		$this->assertEquals([], $refusals, 'le vendeur passe chaque route de la vente sur un élément de F1');
		$this->assertEquals([], array_keys(array_diff_key($elements, $resources)), 'chaque élément du décor a sa route');

	}

	/**
	 * Les routes d'écriture à identifiant ouvertes à qui vend : celles de ROUTES, et toutes celles du marché, que la
	 * caisse tient. `marketSaleUnsealed` n'y est pas : sa clé n'est pas un id, et son callback seul la lit.
	 *
	 * @return string[]
	 */
	private function getRoutesSelling(array $routes): array {

		$calls = [];

		foreach($routes as $method => $routesForMethod) {

			foreach($routesForMethod as $route => $routeInfo) {

				if(
					$method === 'GET' or
					$routeInfo['id'] === FALSE or
					$routeInfo['class'] === MarketSaleUnsealed_0_1betaApi::class
				) {
					continue;
				}

				[$usage] = explode(':', $routeInfo['scope']);

				if(
					$usage === 'commercialisation.market' or
					(self::ROUTES[$usage][$method.' '.$route] ?? NULL) === self::SELLING
				) {
					$calls[] = $method.' '.$route;
				}

			}

		}

		return $calls;

	}

	/** Lit la route comme `ApiRoute::run()` avant le callback, sous le jeton de la caisse de `$eUser`. */
	private function loadInput(\user\User $eUser, array $routeInfo, int $id): void {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => TRUE]),
			'user' => $eUser
		]));
		$data->eStructure = $this->eStructure;
		$data->query = ['id' => $id];

		// Le seul argument que demande une de ces routes : le moyen de paiement que retire DELETE marketSale/{id}/payment
		if(array_key_exists('method', $routeInfo['arguments'])) {
			$data->query['method'] = $this->getMethod()['id'];
		}

		// `Api::load()` relit le corps d'une écriture sur l'entrée de la requête, comme sous `callApi()`
		\dev\ApiTestInput::set('{}');

		try {
			new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
		} finally {
			\dev\ApiTestInput::restore();
		}

	}

	/**
	 * Un élément de F1 par ressource que la vente écrit, posé dans la transaction. Le marché de l'ancienne caisse porte
	 * la vente et sa ligne, et le service est pris sur un autre : un marché tenu par ses appareils ne se vend plus en ligne.
	 *
	 * @return array<string, int>
	 */
	private function getElementsSelling(): array {

		$item = [
			'product' => $this->getProduct()['id'], 'nature' => Item::GOOD, 'organic' => Item::NO, 'qualities' => [],
			'name' => NULL, 'packaging' => NULL, 'locked' => Item::PRICE, 'unit' => NULL, 'unitPrice' => 2.0,
			'unitPriceInitial' => NULL, 'number' => 3, 'price' => NULL, 'vatRate' => 5.5
		];

		$eProductComposition = $this->createProduct('zzTest panier des droits', [
			'profile' => \product\Product::COMPOSITION,
			'plant' => NULL,
			'unit' => NULL,
			'private' => TRUE,
			'privatePrice' => 12.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

		// La clé d'API pose les éléments : ses scopes ne sont pas ceux du jeton de la caisse
		\api\ApiSetting::$devScopes = NULL;

		$composition = $this->callApi('POST', 'composition', body: [
			'product' => $eProductComposition['id'],
			'deliveredAt' => date('Y-m-d', \Clock::shift('+10 days')),
			'productsList' => [$item]
		]);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$marketSale = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']]);

		$marketSaleItem = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $marketSale['body']['id'] ?? NULL,
			'parent' => $this->getItemParent($eSaleMarket['id'])['id'],
			'locked' => Item::PRICE, 'number' => 1, 'unitPrice' => 3.0, 'unitPriceInitial' => NULL, 'price' => NULL, 'packaging' => NULL
		]);

		\api\ApiSetting::$devScopes = self::SCOPES_OFFICIAL;

		$this->assertEquals(
			[201, 201, 201],
			[$composition['status'], $marketSale['status'], $marketSaleItem['status']],
			'contrôle : la clé pose une composition, une vente de caisse et sa ligne ('.json_encode([$composition['body'], $marketSale['body'], $marketSaleItem['body']]).')'
		);

		$eSale = $this->createSale($this->getCustomerOther(), ['preparationStatus' => Sale::CONFIRMED]);
		$cItem = $this->createItem($eSale, $this->getProduct());

		return [
			'customer' => $this->getCustomerOther()['id'],
			'sale' => $eSale['id'],
			'saleItem' => $cItem->first()['id'],
			'composition' => $composition['body']['id'],
			'compositionItem' => Item::model()->select('id')->whereSale($composition['body']['id'])->get()['id'],
			'product' => $this->getProduct()['id'],
			'market' => $eSaleMarket['id'],
			'marketSale' => $marketSale['body']['id'],
			'marketSaleItem' => $marketSaleItem['body']['id'],
			'marketDevice' => $this->takeService($this->createMarket(['preparationStatus' => Sale::SELLING]), str_repeat('a', 32))['id'],
		];

	}

	/**
	 * L'id d'un élément de F1 que désigne `$route`, le premier que rend à l'administrateur la liste de sa ressource,
	 * nommée d'après le premier segment de la route (`product/{id}/vignette` se lit par `productList`). Une ressource
	 * dont le décor n'a aucun élément en reçoit un, créé par l'administrateur dans la transaction.
	 */
	private function getElementId(\user\User $eUserAdmin, string $route): int {

		$resource = strtok($route, '/');

		$response = $this->callAs($eUserAdmin, 'GET', $resource.'List', get: ['start' => 1, 'limit' => 1]);

		$id = $response['body']['list'][0]['id'] ?? NULL;

		if($id === NULL) {

			$response = $this->callAs($eUserAdmin, 'POST', $resource, body: $this->getCreateBody($eUserAdmin, $resource));
			$id = $response['body']['id'] ?? NULL;

			$this->assertEquals(201, $response['status'], 'contrôle : l\'administrateur crée un élément de '.$resource.' ('.json_encode($response['body']).')');

		}

		return $id ?? self::ID_UNKNOWN;

	}

	/** Le corps qui crée un élément de `$resource`, que le décor de F1 ne porte pas toujours. */
	private function getCreateBody(\user\User $eUserAdmin, string $resource): array {

		return match($resource) {
			'customerGroup' => ['name' => 'zzTest groupe des droits', 'type' => Customer::PRIVATE, 'color' => '#FF0000'],
			'productCategory' => ['name' => 'zzTest catégorie des droits', 'icon' => NULL],
			'supplier' => ['name' => 'zzTest fournisseur des droits'],
			'plantSize' => ['name' => 'zzTest calibre des droits', 'comment' => NULL, 'plant' => $this->getElementId($eUserAdmin, 'plant'), 'yield' => NULL],
			'plantVariety' => [
				'name' => 'zzTest variété des droits', 'plant' => $this->getElementId($eUserAdmin, 'plant'),
				'supplierSeed' => NULL, 'supplierPlant' => NULL, 'weightSeed1000' => NULL, 'numberPlantKilogram' => NULL
			],
			'invoice' => $this->getInvoiceBody(),
		};

	}

	/** Une facture brouillon d'une vente livrée de F1, à un client particulier, que la clé crée comme `InvoiceApiTest`. */
	private function getInvoiceBody(): array {

		$customer = $this->callApi('POST', 'customer', body: [
			'category' => Customer::PRIVATE,
			'firstName' => 'zzTest',
			'lastName' => 'Facture des droits',
			'commercialName' => NULL,
			'name' => NULL,
			'legalName' => NULL,
			'contactName' => NULL,
			'deliveryCountry' => $this->eStructure['legalCountry']['id'],
			'invoiceCountry' => $this->eStructure['legalCountry']['id'],
			'walletEnabled' => FALSE,
			'invoiceStreet1' => NULL,
			'invoiceStreet2' => NULL,
			'invoicePostcode' => NULL,
			'invoiceCity' => NULL,
			'deliveryStreet1' => NULL,
			'deliveryStreet2' => NULL,
			'deliveryPostcode' => NULL,
			'deliveryCity' => NULL,
			'siret' => NULL,
			'vatNumber' => NULL,
			'vatApplication' => Customer::NORMAL,
			'electronicAddress' => NULL,
			'email' => NULL,
			'phone' => NULL,
			'defaultPaymentMethod' => NULL
		]);

		$sale = $this->callApi('POST', 'sale', body: [
			'customer' => $customer['body']['id'] ?? NULL,
			'deliveredAt' => \Clock::date(),
			'shipping' => NULL,
			'preparationStatus' => Sale::DELIVERED,
			'productsList' => [
				[
					'product' => NULL, 'nature' => Item::SERVICE, 'organic' => Item::NO, 'qualities' => [],
					'name' => 'zzTest prestation des droits', 'packaging' => NULL, 'locked' => Item::PRICE, 'unit' => NULL,
					'unitPrice' => 10.0, 'unitPriceInitial' => NULL, 'number' => 1, 'price' => NULL, 'vatRate' => 20.0
				]
			]
		]);

		$this->assertEquals([201, 201], [$customer['status'], $sale['status']], 'contrôle : la clé crée un client et une vente livrée ('.json_encode([$customer['body'], $sale['body']]).')');

		return [
			'customer' => $customer['body']['id'] ?? NULL,
			'sales' => [$sale['body']['id'] ?? NULL],
			'date' => \Clock::date(),
			'dueDate' => date('Y-m-d', \Clock::shift('+30 days')),
			'paymentCondition' => NULL,
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT
		];

	}

	/** Le refus du droit de la page, que le vendeur du décor ne reçoit pour aucune autre raison : il passe `isSelling()`. */
	private function isRefusedToManage(array $response): bool {

		return (
			$response['status'] === 403 and
			($response['body'][0]['code'] ?? NULL) === 'user_not_allowed'
		);

	}

}
?>
