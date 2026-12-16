<?php
namespace selling;

/**
 * Le service worker de la caisse (chantier caisse, lot L3d), joué sous node depuis `marketDeviceWorker.js`, sur un
 * réseau, un Cache Storage et un magasin doublés.
 *
 * Ce qui est éprouvé : il ne répond qu'à la navigation vers l'écran d'une caisse et aux fichiers statiques de sa
 * propre origine ; une réponse du réseau passe telle quelle et n'entre jamais en cache ; la coquille ne répond que
 * sur échec du réseau, ou sur son silence quand l'appareil garde un écran du marché ; l'installation ne demande que
 * des fichiers statiques de la même origine, sans cookie, et échoue en entier sur toute autre adresse (H4, H9) ;
 * une navigation qui a eu le réseau rejoue l'installation quand la coquille manque à son cache (G4).
 *
 * Lancement : dev/test package=selling file=MarketDeviceWorker
 */
class MarketDeviceWorkerTest extends \Test {

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceWorker.js';
	const QUEUE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceQueue.js';

	const ORIGIN = 'http://www.dev.test';

	const SETUP = '
		const input = JSON.parse(readFileSync(0, "utf8"));
		const origin = "http://www.dev.test";

		const state = {requests: [], cache: new Map(), cacheNames: [], navigations: []};

		class Request {
			constructor(url, init = {}) {
				this.url = new URL(url, origin).href;
				this.method = init.method ?? "GET";
				this.mode = init.mode ?? "cors";
				this.credentials = init.credentials ?? "same-origin";
			}
		}

		class Response {
			constructor(body, init = {}) {
				this.body = body;
				this.status = init.status ?? 200;
				this.ok = (this.status >= 200 && this.status < 300);
			}
			clone() {
				return new Response(this.body, {status: this.status});
			}
			text() {
				return Promise.resolve(this.body);
			}
			static error() {
				return {error: true};
			}
		}

		const getKey = key => (typeof key === "string") ? new URL(key, origin).href : key.url;

		Object.assign(context, {
			URL: URL,
			Request: Request,
			Response: Response,
			setTimeout: setTimeout,
			fetch: request => {
				state.requests.push({url: request.url, credentials: request.credentials});
				const file = (input.files ?? {})[request.url];
				return (file === undefined) ?
					Promise.reject(new TypeError("Failed to fetch")) :
					new Promise(resolve => setTimeout(() => resolve(new Response(file.body ?? "", {status: file.status ?? 200})), file.delay ?? 0));
			},
			self: {
				location: {origin: origin},
				clients: {
					claim: () => Promise.resolve(),
					get: id => Promise.resolve((input.clients ?? []).includes(id) ? {
						navigate: url => {
							state.navigations.push(url);
							return context.SellingMarketDeviceWorker.navigate(new Request(url, {mode: "navigate"}));
						}
					} : undefined)
				}
			},
			caches: {
				open: name => {
					state.cacheNames.push(name);
					return Promise.resolve({
						put: (key, response) => { state.cache.set(getKey(key), response); return Promise.resolve(); },
						match: key => Promise.resolve(state.cache.get(getKey(key)))
					});
				}
			},
			SellingMarketDeviceStore: {
				hasContactSnapshot: market => Promise.resolve((input.snapshots ?? []).includes(market))
			}
		});

		// Le vrai fichier, que le script du service worker porte avant le sien
		vm.runInContext(readFileSync(\''.self::QUEUE.'\', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
	';

	protected function evaluate(string $scenario, array $input = []): mixed {

		return MarketCalculationLib::evaluateByNode('
			const Worker = SellingMarketDeviceWorker;
			Worker.version = "17";
			Worker.shell = origin + "/caisse/coquille?v=17";
			'.$scenario.'
		', json_encode($input + ['files' => new \stdClass()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), module: self::MODULE, class: 'SellingMarketDeviceWorker', setup: self::SETUP);

	}

	/**
	 * Seuls la navigation vers l'écran d'une caisse et les fichiers statiques de la même origine sont servis : ni une
	 * autre caisse mal écrite, ni un envoi, ni une requête ajax, ni un média, ni une autre origine (H4).
	 */
	public function testDecidesOnlyTheCaisse(): void {

		$cases = [
			'navigation' => ['/caisse/12/', 'GET', 'navigate', 'navigation'],
			'page Articles' => ['/caisse/12/articles', 'GET', 'navigate', 'navigation'],
			'page Ventes' => ['/caisse/12/ventes?menu', 'GET', 'navigate', 'navigation'],
			'page Réglages' => ['/caisse/12/configuration', 'GET', 'navigate', 'navigation'],
			'page Postes de caisse' => ['/caisse/12/postes', 'GET', 'navigate', 'navigation'],
			'détail d\'une vente' => ['/caisse/12/vente/34', 'GET', 'navigate', 'navigation'],
			'sans barre finale' => ['/caisse/12', 'GET', 'navigate', NULL],
			'sous-chemin' => ['/caisse/12/x', 'GET', 'navigate', NULL],
			'page suivie d\'une barre' => ['/caisse/12/articles/', 'GET', 'navigate', NULL],
			'page prolongée' => ['/caisse/12/postesx', 'GET', 'navigate', NULL],
			'vente sans numéro' => ['/caisse/12/vente/x', 'GET', 'navigate', NULL],
			'la coquille' => ['/caisse/coquille?v=17', 'GET', 'navigate', NULL],
			'une autre page' => ['/vente/12/marche', 'GET', 'navigate', NULL],
			'autre origine' => ['http://evil.test/caisse/12/', 'GET', 'navigate', NULL],
			'fichier statique' => ['/static/framework/util/js/lime.js?17', 'GET', 'cors', 'cache'],
			'fichier minifié' => ['/minify/17/a.js?m=b', 'GET', 'cors', 'cache'],
			'fichier statique d\'une autre origine' => ['http://evil.test/static/a.js', 'GET', 'cors', NULL],
			'envoi d\'une vente' => ['/selling/marketDevice:doSend', 'POST', 'cors', NULL],
			'lecture ajax' => ['/selling/marketDevice:service?market=12', 'GET', 'cors', NULL],
			'statique en POST' => ['/static/a.js', 'POST', 'cors', NULL],
			'média' => ['http://media.dev.test/a.png', 'GET', 'no-cors', NULL],
		];

		$result = $this->evaluate('
			const decisions = {};
			for(const [name, [url, method, mode]] of Object.entries(input.cases)) {
				decisions[name] = Worker.decide(new Request(url, {method: method, mode: mode}), origin);
			}
			emit(decisions);
		', ['cases' => $cases]);

		foreach($cases as $name => $case) {
			$this->assertEquals($case[3], $result[$name], $name);
		}

	}

	/**
	 * Le service worker et la coquille déclarent chacun leur motif de l'écran d'une caisse : une page servie par l'un
	 * et que l'autre ne rouvrirait pas laisserait le vendeur devant une coquille vide. Seul le groupe qui capture l'id
	 * du marché, dont la coquille a besoin, les sépare.
	 */
	public function testShellAndWorkerShareThePath(): void {

		$read = function(string $file): string {
			$this->assertEquals(1, preg_match('#static PATH = (/.+/);#', file_get_contents($file), $match), $file);
			return $match[1];
		};

		$worker = $read(self::MODULE);
		$shell = $read(LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceShell.js');

		$this->assertEquals($worker, str_replace('([0-9]+)', '[0-9]+', $shell));

	}

	/**
	 * Les fichiers de la coquille se lisent dans les balises qu'écrit `Asset::importHtml()`, en dev comme minifiés,
	 * et dans le bloc `market-device-assets` ; les fontes, dans les seuls blocs `@font-face` des feuilles.
	 */
	public function testExtractsTheShellFiles(): void {

		$html = '<head><link type="text/css" rel="stylesheet" href="/static/a.css?17" />'."\n"
			.'<link type="text/css" rel="stylesheet" href="/minify/17/b.css?m=x,y&amp;z" />'."\n"
			.'<link rel="icon" href="/favicon.png"/>'
			.'<script type="text/javascript" src="/static/c.js?17" ></script>'."\n"
			.'<script type="text/javascript">Ajax.Asset.version = "17";</script></head>'
			.'<main><script type="application/json" id="market-device-assets">["/static/util/lib/icons.svg"]</script></main>';

		$css = '@font-face { font-family: "A"; src: url(../fonts/a.woff2) format("woff2"), url("data:font/woff2;base64,AA"); }'
			.'.x { background: url(/static/image/fond.png); }'
			.'@font-face { src: url(\'/static/fonts/b.woff2\'); }';

		$result = $this->evaluate('
			emit({
				shell: Worker.extractShell(input.html, origin),
				fonts: Worker.extractFonts(input.css, origin + "/static/util/css/font.css?17", origin)
			});
		', ['html' => $html, 'css' => $css]);

		$this->assertEquals([self::ORIGIN.'/static/a.css?17', self::ORIGIN.'/minify/17/b.css?m=x,y&z'], $result['shell']['sheets']);
		$this->assertEquals([self::ORIGIN.'/static/c.js?17', self::ORIGIN.'/static/util/lib/icons.svg'], $result['shell']['files']);
		$this->assertEquals([self::ORIGIN.'/static/util/fonts/a.woff2', self::ORIGIN.'/static/fonts/b.woff2'], $result['fonts']);

	}

	/**
	 * H9 : toute requête de l'installation part sans cookie, et une adresse d'une autre origine ou une route
	 * dynamique, dans la coquille comme dans une feuille, fait échouer l'installation au lieu d'entrer en cache.
	 */
	public function testInstallsOnlyStaticFilesWithoutCookie(): void {

		$shell = fn(string $more = '') => '<link type="text/css" rel="stylesheet" href="/static/font.css?17" />'
			.'<script type="text/javascript" src="/static/c.js?17" ></script>'.$more
			.'<script type="application/json" id="market-device-assets">["/static/icons.svg"]</script>';

		$files = fn(string $html, string $css = '@font-face { src: url(/static/a.woff2); }') => [
			self::ORIGIN.'/caisse/coquille?v=17' => ['body' => $html],
			self::ORIGIN.'/static/font.css?17' => ['body' => $css],
			self::ORIGIN.'/static/c.js?17' => ['body' => ''],
			self::ORIGIN.'/static/icons.svg' => ['body' => ''],
			self::ORIGIN.'/static/a.woff2' => ['body' => ''],
			self::ORIGIN.'/selling/sale:get' => ['body' => 'session'],
			'http://evil.test/static/x.js' => ['body' => ''],
		];

		$cases = [
			'coquille' => $files($shell()),
			'autre origine dans la coquille' => $files($shell('<script type="text/javascript" src="http://evil.test/static/x.js"></script>')),
			'route dynamique dans la coquille' => $files($shell('<script type="text/javascript" src="/selling/sale:get"></script>')),
			'route dynamique dans une feuille' => $files($shell(), '@font-face { src: url(/selling/sale:get); }'),
			'fichier absent' => array_diff_key($files($shell()), [self::ORIGIN.'/static/icons.svg' => TRUE]),
		];

		$result = [];

		foreach($cases as $name => $caseFiles) {

			$result[$name] = $this->evaluate('
				Worker.install(origin).then(
					() => "installed",
					() => "failed"
				).then(outcome => emit({
					outcome: outcome,
					requests: state.requests,
					cached: [...state.cache.keys()].sort()
				}));
			', ['files' => $caseFiles]);

		}

		$installed = $result['coquille'];

		$this->assertEquals('installed', $installed['outcome']);
		$this->assertEquals([
			self::ORIGIN.'/caisse/coquille?v=17',
			self::ORIGIN.'/static/a.woff2',
			self::ORIGIN.'/static/c.js?17',
			self::ORIGIN.'/static/font.css?17',
			self::ORIGIN.'/static/icons.svg',
		], $installed['cached']);

		foreach($result as $name => $case) {

			$this->assertEquals([], array_filter($case['requests'], fn(array $request) => $request['credentials'] !== 'omit'), $name.' : chaque requête part sans cookie');
			$this->assertEquals([], array_filter($case['requests'], fn(array $request) => str_contains($request['url'], 'evil.test') or str_contains($request['url'], '/selling/')), $name.' : aucune adresse refusée n\'est demandée');

			if($name !== 'coquille') {
				$this->assertEquals('failed', $case['outcome'], $name);
			}

		}

	}

	/**
	 * La navigation part au réseau, dont la réponse passe telle quelle, redirection et erreur du serveur comprises,
	 * sans entrer en cache. Une page d'un intermédiaire qui n'a pas joint l'application (502, 503) vaut une coupure.
	 * La coquille répond sur échec du réseau, et sur son silence seulement si l'appareil garde un écran du marché
	 * (Q6) ; sinon le réseau répond, aussi lent soit-il.
	 */
	public function testNavigatesNetworkFirst(): void {

		$caisse = self::ORIGIN.'/caisse/12/';
		$shell = [self::ORIGIN.'/caisse/coquille?v=17' => ['body' => 'coquille']];

		$cases = [
			'réseau' => [[$caisse => ['body' => 'caisse']], []],
			'redirection' => [[$caisse => ['status' => 302]], []],
			'erreur du serveur' => [[$caisse => ['status' => 500]], []],
			'page 502 de nginx' => [[$caisse => ['status' => 502]], []],
			'page 503 de nginx' => [[$caisse => ['status' => 503]], []],
			'coupure' => [[], []],
			'réseau muet, écran gardé' => [[$caisse => ['body' => 'caisse', 'delay' => 300]], [12]],
			'réseau muet, aucun écran gardé' => [[$caisse => ['body' => 'caisse', 'delay' => 300]], []],
			'réseau muet, écran d\'un autre marché' => [[$caisse => ['body' => 'caisse', 'delay' => 300]], [13]],
		];

		$result = [];

		foreach($cases as $name => [$network, $snapshots]) {

			$result[$name] = $this->evaluate('
				Worker.NAVIGATION_TIMEOUT = 100;
				state.cache.set(Worker.shell, new Response("coquille"));
				const before = state.cache.size;
				Worker.navigate(new Request(origin + "/caisse/12/", {mode: "navigate"})).then(response => emit({
					body: response.body ?? null,
					status: response.status ?? null,
					cached: state.cache.size - before
				}));
			', ['files' => $network + $shell, 'snapshots' => $snapshots]);

		}

		$this->assertEquals(['body' => 'caisse', 'status' => 200, 'cached' => 0], $result['réseau']);
		$this->assertEquals(302, $result['redirection']['status']);
		$this->assertEquals(500, $result['erreur du serveur']['status']);
		$this->assertEquals('coquille', $result['page 502 de nginx']['body'], 'une page 502 de nginx vaut une coupure (lot R8)');
		$this->assertEquals('coquille', $result['page 503 de nginx']['body'], 'une page 503 de nginx vaut une coupure (lot R8)');
		$this->assertEquals('coquille', $result['coupure']['body']);
		$this->assertEquals('coquille', $result['réseau muet, écran gardé']['body']);
		$this->assertEquals('caisse', $result['réseau muet, aucun écran gardé']['body']);
		$this->assertEquals('caisse', $result['réseau muet, écran d\'un autre marché']['body']);

		foreach($result as $name => $case) {
			$this->assertEquals(0, $case['cached'], $name.' : rien n\'entre en cache');
		}

	}

	/**
	 * La réponse du réseau arrivée après la coquille n'est pas perdue : l'onglet navigue de nouveau vers l'écran et
	 * reçoit cette réponse, sans second appel au serveur, puis elle est oubliée. Un onglet fermé entre-temps, un
	 * réseau qui échoue ou une page 502 de nginx laissent la coquille.
	 */
	public function testLateNetworkReplacesTheShell(): void {

		$caisse = self::ORIGIN.'/caisse/12/';
		$shell = [self::ORIGIN.'/caisse/coquille?v=17' => ['body' => 'coquille']];

		$cases = [
			'réponse en retard' => [[$caisse => ['body' => 'caisse', 'delay' => 300]], ['onglet']],
			'onglet fermé' => [[$caisse => ['body' => 'caisse', 'delay' => 300]], []],
			'page 502 en retard' => [[$caisse => ['body' => '502 Bad Gateway', 'status' => 502, 'delay' => 300]], ['onglet']],
			'coupure' => [[], ['onglet']],
		];

		$result = [];

		foreach($cases as $name => [$network, $clients]) {

			$result[$name] = $this->evaluate('
				Worker.NAVIGATION_TIMEOUT = 100;
				state.cache.set(Worker.shell, new Response("coquille"));
				const waiting = [];
				Worker.navigate(new Request(origin + "/caisse/12/", {mode: "navigate"}), "onglet", promise => waiting.push(promise))
					.then(response => Promise.all(waiting).then(replaced => emit({
						first: response.body,
						navigations: state.navigations,
						// La réparation de la coquille attend aussi, et ne rend rien quand la coquille est en cache
						replaced: replaced.find(value => value !== null)?.body ?? null,
						requests: state.requests.filter(request => request.url === origin + "/caisse/12/").length,
						late: Worker.late
					})));
			', ['files' => $network + $shell, 'snapshots' => [12], 'clients' => $clients]);

		}

		$this->assertEquals(['first' => 'coquille', 'navigations' => [$caisse], 'replaced' => 'caisse', 'requests' => 1, 'late' => NULL], $result['réponse en retard']);
		$this->assertEquals(['first' => 'coquille', 'navigations' => [], 'replaced' => NULL, 'requests' => 1, 'late' => NULL], $result['onglet fermé']);
		$this->assertEquals(['first' => 'coquille', 'navigations' => [], 'replaced' => NULL, 'requests' => 1, 'late' => NULL], $result['page 502 en retard'], 'une page 502 arrivée après la coquille ne la remplace pas (lot R8)');
		$this->assertEquals('coquille', $result['coupure']['first']);
		$this->assertEquals([], $result['coupure']['navigations']);

	}

	/**
	 * G4 : un service worker ravivé sans réinstallation, cache vide, rejoue son installation dès qu'une navigation a
	 * le réseau, et la coquille n'entre en cache qu'avec tous ses fichiers. Un cache plein ou un réseau absent ne
	 * demandent rien ; un fichier qui manque, ou la coquille d'une ancienne version (404), se taisent, et la
	 * navigation suivante réessaie.
	 */
	public function testRepairsTheShellAfterANetworkNavigation(): void {

		$caisse = [self::ORIGIN.'/caisse/12/' => ['body' => 'caisse']];

		$shell = [
			self::ORIGIN.'/caisse/coquille?v=17' => ['body' => '<script type="text/javascript" src="/static/c.js?17" ></script>'],
			self::ORIGIN.'/static/c.js?17' => ['body' => ''],
		];

		$cases = [
			'cache vide' => [$caisse + $shell, FALSE],
			'cache plein' => [$caisse + $shell, TRUE],
			'réseau absent' => [[], FALSE],
			'fichier absent' => [$caisse + array_diff_key($shell, [self::ORIGIN.'/static/c.js?17' => TRUE]), FALSE],
			'ancienne version' => [$caisse + [self::ORIGIN.'/caisse/coquille?v=17' => ['status' => 404]], FALSE],
		];

		$result = [];

		foreach($cases as $name => [$files, $full]) {

			$result[$name] = $this->evaluate('
				if(input.full) {
					state.cache.set(Worker.shell, new Response("coquille"));
				}
				const navigate = () => {
					const waiting = [];
					return Worker.navigate(new Request(origin + "/caisse/12/", {mode: "navigate"}), "onglet", promise => waiting.push(promise))
						.then(response => Promise.all(waiting).then(() => response));
				};
				navigate()
					.then(response => {
						const first = {
							body: response.body ?? null,
							cached: [...state.cache.keys()].sort(),
							shellRequests: state.requests.filter(request => request.url === Worker.shell).length
						};
						return navigate().then(() => emit({
							...first,
							retried: state.requests.filter(request => request.url === Worker.shell).length - first.shellRequests
						}));
					})
					.catch(error => emit({error: String(error)}));
			', ['files' => $files, 'full' => $full]);

		}

		$this->assertEquals(['body' => 'caisse', 'cached' => [self::ORIGIN.'/caisse/coquille?v=17', self::ORIGIN.'/static/c.js?17'], 'shellRequests' => 1, 'retried' => 0], $result['cache vide']);
		$this->assertEquals(['body' => 'caisse', 'cached' => [self::ORIGIN.'/caisse/coquille?v=17'], 'shellRequests' => 0, 'retried' => 0], $result['cache plein']);
		$this->assertEquals(['body' => NULL, 'cached' => [], 'shellRequests' => 0, 'retried' => 0], $result['réseau absent']);
		$this->assertEquals(['body' => 'caisse', 'cached' => [], 'shellRequests' => 1, 'retried' => 1], $result['fichier absent'], 'la coquille n\'entre pas sans ses fichiers, et la navigation suivante réessaie');
		$this->assertEquals(['body' => 'caisse', 'cached' => [], 'shellRequests' => 1, 'retried' => 1], $result['ancienne version']);

	}

	/**
	 * Un fichier se sert depuis le cache à son adresse exacte, requête comprise : la même adresse sous une autre
	 * version part au réseau (H4, pas d'`ignoreSearch`).
	 */
	public function testServesExactAddresses(): void {

		$result = $this->evaluate('
			state.cache.set(origin + "/static/c.js?17", new Response("en cache"));
			Promise.all([
				Worker.serve(new Request(origin + "/static/c.js?17")),
				Worker.serve(new Request(origin + "/static/c.js?18"))
			]).then(([cached, network]) => emit({cached: cached.body, network: network.body}));
		', ['files' => [self::ORIGIN.'/static/c.js?18' => ['body' => 'réseau']]]);

		$this->assertEquals(['cached' => 'en cache', 'network' => 'réseau'], $result);

	}

}
?>
