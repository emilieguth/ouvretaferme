<?php
namespace user;

/**
 * Une nouvelle adresse ferme ce qui a été envoyé à l'ancienne : le lien de connexion et le mot de passe oublié.
 *
 * `SignUpLib::updateEmail()` fermait les autres sessions et les reconnexions automatiques, pas les liens déjà
 * envoyés. Les deux chemins qui changent une adresse sont joués, la route du compte et l'écriture de
 * l'administration, avec ce qui doit continuer à marcher : la session qui fait le changement, et les liens demandés
 * ensuite.
 *
 * En ligne de commande, `session_id()` vaut la chaîne vide : la session courante est semée sous cet identifiant.
 *
 * Lancement : dev/test package=user file=EmailAccess
 */
class EmailAccessTest extends \dev\TransactionTest {

	const PASSWORD = 'zzTestMotDePasseActuel42';
	const SID_OTHER = 'zzTestSessionAdresse42';

	private User $eUser;
	private User $eUserOther;
	private User $eUserAdmin;

	protected function getTransactionModel(): \ModuleModel {
		return User::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eUser = $this->createUser();
		$this->eUserOther = $this->createUser();
		$this->eUserAdmin = $this->createUser();

		\session\SessionLib::clean();

	}

	public function tearDown(): void {

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		parent::tearDown();

	}

	public function testTheAccountChangesItsEmail(): void {

		$email = $this->newEmail();

		$this->checkChange($email, fn() => $this->assertEquals(\ReloadAction::class, $this->changeByAccount($email), 'la page du compte enregistre'));

	}

	/**
	 * Le changement de l'administration, par ce qu'écrit sa page, qui n'est pas publiée : `build()` sur les
	 * propriétés qu'elle offre puis `UserLib::update()`, sous le compte de l'équipe qui la joue.
	 */
	public function testAnAdministratorChangesTheEmail(): void {

		$email = $this->newEmail();

		$this->checkChange($email, function() use($email) {

			ConnectionLib::setOnline($this->eUserAdmin);

			$eUser = $this->reload($this->eUser);

			$fw = new \FailWatch();

			$eUser->build(['email', 'firstName', 'lastName'], [
				'email' => $email,
				'firstName' => $eUser['firstName'],
				'lastName' => $eUser['lastName']
			]);

			$this->assertFalse($fw->ko(), 'la nouvelle adresse est acceptée : '.json_encode($fw->get()));

			UserLib::update($eUser, ['email', 'firstName', 'lastName']);

		});

	}

	/** Le formulaire renvoyé sans rien changer ne coute à personne le lien qu'il vient de demander. */
	public function testTheSameEmailClosesNothing(): void {

		$loginToken = LoginLinkLib::open($this->eUser)['clearToken'];
		$passwordToken = $this->requestPassword($this->eUser['email']);

		$this->assertEquals(\ReloadAction::class, $this->changeByAccount($this->eUser['email']));

		$this->assertTrue(LoginLinkLib::getByToken($loginToken)->notEmpty(), 'le lien de connexion reste ouvert');
		$this->assertTrue($this->acceptPassword($passwordToken, $this->eUser['email']), 'le mot de passe oublié aussi');

	}

	/** Le lien ouvert dans un navigateur pendant que l'adresse change : lu avant, il ne sert plus après. */
	public function testALoginLinkReadBeforeTheChangeNoLongerServes(): void {

		$eLoginLink = LoginLinkLib::getByToken(LoginLinkLib::open($this->eUser)['clearToken']);

		$this->assertTrue($eLoginLink->notEmpty(), 'témoin : le lien est lu avant le changement');

		$this->assertEquals(\ReloadAction::class, $this->changeByAccount($this->newEmail()));

		// Un autre navigateur : le changement a reposé le compte dans la session qui l'a fait
		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		$this->assertFalse(LoginLinkLib::succeed($eLoginLink), 'il n\'ouvre pas de session');
		$this->assertFalse(\session\SessionLib::exists('user'), 'et la session ne porte aucun compte');

		$eLoginLinkNew = LoginLinkLib::getByToken(LoginLinkLib::open($this->reload($this->eUser))['clearToken']);

		$this->assertTrue(LoginLinkLib::succeed($eLoginLinkNew), 'un lien demandé après ouvre la session');
		$this->assertEquals($this->eUser['id'], \session\SessionLib::get('user'));

	}

	public function testTheCurrentSessionStaysOpen(): void {

		$this->createSession(session_id());
		$this->createSession(self::SID_OTHER);

		$this->assertEquals(\ReloadAction::class, $this->changeByAccount($this->newEmail()));

		$this->assertTrue($this->hasSession(session_id()), 'la session qui change l\'adresse reste ouverte');
		$this->assertFalse($this->hasSession(self::SID_OTHER), 'l\'autre se ferme');

	}

	private function checkChange(string $email, \Closure $change): void {

		$emailOld = $this->eUser['email'];

		$loginToken = LoginLinkLib::open($this->eUser)['clearToken'];
		$loginTokenOther = LoginLinkLib::open($this->eUserOther)['clearToken'];
		$passwordToken = $this->requestPassword($emailOld);
		$passwordTokenOther = $this->requestPassword($this->eUserOther['email']);

		$this->assertTrue(LoginLinkLib::getByToken($loginToken)->notEmpty(), 'témoin : le lien de connexion ouvre avant le changement');
		$this->assertTrue($this->acceptPassword($passwordToken, $emailOld), 'témoin : le mot de passe oublié aussi');

		$change();

		$this->eUser = $this->reload($this->eUser);

		$this->assertEquals($email, $this->eUser['email'], 'l\'adresse a changé');

		$this->assertTrue(LoginLinkLib::getByToken($loginToken)->empty(), 'le lien de connexion déjà envoyé n\'ouvre plus');
		$this->assertFalse($this->acceptPassword($passwordToken, $emailOld), 'le mot de passe oublié non plus, sous l\'ancienne adresse');
		$this->assertFalse($this->acceptPassword($passwordToken, $email), 'ni sous la nouvelle');

		$this->assertTrue(LoginLinkLib::getByToken($loginTokenOther)->notEmpty(), 'le lien d\'un autre compte reste ouvert');
		$this->assertTrue($this->acceptPassword($passwordTokenOther, $this->eUserOther['email']), 'son mot de passe oublié aussi');

		$this->assertTrue(LoginLinkLib::getByToken(LoginLinkLib::open($this->eUser)['clearToken'])->notEmpty(), 'un lien demandé après le changement ouvre');
		$this->assertTrue($this->acceptPassword($this->requestPassword($email), $email), 'un mot de passe oublié demandé après aussi');

	}

	private function changeByAccount(string $email): string {
		return $this->callRoute($this->reload($this->eUser), 'user/update', 'doEmail', ['email' => $email, 'passwordOld' => self::PASSWORD]);
	}

	/** Le jeton que porterait l'e-mail de mot de passe oublié, sans l'envoi. */
	private function requestPassword(string $email): string {

		$eUserAuth = UserLib::checkForgottenPasswordLink($email);

		UserLib::updateForgottenPasswordLink($eUserAuth);

		return $eUserAuth['clearToken'];

	}

	private function acceptPassword(string $token, string $email): bool {

		// Le refus se dit par un fail, que le test lit sur l'élément rendu
		new \FailWatch();

		return UserLib::getUserByHashAndEmail($token, $email)->notEmpty();

	}

	private function newEmail(): string {
		return 'zztest.access.'.uniqid().'@example.org';
	}

	/** Hors `build()` : le domaine réservé et `uniqid()` assurent ce qu'il vérifierait de l'adresse, et le mot de passe est une constante. */
	private function createUser(): User {

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => 'Accès',
			'email' => $this->newEmail(),
			'visibility' => User::PUBLIC,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		UserLib::create($eUser);

		$eUser['auth'] = new UserAuth([
			'user' => $eUser,
			'type' => UserAuth::BASIC,
			'login' => $eUser['email'],
			'password' => password_hash(self::PASSWORD, PASSWORD_DEFAULT)
		]);

		SignUpLib::updatePassword($eUser);

		return $this->reload($eUser);

	}

	private function reload(User $eUser): User {

		return User::model()
			->select(User::getSelection())
			->whereId($eUser['id'])
			->get();

	}

	/** Hors `build()` : une session ne se saisit pas, le cadriciel l'écrit. */
	private function createSession(string $sid): void {

		$eSession = new \session\Session([
			'sid' => $sid,
			'content' => '',
			'user' => $this->eUser
		]);

		\session\Session::model()->insert($eSession);

	}

	private function hasSession(string $sid): bool {

		return \session\Session::model()
			->whereSid($sid)
			->exists();

	}

	/** La route jouée sous ce compte, et la classe de l'action qu'elle lève. */
	private function callRoute(User $eUserOnline, string $page, string $action, array $post): string {

		// checkLogged() lit l'adresse de retour par défaut, que seule une requête HTTP définit
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		ConnectionLib::setOnline($eUserOnline);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$postInitial, $requestInitial] = [$_POST, $_REQUEST];
		[$_POST, $_REQUEST] = [$post, $post];

		$data = new \stdClass();
		$data->eUserOnline = $eUserOnline;

		try {
			\Page::execute([[$page, $action, [], NULL]], $data);
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
			[$_POST, $_REQUEST] = [$postInitial, $requestInitial];
		}

	}

}
?>
