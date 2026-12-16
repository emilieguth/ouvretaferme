<?php
namespace structure;

/**
 * Une adresse d'invitation s'enregistre en minuscules, et l'acceptation ne regarde pas la casse.
 *
 * L'acceptation compare l'adresse du compte à celle de l'invitation (`Invite::acceptEmail()`) : une
 * invitation de membre écrite `Prenom.Nom@…` était refusée au compte `prenom.nom@…` qui l'ouvrait, alors
 * que les requêtes SQL du même chemin, sous une collation qui ignore la casse, la retrouvaient.
 * Décidé le 2026-11-18 : la casse se ramène sur chaque voie de création, et l'acceptation compare les
 * deux adresses en minuscules, pour les invitations déjà enregistrées avec une majuscule.
 *
 * L'adresse enregistrée se relit en PHP : `whereEmail()` ne voit pas la casse et ne prouverait rien.
 *
 * Décor : le groupe partageant G4, administré par le lecteur principal (`CommunityFixtureTest`). Le
 * compte qui accepte est créé dans la transaction, sous une adresse en `example.org` où rien n'est délivré.
 * Isolation : une transaction par méthode, annulée en tearDown() (`CommunityRouteTest`).
 *
 * Lancement : dev/test package=structure file=InviteEmailCase
 */
class InviteEmailCaseTest extends CommunityRouteTest {

	public function testDoCreateMemberLowercases(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->communitySharing);
		$eRole = $this->getRoleAudience($eStructure);

		$action = $this->post('structure/invite:doCreateMember', $this->user, [
			'structure' => (string)$eStructure['id'],
			'memberRole' => (string)$eRole['id'],
			'memberSection' => '',
			'member' => '',
			'email' => 'ZZtest.G151.Membre@Example.org',
			'limit' => '',
			'expiresAt' => ''
		]);

		$this->assertEquals(\RedirectAction::class, $action[0], 'l\'invitation part : '.json_encode($action[1]));
		$this->assertEquals(['zztest.g151.membre@example.org'], $this->getEmails($eStructure, 'zztest.g151.membre@example.org'), 'et son adresse est enregistrée en minuscules');

	}

	/**
	 * La mise en route dédoublonne deux graphies d'une même adresse en gardant la dernière écrite : la
	 * graphie à majuscules vient donc en second, celle qui était enregistrée avant la correction.
	 */
	public function testDoStartInvitesLowercases(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->communitySharing);

		FeatureLib::updateFeature($eStructure, 'hasStart', TRUE);
		$this->forgetStatics();

		$action = $this->post('structure/community:doStartInvites', $this->user, [
			'id' => (string)$eStructure['id'],
			'origin' => CommunityStartUi::ORIGIN_HOME,
			'audience' => array_key_first($eStructure->getAudienceRoles()),
			'emails' => "zztest.g151.depart@example.org\nZZtest.G151.Depart@Example.org"
		]);

		$this->assertEquals(\RedirectAction::class, $action[0], 'l\'invitation de la mise en route part : '.json_encode($action[1]));
		$this->assertEquals(['zztest.g151.depart@example.org'], $this->getEmails($eStructure, 'zztest.g151.depart@example.org'), 'deux graphies d\'une adresse font une seule invitation, enregistrée en minuscules');

	}

	/**
	 * Une invitation enregistrée avant la correction, avec une majuscule, s'accepte par le compte dont
	 * l'adresse ne diffère que par la casse.
	 */
	public function testDoJoinAcceptsAnInviteWithCapitals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->communitySharing);
		$eUser = $this->createUser('zztest.g151.arrivee@example.org');
		$eInvite = $this->createInviteWithCapitals($eStructure, 'ZZtest.G151.Arrivee@example.org');

		$action = $this->post('structure/invite:doJoin', $eUser['id'], [
			'key' => $eInvite['key'],
			'tos' => '1'
		]);

		$this->assertEquals([\RedirectAction::class, '/structure/invite:welcome?key='.$eInvite['key']], $action, 'l\'invitation est acceptée');

		$this->assertTrue(
			Member::model()
				->whereStructure($eStructure)
				->whereUser($eUser)
				->whereStatus(Member::IN)
				->exists(),
			'et le compte rejoint le groupe'
		);

	}

	public function testDoJoinRefusesAnotherAddress(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->communitySharing);
		$eUser = $this->createUser('zztest.g151.autre@example.org');
		$eInvite = $this->createInviteWithCapitals($eStructure, 'ZZtest.G151.Arrivee@example.org');

		$action = $this->post('structure/invite:doJoin', $eUser['id'], [
			'key' => $eInvite['key'],
			'tos' => '1'
		]);

		$this->assertEquals(\FailAction::class, $action[0], 'une invitation réservée à une autre adresse est refusée');
		$this->assertEquals(['Invite::invalidEmail'], array_column($action[1] ?? [], 0), 'parce que l\'adresse n\'est pas la sienne');

	}

	public function testAcceptEmailIgnoresCase(): void {

		$eInvite = new Invite(['email' => 'ZZtest.G151.Arrivee@example.org']);

		$this->assertTrue($eInvite->acceptEmail('zztest.g151.arrivee@example.org'), 'une invitation à majuscule vaut pour l\'adresse en minuscules');
		$this->assertTrue($eInvite->acceptEmail('ZZTEST.G151.ARRIVEE@EXAMPLE.ORG'), 'et pour toute autre casse');
		$this->assertFalse($eInvite->acceptEmail('zztest.g151.autre@example.org'), 'pas pour une autre adresse');
		$this->assertTrue(new Invite(['email' => NULL])->acceptEmail('zztest.g151.autre@example.org'), 'un lien sans adresse vaut pour tous');

	}

	/** Le rôle que le groupe propose à ses membres, celui que la page des membres invite. */
	private function getRoleAudience(Structure $eStructure): Role {

		$roles = $eStructure->getAudienceRoles();

		return RoleLib::getOne($eStructure, $roles['member'] ?? reset($roles));

	}

	/** Les adresses des invitations de la structure qui répondent à `$email`, telles qu'enregistrées. */
	private function getEmails(Structure $eStructure, string $email): array {

		return Invite::model()
			->select('email')
			->whereStructure($eStructure)
			->whereEmail($email)
			->getColumn('email');

	}

	private function createUser(string $email): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'G151',
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Hors build() : le compte n'est que le décor d'une acceptation, ses règles sont éprouvées par le package user.
		\user\UserLib::create($eUser);

		return \user\UserLib::getById($eUser['id'], \user\User::getSelection());

	}

	/**
	 * Une invitation de membre réservée à `$email`, enregistrée avec sa majuscule comme avant la correction.
	 *
	 * Créée par le Lib puis réécrite hors de lui : `InviteLib::create()` ramène désormais l'adresse en
	 * minuscules, et c'est l'invitation déjà en base que le cas éprouve.
	 */
	private function createInviteWithCapitals(Structure $eStructure, string $email): Invite {

		$eInvite = new Invite([
			'structure' => $eStructure,
			'type' => Invite::MEMBER,
			'memberRole' => $this->getRoleAudience($eStructure),
			'email' => $email,
			'limit' => NULL,
			'expiresAt' => NULL,
			'notifyEmail' => FALSE,
			'sendMail' => FALSE
		]);

		// Hors build(), qui vérifierait la forme de l'adresse et le doublon d'invitation : le décor pose une
		// adresse de test neuve qu'il connait.
		InviteLib::create($eInvite);

		// Hors du Lib, dont create() ramène désormais l'adresse en minuscules : le cas éprouve une invitation
		// enregistrée avec sa majuscule avant la correction.
		Invite::model()
			->whereId($eInvite)
			->update(['email' => $email]);

		return InviteLib::getById($eInvite['id'], Invite::getSelection());

	}

	/**
	 * L'action jouée comme un formulaire, sous le compte `$user` : la classe de l'action levée, l'adresse
	 * d'une redirection, et pour un refus chaque échec avec son message et le champ qui le porte.
	 */
	private function post(string $path, int $user, array $input): array {

		$eUser = \user\UserLib::getById($user, \user\User::getSelection());
		\user\ConnectionLib::setOnline($eUser);

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		// Ce que le démarrage de l'application pose avant toute page (`main/Lime.s.php`), et que
		// `Page::execute()` ne rejoue pas : `doJoin` lit le compte en ligne sur `$data`.
		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
			return ['aucune action', NULL];
		} catch(\RedirectAction $action) {
			return [\RedirectAction::class, new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action)];
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return [\FailAction::class, is_string($fail) ? [[$fail, NULL, NULL]] : $fail->format()];
		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
			\user\ConnectionLib::setOnline(new \user\User());
			$this->forgetStatics();
		}

	}

}
?>
