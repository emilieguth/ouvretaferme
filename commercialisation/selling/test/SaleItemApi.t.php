<?php
namespace selling;

/**
 * Test bout-en-bout de l'API publique selling\Item (commercialisation/selling/api/Item_0_1beta.a.php),
 * les lignes d'une vente, avec ou sans référence de produit.
 *
 * Lancement : dev/test package=selling file=SaleItemApi
 */
class SaleItemApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	/** Une vente modifiable : ni facturée, ni livrée, ni de marché (cf Item::acceptWrite()), avec une ligne. */
	private function getWritableSale(): Sale {

		$sale = $this->once('saleWritable', fn() => $this->createSaleByApi([$this->getItem()]));

		return SaleLib::getById($sale);

	}

	/** La ligne ordinaire de la vente modifiable : ni panier, ni ingrédient. */
	private function getItemPlain(): Item {

		$eSale = $this->getWritableSale();

		$eItem = Item::model()
			->select(['id'])
			->whereSale($eSale)
			->get();

		$this->assertTrue($eItem->notEmpty(), 'la vente modifiable porte sa ligne');

		return $eItem;

	}

	/** Un panier dont le contenu n'est pas communiqué aux clients. */
	private function getProductComposition(): \product\Product {

		return $this->once('productComposition', fn() => $this->createProduct('Panier du décor', [
			'profile' => \product\Product::COMPOSITION,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'privatePrice' => 12.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]));

	}

	/**
	 * Une ligne de vente qui porte le panier du décor, avec les ingrédients figés au moment de la
	 * vente : la composition du jour est posée d'abord, la vente la reprend.
	 */
	private function getItemWithComposition(): Item {

		return $this->once('itemWithComposition', function() {

			$eProduct = $this->getProductComposition();

			$composition = $this->callApi('POST', 'composition', body: [
				'product' => $eProduct['id'],
				'deliveredAt' => \Clock::date(),
				'productsList' => [$this->getItemProduct($this->getProduct(), 2.0, 3)]
			]);

			$this->assertEquals(201, $composition['status'], json_encode($composition['body']));

			$sale = $this->createSaleByApi([$this->getItemProduct($eProduct, 12.0, 1)]);

			$eItem = Item::model()
				->select(['id', 'sale', 'composition'])
				->whereSale($sale)
				->whereIngredientOf(NULL)
				->get();

			$this->assertTrue($eItem['composition']->notEmpty(), 'la ligne du panier porte sa composition');

			return $eItem;

		});

	}

	/**
	 * Une vente neuve, créée par l'API, pour les cas qui vérifient un total : un client sans remise, et
	 * aucun frais de port, pour que l'attendu se lise.
	 */
	private function createSaleByApi(array $productsList = [], string $preparationStatus = Sale::DRAFT, Customer $eCustomer = new Customer()): int {

		if($eCustomer->empty()) {
			$eCustomer = $this->getCustomerOther();
		}

		$create = $this->callApi('POST', 'sale', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => $preparationStatus,
			'productsList' => $productsList
		]);

		$this->assertEquals(201, $create['status']);

		return $create['body']['id'];

	}

	/** Une ligne d'un produit du décor, telle que productsList l'attend. */
	private function getItemProduct(\product\Product $eProduct, float $unitPrice, float $number): array {

		return $this->getItem([
			'product' => $eProduct['id'],
			'nature' => Item::GOOD,
			'name' => NULL,
			'unitPrice' => $unitPrice,
			'number' => $number,
			'vatRate' => 5.5
		]);

	}

	/**
	 * Un marché de la seconde structure du décor et sa ligne hors catalogue. `SaleLib::create()` et
	 * `ItemLib::createCollection()` ne connectent pas la structure de la vente : les deux lignes restent
	 * dans la transaction du test.
	 */
	private function createItemOther(): Item {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F2)
			->get();

		$this->assertTrue($eStructure->notEmpty(), 'le décor porte sa seconde structure');

		return $this->createItem($this->createMarket(['structure' => $eStructure]))->first();

	}

	private function getItem(array $override = []): array {

		return $override + [
			'product' => NULL,
			'nature' => Item::SERVICE,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => 'TEST API prestation',
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 10.0,
			'unitPriceInitial' => NULL,
			'number' => 1,
			'price' => NULL,
			'vatRate' => 20.0
		];

	}

	/** Une ligne de marchandise sans produit, qui porte l'unité que le corps lui donne. */
	private function createItemWithUnit(\product\Unit $eUnit): array {

		return $this->callApi('POST', 'saleItem', body: ['sale' => $this->getWritableSale()['id']] + $this->getItem([
			'nature' => Item::GOOD,
			'name' => 'TEST API marchandise',
			'unit' => $eUnit['id']
		]));

	}

	/**
	 * L'unité d'une ligne se borne par la structure de la vente, et non par les adhésions du compte
	 * sous lequel l'API écrit : une unité que la structure s'est créée est la sienne.
	 */
	public function testCreateAcceptsOwnUnit(): void {

		$eUnit = $this->createUnit('caissette');

		$create = $this->createItemWithUnit($eUnit);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));
		$this->assertEquals($eUnit['id'], $create['body']['unit'] ?? NULL);

	}

	/** Une unité du référentiel commun n'appartient à aucune structure, et toutes la portent. */
	public function testCreateAcceptsSharedUnit(): void {

		$eUnit = \product\Unit::model()
			->select(['id'])
			->whereStructure(NULL)
			->sort(['id' => SORT_ASC])
			->get();

		if($this->assertDecorPresent($eUnit->notEmpty(), 'la base porte une unité du référentiel commun') === FALSE) {
			return;
		}

		$create = $this->createItemWithUnit($eUnit);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));
		$this->assertEquals($eUnit['id'], $create['body']['unit'] ?? NULL);

	}

	/**
	 * L'unité d'une autre structure est refusée, y compris quand le compte sous lequel l'API écrit en
	 * est membre : le temps de l'appel, ce compte est une personne de la seconde structure du décor.
	 */
	public function testCreateRejectsForeignUnit(): void {

		$eStructureForeign = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$eMember = \structure\Member::model()
			->select(['user'])
			->whereStructure($eStructureForeign)
			->whereStructureStatus(\structure\Member::ACTIVE)
			->whereStatus(\structure\Member::IN)
			->sort(['id' => SORT_ASC])
			->get();

		if($this->assertDecorPresent($eMember->notEmpty(), 'la seconde structure du décor porte un membre actif') === FALSE) {
			return;
		}

		$eUnit = $this->createUnit('témoin '.substr(uniqid(), -6), $eStructureForeign);

		$apiUserId = \user\UserSetting::$apiUserId;

		\user\UserSetting::$apiUserId = $eMember['user']['id'];
		\structure\MemberLib::clearCache();

		try {
			$create = $this->createItemWithUnit($eUnit);
			$isMember = \structure\StructureLib::getById($eStructureForeign['id'])->canWrite();
		} finally {
			\user\UserSetting::$apiUserId = $apiUserId;
			\structure\MemberLib::clearCache();
			$this->setAdminOnline();
		}

		$this->assertTrue($isMember, 'le compte de l\'appel est membre de la structure de l\'unité');
		$this->assertEquals(400, $create['status'], json_encode($create['body']));
		$this->assertEquals('Item::unit.check', $create['body'][0]['code'] ?? NULL);

	}

	/** La liste à plat des lignes n'existe pas : elles se lisent sous leur vente. */
	public function testListIsNotExposed(): void {

		$response = $this->callApi('GET', 'saleItemList', get: ['limit' => 20]);

		$this->assertEquals('unknown_route', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * La ressource ne rend que les lignes des ventes ordinaires. Sans ce cloisonnement elle mêlait
	 * quatre natures d'objets : articles proposés sur un marché, lignes encaissées en caisse et
	 * ingrédients de composition sortaient avec les lignes de vente.
	 */
	public function testReadExcludesOtherProfiles(): void {

		// Un article proposé sur un marché, puis une ligne encaissée sur ce marché ouvert, qui reprend l'article
		$eSaleMarket = $this->createMarket();
		$eItemMarket = $this->createItem($eSaleMarket, $this->getProduct())->first();

		$this->assertEquals(200, $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']])['status']);

		$marketSale = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']]);
		$this->assertEquals(201, $marketSale['status']);

		$itemSaleMarket = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $marketSale['body']['id'],
			'parent' => $eItemMarket['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);
		$this->assertEquals(201, $itemSaleMarket['status']);

		$eItemSaleMarket = new Item(['id' => $itemSaleMarket['body']['id']]);

		$cItem = Item::model()
			->select(['id', 'profile'])
			->whereId('IN', [$eItemMarket['id'], $eItemSaleMarket['id']])
			->getCollection(NULL, NULL, 'id');

		// Le contrôle sait trouver : les deux profils sont bien posés
		$this->assertEquals([Item::MARKET, Item::SALE_MARKET], [$cItem[$eItemMarket['id']]['profile'], $cItem[$eItemSaleMarket['id']]['profile']]);

		foreach($cItem as $eItem) {
			$this->assertEquals(404, $this->callApi('GET', 'saleItem/{id}', get: ['id' => $eItem['id']])['status']);
		}

	}

	/** Un article de marché n'est pas une ligne de vente : il se lit par la ressource de la caisse. */
	public function testReadRejectsMarketItem(): void {

		$eItem = $this->createItem($this->createMarket(), $this->getProduct())->first();

		$this->assertEquals(404, $this->callApi('GET', 'saleItem/{id}', get: ['id' => $eItem['id']])['status']);

	}

	/** Créer une ligne sur un marché par cette ressource la rendrait illisible ensuite. */
	public function testCreateRejectsMarketSale(): void {

		$eMarket = $this->createMarket();

		$response = $this->callApi('POST', 'saleItem', body: $this->getItem(['sale' => $eMarket['id']]));

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_sale', $response['body'][0]['code'] ?? NULL);

	}

	public function testItemsList(): void {

		$eSale = $this->getWritableSale();

		$response = $this->callApi('GET', 'sale/{id}/itemsList', get: ['id' => $eSale['id'], 'limit' => 50]);

		$this->assertEquals(200, $response['status']);

		$nItem = Item::model()
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->count();

		$this->assertEquals($nItem, $response['body']['count']);

	}

	/**
	 * Une ligne qui porte un panier rend la composition appliquée le jour de la livraison et le détail
	 * qu'elle a figé. Les ingrédients ne se lisent que là : ils n'ont pas de ressource à eux.
	 */
	public function testReadEmbedsIngredients(): void {

		$eItem = $this->getItemWithComposition();

		$this->assertTrue($eItem->notEmpty());

		$response = $this->callApi('GET', 'saleItem/{id}', get: ['id' => $eItem['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eItem['composition']['id'], $response['body']['composition'] ?? NULL);

		$nIngredient = Item::model()
			->whereIngredientOf($eItem)
			->count();

		$this->assertTrue($nIngredient > 0);
		$this->assertEquals($nIngredient, count($response['body']['ingredients'] ?? []));

		$ingredient = $response['body']['ingredients'][0];

		$this->assertTrue(array_key_exists('name', $ingredient));
		$this->assertTrue(array_key_exists('number', $ingredient));
		// Un ingrédient ne contient pas lui-même de panier : la récursion s'arrête à la première ligne
		$this->assertFalse(array_key_exists('ingredients', $ingredient));

		/**
		 * Un ingrédient est décrit comme n'importe quelle ligne. Il est chargé par une sélection plus
		 * étroite que celle des lignes de vente (ItemLib::delegateByIngredientOf(), qui ne traîne ni la
		 * vente ni le compte comptable) : ce qu'elle laisserait de côté sortirait silencieusement
		 * absent, d'où cette comparaison avec une ligne lue par la route.
		 */
		$eItemPlain = $this->getItemPlain();

		$plain = $this->callApi('GET', 'saleItem/{id}', get: ['id' => $eItemPlain['id']])['body'];

		$this->assertEquals(array_keys($plain), array_keys($ingredient));

	}

	/**
	 * Une ligne ordinaire n'a ni composition ni ingrédients, plutôt qu'un tableau vide qui se lirait
	 * comme un panier sans contenu.
	 */
	public function testReadHasNoIngredientsWithoutComposition(): void {

		$eItem = $this->getItemPlain();

		$response = $this->callApi('GET', 'saleItem/{id}', get: ['id' => $eItem['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertFalse(array_key_exists('composition', $response['body']));
		$this->assertFalse(array_key_exists('ingredients', $response['body']));

	}

	/**
	 * Un panier dont le contenu n'est pas communiqué aux clients rend quand même ses ingrédients :
	 * compositionVisibility règle ce que la structure montre à ses clients, et l'API sert la structure,
	 * comme l'écran du producteur qui laisse le 'public' de ItemLib::fillIngredients() à FALSE.
	 */
	public function testReadEmbedsIngredientsOfPrivateComposition(): void {

		$this->assertEquals(\product\Product::PRIVATE, $this->getProductComposition()['compositionVisibility']);

		$eItem = $this->getItemWithComposition();

		$response = $this->callApi('GET', 'saleItem/{id}', get: ['id' => $eItem['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(count($response['body']['ingredients'] ?? []) > 0);

		// La visibilité se lit sur le produit : c'est à l'appelant d'en tenir compte s'il publie
		$product = $this->callApi('GET', 'product/{id}', get: ['id' => $response['body']['product']]);

		$this->assertEquals(\product\Product::PRIVATE, $product['body']['compositionVisibility'] ?? NULL);

	}

	/** Un ingrédient n'a pas d'existence propre : il ne se lit pas par son id. */
	public function testReadRejectsIngredient(): void {

		$eItemComposition = $this->getItemWithComposition();

		$eItem = Item::model()
			->select(['id'])
			->whereIngredientOf($eItemComposition)
			->get();

		$this->assertTrue($eItem->notEmpty(), 'la ligne du panier porte ses ingrédients');

		$this->assertEquals(404, $this->callApi('GET', 'saleItem/{id}', get: ['id' => $eItem['id']])['status']);

	}

	/** La liste paginée rend les ingrédients comme la vente elle-même : même sélection des deux côtés. */
	public function testItemsListEmbedsIngredients(): void {

		$eItem = $this->getItemWithComposition();

		$response = $this->callApi('GET', 'sale/{id}/itemsList', get: ['id' => $eItem['sale']['id'], 'limit' => 50]);

		$this->assertEquals(200, $response['status']);

		$lines = array_values(array_filter(
			$response['body']['list'],
			fn($line) => ($line['id'] ?? NULL) === $eItem['id']
		));

		$this->assertEquals(1, count($lines));

		$nIngredient = Item::model()
			->whereIngredientOf($eItem)
			->count();

		$this->assertEquals($nIngredient, count($lines[0]['ingredients'] ?? []));

	}

	public function testCreateReadUpdateDelete(): void {

		$eSale = $this->getWritableSale();
		$eProduct = $this->getProduct();

		$create = $this->callApi('POST', 'saleItem', body: [
			'sale' => $eSale['id'],
			'product' => $eProduct['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 4.0,
			'unitPriceInitial' => NULL,
			'number' => 2,
			'price' => NULL,
			'vatRate' => 5.5
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(2.0, $create['body']['number'] ?? NULL);
		$this->assertEquals(4.0, $create['body']['unitPrice'] ?? NULL);
		$this->assertFalse(array_key_exists('createdAt', $create['body']));

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'saleItem/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($id, $read['body']['id'] ?? NULL);

		$update = $this->callApi('PUT', 'saleItem/{id}', body: [
			'properties' => ['number'],
			'number' => 5
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(5.0, $update['body']['number'] ?? NULL);

		$delete = $this->callApi('DELETE', 'saleItem/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);
		$this->assertEquals(404, $this->callApi('GET', 'saleItem/{id}', get: ['id' => $id])['status']);

	}

	/** Une ligne libre n'a pas de produit : sa nature et son prix sont saisis. */
	public function testCreateWithoutProduct(): void {

		$eSale = $this->getWritableSale();

		$name = 'TEST API ligne libre '.uniqid();

		$create = $this->callApi('POST', 'saleItem', body: [
			'sale' => $eSale['id'],
			'product' => NULL,
			'nature' => Item::SERVICE,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => $name,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 12.0,
			'unitPriceInitial' => NULL,
			'number' => 1,
			'price' => NULL,
			'vatRate' => 20.0
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($name, $create['body']['name'] ?? NULL);
		$this->assertEquals(NULL, $create['body']['product']);
		$this->assertEquals(Item::SERVICE, $create['body']['nature'] ?? NULL);

	}

	/**
	 * unitPriceInitial n'est qu'un prix barré : il n'a de sens qu'au-dessus du prix appliqué. Le web
	 * pose la même garantie sur son champ unitPriceDiscount (Item::build(), 'unitPriceDiscount.value').
	 */
	public function testCreateRejectsInitialPriceBelowUnitPrice(): void {

		$eSale = $this->getWritableSale();

		$response = $this->callApi('POST', 'saleItem', body: [
			'sale' => $eSale['id'],
			'product' => NULL,
			'nature' => Item::SERVICE,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => 'TEST API prix barré',
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 10.0,
			'unitPriceInitial' => 8.0,
			'number' => 1,
			'price' => NULL,
			'vatRate' => 20.0
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Item::unitPriceInitial.value', $response['body'][0]['code'] ?? NULL);

	}

	/** Ajouter une ligne recalcule la vente qui la porte, sans passer par elle. */
	public function testCreateRecalculatesSale(): void {

		$sale = $this->createSaleByApi([$this->getItem()]);

		$create = $this->callApi('POST', 'saleItem', body: $this->getItem([
			'sale' => $sale,
			'name' => 'TEST API seconde ligne',
			'unitPrice' => 4.0,
			'number' => 2
		]));

		$this->assertEquals(201, $create['status']);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$this->assertEquals(2, $read['body']['itemsCount']);
		$this->assertEquals(18.0, $read['body']['priceIncludingVat']);

	}

	/** Changer la quantité d'une ligne recalcule son prix et le total de la vente. */
	public function testUpdateRecalculatesSale(): void {

		$sale = $this->createSaleByApi([$this->getItem()]);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$this->assertEquals(10.0, $read['body']['priceIncludingVat']);

		$update = $this->callApi('PUT', 'saleItem/{id}', body: [
			'properties' => ['number'],
			'number' => 3
		], get: ['id' => $read['body']['items'][0]['id']]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(30.0, $update['body']['price'] ?? NULL);

		$reread = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$this->assertEquals(30.0, $reread['body']['priceIncludingVat']);

	}

	/**
	 * Changer la TVA d'une ligne vérifie que son compte reste compatible avec elle (ItemLib::update()),
	 * sans l'écrire : le compte vérifié est celui que l'export lira, y compris le compte particulier du
	 * produit qu'une ligne pro reprend faute de compte pro.
	 */
	public function testUpdateVatRateChecksTheExportedAccountNumber(): void {

		// Un compte de tiers n'admet qu'une TVA à zéro (Item::accountNumber.checkVatThirdParty)
		$eProduct = $this->createProduct('Produit au compte de tiers', [
			'privateAccountNumber' => '4670',
			'proAccountNumber' => NULL,
		]);

		foreach([$this->getCustomerOther(), $this->getCustomerPro()] as $eCustomer) {

			$sale = $this->createSaleByApi([$this->getItemProduct($eProduct, 2.0, 1)], eCustomer: $eCustomer);

			$eItem = Item::model()
				->select(['id', 'type'])
				->whereSale($sale)
				->get();

			$update = $this->callApi('PUT', 'saleItem/{id}', body: [
				'properties' => ['vatRate'],
				'vatRate' => 20.0
			], get: ['id' => $eItem['id']]);

			$this->assertEquals(400, $update['status'], 'ligne '.$eItem['type'].' : '.json_encode($update['body']));
			$this->assertEquals('Item::accountNumber.checkVatThirdParty', $update['body'][0]['code'] ?? NULL, 'ligne '.$eItem['type']);

			$this->assertEquals(NULL, Item::model()->select(['accountNumber'])->whereId($eItem['id'])->get()['accountNumber'], 'ligne '.$eItem['type'].' : le compte vérifié n\'est pas écrit');

		}

	}

	/** Le prix se modifie ligne à ligne, le total de la vente suit. */
	public function testUpdateUnitPrice(): void {

		$sale = $this->createSaleByApi([$this->getItem(['number' => 2])]);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$update = $this->callApi('PUT', 'saleItem/{id}', body: [
			'properties' => ['unitPrice'],
			'unitPrice' => 7.5
		], get: ['id' => $read['body']['items'][0]['id']]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(7.5, $update['body']['unitPrice'] ?? NULL);
		$this->assertEquals(15.0, $update['body']['price'] ?? NULL);

		$reread = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$this->assertEquals(15.0, $reread['body']['priceIncludingVat']);

	}

	/**
	 * Le prix barré se pose du même côté à la création et à la modification : l'API nomme les deux vraies
	 * colonnes, unitPrice pour le prix appliqué et unitPriceInitial pour le prix barré. unitPriceDiscount
	 * est un champ du formulaire web, que ItemLib::getPropertiesUpdate() écarte sur l'origine 'api'.
	 */
	public function testUpdateStruckPrice(): void {

		$sale = $this->createSaleByApi([$this->getItem()]);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$item = $read['body']['items'][0]['id'];

		$rejected = $this->callApi('PUT', 'saleItem/{id}', body: [
			'properties' => ['unitPriceDiscount'],
			'unitPriceDiscount' => 8.0
		], get: ['id' => $item]);

		$this->assertEquals(400, $rejected['status']);

		$update = $this->callApi('PUT', 'saleItem/{id}', body: [
			'properties' => ['unitPrice', 'unitPriceInitial'],
			'unitPrice' => 8.0,
			'unitPriceInitial' => 10.0
		], get: ['id' => $item]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(8.0, $update['body']['unitPrice'] ?? NULL);
		$this->assertEquals(10.0, $update['body']['unitPriceInitial'] ?? NULL);

		$reread = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$this->assertEquals(8.0, $reread['body']['priceIncludingVat']);

	}

	/** Le prix barré doit dépasser le prix appliqué, garantie que 'unitPriceInitial.value' porte pour l'API. */
	public function testUpdateStruckPriceBelowUnitPrice(): void {

		$sale = $this->createSaleByApi([$this->getItem()]);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$rejected = $this->callApi('PUT', 'saleItem/{id}', body: [
			'properties' => ['unitPrice', 'unitPriceInitial'],
			'unitPrice' => 10.0,
			'unitPriceInitial' => 8.0
		], get: ['id' => $read['body']['items'][0]['id']]);

		$this->assertEquals(400, $rejected['status']);
		$this->assertEquals('Item::unitPriceInitial.value', $rejected['body'][0]['code'] ?? NULL);

	}

	/** Supprimer une ligne retire son montant de la vente. */
	public function testDeleteRecalculatesSale(): void {

		$sale = $this->createSaleByApi([
			$this->getItem(),
			$this->getItem(['name' => 'TEST API ligne à retirer', 'unitPrice' => 6.0])
		]);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$this->assertEquals(16.0, $read['body']['priceIncludingVat']);

		$delete = $this->callApi('DELETE', 'saleItem/{id}', get: ['id' => $read['body']['items'][1]['id']]);

		$this->assertEquals(200, $delete['status']);

		$reread = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$this->assertEquals(1, $reread['body']['itemsCount']);
		$this->assertEquals(10.0, $reread['body']['priceIncludingVat']);

	}

	/** La dernière ligne retirée laisse une vente vide, pas une vente au total périmé. */
	public function testDeleteLastItem(): void {

		$sale = $this->createSaleByApi([$this->getItem()]);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$this->assertEquals(200, $this->callApi('DELETE', 'saleItem/{id}', get: ['id' => $read['body']['items'][0]['id']])['status']);

		$reread = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$this->assertEquals(0, $reread['body']['itemsCount']);
		$this->assertEquals(NULL, $reread['body']['priceIncludingVat']);

	}

	/** Une vente livrée est figée : ses lignes ne se modifient ni ne se suppriment. */
	public function testUpdateAndDeleteRejectLockedSale(): void {

		$sale = $this->createSaleByApi([$this->getItem()], Sale::DELIVERED);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$item = $read['body']['items'][0]['id'];

		$update = $this->callApi('PUT', 'saleItem/{id}', body: [
			'properties' => ['number'],
			'number' => 3
		], get: ['id' => $item]);

		$this->assertEquals(412, $update['status']);
		$this->assertEquals('accept_update', $update['body'][0]['code'] ?? NULL);

		$delete = $this->callApi('DELETE', 'saleItem/{id}', get: ['id' => $item]);

		$this->assertEquals(412, $delete['status']);
		$this->assertEquals('accept_delete', $delete['body'][0]['code'] ?? NULL);

	}

	/** Une ligne d'une autre structure n'existe pas pour ce jeton, même en écriture. */
	public function testUpdateRejectsOtherStructureItem(): void {

		$eItem = $this->createItemOther();

		$response = $this->callApi('PUT', 'saleItem/{id}', body: [
			'properties' => ['number'],
			'number' => 3
		], get: ['id' => $eItem['id']]);

		$this->assertEquals(404, $response['status']);

	}

	/** Sans vente, une ligne n'a pas de contexte : ni statut, ni TVA, ni tarification. */
	public function testCreateRejectsMissingSale(): void {

		$response = $this->callApi('POST', 'saleItem', body: [
			'product' => NULL,
			'nature' => Item::SERVICE,
			'number' => 1
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_sale', $response['body'][0]['code'] ?? NULL);

	}

	/** Une vente d'une autre structure n'existe pas pour ce jeton. */
	public function testCreateRejectsUnknownSale(): void {

		$response = $this->callApi('POST', 'saleItem', body: [
			'sale' => 999999999,
			'product' => NULL,
			'nature' => Item::SERVICE,
			'number' => 1
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_sale', $response['body'][0]['code'] ?? NULL);

	}

	/** Une vente déjà facturée est figée, cf Item::acceptWrite(). */
	public function testCreateRejectsInvoicedSale(): void {

		// Un point de vente ne se facture pas (Customer::acceptInvoice()) : la vente va au particulier du décor
		$eCustomer = $this->getCustomer();
		$sale = $this->createSaleByApi([$this->getItem()], Sale::DELIVERED, $eCustomer);

		$invoice = $this->callApi('POST', 'invoice', body: [
			'customer' => $eCustomer['id'],
			'sales' => [$sale],
			'date' => \Clock::date(),
			'dueDate' => date('Y-m-d', \Clock::shift('+ 30 days')),
			'paymentCondition' => NULL,
			'header' => NULL,
			'footer' => NULL,
			'status' => Invoice::DRAFT
		]);

		$this->assertEquals(201, $invoice['status'], json_encode($invoice['body']));

		$eSale = Sale::model()
			->select(['id', 'invoice'])
			->whereId($sale)
			->get();

		$this->assertTrue($eSale['invoice']->notEmpty(), 'la vente porte sa facture');

		$response = $this->callApi('POST', 'saleItem', body: [
			'sale' => $eSale['id'],
			'product' => NULL,
			'nature' => Item::SERVICE,
			'number' => 1
		]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_create', $response['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'saleItem/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
