<?php
namespace user;

/**
 * La page d'où vient un visiteur le suit de la connexion à l'inscription, puis l'inscription l'y ramène.
 *
 * Le lien d'inscription que la connexion propose (`UserUi::logInBasic()`) partait sans la redirection de la requête :
 * un visiteur venu d'un sujet de la communauté s'inscrivait et arrivait à l'accueil.
 *
 * L'inscription se joue par sa vraie page, dans la transaction de `TransactionTest`, et se juge sur l'adresse finale
 * de sa redirection, message de bienvenue compris : c'est elle que le navigateur suit. Chaque adresse refusée se
 * double de la même inscription menée à une page du site, sinon un contrôle qui refuse tout passerait aussi.
 *
 * Le plafond des inscriptions d'un poste vit dans Redis, hors transaction : chaque cas part d'un compteur vide et
 * l'efface en sortant, sur une adresse IP de test (TEST-NET-3).
 *
 * Lancement : dev/test package=user file=SignUpRedirect
 */
class SignUpRedirectTest extends \dev\TransactionTest {

	const IP = '203.0.113.77';
	const PAGE = '/communaute/sujet/1';

	private array $serverInitial;
	private array $getInitial;
	private array $postInitial;
	private array $requestInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new UserModel();
	}

	public function setUp(): void {

		$this->serverInitial = $_SERVER;
		$this->getInitial = $_GET;
		$this->postInitial = $_POST;
		$this->requestInitial = $_REQUEST;

		$_SERVER['REMOTE_ADDR'] = self::IP;

		ThrottleLib::clear('sign-up-ip', self::IP);

		parent::setUp();

		ConnectionLib::setOnline(new User());

	}

	public function tearDown(): void {

		ThrottleLib::clear('sign-up-ip', self::IP);

		\session\SessionLib::clean();
		ConnectionLib::setOnline(new User());

		parent::tearDown();

		$_SERVER = $this->serverInitial;
		$_GET = $this->getInitial;
		$_POST = $this->postInitial;
		$_REQUEST = $this->requestInitial;

	}

	public function testTheSignUpLinkKeepsTheRedirect(): void {

		$redirect = \Lime::getUrl().self::PAGE;

		$this->assertEquals($redirect, $this->getLinkRedirect(['redirect' => $redirect]), 'le lien reprend la redirection de la requête');
		$this->assertEquals('/api/demande', $this->getLinkRedirect(['redirect' => $redirect], '/api/demande'), 'l\'argument l\'emporte sur la requête');
		$this->assertEquals(NULL, $this->getLinkRedirect([]), 'sans redirection, le lien n\'en porte aucune');
		$this->assertEquals(NULL, $this->getLinkRedirect(['redirect' => '']), 'une redirection vide non plus');

	}

	/** La valeur vient de l'adresse, que n'importe qui écrit : elle ne sort pas de l'attribut du lien. */
	public function testTheSignUpLinkIsEscaped(): void {

		$redirect = '/"><script>alert(1)</script>&invite=x';

		$this->assertEquals($redirect, $this->getLinkRedirect(['redirect' => $redirect]), 'la valeur reste entière dans le seul argument redirect');

	}

	public function testTheSignUpLeadsBackToThePage(): void {

		foreach(['/inscription/producteur', '/inscription/client'] as $page) {

			foreach([self::PAGE, \Lime::getUrl().self::PAGE] as $redirect) {

				$url = $this->signUp($page, $redirect);

				$this->assertTrue(str_starts_with($url, $redirect.'?success='), $page.' ramène à '.$redirect.' : '.$url);

			}

		}

	}

	public function testAnotherHostIsNeverFollowed(): void {

		$hostile = [
			'deux barres obliques' => '//evil.example/',
			'une barre et une contre-oblique' => '/\\evil.example/',
			'une tabulation entre deux barres' => "/\t/evil.example/",
			'un schéma sans barre' => 'https:evil.example',
			'un schéma javascript' => 'javascript:alert(1)',
			'l\'hôte du site en préfixe d\'un autre' => 'https://'.\Lime::getHost().'.evil.example/',
			'un point encodé dans l\'hôte' => 'https://'.\Lime::getHost().'%2eevil.example/',
			'le domaine du site collé à un autre nom' => 'https://evil'.\Lime::getDomain().'/'
		];

		foreach($hostile as $label => $redirect) {

			$url = $this->signUp('/inscription/producteur', $redirect);

			$this->assertTrue(str_starts_with($url, \Lime::getHostUrl().'?success='), $label.' ramène à l\'accueil : '.$url);

		}

	}

	/**
	 * La redirection que porte le lien d'inscription de la connexion, lue comme le navigateur la lira, NULL sans elle.
	 */
	private function getLinkRedirect(array $request, ?string $redirect = NULL): ?string {

		$_REQUEST = $request;

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$html = new UserUi()->logInBasic(withSignUp: TRUE, redirect: $redirect);

		if(preg_match('/<a href="(\/inscription[^"]*)"/', $html, $match) !== 1) {
			return 'aucun lien d\'inscription';
		}

		parse_str((string)parse_url(html_entity_decode($match[1]), PHP_URL_QUERY), $arguments);

		$this->assertEquals([], array_values(array_diff(array_keys($arguments), ['redirect'])), 'aucun autre argument dans '.$match[1]);

		return $arguments['redirect'] ?? NULL;

	}

	/** Une inscription par sa page, et l'adresse où elle envoie. */
	private function signUp(string $page, string $redirect): string {

		$password = bin2hex(random_bytes(12));

		$_GET = [];
		$_POST = [
			'redirect' => $redirect,
			'type' => User::PRIVATE,
			'firstName' => 'zzTest',
			'lastName' => 'Retour',
			'email' => 'zztest.signup.'.uniqid().'@example.org',
			'deliveryCountry' => CountryLib::getByCode('FR')['id'],
			'password' => $password,
			'passwordBis' => $password,
			'tos' => '1'
		];
		$_REQUEST = $_POST;

		ConnectionLib::setOnline(new User());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		try {
			\Page::execute([['user/signUp', $page, [], NULL]], new \stdClass());
		} catch(\RedirectAction $action) {
			return new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action);
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return 'refus '.(is_string($fail) ? $fail : implode(', ', array_column($fail->format(), 0)));
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
			ThrottleLib::clear('sign-up-ip', self::IP);
		}

		return 'aucune action';

	}

}
?>
