<?php
namespace selling;

/**
 * Test bout-en-bout de la saisie en caisse : ouvrir un panier (api/MarketSale_0_1beta.a.php) puis y
 * poser des lignes reprises des articles du marché (api/MarketSaleItem_0_1beta.a.php).
 *
 * Le marché était déjà fabriqué par le fichier, mais il l'installait chez un point de vente et sur un
 * catalogue empruntés à la copie de production : le premier client collectif actif venu, et le
 * catalogue de particuliers portant le plus d'offres. Un catalogue vidé de ses offres, un point de
 * vente désactivé, et la caisse n'avait plus rien à vendre, sans que rien n'ait bougé dans l'API. Le
 * décor du catalogue (`\catalog\CatalogFixtureTest`) fournit désormais les deux, posés dans la
 * transaction de la méthode.
 *
 * Lancement : dev/test package=selling file=MarketSaleApi
 */
class MarketSaleApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Le marché ouvert du test en cours, remis à zéro à chaque méthode par setUp(). */
	private ?int $marketSelling = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->marketSelling = NULL;

	}

	/** Un marché se tient chez un point de vente : `Customer::acceptMarket()` exige `isCollective()`. */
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
	 * Le marché ouvert où tout ce test encaisse. Il est fabriqué, et non cherché en base : un marché
	 * n'est SELLING que le temps d'une journée de caisse, et une copie de la production prise un autre
	 * jour n'en porte aucun. La transaction de setUp() l'emporte en sortie de test.
	 */
	private function getMarketSelling(): Sale {

		if($this->marketSelling === NULL) {

			$this->marketSelling = $this->createMarketFromCatalog(Sale::CONFIRMED);

			$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $this->marketSelling]);

			$this->assertEquals(200, $open['status']);

		}

		return Sale::model()
			->select(['id'])
			->whereId($this->marketSelling)
			->get();

	}

	/** Les articles proposés par le marché ouvert, ceux que le caissier a sous les yeux. */
	private function getMarketItems(int $market): array {

		$read = $this->callApi('GET', 'market/{id}', get: ['id' => $market]);

		$this->assertEquals(200, $read['status']);
		$this->assertTrue(count($read['body']['items']) > 0);

		return $read['body']['items'];

	}

	private function createMarketSale(): int {

		$create = $this->callApi('POST', 'marketSale', body: ['market' => $this->getMarketSelling()['id']]);

		$this->assertEquals(201, $create['status']);

		return $create['body']['id'];

	}

	/** Un panier naît vide et anonyme : rien n'est à fournir hors le marché où il s'ouvre. */
	public function testCreateSale(): void {

		$eMarket = $this->getMarketSelling();

		$this->assertTrue($eMarket->notEmpty());

		$create = $this->callApi('POST', 'marketSale', body: ['market' => $eMarket['id']]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($eMarket['id'], $create['body']['market'] ?? NULL);
		$this->assertEquals(Sale::DRAFT, $create['body']['preparationStatus'] ?? NULL);
		$this->assertEquals(NULL, $create['body']['customer']);
		$this->assertEquals(0, $create['body']['itemsCount']);

		$read = $this->callApi('GET', 'marketSale/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $read['status']);

	}

	public function testCreateSaleRejectsMissingMarket(): void {

		$response = $this->callApi('POST', 'marketSale', body: []);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_market', $response['body'][0]['code'] ?? NULL);

	}

	public function testCreateSaleRejectsUnknownMarket(): void {

		$response = $this->callApi('POST', 'marketSale', body: ['market' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_market', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * La référence publie le corps de POST marketSale, fermé : un champ que la vente relue rend sans que ce corps
	 * le porte est refusé avant toute écriture, et non ignoré derrière un 201.
	 */
	public function testCreateSaleRefusesReadOnly(): void {

		$eMarket = $this->getMarketSelling();
		$count = Sale::model()->whereMarketParent($eMarket)->count();

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eMarket['id'], 'itemsCount' => 3]);

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals('property_not_written', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals($count, Sale::model()->whereMarketParent($eMarket)->count(), 'aucune vente n\'est créée');

	}

	/** On n'encaisse que sur un marché ouvert : celui-ci est confirmé, donc prêt mais pas encore ouvert. */
	public function testCreateSaleRejectsMarketNotSelling(): void {

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $this->createMarketFromCatalog(Sale::CONFIRMED)]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('market_not_selling', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une ligne reprend l'article du marché : le caissier ne saisit qu'une quantité, le nom et le prix
	 * viennent de l'étal (Item::fillFromItem()).
	 */
	public function testCreateItem(): void {

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		$item = $this->getMarketItems($market)[0];

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => 2,
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($item['id'], $create['body']['parent'] ?? NULL);
		$this->assertEquals($item['name'], $create['body']['name'] ?? NULL);
		$this->assertEquals(2.0, $create['body']['number']);
		$this->assertEquals(round($item['unitPrice'] * 2, 2), $create['body']['price']);

		// La vente est recalculée
		$read = $this->callApi('GET', 'marketSale/{id}', get: ['id' => $sale]);

		$this->assertEquals(1, $read['body']['itemsCount']);
		$this->assertEquals(round($item['unitPrice'] * 2, 2), $read['body']['priceIncludingVat']);

	}

	/** Le panier se remplit ligne à ligne, et la vente suit. */
	public function testCreateItemCollection(): void {

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		$items = array_slice($this->getMarketItems($market), 0, 3);

		$total = 0;

		foreach($items as $item) {

			$create = $this->callApi('POST', 'marketSaleItem', body: [
				'sale' => $sale,
				'parent' => $item['id'],
				'locked' => Item::PRICE,
				'number' => 1,
				'unitPrice' => $item['unitPrice'],
				'unitPriceInitial' => NULL,
				'price' => NULL,
				'packaging' => NULL
			]);

			$this->assertEquals(201, $create['status']);

			$total = round($total + $item['unitPrice'], 2);

		}

		$read = $this->callApi('GET', 'marketSale/{id}', get: ['id' => $sale]);

		$this->assertEquals(3, $read['body']['itemsCount']);
		$this->assertEquals($total, $read['body']['priceIncludingVat']);

	}

	/**
	 * Une quantité nulle s'enregistre : le formulaire web n'écarte que les champs laissés vides, et la
	 * base porte bien des lignes de caisse à zéro.
	 */
	public function testCreateItemAcceptsZeroNumber(): void {

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		$item = $this->getMarketItems($market)[0];

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => 0,
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(0.0, $create['body']['number']);
		$this->assertEquals(0.0, $create['body']['price']);

	}

	/** Sans quantité, il n'y a pas de ligne : c'est DELETE qui retire un article du panier. */
	public function testCreateItemRejectsMissingNumber(): void {

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		$item = $this->getMarketItems($market)[0];

		$response = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => NULL,
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Item::number.empty', $response['body'][0]['code'] ?? NULL);

	}

	/** Un article qui n'est pas proposé par ce marché n'a rien à faire dans le panier. */
	public function testCreateItemRejectsForeignParent(): void {

		$sale = $this->createMarketSale();

		// L'article d'une vente ordinaire, posée pour lui : c'est un article de la structure, mais pas un
		// de ceux que ce marché propose, et c'est exactement ce que la ressource doit refuser.
		$eItem = $this->createItem($this->createSale(), $this->getProduct())->first();

		$response = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $eItem['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_parent', $response['body'][0]['code'] ?? NULL);

	}

	public function testCreateItemRejectsMissingSale(): void {

		$response = $this->callApi('POST', 'marketSaleItem', body: ['parent' => 1, 'number' => 1]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_sale', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Corriger une quantité, c'est reposter l'article : sa ligne cède la place à la nouvelle, comme
	 * ItemLib::updateSaleCollection() le fait côté web. Le panier ne garde donc qu'une ligne.
	 */
	public function testCreateItemReplacesPrevious(): void {

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		$item = $this->getMarketItems($market)[0];

		$post = fn(float $number) => $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => $number,
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$first = $post(1);

		$this->assertEquals(201, $first['status']);

		$second = $post(4);

		$this->assertEquals(201, $second['status']);
		$this->assertEquals(4.0, $second['body']['number']);
		$this->assertEquals(round($item['unitPrice'] * 4, 2), $second['body']['price']);

		$read = $this->callApi('GET', 'marketSale/{id}', get: ['id' => $sale]);

		$this->assertEquals(1, $read['body']['itemsCount']);
		$this->assertEquals(round($item['unitPrice'] * 4, 2), $read['body']['priceIncludingVat']);

		// La première ligne n'existe plus
		$this->assertEquals(404, $this->callApi('GET', 'marketSaleItem/{id}', get: ['id' => $first['body']['id']])['status']);

	}

	/**
	 * Qui ne vend pas reçoit le refus de son droit avant que la ligne précédente du même article ne cède la place :
	 * `load()` la supprime hors de la transaction de la création, et `ModuleApi` ne jugerait la création qu'après
	 * lui. Aucun appel de bout en bout n'atteint ce refus, `authorized()` ne servant le jeton de la caisse qu'à qui
	 * vend : le cas lit la route comme `ApiRoute::run()` avant le callback, sous un jeton qui n'est pas une clé, pour
	 * la personne du planning de F1, que son rôle ne laisse pas vendre.
	 */
	public function testRefusedItemKeepsPrevious(): void {

		$eUser = \user\UserLib::getByEmail('decor.f1.planning@example.org');

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte decor.f1.planning@example.org de F1') === FALSE) {
			return;
		}

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		$item = $this->getMarketItems($market)[0];

		$body = [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		];

		$first = $this->callApi('POST', 'marketSaleItem', body: $body);

		$this->assertEquals(201, $first['status'], 'contrôle : la clé pose la première ligne');

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());
		$routeInfo = new \ReflectionProperty(\Api::class, 'routes')->getValue()['POST']['marketSaleItem'];

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], ['commercialisation.market:read', 'commercialisation.market:write']);
		\structure\MemberLib::clearCache();

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE]),
			'user' => $eUser
		]));
		$data->eStructure = $this->eStructure;
		$data->body = $body;

		// `Api::load()` relit le corps d'une écriture sur l'entrée de la requête, comme sous `callApi()`
		\dev\ApiTestInput::set(json_encode($body));

		try {

			$this->assertFalse($this->eStructure->canWriteSelling(), 'prémisse : la personne ne vend pas pour F1');

			$code = NULL;

			try {
				new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
			} catch(\ApiException $e) {
				$code = $e->getCode();
			}

		} finally {
			\dev\ApiTestInput::restore();
			\user\ConnectionLib::unrestrict();
			\structure\MemberLib::clearCache();
			$this->setAdminOnline();
		}

		$this->assertEquals('user_not_allowed', $code, 'qui ne vend pas ne pose pas de ligne');
		$this->assertEquals(200, $this->callApi('GET', 'marketSaleItem/{id}', get: ['id' => $first['body']['id']])['status'], 'la ligne précédente reste');

	}

	/** Une ligne de caisse ne se modifie pas : Item::acceptUpdate() la refuse, comme dans le produit. */
	public function testUpdateIsNotExposed(): void {

		$update = $this->callApi('PUT', 'marketSaleItem/{id}', body: ['number' => 2], get: ['id' => 1]);

		$this->assertEquals('method_not_allowed', $update['body'][0]['code'] ?? NULL);

	}

	/** Retirer un article du panier : le geste explicite du champ qu'on vide côté web. */
	public function testDeleteItem(): void {

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		$item = $this->getMarketItems($market)[0];

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => 3,
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$delete = $this->callApi('DELETE', 'marketSaleItem/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $delete['status']);

		$read = $this->callApi('GET', 'marketSale/{id}', get: ['id' => $sale]);

		$this->assertEquals(0, $read['body']['itemsCount']);
		$this->assertEquals(NULL, $read['body']['priceIncludingVat']);

	}

	/**
	 * Une vente de marché ne perd un article qu'au brouillon. C'est l'état de la vente, donc un
	 * accept* : l'API n'interroge pas les can*, et Item::acceptWrite() admet aussi une vente confirmée.
	 */
	public function testDeleteItemRefusedOutOfDraft(): void {

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		$item = $this->getMarketItems($market)[0];

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => 3,
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		// Sans SaleLib : aucun geste du produit ne pose une vente de marché entre le brouillon et la livraison, et c'est le seul état où Item::acceptWrite() laisse passer ce que la règle du brouillon refuse
		Sale::model()->update(new Sale(['id' => $sale]), ['preparationStatus' => Sale::CONFIRMED]);

		$delete = $this->callApi('DELETE', 'marketSaleItem/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(412, $delete['status']);
		$this->assertEquals('accept_delete', $delete['body'][0]['code']);

	}

	/** Les lignes de caisse ne se lisent pas par la ressource des lignes de vente, et réciproquement. */
	public function testResourcesAreSeparated(): void {

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		$item = $this->getMarketItems($market)[0];

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$id = $create['body']['id'];

		$this->assertEquals(200, $this->callApi('GET', 'marketSaleItem/{id}', get: ['id' => $id])['status']);
		$this->assertEquals(404, $this->callApi('GET', 'saleItem/{id}', get: ['id' => $id])['status']);

		// L'article du marché, lui, n'est ni une ligne de vente ni une ligne de caisse
		$this->assertEquals(404, $this->callApi('GET', 'marketSaleItem/{id}', get: ['id' => $item['id']])['status']);

	}

	/**
	 * Les lignes d'un panier se lisent sous lui : la ressource des lignes n'expose pas de liste à plat,
	 * qui n'aurait correspondu à aucun écran.
	 */
	public function testItemsList(): void {

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		foreach(array_slice($this->getMarketItems($market), 0, 2) as $item) {

			$this->callApi('POST', 'marketSaleItem', body: [
				'sale' => $sale,
				'parent' => $item['id'],
				'locked' => Item::PRICE,
				'number' => 1,
				'unitPrice' => $item['unitPrice'],
				'unitPriceInitial' => NULL,
				'price' => NULL,
				'packaging' => NULL
			]);

		}

		$response = $this->callApi('GET', 'marketSale/{id}/itemsList', get: ['id' => $sale, 'limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(2, $response['body']['count']);
		$this->assertEquals(2, count($response['body']['list']));

		// Le cadrage est structurel : un panier inconnu ne rend pas une liste vide
		$this->assertEquals(404, $this->callApi('GET', 'marketSale/{id}/itemsList', get: ['id' => 999999999])['status']);

	}

	/** La liste à plat des lignes de caisse n'existe pas. */
	public function testItemListIsNotExposed(): void {

		$response = $this->callApi('GET', 'marketSaleItemList', get: ['limit' => 20]);

		$this->assertEquals('unknown_route', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Les modes de règlement utilisables en caisse (`payment\Method` est déjà exposé par l'API).
	 *
	 * Ils viennent du référentiel partagé (`structure IS NULL`) et de la structure : un test ne les
	 * pose pas, il constate qu'ils sont là. Ce que le cas ne peut pas poser, il le déclare.
	 */
	private function getMethods(): \Collection {
		return \payment\MethodLib::getForMarket($this->eStructure, new Customer());
	}

	private function requireMethods(int $count): bool {
		return $this->assertDecorPresent($this->getMethods()->count() >= $count, 'au moins '.$count.' modes de règlement proposés en caisse sur la structure '.static::STRUCTURE);
	}

	private function getMethod(): \payment\Method {

		$cMethod = $this->getMethods();

		$this->assertTrue($cMethod->count() > 0, 'la structure propose au moins un mode de règlement en caisse');

		return $cMethod->first();

	}

	/** Un panier rempli, prêt à encaisser. */
	private function createFilledSale(float $number = 2): array {

		$market = $this->getMarketSelling()['id'];
		$sale = $this->createMarketSale();

		$item = $this->getMarketItems($market)[0];

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => $number,
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $create['status']);

		return [$sale, round($item['unitPrice'] * $number, 2)];

	}

	/**
	 * Le cycle d'un encaissement : on pose un mode de règlement, qui solde ce qui reste dû, puis on
	 * encaisse — la vente passe à livrée et entre dans les totaux du marché.
	 */
	public function testPay(): void {

		[$sale, $total] = $this->createFilledSale();

		$eMethod = $this->getMethod();

		$this->assertTrue($eMethod->notEmpty());

		$payment = $this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eMethod['id']
		], get: ['id' => $sale]);

		$this->assertEquals(200, $payment['status']);
		$this->assertEquals(1, count($payment['body']['payments'] ?? []));
		$this->assertEquals($eMethod['id'], $payment['body']['payments'][0]['method']);
		$this->assertEquals($total, $payment['body']['payments'][0]['amountIncludingVat']);

		$eMarket = $this->getMarketSelling();

		$before = Sale::model()
			->select(['marketSales', 'priceIncludingVat'])
			->whereId($eMarket)
			->get();

		$pay = $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $sale]);

		$this->assertEquals(200, $pay['status']);
		$this->assertEquals(Sale::DELIVERED, $pay['body']['preparationStatus'] ?? NULL);
		$this->assertEquals(Sale::PAID, $pay['body']['paymentStatus'] ?? NULL);

		// Le marché agrège les ventes encaissées, et lui seul les compte
		$after = Sale::model()
			->select(['marketSales', 'priceIncludingVat'])
			->whereId($eMarket)
			->get();

		$this->assertEquals($before['marketSales'] + 1, $after['marketSales']);
		$this->assertEquals(round($before['priceIncludingVat'] + $total, 2), $after['priceIncludingVat']);

	}

	/**
	 * Un paiement mixte : chaque mode prend le montant qu'on lui donne, et le panier n'est encaissable
	 * que si leur somme fait le compte (MarketLib::hasPaymentConsistency()).
	 */
	public function testPayWithSeveralMethods(): void {

		if($this->requireMethods(2) === FALSE) {
			return;
		}

		$cMethod = $this->getMethods();

		[$sale, $total] = $this->createFilledSale(4);

		[$eFirst, $eSecond] = array_values($cMethod->getArrayCopy());

		$part = round($total / 4, 2);

		$first = $this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eFirst['id'],
			'amount' => $part
		], get: ['id' => $sale]);

		$this->assertEquals(200, $first['status']);

		// Le second mode solde le reste, sans montant à calculer soi-même
		$second = $this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eSecond['id']
		], get: ['id' => $sale]);

		$this->assertEquals(200, $second['status']);

		$amounts = array_column($second['body']['payments'], 'amountIncludingVat', 'method');

		$this->assertEquals(2, count($amounts));
		$this->assertEquals($part, $amounts[$eFirst['id']]);
		$this->assertEquals(round($total - $part, 2), $amounts[$eSecond['id']]);

		$pay = $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $sale]);

		$this->assertEquals(200, $pay['status']);
		$this->assertEquals(Sale::PAID, $pay['body']['paymentStatus'] ?? NULL);

	}

	/** Reposer un montant sur le même mode le remplace : un mode ne tient qu'une ligne de règlement. */
	public function testPaymentReplacesAmount(): void {

		[$sale, $total] = $this->createFilledSale();

		$eMethod = $this->getMethod();

		$this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eMethod['id'],
			'amount' => 1.0
		], get: ['id' => $sale]);

		$response = $this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eMethod['id'],
			'amount' => $total
		], get: ['id' => $sale]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, count($response['body']['payments']));
		$this->assertEquals($total, $response['body']['payments'][0]['amountIncludingVat']);

	}

	/** Un règlement encaissé, au TPE par exemple, ne se retouche plus : l'API suit la règle du web. */
	public function testPaymentRejectsCollectedAmount(): void {

		[$sale, $total] = $this->createFilledSale();

		$eMethod = $this->getMethod();

		$this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eMethod['id'],
			'amount' => 1.0
		], get: ['id' => $sale]);

		// L'encaissement constaté au TPE écrit ces trois propriétés (`\sumup\ReaderCheckoutLib::succeed()`)
		$eSale = SaleLib::getById($sale);

		$ePayment = \payment\PaymentTransactionLib::getAll($eSale)->first();
		$ePayment['sale'] = $eSale;
		$ePayment['status'] = \payment\Payment::PAID;
		$ePayment['paidAt'] = \Clock::date();
		$ePayment['updatable'] = FALSE;

		\payment\PaymentLib::update($ePayment, ['status', 'paidAt', 'updatable']);

		$response = $this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eMethod['id'],
			'amount' => $total
		], get: ['id' => $sale]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Payment::notUpdatable', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(1.0, \payment\PaymentTransactionLib::getAll(SaleLib::getById($sale))->first()['amountIncludingVat'], 'le montant encaissé reste');

	}

	/**
	 * Une vente payée en partie au TPE porte deux lignes du même mode, la ligne encaissée et celle du reste
	 * (`\sumup\ReaderCheckoutLib::createRemainder()`) : l'API retouche et retire la seconde, jamais la première.
	 */
	public function testPaymentTargetsTheLineStillOpen(): void {

		[$sale, $total] = $this->createFilledSale();

		$eMethod = $this->getMethod();

		$this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eMethod['id'],
			'amount' => 1.0
		], get: ['id' => $sale]);

		// L'encaissement constaté au TPE écrit ces trois propriétés (`\sumup\ReaderCheckoutLib::succeed()`)
		$eSale = SaleLib::getById($sale);

		$ePayment = \payment\PaymentTransactionLib::getAll($eSale)->first();
		$ePayment['sale'] = $eSale;
		$ePayment['status'] = \payment\Payment::PAID;
		$ePayment['paidAt'] = \Clock::date();
		$ePayment['updatable'] = FALSE;

		\payment\PaymentLib::update($ePayment, ['status', 'paidAt', 'updatable']);

		// Sans build() : la ligne du reste telle que `createRemainder()` la crée, montant calculé sous le verrou de la vente
		\payment\PaymentTransactionLib::createForTransaction(SaleLib::getById($sale), new \payment\Payment([
			'method' => $eMethod,
			'amountIncludingVat' => 2.0,
			'status' => \payment\Payment::NOT_PAID,
		]));

		$response = $this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eMethod['id'],
			'amount' => 3.0
		], get: ['id' => $sale]);

		$this->assertEquals(200, $response['status'], 'le montant se pose sur la ligne encore ouverte');
		$this->assertEquals([1.0, 3.0], array_values(\payment\PaymentTransactionLib::getAll(SaleLib::getById($sale))->getColumn('amountIncludingVat')), 'la ligne encaissée garde le sien');

		$response = $this->callApi('DELETE', 'marketSale/{id}/payment', get: [
			'id' => $sale,
			'method' => $eMethod['id']
		]);

		$this->assertEquals(200, $response['status'], 'le mode se retire');

		$cPayment = \payment\PaymentTransactionLib::getAll(SaleLib::getById($sale));

		$this->assertEquals([$ePayment['id']], $cPayment->getIds(), 'par sa ligne ouverte seulement : la ligne encaissée reste');

		$response = $this->callApi('DELETE', 'marketSale/{id}/payment', get: [
			'id' => $sale,
			'method' => $eMethod['id']
		]);

		$this->assertEquals('Payment::notUpdatable', $response['body'][0]['code'] ?? NULL, 'qui ne se retire pas');

	}

	/** Le montant passe par Payment::build() : les bornes du champ valent ici comme dans le produit. */
	public function testPaymentRejectsInvalidAmount(): void {

		[$sale] = $this->createFilledSale();

		$response = $this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $this->getMethod()['id'],
			'amount' => 9999999
		], get: ['id' => $sale]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Payment::amountIncludingVat.check', $response['body'][0]['code'] ?? NULL);

	}

	/** Un mode posé par erreur se retire. */
	public function testDeletePayment(): void {

		[$sale] = $this->createFilledSale();

		$eMethod = $this->getMethod();

		$this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eMethod['id']], get: ['id' => $sale]);

		$response = $this->callApi('DELETE', 'marketSale/{id}/payment', get: [
			'id' => $sale,
			'method' => $eMethod['id']
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(0, count($response['body']['payments'] ?? []));

	}

	public function testPaymentRejectsUnknownMethod(): void {

		[$sale] = $this->createFilledSale();

		$response = $this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => 999999999
		], get: ['id' => $sale]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_method', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Sans règlement posé, il n'y a rien à encaisser. MarketLib::doPaidMarketSale() se contente d'un
	 * Fail::log() : sans FailWatch autour, la route rendrait 200 en laissant le panier en brouillon.
	 */
	public function testPayRejectsSaleWithoutPayment(): void {

		[$sale] = $this->createFilledSale();

		// Le mode de règlement par défaut de la structure est posé à zéro par MarketLib::createFromMarket()
		\payment\PaymentTransactionLib::deleteAll(
			Sale::model()->select(Sale::getSelection())->whereId($sale)->get()
		);

		$pay = $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $sale]);

		$this->assertEquals(400, $pay['status']);
		$this->assertEquals('Market::emptyPayment', $pay['body'][0]['code'] ?? NULL);

		// Pas de relecture après ce refus : doPaidMarketSale() annule par rollBack(), qui remet le
		// compteur d'imbrication à zéro (ModuleModel::rollBack()) et emporte donc aussi la transaction
		// du test. Rien de ce qui précède n'existe plus à ce point.

	}

	/** Des règlements qui ne totalisent pas le panier ne l'encaissent pas. */
	public function testPayRejectsInconsistentPayment(): void {

		[$sale, $total] = $this->createFilledSale();

		$eSale = Sale::model()->select(Sale::getSelection())->whereId($sale)->get();

		\payment\PaymentTransactionLib::deleteAll($eSale);

		\payment\PaymentTransactionLib::createForTransaction($eSale, new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::NOT_PAID,
			'amountIncludingVat' => round($total / 2, 2)
		]));

		$pay = $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $sale]);

		$this->assertEquals(400, $pay['status']);
		$this->assertEquals('Market::inconsistencyTotal', $pay['body'][0]['code'] ?? NULL);

	}

	/** Des règlements qui dépassent le panier ne l'encaissent pas non plus, et le refus le dit. */
	public function testPayRejectsExcessPayment(): void {

		[$sale, $total] = $this->createFilledSale();

		$eSale = Sale::model()->select(Sale::getSelection())->whereId($sale)->get();

		\payment\PaymentTransactionLib::deleteAll($eSale);

		\payment\PaymentTransactionLib::createForTransaction($eSale, new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::NOT_PAID,
			'amountIncludingVat' => round($total + 5, 2)
		]));

		$pay = $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $sale]);

		$this->assertEquals(400, $pay['status']);
		$this->assertEquals('Market::inconsistencyTotalExcess', $pay['body'][0]['code'] ?? NULL);

	}

	/** Une vente déjà encaissée ne se réencaisse pas (Sale::acceptMarketSaleUpdate()). */
	public function testPayRejectsPaidSale(): void {

		[$sale] = $this->createFilledSale();

		$this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $this->getMethod()['id']], get: ['id' => $sale]);

		$this->assertEquals(200, $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $sale])['status']);

		$again = $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $sale]);

		$this->assertEquals(412, $again['status']);
		$this->assertEquals('accept_market_sale_update', $again['body'][0]['code'] ?? NULL);

	}

	/** Un panier ouvert par erreur se supprime tant qu'il n'est pas encaissé. */
	public function testDeleteSale(): void {

		$sale = $this->createMarketSale();

		$this->assertEquals(200, $this->callApi('DELETE', 'marketSale/{id}', get: ['id' => $sale])['status']);
		$this->assertEquals(404, $this->callApi('GET', 'marketSale/{id}', get: ['id' => $sale])['status']);

	}

	/** Un panier naît anonyme, mais peut recevoir un client — c'est ce que la caisse fait d'un habitué. */
	public function testUpdateCustomer(): void {

		$sale = $this->createMarketSale();
		$eCustomer = $this->getCustomer();

		$this->assertTrue($eCustomer->notEmpty());

		$update = $this->callApi('PATCH', 'marketSale/{id}/customer', body: [
			'customer' => $eCustomer['id']
		], get: ['id' => $sale]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals($eCustomer['id'], $update['body']['customer'] ?? NULL);

	}

	public function testUpdateCustomerRejectsMissingCustomer(): void {

		$update = $this->callApi('PATCH', 'marketSale/{id}/customer', body: [], get: ['id' => $this->createMarketSale()]);

		$this->assertEquals(400, $update['status']);
		$this->assertEquals('missing_customer', $update['body'][0]['code'] ?? NULL);

	}

	/**
	 * Sortir une vente de la caisse : elle devient une vente ordinaire et quitte cette ressource, sans
	 * changer d'id.
	 */
	public function testDissociate(): void {

		[$sale] = $this->createFilledSale();

		$this->callApi('PATCH', 'marketSale/{id}/customer', body: ['customer' => $this->getCustomer()['id']], get: ['id' => $sale]);

		$dissociate = $this->callApi('PATCH', 'marketSale/{id}/dissociate', get: ['id' => $sale]);

		$this->assertEquals(200, $dissociate['status']);
		$this->assertEquals($sale, $dissociate['body']['id'] ?? NULL);

		$this->assertEquals(404, $this->callApi('GET', 'marketSale/{id}', get: ['id' => $sale])['status']);

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals(Sale::DELIVERED, $read['body']['preparationStatus']);

	}

	/** Une vente anonyme sortie de la caisse ne serait réclamable à personne. */
	public function testDissociateRejectsAnonymousSale(): void {

		[$sale] = $this->createFilledSale();

		$dissociate = $this->callApi('PATCH', 'marketSale/{id}/dissociate', get: ['id' => $sale]);

		$this->assertEquals(412, $dissociate['status']);
		$this->assertEquals('missing_customer', $dissociate['body'][0]['code'] ?? NULL);

	}

	/** Une vente du décor encaissée, dont le ticket peut partir. */
	private function createPaidSale(): int {

		[$sale] = $this->createFilledSale();

		$this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $this->getMethod()['id']], get: ['id' => $sale]);
		$this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $sale]);

		return $sale;

	}

	/**
	 * Les tickets partis par e-mail pour la vente `$sale`, comptés à la trace que chaque envoi écrit juste avant l'e-mail
	 * (MarketLib::sendTicketContent()) : en dev, un e-mail vers une adresse hors de `MailSetting::$devSendOnly` ne
	 * s'enregistre pas.
	 */
	private function countTicketsSent(int $sale): int {

		$eEvent = Event::model()
			->select('id')
			->whereFqn('sale-ticket-sent')
			->get();

		return History::model()
			->whereSale($sale)
			->whereEvent($eEvent)
			->count();

	}

	/**
	 * La clé qu'un envoi pose pour se reconnaitre deux jours (MarketLib::sendTicketOnce()) : elle survit au rollback de
	 * la méthode, qui la retire donc elle-même.
	 */
	private function deleteTicketKey(int $sale, string $requestedAt): void {
		\Cache::redis()->delete('selling-market-ticket-email-'.$sale.'-'.MarketLib::TICKET_API.'-'.$requestedAt);
	}

	/** Le ticket part par email une fois la vente encaissée, et clôt le ticket au passage. */
	public function testSendTicket(): void {

		$sale = $this->createPaidSale();

		try {

			$ticket = $this->callApi('PATCH', 'marketSale/{id}/ticket', body: [
				'email' => 'test-api-'.uniqid().'@example.org',
				'requestedAt' => 1762430400000
			], get: ['id' => $sale]);

			$this->assertEquals(200, $ticket['status']);
			$this->assertTrue($ticket['body']['closed']);

		} finally {
			$this->deleteTicketKey($sale, '1762430400000');
		}

	}

	/**
	 * Le client qui n'a pas lu la réponse renvoie la même demande, au même instant : elle rend la vente sans second
	 * e-mail. Un autre instant est une autre demande, qui part en duplicata. L'instant s'écrit en nombre ou en
	 * chiffres, et la même demande se reconnait sous les deux formes. Une demande d'un poste de caisse au même instant
	 * n'en tient pas lieu : chaque chemin lit l'instant sur son horloge.
	 */
	public function testSendTicketReplayedSendsNoSecondEmail(): void {

		$sale = $this->createPaidSale();
		$email = 'test-api-'.uniqid().'@example.org';

		$deviceKey = 'selling-market-ticket-email-'.$sale.'-'.MarketLib::TICKET_DEVICE.'-1762430400000';

		try {

			// La clé qu'un poste de caisse pose pour sa demande, envoyée par doTicketEmail au même instant
			\Cache::redis()->set($deviceKey, 1, 60);

			$tickets = $this->countTicketsSent($sale);

			$first = $this->callApi('PATCH', 'marketSale/{id}/ticket', body: ['email' => $email, 'requestedAt' => 1762430400000], get: ['id' => $sale]);

			$this->assertEquals(200, $first['status']);
			$this->assertEquals($tickets + 1, $this->countTicketsSent($sale), 'la demande envoie un e-mail, sans se confondre avec celle du poste');

			$replay = $this->callApi('PATCH', 'marketSale/{id}/ticket', body: ['email' => $email, 'requestedAt' => '1762430400000'], get: ['id' => $sale]);

			$this->assertEquals(200, $replay['status'], 'le rejeu est pris');
			$this->assertEquals($sale, $replay['body']['id'], 'et rend la vente');
			$this->assertEquals($tickets + 1, $this->countTicketsSent($sale), 'sans second e-mail');

			$duplicate = $this->callApi('PATCH', 'marketSale/{id}/ticket', body: ['email' => $email, 'requestedAt' => 1762430500000], get: ['id' => $sale]);

			$this->assertEquals(200, $duplicate['status']);
			$this->assertEquals($tickets + 2, $this->countTicketsSent($sale), 'un autre instant envoie un duplicata');

		} finally {
			\Cache::redis()->delete($deviceKey);
			$this->deleteTicketKey($sale, '1762430400000');
			$this->deleteTicketKey($sale, '1762430500000');
		}

	}

	/** Sans instant, ou sous une forme qui n'en est pas un, la demande ne se reconnaitrait pas au rejeu : elle est refusée sans e-mail. */
	public function testSendTicketRejectsMissingRequestedAt(): void {

		$sale = $this->createPaidSale();

		$tickets = $this->countTicketsSent($sale);

		foreach([
			'absent' => ['email' => 'test-api-'.uniqid().'@example.org'],
			'null' => ['email' => 'test-api-'.uniqid().'@example.org', 'requestedAt' => NULL],
			'négatif' => ['email' => 'test-api-'.uniqid().'@example.org', 'requestedAt' => -1],
			'décimal' => ['email' => 'test-api-'.uniqid().'@example.org', 'requestedAt' => 1762430400000.5],
			'en texte' => ['email' => 'test-api-'.uniqid().'@example.org', 'requestedAt' => '12h05'],
		] as $case => $body) {

			$ticket = $this->callApi('PATCH', 'marketSale/{id}/ticket', body: $body, get: ['id' => $sale]);

			$this->assertEquals(400, $ticket['status'], $case);
			$this->assertEquals('invalid_requested_at', $ticket['body'][0]['code'] ?? NULL, $case);

		}

		$this->assertEquals($tickets, $this->countTicketsSent($sale), 'aucun refus n\'envoie d\'e-mail');
		$this->assertFalse(SaleLib::getById($sale)['closed'], 'ni ne ferme le ticket');

	}

	/** Pas de ticket avant l'encaissement (Sale::acceptSendTicket()). */
	public function testSendTicketRejectsUnpaidSale(): void {

		[$sale] = $this->createFilledSale();

		$ticket = $this->callApi('PATCH', 'marketSale/{id}/ticket', body: [
			'email' => 'test-api-'.uniqid().'@example.org',
			'requestedAt' => 1762430400000
		], get: ['id' => $sale]);

		$this->assertEquals(412, $ticket['status']);
		$this->assertEquals('accept_send_ticket', $ticket['body'][0]['code'] ?? NULL);

	}

	public function testSendTicketRejectsInvalidEmail(): void {

		$sale = $this->createPaidSale();

		$ticket = $this->callApi('PATCH', 'marketSale/{id}/ticket', body: ['email' => 'pas-une-adresse', 'requestedAt' => 1762430400000], get: ['id' => $sale]);

		$this->assertEquals(400, $ticket['status']);
		$this->assertEquals('Sale::ticket.email', $ticket['body'][0]['code'] ?? NULL);

	}

	/** Une remise en valeur retombe sur le total du panier. */
	public function testDiscountValue(): void {

		[$sale, $total] = $this->createFilledSale();

		$discount = $this->callApi('PATCH', 'marketSale/{id}/discount', body: [
			'discountValue' => 1.0,
			'discountPercent' => NULL
		], get: ['id' => $sale]);

		$this->assertEquals(200, $discount['status']);
		$this->assertEquals(1.0, $discount['body']['discountValue']);
		$this->assertEquals(round($total - 1.0, 2), $discount['body']['priceIncludingVat']);

	}

	/** Une remise en pourcentage aussi, et poser l'une remet l'autre à zéro. */
	public function testDiscountPercent(): void {

		[$sale, $total] = $this->createFilledSale();

		$this->callApi('PATCH', 'marketSale/{id}/discount', body: [
			'discountValue' => 1.0,
			'discountPercent' => NULL
		], get: ['id' => $sale]);

		$discount = $this->callApi('PATCH', 'marketSale/{id}/discount', body: [
			'discountValue' => NULL,
			'discountPercent' => 10
		], get: ['id' => $sale]);

		$this->assertEquals(200, $discount['status']);
		$this->assertEquals(0.0, $discount['body']['discountValue']);
		$this->assertEquals(10, $discount['body']['discountPercent']);
		$this->assertEquals(round($total * 0.9, 2), $discount['body']['priceIncludingVat']);

	}

	/**
	 * Le règlement posé suit le total dès la première remise ou le premier arrondi : sans quoi la caisse
	 * affiche un montant réglé périmé, que seul le bouton « Compléter automatiquement » réaligne.
	 *
	 * L'arrondi n'existe que si la structure l'a activé : il l'est en base, dans la transaction du test.
	 */
	public function testDiscountAndRoundFillPayment(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', TRUE);

		[$sale] = $this->createFilledSale(number: 1.5);

		$this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $this->getMethod()['id']], get: ['id' => $sale]);

		$round = $this->callApi('PATCH', 'marketSale/{id}/round', get: ['id' => $sale]);

		$this->assertEquals(200, $round['status']);
		$this->assertEquals($round['body']['priceIncludingVat'], $round['body']['payments'][0]['amountIncludingVat']);

		$percent = $this->callApi('PATCH', 'marketSale/{id}/discount', body: [
			'discountValue' => NULL,
			'discountPercent' => 10
		], get: ['id' => $sale]);

		$this->assertEquals(200, $percent['status']);
		$this->assertEquals(1, count($percent['body']['payments']));
		$this->assertEquals($percent['body']['priceIncludingVat'], $percent['body']['payments'][0]['amountIncludingVat']);

		$value = $this->callApi('PATCH', 'marketSale/{id}/discount', body: [
			'discountValue' => 0.5,
			'discountPercent' => NULL
		], get: ['id' => $sale]);

		$this->assertEquals(200, $value['status']);
		$this->assertEquals(1, count($value['body']['payments']));
		$this->assertEquals($value['body']['priceIncludingVat'], $value['body']['payments'][0]['amountIncludingVat']);

	}

	/**
	 * Avec plusieurs règlements, la remise ne touche pas à la répartition du caissier, même quand l'un
	 * d'eux est le mode par défaut : l'y reporter pouvait le rendre négatif. Compléter un mode sans
	 * montant, comme la baguette magique, réaligne ensuite le total.
	 *
	 * Le mode par défaut est posé en base, dans la transaction du test.
	 */
	public function testDiscountKeepsSeveralPayments(): void {

		if($this->requireMethods(2) === FALSE) {
			return;
		}

		$cMethod = $this->getMethods();

		[$eFirst, $eSecond] = array_values($cMethod->getArrayCopy());

		ConfigurationLib::updateProperty($this->eStructure, 'marketSalePaymentMethod', new \payment\Method(['id' => $eFirst['id']]));

		[$sale, $total] = $this->createFilledSale(4);

		$this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eFirst['id'], 'amount' => 0.5], get: ['id' => $sale]);
		$this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eSecond['id']], get: ['id' => $sale]);

		$discount = $this->callApi('PATCH', 'marketSale/{id}/discount', body: [
			'discountValue' => 1.0,
			'discountPercent' => NULL
		], get: ['id' => $sale]);

		$amounts = array_column($discount['body']['payments'], 'amountIncludingVat', 'method');

		$this->assertEquals(200, $discount['status']);
		$this->assertEquals(2, count($amounts));
		$this->assertEquals(0.5, $amounts[$eFirst['id']]);
		$this->assertEquals(round($total - 0.5, 2), $amounts[$eSecond['id']]);

		$fill = $this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eSecond['id']], get: ['id' => $sale]);

		$amounts = array_column($fill['body']['payments'], 'amountIncludingVat', 'method');

		$this->assertEquals(0.5, $amounts[$eFirst['id']]);
		$this->assertEquals(round($total - 1.5, 2), $amounts[$eSecond['id']]);

	}

	/** Un panier encaissé ne se remise plus (Sale::acceptMarketDiscount()). */
	public function testDiscountRejectsPaidSale(): void {

		[$sale] = $this->createFilledSale();

		$this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $this->getMethod()['id']], get: ['id' => $sale]);
		$this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $sale]);

		$discount = $this->callApi('PATCH', 'marketSale/{id}/discount', body: [
			'discountValue' => 1.0,
			'discountPercent' => NULL
		], get: ['id' => $sale]);

		$this->assertEquals(412, $discount['status']);
		$this->assertEquals('accept_market_discount', $discount['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une ligne du panier sur l'article `$position` du marché, au prix unitaire `$unitPrice`, négatif pour une consigne
	 * rendue au client. Un article non remisable l'est par son produit, que la ligne suit (`ItemLib::prepareDiscountable()`) :
	 * le décor le pose sans build(), qui ne vérifierait qu'un booléen fixé ici, sans $_POST.
	 */
	private function addLine(int $sale, int $position, float $number, float $unitPrice, bool $discountable = TRUE): void {

		$item = $this->getMarketItems($this->getMarketSelling()['id'])[$position];

		if($discountable === FALSE) {

			$eProduct = \product\Product::model()
				->select(\product\Product::getSelection())
				->whereId(Item::model()->whereId($item['id'])->getValue('product'))
				->get();

			$eProduct['discountable'] = FALSE;

			\product\ProductLib::update($eProduct, ['discountable']);

		}

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $sale,
			'parent' => $item['id'],
			'locked' => Item::PRICE,
			'number' => $number,
			'unitPrice' => $unitPrice,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

	}

	private function patchDiscount(int $sale, ?int $discountPercent, ?float $discountValue): array {

		return $this->callApi('PATCH', 'marketSale/{id}/discount', body: [
			'discountValue' => $discountValue,
			'discountPercent' => $discountPercent
		], get: ['id' => $sale]);

	}

	/**
	 * G1b : une remise ne porte jamais sur une consigne, et le taux ne vise que les lignes vendues à un prix unitaire
	 * positif : 6 € remisés de 10 %, moins 0,30 € de consignes rendues entières.
	 */
	public function testDiscountPercentLeavesDepositsAlone(): void {

		$sale = $this->createMarketSale();

		$this->addLine($sale, 0, 2, 3.0);
		$this->addLine($sale, 1, 2, -0.15);

		$discount = $this->patchDiscount($sale, 10, NULL);

		$this->assertEquals(200, $discount['status'], json_encode($discount['body']));
		$this->assertEquals(5.1, $discount['body']['priceIncludingVat']);

	}

	/**
	 * Une remise en valeur s'arrête aux lignes qu'elle remise et n'enlève rien aux consignes, même quand elles pèsent
	 * plus que la vente : la remise écrite n'est jamais négative, sans quoi le formulaire la garderait dans son champ
	 * caché et refuserait tout envoi suivant.
	 */
	public function testDiscountValueStopsAtItsBase(): void {

		$sale = $this->createMarketSale();

		$this->addLine($sale, 0, 2, 3.0);
		$this->addLine($sale, 1, 2, -0.15);

		$discount = $this->patchDiscount($sale, NULL, 7.0);

		$this->assertEquals(200, $discount['status'], json_encode($discount['body']));
		$this->assertEquals([6.0, -0.3], [$discount['body']['discountValue'], $discount['body']['priceIncludingVat']], 'remise plafonnée aux 6 € remisables, consignes rendues');

		$sale = $this->createMarketSale();

		$this->addLine($sale, 0, 1, 3.0);
		$this->addLine($sale, 1, 30, -0.15);

		$discount = $this->patchDiscount($sale, NULL, 1.0);

		$this->assertEquals(200, $discount['status'], json_encode($discount['body']));
		$this->assertEquals([1.0, -2.5], [$discount['body']['discountValue'], $discount['body']['priceIncludingVat']], 'une vente au total négatif garde sa remise');

	}

	/**
	 * Les deux glaçons du 19/11 : une vente dont aucune ligne ne reçoit de remise, des jus non remisables et leurs
	 * consignes, ou une consigne seule, n'a rien à remiser. La remise se refuse sur son champ, et rien ne s'écrit.
	 */
	public function testDiscountRefusedWithoutLineToDiscount(): void {

		$sale = $this->createMarketSale();

		$this->addLine($sale, 0, 2, 3.0, discountable: FALSE);
		$this->addLine($sale, 1, 2, -0.15);

		$discount = $this->patchDiscount($sale, 10, NULL);

		$this->assertEquals(400, $discount['status'], json_encode($discount['body']));
		$this->assertEquals('Sale::discountPercent.discountable', $discount['body'][0]['code'] ?? NULL, 'jus non remisables et consignes');

		$sale = $this->createMarketSale();

		$this->addLine($sale, 1, 1, -0.15);

		$value = $this->patchDiscount($sale, NULL, 1.0);
		$percent = $this->patchDiscount($sale, 50, NULL);

		$this->assertEquals([400, 'Sale::discountValue.discountable'], [$value['status'], $value['body'][0]['code'] ?? NULL], 'consigne seule, remise en valeur');
		$this->assertEquals([400, 'Sale::discountPercent.discountable'], [$percent['status'], $percent['body'][0]['code'] ?? NULL], 'consigne seule, remise en pourcentage');

		$read = $this->callApi('GET', 'marketSale/{id}', get: ['id' => $sale]);

		$this->assertEquals([0, 0.0, -0.15], [$read['body']['discountPercent'], $read['body']['discountValue'], $read['body']['priceIncludingVat']], 'la vente reste sans remise');

		// Aucune remise se pose toujours, sans quoi une remise d'avant ne pourrait plus se retirer
		$none = $this->patchDiscount($sale, 0, 0.0);

		$this->assertEquals(200, $none['status'], json_encode($none['body']));

	}

	/**
	 * Le glaçon final du 19/11 : une remise de -5 €, forgée en retirant le minimum du champ, était enregistrée et faisait
	 * payer au client plus que ses articles. Elle se refuse sur son champ, sur une vente remisable comme sur une
	 * consigne seule, et rien ne s'écrit.
	 */
	public function testDiscountValueRefusedWhenNegative(): void {

		[$sale, $total] = $this->createFilledSale();

		$discount = $this->patchDiscount($sale, NULL, -5.0);

		$this->assertEquals([400, 'Sale::discountValue.negative'], [$discount['status'], $discount['body'][0]['code'] ?? NULL], 'vente remisable');

		$read = $this->callApi('GET', 'marketSale/{id}', get: ['id' => $sale]);

		$this->assertEquals([0.0, $total], [$read['body']['discountValue'], $read['body']['priceIncludingVat']], 'la vente reste sans remise');

		$sale = $this->createMarketSale();

		$this->addLine($sale, 1, 1, -0.15);

		$discount = $this->patchDiscount($sale, NULL, -5.0);

		$this->assertEquals([400, 'Sale::discountValue.negative'], [$discount['status'], $discount['body'][0]['code'] ?? NULL], 'consigne seule');

	}

	/**
	 * L'arrondi aux 10 centimes inférieurs passe par la remise, il s'ajoute donc à celle déjà posée.
	 * Il n'existe que si la structure l'a activé : il l'est en base, dans la transaction du test.
	 */
	public function testRound(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', TRUE);

		[$sale] = $this->createFilledSale(number: 1.5);

		$read = $this->callApi('GET', 'marketSale/{id}', get: ['id' => $sale]);

		$before = $read['body']['priceIncludingVat'];
		$expected = round(floor($before * 10) / 10, 2);

		$round = $this->callApi('PATCH', 'marketSale/{id}/round', get: ['id' => $sale]);

		$this->assertEquals(200, $round['status']);
		$this->assertEquals($expected, $round['body']['priceIncludingVat']);
		$this->assertEquals(round($before - $expected, 2), $round['body']['discountValue']);

	}

	/**
	 * L'arrondi n'existe que si la structure l'a activé : il est coupé en base, dans la transaction du test.
	 */
	public function testRoundRejectsDisabledStructure(): void {

		[$sale] = $this->createFilledSale();

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', FALSE);

		$round = $this->callApi('PATCH', 'marketSale/{id}/round', get: ['id' => $sale]);

		$this->assertEquals(412, $round['status']);
		$this->assertEquals('market_round_disabled', $round['body'][0]['code'] ?? NULL);

	}

}
?>
