<?php
namespace selling;

/**
 * Les prix d'une vente sont toutes taxes comprises pour un client particulier et hors taxes pour un professionnel :
 * changer son client ne les convertit pas. Une vente ne passe donc qu'à un client de son type, quel que soit celui du
 * client qu'elle quitte (étape `typeChange` de `Sale::properties()`, décidé le 2026-12-10), sur l'écran comme par l'API,
 * qui construisent tous deux `customer` en mise à jour. Une ancienne vente pour les particuliers d'un client
 * professionnel, enregistrée avant le 2026-12-10, passe ainsi à un particulier et pas à un autre professionnel.
 *
 * Décor : les clients de `CatalogFixtureTest` (deux particuliers, un professionnel) et une vente directe de chaque
 * type, montés dans la transaction.
 *
 * Lancement : dev/test package=selling file=SaleCustomerTypeChange
 */
class SaleCustomerTypeChangeTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return Sale::model();
	}

	private function changeCustomer(Sale $eSale, Customer $eCustomer): \FailWatch {

		$eSale = SaleLib::getById($eSale['id']);

		$fw = new \FailWatch();

		$eSale->build(['customer'], ['customer' => $eCustomer['id']], new \PropertyList('update'));

		return $fw;

	}

	/** Hors `build()`, comme `getCustomerPro()` du décor : un second professionnel de la structure. */
	private function createCustomerPro(): Customer {

		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRO,
			'destination' => Customer::COLLECTIVE,
			'name' => 'Restaurant voisin du décor '.uniqid(),
			'email' => 'catalog-fixture-pro-other-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		CustomerLib::create($eCustomer);

		return CustomerLib::getById($eCustomer['id']);

	}

	public function testPrivateToProIsRefused(): void {

		$eSale = $this->createSale($this->getCustomer());

		$this->assertTrue($this->changeCustomer($eSale, $this->getCustomerPro())->has('Sale::customer.typeChange'), 'un particulier ne cède pas sa vente à un professionnel');

	}

	public function testProToPrivateIsRefused(): void {

		$eSale = $this->createSale($this->getCustomerPro(), ['taxes' => Sale::EXCLUDING]);

		$this->assertTrue($this->changeCustomer($eSale, $this->getCustomer())->has('Sale::customer.typeChange'), 'un professionnel ne cède pas sa vente à un particulier');

	}

	public function testAPrivateSaleOfAProFollowsTheTypeOfTheSale(): void {

		$eSale = $this->createSale($this->getCustomerPro(), ['type' => Sale::PRIVATE]);

		$fw = $this->changeCustomer($eSale, $this->getCustomer());

		$this->assertTrue($fw->ok(), 'une vente pour les particuliers d\'un professionnel passe à un particulier, lu : '.json_encode($fw->get()));

		$this->assertTrue($this->changeCustomer($eSale, $this->createCustomerPro())->has('Sale::customer.typeChange'), 'et pas à un autre professionnel');

		$fw = $this->changeCustomer($eSale, $this->getCustomerPro());

		$this->assertTrue($fw->ok(), 'elle garde son client sans refus, lu : '.json_encode($fw->get()));

	}

	public function testSameTypeIsAccepted(): void {

		$eSale = $this->createSale($this->getCustomer());

		$fw = $this->changeCustomer($eSale, $this->getCustomerOther());

		$this->assertTrue($fw->ok(), 'témoin : un particulier cède sa vente à un autre particulier, lu : '.json_encode($fw->get()));

	}

}
?>
