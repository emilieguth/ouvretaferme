<?php
namespace selling;

/**
 * Le formulaire de création d'un client propose le groupe dès la création, pour un professionnel comme pour un
 * particulier. Le groupe posté se juge contre la structure du client créé : un groupe d'une autre structure est refusé,
 * et un groupe de l'autre type est écarté, la catégorie étant choisie dans le même envoi. L'API ne construit pas le
 * groupe à la création.
 *
 * Les groupes sont semés dans la transaction de la méthode, annulée au `tearDown()`. Aucun client n'est écrit : il est
 * seulement construit.
 *
 * Lancement : dev/test package=selling file=CustomerCreateGroup
 */
class CustomerCreateGroupTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	public function tearDown(): void {

		$_POST = [];

		parent::tearDown();

	}

	private function createGroup(\structure\Structure $eStructure, string $type): CustomerGroup {

		$eCustomerGroup = new CustomerGroup([
			'structure' => $eStructure,
			'name' => 'zzCreateGroup'.$type,
			'color' => '#336699',
			'type' => $type,
		]);

		CustomerGroupLib::create($eCustomerGroup);

		return $eCustomerGroup;

	}

	private function getInput(string $category, array $groups): array {

		$country = $this->eStructure['legalCountry']['id'];

		return [
			'category' => $category,
			'commercialName' => 'zzCreateGroup',
			'firstName' => 'zz',
			'lastName' => 'zzCreateGroup',
			'name' => 'zzCreateGroup',
			'deliveryCountry' => $country,
			'invoiceCountry' => $country,
			'vatApplication' => Customer::NORMAL,
			'groups' => $groups,
		];

	}

	private function build(string $category, array $groups): array {

		$_POST = $this->getInput($category, $groups);

		$eCustomer = new Customer(['structure' => $this->eStructure, 'user' => new \user\User()]);

		$fw = new \FailWatch();

		$eCustomer->build(CustomerLib::getPropertiesCreate()($eCustomer), $_POST, new \PropertyList('create'));

		return [$eCustomer, $fw];

	}

	public function testWebCreateBuildsGroups(): void {

		foreach([Customer::PRO, Customer::PRIVATE] as $category) {
			$_POST = ['category' => $category];
			$this->assertTrue(in_array('groups', CustomerLib::getPropertiesCreate()(new Customer(['structure' => $this->eStructure])), TRUE), 'le formulaire construit le groupe d\'un client '.$category);
		}

		$_POST = ['category' => Customer::COLLECTIVE];
		$this->assertFalse(in_array('groups', CustomerLib::getPropertiesCreate()(new Customer(['structure' => $this->eStructure])), TRUE), 'un point de vente n\'a pas de groupe');

		$_POST = ['origin' => 'field'];
		$this->assertFalse(in_array('groups', CustomerLib::getPropertiesCreate()(new Customer(['structure' => $this->eStructure])), TRUE), 'le particulier créé depuis un champ n\'a pas de groupe');

		$_POST = [];
		$this->assertFalse(in_array('groups', CustomerLib::getPropertiesCreate('api')(new Customer(['structure' => $this->eStructure, 'category' => Customer::PRO])), TRUE), 'l\'API ne construit pas le groupe à la création');

	}

	public function testGroupOfTheStructureIsKept(): void {

		$eCustomerGroup = $this->createGroup($this->eStructure, Customer::PRO);

		[$eCustomer, $fw] = $this->build(Customer::PRO, [$eCustomerGroup['id']]);

		$this->assertFalse($fw->ko(), 'un groupe de la structure est accepté');
		$this->assertEquals([$eCustomerGroup['id']], $eCustomer['groups'], 'et posé sur le client');

	}

	public function testGroupOfAnotherStructureIsRefused(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$eCustomerGroupForeign = $this->createGroup($this->getStructureForeign(), Customer::PRIVATE);

		[, $fw] = $this->build(Customer::PRIVATE, [$eCustomerGroupForeign['id']]);
		$this->assertTrue($fw->has('Customer::groups.owned'), 'un groupe d\'une autre structure est refusé');

		$eCustomerGroup = $this->createGroup($this->eStructure, Customer::PRIVATE);

		[, $fw] = $this->build(Customer::PRIVATE, [$eCustomerGroup['id'], $eCustomerGroupForeign['id']]);
		$this->assertTrue($fw->has('Customer::groups.owned'), 'y compris mêlé à un groupe de la structure');

	}

	public function testGroupOfTheOtherTypeIsDropped(): void {

		$eCustomerGroupPro = $this->createGroup($this->eStructure, Customer::PRO);
		$eCustomerGroupPrivate = $this->createGroup($this->eStructure, Customer::PRIVATE);

		[$eCustomer, $fw] = $this->build(Customer::PRIVATE, [$eCustomerGroupPro['id'], $eCustomerGroupPrivate['id']]);

		$this->assertFalse($fw->ko(), 'un groupe de l\'autre type n\'est pas un refus, la catégorie étant choisie dans le même envoi');
		$this->assertEquals([$eCustomerGroupPrivate['id']], $eCustomer['groups'], 'il est écarté, le groupe du type du client reste');

	}

}
?>
