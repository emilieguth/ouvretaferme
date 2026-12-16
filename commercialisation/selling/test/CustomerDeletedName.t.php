<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Nommer une fiche client dont la ligne n'existe plus.
 *
 * Avant le 2026-09-06, une fiche qui portait une cagnotte pouvait se supprimer. Les lignes de sa
 * cagnotte et leurs règlements la nomment toujours, et le cadriciel hydrate alors le délégué avec son
 * seul id. Le cahier de caisse d'une structure levait ainsi sur `getName()` en affichant le
 * remboursement de cagnotte n°226957, dont le client n°9479 avait été supprimé en juillet.
 *
 * Le décor pose dans F1 une fiche et un règlement de cagnotte qui la nomme, puis supprime la fiche, dans une
 * transaction annulée par tearDown(), la base de dev étant partagée.
 *
 * Lancement : dev/test package=selling file=CustomerDeletedName
 */
class CustomerDeletedNameTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	public function testDeletedCustomerIsNamed(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->assertDecorPresent($eStructure->notEmpty(), 'la structure F1') === FALSE) {
			return;
		}

		$this->openStructure($eStructure);

		$eMethod = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);

		if($this->assertDecorPresent($eMethod->notEmpty(), 'le moyen de paiement en espèces de F1') === FALSE) {
			return;
		}

		// Sans build() : il vérifierait le nom, l'adresse et le contact d'une fiche saisie au formulaire, alors que
		// le cas ne lit que le nom d'une fiche qu'un règlement désigne
		$eCustomerCreated = new Customer([
			'structure' => $eStructure,
			'type' => Customer::PRIVATE,
			'name' => 'Ai supprimé '.uniqid(),
			'firstName' => 'Ai',
			'lastName' => 'Supprimé',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($eCustomerCreated);

		// Sans WalletLib::create(), qui écrit la ligne de cagnotte puis le règlement par PaymentLib::create(), lequel
		// vérifie que le moyen accepte le client et exige la date de règlement : le cas ne lit que le client désigné
		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::WALLET,
			'customer' => $eCustomerCreated,
			'structure' => $eStructure,
			'amountIncludingVat' => 10.0,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::PAID
		]);

		\payment\Payment::model()->insert($ePayment);

		$load = fn() => \payment\Payment::model()
			->select(['customer' => CustomerElement::getSelection()])
			->whereId($ePayment['id'])
			->get()['customer'];

		$eCustomer = $load();

		$this->assertEquals($eCustomer['name'], $eCustomer->getName(), 'une fiche présente garde son nom');

		// Sans CustomerLib::delete(), qui refuse une fiche utilisée : le décor reproduit une suppression
		// d'avant cette garde, que le produit ne sait plus faire
		Customer::model()->delete($eCustomer);

		$eCustomer = $load();

		$this->assertTrue($eCustomer->notEmpty(), 'le règlement nomme toujours la fiche supprimée');
		$this->assertEquals('Client supprimé', $eCustomer->getName(), 'qui se nomme comme telle, sans lever');
		$this->assertEquals('Anonyme', new Customer()->getName(), 'un règlement sans client reste anonyme');

	}

}
?>
