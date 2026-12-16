<?php
namespace selling;

/**
 * Test bout-en-bout de l'API publique selling\Grid (commercialisation/selling/api/Grid_0_1beta.a.php).
 *
 * Les clients, les produits et les prix personnalisés qu'il lit sont posés sur le décor du catalogue
 * (`\catalog\CatalogFixtureTest`), dans la transaction de la méthode.
 *
 * Lancement : dev/test package=selling file=GridApi
 */
class GridApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new GridModel();
	}

	/** Un prix personnalisé posé par l'API, le geste réel. */
	private function createGrid(Customer $eCustomer, \product\Product $eProduct): int {

		$create = $this->callApi('POST', 'customerPrice', body: [
			'customer' => $eCustomer['id'],
			'group' => NULL,
			'product' => $eProduct['id'],
			'price' => 4.0,
			'priceInitial' => NULL
		]);

		$this->assertEquals(201, $create['status'], 'le prix personnalisé du décor est créé');

		return $create['body']['id'];

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'customerPriceList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testListOnlyReturnsStructureGrids(): void {

		$this->createGrid($this->getCustomer(), $this->getProduct());
		$this->createGrid($this->getCustomerOther(), $this->getProductOther());

		$response = $this->callApi('GET', 'customerPriceList', get: ['limit' => 500]);

		$ids = Grid::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->getCollection()
			->getIds();

		$this->assertTrue(count($ids) >= 2, 'les deux prix posés comptent dans le total de la structure');
		$this->assertEquals(count($ids), $response['body']['count']);

		foreach($response['body']['list'] as $grid) {
			$this->assertTrue(in_array($grid['id'], $ids));
		}

	}

	public function testCreateReadUpdateDelete(): void {

		$eCustomer = $this->getCustomer();
		$eProduct = $this->getProduct();

		$create = $this->callApi('POST', 'customerPrice', body: [
			'customer' => $eCustomer['id'],
			'group' => NULL,
			'product' => $eProduct['id'],
			'price' => 4.0,
			'priceInitial' => NULL
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(4.0, $create['body']['price'] ?? NULL);
		$this->assertEquals(NULL, $create['body']['priceInitial']);
		$this->assertEquals($eCustomer['id'], $create['body']['customer'] ?? NULL);
		$this->assertEquals(NULL, $create['body']['group']);
		$this->assertFalse(array_key_exists('createdAt', $create['body']));

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'customerPrice/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals(4.0, $read['body']['price'] ?? NULL);

		$update = $this->callApi('PUT', 'customerPrice/{id}', body: [
			'price' => 3.0,
			'priceInitial' => 5.0
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(3.0, $update['body']['price'] ?? NULL);
		$this->assertEquals(5.0, $update['body']['priceInitial'] ?? NULL);

		$delete = $this->callApi('DELETE', 'customerPrice/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);
		$this->assertEquals(404, $this->callApi('GET', 'customerPrice/{id}', get: ['id' => $id])['status']);

	}

	/**
	 * priceInitial n'est qu'un prix barré : il n'a de sens qu'au-dessus du prix appliqué. Le web pose
	 * la même garantie sur son champ priceDiscount (Grid::build(), 'priceDiscount.value').
	 */
	public function testCreateRejectsInitialPriceBelowPrice(): void {

		$eCustomer = $this->getCustomer();
		$eProduct = $this->getProduct();

		$response = $this->callApi('POST', 'customerPrice', body: [
			'customer' => $eCustomer['id'],
			'group' => NULL,
			'product' => $eProduct['id'],
			'price' => 8.0,
			'priceInitial' => 6.0
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Grid::priceInitial.value', $response['body'][0]['code'] ?? NULL);

	}

	/** Un prix personnalisé vise un client ou un groupe, jamais aucun des deux. */
	public function testCreateRejectsWithoutCustomerAndGroup(): void {

		$eCustomer = $this->getCustomer();
		$eProduct = $this->getProduct();

		$response = $this->callApi('POST', 'customerPrice', body: [
			'customer' => NULL,
			'group' => NULL,
			'product' => $eProduct['id'],
			'price' => 4.0,
			'priceInitial' => NULL
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Grid::group.orCustomer', $response['body'][0]['code'] ?? NULL);

	}

	/** Un même produit ne porte qu'un prix par client. */
	public function testCreateRejectsDuplicate(): void {

		$eCustomer = $this->getCustomer();
		$eProduct = $this->getProduct();

		$this->createGrid($eCustomer, $eProduct);

		$response = $this->callApi('POST', 'customerPrice', body: [
			'customer' => $eCustomer['id'],
			'group' => NULL,
			'product' => $eProduct['id'],
			'price' => 4.0,
			'priceInitial' => NULL
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Grid::customer.duplicate', $response['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'customerPrice/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
