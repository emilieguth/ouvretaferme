<?php
namespace journal;

/**
 * Test bout-en-bout de l'API publique journal\JournalCode (accounting/journal/api/JournalCode_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Lancement : dev/test package=journal file=JournalCodeApi
 */
class JournalCodeApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new JournalCodeModel();
	}

	/** Cherche un code de journal à 4 caractères inutilisé (préfixe "ZT", cf JournalCode::build() 'code.check'). */
	private function getUnusedCode(): string {

		for($i = 0; $i < 100; $i++) {

			$code = 'Z'.str_pad((string)$i, 3, '0', STR_PAD_LEFT);

			if(JournalCode::model()->whereCode($code)->exists() === FALSE) {
				return $code;
			}

		}

		throw new \Exception('Aucun code de journal libre trouvé pour le test');

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'journalCodeList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testCreateReadUpdateDelete(): void {

		$code = $this->getUnusedCode();

		$create = $this->callApi('POST', 'journalCode', body: [
			'name' => 'Journal de test API',
			'code' => $code,
			'color' => '#ab12cd',
			'isReversable' => FALSE,
			'isDisplayed' => TRUE,
			'documentNumberAuto' => FALSE
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($code, $create['body']['code'] ?? NULL);
		$this->assertEquals('Journal de test API', $create['body']['name'] ?? NULL);
		$this->assertTrue($create['body']['isCustom'] ?? NULL);
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);
		$this->assertFalse(array_key_exists('createdAt', $create['body']));
		$this->assertFalse(array_key_exists('createdBy', $create['body']));

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'journalCode/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($code, $read['body']['code'] ?? NULL);

		// code n'est pas dans JournalCodeLib::getPropertiesUpdate() : non modifiable via l'API
		$update = $this->callApi('PUT', 'journalCode/{id}', body: [
			'name' => 'Journal de test API modifié',
			'color' => '#123456',
			'isReversable' => TRUE,
			'isDisplayed' => TRUE,
			'documentNumberAuto' => FALSE
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('Journal de test API modifié', $update['body']['name'] ?? NULL);
		$this->assertEquals($code, $update['body']['code'] ?? NULL);

		$delete = $this->callApi('DELETE', 'journalCode/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'journalCode/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);
		$this->assertEquals('not_found', $readAfterDelete['body'][0]['code'] ?? NULL);

	}

	/**
	 * Un journal du plan garde son réglage d'extourne, comme à l'écran où l'interrupteur est grisé
	 * (JournalCode::acceptUpdateNature()). Le corps qui renvoie la valeur en place passe : il le faut
	 * bien, le corps d'une modification portant toutes les propriétés.
	 */
	public function testPlanJournalKeepsItsReversableSetting(): void {

		$eJournalCode = JournalCode::model()
			->select(JournalCode::getSelection())
			->whereIsCustom(FALSE)
			->get();

		$this->assertTrue($eJournalCode->notEmpty(), 'la structure du test porte un journal du plan');

		$body = [
			'name' => $eJournalCode['name'],
			'color' => $eJournalCode['color'],
			'isReversable' => $eJournalCode['isReversable'],
			'isDisplayed' => $eJournalCode['isDisplayed'],
			'documentNumberAuto' => $eJournalCode['documentNumberAuto']
		];

		// Le contrôle sait trouver : le même corps, réglage inchangé, est accepté
		$this->assertEquals(200, $this->callApi('PUT', 'journalCode/{id}', body: $body, get: ['id' => $eJournalCode['id']])['status']);

		$response = $this->callApi('PUT', 'journalCode/{id}', body: ['isReversable' => !$eJournalCode['isReversable']] + $body, get: ['id' => $eJournalCode['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('JournalCode::isReversable.custom', $response['body'][0]['code'] ?? NULL, json_encode($response['body']));

		$this->assertEquals($eJournalCode['isReversable'], JournalCodeLib::getById($eJournalCode['id'])['isReversable'], 'le réglage reste celui du plan');

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'journalCode/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testValidationErrorDuplicateCode(): void {

		$eJournalCode = JournalCode::model()
			->select(['id', 'code'])
			->get();

		$this->assertTrue($eJournalCode->notEmpty());

		$response = $this->callApi('POST', 'journalCode', body: [
			'name' => 'Journal de test API',
			'code' => $eJournalCode['code'],
			'color' => NULL,
			'isReversable' => FALSE,
			'isDisplayed' => TRUE,
			'documentNumberAuto' => FALSE
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

}
?>
