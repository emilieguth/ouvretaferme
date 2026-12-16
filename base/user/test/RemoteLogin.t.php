<?php
namespace user;

/**
 * L'entrée par un formulaire qu'une autre instance fait poster (`RemoteLoginLib`) : la forme du jeton, l'origine,
 * le compte jugé puis connecté, et le corps signé, avec son échéance et son nonce.
 *
 * Chaque refus est doublé d'un succès sur la même entrée corrigée : sans lui, un refus ne prouverait rien, une
 * garde qui refuse tout refusant aussi les mauvais envois.
 *
 * Les comptes sont semés dans la transaction de `TransactionTest`, avec une adresse en `example.org`, et le poste
 * porte une adresse de test (TEST-NET-3). La clé de signature n'existe que le temps de chaque cas. Les nonces
 * vivent dans Redis : les cas du corps signé demandent le cache actif, et le disent.
 *
 * Lancement : dev/test package=user file=RemoteLogin
 */
class RemoteLoginTest extends \dev\TransactionTest {

	const IP = '203.0.113.79';

	const NAME = 'zzTestRemoteLogin';
	const KEY = 'zzTestCleDeConnexionDistante42';
	const PATH = '/zzTest/remote:doLogIn';
	const ORIGIN = 'https://www.ouvretaferme.org';
	const LIFETIME = 60;

	const NOW = '2026-11-26 10:00:00';

	private array $serverInitial;
	private array $adminInitial;
	private ?\Closure $teamChannelSender;

	public function setUp(): void {

		$this->serverInitial = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = self::IP;

		$this->teamChannelSender = \communication\TeamChannelLib::getSender();
		\communication\TeamChannelLib::setSender(NULL);

		$this->adminInitial = UserSetting::$admin;

		\Lime::setRemoteKey(self::NAME, self::KEY);

		parent::setUp();

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

	}

	public function tearDown(): void {

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		parent::tearDown();

		\Lime::setRemoteKey(self::NAME, NULL);

		UserSetting::$admin = $this->adminInitial;
		\communication\TeamChannelLib::setSender($this->teamChannelSender);
		$_SERVER = $this->serverInitial;

	}

	protected function getTransactionModel(): \ModuleModel {
		return User::model();
	}

	public function testCreateToken(): void {

		$token = RemoteLoginLib::createToken();

		$this->assertTrue(RemoteLoginLib::isToken($token), 'un jeton tiré a la forme d\'un jeton');
		$this->assertDiffer($token, RemoteLoginLib::createToken(), 'deux tirages ne rendent pas le même jeton');

	}

	public function testIsToken(): void {

		$token = RemoteLoginLib::createToken();

		$tokens = [
			'un jeton vide' => '',
			'le jeton en majuscules' => strtoupper($token),
			'le jeton tronqué' => substr($token, 1),
			'le jeton allongé' => $token.'0',
			'le jeton suivi d\'un saut de ligne' => $token."\n",
			'un caractère qui n\'est pas hexadécimal' => 'g'.substr($token, 1),
		];

		foreach($tokens as $label => $tokenRefused) {
			$this->assertFalse(RemoteLoginLib::isToken($tokenRefused), $label);
		}

		$this->assertTrue(RemoteLoginLib::isToken($token), 'le jeton lui-même');

		// Un POST absent arrive en NULL : la garde le refuse avant `preg_match()`, dont la dépréciation sur NULL
		// deviendra une erreur.
		$deprecations = [];
		set_error_handler(function(int $errno, string $message) use (&$deprecations): bool {
			$deprecations[] = $message;
			return TRUE;
		}, E_DEPRECATED);

		try {
			$isToken = RemoteLoginLib::isToken(NULL);
		} finally {
			restore_error_handler();
		}

		$this->assertFalse($isToken, 'un jeton absent');
		$this->assertEquals([], $deprecations, 'un jeton absent ne passe pas à preg_match()');

	}

	public function testAcceptOrigin(): void {

		$origins = [
			'une origine absente' => NULL,
			'une origine nulle, celle d\'un cadre isolé ou d\'une redirection entre sites' => 'null',
			'une origine vide' => '',
			'un autre site' => 'https://example.org',
			'l\'origine suivie d\'un autre domaine' => self::ORIGIN.'.example.org',
			'l\'origine en clair' => 'http://www.ouvretaferme.org',
			'l\'origine avec une barre' => self::ORIGIN.'/',
			'l\'origine en majuscules' => 'https://WWW.OUVRETAFERME.ORG',
		];

		foreach($origins as $label => $origin) {
			$this->assertFalse(RemoteLoginLib::acceptOrigin($origin, self::ORIGIN), $label);
		}

		$this->assertTrue(RemoteLoginLib::acceptOrigin(self::ORIGIN, self::ORIGIN), 'l\'origine exacte');

		$this->assertFalse(RemoteLoginLib::acceptOrigin('', ''), 'une origine vide sous un réglage vide');
		$this->assertFalse(RemoteLoginLib::acceptOrigin(NULL, ''), 'une origine absente sous un réglage vide');

	}

	public function testLogInAbsentAccount(): void {

		$this->assertFalse(RemoteLoginLib::logIn(new User()), 'un compte que l\'instance ne connait pas n\'entre pas, sans rien lever');
		$this->assertTrue(ConnectionLib::getOnline()->empty(), 'personne n\'est connecté');

	}

	public function testLogInRefusesAnAdministrator(): void {

		$eUser = $this->createUser('administrateur');

		UserSetting::$admin[] = $eUser['id'];

		$this->assertFalse(RemoteLoginLib::logIn($eUser), 'un administrateur n\'entre pas sans mot de passe');
		$this->assertTrue(ConnectionLib::getOnline()->empty(), 'personne n\'est connecté');

	}

	public function testLogInRefusesABannedAccount(): void {

		$eUser = $this->createUser('banni');

		$fw = new \FailWatch();
		BanLib::createBan($eUser, $this->createUser('banisseur'), ['user'], 'recette', 1, $fw);

		if($this->assertDecorPresent($fw->ok(), 'le bannissement du compte') === FALSE) {
			return;
		}

		$this->assertFalse(RemoteLoginLib::logIn($eUser), 'un compte banni n\'entre pas');
		$this->assertTrue(ConnectionLib::getOnline()->empty(), 'personne n\'est connecté');

	}

	public function testLogInRefusesAnInactiveAccount(): void {

		$eUser = $this->createUser('suspendu');
		$eUser['status'] = User::SUSPENDED;

		$this->assertFalse(RemoteLoginLib::logIn($eUser), 'un compte suspendu n\'entre pas');
		$this->assertTrue(ConnectionLib::getOnline()->empty(), 'personne n\'est connecté');

	}

	public function testLogIn(): void {

		$eUser = $this->createUser('accepte');

		$this->assertTrue(RemoteLoginLib::logIn($eUser), 'un compte actif entre');
		$this->assertTrue(ConnectionLib::getOnline()->is($eUser), 'son compte est connecté');

	}

	public function testVerify(): void {

		if($this->hasCache() === FALSE) {
			return;
		}

		$fields = RemoteLoginLib::sign(self::NAME, self::PATH, ['user' => 42, 'structures' => [7, 9]], self::LIFETIME);

		$this->assertEquals(
			['user' => '42', 'structures' => ['7', '9']],
			$this->verify($fields),
			'les claims reviennent comme le formulaire les porte'
		);

	}

	public function testVerifyRefusesAWrongSignature(): void {

		if($this->hasCache() === FALSE) {
			return;
		}

		$fields = $this->sign();

		$fieldsForged = $fields;
		$fieldsForged['remoteKey'] = substr($fields['remoteKey'], 0, -1).(str_ends_with($fields['remoteKey'], '0') ? '1' : '0');

		$this->assertEquals(NULL, $this->verify($fieldsForged), 'une signature altérée');

		$fieldsForged = $fields;
		$fieldsForged['user'] = '43';

		$this->assertEquals(NULL, $this->verify($fieldsForged), 'un autre compte sous la même signature');

		$fieldsForged = $fields;
		$fieldsForged['structures[2]'] = '11';

		$this->assertEquals(NULL, $this->verify($fieldsForged), 'une structure ajoutée');

		$this->assertEquals(NULL, RemoteLoginLib::verify('zzTestRemoteLoginAutre', self::PATH, $this->getPost($fields), self::ORIGIN, self::ORIGIN), 'une autre clé');

		$this->assertDiffer(NULL, $this->verify($fields), 'le corps intact passe');

	}

	public function testVerifyRefusesAnotherPath(): void {

		if($this->hasCache() === FALSE) {
			return;
		}

		$fields = $this->sign();

		$this->assertEquals(NULL, RemoteLoginLib::verify(self::NAME, '/zzTest/remote:doOther', $this->getPost($fields), self::ORIGIN, self::ORIGIN), 'un autre chemin');
		$this->assertDiffer(NULL, $this->verify($fields), 'le chemin signé');

	}

	public function testVerifyRefusesAnExpiredBody(): void {

		if($this->hasCache() === FALSE) {
			return;
		}

		$this->setClock(self::NOW);

		$fields = $this->sign();
		$fieldsLate = $this->sign();
		$fieldsLater = $this->sign();

		$this->setClock('2026-11-26 10:00:59');
		$this->assertDiffer(NULL, $this->verify($fields), 'à 59 secondes, le corps passe');

		$this->setClock('2026-11-26 10:01:00');
		$this->assertEquals(NULL, $this->verify($fieldsLate), 'à 60 secondes, il est échu');

		$this->setClock('2026-11-26 10:01:01');
		$this->assertEquals(NULL, $this->verify($fieldsLater), 'à 61 secondes aussi');

	}

	public function testVerifyRefusesAReplay(): void {

		if($this->hasCache() === FALSE) {
			return;
		}

		$fields = $this->sign();

		$this->assertDiffer(NULL, $this->verify($fields), 'le premier envoi passe');
		$this->assertEquals(NULL, $this->verify($fields), 'le même corps rejoué ne passe plus');

		$this->assertDiffer(NULL, $this->verify($this->sign()), 'un autre corps signé passe');

	}

	public function testVerifyRefusesAnotherOrigin(): void {

		if($this->hasCache() === FALSE) {
			return;
		}

		$fields = $this->sign();

		$origins = [
			'une origine absente' => NULL,
			'une origine nulle' => 'null',
			'un autre site' => 'https://example.org',
		];

		foreach($origins as $label => $origin) {
			$this->assertEquals(NULL, RemoteLoginLib::verify(self::NAME, self::PATH, $this->getPost($fields), $origin, self::ORIGIN), $label);
		}

		$this->assertDiffer(NULL, $this->verify($fields), 'depuis l\'origine attendue, le corps passe : les refus n\'ont pas brûlé son nonce');

	}

	public function testVerifyRefusesABodyWithoutExpiryOrNonce(): void {

		if($this->hasCache() === FALSE) {
			return;
		}

		$bodies = [
			'un corps sans échéance ni nonce' => [],
			'un corps sans nonce' => ['expiresAt' => \Clock::timestamp() + self::LIFETIME],
			'un corps sans échéance' => ['nonce' => RemoteLoginLib::createToken()],
			'un nonce qui n\'a pas la forme d\'un jeton' => ['expiresAt' => \Clock::timestamp() + self::LIFETIME, 'nonce' => 'zz'],
		];

		foreach($bodies as $label => $body) {

			$get = [];
			parse_str(parse_url(\Lime::signRemote(self::NAME, self::PATH.'?'.http_build_query(['user' => 42] + $body)), PHP_URL_QUERY), $get);

			$this->assertEquals(NULL, RemoteLoginLib::verify(self::NAME, self::PATH, $get, self::ORIGIN, self::ORIGIN), $label);

		}

	}

	public function testVerifyRefusesWithoutCache(): void {

		if($this->hasCache() === FALSE) {
			return;
		}

		$fields = $this->sign();

		\Cache::disable();

		try {
			$this->assertEquals(NULL, $this->verify($fields), 'sans cache, aucun corps ne passe');
		} finally {
			\Cache::enable();
		}

		$this->assertDiffer(NULL, $this->verify($fields), 'le cache rétabli, le même corps passe');

	}

	public function testSignRefusesALifetimeOutOfTheSignature(): void {

		$lifetimes = [
			'une durée nulle' => 0,
			'une durée négative' => -1,
			'une durée au-delà de la signature' => \Lime::REMOTE_LIFETIME + 1,
		];

		foreach($lifetimes as $label => $lifetime) {

			try {
				RemoteLoginLib::sign(self::NAME, self::PATH, ['user' => 42], $lifetime);
				$this->assertFail($label.' est refusée');
			} catch(\Exception) {
				$this->assertPass();
			}

		}

		$this->assertTrue(RemoteLoginLib::isToken(RemoteLoginLib::sign(self::NAME, self::PATH, ['user' => 42], 1)['nonce']), 'une seconde');
		$this->assertTrue(RemoteLoginLib::isToken(RemoteLoginLib::sign(self::NAME, self::PATH, ['user' => 42], \Lime::REMOTE_LIFETIME)['nonce']), 'la fenêtre entière de la signature');

	}

	public function testSignRefusesASignedFieldAsClaim(): void {

		foreach(['expiresAt', 'nonce', 'remoteKey'] as $field) {

			try {
				RemoteLoginLib::sign(self::NAME, self::PATH, ['user' => 42, $field => '1'], self::LIFETIME);
				$this->assertFail('un claim nommé '.$field.' remplacerait le champ signé');
			} catch(\Exception) {
				$this->assertPass();
			}

		}

	}

	private function hasCache(): bool {
		return $this->assertDecorPresent(\Cache::isDisabled() === FALSE, 'le cache actif sur ce poste, qui retient les nonces');
	}

	private function createUser(string $name): User {

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => $name,
			'email' => 'zztest.remotelogin.'.uniqid().'@example.org',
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

	/** @return array<string, string> */
	private function sign(): array {
		return RemoteLoginLib::sign(self::NAME, self::PATH, ['user' => 42, 'structures' => [7, 9]], self::LIFETIME);
	}

	/** Ce que PHP range dans `$_POST` quand le formulaire de `RemoteLoginUi::getForm()` porte ces champs. */
	private function getPost(array $fields): array {

		$post = [];
		parse_str(http_build_query($fields), $post);

		return $post;

	}

	private function verify(array $fields): ?array {
		return RemoteLoginLib::verify(self::NAME, self::PATH, $this->getPost($fields), self::ORIGIN, self::ORIGIN);
	}

}
?>
