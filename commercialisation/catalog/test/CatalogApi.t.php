<?php
namespace catalog;

/**
 * Test bout-en-bout de l'API publique catalog\Catalog (commercialisation/catalog/api/Catalog_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Lancement : dev/test package=product file=CatalogApi
 */
class CatalogApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CatalogModel();
	}

	public function testList(): void {

		$response = $this->callApi('GET', 'catalogList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testCreateReadUpdateDelete(): void {

		$create = $this->callApi('POST', 'catalog', body: [
			'name' => 'Test API Catalog',
			'type' => 'private',
			'availability' => 'custom'
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals('Test API Catalog', $create['body']['name'] ?? NULL);
		$this->assertEquals('private', $create['body']['type'] ?? NULL);
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'catalog/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals('Test API Catalog', $read['body']['name'] ?? NULL);

		$update = $this->callApi('PUT', 'catalog/{id}', body: [
			'name' => 'Test API Catalog 2',
			'comment' => 'Un commentaire',
			'availability' => 'stock'
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('Test API Catalog 2', $update['body']['name'] ?? NULL);
		$this->assertEquals('stock', $update['body']['availability'] ?? NULL);

		$delete = $this->callApi('DELETE', 'catalog/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'catalog/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);
		$this->assertEquals('not_found', $readAfterDelete['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'catalog/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testValidationError(): void {

		$response = $this->callApi('POST', 'catalog', body: [
			'name' => '',
			'type' => 'private',
			'availability' => 'custom'
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

}
?>
