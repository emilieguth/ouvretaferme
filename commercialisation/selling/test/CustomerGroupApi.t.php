<?php
namespace selling;

/**
 * Test bout-en-bout de l'API publique selling\CustomerGroup (commercialisation/selling/api/CustomerGroup_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Lancement : dev/test package=selling file=CustomerGroupApi
 */
class CustomerGroupApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerGroupModel();
	}

	public function testList(): void {

		$response = $this->callApi('GET', 'customerGroupList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testCreateReadUpdateDelete(): void {

		$create = $this->callApi('POST', 'customerGroup', body: [
			'name' => 'Test API Group',
			'type' => 'private',
			'color' => '#FF0000'
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals('Test API Group', $create['body']['name'] ?? NULL);
		$this->assertEquals('private', $create['body']['type'] ?? NULL);
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'customerGroup/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals('Test API Group', $read['body']['name'] ?? NULL);

		$update = $this->callApi('PUT', 'customerGroup/{id}', body: [
			'name' => 'Test API Group 2',
			'color' => '#00FF00'
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('Test API Group 2', $update['body']['name'] ?? NULL);
		$this->assertEquals('#00FF00', $update['body']['color'] ?? NULL);

		$delete = $this->callApi('DELETE', 'customerGroup/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'customerGroup/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);
		$this->assertEquals('not_found', $readAfterDelete['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'customerGroup/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testValidationError(): void {

		$response = $this->callApi('POST', 'customerGroup', body: [
			'name' => '',
			'type' => 'private',
			'color' => '#FF0000'
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

	public function testDuplicateName(): void {

		$create = $this->callApi('POST', 'customerGroup', body: [
			'name' => 'Test API Group Duplicate',
			'type' => 'private',
			'color' => '#FF0000'
		]);

		$this->assertEquals(201, $create['status']);

		$duplicate = $this->callApi('POST', 'customerGroup', body: [
			'name' => 'Test API Group Duplicate',
			'type' => 'pro',
			'color' => '#0000FF'
		]);

		$this->assertEquals(400, $duplicate['status']);

	}

}
?>
