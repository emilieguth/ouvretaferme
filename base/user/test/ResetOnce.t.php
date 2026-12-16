<?php
namespace user;

/**
 * Un nouveau mot de passe et une nouvelle adresse ferment le défi qu'un autre navigateur attend, et un jeton de mot de
 * passe oublié n'écrit qu'un mot de passe.
 *
 * Les deux changements passent par les routes du compte. Ce qu'une requête lit et ce qu'elle écrit sont joués en ordre
 * imposé, la fermeture placée entre les deux.
 *
 * En ligne de commande, `session_id()` vaut la chaîne vide : la session courante est semée sous cet identifiant.
 *
 * Lancement : dev/test package=user file=ResetOnce
 */
class ResetOnceTest extends \dev\TransactionTest {

	const PASSWORD = 'zzTestMotDePasseActuel42';
	const PASSWORD_NEW = 'zzTestMotDePasseNouveau42';
	const PASSWORD_LAST = 'zzTestMotDePasseSecond42';
	const SID_OTHER = 'zzTestSessionReset42';
	const CODE = '424242';

	private array $cookieInitial;
	private array $adminInitial;
	private bool $challengeInitial;
	private ?\Closure $smsInitial;
	private ?\Closure $teamInitial;

	private User $eUser;
	private User $eUserOther;

	/** Les comptes semés, dont `tearDown()` vide les compteurs, même quand `setUp()` s'arrête en route. */
	private array $users = [];

	protected function getTransactionModel(): \ModuleModel {
		return User::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->cookieInitial = $_COOKIE;
		$this->adminInitial = UserSetting::$admin;
		$this->challengeInitial = UserSetting::$challenge;
		$this->smsInitial = SmsLib::getSender();
		$this->teamInitial = \communication\TeamChannelLib::getSender();

		SmsLib::setSender(NULL);
		\communication\TeamChannelLib::setSender(NULL);
		UserSetting::$challenge = TRUE;

		$this->eUser = $this->createUser();
		$this->eUserOther = $this->createUser();

		$this->openBrowser();

	}

	public function tearDown(): void {

		foreach($this->users as $eUser) {

			foreach(Challenge::model()->whereUser($eUser)->getColumn('id') as $id) {
				ThrottleLib::clear('challenge-code', (string)$id);
			}

			ThrottleLib::clear('challenge-mail', (string)$eUser['id']);

		}

		$this->users = [];

		$this->openBrowser();

		$_COOKIE = $this->cookieInitial;
		UserSetting::$admin = $this->adminInitial;
		UserSetting::$challenge = $this->challengeInitial;
		SmsLib::setSender($this->smsInitial);
		\communication\TeamChannelLib::setSender($this->teamInitial);

		parent::tearDown();

	}

	/** Témoin : sans changement, les quatre gestes ouvrent la session. */
	public function testAPendingChallengeServes(): void {
		$this->checkPending(fn() => NULL, TRUE);
	}

	public function testANewPasswordClosesThePendingChallenge(): void {
		$this->checkPending(fn() => $this->assertEquals(\ReloadAction::class, $this->changePassword()), FALSE);
	}

	public function testANewEmailClosesThePendingChallenge(): void {
		$this->checkPending(fn() => $this->assertEquals(\ReloadAction::class, $this->changeEmail($this->newEmail())), FALSE);
	}

	public function testTheSameEmailClosesNothing(): void {
		$this->checkPending(fn() => $this->assertEquals(\ReloadAction::class, $this->changeEmail($this->eUser['email'])), TRUE);
	}

	/** Un défi lu avant la fermeture ne sert plus après. */
	public function testAChallengeReadBeforeTheChangeNoLongerServes(): void {

		UserSetting::$admin[] = $this->eUser['id'];

		$eChallenge = ChallengeLib::open($this->eUser);
		$eChallengeRead = ChallengeLib::getPending();

		$this->assertTrue($eChallengeRead->notEmpty(), 'témoin : le défi est lu avant le changement');

		ChallengeLib::revokePending($this->eUser);

		$fw = new \FailWatch();

		$this->assertFalse(ChallengeLib::verifyCode($eChallengeRead, $eChallenge['clearCode']));
		$this->assertTrue($fw->has('Challenge::expired'));
		$this->assertFalse(ChallengeLib::isTrusted($this->eUser), 'le navigateur ne devient pas de confiance');

	}

	public function testACodeServesOnce(): void {

		UserSetting::$admin[] = $this->eUser['id'];

		$eChallenge = ChallengeLib::open($this->eUser);
		[$eChallengeFirst, $eChallengeSecond] = [ChallengeLib::getPending(), ChallengeLib::getPending()];

		$this->assertTrue(ChallengeLib::verifyCode($eChallengeFirst, $eChallenge['clearCode']), 'le premier envoi sert');

		$fw = new \FailWatch();

		$this->assertFalse(ChallengeLib::verifyCode($eChallengeSecond, $eChallenge['clearCode']), 'le second, lu avant, non');
		$this->assertTrue($fw->has('Challenge::expired'));

		// Une autre voie de réussite : l'écriture changerait la ligne même dans la seconde qui a servi
		$this->assertFalse(ChallengeLib::succeed($eChallengeSecond, Challenge::LINK), 'ni par le lien');
		$this->assertEquals(Challenge::CODE, $this->reloadChallenge($eChallenge['id'])['closedBy'], 'le journal garde la première réussite');

	}

	public function testTheChallengeOfAnotherAccountStays(): void {

		UserSetting::$admin[] = $this->eUserOther['id'];

		$eChallenge = ChallengeLib::open($this->eUserOther);
		$pending = \session\SessionLib::get(ChallengeLib::SESSION);

		$this->changePassword();
		$this->openBrowser($pending);

		$this->callRoute(new User(), 'user/log', 'doCode', ['code' => $eChallenge['clearCode']]);

		$this->assertTrue($this->isLogged($this->eUserOther));

	}

	/** Le mot de passe saisi sans que le code suive reste signalé à l'équipe, et un défi réussi garde son journal. */
	public function testTheJournalStays(): void {

		UserSetting::$admin[] = $this->eUser['id'];

		ChallengeLib::open($this->eUser);

		$eChallengeSucceeded = ChallengeLib::getPending();
		ChallengeLib::succeed($eChallengeSucceeded, Challenge::CODE);

		$eChallengeClosed = $this->reloadChallenge($eChallengeSucceeded['id']);
		$eChallengePending = ChallengeLib::open($this->eUser);

		ChallengeLib::revokePending($this->eUser);

		$this->assertEquals($eChallengeClosed['expiresAt'], $this->reloadChallenge($eChallengeClosed['id'])['expiresAt'], 'un défi réussi ne change pas');
		$this->assertEquals(NULL, $this->reloadChallenge($eChallengePending['id'])['closedBy']);

		// Le cron passe plus tard : le défi s'est ouvert il y a une minute
		Challenge::model()
			->whereId($eChallengePending['id'])
			->update([
				'createdAt' => new \Sql('createdAt - INTERVAL 1 MINUTE'),
				'expiresAt' => new \Sql('expiresAt - INTERVAL 1 MINUTE')
			]);

		ChallengeLib::notifyExpired();

		$this->assertEquals(Challenge::EXPIRED, $this->reloadChallenge($eChallengePending['id'])['closedBy'], 'le cron le signale et le ferme');
		$this->assertFalse(ChallengeLib::acceptResend($this->reloadChallenge($eChallengePending['id'])), 'fermé par le cron, il ne se renvoie toujours pas');

	}

	/** Après l'un et l'autre changement, une connexion ordinaire : mot de passe, code, renvoi du code. */
	public function testAChallengeRequestedAfterTheChangeServes(): void {

		$changes = [
			self::PASSWORD_NEW => fn() => $this->changePassword(),
			self::PASSWORD => fn() => $this->changeEmail($this->newEmail())
		];

		foreach($changes as $password => $change) {

			$this->eUser = $this->createUser();
			UserSetting::$admin[] = $this->eUser['id'];

			$this->assertEquals(\ReloadAction::class, $change());

			$this->eUser = $this->reload($this->eUser);
			$this->openBrowser();

			$this->assertFalse(ConnectionLib::logIn($this->eUser['email'], $password), 'le mot de passe ouvre un défi');

			$this->setCode();
			$this->assertEquals(\RedirectAction::class, $this->callRoute(new User(), 'user/log', 'doResend', []));
			$this->setCode();
			$this->callRoute(new User(), 'user/log', 'doCode', ['code' => self::CODE]);

			$this->assertTrue($this->isLogged($this->eUser), 'le code renvoyé ouvre la session');

			ThrottleLib::clear('challenge-mail', (string)$this->eUser['id']);

		}

	}

	/**
	 * Un administrateur sans mobile qui se trompe d'adresse ne reçoit plus aucun code : il ne garde que la session qui
	 * a fait le changement et le navigateur de confiance, et les deux doivent rester.
	 */
	public function testAnAdministratorWithoutAMobileIsNotLockedOut(): void {

		UserSetting::$admin[] = $this->eUser['id'];

		ChallengeLib::open($this->eUser);
		ChallengeLib::succeed(ChallengeLib::getPending(), Challenge::CODE);
		$cookie = $_COOKIE;

		$this->createSession(session_id());
		$this->createSession(self::SID_OTHER);

		$this->assertEquals(\ReloadAction::class, $this->changeEmail($this->newEmail()));

		$this->assertTrue($this->hasSession(session_id()), 'la session qui change l\'adresse reste ouverte');
		$this->assertFalse($this->hasSession(self::SID_OTHER), 'l\'autre se ferme');

		$eUser = $this->reload($this->eUser);

		$this->openBrowser();
		$_COOKIE = $cookie;

		$this->assertTrue(ConnectionLib::logIn($eUser['email'], self::PASSWORD), 'le navigateur de confiance se connecte au mot de passe');

		$this->assertEquals(\ReloadAction::class, $this->changeEmail($this->newEmail()), 'et l\'adresse se corrige');

	}

	public function testAnOrdinaryReset(): void {

		$this->createSession(self::SID_OTHER);

		$token = $this->requestPassword();

		$this->assertEquals(\RedirectAction::class, $this->reset($token, self::PASSWORD_NEW));
		$this->assertTrue($this->hasPassword($this->eUser, self::PASSWORD_NEW), 'le nouveau mot de passe est écrit');
		$this->assertTrue($this->hasPassword($this->eUserOther, self::PASSWORD), 'celui d\'un autre compte ne bouge pas');
		$this->assertFalse($this->hasSession(self::SID_OTHER), 'les sessions du compte se ferment');

		$this->assertEquals(\FailAction::class, $this->reset($token, self::PASSWORD_LAST), 'le même lien ne sert plus');

		$this->assertEquals(\RedirectAction::class, $this->reset($this->requestPassword(), self::PASSWORD_LAST), 'un lien redemandé sert');
		$this->assertTrue($this->hasPassword($this->eUser, self::PASSWORD_LAST));

	}

	public function testATokenReadTwiceWritesOnce(): void {

		$token = $this->requestPassword();

		[$eUserFirst, $eUserSecond] = [$this->readToken($token), $this->readToken($token)];

		$this->assertTrue($this->write($eUserFirst, self::PASSWORD_NEW, $token), 'le premier écrit');

		$this->createSession(self::SID_OTHER);

		$fw = new \FailWatch();

		$this->assertFalse($this->write($eUserSecond, self::PASSWORD_LAST, $token), 'le second est refusé');
		$this->assertTrue($fw->has('User::invalidLinkForgot'));
		$this->assertTrue($this->hasPassword($this->eUser, self::PASSWORD_NEW), 'le premier mot de passe reste');
		$this->assertTrue($this->hasSession(self::SID_OTHER), 'un refus ne ferme aucune session');

	}

	/** Fermé, expiré ou remplacé entre la lecture et l'écriture : le jeton n'écrit rien. */
	public function testATokenClosedAfterItsReadingWritesNothing(): void {

		$closings = [
			'révoqué' => fn() => UserLib::cleanForgottenPasswordHashByUser($this->eUser),
			'expiré' => fn() => UserAuth::model()
				->whereUser($this->eUser)
				->update(['hashExpirationDate' => new \Sql('NOW() - INTERVAL 1 SECOND')]),
			'mot de passe retiré' => fn() => UserAuth::model()
				->whereUser($this->eUser)
				->delete()
		];

		foreach($closings as $case => $closing) {

			$token = $this->requestPassword();
			$eUserRead = $this->readToken($token);

			$closing();

			$fw = new \FailWatch();

			$this->assertFalse($this->write($eUserRead, self::PASSWORD_NEW, $token), $case);
			$this->assertTrue($fw->has('User::invalidLinkForgot'), $case);
			$this->assertFalse($this->hasPassword($this->eUser, self::PASSWORD_NEW), $case.' : le mot de passe ne s\'écrit pas');

		}

	}

	public function testARefusalKeepsTheLatestToken(): void {

		$token = $this->requestPassword();
		$eUserRead = $this->readToken($token);
		$tokenLatest = $this->requestPassword();

		new \FailWatch();

		$this->assertFalse($this->write($eUserRead, self::PASSWORD_NEW, $token), 'le lien remplacé est refusé');
		$this->assertEquals(\RedirectAction::class, $this->reset($tokenLatest, self::PASSWORD_LAST), 'le dernier envoyé sert');

	}

	/** L'écriture est bornée par le compte : sans lui, elle viserait les authentifications détachées des comptes fermés. */
	public function testAPasswordWithoutAnAccountWritesNothing(): void {

		$eUser = new User([
			'auth' => new UserAuth(['password' => $this->hash(self::PASSWORD_NEW)])
		]);

		try {
			SignUpLib::updatePassword($eUser);
			$this->assertFail('un compte sans identifiant est refusé');
		} catch(\Exception) {
			$this->assertEquals(0, UserAuth::model()->whereUser(NULL)->where('password = '.UserAuth::model()->format($eUser['auth']['password']))->count(), 'rien n\'est écrit');
		}

	}

	/** Le mot de passe changé depuis « Mon compte » efface le jeton dans la même écriture. */
	public function testANewPasswordClosesTheToken(): void {

		$token = $this->requestPassword();
		$eUserRead = $this->readToken($token);

		$this->assertEquals(\ReloadAction::class, $this->changePassword());

		new \FailWatch();

		$this->assertFalse($this->write($eUserRead, self::PASSWORD_LAST, $token));
		$this->assertTrue($this->hasPassword($this->eUser, self::PASSWORD_NEW));
		$this->assertTrue($this->hasPassword($this->eUserOther, self::PASSWORD), 'le mot de passe d\'un autre compte ne bouge pas');

	}

	/** Chaque geste part d'un compte neuf : le mot de passe est saisi dans un navigateur, le changement se fait dans un autre. */
	private function checkPending(\Closure $change, bool $isServed): void {

		$gestures = [
			'le code déjà envoyé' => fn(Challenge $e) => $this->callRoute(new User(), 'user/log', 'doCode', ['code' => $e['clearCode']]),
			'le lien déjà envoyé' => fn(Challenge $e) => $this->callRoute(new User(), 'user/log', 'doLink', ['token' => $e['clearToken']]),
			'un code renvoyé' => fn(Challenge $e) => $this->resend($e),
			'un code renvoyé après le passage du cron' => fn(Challenge $e) => $this->resend($e)
		];

		foreach($gestures as $name => $gesture) {

			$this->openBrowser();

			$this->eUser = $this->createUser();
			UserSetting::$admin[] = $this->eUser['id'];

			$eChallenge = ChallengeLib::open($this->eUser);
			$pending = \session\SessionLib::get(ChallengeLib::SESSION);

			if($name === 'un code renvoyé après le passage du cron') {

				Challenge::model()
					->whereId($eChallenge['id'])
					->update([
						'createdAt' => new \Sql('createdAt - INTERVAL 30 MINUTE'),
						'expiresAt' => new \Sql('expiresAt - INTERVAL 30 MINUTE')
					]);

				ChallengeLib::notifyExpired();

			}

			$change();

			$this->openBrowser($pending);
			$gesture($eChallenge);

			$this->assertEquals($isServed, $this->isLogged($this->eUser), $name);

			ThrottleLib::clear('challenge-mail', (string)$this->eUser['id']);

		}

	}

	/** Le code renvoyé n'est connu que de la boite : le test en pose un sur le défi que le renvoi a ouvert. */
	private function resend(Challenge $e): void {

		$this->callRoute(new User(), 'user/log', 'doResend', []);

		if(\session\SessionLib::get(ChallengeLib::SESSION)['id'] !== $e['id']) {
			$this->setCode();
			$this->callRoute(new User(), 'user/log', 'doCode', ['code' => self::CODE]);
		}

	}

	private function setCode(): void {

		Challenge::model()
			->whereId(\session\SessionLib::get(ChallengeLib::SESSION)['id'])
			->update(['code' => $this->hash(self::CODE)]);

	}

	/** Un hachage à bas cout, que `password_verify()` lit comme les autres : le décor en demande une vingtaine. */
	private function hash(string $secret): string {
		return password_hash($secret, PASSWORD_BCRYPT, ['cost' => 4]);
	}

	/** Un navigateur neuf, ou celui qui attend un code. */
	private function openBrowser(?array $pending = NULL): void {

		$_COOKIE = [];
		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		if($pending !== NULL) {
			\session\SessionLib::set(ChallengeLib::SESSION, $pending);
		}

	}

	private function isLogged(User $eUser): bool {
		return (\session\SessionLib::exists('user') and \session\SessionLib::get('user') === $eUser['id']);
	}

	private function changePassword(): string {

		return $this->callRoute($this->reload($this->eUser), 'user/update', 'doPassword', [
			'passwordOld' => self::PASSWORD,
			'password' => self::PASSWORD_NEW,
			'passwordBis' => self::PASSWORD_NEW
		]);

	}

	private function changeEmail(string $email): string {
		return $this->callRoute($this->reload($this->eUser), 'user/update', 'doEmail', ['email' => $email, 'passwordOld' => self::PASSWORD]);
	}

	/** Le jeton que porterait l'e-mail de mot de passe oublié, sans l'envoi. */
	private function requestPassword(): string {

		$eUserAuth = UserLib::checkForgottenPasswordLink($this->eUser['email']);

		UserLib::updateForgottenPasswordLink($eUserAuth);

		return $eUserAuth['clearToken'];

	}

	private function readToken(string $token): User {

		$eUser = UserLib::getUserByHashAndEmail($token, $this->eUser['email']);

		$this->assertTrue($eUser->notEmpty(), 'témoin : le jeton est lu ouvert');

		return $eUser;

	}

	/** La seconde moitié de `user/forgotten:doReset`, après la lecture du jeton. */
	private function write(User $eUser, string $password, string $token): bool {

		SignUpLib::matchBasicPassword('reset', $eUser, ['password' => $password, 'passwordBis' => $password]);

		return SignUpLib::updatePassword($eUser, $token);

	}

	private function reset(string $token, string $password): string {

		return $this->callRoute(new User(), 'user/forgotten', 'doReset', [
			'hash' => $token,
			'email' => $this->eUser['email'],
			'password' => $password,
			'passwordBis' => $password
		]);

	}

	private function hasPassword(User $eUser, string $password): bool {

		$eUserAuth = SignUpLib::getBasicAuth($eUser);

		return ($eUserAuth->notEmpty() and password_verify($password, $eUserAuth['password']));

	}

	private function newEmail(): string {
		return 'zztest.reset.'.uniqid().'@example.org';
	}

	/** Hors `build()` : le domaine réservé et `uniqid()` assurent ce qu'il vérifierait de l'adresse, et le mot de passe est une constante. */
	private function createUser(): User {

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => 'Réinitialisation',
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
			'password' => $this->hash(self::PASSWORD)
		]);

		SignUpLib::updatePassword($eUser);

		$this->users[] = $eUser;

		return $this->reload($eUser);

	}

	private function reload(User $eUser): User {

		return User::model()
			->select(User::getSelection())
			->whereId($eUser['id'])
			->get();

	}

	private function reloadChallenge(int $id): Challenge {

		return Challenge::model()
			->select(ChallengeLib::getSelectionWithUser())
			->whereId($id)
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
