<?php
namespace payment;

/**
 * Test bout-en-bout de l'API publique payment\Method (commercialisation/payment/api/Method_0_1beta.a.php).
 *
 * Lancement : dev/test package=payment file=MethodApi
 */
class MethodApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new MethodModel();
	}

	public function testList(): void {

		$response = $this->callApi('GET', 'paymentMethodList', get: ['start' => 1, 'limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue($response['body']['count'] > 0);

	}

	/** Le catalogue commun (structure NULL) est recopié à chaque structure : il ne sort jamais tel quel. */
	public function testListOnlyReturnsStructureMethods(): void {

		$create = $this->callApi('POST', 'paymentMethod', body: ['name' => 'TEST API moyen '.uniqid()]);

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('GET', 'paymentMethodList', get: ['limit' => 500]);

		$ids = Method::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->getCollection()
			->getIds();

		$this->assertEquals(count($ids), $response['body']['count']);

		foreach($response['body']['list'] as $method) {
			$this->assertTrue(in_array($method['id'], $ids));
		}

		$listed = array_column($response['body']['list'], 'id');

		$this->assertTrue(in_array($create['body']['id'], $listed), 'la liste rend le moyen créé');

		$shared = Method::model()
			->select(['id'])
			->whereStructure(NULL)
			->getCollection()
			->getIds();

		$this->assertTrue($shared !== [], 'le catalogue commun porte des moyens');
		$this->assertEquals([], array_values(array_intersect($shared, $listed)), 'aucun moyen du catalogue commun ne sort');

	}

	public function testCreateReadUpdateDelete(): void {

		$name = 'TEST API moyen '.uniqid();

		$create = $this->callApi('POST', 'paymentMethod', body: ['name' => $name]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($name, $create['body']['name'] ?? NULL);
		$this->assertEquals(NULL, $create['body']['fqn']);
		$this->assertEquals(Method::ACTIVE, $create['body']['status'] ?? NULL);

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'paymentMethod/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($name, $read['body']['name'] ?? NULL);

		$update = $this->callApi('PUT', 'paymentMethod/{id}', body: [
			'properties' => ['name'],
			'name' => $name.' modifié'
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals($name.' modifié', $update['body']['name'] ?? NULL);

		$delete = $this->callApi('DELETE', 'paymentMethod/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);
		$this->assertEquals(404, $this->callApi('GET', 'paymentMethod/{id}', get: ['id' => $id])['status']);

	}

	/**
	 * La liste des clients à qui le virement se limite, posée par l'API avec un client de la structure et un d'une autre :
	 * l'écriture va au bout, garde le premier et écarte le second (`CustomerLib::buildCollection()`), comme l'écran.
	 */
	public function testUpdateRestrictionsDiscardsForeignCustomer(): void {

		MethodLib::duplicateForStructure($this->eStructure);
		MethodLib::deleteCache($this->eStructure);

		$eMethod = MethodLib::getByFqn($this->eStructure, MethodLib::TRANSFER);

		$eCustomer = $this->createCustomer($this->eStructure);
		$eCustomerForeign = $this->createCustomer(\structure\StructureLib::getById(\structure\FixtureLib::F2));

		$response = $this->callApi('PUT', 'paymentMethod/{id}', body: [
			'properties' => ['limitCustomers'],
			'limitCustomers' => [$eCustomer['id'], $eCustomerForeign['id']],
		], get: ['id' => $eMethod['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eCustomer['id']], Method::model()->select(['limitCustomers'])->whereId($eMethod['id'])->get()['limitCustomers'], 'le client de la structure est gardé, celui de l\'autre écarté');

	}

	/** Un client particulier de la structure, sans compte. */
	private function createCustomer(\structure\Structure $eStructure): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => 'Client',
			'lastName' => 'API '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build() : il jugerait le nom et l'adresse saisis, que le test fixe à des valeurs valides
		\selling\CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	/** Un moyen de paiement du système (fqn renseigné) ne se supprime pas. */
	public function testDeleteRejectsSystemMethod(): void {

		$eMethod = Method::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->where('fqn IS NOT NULL')
			->get();

		$this->assertTrue($eMethod->notEmpty());

		$response = $this->callApi('DELETE', 'paymentMethod/{id}', get: ['id' => $eMethod['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_delete', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Un moyen fourni par défaut ne s'éteint pas non plus par la bande : `acceptDelete()` refuse le
	 * geste de suppression, mais `status` reste modifiable, et sans cette règle un `PUT` y poserait la
	 * valeur supprimée que le geste interdit. Seuls actif et inactif y sont admis (décidé le 16/09).
	 */
	public function testUpdateRejectsDeletedOnSystemMethod(): void {

		$eMethod = Method::model()
			->select(['id', 'status'])
			->whereStructure($this->eStructure)
			->where('fqn IS NOT NULL')
			->whereFqn('NOT IN', MethodLib::PARTNER_CARDS)
			->get();

		$this->assertTrue($eMethod->notEmpty());

		$response = $this->callApi('PUT', 'paymentMethod/{id}', body: [
			'properties' => ['status'],
			'status' => Method::DELETED
		], get: ['id' => $eMethod['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals($eMethod['status'], Method::model()->select(['status'])->whereId($eMethod['id'])->get()['status'], 'le statut en base n\'a pas bougé');

	}

	/** Le pendant du refus : les deux valeurs admises passent, sans quoi la règle interdirait tout. */
	public function testUpdateAcceptsActiveAndInactiveOnSystemMethod(): void {

		$eMethod = Method::model()
			->select(['id', 'status'])
			->whereStructure($this->eStructure)
			->where('fqn IS NOT NULL')
			->whereFqn('NOT IN', [MethodLib::WALLET, ...MethodLib::PARTNER_CARDS])
			->get();

		$this->assertTrue($eMethod->notEmpty());

		foreach([Method::INACTIVE, Method::ACTIVE] as $status) {

			$response = $this->callApi('PUT', 'paymentMethod/{id}', body: [
				'properties' => ['status'],
				'status' => $status
			], get: ['id' => $eMethod['id']]);

			$this->assertEquals(200, $response['status'], 'le statut '.$status.' est accepté');
			$this->assertEquals($status, $response['body']['status'] ?? NULL);

		}

	}

	/**
	 * L'état du mode « carte en ligne » ne se change pas à la main : un `PUT` le laisse tel quel, dans les deux sens
	 * (décidé le 2026-11-26). Le mode par SumUp, qui dépend du compte relié, est éprouvé avec son connecteur
	 * (`connector/sumup/test/SumupUnlinked.t.php`).
	 */
	public function testUpdateKeepsStatusOnOnlineCard(): void {

		$eMethod = Method::model()
			->select(['id', 'status'])
			->whereStructure($this->eStructure)
			->whereFqn(MethodLib::ONLINE_CARD)
			->get();

		$this->assertTrue($eMethod->notEmpty());

		foreach([Method::INACTIVE, Method::ACTIVE] as $status) {

			$this->callApi('PUT', 'paymentMethod/{id}', body: [
				'properties' => ['status'],
				'status' => $status
			], get: ['id' => $eMethod['id']]);

			$this->assertEquals($eMethod['status'], Method::model()->select(['status'])->whereId($eMethod['id'])->get()['status'], 'demandé '.$status.' : le statut en base n\'a pas bougé');

		}

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'paymentMethod/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
