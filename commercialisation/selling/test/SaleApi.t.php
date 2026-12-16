<?php
namespace selling;

/**
 * Test bout-en-bout de l'API publique selling\Sale (commercialisation/selling/api/Sale_0_1beta.a.php) :
 * liste et filtres, création avec ses lignes, ajout de lignes par sale/{id}/addProducts, lecture avec les
 * lignes et l'historique imbriqués.
 *
 * Les cas de calcul (TVA, remise, frais de port, conditionnement) partent d'un client créé par l'API,
 * jamais d'un client de la base : sa remise commerciale et sa catégorie décident du résultat. Les
 * listes et les lectures portent sur des ventes posées dans la transaction de la méthode, sur la
 * structure du décor.
 *
 * Lancement : dev/test package=selling file=SaleApi
 */
class SaleApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * Une vente ordinaire à deux lignes, créée par l'API. `sale/{id}` (Sale_0_1beta.a.php:305) ne rend
	 * le détail complet (dont `items` et `events`) que pour une vente `profile === Sale::SALE` : la
	 * caisse et les commandes de boutique partagée ont leurs propres ressources.
	 */
	private function getSaleWithItems(): Sale {

		$sale = $this->once('saleWithItems', function() {

			$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

			$this->assertEquals(201, $create['status']);

			return $create['body']['id'];

		});

		return Sale::model()
			->select(['id'])
			->whereId($sale)
			->get();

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
	 * La ligne d'une vente qui porte le panier du décor, avec les ingrédients figés au moment de la
	 * vente : la composition du jour est posée d'abord, la vente la reprend.
	 */
	private function getItemWithComposition(): Item {

		return $this->once('itemWithComposition', function() {

			$eProduct = $this->getProductComposition();

			$composition = $this->callApi('POST', 'composition', body: [
				'product' => $eProduct['id'],
				'deliveredAt' => \Clock::date(),
				'productsList' => [$this->getProductsList()[0]]
			]);

			$this->assertEquals(201, $composition['status'], json_encode($composition['body']));

			$create = $this->createSaleByApi(['productsList' => [
				$this->getItem([
					'product' => $eProduct['id'],
					'nature' => Item::GOOD,
					'name' => NULL,
					'unitPrice' => 12.0,
					'vatRate' => 5.5
				])
			]]);

			$this->assertEquals(201, $create['status']);

			$eItem = Item::model()
				->select(['id', 'sale', 'composition'])
				->whereSale($create['body']['id'])
				->whereIngredientOf(NULL)
				->get();

			$this->assertTrue($eItem['composition']->notEmpty(), 'la ligne du panier porte sa composition');

			return $eItem;

		});

	}

	/**
	 * Les ventes ordinaires que les listes parcourent : la vente à deux lignes, encore en brouillon, une
	 * vente livrée, une vente réglée et la vente du panier. Quatre, pour que deux fenêtres de deux ne se
	 * recouvrent pas.
	 */
	private function poseSales(): void {

		$this->once('sales', function() {

			$this->getSaleWithItems();

			$delivered = $this->createSaleByApi(['preparationStatus' => Sale::DELIVERED, 'productsList' => $this->getProductsList()]);
			$this->assertEquals(201, $delivered['status']);

			$paid = $this->createSaleByApi(['productsList' => $this->getProductsList()]);
			$this->assertEquals(201, $paid['status']);

			$payments = $this->callApi('PATCH', 'sale/{id}/payments', body: [
				'payments' => [
					[
						'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new Customer())->first()['id'],
						'status' => \payment\Payment::PAID,
						'amountIncludingVat' => $paid['body']['priceIncludingVat'],
						'paidAt' => \Clock::date()
					]
				]
			], get: ['id' => $paid['body']['id']]);

			$this->assertEquals(Sale::PAID, $payments['body']['paymentStatus'] ?? NULL);

			$this->getItemWithComposition();

			return TRUE;

		});

	}

	/**
	 * Un marché et une vente encaissée sur ce marché, les deux profils que la ressource écarte. La vente
	 * de caisse passe par l'API : sa ligne reprend un article du marché ouvert.
	 */
	private function poseMarket(): void {

		$this->once('market', function() {

			$eSaleMarket = $this->createMarket();
			$eItemMarket = $this->createItem($eSaleMarket, $this->getProduct())->first();

			$this->assertEquals(200, $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']])['status']);

			$marketSale = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']]);
			$this->assertEquals(201, $marketSale['status']);

			$this->assertEquals(201, $this->callApi('POST', 'marketSaleItem', body: [
				'sale' => $marketSale['body']['id'],
				'parent' => $eItemMarket['id'],
				'locked' => Item::PRICE,
				'number' => 1,
				'unitPrice' => 2.0,
				'unitPriceInitial' => NULL,
				'price' => NULL,
				'packaging' => NULL
			])['status']);

			return TRUE;

		});

	}

	/**
	 * Une vente ordinaire de la seconde structure du décor. `SaleLib::create()` ne connecte pas la
	 * structure de la vente : la ligne reste dans la transaction du test. Elle part sans client, que
	 * `CustomerLib::create()` ne poserait qu'en connectant cette structure, et le client vide ne porte
	 * que ce que `SaleLib::create()` lit sur lui pour une vente hors boutique.
	 */
	private function createSaleOther(): Sale {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F2)
			->get();

		$this->assertTrue($eStructure->notEmpty(), 'le décor porte sa seconde structure');

		return $this->createSale(properties: ['structure' => $eStructure, 'customer' => new Customer(['defaultPaymentMethod' => new \payment\Method()])]);

	}

	public function testList(): void {

		$this->poseSales();

		$response = $this->callApi('GET', 'saleList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue($response['body']['count'] > 0);

	}

	public function testListOnlyReturnsStructureSales(): void {

		$this->poseSales();

		$response = $this->callApi('GET', 'saleList', get: ['limit' => 50]);

		$ids = Sale::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->whereProfile(Sale::SALE)
			->getCollection()
			->getIds();

		$this->assertEquals(count($ids), $response['body']['count']);

		foreach($response['body']['list'] as $sale) {
			$this->assertTrue(in_array($sale['id'], $ids));
		}

	}

	/**
	 * La liste doit rendre ce que l'écran des ventes montre (/ferme/{id}/ventes, page selling/index
	 * puis SaleLib::getSalesByStructure()), marchés exclus puisqu'ils ont leur propre ressource. Le
	 * décompte attendu reprend le critère du produit plutôt qu'un nombre figé, qui ne dirait plus rien
	 * le jour où l'écran changera.
	 */
	public function testListMatchesWebScreen(): void {

		$this->poseSales();
		$this->poseMarket();

		$expected = Sale::model()
			->whereStructure($this->eStructure)
			->whereProfile('IN', [Sale::SALE, Sale::MARKET])
			->count();

		$markets = Sale::model()
			->whereStructure($this->eStructure)
			->whereProfile(Sale::MARKET)
			->count();

		$this->assertTrue($markets > 0);

		$response = $this->callApi('GET', 'saleList', get: ['limit' => 0]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected - $markets, $response['body']['count']);

	}

	/**
	 * La ressource ne rend que les ventes ordinaires : les marchés, les ventes encaissées en caisse et
	 * les compositions ont leurs propres ressources, et leur représentation n'est pas celle-ci.
	 */
	public function testListExcludesOtherProfiles(): void {

		$this->poseSales();
		$this->poseMarket();

		$response = $this->callApi('GET', 'saleList', get: ['limit' => 100]);

		$ids = array_column($response['body']['list'], 'id');

		$this->assertTrue(count($ids) > 0);

		$nOther = Sale::model()
			->whereId('IN', $ids)
			->whereProfile('!=', Sale::SALE)
			->count();

		$this->assertEquals(0, $nOther);

		// Le contrôle sait trouver : ces profils existent bien sur la structure du décor
		$this->assertTrue(
			Sale::model()
				->whereStructure($this->eStructure)
				->whereProfile('IN', [Sale::MARKET, Sale::SALE_MARKET])
				->count() > 0
		);

	}

	/** Les lignes et l'historique alourdiraient la liste sans servir : ils ne sortent que sur sale/{id}. */
	public function testListHasNoItemsNorEvents(): void {

		$this->poseSales();

		$response = $this->callApi('GET', 'saleList', get: ['limit' => 20]);

		$this->assertTrue(count($response['body']['list']) > 0);

		foreach($response['body']['list'] as $sale) {
			$this->assertFalse(array_key_exists('items', $sale));
			$this->assertFalse(array_key_exists('events', $sale));
			// Le compteur de lignes, lui, reste utile en liste
			$this->assertTrue(array_key_exists('itemsCount', $sale));
		}

	}

	public function testRead(): void {

		$eSale = $this->getSaleWithItems();

		$this->assertTrue($eSale->notEmpty());

		$response = $this->callApi('GET', 'sale/{id}', get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eSale['id'], $response['body']['id'] ?? NULL);
		$this->assertFalse(array_key_exists('createdAt', $response['body']));
		$this->assertFalse(array_key_exists('createdBy', $response['body']));

	}

	/** Les ingrédients d'une composition n'existent que sous leur ligne parente, jamais à plat. */
	public function testReadEmbedsItems(): void {

		$eSale = $this->getSaleWithItems();

		$response = $this->callApi('GET', 'sale/{id}', get: ['id' => $eSale['id']]);

		$this->assertTrue(is_array($response['body']['items'] ?? NULL));

		$nItem = Item::model()
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->count();

		$this->assertEquals($nItem, count($response['body']['items']));
		$this->assertEquals($nItem, $response['body']['itemsCount']);

		$line = $response['body']['items'][0];

		$this->assertTrue(array_key_exists('name', $line));
		$this->assertTrue(array_key_exists('number', $line));
		$this->assertTrue(array_key_exists('unitPrice', $line));
		// Le rattachement est porté par la vente qui les contient
		$this->assertFalse(array_key_exists('sale', $line));

	}

	/**
	 * Une vente qui contient un panier rend son contenu sous la ligne qui le porte, et jamais parmi
	 * les lignes de la vente : les ingrédients ne comptent pas comme des lignes vendues.
	 */
	public function testReadEmbedsIngredientsUnderItems(): void {

		$eItem = $this->getItemWithComposition();

		$response = $this->callApi('GET', 'sale/{id}', get: ['id' => $eItem['sale']['id']]);

		$this->assertEquals(200, $response['status']);

		$lines = array_values(array_filter(
			$response['body']['items'],
			fn($line) => ($line['id'] ?? NULL) === $eItem['id']
		));

		$this->assertEquals(1, count($lines));

		$nIngredient = Item::model()
			->whereIngredientOf($eItem)
			->count();

		$this->assertTrue($nIngredient > 0);
		$this->assertEquals($nIngredient, count($lines[0]['ingredients'] ?? []));

		// Le compteur de lignes ignore les ingrédients, comme la liste elle-même
		$this->assertEquals(count($response['body']['items']), $response['body']['itemsCount']);

	}

	/** L'événement sort sous son fqn, stable, et non sous son libellé traduit. */
	public function testReadEmbedsEvents(): void {

		// La création d'une vente l'inscrit à son historique
		$eSale = $this->getSaleWithItems();

		$eHistory = History::model()
			->select(['sale', 'event'])
			->whereSale($eSale)
			->get();

		$this->assertTrue($eHistory->notEmpty(), 'la vente créée porte son historique');

		$response = $this->callApi('GET', 'sale/{id}', get: ['id' => $eHistory['sale']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(is_array($response['body']['events'] ?? NULL));
		$this->assertTrue(count($response['body']['events']) > 0);

		$event = $response['body']['events'][0];

		$this->assertTrue(array_key_exists('date', $event));
		$this->assertTrue(is_string($event['event']));
		$this->assertTrue(str_contains($event['event'], '-'));

	}

	/**
	 * Le décompte attendu est lu en base : parcourir la seule fenêtre renvoyée ne dirait rien d'un
	 * filtre qui laisse passer trop de ventes, ni d'un filtre qui n'en trouve aucune.
	 */
	public function testListFiltersByPreparationStatus(): void {

		$this->poseSales();

		$expected = Sale::model()
			->whereStructure($this->eStructure)
			->whereProfile(Sale::SALE)
			->wherePreparationStatus(Sale::DELIVERED)
			->count();

		$this->assertTrue($expected > 0);

		$response = $this->callApi('GET', 'saleList', get: [
			'preparationStatus' => Sale::DELIVERED,
			'limit' => 20
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected, $response['body']['count']);

		foreach($response['body']['list'] as $sale) {
			$this->assertEquals(Sale::DELIVERED, $sale['preparationStatus']);
		}

	}

	public function testListFiltersByDeliveredAt(): void {

		$this->poseSales();

		// Une vente livrée hors de l'année ne doit pas entrer dans le décompte
		$from = \Clock::year().'-01-01';
		$to = \Clock::year().'-12-31';

		$this->assertEquals(201, $this->createSaleByApi(['deliveredAt' => (\Clock::year() + 1).'-01-15'])['status']);

		$expected = Sale::model()
			->whereStructure($this->eStructure)
			->whereProfile(Sale::SALE)
			->whereDeliveredAt('>=', $from)
			->whereDeliveredAt('<=', $to)
			->count();

		$this->assertTrue($expected > 0);

		$response = $this->callApi('GET', 'saleList', get: [
			'deliveredAtFrom' => $from,
			'deliveredAtTo' => $to,
			'limit' => 20
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected, $response['body']['count']);

		foreach($response['body']['list'] as $sale) {
			$this->assertTrue($sale['deliveredAt'] >= $from);
			$this->assertTrue($sale['deliveredAt'] <= $to);
		}

	}

	/** Sans remise commerciale : elle se reporte sur la vente et fausserait les totaux attendus. */
	private function getCustomerPlain(): Customer {
		return $this->once('customerPlain', fn() => new Customer(['id' => $this->createCustomer()]));
	}

	/**
	 * Un client fabriqué par l'API, pour les cas où sa catégorie ou sa remise commande le résultat.
	 * La remise n'est pas une propriété de création (CustomerLib::getPropertiesDefault()) : elle se pose
	 * ensuite, comme dans le formulaire web où elle n'apparaît qu'à la modification. Les champs propres
	 * à une catégorie sont toujours envoyés, convertProperties() ignorant ce qui n'est pas construit.
	 */
	private function createCustomer(string $category = Customer::PRIVATE, int $discount = 0, array $override = []): int {

		$country = $this->eStructure['legalCountry']['id'];

		$create = $this->callApi('POST', 'customer', body: $override + [
			'category' => $category,
			'firstName' => 'TEST API',
			'lastName' => 'Vente '.uniqid(),
			'commercialName' => 'TEST API société '.uniqid(),
			'name' => 'TEST API point de vente '.uniqid(),
			'legalName' => NULL,
			'contactName' => NULL,
			'deliveryCountry' => $country,
			'invoiceCountry' => $country,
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

		$this->assertEquals(201, $create['status']);

		$id = $create['body']['id'];

		if($discount > 0) {

			$update = $this->callApi('PUT', 'customer/{id}', body: [
				'properties' => ['discount'],
				'discount' => $discount
			], get: ['id' => $id]);

			$this->assertEquals(200, $update['status']);
			$this->assertEquals($discount, $update['body']['discount'] ?? NULL);

		}

		return $id;

	}

	/** Le corps d'une ligne de vente, tel que productsList l'attend : toutes les propriétés construites. */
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

	private function createSaleByApi(array $override = []): array {

		return $this->callApi('POST', 'sale', body: $override + [
			'customer' => $this->createCustomer(),
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => Sale::DRAFT,
			'productsList' => []
		]);

	}

	/** Un produit du catalogue 3 x 2 € à 5,5 %, puis une prestation 1 x 10 € à 20 % : 16 € en tout. */
	private function getProductsList(): array {

		return [
			$this->getItem([
				'product' => $this->getProduct()['id'],
				'nature' => Item::GOOD,
				'name' => NULL,
				'unitPrice' => 2.0,
				'number' => 3,
				'vatRate' => 5.5
			]),
			$this->getItem()
		];

	}

	/** Une vente se crée avec ses lignes : la liste d'objets nourrit productsList. */
	public function testCreateWithItems(): void {

		$eCustomer = $this->getCustomerPlain();
		$eProduct = $this->getProduct();

		$create = $this->callApi('POST', 'sale', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => Sale::DRAFT,
			'productsList' => [
				[
					'product' => $eProduct['id'],
					'nature' => Item::GOOD,
					'organic' => Item::NO,
					'qualities' => [],
					'name' => NULL,
					'packaging' => NULL,
					'locked' => Item::PRICE,
					'unit' => NULL,
					'unitPrice' => 3.0,
					'unitPriceInitial' => NULL,
					'number' => 4,
					'price' => NULL,
					'vatRate' => 5.5
				]
			]
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($eCustomer['id'], $create['body']['customer'] ?? NULL);
		$this->assertEquals(Sale::DRAFT, $create['body']['preparationStatus'] ?? NULL);
		$this->assertEquals(1, count($create['body']['items'] ?? []));

		$item = $create['body']['items'][0];

		$this->assertEquals(4.0, $item['number']);
		$this->assertEquals(3.0, $item['unitPrice']);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals(1, count($read['body']['items'] ?? []));
		$this->assertEquals(1, $read['body']['itemsCount']);

	}

	/**
	 * Le mode par défaut du client devient le règlement non payé d'une vente neuve, même désactivé depuis, sauf la carte
	 * en ligne, que seul l'encaissement Stripe pose : des fiches la portent encore d'avant qu'elle soit fermée à la saisie.
	 */
	public function testCreatePosesTheCustomerDefaultMethodButOnline(): void {

		$eMethodOnline = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::ONLINE_CARD);
		$eMethodManual = \payment\MethodLib::getForManualPayment($this->eStructure, new Customer())->first();

		if($eMethodOnline->empty() or $eMethodManual === NULL) {
			$this->assertFail('la structure du décor n\'a pas de carte en ligne ou pas de mode saisi');
			return;
		}

		// Le mode désactivé l'est dans la transaction que le test défait, comme `MethodLib::update()` le ferait sans en
		// propager l'effet, qui n'importe pas ici
		\payment\Method::model()->update($eMethodManual, ['status' => \payment\Method::INACTIVE]);

		foreach([
			'carte en ligne' => [$eMethodOnline, NULL],
			'mode désactivé' => [$eMethodManual, $eMethodManual['id']]
		] as $case => [$eMethodDefault, $expected]) {

			$customerId = $this->createCustomer();

			// Une fiche de client ne reçoit plus la carte en ligne par défaut : celles qui la portent viennent d'avant
			Customer::model()->update(new Customer(['id' => $customerId]), ['defaultPaymentMethod' => $eMethodDefault]);

			$create = $this->callApi('POST', 'sale', body: [
				'customer' => $customerId,
				'deliveredAt' => date('Y-m-d'),
				'shipping' => NULL,
				'preparationStatus' => Sale::DRAFT,
				'productsList' => []
			]);

			$this->assertEquals(201, $create['status'], $case.' : la vente n\'est pas créée');

			$methods = \payment\Payment::model()
				->select('method')
				->whereSale($create['body']['id'])
				->getColumn('method')
				->getIds();

			$this->assertEquals($expected === NULL ? [] : [$expected], $methods, $case.' : le règlement posé à la création n\'est pas celui attendu');

		}

	}

	/** Une vente sans ligne reste créable : les lignes s'ajoutent ensuite par saleItem. */
	public function testCreateWithoutItems(): void {

		$eCustomer = $this->getCustomerPlain();

		$create = $this->callApi('POST', 'sale', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => Sale::DRAFT,
			'productsList' => []
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(0, count($create['body']['items'] ?? []));

	}

	/** Le statut de création est borné par Sale::build(), 'preparationStatus.check'. */
	public function testCreateRejectsInvalidStatus(): void {

		$eCustomer = $this->getCustomerPlain();

		$create = $this->callApi('POST', 'sale', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => Sale::CANCELED,
			'productsList' => []
		]);

		$this->assertEquals(400, $create['status']);
		$this->assertEquals('Sale::preparationStatus.transition', $create['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une liste d'articles encodée une seconde fois arrive en chaîne : la création comme l'ajout la refusent sous
	 * `productsList`, au lieu de la parcourir.
	 */
	public function testProductsListAsStringIsRejected(): void {

		$productsList = json_encode($this->getProductsList());

		$create = $this->createSaleByApi(['productsList' => $productsList]);

		$this->assertEquals(400, $create['status'], json_encode($create['body']));
		$this->assertTrue(in_array('Sale::productsList.list', array_column($create['body'], 'code'), TRUE), json_encode($create['body']));

		$created = $this->createSaleByApi();

		$this->assertEquals(201, $created['status']);

		$add = $this->callApi('PATCH', 'sale/{id}/addProducts', body: [
			'productsList' => $productsList
		], get: ['id' => $created['body']['id']]);

		$this->assertEquals(400, $add['status'], json_encode($add['body']));
		$this->assertTrue(in_array('Sale::productsList.list', array_column($add['body'], 'code'), TRUE), json_encode($add['body']));

	}

	/** addProducts ajoute un lot de lignes à une vente existante, en un seul recalcul. */
	public function testAddProducts(): void {

		$eCustomer = $this->getCustomerPlain();

		$create = $this->callApi('POST', 'sale', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => Sale::DRAFT,
			'productsList' => []
		]);

		$this->assertEquals(201, $create['status']);

		$id = $create['body']['id'];

		$add = $this->callApi('PATCH', 'sale/{id}/addProducts', body: [
			'productsList' => $this->getProductsList()
		], get: ['id' => $id]);

		$this->assertEquals(200, $add['status']);
		$this->assertEquals(2, count($add['body']['items'] ?? []));
		$this->assertEquals(2, $add['body']['itemsCount']);

		// Le total est recalculé une fois pour tout le lot : 3 x 2 € + 1 x 10 €
		$this->assertEquals(16.0, $add['body']['priceIncludingVat']);

	}

	/**
	 * La remise commerciale du client se reporte sur la vente à sa création (Sale::build(),
	 * callback 'customer.check') et s'applique au total, sans toucher au prix des lignes.
	 */
	public function testCreateWithDiscountedCustomer(): void {

		$customer = $this->createCustomer(Customer::PRIVATE, 25);

		$create = $this->callApi('POST', 'sale', body: [
			'customer' => $customer,
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => Sale::DRAFT,
			'productsList' => $this->getProductsList()
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(25, $create['body']['discountPercent'] ?? NULL);

		// 16 € de lignes, moins 25 %
		$this->assertEquals(12.0, $create['body']['priceIncludingVat']);

		// Les lignes gardent leur prix : la remise ne joue qu'au total
		$this->assertEquals(2.0, $create['body']['items'][0]['unitPrice']);

	}

	/** Une ligne ajoutée après coup passe par le même recalcul, remise comprise. */
	public function testAddProductsAppliesCustomerDiscount(): void {

		$customer = $this->createCustomer(Customer::PRIVATE, 25);

		$create = $this->callApi('POST', 'sale', body: [
			'customer' => $customer,
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => Sale::DRAFT,
			'productsList' => []
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(25, $create['body']['discountPercent'] ?? NULL);

		$add = $this->callApi('PATCH', 'sale/{id}/addProducts', body: [
			'productsList' => $this->getProductsList()
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $add['status']);
		$this->assertEquals(12.0, $add['body']['priceIncludingVat']);

	}

	/**
	 * Un professionnel achète hors taxes : Sale::getTaxesFromType() suit le type du client, et le
	 * prix des lignes s'entend alors HT, la TVA venant par-dessus.
	 */
	public function testCreateForProCustomer(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO),
			'productsList' => $this->getProductsList()
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(Sale::PRO, $create['body']['type'] ?? NULL);
		$this->assertEquals(Sale::EXCLUDING, $create['body']['taxes'] ?? NULL);

		// 3 x 2 € à 5,5 % puis 10 € à 20 %, hors taxes
		$this->assertEquals(16.0, $create['body']['priceExcludingVat']);
		$this->assertEquals(18.33, $create['body']['priceIncludingVat']);
		$this->assertEquals(2.33, $create['body']['vat']);

	}

	/** Un point de vente est un particulier au sens fiscal : ses prix s'entendent TTC. */
	public function testCreateForCollectiveCustomer(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::COLLECTIVE),
			'productsList' => $this->getProductsList()
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(Sale::PRIVATE, $create['body']['type'] ?? NULL);
		$this->assertEquals(Sale::INCLUDING, $create['body']['taxes'] ?? NULL);
		$this->assertEquals(16.0, $create['body']['priceIncludingVat']);

	}

	/**
	 * Un client hors Union européenne n'est pas assujetti : SaleLib::fillVat() coupe la TVA de la
	 * vente, et Item::vatRate.check ramène chaque ligne à zéro quel que soit le taux envoyé.
	 */
	public function testCreateForExtracomCustomer(): void {

		// Customer::vatApplication.normal exige un pays de facturation autre que celui de la structure
		$eCountry = \user\Country::model()
			->select(['id'])
			->whereEu(FALSE)
			->whereId('!=', $this->eStructure['legalCountry'])
			->get();

		$this->assertTrue($eCountry->notEmpty());

		$customer = $this->createCustomer(Customer::PRO, override: [
			'vatApplication' => Customer::EXTRACOM,
			'invoiceCountry' => $eCountry['id'],
			'deliveryCountry' => $eCountry['id']
		]);

		$create = $this->createSaleByApi([
			'customer' => $customer,
			'productsList' => $this->getProductsList()
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(Sale::EXTRACOM, $create['body']['vatApplication'] ?? NULL);
		$this->assertEquals(FALSE, $create['body']['hasVat'] ?? NULL);
		$this->assertEquals(0.0, $create['body']['vat']);
		$this->assertEquals(16.0, $create['body']['priceExcludingVat']);
		$this->assertEquals(16.0, $create['body']['priceIncludingVat']);

		foreach($create['body']['items'] as $item) {
			$this->assertEquals(0.0, $item['vatRate']);
		}

	}

	/** Le caractère bio de la vente se déduit de ses lignes, et distingue la conversion. */
	public function testCreateFillsOrganic(): void {

		$organic = $this->createSaleByApi(['productsList' => [
			$this->getItem(['nature' => Item::GOOD, 'name' => 'TEST API bio', 'organic' => Item::YES])
		]]);

		$this->assertEquals(201, $organic['status']);
		$this->assertEquals(TRUE, $organic['body']['organic'] ?? NULL);
		$this->assertEquals(FALSE, $organic['body']['conversion'] ?? NULL);

		$conversion = $this->createSaleByApi(['productsList' => [
			$this->getItem(['nature' => Item::GOOD, 'name' => 'TEST API conversion', 'organic' => Item::CONVERSION])
		]]);

		$this->assertEquals(201, $conversion['status']);
		$this->assertEquals(FALSE, $conversion['body']['organic'] ?? NULL);
		$this->assertEquals(TRUE, $conversion['body']['conversion'] ?? NULL);

	}

	/** Une prestation n'est jamais bio : Item::organic.service l'écarte sans refuser la ligne. */
	public function testCreateIgnoresOrganicOnService(): void {

		$create = $this->createSaleByApi(['productsList' => [
			$this->getItem(['organic' => Item::YES])
		]]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(FALSE, $create['body']['organic'] ?? NULL);

	}

	/** La nature de la vente se déduit de ses lignes, et devient mixte dès qu'elles diffèrent. */
	public function testCreateFillsNature(): void {

		$service = $this->createSaleByApi(['productsList' => [$this->getItem()]]);

		$this->assertEquals(201, $service['status']);
		$this->assertEquals(Sale::SERVICE, $service['body']['nature'] ?? NULL);

		$mixed = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$this->assertEquals(201, $mixed['status']);
		$this->assertEquals(Sale::MIXED, $mixed['body']['nature'] ?? NULL);

	}

	/** Le conditionnement multiplie la ligne : 2 colis de 6 à 1,50 € font 18 €. */
	public function testCreateWithPackaging(): void {

		$create = $this->createSaleByApi(['productsList' => [
			$this->getItem([
				'nature' => Item::GOOD,
				'name' => 'TEST API colis',
				'packaging' => 6,
				'unitPrice' => 1.5,
				'number' => 2
			])
		]]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(18.0, $create['body']['items'][0]['price'] ?? NULL);
		$this->assertEquals(18.0, $create['body']['priceIncludingVat']);

	}

	/**
	 * locked désigne la valeur que le calcul doit préserver : les deux autres s'en déduisent
	 * (ItemLib::preparePricing()). Une ligne peut donc se saisir par son total.
	 */
	public function testCreateWithLockedUnitPrice(): void {

		$create = $this->createSaleByApi(['productsList' => [
			$this->getItem([
				'locked' => Item::UNIT_PRICE,
				'unitPrice' => 0.0,
				'number' => 4,
				'price' => 30.0
			])
		]]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(7.5, $create['body']['items'][0]['unitPrice'] ?? NULL);
		$this->assertEquals(30.0, $create['body']['priceIncludingVat']);

	}

	public function testCreateWithLockedNumber(): void {

		$create = $this->createSaleByApi(['productsList' => [
			$this->getItem([
				'locked' => Item::NUMBER,
				'unitPrice' => 2.5,
				'number' => NULL,
				'price' => 10.0
			])
		]]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(4.0, $create['body']['items'][0]['number'] ?? NULL);
		$this->assertEquals(10.0, $create['body']['priceIncludingVat']);

	}

	/** Un prix barré ne change pas ce qui est dû : il ne vit que sur la ligne. */
	public function testCreateWithStruckPrice(): void {

		$create = $this->createSaleByApi(['productsList' => [
			$this->getItem(['unitPrice' => 8.0, 'unitPriceInitial' => 10.0])
		]]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(10.0, $create['body']['items'][0]['unitPriceInitial'] ?? NULL);
		$this->assertEquals(8.0, $create['body']['items'][0]['unitPrice'] ?? NULL);
		$this->assertEquals(8.0, $create['body']['priceIncludingVat']);

	}

	/** Des frais de port s'ajoutent en ligne à part, créée par SaleLib::updateShipping(). */
	public function testCreateWithShipping(): void {

		$create = $this->createSaleByApi([
			'shipping' => 5.0,
			'productsList' => $this->getProductsList()
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(5.0, $create['body']['shipping']);
		$this->assertEquals(3, $create['body']['itemsCount']);
		$this->assertEquals(21.0, $create['body']['priceIncludingVat']);

	}

	/** Des frais de port nuls restent des frais de port : la ligne existe, à 0 €. */
	public function testCreateWithZeroShipping(): void {

		$create = $this->createSaleByApi([
			'shipping' => 0,
			'productsList' => [$this->getItem()]
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(2, $create['body']['itemsCount']);
		$this->assertEquals(10.0, $create['body']['priceIncludingVat']);

	}

	/** Le même produit peut revenir sur deux lignes : hors marché, rien ne les fusionne. */
	public function testCreateWithRepeatedProduct(): void {

		$product = $this->getProduct()['id'];

		$create = $this->createSaleByApi(['productsList' => [
			$this->getItem(['product' => $product, 'nature' => Item::GOOD, 'name' => NULL, 'unitPrice' => 2.0, 'number' => 1, 'vatRate' => 5.5]),
			$this->getItem(['product' => $product, 'nature' => Item::GOOD, 'name' => NULL, 'unitPrice' => 3.0, 'number' => 1, 'vatRate' => 5.5])
		]]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(2, $create['body']['itemsCount']);
		$this->assertEquals(5.0, $create['body']['priceIncludingVat']);

	}

	/** Une vente peut naître livrée : la création accepte tous les statuts sauf annulée. */
	public function testCreateStatusDelivered(): void {

		$create = $this->createSaleByApi([
			'preparationStatus' => Sale::DELIVERED,
			'productsList' => $this->getProductsList()
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(Sale::DELIVERED, $create['body']['preparationStatus'] ?? NULL);

	}

	/** L'historique naît avec la vente : sa création, puis son statut initial. */
	public function testCreateWritesHistory(): void {

		$create = $this->createSaleByApi();

		$this->assertEquals(201, $create['status']);

		$events = array_column($create['body']['events'] ?? [], 'event');

		$this->assertTrue(in_array('sale-created', $events));
		$this->assertTrue(in_array('sale-draft', $events));

	}

	/** Chez un professionnel, la remise porte sur le hors taxes, et la TVA suit le montant remisé. */
	public function testCreateForDiscountedProCustomer(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO, 25),
			'productsList' => $this->getProductsList()
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(25, $create['body']['discountPercent'] ?? NULL);

		// 16 € HT moins 25 %, puis 5,5 % sur 4,50 € et 20 % sur 7,50 €
		$this->assertEquals(12.0, $create['body']['priceExcludingVat']);
		$this->assertEquals(13.75, $create['body']['priceIncludingVat']);

	}

	/**
	 * La remise est recopiée sur la vente à sa création, elle n'y est pas rattachée : la changer chez
	 * le client ne rejoue pas les ventes déjà passées.
	 */
	public function testCreateFreezesCustomerDiscount(): void {

		$customer = $this->createCustomer(Customer::PRIVATE, 25);

		$create = $this->createSaleByApi([
			'customer' => $customer,
			'productsList' => $this->getProductsList()
		]);

		$this->assertEquals(12.0, $create['body']['priceIncludingVat']);

		$update = $this->callApi('PUT', 'customer/{id}', body: [
			'properties' => ['discount'],
			'discount' => 50
		], get: ['id' => $customer]);

		$this->assertEquals(200, $update['status']);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(25, $read['body']['discountPercent'] ?? NULL);
		$this->assertEquals(12.0, $read['body']['priceIncludingVat']);

	}

	/**
	 * La vente rendue par la création est exactement celle qu'on relira ensuite. La comparaison porte
	 * sur le JSON et non sur les tableaux : les Set de qualités sont des objets distincts d'un appel à
	 * l'autre, alors que ce que reçoit l'appelant est identique.
	 */
	public function testCreateResponseMatchesRead(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$this->assertEquals(201, $create['status']);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals(json_encode($create['body']), json_encode($read['body']));

	}

	/** Une quantité fractionnaire est le cas courant d'une vente au poids. */
	public function testCreateWithFractionalNumber(): void {

		$create = $this->createSaleByApi(['productsList' => [
			$this->getItem(['nature' => Item::GOOD, 'name' => 'TEST API vrac', 'unitPrice' => 4.0, 'number' => 1.5])
		]]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(1.5, $create['body']['items'][0]['number'] ?? NULL);
		$this->assertEquals(6.0, $create['body']['priceIncludingVat']);

	}

	/** Une ligne négative sert les avoirs et les reprises de consigne : elle se soustrait au total. */
	public function testCreateWithNegativeItem(): void {

		$create = $this->createSaleByApi(['productsList' => [
			$this->getItem(),
			$this->getItem(['name' => 'TEST API reprise', 'unitPrice' => -4.0])
		]]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(6.0, $create['body']['priceIncludingVat']);

	}

	/** La TVA se calcule sur le total de la ligne, pas sur son prix unitaire arrondi. */
	public function testCreateRoundsVat(): void {

		$create = $this->createSaleByApi(['productsList' => [
			$this->getItem(['nature' => Item::GOOD, 'name' => 'TEST API arrondi', 'unitPrice' => 1.99, 'number' => 3, 'vatRate' => 5.5])
		]]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(5.97, $create['body']['priceIncludingVat']);
		$this->assertEquals(5.66, $create['body']['priceExcludingVat']);
		$this->assertEquals(0.31, $create['body']['vat']);

	}

	/** Le statut demandé à la création est celui que l'historique enregistre. */
	public function testCreateConfirmed(): void {

		$create = $this->createSaleByApi(['preparationStatus' => Sale::CONFIRMED]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(Sale::CONFIRMED, $create['body']['preparationStatus'] ?? NULL);
		$this->assertTrue(in_array('sale-confirmed', array_column($create['body']['events'] ?? [], 'event')));

	}

	/** Une vente créée par l'API se complète par saleItem comme par addProducts. */
	public function testCreateThenAddSingleItem(): void {

		$create = $this->createSaleByApi(['productsList' => [$this->getItem()]]);

		$item = $this->callApi('POST', 'saleItem', body: $this->getItem([
			'sale' => $create['body']['id'],
			'name' => 'TEST API ligne isolée',
			'unitPrice' => 6.0
		]));

		$this->assertEquals(201, $item['status']);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(2, $read['body']['itemsCount']);
		$this->assertEquals(16.0, $read['body']['priceIncludingVat']);

	}

	public function testCreateRejectsUnknownCustomer(): void {

		$response = $this->createSaleByApi(['customer' => 999999999]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::customer.required', $response['body'][0]['code'] ?? NULL);

	}

	/** customer.check ne retient que les clients actifs : un client supprimé n'est plus vendable. */
	public function testCreateRejectsDeletedCustomer(): void {

		$customer = $this->createCustomer();

		$this->assertEquals(200, $this->callApi('DELETE', 'customer/{id}', get: ['id' => $customer])['status']);

		$response = $this->createSaleByApi(['customer' => $customer]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::customer.required', $response['body'][0]['code'] ?? NULL);

	}

	/** Le corps n'est pas un patch : toute propriété construite doit y figurer, même vide. */
	public function testCreateRejectsMissingProperty(): void {

		$response = $this->callApi('POST', 'sale', body: [
			'customer' => $this->createCustomer(),
			'shipping' => NULL,
			'preparationStatus' => Sale::DRAFT,
			'productsList' => []
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::deliveredAt.missing', $response['body'][0]['code'] ?? NULL);

	}

	public function testCreateRejectsInvalidDeliveredAt(): void {

		$response = $this->createSaleByApi(['deliveredAt' => 'demain']);

		$this->assertEquals(400, $response['status']);
		// Le schéma refuse avant la règle : « demain » n'est pas une date
		$this->assertEquals('Sale::deliveredAt.check', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une ligne refusée fait tomber la vente entière : le fail de la ligne remonte sous son propre nom,
	 * suivi du Item::createCollectionError que pose 'productsList.check'.
	 */
	public function testCreateRejectsItemWithoutNature(): void {

		$before = Sale::model()->whereStructure($this->eStructure)->count();

		$response = $this->createSaleByApi(['productsList' => [$this->getItem(['nature' => NULL])]]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Item::nature.check', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(in_array('Item::createCollectionError', array_column($response['body'], 'code')));

		// Rien n'a été écrit : la vente ne survit pas à ses lignes
		$this->assertEquals($before, Sale::model()->whereStructure($this->eStructure)->count());

	}

	/** Un produit d'une autre structure n'existe pas pour ce jeton. */
	public function testCreateRejectsUnknownProduct(): void {

		$response = $this->createSaleByApi(['productsList' => [
			$this->getItem(['product' => 999999999, 'nature' => Item::GOOD, 'name' => NULL])
		]]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Item::product.loaded', $response['body'][0]['code'] ?? NULL);

	}

	/** Une seule ligne fautive suffit, et les lignes valides du même lot ne sont pas créées. */
	public function testCreateRejectsSecondItem(): void {

		$response = $this->createSaleByApi(['productsList' => [
			$this->getItem(),
			$this->getItem(['nature' => NULL, 'name' => 'TEST API ligne fautive'])
		]]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Item::nature.check', $response['body'][0]['code'] ?? NULL);

	}

	/** La vente est désignée par l'URL : elle est chargée et filtrée par structure comme partout ailleurs. */
	public function testAddProductsRejectsUnknownSale(): void {

		$response = $this->callApi('PATCH', 'sale/{id}/addProducts', body: [
			'productsList' => []
		], get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	/** Une liste vide ne crée rien : c'est un appel sans objet, pas un succès silencieux. */
	public function testAddProductsRejectsEmptyList(): void {

		$eCustomer = $this->getCustomerPlain();

		$create = $this->callApi('POST', 'sale', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => date('Y-m-d'),
			'shipping' => NULL,
			'preparationStatus' => Sale::DRAFT,
			'productsList' => []
		]);

		$response = $this->callApi('PATCH', 'sale/{id}/addProducts', body: [
			'productsList' => []
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Item::createEmpty', $response['body'][0]['code'] ?? NULL);

	}

	/** Les lignes s'ajoutent à celles déjà présentes, elles ne les remplacent pas. */
	public function testAddProductsAccumulates(): void {

		$create = $this->createSaleByApi(['productsList' => [$this->getItem()]]);

		$this->assertEquals(201, $create['status']);

		$add = $this->callApi('PATCH', 'sale/{id}/addProducts', body: [
			'productsList' => $this->getProductsList()
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $add['status']);
		$this->assertEquals(3, $add['body']['itemsCount']);

		// 10 € posés à la création, puis 16 € ajoutés
		$this->assertEquals(26.0, $add['body']['priceIncludingVat']);

	}

	/** Une vente livrée est fermée aux ajouts, cf Sale::acceptCreateItems(). */
	public function testAddProductsRejectsDeliveredSale(): void {

		$create = $this->createSaleByApi(['preparationStatus' => Sale::DELIVERED]);

		$this->assertEquals(201, $create['status']);

		$add = $this->callApi('PATCH', 'sale/{id}/addProducts', body: [
			'productsList' => [$this->getItem()]
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(412, $add['status']);
		$this->assertEquals('accept_create_items', $add['body'][0]['code'] ?? NULL);

	}

	/** Un lot est indivisible : une ligne refusée n'en laisse passer aucune. */
	public function testAddProductsRejectsInvalidItem(): void {

		$create = $this->createSaleByApi();

		$add = $this->callApi('PATCH', 'sale/{id}/addProducts', body: [
			'productsList' => [
				$this->getItem(),
				$this->getItem(['nature' => NULL])
			]
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $add['status']);
		$this->assertEquals('Item::nature.check', $add['body'][0]['code'] ?? NULL);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(0, $read['body']['itemsCount']);

	}

	public function testListFiltersByCustomer(): void {

		$customer = $this->createCustomer();

		$this->createSaleByApi(['customer' => $customer]);
		$this->createSaleByApi(['customer' => $customer]);

		$response = $this->callApi('GET', 'saleList', get: ['customer' => $customer, 'limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(2, $response['body']['count']);

		foreach($response['body']['list'] as $sale) {
			$this->assertEquals($customer, $sale['customer']);
		}

	}

	public function testListFiltersByType(): void {

		$this->createSaleByApi(['customer' => $this->createCustomer(Customer::PRO)]);

		$response = $this->callApi('GET', 'saleList', get: ['type' => Sale::PRO, 'limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0);

		foreach($response['body']['list'] as $sale) {
			$this->assertEquals(Sale::PRO, $sale['type']);
		}

	}

	public function testListFiltersByPaymentStatus(): void {

		$this->poseSales();

		$expected = Sale::model()
			->whereStructure($this->eStructure)
			->whereProfile(Sale::SALE)
			->wherePaymentStatus(Sale::PAID)
			->count();

		$this->assertTrue($expected > 0);

		$response = $this->callApi('GET', 'saleList', get: [
			'paymentStatus' => Sale::PAID,
			'limit' => 20
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($expected, $response['body']['count']);

		foreach($response['body']['list'] as $sale) {
			$this->assertEquals(Sale::PAID, $sale['paymentStatus']);
		}

	}

	/** start est un rang, pas un numéro de page : deux fenêtres consécutives ne se recouvrent pas. */
	public function testListPaginates(): void {

		$this->poseSales();

		$first = $this->callApi('GET', 'saleList', get: ['start' => 1, 'limit' => 2]);
		$second = $this->callApi('GET', 'saleList', get: ['start' => 3, 'limit' => 2]);

		$this->assertEquals(2, count($first['body']['list']));
		$this->assertEquals($first['body']['count'], $second['body']['count']);

		$this->assertEquals([], array_intersect(
			array_column($first['body']['list'], 'id'),
			array_column($second['body']['list'], 'id')
		));

	}

	/** afterId reprend la liste juste après un id connu, le tri étant celui des id. */
	public function testListPaginatesByAfterId(): void {

		$this->poseSales();

		$all = $this->callApi('GET', 'saleList', get: ['limit' => 3]);

		$ids = array_column($all['body']['list'], 'id');

		$this->assertEquals(3, count($ids));

		$after = $this->callApi('GET', 'saleList', get: ['afterId' => $ids[0], 'limit' => 2]);

		$this->assertEquals($ids[1], $after['body']['list'][0]['id'] ?? NULL);
		$this->assertEquals($ids[2], $after['body']['list'][1]['id'] ?? NULL);

	}

	public function testListFiltersByIds(): void {

		$first = $this->createSaleByApi();
		$second = $this->createSaleByApi();

		$response = $this->callApi('GET', 'saleList', get: [
			'ids' => [$first['body']['id'], $second['body']['id']]
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(2, $response['body']['count']);

	}

	/** limit à zéro rend le décompte sans la moindre ligne : de quoi sonder une liste. */
	public function testListWithZeroLimit(): void {

		$this->poseSales();

		$response = $this->callApi('GET', 'saleList', get: ['limit' => 0]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0);
		$this->assertEquals(0, count($response['body']['list']));

	}

	/** Une valeur hors de l'énumération est arrêtée par le validateur de la route. */
	public function testListRejectsInvalidFilter(): void {

		$response = $this->callApi('GET', 'saleList', get: ['preparationStatus' => 'inconnu']);

		$this->assertEquals(400, $response['status']);

	}

	/** Une vente d'une autre structure n'existe pas pour ce jeton. */
	public function testReadRejectsOtherStructureSale(): void {

		$eSale = $this->createSaleOther();

		$this->assertEquals(Sale::SALE, $eSale['profile']);

		$response = $this->callApi('GET', 'sale/{id}', get: ['id' => $eSale['id']]);

		$this->assertEquals(404, $response['status']);

	}

	/**
	 * Le profil n'est plus un filtre : il ne pouvait que contredire celui de la ressource et rendre une
	 * liste vide sans rien signaler. Un argument non déclaré est ignoré par la route, pas refusé : la
	 * liste reste donc celle des ventes ordinaires quoi qu'on demande.
	 */
	public function testListIgnoresProfileFilter(): void {

		$this->poseSales();
		$this->poseMarket();

		$response = $this->callApi('GET', 'saleList', get: ['profile' => Sale::MARKET, 'limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0);

		$ids = array_column($response['body']['list'], 'id');

		$this->assertEquals(0, Sale::model()->whereId('IN', $ids)->whereProfile(Sale::MARKET)->count());

	}

	/**
	 * Ce qu'une vente laisse modifier suit son avancement : commentaire, date, remise, frais de port et
	 * adresse, chacun sous sa propre garde (SaleLib::getPropertiesUpdate()).
	 */
	public function testUpdate(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$id = $create['body']['id'];

		$update = $this->callApi('PUT', 'sale/{id}', body: [
			'properties' => ['comment', 'deliveredAt'],
			'comment' => 'TEST API commentaire',
			'deliveredAt' => date('Y-m-d', strtotime('+ 3 days'))
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('TEST API commentaire', $update['body']['comment'] ?? NULL);
		$this->assertEquals(date('Y-m-d', strtotime('+ 3 days')), $update['body']['deliveredAt'] ?? NULL);

	}

	/** La remise commerciale se corrige après coup, et le total suit. */
	public function testUpdateDiscount(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$this->assertEquals(16.0, $create['body']['priceIncludingVat']);

		$update = $this->callApi('PUT', 'sale/{id}', body: [
			'properties' => ['discountPercent'],
			'discountPercent' => 25
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(25, $update['body']['discountPercent'] ?? NULL);
		$this->assertEquals(12.0, $update['body']['priceIncludingVat']);

	}

	/** Les frais de port et leur TVA se règlent tant que la livraison est ouverte. */
	public function testUpdateShipping(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$update = $this->callApi('PUT', 'sale/{id}', body: [
			'properties' => ['shipping'],
			'shipping' => 5.0
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(5.0, $update['body']['shipping']);
		$this->assertEquals(21.0, $update['body']['priceIncludingVat']);

	}

	/**
	 * Changer le client ne se fait pas par PUT : c'est SaleLib::updateCustomer() qui le reporte sur les
	 * lignes de la vente, comme l'écran web (sale.p.php, doUpdateCustomer). Ce report est vérifié en
	 * base, la ressource ne le montrant pas — une ligne ne rend pas son client.
	 */
	public function testUpdateCustomer(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$id = $create['body']['id'];
		$customer = $this->createCustomer();

		$response = $this->callApi('PATCH', 'sale/{id}/customer', body: ['customer' => $customer], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($customer, $response['body']['customer'] ?? NULL);
		$this->assertEquals(2, count($response['body']['items'] ?? []));

		$cItem = Item::model()
			->select(['customer'])
			->whereSale($id)
			->getCollection();

		$this->assertEquals(2, $cItem->count());

		foreach($cItem as $eItem) {
			$this->assertEquals($customer, $eItem['customer']['id']);
		}

	}

	/**
	 * La remise du nouveau client ne s'applique pas rétroactivement : SaleLib::updateCustomer() ne la
	 * reprend que sur une vente de caisse sans remise, et celle-ci n'en est pas une. Le total ne bouge
	 * donc pas — c'est aussi ce que fait le web.
	 */
	public function testUpdateCustomerKeepsDiscount(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$this->assertEquals(16.0, $create['body']['priceIncludingVat']);

		$response = $this->callApi('PATCH', 'sale/{id}/customer', body: [
			'customer' => $this->createCustomer(Customer::PRIVATE, 20)
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(0, $response['body']['discountPercent']);
		$this->assertEquals(16.0, $response['body']['priceIncludingVat']);

	}

	/** Le client d'une vente reste un client de la structure, actif : 'customer.check' s'en charge. */
	public function testUpdateCustomerRejectsUnknownCustomer(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$response = $this->callApi('PATCH', 'sale/{id}/customer', body: [
			'customer' => 0
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::customer.required', $response['body'][0]['code'] ?? NULL);

	}

	/** Un corps vide ne vaut pas « pas de client » : une vente ordinaire en a toujours un. */
	public function testUpdateCustomerRejectsMissingCustomer(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$response = $this->callApi('PATCH', 'sale/{id}/customer', body: [], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_customer', $response['body'][0]['code'] ?? NULL);

	}

	/** L'avancement d'une vente suit ses transitions, chacune gardée par sa règle. */
	public function testStatusTransitions(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$id = $create['body']['id'];

		$this->assertEquals(Sale::DRAFT, $create['body']['preparationStatus']);

		foreach([
			'confirm' => Sale::CONFIRMED,
			'prepare' => Sale::PREPARED,
			'deliver' => Sale::DELIVERED
		] as $action => $status) {

			$response = $this->callApi('PATCH', 'sale/{id}/'.$action, get: ['id' => $id]);

			$this->assertEquals(200, $response['status']);
			$this->assertEquals($status, $response['body']['preparationStatus'] ?? NULL);

		}

		// L'historique garde la trace de chaque passage
		$events = array_column($this->callApi('GET', 'sale/{id}', get: ['id' => $id])['body']['events'], 'event');

		foreach(['sale-confirmed', 'sale-prepared', 'sale-delivered'] as $event) {
			$this->assertTrue(in_array($event, $events));
		}

	}

	/** Une vente livrée ne se prépare plus : la garde du produit vaut ici comme à l'écran. */
	public function testStatusRejectsInvalidTransition(): void {

		$create = $this->createSaleByApi([
			'preparationStatus' => Sale::DELIVERED,
			'productsList' => $this->getProductsList()
		]);

		$response = $this->callApi('PATCH', 'sale/{id}/prepare', get: ['id' => $create['body']['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_status', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une vente confirmée s'annule ; une vente encore en brouillon ne s'annule pas, elle se supprime —
	 * Sale::acceptStatusCanceled() ne retient pas le brouillon.
	 */
	public function testStatusCancel(): void {

		$create = $this->createSaleByApi([
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$response = $this->callApi('PATCH', 'sale/{id}/cancel', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(Sale::CANCELED, $response['body']['preparationStatus'] ?? NULL);

		$draft = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$refused = $this->callApi('PATCH', 'sale/{id}/cancel', get: ['id' => $draft['body']['id']]);

		$this->assertEquals(412, $refused['status']);
		$this->assertEquals('accept_status', $refused['body'][0]['code'] ?? NULL);

	}

	/**
	 * Les règlements se remplacent en bloc : le corps porte l'état voulu, ce qui n'y figure plus est
	 * supprimé — c'est le geste de l'écran des règlements (PaymentTransactionLib::replaceCollection()).
	 */
	public function testUpdatePayments(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$id = $create['body']['id'];
		$total = $create['body']['priceIncludingVat'];

		// getForManualPayment() et non getForPayment() : le règlement en ligne ne se poste plus,
		// et il ressort premier sur une structure dont la carte bancaire hors ligne est désactivée
		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new Customer())->first();

		$this->assertTrue($eMethod !== NULL and $eMethod->notEmpty());

		$response = $this->callApi('PATCH', 'sale/{id}/payments', body: [
			'payments' => [
				[
					'method' => $eMethod['id'],
					'status' => \payment\Payment::PAID,
					'amountIncludingVat' => $total,
					'paidAt' => date('Y-m-d')
				]
			]
		], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, count($response['body']['payments'] ?? []));
		$this->assertEquals($total, $response['body']['payments'][0]['amountIncludingVat']);
		$this->assertEquals(Sale::PAID, $response['body']['paymentStatus'] ?? NULL);

		// Renvoyer une liste vide retire les règlements : le corps est l'état complet
		$empty = $this->callApi('PATCH', 'sale/{id}/payments', body: ['payments' => []], get: ['id' => $id]);

		$this->assertEquals(200, $empty['status']);
		$this->assertEquals(0, count($empty['body']['payments'] ?? []));

	}

	/** Un règlement daté du futur n'a pas eu lieu. */
	public function testUpdatePaymentsRejectsFuturePaidAt(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		// getForManualPayment() et non getForPayment() : le règlement en ligne ne se poste plus,
		// et il ressort premier sur une structure dont la carte bancaire hors ligne est désactivée
		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new Customer())->first();

		$response = $this->callApi('PATCH', 'sale/{id}/payments', body: [
			'payments' => [
				[
					'method' => $eMethod['id'],
					'status' => \payment\Payment::PAID,
					'amountIncludingVat' => 5.0,
					'paidAt' => date('Y-m-d', strtotime('+ 10 days'))
				]
			]
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Payment::future', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * « Jamais réglée » n'est pas l'absence de règlement mais une décision : la vente ne sera pas
	 * encaissée. sale/{id}/payments ne peut pas y mener, d'où la route (PaymentTransactionLib::updateNeverPaid()).
	 */
	public function testNeverPaid(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		// Une vente neuve n'a pas de statut de règlement : il n'apparaît qu'au premier règlement posé
		$this->assertEquals(NULL, $create['body']['paymentStatus']);

		$response = $this->callApi('PATCH', 'sale/{id}/neverPaid', body: [], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(Sale::NEVER_PAID, $response['body']['paymentStatus'] ?? NULL);
		$this->assertEquals(NULL, $response['body']['paymentAmount']);

	}

	/** Les règlements en attente sont effacés au passage : plus rien n'est attendu sur cette vente. */
	public function testNeverPaidRemovesPendingPayments(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$id = $create['body']['id'];

		// getForManualPayment() et non getForPayment() : le règlement en ligne ne se poste plus,
		// et il ressort premier sur une structure dont la carte bancaire hors ligne est désactivée
		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new Customer())->first();

		$payments = $this->callApi('PATCH', 'sale/{id}/payments', body: [
			'payments' => [
				[
					'method' => $eMethod['id'],
					'status' => \payment\Payment::NOT_PAID,
					'amountIncludingVat' => $create['body']['priceIncludingVat'],
					'paidAt' => NULL
				]
			]
		], get: ['id' => $id]);

		$this->assertEquals(200, $payments['status']);
		$this->assertEquals(1, count($payments['body']['payments'] ?? []));

		$response = $this->callApi('PATCH', 'sale/{id}/neverPaid', body: [], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(Sale::NEVER_PAID, $response['body']['paymentStatus'] ?? NULL);
		$this->assertEquals(0, count($response['body']['payments'] ?? []));

	}

	/**
	 * Une vente déjà encaissée ne se déclare pas jamais réglée : il faudrait d'abord retirer le
	 * règlement (Sale::acceptReplacePayment(), qui écarte PAID, PARTIAL_PAID et OVERPAID).
	 */
	public function testNeverPaidRejectsPaidSale(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$id = $create['body']['id'];

		// getForManualPayment() et non getForPayment() : le règlement en ligne ne se poste plus,
		// et il ressort premier sur une structure dont la carte bancaire hors ligne est désactivée
		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new Customer())->first();

		$this->callApi('PATCH', 'sale/{id}/payments', body: [
			'payments' => [
				[
					'method' => $eMethod['id'],
					'status' => \payment\Payment::PAID,
					'amountIncludingVat' => $create['body']['priceIncludingVat'],
					'paidAt' => date('Y-m-d')
				]
			]
		], get: ['id' => $id]);

		$response = $this->callApi('PATCH', 'sale/{id}/neverPaid', body: [], get: ['id' => $id]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_never_paid', $response['body'][0]['code'] ?? NULL);

	}

	/** Le statut ne se repose pas sur lui-même : la garde exclut une vente déjà classée ainsi. */
	public function testNeverPaidRejectsTwice(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$id = $create['body']['id'];

		$this->assertEquals(200, $this->callApi('PATCH', 'sale/{id}/neverPaid', body: [], get: ['id' => $id])['status']);

		$response = $this->callApi('PATCH', 'sale/{id}/neverPaid', body: [], get: ['id' => $id]);

		$this->assertEquals(412, $response['status']);

	}

	/**
	 * Le bon de livraison se génère sur une vente confirmée, et l'appel rend l'URL du document sur le
	 * site : l'API ne sert que du JSON, le PDF se télécharge par le web.
	 */
	public function testGenerateDeliveryNote(): void {

		// Le client est professionnel : la structure du décor est configurée documentTarget = pro,
		// et Sale::acceptDocumentTarget() refuserait les documents sur une vente à un particulier.
		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$id = $create['body']['id'];

		$response = $this->callApi('PATCH', 'sale/{id}/deliveryNote', body: [], get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(Pdf::DELIVERY_NOTE, $response['body']['type'] ?? NULL);
		$this->assertTrue(str_starts_with($response['body']['url'] ?? '', \Lime::getUrl().'/pdf/'));

		// Le document existe bien, rattaché à la vente
		$ePdf = Pdf::model()
			->select(['sale', 'type'])
			->whereId($response['body']['id'])
			->get();

		$this->assertEquals($id, $ePdf['sale']['id']);

	}

	/** Une vente en brouillon n'a pas de bon de livraison : rien n'est encore engagé. */
	public function testGenerateDeliveryNoteRejectsDraft(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO),
			'productsList' => $this->getProductsList()
		]);

		$response = $this->callApi('PATCH', 'sale/{id}/deliveryNote', body: [], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::generateDeliveryNote', $response['body'][0]['code'] ?? NULL);

	}

	/** La configuration de la structure commande : ici, seuls les professionnels reçoivent des documents. */
	public function testGenerateDeliveryNoteRejectsPrivateCustomer(): void {

		$create = $this->createSaleByApi([
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$response = $this->callApi('PATCH', 'sale/{id}/deliveryNote', body: [], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Structure::disabled', $response['body'][0]['code'] ?? NULL);

	}

	/** Une vente sans ligne ne produit pas de document. */
	public function testGenerateDeliveryNoteRejectsEmptySale(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => []
		]);

		$response = $this->callApi('PATCH', 'sale/{id}/deliveryNote', body: [], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Pdf::emptySale', $response['body'][0]['code'] ?? NULL);

	}

	/** Le bon de commande précède l'engagement : il se produit tant que la vente n'est pas préparée. */
	public function testGenerateOrderForm(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$response = $this->callApi('PATCH', 'sale/{id}/orderForm', body: [], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(Pdf::ORDER_FORM, $response['body']['type'] ?? NULL);
		$this->assertTrue(str_starts_with($response['body']['url'] ?? '', \Lime::getUrl().'/pdf/'));

	}

	/** Une vente livrée n'a plus de bon de commande : Sale::acceptGenerateOrderForm() s'arrête à confirmée. */
	public function testGenerateOrderFormRejectsDelivered(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$id = $create['body']['id'];

		$this->callApi('PATCH', 'sale/{id}/deliver', get: ['id' => $id]);

		$response = $this->callApi('PATCH', 'sale/{id}/orderForm', body: [], get: ['id' => $id]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Sale::generateOrderForm', $response['body'][0]['code'] ?? NULL);

	}

	/** Le document part au client, et une seule fois : le renvoyer suppose d'en produire une version neuve. */
	public function testSendDeliveryNote(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO, override: ['email' => 'test-api-'.uniqid().'@example.org']),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$id = $create['body']['id'];

		$generate = $this->callApi('PATCH', 'sale/{id}/deliveryNote', body: [], get: ['id' => $id]);

		$this->assertEquals(200, $generate['status']);

		$send = $this->callApi('PATCH', 'sale/{id}/sendDeliveryNote', body: [], get: ['id' => $id]);

		$this->assertEquals(200, $send['status']);

		$ePdf = Pdf::model()
			->select(['emailedAt'])
			->whereId($generate['body']['id'])
			->get();

		$this->assertTrue($ePdf['emailedAt'] !== NULL);

		// Le renvoi échoue sur 'fileEmpty' et non 'fileAlreadySent' : sendEmailBySale() cherche parmi les
		// documents jamais envoyés (whereEmailedAt(NULL)), et n'en trouve donc plus aucun.
		$again = $this->callApi('PATCH', 'sale/{id}/sendDeliveryNote', body: [], get: ['id' => $id]);

		$this->assertEquals(400, $again['status']);
		$this->assertEquals('Pdf::fileEmpty', $again['body'][0]['code'] ?? NULL);

	}

	/** Le document généré se télécharge sous la clé, sans session sur le site. */
	public function testDownloadDeliveryNote(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$id = $create['body']['id'];

		$generate = $this->callApi('PATCH', 'sale/{id}/deliveryNote', body: [], get: ['id' => $id]);

		$this->assertEquals(200, $generate['status']);

		$response = $this->callApi('GET', 'sale/{id}/deliveryNote', get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(str_starts_with($response['body'] ?? '', '%PDF'));

	}

	/** Le bon de commande garde ses versions : le téléchargement rend la dernière. */
	public function testDownloadOrderFormLastVersion(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$id = $create['body']['id'];

		$this->callApi('PATCH', 'sale/{id}/orderForm', body: [], get: ['id' => $id]);
		$generate = $this->callApi('PATCH', 'sale/{id}/orderForm', body: [], get: ['id' => $id]);

		$this->assertEquals(200, $generate['status']);

		$response = $this->callApi('GET', 'sale/{id}/orderForm', get: ['id' => $id]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(PdfLib::getContent(new Pdf(['id' => $generate['body']['id']])), $response['body']);

	}

	/** Rien n'a été généré : la vente n'a pas de document à rendre. */
	public function testDownloadDeliveryNoteRequiresDocument(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$response = $this->callApi('GET', 'sale/{id}/deliveryNote', get: ['id' => $create['body']['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('no_document', $response['body'][0]['code'] ?? NULL);

	}

	/** Le bon de commande s'envoie par la même mécanique, avec ses propres gabarits d'email. */
	public function testSendOrderForm(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO, override: ['email' => 'test-api-'.uniqid().'@example.org']),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$id = $create['body']['id'];

		$generate = $this->callApi('PATCH', 'sale/{id}/orderForm', body: [], get: ['id' => $id]);

		$this->assertEquals(200, $generate['status']);

		$send = $this->callApi('PATCH', 'sale/{id}/sendOrderForm', body: [], get: ['id' => $id]);

		$this->assertEquals(200, $send['status']);

		$ePdf = Pdf::model()
			->select(['emailedAt', 'type'])
			->whereId($generate['body']['id'])
			->get();

		$this->assertEquals(Pdf::ORDER_FORM, $ePdf['type']);
		$this->assertTrue($ePdf['emailedAt'] !== NULL);

	}

	/** Rien à envoyer tant que rien n'a été produit. */
	public function testSendDeliveryNoteRejectsMissingDocument(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO, override: ['email' => 'test-api-'.uniqid().'@example.org']),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$response = $this->callApi('PATCH', 'sale/{id}/sendDeliveryNote', body: [], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Pdf::fileEmpty', $response['body'][0]['code'] ?? NULL);

	}

	/** Sans adresse chez le client, l'envoi échoue plutôt que de partir dans le vide. */
	public function testSendDeliveryNoteRejectsCustomerWithoutEmail(): void {

		$create = $this->createSaleByApi([
			'customer' => $this->createCustomer(Customer::PRO),
			'preparationStatus' => Sale::CONFIRMED,
			'productsList' => $this->getProductsList()
		]);

		$id = $create['body']['id'];

		$this->callApi('PATCH', 'sale/{id}/deliveryNote', body: [], get: ['id' => $id]);

		$response = $this->callApi('PATCH', 'sale/{id}/sendDeliveryNote', body: [], get: ['id' => $id]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Pdf::noCustomerEmail', $response['body'][0]['code'] ?? NULL);

	}

	/** Une vente non avancée se supprime, avec ses lignes. */
	public function testDelete(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$id = $create['body']['id'];
		$item = $create['body']['items'][0]['id'];

		$delete = $this->callApi('DELETE', 'sale/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$reread = $this->callApi('GET', 'sale/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $reread['status']);

		$rereadItem = $this->callApi('GET', 'saleItem/{id}', get: ['id' => $item]);

		$this->assertEquals(404, $rereadItem['status']);

	}

	/** Une vente livrée ne se supprime plus, comme le bouton disparaît du web. */
	public function testDeleteDelivered(): void {

		$create = $this->createSaleByApi(['productsList' => $this->getProductsList()]);

		$id = $create['body']['id'];

		$this->callApi('PATCH', 'sale/{id}/confirm', get: ['id' => $id]);
		$this->callApi('PATCH', 'sale/{id}/deliver', get: ['id' => $id]);

		$delete = $this->callApi('DELETE', 'sale/{id}', get: ['id' => $id]);

		$this->assertEquals(412, $delete['status']);
		$this->assertEquals('accept_delete', $delete['body'][0]['code'] ?? NULL);

		$reread = $this->callApi('GET', 'sale/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $reread['status']);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'sale/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
