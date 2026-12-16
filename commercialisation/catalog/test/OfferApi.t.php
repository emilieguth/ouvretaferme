<?php
namespace catalog;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Test bout-en-bout de l'API publique catalog\Offer, route catalogOffer
 * (commercialisation/catalog/api/Offer_0_1beta.a.php), via \ApiRoute::run()
 * (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Lancement : dev/test package=product file=OfferApi
 */
class OfferApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new OfferModel();
	}

	// 'pro' par défaut : createProduct() ci-dessous crée un produit pro=TRUE/private=FALSE,
	// donc seul proPrice est comparable pour le calcul de priceSource (cf OfferLib::doCreate()).
	protected function createCatalog(string $type = 'pro'): int {

		$create = $this->callApi('POST', 'catalog', body: [
			'name' => 'Test API Catalog Offer '.uniqid(),
			'type' => $type,
			'availability' => 'custom'
		]);

		return $create['body']['id'];

	}

	/**
	 * Construit directement via ProductLib (pas via l'API 'product') : bug pré-existant hors
	 * périmètre de cette API, non corrigé ici — product\Product::build() renvoie proPrice=0.0 dès
	 * que 'proPriceDiscount' est aussi construit (systématique via ProductLib::getPropertiesCreate(),
	 * jamais 'origin'-aware contrairement à getPropertiesUpdate()), ce qui rendait le proPrice
	 * imprévisible en passant par la route 'product'. Signalé à part, cf réponse finale.
	 *
	 * @return array{id: int, proPrice: float}
	 */
	protected function createProduct(float $proPrice = 10.0): array {

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'name' => 'Test API Offer Product '.uniqid(),
			'profile' => \product\Product::OTHER,
			'distribution' => \product\Product::PRODUCTION,
			'pro' => TRUE,
			'private' => FALSE,
			'proPrice' => $proPrice,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'vat' => \product\ProductSetting::VAT_UNKNOWN,
			'discountable' => TRUE,
			'duplicateOf' => new \product\Product()
		]);

		\product\ProductLib::create($eProduct);

		return ['id' => $eProduct['id'], 'proPrice' => $proPrice];

	}

	public function testCreateReadUpdateDelete(): void {

		$catalog = $this->createCatalog();
		$product = $this->createProduct();

		// Même prix que le produit (proPrice réel, cf createProduct()) : priceSource reste
		// 'product', donc 'price'/'priceInitial' ne sont pas exigés par le PUT qui suit (cf
		// Offer_0_1betaApi::getPropertiesUpdate() et testPriceNotEditableWhenPriceSourceIsProduct()
		// pour le cas priceSource = 'offer').
		$create = $this->callApi('POST', 'catalogOffer', body: [
			'catalog' => $catalog,
			'product' => $product['id'],
			'price' => $product['proPrice'],
			'priceInitial' => NULL,
			'packaging' => NULL,
			'promotion' => 'none',
			'promotionCustom' => NULL,
			'limitMin' => NULL,
			'limitMax' => NULL,
			'limitStartAt' => NULL,
			'limitEndAt' => NULL
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($catalog, $create['body']['catalog'] ?? NULL);
		$this->assertEquals($product['id'], $create['body']['product'] ?? NULL);
		$this->assertEquals($product['proPrice'], $create['body']['price'] ?? NULL);
		$this->assertEquals('product', $create['body']['priceSource'] ?? NULL);
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'catalogOffer/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($product['proPrice'], $read['body']['price'] ?? NULL);

		// 'packaging' fait partie des propriétés retournées ici (offre de type 'pro', cf
		// Offer_0_1betaApi::getPropertiesUpdate()) : doit être explicitement présent dans le corps,
		// même à NULL (convertProperties() échoue en '{property}.missing' sur une clé absente).
		$update = $this->callApi('PUT', 'catalogOffer/{id}', body: [
			'promotion' => 'basic',
			'promotionCustom' => NULL,
			'limitMin' => NULL,
			'limitMax' => 100.0,
			'limitStartAt' => NULL,
			'limitEndAt' => NULL,
			'packaging' => NULL,
			'status' => 'active'
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('basic', $update['body']['promotion'] ?? NULL);
		$this->assertEquals(100.0, $update['body']['limitMax'] ?? NULL);

		$delete = $this->callApi('DELETE', 'catalogOffer/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'catalogOffer/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);

	}

	/**
	 * Le Lib écrit l'offre en `add-ignore` : une seconde offre du même produit dans le même catalogue n'écrit
	 * rien et laisse l'élément sans id, que la réponse relisait par un 500 `missing_argument`. Relevé par les
	 * glaçons de l'API le 26/11.
	 */
	public function testDuplicateIsRefused(): void {

		$catalog = $this->createCatalog();
		$product = $this->createProduct();

		$body = [
			'catalog' => $catalog,
			'product' => $product['id'],
			'price' => $product['proPrice'],
			'priceInitial' => NULL,
			'packaging' => NULL,
			'promotion' => 'none',
			'promotionCustom' => NULL,
			'limitMin' => NULL,
			'limitMax' => NULL,
			'limitStartAt' => NULL,
			'limitEndAt' => NULL
		];

		$this->assertEquals(201, $this->callApi('POST', 'catalogOffer', body: $body)['status']);

		$duplicate = $this->callApi('POST', 'catalogOffer', body: $body);

		$this->assertEquals(400, $duplicate['status']);
		$this->assertEquals('duplicate', $duplicate['body'][0]['code'] ?? NULL, json_encode($duplicate['body']));

		$this->assertEquals(1, Offer::model()
			->whereCatalog($catalog)
			->whereProduct($product['id'])
			->count());

	}

	public function testList(): void {

		$catalog = $this->createCatalog();
		$product = $this->createProduct();

		$this->callApi('POST', 'catalogOffer', body: [
			'catalog' => $catalog, 'product' => $product['id'], 'price' => 5.5, 'priceInitial' => NULL,
			'packaging' => NULL, 'promotion' => 'none', 'promotionCustom' => NULL,
			'limitMin' => NULL, 'limitMax' => NULL, 'limitStartAt' => NULL, 'limitEndAt' => NULL
		]);

		$response = $this->callApi('GET', 'catalogOfferList', get: ['start' => 1, 'limit' => 20, 'catalog' => $catalog]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, $response['body']['count'] ?? NULL);
		$this->assertEquals($product['id'], $response['body']['list'][0]['product'] ?? NULL);

	}

	/**
	 * 'price'/'priceInitial' ne sont modifiables que si priceSource === OFFER (cf Offer_0_1betaApi::getPropertiesUpdate()) :
	 * une offre créée sans écart de prix par rapport au produit garde priceSource = PRODUCT.
	 */
	public function testPriceNotEditableWhenPriceSourceIsProduct(): void {

		$catalog = $this->createCatalog();
		$product = $this->createProduct();

		// Même prix que le produit => priceSource restera PRODUCT
		$create = $this->callApi('POST', 'catalogOffer', body: [
			'catalog' => $catalog, 'product' => $product['id'], 'price' => $product['proPrice'], 'priceInitial' => NULL,
			'packaging' => NULL, 'promotion' => 'none', 'promotionCustom' => NULL,
			'limitMin' => NULL, 'limitMax' => NULL, 'limitStartAt' => NULL, 'limitEndAt' => NULL
		]);

		$this->assertEquals('product', $create['body']['priceSource'] ?? NULL);

		$id = $create['body']['id'];

		$update = $this->callApi('PUT', 'catalogOffer/{id}', body: [
			'price' => 99.0,
			'promotion' => 'none', 'promotionCustom' => NULL,
			'limitMin' => NULL, 'limitMax' => NULL, 'limitStartAt' => NULL, 'limitEndAt' => NULL,
			'packaging' => NULL,
			'status' => 'active'
		], get: ['id' => $id]);

		// 'price' n'est pas dans la liste que rend getPropertiesUpdate() ici : un autre prix que celui relu est
		// refusé depuis le 05/12, au lieu d'être ignoré derrière un 200
		$this->assertEquals([400, 'property_not_written'], [$update['status'], $update['body'][0]['code'] ?? NULL]);

		$read = $this->callApi('GET', 'catalogOffer/{id}', get: ['id' => $id]);

		$this->assertEquals($product['proPrice'], $read['body']['price'] ?? NULL);

	}

	/**
	 * Une structure qui n'a aucune famille voit quand même ses offres.
	 *
	 * Pendant de product\ProductApiTest::testReadSurvivesStructureWithoutFamily() : getNewModel()
	 * écarte les têtes par `whereProduct('NOT IN', $ids)`, et sur une liste vide le cadriciel rend
	 * `(0)` comme condition entière (framework/core/Module.php:1236-1240), pour `NOT IN` comme pour
	 * `IN`. Sans le `if:`, l'API offre répondait 404 sur toute structure sans famille — ce qu'étaient
	 * les 6 265 structures de la base de dev le 2026-09-09.
	 */
	public function testReadSurvivesStructureWithoutFamily(): void {

		$catalog = $this->createCatalog();
		$product = $this->createProduct();

		$eOffer = new Offer([
			'structure' => $this->eStructure,
			'catalog' => Catalog::model()->select(Catalog::getSelection())->whereId($catalog)->get(),
			'product' => \product\Product::model()->select(\product\Product::getSelection())->whereId($product['id'])->get(),
			'type' => Offer::PRIVATE,
			'price' => 5.0,
			'priceInitial' => NULL
		]);

		OfferLib::create($eOffer);

		\product\Product::model()
			->whereStructure($this->eStructure)
			->whereVariants('>', 0)
			->update(['variants' => 0]);

		$this->assertEquals(200, $this->callApi('GET', 'catalogOffer/{id}', get: ['id' => $eOffer['id']])['status'], 'la lecture par id survit');
		$this->assertEquals(200, $this->callApi('GET', 'catalogOfferList', get: ['start' => 1, 'limit' => 20, 'catalog' => $catalog])['status'], 'la liste aussi');

	}

	/**
	 * Un catalogue/produit d'une autre structure ne doit pas pouvoir être rattaché à une offre créée
	 * via l'API (cf setCallback('catalog.check'/'product.check') ajoutés dans catalog\Offer::build()).
	 */
	public function testCrossStructureCatalogIsRejected(): void {

		$eOtherStructure = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$eOtherCatalog = new Catalog([
			'structure' => $eOtherStructure,
			'name' => 'Test API Other Structure Catalog '.uniqid(),
			'type' => Catalog::PRIVATE,
			'availability' => Catalog::CUSTOM
		]);

		// Le catalogue est une ligne de l'autre structure, qui l'écrit
		$this->inStructure($eOtherStructure, fn() => CatalogLib::create($eOtherCatalog));

		$product = $this->createProduct();

		$response = $this->callApi('POST', 'catalogOffer', body: [
			'catalog' => $eOtherCatalog['id'], 'product' => $product['id'], 'price' => 5.0, 'priceInitial' => NULL,
			'packaging' => NULL, 'promotion' => 'none', 'promotionCustom' => NULL,
			'limitMin' => NULL, 'limitMax' => NULL, 'limitStartAt' => NULL, 'limitEndAt' => NULL
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

	/**
	 * L'écran ne propose dans un catalogue que les produits de ProductLib::getForType() : actifs et
	 * ouverts au type du catalogue. L'API refuse les mêmes, sans quoi un produit retiré de la vente ou
	 * réservé aux particuliers entrerait dans un catalogue professionnel.
	 */
	public function testProductOutOfCatalogIsRefused(): void {

		$catalog = $this->createCatalog();
		$body = fn(int $product) => [
			'catalog' => $catalog, 'product' => $product, 'price' => 10.0, 'priceInitial' => NULL,
			'packaging' => NULL, 'promotion' => 'none', 'promotionCustom' => NULL,
			'limitMin' => NULL, 'limitMax' => NULL, 'limitStartAt' => NULL, 'limitEndAt' => NULL
		];

		$productInactive = $this->createProduct();

		\product\Product::model()
			->whereId($productInactive['id'])
			->update(['status' => \product\Product::INACTIVE]);

		$inactive = $this->callApi('POST', 'catalogOffer', body: $body($productInactive['id']));

		$this->assertEquals(400, $inactive['status'], 'produit inactif');
		$this->assertEquals('Offer::product.offerable', $inactive['body'][0]['code'] ?? NULL, json_encode($inactive['body']));

		// createProduct() pose un produit ouvert aux seuls professionnels
		$catalogPrivate = $this->createCatalog(Catalog::PRIVATE);
		$productPro = $this->createProduct();

		$channel = $this->callApi('POST', 'catalogOffer', body: ['catalog' => $catalogPrivate] + $body($productPro['id']));

		$this->assertEquals(400, $channel['status'], 'produit hors du type du catalogue');
		$this->assertEquals('Offer::product.offerable', $channel['body'][0]['code'] ?? NULL, json_encode($channel['body']));

		$this->assertEquals(0, Offer::model()
			->whereProduct('IN', [$productInactive['id'], $productPro['id']])
			->count());

		// Le même produit professionnel entre dans le catalogue professionnel
		$this->assertEquals(201, $this->callApi('POST', 'catalogOffer', body: $body($productPro['id']))['status']);

	}

	/** Une offre au prix du produit reprend ses paliers, comme à l'écran (OfferLib::doCreate()). */
	public function testOfferAtProductPriceTakesItsSteps(): void {

		$catalog = $this->createCatalog();
		$product = $this->createProduct();

		// Paliers posés sans build() : le test n'éprouve que leur reprise par l'offre
		\product\Product::model()
			->whereId($product['id'])
			->update(['proPriceSteps' => [['from' => 5.0, 'price' => 8.0]]]);

		$create = $this->callApi('POST', 'catalogOffer', body: [
			'catalog' => $catalog, 'product' => $product['id'], 'price' => $product['proPrice'], 'priceInitial' => NULL,
			'packaging' => NULL, 'promotion' => 'none', 'promotionCustom' => NULL,
			'limitMin' => NULL, 'limitMax' => NULL, 'limitStartAt' => NULL, 'limitEndAt' => NULL
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));
		$this->assertEquals('product', $create['body']['priceSource'] ?? NULL);
		$this->assertEquals([['from' => 5.0, 'price' => 8.0]], $create['body']['priceSteps'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'catalogOffer/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
