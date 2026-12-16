<?php
namespace structure;

/**
 * L'adhésion de visite (`MemberLib::getVisitor()`) : un compte de `StructureSetting::$visitorUsers`, aussi
 * administrateur du site, entre dans tout réseau et tout groupe de formation actif avec le rôle d'administrateur
 * du groupe, sans qu'aucune ligne soit écrite dans les adhésions. Chaque garde a son cas : la liste, l'administration
 * du site, le type et le statut du groupe, le refus d'écrire une adhésion sans ligne, les droits que la visite ne
 * donne pas (clé d'API, participation, invitation tenue pour acceptée) et l'inscription au journal de l'administration.
 *
 * Le même compte, membre du groupe avec un rôle moindre, en est aussi administrateur : `getMember()` rend une copie de
 * son adhésion au rôle prêté, que rien n'écrit, et ce qu'il est vraiment (Profil, départ, réglages de notification)
 * se lit sur son adhésion écrite (`Structure::getMemberReal()`).
 *
 * La liste et les administrateurs du site se posent par affectation dans le test et se remettent après chaque
 * méthode : le secret de l'installation ne compte pas ici.
 *
 * Décor : `decor.sans.structure@example.org`, qui n'adhère à aucune structure, visite ; `decor.g2.enseignant@example.org`
 * administre le groupe de formation G2 et sert de membre réel. `decor.f1.admin@example.org`, membre simple du réseau G3
 * et administrateur de F1, et `decor.g2.eleve@example.org`, élève de G2, sont les membres que la liste élève ;
 * `decor.g3.conseiller@example.org`, conseiller de G3, est l'autre personne. L'AMAP A1 est le groupe d'un autre type.
 * Isolation : la transaction de `\dev\TransactionTest`, annulée après chaque méthode, couvre les adhésions, les
 * structures et le journal, tous dans la base commune.
 *
 * Lancement : dev/test package=structure file=MemberVisitor
 */
class MemberVisitorTest extends \dev\TransactionTest {

	const EMAIL_VISITOR = 'decor.sans.structure@example.org';
	const EMAIL_MEMBER = 'decor.g2.enseignant@example.org';
	const EMAIL_ELEVATED = 'decor.f1.admin@example.org';
	const EMAIL_STUDENT = 'decor.g2.eleve@example.org';
	const EMAIL_ADVISOR = 'decor.g3.conseiller@example.org';

	private \user\User $eUserVisitor;
	private \user\User $eUserMember;
	private \user\User $eUserElevated;
	private \user\User $eUserStudent;
	private \user\User $eUserAdvisor;

	/** Ce que le test change et remet : le compte en ligne, les deux listes et le drapeau du journal vivent dans le processus. */
	private \user\User $eUserInitial;
	private array $visitorUsersInitial;
	private array $adminInitial;
	private bool $recordedInitial;

	private ?string $decorFailure = NULL;

	protected function getTransactionModel(): \ModuleModel {
		return Member::model();
	}

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->visitorUsersInitial = StructureSetting::$visitorUsers;
		$this->adminInitial = \user\UserSetting::$admin;
		$this->recordedInitial = $this->getRecorded();

		// Une exception qui sort de `init()` interrompt le fichier sans bilan : le refus se garde pour chaque cas.
		try {
			$this->readDecor();
		} catch(\Throwable $e) {
			$this->decorFailure = $e->getMessage();
		}

	}

	public function setUp(): void {

		parent::setUp();

		StructureSetting::$visitorUsers = [];
		\user\UserSetting::$admin = $this->adminInitial;
		MemberLib::clearCache();

	}

	public function tearDown(): void {

		$this->restore();

		parent::tearDown();

	}

	public function finalize(): void {
		$this->restore();
	}

	private function restore(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);
		StructureSetting::$visitorUsers = $this->visitorUsersInitial;
		\user\UserSetting::$admin = $this->adminInitial;
		$this->setRecorded($this->recordedInitial);
		MemberLib::clearCache();

	}

	/** Un compte listé et administrateur du site entre dans un réseau et dans un groupe de formation. */
	public function testNetworkAndEducationOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openVisitor();

		foreach([FixtureLib::G3, FixtureLib::G2] as $structure) {

			$eStructure = $this->getStructure($structure);
			$eMember = $eStructure->getMember();

			$this->assertTrue($eMember->notEmpty(), 'la visite ouvre la structure '.$structure);
			$this->assertTrue($eMember->isVisitor(), 'sans ligne en base, structure '.$structure);
			$this->assertTrue($eStructure->isMember(), 'comme un membre, structure '.$structure);
			$this->assertTrue($eStructure->canManage(), 'avec les droits d\'un administrateur du groupe, structure '.$structure);
			$this->assertTrue($eMember->isRole('learning', Role::FULL), 'tous les rôles, structure '.$structure);
			$this->assertFalse($eStructure->canManageApi(), 'mais pas la clé d\'API, structure '.$structure);
			$this->assertFalse($eStructure->canParticipate(), 'ni la participation, structure '.$structure);

			$eInvite = new Invite(['type' => Invite::MEMBER, 'structure' => $eStructure, 'memberRole' => new Role()]);

			$this->assertFalse($eInvite->isJoined(), 'une invitation reste à accepter, structure '.$structure);

		}

	}

	/** Le même compte hors de la liste, ou une liste vide, n'ouvre rien. */
	public function testOutsideListClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openVisitor();

		StructureSetting::$visitorUsers = [];
		MemberLib::clearCache();

		$this->assertTrue($this->getStructure(FixtureLib::G3)->getMember()->empty(), 'liste vide');

		StructureSetting::$visitorUsers = [$this->eUserMember['id']];
		MemberLib::clearCache();

		$this->assertTrue($this->getStructure(FixtureLib::G3)->getMember()->empty(), 'liste qui nomme un autre compte');

		StructureSetting::$visitorUsers = [(string)$this->eUserVisitor['id']];
		MemberLib::clearCache();

		$this->assertTrue($this->getStructure(FixtureLib::G3)->getMember()->empty(), 'un identifiant en chaine ne vaut pas le compte');

	}

	/** Un compte listé qui n'administre pas le site n'entre nulle part. */
	public function testNotAdminClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openVisitor();

		\user\UserSetting::$admin = array_values(array_diff($this->adminInitial, [$this->eUserVisitor['id']]));
		MemberLib::clearCache();

		$this->assertTrue($this->getStructure(FixtureLib::G3)->getMember()->empty());

	}

	/** Une AMAP et une ferme restent fermées. */
	public function testOtherTypesClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openVisitor();

		$this->assertTrue($this->getStructure(FixtureLib::G3)->getMember()->notEmpty(), 'le réseau s\'ouvre, le cas sait trouver');
		$this->assertTrue($this->getStructure(FixtureLib::A1)->getMember()->empty(), 'AMAP');
		$this->assertTrue($this->getStructure(FixtureLib::F1)->getMember()->empty(), 'ferme');

		// Une structure qui ne porte que son identifiant se relit en base.
		MemberLib::clearCache();

		$this->assertTrue(new Structure(['id' => FixtureLib::G3])->getMember()->notEmpty(), 'le réseau par son seul identifiant');
		$this->assertTrue(new Structure(['id' => FixtureLib::A1])->getMember()->empty(), 'l\'AMAP par son seul identifiant');

	}

	/** Un réseau fermé ne s'ouvre pas. */
	public function testClosedStructureClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openVisitor();

		// Sans `build()` ni `StructureLib::close()` : seul le statut compte ici, et la transaction l'annule.
		Structure::model()->update($this->getStructure(FixtureLib::G3), ['status' => Structure::CLOSED]);
		MemberLib::clearCache();

		$this->assertTrue($this->getStructure(FixtureLib::G3)->getMember()->empty());

	}

	/** La visite ne laisse aucune ligne dans les adhésions, et une écriture de son adhésion est refusée. */
	public function testNothingWritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openVisitor();

		$before = $this->countMembers();

		$eStructure = $this->getStructure(FixtureLib::G3);
		$eMember = $eStructure->getMember();

		$this->assertTrue($eMember->notEmpty(), 'le cas sait trouver la visite');

		MemberLib::visit($eStructure);

		$this->assertEquals(Member::GRID, MemberLib::setView('viewPlanningWeek', $eStructure, Member::GRID), 'la préférence vaut pour la requête');
		$this->assertEquals($before, $this->countMembers(), 'aucune ligne dans les adhésions');

		$writes = [
			'update' => fn() => MemberLib::update($eMember, ['viewPlanningWeek']),
			'updateNotifications' => fn() => MemberLib::updateNotifications($eMember),
			'leave' => fn() => MemberLib::leave($eMember),
			'deleteInternal' => fn() => MemberLib::deleteInternal($eMember),
		];

		foreach($writes as $name => $write) {

			try {
				$write();
				$this->assertFail($name.' écrit une adhésion sans ligne');
			} catch(\NotExpectedAction) {
				$this->assertPass();
			}

		}

		$this->assertEquals($before, $this->countMembers(), 'toujours aucune ligne');

	}

	/** Un membre réel garde ses droits, la participation et la clé d'API, et sa page ne s'écrit pas au journal. */
	public function testRealMemberUnchanged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\UserSetting::$admin[] = $this->eUserMember['id'];
		StructureSetting::$visitorUsers = [$this->eUserMember['id']];
		$this->connect($this->eUserMember);
		$this->setRecorded(FALSE);

		$before = $this->countLogs($this->eUserMember);

		$eStructure = $this->getStructure(FixtureLib::G2);

		$this->assertTrue($eStructure->getMember()->exists(), 'l\'adhésion réelle passe devant la visite');
		$this->assertTrue($eStructure->getMember() === MemberLib::getOnline()[FixtureLib::G2], 'l\'adhésion administratrice est rendue telle quelle');
		$this->assertFalse($eStructure->getMember()->isVisitor());
		$this->assertTrue($eStructure->canParticipate());
		$this->assertTrue($eStructure->canManageApi());
		$this->assertTrue(new Invite(['type' => Invite::MEMBER, 'structure' => $eStructure, 'memberRole' => new Role()])->isJoined(), 'le membre a déjà rejoint');
		$this->assertEquals($before, $this->countLogs($this->eUserMember), 'rien au journal');

	}

	/** Un membre d'un rôle moindre, dans la liste, est administrateur du groupe sur une copie de son adhésion. */
	public function testMemberElevated(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		foreach([[$this->eUserElevated, FixtureLib::G3], [$this->eUserStudent, FixtureLib::G2]] as [$eUser, $structure]) {

			$this->openList($eUser);

			$eStructure = $this->getStructure($structure);
			$eMember = $eStructure->getMember();
			$eMemberReal = $eStructure->getMemberReal();

			$this->assertTrue($eMember->exists(), 'la copie garde la ligne, structure '.$structure);
			$this->assertTrue($eMember->is($eMemberReal), 'le même id que l\'adhésion écrite, structure '.$structure);
			$this->assertTrue($eMember->isAdmin(), 'administrateur, structure '.$structure);
			$this->assertTrue($eStructure->canManage(), 'avec les droits d\'un administrateur du groupe, structure '.$structure);
			$this->assertTrue($eMember->isRole('learning', Role::FULL), 'tous les rôles, structure '.$structure);
			$this->assertTrue($eMember->isVisitor(), 'des droits venus de la liste, structure '.$structure);
			$this->assertTrue($eStructure->canParticipate(), 'il participe avec son adhésion, structure '.$structure);
			$this->assertFalse($eStructure->canManageApi(), 'mais pas la clé d\'API, structure '.$structure);
			$this->assertTrue(new Invite(['type' => Invite::MEMBER, 'structure' => $eStructure, 'memberRole' => new Role()])->isJoined(), 'il a déjà rejoint, structure '.$structure);
			$this->assertFalse($eMemberReal['role']['admin'], 'l\'adhésion écrite garde son rôle, structure '.$structure);
			$this->assertFalse(MemberLib::getOnline()[$structure]['role']['admin'], 'l\'élément partagé de getOnline() aussi, structure '.$structure);

		}

	}

	/** Hors d'une des deux listes, ou sur une structure que la liste n'ouvre pas, l'adhésion est rendue telle quelle. */
	public function testMemberOutsideListUnchanged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\UserSetting::$admin[] = $this->eUserElevated['id'];
		$this->connect($this->eUserElevated);

		$this->assertFalse($this->getStructure(FixtureLib::G3)->canManage(), 'administrateur du site, hors de la liste');

		\user\UserSetting::$admin = $this->adminInitial;
		StructureSetting::$visitorUsers = [$this->eUserElevated['id']];
		$this->connect($this->eUserElevated);

		$this->assertFalse($this->getStructure(FixtureLib::G3)->canManage(), 'dans la liste, sans administrer le site');

		$this->openList($this->eUserElevated);

		$this->assertTrue($this->getStructure(FixtureLib::G3)->canManage(), 'dans les deux listes, le cas sait élever');
		$this->assertTrue($this->getStructure(FixtureLib::F1)->getMember() === MemberLib::getOnline()[FixtureLib::F1], 'une ferme ne s\'élève pas, son adhésion est rendue telle quelle');

	}

	/** L'élévation ne vaut que pour la personne en ligne : l'adhésion d'une autre se lit telle qu'elle est écrite. */
	public function testOtherPersonUnchanged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openList($this->eUserElevated);

		$eStructure = $this->getStructure(FixtureLib::G3);

		$this->assertTrue($eStructure->getMemberBy($this->eUserElevated)->isAdmin(), 'la personne en ligne passe par getMember()');
		$this->assertEquals('advisor', $eStructure->getMemberBy($this->eUserAdvisor)['role']['fqn'], 'le conseiller garde son rôle');

		$this->connect($this->eUserAdvisor);

		$this->assertFalse($eStructure->getMemberBy($this->eUserElevated)['role']['admin'], 'vu par le conseiller');
		$this->assertFalse(MemberLib::isAdmin($this->eUserElevated, $eStructure), 'relu en base, comme sous l\'API');

	}

	/** Le rôle prêté ne s'écrit jamais : les écritures bornées passent, celles qui écrivent ou jugent le rôle lèvent. */
	public function testElevatedRoleNotWritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openList($this->eUserElevated);

		$eStructure = $this->getStructure(FixtureLib::G3);
		$eMember = $eStructure->getMember();

		$roleBefore = $this->readRole($eMember);
		$adminsBefore = MemberLib::countAdminsByStructure($eStructure);

		$this->assertTrue($eMember->isAdmin(), 'le cas sait élever');

		MemberLib::visit($eStructure);

		$view = ($eMember['viewPlanningWeek'] === Member::GRID) ? Member::COLUMNS : Member::GRID;

		MemberLib::setView('viewPlanningWeek', $eStructure, $view);

		$this->assertEquals($view, $eStructure->getMember()['viewPlanningWeek'], 'la vue posée se relit dans la requête');
		$this->assertEquals($view, Member::model()->select(['viewPlanningWeek'])->whereId($eMember['id'])->get()['viewPlanningWeek'], 'et s\'écrit sur la ligne');

		MemberLib::update($eMember, ['viewPlanningWeek']);
		MemberLib::updateNotifications($eMember);

		$writes = [
			'update du rôle' => fn() => MemberLib::update($eMember, ['role']),
			'leave' => fn() => MemberLib::leave($eMember),
			'deleteInternal' => fn() => MemberLib::deleteInternal($eMember),
		];

		foreach($writes as $name => $write) {

			try {
				$write();
				$this->assertFail($name.' passe sur le rôle prêté');
			} catch(\NotExpectedAction) {
				$this->assertPass();
			}

		}

		$this->assertEquals($roleBefore, $this->readRole($eMember), 'le rôle en base est inchangé');
		$this->assertEquals($adminsBefore, MemberLib::countAdminsByStructure($eStructure), 'le compte des administrateurs aussi');

		$eMemberListed = MemberLib::getByStructure($eStructure, index: NULL)->find(fn(Member $eMemberListed) => $eMemberListed['user']->is($this->eUserElevated))->first();

		$this->assertFalse($eMemberListed['role']['admin'], 'l\'équipe le range sous son rôle réel');

	}

	/** Une requête où l'élévation joue s'écrit au journal de l'administration, une seule fois et sans compte emprunté. */
	public function testElevationLogged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openList($this->eUserElevated);
		$this->setRecorded(FALSE);

		$before = $this->countLogs($this->eUserElevated);

		$this->getStructure(FixtureLib::A1)->getMember();
		$this->getStructure(FixtureLib::F1)->getMember();

		$this->assertEquals($before, $this->countLogs($this->eUserElevated), 'une AMAP et une ferme ne s\'écrivent pas');

		$this->getStructure(FixtureLib::G3)->getMember();

		$cAdminLog = \user\AdminLog::model()
			->select(['userExternal'])
			->whereUser($this->eUserElevated)
			->sort(['id' => SORT_DESC])
			->getCollection();

		$this->assertEquals($before + 1, $cAdminLog->count(), 'une ligne pour la requête');
		$this->assertTrue($cAdminLog->first()['userExternal']->empty(), 'sans compte emprunté');

	}

	/** La page d'autorisation d'une application tierce ne propose pas le groupe où la liste élève. */
	public function testElevatedNotOfferedToApplication(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openList($this->eUserElevated);

		$this->assertTrue($this->getStructure(FixtureLib::G3)->acceptApi(), 'le réseau accepte l\'API, le cas sait proposer');

		$data = new \stdClass();
		[$getBefore, $_GET] = [$_GET, ['client_id' => 'test']];

		try {
			ApiKeyLib::resolveAuthorize($data);
			$this->assertFail('resolveAuthorize() a rendu sans action');
		} catch(\RedirectAction $action) {
			$url = new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action);
			$this->assertFalse(str_contains($url, 'structure='.FixtureLib::G3), 'la redirection ne mène pas au réseau');
		} catch(\ViewAction) {
			$this->assertFalse($data->cStructureAuthorize->offsetExists(FixtureLib::G3), 'le choix ne propose pas le réseau');
		} finally {
			$_GET = $getBefore;
		}

	}

	/** Profil, panneau de départ et réglages de notification disent l'adhésion écrite, pas le rôle prêté. */
	public function testPagesReadRealRole(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openList($this->eUserElevated);

		$eStructure = $this->getStructure(FixtureLib::G3);

		$this->assertTrue($eStructure->getMember()->isAdmin(), 'le cas sait élever');
		$this->assertEquals(0, MemberLib::countAdminsByStructure($eStructure), 'le réseau n\'a aucun administrateur écrit, le cas sait juger le dernier');

		$data = $this->runPage('structure/community', '/groupe/{id}/profil', $eStructure);

		$this->assertFalse($data->eMemberReal['role']['admin'], 'Profil dit le rôle réel');

		$data = $this->runPage('structure/community', 'breakLeave', $eStructure);

		$this->assertFalse($data->eMember['role']['admin'], 'le départ porte l\'adhésion écrite');
		$this->assertFalse($data->lastAdmin, 'il n\'est pas le dernier administrateur');

		if($this->assertDecorPresent(\notification\NotificationSetting::isEnabled($eStructure), 'les notifications sont ouvertes au réseau G3') === FALSE) {
			return;
		}

		$data = $this->runPage('notification/notification', '/groupe/{id}/notifications/reglages', $eStructure);

		$this->assertFalse($data->eMemberReal->isVisitor(), 'les réglages portent l\'adhésion écrite');
		$this->assertFalse($data->eMemberReal['role']['admin'], 'sur son rôle réel');

		// Un type que seul le rôle prêté ferait recevoir : son réglage se refuse, et l'adhésion n'en écrit aucun.
		$type = \structure\NotificationLib::PRODUCER_JOINED;
		$value = 'off';

		$this->assertTrue(\notification\NotificationLib::isSettable($eStructure, $eStructure->getMember(), $type, $value), 'le rôle prêté le réglerait, le cas sait refuser');
		$this->assertFalse(\notification\NotificationLib::isSettable($eStructure, $eStructure->getMemberReal(), $type, $value), 'le rôle réel ne le règle pas');

		$notificationsBefore = $this->readNotifications($eStructure->getMemberReal());

		$eAction = $this->postPage('notification/notification', 'doUpdateSetting', $eStructure, [
			'type' => $type,
			'value' => $value
		]);

		$this->assertTrue($eAction instanceof \NotExpectedAction, 'le réglage d\'un type prêté se refuse');
		$this->assertEquals($notificationsBefore, $this->readNotifications($eStructure->getMemberReal()), 'aucun réglage écrit');

	}

	/** Une requête qui ouvre une visite s'écrit une fois au journal de l'administration, sans compte emprunté. */
	public function testVisitLogged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->openVisitor();
		$this->setRecorded(FALSE);

		$before = $this->countLogs($this->eUserVisitor);

		$this->getStructure(FixtureLib::A1)->getMember();

		$this->assertEquals($before, $this->countLogs($this->eUserVisitor), 'une structure fermée à la visite ne s\'écrit pas');

		$this->getStructure(FixtureLib::G3)->getMember();
		$this->getStructure(FixtureLib::G2)->getMember();

		$cAdminLog = \user\AdminLog::model()
			->select(['userExternal', 'request'])
			->whereUser($this->eUserVisitor)
			->sort(['id' => SORT_DESC])
			->getCollection();

		$this->assertEquals($before + 1, $cAdminLog->count(), 'une ligne pour la requête');
		$this->assertTrue($cAdminLog->first()['userExternal']->empty(), 'sans compte emprunté');
		$this->assertEquals(LIME_REQUEST_PATH, $cAdminLog->first()['request']);

		$this->assertTrue(\user\AdminLogLib::acceptExternal('GET', '/groupe/'.FixtureLib::G3, NULL), 'une commande sans page s\'écrit');

		$eAdminLog = \user\AdminLogLib::preparePathEntry($this->eUserVisitor, '/groupe/'.FixtureLib::G3.'/membres', 'GET', [], []);

		$this->assertEquals([\user\AdminLogLib::TARGET_STRUCTURE, FixtureLib::G3], \user\AdminLogLib::getTarget($eAdminLog), 'la page d\'un groupe désigne sa structure');

	}

	private function openVisitor(): void {
		$this->openList($this->eUserVisitor);
	}

	/** Le compte entre dans les deux listes, puis se connecte. */
	private function openList(\user\User $eUser): void {

		\user\UserSetting::$admin[] = $eUser['id'];
		StructureSetting::$visitorUsers = [$eUser['id']];
		$this->connect($eUser);

	}

	/**
	 * Joue une page comme une requête GET de la personne en ligne, et rend ce qu'elle a préparé : chaque page de ces
	 * cas lit la structure par `id`.
	 */
	private function runPage(string $request, string $route, Structure $eStructure): \stdClass {

		$data = new \stdClass();
		$this->executePage($request, $route, $eStructure, NULL, $data);

		return $data;

	}

	/** Joue une action postée par la personne en ligne, et rend l'action par laquelle elle se conclut. */
	private function postPage(string $request, string $route, Structure $eStructure, array $post): \Action {
		return $this->executePage($request, $route, $eStructure, $post, new \stdClass());
	}

	private function executePage(string $request, string $route, Structure $eStructure, ?array $post, \stdClass $data): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, $post === NULL ? 'GET' : 'POST');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = ['id' => (string)$eStructure['id']];
		$_POST = $post ?? [];
		$_REQUEST = $_GET + $_POST;

		$data->eUserOnline = \user\ConnectionLib::getOnline();
		$data->notificationsUnseen = MemberLib::getUnseenByStructure();

		try {
			\Page::execute([[$request, $route, [], NULL]], $data);
		} catch(\Action $eAction) {
			return $eAction;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
		}

		throw new \Exception($request.':'.$route.' n\'a levé aucune action');

	}

	private function readNotifications(Member $eMember): array {
		return Member::model()->select(['notifications'])->whereId($eMember['id'])->get()['notifications'];
	}

	private function readRole(Member $eMember): int {
		return Member::model()->select(['role'])->whereId($eMember['id'])->get()['role']['id'];
	}

	private function assertFixtures(): bool {

		if($this->decorFailure !== NULL) {
			$this->assertFail('décor des tests absent ou dérivé : '.$this->decorFailure.'. Le décor se monte par structure/configure/fixtureAi write=1');
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Les identifiants d'utilisateur changent d'une base à l'autre : ils se lisent par le courriel. Le visiteur
	 * n'adhère à rien, sans quoi une adhésion réelle passerait devant la visite.
	 */
	private function readDecor(): void {

		$gaps = FixtureLib::check([FixtureLib::G3, FixtureLib::G2, FixtureLib::A1, FixtureLib::F1]);

		if($gaps !== []) {
			throw new \Exception(implode(' ; ', $gaps));
		}

		$emails = [self::EMAIL_VISITOR, self::EMAIL_MEMBER, self::EMAIL_ELEVATED, self::EMAIL_STUDENT, self::EMAIL_ADVISOR];

		$cUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('IN', $emails)
			->getCollection(index: 'email');

		foreach($emails as $email) {

			if($cUser->offsetExists($email) === FALSE) {
				throw new \Exception('le compte '.$email.' est absent');
			}

		}

		$this->eUserVisitor = $cUser[self::EMAIL_VISITOR];
		$this->eUserMember = $cUser[self::EMAIL_MEMBER];
		$this->eUserElevated = $cUser[self::EMAIL_ELEVATED];
		$this->eUserStudent = $cUser[self::EMAIL_STUDENT];
		$this->eUserAdvisor = $cUser[self::EMAIL_ADVISOR];

		if(Member::model()->whereUser($this->eUserVisitor)->exists()) {
			throw new \Exception('le compte '.self::EMAIL_VISITOR.' adhère à une structure');
		}

		// Le rôle de chaque adhésion dont un cas dépend.
		$roles = [
			[$this->eUserElevated, FixtureLib::G3, 'member'],
			[$this->eUserElevated, FixtureLib::F1, 'admin'],
			[$this->eUserStudent, FixtureLib::G2, 'student'],
			[$this->eUserAdvisor, FixtureLib::G3, 'advisor'],
		];

		foreach($roles as [$eUser, $structure, $fqn]) {

			$exists = Member::model()
				->join(Role::model(), 'm1.role = m2.id')
				->where('m1.user', $eUser)
				->where('m1.structure', $structure)
				->where('m1.status', Member::IN)
				->where('m2.fqn', $fqn)
				->exists();

			if($exists === FALSE) {
				throw new \Exception('le compte '.$eUser['email'].' n\'est pas '.$fqn.' de la structure '.$structure);
			}

		}

	}

	private function connect(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser);
		MemberLib::clearCache();

	}

	private function getStructure(int $structure): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($structure)
			->get();

	}

	private function countMembers(): int {
		return Member::model()->whereUser($this->eUserVisitor)->count();
	}

	private function countLogs(\user\User $eUser): int {
		return \user\AdminLog::model()->whereUser($eUser)->count();
	}

	private function getRecorded(): bool {
		return new \ReflectionProperty(\user\AdminLogLib::class, 'recorded')->getValue();
	}

	private function setRecorded(bool $recorded): void {
		new \ReflectionProperty(\user\AdminLogLib::class, 'recorded')->setValue(NULL, $recorded);
	}

}
?>
