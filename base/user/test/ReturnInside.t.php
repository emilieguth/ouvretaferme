<?php
namespace user;

/**
 * Une connexion, un code ou une inscription ramène à la page demandée quand elle est sur le site, sous un hôte qui lit la
 * même session, et note l'instant en session pour les pages qui mènent à un autre site (`\main\OutsideLib`). Une
 * reconnexion par cookie ne le note pas. Le passage vers www garde sa cible quand il porte un compte, et mène à l'accueil
 * quand une connexion toute récente n'en porte pas.
 *
 * Chaque retour se joue par sa vraie page, sous www et sous l'hôte déclaré, et se juge sur l'adresse que le navigateur
 * suivrait. Ce que les pages qui mènent à un autre site en font se joue dans leurs packages.
 *
 * Tout s'écrit dans la transaction de `TransactionTest`. Les plafonds de connexion et d'inscription vivent dans Redis :
 * chaque requête vient d'une adresse de test (TEST-NET-3), dont celui des inscriptions s'efface.
 *
 * Lancement : dev/test package=user file=ReturnInside
 */
class ReturnInsideTest extends \dev\TransactionTest {

	const IP = '203.0.113.93';
	const PASSWORD = 'zz-retour-2026-decor';
	const TARGET = '/structure/zz-retour';

	private array $globalsInitial;
	private array $adminInitial;
	private ?\Closure $teamChannelSender;

	private string $host;
	private Country $eCountry;

	protected function getTransactionModel(): \ModuleModel {
		return new UserModel();
	}

	public function setUp(): void {

		$this->globalsInitial = [$_SERVER, $_GET, $_POST, $_REQUEST, $_COOKIE];
		$this->adminInitial = UserSetting::$admin;

		$this->teamChannelSender = \communication\TeamChannelLib::getSender();
		\communication\TeamChannelLib::setSender(NULL);

		$_SERVER['REMOTE_ADDR'] = self::IP;
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 zzTest retour';

		ThrottleLib::clear('sign-up-ip', self::IP);

		parent::setUp();

		$this->host = \Lime::getSessionHosts()[0] ?? '';

		$this->eCountry = Country::model()
			->select('id')
			->whereCode('FR')
			->get();

		$this->leave();

	}

	public function tearDown(): void {

		ThrottleLib::clear('sign-up-ip', self::IP);

		$this->leave();

		parent::tearDown();

		UserSetting::$admin = $this->adminInitial;
		\communication\TeamChannelLib::setSender($this->teamChannelSender);
		[$_SERVER, $_GET, $_POST, $_REQUEST, $_COOKIE] = $this->globalsInitial;

	}

	public function testTheRequestedPageIsKept(): void {

		if($this->assertHost() === FALSE) {
			return;
		}

		$paths = ['/communaute/sujet/1', '/amap/1/contrats', '/api/demande?client=zz'];

		foreach([
			\Lime::getHost() => [...$paths, \Lime::getUrl().'/communaute/sujet/1', \Lime::getProtocol().'://boutique.'.\Lime::getDomain().'/zz-boutique'],
			$this->host => [...$paths, \Lime::getHostUrl($this->host).'/zz-nom/vente/zz-boutique'],
		] as $host => $redirects) {

			foreach($redirects as $redirect) {

				foreach($this->getGestures() as $gesture => $run) {

					$url = $run($host, $redirect);

					$this->assertTrue(
						str_starts_with($url, $redirect) or str_starts_with($url, \Lime::getHostUrl($host).$redirect),
						$gesture.' sous '.$host.' ramène à '.$redirect.' : '.$url
					);
					$this->assertTrue(\main\OutsideLib::isOpen(), $gesture.' sous '.$host.' note son instant');

				}

			}

		}

	}

	/** L'hôte déclaré a sa propre session : un retour de l'un à l'autre mène à l'accueil de l'hôte où l'on s'est connecté. */
	public function testAHostWithAnotherSessionIsNotFollowed(): void {

		if($this->assertHost() === FALSE) {
			return;
		}

		foreach([
			\Lime::getHost() => [\Lime::getHostUrl($this->host).'/zz-nom'],
			$this->host => [\Lime::getUrl().'/communaute/sujet/1', \Lime::getProtocol().'://boutique.'.\Lime::getDomain().'/zz-boutique'],
		] as $host => $redirects) {

			foreach($redirects as $redirect) {

				foreach($this->getGestures() as $gesture => $run) {

					$url = $run($host, $redirect);

					$this->assertTrue(str_starts_with($url, \Lime::getHostUrl($host).'?success='), $gesture.' sous '.$host.' vers '.$redirect.' mène à l\'accueil : '.$url);

				}

			}

		}

	}

	public function testAlreadyLogged(): void {

		if($this->assertHost() === FALSE) {
			return;
		}

		foreach([
			[self::TARGET, self::TARGET],
			[\Lime::getHostUrl($this->host).'/zz-nom', '/'],
		] as [$redirect, $expected]) {

			$this->leave();
			ConnectionLib::setOnline($this->createUser());

			$this->assertEquals($expected, $this->request('GET', \Lime::getHost(), 'user/log:form', ['redirect' => $redirect]), 'déjà connecté, la page de connexion vers '.$redirect);
			$this->assertTrue(\main\OutsideLib::isOpen(), 'et elle note son instant');

		}

	}

	public function testTheCookieLoginNotesNothing(): void {

		foreach([[Log::LOGIN_AUTO, FALSE], [Log::LOGIN, TRUE]] as [$type, $expected]) {

			$this->leave();

			new \ReflectionMethod(ConnectionLib::class, 'doLogIn')->invoke(NULL, $this->createUser(), $type);

			$this->assertEquals($expected, \main\OutsideLib::isOpen(), 'connexion '.$type);

		}

	}

	public function testPassage(): void {

		if($this->assertHost() === FALSE) {
			return;
		}

		$eUser = $this->createUser();

		foreach([['connexion récente', TRUE, '/'], ['connexion passée', FALSE, self::TARGET]] as [$case, $recent, $expected]) {

			// Un compte ordinaire passe avec son jeton, qui garde la cible
			$this->connect($eUser, $recent);

			$url = $this->request('GET', $this->host, 'user/passage', ['target' => self::TARGET]);

			$this->assertTrue(str_starts_with($url, \Lime::getUrl().'/user/passage:enter?token='), $case.' : un compte ordinaire reçoit son jeton : '.$url);

			parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

			$this->assertEquals(self::TARGET, PassageLib::confirm($eUser, $query['token'] ?? '', '')['target'], $case.' : le jeton garde la cible');

			// La confirmation refusée, faute de nonce
			$this->assertEquals(\Lime::getUrl().$expected, $this->request('GET', $this->host, 'user/passage:confirm', ['token' => $query['token'] ?? '', 'nonce' => '']), $case.' : confirmation refusée');

			// Un compte de l'équipe ne reçoit pas de jeton
			UserSetting::$admin = [$eUser['id']];

			$this->assertEquals(\Lime::getUrl().$expected, $this->request('GET', $this->host, 'user/passage', ['target' => self::TARGET]), $case.' : compte de l\'équipe');

			UserSetting::$admin = $this->adminInitial;

			// Une prise d'identité non plus
			\session\SessionLib::set('userOld', $this->createUser()['id']);

			$this->assertEquals(\Lime::getUrl().$expected, $this->request('GET', $this->host, 'user/passage', ['target' => self::TARGET]), $case.' : prise d\'identité');

		}

	}

	private function assertHost(): bool {
		return $this->assertDecorPresent($this->host !== '', 'un hôte déclaré pour ce mode');
	}

	/** Chaque façon d'ouvrir un compte, par sa page : l'adresse où elle mène depuis un hôte et un retour demandé. */
	private function getGestures(): array {

		return [

			'la connexion' => function(string $host, string $redirect): string {

				$this->leave();

				return $this->request('POST', $host, 'user/log:in', ['login' => $this->createUser()['email'], 'password' => self::PASSWORD, 'redirect' => $redirect]);

			},

			'le code' => function(string $host, string $redirect): string {

				$this->leave();

				$eChallenge = ChallengeLib::open($this->createUser(), FALSE, $redirect);

				return $this->request('POST', $host, 'user/log:doCode', ['code' => $eChallenge['clearCode'], 'redirect' => $redirect]);

			},

			'l\'inscription' => function(string $host, string $redirect): string {

				$this->leave();

				ThrottleLib::clear('sign-up-ip', self::IP);

				return $this->request('POST', $host, 'user/signUp:/inscription/client', [
					'redirect' => $redirect,
					'type' => User::PRIVATE,
					'firstName' => 'zzTest',
					'lastName' => 'Retour',
					'email' => 'zztest.return.'.uniqid().'@example.org',
					'deliveryCountry' => (string)$this->eCountry['id'],
					'password' => self::PASSWORD,
					'passwordBis' => self::PASSWORD,
					'tos' => '1'
				]);

			},

		];

	}

	private function leave(): void {

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

	}

	private function connect(User $eUser, bool $recent): void {

		$this->leave();

		ConnectionLib::logInUser($eUser);

		if($recent === FALSE) {
			\main\OutsideLib::close();
		}

		ConnectionLib::setOnline($eUser);

	}

	/** L'adresse où la page renvoie, ou l'action qu'elle lève à la place. */
	private function request(string $method, string $host, string $route, array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		$_SERVER['SERVER_NAME'] = $host;
		[$_GET, $_POST] = ($method === 'GET') ? [$input, []] : [[], $input];
		$_REQUEST = $input;

		$data = new \stdClass();
		$data->eUserOnline = ConnectionLib::getOnline();

		[$page, $name] = explode(':', $route.(str_contains($route, ':') ? '' : ':index'), 2);

		try {
			\Page::execute([[$page, $name, [], NULL]], $data);
		} catch(\PermanentRedirectAction|\RedirectAction $action) {
			return new \ReflectionProperty($action, 'url')->getValue($action);
		} catch(\FailAction $action) {
			return get_class($action).' '.json_encode($action->getFailWatch()->get());
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		return 'aucune action';

	}

	private function createUser(): User {

		// Sans build(), qui contrôlerait la forme et l'unicité de l'adresse : le test la pose lui-même, neuve et dans un domaine réservé
		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => 'Retour',
			'email' => 'zztest.return.'.uniqid().'@example.org',
			'visibility' => User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE,
			'status' => User::ACTIVE
		]);

		UserLib::create($eUser);

		$eUser['auth'] = new UserAuth([
			'user' => $eUser,
			'type' => UserAuth::BASIC,
			'login' => $eUser['email'],
			'password' => password_hash(self::PASSWORD, PASSWORD_DEFAULT)
		]);

		SignUpLib::updatePassword($eUser);

		return UserLib::getById($eUser['id']);

	}

}
?>
