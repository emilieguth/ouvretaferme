<?php
namespace selling;

/**
 * Le contact et les trois adresses des documents, comme l'adresse de facturation électronique, n'appartiennent
 * qu'au professionnel. Un client qui passe au particulier les perd (`CustomerLib::update()`), qu'il passe par le
 * formulaire ou par l'API, et un retour au professionnel les retrouve vides. Un particulier créé par l'API ne les
 * reçoit pas, même quand le corps les porte.
 *
 * Tout s'annule avec la transaction de la méthode.
 *
 * Lancement : dev/test package=selling file=CustomerPrivateProFields
 */
class CustomerPrivateProFieldsTest extends \catalog\CatalogFixtureTest {

	const PROPERTIES = ['contactName', 'electronicAddress', 'invoiceEmail', 'deliveryNoteEmail', 'orderFormEmail'];

	const VALUES = [
		'contactName' => 'Jeanne Contact',
		'electronicAddress' => '0225:123456789',
		'invoiceEmail' => 'zztest.particulier.factures@example.org',
		'deliveryNoteEmail' => 'zztest.particulier.livraisons@example.org',
		'orderFormEmail' => 'zztest.particulier.devis@example.org',
	];

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	/**
	 * Un professionnel qui porte les cinq champs. Ils sont écrits par le modèle, sans `build()` : l'adresse
	 * électronique y serait jugée contre l'annuaire de la plateforme, qui n'a rien à voir avec ce que le test
	 * éprouve, et seule compte ici la présence des valeurs.
	 */
	private function createProWithFields(): Customer {

		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRO,
			'destination' => NULL,
			'commercialName' => 'Client pro du passage '.uniqid(),
			'email' => 'zztest.particulier.principal@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		CustomerLib::create($eCustomer);

		Customer::model()->update($eCustomer, self::VALUES);

		$eCustomer = CustomerLib::getById($eCustomer['id']);

		$this->assertEquals(self::VALUES, $eCustomer->extracts(self::PROPERTIES), 'le professionnel porte les cinq champs avant le passage');

		return $eCustomer;

	}

	/**
	 * Le changement de catégorie tel que le formulaire le poste : la catégorie et le nom qu'elle demande.
	 */
	private function changeCategory(Customer $eCustomer, string $category, array $input): void {

		$properties = array_merge(['category'], array_keys($input));

		$fw = new \FailWatch();

		$eCustomer->build($properties, ['category' => $category] + $input, new \PropertyList('update'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		CustomerLib::update($eCustomer, $properties);

	}

	private function getFields(Customer $eCustomer): array {

		return Customer::model()
			->select(self::PROPERTIES)
			->whereId($eCustomer)
			->get()
			->extracts(self::PROPERTIES);

	}

	public function testPrivateEmptiesFields(): void {

		$eCustomer = $this->createProWithFields();

		$this->changeCategory($eCustomer, Customer::PRIVATE, ['firstName' => 'Jeanne', 'lastName' => 'Particulière']);

		$this->assertEquals(array_fill_keys(self::PROPERTIES, NULL), $this->getFields($eCustomer));
		$this->assertEquals(Customer::PRIVATE, CustomerLib::getById($eCustomer['id'])['type']);

	}

	public function testBackToProKeepsFieldsEmpty(): void {

		$eCustomer = $this->createProWithFields();

		$this->changeCategory($eCustomer, Customer::PRIVATE, ['firstName' => 'Jeanne', 'lastName' => 'Particulière']);

		$eCustomer = CustomerLib::getById($eCustomer['id']);

		$this->changeCategory($eCustomer, Customer::PRO, ['commercialName' => 'De retour en pro '.uniqid()]);

		$this->assertEquals(Customer::PRO, CustomerLib::getById($eCustomer['id'])['type']);
		$this->assertEquals(array_fill_keys(self::PROPERTIES, NULL), $this->getFields($eCustomer));

	}

	/**
	 * Un professionnel modifié sans quitter sa catégorie garde ses champs : la catégorie part avec chaque
	 * formulaire de professionnel (`CustomerLib::getPropertiesDefault()`).
	 */
	public function testProStayingProKeepsFields(): void {

		$eCustomer = $this->createProWithFields();

		$this->changeCategory($eCustomer, Customer::PRO, ['commercialName' => 'Toujours pro '.uniqid()]);

		$this->assertEquals(self::VALUES, $this->getFields($eCustomer));

	}

	/**
	 * Le corps complet qu'exige l'API, à la création comme à la modification, avec les cinq champs remplis :
	 * `convertProperties()` ignore ce que la liste de la catégorie ne construit pas.
	 */
	private function getBody(string $category): array {

		$country = $this->eStructure['legalCountry']['id'];

		return [
			'category' => $category,
			'firstName' => 'Jeanne',
			'lastName' => 'API '.uniqid(),
			'commercialName' => 'TEST API société '.uniqid(),
			'name' => NULL,
			'legalName' => NULL,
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
			'email' => NULL,
			'phone' => NULL,
			'defaultPaymentMethod' => NULL,
			'discount' => 0,
			'groups' => [],
			'color' => NULL,
		] + self::VALUES;

	}

	public function testApiPrivateEmptiesFields(): void {

		$eCustomer = $this->createProWithFields();

		$update = $this->callApi('PUT', 'customer/{id}', body: $this->getBody(Customer::PRIVATE), get: ['id' => $eCustomer['id']]);

		$this->assertEquals(200, $update['status'], json_encode($update['body']));
		$this->assertEquals(Customer::PRIVATE, $update['body']['category'] ?? NULL);
		$this->assertEquals(array_fill_keys(self::PROPERTIES, NULL), $this->getFields($eCustomer));

	}

	public function testApiCreatePrivateIgnoresFields(): void {

		$create = $this->callApi('POST', 'customer', body: $this->getBody(Customer::PRIVATE));

		$this->assertEquals(201, $create['status'], json_encode($create['body']));
		$this->assertEquals(array_fill_keys(self::PROPERTIES, NULL), $this->getFields(new Customer(['id' => $create['body']['id']])));

	}

}
?>
