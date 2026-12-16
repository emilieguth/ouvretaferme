<?php
namespace amap;

/**
 * L'entrée de l'AMAP (`/amap/{id}/entrer`) ouverte par un compte qui n'y a pas de fiche d'adhérent : elle
 * dit où en est ce compte au lieu de lui dire qu'il s'est trompé de compte.
 *
 * Ce qui s'y prouve :
 * 1. le bureau sans fiche est renvoyé à la gestion de l'AMAP ;
 * 2. l'adhérent retiré est renvoyé à l'accueil, qui le sert pour ce qu'il doit encore ;
 * 3. sans demande, la page sait si l'AMAP prend les demandes en ligne ; une demande non confirmée ne
 *    compte pas, une demande confirmée qui attend le bureau est celle que la page prépare, formulaire
 *    éteint compris.
 *
 * Aucun courriel ne part : les adresses du décor sont en example.org.
 *
 * Décor : `MembershipRequestFixtureTest`, qui ouvre et annule la transaction de chaque méthode.
 *
 * Lancement : dev/test package=amap file=EnterState
 */
class EnterStateTest extends MembershipRequestFixtureTest {

	public function tearDown(): void {

		\session\SessionLib::delete(MembershipRequestLib::getSessionKey($this->getStructure($this->amap)));
		\session\SessionLib::delete(MembershipRequestLib::getSessionKeySubmittedAt($this->getStructure($this->amap)));

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		parent::tearDown();

	}

	public function testTheBureauWithoutCardGoesToTheManagement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$eUser = $this->getUser(self::USER);
		\user\ConnectionLib::setOnline($eUser);

		if($this->assertDecorPresent(\selling\CustomerLib::getByUserAndStructure($eUser, $eStructure)->empty(), 'le compte du bureau sans fiche d\'adhérent dans l\'AMAP du décor') === FALSE) {
			return;
		}

		$action = $this->enter($eStructure);

		$this->assertTrue($action instanceof \RedirectAction, 'le bureau sans fiche n\'est pas renvoyé');
		$this->assertEquals(\structure\StructureUi::urlAmapDashboard($eStructure), $this->getUrl($action), 'le bureau sans fiche n\'est pas renvoyé à la gestion');

	}

	public function testTheRetiredMemberGoesHome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		$eUser = $this->getUser($this->userEmployee);

		$eCustomer = $this->createCustomer($eStructure, 'Ines', self::EMAIL_EMPLOYEE);
		\selling\CustomerLib::associateUser($eCustomer, $eUser);

		$eCustomer['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomer, ['status']);

		\user\ConnectionLib::setOnline($eUser);

		$action = $this->enter($eStructure);

		$this->assertTrue($action instanceof \RedirectAction, 'l\'adhérent retiré n\'est pas renvoyé');
		$this->assertEquals(HomeUi::url($eStructure), $this->getUrl($action), 'l\'adhérent retiré n\'est pas renvoyé à l\'accueil, qui le sert');

	}

	public function testTheAccountReadsWhereItStands(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, fields: []);

		// Un compte vérifié qui poste sa propre adresse dépose une demande déjà confirmée
		// (`MembershipRequestLib::createProved()`) : le cas éprouve la demande qui attend son lien, donc
		// un compte non vérifié. Sans `UserLib` ni `build()` : seul le lien signé de l'e-mail vérifie une
		// adresse dans le produit, et la transaction de la méthode annule l'écriture.
		\user\User::model()->update(new \user\User(['id' => $this->userEmployee]), ['verified' => FALSE]);

		$eUser = $this->getUser($this->userEmployee);
		\user\ConnectionLib::setOnline($eUser);

		$data = $this->enterData($eStructure);

		$this->assertTrue($data->formOpen, 'le formulaire ouvert ne se lit pas');
		$this->assertTrue($data->eMembershipRequestWaiting->empty(), 'une demande attend sans avoir été déposée');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->pathCreate(), $this->input(['email' => $eUser['email']])), 'la demande est envoyée');

		$eMembershipRequest = $this->lastRequest($eStructure);

		$this->assertTrue($this->enterData($eStructure)->eMembershipRequestWaiting->empty(), 'une demande non confirmée se dit chez le bureau');

		$this->confirm($eMembershipRequest);

		\user\ConnectionLib::setOnline($eUser);

		$eMembershipRequestWaiting = $this->enterData($eStructure)->eMembershipRequestWaiting;

		$this->assertTrue($eMembershipRequestWaiting->notEmpty(), 'la demande confirmée qui attend le bureau ne se lit pas');
		$this->assertEquals($eMembershipRequest['id'], $eMembershipRequestWaiting['id'], 'la demande qui attend n\'est pas celle du compte');

		$this->configure($eStructure, features: []);

		$data = $this->enterData($eStructure);

		$this->assertFalse($data->formOpen, 'le formulaire éteint se lit ouvert');
		$this->assertTrue($data->eMembershipRequestWaiting->notEmpty(), 'la demande qui attend disparait avec le formulaire');
		$this->assertEquals($eMembershipRequest['id'], $data->eMembershipRequestWaiting['id'], 'la demande qui attend n\'est plus celle du compte une fois le formulaire éteint');

	}

	private function enter(\structure\Structure $eStructure): ?\Action {
		return $this->executePageAction(substr(HomeUi::urlEnter($eStructure), 1), [], 'GET');
	}

	private function enterData(\structure\Structure $eStructure): \stdClass {

		$action = $this->enter($eStructure);

		$this->assertTrue($action instanceof \AmapBaseAction, 'l\'entrée ne rend pas sa page');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function getUrl(\Action $action): string {
		return new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action);
	}

}
?>
