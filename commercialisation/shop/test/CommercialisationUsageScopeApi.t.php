<?php
namespace shop;

require_once __DIR__.'/ShareFixture.php';

/**
 * Les cinq usages de commercialisation (`products`, `customers`, `sales`, `market` et `shops`) : chacun
 * lit ses ressources et rien d'autre de la commercialisation, et le scope du domaine continue de les
 * ouvrir toutes.
 *
 * La clé de dev porte d'ordinaire tous les scopes personnels : `ApiSetting::$devScopes` la limite le
 * temps d'une méthode, et `tearDown()` la rend. Chaque refus est précédé d'un cas accepté sur la même
 * route, pour qu'un 403 ne dise pas seulement que tout est refusé.
 *
 * Boutiques, dates et ventes vivent dans la base commune : tout se pose dans la transaction du test.
 *
 * Lancement : dev/test package=shop file=CommercialisationUsageScopeApi
 */
class CommercialisationUsageScopeApiTest extends \catalog\CatalogFixtureTest {

	use ShareFixture;

	const STRUCTURE = \structure\FixtureLib::F2;

	/**
	 * Par usage, ses classes d'API, ses lectures, et une route de création, appelée au corps vide : un
	 * 400 dit que le contrôle du scope est passé, sans rien écrire.
	 */
	const USAGES = [
		'products' => [
			'classes' => [
				'product\Product_0_1betaApi', 'product\Category_0_1betaApi', 'product\Unit_0_1betaApi', 'product\Stock_0_1betaApi',
				'selling\Composition_0_1betaApi', 'selling\CompositionItem_0_1betaApi',
			],
			'reads' => ['productList', 'productCategoryList', 'unitList', 'compositionList'],
			'create' => 'productCategory',
		],
		'customers' => [
			'classes' => ['selling\Customer_0_1betaApi', 'selling\CustomerGroup_0_1betaApi', 'selling\Grid_0_1betaApi'],
			'reads' => ['customerList', 'customerGroupList', 'customerPriceList'],
			'create' => 'customerGroup',
		],
		'sales' => [
			'classes' => [
				'selling\Sale_0_1betaApi', 'selling\Item_0_1betaApi', 'selling\History_0_1betaApi', 'selling\Configuration_0_1betaApi',
				'selling\Invoice_0_1betaApi', 'payment\Payment_0_1betaApi', 'payment\Method_0_1betaApi',
			],
			'reads' => ['saleList', 'invoiceList', 'paymentList', 'paymentMethodList', 'sellingConfiguration'],
			'create' => 'paymentMethod',
		],
		'market' => [
			'classes' => [
				'selling\Market_0_1betaApi', 'selling\MarketSale_0_1betaApi', 'selling\MarketSaleItem_0_1betaApi', 'selling\MarketDevice_0_1betaApi',
				'selling\MarketSaleUnsealed_0_1betaApi',
			],
			'reads' => ['marketList'],
			'create' => 'market',
		],
		'shops' => [
			'classes' => [
				'shop\Shop_0_1betaApi', 'shop\Date_0_1betaApi', 'shop\Department_0_1betaApi', 'shop\Point_0_1betaApi', 'shop\Range_0_1betaApi',
				'shop\Share_0_1betaApi', 'catalog\Catalog_0_1betaApi', 'catalog\Offer_0_1betaApi', 'selling\SharedSale_0_1betaApi',
			],
			'reads' => ['shopList', 'shopDateList', 'pointList', 'catalogList', 'sharedSaleList'],
			'create' => 'catalog',
		],
	];

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function tearDown(): void {

		\api\ApiSetting::$devScopes = NULL;

		parent::tearDown();

	}

	private function getStructureOther(): \structure\Structure {

		return $this->once('structureOther', fn() => \structure\StructureLib::getById(\structure\FixtureLib::F3));

	}

	/** Une boutique collective tenue par $eStructureHost, rejointe par $eStructureJoined, avec une date. */
	private function createSharedDate(\structure\Structure $eStructureHost, \structure\Structure $eStructureJoined): Date {

		// Créée hors requête, avant que le premier appel n'ait posé l'utilisateur en ligne :
		// createdBy resterait nul, que la colonne refuse (cf ApiData::authorized())
		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique API '.uniqid(),
			'fqn' => 'test-api-usage-'.uniqid(),
			'structure' => $eStructureHost,
			'type' => Shop::PRIVATE,
			'shared' => TRUE,
			'hasPoint' => FALSE,
			'customDisplay' => Shop::LINE,
			'productInput' => Shop::PLUS_MINUS
		]);

		// La boutique est une ligne de la structure qui la tient, la participation une ligne du producteur qui entre
		$this->inStructure($eStructureHost, fn() => ShopLib::create($eShop));
		$this->joinAsProducer($eShop, $eStructureJoined);

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $eStructureHost,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', \Clock::shift('+1 day')),
			'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift('+7 days')),
			'deliveryDate' => date('Y-m-d', \Clock::shift('+10 days')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		// Sans build() : il jugerait l'ordre des bornes de commande et la livraison que saisit le gérant ; le test les pose dans l'ordre, et éprouve le scope qui lit la date, pas sa saisie
		$this->inStructure($eStructureHost, fn() => DateLib::create($eDate));

		return $eDate;

	}

	private function createDateSale(\structure\Structure $eStructure, Date $eDate): \selling\Sale {

		$eCustomer = $this->getCustomer();

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => FALSE,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => $eDate['deliveryDate'],
			'shop' => $eDate['shop'],
			'shopDate' => $eDate
		]);

		// Sans build() : il vérifierait le client et la date que saisit le producteur ; le test pose une vente complète et éprouve le scope qui la lit ;
		// la vente est une ligne du producteur, qui l'écrit
		$this->inStructure($eStructure, fn() => \selling\SaleLib::create($eSale));

		return $eSale;

	}

	private function assertRead(array $response, string $route, string $case): void {

		$this->assertEquals(200, $response['status'], $case.', '.$route.' : '.json_encode($response['body']));

	}

	private function assertRefused(array $response, string $case): void {

		$this->assertEquals(403, $response['status'], $case);
		$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, $case.' ('.json_encode($response['body']).')');

	}

	/**
	 * `commercialisation.<usage>:read` lit chacune de ses routes, et reçoit 403 `scope_not_allowed` sur
	 * chaque lecture des autres usages.
	 */
	public function testUsageReadReadsOnlyItsUsage(): void {

		foreach(self::USAGES as $usage => $definition) {

			\api\ApiSetting::$devScopes = ['commercialisation.'.$usage.':read'];

			foreach($definition['reads'] as $route) {
				$this->assertRead($this->callApi('GET', $route), $route, 'commercialisation.'.$usage.':read');
			}

			foreach(self::USAGES as $usageOther => $definitionOther) {

				if($usageOther === $usage) {
					continue;
				}

				foreach($definitionOther['reads'] as $routeOther) {
					$this->assertRefused($this->callApi('GET', $routeOther), 'commercialisation.'.$usage.':read, GET '.$routeOther);
				}

			}

		}

	}

	/**
	 * `commercialisation.<usage>:read` et `:write` passent le contrôle d'une création de l'usage, et
	 * reçoivent 403 sur la création de chacun des autres.
	 */
	public function testUsageWriteWritesOnlyItsUsage(): void {

		$creates = array_column(self::USAGES, 'create');

		foreach(self::USAGES as $usage => $definition) {

			\api\ApiSetting::$devScopes = ['commercialisation.'.$usage.':read', 'commercialisation.'.$usage.':write'];

			$response = $this->callApi('POST', $definition['create'], body: []);
			$this->assertEquals(400, $response['status'], 'commercialisation.'.$usage.':write passe le contrôle de POST '.$definition['create'].' : '.json_encode($response['body']));

			foreach(array_diff($creates, [$definition['create']]) as $createOther) {
				$this->assertRefused($this->callApi('POST', $createOther, body: []), 'commercialisation.'.$usage.':write, POST '.$createOther);
			}

			// Le mode compte autant que l'usage : la lecture seule ne crée pas
			\api\ApiSetting::$devScopes = ['commercialisation.'.$usage.':read'];
			$this->assertRefused($this->callApi('POST', $definition['create'], body: []), 'commercialisation.'.$usage.':read, POST '.$definition['create']);

		}

	}

	/**
	 * Le scope du domaine rend sur chaque lecture le même corps que le scope d'usage, et passe le contrôle
	 * des créations : une clé personnelle et un jeton émis avant les usages n'y perdent rien. Le décor
	 * pose une ligne dans les listes comparées qui pourraient être vides.
	 */
	public function testDomainScopeStillOpensEveryUsage(): void {

		$this->getCustomer();
		$this->getCustomerGroup();
		$this->createSharedDate($this->eStructure, $this->getStructureOther());

		$filled = ['unitList', 'customerList', 'customerGroupList', 'shopList', 'shopDateList'];

		foreach(self::USAGES as $usage => $definition) {

			foreach($definition['reads'] as $route) {

				\api\ApiSetting::$devScopes = ['commercialisation:read'];
				$domain = $this->callApi('GET', $route);

				\api\ApiSetting::$devScopes = ['commercialisation.'.$usage.':read'];
				$scoped = $this->callApi('GET', $route);

				$this->assertRead($domain, $route, 'commercialisation:read');
				$this->assertEquals(json_encode($scoped['body']), json_encode($domain['body']), 'commercialisation:read et commercialisation.'.$usage.':read rendent le même corps sur '.$route);

				if(in_array($route, $filled, TRUE)) {
					$this->assertTrue(($domain['body']['count'] ?? 0) > 0, 'la liste comparée '.$route.' n\'est pas vide');
				}

			}

			\api\ApiSetting::$devScopes = ['commercialisation:read', 'commercialisation:write'];

			$response = $this->callApi('POST', $definition['create'], body: []);
			$this->assertEquals(400, $response['status'], 'commercialisation:write passe le contrôle de POST '.$definition['create'].' : '.json_encode($response['body']));

		}

	}

	/**
	 * Sur une boutique collective que la structure tient, les ventes de chaque producteur se lisent sous
	 * `shops`, celui de la date, et non sous `sales`, qui ne lit que les ventes de la structure.
	 */
	public function testHostReadsProducerSalesUnderShops(): void {

		$eDate = $this->createSharedDate($this->eStructure, $this->getStructureOther());
		$eSale = $this->createDateSale($this->getStructureOther(), $eDate);

		\api\ApiSetting::$devScopes = ['commercialisation.shops:read'];

		$response = $this->callApi('GET', 'shopDate/{id}/salesList', get: ['id' => $eDate['id']]);
		$this->assertEquals(200, $response['status'], 'shopDate/{id}/salesList sous commercialisation.shops:read : '.json_encode($response['body']));
		$this->assertEquals([$eSale['id']], array_column($response['body']['list'], 'id'), 'la vente du producteur se lit sous shops');

		$response = $this->callApi('GET', 'shopDate/{id}/itemsList', get: ['id' => $eDate['id']]);
		$this->assertEquals(200, $response['status'], 'shopDate/{id}/itemsList sous commercialisation.shops:read : '.json_encode($response['body']));

		\api\ApiSetting::$devScopes = ['commercialisation.sales:read'];

		foreach(['shopDate/{id}/salesList', 'shopDate/{id}/itemsList'] as $route) {
			$this->assertRefused($this->callApi('GET', $route, get: ['id' => $eDate['id']]), 'commercialisation.sales:read, GET '.$route);
		}

	}

	/**
	 * Un producteur qui a rejoint une boutique collective lit sa date sous `shops`, mais pas ce que vendent
	 * les autres producteurs : l'usage ouvre la route, la route garde son refus.
	 */
	public function testProducerStillCannotListTheSalesUnderShops(): void {

		$eDate = $this->createSharedDate($this->getStructureOther(), $this->eStructure);
		$this->createDateSale($this->getStructureOther(), $eDate);

		\api\ApiSetting::$devScopes = ['commercialisation.shops:read'];

		$this->assertEquals(200, $this->callApi('GET', 'shopDate/{id}', get: ['id' => $eDate['id']])['status'], 'la date se lit');

		foreach(['shopDate/{id}/salesList', 'shopDate/{id}/itemsList'] as $route) {

			$response = $this->callApi('GET', $route, get: ['id' => $eDate['id']]);

			$this->assertEquals(403, $response['status'], $route);
			$this->assertEquals('accept_read', $response['body'][0]['code'] ?? NULL, $route.' ('.json_encode($response['body']).')');

		}

	}

	/**
	 * Toute route d'une ressource de commercialisation demande `commercialisation.<scopeUsage de sa
	 * classe>:<mode>`, et ce scope est proposé (`ApiSetting::OAUTH_SCOPE_NAMES`). Lu sur les classes
	 * exposées et sur les routes déclarées, pour qu'une ressource ou une route ajoutée sans usage se voie.
	 */
	public function testRoutesInventory(): void {

		$classesByUsage = [];
		$withoutUsage = [];

		foreach(\dev\ApiDocLib::getExposedModules() as $module) {

			$class = $module.'_0_1betaApi';
			$properties = new \ReflectionClass($class)->getDefaultProperties();

			if($properties['scopeName'] !== 'commercialisation') {
				continue;
			}

			if($properties['scopeUsage'] === '') {
				$withoutUsage[] = $class;
			} else {
				$classesByUsage[$properties['scopeUsage']][] = $class;
			}

		}

		$this->assertEquals([], $withoutUsage, 'ressource de commercialisation sans usage');

		foreach(self::USAGES as $usage => $definition) {

			$classes = $definition['classes'];
			sort($classes);

			$found = $classesByUsage[$usage] ?? [];
			sort($found);

			$this->assertEquals($classes, $found, 'les ressources de commercialisation.'.$usage);

		}

		$this->assertEquals([], array_diff(array_keys($classesByUsage), array_keys(self::USAGES)), 'usage de commercialisation que ce test ne connaît pas');

		$property = new \ReflectionProperty(\Api::class, 'routes');
		$routes = $property->getValue();

		try {

			foreach(\dev\ApiDocLib::getExposedModules() as $module) {
				\ApiRoute::expose($module);
			}

			$declared = $property->getValue();

		} finally {
			$property->setValue(NULL, $routes);
		}

		$wrong = [];
		$missing = [];
		$count = 0;

		foreach($declared as $requestMethod => $routesForMethod) {

			foreach($routesForMethod as $route => $routeInfo) {

				$properties = new \ReflectionClass($routeInfo['class'])->getDefaultProperties();

				if($properties['scopeName'] !== 'commercialisation') {
					continue;
				}

				$count++;

				$mode = match($requestMethod) {
					'GET' => 'read',
					'POST', 'PUT', 'PATCH', 'DELETE' => 'write',
				};

				$scope = 'commercialisation.'.$properties['scopeUsage'].':'.$mode;

				if($routeInfo['scope'] !== $scope) {
					$wrong[] = $requestMethod.' '.$route.' '.$routeInfo['scope'].', attendu '.$scope;
				}

				if(in_array($scope, \api\ApiSetting::OAUTH_SCOPE_NAMES, TRUE) === FALSE) {
					$missing[] = $requestMethod.' '.$route.' '.$scope;
				}

			}

		}

		$this->assertTrue($count > 0, 'l\'inventaire trouve les routes de commercialisation');
		$this->assertEquals([], $wrong, 'route de commercialisation dont le scope ne suit pas l\'usage de sa classe');
		$this->assertEquals([], $missing, 'route de commercialisation dont le scope n\'est pas proposé');

	}

}
?>
