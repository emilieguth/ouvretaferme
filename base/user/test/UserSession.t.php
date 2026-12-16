<?php
namespace user;

/**
 * « Mes sessions » : les sessions ouvertes d'un compte et ses appareils qui se reconnectent seuls, lus et fermés par
 * `UserSessionLib`, depuis Mon compte ou depuis l'administration.
 *
 * Une session se désigne par l'empreinte de son identifiant, et la page ne montre jamais l'identifiant, qui vaut le
 * cookie de la session. Rien ne se ferme hors du compte désigné, ni la session d'une prise d'identité, qui appartient
 * à l'administrateur. La reconnexion automatique de ce navigateur ne compte que retrouvée par la clé de son cookie.
 *
 * Tout se joue dans la transaction de `TransactionTest`, annulée après chaque cas : `session`, `userLog` et
 * `userUserAuto` vivent dans la base commune, comme `user`. Les comptes semés portent une adresse en `example.org`.
 * En CLI, `session_id()` vaut la chaîne vide et ne se change plus une fois la sortie commencée : la session « de
 * cette requête » est donc semée sous cet identifiant vide.
 *
 * Lancement : dev/test package=user file=UserSession
 */
class UserSessionTest extends \dev\TransactionTest {

	const IP = '203.0.113.81';

	const SID_OPEN = 'zzTestSessionOuverte81';
	const SID_OPEN_OTHER = 'zzTestSessionSeconde81';
	const SID_BORROWED = 'zzTestSessionEmprunt81';
	const SID_EXPIRED = 'zzTestSessionEchue81';
	const SID_STRANGER = 'zzTestSessionEtrangere81';

	private array $serverInitial;
	private array $cookieInitial;
	private string $cookieName;

	private User $eUser;
	private User $eUserOther;

	public function setUp(): void {

		$this->serverInitial = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = self::IP;

		$this->cookieName = \session\SessionLib::getCookieName('autologin');
		$this->cookieInitial = $_COOKIE;
		unset($_COOKIE[$this->cookieName]);

		parent::setUp();

		$this->eUser = $this->createUser();
		$this->eUserOther = $this->createUser();

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

	}

	public function tearDown(): void {

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		parent::tearDown();

		$_COOKIE = $this->cookieInitial;
		$_SERVER = $this->serverInitial;

	}

	protected function getTransactionModel(): \ModuleModel {
		return UserAuto::model();
	}

	private function createUser(): User {

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => 'Mes sessions',
			'email' => 'zztest.usersession.'.uniqid().'@example.org',
			'visibility' => User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		UserLib::create($eUser);

		return User::model()
			->select(User::getSelection())
			->whereId($eUser['id'])
			->get();

	}

	/**
	 * Une session et la trace de la connexion qui l'a ouverte, écrites par le modèle : le produit les pose par
	 * `ConnectionLib::doLogIn()`, qui ne connaît que la session de la requête.
	 */
	private function createSession(string $sid, User $eUser, User $eUserOld = new User(), string $updatedAt = 'NOW()'): void {

		$eSession = new \session\Session([
			'sid' => $sid,
			'content' => '',
			'user' => $eUser,
			'userOld' => $eUserOld,
			'updatedAt' => new \Sql($updatedAt)
		]);

		\session\Session::model()->insert($eSession);

		$eLog = new Log([
			'user' => $eUser,
			'action' => Log::LOGIN,
			'sid' => $sid,
			'device' => Log::MOBILE_WEB
		]);

		Log::model()->insert($eLog);

	}

	/** Une reconnexion automatique du compte, et la clé en clair de son cookie. */
	private function createDevice(User $eUser): array {

		$key = bin2hex(random_bytes(ChallengeLib::TOKEN_BYTES));

		$eUserAuto = new UserAuto([
			'user' => $eUser,
			'key' => ChallengeLib::hashToken($key),
			'expiresAt' => new \Sql('NOW() + INTERVAL 30 DAY'),
			'device' => UserAuto::WEB
		]);

		UserAuto::model()->insert($eUserAuto);

		return [$eUserAuto['id'], $key];

	}

	private function sessionExists(string $sid): bool {
		return \session\Session::model()->whereSid($sid)->union()->exists();
	}

	private function getStatus(int $id): ?string {
		return UserAuto::model()->whereId($id)->getValue('status');
	}

	public function testSessionsListOnlyTheAccountLiveSessions(): void {

		$this->createSession(self::SID_OPEN, $this->eUser);
		$this->createSession(self::SID_BORROWED, $this->eUser, $this->eUserOther);
		$this->createSession(self::SID_EXPIRED, $this->eUser, updatedAt: 'NOW() - INTERVAL 4 HOUR');
		$this->createSession(self::SID_STRANGER, $this->eUserOther);

		$cSession = UserSessionLib::getSessions($this->eUser);

		$this->assertEquals([self::SID_OPEN], $cSession->getColumn('sid'), 'la seule session vivante du compte, sans prise d\'identité ni session d\'un autre');

		$eSession = $cSession->first();

		$this->assertEquals(ChallengeLib::hashToken(self::SID_OPEN), $eSession['handle'], 'la poignée est l\'empreinte de l\'identifiant');
		$this->assertDiffer(self::SID_OPEN, $eSession['handle'], 'et pas l\'identifiant');
		$this->assertEquals(self::IP, $eSession['eLog']['ip'], 'la trace de la connexion qui l\'a ouverte donne son adresse');
		$this->assertEquals(Log::MOBILE_WEB, $eSession['eLog']['device'], 'et son appareil');
		$this->assertTrue($eSession['active'], 'une session écrite à l\'instant sert en ce moment');
		$this->assertFalse($eSession['current'], 'ce n\'est pas la session de la requête');

	}

	public function testTheListsNeverShowASessionIdentifier(): void {

		$this->createSession(self::SID_OPEN, $this->eUser);
		$this->createSession(self::SID_OPEN_OTHER, $this->eUser);

		$cSession = UserSessionLib::getSessions($this->eUser);
		$cUserAuto = UserSessionLib::getDevices($this->eUser);

		foreach([new User(), $this->eUser] as $eUserAdmin) {

			$html = new UserSessionUi()->getLists($eUserAdmin, $cSession, $cUserAuto);

			$this->assertFalse(str_contains($html, self::SID_OPEN), 'la page ne porte pas l\'identifiant de la session, qui vaut son cookie');
			$this->assertTrue(str_contains($html, ChallengeLib::hashToken(self::SID_OPEN)), 'elle porte sa poignée');

		}

	}

	public function testCloseSessionStaysInTheAccount(): void {

		$this->createSession(self::SID_OPEN, $this->eUser);
		$this->createSession(self::SID_STRANGER, $this->eUserOther);
		$this->createSession(self::SID_BORROWED, $this->eUser, $this->eUserOther);

		$fw = new \FailWatch();
		$this->assertFalse(UserSessionLib::closeSession($this->eUser, ChallengeLib::hashToken(self::SID_STRANGER)), 'la poignée d\'une session d\'un autre compte');
		$this->assertTrue($fw->has('User::session.notFound'), 'est refusée');
		$this->assertTrue($this->sessionExists(self::SID_STRANGER), 'et la session reste ouverte');

		$this->assertFalse(UserSessionLib::closeSession($this->eUser, ChallengeLib::hashToken(self::SID_BORROWED)), 'la poignée de la prise d\'identité d\'un administrateur');
		$this->assertTrue($this->sessionExists(self::SID_BORROWED), 'ne la ferme pas');

		$this->assertFalse(UserSessionLib::closeSession($this->eUser, self::SID_OPEN), 'l\'identifiant à la place de la poignée');
		$this->assertTrue($this->sessionExists(self::SID_OPEN), 'ne ferme rien');

		$this->assertTrue(UserSessionLib::closeSession($this->eUser, ChallengeLib::hashToken(self::SID_OPEN)), 'la poignée d\'une session du compte');
		$this->assertFalse($this->sessionExists(self::SID_OPEN), 'la ferme');

	}

	public function testTheCurrentSessionIsNotClosedHere(): void {

		$this->createSession(session_id(), $this->eUser);

		$cSession = UserSessionLib::getSessions($this->eUser);
		$this->assertTrue($cSession->first()['current'], 'la session de la requête est marquée');

		$fw = new \FailWatch();
		$this->assertFalse(UserSessionLib::closeSession($this->eUser, ChallengeLib::hashToken(session_id())), 'la fermer ici');
		$this->assertTrue($fw->has('User::session.current'), 'est refusé : on la quitte par la déconnexion');
		$this->assertTrue($this->sessionExists(session_id()), 'elle reste ouverte');

	}

	public function testForgetDeviceStaysInTheAccountAndSparesThisBrowser(): void {

		[$idOwn] = $this->createDevice($this->eUser);
		[$idCurrent, $keyCurrent] = $this->createDevice($this->eUser);
		[$idStranger] = $this->createDevice($this->eUserOther);

		$_COOKIE[$this->cookieName] = $keyCurrent.'.'.$idCurrent;

		$fw = new \FailWatch();
		$this->assertFalse(UserSessionLib::forgetDevice($this->eUser, $idStranger), 'l\'appareil d\'un autre compte');
		$this->assertTrue($fw->has('User::session.notFound'), 'est refusé');
		$this->assertEquals(UserAuto::ACTIVE, $this->getStatus($idStranger), 'et reste actif');

		$this->assertFalse(UserSessionLib::forgetDevice($this->eUser, $idCurrent), 'l\'appareil de ce navigateur');
		$this->assertTrue($fw->has('User::session.current'), 'se quitte par la déconnexion');

		$this->assertTrue(UserSessionLib::forgetDevice($this->eUser, $idOwn), 'un autre appareil du compte');
		$this->assertEquals(NULL, $this->getStatus($idOwn), 'est oublié');
		$this->assertEquals(UserAuto::ACTIVE, $this->getStatus($idCurrent), 'celui de ce navigateur reste');

	}

	public function testThisBrowserIsKnownOnlyByItsKey(): void {

		[$idOwn, $keyOwn] = $this->createDevice($this->eUser);
		[$idOther] = $this->createDevice($this->eUser);

		$_COOKIE[$this->cookieName] = $keyOwn.'.'.$idOwn;

		$cUserAuto = UserSessionLib::getDevices($this->eUser);
		$this->assertEquals([$idOwn], $cUserAuto->find(fn($eUserAuto) => $eUserAuto['current'])->getIds(), 'avec sa clé, l\'appareil de ce navigateur est marqué');

		// Celui qui tient une session du compte écrit dans son cookie l'id d'un appareil qu'il veut garder
		$_COOKIE[$this->cookieName] = str_repeat('0', 64).'.'.$idOther;

		$cUserAuto = UserSessionLib::getDevices($this->eUser);
		$this->assertEquals(0, $cUserAuto->find(fn($eUserAuto) => $eUserAuto['current'])->count(), 'un id sans sa clé ne désigne pas ce navigateur');

		UserSessionLib::closeElsewhere($this->eUser);
		$this->assertEquals(NULL, $this->getStatus($idOther), 'et ne protège pas son appareil');

	}

	public function testCloseElsewhereKeepsThisSessionAndThisBrowser(): void {

		$this->createSession(session_id(), $this->eUser);
		$this->createSession(self::SID_OPEN, $this->eUser);
		$this->createSession(self::SID_STRANGER, $this->eUserOther);

		[$idOwn] = $this->createDevice($this->eUser);
		[$idCurrent, $keyCurrent] = $this->createDevice($this->eUser);
		[$idStranger] = $this->createDevice($this->eUserOther);

		$_COOKIE[$this->cookieName] = $keyCurrent.'.'.$idCurrent;

		UserSessionLib::closeElsewhere($this->eUser);

		$this->assertTrue($this->sessionExists(session_id()), 'la session de la requête reste');
		$this->assertFalse($this->sessionExists(self::SID_OPEN), 'les autres sessions du compte sont fermées');
		$this->assertTrue($this->sessionExists(self::SID_STRANGER), 'celles d\'un autre compte restent');
		$this->assertEquals(UserAuto::ACTIVE, $this->getStatus($idCurrent), 'l\'appareil de ce navigateur reste');
		$this->assertEquals(NULL, $this->getStatus($idOwn), 'les autres appareils du compte sont oubliés');
		$this->assertEquals(UserAuto::ACTIVE, $this->getStatus($idStranger), 'ceux d\'un autre compte restent');

	}

	public function testCloseAllFromTheAdministration(): void {

		$this->createSession(self::SID_OPEN, $this->eUser);
		$this->createSession(self::SID_STRANGER, $this->eUserOther);

		[$idOwn] = $this->createDevice($this->eUser);
		[$idStranger] = $this->createDevice($this->eUserOther);

		UserSessionLib::closeAll($this->eUser);

		$this->assertFalse($this->sessionExists(self::SID_OPEN), 'les sessions du compte sont fermées');
		$this->assertTrue($this->sessionExists(self::SID_STRANGER), 'pas celles d\'un autre');
		$this->assertFalse(UserAuto::model()->whereId($idOwn)->exists(), 'ses appareils sont oubliés');
		$this->assertEquals(UserAuto::ACTIVE, $this->getStatus($idStranger), 'pas ceux d\'un autre');

	}

	public function testRotationKeepsWhereTheChainStarted(): void {

		$this->assertTrue(ConnectionLib::logInUser($this->eUser, remember: TRUE), 'la connexion avec « rester connecté »');

		[, $id] = explode('.', $_COOKIE[$this->cookieName]);

		$eUserAuto = UserAuto::model()->select('createdAt', 'ip', 'device')->whereId($id)->get();

		$this->assertTrue($eUserAuto['createdAt'] !== NULL, 'la chaîne naît avec sa date');
		$this->assertEquals(self::IP, $eUserAuto['ip'], 'son adresse');
		$this->assertEquals(\util\DeviceLib::get(), $eUserAuto['device'], 'et son appareil');

		// La chaîne est ouverte depuis une autre adresse, il y a dix jours
		UserAuto::model()->whereId($id)->update([
			'createdAt' => new \Sql('NOW() - INTERVAL 10 DAY'),
			'ip' => '198.51.100.9',
			'device' => UserAuto::TABLET_WEB
		]);

		$_SERVER['REMOTE_ADDR'] = '192.0.2.44';
		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		$this->assertTrue(ConnectionLib::autoLogIn(), 'le cookie rouvre la session');

		[, $idNext] = explode('.', $_COOKIE[$this->cookieName]);

		$eUserAutoNext = UserAuto::model()->select('createdAt', 'ip', 'device', 'usedAt')->whereId($idNext)->get();

		$this->assertDiffer($id, $idNext, 'une ligne neuve remplace la précédente');
		$this->assertEquals('198.51.100.9', $eUserAutoNext['ip'], 'elle garde l\'adresse d\'origine');
		$this->assertEquals(UserAuto::TABLET_WEB, $eUserAutoNext['device'], 'son appareil d\'origine');
		$this->assertTrue($eUserAutoNext['createdAt'] < $eUserAutoNext['usedAt'], 'et sa date de début, pas celle de la reconnexion');

	}

	public function testAChainFromBeforeTheColumnsStaysUnknown(): void {

		[$id, $key] = $this->createDevice($this->eUser);

		// Une chaîne posée par le code d'avant le lot : ni date de début, ni adresse, ni appareil
		UserAuto::model()->whereId($id)->update([
			'createdAt' => NULL,
			'ip' => NULL,
			'device' => NULL
		]);

		$_COOKIE[$this->cookieName] = $key.'.'.$id;

		$this->assertTrue(ConnectionLib::autoLogIn(), 'le cookie rouvre la session');

		[, $idNext] = explode('.', $_COOKIE[$this->cookieName]);

		$eUserAutoNext = UserAuto::model()->select('createdAt', 'ip', 'device')->whereId($idNext)->get();

		$this->assertEquals(NULL, $eUserAutoNext['createdAt'], 'la date de début reste inconnue, sans prendre celle de la reconnexion');
		$this->assertEquals(NULL, $eUserAutoNext['ip'], 'l\'adresse aussi');
		$this->assertEquals(NULL, $eUserAutoNext['device'], 'et l\'appareil');

	}

}
?>
