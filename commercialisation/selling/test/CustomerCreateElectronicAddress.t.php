<?php
namespace selling;

/**
 * L'adresse de facturation électronique saisie à la création d'un client professionnel se contrôle comme à sa
 * modification : sans SIRET, elle est refusée, et non enregistrée vide sans rien dire (glaçon toxique du 2026-11-30,
 * `javascript:window.zzXss=1`). La liste des propriétés de la création lit la structure, qui décide si l'adresse
 * se demande (`CustomerLib::getPropertiesDefault()`), au formulaire comme à l'API.
 *
 * Aucune écriture : le client est seulement construit.
 *
 * Lancement : dev/test package=selling file=CustomerCreateElectronicAddress
 */
class CustomerCreateElectronicAddressTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	private function getInput(array $override = []): array {

		$country = $this->eStructure['legalCountry']['id'];

		return $override + [
			'category' => Customer::PRO,
			'commercialName' => 'zzElectronicAddress',
			'name' => 'zzElectronicAddress',
			'legalName' => NULL,
			'contactName' => NULL,
			'deliveryCountry' => $country,
			'invoiceCountry' => $country,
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
			'electronicAddress' => 'javascript:window.zzXss=1',
			'email' => NULL,
			'phone' => NULL,
			'defaultPaymentMethod' => NULL,
		];

	}

	public function testWebCreateAsksTheAddress(): void {

		if($this->assertDecorPresent($this->eStructure->acceptInvoicing(), 'la structure du décor facture, sans quoi aucune adresse ne se demande') === FALSE) {
			return;
		}

		$_POST = $this->getInput();

		$eCustomer = new Customer(['structure' => $this->eStructure, 'user' => new \user\User()]);

		$properties = CustomerLib::getPropertiesCreate()($eCustomer);

		$this->assertTrue(in_array('electronicAddress', $properties, TRUE), 'le formulaire de création construit l\'adresse électronique d\'un professionnel');

		$fw = new \FailWatch();

		$eCustomer->build($properties, $_POST, new \PropertyList('create'));

		$this->assertTrue($fw->has('Customer::electronicAddress.siret'), 'sans SIRET, l\'adresse est refusée par le message qui réclame le SIRET');
		$this->assertFalse($fw->has('Customer::electronicAddress.siren'), 'et non par une discordance avec un SIREN absent');

		$_POST = [];

	}

	public function testApiCreateAsksTheAddress(): void {

		if($this->assertDecorPresent($this->eStructure->acceptInvoicing(), 'la structure du décor facture, sans quoi aucune adresse ne se demande') === FALSE) {
			return;
		}

		$eCustomer = new Customer(['structure' => $this->eStructure, 'category' => Customer::PRO]);

		$this->assertTrue(in_array('electronicAddress', CustomerLib::getPropertiesCreate('api')($eCustomer), TRUE), 'l\'API construit l\'adresse électronique d\'un professionnel à la création');

	}

}
?>
