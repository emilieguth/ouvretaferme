<?php
namespace selling;

/**
 * Test bout-en-bout des API publiques de la caisse enregistreuse : le marché
 * (commercialisation/selling/api/Market_0_1beta.a.php) et les ventes qu'on y encaisse
 * (api/MarketSale_0_1beta.a.php).
 *
 * Lancement : dev/test package=selling file=MarketApi
 */
class MarketApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un marché préparé, garni des articles du catalogue de caisse. */
	private function getMarket(): Sale {

		$market = $this->once('market', fn() => $this->createMarketFromCatalog(Sale::DRAFT));

		return Sale::model()
			->select(['id', 'preparationStatus'])
			->whereId($market)
			->get();

	}

	/** Le marché ouvert du test en cours, remis à zéro à chaque méthode par setUp(). */
	private ?int $marketSelling = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->marketSelling = NULL;

	}

	/**
	 * Un marché du jour, garni depuis un catalogue : 'source' à sale-catalog commande cette lecture
	 * (ItemLib::buildFromCatalogs()), là où productsList servirait à poser les articles un à un.
	 */
	private function createMarketFromCatalog(string $preparationStatus): int {

		$create = $this->callApi('POST', 'market', body: [
			'customer' => $this->getCollectiveCustomer()['id'],
			'deliveredAt' => date('Y-m-d'),
			'source' => 'sale-catalog',
			'catalogs' => [$this->getCatalog()['id']],
			'productsList' => [],
			'preparationStatus' => $preparationStatus
		]);

		$this->assertEquals(201, $create['status']);

		return $create['body']['id'];

	}

	/**
	 * Une vente encaissée sur le premier article du marché, pour lui donner un cumul vendu et au marché
	 * une vente livrée. Le prix est posé sur la ligne plutôt que repris de l'étal : un article de
	 * catalogue peut être à zéro, et un panier à zéro ne s'encaisse pas.
	 */
	private function createPaidSale(int $market): void {

		$item = $this->callApi('GET', 'market/{id}', get: ['id' => $market])['body']['items'][0];

		$create = $this->callApi('POST', 'marketSale', body: ['market' => $market]);

		$this->assertEquals(201, $create['status']);

		$sale = $create['body']['id'];

		$this->assertEquals(201, $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		])['status']);

		$eMethod = \payment\MethodLib::getForMarket($this->eStructure, new Customer())->first();

		$this->assertTrue($eMethod !== NULL);

		$this->assertEquals(200, $this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eMethod['id']
		], get: ['id' => $sale])['status']);

		$this->assertEquals(200, $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $sale])['status']);

	}

	/**
	 * Le marché ouvert à la vente : le seul où l'on puisse encaisser.
	 *
	 * Il est fabriqué, et non cherché en base : un marché n'est SELLING que le temps d'une journée de
	 * caisse, et une copie de la production prise un autre jour n'en porte aucun. La transaction de
	 * setUp() l'emporte en sortie de test.
	 */
	private function getMarketSelling(): Sale {

		if($this->marketSelling === NULL) {

			$market = $this->createMarketFromCatalog(Sale::CONFIRMED);

			$this->assertEquals(200, $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $market])['status']);

			$this->createPaidSale($market);

			$this->marketSelling = $market;

		}

		return Sale::model()
			->select(['id'])
			->whereId($this->marketSelling)
			->get();

	}

	/** Un marché se tient forcément chez un point de vente : Customer::acceptMarket() exige isCollective(). */
	private function getCollectiveCustomer(): Customer {
		return $this->getCustomerOther();
	}

	/**
	 * Le catalogue de particuliers où la caisse puise, garni des trois produits du décor : plusieurs
	 * cas en prennent deux ou trois d'un coup, une offre unique ne leur laisserait rien à choisir.
	 *
	 * La mémoïsation de `CatalogCrud` se vide dans la foulée : `Offer::getSelection()` résout le
	 * catalogue d'une offre par un cache indexé par structure, qui survit au rollback de la méthode et
	 * rendrait à la suivante un catalogue détruit avec la transaction qui l'a posé.
	 */
	private function getCatalog(): \catalog\Catalog {

		return $this->once('catalogMarket', function() {

			$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);

			$fw = new \FailWatch();

			$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), [
				'name' => 'Catalogue de caisse du décor',
				'type' => \catalog\Catalog::PRIVATE,
				'availability' => \catalog\Catalog::CUSTOM,
			], new \PropertyList('create'));

			$this->assertTrue($fw->ok(), 'le catalogue de caisse est valide : '.json_encode($fw->get()));

			\catalog\CatalogLib::create($eCatalog);

			new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

			foreach([$this->getProduct(), $this->getProductOther(), $this->getProductThird()] as $eProduct) {

				$eOffer = new \catalog\Offer([
					'structure' => $this->eStructure,
					'type' => \catalog\Offer::PRIVATE,
					'catalog' => $eCatalog,
					'product' => $eProduct,
					'price' => 3.0,
					'priceInitial' => NULL,
				]);

				\catalog\OfferLib::create($eOffer);

			}

			return \catalog\CatalogLib::getById($eCatalog['id']);

		});

	}

	public function testList(): void {

		$this->getMarket();

		$expected = Sale::model()
			->whereStructure($this->eStructure)
			->whereProfile(Sale::MARKET)
			->count();

		$this->assertTrue($expected > 0);

		$response = $this->callApi('GET', 'marketList', get: ['limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected, $response['body']['count']);

	}

	/** Une vente classique n'est pas un marché : la ressource ne rend que le profil qu'elle nomme. */
	public function testListExcludesOtherProfiles(): void {

		$this->getMarket();
		$this->createSale();

		$response = $this->callApi('GET', 'marketList', get: ['limit' => 50]);

		$ids = array_column($response['body']['list'], 'id');

		$this->assertTrue(count($ids) > 0);

		$nOther = Sale::model()
			->whereId('IN', $ids)
			->whereProfile('!=', Sale::MARKET)
			->count();

		$this->assertEquals(0, $nOther);

	}

	/** Un marché n'a ni facture, ni livraison, ni remise : sa sortie n'est pas celle d'une vente. */
	public function testListHasMarketProperties(): void {

		$this->getMarket();

		$response = $this->callApi('GET', 'marketList', get: ['limit' => 20]);

		$this->assertTrue(count($response['body']['list']) > 0);

		foreach($response['body']['list'] as $market) {

			$this->assertTrue(array_key_exists('marketSales', $market));
			$this->assertTrue(array_key_exists('closed', $market));
			$this->assertTrue(array_key_exists('itemsCount', $market));

			$this->assertFalse(array_key_exists('invoice', $market));
			$this->assertFalse(array_key_exists('shipping', $market));
			$this->assertFalse(array_key_exists('discountPercent', $market));
			$this->assertFalse(array_key_exists('items', $market));

		}

	}

	/** Le marché désigné porte ses articles : nom, prix du jour, et cumul vendu. */
	public function testReadEmbedsItems(): void {

		$eMarket = $this->getMarket();

		$this->assertTrue($eMarket->notEmpty());

		$response = $this->callApi('GET', 'market/{id}', get: ['id' => $eMarket['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(is_array($response['body']['items'] ?? NULL));

		$nItem = Item::model()
			->whereSale($eMarket)
			->whereIngredientOf(NULL)
			->count();

		$this->assertEquals($nItem, count($response['body']['items']));
		$this->assertEquals($nItem, $response['body']['itemsCount']);

		$item = $response['body']['items'][0];

		$this->assertTrue(array_key_exists('name', $item));
		$this->assertTrue(array_key_exists('unitPrice', $item));
		// La quantité et le montant d'un article de marché sont le cumul de ce qui s'est vendu
		$this->assertTrue(array_key_exists('number', $item));
		$this->assertTrue(array_key_exists('price', $item));

	}

	/**
	 * Les articles d'un marché, cadrés par le marché lui-même : l'id de la route désigne le parent, et
	 * les éléments listés sont des lignes, exportées par leur propre déclaration.
	 */
	public function testItemsList(): void {

		$eMarket = $this->getMarket();

		$expected = Item::model()
			->whereSale($eMarket)
			->whereIngredientOf(NULL)
			->count();

		$this->assertTrue($expected > 0);

		$response = $this->callApi('GET', 'market/{id}/itemsList', get: ['id' => $eMarket['id'], 'limit' => 500]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected, $response['body']['count']);
		$this->assertEquals($expected, count($response['body']['list']));

		$item = $response['body']['list'][0];

		$this->assertTrue(array_key_exists('name', $item));
		$this->assertTrue(array_key_exists('unitPrice', $item));

	}

	/**
	 * Ce sur quoi la caisse règle la saisie d'un article : une unité de poids n'a pas de boutons +/- et se
	 * saisit par le prix quand marketSaleDefaultDecimal vaut PRICE, une unité entière n'a pas de décimales.
	 * Les unités sont propres à la structure, et non celles qu'elle tient du référentiel : seules les
	 * propriétés de l'unité décident, pas son fqn.
	 *
	 * La remise d'un article est celle de son produit, même quand le produit a changé après la pose de
	 * l'article sur le marché, alors qu'une ligne déjà vendue garde celle qu'elle a reçue.
	 */
	public function testItemsCarryTheirUnitAndDiscount(): void {

		// Une ligne ne prend une unité que d'une structure où l'on écrit (Unit::canRead())
		$this->setAdminOnline();

		$eUnitWeight = $this->createUnit('pesée '.substr(uniqid(), -6));
		$eUnitInteger = $this->createUnit('bouquet '.substr(uniqid(), -6));

		$eUnitWeight['type'] = \product\Unit::DECIMAL;
		$eUnitWeight['approximate'] = TRUE;
		\product\UnitLib::update($eUnitWeight, ['type', 'approximate']);

		$eProductWeight = $this->createProduct('Courge au poids '.uniqid(), ['unit' => $eUnitWeight, 'discountable' => TRUE]);
		$eProductInteger = $this->createProduct('Bouquet sans remise '.uniqid(), ['unit' => $eUnitInteger, 'discountable' => FALSE]);
		$eProductChanged = $this->createProduct('Botte devenue sans remise '.uniqid(), ['unit' => $eUnitInteger, 'discountable' => TRUE]);

		$eMarket = $this->createMarket();

		$eItemWeight = $this->createItem($eMarket, $eProductWeight, eUnit: $eUnitWeight)->first();
		$eItemInteger = $this->createItem($eMarket, $eProductInteger, eUnit: $eUnitInteger)->first();
		$eItemChanged = $this->createItem($eMarket, $eProductChanged, eUnit: $eUnitInteger)->first();
		$eItemFree = $this->createItem($eMarket)->first();

		$eSale = $this->createSale();
		$eItemSold = $this->createItem($eSale, $eProductChanged, eUnit: $eUnitInteger)->first();

		$eProductChanged['discountable'] = FALSE;
		\product\ProductLib::update($eProductChanged, ['discountable']);

		$this->assertTrue(Item::model()->select(['discountable'])->whereId($eItemChanged)->get()['discountable'], 'l\'article garde la remise qu\'il a copiée du produit');

		$expected = [
			$eItemWeight['id'] => ['unit' => $eUnitWeight['id'], 'unitType' => \product\Unit::DECIMAL, 'unitApproximate' => TRUE, 'discountable' => TRUE],
			$eItemInteger['id'] => ['unit' => $eUnitInteger['id'], 'unitType' => \product\Unit::INTEGER, 'unitApproximate' => FALSE, 'discountable' => FALSE],
			$eItemChanged['id'] => ['unit' => $eUnitInteger['id'], 'unitType' => \product\Unit::INTEGER, 'unitApproximate' => FALSE, 'discountable' => FALSE],
			$eItemFree['id'] => ['unit' => NULL, 'unitType' => NULL, 'unitApproximate' => NULL, 'discountable' => TRUE],
		];

		$read = $this->callApi('GET', 'market/{id}', get: ['id' => $eMarket['id']]);
		$list = $this->callApi('GET', 'market/{id}/itemsList', get: ['id' => $eMarket['id'], 'limit' => 500]);

		$this->assertEquals(200, $read['status'], json_encode($read['body']));
		$this->assertEquals(200, $list['status'], json_encode($list['body']));

		foreach([
			'market/{id}' => $read['body']['items'] ?? [],
			'market/{id}/itemsList' => $list['body']['list'] ?? [],
		] as $route => $items) {

			$items = array_column($items, NULL, 'id');

			foreach($expected as $id => $fields) {

				$this->assertTrue(isset($items[$id]), $route.' rend l\'article '.$id);

				foreach($fields as $field => $value) {
					$this->assertTrue(array_key_exists($field, $items[$id] ?? []), $route.' rend '.$field.' sur l\'article '.$id);
					$this->assertEquals($value, $items[$id][$field] ?? NULL, $route.', '.$field.' de l\'article '.$id);
				}

			}

		}

		$sold = $this->callApi('GET', 'saleItem/{id}', get: ['id' => $eItemSold['id']]);

		$this->assertEquals(200, $sold['status'], json_encode($sold['body']));
		$this->assertEquals(TRUE, $sold['body']['discountable'] ?? NULL, 'une ligne vendue garde la remise qu\'elle a reçue');
		$this->assertEquals(\product\Unit::INTEGER, $sold['body']['unitType'] ?? NULL, 'une ligne de vente rend aussi son unité');

	}

	/** Le cadrage est structurel : un marché inconnu ne rend pas une liste vide mais un 404. */
	public function testItemsListRejectsUnknownMarket(): void {

		$response = $this->callApi('GET', 'market/{id}/itemsList', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);

	}

	/** Une vente classique n'est pas lisible par la ressource marché, même avec le bon id. */
	public function testReadRejectsSale(): void {

		$eSale = $this->createSale();

		$this->assertEquals(Sale::SALE, $eSale['profile']);

		$response = $this->callApi('GET', 'market/{id}', get: ['id' => $eSale['id']]);

		$this->assertEquals(404, $response['status']);

	}

	/** Les ventes encaissées se lisent sous leur marché, cadrées par lui. */
	public function testSalesList(): void {

		$eMarket = $this->getMarketSelling();

		$expected = Sale::model()
			->whereStructure($this->eStructure)
			->whereMarketParent($eMarket)
			->count();

		$this->assertTrue($expected > 0);

		$response = $this->callApi('GET', 'market/{id}/salesList', get: ['id' => $eMarket['id'], 'limit' => 100]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected, $response['body']['count']);

		foreach($response['body']['list'] as $sale) {

			$this->assertEquals($eMarket['id'], $sale['market']);
			// Une liste ne traîne pas les lignes ni les règlements de chaque vente
			$this->assertFalse(array_key_exists('items', $sale));
			$this->assertFalse(array_key_exists('payments', $sale));

		}

	}

	/** Le filtre d'avancement reste utile : ne voir que les paniers encore ouverts. */
	public function testSalesListFiltersByStatus(): void {

		$eMarket = $this->getMarketSelling();

		$expected = Sale::model()
			->whereStructure($this->eStructure)
			->whereMarketParent($eMarket)
			->wherePreparationStatus(Sale::DELIVERED)
			->count();

		$this->assertTrue($expected > 0);

		$response = $this->callApi('GET', 'market/{id}/salesList', get: [
			'id' => $eMarket['id'],
			'preparationStatus' => Sale::DELIVERED,
			'limit' => 0
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected, $response['body']['count']);

	}

	/** La liste à plat des ventes de caisse n'existe pas. */
	public function testMarketSaleListIsNotExposed(): void {

		$response = $this->callApi('GET', 'marketSaleList', get: ['limit' => 20]);

		$this->assertEquals('unknown_route', $response['body'][0]['code'] ?? NULL);

	}

	/** Une vente de caisse désigne son marché, et porte ses lignes quand on la lit seule. */
	public function testMarketSaleRead(): void {

		// La vente encaissée sur le marché ouvert, qui porte une ligne. Le marché se pose avant la
		// requête : sa fabrication interroge le même modèle singleton, ce qui viderait celle-ci.
		$eMarket = $this->getMarketSelling();

		$eSale = Sale::model()
			->select(['id', 'marketParent'])
			->whereMarketParent($eMarket)
			->whereProfile(Sale::SALE_MARKET)
			->get();

		$this->assertTrue($eSale->notEmpty(), 'le marché ouvert porte sa vente encaissée');

		$response = $this->callApi('GET', 'marketSale/{id}', get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eSale['marketParent']['id'], $response['body']['market'] ?? NULL);
		$this->assertTrue(is_array($response['body']['items'] ?? NULL));
		$this->assertTrue(count($response['body']['items']) > 0);

		// Le marché, lui, n'a pas de parent : la propriété n'a de sens que sur une vente encaissée
		$this->assertFalse(array_key_exists('marketSales', $response['body']));

	}

	/** Le compteur de lignes reste utile en liste, là où les lignes elles-mêmes l'alourdiraient. */
	public function testSalesListHasNoItems(): void {

		$response = $this->callApi('GET', 'market/{id}/salesList', get: [
			'id' => $this->getMarketSelling()['id'],
			'limit' => 20
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(count($response['body']['list']) > 0);

		foreach($response['body']['list'] as $sale) {
			$this->assertFalse(array_key_exists('items', $sale));
			$this->assertTrue(array_key_exists('itemsCount', $sale));
		}

	}

	/**
	 * Préparer un marché, c'est choisir un point de vente, une date et les catalogues dont on tire les
	 * articles proposés. Ceux-ci naissent à zéro : la quantité d'un article de marché est ce qui s'est
	 * vendu, pas une commande.
	 */
	public function testCreate(): void {

		$eCustomer = $this->getCollectiveCustomer();
		$eCatalog = $this->getCatalog();

		$this->assertTrue($eCustomer->notEmpty());
		$this->assertTrue($eCatalog->notEmpty());

		$create = $this->callApi('POST', 'market', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => date('Y-m-d'),
			'source' => 'sale-catalog',
			'catalogs' => [$eCatalog['id']],
			'productsList' => [],
			'preparationStatus' => Sale::DRAFT
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($eCustomer['id'], $create['body']['customer'] ?? NULL);
		$this->assertEquals(Sale::DRAFT, $create['body']['preparationStatus'] ?? NULL);

		$this->assertEquals(3, count($create['body']['items'] ?? []), 'une ligne par offre du catalogue du décor');
		$this->assertEquals(count($create['body']['items']), $create['body']['itemsCount']);

		foreach($create['body']['items'] as $item) {
			$this->assertEquals(0.0, $item['number']);
		}

		// Un marché se relit par sa ressource, avec ses articles
		$read = $this->callApi('GET', 'market/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($create['body']['itemsCount'], $read['body']['itemsCount']);

	}

	/** Un marché n'accepte pas d'être créé ouvert : il se prépare, puis s'ouvre. */
	public function testCreateRejectsSellingStatus(): void {

		$response = $this->callApi('POST', 'market', body: [
			'customer' => $this->getCollectiveCustomer()['id'],
			'deliveredAt' => date('Y-m-d'),
			'source' => 'sale-catalog',
			'catalogs' => [$this->getCatalog()['id']],
			'productsList' => [],
			'preparationStatus' => Sale::SELLING
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::preparationStatus.transition', $response['body'][0]['code'] ?? NULL);

	}

	/** Le client d'un marché est un point de vente, jamais un particulier (Sale::customer.market). */
	public function testCreateRejectsIndividualCustomer(): void {

		$eCustomer = $this->getCustomer();

		$this->assertEquals(Customer::INDIVIDUAL, $eCustomer['destination']);

		$response = $this->callApi('POST', 'market', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => date('Y-m-d'),
			'source' => 'sale-catalog',
			'catalogs' => [$this->getCatalog()['id']],
			'productsList' => [],
			'preparationStatus' => Sale::DRAFT
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::customer.market', $response['body'][0]['code'] ?? NULL);

	}

	/** Sans catalogue, un marché n'a rien à proposer : 'catalogs.check' le refuse à la création. */
	public function testCreateRejectsEmptyCatalogs(): void {

		$response = $this->callApi('POST', 'market', body: [
			'customer' => $this->getCollectiveCustomer()['id'],
			'deliveredAt' => date('Y-m-d'),
			'source' => 'sale-catalog',
			'catalogs' => [],
			'productsList' => [],
			'preparationStatus' => Sale::DRAFT
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::catalogs.source', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Chez un assujetti, un catalogue dont un produit n'a pas de taux de TVA ne garnit pas un marché :
	 * la ligne s'écrirait sans taux (`Product::acceptVatRate()`). Le refus est celui de la ligne, et
	 * aucune vente n'est écrite. Le même produit à 0 % passe.
	 */
	public function testCreateRejectsAProductWithoutVatRate(): void {

		$eCatalog = $this->getCatalog();
		$eProduct = $this->getProductThird();

		// `conf()` rend l'instance partagée du processus : elle se remet en place pour les cas suivants
		$hasVat = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = TRUE;

		try {

			// Le taux se pose sans `build()` : le formulaire du produit l'accepte, c'est la vente qui le refuse
			\product\Product::model()->update($eProduct, ['vat' => \product\ProductSetting::VAT_UNKNOWN]);

			$sales = Sale::model()->whereStructure($this->eStructure)->count();

			$body = [
				'customer' => $this->getCollectiveCustomer()['id'],
				'deliveredAt' => date('Y-m-d'),
				'source' => 'sale-catalog',
				'catalogs' => [$eCatalog['id']],
				'productsList' => [],
				'preparationStatus' => Sale::DRAFT
			];

			$response = $this->callApi('POST', 'market', body: $body);

			$this->assertEquals(400, $response['status']);
			$this->assertEquals('Item::vatRate.vat', $response['body'][0]['code'] ?? NULL);
			$this->assertEquals($sales, Sale::model()->whereStructure($this->eStructure)->count(), 'un marché refusé est écrit');

			\product\Product::model()->update($eProduct, ['vat' => array_search(0.0, \product\ProductSetting::getVatRates($this->eStructure), TRUE)]);

			$this->assertEquals(201, $this->callApi('POST', 'market', body: $body)['status'], 'le même produit à 0 % ne garnit pas le marché');

		} finally {
			$this->eStructure->conf()['hasVat'] = $hasVat;
		}

	}

	/**
	 * Le cycle complet, tel qu'un marché se déroule : préparé, confirmé, ouvert à la vente, clôturé.
	 * La date du jour est nécessaire à l'ouverture (Sale::acceptStatusSelling()).
	 */
	public function testConfirmOpenClose(): void {

		$create = $this->callApi('POST', 'market', body: [
			'customer' => $this->getCollectiveCustomer()['id'],
			'deliveredAt' => date('Y-m-d'),
			'source' => 'sale-catalog',
			'catalogs' => [$this->getCatalog()['id']],
			'productsList' => [],
			'preparationStatus' => Sale::DRAFT
		]);

		$this->assertEquals(201, $create['status']);

		$id = $create['body']['id'];

		// Un marché en brouillon n'est pas encore ouvrable
		$early = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $id]);

		$this->assertEquals(412, $early['status']);
		$this->assertEquals('accept_status_selling', $early['body'][0]['code'] ?? NULL);

		$confirm = $this->callApi('PATCH', 'market/{id}/confirm', get: ['id' => $id]);

		$this->assertEquals(200, $confirm['status']);
		$this->assertEquals(Sale::CONFIRMED, $confirm['body']['preparationStatus'] ?? NULL);

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $id]);

		$this->assertEquals(200, $open['status']);
		$this->assertEquals(Sale::SELLING, $open['body']['preparationStatus'] ?? NULL);

		$close = $this->callApi('PATCH', 'market/{id}/close', get: ['id' => $id]);

		$this->assertEquals(200, $close['status']);
		$this->assertEquals(Sale::DELIVERED, $close['body']['preparationStatus'] ?? NULL);
		$this->assertEquals(TRUE, $close['body']['closed'] ?? NULL);

	}

	/** Un marché daté de demain ne s'ouvre pas aujourd'hui. */
	public function testOpenRejectsFutureMarket(): void {

		$create = $this->callApi('POST', 'market', body: [
			'customer' => $this->getCollectiveCustomer()['id'],
			'deliveredAt' => date('Y-m-d', strtotime('+ 1 day')),
			'source' => 'sale-catalog',
			'catalogs' => [$this->getCatalog()['id']],
			'productsList' => [],
			'preparationStatus' => Sale::CONFIRMED
		]);

		$this->assertEquals(201, $create['status']);

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $create['body']['id']]);

		$this->assertEquals(412, $open['status']);
		$this->assertEquals('accept_status_selling', $open['body'][0]['code'] ?? NULL);

	}

	/** Clôturer un marché qui ne vend pas ne fait rien : MarketLib::close() se contente d'un return. */
	public function testCloseRejectsMarketNotSelling(): void {

		$create = $this->callApi('POST', 'market', body: [
			'customer' => $this->getCollectiveCustomer()['id'],
			'deliveredAt' => date('Y-m-d'),
			'source' => 'sale-catalog',
			'catalogs' => [$this->getCatalog()['id']],
			'productsList' => [],
			'preparationStatus' => Sale::DRAFT
		]);

		$close = $this->callApi('PATCH', 'market/{id}/close', get: ['id' => $create['body']['id']]);

		$this->assertEquals(412, $close['status']);
		$this->assertEquals('market_not_selling', $close['body'][0]['code'] ?? NULL);

	}

	/** La clôture annule les paniers sans montant laissés en cours, et ne touche pas aux ventes encaissées. */
	public function testCloseCancelsDraftSales(): void {

		$eMarket = $this->getMarketSelling();

		$nDelivered = Sale::model()
			->whereMarketParent($eMarket)
			->wherePreparationStatus(Sale::DELIVERED)
			->count();

		$this->assertTrue($nDelivered > 0);

		$eSaleDraft = MarketLib::createFromMarket(
			Sale::model()->select(Sale::getSelection())->whereId($eMarket)->get()
		);

		$this->assertTrue($eSaleDraft->notEmpty());

		$close = $this->callApi('PATCH', 'market/{id}/close', get: ['id' => $eMarket['id']]);

		$this->assertEquals(200, $close['status']);

		$this->assertEquals(
			Sale::CANCELED,
			Sale::model()->select(['preparationStatus'])->whereId($eSaleDraft)->get()['preparationStatus']
		);

		$this->assertEquals(
			$nDelivered,
			Sale::model()->whereMarketParent($eMarket)->wherePreparationStatus(Sale::DELIVERED)->count()
		);

	}

	/** Le marché sur lequel s'appuient les tests d'encaissement : ouvert, garni, et déjà vendeur. */
	public function testMarketSellingIsUsable(): void {

		$read = $this->callApi('GET', 'market/{id}', get: ['id' => $this->getMarketSelling()['id']]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals(Sale::SELLING, $read['body']['preparationStatus']);
		$this->assertTrue(count($read['body']['items']) > 0);
		$this->assertEquals(1, $read['body']['marketSales']);

	}

	/**
	 * Le prix affiché à l'étal se change marché ouvert, sans toucher aux cumuls vendus : la quantité et
	 * le montant d'un article de marché sont ce qui s'est vendu, pas une commande.
	 */
	public function testUpdatePrices(): void {

		$eMarket = $this->getMarketSelling();

		$this->assertTrue($eMarket->notEmpty());

		$read = $this->callApi('GET', 'market/{id}', get: ['id' => $eMarket['id']]);

		$item = $read['body']['items'][0];

		$this->assertTrue($item['number'] > 0);

		$response = $this->callApi('PATCH', 'market/{id}/prices', body: [
			'prices' => [
				['item' => $item['id'], 'unitPrice' => 9.99]
			]
		], get: ['id' => $eMarket['id']]);

		$this->assertEquals(200, $response['status']);

		$updated = $response['body']['items'][0];

		$this->assertEquals($item['id'], $updated['id']);
		$this->assertEquals(9.99, $updated['unitPrice']);

		// Les cumuls vendus sont intacts : ItemLib::update() les aurait remis à zéro
		$this->assertEquals($item['number'], $updated['number']);
		$this->assertEquals($item['price'], $updated['price']);

	}

	/** Plusieurs articles se règlent en un appel, comme l'écran des articles les poste. */
	public function testUpdatePricesCollection(): void {

		$eMarket = $this->getMarketSelling();

		$read = $this->callApi('GET', 'market/{id}', get: ['id' => $eMarket['id']]);

		$items = array_slice($read['body']['items'], 0, 3);

		$this->assertEquals(3, count($items));

		$response = $this->callApi('PATCH', 'market/{id}/prices', body: [
			'prices' => [
				['item' => $items[0]['id'], 'unitPrice' => 1.11],
				['item' => $items[1]['id'], 'unitPrice' => 2.22],
				['item' => $items[2]['id'], 'unitPrice' => 3.33]
			]
		], get: ['id' => $eMarket['id']]);

		$this->assertEquals(200, $response['status']);

		$updated = array_column($response['body']['items'], 'unitPrice', 'id');

		$this->assertEquals(1.11, $updated[$items[0]['id']]);
		$this->assertEquals(2.22, $updated[$items[1]['id']]);
		$this->assertEquals(3.33, $updated[$items[2]['id']]);

	}

	/** Un article offert se met à zéro, comme dans le formulaire web où seules les bornes du champ jouent. */
	public function testUpdatePricesAcceptsZero(): void {

		$eMarket = $this->getMarketSelling();

		$read = $this->callApi('GET', 'market/{id}', get: ['id' => $eMarket['id']]);

		$item = $read['body']['items'][0];

		$response = $this->callApi('PATCH', 'market/{id}/prices', body: [
			'prices' => [
				['item' => $item['id'], 'unitPrice' => 0]
			]
		], get: ['id' => $eMarket['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(0.0, $response['body']['items'][0]['unitPrice']);
		$this->assertEquals($item['number'], $response['body']['items'][0]['number']);

	}

	/** Un prix absent laisse l'article intact : le lot peut porter tous les articles du marché. */
	public function testUpdatePricesSkipsMissingPrice(): void {

		$eMarket = $this->getMarketSelling();

		$read = $this->callApi('GET', 'market/{id}', get: ['id' => $eMarket['id']]);

		$items = array_slice($read['body']['items'], 0, 2);

		$response = $this->callApi('PATCH', 'market/{id}/prices', body: [
			'prices' => [
				['item' => $items[0]['id'], 'unitPrice' => NULL],
				['item' => $items[1]['id'], 'unitPrice' => 4.44]
			]
		], get: ['id' => $eMarket['id']]);

		$this->assertEquals(200, $response['status']);

		$updated = array_column($response['body']['items'], 'unitPrice', 'id');

		$this->assertEquals($items[0]['unitPrice'], $updated[$items[0]['id']]);
		$this->assertEquals(4.44, $updated[$items[1]['id']]);

	}

	/** Le prix passe par Item::build() : les bornes du champ valent ici comme partout. */
	public function testUpdatePricesRejectsInvalidPrice(): void {

		$eMarket = $this->getMarketSelling();

		$read = $this->callApi('GET', 'market/{id}', get: ['id' => $eMarket['id']]);

		$response = $this->callApi('PATCH', 'market/{id}/prices', body: [
			'prices' => [
				['item' => $read['body']['items'][0]['id'], 'unitPrice' => 9999999]
			]
		], get: ['id' => $eMarket['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Item::unitPrice.check', $response['body'][0]['code'] ?? NULL);

	}

	/** Un article d'un autre marché n'a rien à faire dans ce lot. */
	public function testUpdatePricesRejectsForeignItem(): void {

		$eMarket = $this->getMarketSelling();

		$eItem = $this->createItem($this->createSale(), $this->getProduct())->first();

		$this->assertTrue($eItem->notEmpty(), 'une vente ordinaire porte son article');

		$response = $this->callApi('PATCH', 'market/{id}/prices', body: [
			'prices' => [
				['item' => $eItem['id'], 'unitPrice' => 5.0]
			]
		], get: ['id' => $eMarket['id']]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_item', $response['body'][0]['code'] ?? NULL);

	}

	/** Les prix ne se touchent que marché ouvert : un marché clôturé est figé. */
	public function testUpdatePricesRejectsClosedMarket(): void {

		$market = $this->createMarketFromCatalog(Sale::CONFIRMED);

		$this->assertEquals(200, $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $market])['status']);
		$this->assertEquals(200, $this->callApi('PATCH', 'market/{id}/close', get: ['id' => $market])['status']);

		$response = $this->callApi('PATCH', 'market/{id}/prices', body: [
			'prices' => []
		], get: ['id' => $market]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('market_not_selling', $response['body'][0]['code'] ?? NULL);

	}

	public function testUpdatePricesRejectsMissingPrices(): void {

		$eMarket = $this->getMarketSelling();

		$response = $this->callApi('PATCH', 'market/{id}/prices', body: [], get: ['id' => $eMarket['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_prices', $response['body'][0]['code'] ?? NULL);

	}

	/** Un marché préparé pour rien se supprime, avec les articles qu'on y avait posés. */
	public function testDelete(): void {

		$create = $this->callApi('POST', 'market', body: [
			'customer' => $this->getCollectiveCustomer()['id'],
			'deliveredAt' => date('Y-m-d'),
			'source' => 'sale-catalog',
			'catalogs' => [$this->getCatalog()['id']],
			'productsList' => [],
			'preparationStatus' => Sale::DRAFT
		]);

		$id = $create['body']['id'];

		$this->assertEquals(200, $this->callApi('DELETE', 'market/{id}', get: ['id' => $id])['status']);
		$this->assertEquals(404, $this->callApi('GET', 'market/{id}', get: ['id' => $id])['status']);

	}

	/**
	 * Un marché ouvert ne se supprime pas : Sale::getDeleteStatuses() ne retient pas SELLING, et rien ne
	 * ramène un marché ouvert en arrière (acceptStatusDraft() comme acceptStatusConfirmed() l'excluent).
	 * Il faut le clôturer d'abord, cf testDeleteClosedMarket().
	 */
	public function testDeleteRejectsSellingMarket(): void {

		$market = $this->getMarketSelling()['id'];

		$delete = $this->callApi('DELETE', 'market/{id}', get: ['id' => $market]);

		$this->assertEquals(412, $delete['status']);
		$this->assertEquals('accept_delete', $delete['body'][0]['code'] ?? NULL);

		$this->assertEquals(200, $this->callApi('GET', 'market/{id}', get: ['id' => $market])['status']);

	}

	/**
	 * Une journée de caisse close ne s'efface pas : la clôture pose closed, et il n'existe aucun chemin
	 * pour revenir à un statut supprimable.
	 */
	public function testDeleteRejectsClosedMarket(): void {

		$market = $this->getMarketSelling()['id'];

		$this->assertEquals(200, $this->callApi('PATCH', 'market/{id}/close', get: ['id' => $market])['status']);

		$draft = $this->callApi('PATCH', 'market/{id}/draft', get: ['id' => $market]);

		$this->assertEquals(412, $draft['status']);
		$this->assertEquals('accept_status_draft', $draft['body'][0]['code'] ?? NULL);

		$delete = $this->callApi('DELETE', 'market/{id}', get: ['id' => $market]);

		$this->assertEquals(412, $delete['status']);
		$this->assertEquals('accept_delete', $delete['body'][0]['code'] ?? NULL);

	}

	/** Un marché confirmé par erreur se reprend en brouillon, tant qu'il n'a pas ouvert. */
	public function testDraft(): void {

		$create = $this->callApi('POST', 'market', body: [
			'customer' => $this->getCollectiveCustomer()['id'],
			'deliveredAt' => date('Y-m-d'),
			'source' => 'sale-catalog',
			'catalogs' => [$this->getCatalog()['id']],
			'productsList' => [],
			'preparationStatus' => Sale::CONFIRMED
		]);

		$id = $create['body']['id'];

		$draft = $this->callApi('PATCH', 'market/{id}/draft', get: ['id' => $id]);

		$this->assertEquals(200, $draft['status']);
		$this->assertEquals(Sale::DRAFT, $draft['body']['preparationStatus']);

		// Redevenu supprimable du même coup
		$this->assertEquals(200, $this->callApi('DELETE', 'market/{id}', get: ['id' => $id])['status']);

	}

	/**
	 * Un marché ouvert sans la moindre vente porte un montant encaissé, et non NULL.
	 *
	 * L'écran de clôture affiche ce montant sans détour (MarketUi::close()), et une caisse qu'on
	 * ouvre puis qu'on referme sans avoir rien vendu est un cas courant, pas une anomalie.
	 */
	public function testOpenMarketWithoutSaleHasAmounts(): void {

		$market = $this->createMarketFromCatalog(Sale::CONFIRMED);

		$this->assertEquals(200, $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $market])['status']);

		$eSale = Sale::model()
			->select(['priceIncludingVat', 'priceExcludingVat', 'vat', 'marketSales'])
			->whereId($market)
			->get();

		$this->assertEquals(0, $eSale['marketSales'], 'aucune vente encaissée');
		$this->assertEquals(0.0, $eSale['priceIncludingVat'], 'montant TTC à zéro et non NULL');
		$this->assertEquals(0.0, $eSale['priceExcludingVat'], 'montant HT à zéro et non NULL');
		$this->assertEquals(0.0, $eSale['vat'], 'TVA à zéro et non NULL');

	}

	public function testNotFound(): void {

		$this->assertEquals(404, $this->callApi('GET', 'market/{id}', get: ['id' => 999999999])['status']);
		$this->assertEquals(404, $this->callApi('GET', 'marketSale/{id}', get: ['id' => 999999999])['status']);

	}

}
?>
