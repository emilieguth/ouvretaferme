<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Une fiche client créée depuis un compte qui ne porte aucun pays.
 *
 * Le pays est facultatif sur un compte (`base/user/user.yml`, `?user\Country`) et obligatoire sur
 * une fiche client (`selling.yml`, `user\Country`). `CustomerLib::createFromUser()` ne posait le
 * pays de la structure que pour un compte pas encore enregistré : un compte existant sans pays
 * recopiait son vide, et l'INSERT levait « Column 'deliveryCountry' cannot be null ». Relevé le
 * 2026-10-03 par la souscription d'un adhérent AMAP relié à un compte ; la copie de dev compte alors
 * 1 101 comptes sur 25 953 sans pays de livraison ni de facturation.
 *
 * Le compte du décor est relu de la base, puis vidé de ses pays en mémoire seulement : le cas
 * éprouvé ne dépend pas de ce que le décor pose un jour sur ce compte. La fiche se crée dans une
 * transaction annulée par tearDown(), la base de dev étant partagée.
 *
 * Lancement : dev/test package=selling file=CustomerFromUserCountry
 */
class CustomerFromUserCountryTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;

	/** Le compte du décor qui n'appartient à aucune structure, donc sans fiche client dans F1. */
	const USER = 'decor.sans.structure@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	public function testAnExistingAccountWithoutCountryTakesTheCountryOfTheStructure(): void {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::USER)
			->get();

		$this->assertTrue($eStructure->notEmpty() and $eStructure['legalCountry']->notEmpty(), 'le décor porte sa structure F1 et son pays légal');
		$this->assertTrue($eUser->notEmpty(), 'le décor porte le compte '.self::USER);

		$this->openStructure($eStructure);

		$this->assertTrue(CustomerLib::getByUserAndStructure($eUser, $eStructure)->empty(), 'le compte du décor n\'a pas encore de fiche dans F1, sinon rien ne se crée');

		$eUser['deliveryCountry'] = new \user\Country();
		$eUser['invoiceCountry'] = new \user\Country();

		$eCustomer = CustomerLib::createFromUser($eUser, $eStructure);

		$eCustomerCreated = CustomerLib::getById($eCustomer['id']);

		$this->assertEquals($eStructure['legalCountry']['id'], $eCustomerCreated['deliveryCountry']['id'], 'la fiche prend le pays de la structure pour la livraison');
		$this->assertEquals($eStructure['legalCountry']['id'], $eCustomerCreated['invoiceCountry']['id'], 'la fiche prend le pays de la structure pour la facturation');
		$this->assertTrue($eUser['deliveryCountry']->empty(), 'le compte reste sans pays, la fiche seule le reçoit');

	}

}
?>
