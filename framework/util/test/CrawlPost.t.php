<?php
namespace util;

/**
 * L'envoi d'un message à une adresse tierce (util\CrawlLib::getPostRequest()) sans réseau : les adresses
 * sont des IP écrites en clair, que resolve() juge sans interroger le DNS, et CurlLib reste fermé, en
 * filet. Un envoi que rien ne retient va jusqu'à CurlLib, dont le refus se lit au code 0 ; un envoi retenu
 * par une garde rend CURLE_COULDNT_CONNECT sans l'atteindre.
 *
 * Lancement : dev/test package=util file=CrawlPost
 */
class CrawlPostTest extends \Test {

	const IP = '93.184.215.14';
	const IP_OTHER = '93.184.215.15';
	const URL = 'https://93.184.215.14/hook';
	const AGENT = 'Ouvretaferme-test (+contact@ouvretaferme.org)';

	private ?string $host;

	// L'hôte du produit se lit avant la première écriture : tearDown() le remet même quand le cas lève.
	public function setUp(): void {

		$this->host = \Lime::getHost();

		CurlLib::setLocked(TRUE);

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->setHost($this->host);

		CurlLib::setLocked(FALSE);

	}

	public function testResolveOutsideKeepsHttpsOn443(): void {

		$this->assertEquals(self::IP, CrawlLib::resolveOutside(self::URL, [])['ip']);
		$this->assertEquals(self::IP, CrawlLib::resolveOutside('https://93.184.215.14:443/hook', [])['ip'], 'le port 443 écrit');
		$this->assertEquals(self::IP, CrawlLib::resolveOutside('HTTPS://93.184.215.14/hook', [])['ip']);

		$this->assertEquals(self::IP, CrawlLib::resolveOutside('https://93.184.215.14:0443/hook', [])['ip'], 'le port 443 écrit avec un zéro devant');
		$this->assertEquals(self::IP, CrawlLib::resolveOutside('https://93.184.215.14/hooks/région', [])['ip'], 'un chemin non ASCII');

		foreach(['https://93.184.215.14:65979/hook', 'https://93.184.215.15\\@93.184.215.14/hook', 'http://93.184.215.14/hook', 'https://93.184.215.14:8443/hook', 'https://93.184.215.14:80/hook', 'http://93.184.215.14:443/hook', 'https://10.1.2.3/hook', 'https://user:pass@93.184.215.14/hook', 'https://[::1]/hook', '//93.184.215.14/hook', 'hook', 'https://hook%2etest/hook', 'https:///hook'] as $url) {
			$this->assertEquals(['ip' => NULL, 'unknown' => FALSE], CrawlLib::resolveOutside($url, []), $url);
		}

	}

	public function testResolveOutsideRefusesTheMachine(): void {

		$this->assertEquals(['ip' => NULL, 'unknown' => FALSE], CrawlLib::resolveOutside(self::URL, ['192.168.1.2', self::IP]));
		$this->assertEquals(self::IP, CrawlLib::resolveOutside(self::URL, ['192.168.1.2', self::IP_OTHER])['ip'], 'une autre adresse que celles de la machine');

	}

	/**
	 * Sans liste passée, les adresses de la machine se lisent d'elles-mêmes. Les IPv4 d'un poste de
	 * développement sont privées, donc refusées par isPublic() avant cette garde : l'hôte du produit se pose
	 * sur une IP publique écrite, que gethostbynamel() rend sans rien demander au DNS. Il s'écrit par
	 * réflexion, Lime::setUrls() refusant une IP à la place d'un nom.
	 */
	public function testMachineIsReadWithoutAList(): void {

		$this->setHost(self::IP);

		$ipsMachine = CrawlLib::getIpsMachine();

		$this->assertTrue(in_array(self::IP, $ipsMachine, TRUE), 'l\'hôte du produit');

		foreach(CrawlLib::getIpsInterfaces(net_get_interfaces()) as $ip) {
			$this->assertTrue(in_array($ip, $ipsMachine, TRUE), 'interface '.$ip);
		}

		$this->assertTrue(in_array('127.0.0.1', $ipsMachine, TRUE), 'la boucle locale est une interface');

		$this->assertEquals(['ip' => NULL, 'unknown' => FALSE], CrawlLib::resolveOutside(self::URL), 'l\'adresse résout vers l\'hôte du produit');
		$this->assertEquals(self::IP_OTHER, CrawlLib::resolveOutside('https://93.184.215.15/hook')['ip']);

		$request = CrawlLib::getPostRequest(self::AGENT);

		$this->assertEquals(CURLE_COULDNT_CONNECT, $request(self::URL, self::IP, [], '{}')['error'], 'retenu avant CurlLib');
		$this->assertEquals(0, $request('https://93.184.215.15/hook', self::IP_OTHER, [], '{}')['error'], 'une autre adresse va jusqu\'à CurlLib');

		$this->setHost(self::IP_OTHER);

		$this->assertEquals(CURLE_COULDNT_CONNECT, $request(self::URL, self::IP, [], '{}')['error'], 'la liste se lit à la création de la requête, pas à chaque envoi');

	}

	/**
	 * Une liste illisible lève au lieu de valoir liste vide. L'hôte absent se pose à NULL, ce que Lime rend
	 * avant setUrls() : un nom qui ne se résout pas demanderait le DNS, que ce test n'interroge pas.
	 */
	public function testUnreadableMachineThrows(): void {

		$this->setHost(NULL);

		try {
			CrawlLib::getIpsMachine();
			$this->assertFail('un hôte du produit sans IP ne vaut pas liste lue');
		} catch(\Exception $e) {
			$this->assertPass();
		}

		try {
			CrawlLib::resolveOutside(self::URL);
			$this->assertFail('le refus ne se rend pas sur une liste illisible');
		} catch(\Exception $e) {
			$this->assertPass();
		}

		try {
			CrawlLib::getPostRequest(self::AGENT);
			$this->assertFail('aucune requête ne se crée sur une liste illisible');
		} catch(\Exception $e) {
			$this->assertPass();
		}

		try {
			CrawlLib::getIpsInterfaces(FALSE);
			$this->assertFail('net_get_interfaces() qui rend FALSE ne vaut pas aucune interface');
		} catch(\Exception $e) {
			$this->assertPass();
		}

	}

	public function testInterfacesKeepIpv4(): void {

		$interfaces = [
			'lo' => ['unicast' => [['flags' => 1, 'family' => 17], ['flags' => 1, 'family' => 2, 'address' => '127.0.0.1'], ['flags' => 1, 'family' => 10, 'address' => '::1']]],
			'eth0' => ['unicast' => [['family' => 2, 'address' => '203.0.113.7'], ['family' => 2, 'address' => '127.0.0.1']]],
			'tun0' => ['up' => FALSE],
		];

		$this->assertEquals(['127.0.0.1', '203.0.113.7'], CrawlLib::getIpsInterfaces($interfaces));
		$this->assertEquals([], CrawlLib::getIpsInterfaces([]), 'aucune interface n\'est pas une liste illisible');

	}

	public function testPostOptionsJudgeTheIp(): void {

		$writer = fn($curl, string $chunk) => strlen($chunk);

		foreach(['127.0.0.1', '10.1.2.3', '169.254.169.254', '100.64.0.1'] as $ip) {
			$this->assertEquals(NULL, CrawlLib::getPostOptions('example.org', $ip, [], self::AGENT, [], '{}', $writer), $ip);
		}

		$this->assertEquals(NULL, CrawlLib::getPostOptions('example.org', self::IP, [self::IP], self::AGENT, [], '{}', $writer), 'une adresse de la machine');
		$this->assertTrue(is_array(CrawlLib::getPostOptions('example.org', self::IP, [self::IP_OTHER], self::AGENT, [], '{}', $writer)));

		foreach(['example.org:443:127.0.0.1', 'hook%2etest', 'Example.org', '', 'a b', "example.org\n", '[::1]', '2130706433', '0x7f000001', '127.1', '0177.0.0.1', '93.184.215.14.', 'example.0x10', 'example.42'] as $host) {
			$this->assertEquals(NULL, CrawlLib::getPostOptions($host, self::IP, [], self::AGENT, [], '{}', $writer), 'hôte '.$host);
		}

		$this->assertEquals([self::IP.':443:'.self::IP], CrawlLib::getPostOptions(self::IP, self::IP, [], self::AGENT, [], '{}', $writer)[CURLOPT_RESOLVE], 'une IPv4 écrite à la façon ordinaire');
		$this->assertTrue(is_array(CrawlLib::getPostOptions('a1.example-2.org', self::IP, [], self::AGENT, [], '{}', $writer)));
		$this->assertEquals(['example.org.:443:'.self::IP], CrawlLib::getPostOptions('example.org.', self::IP, [], self::AGENT, [], '{}', $writer)[CURLOPT_RESOLVE], 'l\'épingle s\'écrit de l\'IP jugée');

		foreach([['webhook-id' => "msg\r\nx-autre: 1"], ['webhook-id' => "msg\nx-autre: 1"], ["webhook-id\r\nx-autre" => 'msg']] as $headers) {
			$this->assertEquals(NULL, CrawlLib::getPostOptions('example.org', self::IP, [], self::AGENT, $headers, '{}', $writer), 'un en-tête ne porte pas de saut de ligne');
		}

	}

	public function testPostOptions(): void {

		$writer = fn($curl, string $chunk) => strlen($chunk);

		$options = CrawlLib::getPostOptions('example.org', self::IP, [], self::AGENT, ['content-type' => 'application/json', 'webhook-id' => 'msg_1'], '{"a":1}', $writer);

		$this->assertEquals(['example.org:443:'.self::IP], $options[CURLOPT_RESOLVE]);
		$this->assertEquals(CURL_IPRESOLVE_V4, $options[CURLOPT_IPRESOLVE]);
		$this->assertEquals('', $options[CURLOPT_PROXY]);
		$this->assertEquals(FALSE, $options[CURLOPT_FOLLOWLOCATION]);
		$this->assertEquals('https', $options[CURLOPT_PROTOCOLS_STR]);
		$this->assertEquals(3, $options[CURLOPT_CONNECTTIMEOUT]);
		$this->assertEquals(10, $options[CURLOPT_TIMEOUT]);
		$this->assertEquals(TRUE, $options[CURLOPT_POST]);
		$this->assertEquals('{"a":1}', $options[CURLOPT_POSTFIELDS]);
		$this->assertEquals(['content-type: application/json', 'webhook-id: msg_1'], $options[CURLOPT_HTTPHEADER]);
		$this->assertEquals(self::AGENT, $options[CURLOPT_USERAGENT]);
		$this->assertFalse(array_key_exists(CURLOPT_MAXFILESIZE, $options), 'une réponse longue se coupe à l\'écrivain, elle ne fait pas échouer l\'envoi');
		$this->assertFalse(array_key_exists(CURLOPT_ENCODING, $options));

		$keys = array_keys($options);

		$this->assertTrue($options[CURLOPT_WRITEFUNCTION] === $writer);
		$this->assertTrue(array_search(CURLOPT_RETURNTRANSFER, $keys, TRUE) < array_search(CURLOPT_WRITEFUNCTION, $keys, TRUE), 'CURLOPT_RETURNTRANSFER posé après l\'écrivain le remplacerait');

		$prerequisite = $options[CURLOPT_PREREQFUNCTION];

		$this->assertEquals(CURL_PREREQFUNC_OK, $prerequisite(NULL, self::IP, '192.168.1.2', 443, 51000), 'l\'IP épinglée, sur 443');
		$this->assertEquals(CURL_PREREQFUNC_ABORT, $prerequisite(NULL, self::IP_OTHER, '192.168.1.2', 443, 51000), 'une autre IP que l\'épingle');
		$this->assertEquals(CURL_PREREQFUNC_ABORT, $prerequisite(NULL, '127.0.0.1', '127.0.0.1', 443, 51000));
		$this->assertEquals(CURL_PREREQFUNC_ABORT, $prerequisite(NULL, self::IP, '192.168.1.2', 8443, 51000), 'un autre port');

	}

	public function testPostResponse(): void {

		$infos = ['httpCode' => 204, 'primaryIp' => self::IP];

		$this->assertEquals(['error' => NULL, 'code' => 204, 'body' => 'ok'], CrawlLib::getPostResponse($infos, 'ok', NULL, self::IP));

		$this->assertTrue(CrawlLib::isPinned($infos, self::IP));
		$this->assertFalse(CrawlLib::isPinned($infos, self::IP_OTHER));
		$this->assertEquals(['error' => CURLE_COULDNT_CONNECT, 'code' => 0, 'body' => ''], CrawlLib::getPostResponse($infos, 'ok', NULL, self::IP_OTHER), 'l\'IP jointe n\'est pas l\'épingle');

		$this->assertEquals(['error' => CURLE_OPERATION_TIMEOUTED, 'code' => 0, 'body' => ''], CrawlLib::getPostResponse(['httpCode' => 0, 'primaryIp' => self::IP], '', CURLE_OPERATION_TIMEOUTED, self::IP));
		$this->assertEquals(['error' => 0, 'code' => 0, 'body' => ''], CrawlLib::getPostResponse(NULL, '', 0, self::IP), 'CurlLib fermé');

		$head = str_repeat('a', CrawlLib::POST_SIZE);

		$this->assertEquals(['error' => NULL, 'code' => 200, 'body' => $head], CrawlLib::getPostResponse(['httpCode' => 200, 'primaryIp' => self::IP], $head, CURLE_WRITE_ERROR, self::IP), 'une réponse coupée à POST_SIZE garde son code');
		$this->assertEquals(CURLE_COULDNT_CONNECT, CrawlLib::getPostResponse(['httpCode' => 200, 'primaryIp' => self::IP_OTHER], $head, CURLE_WRITE_ERROR, self::IP)['error'], 'coupée ou non, l\'IP jointe se compare');
		$this->assertEquals(CURLE_WRITE_ERROR, CrawlLib::getPostResponse(['httpCode' => 200, 'primaryIp' => self::IP], 'court', CURLE_WRITE_ERROR, self::IP)['error'], 'une écriture en échec sans coupure reste un échec');

	}

	public function testWriterKeepsTheHead(): void {

		$body = '';
		$isTooLarge = FALSE;

		$writer = CrawlLib::getWriter($body, $isTooLarge, CrawlLib::POST_SIZE);

		$this->assertEquals(4000, $writer(NULL, str_repeat('a', 4000)));
		$this->assertFalse($isTooLarge);
		$this->assertEquals(0, $writer(NULL, str_repeat('b', 200)), 'la borne coupe la lecture');
		$this->assertTrue($isTooLarge);
		$this->assertEquals(str_repeat('a', 4000).str_repeat('b', 96), $body, 'ce qui tient encore est gardé');

	}

	public function testPostRequest(): void {

		$request = CrawlLib::getPostRequest(self::AGENT, [self::IP_OTHER]);

		$this->assertEquals(['error' => 0, 'code' => 0, 'body' => ''], $request(self::URL, self::IP, ['webhook-id' => 'msg_1'], '{}'), 'une IP publique hors de la machine va jusqu\'à CurlLib');

		$refused = [
			'http' => ['http://93.184.215.14/hook', self::IP],
			'port 8443' => ['https://93.184.215.14:8443/hook', self::IP],
			'IP privée' => [self::URL, '10.1.2.3'],
			'boucle locale' => [self::URL, '127.0.0.1'],
			'adresse de la machine' => ['https://93.184.215.15/hook', self::IP_OTHER],
			'identifiants' => ['https://user:pass@93.184.215.14/hook', self::IP],
			'hôte encodé' => ['https://hook%2etest/hook', self::IP],
			'adresse illisible' => ['https:///hook', self::IP],
			'hôte en entier' => ['https://2130706433/hook', self::IP],
			'hôte en IPv4 abrégée' => ['https://127.1/hook', self::IP],
			'hôte en hexadécimal' => ['https://0x7f000001/hook', self::IP],
			'hôte en octal' => ['https://0177.0.0.1/hook', self::IP],
			'barre inverse avant l\'identifiant' => ['https://93.184.215.15\\@93.184.215.14/hook', self::IP],
			'identifiant vide' => ['https://@93.184.215.14/hook', self::IP],
			'octet nul encodé' => ['https://hook%00.test/hook', self::IP],
			'hôte absent' => ['https:/93.184.215.14/hook', self::IP],
		];

		foreach($refused as $case => [$url, $ip]) {
			$this->assertEquals(['error' => CURLE_COULDNT_CONNECT, 'code' => 0, 'body' => ''], $request($url, $ip, [], '{}'), $case);
		}

		$this->assertEquals(CURLE_COULDNT_CONNECT, $request(self::URL, self::IP, ['webhook-id' => "msg\r\nx-autre: 1"], '{}')['error'], 'un en-tête à saut de ligne');

	}

	private function setHost(?string $host): void {
		new \ReflectionProperty(\Lime::class, 'host')->setValue(NULL, $host);
	}

}
?>
