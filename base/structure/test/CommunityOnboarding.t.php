<?php
namespace structure;

/**
 * L'appel à inviter n'a pas sa place sur l'onglet Membres (lot membres-sans-accueil du chantier
 * INRAE) : le bouton d'invitation est déjà dans le titre de cet onglet. Les autres écrans du groupe
 * le gardent.
 *
 * Décor : le groupe silencieux G5, dont le lecteur principal est l'administrateur et le seul membre,
 * sans sous-groupe, c'est-à-dire exactement l'état `INVITE` (`StructureCommunityLib::getStateManage()`).
 *
 * Lancement : dev/test package=structure file=CommunityOnboarding
 */
class CommunityOnboardingTest extends CommunityRouteTest {

	public function setUp(): void {

		parent::setUp();

		// `run()` lit le groupe sur cette propriété : G4 a plusieurs membres, donc aucun appel à inviter.
		$this->communitySharing = $this->communitySilent;

		// Le décor laisse G5 en mise en route, qui tait l'appel à l'action hors de l'accueil.
		if($this->hasDecor()) {
			FeatureLib::updateFeature($this->getStructure($this->communitySilent), 'hasStart', FALSE);
			$this->forgetStatics();
		}

	}

	public function testMembersHideInvite(): void {

		$data = $this->run('membres', $this->user);

		$this->assertTrue($data instanceof \stdClass, 'la page Membres de G5 n\'a pas rendu sa vue');
		$this->assertEquals(StructureCommunityLib::NOTHING, $data->onboarding['state'], 'Membres affiche encore l\'appel à inviter');

	}

	public function testFarmsKeepInvite(): void {

		$data = $this->run('fermes', $this->user);

		$this->assertTrue($data instanceof \stdClass, 'la page Fermes de G5 n\'a pas rendu sa vue');
		$this->assertEquals(StructureCommunityLib::INVITE, $data->onboarding['state'], 'Fermes a perdu l\'appel à inviter : le contrôle de Membres ne prouve plus rien');

	}

	/**
	 * Le bloc vide de l'onglet Fermes ne demande pas de ferme à qui l'accueil n'en demande pas :
	 * l'encadrant ne s'y voit plus proposer d'en créer une, l'administrateur garde le geste.
	 * Relevé le 2026-12-11 par la relecture de G199b.
	 */
	public function testFarmsEmptyAsksFarmOnlyOfAdmin(): void {

		$this->communitySharing = FixtureLib::G3;

		$eStructure = $this->getStructure(FixtureLib::G3);

		$eRoleSupervisor = RoleLib::getOne($eStructure, 'supervisor');
		$eRoleAdmin = RoleLib::getOne($eStructure, 'admin');

		if($this->assertDecorPresent($eRoleSupervisor->notEmpty() and $eRoleAdmin->notEmpty(), 'G3 porte les rôles fixes Encadrant et Administrateur') === FALSE) {
			return;
		}

		$eUserSupervisor = $this->createUser('decor.onboarding.carte.encadrant@example.org', $eStructure, $eRoleSupervisor);
		$eUserAdmin = $this->createUser('decor.onboarding.carte.admin@example.org', $eStructure, $eRoleAdmin);

		$html = $this->renderFarmsEmpty($eUserSupervisor);

		$this->assertTrue($html !== '', 'l\'encadrant ne voit plus le bloc vide : le cas ne prouve plus rien');
		$this->assertFalse(str_contains($html, 'href="/demarrer/ferme"'), 'le bloc vide propose à l\'encadrant de créer une ferme');

		$this->forgetStatics();

		$this->assertTrue(str_contains($this->renderFarmsEmpty($eUserAdmin), 'href="/demarrer/ferme"'), 'l\'administrateur ne se voit plus proposer de créer une ferme : le cas de l\'encadrant ne prouve plus rien');

	}

	/**
	 * Le bloc que `community.v.php` rend pour ce lecteur sur un groupe sans ferme, d'après ce que la
	 * route `/fermes` a préparé. Le groupe du décor en a : les listes sont vidées au rendu.
	 */
	private function renderFarmsEmpty(\user\User $eUser): string {

		$data = $this->run('fermes', $eUser['id']);

		// `run()` rend la main hors connexion, et le bloc vide lit l'adhésion du lecteur.
		\user\ConnectionLib::setOnline($eUser);
		$this->forgetStatics();

		$class = StructureUi::getClass($data->eStructure);

		$html = new $class()->getStructures(
			$data->eStructure,
			$data->eCommunity,
			new \Collection(),
			new \Collection(),
			new \Collection(),
			$data->eStructure->canManage(),
			$data->hasShareable,
			$data->hasProducer,
			$data->hasDuplicate,
			onboarding: ($data->onboarding['state'] !== StructureCommunityLib::NOTHING)
		);

		\user\ConnectionLib::setOnline(new \user\User());

		return $html;

	}

	/**
	 * Une invitation en attente ne fait pas un membre de plus : l'état reste `INVITE`, et Membres le
	 * cache tout autant.
	 */
	public function testMembersHideInviteWithPendingInvitation(): void {

		$eStructure = $this->getStructure($this->communitySilent);

		\user\ConnectionLib::setOnline(\user\UserLib::getById($this->user, \user\User::getSelection()));

		$cRole = RoleLib::getByStructure($eStructure);

		$eInvite = new Invite([
			'structure' => $eStructure,
			'type' => Invite::MEMBER,
			'cRole' => $cRole,
			'cSection' => new \Collection(),
		]);

		$fw = new \FailWatch();

		$eInvite->build(['memberRole', 'memberSection', 'email'], [
			'memberRole' => RoleLib::getOne($eStructure, 'member')['id'],
			'memberSection' => '',
			'email' => 'decor.onboarding.invite@example.org',
		]);

		$this->assertTrue($fw->ok(), 'l\'invitation du décor est refusée par build()');

		InviteLib::create($eInvite);

		$this->assertEquals(StructureCommunityLib::INVITE, $this->run('fermes', $this->user)->onboarding['state'], 'une invitation en attente a changé l\'état de Fermes');
		$this->assertEquals(StructureCommunityLib::NOTHING, $this->run('membres', $this->user)->onboarding['state'], 'Membres affiche l\'appel à inviter quand une invitation est en attente');

	}

	/**
	 * Le conseiller d'un réseau encadre le groupe, il n'y apporte pas de ferme : l'accueil ne lui
	 * demande ni d'en créer une, ni d'en partager une. Relevé le 2026-10-07 par la recette à froid
	 * côté réseau, où il lisait « Créez votre ferme ».
	 */
	public function testAdvisorIsNotAskedForFarm(): void {

		$this->communitySharing = FixtureLib::G3;

		$eUser = \user\User::model()
			->select('id')
			->whereEmail('decor.g3.conseiller@example.org')
			->get();

		$this->assertTrue($eUser->notEmpty(), 'le conseiller de G3 manque au décor');

		$data = $this->run('fermes', $eUser['id']);

		$this->assertTrue($data instanceof \stdClass, 'la page Fermes de G3 n\'a pas rendu sa vue');
		$this->assertEquals(StructureCommunityLib::NOTHING, $data->onboarding['state'], 'l\'accueil demande une ferme au conseiller');

	}

	/**
	 * L'encadrant d'un réseau y vient pour ses formations : l'accueil ne lui demande pas de créer une
	 * ferme. Le droit en décide, pas le nom du rôle : un producteur du même réseau, sans ferme lui
	 * non plus, garde la demande. Relevé le 2026-12-10 par les glaçons des formations.
	 */
	public function testSupervisorIsNotAskedForFarm(): void {

		$this->communitySharing = FixtureLib::G3;

		$eStructure = $this->getStructure(FixtureLib::G3);

		$eRoleSupervisor = RoleLib::getOne($eStructure, 'supervisor');
		$eRoleMember = RoleLib::getOne($eStructure, 'member');

		if($this->assertDecorPresent($eRoleSupervisor->notEmpty() and $eRoleMember->notEmpty(), 'G3 porte les rôles fixes Encadrant et Producteur') === FALSE) {
			return;
		}

		$eUserSupervisor = $this->createUser('decor.onboarding.encadrant@example.org', $eStructure, $eRoleSupervisor);
		$eUserMember = $this->createUser('decor.onboarding.producteur@example.org', $eStructure, $eRoleMember);

		$this->assertEquals(StructureCommunityLib::NOTHING, $this->run('fermes', $eUserSupervisor['id'])->onboarding['state'], 'l\'accueil demande une ferme à l\'encadrant');

		$this->forgetStatics();

		$this->assertEquals(StructureCommunityLib::FARM, $this->run('fermes', $eUserMember['id'])->onboarding['state'], 'le producteur sans ferme ne se voit plus demander d\'en créer une : le cas de l\'encadrant ne prouve plus rien');

		// Un rôle sur mesure qui écrit les formations, sans administrer le réseau, suit le même droit.
		// Hors build() : le rôle n'est que le décor de l'accueil, ses règles sont éprouvées par RoleLearning.
		$eRoleWriter = new Role([
			'structure' => $eStructure,
			'name' => 'zzTest Formations',
			'learning' => Role::FULL
		]);

		RoleLib::create($eRoleWriter);

		$eUserWriter = $this->createUser('decor.onboarding.formations@example.org', $eStructure, $eRoleWriter);

		$this->forgetStatics();

		$this->assertEquals(StructureCommunityLib::NOTHING, $this->run('fermes', $eUserWriter['id'])->onboarding['state'], 'l\'accueil demande une ferme à qui écrit les formations');

	}

	/**
	 * Un compte fictif, sans ferme, membre de `$eStructure` sous `$eRole`.
	 */
	private function createUser(string $email, Structure $eStructure, Role $eRole): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Accueil',
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Hors build() : le compte n'est que le décor de l'accueil, ses règles sont éprouvées par le package user.
		\user\UserLib::create($eUser);

		// Hors build(), comme le pose InviteLib::accept() : un membre entre par une invitation, aucun
		// formulaire ne le construit.
		MemberLib::create(new Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => $eRole,
			'status' => Member::IN
		]));

		return $eUser;

	}

}
?>
