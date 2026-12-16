<?php
namespace selling;

/**
 * Les tuiles des catégories de la liste des clients, qui ont remplacé les onglets par type.
 *
 * Une tuile compte les clients actifs d'une catégorie : particuliers, professionnels, points de vente, un point de
 * vente comptant à part bien qu'il soit un client particulier par son type. Les tuiles ne se montrent que si plus
 * d'une catégorie compte des clients actifs, une seule ne triant rien, et le même drapeau teinte les numéros
 * (`page/index.p.php`). Les comptes ignorent la recherche, et une fiche absorbée par une fusion n'y entre pas.
 *
 * Le décor est celui du catalogue (`CatalogFixtureTest`) : un particulier et un point de vente montés dans la
 * transaction de la méthode, puis deux professionnels, dont un à destination d'un point de vente, et un client
 * désactivé. Les comptes se lisent par différence avec ceux de la structure avant le décor, pour ne rien supposer des
 * clients qu'elle porte déjà.
 *
 * Lancement : dev/test package=selling file=CustomerListView
 */
class CustomerListViewTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	private function createPro(?string $destination = NULL): Customer {

		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRO,
			'destination' => $destination,
			'name' => 'Professionnel du décor '.uniqid(),
			'commercialName' => 'Professionnel du décor',
			'email' => 'customer-list-view-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		CustomerLib::create($eCustomer);

		return CustomerLib::getById($eCustomer['id']);

	}

	public function testCountsByCategory(): void {

		$countsBefore = CustomerLib::getCountsByCategory($this->eStructure);

		$this->getCustomer();
		$this->getCustomerOther();
		$this->createPro();
		$this->createPro(Customer::COLLECTIVE);

		$eCustomerInactive = $this->createPro();
		$eCustomerInactive['status'] = Customer::INACTIVE;
		CustomerLib::update($eCustomerInactive, ['status']);

		$counts = CustomerLib::getCountsByCategory($this->eStructure);

		$this->assertEquals($countsBefore[Customer::PRIVATE] + 1, $counts[Customer::PRIVATE], 'le particulier du décor compte parmi les particuliers');
		$this->assertEquals($countsBefore[Customer::COLLECTIVE] + 1, $counts[Customer::COLLECTIVE], 'le point de vente compte à part, et non parmi les particuliers');
		$this->assertEquals($countsBefore[Customer::PRO] + 2, $counts[Customer::PRO], 'deux des trois professionnels comptent : celui d\'un point de vente reste un professionnel, comme dans la liste filtrée, et le désactivé n\'a pas de tuile');

	}

	public function testSeveralCategories(): void {

		$this->assertFalse(CustomerLib::hasSeveralCategories([Customer::PRIVATE => 0, Customer::PRO => 0, Customer::COLLECTIVE => 0]), 'aucun client actif : pas de tuile');
		$this->assertFalse(CustomerLib::hasSeveralCategories([Customer::PRIVATE => 0, Customer::PRO => 4, Customer::COLLECTIVE => 0]), 'une seule catégorie : ses tuiles rendraient la liste entière');
		$this->assertTrue(CustomerLib::hasSeveralCategories([Customer::PRIVATE => 3, Customer::PRO => 0, Customer::COLLECTIVE => 1]), 'des particuliers et un point de vente : deux tuiles');

	}


	/**
	 * Une structure dont tous les clients sont désactivés ne voit pas l'affiche de départ mais sa liste vide, qui mène
	 * vers eux (`view/index.v.php`). Une fiche absorbée par une fusion, inactive elle aussi, ne compte pas.
	 */
	public function testHasInactive(): void {

		// Les désactivés que la structure porte déjà repassent actifs dans la transaction, pour partir d'aucun.
		Customer::model()
			->whereStructure($this->eStructure)
			->whereMergedTo(NULL)
			->whereStatus(Customer::INACTIVE)
			->update(['status' => Customer::ACTIVE]);

		$this->assertFalse(CustomerLib::hasInactive($this->eStructure), 'aucun client désactivé');

		$eCustomerKept = $this->createPro();
		$eCustomerMerged = $this->createPro();

		// La seule trace de la fusion que lit `hasInactive()`, sans les reprises de `CustomerMergeLib::merge()` que ce test n'éprouve pas.
		Customer::model()->update($eCustomerMerged, ['status' => Customer::INACTIVE, 'mergedTo' => $eCustomerKept]);

		$this->assertFalse(CustomerLib::hasInactive($this->eStructure), 'une fiche absorbée par une fusion n\'est plus un client');

		$eCustomerKept['status'] = Customer::INACTIVE;
		CustomerLib::update($eCustomerKept, ['status']);

		$this->assertTrue(CustomerLib::hasInactive($this->eStructure), 'un client désactivé');

	}

}
?>
