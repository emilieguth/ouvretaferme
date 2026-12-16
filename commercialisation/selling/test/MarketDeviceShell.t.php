<?php
namespace selling;

/**
 * Ce que la coquille de la caisse rouvre sans réseau (chantier caisse, lot L3d), joué sous node depuis
 * `marketDeviceShell.js`, et l'effacement de la déconnexion depuis `marketDeviceLogout.js`.
 *
 * Ce qui est éprouvé : la coquille ne rouvre que l'écran du dernier utilisateur vu sur l'appareil, sur le marché de
 * l'adresse, tant que son poste y tient et que l'écran a été rendu pour sa version (S2.3) ; l'écran gardé retire les ventes reçues qu'il
 * porte (point 7 du plan v5), et sans l'offre n'est pas gardé (R13a) ; une caisse sans l'offre retire ce qui rouvrait
 * l'écran de sa structure sans toucher à la file (R13a) ; l'écran ne se garde qu'une fois actif le service worker de
 * sa version, coquille en cache (R15a) ; une déconnexion efface
 * ce qui rouvrirait l'écran avant de partir, vente en attente ou pas, sans toucher à la file (H3, H3 bis).
 *
 * Lancement : dev/test package=selling file=MarketDeviceShell
 */
class MarketDeviceShellTest extends \Test {

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceShell.js';
	const LOGOUT = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceLogout.js';
	const STORE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceStore.js';
	// Le magasin demande à la file ce qu'il garde d'une vente reçue : la page les charge ensemble (MarketDeviceUi::addEngine())
	const QUEUE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceQueue.js';

	protected function getSnapshot(int $user, array $properties = []): array {
		return $properties + ['structure' => 1, 'market' => 12, 'user' => $user, 'version' => '17', 'html' => 'écran de '.$user];
	}

	protected function getEntry(int $user, array $properties = []): array {
		return $properties + ['structure' => 1, 'market' => 12, 'user' => $user, 'key' => 'k'.$user, 'state' => 'open'];
	}

	/**
	 * Les cinq conditions, une par une : l'adresse, le dernier contact, l'écran de ce marché pour lui, son poste, la
	 * version. L'écran d'un autre utilisateur n'est jamais rendu, même seul gardé.
	 */
	public function testChoosesOnlyTheLastUser(): void {

		$contact = ['user' => 3];

		$cases = [
			'rouvert' => ['/caisse/12/', $contact, [$this->getSnapshot(3), $this->getSnapshot(4)], [$this->getEntry(3)], 3],
			'page Ventes' => ['/caisse/12/ventes', $contact, [$this->getSnapshot(3)], [$this->getEntry(3)], 3],
			'détail d\'une vente' => ['/caisse/12/vente/34', $contact, [$this->getSnapshot(3)], [$this->getEntry(3)], 3],
			'page inconnue' => ['/caisse/12/autre', $contact, [$this->getSnapshot(3)], [$this->getEntry(3)], NULL],
			'page d\'un autre utilisateur' => ['/caisse/12/postes', $contact, [$this->getSnapshot(4)], [$this->getEntry(3), $this->getEntry(4)], NULL],
			'fermeture demandée' => ['/caisse/12/', $contact, [$this->getSnapshot(3)], [$this->getEntry(3, ['state' => 'returning'])], 3],
			'adresse sans marché' => ['/caisse/coquille', $contact, [$this->getSnapshot(3)], [$this->getEntry(3)], NULL],
			'adresse sans barre' => ['/caisse/12', $contact, [$this->getSnapshot(3)], [$this->getEntry(3)], NULL],
			'aucun contact' => ['/caisse/12/', NULL, [$this->getSnapshot(3)], [$this->getEntry(3)], NULL],
			'écran d\'un autre utilisateur' => ['/caisse/12/', $contact, [$this->getSnapshot(4)], [$this->getEntry(3), $this->getEntry(4)], NULL],
			'écran d\'un autre marché' => ['/caisse/12/', $contact, [$this->getSnapshot(3, ['market' => 13])], [$this->getEntry(3)], NULL],
			'aucun poste' => ['/caisse/12/', $contact, [$this->getSnapshot(3)], [], NULL],
			'poste d\'une autre structure' => ['/caisse/12/', $contact, [$this->getSnapshot(3)], [$this->getEntry(3, ['structure' => 2])], NULL],
			'prise sans réponse' => ['/caisse/12/', $contact, [$this->getSnapshot(3)], [$this->getEntry(3, ['state' => 'taking'])], NULL],
			'poste terminé' => ['/caisse/12/', $contact, [$this->getSnapshot(3)], [$this->getEntry(3, ['state' => 'ended'])], NULL],
			'version changée' => ['/caisse/12/', $contact, [$this->getSnapshot(3, ['version' => '16'])], [$this->getEntry(3)], NULL],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const chosen = {};
			for(const [name, [pathname, contact, snapshots, entries]] of Object.entries(input.cases)) {
				const snapshot = SellingMarketDeviceShell.choose(pathname, "17", contact, snapshots, entries);
				chosen[name] = (snapshot === null) ? null : snapshot.user;
			}
			emit(chosen);
		', json_encode(['cases' => $cases], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell');

		foreach($cases as $name => $case) {
			$this->assertEquals($case[4], $result[$name], $name);
		}

	}

	/**
	 * Lot R15b : une page de la caisse rouverte sans réseau nomme celle dont le corps peint l'absence. L'écran de la
	 * vente n'en nomme aucune.
	 */
	public function testNamesThePageWaitingForTheNetwork(): void {

		$cases = [
			'/caisse/12/' => '',
			'/caisse/12/articles' => 'items',
			'/caisse/12/ventes' => 'sales',
			'/caisse/12/configuration' => 'settings',
			'/caisse/12/postes' => 'postes',
			'/caisse/12/vente/34' => 'sale',
			'/caisse/12/autre' => '',
			'/caisse/coquille' => '',
		];

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const pages = {};
			for(const pathname of input.cases) {
				pages[pathname] = SellingMarketDeviceShell.getOfflinePage(pathname);
			}
			emit(pages);
		', json_encode(['cases' => array_keys($cases)], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell');

		foreach($cases as $pathname => $page) {
			$this->assertEquals($page, $result[$pathname], $pathname);
		}

	}

	/**
	 * Lot R15b : le verdict de la garde de l'écran (`kept`), que la caisse lit pour offrir « Nouvelle vente ». Nul au
	 * chargement et pendant que l'écran monté attend d'être gardé, il devient vrai ou faux à la résolution. Une garde sans écran en
	 * attente ne change pas le verdict, et la garde d'un montage dépassé ne touche pas celui du suivant. Sans l'offre,
	 * l'écran n'a pas à être gardé et le verdict est vrai.
	 */
	public function testKeptFollowsTheScreenOfTheLastMount(): void {

		$setup = '
			Object.assign(context, {
				setTimeout: setTimeout,
				URL: URL,
				location: {origin: "http://www.dev.test"},
				navigator: {},
				window: {},
				document: {getElementById: () => null}
			});
		';

		$result = MarketCalculationLib::evaluateByNode('
			const Shell = SellingMarketDeviceShell;
			const poste = {structure: 1, market: 12, user: 3};
			const node = {
				dataset: {marketDeviceVersion: "17", marketDeviceWorker: "/caisse/service-worker.js?v=17", marketDeviceShell: "/caisse/coquille?v=17"},
				parentElement: {querySelector: () => ({innerHTML: "écran"}), renderInner: () => null}
			};
			const tick = () => new Promise(resolve => setTimeout(resolve, 0));
			const calls = [];
			let slow = false;

			context.SellingMarketDeviceStore = {
				writeSnapshot: () => Promise.resolve(),
				deleteSent: () => (slow === false) ? Promise.resolve() : new Promise((resolve, reject) => calls.push({resolve: resolve, reject: reject}))
			};

			const play = async () => {

				const kept = {initial: Shell.kept};

				Shell.mount(node);
				kept.mounted = Shell.kept;

				const first = Shell.save(poste, "k3", false);
				kept.saving = Shell.kept;
				await first;
				kept.saved = Shell.kept;

				await Shell.save(poste, "k3", false);
				kept.savedAgain = Shell.kept;

				// Avec l offre, un service worker qui ne s inscrit pas laisse l écran non gardé
				context.navigator = {serviceWorker: {register: () => Promise.reject(new TypeError("404"))}};
				Shell.mount(node);
				await Shell.save(poste, "k3", true);
				kept.failed = Shell.kept;

				await Shell.save(poste, "k3", true);
				kept.failedAgain = Shell.kept;

				context.navigator = {};
				slow = true;

				Shell.mount(node);
				const older = Shell.save(poste, "k3", false);
				Shell.mount(node);
				const newer = Shell.save(poste, "k3", false);

				await tick();
				calls[1].resolve();
				await newer;
				calls[0].reject(new Error("écriture échouée"));
				await older;
				kept.overtaken = Shell.kept;

				return kept;

			};

			play().then(emit);
		', json_encode([], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell', setup: $setup);

		$this->assertEquals(NULL, $result['initial'], 'aucun verdict avant le montage');
		$this->assertEquals(NULL, $result['mounted'], 'l\'écran monté attend d\'être gardé');
		$this->assertEquals(NULL, $result['saving'], 'le verdict attend la fin de la garde');
		$this->assertTrue($result['saved'], 'sans l\'offre, l\'écran n\'a pas à être gardé');
		$this->assertTrue($result['savedAgain'], 'une garde sans écran en attente garde le verdict vrai');
		$this->assertFalse($result['failed'], 'le service worker refusé laisse l\'écran non gardé');
		$this->assertFalse($result['failedAgain'], 'une garde sans écran en attente garde le verdict faux');
		$this->assertTrue($result['overtaken'], 'la garde d\'un montage dépassé ne touche pas le verdict du suivant');

	}

	/**
	 * Lot R15b : une page de la caisse sans écran monté ne laisse vendre que là où la coquille rouvrirait l'écran sans
	 * réseau, pour la version du serveur. Sans l'offre, rien ne se rouvre sans réseau et la caisse vit en ligne.
	 */
	public function testKeptWithoutMountFollowsWhatTheShellReopens(): void {

		$contact = ['user' => 3];

		$cases = [
			'sans l\'offre, sans instantané' => [FALSE, NULL, [], []],
			'version courante, poste de caisse ouvert' => [TRUE, $contact, [$this->getSnapshot(3)], [$this->getEntry(3)]],
			'version courante, fermeture demandée' => [TRUE, $contact, [$this->getSnapshot(3)], [$this->getEntry(3, ['state' => 'returning'])]],
			'aucun instantané' => [TRUE, $contact, [], [$this->getEntry(3)]],
			'instantané d\'une version plus ancienne' => [TRUE, $contact, [$this->getSnapshot(3, ['version' => '16'])], [$this->getEntry(3)]],
			'poste de caisse terminé' => [TRUE, $contact, [$this->getSnapshot(3)], [$this->getEntry(3, ['state' => 'ended'])]],
			'poste de caisse en cours de prise' => [TRUE, $contact, [$this->getSnapshot(3)], [$this->getEntry(3, ['state' => 'taking'])]],
			'instantané d\'un autre utilisateur' => [TRUE, $contact, [$this->getSnapshot(4)], [$this->getEntry(4)]],
		];

		$expected = [
			'sans l\'offre, sans instantané' => TRUE,
			'version courante, poste de caisse ouvert' => TRUE,
			'version courante, fermeture demandée' => TRUE,
			'aucun instantané' => FALSE,
			'instantané d\'une version plus ancienne' => FALSE,
			'poste de caisse terminé' => FALSE,
			'poste de caisse en cours de prise' => FALSE,
			'instantané d\'un autre utilisateur' => FALSE,
		];

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const results = {};
			for(const [name, [armed, contact, snapshots, entries]] of Object.entries(input.cases)) {
				results[name] = SellingMarketDeviceShell.isKept(armed, "/caisse/12/ventes", "17", contact, snapshots, entries);
			}
			emit(results);
		', json_encode(['cases' => $cases], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell');

		foreach($expected as $name => $kept) {
			$this->assertEquals($kept, $result[$name], $name);
		}

	}

	/**
	 * Lot R15b : sur une page sans écran monté, la garde demandée par la caisse fait juger l'écran que la coquille
	 * rouvrirait, une fois. Sans l'offre ou sans service worker, rien ne se lit. Une lecture que dépasse un montage ou
	 * une garde arrivés entre-temps n'écrase pas leur verdict.
	 */
	public function testKeptWithoutMountIsJudgedOnce(): void {

		$setup = '
			Object.assign(context, {
				setTimeout: setTimeout,
				URL: URL,
				location: {origin: "http://www.dev.test", pathname: "/caisse/12/ventes"},
				navigator: {serviceWorker: {}},
				window: {},
				document: {getElementById: () => ({dataset: {version: "17", user: "3"}})}
			});
		';

		$result = MarketCalculationLib::evaluateByNode('
			const Shell = SellingMarketDeviceShell;
			const poste = {structure: 1, market: 12, user: 3};
			const node = {
				dataset: {marketDeviceVersion: "17", marketDeviceWorker: "/caisse/service-worker.js?v=17", marketDeviceShell: "/caisse/coquille?v=17"},
				parentElement: {querySelector: () => ({innerHTML: "écran"}), renderInner: () => null}
			};
			const snapshot = {structure: 1, market: 12, user: 3, version: "17", html: "écran"};
			const entry = {structure: 1, market: 12, user: 3, key: "k3", state: "open"};
			let reads = 0;
			let held = null;
			let stored = {snapshots: [], entries: [entry]};

			context.SellingMarketDeviceStore = {
				readContact: () => {
					reads++;
					return (held === null) ? Promise.resolve({user: 3}) : new Promise(resolve => held.push(() => resolve({user: 3})));
				},
				getSnapshotsByMarket: () => Promise.resolve(stored.snapshots),
				getByUser: () => Promise.resolve(stored.entries),
				writeSnapshot: () => Promise.resolve(),
				deleteSent: () => Promise.resolve(),
				writeContact: () => Promise.resolve()
			};

			const reset = () => {
				Shell.kept = null;
				Shell.mounted = false;
				Shell.pending = null;
				Shell.saving = Promise.resolve(true);
			};

			const play = async () => {

				const kept = {};

				reset();
				await Shell.save(poste, "k3", false);
				kept.unarmed = Shell.kept;
				kept.unarmedReads = reads;

				reset();
				context.navigator = {};
				await Shell.save(poste, "k3", true);
				kept.noWorker = Shell.kept;
				kept.noWorkerReads = reads;
				context.navigator = {serviceWorker: {}};

				reset();
				await Shell.save(poste, "k3", true);
				kept.missing = Shell.kept;

				reset();
				stored.snapshots = [snapshot];
				await Shell.save(poste, "k3", true);
				kept.reopened = Shell.kept;
				reads = 0;
				await Shell.save(poste, "k3", true);
				kept.judgedAgain = reads;

				// Une lecture tenue pendant qu un écran se monte puis se garde, sans l offre
				reset();
				stored.snapshots = [];
				held = [];
				const late = Shell.save(poste, "k3", true);
				Shell.mount(node);
				await Shell.save(poste, "k3", false);
				held.forEach(release => release());
				await late;
				kept.overtakenByMount = Shell.kept;

				// Une lecture tenue pendant qu une autre garde la remplace
				reset();
				held = [];
				const older = Shell.save(poste, "k3", true);
				Shell.saving = Promise.resolve(true);
				Shell.kept = true;
				held.forEach(release => release());
				await older;
				kept.overtakenBySave = Shell.kept;
				held = null;

				// Une seconde garde pendant celle de l écran monté ne fait rien juger : l écran monté rend le verdict
				reset();
				let release = null;
				context.SellingMarketDeviceStore.deleteSent = () => new Promise(resolve => release = resolve);
				Shell.mount(node);
				const mounted = Shell.save(poste, "k3", false);
				const again = Shell.save(poste, "k3", true);
				await new Promise(resolve => setTimeout(resolve, 0));
				release();
				await mounted;
				await again;
				kept.mountedThenSavedAgain = Shell.kept;

				return kept;

			};

			play().then(emit);
		', json_encode([], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell', setup: $setup);

		$this->assertTrue($result['unarmed'], 'sans l\'offre, la page sans écran laisse vendre');
		$this->assertEquals(0, $result['unarmedReads'], 'sans l\'offre, rien ne se lit');
		$this->assertTrue($result['noWorker'], 'sans service worker, la page sans écran laisse vendre');
		$this->assertEquals(0, $result['noWorkerReads'], 'sans service worker, rien ne se lit');
		$this->assertFalse($result['missing'], 'sans instantané, la page sans écran ne laisse pas vendre');
		$this->assertTrue($result['reopened'], 'l\'instantané de la version du serveur laisse vendre');
		$this->assertEquals(0, $result['judgedAgain'], 'le verdict rendu ne se relit pas');
		$this->assertTrue($result['overtakenByMount'], 'une lecture tardive n\'écrase pas le verdict d\'un montage');
		$this->assertTrue($result['overtakenBySave'], 'une lecture tardive n\'écrase pas le verdict d\'une garde');
		$this->assertTrue($result['mountedThenSavedAgain'], 'une page qui a monté son écran ne juge pas comme une page sans écran');

	}

	/**
	 * Une mise en production pendant le marché : sur une page sans écran monté, la caisse se juge sur la version du
	 * service worker qui sert la page, celui de la version précédente tant que l'accueil n'a pas installé le suivant,
	 * et qui rouvre son propre écran. La page ne demande donc pas de charger une caisse qui se rouvre sans réseau.
	 * Une fois le service worker de la nouvelle version en place, l'instantané de la précédente ne suffit plus.
	 */
	public function testKeptWithoutMountFollowsTheWorkerAfterARelease(): void {

		$setup = '
			Object.assign(context, {
				setTimeout: setTimeout,
				URL: URL,
				location: {origin: "http://www.dev.test", pathname: "/caisse/12/articles"},
				navigator: {serviceWorker: {}},
				window: {},
				document: {getElementById: () => ({dataset: {version: "17", user: "3"}})}
			});
		';

		$result = MarketCalculationLib::evaluateByNode('
			const Shell = SellingMarketDeviceShell;
			const poste = {structure: 1, market: 12, user: 3};
			const entry = {structure: 1, market: 12, user: 3, key: "k3", state: "open"};
			let snapshots = [];

			context.SellingMarketDeviceStore = {
				readContact: () => Promise.resolve({user: 3}),
				getSnapshotsByMarket: () => Promise.resolve(snapshots),
				getByUser: () => Promise.resolve([entry])
			};

			const judge = async (worker, version) => {
				Shell.kept = null;
				Shell.mounted = false;
				Shell.pending = null;
				Shell.saving = Promise.resolve(true);
				context.navigator = {serviceWorker: (worker === null) ? {} : {controller: {scriptURL: "http://www.dev.test/caisse/service-worker.js?v="+ worker}}};
				snapshots = [{structure: 1, market: 12, user: 3, version: version, html: "écran"}];
				await Shell.save(poste, "k3", true);
				return Shell.kept;
			};

			const play = async () => ({
				previousWorker: await judge("16", "16"),
				newWorker: await judge("17", "17"),
				newWorkerOldSnapshot: await judge("17", "16"),
				noController: await judge(null, "16"),
				versions: [
					Shell.getWorkerVersion("http://www.dev.test/caisse/service-worker.js?v=16", "17"),
					Shell.getWorkerVersion("http://www.dev.test/caisse/service-worker.js", "17"),
					Shell.getWorkerVersion(null, "17")
				]
			});

			play().then(emit);
		', json_encode([], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell', setup: $setup);

		$this->assertTrue($result['previousWorker'], 'le service worker de la version précédente rouvre son écran : la page laisse vendre');
		$this->assertTrue($result['newWorker'], 'le service worker et l\'instantané de la nouvelle version');
		$this->assertFalse($result['newWorkerOldSnapshot'], 'le nouveau service worker ne rouvre pas l\'écran de la version précédente');
		$this->assertFalse($result['noController'], 'une page qu\'aucun service worker ne sert se juge sur la version du serveur');
		$this->assertEquals(['16', '17', '17'], $result['versions']);

	}

	/**
	 * L'écran monté présume son verdict, tant que sa garde n'a pas rendu le sien, de ce que l'appareil rouvrirait déjà
	 * sans réseau à cette adresse, la règle de judge() : une caisse chargée qu'on recharge s'ouvre sans attendre le
	 * serveur. La présomption ne rend jamais faux, ne touche ni un verdict déjà rendu ni le montage suivant, et la garde
	 * écrit le sien par-dessus. Une page sans écran monté ne présume rien.
	 */
	public function testMountedScreenPresumesWhatTheDeviceReopens(): void {

		$contact = ['user' => 3];

		$cases = [
			'version courante, poste de caisse ouvert' => [TRUE, $contact, [$this->getSnapshot(3)], [$this->getEntry(3)]],
			'version courante, fermeture demandée' => [TRUE, $contact, [$this->getSnapshot(3)], [$this->getEntry(3, ['state' => 'returning'])]],
			'sans l\'offre, sans instantané' => [FALSE, NULL, [], []],
			'aucun instantané' => [TRUE, $contact, [], [$this->getEntry(3)]],
			'instantané d\'une version plus ancienne' => [TRUE, $contact, [$this->getSnapshot(3, ['version' => '16'])], [$this->getEntry(3)]],
			'poste de caisse terminé' => [TRUE, $contact, [$this->getSnapshot(3)], [$this->getEntry(3, ['state' => 'ended'])]],
			'poste de caisse en cours de prise' => [TRUE, $contact, [$this->getSnapshot(3)], [$this->getEntry(3, ['state' => 'taking'])]],
			'instantané d\'un autre utilisateur' => [TRUE, $contact, [$this->getSnapshot(4)], [$this->getEntry(4)]],
			'aucun dernier utilisateur' => [TRUE, NULL, [$this->getSnapshot(3)], [$this->getEntry(3)]],
		];

		$expected = [
			'version courante, poste de caisse ouvert' => TRUE,
			'version courante, fermeture demandée' => TRUE,
			'sans l\'offre, sans instantané' => TRUE,
			'aucun instantané' => NULL,
			'instantané d\'une version plus ancienne' => NULL,
			'poste de caisse terminé' => NULL,
			'poste de caisse en cours de prise' => NULL,
			'instantané d\'un autre utilisateur' => NULL,
			'aucun dernier utilisateur' => NULL,
		];

		$setup = '
			Object.assign(context, {
				setTimeout: setTimeout,
				URL: URL,
				location: {origin: "http://www.dev.test", pathname: "/caisse/12/"},
				navigator: {serviceWorker: {}},
				window: {},
				document: {getElementById: () => null}
			});
		';

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const Shell = SellingMarketDeviceShell;
			const node = {
				dataset: {marketDeviceVersion: "17", marketDeviceWorker: "/caisse/service-worker.js?v=17", marketDeviceShell: "/caisse/coquille?v=17"},
				parentElement: {querySelector: () => ({innerHTML: "écran"}), renderInner: () => null}
			};
			let stored = {contact: null, snapshots: [], entries: []};
			let held = null;
			let reads = 0;

			context.SellingMarketDeviceStore = {
				readContact: () => {
					reads++;
					return (held === null) ? Promise.resolve(stored.contact) : new Promise(resolve => held.push(() => resolve(stored.contact)));
				},
				getSnapshotsByMarket: () => Promise.resolve(stored.snapshots),
				getByUser: () => Promise.resolve(stored.entries),
				writeSnapshot: () => Promise.resolve(),
				deleteSent: () => Promise.resolve()
			};

			const reset = () => {
				Shell.kept = null;
				Shell.mounted = false;
				Shell.pending = null;
				Shell.mounting = null;
				Shell.saving = Promise.resolve(true);
				context.navigator = {serviceWorker: {}};
			};

			const reopening = () => {
				stored = {contact: {user: 3}, snapshots: [input.snapshot], entries: [input.entry]};
			};

			const play = async () => {

				const results = {cases: {}};

				for(const [name, [offline, contact, snapshots, entries]] of Object.entries(input.cases)) {
					reset();
					stored = {contact: contact, snapshots: snapshots, entries: entries};
					Shell.mount(node);
					await Shell.presume(offline);
					results.cases[name] = Shell.kept;
				}

				// Sans service worker, rien ne se rouvre jamais sans réseau : la caisse vit en ligne
				reset();
				stored = {contact: null, snapshots: [], entries: []};
				context.navigator = {};
				Shell.mount(node);
				reads = 0;
				await Shell.presume(true);
				results.noWorker = Shell.kept;
				results.noWorkerReads = reads;

				// Une page sans écran monté ne présume rien, et ne lit rien
				reset();
				reopening();
				reads = 0;
				await Shell.presume(true);
				results.withoutMount = Shell.kept;
				results.withoutMountReads = reads;

				// Un verdict faux rendu par la garde pendant la lecture fait foi
				reset();
				reopening();
				held = [];
				Shell.mount(node);
				const presumedLate = Shell.presume(true);
				Shell.pending = null;
				Shell.kept = false;
				held.forEach(release => release());
				held = null;
				await presumedLate;
				results.afterRefusal = Shell.kept;

				// La présomption d un montage dépassé ne touche pas le suivant, qui ne rouvre rien
				reset();
				reopening();
				held = [];
				Shell.mount(node);
				const presumedOlder = Shell.presume(true);
				Shell.mount(node);
				stored = {contact: {user: 3}, snapshots: [], entries: [input.entry]};
				held.forEach(release => release());
				held = null;
				await presumedOlder;
				results.overtaken = Shell.kept;

				// La garde qui refuse l écran remplace la présomption
				reset();
				reopening();
				context.navigator = {serviceWorker: {register: () => Promise.reject(new TypeError("404"))}};
				Shell.mount(node);
				await Shell.presume(true);
				results.presumed = Shell.kept;
				await Shell.save({structure: 1, market: 12, user: 3}, "k3", true);
				results.saved = Shell.kept;

				return results;

			};

			play().then(emit);
		', json_encode(['cases' => $cases, 'snapshot' => $this->getSnapshot(3), 'entry' => $this->getEntry(3)], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell', setup: $setup);

		foreach($expected as $name => $kept) {
			$this->assertEquals($kept, $result['cases'][$name], $name);
		}

		$this->assertTrue($result['noWorker'], 'sans service worker, l\'écran monté n\'a rien à attendre');
		$this->assertEquals(0, $result['noWorkerReads'], 'sans service worker, rien ne se lit');
		$this->assertEquals(NULL, $result['withoutMount'], 'une page sans écran monté laisse juger son verdict (judge())');
		$this->assertEquals(0, $result['withoutMountReads'], 'une page sans écran monté ne lit rien');
		$this->assertFalse($result['afterRefusal'], 'la présomption n\'écrase pas le refus de la garde');
		$this->assertEquals(NULL, $result['overtaken'], 'la présomption d\'un montage dépassé ne touche pas le suivant');
		$this->assertTrue($result['presumed'], 'l\'écran que l\'appareil rouvre est présumé gardé');
		$this->assertFalse($result['saved'], 'la garde qui refuse l\'écran remplace la présomption');

	}

	/**
	 * Le service worker n'attend le réseau au-delà de son délai que si la coquille rouvrirait un écran : celui du
	 * dernier utilisateur vu, sur ce marché. L'écran d'un autre utilisateur du même marché n'y compte pas.
	 */
	public function testContactSnapshotFollowsTheLastUser(): void {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));

			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);

			const Store = context.SellingMarketDeviceStore;

			const request = result => {
				const value = {result: result, onsuccess: null};
				setTimeout(() => value.onsuccess?.(), 0);
				return value;
			};

			Store.run = (names, mode, callback) => {
				const testCase = Store.testCase;
				const stores = {
					contact: {get: () => request(testCase.contact ?? undefined)},
					snapshot: {index: () => ({getAllKeys: user => request(testCase.keys.filter(key => key[2] === user))})}
				};
				const value = callback(stores);
				return new Promise(resolve => setTimeout(() => resolve(value), 10));
			};
		';

		$cases = [
			'écran du dernier utilisateur' => [['user' => 3], [[1, 12, 3]], TRUE],
			'écran d\'un autre utilisateur du marché' => [['user' => 3], [[1, 12, 4]], FALSE],
			'écran du dernier utilisateur sur un autre marché' => [['user' => 3], [[1, 13, 3]], FALSE],
			'aucun contact' => [NULL, [[1, 12, 3]], FALSE],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const results = {};
			const play = async () => {
				for(const [name, [contact, keys]] of Object.entries(input.cases)) {
					context.SellingMarketDeviceStore.testCase = {contact: contact, keys: keys};
					results[name] = await context.SellingMarketDeviceStore.hasContactSnapshot(12);
				}
			};
			play().then(() => emit(results));
		', json_encode(['cases' => $cases], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell', setup: $setup);

		foreach($cases as $name => $case) {
			$this->assertEquals($case[2], $result[$name], $name);
		}

	}

	/**
	 * L'écran gardé retire de l'appareil les ventes reçues qu'il porte, après s'être écrit, et seulement celles-là : une
	 * vente reçue après le rendu reste, pour que l'écran rouvert sans réseau la compte, et rien de la file n'est touché.
	 * Un écran déjà gardé ne se réécrit pas, et sans l'offre qui encaisse sans réseau aucun ne se garde.
	 */
	public function testSaveRemovesSalesTheScreenCarries(): void {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const journal = [];
			let sales = input.sales;

			Object.assign(context, {setTimeout: setTimeout, navigator: {serviceWorker: {}}});

			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);

			const Store = context.SellingMarketDeviceStore;

			const request = result => {
				const value = {result: result, onsuccess: null};
				setTimeout(() => value.onsuccess?.(), 0);
				return value;
			};

			Store.notify = () => null;
			Store.run = (names, mode, callback) => {
				journal.push(names.join(","));
				const value = callback({
					snapshot: {put: snapshot => journal.push("put:" + snapshot.html.length)},
					sale: {
						index: () => ({getAll: key => request(sales.filter(sale => sale.key === key))}),
						delete: key => { sales = sales.filter(sale => JSON.stringify([sale.key, sale.sequence]) !== JSON.stringify(key)); }
					}
				});
				return new Promise(resolve => setTimeout(() => resolve(value), 10));
			};
		';

		$html = '<div class="market-sales-list"><a href="/x" id="market-sale-91" class="market-sales-item">a</a><a href="/y" id="market-sale-17" class="market-sales-item">b</a></div><span id="market-sales-count-12">2</span>';

		$sales = [
			['key' => 'k3', 'sequence' => 1, 'state' => 'sent', 'saleId' => 91],
			['key' => 'k3', 'sequence' => 2, 'state' => 'sent', 'saleId' => 92],
			['key' => 'k3', 'sequence' => 3, 'state' => 'queued', 'saleId' => NULL],
			['key' => 'k3', 'sequence' => 4, 'state' => 'refused', 'saleId' => NULL],
			['key' => 'k9', 'sequence' => 1, 'state' => 'sent', 'saleId' => 17],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const Shell = SellingMarketDeviceShell;
			const poste = {structure: 1, market: 12, user: 3};
			const results = {};
			// Le service worker de la version de l\'écran est actif : son attente est éprouvée par testSnapshotWaitsForTheWorkerOfItsVersion()
			Shell.install = () => Promise.resolve(true);
			const play = async () => {
				for(const offline of [true, false]) {
					journal.length = 0;
					sales = input.sales;
					Shell.pending = {html: input.html, version: "17", worker: "/caisse/service-worker.js?v=17", shell: "/caisse/coquille?v=17"};
					await Shell.save(poste, "k3", offline);
					await Shell.save(poste, "k3", offline);
					results[offline ? "offre" : "sans offre"] = {journal: [...journal], sales: sales.map(sale => sale.key + ":" + sale.sequence)};
				}
			};
			play().then(() => emit({ids: Shell.getSaleIds(input.html), results: results}));
		', json_encode(['html' => $html, 'sales' => $sales], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell', setup: $setup);

		$this->assertEquals([91, 17], $result['ids'], 'les ventes de la liste du serveur, sans le compteur');
		$this->assertEquals(['snapshot', 'put:'.mb_strlen($html), 'sale'], $result['results']['offre']['journal'], 'l\'écran s\'écrit, puis les ventes qu\'il porte partent, une seule fois');
		$this->assertEquals(['sale'], $result['results']['sans offre']['journal'], 'sans l\'offre, aucun écran ne se garde, et les ventes qu\'il porte partent quand même (R13a)');

		foreach($result['results'] as $name => $case) {
			$this->assertEquals(['k3:2', 'k3:3', 'k3:4', 'k9:1'], $case['sales'], $name.' : seule la vente reçue de ce service que l\'écran porte part');
		}

	}

	/**
	 * Le défaut du F5 sans réseau (lot R15a, diagnostic-f5.md) : l'appareil tient un service worker de la version
	 * précédente, inscrit à l'adresse sans version d'avant ce lot, et la caisse est rendue dans la version suivante.
	 * L'écran ne s'écrit qu'une fois actif le service worker de sa version, sa coquille en cache, et la coquille
	 * de ce service worker le rouvre alors. Tant que ce n'est pas le cas, l'écran gardé et les ventes reçues restent
	 * ceux du montage précédent, et le service worker en place, que rien n'a remplacé, le rouvre. Le conteneur des
	 * service workers est doublé comme le décrit la spécification : `register()` à l'adresse du service worker le plus
	 * récent ne fait rien, une autre adresse installe le script, tout ou rien, et l'activation efface les caches des
	 * autres versions. Le serveur refuse le script d'une version qui n'est plus la sienne, comme la route
	 * (`MarketDeviceLib::isWorkerServed()`). Un navigateur sans service worker garde la caisse en ligne, comme avant ce
	 * lot : rien ne s'y garde pour la coquille, les ventes reçues partent, et la prise quitte son panneau.
	 */
	public function testSnapshotWaitsForTheWorkerOfItsVersion(): void {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const origin = "http://www.dev.test";
			const state = {};

			const request = result => {
				const value = {result: result, onsuccess: null};
				setTimeout(() => value.onsuccess?.(), 0);
				return value;
			};

			const getWorker = (url, workerState) => {
				const listeners = [];
				return {
					scriptURL: origin + url,
					state: workerState,
					addEventListener: (type, listener) => listeners.push(listener),
					removeEventListener: (type, listener) => listeners.splice(listeners.indexOf(listener), 1),
					move(workerState) {
						this.state = workerState;
						[...listeners].forEach(listener => listener());
					}
				};
			};

			const getShellCache = version => new Map([[origin + "/caisse/coquille?v=" + version, "coquille " + version]]);

			const register = url => {

				state.journal.push("register:" + url);

				const registration = state.registration;
				const newest = registration.installing ?? registration.waiting ?? registration.active;

				if(newest !== null && newest.scriptURL === origin + url) {
					return Promise.resolve(registration);
				}

				// Le serveur ne sert que le script de sa version au moment de la lecture
				const version = state.case.served;

				if(new URL(origin + url).searchParams.get("v") !== version) {
					return Promise.reject(new TypeError("404 pour " + url));
				}

				const worker = getWorker(url, "installing");
				registration.installing = worker;

				setTimeout(() => {

					registration.installing = null;

					if(state.case.install === "fails") {
						worker.move("redundant");
						return;
					}

					state.caches.set("selling-caisse-" + version, getShellCache(version));
					worker.move("installed");

					// skipWaiting(), puis activate() qui efface les caches des autres versions
					registration.active = worker;
					state.version = version;
					worker.move("activating");
					[...state.caches.keys()].filter(name => name !== "selling-caisse-" + version).forEach(name => state.caches.delete(name));
					state.journal.push("activated:" + url);
					worker.move("activated");

				}, 20);

				return Promise.resolve(registration);

			};

			Object.assign(context, {
				setTimeout: setTimeout,
				URL: URL,
				location: {origin: origin},
				navigator: {serviceWorker: {register: register}},
				caches: {match: (url, options) => Promise.resolve(state.caches.get(options.cacheName)?.get(url))}
			});

			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);

			const Store = context.SellingMarketDeviceStore;

			Store.notify = () => null;
			Store.run = (names, mode, callback) => {
				const value = callback({
					snapshot: {put: snapshot => {
						state.journal.push("put:" + snapshot.version);
						state.snapshots = state.snapshots.filter(kept => kept.market !== snapshot.market || kept.user !== snapshot.user).concat([snapshot]);
					}},
					sale: {
						index: () => ({getAll: key => request(state.sales.filter(sale => sale.key === key))}),
						delete: key => {
							state.journal.push("delete:" + key[1]);
							state.sales = state.sales.filter(sale => JSON.stringify([sale.key, sale.sequence]) !== JSON.stringify(key));
						}
					}
				});
				return new Promise(resolve => setTimeout(() => resolve(value), 10));
			};
		';

		$worker16 = '/caisse/service-worker.js';
		$worker17 = '/caisse/service-worker.js?v=17';

		$cases = [
			'service worker de la version précédente' => ['active' => [$worker16, '16'], 'served' => '17', 'install' => 'works'],
			'installation échouée' => ['active' => [$worker16, '16'], 'served' => '17', 'install' => 'fails'],
			'serveur passé à la version suivante' => ['active' => [$worker16, '16'], 'served' => '18', 'install' => 'works'],
			'service worker de la version déjà actif' => ['active' => [$worker17, '17'], 'served' => '17', 'install' => 'works'],
			'service worker de la version sans sa coquille' => ['active' => [$worker17, '17'], 'served' => '17', 'install' => 'works', 'cached' => FALSE],
			'navigateur sans service worker' => ['active' => [$worker16, '16'], 'served' => '17', 'install' => 'works', 'worker' => FALSE],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const Shell = SellingMarketDeviceShell;
			const poste = {structure: 1, market: 12, user: 3};
			const entries = [{structure: 1, market: 12, user: 3, key: "k3", state: "open"}];
			const results = {};
			const play = async () => {
				for(const [name, testCase] of Object.entries(input.cases)) {

					const [url, version] = testCase.active;

					state.case = testCase;
					state.journal = [];
					state.registration = {installing: null, waiting: null, active: getWorker(url, "activated")};
					state.version = version;
					state.caches = (testCase.cached === false) ? new Map() : new Map([["selling-caisse-" + version, getShellCache(version)]]);
					context.navigator = (testCase.worker === false) ? {} : {serviceWorker: {register: register}};
					state.snapshots = [{structure: 1, market: 12, user: 3, version: version, html: "écran " + version}];
					state.sales = [{key: "k3", sequence: 1, state: "sent", saleId: 91}];

					Shell.pending = {html: input.html, version: "17", worker: "/caisse/service-worker.js?v=17", shell: "/caisse/coquille?v=17"};

					const saved = await Shell.save(poste, "k3", true);
					const reopened = Shell.choose("/caisse/12/", state.version, {user: 3}, state.snapshots, entries);

					results[name] = {
						saved: saved,
						journal: state.journal,
						snapshot: state.snapshots[0].version,
						reopened: (reopened === null) ? null : reopened.version,
						sales: state.sales.length
					};

				}
			};
			play().then(() => emit(results));
		', json_encode(['cases' => $cases, 'html' => '<a id="market-sale-91"></a>'], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell', setup: $setup);

		$name = 'service worker de la version précédente';
		$this->assertEquals(['register:'.$worker17, 'activated:'.$worker17, 'put:17', 'delete:1'], $result[$name]['journal'], $name.' : l\'adresse versionnée installe le service worker de la version, et l\'écran ne s\'écrit qu\'après son activation');
		$this->assertTrue($result[$name]['saved'], $name);
		$this->assertEquals('17', $result[$name]['reopened'], $name.' : la coquille du service worker passé à la version rouvre l\'écran');

		$name = 'installation échouée';
		$this->assertEquals(['register:'.$worker17], $result[$name]['journal'], $name.' : rien ne s\'écrit ni ne part');
		$this->assertFalse($result[$name]['saved'], $name);
		$this->assertEquals('16', $result[$name]['snapshot'], $name.' : l\'écran du montage précédent reste');
		$this->assertEquals('16', $result[$name]['reopened'], $name.' : la coquille restée en place le rouvre');
		$this->assertEquals(1, $result[$name]['sales'], $name.' : la vente reçue que l\'écran gardé ne porte pas reste sur l\'appareil');

		$name = 'serveur passé à la version suivante';
		$this->assertEquals(['register:'.$worker17], $result[$name]['journal'], $name.' : le script de la version 17 est refusé, rien ne s\'installe');
		$this->assertFalse($result[$name]['saved'], $name);
		$this->assertEquals('16', $result[$name]['snapshot'], $name.' : aucun écran que rien ne rouvrirait ne s\'écrit');
		$this->assertEquals('16', $result[$name]['reopened'], $name.' : le service worker 16, resté en place avec sa coquille, rouvre l\'écran gardé');
		$this->assertEquals(1, $result[$name]['sales'], $name);

		$name = 'service worker de la version déjà actif';
		$this->assertEquals(['register:'.$worker17, 'put:17', 'delete:1'], $result[$name]['journal'], $name.' : l\'inscription à la même adresse ne réinstalle rien');
		$this->assertTrue($result[$name]['saved'], $name);
		$this->assertEquals('17', $result[$name]['reopened'], $name);

		$name = 'service worker de la version sans sa coquille';
		$this->assertEquals(['register:'.$worker17], $result[$name]['journal'], $name.' : aucun écran ne s\'écrit sans la coquille qui le rouvrirait');
		$this->assertFalse($result[$name]['saved'], $name);
		$this->assertEquals(1, $result[$name]['sales'], $name);

		$name = 'navigateur sans service worker';
		$this->assertEquals(['delete:1'], $result[$name]['journal'], $name.' : rien ne s\'inscrit ni ne se garde, et la vente reçue que l\'écran porte part, comme avant le lot');
		$this->assertTrue($result[$name]['saved'], $name.' : la prise quitte son panneau');

	}

	/**
	 * Le script du service worker n'est servi que pour la version du serveur, comme la coquille, sauf à l'adresse sans
	 * version d'avant le lot R15a et pour le script de fin, qui doit atteindre toutes les inscriptions.
	 */
	public function testWorkerServedOnlyForTheVersionOfTheServer(): void {

		$version = MarketDeviceLib::getVersion();

		$this->assertTrue(MarketDeviceLib::isWorkerServed($version, TRUE), 'la version du serveur');
		$this->assertFalse(MarketDeviceLib::isWorkerServed($version.'0', TRUE), 'une autre version');
		$this->assertFalse(MarketDeviceLib::isWorkerServed('', TRUE), 'une version vide');
		$this->assertTrue(MarketDeviceLib::isWorkerServed(NULL, TRUE), 'l\'adresse sans version');
		$this->assertTrue(MarketDeviceLib::isWorkerServed($version.'0', FALSE), 'le script de fin, quelle que soit la version');

	}

	/**
	 * Le désarmement d'une caisse sans l'offre (lot R13a), sur le vrai `eraseStructure()` d'une base doublée. Seule la
	 * structure de la caisse perd ses écrans gardés, de tous ses marchés et utilisateurs. Le service worker de
	 * `/caisse/`, les caches `selling-caisse-*` et le dernier contact ne partent que si aucune autre structure ne garde
	 * d'écran, et la caisse réinscrira alors le service worker pour une structure qui a l'offre (`save()`). Aucun autre magasin
	 * n'est ouvert : la file, les ventes en cours, les postes et leur CryptoKey restent, et la file part ensuite par
	 * `doSend` (`MarketDeviceSession`). Le second rendu de la page ne refait rien.
	 */
	public function testDisarmKeepsWhatSells(): void {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const origin = "http://www.dev.test";
			const state = {};

			const request = result => {
				const value = {result: result, onsuccess: null};
				setTimeout(() => value.onsuccess?.(), 0);
				return value;
			};

			Object.assign(context, {
				setTimeout: setTimeout,
				location: {origin: origin},
				navigator: {
					serviceWorker: {
						getRegistrations: () => Promise.resolve(["/autre/", "/caisse/"].map(scope => ({
							scope: origin + scope,
							unregister: () => {
								state.journal.push("unregister:" + scope);
								return Promise.resolve(true);
							}
						})))
					}
				},
				caches: {
					keys: () => Promise.resolve(["selling-caisse-17", "selling-coupure-dev", "mapbox-tiles"]),
					delete: name => {
						state.journal.push("delete:" + name);
						return Promise.resolve(true);
					}
				}
			});

			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);

			const Store = context.SellingMarketDeviceStore;

			Store.run = (names, mode, callback) => {
				state.journal.push("run:" + names.join(","));
				const value = callback({
					snapshot: {
						getAllKeys: () => request(state.snapshots.map(key => JSON.parse(key))),
						delete: key => { state.snapshots = state.snapshots.filter(kept => kept !== JSON.stringify(key)); }
					},
					contact: {delete: () => { state.contact = null; }}
				});
				return new Promise(resolve => setTimeout(() => resolve(value), 10));
			};
		';

		$cases = [
			'seule structure gardée' => [[[1, 12, 3], [1, 13, 4]], ['run:snapshot,contact', 'unregister:/caisse/', 'delete:selling-caisse-17'], [], NULL],
			'autre structure gardée' => [[[1, 12, 3], [2, 20, 3]], ['run:snapshot,contact'], [[2, 20, 3]], ['user' => 3]],
			'rien de gardé' => [[], ['run:snapshot,contact', 'unregister:/caisse/', 'delete:selling-caisse-17'], [], NULL],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const Shell = SellingMarketDeviceShell;
			const results = {};
			const play = async () => {
				for(const [name, [snapshots]] of Object.entries(input.cases)) {
					state.journal = [];
					state.snapshots = snapshots.map(key => JSON.stringify(key));
					state.contact = {user: 3};
					Shell.disarmed.clear();
					await Shell.disarm({structure: 1, market: 12, user: 3});
					const first = [...state.journal];
					await Shell.disarm({structure: 1, market: 12, user: 3});
					results[name] = {
						journal: first,
						again: state.journal.length - first.length,
						kept: state.snapshots.map(key => JSON.parse(key)),
						contact: state.contact
					};
				}
			};
			play().then(() => emit(results));
		', json_encode(['cases' => $cases], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceShell', setup: $setup);

		foreach($cases as $name => [, $journal, $kept, $contact]) {
			$this->assertEquals($journal, $result[$name]['journal'], $name.' : seuls les écrans et le contact s\'ouvrent, puis le service worker et les caches de la caisse partent s\'il ne reste rien');
			$this->assertEquals($kept, $result[$name]['kept'], $name.' : écrans restants');
			$this->assertEquals($contact, $result[$name]['contact'], $name.' : dernier contact');
			$this->assertEquals(0, $result[$name]['again'], $name.' : le rendu suivant ne refait rien');
		}

	}

	/**
	 * L'ordre de la déconnexion, sur le vrai `eraseUser()` d'une base doublée : ce qui rouvre l'écran est effacé avant
	 * que la déconnexion reparte, avec une vente en attente confirmée comme sans vente, et la coquille ne rouvre
	 * ensuite plus rien, alors que le poste et sa file restent. Une confirmation refusée n'efface rien ; un effacement
	 * en échec ou sans fin ne retient pas la déconnexion. Les ventes reçues du vendeur partent avec ses écrans, sans
	 * qu'aucune vente qui attend, part ou a été refusée ne soit touchée (H11).
	 */
	public function testLogoutErasesBeforeLeaving(): void {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

			const state = {journal: []};

			Object.assign(context, {
				setTimeout: setTimeout,
				window: {indexedDB: {}, addEventListener() {}},
				document: {getElementById: () => ({dataset: {user: "3", waitingOne: "{value}", waitingMany: "{value}"}})},
				confirm: () => {
					state.journal.push("confirm");
					return state.case.confirm;
				}
			});

			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);
			vm.runInContext(readFileSync('.json_encode(self::MODULE).', "utf8") + ";globalThis.SellingMarketDeviceShell = SellingMarketDeviceShell;", context);

			const Store = context.SellingMarketDeviceStore;

			// Une requête IndexedDB doublée : son résultat arrive après le tour courant
			const request = result => {
				const value = {result: result, onsuccess: null};
				setTimeout(() => value.onsuccess?.(), 0);
				return value;
			};

			const stores = {
				snapshot: {
					index: () => ({getAllKeys: user => request([...state.snapshots.keys()].filter(key => JSON.parse(key)[2] === user).map(key => JSON.parse(key)))}),
					delete: key => state.snapshots.delete(JSON.stringify(key))
				},
				contact: {
					get: () => request(state.contact ?? undefined),
					delete: () => { state.contact = null; }
				},
				sale: {
					index: () => ({getAll: user => request(state.sales.filter(sale => sale.user === user))}),
					delete: key => { state.sales = state.sales.filter(sale => JSON.stringify([sale.key, sale.sequence]) !== JSON.stringify(key)); }
				}
			};

			Store.run = (names, mode, callback) => {

				if(state.case.erase === "fails") {
					return Promise.reject(new Error("QuotaExceededError"));
				}

				if(state.case.erase === "hangs") {
					return new Promise(() => null);
				}

				state.journal.push("erase:start");
				const value = callback(stores);
				return sleep(50).then(() => {
					state.journal.push("erase:done");
					return value;
				});

			};
		';

		$cases = [
			'vente en attente confirmée' => ['waiting' => 1, 'confirm' => TRUE, 'erase' => 'works'],
			'sans vente en attente' => ['waiting' => 0, 'confirm' => TRUE, 'erase' => 'works'],
			'confirmation refusée' => ['waiting' => 2, 'confirm' => FALSE, 'erase' => 'works'],
			'effacement en échec' => ['waiting' => 0, 'confirm' => TRUE, 'erase' => 'fails'],
			'effacement sans fin' => ['waiting' => 0, 'confirm' => TRUE, 'erase' => 'hangs'],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const Logout = SellingMarketDeviceLogout;
			Logout.floor = 200;
			Logout.eraseTimeout = 200;

			const results = {};

			const play = async () => {

				for(const [name, testCase] of Object.entries(input.cases)) {

					state.case = testCase;
					state.journal = [];
					state.contact = {user: 3};
					state.snapshots = new Map([
						[JSON.stringify([1, 12, 3]), {html: "écran de 3"}],
						[JSON.stringify([1, 13, 3]), {html: "écran de 3"}],
						[JSON.stringify([1, 12, 4]), {html: "écran de 4"}]
					]);
					state.sales = ["queued", "sending", "refused", "setAside", "sent"].map((saleState, index) => ({key: "k3", sequence: index + 1, user: 3, state: saleState}));
					state.sales.push({key: "k4", sequence: 1, user: 4, state: "sent"});

					Logout.guard = () => {
						state.journal.push("guard");
						return Promise.resolve(testCase.waiting);
					};

					await new Promise(resolve => {
						Logout.intercept({preventDefault() {}, stopImmediatePropagation() {}}, () => {
							state.journal.push("replay");
							resolve();
						});
						// Une déconnexion refusée ne rejoue rien
						setTimeout(resolve, 1000);
					});

					const snapshots = [...state.snapshots.keys()].map(key => JSON.parse(key)).map(([structure, market, user]) => ({structure: structure, market: market, user: user, version: "17"}));
					const entries = [{structure: 1, market: 12, user: 3, state: "open"}];

					results[name] = {
						journal: state.journal,
						kept: [...state.snapshots.keys()],
						contact: state.contact,
						sales: state.sales.map(sale => sale.key + ":" + sale.state),
						reopened: context.SellingMarketDeviceShell.choose("/caisse/12/", "17", state.contact, snapshots, entries) !== null
					};

				}

			};

			play().then(() => emit(results));
		', json_encode(['cases' => $cases], JSON_THROW_ON_ERROR), module: self::LOGOUT, class: 'SellingMarketDeviceLogout', setup: $setup);

		foreach(['vente en attente confirmée', 'sans vente en attente'] as $name) {

			$case = $result[$name];

			$this->assertEquals(['erase:start', 'erase:done', 'replay'], array_values(array_diff($case['journal'], ['guard', 'confirm'])), $name.' : effacé avant de repartir');
			$this->assertEquals([json_encode([1, 12, 4])], $case['kept'], $name.' : seul l\'écran d\'un autre utilisateur reste');
			$this->assertEquals(NULL, $case['contact'], $name);
			$this->assertEquals(['k3:queued', 'k3:sending', 'k3:refused', 'k3:setAside', 'k4:sent'], $case['sales'], $name.' : seules les ventes reçues du vendeur partent, la file reste');
			$this->assertFalse($case['reopened'], $name.' : la coquille ne rouvre plus rien');

		}

		$this->assertEquals(['guard', 'confirm'], $result['confirmation refusée']['journal']);
		$this->assertEquals(['user' => 3], $result['confirmation refusée']['contact']);
		$this->assertEquals(6, count($result['confirmation refusée']['sales']), 'une déconnexion refusée n\'efface aucune vente');
		$this->assertTrue($result['confirmation refusée']['reopened']);

		$this->assertEquals(['guard', 'replay'], $result['effacement en échec']['journal']);
		$this->assertEquals(['guard', 'replay'], $result['effacement sans fin']['journal']);

	}

}
?>
