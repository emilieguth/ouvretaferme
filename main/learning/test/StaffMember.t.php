<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Un membre du réseau proposé en encadrant d'une formation (lot gestion-formation, décidé le
 * 2026-11-26) : la liste « Choisir dans le réseau » propose aussi les membres dont le rôle porte
 * Formations en « Encadrement » ou en « Complet », sans fiche dans le réseau. Le choix poste
 * `user-<compte>`, relu par le serveur dans cette même liste : la fiche naît du compte, puis la ligne.
 *
 * Le décor ajoute au réseau G3 un rôle `zzTest Encadrement` en « Encadrement » et des comptes
 * `zztest.membre-*`, dans la transaction de chaque méthode ; le rôle `member` du décor n'a pas accès
 * aux formations.
 *
 * Lancement : dev/test package=learning file=StaffMember
 */
class StaffMemberTest extends LearningDateFixtureTest {

	private \structure\Role $eRoleLimited;

	public function setUp(): void {

		parent::setUp();

		// Posé sans `build()` : le panneau des rôles d'un réseau n'est pas ce que ce test éprouve, il
		// lui faut seulement un rôle en « Encadrement », qu'aucun rôle du décor ne porte.
		$this->eRoleLimited = new \structure\Role([
			'name' => 'zzTest Encadrement',
			'structure' => $this->getCommunity(self::COMMUNITY_NETWORK),
			'learning' => \structure\Role::LIMITED,
		]);

		\structure\RoleLib::create($this->eRoleLimited);

	}

	/**
	 * Un compte vérifié qui entre dans le réseau avec ce rôle, puis en sort avec `$out`.
	 */
	private function createMember(string $name, \structure\Role $eRole, bool $out = FALSE): \user\User {

		$eUser = $this->createUser('zztest.membre-'.$name.'@example.org');

		// Posé sans `build()` : la vérification d'une adresse passe par l'e-mail qu'elle reçoit, que
		// le décor ne joue pas. Vérifiée, l'adresse relie la fiche créée au compte.
		$eUser['verified'] = TRUE;
		\user\UserLib::update($eUser, ['verified']);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructureNetwork,
			'role' => $eRole,
			'status' => \structure\Member::IN
		]));

		if($out) {
			$eMember = \structure\MemberLib::getByUserAndStructure($eUser, $this->eStructureNetwork);
			$eMember['status'] = \structure\Member::OUT;
			\structure\MemberLib::update($eMember, ['status']);
		}

		return $this->getUser($eUser['id']);

	}

	private function pickMember(Course $eCourse, string $supervisor): array {

		return $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'source' => 'pick',
			'supervisor' => $supervisor,
			'role' => 'formatrice',
			'contact' => '0'
		]);

	}

	/**
	 * « Encadrement » et « Complet » sont proposés, sous le nom de leur rôle ; un rôle sans accès, un
	 * membre sorti et un membre qui a déjà une fiche, par son compte ou par son adresse, ne le sont
	 * pas. Une formation de groupe ne propose personne.
	 */
	public function testFilter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eUserLimited = $this->createMember('encadrement', $this->eRoleLimited);
		$eUserFull = $this->createMember('complet', \structure\RoleLib::getOne($this->eStructureNetwork, 'admin'));
		$eUserDenied = $this->createMember('aucun', \structure\RoleLib::getOne($this->eStructureNetwork, 'member'));
		$eUserOut = $this->createMember('sorti', $this->eRoleLimited, out: TRUE);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/supervisor:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'name' => 'zzTest Fiche Existante',
			'role' => '',
			'description' => '',
			'email' => 'ZZTEST.MEMBRE-FICHE@example.org',
			'handicap' => '0',
		]), 'décor : une fiche à l\'adresse d\'un membre, en capitales, saisie avant que le compte existe');

		$eUserFiche = $this->createMember('fiche', $this->eRoleLimited);

		$this->assertTrue(Supervisor::model()->whereCommunity($this->eStructureNetwork)->whereName('zzTest Fiche Existante')->whereUser(NULL)->count() === 1, 'décor : la fiche n\'est liée à aucun compte');

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);

		$cSupervisorMember = SupervisorLib::getMembersForCourse($eCourse);

		$this->assertEquals(
			[TRUE, TRUE, FALSE, FALSE, FALSE],
			[
				$cSupervisorMember->offsetExists($eUserLimited['id']),
				$cSupervisorMember->offsetExists($eUserFull['id']),
				$cSupervisorMember->offsetExists($eUserDenied['id']),
				$cSupervisorMember->offsetExists($eUserOut['id']),
				$cSupervisorMember->offsetExists($eUserFiche['id']),
			],
			'encadrement et complet, ni sans accès, ni sorti, ni déjà sur une fiche'
		);

		$this->assertEquals(
			['zzTest Encadrement', 'zztest.membre-encadrement@example.org', 'zzTest Stagiaire'],
			[$cSupervisorMember[$eUserLimited['id']]['role'], $cSupervisorMember[$eUserLimited['id']]['email'], $cSupervisorMember[$eUserLimited['id']]['name']],
			'le rôle, l\'adresse et le nom du compte'
		);

		$this->executePage('learning/staff:create', ['course' => (string)$eCourse['id']], 'GET', data: $data);
		$this->assertTrue($data->e['cSupervisorMember']->offsetExists($eUserLimited['id']), 'le panneau reçoit la liste');

		$eCourseEducation = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::DRAFT, Course::PRIVATE, type: Course::ONLINE);
		$this->assertTrue(SupervisorLib::getMembersForCourse($eCourseEducation)->empty(), 'un groupe ne propose personne');

	}

	/**
	 * Le choix d'un membre crée sa fiche depuis son compte, puis sa ligne avec le rôle saisi ; il
	 * n'est plus proposé ensuite. Un compte hors de la liste est refusé et rien ne s'écrit.
	 */
	public function testPick(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eUserLimited = $this->createMember('encadrement', $this->eRoleLimited);
		$eUserDenied = $this->createMember('aucun', \structure\RoleLib::getOne($this->eStructureNetwork, 'member'));

		$eCourse = $this->createCourse($this->eStructureNetwork, Course::DRAFT, Course::PRIVATE);

		$this->assertEquals(\FailAction::class, $this->pickMember($eCourse, 'user-'.$eUserDenied['id'])[0], 'un membre sans accès est refusé');
		$this->assertEquals(\FailAction::class, $this->pickMember($eCourse, 'user-'.$this->eUserAdmin['id'].'0')[0], 'un compte inconnu est refusé');
		$this->assertTrue(StaffLib::getByCourse($eCourse)->empty(), 'aucune ligne');

		$this->assertEquals([\ReloadAction::class, NULL], $this->pickMember($eCourse, 'user-'.$eUserLimited['id']), 'le membre est choisi');

		$eStaff = StaffLib::getByCourse($eCourse)->first();
		$eSupervisor = SupervisorLib::getById($eStaff['supervisor']['id']);

		$this->assertEquals(
			['formatrice', 'zzTest Stagiaire', 'zztest.membre-encadrement@example.org', 'formatrice', $eUserLimited['id'], $this->eStructureNetwork['id']],
			[$eStaff['role'], $eSupervisor['name'], $eSupervisor['email'], $eSupervisor['role'], $eSupervisor['user']['id'], $eSupervisor['community']['id']],
			'la fiche naît du compte, dans le réseau, et la ligne porte le rôle saisi'
		);

		$this->assertFalse(SupervisorLib::getMembersForCourse($eCourse)->offsetExists($eUserLimited['id']), 'il n\'est plus proposé');
		$this->assertEquals(\FailAction::class, $this->pickMember($eCourse, 'user-'.$eUserLimited['id'])[0], 'ni choisi une seconde fois');
		$this->assertEquals(1, StaffLib::getByCourse($eCourse)->count(), 'une seule ligne');

	}

}
?>
