<?php
namespace selling;

/**
 * Le champ Groupe du formulaire client porte le type pour lequel il a été rendu (`groupsType`). Enregistrer pendant
 * qu'il se recharge pour une autre catégorie postait les groupes de l'ancienne, vidés quand la catégorie change, et la
 * fiche perdait ses groupes. L'envoi est refusé quand ce type diffère du type posté, à la création comme à la
 * modification ; sans ce champ (API), rien ne change.
 *
 * Les groupes et le client sont semés dans la transaction de la méthode, annulée au `tearDown()`.
 *
 * Lancement : dev/test package=selling file=CustomerGroupTypePosted
 */
class CustomerGroupTypePostedTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	public function tearDown(): void {

		$_POST = [];

		parent::tearDown();

	}

	private function createGroup(string $type): CustomerGroup {

		$eCustomerGroup = new CustomerGroup([
			'structure' => $this->eStructure,
			'name' => 'zzGroupTypePosted'.$type,
			'color' => '#336699',
			'type' => $type,
		]);

		CustomerGroupLib::create($eCustomerGroup);

		return $eCustomerGroup;

	}

	private function buildCreate(array $input): array {

		$country = $this->eStructure['legalCountry']['id'];

		$_POST = $input + [
			'commercialName' => 'zzGroupTypePosted',
			'name' => 'zzGroupTypePosted',
			'deliveryCountry' => $country,
			'invoiceCountry' => $country,
			'vatApplication' => Customer::NORMAL,
		];

		$eCustomer = new Customer(['structure' => $this->eStructure, 'user' => new \user\User()]);

		$fw = new \FailWatch();

		$eCustomer->build(CustomerLib::getPropertiesCreate()($eCustomer), $_POST, new \PropertyList('create'));

		return [$eCustomer, $fw];

	}

	public function testCreateRefusesFieldRenderedForAnotherType(): void {

		$eCustomerGroup = $this->createGroup(Customer::PRO);

		[, $fw] = $this->buildCreate(['category' => Customer::PRO, 'groups' => [$eCustomerGroup['id']], 'groupsType' => Customer::PRIVATE]);
		$this->assertTrue($fw->has('Customer::groups.rendered'), 'un champ rendu pour un particulier sous un professionnel est refusé');

		[, $fw] = $this->buildCreate(['category' => Customer::PRO, 'groups' => [], 'groupsType' => '']);
		$this->assertTrue($fw->has('Customer::groups.rendered'), 'un champ rendu avant tout choix de catégorie aussi');

		[$eCustomer, $fw] = $this->buildCreate(['category' => Customer::PRO, 'groups' => [$eCustomerGroup['id']], 'groupsType' => Customer::PRO]);
		$this->assertFalse($fw->ko(), 'un champ rendu pour la catégorie postée est accepté');
		$this->assertEquals([$eCustomerGroup['id']], $eCustomer['groups'], 'et ses groupes posés');

		[$eCustomer, $fw] = $this->buildCreate(['category' => Customer::PRO, 'groups' => [$eCustomerGroup['id']]]);
		$this->assertFalse($fw->ko(), 'un envoi sans le champ, comme celui de l\'API, n\'est pas jugé');
		$this->assertEquals([$eCustomerGroup['id']], $eCustomer['groups'], 'et ses groupes posés');

	}

	public function testUpdateRefusesFieldRenderedForAnotherType(): void {

		$eCustomerGroup = $this->createGroup(Customer::PRO);

		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRO,
			'destination' => Customer::INDIVIDUAL,
			'commercialName' => 'zzGroupTypePosted',
			'name' => 'zzGroupTypePosted',
			'invoiceCountry' => $this->eStructure['legalCountry'],
			'deliveryCountry' => $this->eStructure['legalCountry'],
			'groups' => [$eCustomerGroup['id']],
			'user' => new \user\User()
		]);

		CustomerLib::create($eCustomer);

		// Le même envoi, champ rendu pour un particulier pendant un aller-retour Professionnel, Particulier,
		// Professionnel : sans `groupsType`, il est reçu comme un client décoché de tous ses groupes. C'est la perte
		// que la garde empêche, et ce qui prouve qu'elle seule refuse le second envoi
		foreach([NULL, Customer::PRIVATE] as $groupsType) {

			$eCustomerUpdated = CustomerLib::getById($eCustomer['id']);

			$_POST = ['category' => Customer::PRO, 'groups' => []] + ($groupsType === NULL ? [] : ['groupsType' => $groupsType]);

			$fw = new \FailWatch();

			$eCustomerUpdated->build(['category', 'groups'], $_POST, new \PropertyList('update'));

			if($groupsType === NULL) {
				$this->assertFalse($fw->ko(), 'sans le champ, l\'envoi est accepté');
				$this->assertEquals([], $eCustomerUpdated['groups'], 'et viderait les groupes du client');
			} else {
				$this->assertTrue($fw->has('Customer::groups.rendered'), 'avec le champ rendu pour un particulier, l\'envoi est refusé');
			}

		}

		$this->assertEquals([$eCustomerGroup['id']], CustomerLib::getById($eCustomer['id'])['groups'], 'le client garde ses groupes en base');

	}

	/**
	 * Un particulier passé en Professionnel porte un champ rendu pour un professionnel. Quand le passage est refusé
	 * (`category.pass` pour un abonnement en cours, `category.name` ici sans nom commercial), le client garde son type
	 * de particulier, et seul ce refus se montre.
	 */
	public function testUpdateCategoryRefusedDoesNotRefuseGroups(): void {

		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
			'firstName' => 'zzGroupTypePosted',
			'lastName' => 'zzGroupTypePosted',
			'name' => 'zzGroupTypePosted',
			'invoiceCountry' => $this->eStructure['legalCountry'],
			'deliveryCountry' => $this->eStructure['legalCountry'],
			'user' => new \user\User()
		]);

		CustomerLib::create($eCustomer);

		$eCustomerUpdated = CustomerLib::getById($eCustomer['id']);

		$_POST = ['category' => Customer::PRO, 'groupsType' => Customer::PRO];

		$fw = new \FailWatch();

		$eCustomerUpdated->build(['category', 'groups'], $_POST, new \PropertyList('update'));

		$this->assertTrue($fw->has('Customer::category.name'), 'le passage en professionnel sans nom commercial est refusé');
		$this->assertFalse($fw->has('Customer::groups.rendered'), 'et le champ rendu pour la catégorie postée ne l\'est pas');

	}

}
?>
