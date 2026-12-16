<?php
namespace user;

/**
 * La session d'une prise d'identité nomme ses deux comptes.
 *
 * Elle ne portait que la clé `userOld` dans son contenu : `SessionLib::killByUser()` ne la trouvait
 * ni par le compte emprunté ni par l'administrateur, et un administrateur banni ou dont le mot de
 * passe venait de changer gardait la session, puis retrouvait son compte sans rien redonner.
 * `ConnectionLib::logInExternal()` notifie désormais `logInExternal`, que `session\UserObserverLib`
 * écrit dans les colonnes `user` et `userOld`, et `logOutExternal()` relit le bannissement et le
 * défi avant de rendre son compte à l'administrateur.
 *
 * Elle ne vaut aussi que pour un compte actif emprunté par un administrateur : un compte fermé ou suspendu
 * ne s'emprunte pas, la session d'un compte qui se ferme ensuite se ferme avec lui, quelle que soit sa
 * visibilité, et un administrateur retiré de la liste perd la prise d'identité qu'il tenait. Un retour
 * refusé envoie vers la connexion avec un message.
 *
 * En ligne de commande il n'y a pas de session ouverte : le test pose l'identifiant de la session
 * courante par `session_id()` sur une ligne qu'il sème, et `SessionLib::regenerate()` n'y fait rien.
 *
 * Lancement : dev/test package=user file=LoginExternal
 */
class LoginExternalTest extends \dev\TransactionTest {

	const SID = 'zzTestSessionPriseIdentite42';

	private User $eUserAdmin;
	private User $eUserMember;

	private array $adminInitial;
	private bool $challengeInitial;
	private array $cookieInitial;

	protected function getTransactionModel(): \ModuleModel {
		return User::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserAdmin = $this->createUser();
		$this->eUserMember = $this->createUser();

		$this->adminInitial = UserSetting::$admin;
		$this->challengeInitial = UserSetting::$challenge;
		$this->cookieInitial = $_COOKIE;

		// Une prise d'identité ne survit pas au retrait de son administrateur de la liste
		UserSetting::$admin[] = $this->eUserAdmin['id'];

		\session\SessionLib::clean();

		$eSession = new \session\Session([
			'sid' => self::SID,
			'content' => '',
		]);

		\session\Session::model()->insert($eSession);

		session_id(self::SID);

	}

	public function tearDown(): void {

		session_id('');

		\session\SessionLib::clean();

		UserSetting::$admin = $this->adminInitial;
		UserSetting::$challenge = $this->challengeInitial;
		$_COOKIE = $this->cookieInitial;

		parent::tearDown();

	}

	private function createUser(): User {

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => 'Identité',
			'email' => 'zztest.external.'.uniqid().'@example.org',
			'visibility' => User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		UserLib::create($eUser);

		return $eUser;

	}

	/**
	 * Les deux colonnes de la ligne de session, en numéros de compte.
	 */
	private function getColumns(): array {

		$eSession = \session\Session::model()
			->select(['user', 'userOld'])
			->whereSid(self::SID)
			->get();

		return [
			$eSession['user']->empty() ? NULL : $eSession['user']['id'],
			$eSession['userOld']->empty() ? NULL : $eSession['userOld']['id'],
		];

	}

	private function borrow(): void {

		$this->assertTrue(ConnectionLib::logInUser($this->eUserAdmin));
		$this->assertTrue(ConnectionLib::logInExternal($this->eUserMember, $this->eUserAdmin));

	}

	public function testTheSessionNamesBothAccountsThenOnlyTheAdministrator(): void {

		$this->assertTrue(ConnectionLib::logInUser($this->eUserAdmin));
		$this->assertEquals([$this->eUserAdmin['id'], NULL], $this->getColumns(), 'une connexion ordinaire ne nomme que son compte');

		$this->assertTrue(ConnectionLib::logInExternal($this->eUserMember, $this->eUserAdmin));
		$this->assertEquals([$this->eUserMember['id'], $this->eUserAdmin['id']], $this->getColumns(), 'la prise d\'identité nomme l\'emprunté et celui qui emprunte');

		$this->assertTrue(ConnectionLib::logOutExternal());
		$this->assertEquals([$this->eUserAdmin['id'], NULL], $this->getColumns(), 'le retour ne nomme plus que l\'administrateur');
		$this->assertEquals($this->eUserAdmin['id'], \session\SessionLib::get('user'));
		$this->assertFalse(ConnectionLib::isLoggedExternal());

	}

	public function testClosingTheSessionsOfTheAdministratorClosesTheBorrowingSession(): void {

		$this->borrow();

		\session\SessionLib::killByUser($this->eUserAdmin);

		$this->assertFalse(\session\Session::model()->whereSid(self::SID)->exists(), 'par l\'administrateur');

	}

	public function testClosingTheSessionsOfTheBorrowedAccountClosesTheBorrowingSession(): void {

		$this->borrow();

		\session\SessionLib::killByUser($this->eUserMember);

		$this->assertFalse(\session\Session::model()->whereSid(self::SID)->exists(), 'par le compte emprunté');

	}

	public function testABannedAdministratorDoesNotComeBack(): void {

		$this->borrow();

		// Écrit hors de BanLib::createBan(), qui ferme aussi les sessions du compte : le cas éprouve
		// le retour d'une session que cette fermeture aurait manquée
		$eBan = new Ban([
			'user' => $this->eUserAdmin,
			'admin' => $this->eUserMember,
			'reason' => 'zzTest',
			'since' => new \Sql('NOW()'),
			'until' => NULL,
		]);

		Ban::model()->insert($eBan);

		$this->assertTrue(ConnectionLib::logOutExternal());
		$this->assertEquals([NULL, NULL], $this->getColumns(), 'la session ne sert plus personne');
		$this->assertFalse(\session\SessionLib::exists('user'), 'aucun compte en session');

	}

	public function testAnAdministratorOnABannedAddressDoesNotComeBack(): void {

		$this->borrow();

		$ipInitial = $_SERVER['REMOTE_ADDR'] ?? NULL;
		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

		// Le bannissement vise l'adresse et un autre compte : seul le contrôle de l'adresse l'atteint
		$eBan = new Ban([
			'user' => $this->eUserMember,
			'admin' => $this->eUserMember,
			'ip' => '203.0.113.9',
			'reason' => 'zzTest',
			'since' => new \Sql('NOW()'),
			'until' => NULL,
		]);

		Ban::model()->insert($eBan);

		$this->assertTrue(ConnectionLib::logOutExternal());

		if($ipInitial === NULL) {
			unset($_SERVER['REMOTE_ADDR']);
		} else {
			$_SERVER['REMOTE_ADDR'] = $ipInitial;
		}

		$this->assertFalse(\session\SessionLib::exists('user'), 'aucun compte en session depuis une adresse bannie');

	}

	public function testAnAdministratorOwingAChallengeDoesNotComeBack(): void {

		$this->borrow();

		UserSetting::$challenge = TRUE;
		unset($_COOKIE[ChallengeLib::COOKIE]);

		$this->assertTrue(ConnectionLib::logOutExternal());
		$this->assertEquals([NULL, NULL], $this->getColumns());
		$this->assertFalse(\session\SessionLib::exists('user'), 'sans navigateur de confiance, il repasse par la connexion');

	}

	public function testARefusedReturnLeadsToTheLoginWithAMessage(): void {

		$this->borrow();

		UserSetting::$challenge = TRUE;
		unset($_COOKIE[ChallengeLib::COOKIE]);

		$action = $this->runPage('doLogoutExternal', []);

		$this->assertTrue($action instanceof \RedirectAction, 'le retour refusé redirige');
		$this->assertEquals(
			\Lime::getHostUrl().'/user/log:form?error=user\\User::loginExternal.back',
			new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action),
			'vers la connexion, avec le message du retour refusé'
		);
		$this->assertFalse(\session\SessionLib::exists('user'));

	}

	public function testAnAcceptedReturnLeadsHome(): void {

		$this->borrow();

		$action = $this->runPage('doLogoutExternal', []);

		$this->assertEquals('/', new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), 'le retour accepté mène à l\'accueil');
		$this->assertEquals($this->eUserAdmin['id'], \session\SessionLib::get('user'));

	}

	public function testAnInactiveAccountIsNotBorrowed(): void {

		foreach([User::CLOSED, User::SUSPENDED] as $status) {

			$this->assertTrue(ConnectionLib::logInUser($this->eUserAdmin));

			$this->eUserMember['status'] = $status;

			$fw = new \FailWatch();

			$this->assertFalse(ConnectionLib::logInExternal($this->eUserMember, $this->eUserAdmin), 'un compte '.$status.' ne s\'emprunte pas');
			$this->assertTrue($fw->has('User::loginExternal.inactive'), 'et le refus porte son message');
			$this->assertFalse(ConnectionLib::isLoggedExternal());
			$this->assertEquals([$this->eUserAdmin['id'], NULL], $this->getColumns(), 'l\'administrateur garde sa session');

		}

	}

	public function testTheLoginExternalPageRefusesAClosedAccount(): void {

		$this->assertTrue(ConnectionLib::logInUser($this->eUserAdmin));

		// Écrit hors de DropLib::closeNow(), qui fermerait aussi les sessions : le cas éprouve la seule
		// garde de la prise d'identité
		User::model()->update($this->eUserMember, ['status' => User::CLOSED]);

		$action = $this->runPage('doLoginExternal', ['user' => $this->eUserMember['id']]);

		$this->assertTrue($action instanceof \FailAction, 'la page rend un refus');
		$this->assertTrue($action->getFailWatch()->has('User::loginExternal.inactive'), 'avec son message');
		$this->assertFalse(ConnectionLib::isLoggedExternal());

	}

	public function testABorrowingSessionClosesWhenItsAdministratorIsRemoved(): void {

		$this->borrow();

		UserSetting::$admin = $this->adminInitial;

		$this->assertTrue(ConnectionLib::getOnline()->empty(), 'la session ne sert plus le compte emprunté');
		$this->assertFalse(ConnectionLib::isLoggedExternal());
		$this->assertEquals([NULL, NULL], $this->getColumns(), 'et ne nomme plus personne');

	}

	public function testABorrowingSessionClosesWithAPrivateAccount(): void {

		$this->borrow();

		$this->assertEquals(User::PRIVATE, $this->eUserMember['visibility']);

		DropLib::closeNow($this->eUserMember);

		$this->assertFalse(\session\Session::model()->whereSid(self::SID)->exists(), 'la fermeture d\'un compte privé ferme la session qui l\'emprunte');

	}

	public function testASessionDoesNotOutliveItsAccount(): void {

		foreach([User::CLOSED, User::SUSPENDED] as $status) {

			$this->assertTrue(ConnectionLib::logInUser($this->eUserMember));
			$this->assertEquals($this->eUserMember['id'], ConnectionLib::getOnline()['id']);

			// Écrit hors de DropLib::closeNow(), qui fermerait aussi la session : le cas éprouve la relecture
			// du statut, pour une session que la fermeture aurait manquée ou un compte suspendu
			User::model()->update($this->eUserMember, ['status' => $status]);

			new \ReflectionProperty(ConnectionLib::class, 'eUserOnline')->setValue(NULL, NULL);

			$this->assertTrue(ConnectionLib::getOnline()->empty(), 'un compte '.$status.' perd sa session');
			$this->assertFalse(\session\SessionLib::exists('user'), 'qui ne nomme plus le compte');

			User::model()->update($this->eUserMember, ['status' => User::ACTIVE]);

		}

	}

	/** La page exécutée pour de vrai (`Page::execute()`), avec la requête qu'un formulaire poste. */
	private function runPage(string $action, array $post): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = [];
		$_POST = array_map(strval(...), $post);
		$_REQUEST = $_POST;

		$data = new \stdClass();
		$data->eUserOnline = ConnectionLib::getOnline();

		try {
			\Page::execute([['user/log', $action, [], NULL]], $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
			\dev\ErrorPhpLib::resetHiddenParameters();
		}

		throw new \Exception('user/log:'.$action.' n\'a levé aucune action');

	}

}
?>
