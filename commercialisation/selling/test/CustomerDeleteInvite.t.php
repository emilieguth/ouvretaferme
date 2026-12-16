<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Supprimer une fiche client emporte ses invitations.
 *
 * Le 2026-10-01, `/inscription?invite=1awqv7mjr7` levait « Undefined array key "type" » dans
 * `ConnectionLib::loadSignUp()` : l'invitation était restée en attente après la suppression de sa
 * fiche, et le cadriciel hydratait alors le délégué `customer` avec son seul id. Le client invité
 * arrivait sur un formulaire d'inscription qui ne pouvait plus le rattacher à rien.
 *
 * Le décor crée une fiche et son invitation dans une transaction annulée par tearDown(), la base de
 * dev étant partagée.
 *
 * Lancement : dev/test package=selling file=CustomerDeleteInvite
 */
class CustomerDeleteInviteTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	public function testDeletedCustomerLeavesNoInvite(): void {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$this->assertTrue($eStructure->notEmpty(), 'le décor porte sa structure F1');

		$this->openStructure($eStructure);

		$eCustomer = new Customer([
			'structure' => $eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
			'firstName' => 'Invitation',
			'lastName' => 'Test'.uniqid(),
			'invoiceCountry' => $eStructure['legalCountry'],
			'deliveryCountry' => $eStructure['legalCountry'],
			'user' => new \user\User()
		]);

		CustomerLib::create($eCustomer);

		// Sans adresse : InviteLib::create() n'envoie un e-mail qu'à une invitation qui en porte une
		\structure\InviteLib::create(new \structure\Invite([
			'structure' => $eStructure,
			'eCustomer' => $eCustomer,
			'type' => \structure\Invite::CUSTOMER,
			'email' => NULL
		]));

		$eInvite = CustomerInviteLib::getByCustomer($eCustomer);

		$this->assertTrue($eInvite->notEmpty(), 'la fiche porte une invitation en attente');
		$this->assertTrue(\structure\InviteLib::getByKey($eInvite['key'])->isValid(), 'que sa clé retrouve');

		CustomerLib::delete($eCustomer);

		$this->assertFalse(Customer::model()->exists($eCustomer), 'la fiche est supprimée');
		$this->assertTrue(
			\structure\InviteLib::getByKey($eInvite['key'])->empty(),
			'la clé d\'une invitation dont la fiche est supprimée ne retrouve plus rien'
		);
		$this->assertFalse(
			CustomerInvite::model()->whereCustomer($eCustomer)->exists(),
			'aucune invitation ne nomme plus la fiche supprimée'
		);

	}

}
?>
