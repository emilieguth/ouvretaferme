<?php
namespace selling;

/**
 * Test bout-en-bout de l'API publique selling\CompositionItem
 * (commercialisation/selling/api/CompositionItem_0_1beta.a.php), le contenu d'un panier.
 *
 * Le panier, ses compositions, les ventes et le marché dont les lignes servent de témoins sont posés
 * sur le décor du catalogue (`\catalog\CatalogFixtureTest`), dans la transaction de la méthode.
 *
 * Lancement : dev/test package=selling file=CompositionItemApi
 */
class CompositionItemApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	/** Un panier n'est pas une denrée : ni espèce ni unité, c'est le contenant que ses compositions remplissent. */
	private function getProductComposition(): \product\Product {

		return $this->once('productComposition', fn() => $this->createProduct('Panier du décor', [
			'profile' => \product\Product::COMPOSITION,
			'plant' => NULL,
			'unit' => NULL,
			'pro' => FALSE,
			'proPrice' => NULL,
		]));

	}

	/**
	 * Une composition neuve, à une date que le panier n'occupe pas encore et assez récente pour rester
	 * écrivable.
	 */
	private function createComposition(array $productsList = []): int {

		$eProduct = $this->getProductComposition();

		$eSale = Sale::model()
			->select(['deliveredAt'])
			->whereCompositionOf($eProduct)
			->sort(['deliveredAt' => SORT_DESC])
			->get();

		$last = $eSale->empty() ? date('Y-m-d') : max($eSale['deliveredAt'], date('Y-m-d'));

		$create = $this->callApi('POST', 'composition', body: [
			'product' => $eProduct['id'],
			'deliveredAt' => date('Y-m-d', strtotime($last.' + 7 days')),
			'productsList' => $productsList
		]);

		$this->assertEquals(201, $create['status']);

		return $create['body']['id'];

	}

	/** Une composition trop ancienne pour être touchée (SellingSetting::COMPOSITION_LOCKED), avec un ingrédient. */
	private function getLockedComposition(): Sale {

		return $this->once('compositionLocked', function() {

			$eSale = SaleLib::getById($this->createComposition([$this->getIngredient()]));

			// La date se recule après coup : l'API refuse de créer une composition aussi ancienne
			// (`compositionTooLate`), qui est précisément l'état que ces cas doivent atteindre.
			$eSale['deliveredAt'] = date('Y-m-d', \Clock::shift('- '.(SellingSetting::COMPOSITION_LOCKED + 1).' days'));

			SaleLib::update($eSale, ['deliveredAt']);

			return $eSale;

		});

	}

	/** Un ingrédient tel que productsList l'attend à la création d'une composition, qui le rattache elle-même. */
	private function getIngredient(): array {

		$item = $this->getItem();
		unset($item['composition']);

		return $item;

	}

	private function getItem(array $override = []): array {

		return $override + [
			'composition' => NULL,
			'product' => $this->getProduct()['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'number' => 3,
			'price' => NULL,
			'vatRate' => 5.5
		];

	}

	/** La liste à plat des ingrédients n'existe pas : ils se lisent sous leur composition. */
	public function testListIsNotExposed(): void {

		$response = $this->callApi('GET', 'compositionItemList', get: ['limit' => 20]);

		$this->assertEquals('unknown_route', $response['body'][0]['code'] ?? NULL);

	}

	public function testCreateReadUpdateDelete(): void {

		$composition = $this->createComposition();

		$create = $this->callApi('POST', 'compositionItem', body: $this->getItem(['composition' => $composition]));

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(3.0, $create['body']['number'] ?? NULL);
		$this->assertEquals(2.0, $create['body']['unitPrice'] ?? NULL);
		$this->assertFalse(array_key_exists('createdAt', $create['body']));

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'compositionItem/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($id, $read['body']['id'] ?? NULL);

		$update = $this->callApi('PUT', 'compositionItem/{id}', body: [
			'properties' => ['number'],
			'number' => 5
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(5.0, $update['body']['number'] ?? NULL);

		$delete = $this->callApi('DELETE', 'compositionItem/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);
		$this->assertEquals(404, $this->callApi('GET', 'compositionItem/{id}', get: ['id' => $id])['status']);

	}

	/** Le total du panier suit son contenu : c'est SaleLib::recalculate() qui le tient. */
	public function testCreateRecalculatesComposition(): void {

		$composition = $this->createComposition();

		$this->callApi('POST', 'compositionItem', body: $this->getItem(['composition' => $composition]));

		$response = $this->callApi('GET', 'composition/{id}', get: ['id' => $composition]);

		$this->assertEquals(1, $response['body']['itemsCount'] ?? NULL);
		// Le panier du décor est destiné aux particuliers : les prix saisis sont TTC
		$this->assertEquals(6.0, $response['body']['priceIncludingVat'] ?? NULL);

	}

	public function testCreateRejectsMissingComposition(): void {

		$body = $this->getItem();
		unset($body['composition']);

		$response = $this->callApi('POST', 'compositionItem', body: $body);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_composition', $response['body'][0]['code'] ?? NULL);

	}

	/** Une vente ordinaire n'est pas une composition : ses lignes ont leur propre ressource. */
	public function testCreateRejectsSale(): void {

		$eSale = $this->createSale();

		$this->assertEquals(Sale::SALE, $eSale['profile']);

		$response = $this->callApi('POST', 'compositionItem', body: $this->getItem(['composition' => $eSale['id']]));

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_composition', $response['body'][0]['code'] ?? NULL);

	}

	/** Un panier ne peut pas contenir un autre panier. */
	public function testCreateRejectsComposition(): void {

		$composition = $this->createComposition();

		$response = $this->callApi('POST', 'compositionItem', body: $this->getItem([
			'composition' => $composition,
			'product' => $this->getProductComposition()['id']
		]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Item::product.composition', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Passé trente jours, le contenu d'un panier ne bouge plus : les ventes livrées sous cette
	 * composition sont acquises (Item::acceptWrite() via Sale::acceptUpdateComposition()).
	 */
	public function testCreateRejectsLockedComposition(): void {

		$eSale = $this->getLockedComposition();

		$this->assertTrue($eSale->notEmpty());

		$response = $this->callApi('POST', 'compositionItem', body: $this->getItem(['composition' => $eSale['id']]));

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_create', $response['body'][0]['code'] ?? NULL);

	}

	public function testUpdateRejectsLockedComposition(): void {

		$eSale = $this->getLockedComposition();

		$eItem = Item::model()
			->select(['id'])
			->whereProfile(Item::COMPOSITION)
			->whereSale($eSale)
			->get();

		$this->assertTrue($eItem->notEmpty());

		$response = $this->callApi('PUT', 'compositionItem/{id}', body: [
			'properties' => ['number'],
			'number' => 2
		], get: ['id' => $eItem['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_update', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * La ressource ne rend que le contenu des paniers. Les lignes de vente, les articles de marché et
	 * les ingrédients figés dans une vente ont chacun leur ressource, ou aucune.
	 */
	public function testReadExcludesOtherProfiles(): void {

		$eSale = $this->createSale();
		$eSaleMarket = $this->createMarket();

		$this->createItem($eSale, $this->getProduct());
		$this->createItem($eSale, $this->getProductOther());
		$this->createItem($eSale, $this->getProductThird());
		$this->createItem($eSaleMarket, $this->getProduct());
		$this->createItem($eSaleMarket, $this->getProductOther());

		$cItem = Item::model()
			->select(['id'])
			->whereSale('IN', [$eSale, $eSaleMarket])
			->whereProfile('IN', [Item::SALE, Item::MARKET, Item::SALE_MARKET])
			->getCollection();

		$this->assertEquals(5, $cItem->count());

		foreach($cItem as $eItem) {
			$this->assertEquals(404, $this->callApi('GET', 'compositionItem/{id}', get: ['id' => $eItem['id']])['status']);
		}

	}

	/** Le contenu d'un panier ne se lit pas par la ressource des lignes de vente, ni l'inverse. */
	public function testReadRejectsFromSaleItem(): void {

		$composition = $this->createComposition([$this->getIngredient()]);

		$eItem = Item::model()
			->select(['id'])
			->whereSale($composition)
			->whereProfile(Item::COMPOSITION)
			->get();

		$this->assertTrue($eItem->notEmpty());

		$this->assertEquals(404, $this->callApi('GET', 'saleItem/{id}', get: ['id' => $eItem['id']])['status']);

	}

}
?>
