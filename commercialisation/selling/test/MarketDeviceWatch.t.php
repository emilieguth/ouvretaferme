<?php
namespace selling;

/**
 * La reprise périodique de la caisse de l'appareil (chantier caisse, lot L3d), jouée sous node depuis
 * `marketDevice.js` sur le vrai `marketDeviceQueue.js`, le vrai `marketDeviceSend.js` et le vrai
 * `marketDeviceStore.js`, la base IndexedDB doublée en mémoire, les verrous rendus tout de suite et le serveur
 * doublé par adresse. Au marché, le réseau revient souvent sans événement `online`, sur un wifi qui accroche ou une
 * 4G faible : la reprise posée tant que quelque chose attend envoie alors la file et rend le poste, puis s'arrête.
 *
 * Les minuteurs d'une seconde et plus sont tenus par une horloge simulée, que le scénario avance d'un essai à la
 * fois : rien ne doit à l'événement `online`, ni au minuteur de la file, qui n'est jamais lancé.
 *
 * Après une coupure du drapeau (lot L3f), `service` répond que le marché ne vend plus : la caisse rouverte en mode
 * vidange rend son poste, après sa file et sans attendre l'événement `online`, sauf si une vente refusée le retient.
 *
 * Lancement : dev/test package=selling file=MarketDeviceWatch
 */
class MarketDeviceWatchTest extends MarketDeviceNodeFixtureTest {

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDevice.js';
	const QUEUE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceQueue.js';
	const SEND = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceSend.js';
	const STORE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceStore.js';

	const KEY = '5c2e8f14-7a3b-4d9e-b6c1-0f4a8d2e6b37';

	/**
	 * Une vente qui attend depuis longtemps, son renvoi reporté d'une minute, sur un poste dont la fermeture est
	 * demandée. Sans réseau, l'essai demande le poste et pose le suivant ; au retour du réseau, sans `online`, la
	 * file part et le poste se rend au même essai, puis plus rien n'est posé.
	 */
	public function testPeriodicResumeSendsWithoutOnline(): void {

		$result = $this->evaluate(['entry' => $this->getEntry(['state' => 'returning']), 'sales' => [$this->getSale(1, ['attempts' => 6, 'retryAt' => 4102444800000])]], '
			Device.render(contextPage)
				.then(() => tick("coupé"))
				.then(() => network.answers = true)
				.then(() => tick("revenu"))
				.then(() => emit({
					steps: steps,
					entry: state.entry,
					sales: state.sales.map(sale => sale.sequence + ":" + sale.state)
				}));
		');

		$this->assertEquals(['service'], $result['steps']['coupé']['requests'], 'sans réseau, l\'essai demande le poste et rien d\'autre');
		$this->assertEquals(1, $result['steps']['coupé']['watchers'], 'la reprise suivante est posée');
		$this->assertEquals(['service', 'send:1', 'return'], $result['steps']['revenu']['requests'], 'au retour du réseau, la file part et le poste se rend au même essai');
		$this->assertEquals(0, $result['steps']['revenu']['watchers'], 'plus rien n\'attend : la reprise s\'arrête');
		$this->assertEquals(NULL, $result['entry'], 'le poste rendu est oublié de l\'appareil');
		$this->assertEquals(['1:sent'], $result['sales']);

	}

	/**
	 * La route du poste et le fichier de la caisse ne se déploient pas au même instant (chantier caisse, lot R10) : une
	 * route qui ne rend pas `resumed` se lit comme un poste sans reprise, et la reprise périodique va au bout comme
	 * dans testPeriodicResumeSendsWithoutOnline().
	 */
	public function testServiceWithoutResumedReadsAsNoResumption(): void {

		$result = $this->evaluate(['entry' => $this->getEntry(['state' => 'returning']), 'sales' => [$this->getSale(1, ['attempts' => 6, 'retryAt' => 4102444800000])]], '
			network.resumed = {};
			Device.render(contextPage)
				.then(() => tick("coupé"))
				.then(() => network.answers = true)
				.then(() => tick("revenu"))
				.then(() => emit({
					steps: steps,
					entry: state.entry,
					sales: state.sales.map(sale => sale.sequence + ":" + sale.state)
				}));
		');

		$this->assertEquals(['service', 'send:1', 'return'], $result['steps']['revenu']['requests'], 'sans `resumed`, la file part et le poste se rend');
		$this->assertEquals(NULL, $result['entry'], 'le poste rendu est oublié de l\'appareil');
		$this->assertEquals(['1:sent'], $result['sales']);

	}

	/**
	 * Une vente en file sur un poste ouvert, sans fermeture demandée : l'essai l'envoie au retour du réseau, et la
	 * reprise s'arrête sur la file vide, le poste restant ouvert.
	 */
	public function testPeriodicResumeSendsTheQueueOfAnOpenPoste(): void {

		$result = $this->evaluate(['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['attempts' => 6, 'retryAt' => 4102444800000])]], '
			network.answers = true;
			Device.render(contextPage)
				.then(() => tick("revenu"))
				.then(() => emit({
					steps: steps,
					entry: state.entry.state,
					sales: state.sales.map(sale => sale.sequence + ":" + sale.state)
				}));
		');

		$this->assertEquals(['service', 'send:1'], $result['steps']['revenu']['requests']);
		$this->assertEquals(0, $result['steps']['revenu']['watchers'], 'la file vide arrête la reprise');
		$this->assertEquals('open', $result['entry']);
		$this->assertEquals(['1:sent'], $result['sales']);

	}

	/**
	 * L'ouverture d'un poste restée sans réponse sur un réseau faible : la reprise la redemande d'elle-même, sans
	 * rechargement de la page, et s'arrête une fois le poste ouvert.
	 */
	public function testPeriodicResumeTakesAgainAfterAnUnansweredTake(): void {

		$result = $this->evaluate(['entry' => ['structure' => 1, 'market' => 2, 'user' => 3, 'key' => self::KEY, 'secret' => '00', 'state' => 'taking'], 'sales' => []], '
			Device.render(contextPage)
				.then(() => tick("coupé"))
				.then(() => network.answers = true)
				.then(() => tick("revenu"))
				.then(() => emit({steps: steps, state: state.entry.state, id: state.entry.id}));
		');

		$this->assertEquals(['take'], $result['steps']['coupé']['requests'], 'sans réponse, l\'essai redemande le poste');
		$this->assertEquals(1, $result['steps']['coupé']['watchers'], 'la reprise suivante est posée');
		$this->assertEquals('take', $result['steps']['revenu']['requests'][0], 'au retour du réseau, le poste est redemandé');
		$this->assertEquals(0, $result['steps']['revenu']['watchers'], 'le poste ouvert, la reprise s\'arrête');
		$this->assertEquals('open', $result['state']);
		$this->assertEquals(9, $result['id']);

	}

	/**
	 * Rien n'attend, ou seule la reconnexion peut faire repartir : aucune reprise n'est posée, et rien ne part vers le
	 * serveur. Puis la reprise posée se retire quand la file se vide.
	 */
	public function testPeriodicResumeStaysIdleWhenNothingWaits(): void {

		$cases = [
			'poste ouvert sans file' => ['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['state' => 'sent'])]],
			'vente refusée' => ['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['state' => 'refused'])]],
			'vente qui attend la reconnexion' => ['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['disconnected' => TRUE])]],
			'fermeture qui attend la reconnexion' => ['entry' => $this->getEntry(['state' => 'returning', 'disconnected' => TRUE]), 'sales' => []],
			'aucun poste' => ['entry' => NULL, 'sales' => []],
		];

		foreach($cases as $case => $input) {

			$result = $this->evaluate($input, '
				Device.render(contextPage)
					.then(() => sleep(50))
					.then(() => emit({watchers: pending(), requests: network.requests}));
			');

			$this->assertEquals(['watchers' => 0, 'requests' => []], $result, $case);

		}

		$result = $this->evaluate(['entry' => $this->getEntry(), 'sales' => [$this->getSale(1)]], '
			Device.render(contextPage)
				.then(() => {
					const armed = pending();
					state.sales = [];
					return Device.render(contextPage).then(() => emit({armed: armed, after: pending(), requests: network.requests}));
				});
		');

		$this->assertEquals(['armed' => 1, 'after' => 0, 'requests' => []], $result, 'la file vidée retire la reprise posée');

	}

	/**
	 * Une coupure du drapeau sur un poste ouvert dont une vente attend : la reprise lit que le marché ne vend plus, et
	 * le rendu fait partir la file avant lui, au même essai. Puis plus rien n'est posé et l'appareil oublie le poste.
	 */
	public function testCutReturnsAfterTheQueue(): void {

		$result = $this->evaluate(['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['attempts' => 6, 'retryAt' => 4102444800000])]], '
			network.answers = true;
			network.selling = false;
			Device.render(contextPage)
				.then(() => tick("coupé"))
				.then(() => emit({
					steps: steps,
					entry: state.entry,
					sales: state.sales.map(sale => sale.sequence + ":" + sale.state)
				}));
		');

		$this->assertEquals(['service', 'send:1', 'return'], $result['steps']['coupé']['requests'], 'la file part, puis le poste se rend');
		$this->assertEquals(0, $result['steps']['coupé']['watchers'], 'plus rien n\'attend');
		$this->assertEquals(NULL, $result['entry'], 'le poste rendu est oublié de l\'appareil');
		$this->assertEquals(['1:sent'], $result['sales']);

	}

	/**
	 * La caisse rouverte en mode vidange sans réseau : la vente part en vain, aucun rendu n'est tenté, la reprise
	 * reste posée, et au retour du réseau, sans `online`, la file part et le poste se rend.
	 */
	public function testCutWaitsOfflineThenReturns(): void {

		$result = $this->evaluate(['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['attempts' => 6, 'retryAt' => 4102444800000])]], '
			network.selling = false;
			Device.render(contextPage)
				.then(() => tick("hors ligne"))
				.then(() => network.answers = true)
				.then(() => tick("revenu"))
				.then(() => emit({steps: steps, entry: state.entry}));
		');

		$this->assertEquals(['service', 'send:1'], $result['steps']['hors ligne']['requests'], 'sans réseau, l\'essai demande le poste et la file du poste ouvert, sans rendu');
		$this->assertEquals(1, $result['steps']['hors ligne']['watchers'], 'la reprise suivante est posée');
		$this->assertEquals(['service', 'send:1', 'return'], $result['steps']['revenu']['requests']);
		$this->assertEquals(0, $result['steps']['revenu']['watchers']);
		$this->assertEquals(NULL, $result['entry']);

	}

	/**
	 * Une vente refusée retient le rendu le temps qu'on l'écarte, comme sur un marché qui ne vend plus ; sans elle, le
	 * poste sans file se rend dès l'ouverture de la caisse.
	 */
	public function testRefusedSaleStillHoldsTheReturn(): void {

		$play = '
			network.answers = true;
			network.selling = false;
			Device.resume();
			Device.ready
				.then(() => sleep(150))
				.then(() => emit({requests: network.requests, entry: state.entry === null ? null : state.entry.state}));
		';

		$result = $this->evaluate(['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['state' => 'refused'])]], $play);

		$this->assertEquals(['requests' => ['service'], 'entry' => 'open'], $result, 'la vente refusée retient le poste');

		$result = $this->evaluate(['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['state' => 'sent'])]], $play);

		$this->assertEquals(['requests' => ['service', 'return'], 'entry' => NULL], $result, 'sans elle, le poste se rend');

	}

	/**
	 * Le scénario `$play` joué sur la caisse, l'entrée du poste et la file de son service posées depuis `$input` dans
	 * `state`, et ce qu'il passe à `emit()`. `tick(nom)` lance les reprises posées et note, sous ce nom, les requêtes
	 * parties et les reprises posées ensuite.
	 */
	protected function evaluate(array $input, string $play): mixed {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
			const state = {entry: input.entry, sales: input.sales};
			const copy = value => (value === null) ? null : JSON.parse(JSON.stringify(value));

			// L horloge simulée : un minuteur long attend que le scénario le lance
			const timers = [];

			Object.assign(context, {
				setTimeout: (callback, delay) => {
					if(delay >= 1000) {
						const timer = {callback: callback, delay: delay, cleared: false};
						timers.push(timer);
						return timer;
					}
					return setTimeout(callback, delay);
				},
				clearTimeout: timer => {
					if(timer !== null && timer !== undefined && timer.callback !== undefined) {
						timer.cleared = true;
					} else {
						clearTimeout(timer);
					}
				},
				window: {addEventListener() {}},
				document: {addEventListener() {}},
				navigator: {locks: {request: (name, options, callback) => Promise.resolve().then(() => (callback ?? options)({name: name}))}}
			});

			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			vm.runInContext(readFileSync('.json_encode(self::SEND).', "utf8") + ";globalThis.SellingMarketDeviceSend = SellingMarketDeviceSend;", context);
			'.self::AJAX_TIMEOUT.'
			vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);

			const Queue = context.SellingMarketDeviceQueue;
			const Send = context.SellingMarketDeviceSend;
			const Store = context.SellingMarketDeviceStore;

			// Le délai de chaque envoi vaut celui de la reprise : il resterait sinon sur l horloge simulée, compté pour elle
			Send.timeout = 200;

			// Une requête IndexedDB doublée : son résultat arrive après le tour courant
			const request = result => {
				const value = {result: result, onsuccess: null};
				setTimeout(() => value.onsuccess?.(), 0);
				return value;
			};

			// La base de l appareil, une entrée et la file de son service. setState() joue pour de vrai, sur une
			// transaction doublée : c est lui qui écrit la fermeture demandée
			Store.run = (names, mode, callback) => {
				const value = callback({
					service: {
						get: () => request(state.entry === null ? undefined : copy(state.entry)),
						put: entry => state.entry = copy(entry)
					}
				});
				return sleep(5).then(() => value);
			};

			Object.assign(Store, {
				getChannel: () => ({addEventListener() {}}),
				notify: () => null,
				write: entry => sleep(1).then(() => state.entry = copy(entry)),
				read: () => sleep(1).then(() => copy(state.entry)),
				getSales: () => sleep(1).then(() => copy(state.sales)),
				// Les actes de ticket se lisent par poste, et ces scènes n en tiennent qu un
				getSalesByPoste: () => sleep(1).then(() => copy(state.sales)),
				// Ces scènes n ont aucune vente en cours, ni donc de carte qui retienne le rendu
				getDrafts: () => sleep(1).then(() => []),
				// Ces scènes ne tiennent qu un poste, sans prédécesseur dont une vente refusée resterait
				getRefusedByPoste: () => sleep(1).then(() => []),
				updateSale: sale => sleep(1).then(() => {
					const index = state.sales.findIndex(saleStored => saleStored.sequence === sale.sequence);
					if(index !== -1) {
						state.sales[index] = {...state.sales[index], state: sale.state, attempts: sale.attempts, retryAt: sale.retryAt, disconnected: sale.disconnected, saleId: sale.saleId};
					}
				}),
				// Comme le vrai : l attente des ventes en file se lève
				wake: () => sleep(1).then(() => state.sales.filter(sale => sale.state === "queued").forEach(sale => {
					sale.retryAt = 0;
					sale.disconnected = false;
				})),
				erasePoste: (entry, key) => sleep(1).then(() => {
					if(state.entry === null || state.entry.key !== key || state.sales.some(sale => Queue.blocksReturn(sale))) {
						return false;
					}
					state.entry = null;
					return true;
				})
			});

			// Le serveur, par adresse, tant que le réseau répond. `selling` est ce que `service` dit du marché, faux sur
			// un marché qui ne vend plus ou hors drapeau, et `resumed` ses reprises, que la route d avant le lot R10 ne
			// rend pas
			const network = {answers: false, requests: [], selling: true, resumed: {resumed: []}};

			context.Ajax = {
				Query: class {
					constructor() {
						this.status = null;
					}
					method() {
						return this;
					}
					url(url) {
						this.address = url;
						return this;
					}
					body(body) {
						this.posted = body;
						return this;
					}
					fetch() {

						let name = "return";

						if(this.address.includes(":service")) {
							name = "service";
						} else if(this.address.includes(":doTake")) {
							name = "take";
						} else if(this.address.includes(":doSend")) {
							name = "send:" + JSON.parse(this.posted.sale).marketSequence;
						}

						network.requests.push(name);

						if(network.answers === false) {
							return sleep(1).then(() => Promise.reject(new Error("coupure")));
						}

						this.status = 200;

						return sleep(1).then(() => ({
							service: {service: {status: "open"}, selling: network.selling, ...network.resumed},
							take: {service: {id: 9, sequence: 0, chainHash: "h0"}},
							return: {service: {status: "returned"}}
						}[name] ?? {verdict: "received", sale: 41, disconnected: false}));

					}
				}
			};

			context.SellingMarketDeviceSeal = {
				sealReturn: () => Promise.resolve("seal"),
				importKey: () => Promise.resolve("clé")
			};

			context.SellingMarketDeviceSale = {
				prime() {}
			};

			context.SellingMarketDeviceShell = {
				kept: null,
				presume: () => Promise.resolve()
			};
		';

		return MarketCalculationLib::evaluateByNode('
			const Device = SellingMarketDevice;
			const contextPage = {structure: 1, market: 2, user: 3};

			Object.assign(Device, {
				getContext: () => contextPage,
				getMark: () => null,
				isSupported: () => true
			});

			const pending = () => timers.filter(timer => timer.cleared === false && timer.delay === Device.WATCH_DELAY).length;

			const steps = {};

			const tick = name => {
				network.requests = [];
				timers.filter(timer => timer.cleared === false && timer.delay === Device.WATCH_DELAY).forEach(timer => {
					timer.cleared = true;
					timer.callback();
				});
				return sleep(150).then(() => steps[name] = {requests: network.requests, watchers: pending()});
			};

			'.$play.'
		', json_encode($input, JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDevice', setup: $setup);

	}

	protected function getEntry(array $properties = []): array {
		return $properties + ['structure' => 1, 'market' => 2, 'user' => 3, 'key' => self::KEY, 'id' => 9, 'state' => 'open', 'sequence' => 1, 'chainHash' => 'h1', 'cryptoKey' => 'clé'];
	}

	protected function getSale(int $sequence, array $properties = []): array {

		return $properties + [
			'key' => self::KEY,
			'sequence' => $sequence,
			'state' => 'queued',
			'attempts' => 0,
			'retryAt' => 0,
			'disconnected' => FALSE,
			'sale' => ['key' => self::KEY, 'marketSequence' => $sequence],
		];

	}

}
