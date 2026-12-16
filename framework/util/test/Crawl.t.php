<?php
namespace util;

/**
 * La lecture bornée d'un site tiers (util\CrawlLib) sans réseau : les adresses se contrôlent sur des IP
 * écrites en clair, que resolve() juge sans interroger le DNS, et le `robots.txt` arrive par une lecture
 * simulée. CurlLib reste fermé, en filet, pour qu'une lecture oubliée échoue au lieu de joindre un site.
 *
 * Lancement : dev/test package=util file=Crawl
 */
class CrawlTest extends \Test {

	const HOST = 'https://93.184.215.14';
	const AGENT = 'Ouvretaferme-test (+contact@ouvretaferme.org)';

	// Chaque méthode ferme CurlLib, tearDown() le rouvrant après chacune.
	public function setUp(): void {
		CurlLib::setLocked(TRUE);
	}

	public function tearDown(): void {

		parent::tearDown();

		CurlLib::setLocked(FALSE);

	}

	public function testResolve(): void {

		foreach(['127.0.0.1', '169.254.169.254', '0.0.0.0', '100.64.0.1', '100.127.255.255', '10.1.2.3', '192.168.0.1', '172.16.0.1', '224.0.0.1', '198.18.0.1'] as $ip) {
			$this->assertFalse(CrawlLib::isPublic($ip), $ip);
		}

		$this->assertTrue(CrawlLib::isPublic('93.184.215.14'));
		$this->assertTrue(CrawlLib::isPublic('100.128.0.1'), 'hors du partage d\'adresses des opérateurs');

		$this->assertEquals('93.184.215.14', CrawlLib::resolve(self::HOST.'/page')['ip']);

		foreach(['http://[::1]/', 'http://user:pass@93.184.215.14/', 'ftp://93.184.215.14/', self::HOST.':8080/', 'http://2130706433/', 'http://0/', 'javascript:alert(1)'] as $url) {
			$this->assertEquals(NULL, CrawlLib::resolve($url)['ip'], $url);
		}

	}

	/**
	 * L'adresse se lit comme curl la lit (RFC 3986) : une adresse que parse_url() découpait autrement que
	 * curl est refusée, jamais jugée sur un autre hôte que celui que curl joindrait.
	 */
	public function testResolveReadsLikeCurl(): void {

		$this->assertEquals('93.184.215.14', CrawlLib::resolve(self::HOST.':0443/page')['ip'], 'le port écrit avec un zéro devant');
		$this->assertEquals('93.184.215.14', CrawlLib::resolve(self::HOST.':/page')['ip'], 'le port vide, celui du schéma');
		$this->assertEquals('93.184.215.14', CrawlLib::resolve('HTTPS://93.184.215.14/page')['ip'], 'le schéma en capitales');
		$this->assertEquals('93.184.215.14', CrawlLib::resolve(self::HOST.'/aides/région?nom=a b')['ip'], 'un chemin non ASCII');

		$refused = [
			'barre inverse avant l\'identifiant' => 'https://93.184.215.15\\@93.184.215.14/',
			'identifiant vide' => 'https://@93.184.215.14/',
			'hôte encodé' => 'https://93.184.215.14%2e/',
			'octet nul encodé' => 'https://93.184.215.14%00.test/',
			'hôte absent' => 'https:/93.184.215.14/',
			'hôte vide' => 'https:///93.184.215.14/',
			'port hors bornes' => self::HOST.':65536/',
			'espace dans l\'hôte' => 'https://93.184.215 .14/',
			'hôte non ASCII' => 'https://bücher.test/',
		];

		foreach($refused as $case => $url) {
			$this->assertEquals(NULL, CrawlLib::resolve($url)['ip'], $case);
		}

	}

	/**
	 * Ce qu'une adresse montre d'elle : l'hôte et le chemin encodé, jamais les identifiants, la requête
	 * ni le fragment, qui peuvent porter un secret.
	 */
	public function testGetHostAndPath(): void {

		$this->assertEquals(['host' => 'www.exemple.fr', 'path' => '/webhook/r%C3%A9ception'], CrawlLib::getHostAndPath('https://WWW.exemple.fr/webhook/réception?jeton=abc#suite'), 'l\'hôte en minuscules, le chemin encodé, sans la requête ni le fragment');
		$this->assertEquals(['host' => '93.184.215.14', 'path' => '/'], CrawlLib::getHostAndPath('https://jean:secret@93.184.215.14/'), 'sans les identifiants');
		$this->assertEquals(['host' => 'www.exemple.fr', 'path' => ''], CrawlLib::getHostAndPath('https://www.exemple.fr'), 'un chemin vide');

		$this->assertEquals(NULL, CrawlLib::getHostAndPath('https://93.184.215.15\\@93.184.215.14/'), 'une barre inverse avant l\'identifiant');
		$this->assertEquals(NULL, CrawlLib::getHostAndPath('https:///93.184.215.14/'), 'une adresse qui ne mène à aucun hôte');

	}

	public function testAbsoluteUrl(): void {

		$this->assertEquals(self::HOST.'/a/c', CrawlLib::getAbsoluteUrl('c', self::HOST.'/a/b'));
		$this->assertEquals(self::HOST.'/c', CrawlLib::getAbsoluteUrl('/c', self::HOST.'/a/b'));
		$this->assertEquals('https://93.184.215.15/c', CrawlLib::getAbsoluteUrl('//93.184.215.15/c', self::HOST.'/a/b'));
		$this->assertEquals(NULL, CrawlLib::getAbsoluteUrl('data:text/html,x', self::HOST.'/a/b'));
		$this->assertEquals(NULL, CrawlLib::getAbsoluteUrl("/a\nb", self::HOST.'/a/b'));

		$this->assertEquals(self::HOST.'/a/c', CrawlLib::getAbsoluteUrl('../c', self::HOST.'/a/b/d'), 'un segment remonté');
		$this->assertEquals(self::HOST.'/a/b?q=1', CrawlLib::getAbsoluteUrl('?q=1', self::HOST.'/a/b'), 'la requête seule');
		$this->assertEquals(self::HOST.'/aides/r%C3%A9gion', CrawlLib::getAbsoluteUrl('/aides/région', self::HOST.'/a/b'), 'un chemin non ASCII s\'encode');
		$this->assertEquals(self::HOST.'/a%20b', CrawlLib::getAbsoluteUrl('/a b', self::HOST.'/a/b'), 'une espace s\'encode');
		$this->assertEquals('HTTP://93.184.215.15/c', CrawlLib::getAbsoluteUrl('HTTP://93.184.215.15/c', self::HOST.'/a/b'), 'le schéma en capitales, rendu tel qu\'il est écrit');
		$this->assertEquals(NULL, CrawlLib::getAbsoluteUrl('JavaScript:alert(1)', self::HOST.'/a/b'));
		$this->assertEquals(NULL, CrawlLib::getAbsoluteUrl('\\\\93.184.215.15/c', self::HOST.'/a/b'), 'une barre inverse');
		$this->assertEquals(NULL, CrawlLib::getAbsoluteUrl('https://bücher.test/', self::HOST.'/a/b'), 'un hôte non ASCII');
		$this->assertEquals(NULL, CrawlLib::getAbsoluteUrl('/c', 'https:///a/b'), 'une page sans hôte');

	}

	/** Le groupe qui nomme l'agent passe avant le groupe `*`, et la règle la plus longue l'emporte. */
	public function testParseRobots(): void {

		$content = "User-agent: *\nDisallow: /prive\n\nUser-agent: ouvretaferme-test\nDisallow: /dossier\nAllow: /dossier/public";

		$this->assertFalse(CrawlLib::acceptPath(CrawlLib::parseRobots($content, self::AGENT)['rules'], '/dossier/archive'), 'le groupe de l\'agent');
		$this->assertTrue(CrawlLib::acceptPath(CrawlLib::parseRobots($content, self::AGENT)['rules'], '/dossier/public/page'), 'la règle la plus longue');
		$this->assertTrue(CrawlLib::acceptPath(CrawlLib::parseRobots($content, self::AGENT)['rules'], '/prive'), 'le groupe `*` ne vaut plus quand un groupe nomme l\'agent');
		$this->assertFalse(CrawlLib::acceptPath(CrawlLib::parseRobots($content, 'Ouvretaferme-veille (+contact@ouvretaferme.org)')['rules'], '/prive'), 'un autre agent lit le groupe `*`');

		$this->assertTrue(CrawlLib::acceptPath(CrawlLib::parseRobots("User-agent: *\nDisallow: /*.pdf$", self::AGENT)['rules'], '/a.pdf?x=1'));
		$this->assertFalse(CrawlLib::acceptPath(CrawlLib::parseRobots("User-agent: *\nDisallow: /*.pdf$", self::AGENT)['rules'], '/a.pdf'));
		$this->assertFalse(CrawlLib::acceptPath(CrawlLib::parseRobots('User-agent: *'."\n".'Disallow: /prix$x', self::AGENT)['rules'], '/prix$x/page'), 'un `$` au milieu d\'un motif se lit tel quel');

		$this->assertTrue(CrawlLib::acceptPath(CrawlLib::parseRobots("User-agent: *\nAllow: /a\nDisallow: /a", self::AGENT)['rules'], '/a/page'), 'Allow à longueur égale');
		$this->assertTrue(CrawlLib::acceptPath(CrawlLib::parseRobots("User-agent: *\nAllow: /dossier/public\nDisallow: /dossier", self::AGENT)['rules'], '/dossier/public/page'), 'la règle la plus longue, quel que soit l\'ordre');

	}

	/**
	 * Le `robots.txt` réel d'aides-territoires (lu le 2026-11-03) : chaque groupe s'achève sur un
	 * `Crawl-delay` avant le `User-agent` suivant. Le groupe `*` ne demande qu'un délai, et l'interdiction
	 * faite à SemrushBot ne vaut que pour lui.
	 */
	public function testParseRobotsCrawlDelay(): void {

		$content = file_get_contents(__DIR__.'/fixture/robots-aides-territoires.txt');

		$this->assertEquals(['rules' => [], 'delay' => 30], CrawlLib::parseRobots($content, self::AGENT), 'le groupe `*`');
		$this->assertTrue(CrawlLib::acceptPath(CrawlLib::parseRobots($content, self::AGENT)['rules'], '/aides/'));
		$this->assertFalse(CrawlLib::acceptPath(CrawlLib::parseRobots($content, 'SemrushBot/7')['rules'], '/aides/'), 'le groupe qui nomme SemrushBot');
		$this->assertEquals(5, CrawlLib::parseRobots($content, 'Googlebot/2.1 (+http://www.google.com/bot.html)')['delay'], 'le groupe qui nomme Googlebot');

		$this->assertEquals(
			['rules' => [[FALSE, '/b']], 'delay' => 0],
			CrawlLib::parseRobots("User-agent: autre\nCrawl-delay: 10\nUser-agent: ouvretaferme-test\nDisallow: /b", self::AGENT),
			'un `Crawl-delay` entre deux `User-agent` clôt la liste des agents, et le second ouvre un groupe qui ne prend pas le délai du premier'
		);

		$content = "User-agent: ouvretaferme-test\nCrawl-delay: 2.5\nSitemap: https://93.184.215.14/plan.xml\nRequest-rate: 1/5\nDisallow: /prive\n\nUser-agent: *\nDisallow: /";

		$this->assertEquals(['rules' => [[FALSE, '/prive']], 'delay' => 3], CrawlLib::parseRobots($content, self::AGENT), 'une règle qui suit un `Crawl-delay` ou une ligne inconnue reste au groupe de l\'agent, et le délai s\'arrondit à la seconde supérieure');
		$this->assertTrue(CrawlLib::acceptPath(CrawlLib::parseRobots($content, self::AGENT)['rules'], '/public'));

		$this->assertEquals(
			['rules' => [[FALSE, '/a'], [FALSE, '/b']], 'delay' => 4],
			CrawlLib::parseRobots("User-agent: ouvretaferme-test\nDisallow: /a\nCrawl-delay: 4\n\nUser-agent: *\nDisallow: /\n\nUser-agent: OUVRETAFERME-TEST\nDisallow: /b\nCrawl-delay: 1", self::AGENT),
			'deux groupes qui nomment l\'agent n\'en font qu\'un, avec le plus long délai'
		);

		$this->assertEquals(CrawlLib::ROBOTS_NONE, CrawlLib::parseRobots("User-agent: autre\nDisallow: /", self::AGENT), 'aucun groupe ne vise l\'agent');
		$this->assertEquals(0, CrawlLib::parseRobots("User-agent: *\nCrawl-delay: lent", self::AGENT)['delay'], 'un délai qui n\'est pas un nombre');
		$this->assertEquals(CrawlLib::ROBOTS_DELAY_MAX, CrawlLib::parseRobots("User-agent: *\nCrawl-delay: 99999999999999999999", self::AGENT)['delay'], 'un délai qui ne tient pas dans un entier se borne au lieu de tomber à 0');

		$content = str_repeat("User-agent: autre\n", 6000).str_repeat("Disallow: /prive\n", 6000)."\nUser-agent: *\nDisallow: /a";

		$this->assertEquals(['rules' => [[FALSE, '/a']], 'delay' => 0], CrawlLib::parseRobots($content, self::AGENT), 'les groupes des autres robots ne se gardent pas');

		$content = "User-agent: *\nDisallow: /a\n".str_repeat('#', CrawlLib::ROBOTS_SIZE)."\nDisallow: /b";

		$this->assertEquals([[FALSE, '/a']], CrawlLib::parseRobots($content, self::AGENT)['rules'], 'une règle au-delà de ROBOTS_SIZE ne se lit pas');

		// La borne tombe au milieu de chaque dernière ligne : `Allow: /p` et `Crawl-delay: 3` ne doivent pas se lire.
		foreach(["Allow: /prive-public" => 9, "Crawl-delay: 30" => 14] as $line => $kept) {

			$head = "User-agent: *\nDisallow: /\n";
			$content = $head.str_repeat('#', CrawlLib::ROBOTS_SIZE - strlen($head) - $kept - 1)."\n".$line;

			$this->assertEquals(['rules' => [[FALSE, '/']], 'delay' => 0], CrawlLib::parseRobots($content, self::AGENT), 'la ligne coupée par la borne se jette ('.$line.')');

		}

		$head = "User-agent: *\nDisallow: /\n";
		$content = $head.str_repeat('#', CrawlLib::ROBOTS_SIZE - strlen($head) - strlen('Crawl-delay: 30') - 1)."\nCrawl-delay: 30\nDisallow: /b";

		$this->assertEquals(30, CrawlLib::parseRobots($content, self::AGENT)['delay'], 'une ligne qui finit sur la borne reste entière');

	}

	/** Le délai d'une origine se lit une fois son `robots.txt` lu, et vaut 0 avant. */
	public function testGetDelay(): void {

		$robots = [];

		$this->assertEquals(0, CrawlLib::getDelay(self::HOST.'/page', $robots));

		CrawlLib::acceptRobots(self::HOST.'/page', self::AGENT, fn(string $url, string $ip) => ['error' => NULL, 'code' => 200, 'body' => "User-agent: *\nCrawl-delay: 30", 'contentType' => 'text/plain', 'location' => NULL], $robots);

		$this->assertEquals(30, CrawlLib::getDelay(self::HOST.'/autre?id=1', $robots));
		$this->assertEquals(0, CrawlLib::getDelay('http://93.184.215.14/page', $robots), 'une autre origine');

	}

	/** Le `robots.txt` se lit une fois par hôte et par passe, et son absence n'interdit rien. */
	public function testAcceptRobots(): void {

		$read = [];

		$request = function(string $url, string $ip) use(&$read): array {

			$read[] = $url;

			return ['error' => NULL, 'code' => 200, 'body' => "User-agent: *\nDisallow: /prive", 'contentType' => 'text/plain', 'location' => NULL];

		};

		$robots = [];

		$this->assertFalse(CrawlLib::acceptRobots(self::HOST.'/prive/page', self::AGENT, $request, $robots));
		$this->assertTrue(CrawlLib::acceptRobots(self::HOST.'/public?id=1', self::AGENT, $request, $robots));
		$this->assertEquals([self::HOST.'/robots.txt'], $read, 'une lecture pour l\'hôte');
		$this->assertFalse(CrawlLib::acceptRobots('HTTPS://93.184.215.14/prive', self::AGENT, $request, $robots), 'la même origine en capitales');
		$this->assertEquals([self::HOST.'/robots.txt'], $read, 'une seule lecture pour l\'origine en capitales');

		$robots = [];
		$accented = fn(string $url, string $ip) => ['error' => NULL, 'code' => 200, 'body' => "User-agent: *\nDisallow: /r%C3%A9gion", 'contentType' => 'text/plain', 'location' => NULL];

		$this->assertFalse(CrawlLib::acceptRobots(self::HOST.'/région/page', self::AGENT, $accented, $robots), 'la règle se compare au chemin encodé');

		$robots = [];
		$tilde = fn(string $url, string $ip) => ['error' => NULL, 'code' => 200, 'body' => "User-agent: *\nDisallow: /%7Eprive", 'contentType' => 'text/plain', 'location' => NULL];

		$this->assertFalse(CrawlLib::acceptRobots(self::HOST.'/%7Eprive/page', self::AGENT, $tilde, $robots), 'un caractère encodé que la RFC 3986 décoderait reste encodé');
		$this->assertFalse(CrawlLib::acceptRobots(self::HOST.'\\@93.184.215.15/', self::AGENT, $accented, $robots), 'une adresse illisible n\'est pas acceptée');

		$robots = [];

		$this->assertTrue(CrawlLib::acceptRobots(self::HOST.'/prive/page', self::AGENT, fn(string $url, string $ip) => ['error' => NULL, 'code' => 404, 'body' => '', 'contentType' => NULL, 'location' => NULL], $robots), 'un robots.txt absent n\'interdit rien');

	}

	/**
	 * La lecture refuse une IP privée avant toute connexion, quelle que soit l'adresse : CurlLib, fermé,
	 * lèverait sinon son refus (code 0), qui ne se voit que pour l'IP publique.
	 */
	public function testRequestRefusesPrivateIp(): void {

		$request = CrawlLib::getRequest(self::AGENT);

		foreach(['127.0.0.1', '10.1.2.3', '169.254.169.254', '100.64.0.1'] as $ip) {
			$this->assertEquals(CURLE_COULDNT_CONNECT, $request(self::HOST.'/page', $ip)['error'], $ip);
		}

		$this->assertEquals(0, $request(self::HOST.'/page', '93.184.215.14')['error'], 'une IP publique va jusqu\'à CurlLib');

	}

	/** Le corps se borne à SIZE octets tels que l'écrivain les reçoit, donc décompressés. */
	public function testWriterStopsAboveSize(): void {

		$body = '';
		$isTooLarge = FALSE;

		$writer = CrawlLib::getWriter($body, $isTooLarge);

		$chunk = str_repeat('a', CrawlLib::SIZE - 1);

		$this->assertEquals(strlen($chunk), $writer(NULL, $chunk));
		$this->assertEquals(1, $writer(NULL, 'b'), 'SIZE octets passent');
		$this->assertEquals(0, $writer(NULL, 'c'), 'l\'octet de trop coupe la lecture');
		$this->assertTrue($isTooLarge);
		$this->assertEquals(CrawlLib::SIZE, strlen($body));

	}

	/** La borne se passe à l'écrivain : sans elle, SIZE, et un dépassement garde ce qui tenait encore. */
	public function testWriterStopsAboveGivenSize(): void {

		$body = '';
		$isTooLarge = FALSE;

		$writer = CrawlLib::getWriter($body, $isTooLarge, 8);

		$this->assertEquals(5, $writer(NULL, 'abcde'));
		$this->assertFalse($isTooLarge);
		$this->assertEquals(0, $writer(NULL, 'fghij'));
		$this->assertTrue($isTooLarge);
		$this->assertEquals('abcdefgh', $body);

	}

	/** L'écrivain ne tient que si CURLOPT_RETURNTRANSFER le précède, CurlLib ajoutant ses défauts après. */
	public function testOptionsKeepWriter(): void {

		$options = CrawlLib::getOptions('example.org:443:93.184.215.14', self::AGENT, TRUE, fn($curl, string $chunk) => strlen($chunk));
		$options += [CURLOPT_RETURNTRANSFER => TRUE];

		$keys = array_keys($options);

		$this->assertTrue(array_search(CURLOPT_RETURNTRANSFER, $keys, TRUE) < array_search(CURLOPT_WRITEFUNCTION, $keys, TRUE));
		$this->assertEquals('', $options[CURLOPT_ENCODING]);
		$this->assertFalse(array_key_exists(CURLOPT_ENCODING, CrawlLib::getOptions('example.org:443:93.184.215.14', self::AGENT, FALSE, fn($curl, string $chunk) => strlen($chunk))), 'la veille ne demande pas de décompression');

	}

}
?>
