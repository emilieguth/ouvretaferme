<?php
namespace selling;

/**
 * Le garde de la déconnexion (chantier caisse, lot L3c-file), joué sous node depuis `marketDeviceLogout.js` sur le
 * vrai `marketDeviceStore.js`, dont seuls `eraseEnded()` et `eraseEntry()` jouent pour de vrai, sur une base
 * doublée, et sur un envoi doublé dont chaque geste prend le temps que le cas lui donne.
 *
 * Ce qui est éprouvé : l'effacement des postes ne part qu'une fois leurs rendus finis, même quand l'envoi de la file
 * a pris tout le délai ou qu'un autre onglet tient le verrou du poste ; sinon il retirerait la CryptoKey d'un poste
 * avant que son rendu soit scellé. Un poste dont le rendu n'est pas arrivé reste, en fermeture demandée, pour la
 * reprise suivante (arbitrage du chef du 18/10).
 *
 * Lancement : dev/test package=selling file=MarketDeviceLogout
 */
class MarketDeviceLogoutTest extends MarketDeviceNodeFixtureTest {

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceLogout.js';
	const STORE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceStore.js';
	const QUEUE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceQueue.js';
	const DRAFT = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceDraft.js';

	/**
	 * Chaque cas pose les entrées du vendeur 3, la durée de l'envoi forcé, celle d'attente du verrou du poste et
	 * l'issue du rendu de chaque entrée, puis rend ce que le rendu a lu et ce qui reste après la déconnexion.
	 */
	protected function evaluate(array $cases): array {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

			Object.assign(context, {
				setTimeout: setTimeout,
				clearTimeout: clearTimeout,
				window: {addEventListener() {}},
				document: {getElementById: () => null}
			});

			vm.runInContext(readFileSync('.json_encode(self::DRAFT).', "utf8") + ";globalThis.SellingMarketDeviceDraft = SellingMarketDeviceDraft;", context);
			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);

			const Store = context.SellingMarketDeviceStore;
			const state = {service: new Map(), drafts: new Map(), journal: []};
			const getKey = entry => JSON.stringify([entry.structure, entry.market, entry.user]);
			const getDraftKey = draft => [draft.structure, draft.market, draft.user, draft.id];
			const getDrafts = key => [...state.drafts.values()].filter(draft => getKey(draft) === JSON.stringify(key));

			// Une requête IndexedDB doublée : son résultat arrive après le tour courant, dans l\'ordre des demandes
			const request = result => {
				const value = {result: result, onsuccess: null};
				setTimeout(() => value.onsuccess?.(), 0);
				return value;
			};

			const stores = {
				service: {
					index: () => ({getAll: user => request([...state.service.values()].filter(entry => entry.user === user))}),
					delete: key => state.service.delete(JSON.stringify(key))
				},
				sale: {index: () => ({getAll: () => request([])}), delete() {}},
				// Les ventes en cours rangées sous leur clé, et leur index par poste, comme la base les range
				draft: {
					get: key => request(state.drafts.get(JSON.stringify(key))),
					index: () => ({
						getAll: key => request(getDrafts(key)),
						getAllKeys: key => request(getDrafts(key).map(getDraftKey))
					}),
					delete: key => state.drafts.delete(JSON.stringify(key))
				},
				snapshot: {delete() {}}
			};

			// Une transaction rend le résultat de la requête que le rappel lui rend, comme le vrai run()
			Store.run = (names, mode, callback) => {
				const value = callback(stores);
				return sleep(20).then(() => (value?.onsuccess === undefined) ? value : value.result);
			};
			Store.notify = () => null;
			Store.getByUser = user => sleep(1).then(() => [...state.service.values()].filter(entry => entry.user === user).map(entry => ({...entry})));
			Store.getSalesByUser = () => sleep(1).then(() => []);
			Store.wake = () => sleep(1);

			const eraseEnded = Store.eraseEnded.bind(Store);
			Store.eraseEnded = user => {
				state.journal.push("erase:" + state.pending);
				return eraseEnded(user);
			};

			context.SellingMarketDeviceSend = {
				flush: () => sleep(state.case.flush).then(() => 0),
				lockPoste: (entry, callback) => sleep(state.case.lock).then(callback),
				returnService: entry => {

					state.pending++;

					const current = state.service.get(getKey(entry));

					if(current === undefined || current.id === undefined) {
						state.pending--;
						return Promise.resolve("returned");
					}

					// Une carte qui attend retient le poste avant que le tirage se ferme (testChargingHoldsTheReturn())
					if(state.case.outcome[current.market] === "charging") {
						state.pending--;
						return Promise.resolve("charging");
					}

					current.state = "returning";

					// Le temps que doReturn met sur le réseau
					return sleep(100).then(() => {

						const read = state.service.get(getKey(entry));
						state.journal.push("read:" + current.market + ":" + (read === undefined ? "absent" : "present"));
						state.pending--;

						if(read === undefined) {
							return "returned";
						}

						if(state.case.outcome[current.market] === "returned") {
							state.service.delete(getKey(entry));
							return "returned";
						}

						return "offline";

					});

				}
			};
		';

		return MarketCalculationLib::evaluateByNode('
			const Logout = SellingMarketDeviceLogout;
			Logout.timeout = 500;
			Logout.floor = 200;

			const results = {};

			const play = async () => {

				for(const [name, testCase] of Object.entries(input.cases)) {

					state.case = testCase;
					state.pending = 0;
					state.journal = [];
					state.service = new Map(testCase.entries.map(entry => [getKey(entry), {...entry}]));
					state.drafts = new Map(testCase.drafts.map(draft => [JSON.stringify(getDraftKey(draft)), {...draft}]));

					const waiting = await Logout.guard(3);

					// Ce qui tourne encore après la déconnexion relâchée finit avant le constat
					await sleep(1000);

					// Ce que lit ensuite chaque vendeur sur le premier marché, le vendeur 3 qui se reconnecte et le vendeur 4
					const read = async user => {
						const context = {structure: 1, market: 1, user: user};
						const drafts = await Store.getDrafts(context);
						return {drafts: drafts.map(draft => draft.id), charges: drafts.map(draft => draft.charge), draft: await Store.readDraft(context, 5)};
					};

					results[name] = {
						waiting: waiting,
						journal: state.journal,
						kept: [...state.service.values()].map(entry => entry.market + ":" + entry.state),
						read: {3: await read(3), 4: await read(4)}
					};

				}

			};

			play().then(() => emit(results));
		', json_encode(['cases' => array_map(fn(array $case): array => $case + ['drafts' => []], $cases)], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceLogout', setup: $setup);

	}

	/**
	 * Lot R13c : `touch()` se joue sur chaque page connectée d'un compte de la caisse sur appareil. Un IndexedDB coupé
	 * (`null`) ou interdit (un accès qui lève) n'en fait sortir aucune exception, qui ferait tomber les onrender suivants
	 * de la page ; une base présente reçoit le dernier contact, ce qui montre que le banc sait le voir.
	 */
	public function testTouchThrowsNothing(): void {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const journal = [];

			Object.assign(context, {
				setTimeout: setTimeout,
				window: {addEventListener() {}},
				document: {getElementById: () => null},
				SellingMarketDeviceSend: {readTimeout: node => journal.push("timeout")},
				SellingMarketDeviceStore: {
					databaseName: "selling-market-device",
					writeContact: user => {
						journal.push("contact:" + user);
						return Promise.resolve();
					}
				}
			});
		';

		$result = MarketCalculationLib::evaluateByNode('
			const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
			const results = {};

			const play = async () => {

				for(const name of ["base présente", "null", "accès qui lève"]) {

					journal.length = 0;

					if(name === "base présente") {
						const factory = {databases: () => Promise.resolve([{name: "selling-market-device"}])};
						context.window.indexedDB = factory;
						context.indexedDB = factory;
					} else if(name === "null") {
						context.window.indexedDB = null;
						context.indexedDB = null;
					} else {
						const forbidden = {get() { throw new Error("SecurityError"); }, configurable: true};
						Object.defineProperty(context.window, "indexedDB", forbidden);
						Object.defineProperty(context, "indexedDB", forbidden);
					}

					let thrown = null;

					try {
						SellingMarketDeviceLogout.touch({dataset: {user: "3", sendTimeout: "30"}});
					} catch(error) {
						thrown = error.message;
					}

					await sleep(20);

					results[name] = {thrown: thrown, journal: [...journal]};

				}

			};

			play().then(() => emit(results));
		', '{}', module: self::MODULE, class: 'SellingMarketDeviceLogout', setup: $setup);

		$this->assertEquals(['thrown' => NULL, 'journal' => ['timeout', 'contact:3']], $result['base présente'], 'une base présente reçoit le dernier contact');
		$this->assertEquals(['thrown' => NULL, 'journal' => ['timeout']], $result['null'], 'IndexedDB coupé, aucune exception et aucun contact');
		$this->assertEquals(['thrown' => NULL, 'journal' => ['timeout']], $result['accès qui lève'], 'IndexedDB interdit, aucune exception et aucun contact');

	}

	protected function getEntry(int $market, array $properties = []): array {
		return $properties + ['structure' => 1, 'market' => $market, 'user' => 3, 'key' => 'k'.$market, 'id' => 9 + $market, 'state' => 'open'];
	}

	/**
	 * R1 du relecteur : l'envoi de la file prend presque tout le délai (470 ms sur 500), ou un autre onglet tient le
	 * verrou du poste au-delà du délai. Le rendu lit toujours son entrée, et l'effacement ne part qu'après lui.
	 */
	public function testEraseWaitsForTheReturns(): void {

		$result = $this->evaluate([
			'envoi lent' => ['flush' => 470, 'lock' => 0, 'outcome' => [2 => 'returned'], 'entries' => [$this->getEntry(2)]],
			'verrou tenu ailleurs' => ['flush' => 100, 'lock' => 600, 'outcome' => [2 => 'returned'], 'entries' => [$this->getEntry(2)]],
		]);

		foreach($result as $name => $case) {

			$this->assertEquals(0, $case['waiting'], $name);
			$this->assertEquals(['read:2:present', 'erase:0'], $case['journal'], $name.' : le rendu lit son entrée, l\'effacement part après lui');
			$this->assertEquals([], $case['kept'], $name.' : le poste rendu est oublié');

		}

	}

	/**
	 * D2, tranché par le chef : un poste dont le rendu n'est pas arrivé (réseau coupé à la déconnexion) reste en
	 * fermeture demandée, CryptoKey comprise, pour la reprise suivante ; une prise restée sans réponse, qui garde
	 * son secret en clair, s'efface.
	 */
	public function testReturnNotArrivedIsKept(): void {

		// Une prise sans réponse n'a pas encore d'id
		$entryTaking = $this->getEntry(5, ['state' => 'taking']);
		unset($entryTaking['id']);

		$result = $this->evaluate([
			'hors ligne' => [
				'flush' => 10,
				'lock' => 0,
				'outcome' => [2 => 'offline', 4 => 'returned'],
				'entries' => [$this->getEntry(2), $this->getEntry(4), $entryTaking],
			],
		]);

		$case = $result['hors ligne'];

		$this->assertEquals(0, $case['waiting']);
		$this->assertEquals(['2:returning'], $case['kept'], 'seul le poste dont le rendu n\'est pas arrivé reste');
		$this->assertEquals('erase:0', end($case['journal']));

	}

	/**
	 * B3 : le vendeur 3 se déconnecte pendant qu'une carte attend sur le TPE. Son poste et sa vente en cours restent,
	 * et le vendeur 4, sur le même appareil et au même marché, ne lit ni cette vente ni sa carte, qu'il la cherche
	 * parmi les ventes du poste ou par son id. Le vendeur 3 la retrouve en se reconnectant.
	 */
	public function testChargeOfAnotherUserIsNotRead(): void {

		$charge = ['state' => 'sent', 'reader' => 21, 'amount' => 300, 'checkout' => 41, 'createdAt' => '2026-10-21 10:52:30'];

		$result = $this->evaluate([
			'carte en attente' => [
				'flush' => 10,
				'lock' => 0,
				'outcome' => [1 => 'charging'],
				'entries' => [$this->getEntry(1)],
				'drafts' => [['structure' => 1, 'market' => 1, 'user' => 3, 'id' => 5, 'charge' => $charge]],
			],
		]);

		$case = $result['carte en attente'];

		$this->assertEquals(['1:open'], $case['kept'], 'le poste reste, sa vente en cours avec lui');
		$this->assertEquals(['drafts' => [], 'charges' => [], 'draft' => NULL], $case['read'][4], 'le vendeur 4 ne lit rien du vendeur 3');
		$this->assertEquals([5], $case['read'][3]['drafts'], 'le vendeur 3 retrouve sa vente');
		$this->assertEquals([$charge], $case['read'][3]['charges'], 'et sa carte');

	}

	/**
	 * L'écouteur des soumissions voit passer tous les formulaires de la page. Un formulaire qui porte un champ nommé
	 * `action`, comme celui de /planning/taskWeek:create, ne lève pas et n'est pas retenu ; un formulaire sans attribut
	 * action non plus. Celui de « Me déconnecter » l'est toujours, que sa cible soit une URL complète ou un chemin, et
	 * aussi depuis le domaine d'une boutique, d'où la déconnexion se poste sur le domaine principal : l'origine de la
	 * cible ne se compare pas.
	 */
	public function testInterceptsOnlyTheLogoutForm(): void {

		// Un formulaire doublé dont la propriété `action` rend l'URL résolue de l'attribut, et que le champ du même nom
		// masque, comme dans le navigateur
		$setup = '
			class HTMLFormElement {
				constructor(attributes, fields) {
					this.attributes = attributes;
					if(fields.action === undefined) {
						Object.defineProperty(this, "action", {get: () => new URL(attributes.action ?? "", context.location.href).href});
					}
					Object.assign(this, fields);
				}
				getAttribute(name) {
					return this.attributes[name] ?? null;
				}
			}

			Object.assign(context, {
				URL: URL,
				HTMLFormElement: HTMLFormElement,
				location: {href: ""},
				window: {addEventListener() {}},
				document: {getElementById: () => null}
			});
		';

		$result = MarketCalculationLib::evaluateByNode('
			const Logout = SellingMarketDeviceLogout;
			const page = "http://www.dev-ouvretaferme.org/planning/taskWeek:create";
			const shop = "http://boutique.example.org/";

			const cases = {
				"champ action": [page, new HTMLFormElement({action: "/series/task:doCreate"}, {action: {name: "action", value: "harvest"}})],
				"sans attribut": [page, new HTMLFormElement({}, {})],
				"déconnexion": [page, new HTMLFormElement({action: "http://www.dev-ouvretaferme.org/user/log:out"}, {})],
				"déconnexion relative": [page, new HTMLFormElement({action: "/user/log:out"}, {})],
				"autre chemin": [page, new HTMLFormElement({action: "/user/log:outside"}, {})],
				"autre domaine": [shop, new HTMLFormElement({action: "http://www.dev-ouvretaferme.org/user/log:out"}, {})]
			};

			const results = {};

			for(const [name, [href, form]] of Object.entries(cases)) {

				context.location.href = href;

				let intercepted = false;
				Logout.intercept = () => { intercepted = true; };

				try {
					Logout.submit({target: form, submitter: null});
					results[name] = intercepted ? "intercepted" : "passed";
				} catch(error) {
					results[name] = "error:" + error.message;
				}

			}

			emit(results);
		', '{}', module: self::MODULE, class: 'SellingMarketDeviceLogout', setup: $setup);

		$this->assertEquals([
			'champ action' => 'passed',
			'sans attribut' => 'passed',
			'déconnexion' => 'intercepted',
			'déconnexion relative' => 'intercepted',
			'autre chemin' => 'passed',
			'autre domaine' => 'intercepted',
		], $result);

	}

	/**
	 * Lot R9 : le rendu d'un poste joué par le garde sur une page hors de la caisse, avec les seuls scripts que cette
	 * page charge (MarketDeviceUi::addEngine(), relu ici), sans `marketDevice.js` ni les écrans de la caisse. Le
	 * moteur ne doit appeler aucune classe qu'ils portent : une erreur y serait rattrapée par le garde, et le poste
	 * laissé dans un état que personne n'a décidé.
	 *
	 * Un poste qu'une vente en cours retient reste ouvert ; un poste rendu par le serveur s'efface ; un poste terminé
	 * garde sa vente en cours, que seule la caisse peut dire perdue (lot R5). Une vente à 0 € ne retient ni le rendu
	 * ni l'effacement, que juge le vrai SellingMarketDeviceQueue.blocksErase().
	 */
	public function testReturnOutsideTheScreen(): void {

		// Vide la liste des scripts déjà demandés par le décor, pour ne relire que ceux du moteur
		\Asset::getJs();
		MarketDeviceUi::addEngine();

		$scripts = array_map(fn(string $path): string => LIME_DIRECTORY.'/commercialisation/selling/static/js/'.basename($path), array_keys(\Asset::getJs()));

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
			const copy = value => JSON.parse(JSON.stringify(value));
			const state = {entry: null, drafts: [], answer: null};

			Object.assign(context, {
				setTimeout: setTimeout,
				clearTimeout: clearTimeout,
				window: {addEventListener() {}},
				document: {getElementById: () => null},
				navigator: {locks: {request: (name, options, callback) => Promise.resolve().then(() => (callback ?? options)({name: name}))}},
				Ajax: {
					Query: class {
						url() {
							return this;
						}
						body() {
							return this;
						}
						fetch() {
							return sleep(1).then(() => state.answer);
						}
					}
				}
			});

			'.implode("\n", array_map(fn(string $script): string => 'vm.runInContext(readFileSync('.json_encode($script).', "utf8"), context);', $scripts)).'
			vm.runInContext("globalThis.SellingMarketDeviceSend = SellingMarketDeviceSend; globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore; globalThis.SellingMarketDeviceSeal = SellingMarketDeviceSeal; globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			'.self::AJAX_TIMEOUT.'

			const Send = context.SellingMarketDeviceSend;
			const Store = context.SellingMarketDeviceStore;

			// Le délai que le garde lit sur sa page (touch()), qui borne le rendu
			Send.timeout = 1000;

			// La file est vide, et le sceau du rendu tient sans CryptoKey
			Send.flush = () => sleep(1).then(() => 0);
			context.SellingMarketDeviceSeal.sealReturn = () => Promise.resolve("sceau");

			Object.assign(Store, {
				read: () => sleep(1).then(() => (state.entry === null) ? null : copy(state.entry)),
				getSales: () => sleep(1).then(() => []),
				getDrafts: () => sleep(1).then(() => copy(state.drafts)),
				setState: (context, key, value) => sleep(1).then(() => state.entry.state = value),
				wake: () => sleep(1),
				// Ce qui retient le poste se juge par la vraie règle de la file, seule la transaction est doublée
				erasePoste: (eraseContext, key, keepDrafts = false) => sleep(1).then(() => {
					if(context.SellingMarketDeviceQueue.blocksErase([], state.drafts, keepDrafts)) {
						return {erased: false, drafts: []};
					}
					const drafts = state.drafts;
					state.entry = null;
					state.drafts = [];
					return {erased: true, drafts: drafts};
				})
			});
		';

		$result = MarketCalculationLib::evaluateByNode('
			const screen = vm.runInContext("typeof SellingMarketDevice", context);

			const play = name => {
				const scene = input.cases[name];
				state.entry = scene.entry;
				state.drafts = scene.drafts;
				state.answer = scene.answer;
				return Send.lockPoste(scene.entry, () => Send.returnService(scene.entry))
					.then(returned => ({returned: returned, state: (state.entry === null) ? null : state.entry.state, drafts: state.drafts.length}), error => ({error: String(error)}));
			};

			const result = {screen: screen};

			Object.keys(input.cases)
				.reduce((previous, name) => previous.then(() => play(name).then(value => result[name] = value)), Promise.resolve())
				.then(() => emit(result));
		', json_encode(['cases' => [
			'vente en cours' => ['entry' => $this->getEntry(2), 'drafts' => [['id' => 5, 'total' => 450, 'charge' => NULL]], 'answer' => NULL],
			'rendu' => ['entry' => $this->getEntry(3), 'drafts' => [], 'answer' => ['service' => ['status' => 'returned']]],
			'terminé' => ['entry' => $this->getEntry(4, ['state' => 'ended']), 'drafts' => [['id' => 6, 'total' => 450, 'charge' => NULL]], 'answer' => NULL],
			'terminé, vente à 0 €' => ['entry' => $this->getEntry(5, ['state' => 'ended']), 'drafts' => [['id' => 7, 'total' => 0, 'charge' => NULL]], 'answer' => NULL],
			'rendu, vente à 0 €' => ['entry' => $this->getEntry(6), 'drafts' => [['id' => 8, 'total' => 0, 'charge' => NULL]], 'answer' => ['service' => ['status' => 'returned']]],
		]], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceLogout', setup: $setup);

		if($this->assertDecorPresent($result['screen'] === 'undefined', 'la caisse n\'est pas chargée hors de ses écrans') === FALSE) {
			return;
		}

		$this->assertEquals(['returned' => 'drafts', 'state' => 'open', 'drafts' => 1], $result['vente en cours'], 'la vente en cours retient le poste, ouvert');
		$this->assertEquals(['returned' => 'returned', 'state' => NULL, 'drafts' => 0], $result['rendu'], 'le poste rendu s\'efface');
		$this->assertEquals(['returned' => 'ended', 'state' => 'ended', 'drafts' => 1], $result['terminé'], 'le poste terminé garde sa vente en cours');
		$this->assertEquals(['returned' => 'returned', 'state' => NULL, 'drafts' => 0], $result['terminé, vente à 0 €'], 'une vente à 0 € ne retient pas le poste terminé');
		$this->assertEquals(['returned' => 'returned', 'state' => NULL, 'drafts' => 0], $result['rendu, vente à 0 €'], 'une vente à 0 € ne retient pas le poste rendu');

	}

}
?>
