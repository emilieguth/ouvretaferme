<?php
namespace user;

/**
 * Sur le bac à sable, un compte vient de la production et l'on n'y entre que par un lien qu'elle émet : aucun mot
 * de passe ne s'y écrit, la connexion par mot de passe et le mot de passe oublié y sont fermés, l'adresse de
 * courriel ne s'y change pas et le site n'a aucun administrateur (décidé le 2026-11-17).
 *
 * Le refus du mot de passe est dans `SignUpLib`, seule à écrire un `UserAuth::BASIC` : il vaut donc pour toute page
 * qui passe par elle, l'inscription, le compte de formation, la commande en boutique, le mot de passe oublié et
 * « Mon compte ». Le test joue chaque méthode qui écrit, puis les routes qui gardent une garde à elles, la connexion
 * et la demande de mot de passe oublié, qui n'écrivent pas de mot de passe.
 *
 * Les réglages découlent de l'environnement, que l'installation fixe : le test les ferme lui-même. Chaque refus a
 * son témoin, la même écriture ouverte, sans lequel une méthode qui refuserait tout passerait pour fermée.
 *
 * Non joué ici : le démarrage sous l'environnement du bac à sable, où les réglages valent faux sans qu'un test les
 * pose, et le refus de démarrer de main/Lime.s.php, dont seule la règle est jouée (`UserSetting::acceptAdmin()`).
 *
 * Lancement : dev/test package=user file=PasswordClosed
 */
class PasswordClosedTest extends \dev\TransactionTest {

	const PASSWORD = 'zzTestMotDePasseJuste42';

	const FAIL = 'User::sandbox.closed';

	private bool $passwordOpenInitial;
	private bool $emailOpenInitial;

	protected function getTransactionModel(): \ModuleModel {
		return User::model();
	}

	public function setUp(): void {

		$this->passwordOpenInitial = UserSetting::$passwordOpen;
		$this->emailOpenInitial = UserSetting::$emailOpen;

		parent::setUp();

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

	}

	public function tearDown(): void {

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		parent::tearDown();

		UserSetting::$passwordOpen = $this->passwordOpenInitial;
		UserSetting::$emailOpen = $this->emailOpenInitial;

	}

	public function testDevKeepsEverythingOpen(): void {

		$this->assertEquals(ENV_DEV, LIME_ENV, 'le test tourne en dev');
		$this->assertEquals(TRUE, UserSetting::$passwordOpen, 'hors du bac à sable, un compte s\'ouvre par son mot de passe');
		$this->assertEquals(TRUE, UserSetting::$emailOpen, 'hors du bac à sable, un compte change son adresse');

	}

	/** L'inscription, le compte de formation et la commande en boutique finissent tous par `SignUpLib::create()`. */
	public function testCreateRefusesBasicAccount(): void {

		UserSetting::$passwordOpen = FALSE;

		$eUser = $this->getNewUser();
		$fw = new \FailWatch();

		$this->assertEquals(FALSE, SignUpLib::create($eUser, FALSE), 'le compte à mot de passe est refusé');
		$this->assertEquals([self::FAIL], array_column($fw->format(), 0), 'par le refus du bac à sable');
		$this->assertEquals(FALSE, User::model()->whereEmail($eUser['email'])->exists(), 'aucun compte n\'est écrit');

		UserSetting::$passwordOpen = TRUE;

		$eUser = $this->getNewUser();
		$fw = new \FailWatch();

		$this->assertEquals(TRUE, SignUpLib::create($eUser, FALSE), 'témoin : ouvert, le même compte se crée');
		$this->assertEquals(TRUE, $fw->ok());
		$this->assertEquals(1, UserAuth::model()->whereUser($eUser)->whereType(UserAuth::BASIC)->count(), 'avec son mot de passe');

	}

	/** `createBasic()` refuse avant de lire le formulaire : une inscription fermée ne répond pas par des erreurs de saisie. */
	public function testCreateBasicRefusesBeforeTheForm(): void {

		UserSetting::$passwordOpen = FALSE;

		try {
			SignUpLib::createBasic(new User(), []);
			$this->assertTrue(FALSE, 'createBasic() fermée lève un refus');
		} catch(\FailAction $action) {
			$this->assertEquals([self::FAIL], array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format(), 0), 'le refus du bac à sable, seul');
		}

	}

	/** « Mon compte » et le mot de passe oublié finissent par `updatePassword()`, un compte sans mot de passe par `createPassword()`. */
	public function testPasswordIsNeverWritten(): void {

		$eUser = $this->createUser();
		$eUser['auth'] = new UserAuth([
			'user' => $eUser,
			'type' => UserAuth::BASIC,
			'login' => $eUser['email'],
			'password' => password_hash(self::PASSWORD, PASSWORD_DEFAULT)
		]);

		UserSetting::$passwordOpen = FALSE;

		$fw = new \FailWatch();

		$this->assertEquals(FALSE, SignUpLib::updatePassword($eUser), 'updatePassword() refuse');
		$this->assertEquals(FALSE, SignUpLib::createPassword($eUser), 'createPassword() refuse');
		$this->assertEquals([self::FAIL, self::FAIL], array_column($fw->format(), 0), 'par le refus du bac à sable');
		$this->assertEquals(0, UserAuth::model()->whereUser($eUser)->count(), 'aucun mot de passe n\'est écrit');

		UserSetting::$passwordOpen = TRUE;

		$this->assertEquals(TRUE, SignUpLib::updatePassword($eUser), 'témoin : ouvert, le mot de passe s\'écrit');
		$this->assertEquals(1, UserAuth::model()->whereUser($eUser)->whereType(UserAuth::BASIC)->count());

	}

	/** L'écran, ses liens et les routes de « Mon compte » lisent `canUpdate()`. */
	public function testAccountScreenClosesPasswordAndEmail(): void {

		$eUser = $this->createUser();

		$values = SignUpLib::canUpdate($eUser);

		$this->assertEquals([TRUE, TRUE], [$values['password'], $values['email']], 'témoin : ouvert, le compte change son mot de passe et son adresse');

		UserSetting::$passwordOpen = FALSE;
		UserSetting::$emailOpen = FALSE;

		$values = SignUpLib::canUpdate($eUser);

		$this->assertEquals([FALSE, FALSE], [$values['password'], $values['email']], 'fermé, ni l\'un ni l\'autre');

	}

	public function testEmailIsNeverChanged(): void {

		$eUser = $this->createUser();
		$email = $eUser['email'];

		UserSetting::$emailOpen = FALSE;

		$eUser['email'] = 'zztest.closed.autre.'.uniqid().'@example.org';
		$fw = new \FailWatch();

		$this->assertEquals(FALSE, SignUpLib::updateEmail($eUser), 'updateEmail() refuse');
		$this->assertEquals(['User::sandbox.email'], array_column($fw->format(), 0));
		$this->assertEquals($email, User::model()->select('email')->whereId($eUser['id'])->get()['email'], 'l\'adresse en base est celle d\'avant');

		UserSetting::$emailOpen = TRUE;

		$this->assertEquals(TRUE, SignUpLib::updateEmail($eUser), 'témoin : ouvert, l\'adresse change');
		$this->assertEquals($eUser['email'], User::model()->select('email')->whereId($eUser['id'])->get()['email']);

	}

	/** La connexion et la demande de mot de passe oublié n'écrivent pas de mot de passe : leur garde est dans la page. */
	public function testLoginAndForgottenRoutesRefuse(): void {

		foreach(['user/log:in', 'user/forgotten:do'] as $route) {

			UserSetting::$passwordOpen = FALSE;

			$this->assertEquals([\FailAction::class, 'user\\'.self::FAIL], $this->callRoute($route), $route.' est refusée');

			UserSetting::$passwordOpen = TRUE;

			$this->assertTrue($this->callRoute($route) !== [\FailAction::class, 'user\\'.self::FAIL], 'témoin : '.$route.' ouverte ne lève pas ce refus');

		}

	}

	public function testSignUpRouteRefuses(): void {

		UserSetting::$passwordOpen = FALSE;

		$this->assertEquals([\FailAction::class, self::FAIL], $this->callRoute('inscription'), 'l\'inscription est refusée, sans erreur de saisie');

		UserSetting::$passwordOpen = TRUE;

		$this->assertTrue(in_array(self::FAIL, explode(', ', (string)$this->callRoute('inscription')[1])) === FALSE, 'témoin : ouverte, elle ne lève pas ce refus');

	}

	public function testRefusalsHaveTheirMessage(): void {

		foreach(['User::sandbox.closed', 'User::sandbox.email', 'User::sandbox.upload'] as $fail) {
			$this->assertTrue(AlertUi::getError($fail) !== NULL, $fail.' a son message');
		}

	}

	/** Le bac à sable et hier refusent de démarrer avec des administrateurs : main/Lime.s.php lit cette règle. */
	public function testSandboxAcceptsNoAdmin(): void {

		$this->assertEquals(TRUE, UserSetting::acceptAdmin(ENV_SANDBOX, []), 'le bac à sable démarre sans administrateur');
		$this->assertEquals(FALSE, UserSetting::acceptAdmin(ENV_SANDBOX, [1]), 'et refuse dès qu\'un identifiant est posé');
		$this->assertEquals(TRUE, UserSetting::acceptAdmin(ENV_YESTERDAY, []), 'hier démarre sans administrateur');
		$this->assertEquals(FALSE, UserSetting::acceptAdmin(ENV_YESTERDAY, [1]), 'et refuse dès qu\'un identifiant est posé, bien que ses comptes soient ceux de la production');

		foreach([ENV_DEV, ENV_PROD, ENV_DEMO] as $environment) {
			$this->assertEquals(TRUE, UserSetting::acceptAdmin($environment, [1]), $environment.' garde ses administrateurs');
			$this->assertEquals(TRUE, UserSetting::acceptAdmin($environment, []), $environment.' démarre aussi sans');
		}

		$this->assertEquals(TRUE, UserSetting::acceptAdmin(LIME_ENV, UserSetting::$admin), 'cette installation passe la règle');

	}

	private function getNewUser(): User {

		$email = 'zztest.closed.'.uniqid().'@example.org';

		return new User([
			'type' => User::PRIVATE,
			'firstName' => 'zzTest',
			'lastName' => 'Ferme',
			'email' => $email,
			'visibility' => User::PRIVATE,
			'deliveryCountry' => new \user\Country(),
			'auth' => new UserAuth([
				'type' => UserAuth::BASIC,
				'login' => $email,
				'password' => password_hash(self::PASSWORD, PASSWORD_DEFAULT)
			])
		]);

	}

	/** Un compte sans mot de passe, comme celui que la production crée, écrit hors de `SignUpLib`. */
	private function createUser(): User {

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => 'Ferme',
			'email' => 'zztest.closed.'.uniqid().'@example.org',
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
	 * Un envoi vide, joué comme `HttpRoute` le résout. Rend la classe de l'action levée et, pour une `FailAction`,
	 * son refus.
	 *
	 * @return array{0: string, 1: ?string}
	 */
	private function callRoute(string $path): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], [], []];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return ['aucune action', NULL];
		} catch(\FailAction $action) {

			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

			return [\FailAction::class, is_string($fail) ? $fail : implode(', ', array_column($fail->format(), 0))];

		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
		}

	}

}
?>
