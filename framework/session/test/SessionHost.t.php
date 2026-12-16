<?php
namespace session;

/**
 * Un hôte déclaré par `Lime::setSessionHosts()` a ses cookies à lui, et une requête qui écrit n'y entre pas depuis une
 * autre origine.
 *
 * Trois hôtes : celui du site, qui garde ce qu'il faisait (cookie sur le domaine et ses sous-domaines, origine
 * étrangère admise sans cookie de session ni cookie `autologin`) ; un hôte déclaré, dont le cookie ne vaut que pour
 * lui et prend le préfixe `__Host-` en https ; un hôte ni l'un ni l'autre, le domaine propre d'un site de producteur,
 * qui se comporte comme le site. L'hôte est lu sur `SERVER_NAME`, que le vhost pose : un en-tête `Host` contraire n'y change rien.
 *
 * `getHostUrl()` est éprouvé ici et non dans un test de `Lime`, que le cadriciel n'a pas : il lit le même hôte que les
 * cookies, et c'est ensemble qu'ils mènent la connexion sur l'hôte déclaré.
 *
 * Lancement : dev/test package=session file=SessionHost
 */
class SessionHostTest extends \Test {

	const HOST_SITE = 'www.dev-ouvretaferme.org';
	const HOST_DECLARED = 'www.dev-circuitscourts.fr';
	const HOST_OTHER = 'www.ferme-exemple.fr';

	private ?string $url = NULL;
	private array $server = [];
	private array $cookie = [];
	private ?string $requestMethod = NULL;
	private array $sessionHosts = [];

	public function setUp(): void {

		$this->url = \Lime::getUrl();
		$this->server = $_SERVER;
		$this->cookie = $_COOKIE;
		$this->requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod')->getValue();
		$this->sessionHosts = new \ReflectionProperty(\Lime::class, 'sessionHosts')->getValue();

		\Lime::setSessionHosts([LIME_ENV => [self::HOST_DECLARED]]);

	}

	public function tearDown(): void {

		\Lime::setUrls([LIME_ENV => $this->url]);
		$_SERVER = $this->server;
		$_COOKIE = $this->cookie;
		SessionLib::delete('user');
		new \ReflectionProperty(\Route::class, 'requestMethod')->setValue(NULL, $this->requestMethod);
		new \ReflectionProperty(\Lime::class, 'sessionHosts')->setValue(NULL, $this->sessionHosts);

	}

	public function testCookiesUnderEachHost(): void {

		foreach(['http', 'https'] as $protocol) {

			\Lime::setUrls([LIME_ENV => $protocol.'://'.self::HOST_SITE]);

			$this->assertEquals('.dev-ouvretaferme.org', SessionLib::getCookieDomain(self::HOST_SITE), $protocol.' : le site pose ses cookies pour ses sous-domaines');
			$this->assertEquals('.dev-ouvretaferme.org', SessionLib::getCookieDomain(self::HOST_OTHER), $protocol.' : un hôte non déclaré garde le domaine du site');
			$this->assertEquals('', SessionLib::getCookieDomain(self::HOST_DECLARED), $protocol.' : un hôte déclaré pose ses cookies pour lui seul');

			$this->assertEquals('autologin', SessionLib::getCookieName('autologin', self::HOST_SITE), $protocol.' : le site garde le nom de ses cookies');
			$this->assertEquals('autologin', SessionLib::getCookieName('autologin', self::HOST_OTHER), $protocol.' : un hôte non déclaré garde le nom de ses cookies');

		}

		\Lime::setUrls([LIME_ENV => 'http://'.self::HOST_SITE]);
		$this->assertEquals('autologin', SessionLib::getCookieName('autologin', self::HOST_DECLARED), 'en http, le navigateur refuserait un __Host- sans Secure');

		\Lime::setUrls([LIME_ENV => 'https://'.self::HOST_SITE]);
		$this->assertEquals('__Host-autologin', SessionLib::getCookieName('autologin', self::HOST_DECLARED), 'en https, un hôte déclaré prend le préfixe __Host-');

	}

	public function testHostIsReadFromTheVirtualHost(): void {

		\Lime::setUrls([LIME_ENV => 'https://'.self::HOST_SITE]);

		$_SERVER['SERVER_NAME'] = self::HOST_DECLARED;
		$_SERVER['HTTP_HOST'] = self::HOST_SITE;

		$this->assertEquals('', SessionLib::getCookieDomain(), 'l\'hôte par défaut est celui du vhost');
		$this->assertEquals('__Host-session'.LIME_ENV, SessionLib::getCookieName('session'.LIME_ENV), 'le nom de la session suit le vhost');
		$this->assertEquals('https://'.self::HOST_DECLARED, \Lime::getHostUrl(), 'l\'adresse de l\'hôte déclaré garde le protocole du site');

		$_SERVER['SERVER_NAME'] = self::HOST_SITE;
		$_SERVER['HTTP_HOST'] = self::HOST_DECLARED;

		$this->assertEquals('.dev-ouvretaferme.org', SessionLib::getCookieDomain(), 'un en-tête Host contraire ne fait pas passer le site pour l\'hôte déclaré');
		$this->assertEquals('https://'.self::HOST_SITE, \Lime::getHostUrl(), 'le site garde son adresse');

		$this->assertEquals('https://'.self::HOST_SITE, \Lime::getHostUrl(self::HOST_OTHER), 'un domaine propre a l\'adresse du site');

		\Lime::setUrls([LIME_ENV => 'http://'.self::HOST_SITE.':8080']);
		$this->assertEquals('http://'.self::HOST_DECLARED.':8080', \Lime::getHostUrl(self::HOST_DECLARED), 'le port du site suit l\'hôte déclaré');

	}

	public function testForeignOriginOnTheDeclaredHost(): void {

		$_SERVER['SERVER_NAME'] = self::HOST_DECLARED;
		$_SERVER['HTTP_HOST'] = self::HOST_DECLARED;

		$this->assertTrue($this->acceptOrigin('GET', 'https://autre.example'), 'une lecture n\'est pas gardée');
		$this->assertTrue($this->acceptOrigin('POST', NULL), 'une origine absente passe tant que la session ne porte aucun compte');

		$this->setAccount();
		$this->assertFalse($this->acceptOrigin('POST', NULL), 'sous un compte, une origine absente sans en-tête de script est refusée');

		$_SERVER['HTTP_X_REQUESTED_WITH'] = 'ajax';
		$this->assertTrue($this->acceptOrigin('POST', NULL), 'sous un compte, une origine absente passe avec l\'en-tête que pose Ajax.Query');
		$this->assertFalse($this->acceptOrigin('POST', 'https://autre.example'), 'l\'en-tête de script n\'excuse pas une origine étrangère');
		unset($_SERVER['HTTP_X_REQUESTED_WITH']);
		SessionLib::delete('user');

		$this->assertTrue($this->acceptOrigin('POST', 'https://'.self::HOST_DECLARED), 'la page de l\'hôte poste chez lui');

		$this->assertFalse($this->acceptOrigin('POST', 'https://autre.example'), 'sans cookie de session, l\'autologin reconnecterait : refusé');
		$this->assertFalse($this->acceptOrigin('POST', 'null'), 'Origin: null compte pour étrangère');
		$this->assertFalse($this->acceptOrigin('POST', 'https://'.self::HOST_SITE), 'un sous-domaine du site est étranger à l\'hôte déclaré');

	}

	public function testForeignOriginElsewhere(): void {

		foreach([self::HOST_SITE, self::HOST_OTHER] as $host) {

			$_SERVER['SERVER_NAME'] = $host;
			$_SERVER['HTTP_HOST'] = $host;

			$_COOKIE = [];
			$this->assertTrue($this->acceptOrigin('POST', 'https://autre.example'), $host.' : sans cookie de session ni autologin, rien à détourner');

			$_COOKIE[SessionLib::getCookieName('autologin', $host)] = 'x.1';
			$this->assertFalse($this->acceptOrigin('POST', 'https://autre.example'), $host.' : avec le seul cookie autologin, qui reconnecterait, une origine étrangère est refusée');
			$this->assertFalse($this->acceptOrigin('POST', 'http://blog.dev-ouvretaferme.org'), $host.' : un sous-domaine du site aussi, que SameSite=Lax laisse envoyer le cookie');
			$this->assertFalse($this->acceptOrigin('POST', NULL), $host.' : avec le cookie autologin, une origine absente sans en-tête de script est refusée');

			$_COOKIE = [];

			$_COOKIE[session_name()] = 'x';
			$this->assertFalse($this->acceptOrigin('POST', 'https://autre.example'), $host.' : avec cookie de session, une origine étrangère est refusée');
			$this->assertFalse($this->acceptOrigin('POST', 'null'), $host.' : Origin: null aussi');
			$this->assertTrue($this->acceptOrigin('POST', NULL), $host.' : une session sans compte passe sans origine, comme celle que garde un client de l\'API');

			$this->setAccount();
			$this->assertFalse($this->acceptOrigin('POST', NULL), $host.' : sous un compte, une origine absente sans en-tête de script est refusée');

			$_SERVER['HTTP_X_REQUESTED_WITH'] = 'ajax';
			$this->assertTrue($this->acceptOrigin('POST', NULL), $host.' : sous un compte, une origine absente passe avec l\'en-tête que pose Ajax.Query');
			unset($_SERVER['HTTP_X_REQUESTED_WITH']);
			SessionLib::delete('user');

			$_COOKIE = [];
			$this->assertTrue($this->acceptOrigin('POST', NULL), $host.' : sans cookie, une origine absente n\'a rien à détourner');

		}

	}

	/**
	 * Le compte que porte une session connectée, tel que `SessionLib::hasAccount()` le lit.
	 */
	private function setAccount(): void {
		SessionLib::set('user', 1);
	}

	/**
	 * `checkOrigin()`, privée, ne se joue que sous `session_start()`, absent en ligne de commande : elle est appelée
	 * seule, la méthode et l'origine posées comme le serveur les poserait.
	 */
	private function acceptOrigin(string $method, ?string $origin): bool {

		new \ReflectionProperty(\Route::class, 'requestMethod')->setValue(NULL, $method);

		if($origin === NULL) {
			unset($_SERVER['HTTP_ORIGIN']);
		} else {
			$_SERVER['HTTP_ORIGIN'] = $origin;
		}

		try {
			new \ReflectionMethod(SessionLib::class, 'checkOrigin')->invoke(NULL);
			return TRUE;
		} catch(\NotAllowedAction) {
			return FALSE;
		}

	}

}
?>
