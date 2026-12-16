<?php
namespace selling;

/**
 * Changer l'adresse d'une fiche efface l'invitation qui attend encore à l'ancienne.
 *
 * Une invitation de client rattache le compte qui l'accepte à sa fiche par le lien `CustomerInvite`, et
 * s'accepte à l'adresse où elle est partie, quelle que soit celle de la fiche. Une adresse corrigée
 * laissait donc la personne de l'ancienne adresse rattacher son compte, et voir les ventes et factures du
 * client (décidé le 2026-11-25 : l'invitation s'annule au changement d'adresse). Ce qui s'y prouve :
 *
 * 1. une nouvelle adresse efface l'invitation en attente, et son lien à la fiche ;
 * 2. la même adresse dans une autre casse, ou une fiche modifiée sans toucher à l'adresse, la garde ;
 * 3. un lien d'invitation sans adresse, qui ne vise personne, reste ;
 * 4. une fiche sans adresse garde l'invitation partie à une adresse donnée à la main quand on la
 *    modifie sans lui en donner une ;
 * 5. une adresse retirée efface aussi l'invitation.
 *
 * Décor : un client sans compte de Ferme des Quatre Saisons (`FixtureLib::F1`), créé par chaque méthode.
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=CustomerEmailInvite
 */
class CustomerEmailInviteTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \structure\InviteModel();
	}

	public function testNewEmailDeletesPendingInvite(): void {

		$eCustomer = $this->getCustomer('zztest.invite.avant@example.org');

		$eInvite = $this->invite($eCustomer, 'zztest.invite.avant@example.org');

		$this->setEmail($eCustomer, 'zztest.invite.apres@example.org');

		$this->assertFalse(\structure\Invite::model()->exists($eInvite), 'l\'invitation partie à l\'ancienne adresse attend encore');
		$this->assertFalse(CustomerInvite::model()->whereCustomer($eCustomer)->exists(), 'la fiche reste liée à l\'invitation effacée');

	}

	public function testSameEmailKeepsInvite(): void {

		$eCustomer = $this->getCustomer('zztest.invite.garde@example.org');

		$eInvite = $this->invite($eCustomer, 'zztest.invite.garde@example.org');

		$this->setEmail($eCustomer, 'ZZTEST.INVITE.GARDE@EXAMPLE.ORG');

		$this->assertTrue(\structure\Invite::model()->exists($eInvite), 'la même adresse dans une autre casse efface l\'invitation');

		$eCustomer['phone'] = '0600000000';
		CustomerLib::update($eCustomer, ['phone']);

		$this->assertTrue(\structure\Invite::model()->exists($eInvite), 'une fiche modifiée sans toucher à l\'adresse perd son invitation');

	}

	public function testInviteWithoutEmailStays(): void {

		$eCustomer = $this->getCustomer('zztest.invite.lien@example.org');

		$eInvite = $this->invite($eCustomer, NULL);

		$this->setEmail($eCustomer, 'zztest.invite.autre@example.org');

		$this->assertTrue(\structure\Invite::model()->exists($eInvite), 'un lien d\'invitation sans adresse est effacé');

	}

	public function testCustomerWithoutEmailKeepsInvite(): void {

		$eCustomer = $this->getCustomer(NULL);

		$eInvite = $this->invite($eCustomer, 'zztest.invite.sans@example.org');

		// Le formulaire de la fiche poste `email` vide avec le téléphone
		$eCustomer['oldEmail'] = $eCustomer['email'];
		$eCustomer['phone'] = '0600000000';
		CustomerLib::update($eCustomer, ['email', 'phone']);

		$this->assertTrue(\structure\Invite::model()->exists($eInvite), 'une fiche sans adresse perd son invitation quand seul son téléphone change');

	}

	public function testRemovedEmailDeletesPendingInvite(): void {

		$eCustomer = $this->getCustomer('zztest.invite.retiree@example.org');

		$eInvite = $this->invite($eCustomer, 'zztest.invite.retiree@example.org');

		$this->setEmail($eCustomer, NULL);

		$this->assertFalse(\structure\Invite::model()->exists($eInvite), 'une adresse retirée laisse l\'invitation en attente');

	}

	/**
	 * Un client individuel sans compte de F1, créé à l'adresse donnée.
	 */
	private function getCustomer(?string $email): Customer {

		$eCustomer = new Customer([
			'structure' => \structure\StructureLib::getById(\structure\FixtureLib::F1),
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
			'firstName' => 'Décor',
			'lastName' => 'Invitation',
			'email' => $email,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build() : le test veut la fiche telle que la page la poserait, sans repasser par le formulaire
		CustomerLib::create($eCustomer);

		return Customer::model()
			->select(Customer::getSelection())
			->whereId($eCustomer['id'])
			->get();

	}

	/**
	 * Sans build() : la page pose `oldEmail` à l'étape `save` (`Customer.e.php`), que le test fait ici
	 * pour écrire l'adresse qu'il éprouve.
	 */
	private function setEmail(Customer $eCustomer, ?string $email): void {

		$eCustomer['oldEmail'] = $eCustomer['email'];
		$eCustomer['email'] = $email;

		CustomerLib::update($eCustomer, ['email']);

	}

	private function invite(Customer $eCustomer, ?string $email): \structure\Invite {

		$eInvite = new \structure\Invite([
			'structure' => $eCustomer['structure'],
			'eCustomer' => $eCustomer,
			'type' => \structure\Invite::CUSTOMER,
			'email' => $email,
			'sendMail' => FALSE
		]);

		\structure\InviteLib::create($eInvite);

		$this->assertTrue(CustomerInvite::model()->whereCustomer($eCustomer)->whereInvite($eInvite)->exists(), 'le décor n\'a pas posé l\'invitation');

		return $eInvite;

	}

}
?>
