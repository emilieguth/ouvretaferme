<?php
namespace user;

/**
 * La clé de reconnexion automatique et le jeton du mot de passe oublié ne s'écrivent en base qu'hachés, par
 * `ChallengeLib::hashToken()`, comme le jeton du lien de connexion : le cookie et le lien du courriel portent le
 * clair, la base son empreinte. Une copie de la base ne rouvre donc aucune session et ne change aucun mot de passe.
 *
 * Tout se joue dans la transaction de `TransactionTest`, annulée après chaque cas. Le compte semé porte une adresse
 * en `example.org`, où aucun envoi n'est délivré, et le poste une adresse de test (TEST-NET-3). Le cookie se lit et
 * s'écrit dans `$_COOKIE`, en CLI comme en HTTP (`ConnectionLib::writeAutoLoginCookie()`).
 *
 * Lancement : dev/test package=user file=HashedSecret
 */
class HashedSecretTest extends \dev\TransactionTest {

	const IP = '203.0.113.79';
	const PASSWORD = 'zzTestMotDePasseJuste42';

	private array $serverInitial;
	private array $cookieInitial;
	private string $cookieName;

	private User $eUser;

	public function setUp(): void {

		$this->serverInitial = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = self::IP;

		$this->cookieName = \session\SessionLib::getCookieName('autologin');
		$this->cookieInitial = $_COOKIE;
		unset($_COOKIE[$this->cookieName]);

		parent::setUp();

		$this->eUser = $this->createUser();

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
			'lastName' => 'Secret haché',
			'email' => 'zztest.hashedsecret.'.uniqid().'@example.org',
			'visibility' => User::PRIVATE,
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

		return User::model()
			->select(User::getSelection())
			->whereId($eUser['id'])
			->get();

	}

	/** La clé et l'identifiant que porte le cookie de reconnexion. */
	private function readCookie(): array {

		$cookie = $_COOKIE[$this->cookieName] ?? '';

		$this->assertTrue(str_contains($cookie, '.'), 'le cookie de reconnexion est posé, sous la forme clé.identifiant');

		return explode('.', $cookie);

	}

	private function getAuto(int $id): UserAuto {

		return UserAuto::model()
			->select('id', 'user', 'key', 'status')
			->whereId($id)
			->get();

	}

	/** Ce que fait une requête dont la session a expiré : seul le cookie de reconnexion reste. */
	private function killSession(): void {

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

	}

	public function testTheAutoLoginKeyIsStoredHashedAndTheCookieReconnects(): void {

		$this->assertTrue(ConnectionLib::logInUser($this->eUser, remember: TRUE), 'la connexion avec « rester connecté »');

		[$key, $id] = $this->readCookie();
		$eUserAuto = $this->getAuto((int)$id);

		$this->assertEquals($this->eUser['id'], $eUserAuto['user']['id'], 'la ligne est celle du compte');
		$this->assertEquals(ChallengeLib::TOKEN_BYTES * 2, strlen($key), 'le cookie porte un jeton de 32 octets');
		$this->assertDiffer($key, $eUserAuto['key'], 'la base ne porte pas la clé du cookie');
		$this->assertEquals(ChallengeLib::hashToken($key), $eUserAuto['key'], 'la base en porte l\'empreinte');

		$this->killSession();

		$this->assertTrue(ConnectionLib::autoLogIn(), 'le cookie rouvre la session');
		$this->assertEquals($this->eUser['id'], \session\SessionLib::get('user'), 'sur son compte');

		[$keyNext, $idNext] = $this->readCookie();

		$this->assertEquals(UserAuto::DELETED, $this->getAuto((int)$id)['status'], 'la clé qui a servi est retirée');
		$this->assertDiffer($id, $idNext, 'une clé neuve la remplace');
		$this->assertEquals(ChallengeLib::hashToken($keyNext), $this->getAuto((int)$idNext)['key'], 'hachée elle aussi');

	}

	public function testTheStoredKeyDoesNotReconnect(): void {

		ConnectionLib::logInUser($this->eUser, remember: TRUE);

		[, $id] = $this->readCookie();
		$stored = $this->getAuto((int)$id)['key'];

		$this->killSession();

		$_COOKIE[$this->cookieName] = $stored.'.'.$id;

		$this->assertFalse(ConnectionLib::autoLogIn(), 'la valeur lue en base, posée en cookie, ne rouvre rien');
		$this->assertEquals(UserAuto::ACTIVE, $this->getAuto((int)$id)['status'], 'et ne retire pas la clé du compte');

	}

	public function testLogOutRetiresTheKeyOfTheCookie(): void {

		ConnectionLib::logInUser($this->eUser, remember: TRUE);

		[, $id] = $this->readCookie();

		ConnectionLib::logOut($this->eUser);

		$this->assertEquals(UserAuto::DELETED, $this->getAuto((int)$id)['status'], 'la déconnexion retrouve la ligne par l\'empreinte du cookie');
		$this->assertFalse(isset($_COOKIE[$this->cookieName]), 'et efface le cookie');

	}

	public function testTheForgottenPasswordTokenIsStoredHashed(): void {

		$eUserAuth = UserLib::checkForgottenPasswordLink($this->eUser['email']);
		UserLib::updateForgottenPasswordLink($eUserAuth);

		$stored = UserAuth::model()
			->whereUser($this->eUser)
			->whereType(UserAuth::BASIC)
			->getValue('passwordHash');

		$this->assertEquals(ChallengeLib::TOKEN_BYTES * 2, strlen($eUserAuth['clearToken']), 'le lien porte un jeton de 32 octets');
		$this->assertDiffer($eUserAuth['clearToken'], $stored, 'la base ne porte pas le jeton du lien');
		$this->assertEquals(ChallengeLib::hashToken($eUserAuth['clearToken']), $stored, 'elle en porte l\'empreinte');

		$fw = new \FailWatch();

		$this->assertTrue(UserLib::getUserByHashAndEmail($stored, $this->eUser['email'])->empty(), 'la valeur lue en base ne vaut pas lien');
		$this->assertTrue($fw->has('User::invalidLinkForgot'));

		$eUserFound = UserLib::getUserByHashAndEmail($eUserAuth['clearToken'], $this->eUser['email']);

		$this->assertEquals($this->eUser['id'], $eUserFound['id'] ?? NULL, 'le jeton du lien ouvre le changement de mot de passe');

	}

}
?>
