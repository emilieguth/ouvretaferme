<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Ce que l'enregistrement d'un compte écrit sur ses fiches client (`UserObserverLib::update()`).
 *
 * Le panneau du compte enregistre toujours ses deux adresses, même vides, et `\user\UserLib::update()`
 * ajoute le pays de facturation à une adresse de livraison : un compte sans adresse effaçait celle que
 * la structure avait saisie sur la fiche.
 *
 * Lancement : dev/test package=selling file=CustomerUserAddress
 */
class CustomerUserAddressTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;

	/** Le compte du décor qui n'appartient à aucune structure, donc sans fiche client dans F1. */
	const USER = 'decor.sans.structure@example.org';

	const LIEGE = ['Street1' => '1 rue zzTest', 'Street2' => NULL, 'Postcode' => '4000', 'City' => 'Liège'];
	const LYON = ['Street1' => '2 rue zzTest', 'Street2' => NULL, 'Postcode' => '69001', 'City' => 'Lyon'];
	const NONE = ['Street1' => NULL, 'Street2' => NULL, 'Postcode' => NULL, 'City' => NULL];

	private \user\User $eUser;
	private Customer $eCustomer;

	private \user\Country $eCountryFrance;
	private \user\Country $eCountryBelgium;

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	public function testPhoneKeepsBothAddresses(): void {

		$this->prepare(delivery: self::LIEGE, invoice: self::LIEGE);

		$this->eUser['phone'] = '0600000001';
		$this->saveAccount(delivery: self::NONE, invoice: self::NONE);

		$this->assertEquals('0600000001', $this->read()['phone'], 'la fiche reçoit le téléphone');
		$this->assertAddress('delivery', self::LIEGE, $this->eCountryBelgium, 'un compte sans adresse laisse la livraison de la fiche');
		$this->assertAddress('invoice', self::LIEGE, $this->eCountryBelgium, 'un compte sans adresse laisse la facturation de la fiche');

	}

	public function testEmailKeepsBothAddresses(): void {

		$this->prepare(delivery: self::LIEGE, invoice: self::LIEGE);

		$this->eUser['email'] = 'zztest.customer.user.address@example.org';
		\user\SignUpLib::updateEmail($this->eUser, TRUE);

		$this->assertEquals('zztest.customer.user.address@example.org', $this->read()['email'], 'la fiche reçoit l\'e-mail');
		$this->assertAddress('delivery', self::LIEGE, $this->eCountryBelgium, 'le changement d\'e-mail laisse la livraison');
		$this->assertAddress('invoice', self::LIEGE, $this->eCountryBelgium, 'le changement d\'e-mail laisse la facturation');

	}

	public function testDeliveryKeepsInvoice(): void {

		$this->prepare(delivery: self::NONE, invoice: self::LIEGE);

		foreach(self::LYON as $property => $value) {
			$this->eUser['delivery'.$property] = $value;
		}

		// Les propriétés de l'inscription à une formation (`\learning\DateEnrollmentLib::updateUser()`)
		\user\UserLib::update($this->eUser, ['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry']);

		$this->assertAddress('delivery', self::LYON, $this->eCountryFrance, 'la fiche reçoit la livraison du compte');
		$this->assertAddress('invoice', self::LIEGE, $this->eCountryBelgium, 'la facturation de la fiche reste');

	}

	public function testAccountAddressesReplace(): void {

		$this->prepare(delivery: self::LIEGE, invoice: self::LIEGE);

		$this->saveAccount(delivery: self::LYON, invoice: self::LYON);

		$this->assertAddress('delivery', self::LYON, $this->eCountryFrance, 'la livraison du compte remplace celle de la fiche');
		$this->assertAddress('invoice', self::LYON, $this->eCountryFrance, 'la facturation du compte remplace celle de la fiche');

	}

	public function testRemovedInvoiceIsRemoved(): void {

		$this->prepare(delivery: self::NONE, invoice: self::NONE);

		$this->saveAccount(delivery: self::LYON, invoice: self::LIEGE);
		$this->assertAddress('invoice', self::LIEGE, $this->eCountryFrance, 'témoin : la fiche a la facturation du compte');

		$this->saveAccount(delivery: self::LYON, invoice: self::NONE);

		$this->assertAddress('delivery', self::LYON, $this->eCountryFrance, 'la livraison reste');
		$this->assertAddress('invoice', self::NONE, $this->eCountryFrance, 'la facturation retirée du compte quitte la fiche');

	}

	public function testCountryFollowsWithoutAddress(): void {

		$this->prepare(delivery: self::NONE, invoice: self::NONE);

		$this->saveAccount(delivery: self::NONE, invoice: self::NONE);

		$this->assertAddress('delivery', self::NONE, $this->eCountryFrance, 'une fiche sans livraison prend le pays du compte');
		$this->assertAddress('invoice', self::NONE, $this->eCountryFrance, 'une fiche sans facturation prend le pays du compte');

	}

	public function testInvoiceCountryFollowsDeliveryOfCustomer(): void {

		$this->prepare(delivery: self::LIEGE, invoice: self::NONE);

		$this->saveAccount(delivery: self::NONE, invoice: self::NONE);

		$this->assertAddress('delivery', self::LIEGE, $this->eCountryBelgium, 'la livraison de la fiche reste');
		$this->assertAddress('invoice', self::NONE, $this->eCountryBelgium, 'sans facturation, la fiche garde le pays de sa livraison');

	}

	/** Une fiche de F1 en Belgique avec ces adresses, reliée à un compte français sans adresse. */
	private function prepare(array $delivery, array $invoice): void {

		$this->eCountryFrance = new \user\Country(['id' => \user\UserSetting::FR]);
		$this->eCountryBelgium = new \user\Country(['id' => \user\UserSetting::BE]);

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$this->openStructure($eStructure);

		$this->eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::USER)
			->get();

		$this->setAccount(self::NONE, self::NONE);

		$this->eCustomer = CustomerLib::createFromUser($this->eUser, $eStructure);

		// Hors Lib : le décor pose l'état de la fiche, `CustomerLib::update()` n'est pas ce qui s'éprouve
		$values = ['deliveryCountry' => $this->eCountryBelgium, 'invoiceCountry' => $this->eCountryBelgium];

		foreach(['delivery' => $delivery, 'invoice' => $invoice] as $type => $address) {
			foreach($address as $property => $value) {
				$values[$type.$property] = $value;
			}
		}

		Customer::model()->update($this->eCustomer, $values);

	}

	private function setAccount(array $delivery, array $invoice): void {

		foreach(['delivery' => $delivery, 'invoice' => $invoice] as $type => $address) {

			foreach($address as $property => $value) {
				$this->eUser[$type.$property] = $value;
			}

			$this->eUser[$type.'Country'] = $this->eCountryFrance;

		}

	}

	/** L'enregistrement du panneau du compte, avec toutes ses propriétés (`user/update:doUpdate`). */
	private function saveAccount(array $delivery, array $invoice): void {

		$this->setAccount($delivery, $invoice);

		// L'observateur n'est appelé que si la ligne du compte change
		$this->eUser['firstName'] = 'zzTest';

		\user\UserLib::update($this->eUser, \user\UserLib::getPropertiesUpdate()($this->eUser));

	}

	private function read(): Customer {
		return CustomerLib::getById($this->eCustomer['id']);
	}

	private function assertAddress(string $type, array $address, \user\Country $eCountry, string $message): void {

		$eCustomer = $this->read();

		foreach($address as $property => $value) {
			$this->assertEquals($value, $eCustomer[$type.$property], $message.' ('.$property.')');
		}

		$this->assertEquals($eCountry['id'], $eCustomer[$type.'Country']['id'], $message.' (Country)');

	}

}
?>
