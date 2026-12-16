<?php
namespace amap;

/**
 * L'adhérent que le bureau a accepté, et qui ouvre une adresse de l'espace AMAP avant d'être passé
 * par l'entrée (glaçon AMAP n° 2, G10-08) : un lien d'e-mail, un favori.
 *
 * Ce qui s'y prouve :
 * 1. l'accueil de l'AMAP, l'onglet « Mes contrats », le fait entrer et s'ouvre, comme l'entrée l'aurait fait ;
 * 2. un autre compte n'entre pas à sa place.
 *
 * Aucun courriel ne part : les adresses du décor sont en example.org.
 *
 * Décor : `MembershipRequestFixtureTest`, une demande déposée et confirmée à l'adresse du compte
 * salarié du décor, puis acceptée par le bureau.
 *
 * Lancement : dev/test package=amap file=HomeEnter
 */
class HomeEnterTest extends MembershipRequestFixtureTest {

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		parent::tearDown();

	}

	public function testTheHomeLetsTheAcceptedMemberEnter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $eCustomer] = $this->acceptedScene();

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$this->executePageAction('amap/'.$eStructure['id'], [], 'GET');

		$this->assertTrue(\selling\CustomerLib::getById($eCustomer['id'])['user']->empty(), 'un autre compte entre à la place de l\'adhérent accepté');

		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));

		$action = $this->executePageAction('amap/'.$eStructure['id'], [], 'GET');

		$this->assertEquals(\AmapAction::class, $action === NULL ? NULL : get_class($action), 'l\'accueil de l\'AMAP ne s\'ouvre pas à l\'adhérent accepté qui n\'est pas passé par l\'entrée');
		$this->assertEquals($this->userEmployee, \selling\CustomerLib::getById($eCustomer['id'])['user']['id'], 'et ne rattache pas son compte à la fiche du foyer');

	}

	/** La demande du compte salarié, acceptée par le bureau : la fiche du foyer existe, sans compte. */
	private function acceptedScene(): array {

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$eMembershipRequest = $this->receive($eStructure, ['email' => self::EMAIL_EMPLOYEE]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'témoin : le bureau accepte');

		$eCustomer = \selling\CustomerLib::getById(MembershipRequestLib::getById($eMembershipRequest['id'])['customer']['id']);

		$this->assertTrue($eCustomer['user']->empty(), 'témoin : la fiche du foyer est déjà reliée à un compte');

		return [$eStructure, $eCustomer];

	}

}
?>
