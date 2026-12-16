<?php
namespace thirdParty;

/**
 * Test bout-en-bout de l'API publique thirdParty\ThirdParty (accounting/thirdParty/api/ThirdParty_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Lancement : dev/test package=thirdParty file=ThirdPartyApi
 */
class ThirdPartyApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ThirdPartyModel();
	}

	public function tearDown(): void {

		ThirdPartyLib::$directoryRequest = NULL;

		parent::tearDown();

	}

	/**
	 * Un tiers créé par l'API avec un SIRET, ou qui y reçoit son SIREN, est complété par l'annuaire comme à l'écran
	 * (`ThirdPartyLib::updateFromDirectoryAfterCommit()`). L'annuaire répond par `ThirdPartyLib::$directoryRequest`,
	 * aucun appel ne part.
	 */
	public function testTheDirectoryCompletesAThirdPartyOfTheApi(): void {

		$asked = [];

		ThirdPartyLib::$directoryRequest = function(array $params) use(&$asked): ?string {

			$asked[] = $params['q'];

			return json_encode(['results' => [[
				'siren' => $params['q'],
				'nom_complet' => 'SARL DE L\'ANNUAIRE',
				'nom_raison_sociale' => 'SARL DE L\'ANNUAIRE',
				'nature_juridique' => '5499',
				'statut_diffusion' => 'O',
				'siege' => ['siret' => $params['q'].'00010'],
				'dirigeants' => [],
			]]]);

		};

		$create = $this->callApi('POST', 'thirdParty', body: [
			'name' => 'Tiers annuaire API '.uniqid(),
			'legalName' => NULL,
			'siret' => '00000001800010',
			'siren' => NULL,
			'vatNumber' => NULL,
			'country' => NULL
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(['000000018'], $asked, 'la création interroge l\'annuaire sur le SIREN du SIRET');
		$this->assertEquals(ThirdParty::LEGAL, ThirdParty::model()->whereId($create['body']['id'])->getValue('type'), 'et pose la nature');

		$create = $this->callApi('POST', 'thirdParty', body: [
			'name' => 'Tiers annuaire API sans SIREN '.uniqid(),
			'legalName' => NULL,
			'siret' => NULL,
			'siren' => NULL,
			'vatNumber' => NULL,
			'country' => NULL
		]);

		$this->assertEquals(['000000018'], $asked, 'un tiers sans SIREN n\'appelle rien');

		$update = $this->callApi('PUT', 'thirdParty/{id}', body: ['properties' => ['siren'], 'siren' => '000000026'], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(['000000018', '000000026'], $asked, 'le SIREN posé par l\'API interroge l\'annuaire');
		$this->assertEquals(ThirdParty::LEGAL, ThirdParty::model()->whereId($create['body']['id'])->getValue('type'), 'et pose la nature');

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'thirdPartyList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testCreateReadUpdateDelete(): void {

		$name = 'Tiers de test API '.uniqid();

		$create = $this->callApi('POST', 'thirdParty', body: [
			'name' => $name,
			'legalName' => NULL,
			'siret' => NULL,
			'siren' => NULL,
			'vatNumber' => NULL,
			'country' => NULL
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($name, $create['body']['name'] ?? NULL);
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);
		$this->assertFalse(array_key_exists('createdAt', $create['body']));
		$this->assertFalse(array_key_exists('createdBy', $create['body']));

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'thirdParty/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($name, $read['body']['name'] ?? NULL);

		$nameUpdated = $name.' modifié';

		// country n'est pas dans ThirdPartyLib::getPropertiesUpdate() : non modifiable via l'API
		$update = $this->callApi('PUT', 'thirdParty/{id}', body: [
			'name' => $nameUpdated,
			'legalName' => NULL,
			'siret' => NULL,
			'siren' => NULL,
			'vatNumber' => NULL
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals($nameUpdated, $update['body']['name'] ?? NULL);

		$delete = $this->callApi('DELETE', 'thirdParty/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'thirdParty/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);
		$this->assertEquals('not_found', $readAfterDelete['body'][0]['code'] ?? NULL);

	}

	public function testSiretWithSpaces(): void {

		$siret = (string)random_int(10000000000000, 99999999999999);
		$siretSpaced = substr($siret, 0, 3).' '.substr($siret, 3, 3).' '.substr($siret, 6, 3).' '.substr($siret, 9);

		$create = $this->callApi('POST', 'thirdParty', body: [
			'name' => 'Tiers SIRET API '.uniqid(),
			'legalName' => NULL,
			'siret' => $siretSpaced,
			'siren' => NULL,
			'vatNumber' => NULL,
			'country' => NULL
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($siret, $create['body']['siret'] ?? NULL);

		$list = $this->callApi('GET', 'thirdPartyList', get: ['start' => 1, 'limit' => 20, 'siret' => $siretSpaced]);

		$this->assertEquals(200, $list['status']);
		$this->assertEquals([$create['body']['id']], array_column($list['body']['list'] ?? [], 'id'));

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'thirdParty/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testValidationErrorDuplicateName(): void {

		$body = [
			'name' => 'Tiers en double API '.uniqid(),
			'legalName' => NULL,
			'siret' => NULL,
			'siren' => NULL,
			'vatNumber' => NULL,
			'country' => NULL
		];

		$this->assertEquals(201, $this->callApi('POST', 'thirdParty', body: $body)['status']);

		$response = $this->callApi('POST', 'thirdParty', body: $body);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

	/** Le nom normalisé suit un renommage comme une création (glaçon G1, gestion#C7). */
	public function testRenameRecalculatesNormalizedName(): void {

		$create = $this->callApi('POST', 'thirdParty', body: [
			'name' => 'Boulangerie Dupont '.uniqid(),
			'legalName' => NULL,
			'siret' => NULL,
			'siren' => NULL,
			'vatNumber' => NULL,
			'country' => NULL
		]);

		$this->assertEquals(201, $create['status']);

		$name = 'Fromagerie Martin '.uniqid();

		$update = $this->callApi('PUT', 'thirdParty/{id}', body: ['properties' => ['name'], 'name' => $name], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(ThirdPartyLib::normalizeName($name), ThirdParty::model()->whereId($create['body']['id'])->getValue('normalizedName'), 'les mots du nouveau nom');

	}

}
?>
