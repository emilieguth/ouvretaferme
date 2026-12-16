<?php
namespace bank;

/**
 * Test bout-en-bout de l'API publique bank\BankAccount (accounting/bank/api/BankAccount_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Lancement : dev/test package=bank file=BankAccountApi
 */
class BankAccountApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new BankAccountModel();
	}

	public function testList(): void {

		$response = $this->callApi('GET', 'bankAccountList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testCreateReadUpdate(): void {

		$description = 'Compte bancaire de test API '.uniqid();

		$create = $this->callApi('POST', 'bankAccount', body: [
			'description' => $description,
			'accountNumber' => NULL
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($description, $create['body']['description'] ?? NULL);
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);
		// aspspName/enableBankingBalance/enableBankingBalanceLastUpdate exposés sous bankName/balance/balanceUpdate
		$this->assertFalse(array_key_exists('aspspName', $create['body']));
		$this->assertFalse(array_key_exists('enableBankingBalance', $create['body']));
		$this->assertFalse(array_key_exists('enableBankingBalanceLastUpdate', $create['body']));
		$this->assertTrue(array_key_exists('bankName', $create['body']));
		$this->assertTrue(array_key_exists('balance', $create['body']));
		$this->assertTrue(array_key_exists('balanceUpdate', $create['body']));
		$this->assertFalse(array_key_exists('createdAt', $create['body']));
		$this->assertFalse(array_key_exists('createdBy', $create['body']));

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'bankAccount/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($description, $read['body']['description'] ?? NULL);

		$descriptionUpdated = $description.' modifié';

		$update = $this->callApi('PUT', 'bankAccount/{id}', body: [
			'description' => $descriptionUpdated,
			'accountNumber' => NULL
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals($descriptionUpdated, $update['body']['description'] ?? NULL);

	}

	/** Le journal de la structure renvoie à l'appel qui a écrit, et l'appel fini, une écriture ne s'en réclame plus. */
	public function testUpdateIsLoggedWithItsApiCall(): void {

		$create = $this->callApi('POST', 'bankAccount', body: [
			'description' => 'Compte bancaire journalisé API '.uniqid(),
			'accountNumber' => NULL
		]);

		$id = $create['body']['id'];

		$update = $this->callApi('PUT', 'bankAccount/{id}', body: [
			'description' => 'Compte bancaire journalisé API modifié '.uniqid(),
			'accountNumber' => NULL
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);

		$eLog = \securing\Log::model()
			->select(['channel', 'apiLog', 'data'])
			->whereEvent(\securing\LogSetting::EVENT_BANK_ACCOUNT_UPDATE)
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals($id, $eLog['data']['bankAccount']['id'] ?? NULL, 'la ligne est celle du compte modifié');
		$this->assertEquals(\securing\Log::API, $eLog['channel'], 'canal');

		$eLogApi = \api\Log::model()
			->select(['requestMethod', 'route'])
			->whereId($eLog['apiLog'])
			->get();

		$this->assertEquals(\api\Log::PUT, $eLogApi['requestMethod'], 'la ligne renvoie à l\'appel PUT');
		$this->assertEquals('bankAccount/{id}', $eLogApi['route'], 'route de l\'appel');

		$eLogAfter = \securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_IMPORT, '2026-03');

		$this->assertEquals(\securing\Log::CRON, $eLogAfter['channel'], 'canal après l\'appel');
		$this->assertEquals(NULL, $eLogAfter['apiLog'], 'aucun appel après la fin de run()');

	}

	/** La suppression n'est pas exposée : elle emporterait les mouvements et les imports du compte. */
	public function testDeleteIsNotExposed(): void {

		$response = $this->callApi('DELETE', 'bankAccount/{id}', get: ['id' => 999999999]);

		$this->assertEquals(405, $response['status']);
		$this->assertEquals('method_not_allowed', $response['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'bankAccount/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testValidationErrorDuplicateDescription(): void {

		$body = [
			'description' => 'Compte bancaire en double API '.uniqid(),
			'accountNumber' => NULL
		];

		$this->assertEquals(201, $this->callApi('POST', 'bankAccount', body: $body)['status']);

		$response = $this->callApi('POST', 'bankAccount', body: $body);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

}
?>
