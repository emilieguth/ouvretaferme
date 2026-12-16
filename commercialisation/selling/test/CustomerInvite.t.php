<?php
namespace selling;

/**
 * L'invitation d'un client : à qui elle s'adresse, et ce qu'elle laisse derrière elle quand elle ne
 * s'écrit pas.
 *
 * Le cadriciel compte les transactions imbriquées (`beginTransaction()`, `framework/core/Module.php`) :
 * une ouverture sans fermeture empêche le compteur de revenir à zéro, et tout ce que la requête écrit
 * ensuite part à l'annulation en fin de requête, sans erreur.
 *
 * Décor : un client de Ferme des Quatre Saisons (`FixtureLib::F1`), créé par le test et rattaché au
 * compte du décor qui n'est membre d'aucune structure (`FixtureLib::USERS`). Isolation : une
 * transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=CustomerInvite
 */
class CustomerInviteTest extends \dev\TransactionTest {

	/** Un compte qui n'est membre d'aucune structure : le test ne lui demande que d'exister. */
	const USER = 'decor.sans.structure@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new \structure\InviteModel();
	}

	/**
	 * Un client collectif ne reçoit pas d'invitation, et c'est l'état de la fiche qui le dit, donc
	 * acceptInvite(), que la page d'invitation demande avant tout.
	 */
	public function testCollectiveCustomerIsNotInvited(): void {

		$eCustomer = new Customer([
			'destination' => Customer::COLLECTIVE,
			'user' => new \user\User()
		]);

		$this->assertFalse($eCustomer->acceptInvite(), 'un client collectif accepte une invitation');

		$eCustomer['destination'] = Customer::INDIVIDUAL;

		$this->assertTrue($eCustomer->acceptInvite(), 'un client individuel sans compte refuse une invitation');

		$eCustomer['user'] = \user\UserLib::getByEmail(self::USER);

		if($this->assertDecorPresent($eCustomer['user']->notEmpty(), 'le compte '.self::USER.' du décor') === FALSE) {
			return;
		}

		$this->assertFalse($eCustomer->acceptInvite(), 'un client qui a déjà un compte accepte une invitation');

	}

	public function testCustomerWithUserLeavesNoTransactionOpen(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		$eUser = \user\UserLib::getByEmail(self::USER);

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::USER.' du décor') === FALSE) {
			return;
		}

		$eCustomer = new Customer([
			'structure' => $eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
			'firstName' => 'Décor',
			'lastName' => 'Invitation',
			'email' => 'customer-invite-ai@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build() : le test veut la fiche telle que la page la poserait, sans repasser par le formulaire
		CustomerLib::create($eCustomer);

		// Sans CustomerLib : le rattachement à un compte ne se fait que par l'inscription du client, que le test n'a pas à rejouer
		Customer::model()->update($eCustomer, ['user' => $eUser]);

		$stackBefore = \structure\Invite::model()->getTransactionStates();

		\structure\InviteLib::create(new \structure\Invite([
			'structure' => $eStructure,
			'eCustomer' => $eCustomer,
			'type' => \structure\Invite::CUSTOMER,
			'email' => 'invite-transaction@example.org',
			'sendMail' => FALSE
		]));

		$this->assertEquals($stackBefore, \structure\Invite::model()->getTransactionStates(), 'l\'invitation d\'un client qui a un compte laisse une transaction ouverte');

		$this->assertFalse(CustomerInvite::model()->whereCustomer($eCustomer)->exists(), 'une invitation est créée pour un client qui a déjà un compte');

	}

}
?>
