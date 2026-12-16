<?php
namespace selling;

/**
 * Test bout-en-bout de l'API publique selling\Customer (commercialisation/selling/api/Customer_0_1beta.a.php).
 *
 * Les clients que les listes rendent sont posés sur le décor du catalogue
 * (`\catalog\CatalogFixtureTest`), un par catégorie, dans la transaction de la méthode.
 *
 * Lancement : dev/test package=selling file=CustomerApi
 */
class CustomerApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	/**
	 * Le corps complet attendu à la création comme à la modification : le framework exige chaque
	 * propriété construite, y compris celles qui n'ont pas de valeur. Les champs propres à une
	 * catégorie (contactName pour un professionnel, electronicAddress selon la facturation
	 * électronique) sont toujours envoyés, convertProperties() ignorant ce qui n'est pas dans la
	 * liste du moment.
	 */
	private function getBody(string $category, array $override = []): array {

		$country = $this->eStructure['legalCountry']['id'];

		return $override + [
			'category' => $category,
			'firstName' => 'Test',
			'lastName' => 'API '.uniqid(),
			'commercialName' => 'TEST API société '.uniqid(),
			'name' => 'TEST API point de vente '.uniqid(),
			'legalName' => NULL,
			'contactName' => NULL,
			'deliveryCountry' => $country,
			'invoiceCountry' => $country,
			'walletEnabled' => FALSE,
			'invoiceStreet1' => NULL,
			'invoiceStreet2' => NULL,
			'invoicePostcode' => NULL,
			'invoiceCity' => NULL,
			'deliveryStreet1' => NULL,
			'deliveryStreet2' => NULL,
			'deliveryPostcode' => NULL,
			'deliveryCity' => NULL,
			'siret' => NULL,
			'vatNumber' => NULL,
			'vatApplication' => Customer::NORMAL,
			'electronicAddress' => NULL,
			'email' => NULL,
			'phone' => NULL,
			'defaultPaymentMethod' => NULL,
			'discount' => 0,
			'groups' => [],
			'color' => NULL,
			'orderFormEmail' => NULL,
			'deliveryNoteEmail' => NULL,
			'invoiceEmail' => NULL
		];

	}

	/**
	 * Un client de chaque catégorie, plus un client rattaché à un groupe, relus tels que l'application
	 * les sélectionne. Le professionnel du décor livre un point de vente, ce qui le range parmi les
	 * collectifs : le professionnel de la catégorie PRO est posé ici, par l'API.
	 */
	private function getCustomers(): \Collection {

		$create = $this->callApi('POST', 'customer', body: $this->getBody(Customer::PRO, [
			'contactName' => 'Jeanne Test'
		]));

		$this->assertEquals(201, $create['status'], 'le professionnel du cas est créé');

		$ids = [
			$this->getCustomer()['id'],
			$this->getCustomerOther()['id'],
			$this->getCustomerPro()['id'],
			$this->getCustomerInGroup()['id'],
			$create['body']['id'],
		];

		return Customer::model()
			->select(Customer::getSelection())
			->whereId('IN', $ids)
			->getCollection();

	}

	public function testList(): void {

		$this->getCustomers();

		$response = $this->callApi('GET', 'customerList', get: ['start' => 1, 'limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue($response['body']['count'] > 0);

	}

	public function testListOnlyReturnsStructureCustomers(): void {

		$this->getCustomers();

		// Un client de la seconde structure du décor, que la liste doit écarter. Il est inséré par le
		// modèle et non par `CustomerLib::create()`, qui connecterait la base de cette structure et la
		// migrerait hors de la transaction du test ; `build()` n'a ici aucune saisie à valider.
		$eCustomerOther = new Customer([
			'structure' => new \structure\Structure(['id' => \structure\FixtureLib::F2]),
			'type' => Customer::PRIVATE,
			'destination' => Customer::COLLECTIVE,
			'name' => 'Client de la seconde structure '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		$this->inStructure($eCustomerOther['structure'], fn() => Customer::model()->insert($eCustomerOther));

		$response = $this->callApi('GET', 'customerList', get: ['limit' => 500]);

		$this->assertFalse(in_array($eCustomerOther['id'], array_column($response['body']['list'], 'id')), 'le client de la seconde structure est écarté de la liste');

		$ids = Customer::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->getCollection()
			->getIds();

		$this->assertTrue(count($ids) >= 5, 'les cinq clients posés comptent dans le total de la structure');
		$this->assertEquals(count($ids), $response['body']['count']);

		foreach($response['body']['list'] as $customer) {
			$this->assertTrue(in_array($customer['id'], $ids));
		}

	}

	/** La catégorie est calculée à la lecture, elle ne se lit pas dans une colonne. */
	public function testListReturnsCategory(): void {

		$this->getCustomers();

		$response = $this->callApi('GET', 'customerList', get: ['limit' => 50]);

		$categories = array_values(array_unique(array_column($response['body']['list'], 'category')));
		sort($categories);

		$this->assertEquals([Customer::COLLECTIVE, Customer::PRIVATE, Customer::PRO], $categories, 'les trois catégories posées sortent de la liste');

		foreach($response['body']['list'] as $customer) {
			$this->assertTrue(in_array($customer['category'], [Customer::PRIVATE, Customer::PRO, Customer::COLLECTIVE]));
		}

	}

	public function testCreateReadUpdateDelete(): void {

		$create = $this->callApi('POST', 'customer', body: $this->getBody(Customer::PRIVATE, [
			'firstName' => 'Jeanne',
			'lastName' => 'TEST API '.uniqid()
		]));

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(Customer::PRIVATE, $create['body']['category'] ?? NULL);
		$this->assertEquals(Customer::PRIVATE, $create['body']['type'] ?? NULL);
		$this->assertEquals(Customer::ACTIVE, $create['body']['status'] ?? NULL);

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'customer/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals(Customer::PRIVATE, $read['body']['category'] ?? NULL);

		$update = $this->callApi('PUT', 'customer/{id}', body: [
			'properties' => ['phone'],
			'phone' => '0199000405'
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('0199000405', $update['body']['phone'] ?? NULL);

		$delete = $this->callApi('DELETE', 'customer/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);
		$this->assertEquals(404, $this->callApi('GET', 'customer/{id}', get: ['id' => $id])['status']);

	}

	/** Un professionnel construit d'autres champs qu'un particulier, dont son nom commercial. */
	public function testCreatePro(): void {

		$commercialName = 'TEST API société '.uniqid();

		$create = $this->callApi('POST', 'customer', body: $this->getBody(Customer::PRO, [
			'commercialName' => $commercialName,
			'contactName' => 'Jeanne Test'
		]));

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(Customer::PRO, $create['body']['category'] ?? NULL);
		$this->assertEquals(Customer::PRO, $create['body']['type'] ?? NULL);
		$this->assertEquals($commercialName, $create['body']['commercialName'] ?? NULL);
		$this->assertEquals('Jeanne Test', $create['body']['contactName'] ?? NULL);

	}

	/**
	 * L'adresse de facturation électronique d'un professionnel reste facultative par l'API sur une structure qui
	 * facture : un corps qui ne la porte pas crée le client sans adresse, au lieu d'être refusé par
	 * `Customer::electronicAddress.missing`.
	 */
	public function testCreateProWithoutElectronicAddress(): void {

		if($this->assertDecorPresent($this->eStructure->acceptInvoicing(), 'la structure du décor facture, sans quoi l\'adresse ne se construit pas') === FALSE) {
			return;
		}

		$body = $this->getBody(Customer::PRO);
		unset($body['electronicAddress']);

		$create = $this->callApi('POST', 'customer', body: $body);

		$this->assertEquals(201, $create['status'], 'un professionnel se crée sans adresse électronique dans le corps');
		$this->assertEquals(NULL, $create['body']['electronicAddress'] ?? NULL);

	}

	/** De même, un PUT complet d'un professionnel qui ne la porte pas modifie le client au lieu d'être refusé. */
	public function testUpdateProWithoutElectronicAddress(): void {

		if($this->assertDecorPresent($this->eStructure->acceptInvoicing(), 'la structure du décor facture, sans quoi l\'adresse ne se construit pas') === FALSE) {
			return;
		}

		$body = $this->getBody(Customer::PRO);
		unset($body['electronicAddress']);

		$create = $this->callApi('POST', 'customer', body: $body);

		$update = $this->callApi('PUT', 'customer/{id}', body: ['contactName' => 'Jeanne Test'] + $body, get: ['id' => $create['body']['id'] ?? NULL]);

		$this->assertEquals(200, $update['status'], 'un PUT complet d\'un professionnel passe sans adresse électronique dans le corps');
		$this->assertEquals('Jeanne Test', $update['body']['contactName'] ?? NULL);
		$this->assertEquals(NULL, $update['body']['electronicAddress'] ?? NULL);

		// Un client qui a une adresse la garde : le corps qui ne la porte pas reprend celle qui est en base
		$create = $this->callApi('POST', 'customer', body: $this->getBody(Customer::PRO, [
			'siret' => '12345678901234',
			'electronicAddress' => '123456789'
		]));

		$this->assertEquals(201, $create['status']);

		$update = $this->callApi('PUT', 'customer/{id}', body: ['contactName' => 'Jeanne Test', 'siret' => '12345678901234'] + $body, get: ['id' => $create['body']['id'] ?? NULL]);

		$this->assertEquals(200, $update['status'], 'un PUT complet sans la clé garde l\'adresse du client');
		$this->assertEquals('123456789', $update['body']['electronicAddress'] ?? NULL);

	}

	/** Postée, l'adresse se construit et se refuse comme au formulaire : sans SIRET, par le message qui le réclame. */
	public function testCreateProRejectsElectronicAddressWithoutSiret(): void {

		if($this->assertDecorPresent($this->eStructure->acceptInvoicing(), 'la structure du décor facture, sans quoi l\'adresse ne se construit pas') === FALSE) {
			return;
		}

		$response = $this->callApi('POST', 'customer', body: $this->getBody(Customer::PRO, [
			'electronicAddress' => '123456789'
		]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals(['Customer::electronicAddress.siret'], array_column($response['body'], 'code'), 'l\'adresse sans SIRET est le seul refus');

	}

	/**
	 * Le message du refus d'un numéro de TVA est une closure, et il porte du HTML pour l'écran : sous une
	 * clé, il sort résolu et en texte.
	 */
	public function testCreateRejectsInvalidVatNumberWithTextMessage(): void {

		$response = $this->callApi('POST', 'customer', body: $this->getBody(Customer::PRO, [
			'vatNumber' => 'FR00'
		]));

		$this->assertEquals(400, $response['status']);

		$errors = array_column($response['body'], 'message', 'code');

		$this->assertTrue(array_key_exists('Customer::vatNumber.check', $errors), 'le refus porte le nom de son contrôle');

		$message = $errors['Customer::vatNumber.check'] ?? NULL;

		$this->assertTrue(is_string($message) and $message !== '', 'le message est un texte non vide');
		$this->assertEquals(strip_tags((string)$message), $message, 'le message ne porte aucune balise');

	}

	/** Un point de vente est un particulier collectif : il n'a qu'un nom, et pas d'adresse de facturation. */
	public function testCreateCollective(): void {

		$name = 'TEST API point de vente '.uniqid();

		$create = $this->callApi('POST', 'customer', body: $this->getBody(Customer::COLLECTIVE, [
			'name' => $name
		]));

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(Customer::COLLECTIVE, $create['body']['category'] ?? NULL);
		$this->assertEquals(Customer::PRIVATE, $create['body']['type'] ?? NULL);
		$this->assertEquals($name, $create['body']['name'] ?? NULL);

	}

	/** Sans catégorie, aucun champ n'est construit : c'est le même refus qu'un formulaire web sans type de client. */
	public function testCreateRejectsMissingCategory(): void {

		$body = $this->getBody(Customer::PRIVATE);
		unset($body['category']);

		$response = $this->callApi('POST', 'customer', body: $body);

		$this->assertEquals(400, $response['status']);

	}

	public function testCreateRejectsUnknownCategory(): void {

		$response = $this->callApi('POST', 'customer', body: $this->getBody('particulier'));

		$this->assertEquals(400, $response['status']);

	}

	/**
	 * La catégorie envoyée commande les propriétés construites, comme le champ posté par le web : un
	 * particulier passé en professionnel enregistre alors son contact, que la liste d'un particulier
	 * ne contient pas.
	 */
	public function testUpdateChangesCategory(): void {

		$create = $this->callApi('POST', 'customer', body: $this->getBody(Customer::PRIVATE));
		$id = $create['body']['id'];

		$update = $this->callApi('PUT', 'customer/{id}', body: $this->getBody(Customer::PRO, [
			'contactName' => 'Jeanne Test'
		]), get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(Customer::PRO, $update['body']['category'] ?? NULL);
		$this->assertEquals(Customer::PRO, $update['body']['type'] ?? NULL);
		$this->assertEquals('Jeanne Test', $update['body']['contactName'] ?? NULL);

	}

	/**
	 * Un corps sans catégorie modifie le client dans la sienne : c'est le formulaire d'un point de
	 * vente, qui n'affiche pas le champ. Sans ça, la mise à jour partielle serait impossible.
	 */
	public function testUpdateKeepsCategoryWhenAbsent(): void {

		$create = $this->callApi('POST', 'customer', body: $this->getBody(Customer::COLLECTIVE));
		$id = $create['body']['id'];

		$name = 'TEST API point de vente '.uniqid();

		$update = $this->callApi('PUT', 'customer/{id}', body: [
			'properties' => ['name'],
			'name' => $name
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(Customer::COLLECTIVE, $update['body']['category'] ?? NULL);
		$this->assertEquals($name, $update['body']['name'] ?? NULL);

	}

	/**
	 * Un client ne devient pas un point de vente : la liste d'un point de vente ne contient pas
	 * 'category' à la modification (CustomerLib::getPropertiesDefault()), la demande reste donc sans
	 * effet sur la catégorie, exactement comme un formulaire web où le champ n'est pas proposé.
	 */
	public function testUpdateIgnoresCollective(): void {

		$create = $this->callApi('POST', 'customer', body: $this->getBody(Customer::PRIVATE));
		$id = $create['body']['id'];

		$update = $this->callApi('PUT', 'customer/{id}', body: $this->getBody(Customer::COLLECTIVE), get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(Customer::PRIVATE, $update['body']['category'] ?? NULL);

	}

	/**
	 * Les deux branches de CustomerLib::getPropertiesUpdate() construisent la même chose : le web lit
	 * la catégorie dans $_POST, l'API la lit sur le client, où Customer::getSelection() l'a calculée.
	 */
	public function testPropertiesUpdateMatchesWeb(): void {

		$cCustomer = $this->getCustomers();

		$this->assertEquals(5, $cCustomer->count());

		foreach($cCustomer as $eCustomer) {

			$_POST = [];

			$this->assertEquals(
				CustomerLib::getPropertiesUpdate()($eCustomer),
				CustomerLib::getPropertiesUpdate('api')($eCustomer)
			);

			foreach([Customer::PRIVATE, Customer::PRO, Customer::COLLECTIVE] as $category) {

				$_POST = ['category' => $category];
				$eCustomer['category'] = $category;

				$this->assertEquals(
					CustomerLib::getPropertiesUpdate()($eCustomer),
					CustomerLib::getPropertiesUpdate('api')($eCustomer)
				);

			}

		}

		$_POST = [];

	}

	/**
	 * Une exception qui n'est pas un refus de l'API arrêterait la méthode au premier cas : elle est rendue comme le 500 que le
	 * client reçoit, avec ce qui a levé, pour que le balayage aille au bout et que chaque échec nomme son cas.
	 */
	private function callApiCaught(string $method, string $route, array $body, array $get = []): array {

		try {
			return $this->callApi($method, $route, body: $body, get: $get);
		} catch(\Exception|\Error $e) {
			return ['status' => 500, 'body' => [['code' => get_class($e), 'message' => $e->getMessage()]]];
		}

	}

	/** Le pays refusé n'est pas posé sur le client : les étapes qui le lisent ensuite laissent parler son refus. */
	public function testCreateRejectsNullInvoiceCountry(): void {

		foreach([Customer::PRIVATE, Customer::PRO, Customer::COLLECTIVE] as $category) {

			$response = $this->callApiCaught('POST', 'customer', $this->getBody($category, [
				'invoiceCountry' => NULL,
				'siret' => '12345678901234',
				'vatNumber' => 'FR00123456789',
				'vatApplication' => Customer::INTRACOM,
				'electronicAddress' => '123456789'
			]));

			$this->assertEquals(400, $response['status'], $category.' sans pays de facturation est refusé, pas en erreur');
			$this->assertEquals(['Customer::invoiceCountry.check'], array_column($response['body'], 'code'), $category.' : le pays de facturation est le seul refus');

		}

	}

	/** Le formulaire poste toujours l'application de la TVA, à `normal` pour un particulier : l'API peut la poster vide. */
	public function testCreateNullVatApplication(): void {

		$private = $this->callApiCaught('POST', 'customer', $this->getBody(Customer::PRIVATE, ['vatApplication' => NULL]));

		$this->assertEquals(201, $private['status'], 'un particulier est toujours en TVA normale, quoi qui soit posté');
		$this->assertEquals(Customer::NORMAL, $private['body']['vatApplication'] ?? NULL);

		$pro = $this->callApiCaught('POST', 'customer', $this->getBody(Customer::PRO, ['vatApplication' => NULL]));

		$this->assertEquals(400, $pro['status'], 'un professionnel sans application de la TVA est refusé, pas en erreur');

		$this->assertEquals(['Customer::vatApplication.check'], array_column($pro['body'], 'code'), 'l\'application de la TVA est le seul refus');

	}

	/**
	 * Aucune propriété postée vide ne fait sortir autre chose qu'une création ou un refus, à la création comme à la modification
	 * complète, seule ou avec le pays de facturation vide lui aussi, dont plusieurs étapes dépendent.
	 */
	public function testNullPropertyNeverThrows(): void {

		foreach([Customer::PRIVATE, Customer::PRO, Customer::COLLECTIVE] as $category) {

			$filled = [
				'siret' => '12345678901234',
				'vatNumber' => 'FR00123456789',
				'electronicAddress' => '123456789',
				'invoiceStreet1' => '1 rue du Test',
				'invoicePostcode' => '63000',
				'invoiceCity' => 'Clermont-Ferrand',
				'email' => 'null-'.uniqid().'@example.org',
				'phone' => '0199000405'
			];

			$create = $this->callApiCaught('POST', 'customer', $this->getBody($category));

			$this->assertEquals(201, $create['status'], $category.' : le client à modifier est créé');

			foreach(array_keys($this->getBody($category)) as $property) {

				foreach([[$property => NULL], [$property => NULL, 'invoiceCountry' => NULL]] as $override) {

					$case = $category.', '.implode(' et ', array_keys($override)).' à null';

					$response = $this->callApiCaught('POST', 'customer', $this->getBody($category, $override + $filled));

					$this->assertTrue(in_array($response['status'], [201, 400]), $case.' à la création : '.$response['status'].' '.json_encode($response['body']));

					$response = $this->callApiCaught('PUT', 'customer/{id}', $this->getBody($category, $override + $filled), ['id' => $create['body']['id']]);

					$this->assertTrue(in_array($response['status'], [200, 400]), $case.' à la modification : '.$response['status'].' '.json_encode($response['body']));

				}

			}

		}

	}

	/**
	 * Aucune propriété postée dans un autre type que le sien (un texte, un nombre, un booléen, un tableau) ne fait sortir autre chose
	 * qu'une création ou un refus, à la création comme à la modification complète.
	 */
	public function testMistypedPropertyNeverThrows(): void {

		foreach([Customer::PRIVATE, Customer::PRO, Customer::COLLECTIVE] as $category) {

			$create = $this->callApiCaught('POST', 'customer', $this->getBody($category));

			$this->assertEquals(201, $create['status'], $category.' : le client à modifier est créé');

			foreach(array_keys($this->getBody($category)) as $property) {

				foreach(['zz', 12, TRUE, ['zz']] as $value) {

					$case = $category.', '.$property.' à '.json_encode($value);

					$response = $this->callApiCaught('POST', 'customer', $this->getBody($category, [$property => $value]));

					$this->assertTrue(in_array($response['status'], [201, 400]), $case.' à la création : '.$response['status'].' '.json_encode($response['body']));

					$response = $this->callApiCaught('PUT', 'customer/{id}', $this->getBody($category, [$property => $value]), ['id' => $create['body']['id']]);

					$this->assertTrue(in_array($response['status'], [200, 400]), $case.' à la modification : '.$response['status'].' '.json_encode($response['body']));

				}

			}

		}

	}

	/** Un tableau posté là où un texte ou un oui/non est attendu est refusé sous le nom de son champ, sans autre refus. */
	public function testCreateRejectsArrayValue(): void {

		foreach([
			'category' => 'Customer::category.check',
			'walletEnabled' => 'Customer::walletEnabled.check',
			'vatNumber' => 'Customer::vatNumber.array'
		] as $property => $code) {

			$response = $this->callApiCaught('POST', 'customer', $this->getBody(Customer::PRO, [$property => ['zz']]));

			$this->assertEquals(400, $response['status'], $property.' en tableau est refusé, pas en erreur');
			$this->assertEquals([$code], array_column($response['body'], 'code'), $property.' en tableau : son refus est le seul');

		}

		// L'autoliquidation lit le numéro de TVA : refusé, il n'est pas posé sur le client
		$response = $this->callApiCaught('POST', 'customer', $this->getBody(Customer::PRO, [
			'invoiceCountry' => \user\CountryLib::getByCode('BE')['id'],
			'vatApplication' => Customer::INTRACOM,
			'vatNumber' => ['zz']
		]));

		$this->assertEquals(400, $response['status'], 'vatNumber en tableau sous autoliquidation est refusé, pas en erreur');
		$this->assertEquals(['Customer::vatNumber.array'], array_column($response['body'], 'code'), 'vatNumber en tableau sous autoliquidation : son refus est le seul');

	}

	/** Le cadriciel borne le oui/non de la cagnotte à ses valeurs justes, sans étape du package. */
	public function testCreateWalletEnabledBoundByFramework(): void {

		foreach([
			[TRUE, ['1', TRUE, 1]],
			[FALSE, ['0', FALSE, 0, '', NULL]]
		] as [$expected, $values]) {

			foreach($values as $value) {

				$response = $this->callApiCaught('POST', 'customer', $this->getBody(Customer::PRIVATE, ['walletEnabled' => $value]));

				$this->assertEquals(201, $response['status'], 'walletEnabled à '.json_encode($value).' : '.json_encode($response['body']));

				// `walletEnabled` n'est pas une colonne : la cagnotte ouverte se lit sur `wallet`
				$eCustomer = CustomerLib::getById($response['body']['id']);

				$this->assertEquals($expected, $eCustomer->acceptWallet(), 'walletEnabled à '.json_encode($value).' : cagnotte enregistrée');

			}

		}

		$response = $this->callApiCaught('POST', 'customer', $this->getBody(Customer::PRIVATE, ['walletEnabled' => 'zz']));

		$this->assertEquals(400, $response['status'], 'walletEnabled à "zz" est refusé, pas en erreur');
		$this->assertEquals(['Customer::walletEnabled.check'], array_column($response['body'], 'code'), 'walletEnabled à "zz" : son refus est le seul');

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'customer/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
