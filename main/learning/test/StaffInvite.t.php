<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'invitation au réseau d'un encadrant, depuis l'onglet Encadrants d'une formation (G201) : « Inviter
 * au réseau », « Renvoyer l'invitation » (`learning/staff:doInvite`) et « Ajouter et inviter au réseau »
 * (`learning/staff:doCreate`) passent par `SupervisorLib::prepareInvite()`. Le réseau est celui de la
 * formation, le rôle celui d'Encadrant, l'adresse celle de la fiche, l'expiration à trente jours :
 * rien de cela ne se lit dans l'envoi. Une personne qui a quitté le réseau ne revient que par son
 * administrateur. L'invitation s'annule quand la fiche ne désigne plus la personne, sauf si une autre
 * fiche active du réseau, à la même adresse, encadre encore.
 *
 * Décor : le réseau G3 (`LearningNetworkFixtureTest`), où `USER_ADMIN` est conseiller, qui écrit les
 * formations sans administrer le réseau, et son rôle Encadrant (`supervisor`). Tout s'écrit dans la
 * transaction du test.
 *
 * Lancement : dev/test package=learning file=StaffInvite
 */
class StaffInviteTest extends LearningDateFixtureTest {

	const EMAIL = 'zztest.invite-g201@example.org';
	const EMAIL_OTHER = 'zztest.invite-autre-g201@example.org';

	private Course $eCourse;
	private \structure\Role $eRoleSupervisor;

	protected function assertFixtures(): bool {

		if(parent::assertFixtures() === FALSE) {
			return FALSE;
		}

		$this->eRoleSupervisor = \structure\RoleLib::getOne($this->eStructureNetwork, 'supervisor');

		if($this->eRoleSupervisor->empty()) {
			$this->assertFail('le réseau '.self::COMMUNITY_NETWORK.' n\'a pas de rôle Encadrant dans cette base');
			return FALSE;
		}

		$this->eCourse = $this->seed(Course::REMOTE);

		return TRUE;

	}

	/**
	 * L'invitation part au rôle Encadrant du réseau de la formation, à l'adresse de la fiche, pour trente
	 * jours, quoi que l'envoi poste d'autre. Le renvoi garde la même invitation.
	 */
	public function testInvite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStaff = $this->addNew('zzTest Invitée', self::EMAIL, invite: FALSE);
		$this->assertEquals(0, $this->getInvites(self::EMAIL)->count(), 'décor : aucune invitation');

		$eRoleAdmin = \structure\RoleLib::getOne($this->eStructureNetwork, 'admin');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doInvite', [
			'id' => (string)$eStaff['id'],
			'memberRole' => (string)$eRoleAdmin['id'],
			'email' => self::EMAIL_OTHER,
			'expiresAt' => '2099-01-01',
			'structure' => (string)\structure\FixtureLib::G2
		]), 'l\'invitation part');

		$cInvite = $this->getInvites(self::EMAIL);

		$this->assertEquals(1, $cInvite->count(), 'une invitation, à l\'adresse de la fiche');
		$this->assertEquals(0, $this->getInvites(self::EMAIL_OTHER)->count(), 'aucune à l\'adresse postée');

		$eInvite = $cInvite->first();

		$this->assertTrue($eInvite['memberRole']->is($this->eRoleSupervisor), 'au rôle Encadrant, pas au rôle posté');
		$this->assertTrue($eInvite['structure']->is($this->eStructureNetwork), 'dans le réseau de la formation');
		$this->assertEquals(date('Y-m-d', \Clock::shift('+'.LearningSetting::SUPERVISOR_INVITE_DAYS.' days')), $eInvite['expiresAt'], 'pour trente jours');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doInvite', ['id' => (string)$eStaff['id']]), 'le renvoi passe');
		$this->assertEquals([$eInvite['id']], $this->getInvites(self::EMAIL)->getIds(), 'la même invitation, renvoyée');

	}

	/**
	 * Une fiche sans adresse ou désactivée ne s'invite pas, et seul qui écrit la formation invite.
	 */
	public function testRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStaffNoEmail = $this->addNew('zzTest Sans adresse', NULL, invite: FALSE);
		$this->assertEquals([\FailAction::class, 'Supervisor::invite.noEmail'], $this->executePage('learning/staff:doInvite', ['id' => (string)$eStaffNoEmail['id']]), 'sans adresse, refusée');

		$eStaff = $this->addNew('zzTest Désactivée', self::EMAIL, invite: FALSE);

		$eSupervisor = $this->getSupervisor($eStaff);
		$eSupervisor['status'] = Supervisor::INACTIVE;
		SupervisorLib::update($eSupervisor, ['status']);

		$this->assertEquals([\FailAction::class, 'Supervisor::invite.inactive'], $this->executePage('learning/staff:doInvite', ['id' => (string)$eStaff['id']]), 'désactivée, refusée');

		$eSupervisor['status'] = Supervisor::ACTIVE;
		SupervisorLib::update($eSupervisor, ['status']);

		$this->actAs($this->eUserReader);
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('learning/staff:doInvite', ['id' => (string)$eStaff['id']])[0], 'un lecteur n\'invite pas');

		$this->assertEquals(0, $this->getInvites(self::EMAIL)->count(), 'aucune invitation écrite');

	}

	/**
	 * Une personne qui a quitté le réseau n'y revient que par son administrateur : le conseiller, qui
	 * écrit les formations, est refusé avant toute écriture, et sa fiche du réseau reste inactive.
	 */
	public function testFormer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStaff = $this->addNew('zzTest Ancienne', self::EMAIL, invite: FALSE);

		// La fiche du réseau d'une personne partie, écrite hors build() : le décor veut la trace que la
		// sortie du réseau laisse, qu'aucun formulaire ne pose.
		$ePerson = new \network\Person([
			'community' => $this->eStructureNetwork,
			'email' => self::EMAIL,
			'user' => new \user\User(),
			'status' => \network\Person::INACTIVE
		]);
		\network\Person::model()->insert($ePerson);

		$this->assertEquals([\FailAction::class, 'Supervisor::invite.former'], $this->executePage('learning/staff:doInvite', ['id' => (string)$eStaff['id']]), 'le conseiller ne la réinvite pas');
		$this->assertEquals(0, $this->getInvites(self::EMAIL)->count(), 'aucune invitation');
		$this->assertEquals(\network\Person::INACTIVE, \network\Person::model()->select('status')->whereId($ePerson['id'])->get()['status'], 'sa fiche du réseau reste inactive');

		$eUserManager = $this->createUser('zztest.admin-g201@example.org');
		$this->join($eUserManager, $this->eStructureNetwork, 'admin');
		\structure\RoleLib::deleteCache($this->eStructureNetwork);

		$this->actAs($eUserManager);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doInvite', ['id' => (string)$eStaff['id']]), 'l\'administrateur la réinvite');
		$this->assertEquals(1, $this->getInvites(self::EMAIL)->count(), 'l\'invitation part');

	}

	/**
	 * Saisie avec son adresse par qui n'administre pas le réseau, une ancienne du réseau s'ajoute sans
	 * invitation, et le message dit que l'administrateur peut l'inviter (décidé le 2026-12-10).
	 */
	public function testFormerAdded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// La fiche du réseau d'une personne partie, écrite hors build() comme dans testFormer().
		$ePerson = new \network\Person([
			'community' => $this->eStructureNetwork,
			'email' => self::EMAIL,
			'user' => new \user\User(),
			'status' => \network\Person::INACTIVE
		]);
		\network\Person::model()->insert($ePerson);

		$this->actAs($this->eUserAdmin);

		$result = $this->executePage('learning/staff:doCreate', [
			'course' => (string)$this->eCourse['id'],
			'source' => 'new',
			'name' => 'zzTest Revenue',
			'email' => self::EMAIL
		], success: $success);

		$this->assertEquals(\ReloadAction::class, $result[0], 'l\'ancienne est ajoutée');
		$this->assertEquals('Staff::createdFormer', $success, 'le message renvoie à l\'administrateur');
		$this->assertEquals(0, $this->getInvites(self::EMAIL)->count(), 'aucune invitation');
		$eStaff = Staff::model()
			->select(Staff::getSelection())
			->whereCourse($this->eCourse)
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals(self::EMAIL, $this->getSupervisor($eStaff)['email'], 'sa ligne existe, à son adresse');

	}

	/**
	 * Une invitation expirée, que le nettoyage n'a pas encore retirée, est remplacée par une neuve.
	 */
	public function testExpired(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStaff = $this->addNew('zzTest Expirée', self::EMAIL, invite: TRUE);
		$eInvite = $this->getInvites(self::EMAIL)->first();

		// L'expiration passée, écrite hors build() : l'étape `expiresAt.past` la refuserait, et le test
		// veut l'état que trente jours laissent.
		\structure\Invite::model()->update($eInvite, ['expiresAt' => date('Y-m-d', \Clock::shift('-1 day'))]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doInvite', ['id' => (string)$eStaff['id']]), 'l\'invitation repart');

		$cInvite = $this->getInvites(self::EMAIL);

		$this->assertEquals(1, $cInvite->count(), 'une seule invitation');
		$this->assertTrue($cInvite->first()['id'] !== $eInvite['id'], 'une neuve, l\'expirée retirée');

	}

	/**
	 * « Ajouter et inviter au réseau » : une personne saisie avec une adresse est invitée dans la foulée,
	 * sauf déjà membre du réseau. Une personne saisie sans adresse est ajoutée seule.
	 */
	public function testCreateAndInvite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->addNew('zzTest Nouvelle', self::EMAIL, invite: TRUE);
		$this->assertEquals(1, $this->getInvites(self::EMAIL)->count(), 'la personne ajoutée est invitée');

		$eUserMember = $this->createUser(self::EMAIL_OTHER);
		$this->join($eUserMember, $this->eStructureNetwork, 'member');

		$this->actAs($this->eUserAdmin);

		$this->addNew('zzTest Membre', self::EMAIL_OTHER, invite: TRUE);
		$this->assertEquals(0, $this->getInvites(self::EMAIL_OTHER)->count(), 'déjà membre, elle n\'est pas invitée');

	}

	/**
	 * L'invitation s'annule quand la fiche ne désigne plus la personne : adresse changée, fiche
	 * désactivée, personne retirée de sa dernière formation. Une autre fiche active du réseau à la même
	 * adresse, qui encadre encore, la garde.
	 */
	public function testCancel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// L'adresse changée.
		$eStaff = $this->addNew('zzTest Annulée', self::EMAIL, invite: TRUE);
		$eSupervisor = $this->getSupervisor($eStaff);
		$eSupervisor['email'] = self::EMAIL_OTHER;
		SupervisorLib::update($eSupervisor, ['email']);
		$this->assertEquals(0, $this->getInvites(self::EMAIL)->count(), 'l\'adresse changée annule l\'invitation');

		// La fiche désactivée.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doInvite', ['id' => (string)$eStaff['id']]), 'décor : invitation à la nouvelle adresse');
		$eSupervisor['status'] = Supervisor::INACTIVE;
		SupervisorLib::update($eSupervisor, ['status']);
		$this->assertEquals(0, $this->getInvites(self::EMAIL_OTHER)->count(), 'la fiche désactivée annule l\'invitation');

		// Retirée de sa dernière formation.
		$eStaffLast = $this->addNew('zzTest Retirée', self::EMAIL, invite: TRUE);
		$this->assertEquals(1, $this->getInvites(self::EMAIL)->count(), 'décor : invitée');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doDelete', ['id' => (string)$eStaffLast['id']]), 'retirée de la formation');
		$this->assertEquals(0, $this->getInvites(self::EMAIL)->count(), 'retirée de sa dernière formation, l\'invitation s\'annule');

		// Deux fiches à la même adresse : la seconde encadre une autre formation.
		$eStaffFirst = $this->addNew('zzTest Double', self::EMAIL, invite: TRUE);

		$eCourseOther = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::PRIVATE, type: Course::REMOTE);
		$this->addNew('zzTest Double bis', self::EMAIL, invite: FALSE, eCourse: $eCourseOther);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doDelete', ['id' => (string)$eStaffFirst['id']]), 'la première retirée de sa formation');
		$this->assertEquals(1, $this->getInvites(self::EMAIL)->count(), 'l\'autre fiche encadre encore : l\'invitation reste');

	}

	/**
	 * Une personne saisie dans la formation par « Nouvel encadrant ». Avec `$invite`, l'adresse est
	 * postée, et la création l'invite au réseau ; sans, elle se pose ensuite sur la fiche.
	 */
	private function addNew(string $name, ?string $email, bool $invite, Course $eCourse = new Course()): Staff {

		$eCourse = $eCourse->empty() ? $this->eCourse : $eCourse;

		$this->actAs($this->eUserAdmin);

		$result = $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'new',
			'name' => $name,
			'email' => $invite ? $email : ''
		]);

		$this->assertEquals(\ReloadAction::class, $result[0], 'la personne '.$name.' est ajoutée ('.($result[1] ?? '').')');

		$eStaff = Staff::model()
			->select(Staff::getSelection())
			->whereCourse($eCourse)
			->sort(['id' => SORT_DESC])
			->get();

		if($invite === FALSE and $email !== NULL) {

			// L'adresse posée après l'ajout, par le Lib de la fiche : elle ne déclenche aucune invitation.
			$eSupervisor = $this->getSupervisor($eStaff);
			$eSupervisor['email'] = $email;
			SupervisorLib::update($eSupervisor, ['email']);

		}

		return $eStaff;

	}

	private function getSupervisor(Staff $eStaff): Supervisor {

		return Supervisor::model()
			->select(Supervisor::getSelection())
			->whereId($eStaff['supervisor']['id'])
			->get();

	}

	private function getInvites(string $email): \Collection {

		return \structure\Invite::model()
			->select(\structure\Invite::getSelection())
			->whereStructure($this->eStructureNetwork)
			->whereEmail($email)
			->whereStatus(\structure\Invite::PENDING)
			->getCollection();

	}

}
?>
