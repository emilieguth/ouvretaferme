<?php
namespace dev;

/**
 * La signature qui ouvre une route ->remote(), celle que le navigateur sans tête emprunte pour
 * rendre un PDF.
 *
 * Le contrôle était une égalité entre la clé du paquet et l'argument remoteKey. Trois choses en
 * découlaient : une clé absente ouvrait la route, NULL !== NULL étant faux ; la clé voyageait dans
 * la chaîne de requête, donc dans les journaux d'accès du serveur ; et une fois lue elle valait
 * pour tout le parc, les routes lisant un identifiant de document sans borne de structure.
 *
 * La signature ferme les trois : elle porte les arguments demandés et l'instant, la clé ne quitte
 * plus le serveur, et changer un identifiant change la signature attendue.
 *
 * Chaque refus se double du succès correspondant, sinon il ne prouverait rien : la forme fautive
 * refusait elle aussi, simplement les mauvaises requêtes.
 *
 * Lancement : dev/test package=dev file=RemoteSignature
 */
class RemoteSignatureTest extends \Test {

	const NAME = 'zzTestRemote';
	const KEY = 'zzTestCleDeSignature42';
	const PATH = '/selling/pdf:getInvoice';

	public function setUp(): void {
		\Lime::setRemoteKey(self::NAME, self::KEY);
	}

	public function tearDown(): void {
		\Lime::setRemoteKey(self::NAME, NULL);
	}

	/** Les arguments que le serveur verrait dans $_GET pour l'URL signée. */
	private function getArguments(string $url): array {

		$get = [];
		parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $get);

		return $get;

	}

	private function sign(string $url): string {
		return \Lime::signRemote(self::NAME, $url);
	}

	private function verify(string $path, array $get): bool {
		return \Lime::verifyRemote(self::NAME, $path, $get);
	}

	public function testASignedUrlOpensItsOwnRoute(): void {

		$url = $this->sign(self::PATH.'?id=42');

		$this->assertTrue($this->verify(self::PATH, $this->getArguments($url)), 'l\'URL signée ouvre le chemin qu\'elle nomme');

	}

	/** Ce que la clé statique ne savait pas faire : un autre document ne s'ouvre pas. */
	public function testAnotherDocumentIsRefused(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?id=42'));

		$this->assertTrue($this->verify(self::PATH, $get), 'le document signé s\'ouvre');

		$get['id'] = '43';

		$this->assertFalse($this->verify(self::PATH, $get), 'celui d\'à côté ne s\'ouvre pas avec la même signature');

	}

	public function testAnotherPathIsRefused(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?id=42'));

		$this->assertFalse($this->verify('/selling/pdf:getProof', $get), 'la signature d\'un document n\'ouvre pas une autre route');

	}

	public function testAnAddedArgumentIsRefused(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?id=42'));
		$get['structure'] = '7';

		$this->assertFalse($this->verify(self::PATH, $get), 'un argument ajouté après coup invalide la signature');

	}

	/**
	 * L'ordre des arguments n'est pas celui de la signature : celui qui signe part d'une chaîne
	 * d'URL, celui qui vérifie part de $_GET, et le navigateur sans tête n'est pas tenu de les
	 * rendre dans le même ordre.
	 */
	public function testTheOrderOfTheArgumentsDoesNotMatter(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?id=42&type=invoice&structure=7'));

		$this->assertTrue($this->verify(self::PATH, array_reverse($get, TRUE)), 'les mêmes arguments dans un autre ordre ouvrent la route');

	}

	public function testAnExpiredSignatureIsRefused(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?id=42'));

		[$time, $signature] = explode('-', $get['remoteKey'], 2);

		$get['remoteKey'] = ((int)$time - \Lime::REMOTE_LIFETIME - 60).'-'.$signature;

		$this->assertFalse($this->verify(self::PATH, $get), 'une signature hors de sa fenêtre ne vaut plus');

	}

	/** L'horodatage entre dans la signature, donc le reculer ne suffit pas à se donner du temps. */
	public function testTheTimestampCannotBeMoved(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?id=42'));

		[$time, $signature] = explode('-', $get['remoteKey'], 2);

		$get['remoteKey'] = ((int)$time + 60).'-'.$signature;

		$this->assertFalse($this->verify(self::PATH, $get), 'un horodatage déplacé invalide la signature');

	}

	public function testAMalformedSignatureIsRefused(): void {

		$this->assertFalse($this->verify(self::PATH, ['id' => '42']), 'une requête sans signature est refusée');
		$this->assertFalse($this->verify(self::PATH, ['id' => '42', 'remoteKey' => '']), 'une signature vide est refusée');
		$this->assertFalse($this->verify(self::PATH, ['id' => '42', 'remoteKey' => self::KEY]), 'la clé elle-même, postée comme avant, est refusée');
		$this->assertFalse($this->verify(self::PATH, ['id' => '42', 'remoteKey' => 'abc-def']), 'un horodatage qui n\'est pas fait que de chiffres est refusé');
		$this->assertFalse($this->verify(self::PATH, ['id' => '42', 'remoteKey' => ['x']]), 'un argument qui n\'est pas une chaîne est refusé');

	}

	/**
	 * La clé non configurée, c'est-à-dire l'installation neuve.
	 *
	 * C'est par là que les 27 routes ->remote() du dépôt s'ouvraient sans rien demander :
	 * `getRemoteKey()` rendait NULL, `GET('remoteKey', '?string')` rendait NULL sur une requête qui
	 * n'en portait pas, et l'égalité qui refusait n'était jamais vraie.
	 */
	public function testAMissingKeyClosesTheRouteInsteadOfOpeningIt(): void {

		\Lime::setRemoteKey(self::NAME, NULL);

		$this->assertFalse($this->verify(self::PATH, ['id' => '42']), 'sans clé configurée, une requête sans signature est refusée');
		$this->assertFalse($this->verify(self::PATH, ['id' => '42', 'remoteKey' => '']), 'et une signature vide aussi');

	}

	public function testSigningWithoutAKeyIsRefused(): void {

		\Lime::setRemoteKey(self::NAME, NULL);

		$this->assertError(fn() => \Lime::signRemote(self::NAME, self::PATH.'?id=42'), message: 'Missing remote key \''.self::NAME.'\'');

	}

	/**
	 * Hors du lanceur de tests, aucun repli : une clé que rien n'a posée rend NULL, comme avant
	 * `setRemoteKeyFallback()`, et sa route reste fermée.
	 */
	public function testOutsideTheRunnerAnUnsetKeyStaysMissing(): void {

		$fallback = \Lime::setRemoteKeyFallback(NULL);

		try {

			$this->assertTrue($fallback !== NULL, 'le lanceur a posé son repli pour la durée du lancement');
			$this->assertEquals(NULL, \Lime::getRemoteKey(self::NAME.'Unset'), 'sans repli, une clé que rien n\'a posée rend NULL');
			$this->assertEquals(self::KEY, \Lime::getRemoteKey(self::NAME), 'une clé posée se rend telle quelle');
			$this->assertError(fn() => \Lime::signRemote(self::NAME.'Unset', self::PATH.'?id=42'), message: 'Missing remote key \''.self::NAME.'Unset\'');
			$this->assertFalse(\Lime::verifyRemote(self::NAME.'Unset', self::PATH, ['id' => '42']), 'et la route de cette clé reste fermée');

		} finally {
			\Lime::setRemoteKeyFallback($fallback);
		}

	}

	/**
	 * Sous le lanceur, une clé que rien n'a posée se tire une fois par nom : ce qu'elle signe se vérifie
	 * dans le même processus. Une clé posée, NULL compris, passe avant le repli.
	 */
	public function testUnderTheRunnerAnUnsetKeyIsDrawn(): void {

		$key = \Lime::getRemoteKey(self::NAME.'Unset');

		$this->assertEquals(1, preg_match('/^[0-9a-f]{64}$/', $key ?? ''), 'une clé de 32 octets tirée au hasard');
		$this->assertEquals($key, \Lime::getRemoteKey(self::NAME.'Unset'), 'la même pour tout le lancement');
		$this->assertDiffer($key, \Lime::getRemoteKey(self::NAME.'Other'), 'une autre pour un autre nom');
		$this->assertTrue(\Lime::verifyRemote(self::NAME.'Unset', self::PATH, $this->getArguments(\Lime::signRemote(self::NAME.'Unset', self::PATH.'?id=42'))), 'ce qu\'elle signe se vérifie');

		$this->assertEquals(self::KEY, \Lime::getRemoteKey(self::NAME), 'une clé posée passe avant le repli');

		\Lime::setRemoteKey(self::NAME, NULL);
		$this->assertEquals(NULL, \Lime::getRemoteKey(self::NAME), 'une clé posée à NULL reste NULL');

	}

	/** Une URL absolue et une URL relative se signent pareil : seuls le chemin et les arguments comptent. */
	public function testAnAbsoluteUrlSignsLikeARelativeOne(): void {

		$url = $this->sign('https://www.example.org'.self::PATH.'?id=42');

		$this->assertTrue($this->verify(self::PATH, $this->getArguments($url)), 'l\'URL absolue ouvre le même chemin');

	}

	private function verifyHeader(array $get, string $authorization): bool {
		return \Lime::verifyRemoteHeader(self::NAME, self::PATH, $get, $authorization);
	}

	/** La signature en en-tête est la même, seule sa place change. */
	public function testTheHeaderOpensTheRouteItSigns(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?id=42'));
		$signature = $get['remoteKey'];
		unset($get['remoteKey']);

		$this->assertTrue($this->verifyHeader($get, \Lime::REMOTE_SCHEME.$signature), 'l\'en-tête ouvre le chemin et les arguments signés');
		$this->assertFalse($this->verifyHeader(['id' => '43'], \Lime::REMOTE_SCHEME.$signature), 'un autre argument ne s\'ouvre pas');

	}

	/** Une route en en-tête n'accepte pas l'URL signée, qui laisserait la signature dans les journaux. */
	public function testTheHeaderRouteRefusesASignatureInTheUrl(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?id=42'));

		$this->assertFalse($this->verifyHeader($get, ''), 'sans en-tête, l\'URL signée est refusée');
		$this->assertFalse($this->verifyHeader($get, \Lime::REMOTE_SCHEME.$get['remoteKey']), 'et aussi avec l\'en-tête, si l\'URL porte encore la signature');

	}

	public function testAMalformedHeaderIsRefused(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?id=42'));
		$signature = $get['remoteKey'];
		unset($get['remoteKey']);

		$this->assertFalse($this->verifyHeader($get, $signature), 'une signature sans son schéma est refusée');
		$this->assertFalse($this->verifyHeader($get, 'Bearer '.$signature), 'un autre schéma est refusé');
		$this->assertFalse($this->verifyHeader($get, \Lime::REMOTE_SCHEME.self::KEY), 'la clé elle-même est refusée');

	}

	/**
	 * Joue une route déclarée comme le ferait le routeur : la vérification vit dans la page, et un test
	 * de `Lime` seul ne dit pas que la page l'appelle, ni dans quel ordre.
	 *
	 * @return array{started: bool, called: bool, refused: bool}
	 */
	private function play(string $method, array $get, string $authorization, array $cookie = []): array {

		$result = ['started' => FALSE, 'called' => FALSE, 'refused' => FALSE];

		$page = new \Page(function($data) use(&$result, $cookie) {
			$result['started'] = TRUE;
			if($cookie !== []) {
				$result['structure'] = REQUEST('structure');
			}
		});

		$callback = function($data) use(&$result) {
			$result['called'] = TRUE;
		};

		if($method === 'remoteHeader') {
			$page->remoteHeader('zzRoute', self::NAME, $callback);
		} else {
			$page->remote('zzRoute', self::NAME, $callback);
		}

		$pages = \Page::all();
		$declared = end($pages);
		$route = end($declared);

		$getBefore = $_GET;
		$requestBefore = $_REQUEST;
		$serverBefore = $_SERVER;

		$_GET = $get;
		// Ce que PHP pose dans `$_REQUEST` avec `variables_order = EGPCS` : le cookie après l'URL, donc devant elle.
		$_REQUEST = $cookie + $get;
		$_SERVER['REQUEST_URI'] = self::PATH;
		$_SERVER['HTTP_AUTHORIZATION'] = $authorization;

		try {
			$route['create'](new \stdClass());
		} catch(\NotAllowedAction) {
			$result['refused'] = TRUE;
		} finally {
			$_GET = $getBefore;
			$_REQUEST = $requestBefore;
			$_SERVER = $serverBefore;
		}

		return $result;

	}

	public function testARouteInTheHeaderOpensOnlyByTheHeader(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?id=42'));
		$signature = $get['remoteKey'];

		$this->assertEquals(['started' => FALSE, 'called' => FALSE, 'refused' => TRUE], $this->play('remoteHeader', $get, ''), 'l\'URL signée ne l\'ouvre pas');

		unset($get['remoteKey']);

		$this->assertEquals(['started' => TRUE, 'called' => TRUE, 'refused' => FALSE], $this->play('remoteHeader', $get, \Lime::REMOTE_SCHEME.$signature), 'l\'en-tête l\'ouvre');

	}

	/** La closure du constructeur peut migrer une structure : elle ne se joue pas avant la signature. */
	public function testAnUnsignedRequestDoesNotPlayTheConstructorClosure(): void {

		$this->assertEquals(['started' => FALSE, 'called' => FALSE, 'refused' => TRUE], $this->play('remote', ['id' => '42'], ''), 'sans signature, rien ne se joue');

		$get = $this->getArguments($this->sign(self::PATH.'?id=42'));

		$this->assertEquals(['started' => TRUE, 'called' => TRUE, 'refused' => FALSE], $this->play('remote', $get, ''), 'signée, la route se joue en entier');

	}

	/**
	 * Un cookie ne remplace pas un argument signé : `StructureLib::load()` lit la structure par
	 * `REQUEST()`, où le cookie passe devant l'URL, et une adresse signée pour la 4 rejouée avec un
	 * cookie `structure=5` ouvrait la base de la 5.
	 */
	public function testACookieDoesNotReplaceASignedArgument(): void {

		$get = $this->getArguments($this->sign(self::PATH.'?structure=4'));

		$result = $this->play('remote', $get, '', ['structure' => '5']);

		$this->assertFalse($result['refused'], 'la signature de l\'URL ouvre la route');
		$this->assertEquals('4', $result['structure'], 'la route lit la structure signée, pas celle du cookie');

	}

	/** Une URL sans aucun argument porte quand même sa signature. */
	public function testAnUrlWithoutArgumentIsSigned(): void {

		$url = $this->sign(self::PATH);

		$this->assertTrue(str_contains($url, '?remoteKey='), 'la signature ouvre la chaîne de requête');
		$this->assertTrue($this->verify(self::PATH, $this->getArguments($url)), 'et elle ouvre la route');

	}

	/**
	 * Juge un POST signé comme `Page` le juge, en comptant les lectures du corps.
	 *
	 * @return array{arguments: ?array, reads: int}
	 */
	private function verifyBody(string $authorization, string $body, string $contentType = 'application/json', ?string $contentLength = NULL, array $files = [], int $bodyMax = 4096): array {

		$reads = 0;

		$arguments = \Lime::verifyRemoteBody(
			self::NAME, self::PATH, ['id' => '42'],
			$authorization, $contentType, $contentLength ?? (string)strlen($body), $files, $bodyMax,
			function(int $length) use($body, &$reads) {
				$reads++;
				return substr($body, 0, $length);
			}
		);

		return ['arguments' => $arguments, 'reads' => $reads];

	}

	private function signBody(string $body): string {
		return \Lime::signRemoteHeader(self::NAME, self::PATH.'?id=42', 'POST', $body);
	}

	public function testASignedPostOpensWithItsBody(): void {

		$body = '{"run":"a1b2","steps":[{"rank":1,"exit":0}]}';

		$this->assertEquals(['run' => 'a1b2', 'steps' => [['rank' => 1, 'exit' => 0]]], $this->verifyBody($this->signBody($body), $body)['arguments'], 'le corps signé est rendu décodé');
		$this->assertEquals([], $this->verifyBody($this->signBody('{}'), '{}')['arguments'], 'un ordre sans argument s\'envoie {}');
		$this->assertEquals(NULL, $this->verifyBody($this->signBody(''), '')['arguments'], 'un corps vide n\'est pas du JSON');

	}

	public function testAChangedBodyIsRefused(): void {

		$body = '{"run":"a1b2"}';
		$authorization = $this->signBody($body);

		$this->assertDiffer(NULL, $this->verifyBody($authorization, $body)['arguments'], 'le corps signé ouvre');
		$this->assertEquals(NULL, $this->verifyBody($authorization, '{"run":"a1b3"}')['arguments'], 'un octet changé ferme');
		$this->assertEquals(NULL, $this->verifyBody(\Lime::signRemoteHeader(self::NAME, self::PATH.'?id=43', 'POST', $body), $body)['arguments'], 'un autre argument d\'URL ferme');

	}

	/** La charge POST porte la méthode : aucune signature ne passe d'une méthode à l'autre. */
	public function testASignatureDoesNotCrossMethods(): void {

		$get = \Lime::signRemoteHeader(self::NAME, self::PATH.'?id=42');

		$this->assertTrue($this->verifyHeader(['id' => '42'], $get), 'la signature GET ouvre la route GET');
		$this->assertEquals(NULL, $this->verifyBody($get, '')['arguments'], 'elle n\'ouvre pas une route POST, même à corps vide');
		$this->assertEquals(NULL, $this->verifyBody($get, '{}')['arguments'], 'ni avec un corps');
		$this->assertFalse($this->verifyHeader(['id' => '42'], $this->signBody('{}')), 'une signature POST n\'ouvre pas la route GET');
		$this->assertFalse($this->verifyHeader(['id' => '42'], $this->signBody('')), 'même à corps vide');

	}

	public function testAGetRequestCarriesNoBody(): void {

		try {
			\Lime::signRemoteHeader(self::NAME, self::PATH, 'GET', '{}');
			$this->assertFail('une requête GET avec un corps est refusée');
		} catch(\Exception $e) {
			$this->assertEquals('A GET request has no body', $e->getMessage(), 'une requête GET avec un corps est refusée');
		}

	}

	/** Un seul type : un corps de formulaire passerait par `parse_str()`, qui tronque sans erreur. */
	public function testOnlyJsonIsAccepted(): void {

		$body = '{"run":"a1b2"}';
		$authorization = $this->signBody($body);

		$this->assertDiffer(NULL, $this->verifyBody($authorization, $body, 'application/json; charset=utf-8')['arguments'], 'un paramètre de type est admis');
		$this->assertDiffer(NULL, $this->verifyBody($authorization, $body, 'Application/JSON')['arguments'], 'la casse ne compte pas');

		foreach([
			'application/x-www-form-urlencoded' => 'le même corps signé en formulaire',
			'multipart/form-data; boundary=application/json' => 'un multipart qui nomme le type dans sa frontière',
			'application/jsonp' => 'un type qui commence comme lui',
			'' => 'un corps sans type'
		] as $contentType => $label) {
			$this->assertEquals(['arguments' => NULL, 'reads' => 0], $this->verifyBody($authorization, $body, $contentType), $label.' est refusé sans lire le corps');
		}

	}

	public function testUploadedFilesAreRefused(): void {

		$body = '{}';

		$this->assertEquals(['arguments' => NULL, 'reads' => 0], $this->verifyBody($this->signBody($body), $body, files: ['f' => ['name' => 'a.txt']]), 'un fichier envoyé n\'est pas dans le corps signé');

	}

	/** Une requête sans la clé ne fait pas lire le corps. */
	public function testTheBodyIsNotReadBeforeTheSignatureIsInTime(): void {

		$body = '{"run":"a1b2"}';
		[$time, $hmac] = explode('-', substr($this->signBody($body), strlen(\Lime::REMOTE_SCHEME)), 2);

		$this->assertEquals(['arguments' => NULL, 'reads' => 0], $this->verifyBody('', $body), 'sans en-tête');
		$this->assertEquals(['arguments' => NULL, 'reads' => 0], $this->verifyBody('Bearer '.$time.'-'.$hmac, $body), 'avec un autre schéma');
		$this->assertEquals(['arguments' => NULL, 'reads' => 0], $this->verifyBody(\Lime::REMOTE_SCHEME.((int)$time - \Lime::REMOTE_LIFETIME - 60).'-'.$hmac, $body), 'hors de la fenêtre');
		$this->assertEquals(['arguments' => NULL, 'reads' => 0], $this->verifyBody(\Lime::REMOTE_SCHEME.$hmac, $body), 'sans instant');

	}

	public function testTheBodyIsBounded(): void {

		$body = '{"run":"'.str_repeat('a', 100).'"}';
		$authorization = $this->signBody($body);

		$this->assertDiffer(NULL, $this->verifyBody($authorization, $body, bodyMax: strlen($body))['arguments'], 'un corps au plafond est admis');
		$this->assertEquals(['arguments' => NULL, 'reads' => 0], $this->verifyBody($authorization, $body, bodyMax: strlen($body) - 1), 'un corps annoncé au-delà du plafond n\'est pas lu');
		$this->assertEquals(['arguments' => NULL, 'reads' => 0], $this->verifyBody($authorization, $body, contentLength: ''), 'un corps sans longueur annoncée n\'est pas lu');
		$this->assertEquals(NULL, $this->verifyBody($authorization, $body, contentLength: '10')['arguments'], 'un corps plus long que sa longueur annoncée est refusé');

	}

	/** `json_decode()` refuse de lui-même ce que `parse_str()` aurait laissé passer ou tronqué. */
	public function testAnInvalidJsonIsRefused(): void {

		$deep = str_repeat('[', \Lime::REMOTE_DEPTH).'1'.str_repeat(']', \Lime::REMOTE_DEPTH);
		$deepAllowed = str_repeat('[', \Lime::REMOTE_DEPTH - 1).'1'.str_repeat(']', \Lime::REMOTE_DEPTH - 1);
		$wide = json_encode(range(1, \Lime::REMOTE_ELEMENTS + 1));
		$wideAllowed = json_encode(range(1, \Lime::REMOTE_ELEMENTS));

		$this->assertDiffer(NULL, $this->verifyBody($this->signBody($deepAllowed), $deepAllowed)['arguments'], 'la profondeur admise passe');
		$this->assertDiffer(NULL, $this->verifyBody($this->signBody($wideAllowed), $wideAllowed)['arguments'], 'le nombre d\'éléments admis passe');

		foreach([
			'{"a":"'."\xFF".'"}' => 'un octet qui n\'est pas de l\'UTF-8',
			'{"a":"\udcff"}' => 'une demi-paire UTF-16',
			$deep => 'un JSON trop profond',
			$wide => 'un JSON de trop d\'éléments',
			json_encode([range(1, \Lime::REMOTE_ELEMENTS / 2), range(1, \Lime::REMOTE_ELEMENTS / 2)]) => 'un JSON de trop d\'éléments comptés à tous les niveaux',
			'{"a":' => 'un JSON tronqué',
			'3' => 'un scalaire',
			'"a"' => 'une chaîne'
		] as $body => $label) {
			$this->assertEquals(NULL, $this->verifyBody($this->signBody($body), $body)['arguments'], $label.' est refusé');
		}

	}

	public function testARemoteRouteDeclaresItsMethod(): void {

		$page = new \Page();
		$callback = function($data) {
		};

		$page->remoteHeader('zzRouteGet', self::NAME, $callback);
		$page->remoteHeader('zzRoutePost', self::NAME, $callback, 'POST', 4096);

		$pages = \Page::all();
		$declared = end($pages);
		$routes = array_slice($declared, -2);

		$this->assertEquals(['GET'], $routes[0]['request'], 'une route en en-tête reste GET par défaut, et refuse POST');
		$this->assertEquals(['POST'], $routes[1]['request'], 'une route POST refuse GET');

		foreach([
			['POST', 0, 'une route POST sans plafond'],
			['GET', 4096, 'une route GET avec un plafond'],
		] as [$method, $bodyMax, $label]) {

			try {
				$page->remoteHeader('zzRouteWrong', self::NAME, $callback, $method, $bodyMax);
				$this->assertFail($label.' est refusée');
			} catch(\Exception $e) {
				$this->assertEquals('A POST remote route declares the largest body it accepts, a GET one declares none', $e->getMessage(), $label.' est refusée');
			}

		}

	}

	/** La page ne garde, d'une requête POST refusée, aucun argument qui n'ait été signé. */
	public function testARefusedPostRouteKeepsNoUnsignedArgument(): void {

		$page = new \Page(function($data) {
		});
		$page->remoteHeader('zzRoutePostPlay', self::NAME, function($data) {
		}, 'POST', 4096);

		$pages = \Page::all();
		$declared = end($pages);
		$route = end($declared);

		$postBefore = $_POST;
		$serverBefore = $_SERVER;

		$_POST = ['run' => 'forged'];
		$_SERVER['REQUEST_URI'] = self::PATH;
		$_SERVER['HTTP_AUTHORIZATION'] = '';
		$_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';

		$refused = FALSE;

		try {
			$route['create'](new \stdClass());
		} catch(\NotAllowedAction) {
			$refused = TRUE;
		} finally {
			$post = $_POST;
			$_POST = $postBefore;
			$_SERVER = $serverBefore;
		}

		$this->assertTrue($refused, 'la requête non signée est refusée');
		$this->assertEquals([], $post, 'et $_POST ne garde rien de ce qu\'elle portait');

	}

}
?>
