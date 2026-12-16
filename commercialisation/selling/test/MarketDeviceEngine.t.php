<?php
namespace selling;

/**
 * Le moteur de la caisse de l'appareil (chantier caisse, lot L3c-file), joué sous node depuis `marketDevice.js` sur
 * le vrai `marketDeviceQueue.js` et le vrai `marketDeviceSend.js`, la base IndexedDB doublée en mémoire, les
 * verrous rendus tout de suite et le serveur doublé par cas.
 *
 * Ce qui est éprouvé, sur les deux défauts de la recette réelle : la marque se redessine après un renvoi parti du
 * minuteur de l'onglet, que le canal ne lui rapporte pas (E1) ; un poste que le serveur dit rendu et qu'une vente
 * refusée retient cesse d'encaisser, sa vente refusée gardée (E7). Puis le paiement différé (lot L3c-client), sur le
 * vrai calcul et la vraie vente en cours : chaque issue de son envoi, la réponse tardive, et le poste qui n'avance pas
 * (E1 à E3 de la sécurité). Enfin, sans réseau, la marque qui ouvre le panneau du poste depuis son gabarit (lot
 * L3d, point 6 du plan v5), ce que ce panneau écrit de ce que l'appareil seul connait, la fermeture hors ligne qui
 * répond tout de suite (écarts 8 et 9 de la recette ui), le rendu refusé, lisible ou non, qui rouvre le poste et
 * la session perdue qui le laisse demandé, et la liste relue quand la reprise envoie la file avant le premier dessin de la page.
 *
 * Lancement : dev/test package=selling file=MarketDeviceEngine
 */
class MarketDeviceEngineTest extends MarketDeviceNodeFixtureTest {

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDevice.js';
	const QUEUE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceQueue.js';
	const SEND = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceSend.js';
	const STORE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceStore.js';
	const CALCULATION = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketCalculation.js';
	const DRAFT = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceDraft.js';
	const SALE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceSale.js';
	const SHARE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceShare.js';
	const CHARGE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceCharge.js';
	const WALLET = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceWallet.js';
	const TICKET = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceTicket.js';
	const SHELL = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceShell.js';

	const KEY = '0f3b6d21-8c4a-4e7f-b9d2-5a1c3e7f9b08';

	/**
	 * Le scénario `$scenario` joué sur la caisse, l'entrée du poste et la file de son service posées depuis `$input`
	 * dans `state`, et ce qu'il passe à `emit()`.
	 */
	protected function evaluate(string $scenario, array $input): mixed {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
			const state = {entry: input.entry, sales: input.sales, drafts: input.drafts, journal: []};
			const copy = value => (value === null) ? null : JSON.parse(JSON.stringify(value));

			// Un minuteur long, la reprise périodique ou le renvoi de la file, ne retient pas node après le constat
			Object.assign(context, {
				setTimeout: (callback, delay) => {
					const timer = setTimeout(callback, delay);
					return (delay >= 1000) ? timer.unref() : timer;
				},
				clearTimeout: clearTimeout,
				window: {addEventListener() {}},
				document: {addEventListener() {}, getElementById: () => null, qsa: () => []},
				navigator: {locks: {request: (name, options, callback) => Promise.resolve().then(() => (callback ?? options)({name: name}))}}
			});

			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			vm.runInContext(readFileSync('.json_encode(self::SEND).', "utf8") + ";globalThis.SellingMarketDeviceSend = SellingMarketDeviceSend;", context);
			'.self::AJAX_TIMEOUT.'

			vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);

			vm.runInContext(readFileSync('.json_encode(self::CALCULATION).', "utf8") + ";globalThis.SellingMarketCalculation = SellingMarketCalculation;", context);
			vm.runInContext(readFileSync('.json_encode(self::DRAFT).', "utf8") + ";globalThis.SellingMarketDeviceDraft = SellingMarketDeviceDraft;", context);
			vm.runInContext(readFileSync('.json_encode(self::SALE).', "utf8") + ";globalThis.SellingMarketDeviceSale = SellingMarketDeviceSale;", context);
			vm.runInContext(readFileSync('.json_encode(self::SHARE).', "utf8") + ";globalThis.SellingMarketDeviceShare = SellingMarketDeviceShare;", context);
			vm.runInContext(readFileSync('.json_encode(self::CHARGE).', "utf8") + ";globalThis.SellingMarketDeviceCharge = SellingMarketDeviceCharge;", context);
			vm.runInContext(readFileSync('.json_encode(self::WALLET).', "utf8") + ";globalThis.SellingMarketDeviceWallet = SellingMarketDeviceWallet;", context);

			const Queue = context.SellingMarketDeviceQueue;
			const Send = context.SellingMarketDeviceSend;
			const Store = context.SellingMarketDeviceStore;

			// Le délai de chaque envoi retiendrait node après le constat
			Send.timeout = 200;

			// Une requête IndexedDB doublée : son résultat arrive après le tour courant
			const request = result => {
				const value = {result: result, onsuccess: null};
				setTimeout(() => value.onsuccess?.(), 0);
				return value;
			};

			// La base de l appareil, une entrée et la file de son service. Seul setState() joue pour de vrai, sur une
			// transaction doublée : c est lui qui retire la CryptoKey
			Store.run = (names, mode, callback) => {
				const value = callback({
					service: {
						get: () => request(state.entry === null ? undefined : copy(state.entry)),
						put: entry => state.entry = copy(entry)
					},
					sale: {
						get: ([key, sequence]) => request(copy(state.sales.find(sale => sale.key === key && sale.sequence === sequence))),
						put: sale => state.sales = state.sales.map(saleStored => (saleStored.key === sale.key && saleStored.sequence === sale.sequence) ? copy(sale) : saleStored)
					}
				});
				return sleep(5).then(() => value);
			};

			// L écriture d une vente telle que l appareil la fait, pour les scènes qui lisent ce qu elle garde
			const storeUpdateSale = Store.updateSale.bind(Store);

			const updateSale = sale => {
				const index = state.sales.findIndex(saleStored => saleStored.sequence === sale.sequence);
				if(index !== -1) {
					state.sales[index] = {...state.sales[index], state: sale.state, attempts: sale.attempts, retryAt: sale.retryAt, disconnected: sale.disconnected, saleId: sale.saleId};
				}
			};

			Object.assign(Store, {
				getChannel: () => ({addEventListener() {}}),
				notify: () => null,
				read: () => sleep(1).then(() => copy(state.entry)),
				write: entry => sleep(1).then(() => state.entry = copy(entry)),
				getSales: () => sleep(1).then(() => copy(state.sales)),
				// Les actes de ticket se lisent par poste, et ces scènes n en tiennent qu un
				getSalesByPoste: () => sleep(1).then(() => copy(state.sales)),
				getDrafts: () => sleep(1).then(() => copy(state.drafts)),
				// Ces scènes ne tiennent qu un poste, sans prédécesseur dont une vente refusée resterait
				getRefusedByPoste: () => sleep(1).then(() => []),
				updateSale: sale => sleep(1).then(() => updateSale(sale)),
				wake: () => sleep(1),
				erasePoste: (entry, key) => sleep(1).then(() => {
					if(state.entry === null || state.entry.key !== key || state.sales.some(sale => Queue.blocksReturn(sale))) {
						return {erased: false, drafts: []};
					}
					const drafts = copy(state.drafts) ?? [];
					state.entry = null;
					state.drafts = [];
					return {erased: true, drafts: drafts};
				}),
				readDraft: (entry, id) => sleep(1).then(() => ({id: id, revision: 1, items: [], payments: []})),
				draw: () => sleep(1).then(() => {
					state.journal.push("draw");
					return true;
				})
			});

			// Le serveur met de côté chaque vente envoyée
			context.Ajax = {
				Query: class {
					url(url) {
						this.address = url;
						return this;
					}
					body(body) {
						this.posted = body;
						return this;
					}
					fetch() {
						state.journal.push("send:" + JSON.parse(this.posted.sale).marketSequence);
						return sleep(1).then(() => ({verdict: "setAside", disconnected: false}));
					}
				}
			};

			// Le rendu d une caisse sans offre désarme l appareil (lot R13a), ce que ces cas ne regardent pas
			context.SellingMarketDeviceShell = {presume: () => Promise.resolve(), save: () => Promise.resolve(), disarm: () => Promise.resolve()};

			context.SellingMarketDeviceSeal = {
				chain: () => Promise.resolve("chain"),
				seal: () => Promise.resolve("seal"),
				toHex: bytes => Array.from(bytes, byte => byte.toString(16).padStart(2, "0")).join("")
			};
		';

		return MarketCalculationLib::evaluateByNode('
			const Device = SellingMarketDevice;

			'.$scenario.'
		', json_encode($input + ['drafts' => []], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDevice', setup: $setup);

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

	/**
	 * Point 6 du plan v5 : sans réseau, la marque d'un poste ouvert ouvre le panneau du poste depuis son gabarit, sans
	 * rien demander au serveur ; en ligne, ou sur la fermeture demandée, le clic suit le lien de la marque.
	 */
	public function testOfflineMarkOpensThePanelFromItsTemplate(): void {

		$result = $this->evaluate('
			vm.runInContext("String.prototype.encode = function() { return \"[\" + this + \"]\"; };", context);

			const panels = [];
			// Un panneau de la caisse s inscrit comme une couche de l historique (Device.renderPanel())
			const layers = [];
			context.Lime = {
				Panel: {render: data => { panels.push(data); return {id: data.id, dataset: {}}; }},
				History: {getElementsOfLayers: () => layers.map(layer => layer.element), pushLayer: (element, onPop, url, backReload) => layers.push({element, url, backReload})}
			};
			context.location = {href: "/caisse/2/"};

			const template = {dataset: {title: "Poste de caisse de cet appareil"}, innerHTML: "<dl>Alice</dl>"};
			const mark = {
				dataset: {structure: "1", market: "2", user: "3"},
				qs: selector => (selector === "template[data-market-device-panel]") ? state.template : null
			};

			Device.getMark = () => mark;
			Device.isSupported = () => true;

			const click = (markState, network, withTemplate) => {
				state.template = withTemplate ? template : null;
				Send.network = network;
				const journal = [];
				const event = {
					target: {closest: selector => (selector === "#market-device-mark [data-market-device-state]") ? {dataset: {marketDeviceState: markState}} : null},
					preventDefault: () => journal.push("preventDefault"),
					stopImmediatePropagation: () => journal.push("stop")
				};
				const taken = Device.clickMark(event);
				return {taken: taken, journal: journal, panels: panels.splice(0)};
			};

			const play = async () => {

				const results = {
					offline: click("queued", "offline", true),
					offlineMark: click("offline", "offline", true),
					sending: click("sending", "offline", true),
					terminal: click("terminal", "offline", true),
					online: click("queued", "online", true),
					closing: click("closing", "offline", true),
					withoutTemplate: click("open", "offline", false)
				};

				emit(results);

			};

			play();
		', [
			'entry' => $this->getEntry(),
			'sales' => [$this->getSale(1, ['state' => 'sent', 'saleId' => 91]), $this->getSale(2), $this->getSale(3, ['state' => 'sending'])],
		]);

		$this->assertTrue($result['offline']['taken'], 'hors ligne, le clic est pris');
		$this->assertEquals(['preventDefault', 'stop'], $result['offline']['journal']);
		$this->assertEquals([['id' => 'panel-market-device', 'title' => '[Poste de caisse de cet appareil]', 'body' => '<dl>Alice</dl>']], $result['offline']['panels'], 'le panneau vient du gabarit, titre encodé');
		$this->assertTrue($result['offlineMark']['taken'], 'la marque « Hors ligne » ouvre aussi le panneau, que le serveur ne peut pas rendre');
		$this->assertTrue($result['sending']['taken'], 'une marque peinte en ligne puis cliquée quand le réseau manque, avant le rendu suivant, ouvre aussi le panneau');
		$this->assertTrue($result['terminal']['taken'], 'la marque « Attente de SumUp » de même');

		foreach(['online' => 'en ligne, le lien de la marque', 'closing' => 'la fermeture demandée ne s\'ouvre pas', 'withoutTemplate' => 'sans gabarit, rien'] as $name => $message) {
			$this->assertFalse($result[$name]['taken'], $message);
			$this->assertEquals([], $result[$name]['journal'], $message);
			$this->assertEquals([], $result[$name]['panels'], $message);
		}

	}

	/**
	 * Écart 8 de la recette ui (planche Q4-A) : le panneau du poste écrit ce que l'appareil seul connait dans les
	 * lignes que le serveur a laissées vides. Hors ligne, depuis le gabarit, l'heure d'ouverture, les ventes reçues,
	 * celles qui attendent, le réseau absent depuis la plus ancienne vente qui attend, le bloc de la file au singulier
	 * ou au pluriel et le libellé qui attend que tout soit parti. En ligne, le libellé dit combien de ventes partiront
	 * avant le rendu, sans compter une vente reçue, et ni le réseau ni le bloc de la file ne se montrent.
	 */
	public function testPanelWritesWhatOnlyTheDeviceKnows(): void {

		$scenario = '
			Device.isSupported = () => true;

			const element = (tagName, dataset = {}, hidden = true) => {
				const node = {tagName: tagName, dataset: dataset, textContent: "", innerHTML: "", hidden: hidden};
				node.classList = {
					add: () => node.hidden = true,
					remove: () => node.hidden = false,
					toggle: (name, force) => node.hidden = force
				};
				return node;
			};

			const find = (nodes, selector) => nodes[selector] ?? [];
			const query = nodes => ({
				qs: (selector, found) => {
					const node = find(nodes, selector)[0] ?? null;
					if(node !== null && found) {
						found(node);
					}
					return node;
				},
				qsa: (selector, each) => find(nodes, selector).forEach(each)
			});

			const rows = {};
			["opened", "received", "network"].forEach(name => rows[name] = [element("DT"), element("DD")]);
			rows.waiting = [element("DD", {marketDeviceNone: "Aucune"}, false)];
			rows.network[1].textContent = "Absent";
			rows.network[1].dataset.since = "Absent depuis {value}";

			const plural = {one: element("LI", {marketDevicePlural: "one"}, false), many: element("LI", {marketDevicePlural: "many"}, false)};
			const count = element("SPAN");
			const block = Object.assign(element("DIV"), query({"[data-market-device-plural]": [plural.one, plural.many], "[data-market-device-count]": [count]}));
			const button = element("A", {marketDeviceClose: "Fermer le poste, {value} à envoyer", marketDeviceOfflineLabel: "Fermer le poste quand tout est parti"}, false);
			button.textContent = "Fermer le poste";

			const nodes = {
				"[data-market-device-returnable]": [element("DIV", {}, false)],
				"[data-market-device-offline]": [block],
				"[data-market-device-close]": [button]
			};

			Object.entries(rows).forEach(([name, list]) => {
				nodes["[data-market-device-poste=\"" + name + "\"]"] = list;
				nodes["dd[data-market-device-poste=\"" + name + "\"]"] = [list[list.length - 1]];
			});

			Send.network = input.network;

			const node = Object.assign(element("DIV"), query({}), {parentElement: query(nodes)});
			node.dataset = {structure: "1", market: "2", user: "3"};
			node.firstParent = () => node;
			Device.getContext = () => ({structure: 1, market: 2, user: 3});

			Device.showPoste(node);

			sleep(50).then(() => emit({
				rows: Object.fromEntries(Object.entries(rows).map(([name, list]) => [name, list.map(row => row.hidden ? null : (row.innerHTML || row.textContent))])),
				block: block.hidden,
				one: plural.one.hidden,
				many: plural.many.hidden,
				count: count.textContent,
				label: button.textContent
			}));
		';

		$entry = $this->getEntry(['sequence' => 7, 'openedAt' => '2026-10-21 07:52:14']);

		$sales = [
			$this->getSale(4, ['state' => 'sent', 'saleId' => 91]),
			$this->getSale(5, ['sale' => ['key' => self::KEY, 'marketSequence' => 5, 'soldAt' => '2026-10-21 10:41:03']]),
			$this->getSale(6, ['state' => 'sending', 'sale' => ['key' => self::KEY, 'marketSequence' => 6, 'soldAt' => '2026-10-21 10:58:40']]),
			$this->getSale(7, ['sale' => ['key' => self::KEY, 'marketSequence' => 7, 'soldAt' => '2026-10-21 11:02:00']]),
		];

		$offline = $this->evaluate($scenario, ['entry' => $entry, 'sales' => $sales, 'network' => 'offline']);

		$this->assertEquals(['opened' => ['', '07:52'], 'received' => ['', '4'], 'network' => ['', 'Absent depuis 10:41'], 'waiting' => ['<b>3</b>']], $offline['rows'], 'hors ligne, les lignes du gabarit');
		$this->assertFalse($offline['block'], 'hors ligne, le bloc de la file se montre');
		$this->assertEquals([TRUE, FALSE, '3'], [$offline['one'], $offline['many'], $offline['count']], 'trois ventes, au pluriel');
		$this->assertEquals('Fermer le poste quand tout est parti', $offline['label']);

		$single = $this->evaluate($scenario, ['entry' => $entry, 'sales' => [$sales[0], $sales[1]], 'network' => 'offline']);

		$this->assertEquals([FALSE, TRUE], [$single['one'], $single['many']], 'une vente, au singulier');

		$empty = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [$sales[0]], 'network' => 'offline']);

		$this->assertEquals(['opened' => [NULL, NULL], 'received' => ['', '1'], 'network' => ['', 'Absent'], 'waiting' => ['Aucune']], $empty['rows'], 'sans heure d\'ouverture gardée ni vente qui attend');
		$this->assertTrue($empty['block'], 'rien à envoyer, pas de bloc');

		$online = $this->evaluate($scenario, ['entry' => $entry, 'sales' => $sales, 'network' => 'online']);

		$this->assertEquals([NULL, NULL], $online['rows']['network'], 'en ligne, pas de ligne du réseau');
		$this->assertTrue($online['block'], 'en ligne, pas de bloc de la file');
		$this->assertEquals('Fermer le poste, 3 à envoyer', $online['label'], 'la vente reçue ne compte pas');

	}

	/**
	 * La page Postes de caisse rend masqué le bloc de chaque poste ouvert, le serveur ne sachant pas lequel tient
	 * l'appareil : celui-ci montre le bloc du sien, retire son poste du tableau, qui ne garde que les autres sous leur
	 * titre, et y écrit ce que lui seul connait (showPoste()), puis relit ses ventes en cours (showDrafts()) : la page
	 * ouverte pendant l'« Annuler » d'une vente payée la lirait encore en cours (lot sumup-illisible C2). Sans poste
	 * parmi ceux de la page, rien ne bouge.
	 */
	public function testDevicesShowThisPoste(): void {

		$result = $this->evaluate('
			const element = (dataset = {}, hidden = true) => {
				const node = {dataset: dataset, hidden: hidden, textContent: "", removed: false};
				node.classList = {
					remove: () => node.hidden = false,
					toggle: (name, force) => node.hidden = force
				};
				node.remove = () => node.removed = true;
				return node;
			};

			const found = (node, callback) => {
				if(node !== null && callback) {
					callback(node);
				}
				return node;
			};

			const play = (ids, id) => {

				const blocks = {"[data-market-device-refused]": "refused-", "[data-market-device-drafts]": "drafts-"};
				const owns = ids.map(value => Object.assign(element({marketDeviceOwn: String(value)}), {qs: (selector, callback) => found(blocks[selector] + value, callback)}));
				const rows = ids.map(value => element({marketDeviceId: String(value)}, false));
				const titles = [element({marketDeviceOthers: "0"}, false), element({marketDeviceOthers: "1"})];
				const count = Object.assign(element({}, false), {textContent: String(ids.length)});
				const none = element();
				const table = Object.assign(element({}, false), {
					qs: (selector, callback) => found(rows.find(row => selector === "[data-market-device-id=\"" + row.dataset.marketDeviceId + "\"]") ?? null, callback),
					qsa: () => rows.filter(row => row.removed === false)
				});

				const nodes = {
					".market-devices-table": table,
					"[data-market-device-others-count]": count,
					"[data-market-device-others-none]": none
				};

				const open = {
					qs: (selector, callback) => found(nodes[selector] ?? owns.find(own => selector === "[data-market-device-own=\"" + own.dataset.marketDeviceOwn + "\"]") ?? null, callback),
					qsa: (selector, each) => (selector === "[data-market-device-others]") ? titles.forEach(each) : null
				};

				const refreshed = [];
				Device.showPoste = node => refreshed.push(node);
				Device.showDrafts = node => refreshed.push(node);

				Device.showOwn(open, id);

				return {
					owns: owns.filter(own => own.hidden === false).map(own => own.dataset.marketDeviceOwn),
					rows: rows.filter(row => row.removed === false).map(row => row.dataset.marketDeviceId),
					title: titles.filter(title => title.hidden === false).map(title => title.dataset.marketDeviceOthers),
					count: count.hidden ? null : count.textContent,
					none: none.hidden === false,
					table: table.hidden === false,
					refreshed: refreshed
				};

			};

			emit({
				others: play([12, 9], 12),
				alone: play([12], 12),
				elsewhere: play([12, 9], 31),
				without: play([12, 9], null)
			});
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(['owns' => ['12'], 'rows' => ['9'], 'title' => ['1'], 'count' => '1', 'none' => FALSE, 'table' => TRUE, 'refreshed' => ['refused-12', 'drafts-12']], $result['others'], 'le poste de l\'appareil quitte le tableau pour son bloc');
		$this->assertEquals(['owns' => ['12'], 'rows' => [], 'title' => ['1'], 'count' => NULL, 'none' => TRUE, 'table' => FALSE, 'refreshed' => ['refused-12', 'drafts-12']], $result['alone'], 'sans autre poste, le tableau cède la place à sa phrase');

		foreach(['elsewhere' => 'un poste qui n\'est pas sur la page', 'without' => 'sans poste'] as $name => $message) {
			$this->assertEquals(['owns' => [], 'rows' => ['12', '9'], 'title' => ['0'], 'count' => '2', 'none' => FALSE, 'table' => TRUE, 'refreshed' => []], $result[$name], $message);
		}

	}

	/**
	 * Écart 9 de la recette ui : hors ligne, « Fermer le poste » répond dès que la fermeture demandée est écrite, la
	 * marque redessinée et le panneau fermé, une seule fois, avant que la file ait fini d'échouer. En ligne, le panneau
	 * attend l'issue du rendu, que la chaîne d'erreur afficherait dessus.
	 */
	public function testOfflineCloseAnswersAtOnce(): void {

		$scenario = '
			Device.isSupported = () => true;
			Device.getContext = () => ({structure: 1, market: 2, user: 3});
			Device.render = () => sleep(1).then(() => state.journal.push("render:" + state.entry.state));
			Device.leavePanel = () => state.journal.push("leave");
			Device.refreshCancel = () => null;

			Send.network = input.network;
			Send.flush = () => sleep(100).then(() => state.journal.push("flushed"));

			Device.getMark = () => null;

			Device.close({firstParent: () => null});

			sleep(300).then(() => emit(state.journal));
		';

		$input = ['entry' => $this->getEntry(), 'sales' => [$this->getSale(2)]];

		$this->assertEquals(['render:returning', 'leave', 'flushed', 'render:returning'], $this->evaluate($scenario, $input + ['network' => 'offline']), 'hors ligne, le panneau se ferme avant la fin de la file');
		$this->assertEquals(['flushed', 'render:returning', 'leave'], $this->evaluate($scenario, $input + ['network' => 'online']), 'en ligne, le panneau attend l\'issue');

	}

	/**
	 * Point du relecteur v5 : une fermeture lancée hors ligne, son panneau déjà fermé, que le serveur refuse ensuite.
	 * Le refus passe par la chaîne d'erreur : la réponse lisible ne porte que les erreurs, sans service. Le poste
	 * rouvre, pour encaisser et fermer de nouveau, et le refus reste sur la marque et dans le panneau tant qu'aucune
	 * fermeture n'est redemandée : l'alerte de la chaîne d'erreur s'efface, la marque non. La fermeture redemandée
	 * oublie le refus.
	 */
	public function testRefusedReturnStaysOnTheMark(): void {

		$result = $this->evaluateReturnAnswered(['json' => ['__instructions' => [['errors', [[['MarketDevice::pending.notEmpty', 'refus', NULL]]]]]]]);

		$this->assertEquals(['leave', 'return'], $result['journal'], 'le panneau se ferme avant le refus, une seule fois');
		$this->assertEquals(['state' => 'open', 'returnRefused' => TRUE, 'mark' => 'returnRefused'], $result['answered'], 'le poste rouvre, et la marque dit le refus');
		$this->assertEquals(['state' => 'returning', 'returnRefused' => FALSE, 'mark' => 'returning'], $result['again'], 'la fermeture redemandée oublie le refus');

	}

	/**
	 * Point du relecteur v6, revu par le lot R8 : un 4xx refuse le rendu comme un refus lisible, sans quoi il se
	 * renverrait sans fin, et la page d'erreur de l'application en est un (404, élément absent ou drapeau retiré).
	 * Une page en 200 qui n'est pas du json vient d'ailleurs, un portail ou un proxy, et vaut une coupure comme une page
	 * 502 de nginx et l'absence de réponse : la fermeture reste demandée, sans refus, et le réseau n'est pas déclaré
	 * présent. Sur un 500, le serveur a répondu sans rien juger : le rendu reste demandé, le réseau est présent.
	 */
	public function testUnreadableAnswerKeepsTheReturn(): void {

		$cases = [
			'200 illisible' => [200, 'returning', 'offline'],
			'403' => [403, 'returnRefused', 'online'],
			'404' => [404, 'returnRefused', 'online'],
			'500' => [500, 'returning', 'online'],
			'502' => [502, 'returning', 'offline'],
			'504' => [504, 'returning', 'offline'],
			'sans réponse' => [NULL, 'returning', 'offline'],
		];

		foreach($cases as $name => [$status, $mark, $network]) {

			$result = $this->evaluateReturnAnswered(['status' => $status]);

			$this->assertEquals($mark, $result['answered']['mark'], $name);
			$this->assertEquals($mark === 'returnRefused', $result['answered']['returnRefused'], $name);
			$this->assertEquals($network, $result['network'], $name.' : le réseau');

		}

	}

	/**
	 * La même fermeture, quand la session s'est perdue entre-temps : doReturn répond `disconnected` avant toute lecture.
	 * Rien n'a été refusé, la fermeture reste demandée et repart à la reprise qui suit la reconnexion, sans que le
	 * vendeur ait à refermer. D'ici là, la marque mène à la reconnexion, et la reprise suivante l'oublie.
	 */
	public function testDisconnectedReturnStaysRequested(): void {

		$result = $this->evaluateReturnAnswered(['json' => ['__instructions' => [['errors', [[['MarketDevice::returnDisconnected', 'session', NULL]]]]], 'disconnected' => TRUE]]);

		$this->assertEquals(['leave', 'return'], $result['journal'], 'le panneau se ferme avant la réponse, une seule fois');
		$this->assertEquals(['state' => 'returning', 'returnRefused' => FALSE, 'mark' => 'returnLogin'], $result['answered'], 'la fermeture reste demandée, sans refus, et la marque demande la reconnexion');
		$this->assertEquals(['state' => 'returning', 'returnRefused' => FALSE, 'mark' => 'returning'], $result['again'], 'la reprise oublie la session perdue');

	}

	/**
	 * Un vendeur qui a perdu le rôle de vente voit sa fermeture refusée (`denied`, lot L3f) : le panneau redit la
	 * consigne du serveur au lieu de lui proposer d'encaisser puis de refermer, ce qui ne lui est plus ouvert. Un autre
	 * refus garde la proposition, et une fermeture redemandée oublie le refus du droit comme les autres.
	 */
	public function testDeniedReturnShowsTheServerInstruction(): void {

		$scenario = '
			Device.isSupported = () => true;
			Device.getContext = () => ({structure: 1, market: 2, user: 3});

			context.SellingMarketDeviceSeal.sealReturn = () => Promise.resolve("seal");
			context.Ajax = {
				Query: class {
					constructor() {
						this.status = null;
					}
					url() {
						return this;
					}
					body() {
						return this;
					}
					fetch() {
						this.status = 200;
						return sleep(1).then(() => input.answer);
					}
				}
			};

			const element = (dataset = {}) => {
				const node = {dataset: dataset, hidden: false};
				node.classList = {
					remove: () => node.hidden = false,
					toggle: (name, force) => node.hidden = force
				};
				return node;
			};

			const block = element();
			const reasons = {retry: element({marketDeviceReturnReason: "retry"}), denied: element({marketDeviceReturnReason: "denied"})};

			const nodes = {
				"[data-market-device-return-refused]": [block],
				"[data-market-device-return-reason]": [reasons.retry, reasons.denied]
			};

			const panel = {
				qs: (selector, found) => {
					const node = (nodes[selector] ?? [])[0] ?? null;
					if(node !== null && found) {
						found(node);
					}
					return node;
				},
				qsa: (selector, each) => (nodes[selector] ?? []).forEach(each)
			};

			const node = Object.assign(element(), {qs: () => null, qsa: () => null, parentElement: panel});
			node.firstParent = () => node;

			const show = () => {
				Device.showPoste(node);
				return sleep(50).then(() => ({block: block.hidden, retry: reasons.retry.hidden, denied: reasons.denied.hidden}));
			};

			Send.sendReturn(state.entry, null).then(result => show().then(refused => {

				const answered = {result: result, returnDenied: state.entry.returnDenied, panel: refused};

				return Store.setState(state.entry, state.entry.key, "returning").then(() => emit({answered: answered, again: state.entry.returnDenied}));

			}));
		';

		$denied = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'answer' => ['__instructions' => [['errors', [[['MarketDevice::returnDenied', 'droit', NULL]]]]], 'disconnected' => FALSE, 'denied' => TRUE]]);

		$this->assertEquals(['result' => 'refused', 'returnDenied' => TRUE, 'panel' => ['block' => FALSE, 'retry' => TRUE, 'denied' => FALSE]], $denied['answered'], 'refus du droit, le panneau redit la consigne du serveur');
		$this->assertFalse($denied['again'], 'la fermeture redemandée oublie le refus du droit');

		$other = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'answer' => ['__instructions' => [['errors', [[['MarketDevice::pending.notEmpty', 'refus', NULL]]]]], 'disconnected' => FALSE, 'denied' => FALSE]]);

		$this->assertEquals(['result' => 'refused', 'returnDenied' => FALSE, 'panel' => ['block' => FALSE, 'retry' => FALSE, 'denied' => TRUE]], $other['answered'], 'autre refus, le panneau propose d\'encaisser puis de refermer');

	}

	/**
	 * Remarque 1 de la passe ui de L3e-c2 : le bloc de la carte que le serveur a montrée en attente se retire seul à la
	 * fin du compte à rebours rendu par le serveur, et « Fermer le poste » revient, sans recharger la page. L'appareil
	 * n'a aucune vente qui attende : c'est le cas de la réponse perdue.
	 */
	public function testPanelReleasesTheChargeSentAtItsDeadline(): void {

		$scenario = '
			Device.isSupported = () => true;

			const element = (dataset = {}, hidden = true) => {
				const node = {dataset: dataset, textContent: "", innerHTML: "", hidden: hidden};
				node.classList = {
					remove: () => node.hidden = false,
					toggle: (name, force) => node.hidden = force
				};
				return node;
			};

			const charging = element({marketDeviceChargingSent: "1"}, false);
			const returnable = element({}, true);

			const nodes = {
				"[data-market-device-charging]": [charging],
				"[data-market-device-charging-sent]": [charging],
				"[data-market-device-returnable]": [returnable]
			};

			const panel = {
				qs: (selector, found) => {
					const node = (nodes[selector] ?? [])[0] ?? null;
					if(node !== null && found) {
						found(node);
					}
					return node;
				},
				qsa: (selector, each) => (nodes[selector] ?? []).forEach(each)
			};

			const node = Object.assign(element(), {qs: () => null, qsa: () => null, parentElement: panel});
			node.firstParent = () => node;
			Device.getContext = () => ({structure: 1, market: 2, user: 3});

			Device.showPoste(node);

			const read = () => ({charging: charging.hidden, returnable: returnable.hidden});

			sleep(50).then(() => {
				const before = read();
				return sleep(1200).then(() => emit({before: before, after: read()}));
			});
		';

		$result = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => []]);

		$this->assertEquals(['charging' => FALSE, 'returnable' => TRUE], $result['before'], 'avant l\'échéance, la carte attend et le poste ne se ferme pas');
		$this->assertEquals(['charging' => TRUE, 'returnable' => FALSE], $result['after'], 'à l\'échéance, le bloc se retire et « Fermer le poste » revient');

	}

	/**
	 * La fermeture du poste dit au serveur qu'il se ferme (décidé le 2026-11-10) : la file qu'elle vide part avec
	 * `returning`, que l'envoi ordinaire ne porte pas. Une vente que le serveur fait garder parce qu'elle attend SumUp
	 * garde `chargeWaiting`, et la fermeture rend `terminal` au lieu de `offline` : le panneau dit au vendeur que c'est
	 * SumUp qu'il attend, pas le réseau. Mise de côté, elle laisse la file vide et le poste se rend.
	 */
	public function testCloseReturnTellsTheServerAndNamesSumup(): void {

		$scenario = '
			Send.network = "online";
			Send.sendReturn = () => sleep(1).then(() => "returned");
			Store.updateSale = storeUpdateSale;

			const posted = [];

			context.Ajax = {
				Query: class {
					url(url) {
						this.address = url;
						return this;
					}
					body(body) {
						this.posted = body;
						return this;
					}
					fetch() {
						if(this.address.endsWith(":doSend")) {
							posted.push(this.posted.returning ?? null);
							return sleep(1).then(() => input.answer);
						}
						return sleep(1).then(() => ({}));
					}
				}
			};

			const deviceContext = {structure: 1, market: 2, user: 3};

			(input.flushFirst ? Send.flush(deviceContext, state.entry.key, {wait: true, force: true}) : Promise.resolve())
				.then(() => {
					const flushed = {posted: posted.splice(0), chargeWaiting: state.sales[0].chargeWaiting === true};
					return Send.closeReturn(deviceContext, state.entry, null, () => Promise.resolve(), false)
						.then(result => emit({flushed: flushed, posted: posted, result: result, chargeWaiting: state.sales[0].chargeWaiting === true, state: state.sales[0].state}));
				});
		';

		$sales = [$this->getSale(1)];

		$waiting = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => $sales, 'answer' => ['verdict' => 'keep', 'disconnected' => FALSE, 'chargeWaiting' => TRUE], 'flushFirst' => TRUE]);

		$this->assertEquals([NULL], $waiting['flushed']['posted'], 'un envoi ordinaire ne dit pas que le poste se ferme');
		$this->assertTrue($waiting['flushed']['chargeWaiting'], 'la vente gardée sait qu\'elle attend SumUp');
		$this->assertEquals([1], $waiting['posted'], 'la fermeture le dit au serveur');
		$this->assertEquals('terminal', $waiting['result'], 'et nomme SumUp, pas le réseau');

		$network = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => $sales, 'answer' => ['verdict' => 'keep', 'disconnected' => FALSE], 'flushFirst' => TRUE]);

		$this->assertFalse($network['chargeWaiting'], 'une vente gardée pour une autre raison n\'attend pas SumUp');
		$this->assertEquals('offline', $network['result']);

		$setAside = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => $sales, 'answer' => ['verdict' => 'setAside', 'disconnected' => FALSE], 'flushFirst' => FALSE]);

		$this->assertEquals([1], $setAside['posted']);
		$this->assertEquals('returned', $setAside['result'], 'mise de côté, la vente laisse le poste se rendre');

	}

	/**
	 * Recette du lot sumup-illisible C : pendant qu'une vente du poste attend SumUp, la marque de l'en-tête dit SumUp,
	 * comme le bloc du panneau, et non « Hors ligne » : le réseau répond. Sans réseau, elle redit hors ligne, et un
	 * renvoi en cours reste un envoi. La marque restée sur une vente reçue ne compte plus.
	 */
	public function testMarkNamesSumupWhileASaleWaitsForIt(): void {

		$open = $this->getEntry();
		$sumup = $this->getSale(1, ['chargeWaiting' => TRUE]);

		$cases = [
			'terminal' => [$open, [$sumup, $this->getSale(2)], 'online'],
			'queued, hors ligne' => [$open, [$sumup], 'offline'],
			'sending, renvoi en cours' => [$open, [['state' => 'sending'] + $sumup], 'online'],
			'terminal, poste terminé' => [$this->getEntry(['state' => 'ended']), [$sumup], 'online'],
			'queued, vente reçue qui garde la marque' => [$open, [['state' => 'sent', 'saleId' => 91] + $sumup, $this->getSale(2)], 'online'],
		];

		$result = $this->evaluate('
			const marks = {};
			for(const [name, [entry, sales, network]] of Object.entries(input.cases)) {
				marks[name] = Queue.getMark(entry, sales, network);
			}
			emit(marks);
		', ['entry' => NULL, 'sales' => [], 'cases' => $cases]);

		foreach(array_keys($cases) as $name) {
			$this->assertEquals(explode(',', $name)[0], $result[$name], $name);
		}

	}

	/**
	 * Recette du lot sumup-illisible C2 : tant que le poste est ouvert, le bloc « Une vente attend SumUp » propose de le
	 * fermer ; une fois la fermeture demandée, il dit quand elle aboutira.
	 */
	public function testSumupBlockSaysWhenTheReturnEnds(): void {

		$scenario = '
			Device.isSupported = () => true;
			Device.getContext = () => ({structure: 1, market: 2, user: 3});
			Send.network = "online";
			context.money = value => value.toFixed(2) + " €";

			const element = (dataset = {}) => {
				const node = {dataset: dataset, hidden: true, textContent: ""};
				node.classList = {
					add: () => node.hidden = true,
					remove: () => node.hidden = false,
					toggle: (name, force) => node.hidden = force
				};
				return node;
			};

			const text = element({marketDeviceLabel: "Ouvert {time} {amount}", marketDeviceLabelReturning: "Demandée {time} {amount}"});
			const block = Object.assign(element(), {qs: (selector, found) => (selector === "[data-market-device-terminal-text]") ? found(text) : null});

			const panel = {
				qs: (selector, found) => (selector === "[data-market-device-terminal]") ? found(block) : null,
				qsa: () => null
			};

			const node = Object.assign(element(), {parentElement: panel, qs: () => null, qsa: () => null});

			Device.showPoste(node);

			sleep(50).then(() => emit({hidden: block.hidden, text: text.textContent}));
		';

		$sales = [$this->getSale(1, ['chargeWaiting' => TRUE, 'sale' => ['key' => self::KEY, 'marketSequence' => 1, 'soldAt' => '2026-11-11 12:18:04', 'payments' => [['amount' => 300]]]])];

		$this->assertEquals(['hidden' => FALSE, 'text' => 'Ouvert 12:18 3.00 €'], $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => $sales]), 'poste ouvert, le bloc propose de le fermer');
		$this->assertEquals(['hidden' => FALSE, 'text' => 'Demandée 12:18 3.00 €'], $this->evaluate($scenario, ['entry' => $this->getEntry(['state' => 'returning']), 'sales' => $sales]), 'fermeture demandée, le bloc dit quand elle aboutira');

	}

	/**
	 * Une fermeture lancée hors ligne, puis la réponse de doReturn : `$answer['json']` pour une réponse lisible, que la
	 * chaîne ajax a déjà affichée, ou `$answer['status']` pour une requête rejetée, NULL sans réponse. Rend le journal,
	 * l'entrée après la réponse, puis après une fermeture redemandée.
	 */
	private function evaluateReturnAnswered(array $answer): array {

		$scenario = '
			Device.isSupported = () => true;
			Device.getContext = () => ({structure: 1, market: 2, user: 3});
			Device.getMark = () => null;
			Device.render = () => sleep(1);
			Device.leavePanel = () => state.journal.push("leave");
			Device.refreshCancel = () => null;

			Send.network = "offline";
			Send.flush = () => sleep(1);

			context.SellingMarketDeviceSeal.sealReturn = () => Promise.resolve("seal");
			context.Ajax = {
				Query: class {
					constructor() {
						this.status = null;
					}
					url() {
						return this;
					}
					body() {
						return this;
					}
					fetch() {
						state.journal.push("return");
						if(input.answer.json !== undefined) {
							this.status = 200;
							return sleep(1).then(() => input.answer.json);
						}
						this.status = input.answer.status;
						return sleep(1).then(() => Promise.reject(new Error("rejet")));
					}
				}
			};

			const read = () => ({state: state.entry.state, returnRefused: state.entry.returnRefused ?? null, mark: Queue.getMark(state.entry, state.sales, "online")});

			Device.close({firstParent: () => null});

			sleep(200).then(() => {

				const answered = read();
				const network = Send.network;

				return Store.setState(state.entry, state.entry.key, "returning").then(() => emit({answered: answered, network: network, journal: state.journal, again: read()}));

			});
		';

		return $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'answer' => $answer]);

	}

	/**
	 * E1 de la recette réelle : une vente gardée attend son renvoi, que le minuteur de l'onglet lance. Le renvoi
	 * réussi vide la file, et la marque se redessine sur la file vide ; celle d'un autre poste, dont la déconnexion
	 * a posé le minuteur dans cet onglet, ne redessine pas la marque de la page.
	 */
	public function testScheduledRetryRedrawsTheMark(): void {

		$result = $this->evaluate('
			const contextPage = {structure: 1, market: 2, user: 3};

			Device.getContext = () => contextPage;
			Device.render = rendered => {
				state.journal.push("render:" + rendered.market + ":" + state.sales.length);
				return Promise.resolve();
			};

			// Le serveur reçoit la vente : la file se vide
			Send.drain = () => sleep(5).then(() => {
				state.sales = [];
			});

			Device.listen();

			const play = async () => {

				const results = {};

				for(const [name, market] of [["poste de la page", 2], ["autre poste", 7]]) {

					state.journal = [];
					state.sales = [{...input.sales[0], retryAt: Date.now() + 30}];

					Send.schedule({structure: 1, market: market, user: 3}, input.sales[0].key, state.sales);

					await sleep(200);

					results[name] = state.journal;

				}

				emit(results);

			};

			play();
		', ['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['attempts' => 1])]]);

		$this->assertEquals(['render:2:0'], $result['poste de la page'], 'la marque se redessine sur la file vide');
		$this->assertEquals([], $result['autre poste'], 'la marque de la page ne suit que son poste');

	}

	/**
	 * L'aiguillage du rendu (lot R13a) : avec `data-offline` sur la marque, l'écran se garde, avec le service worker
	 * de sa version (`save()`, lot R15a), tant que l'appareil tient le poste, ouvert ou en fermeture demandée, et rien
	 * ne se désarme ; sans l'attribut, l'appareil se désarme pour la structure de la caisse, poste tenu ou non, et les
	 * ventes reçues que l'écran porte quittent quand même l'appareil (`save()` sans instantané).
	 */
	public function testRenderArmsOnlyWithTheOffer(): void {

		$result = $this->evaluate('
			const contextPage = {structure: 1, market: 2, user: 3};
			const mark = {dataset: {}, qsa() {}};

			Object.assign(Device, {
				getMark: () => mark,
				paintMark: () => null,
				watch: () => null
			});

			context.SellingMarketDeviceShell = {
				save: (saved, key, offline) => {
					state.journal.push("save:" + offline);
					return Promise.resolve();
				},
				disarm: disarmed => {
					state.journal.push("disarm:" + disarmed.structure);
					return Promise.resolve();
				}
			};
			context.SellingMarketDeviceSale.list = () => Promise.resolve();
			context.SellingMarketDeviceSend.schedule = () => null;

			const entry = state.entry;
			const cases = {
				"offre, poste ouvert": [{offline: ""}, "open"],
				"offre, fermeture demandée": [{offline: ""}, "returning"],
				"offre, sans poste": [{offline: ""}, null],
				"sans offre, poste ouvert": [{}, "open"],
				"sans offre, sans poste": [{}, null]
			};

			const play = async () => {

				const results = {};

				for(const [name, [dataset, entryState]] of Object.entries(cases)) {
					state.journal = [];
					mark.dataset = dataset;
					state.entry = (entryState === null) ? null : {...entry, state: entryState};
					await Device.render(contextPage);
					results[name] = state.journal;
				}

				emit(results);

			};

			play();
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(['save:true'], $result['offre, poste ouvert'], 'avec l\'offre, l\'écran se garde');
		$this->assertEquals(['save:true'], $result['offre, fermeture demandée'], 'de même tant que la fermeture attend le serveur');
		$this->assertEquals([], $result['offre, sans poste'], 'sans poste, rien ne s\'arme ni ne se désarme');
		$this->assertEquals(['save:false', 'disarm:1'], $result['sans offre, poste ouvert'], 'sans l\'offre, rien ne s\'inscrit et la structure de la caisse se désarme');
		$this->assertEquals(['disarm:1'], $result['sans offre, sans poste'], 'sans l\'offre, la structure se désarme même sans poste');

	}

	/**
	 * La page de la caisse se charge avec une vente en file sur un poste dont la fermeture est demandée : la reprise
	 * l'envoie, rend le poste et l'efface avant le premier dessin (synchronize()). La liste du serveur rendue avec la
	 * page ne la porte pas, et doit se relire, sans quoi l'écran compte une vente de moins que le serveur jusqu'au
	 * rechargement suivant. Sans vente en file au chargement, rien ne se relit.
	 */
	public function testQueueSentBeforeTheFirstDrawRefreshesTheList(): void {

		$scenario = '
			const contextPage = {structure: 1, market: 2, user: 3};

			Object.assign(Device, {
				getContext: () => contextPage,
				getMark: () => ({dataset: {}, qsa() {}}),
				isSupported: () => true,
				// La reprise envoie la file, rend le poste et l efface
				synchronize: () => sleep(5).then(() => {
					state.journal.push("synchronize");
					state.sales = [];
					state.entry = null;
				})
			});

			context.document.querySelectorAll = () => [];
			context.document.querySelector = () => null;
			context.SellingMarketDeviceSale.refreshList = () => {
				state.journal.push("refresh");
				return Promise.resolve();
			};

			Device.resume();

			Device.ready.then(() => sleep(20)).then(() => emit(state.journal));
		';

		$this->assertEquals(['synchronize', 'refresh'], $this->evaluate($scenario, ['entry' => $this->getEntry(['state' => 'returning']), 'sales' => [$this->getSale(1, ['sale' => ['key' => self::KEY, 'marketSequence' => 1, 'soldAt' => '2026-10-21 04:42:27', 'payments' => [['amount' => 300]]]])]]));
		$this->assertEquals(['synchronize'], $this->evaluate($scenario, ['entry' => $this->getEntry(['state' => 'returning']), 'sales' => []]));

	}

	/**
	 * Recette du lot sumup-illisible C, fermeture pendant une attente de SumUp : la fermeture reste demandée, et c'est
	 * une reprise qui rend le poste, après le chargement de la page Postes de caisse. La liste que le serveur a rendue
	 * avec la page le porte encore ouvert, avec son bloc : elle se relit, comme après le geste. Ailleurs, et quand le
	 * rendu n'aboutit pas, rien ne se relit.
	 */
	public function testReturnAtTheResumeRefreshesThePostes(): void {

		$scenario = '
			const contextPage = {structure: 1, market: 2, user: 3};

			Object.assign(Device, {
				getContext: () => contextPage,
				getMark: () => ({dataset: {}, qsa() {}}),
				isSupported: () => true,
				readService: () => sleep(1).then(() => ({service: {status: "open"}, selling: true})),
				// La fermeture demandée part sous la relecture : la file envoyée, le poste rendu puis effacé
				returnService: () => sleep(5).then(() => {
					state.journal.push("return");
					if(input.result === "returned") {
						state.sales = [];
						state.entry = null;
					}
					return input.result;
				}),
				navigate: url => state.journal.push("navigate:" + url)
			});

			Store.markResumed = () => sleep(1);

			context.location = {href: "/caisse/2/postes"};
			context.document.getElementById = id => (id === "market-devices" && input.postes) ? {} : null;
			context.document.qs = () => null;
			context.document.querySelectorAll = () => [];
			context.document.querySelector = () => null;
			context.SellingMarketDeviceSale.refreshList = () => Promise.resolve();

			Device.resume();

			Device.ready.then(() => sleep(20)).then(() => emit(state.journal));
		';

		// La vente porte de quoi se dessiner dans la liste, que le rendu repeint avant la relecture de la page
		$input = ['entry' => $this->getEntry(['state' => 'returning']), 'sales' => [$this->getSale(1, ['chargeWaiting' => TRUE, 'sale' => ['key' => self::KEY, 'marketSequence' => 1, 'soldAt' => '2026-11-11 12:18:04', 'payments' => [['amount' => 300]]]])]];

		$this->assertEquals(['return', 'navigate:/caisse/2/postes'], $this->evaluate($scenario, $input + ['result' => 'returned', 'postes' => TRUE]), 'le poste rendu par la reprise quitte la page Postes de caisse');
		$this->assertEquals(['return'], $this->evaluate($scenario, $input + ['result' => 'returned', 'postes' => FALSE]), 'ailleurs, la caisse ne montre pas la liste du serveur');
		$this->assertEquals(['return'], $this->evaluate($scenario, $input + ['result' => 'terminal', 'postes' => TRUE]), 'une fermeture qui attend encore SumUp ne relit rien');

	}

	/**
	 * R1 de la recette (« ça scintille ») : au premier chargement, la marque et la liste se peignent depuis la
	 * base de l'appareil avant que la reprise n'interroge le serveur ; à la page suivante du même poste, depuis la
	 * mémoire, avant même que resume() ne rende la main, donc avant que le navigateur ne peigne l'écran du serveur seul.
	 * La mémoire d'un poste ne peint jamais celui d'un autre marché.
	 */
	public function testDevicePaintsBeforeTheServer(): void {

		$result = $this->evaluate('
			let contextPage = {structure: 1, market: 2, user: 3};

			Object.assign(Device, {
				getContext: () => contextPage,
				getMark: () => ({dataset: {}, qsa() {}}),
				isSupported: () => true,
				readService: () => {
					state.journal.push("service");
					return sleep(1).then(() => ({service: {status: "open"}, selling: true}));
				},
				paint: (painted, data) => state.journal.push("paint:" + painted.market + ":" + data.drafts.map(draft => draft.id).join(",")),
				paintMark: () => null
			});

			context.SellingMarketDeviceShell = {presume: () => Promise.resolve(), save: () => Promise.resolve(), disarm: () => Promise.resolve()};
			context.SellingMarketDeviceSale.list = () => {
				state.journal.push("list");
				return Promise.resolve();
			};

			const play = async () => {

				const results = {};

				Device.resume();
				results.firstLoad = state.journal.splice(0);

				await Device.ready;
				await sleep(20);
				results.firstLoadThen = state.journal.splice(0);

				Device.resume();
				results.nextPage = state.journal.splice(0);

				await Device.ready;
				await sleep(20);
				state.journal = [];

				contextPage = {structure: 1, market: 7, user: 3};

				Device.resume();
				results.otherMarket = state.journal.splice(0);

				await Device.ready;
				await sleep(20);

				emit(results);

			};

			play();
		', ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [['id' => 41, 'revision' => 1, 'items' => [], 'payments' => [], 'charge' => NULL]]]);

		$this->assertEquals([], $result['firstLoad'], 'au premier chargement, rien en mémoire ne se peint');
		$this->assertEquals(['paint:2:41', 'service'], array_slice($result['firstLoadThen'], 0, 2), 'la base de l\'appareil se peint avant l\'appel au serveur');
		$this->assertEquals(['paint:2:41'], $result['nextPage'], 'la page suivante se peint depuis la mémoire, dans la tâche où elle se pose');
		$this->assertEquals([], $result['otherMarket'], 'la mémoire du marché 2 ne peint pas la caisse du marché 7');

	}

	/**
	 * R1 de la recette : la vente dessinée depuis la mémoire, avant que la reprise ne relise l'appareil,
	 * n'accepte aucun geste ; relue, elle les accepte.
	 */
	public function testRememberedSaleRefusesGestures(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;

			context.Lime = {Dropdown: {purge: () => Promise.resolve()}};
			Device.render = () => Promise.resolve();
			Store.deleteDraft = () => {
				state.journal.push("delete");
				return Promise.resolve(false);
			};

			Sale.getContainer = () => ({contains: () => true});
			Sale.current = {draft: 41};

			const click = remembered => {

				Sale.view = {id: 41, revision: 1, remembered: remembered};

				const action = {dataset: {marketDeviceAction: "delete"}, classList: {contains: () => false}};
				const journal = [];
				const event = {
					target: {closest: selector => (selector === "[data-market-device-action]") ? action : null},
					preventDefault: () => journal.push("preventDefault"),
					stopImmediatePropagation: () => journal.push("stop")
				};

				const taken = Sale.click(event, {structure: 1, market: 2, user: 3});

				return {taken: taken, journal: journal};

			};

			const play = async () => {

				const results = {remembered: click(true)};
				await sleep(5);
				results.rememberedWritten = state.journal.splice(0);

				results.read = click(false);
				await sleep(5);
				results.readWritten = state.journal.splice(0);

				emit(results);

			};

			play();
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertTrue($result['remembered']['taken'], 'le clic est pris, il ne part pas au serveur');
		$this->assertEquals(['preventDefault', 'stop'], $result['remembered']['journal']);
		$this->assertEquals([], $result['rememberedWritten'], 'la vente dessinée depuis la mémoire n\'écrit rien');
		$this->assertTrue($result['read']['taken']);
		$this->assertEquals(['delete'], $result['readWritten'], 'relue, la vente accepte le geste');

	}

	/**
	 * R1 de la recette, relecture : une ligne de la liste repeinte depuis la mémoire n'ouvre sa vente qu'une
	 * fois la reprise rendue, et la vente choisie dans la liste pendant la reprise l'emporte sur celle que l'adresse
	 * nommait (wakeup()). Une ouverture qui attend ne suit pas le vendeur sur une autre page.
	 */
	public function testLineWaitsForTheResumeAndLastChoiceWins(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const contextPage = {structure: 1, market: 2, user: 3};

			const mark = {isConnected: true};

			let resolve = null;
			Device.ready = new Promise(done => resolve = done);
			Device.render = () => Promise.resolve();
			Device.getMark = () => mark;

			Sale.show = (shown, target) => {
				state.journal.push("show:" + target.draft);
				return Promise.resolve();
			};

			const line = {dataset: {marketDeviceLine: "draft", marketDeviceKey: "52"}};
			const event = {
				target: {closest: selector => (selector === "[data-market-device-line]") ? line : null},
				preventDefault() {},
				stopImmediatePropagation() {}
			};

			const play = async () => {

				// L ouverture que pose wakeup() pour la vente 41 nommée par l adresse, puis le clic sur la ligne 52
				Sale.showWhenReady(contextPage, {draft: 41});
				const taken = Sale.click(event, contextPage);

				await sleep(5);
				const beforeReady = state.journal.splice(0);

				resolve();
				await sleep(5);
				const afterReady = state.journal.splice(0);

				// Le vendeur clique la ligne, puis quitte la page avant la fin de la reprise
				Device.ready = new Promise(done => resolve = done);
				Sale.click(event, contextPage);
				mark.isConnected = false;
				resolve();
				await sleep(5);

				emit({taken: taken, beforeReady: beforeReady, afterReady: afterReady, pageLeft: state.journal.splice(0)});

			};

			play();
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertTrue($result['taken']);
		$this->assertEquals([], $result['beforeReady'], 'avant la reprise, la ligne n\'ouvre rien');
		$this->assertEquals(['show:52'], $result['afterReady'], 'le dernier choix l\'emporte, la vente de l\'adresse ne se rouvre pas par-dessus');
		$this->assertEquals([], $result['pageLeft'], 'la page quittée, l\'ouverture qui attendait ne ramène pas le vendeur');

	}

	/**
	 * R2 de la recette : le poste de cet appareil se ferme avec la clôture, qui ne laisse ouverts que les
	 * autres. Le panneau rend les blocs de chaque poste et ceux d'un appareil sans poste ; l'appareil montre les siens,
	 * à l'ouverture du panneau comme quand la marque se repeint, et ceux d'un appareil sans poste quand il n'en tient
	 * aucun ou que le sien n'est pas parmi les postes ouverts.
	 */
	public function testCloseShowsTheBlocksOfThisPoste(): void {

		$result = $this->evaluate('
			const nodes = ["", "9", "12"].map(value => {
				const node = {dataset: {marketDeviceCloseFor: value}, hidden: null};
				node.classList = {toggle: (name, force) => node.hidden = force};
				return node;
			});

			context.document.qsa = selector => (selector === "[data-market-device-close-for]") ? nodes : [];

			const shown = () => nodes.filter(node => node.hidden === false).map(node => node.dataset.marketDeviceCloseFor);

			Object.assign(Device, {
				getMark: () => ({qsa() {}}),
				showChargingReason: () => null
			});

			const results = {};

			Device.showClose(12);
			results.thisPoste = shown();

			Device.showClose(null);
			results.noPoste = shown();

			Device.showClose(31);
			results.posteElsewhere = shown();

			Device.paintMark({entry: copy(state.entry), sales: [], drafts: []});
			results.mark = shown();

			emit(results);
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(['12'], $result['thisPoste'], 'l\'appareil qui tient un poste ouvert montre les blocs du sien, et eux seuls');
		$this->assertEquals([''], $result['noPoste'], 'l\'appareil sans poste montre ceux qui portent sur tous les postes');
		$this->assertEquals([''], $result['posteElsewhere'], 'un poste qui n\'est pas parmi les postes ouverts compte comme aucun');
		$this->assertEquals(['9'], $result['mark'], 'la marque repeinte choisit les blocs du poste qu\'elle relit');

	}

	/**
	 * R3 de la recette (« je devrais avoir une expérience fluide ? »), étendu par le lot R8 : la lecture du
	 * poste qui n'a aucune réponse de l'application, réseau coupé, page 502 de nginx ou page d'un portail en 200, est
	 * traitée comme une coupure, sans que la requête montre quoi que ce soit, et le réseau n'est pas déclaré présent.
	 * Un refus (404) et une erreur du serveur (500) se montrent toujours, le réseau présent.
	 */
	public function testRequestWithoutAnswerShowsNothing(): void {

		$cases = [
			'sans réponse' => [NULL, 'offline', []],
			'200 illisible' => [200, 'offline', []],
			'502' => [502, 'offline', []],
			'503' => [503, 'offline', []],
			'404' => [404, 'online', ['<h1>404</h1>']],
			'500' => [500, 'online', ['<h1>500</h1>']],
		];

		foreach($cases as $name => [$status, $network, $shown]) {

			$result = $this->evaluateServiceRead($status);

			$this->assertEquals(NULL, $result['service'], $name.' : la lecture du poste ne rend rien');
			$this->assertEquals($network, $result['network'], $name.' : le réseau');
			$this->assertEquals($shown, $result['shown'], $name.' : ce qui se montre');

		}

	}

	/**
	 * Lot R8 : la grille d'un client choisi se lit sur le serveur. Sans réponse de l'application, réseau coupé, page
	 * 502 ou page d'un portail, la caisse dit que le geste attend le réseau, déclare le réseau absent et redessine sa
	 * marque. Un refus ou une erreur du serveur laisse le réseau présent, sans rien redessiner.
	 */
	public function testCustomerGridWithoutAnswerMarksTheDeviceOffline(): void {

		$cases = [
			'sans réponse' => [NULL, 'offline', ['hors ligne'], 1],
			'200 illisible' => [200, 'offline', ['hors ligne'], 1],
			'502' => [502, 'offline', ['hors ligne'], 1],
			'404' => [404, 'online', [], 0],
			'500' => [500, 'online', [], 0],
		];

		foreach($cases as $name => [$status, $network, $shown, $rendered]) {

			$result = $this->evaluate('
				const shown = [];
				let rendered = 0;

				context.Lime = {Alert: {showStaticError: message => shown.push(message)}, Panel: {closeLast() {}}};

				context.Ajax = {
					Query: class {
						status = null;
						method() {
							return this;
						}
						url() {
							return this;
						}
						renderKo() {
							return Promise.resolve();
						}
						fetch() {
							this.status = input.answer;
							return sleep(1).then(() => this.renderKo()).then(() => Promise.reject());
						}
					}
				};

				Device.render = () => {
					rendered++;
					return Promise.resolve();
				};

				const Sale = context.SellingMarketDeviceSale;
				const field = {value: "Anatole", dataset: {marketDeviceOffline: "hors ligne"}};
				const hidden = {value: "7"};

				Sale.chosen = {customer: 7, customerName: "Anatole", discount: 0};
				Sale.view = {customer: null};

				Send.network = "online";

				Sale.submitCustomer({structure: 1, market: 2, user: 3}, {qs: selector => selector.includes("hidden") ? hidden : field});

				sleep(20).then(() => emit({network: Send.network, shown: shown, rendered: rendered}));
			', ['entry' => $this->getEntry(), 'sales' => [], 'answer' => $status]);

			$this->assertEquals($network, $result['network'], $name.' : le réseau');
			$this->assertEquals($shown, $result['shown'], $name.' : la phrase du réseau');
			$this->assertEquals($rendered, $result['rendered'], $name.' : la marque redessinée');

		}

	}

	/**
	 * Lot R8 : le ticket d'une vente reçue s'imprime en ligne par doCloseTicket. Sans réponse de l'application, réseau
	 * coupé, page 502 ou page d'un portail, il rend null, et l'appelant l'imprime sur l'appareil ; le réseau n'est pas
	 * déclaré présent. Un refus ou une erreur du serveur (`failed`) n'imprime rien sur l'appareil, le serveur ayant
	 * peut-être déjà fermé la vente.
	 */
	public function testOnlineTicketWithoutAnswerPrintsOnTheDevice(): void {

		$cases = [
			'sans réponse' => [NULL, NULL, 'offline'],
			'200 illisible' => [200, NULL, 'offline'],
			'502' => [502, NULL, 'offline'],
			'404' => [404, 'failed', 'online'],
			'500' => [500, 'failed', 'online'],
		];

		foreach($cases as $name => [$status, $outcome, $network]) {

			$result = $this->evaluate('
				vm.runInContext(readFileSync('.json_encode(self::TICKET).', "utf8") + ";globalThis.SellingMarketDeviceTicket = SellingMarketDeviceTicket;", context);

				context.Ajax = {
					Query: class {
						status = null;
						renderOk() {
							return Promise.resolve();
						}
						renderKo() {
							return Promise.resolve();
						}
						url() {
							return this;
						}
						body() {
							return this;
						}
						fetch() {
							this.status = input.answer;
							return sleep(1).then(() => this.renderKo()).then(() => Promise.reject());
						}
					}
				};

				Send.network = "online";

				context.SellingMarketDeviceTicket.printOnline({structure: 1, market: 2, user: 3}, {key: input.entry.key, sequence: 1, saleId: 91})
					.then(outcome => emit({outcome: outcome, network: Send.network}));
			', ['entry' => $this->getEntry(), 'sales' => [], 'answer' => $status]);

			$this->assertEquals($outcome, $result['outcome'], $name);
			$this->assertEquals($network, $result['network'], $name.' : le réseau');

		}

	}

	/**
	 * Lot R8 : chaque requête que la caisse lance d'elle-même lit la même règle (SellingMarketDeviceQueue.getFailure()).
	 * L'envoi d'une vente, l'acte d'un ticket, la mise de côté d'une vente refusée et la carte ne déclarent pas le
	 * réseau présent sans réponse de l'application : réseau coupé, page 502 ou 504, page d'un portail en 200. Un refus
	 * et une erreur du serveur le déclarent présent. Seul un refus efface la prise d'un poste, que tout le reste garde
	 * pour la reprise.
	 */
	public function testEveryRequestReadsTheSameRule(): void {

		$cases = [
			'sans réponse' => [NULL, 'offline', 'offline', 'lost'],
			'200 illisible' => [200, 'offline', 'offline', 'lost'],
			'502' => [502, 'offline', 'offline', 'lost'],
			'504' => [504, 'offline', 'offline', 'lost'],
			'404' => [404, 'online', 'refused', 'refused'],
			'429' => [429, 'online', 'offline', 'lost'],
			'500' => [500, 'online', 'offline', 'lost'],
		];

		$sale = $this->getSale(1);
		$ticket = $this->getSale(2, ['state' => 'sent', 'ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE]);

		foreach($cases as $name => [$status, $network, $take, $charge]) {

			$result = $this->evaluate('
				context.Ajax = {
					Query: class {
						status = null;
						renderKo() {
							return Promise.resolve();
						}
						url() {
							return this;
						}
						body() {
							return this;
						}
						fetch() {
							this.status = input.answer;
							return sleep(1).then(() => this.renderKo()).then(() => Promise.reject());
						}
					}
				};

				const poste = {structure: 1, market: 2, user: 3};
				const networks = {};

				Store.erase = () => sleep(1);
				context.SellingMarketDeviceCharge.terminal = {route: "/sumup/readerCheckout:", unreached: []};

				const play = async () => {

					Send.network = "online";
					await Send.drain(poste, input.entry.key, false);
					networks.sale = Send.network;

					state.sales = [input.ticket];
					Send.network = "online";
					await Send.drainTickets(poste);
					networks.ticket = Send.network;

					Send.network = "online";
					await Send.setAsideRefused(poste, null, input.sale, 0);
					networks.setAside = Send.network;

					Send.network = "online";
					const charge = await context.SellingMarketDeviceCharge.post(poste, null, "doCharge", {amount: 1});
					networks.charge = Send.network;

					const take = await Device.sendTake(copy(state.entry), null);

					emit({networks: networks, take: take, charge: Object.keys(charge)[0]});

				};

				play();
			', ['entry' => $this->getEntry(), 'sales' => [$sale], 'sale' => $sale, 'ticket' => $ticket, 'answer' => $status]);

			$this->assertEquals(['sale' => $network, 'ticket' => $network, 'setAside' => $network, 'charge' => $network], $result['networks'], $name.' : le réseau');
			$this->assertEquals($take, $result['take'], $name.' : la prise du poste');
			$this->assertEquals($charge, $result['charge'], $name.' : la carte');

		}

	}

	/** Une file qui se vide d'un coup part au plus à 5 requêtes par seconde, dans l'ordre de ses numéros. */
	public function testQueueSendsAtMostFiveRequestsPerSecond(): void {

		$result = $this->evaluate('
			const sent = [];

			context.Ajax = {
				Query: class {
					status = null;
					renderKo() {
						return Promise.resolve();
					}
					url() {
						return this;
					}
					body(body) {
						this.posted = body;
						return this;
					}
					fetch() {
						sent.push({sequence: JSON.parse(this.posted.sale).marketSequence, at: Date.now()});
						return sleep(1).then(() => ({verdict: "received", sale: 91, disconnected: false}));
					}
				}
			};

			Send.drain({structure: 1, market: 2, user: 3}, input.entry.key, false).then(() => emit({
				sequences: sent.map(request => request.sequence),
				gaps: sent.slice(1).map((request, index) => request.at - sent[index].at)
			}));
		', ['entry' => $this->getEntry(), 'sales' => [$this->getSale(2), $this->getSale(3), $this->getSale(4), $this->getSale(5)]]);

		$this->assertEquals([2, 3, 4, 5], $result['sequences']);

		foreach($result['gaps'] as $gap) {
			// Un minuteur de node peut se déclencher une milliseconde avant son terme, et Date.now() tronque chacune des deux
			// bornes de l'écart à la milliseconde : 198 ms mesurées sur une passe chargée du 2026-11-23
			$this->assertTrue($gap >= 198, 'écart de '.$gap.' ms entre deux envois');
		}

	}

	/**
	 * Un 429 ne juge rien : la vente reste en tête et attend son renvoi sans que la suivante passe devant, et le
	 * remplacement d'un mode de règlement n'est pas oublié.
	 */
	public function testThrottledRequestKeepsTheQueue(): void {

		$result = $this->evaluate('
			let requests = 0;

			context.Ajax = {
				Query: class {
					status = null;
					renderKo() {
						return Promise.resolve();
					}
					url() {
						return this;
					}
					body() {
						return this;
					}
					fetch() {
						requests++;
						this.status = 429;
						return sleep(1).then(() => this.renderKo()).then(() => Promise.reject());
					}
				}
			};

			const before = Date.now();

			Send.drain({structure: 1, market: 2, user: 3}, input.entry.key, false).then(() => emit({
				requests: requests,
				network: Send.network,
				head: state.sales[0].state,
				attempts: state.sales[0].attempts,
				waits: state.sales[0].retryAt >= before + Queue.BACKOFF_FIRST,
				next: state.sales[1].state,
				replace: Queue.getReplaceVerdict({status: 429})
			}));
		', ['entry' => $this->getEntry(), 'sales' => [$this->getSale(2), $this->getSale(3)]]);

		$this->assertEquals([
			'requests' => 1,
			'network' => 'online',
			'head' => 'queued',
			'attempts' => 1,
			'waits' => TRUE,
			'next' => 'queued',
			'replace' => 'keep',
		], $result);

	}

	/**
	 * Lot G2j : une requête de la caisse qui pend, sans réponse ni échec, se conclut au délai d'envoi comme une coupure.
	 * La vente payée ouverte depuis sa ligne se peint hors ligne et rend son lien, la prise et la lecture du poste
	 * concluent à la coupure, et leur réponse tardive ne se rend plus. Seule la requête qui lit elle-même sa réponse
	 * tardive (`late`, l'envoi d'une carte) l'attend.
	 */
	public function testHangingRequestEndsAtTheDelay(): void {

		$result = $this->evaluate('
			const journal = [];

			// Le serveur répond, bien après le délai d envoi de 200 ms, comme le cadriciel : ok() rend la réponse
			// lue, ko() la coupure
			const Query = class {
				status = null;
				constructor(node) {
					this.triggerNode = node ?? null;
				}
				method() {
					return this;
				}
				url(url) {
					this.fetchUrl = url;
					return this;
				}
				body() {
					return this;
				}
				unlock() {
					journal.push("unlock:" + this.fetchUrl);
				}
				renderOk(json) {
					journal.push("renderOk:" + this.fetchUrl);
					return Promise.resolve();
				}
				renderKo() {
					return Promise.resolve();
				}
				ok(text, resolve, reject) {
					this.renderOk(JSON.parse(text)).then(() => resolve(JSON.parse(text)));
				}
				ko(text, reject) {
					this.renderKo(text).then(() => reject(text));
				}
				fetch() {
					return new Promise((resolve, reject) => setTimeout(() => {
						this.status = 200;
						this.ok(JSON.stringify({service: {status: "open"}, late: true}), resolve, reject);
					}, 600));
				}
			};

			context.Ajax = {Query: Query, Navigation: class extends Query {}};
			context.URL = URL;
			context.location = {href: "https://www.dev-ouvretaferme.org/caisse/2"};

			Device.render = () => Promise.resolve();
			Device.openOffline = href => {
				journal.push("offline:" + href);
				return true;
			};

			const href = "/caisse/2/vente/12";
			const link = {dataset: {marketDeviceReceived: href}, getAttribute: () => href, firstParent: () => null};
			const settled = {};
			const follow = (name, promise) => promise.then(value => settled[name] = value, () => settled[name] = "rejetée");

			Send.network = "online";

			follow("received", context.SellingMarketDeviceSale.readReceived({dataset: {}, isConnected: true}, href, link));
			follow("take", Device.sendTake(copy(state.entry), null));
			follow("service", Device.readService(copy(state.entry)));
			follow("late", Send.query(null, {late: true}).url("/late").fetch().then(json => json.late));

			sleep(400)
				.then(() => {
					const atDelay = {settled: {...settled}, network: Send.network, journal: journal.splice(0)};
					return sleep(400).then(() => emit({atDelay: atDelay, after: {settled: settled, journal: journal}}));
				});
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(['received' => FALSE, 'take' => 'offline', 'service' => NULL], $result['atDelay']['settled'], 'au délai, chaque requête a conclu à la coupure');
		$this->assertEquals('offline', $result['atDelay']['network'], 'la caisse se sait hors ligne');
		$this->assertTrue(in_array('offline:/caisse/2/vente/12', $result['atDelay']['journal']), 'la vente payée se peint hors ligne');
		$this->assertFalse(in_array('unlock:/caisse/2/vente/12', $result['atDelay']['journal']), 'le délai ne rend pas le verrou de son lien, que le cadriciel rend de lui-même avant (testLateAnswerKeepsTheNextLock)');

		$this->assertTrue($result['after']['settled']['late'], 'la requête qui lit sa réponse tardive l\'attend');
		$this->assertEquals(['renderOk:/late'], array_values(array_filter($result['after']['journal'], fn(string $line): bool => str_starts_with($line, 'renderOk'))), 'les réponses tardives des requêtes bornées ne se rendent pas');

	}

	/**
	 * Lot G2j : le cadriciel rend le verrou du nœud de lui-même avant le délai, puis encore au délai (Ajax.Query.fetch()).
	 * Le délai ne libère pas le verrou d'une requête partie depuis du même nœud. Depuis le lot G2m, le navigateur
	 * abandonne la requête au délai (AJAX_TIMEOUT) : la réponse simulée après lui ne lui parvient plus.
	 */
	public function testLateAnswerKeepsTheNextLock(): void {

		$result = $this->evaluate('
			const locks = {};

			// Le verrou et la réponse du cadriciel : le verrou se rend de lui-même après `hold`, et unlock() vient avant
			// ok()
			const Query = class {
				constructor(node) {
					this.node = node;
				}
				lock() {
					if(locks[this.node] !== undefined) {
						throw "LOCK_FAILED";
					}
					locks[this.node] = this.name;
					setTimeout(() => this.unlock(), this.hold);
				}
				unlock() {
					delete locks[this.node];
				}
				ok(text, resolve) {
					resolve(text);
				}
				ko(text, reject) {
					reject(text);
				}
				fetch() {
					this.lock();
					return new Promise((resolve, reject) => setTimeout(() => {
						this.unlock();
						this.ok("{}", resolve, reject);
					}, this.answer));
				}
			};

			const Bounded = Send.getBounded(Query);

			const first = new Bounded("lien");
			first.name = "première";
			first.hold = 100;
			first.answer = 900;

			Send.timeout = 300;
			first.fetch().catch(() => null);

			sleep(200)
				.then(() => {

					const second = new Bounded("lien");
					second.name = "seconde";
					second.hold = 2000;
					second.answer = 1200;

					Send.timeout = 5000;
					second.fetch().catch(() => null);

					const taken = locks.lien;

					return sleep(200).then(() => {
						const afterDelay = locks.lien ?? null;
						return sleep(600).then(() => emit({taken: taken, afterDelay: afterDelay, afterLateAnswer: locks.lien ?? null}));
					});

				});
		', ['entry' => NULL, 'sales' => []]);

		$this->assertEquals('seconde', $result['taken'], 'le verrou rendu par le cadriciel, la requête suivante le prend');
		$this->assertEquals('seconde', $result['afterDelay'], 'le délai de la première ne libère pas le verrou de la seconde');
		$this->assertEquals('seconde', $result['afterLateAnswer'], 'la réponse tardive de la première ne le libère pas non plus');

	}

	/**
	 * Lot G2j : une écriture qui crée une vente attend sa réponse au-delà du délai d'envoi. Peinte hors ligne, son lien
	 * rendu, elle se referait au geste suivant alors que le serveur l'a créée : un doublon de vente.
	 */
	public function testSaleCreationWaitsForItsAnswer(): void {

		$result = $this->evaluate('
			const journal = [];

			// Le serveur répond après le délai d envoi de 200 ms, comme le cadriciel
			const Query = class {
				status = null;
				constructor(node) {
					this.triggerNode = node ?? null;
				}
				url(url) {
					this.fetchUrl = url;
					return this;
				}
				unlock() {
					journal.push("unlock:" + this.fetchUrl);
				}
				renderOk(json) {
					journal.push("renderOk:" + this.fetchUrl);
					return Promise.resolve();
				}
				renderKo() {
					journal.push("renderKo:" + this.fetchUrl);
					return Promise.resolve();
				}
				ok(text, resolve, reject) {
					this.renderOk(JSON.parse(text)).then(() => resolve(JSON.parse(text)));
				}
				ko(text, reject) {
					this.renderKo(text).then(() => reject(text));
				}
				fetch() {
					return new Promise((resolve, reject) => setTimeout(() => {
						this.status = 200;
						this.ok(JSON.stringify({}), resolve, reject);
					}, 600));
				}
			};

			// Ajax.Navigation rend l adresse absolue, comme le cadriciel
			const Navigation = class extends Query {
				url(url) {
					return super.url("https://www.dev-ouvretaferme.org" + url);
				}
			};

			context.Ajax = {Query: Query, Navigation: Navigation};
			context.URL = URL;
			context.location = {href: "https://www.dev-ouvretaferme.org/caisse/2"};

			Device.render = () => Promise.resolve();
			Device.openOffline = href => {
				journal.push("offline:" + href);
				return true;
			};
			Device.showNetwork = () => journal.push("network");

			const Answerless = Device.getAnswerless(context.Ajax.Query);
			const AnswerlessNavigation = Device.getAnswerless(context.Ajax.Navigation);
			const settled = {};
			const follow = (name, promise) => promise.then(() => settled[name] = "rendue", () => settled[name] = "rejetée");

			Send.network = "online";

			follow("create", new Answerless({dataset: {}, firstParent: () => null}).url("/selling/market:doCreateSale").fetch());
			follow("duplicate", new AnswerlessNavigation({dataset: {}, firstParent: () => null}).url("/selling/sale:doDuplicate").fetch());

			sleep(400)
				.then(() => {
					const atDelay = {settled: {...settled}, network: Send.network, journal: journal.splice(0)};
					return sleep(400).then(() => emit({atDelay: atDelay, after: {settled: settled, journal: journal}}));
				});
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals([], $result['atDelay']['settled'], 'au délai, la création attend encore sa réponse');
		$this->assertEquals('online', $result['atDelay']['network'], 'la caisse ne se dit pas hors ligne');
		$this->assertEquals([], $result['atDelay']['journal'], 'rien ne se peint hors ligne et le geste reste verrouillé');

		$this->assertEquals(['create' => 'rendue', 'duplicate' => 'rendue'], $result['after']['settled'], 'la réponse tardive est rendue');
		$this->assertEquals(['renderOk:/selling/market:doCreateSale', 'renderOk:https://www.dev-ouvretaferme.org/selling/sale:doDuplicate'], $result['after']['journal'], 'la vente créée s\'ouvre, une seule fois');

	}

	/**
	 * Lot G2j : l'écran sans poste ouvert relit les autres postes, et cette relecture dit le réseau revenu et la caisse
	 * clôturée. Le réseau absent, la relecture suivante vient au délai d'un geste, pour que son retour se voie vite.
	 */
	public function testWatchSaysTheNetworkAndTheClosing(): void {

		$result = $this->evaluate('
			const Share = context.SellingMarketDeviceShare;
			const left = [];

			context.Ajax = {
				Query: class {
					status = null;
					method() {
						return this;
					}
					url() {
						return this;
					}
					unlock() {}
					renderKo() {
						return Promise.resolve();
					}
					fetch() {
						return sleep(1).then(() => ({others: [], selling: false}));
					}
				}
			};

			context.BroadcastChannel = class {
				addEventListener() {}
				postMessage() {}
			};

			Share.compare = () => null;
			Device.leaveSelling = context => {
				left.push(Send.closedMarkets.has(context.market));
				return true;
			};

			const delays = {};

			Send.network = "offline";
			delays.offline = Share.getDelay(false);

			Share.watch({structure: 1, market: 2, user: 3}).then(() => {
				delays.online = Share.getDelay(false);
				delays.gesture = Share.getDelay(true);
				emit({network: Send.network, left: left, delays: delays});
			});
		', ['entry' => NULL, 'sales' => []]);

		$this->assertEquals('online', $result['network'], 'la réponse dit le réseau revenu');
		$this->assertEquals([TRUE], $result['left'], 'la caisse clôturée se quitte, une fois sue');
		$this->assertEquals(['offline' => 3000, 'online' => 15000, 'gesture' => 3000], $result['delays'], 'hors ligne, la relecture suivante vient vite');

	}

	/**
	 * Glaçon du 2026-11-23 : la relecture d'un écran sans poste ouvert et le pointage demandé quand la file se vide
	 * recevaient, sur un rôle de vente retiré, le refus brut de la page, et la relecture comparait alors des postes
	 * qu'elle n'avait pas reçus. L'une et l'autre lisent `denied` comme la lecture du service : la caisse se redessine
	 * quand il change, et la relecture ne compare ni ne diffuse rien.
	 */
	public function testWatchAndPointSayTheRoleDenied(): void {

		$result = $this->evaluate('
			const Share = context.SellingMarketDeviceShare;
			const journal = [];
			const results = {};

			context.Ajax = {
				Query: class {
					status = null;
					method() {
						return this;
					}
					url(url) {
						this.address = url;
						return this;
					}
					body() {
						return this;
					}
					unlock() {}
					renderKo() {
						return Promise.resolve();
					}
					fetch() {
						journal.push(this.address.split("?")[0]);
						return sleep(1).then(() => ({denied: true}));
					}
				}
			};

			context.BroadcastChannel = class {
				addEventListener() {}
				postMessage() {
					journal.push("broadcast");
				}
			};

			Share.compare = () => journal.push("compare");
			Device.leaveSelling = () => false;
			Device.render = () => {
				journal.push("render");
				return Promise.resolve();
			};

			Send.denied = false;

			Share.watch({structure: 1, market: 2, user: 3})
				.then(() => {
					results.watch = {denied: Send.denied, journal: journal.splice(0)};
					Send.denied = false;
					Send.points.add("cle-pointee");
					Send.pointAfterPaid({market: 2}, "cle-pointee");
					return sleep(20);
				})
				.then(() => {
					results.point = {denied: Send.denied, journal: journal.splice(0)};
					emit(results);
				});
		', ['entry' => NULL, 'sales' => []]);

		$this->assertEquals(['denied' => TRUE, 'journal' => ['/selling/marketDevice:shared', 'render']], $result['watch'], 'la relecture lit le rôle retiré, sans comparer ni diffuser');
		$this->assertEquals(['denied' => TRUE, 'journal' => ['/selling/marketDevice:doPointAfterPaid', 'render']], $result['point'], 'le pointage lit le rôle retiré');

	}

	/**
	 * Lot G2j : la clôture partie sans réponse a pu clôturer la caisse. Le second appui la rejoue sans attendre que la
	 * marque se dise en ligne, là où un autre geste attend le réseau, et la caisse sue clôturée se relit à sa propre
	 * adresse quand le panneau de clôture est ouvert, puisque celle du panneau refuse une caisse clôturée.
	 */
	public function testLostClosingIsReplayed(): void {

		$result = $this->evaluate('
			const results = {};
			const journal = [];

			context.URL = URL;
			context.location = {href: "https://www.dev-ouvretaferme.org/caisse/2/cloturer"};
			context.HTMLFormElement = class {};
			context.SellingMarketDeviceLogout = {isLogout: () => false};

			context.Ajax = {
				Query: class {
					status = null;
					constructor(node) {
						this.triggerNode = node ?? null;
					}
					url(url) {
						this.fetchUrl = url;
						return this;
					}
					body() {
						return this;
					}
					unlock() {}
					ko(text, reject) {
						this.renderKo(text).then(() => reject(text));
					}
					fetch() {
						return new Promise((resolve, reject) => sleep(1).then(() => this.ko("", reject)));
					}
				},
				Navigation: class {}
			};

			Device.render = () => Promise.resolve();
			Device.showNetwork = () => journal.push("network");
			Device.navigate = url => journal.push("navigate:" + url);

			const mark = {dataset: {market: "2", selling: "", marketUrl: "/caisse/2"}};
			Device.getMark = () => mark;

			let panel = true;
			context.document.querySelector = selector => (panel && selector.includes("doClose")) ? {} : null;

			const submit = address => {
				const form = Object.assign(new context.HTMLFormElement(), {
					dataset: {},
					hasAttribute: name => name === "data-ajax-form",
					getAttribute: () => address
				});
				const event = {
					target: form,
					defaultPrevented: false,
					preventDefault() {
						this.defaultPrevented = true;
					},
					stopImmediatePropagation() {}
				};
				Device.submitServer(event);
				return event.defaultPrevented ? "retenu" : form.dataset.ajaxClass;
			};

			(async () => {

				Send.network = "online";
				await new Device.Query({}).url("/selling/market:doClose").body({}).fetch().catch(() => null);
				results.lost = Device.closeLost;
				results.network = Send.network;

				results.other = submit("/selling/sale:doUpdate");
				results.replayed = submit("/selling/market:doClose");
				results.lostAfter = Device.closeLost;
				results.again = submit("/selling/market:doClose");

				Send.network = "online";
				Send.setSelling(2, false);
				Device.closeLost = true;
				results.leftPanel = Device.leaveSelling({market: 2});
				results.lostLeft = Device.closeLost;

				Device.sellingLeft = null;
				panel = false;
				results.leftPage = Device.leaveSelling({market: 2});

				results.journal = journal;

				emit(results);

			})();
		', ['entry' => NULL, 'sales' => []]);

		$this->assertTrue($result['lost'], 'la clôture sans réponse se sait perdue');
		$this->assertEquals('offline', $result['network'], 'la caisse se sait hors ligne');
		$this->assertEquals('retenu', $result['other'], 'hors ligne, un autre geste attend le réseau');
		$this->assertEquals('SellingMarketDevice.Navigation', $result['replayed'], 'la clôture perdue se rejoue hors ligne');
		$this->assertFalse($result['lostAfter'], 'une seule fois');
		$this->assertEquals('retenu', $result['again'], 'puis elle attend le réseau comme les autres gestes');
		$this->assertTrue($result['leftPanel'] and $result['leftPage'], 'la caisse clôturée se relit');
		$this->assertFalse($result['lostLeft'], 'la clôture sue n\'a plus rien à rejouer');
		$this->assertEquals(['network', 'network', 'network', 'navigate:/caisse/2', 'navigate:https://www.dev-ouvretaferme.org/caisse/2/cloturer'], $result['journal'], 'depuis le panneau, à l\'adresse de la caisse ; sinon, à celle de la page');

	}

	/**
	 * La lecture du poste sur une requête rejetée de statut `$status`, NULL sans réponse, sur un réseau qu'elle croit
	 * présent, et ce qu'elle a montré.
	 */
	private function evaluateServiceRead(?int $status): array {

		return $this->evaluate('
			const shown = [];

			context.Ajax = {
				Query: class {
					status = null;
					method() {
						return this;
					}
					url() {
						return this;
					}
					renderKo(text) {
						shown.push(text);
						return Promise.resolve();
					}
					fetch() {
						this.status = input.answer;
						return this.renderKo((input.answer === null) ? "" : "<h1>" + input.answer + "</h1>").then(() => Promise.reject());
					}
				}
			};

			Send.network = "online";

			Device.readService(copy(state.entry)).then(service => emit({service: service, network: Send.network, shown: shown}));
		', ['entry' => $this->getEntry(), 'sales' => [], 'answer' => $status]);

	}

	/**
	 * R4 de la recette : serveur injoignable, ouvrir une vente du serveur ou les Réglages lançait une requête
	 * vouée à l'échec, qui montrait en dev le bloc d'une réponse illisible et rien au vendeur en production. Sans
	 * réseau, le geste ne part pas et dit qu'il sera disponible au retour du réseau ; le réseau présumé, il part, et sa
	 * requête restée sans réponse conclut à la coupure et le dit de même, comme une page 502 de nginx (lot R8). Une
	 * erreur du serveur se rend toujours.
	 */
	public function testServerGestureWaitsForTheNetwork(): void {

		$result = $this->evaluate('
			const shown = [];
			const fetched = [];
			const rendered = [];

			// Ajax ramené à son chemin d échec : sans réponse, status reste null
			class Query {
				status = null;
				isWaiter = null;
				constructor(node) {
					this.triggerNode = node;
				}
				method() {
					return this;
				}
				url(url) {
					this.address = url;
					this.fetchUrl = url;
					return this;
				}
				renderKo(text) {
					rendered.push(text);
					return Promise.resolve();
				}
				fetch() {
					fetched.push(this.address);
					this.status = context.answer;
					return this.renderKo(context.answer === null ? "" : "<h1>" + context.answer + "</h1>").then(() => Promise.reject());
				}
			}

			class Navigation extends Query {
				static isUrlValid(url) {
					return url.startsWith("/");
				}
			}

			context.Ajax = {Query: Query, Navigation: Navigation};
			context.startWaiter = () => () => null;
			context.Lime = {Alert: {showStaticError: message => shown.push(message)}};
			context.URL = URL;
			context.location = {href: "http://www.dev.test/vente/7/marche", pathname: "/vente/7/marche"};
			vm.runInContext(readFileSync('.json_encode(self::SHELL).', "utf8") + ";globalThis.SellingMarketDeviceShell = SellingMarketDeviceShell;", context);

			Device.getMark = () => ({dataset: {market: "7", marketDeviceNetwork: "Ce sera disponible au retour du réseau."}});

			const painted = [];
			Device.paintOffline = (page, url) => painted.push(page + " " + url) > 0;

			// Un lien ou un bouton, et ses attributs comme le cadriciel les lit
			const element = attributes => {
				const node = {
					dataset: {},
					getAttribute: name => attributes[name] ?? null,
					matches: selector => selector.split(",").some(part => {
						const match = part.trim().match(/^\[([a-z-]+)(?:="(.*)")?\]$/);
						return match !== null && attributes[match[1]] !== undefined && (match[2] === undefined || attributes[match[1]] === match[2]);
					}),
					closest: selector => selector.startsWith("a[href]") ? node : (node.matches(selector) ? node : null)
				};
				return node;
			};

			const click = (node, network) => {
				Send.network = network;
				const journal = [];
				Device.clickServer({
					target: node,
					ctrlKey: false,
					metaKey: false,
					preventDefault: () => journal.push("preventDefault"),
					stopImmediatePropagation: () => journal.push("stop")
				});
				return journal;
			};

			const take = () => ({shown: shown.splice(0), fetched: fetched.splice(0), rendered: rendered.splice(0), network: Send.network});

			const play = async () => {

				const results = {};
				const settings = {href: "/vente/7/marche/configuration"};

				context.answer = null;

				results.offlineLink = {journal: click(element(settings), "offline"), ...take()};

				results.onlineLink = {journal: click(element(settings), "online")};
				await sleep(5);
				Object.assign(results.onlineLink, take());

				context.answer = 502;
				results.unreached = {journal: click(element(settings), "online")};
				await sleep(5);
				Object.assign(results.unreached, take());

				results.unansweredPage = {journal: click(element({href: "/caisse/7/articles"}), "online")};
				await sleep(5);
				Object.assign(results.unansweredPage, take(), {painted: painted.splice(0)});

				context.answer = 500;
				results.serverError = {journal: click(element(settings), "online")};
				await sleep(5);
				Object.assign(results.serverError, take());

				const action = element({"data-ajax": "/selling/market:doCancel"});
				results.onlineAction = {journal: click(action, "online"), ajaxClass: action.dataset.ajaxClass, ...take()};
				results.offlineAction = {journal: click(element({"data-ajax": "/selling/market:doCancel"}), "offline"), ...take()};

				results.logout = {journal: click(element({"data-ajax": "/user/log:out"}), "offline"), ...take()};
				results.elsewhere = {journal: click(element({href: "https://www.example.org/"}), "offline"), ...take()};

				await Device.navigate("/selling/marketDevice:load?market=2");
				results.navigateOffline = take();

				emit(results);

			};

			play();
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$message = ['Ce sera disponible au retour du réseau.'];

		$this->assertEquals(['preventDefault', 'stop'], $result['offlineLink']['journal'], 'sans réseau, le lien est pris');
		$this->assertEquals([], $result['offlineLink']['fetched'], 'sans réseau, aucune requête ne part');
		$this->assertEquals($message, $result['offlineLink']['shown'], 'le geste dit qu\'il attend le réseau');

		$this->assertEquals(['/vente/7/marche/configuration'], $result['onlineLink']['fetched'], 'le réseau présumé, la navigation part');
		$this->assertEquals([], $result['onlineLink']['rendered'], 'sans réponse, aucun bloc de réponse illisible');
		$this->assertEquals($message, $result['onlineLink']['shown'], 'sans réponse, le geste dit qu\'il attend le réseau');
		$this->assertEquals('offline', $result['onlineLink']['network'], 'la requête sans réponse conclut à la coupure');

		$this->assertEquals([], $result['unreached']['rendered'], 'une page 502 de nginx ne se montre pas (lot R8)');
		$this->assertEquals($message, $result['unreached']['shown'], 'sur une page 502, le geste dit qu\'il attend le réseau');
		$this->assertEquals('offline', $result['unreached']['network'], 'une page 502 conclut à la coupure');

		$this->assertEquals(['items /caisse/7/articles'], $result['unansweredPage']['painted'], 'une page de la caisse restée sans réponse se peint dans le corps (lot R15b)');
		$this->assertEquals([], $result['unansweredPage']['shown'], 'sans le bandeau du réseau');

		$this->assertEquals(['<h1>500</h1>'], $result['serverError']['rendered'], 'une erreur du serveur se montre toujours');
		$this->assertEquals([], $result['serverError']['shown']);
		$this->assertEquals('online', $result['serverError']['network'], 'une réponse dit que le réseau est là');

		$this->assertEquals([], $result['onlineAction']['journal'], 'le réseau présumé, l\'action reste au cadriciel');
		$this->assertEquals('SellingMarketDevice.Query', $result['onlineAction']['ajaxClass'], 'sur la requête qui conclut à la coupure');
		$this->assertEquals(['preventDefault', 'stop'], $result['offlineAction']['journal'], 'sans réseau, l\'action ne part pas');
		$this->assertEquals($message, $result['offlineAction']['shown']);

		$this->assertEquals([], $result['logout']['journal'], 'la déconnexion reste à son garde');
		$this->assertEquals([], $result['elsewhere']['journal'], 'un autre site reste au navigateur');
		$this->assertEquals([], $result['elsewhere']['shown']);

		$this->assertEquals([], $result['navigateOffline']['fetched'], 'une navigation de la caisse ne part pas sans réseau');
		$this->assertEquals($message, $result['navigateOffline']['shown']);

	}

	/**
	 * Lot R15b : hors ligne, un lien vers une page de cette caisse peint son absence dans le corps, à l'adresse de la
	 * page par replaceState, au lieu du bandeau du réseau ; « Clôturer » ouvre le panneau de la clôture depuis son
	 * gabarit. « Revenir à la vente » remet l'adresse de la vente, et ne démasque le corps que s'il recouvrait la vente :
	 * sous une autre page, la vente se rouvre par son adresse. Une page d'une autre caisse, ou une page quittée pour une
	 * autre qui ne porte pas la marque, garde le bandeau.
	 */
	public function testOfflinePageOpensInTheBody(): void {

		$result = $this->evaluate('
			vm.runInContext("String.prototype.encode = function() { return \"[\" + this + \"]\"; };", context);
			vm.runInContext(readFileSync('.json_encode(self::SHELL).', "utf8") + ";globalThis.SellingMarketDeviceShell = SellingMarketDeviceShell;", context);

			const journal = [];
			const panels = [];

			const content = {
				dataset: {},
				block: null,
				qs(selector, callback) {
					if(selector === ".market-device-offline-page" && this.block !== null) {
						callback({remove: () => content.block = null});
					}
				},
				insertAdjacentHTML(position, html) {
					this.block = html;
				}
			};

			context.URL = URL;
			context.Ajax = {Navigation: {isUrlValid: url => url.startsWith("/")}};
			context.Lime = {
				Alert: {showStaticError: message => journal.push("bandeau")},
				Panel: {render: data => { panels.push(data); return {id: data.id, dataset: {}}; }},
				History: {getElementsOfLayers: () => [], pushLayer() {}},
				Dropdown: {purge: () => Promise.resolve()}
			};
			context.location = {
				href: "", pathname: "",
				assign: url => journal.push("assign:" + url)
			};
			context.history = {
				state: null,
				replaceState: (state, title, url) => {
					journal.push("replace:" + url);
					context.location.pathname = new URL(url, "http://www.dev.test").pathname;
					context.location.href = "http://www.dev.test" + url;
				}
			};
			context.document = {
				querySelector: selector => {
					if(selector === ".market-main-content") {
						return content;
					}
					return (selector === ".market-main-content[data-market-device-offline-back]" && content.dataset.marketDeviceOfflineBack !== undefined) ? content : null;
				}
			};

			Device.getMark = () => ({
				dataset: {market: "7", marketUrl: "/caisse/7/", marketDeviceNetwork: "réseau"},
				qs: selector => {
					const match = selector.match(/data-market-device-offline-page="([a-z]+)"/);
					return (match === null) ? null : {innerHTML: "gabarit " + match[1], dataset: {title: "Clôturer la caisse"}};
				}
			});

			const go = pathname => {
				context.location.pathname = pathname;
				context.location.href = "http://www.dev.test" + pathname;
			};

			const click = href => {
				Send.network = "offline";
				Device.clickServer({
					target: {closest: selector => ({getAttribute: name => (name === "href") ? href : null, matches: () => false, closest: () => null, dataset: {}})},
					ctrlKey: false,
					metaKey: false,
					preventDefault() {},
					stopImmediatePropagation() {}
				});
				return {journal: journal.splice(0), block: content.block, back: content.dataset.marketDeviceOfflineBack ?? null, reload: content.dataset.marketDeviceOfflineReload !== undefined, panels: panels.splice(0)};
			};

			const leave = () => {
				Device.leaveOffline();
				return {journal: journal.splice(0), block: content.block, back: content.dataset.marketDeviceOfflineBack ?? null};
			};

			const results = {};

			go("/caisse/7/");
			results.items = click("/caisse/7/articles");
			results.sales = click("/caisse/7/ventes?menu");
			results.leaveHome = leave();

			go("/caisse/7/configuration");
			results.postes = click("/caisse/7/postes");
			results.leaveOther = leave();

			content.block = null;
			content.dataset = {};
			go("/caisse/7/");
			results.other = click("/caisse/8/ventes");
			results.close = click("/selling/market:close?id=7");
			results.elsewhere = click("/vente/7/marche/configuration");

			const getMark = Device.getMark;
			Device.getMark = () => null;
			results.unmarked = Device.openOffline("/caisse/7/articles");
			Device.getMark = getMark;

			emit(results);
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(['replace:/caisse/7/articles'], $result['items']['journal'], 'la page Articles se peint à son adresse, sans bandeau');
		$this->assertEquals('<div class="market-device-offline-page">gabarit items</div>', $result['items']['block']);
		$this->assertEquals('/caisse/7/', $result['items']['back'], 'le retour mène à la vente');
		$this->assertFalse($result['items']['reload'], 'le corps recouvrait la vente, qui se démasque');

		$this->assertEquals(['replace:/caisse/7/ventes?menu'], $result['sales']['journal'], 'une seconde page remplace la première');
		$this->assertEquals('<div class="market-device-offline-page">gabarit sales</div>', $result['sales']['block']);

		$this->assertEquals(['replace:/caisse/7/'], $result['leaveHome']['journal'], 'revenir à la vente remet son adresse');
		$this->assertEquals(NULL, $result['leaveHome']['block']);
		$this->assertEquals(NULL, $result['leaveHome']['back']);

		$this->assertTrue($result['postes']['reload'], 'sous la page Réglages, la vente n\'est pas dans le corps');
		$this->assertEquals(['assign:/caisse/7/'], $result['leaveOther']['journal'], 'la vente se rouvre par son adresse');

		$this->assertEquals(['bandeau'], $result['other']['journal'], 'la page d\'une autre caisse garde le bandeau');
		$this->assertEquals(NULL, $result['other']['block']);

		$this->assertEquals([], $result['close']['journal'], 'la clôture ne demande rien au serveur');
		$this->assertEquals([['id' => 'panel-market-close', 'title' => '[Clôturer la caisse]', 'body' => 'gabarit close']], $result['close']['panels'], 'le panneau vient du gabarit');

		$this->assertEquals(['bandeau'], $result['elsewhere']['journal'], 'une page hors de la caisse de l\'appareil garde le bandeau');

		$this->assertFalse($result['unmarked'], 'une page sans la marque de la caisse garde le bandeau');

	}

	/**
	 * Point 5 de R4 : la vente ouverte avant la coupure proposait encore la carte, dont l'envoi au TPE demande le
	 * réseau. Le dessin retient le réseau qu'il a connu, et la vente se redessine quand il change.
	 */
	public function testOpenSaleFollowsTheNetwork(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const drawn = [];

			Sale.getContainer = () => ({});
			Sale.getDraftView = draft => draft;
			Sale.draw = view => drawn.push(view.id);

			const follow = network => {
				Sale.current = {draft: 5};
				Sale.view = {id: 5, revision: 1, otherCharging: undefined, network: "online", disconnected: false, denied: false, correctionRefused: false, targets: "", inflight: false};
				Send.network = network;
				Sale.follow({}, [{id: 5, revision: 1}], [], []);
				return drawn.splice(0);
			};

			emit({same: follow("online"), offline: follow("offline")});
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals([], $result['same'], 'le même réseau ne redessine rien');
		$this->assertEquals([5], $result['offline'], 'la coupure apprise redessine la vente ouverte, carte grisée');

	}

	/**
	 * E7 de la recette réelle : le gérant déclare fermé un poste qu'une vente refusée retient. La reprise qui lit le
	 * service rendu termine l'entrée : elle n'encaisse plus, la marque ne dit plus que le poste est ouvert, la vente
	 * refusée reste, et le poste suivant peut se prendre. Sans vente refusée, l'entrée s'efface comme avant.
	 */
	public function testPosteClosedElsewhereStopsSelling(): void {

		$scenario = '
			Device.readService = () => sleep(1).then(() => ({service: {status: "returned"}, selling: true}));

			const play = async () => {

				const contextPage = {structure: 1, market: 2, user: 3};

				await Device.synchronize(contextPage);

				const paid = await Device.pay(contextPage, 5, 1, {});

				// Le temps que l envoi parti du paiement finisse
				await sleep(50);

				emit({
					entry: state.entry === null ? null : state.entry.state,
					sales: state.sales.map(sale => sale.sequence + ":" + sale.state),
					paid: paid,
					draws: state.journal.filter(value => value === "draw").length,
					mark: Queue.getMark(copy(state.entry), copy(state.sales)),
					ended: await Device.isEnded(copy(state.entry))
				});

			};

			play();
		';

		$refused = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['state' => 'refused'])]]);

		$this->assertEquals('ended', $refused['entry'], 'le poste rendu ne reste pas ouvert');
		$this->assertEquals(['1:refused'], $refused['sales'], 'la vente refusée reste sur l\'appareil');
		$this->assertEquals('closed', $refused['paid'], 'le poste terminé n\'encaisse plus');
		$this->assertEquals(0, $refused['draws']);
		$this->assertEquals('load', $refused['mark'], 'la marque ne dit plus « Poste ouvert »');
		$this->assertEquals(TRUE, $refused['ended'], 'le poste suivant peut se prendre');

		$empty = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['state' => 'setAside'])]]);

		$this->assertEquals(NULL, $empty['entry'], 'sans vente refusée, le poste s\'efface');
		$this->assertEquals('closed', $empty['paid']);

	}

	/**
	 * Point 2 du glaçon, tranché le 23/10 : le poste fermé depuis un autre écran efface ses ventes en
	 * cours, et l'appareil dit une fois lesquelles, à leur heure et à leur montant. Une vente en cours vide ne se dit
	 * pas : rien n'y était encore saisi.
	 */
	public function testPosteClosedElsewhereSaysTheDraftsItErased(): void {

		$scenario = '
			Device.readService = () => sleep(1).then(() => ({service: {status: "returned"}, selling: true}));

			const shown = [];
			const mark = {dataset: {
				marketDeviceErasedOne: "une {time} {amount}",
				marketDeviceErasedMany: "{value} ventes",
				marketDeviceErasedLine: "ligne {time} {amount}"
			}};

			context.document.getElementById = id => (id === "market-device-mark") ? mark : null;
			context.money = value => value.toFixed(2) + " €";
			context.Lime = {Alert: {showStaticError: message => shown.push(message)}};

			const play = async () => {

				await Device.synchronize({structure: 1, market: 2, user: 3});
				await Device.synchronize({structure: 1, market: 2, user: 3});

				emit({entry: state.entry, shown: shown});

			};

			play();
		';

		$draft = fn(int $id, int $total, string $time) => ['structure' => 1, 'market' => 2, 'user' => 3, 'id' => $id, 'total' => $total, 'createdAt' => '2026-10-23 '.$time];

		$one = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [$draft(1, 1250, '10:42:07'), $draft(2, 0, '10:50:00')]]);

		$this->assertEquals(NULL, $one['entry'], 'le poste s\'efface');
		$this->assertEquals(['une 10:42 12.50 €'], $one['shown'], 'la vente en cours effacée est dite une fois, la vente vide ne l\'est pas');

		$many = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [$draft(1, 1250, '10:42:07'), $draft(2, -300, '11:05:00')]]);

		$this->assertEquals(['2 ventes<br/>ligne 10:42 12.50 €<br/>ligne 11:05 -3.00 €'], $many['shown'], 'chaque vente en cours effacée est dite');

		$none = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [$draft(2, 0, '10:50:00')]]);

		$this->assertEquals([], $none['shown'], 'sans vente en cours saisie, rien n\'est dit');

	}

	/**
	 * C1 de la sécurité : le poste terminé perd sa CryptoKey dans l'écriture même qui le termine, et sa file, déjà
	 * scellée, part quand même. Son rendu, ensuite, ne dit plus rien.
	 */
	public function testEndedPosteLosesItsCryptoKey(): void {

		$result = $this->evaluate('
			Device.readService = () => sleep(1).then(() => ({service: {status: "returned"}, selling: true}));

			const written = [];
			const put = Store.run;

			// Chaque écriture de l entrée, telle que la transaction la pose
			Store.run = (names, mode, callback) => put(names, mode, stores => callback({
				service: {
					get: stores.service.get,
					put: entry => {
						written.push(entry.state + ":" + (entry.cryptoKey === undefined ? "sans clé" : "avec clé"));
						stores.service.put(entry);
					}
				}
			}));

			const contextPage = {structure: 1, market: 2, user: 3};

			Device.synchronize(contextPage)
				.then(() => Send.returnService(contextPage))
				.then(returned => emit({
					returned: returned,
					written: written,
					entry: state.entry,
					sales: state.sales.map(sale => sale.sequence + ":" + sale.state),
					journal: state.journal
				}));
		', ['entry' => $this->getEntry(), 'sales' => [$this->getSale(1, ['state' => 'refused']), $this->getSale(2)]]);

		// F1 du relecteur : « Fermer le poste » sur un poste déjà déclaré fermé ne demande plus de le déclarer fermé
		$this->assertEquals('ended', $result['returned']);

		$this->assertEquals(['ended:sans clé'], $result['written'], 'aucune écriture ne laisse le poste terminé avec sa clé');
		$this->assertEquals('ended', $result['entry']['state']);
		$this->assertEquals(FALSE, array_key_exists('cryptoKey', $result['entry']));
		$this->assertEquals(['send:2'], $result['journal'], 'la file part sans la clé');
		$this->assertEquals(['1:refused', '2:setAside'], $result['sales']);

	}

	/**
	 * C4, Q4 A : une carte qui attend sur le TPE retient le poste avant que le tirage se ferme, la vente devant encore
	 * pouvoir se payer. Une carte qui n'est pas passée ne retient rien.
	 */
	public function testChargingHoldsTheReturn(): void {

		$scenario = '
			Send.closeReturn = () => sleep(1).then(() => "closed");

			Send.returnService({structure: 1, market: 2, user: 3}).then(returned => emit({returned: returned, state: state.entry.state}));
		';

		// Sans montant, pour que seule la carte retienne le poste : une vente en cours qui a un montant le retient aussi (testUnfinishedDraftHoldsTheReturn())
		$draft = fn(?string $state): array => ['id' => 5, 'total' => 0, 'charge' => ($state === NULL) ? NULL : ['state' => $state, 'reader' => 21, 'amount' => 300, 'checkout' => 41, 'createdAt' => '2026-10-21 10:52:30']];

		foreach(['requested', 'sent', 'lost'] as $state) {
			$this->assertEquals(['returned' => 'charging', 'state' => 'open'], $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [$draft(NULL), $draft($state)]]), $state.' retient le poste, ouvert');
		}

		foreach(['failed', 'found', 'attached'] as $state) {
			$this->assertEquals(['returned' => 'closed', 'state' => 'open'], $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [$draft($state)]]), $state.' ne retient rien');
		}

	}

	/**
	 * Lot R5 : une vente en cours qui a un montant retient le poste et la clôture, que l'effacement du poste
	 * emporterait. Une vente en cours à 0,00 € ne retient rien, comme une vente vide en ligne.
	 */
	public function testUnfinishedDraftHoldsTheReturn(): void {

		$scenario = '
			Send.closeReturn = () => sleep(1).then(() => "closed");

			Send.returnService({structure: 1, market: 2, user: 3}).then(returned => emit({returned: returned, state: state.entry.state}));
		';

		$this->assertEquals(['returned' => 'drafts', 'state' => 'open'], $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [['id' => 5, 'total' => 0, 'charge' => NULL], ['id' => 6, 'total' => 450, 'charge' => NULL]]]), 'une vente à 4,50 € retient le poste, ouvert');
		$this->assertEquals(['returned' => 'closed', 'state' => 'open'], $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [['id' => 5, 'total' => 0, 'charge' => NULL]]]), 'une vente à 0,00 € ne retient rien');

	}

	/**
	 * R6 du relecteur : « Charger la caisse » sur un poste terminé ne prend le suivant qu'une fois sa file partie.
	 * Une vente qui attend encore garde l'entrée et sa clé de service, faute de quoi plus rien n'enverrait ses ventes.
	 */
	public function testTakeWaitsForTheQueueOfAnEndedPoste(): void {

		$scenario = '
			Device.isSupported = () => true;
			Device.refreshCancel = () => null;
			Device.leavePanel = () => null;
			context.Lime = {Alert: {hideStaticErrors() {}}};
			Device.sendTake = entry => {
				state.journal.push("take");
				return sleep(1).then(() => "open");
			};

			const button = {firstParent: () => ({dataset: {structure: "1", market: "2", user: "3"}})};

			Device.take(button);

			sleep(100).then(() => emit({key: state.entry.key, state: state.entry.state, journal: state.journal}));
		';

		$entry = $this->getEntry(['state' => 'ended']);
		unset($entry['cryptoKey']);

		foreach(['queued', 'sending'] as $saleState) {

			$waiting = $this->evaluate($scenario, ['entry' => $entry, 'sales' => [$this->getSale(1, ['state' => 'refused']), $this->getSale(2, ['state' => $saleState])]]);

			$this->assertEquals(self::KEY, $waiting['key'], $saleState.' : le poste terminé reste, sa file sous sa clé');
			$this->assertEquals('ended', $waiting['state'], $saleState);
			$this->assertEquals([], $waiting['journal'], $saleState.' : aucune prise ne part');

		}

		$refused = $this->evaluate($scenario, ['entry' => $entry, 'sales' => [$this->getSale(1, ['state' => 'refused'])]]);

		$this->assertTrue($refused['key'] !== self::KEY, 'le poste suivant tire une clé neuve');
		$this->assertEquals('taking', $refused['state']);
		$this->assertEquals(['take'], $refused['journal']);

	}

	/**
	 * La prise du poste quitte son panneau dès que le poste est ouvert, sans attendre la garde de l'écran, qui continue
	 * derrière : après une mise en production, elle retélécharge la coquille et ses fichiers, et le vendeur attendait
	 * plusieurs minutes avant de pouvoir vendre (décidé le 2026-11-28). Pris depuis une page qui ne monte pas l'écran
	 * (une vente, Ventes, Postes), le panneau attend que la garde juge l'écran, sans rien télécharger : un écran déjà
	 * gardé le laisse quitter, sinon le poste mène à l'accueil, qui le monte et le garde (bogue du 31/10).
	 */
	public function testTakeLeavesThePanelWithoutWaitingForTheKeptScreen(): void {

		$scenario = '
			Device.isSupported = () => true;
			Device.refreshCancel = () => null;
			Device.leavePanel = () => state.journal.push("leave");
			Device.navigate = url => state.journal.push("navigate:" + url);
			context.Lime = {Alert: {hideStaticErrors() {}}};
			Device.sendTake = () => sleep(1).then(() => "open");
			context.SellingMarketDeviceShell.mounted = input.mounted;

			// La garde de l\'écran, que le rendu lance et qui finit bien après lui
			Device.render = () => sleep(1).then(() => ({
				saved: sleep(30).then(() => {
					state.journal.push("saved");
					return input.saved;
				})
			}));

			Device.take({firstParent: () => ({dataset: {structure: "1", market: "2", user: "3", marketUrl: "/caisse/2/"}})});

			sleep(100).then(() => emit(state.journal));
		';

		$entry = $this->getEntry(['state' => 'ended']);
		unset($entry['cryptoKey']);

		$input = ['entry' => $entry, 'sales' => []];

		$this->assertEquals(['leave', 'saved'], $this->evaluate($scenario, $input + ['saved' => TRUE, 'mounted' => TRUE]), 'sur l\'accueil, le panneau se quitte avant la garde de l\'écran');
		$this->assertEquals(['leave', 'saved'], $this->evaluate($scenario, $input + ['saved' => FALSE, 'mounted' => TRUE]), 'quel que soit son verdict');
		$this->assertEquals(['saved', 'leave'], $this->evaluate($scenario, $input + ['saved' => TRUE, 'mounted' => FALSE]), 'sur une autre page, un écran déjà gardé laisse quitter le panneau');
		$this->assertEquals(['saved', 'navigate:/caisse/2/'], $this->evaluate($scenario, $input + ['saved' => FALSE, 'mounted' => FALSE]), 'sur une autre page, le poste pris mène à l\'accueil');

	}

	/**
	 * L'état de l'écran de la caisse, qui seul décide de ce qui se montre. « Nouvelle vente » est offerte dès que le
	 * poste est ouvert (`open`), que la garde de l'écran ait rendu son verdict ou non (décidé le 2026-11-28).
	 */
	public function testScreenStateOpensWithoutTheKeptScreen(): void {

		$cases = [
			'navigateur incapable' => [FALSE, ['state' => 'open'], 'unsupported'],
			'aucun poste' => [TRUE, NULL, 'load'],
			'prise sans réponse' => [TRUE, ['state' => 'taking'], 'pending'],
			'poste terminé' => [TRUE, ['state' => 'ended'], 'ended'],
			'poste ouvert' => [TRUE, ['state' => 'open'], 'open'],
			'fermeture demandée' => [TRUE, ['state' => 'returning'], 'open'],
		];

		$result = $this->evaluate('
			const states = {};
			for(const [name, [supported, entry]] of Object.entries(input.cases)) {
				states[name] = Device.getScreenState(supported, entry);
			}
			emit(states);
		', ['entry' => NULL, 'sales' => [], 'cases' => $cases]);

		foreach($cases as $name => $case) {
			$this->assertEquals($case[2], $result[$name], $name);
		}

	}

	/**
	 * Une caisse chargée qu'on recharge se peint ouverte dès la relecture de l'appareil, « Nouvelle vente » offerte,
	 * sans passer par « Chargez la caisse » le temps de la reprise et de la garde de l'écran : le verdict est présumé
	 * de l'écran que l'appareil rouvrirait déjà sans réseau (SellingMarketDeviceShell.presume()). Un appareil sans écran
	 * à rouvrir s'ouvre aussi avant la garde (décidé le 2026-11-28), et une garde qui rend ensuite faux laisse la caisse
	 * ouverte, la vente en cours dans la base de l'appareil et dans la liste.
	 */
	public function testReloadPaintsTheKeptScreenAtOnce(): void {

		$scenario = '
			const contextPage = {structure: 1, market: 2, user: 3};
			const listed = [];

			context.URL = URL;
			context.location = {origin: "http://www.dev.test", pathname: "/caisse/2/"};
			context.navigator.serviceWorker = {};
			context.document.qs = () => null;
			vm.runInContext(readFileSync('.json_encode(self::SHELL).', "utf8") + ";globalThis.SellingMarketDeviceShell = SellingMarketDeviceShell;", context);

			const Shell = context.SellingMarketDeviceShell;

			Object.assign(Store, {
				readContact: () => sleep(1).then(() => ({user: 3})),
				getSnapshotsByMarket: () => sleep(1).then(() => copy(input.snapshots)),
				getByUser: () => sleep(1).then(() => [copy(state.entry)]),
				writeContact: () => Promise.resolve(),
				markResumed: () => sleep(1)
			});

			// La garde de l écran, que le service worker de sa version rend vraie ou fausse bien après la reprise
			Shell.save = () => sleep(30).then(() => {
				Shell.pending = null;
				Shell.kept = input.saved;
				return input.saved;
			});

			Object.assign(Device, {
				getContext: () => contextPage,
				getMark: () => ({dataset: {offline: ""}, qsa() {}}),
				isSupported: () => true,
				readService: () => {
					state.journal.push("service");
					return sleep(10).then(() => ({service: {status: "open"}, selling: true}));
				},
				paintScreen: (screenState, kept) => state.journal.push(screenState + ":" + kept)
			});

			context.SellingMarketDeviceSend.schedule = () => null;
			context.SellingMarketDeviceSale.paintList = () => null;
			context.SellingMarketDeviceSale.list = (listedContext, sales, previous, drafts) => {
				listed.push(drafts.map(draft => draft.id));
				return Promise.resolve();
			};

			// Une page suivante du même poste, en navigation ajax, se peint d abord depuis la mémoire
			if(input.remembered) {
				Device.remember(contextPage, {entry: copy(state.entry), sales: [], previous: [], drafts: copy(state.drafts)});
			}

			// La marque fait partie de l écran que mount() rend : resume() part de ce rendu, le montage déjà posé
			Shell.mount({
				dataset: {marketDeviceVersion: "17", marketDeviceWorker: "/caisse/service-worker.js?v=17", marketDeviceShell: "/caisse/coquille?v=17"},
				parentElement: {querySelector: () => ({innerHTML: "écran"}), renderInner: () => Device.resume()}
			});

			Device.ready
				.then(() => sleep(60))
				.then(() => emit({
					painted: state.journal.filter(painted => painted.includes(":")),
					beforeServer: state.journal.slice(0, state.journal.indexOf("service")),
					listed: listed,
					drafts: state.drafts.map(draft => draft.id)
				}));
		';

		$snapshot = ['structure' => 1, 'market' => 2, 'user' => 3, 'version' => '17', 'html' => 'écran'];
		$draft = ['id' => 41, 'revision' => 3, 'items' => [['article' => 5, 'number' => 2]], 'payments' => [], 'charge' => NULL];

		$reloaded = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [$draft], 'snapshots' => [$snapshot], 'saved' => TRUE]);

		$this->assertEquals('open:true', $reloaded['painted'][0], 'la caisse chargée se peint ouverte dès la relecture de l\'appareil');
		$this->assertEquals([], array_values(array_filter($reloaded['painted'], fn(string $painted) => str_starts_with($painted, 'pending'))), 'elle ne passe jamais par « Chargez la caisse »');

		$fresh = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [], 'snapshots' => [['version' => '16'] + $snapshot], 'saved' => TRUE]);

		$this->assertEquals('open:null', $fresh['painted'][0], 'l\'écran d\'une autre version laisse vendre avant la garde');
		$this->assertEquals('open:true', $fresh['painted'][count($fresh['painted']) - 1], 'la garde rendue ouvre la caisse');

		$refused = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [$draft], 'snapshots' => [$snapshot], 'saved' => FALSE]);

		$this->assertEquals('open:true', $refused['painted'][0], 'présumée ouverte avant la garde');
		$this->assertEquals('open:false', $refused['painted'][count($refused['painted']) - 1], 'la garde refusée laisse la caisse ouverte');
		$this->assertEquals([41], $refused['drafts'], 'la vente en cours reste dans la base de l\'appareil');
		$this->assertEquals([41], $refused['listed'][count($refused['listed']) - 1], 'et dans la liste des ventes en cours');

		$navigated = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'drafts' => [$draft], 'snapshots' => [$snapshot], 'saved' => TRUE, 'remembered' => TRUE]);

		$this->assertEquals('open:true', $navigated['beforeServer'][count($navigated['beforeServer']) - 1], 'en navigation, la mémoire peinte reprend le verdict présumé avant l\'aller-retour au serveur');

	}

	/**
	 * Lot R15b : une page qui n'a pas monté l'écran de la caisse, et l'attend gardé, montre « Charger la caisse » vers
	 * l'accueil (`away`), seule page qui le garde. L'accueil, qui l'a monté, ne le montre pas : son bloc de chargement
	 * dit déjà ce qu'il attend. Le poste ouvert sur l'appareil se montre à part (`held`), écran gardé ou non : c'est
	 * lui qu'attend le remplacement d'un mode de règlement sur une vente reçue, que l'écran d'une version précédente
	 * laissait au nom seul (lot R19b, correctif du 31/10).
	 */
	public function testPageWithoutMountLeadsToTheHome(): void {

		$cases = [
			'sous-page, écran en attente' => ['pending', FALSE, NULL, ['pending', 'away', 'unheld']],
			'accueil, écran en attente' => ['pending', TRUE, NULL, ['pending', 'unheld']],
			'sous-page, écran gardé' => ['open', FALSE, 'open', ['open', 'held', 'poste-7']],
			'sous-page, écran d\'une version précédente' => ['pending', FALSE, 'open', ['pending', 'away', 'held', 'poste-7']],
			'sous-page, poste en prise' => ['pending', FALSE, 'taking', ['pending', 'away', 'unheld']],
			'sous-page, fermeture demandée' => ['open', FALSE, 'returning', ['open', 'unheld']],
			'sous-page, aucun poste' => ['load', FALSE, NULL, ['load', 'unheld']],
			'sous-page, poste terminé' => ['ended', FALSE, 'ended', ['ended', 'unheld']],
		];

		$result = $this->evaluate('
			const shown = {};
			for(const [name, [state, mounted, entry]] of Object.entries(input.cases)) {
				shown[name] = Device.getScreenShown(state, mounted, (entry === null) ? null : {state: entry, id: 7});
			}
			emit(shown);
		', ['entry' => NULL, 'sales' => [], 'cases' => $cases]);

		foreach($cases as $name => $case) {
			$this->assertEquals($case[3], $result[$name], $name);
		}

	}

	/**
	 * Lot R15b : la clé du service se tire de `crypto.getRandomValues()` sur un navigateur sans `crypto.randomUUID()`,
	 * au format de la version 4 : la version dans le septième octet, la variante 10 dans le neuvième.
	 */
	public function testKeyWithoutRandomUuidIsVersion4(): void {

		$result = $this->evaluate('
			const keys = [];
			for(let i = 0; i < 64; i++) {
				// Des octets tous à 1 puis tous à 0 éprouvent les deux bornes de la version et de la variante
				const fill = (i === 0) ? 0xff : ((i === 1) ? 0x00 : null);
				keys.push(Device.getUuid({
					getRandomValues: bytes => (fill === null) ? context.crypto.getRandomValues(bytes) : bytes.fill(fill)
				}));
			}
			emit({keys: keys, native: Device.getUuid({randomUUID: () => "natif"})});
		', ['entry' => NULL, 'sales' => []]);

		foreach($result['keys'] as $key) {
			$this->assertEquals(1, preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $key), $key);
		}

		$this->assertEquals('natif', $result['native'], 'randomUUID() reste préféré');

	}

	/** L'écran d'une caisse à un article à 3 €, réglé en espèces par défaut. */
	protected function getScreen(): array {

		return [
			'bounds' => MarketDeviceLib::getBounds(),
			'articles' => [
				11 => ['vatRate' => 5.5, 'discountable' => TRUE, 'locked' => Item::PRICE, 'unitPrice' => 3.0, 'unitPriceInitial' => NULL, 'price' => NULL, 'steps' => []],
			],
			'methods' => [1, 2],
			'cash' => [1],
			'method' => 1,
			'round' => TRUE,
			'lines' => SellingSetting::MARKET_SALE_ITEMS,
			'payments' => SellingSetting::MARKET_SALE_PAYMENTS,
			'card' => ['method' => NULL, 'readers' => []],
		];

	}

	/**
	 * Le différé joué sur la vente en cours `state.draft`, une ligne à 3 € et un client remisé de 10 % si `customer`,
	 * dont la grille met l'article à 2,20 €, le serveur du différé doublé par `answer(query)` posé par le scénario. Le journal note chaque requête et chaque
	 * effacement de la vente en cours, et `draw` le numéro qu'un paiement tire.
	 */
	/**
	 * Lot R13b : sans l'offre, une vente ne se paie ni sans réseau, ni avec une session perdue. Le refus se juge au
	 * geste, avec la clé de son message, avant le délai pour annuler et tout numéro, et la file ne bouge pas ; la carte
	 * que le TPE a acceptée se scelle toujours. Avec l'offre, rien ne change. La session perdue s'apprend à la lecture
	 * du service.
	 */
	public function testPayNeedsTheNetworkWithoutTheOffer(): void {

		$scenario = $this->getPayGestureScenario('
			const play = async () => {

				const results = {};

				for(const [name, {offer, network, disconnected, card}] of Object.entries(input.cases)) {

					state.draft = copy(draft);
					state.entry.sequence = 1;
					state.sales = [];
					state.journal = [];

					Device.getMark = () => offer ? {dataset: {offline: ""}} : {dataset: {}};
					Send.network = network;
					Send.disconnected = disconnected;

					if(card) {
						const paid = await Device.pay(contextPage, 7, state.draft.revision, screen, true);
						await sleep(20);
						results[name] = {paid: paid};
					} else {
						results[name] = await gesture();
					}

				}

				Device.getMark = () => ({dataset: {}});
				Send.network = "online";
				Send.disconnected = false;

				context.Ajax.Query = class {
					method() {
						return this;
					}
					url() {
						return this;
					}
					fetch() {
						return sleep(1).then(() => ({disconnected: true}));
					}
				};

				const answer = await Device.readService(state.entry);

				results.read = {answer: answer, disconnected: Send.disconnected, network: Send.network};

				emit(results);

			};

			play();
		');

		$cases = [
			'sans offre, hors ligne' => ['offer' => FALSE, 'network' => 'offline', 'disconnected' => FALSE, 'card' => FALSE],
			'sans offre, session perdue' => ['offer' => FALSE, 'network' => 'online', 'disconnected' => TRUE, 'card' => FALSE],
			'sans offre, en ligne' => ['offer' => FALSE, 'network' => 'online', 'disconnected' => FALSE, 'card' => FALSE],
			'sans offre, carte acceptée puis coupure' => ['offer' => FALSE, 'network' => 'offline', 'disconnected' => FALSE, 'card' => TRUE],
			'avec offre, hors ligne' => ['offer' => TRUE, 'network' => 'offline', 'disconnected' => FALSE, 'card' => FALSE],
			'avec offre, session perdue' => ['offer' => TRUE, 'network' => 'online', 'disconnected' => TRUE, 'card' => FALSE],
		];

		$result = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'screen' => $this->getScreen(), 'customer' => TRUE, 'cases' => $cases]);

		$refused = fn(string $key) => ['paying' => FALSE, 'refused' => $key, 'sequence' => 1, 'sales' => 0, 'kept' => TRUE];

		$this->assertEquals($refused('MarketDevice::payOffline'), $result['sans offre, hors ligne'], 'sans réseau, rien ne se scelle et la vente reste modifiable');
		$this->assertEquals($refused('MarketDevice::payDisconnected'), $result['sans offre, session perdue'], 'session perdue, rien ne se scelle');

		foreach(['sans offre, en ligne', 'avec offre, hors ligne', 'avec offre, session perdue'] as $name) {
			$this->assertEquals(['paying' => TRUE, 'refused' => NULL, 'sequence' => 2, 'sales' => 1, 'kept' => FALSE], $result[$name], $name.' : la vente se scelle et entre en file');
		}

		// La vente du décor n'a pas de carte : sans geste, aucun refus du réseau ne la juge, et elle s'arrête au contrôle de la carte elle-même
		$this->assertEquals(['refused' => 'Sale::market.checkout'], $result['sans offre, carte acceptée puis coupure']['paid'], 'la carte acceptée échappe au refus du réseau : le client a payé');

		$this->assertEquals(['answer' => NULL, 'disconnected' => TRUE, 'network' => 'online'], $result['read'], 'la lecture du service retient la session perdue, réseau présent');

	}

	/**
	 * Glaçon du 2026-11-23 : une vente payée en espèces montrait « Payée · à envoyer » pendant le délai pour annuler, le
	 * réseau tombait, le gérant clôturait, et au retour du réseau la vente redevenait une vente en cours, que la caisse
	 * clôturée ne laissait plus payer : ni envoi, ni mise de côté. Le terme du délai rejugeait la raison de l'appareil.
	 * Elle se juge au geste seul : la clôture apprise, la coupure ou la session perdue pendant le délai laissent la
	 * vente se sceller et entrer en file, d'où le serveur met de côté celle qui arrive après la clôture
	 * (MarketDeviceClose, testSendAfterClosingKeepsTheFinding). Une caisse déjà clôturée au geste refuse, sans délai.
	 */
	public function testPayTermSealsWhatTheGestureAccepted(): void {

		$scenario = $this->getPayGestureScenario('
			const during = {
				"clôturée pendant le délai": () => { Device.getMark = () => ({dataset: {closed: ""}}); },
				"coupure pendant le délai": () => { Send.network = "offline"; },
				"session perdue pendant le délai": () => { Send.disconnected = true; },
				"clôturée avant le geste": () => null,
				"clôturée avant le geste, payée par la cagnotte": () => null
			};

			const play = async () => {

				const results = {};

				for(const [name, change] of Object.entries(during)) {

					state.draft = copy(draft);
					state.entry.sequence = 1;
					state.sales = [];
					state.journal = [];

					Device.getMark = () => name.startsWith("clôturée avant le geste") ? {dataset: {closed: ""}} : {dataset: {}};
					Send.network = "online";
					Send.disconnected = false;

					results[name] = await gesture(change, name.endsWith("cagnotte"));

				}

				emit(results);

			};

			play();
		');

		$result = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'screen' => $this->getScreen(), 'customer' => FALSE]);

		foreach(['clôturée pendant le délai', 'coupure pendant le délai', 'session perdue pendant le délai'] as $name) {
			$this->assertEquals(['paying' => TRUE, 'refused' => NULL, 'sequence' => 2, 'sales' => 1, 'kept' => FALSE], $result[$name], $name.' : la vente payée au geste se scelle et entre en file');
		}

		$this->assertEquals(['paying' => FALSE, 'refused' => 'MarketDevice::payClosed', 'sequence' => 1, 'sales' => 0, 'kept' => TRUE], $result['clôturée avant le geste'], 'la caisse déjà clôturée refuse au geste');
		$this->assertEquals(['paying' => FALSE, 'refused' => 'MarketDevice::payClosed', 'sequence' => 1, 'sales' => 0, 'kept' => TRUE], $result['clôturée avant le geste, payée par la cagnotte'], 'la cagnotte, qui paie sans « Vente payée », refuse de même');

	}

	/**
	 * Le différé de getNotPaidScenario(), avec « Vente payée » joué par `gesture(during)` sur la vraie vente de l'écran
	 * (SellingMarketDeviceSale.pay()) : `during()` se joue pendant le délai pour annuler, puis le terme passe. Rend si
	 * le délai a couru, le premier message montré, le numéro de l'entrée, la file et si la vente en cours reste.
	 */
	protected function getPayGestureScenario(string $scenario): string {

		return $this->getNotPaidScenario('
			const Sale = context.SellingMarketDeviceSale;
			const errors = [];

			context.Lime = {Alert: {showStaticError: message => errors.push(message), hideStaticErrors() {}}};

			// Le dessin de la vente et de la caisse, que ces scènes ne regardent pas
			Sale.screen = screen;
			Sale.messages = Object.fromEntries(Object.values(Device.PAY_REFUSALS).map(key => [key, key]));
			Sale.PAY_DELAY = 20;
			Sale.draw = () => null;
			Sale.getOpenedView = () => null;
			Sale.getContainer = () => null;
			Sale.getScreen = () => null;
			Device.render = () => Promise.resolve();

			// `direct` paie comme la cagnotte et « Encaisser », par schedulePay() sans passer par « Vente payée »
			const gesture = async (during = () => null, direct = false) => {

				errors.length = 0;
				Sale.paying.clear();
				Sale.current = {draft: state.draft.id};
				Sale.view = {revision: state.draft.revision};

				if(direct) {
					await Sale.schedulePay(contextPage, state.draft.id, state.draft.revision, false);
				} else {
					await Sale.pay(contextPage);
				}

				const paying = Sale.paying.has(state.draft.id);

				during();

				// Le terme passé, la vente quitte paying à son issue, puis la file part
				while(Sale.paying.has(Sale.current.draft)) {
					await sleep(5);
				}

				await sleep(20);

				return {paying: paying, refused: errors[0] ?? null, sequence: state.entry.sequence, sales: state.sales.length, kept: state.draft !== null};

			};
		'.$scenario);

	}

	/**
	 * Lot G2l : la vente recréée par une correction scelle `creditNote`, l'avoir de son service, pour que le serveur ne la
	 * fasse entrer qu'avec lui. Un avoir que le serveur a déjà mis de côté sans reprise, ou refusé, la fait refuser avant
	 * tout numéro : le client ne paie pas une vente qui n'entrera pas. Un avoir d'un autre service ne se désigne plus,
	 * et une vente annulée ne porte pas la clé.
	 */
	public function testReplacementPayFollowsItsCreditNote(): void {

		$scenario = $this->getNotPaidScenario('
			const play = async () => {

				const results = {};

				Device.getMark = () => ({dataset: {}});
				Send.network = "online";
				Send.disconnected = false;

				// La base doublée rend undefined pour un numéro absent, que copy() ne relit pas
				Store.readSale = (key, sequence) => sleep(1).then(() => copy(state.sales.find(sale => sale.key === key && sale.sequence === sequence) ?? null));

				for(const [name, {credit, key, canceled}] of Object.entries(input.cases)) {

					state.draft = {...copy(draft), creditNote: {key: key, sequence: 1, seal: input.seal}};
					state.entry.sequence = 1;
					state.sales = (credit === null) ? [] : [copy(credit)];

					const paid = await Device.pay(contextPage, 7, state.draft.revision, screen, false, canceled);
					await sleep(20);

					const sealed = state.sales.find(sale => sale.sequence === 2) ?? null;

					results[name] = {
						paid: paid,
						sequence: state.entry.sequence,
						creditNote: (sealed === null) ? null : (sealed.sale.creditNote ?? "absent"),
						kept: state.draft !== null
					};

				}

				emit(results);

			};

			play();
		');

		$credit = fn(array $properties) => $this->getSale(1, $properties + ['sale' => ['key' => self::KEY, 'marketSequence' => 1, 'corrects' => ['sequence' => 1, 'seal' => str_repeat('ef', 32)]]]);

		$cases = [
			'avoir en file' => ['credit' => $credit([]), 'key' => self::KEY, 'canceled' => FALSE],
			'avoir reçu et effacé de la file' => ['credit' => NULL, 'key' => self::KEY, 'canceled' => FALSE],
			'avoir mis de côté' => ['credit' => $credit(['state' => 'setAside', 'resumedSaleId' => NULL]), 'key' => self::KEY, 'canceled' => FALSE],
			'avoir mis de côté puis repris' => ['credit' => $credit(['state' => 'setAside', 'resumedSaleId' => 99]), 'key' => self::KEY, 'canceled' => FALSE],
			'avoir refusé' => ['credit' => $credit(['state' => 'refused']), 'key' => self::KEY, 'canceled' => FALSE],
			'avoir d\'un autre service' => ['credit' => NULL, 'key' => 'autre-service', 'canceled' => FALSE],
			'vente annulée, avoir mis de côté' => ['credit' => $credit(['state' => 'setAside', 'resumedSaleId' => NULL]), 'key' => self::KEY, 'canceled' => TRUE],
		];

		$seal = str_repeat('ab', 32);

		$result = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'screen' => $this->getScreen(), 'customer' => FALSE, 'cases' => $cases, 'seal' => $seal]);

		$linked = ['paid' => 'queued', 'sequence' => 2, 'creditNote' => ['sequence' => 1, 'seal' => $seal], 'kept' => FALSE];
		$refused = ['paid' => ['refused' => 'MarketDevice::payCorrectionRefused'], 'sequence' => 1, 'creditNote' => NULL, 'kept' => TRUE];
		$alone = ['paid' => 'queued', 'sequence' => 2, 'creditNote' => 'absent', 'kept' => FALSE];

		$this->assertEquals($linked, $result['avoir en file'], 'l\'avoir en file part avant elle, et la vente le scelle');
		$this->assertEquals($linked, $result['avoir reçu et effacé de la file'], 'reçu, il reste désigné');
		$this->assertEquals($linked, $result['avoir mis de côté puis repris'], 'repris, il est entré');
		$this->assertEquals($refused, $result['avoir mis de côté'], 'mis de côté, la vente ne se paie pas');
		$this->assertEquals($refused, $result['avoir refusé'], 'refusé, de même');
		$this->assertEquals($alone, $result['avoir d\'un autre service'], 'le numéro d\'un autre service ne se désigne pas');
		$this->assertEquals($alone, $result['vente annulée, avoir mis de côté'], 'une vente annulée n\'encaisse rien et ne suit aucun avoir');

	}

	/**
	 * Glaçon du 2026-11-23 : la vente recréée sur un second poste, dont l'avoir était déjà mis de côté sur l'appareil, se
	 * laissait payer, montrait « Payée · à envoyer » pendant le délai pour annuler, puis revenait en cours avec « Ne
	 * faites pas payer le client et supprimez cette vente. », le client ayant déjà payé, et le cycle recommençait. Le
	 * refus de l'avoir ne se jugeait qu'au terme (SellingMarketDevice.pay()). Il se juge au geste : rien ne court, et
	 * le message vient avant que le client paie. La liste grise « Vente payée » sous ce message dès qu'elle le sait.
	 */
	public function testReplacementWithRefusedCreditNoteRefusesTheGesture(): void {

		$scenario = $this->getPayGestureScenario('
			const play = async () => {

				const results = {};

				Sale.messages["MarketDevice::payCorrectionRefused"] = "MarketDevice::payCorrectionRefused";
				Device.getMark = () => ({dataset: {}});
				Send.network = "online";
				Send.disconnected = false;

				Store.readSale = (key, sequence) => sleep(1).then(() => copy(state.sales.find(sale => sale.key === key && sale.sequence === sequence) ?? null));

				for(const [name, credit] of Object.entries(input.cases)) {

					state.draft = {...copy(draft), creditNote: {key: input.entry.key, sequence: 1, seal: input.seal}};
					state.entry.sequence = 1;
					state.sales = [copy(credit)];
					state.journal = [];

					const listed = Queue.isCorrectionRefused(state.draft, state.entry, state.sales);
					const outcome = await gesture();

					Sale.correctionsRefused = new Set(listed ? [7] : []);

					results[name] = {
						...outcome,
						listed: listed,
						states: Sale.getPayStates({id: 7, sealed: false, items: [{}], payments: []}, {state: "equal", amount: 0}, false, false)
					};

				}

				Sale.correctionsRefused = new Set();

				emit(results);

			};

			play();
		');

		$credit = fn(array $properties) => $this->getSale(1, $properties + ['sale' => ['key' => self::KEY, 'marketSequence' => 1, 'corrects' => ['sequence' => 1, 'seal' => str_repeat('ef', 32)]]]);

		$cases = [
			'avoir mis de côté' => $credit(['state' => 'setAside', 'resumedSaleId' => NULL]),
			'avoir refusé' => $credit(['state' => 'refused']),
			'avoir mis de côté puis repris' => $credit(['state' => 'setAside', 'resumedSaleId' => 99]),
			'avoir en file' => $credit([]),
		];

		$result = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'screen' => $this->getScreen(), 'customer' => FALSE, 'cases' => $cases, 'seal' => str_repeat('ab', 32)]);

		foreach(['avoir mis de côté', 'avoir refusé'] as $name) {
			$this->assertEquals(['paying' => FALSE, 'refused' => 'MarketDevice::payCorrectionRefused', 'sequence' => 1, 'sales' => 1, 'kept' => TRUE, 'listed' => TRUE, 'states' => ['pay-off', 'pay-correction']], $result[$name], $name.' : refusé au geste, sans délai ni « Payée », et « Vente payée » grisée sous le message');
		}

		foreach(['avoir mis de côté puis repris', 'avoir en file'] as $name) {
			$this->assertEquals(['paying' => TRUE, 'refused' => NULL, 'sequence' => 2, 'sales' => 2, 'kept' => FALSE, 'listed' => FALSE, 'states' => ['pay-equal']], $result[$name], $name.' : la vente se paie et suit son avoir');
		}

	}

	/**
	 * Glaçon du 2026-11-23 : la vente recréée dont l'avoir est refusé disait « Ne faites pas payer le client et
	 * supprimez cette vente. » sans offrir « Supprimer la vente », qui ne venait qu'avec la vente vide. Le bouton du
	 * poste se montre sur un des états que l'écran pose sur cette vente, articles compris, et pas sur une vente en cours
	 * ordinaire qui porte des articles. Le data-market-device-show du bouton est ce qui le fait paraître.
	 */
	public function testRefusedCorrectionOffersTheDelete(): void {

		$eSale = new Sale(['id' => 7, 'template' => TRUE]);
		$button = new \ReflectionMethod(MarketUi::class, 'getSaleDeleteButton')->invoke(new MarketUi(), $eSale);

		$this->assertTrue(preg_match('/data-market-device-show="([^"]+)"[^>]*data-market-device-action="delete"/', $button, $match) === 1, 'le bouton du poste supprime la vente');
		$shown = explode(' ', $match[1] ?? '');

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const states = {};

			for(const [name, {items, refused}] of Object.entries(input.cases)) {
				Sale.correctionsRefused = new Set(refused ? [7] : []);
				states[name] = Sale.getEditStates({id: 7, sealed: false, items: new Array(items).fill({}), payments: []});
			}

			Sale.correctionsRefused = new Set();

			emit(states);
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'avoir refusé, articles' => ['items' => 2, 'refused' => TRUE],
			'avoir refusé, vide' => ['items' => 0, 'refused' => TRUE],
			'vente vide' => ['items' => 0, 'refused' => FALSE],
			'vente ordinaire' => ['items' => 2, 'refused' => FALSE],
		]]);

		foreach(['avoir refusé, articles' => TRUE, 'avoir refusé, vide' => TRUE, 'vente vide' => TRUE, 'vente ordinaire' => FALSE] as $name => $offered) {
			$this->assertEquals($offered, array_intersect($shown, $result[$name] ?? []) !== [], $name.' : « Supprimer la vente » '.($offered ? 'se montre' : 'reste caché'));
		}

	}

	/**
	 * Lot G2l : « Annuler et recréer » écrit la vente en cours qui remplace la vente corrigée avec l'avoir qu'elle suit,
	 * son service, son numéro et son sceau, que le paiement scellera. « Annuler » seul n'écrit aucune vente en cours.
	 */
	public function testCorrectWritesTheCreditNoteOnTheNewDraft(): void {

		$result = $this->evaluate('
			const contextPage = {structure: 1, market: 2, user: 3};
			const screen = input.screen;
			const results = {};

			Device.getMark = () => ({dataset: {}});
			Send.network = "online";
			Send.disconnected = false;
			Device.send = () => Promise.resolve();
			context.SellingMarketDeviceSeal.seal = () => Promise.resolve(input.seal);

			Store.correct = (entry, expected, sale, draft) => sleep(1).then(() => {
				state.written = {sale: sale.sale, draft: (draft === null) ? null : context.SellingMarketDeviceDraft.copy(draft)};
				return true;
			});

			const play = async () => {

				for(const recreate of [true, false]) {

					state.entry = copy(input.entry);

					const corrected = await Device.correct(contextPage, input.origin, screen, recreate);

					results[recreate ? "recreate" : "reverse"] = {
						draft: corrected.draft ?? null,
						corrects: state.written.sale.corrects,
						creditNote: (state.written.draft === null) ? null : state.written.draft.creditNote
					};

				}

				emit(results);

			};

			play();
		', [
			'entry' => $this->getEntry(),
			'sales' => [],
			'screen' => $this->getScreen() + ['correctable' => [1]],
			'seal' => str_repeat('cd', 32),
			'origin' => [
				'sequence' => 4,
				'seal' => str_repeat('ef', 32),
				'createdAt' => '2026-11-20 03:30:11',
				'customer' => NULL,
				'customerName' => NULL,
				'discountPercent' => 0,
				'discountValue' => 0,
				'round' => FALSE,
				'items' => [['parent' => 11, 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL]],
				'payments' => [['method' => 1, 'amount' => 300]],
			],
		]);

		$this->assertEquals(['sequence' => 4, 'seal' => str_repeat('ef', 32)], $result['recreate']['corrects'], 'l\'avoir désigne la vente corrigée');
		$this->assertTrue(is_int($result['recreate']['draft']), 'une vente en cours est ouverte');
		$this->assertEquals(['key' => self::KEY, 'sequence' => 2, 'seal' => str_repeat('cd', 32)], $result['recreate']['creditNote'], 'elle garde l\'avoir, sous le numéro qui suit le dernier tiré');
		$this->assertEquals(NULL, $result['reverse']['creditNote'], 'l\'annulation seule n\'ouvre aucune vente en cours');

	}

	/**
	 * Lot R13b : « Vente payée » se grise avec sa raison sur les mêmes refus que le paiement, et seulement là où le
	 * bouton se montre ; avec l'offre, il reste actif. Lot R16 : il ne s'active que sur des règlements qui font le
	 * total, et « Encaisser » le remplace sur une vente sans règlement, grisé sous la même raison. R15c : une carte à
	 * passer sans réseau le grise sous la raison du réseau, avec ou sans l'offre, puisqu'elle ne passera pas.
	 */
	public function testPaidButtonGraysWithoutTheOffer(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const states = {};

			for(const [name, {offer, network, disconnected, denied = false, items, sealed, sending, frozen, payment}] of Object.entries(input.cases)) {
				Device.getMark = () => offer ? {dataset: {offline: ""}} : {dataset: {}};
				Send.network = network;
				Send.disconnected = disconnected;
				Send.denied = denied;
				states[name] = Sale.getPayStates({sealed: sealed, items: new Array(items).fill({}), payments: []}, {state: payment, amount: 0}, sending, frozen);
			}

			Send.denied = false;

			emit(states);
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'pay-off pay-denied, rôle de vente retiré' => ['offer' => FALSE, 'network' => 'online', 'disconnected' => FALSE, 'denied' => TRUE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'equal'],
			'pay-off pay-denied, rôle retiré avec offre hors ligne' => ['offer' => TRUE, 'network' => 'offline', 'disconnected' => FALSE, 'denied' => TRUE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'equal'],
			'pay-none-off pay-denied, rôle retiré sans règlement' => ['offer' => FALSE, 'network' => 'online', 'disconnected' => FALSE, 'denied' => TRUE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'none'],
			'pay-equal, en ligne' => ['offer' => FALSE, 'network' => 'online', 'disconnected' => FALSE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'equal'],
			'pay-off pay-offline, sans offre hors ligne' => ['offer' => FALSE, 'network' => 'offline', 'disconnected' => FALSE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'equal'],
			'pay-off pay-disconnected, sans offre session perdue' => ['offer' => FALSE, 'network' => 'online', 'disconnected' => TRUE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'equal'],
			'pay-off pay-offline, hors ligne passe avant la session' => ['offer' => FALSE, 'network' => 'offline', 'disconnected' => TRUE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'equal'],
			'pay-off pay-offline, carte figée' => ['offer' => FALSE, 'network' => 'offline', 'disconnected' => FALSE, 'items' => 1, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => TRUE, 'payment' => 'equal'],
			'pay-equal, avec offre hors ligne' => ['offer' => TRUE, 'network' => 'offline', 'disconnected' => TRUE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'equal'],
			'pay-none, sans règlement' => ['offer' => FALSE, 'network' => 'online', 'disconnected' => FALSE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'none'],
			'pay-none-off pay-offline, sans règlement hors ligne' => ['offer' => FALSE, 'network' => 'offline', 'disconnected' => FALSE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'none'],
			'pay-under, reste à régler' => ['offer' => FALSE, 'network' => 'online', 'disconnected' => FALSE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'under'],
			'pay-over pay-offline, trop-perçu hors ligne' => ['offer' => FALSE, 'network' => 'offline', 'disconnected' => FALSE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'over'],
			'pay-card, carte à passer' => ['offer' => FALSE, 'network' => 'online', 'disconnected' => FALSE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'card'],
			'pay-off pay-offline, carte à passer sans réseau' => ['offer' => FALSE, 'network' => 'offline', 'disconnected' => FALSE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'card'],
			'pay-off pay-offline, carte à passer sans réseau avec offre hors ligne' => ['offer' => TRUE, 'network' => 'offline', 'disconnected' => FALSE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'card'],
			'pay-card, carte à passer avec offre en ligne' => ['offer' => TRUE, 'network' => 'online', 'disconnected' => FALSE, 'items' => 2, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'card'],
			'pay-empty, vente vide' => ['offer' => FALSE, 'network' => 'offline', 'disconnected' => FALSE, 'items' => 0, 'sealed' => FALSE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'none'],
			', vente scellée' => ['offer' => FALSE, 'network' => 'offline', 'disconnected' => FALSE, 'items' => 2, 'sealed' => TRUE, 'sending' => FALSE, 'frozen' => FALSE, 'payment' => 'equal'],
		]]);

		foreach($result as $name => $states) {
			$expected = explode(',', $name)[0];
			$this->assertEquals(($expected === '') ? [] : explode(' ', $expected), $states, $name);
		}

	}

	/**
	 * Une vente réglée par la cagnotte, rouverte sans que l'onglet en connaisse le solde : « Vente payée » se grise sous
	 * une raison, sans réseau comme dans le mode hors ligne du poste, où l'appareil ne refuse pas de payer. Le solde
	 * relu rend le bouton, même quand il ne couvre pas la ligne : le bloc du solde le dit, et payer reste au vendeur.
	 */
	public function testPaidButtonWaitsForTheWalletBalance(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;
			const view = {id: 9, sealed: false, items: [{}], payments: [{method: 5, amount: 10}]};
			const states = {};

			Sale.screen = {wallet: 5};

			for(const [name, {offer, network, balance}] of Object.entries(input.cases)) {
				Device.getMark = () => offer ? {dataset: {offline: ""}} : {dataset: {}};
				Send.network = network;
				Send.disconnected = false;
				Wallet.setBalance(9, balance);
				states[name] = Sale.getPayStates(view, {state: "equal", amount: 0}, false, false);
			}

			emit(states);
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'pay-off pay-wallet-unread, solde non relu en ligne' => ['offer' => FALSE, 'network' => 'online', 'balance' => NULL],
			'pay-off pay-offline, solde non relu sans réseau' => ['offer' => FALSE, 'network' => 'offline', 'balance' => NULL],
			'pay-off pay-wallet-offline, solde non relu dans le mode hors ligne' => ['offer' => TRUE, 'network' => 'offline', 'balance' => NULL],
			'pay-off pay-wallet-unread, solde non relu dans le mode hors ligne au retour du réseau' => ['offer' => TRUE, 'network' => 'online', 'balance' => NULL],
			'pay-equal, solde relu' => ['offer' => FALSE, 'network' => 'online', 'balance' => 20.0],
			'pay-equal, solde relu dans le mode hors ligne' => ['offer' => TRUE, 'network' => 'offline', 'balance' => 20.0],
			'pay-equal, solde relu qui ne couvre pas la ligne' => ['offer' => FALSE, 'network' => 'online', 'balance' => 0.05],
			'pay-equal, solde relu déjà négatif' => ['offer' => FALSE, 'network' => 'online', 'balance' => -31.0],
		]]);

		foreach($result as $name => $states) {
			$this->assertEquals(explode(' ', explode(',', $name)[0]), $states, $name);
		}

	}

	/**
	 * L'ouverture d'une vente et le retour du réseau relisent son solde sur le même nœud : la seconde demande reprend la
	 * lecture en vol. La lecture d'une autre vente part sur ce nœud, même verrouillé par un envoi en paiement différé.
	 */
	public function testWalletReadSharesTheReadingInFlight(): void {

		$result = $this->evaluate('
			const Wallet = context.SellingMarketDeviceWallet;
			const locked = new Set();
			let fetches = 0;

			// Le verrou d Ajax.Query, propre au nœud et à la portée de lockAs(), qui lève avant toute promesse
			context.Ajax = {
				Query: class {
					constructor(node) {
						this.node = node ?? null;
						this.scope = "";
						this.status = null;
					}
					lockAs(scope) {
						this.scope = scope;
						return this;
					}
					method() {
						return this;
					}
					url(url) {
						this.address = url;
						return this;
					}
					fetch() {
						const lock = this.node.lock + this.scope;
						if(locked.has(lock)) {
							throw "LOCK_FAILED";
						}
						locked.add(lock);
						fetches++;
						return sleep(5).then(() => {
							locked.delete(lock);
							return {customerWallet: 3};
						});
					}
				}
			};

			const container = {lock: "sale"};
			const contextPage = {market: 7};

			Send.network = "online";

			// L envoi en paiement différé tient le verrou du conteneur, sans portée
			locked.add("sale");

			const first = Wallet.read(contextPage, container, {id: 1, customer: 12});
			const second = Wallet.read(contextPage, container, {id: 1, customer: 12});
			const other = Wallet.read(contextPage, container, {id: 2, customer: 13});

			Promise.all([first, second, other]).then(([balanceFirst, balanceSecond, balanceOther]) => emit({
				shared: first === second,
				balanceFirst: balanceFirst,
				balanceSecond: balanceSecond,
				balanceOther: balanceOther,
				fetches: fetches,
				network: Send.network,
				reading: Wallet.reading.size
			}));
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals([
			'shared' => TRUE,
			'balanceFirst' => 300,
			'balanceSecond' => 300,
			'balanceOther' => 300,
			'fetches' => 2,
			'network' => 'online',
			'reading' => 0
		], $result);

	}

	/**
	 * Retour de recette du 2026-11-12 : la case Cagnotte pose la ligne et ne paie pas la vente, à l'ajout comme dans le
	 * menu d'un règlement (`walletUpdate`), dont elle prend la place. « Vente payée » reste le geste du vendeur, et rien
	 * n'est débité avant. Seul « Encaisser », dont chaque moyen paie, paie dans le même geste (`walletCharge`). Un solde
	 * qui ne couvre pas la ligne la pose au montant dû sous le bloc du solde, sans payer, même sous « Encaisser » : le
	 * vendeur n'a pas encore lu le bloc.
	 */
	public function testWalletPosesItsLineWithoutPaying(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;
			const results = {};

			Sale.screen = {wallet: 5, methods: [1, 5], card: {method: null, readers: []}};

			(async () => {

				for(const [name, {balance, payments, from, pay}] of Object.entries(input.cases)) {

					let draft = {id: 9, revision: 1, total: 1200, customer: 12, customerWallet: true, items: [{}], payments: payments};
					let written = null;
					let paid = false;

					Wallet.setBalance(9, balance);
					Wallet.write = (context, id, apply) => {
						written = apply(draft);
						draft = written.draft ?? draft;
						return Promise.resolve(written.draft ?? null);
					};
					Sale.schedulePay = () => { paid = true; };

					await Wallet.request({market: 7}, null, draft, from, pay);

					results[name] = {payments: written.draft?.payments ?? written.refused, low: (Wallet.getShown(draft) !== null), paid: paid};

				}

				emit(results);

			})();
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'update' => ['balance' => 20.0, 'payments' => [['method' => 1, 'amount' => 1200]], 'from' => 1, 'pay' => FALSE],
			'add' => ['balance' => 20.0, 'payments' => [], 'from' => NULL, 'pay' => FALSE],
			'charge' => ['balance' => 20.0, 'payments' => [], 'from' => NULL, 'pay' => TRUE],
			'low' => ['balance' => 8.0, 'payments' => [['method' => 1, 'amount' => 1200]], 'from' => 1, 'pay' => FALSE],
			'lowCharge' => ['balance' => 8.0, 'payments' => [], 'from' => NULL, 'pay' => TRUE],
		]]);

		$line = [['method' => 5, 'amount' => 1200]];

		$this->assertEquals(['payments' => $line, 'low' => FALSE, 'paid' => FALSE], $result['update'], 'la cagnotte prend la place des espèces, et la vente attend « Vente payée »');
		$this->assertEquals(['payments' => $line, 'low' => FALSE, 'paid' => FALSE], $result['add'], 'à l ajout aussi');
		$this->assertEquals(['payments' => $line, 'low' => FALSE, 'paid' => TRUE], $result['charge'], '« Encaisser » paie, comme par un autre moyen');
		$this->assertEquals(['payments' => $line, 'low' => TRUE, 'paid' => FALSE], $result['low'], 'le bloc du solde se montre, comme à l ajout');
		$this->assertEquals(['payments' => $line, 'low' => TRUE, 'paid' => FALSE], $result['lowCharge'], '« Encaisser » ne paie pas sous le bloc du solde');

	}

	/**
	 * Retour du 2026-11-13 : le bloc du solde énonce la situation sans geste à lui, et « Vente payée » vaut accord. Il
	 * se montre dès que la ligne de la cagnotte dépasse le solde connu, ne retient rien, et se retire quand elle
	 * redescend ou quitte la vente. La vente se paie avec lui, sous un solde positif comme déjà négatif. Une ligne
	 * négative, qui créditerait la cagnotte, ne se paie pas.
	 */
	public function testWalletLowBalanceStatesWithoutRefusingPay(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;
			const results = {};
			const errors = [];

			Sale.screen = {wallet: 5, methods: [1, 5], card: {method: null, readers: []}};
			Sale.messages = {"MarketDevice::walletAmount": "refused"};
			Sale.PAY_DELAY = 100000;
			Sale.settlePay = () => null;
			Sale.redraw = () => Promise.resolve();
			Sale.current = null;
			context.SellingMarketDevice = {render: () => Promise.resolve()};
			context.Lime = {Alert: {showStaticError: message => errors.push(message), hideStaticErrors() {}}};

			const sale = amount => ({id: 9, revision: 1, total: amount, customer: 12, customerWallet: true, items: [{}], payments: [{method: 5, amount: amount}]});
			const pay = draft => {
				const shown = Wallet.getShown(draft);
				Store.readDraft = () => Promise.resolve(draft);
				Sale.paying.clear();
				return Sale.schedulePay({market: 7}, 9, 1, false).then(() => {
					const paying = Sale.paying.get(9);
					clearTimeout(paying?.timeout);
					return [paying !== undefined, shown];
				});
			};

			(async () => {

				Wallet.setBalance(9, 20.0);

				results.covered = await pay(sale(1200));
				results.exact = await pay(sale(2000));
				results.raised = await pay(sale(2400));
				results.lowered = Wallet.getShown(sale(1200));
				results.other = await pay({...sale(3000), payments: [{method: 1, amount: 3000}]});
				results.below = await pay(sale(-500));
				results.errors = errors;

				Wallet.setBalance(9, -31.0);
				results.negative = await pay(sale(1200));

				Wallet.setBalance(9, null);
				results.unread = [Wallet.getShown(sale(3000)), Wallet.isUnread(sale(3000))];

				Wallet.forget(9);

				results.labels = [2000, 1, 0, -1, -3100].map(balance => Sale.getWalletLabel(balance));

				emit(results);

			})();
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(['marketDeviceLabel', 'marketDeviceLabel', 'marketDeviceEmpty', 'marketDeviceNegative', 'marketDeviceNegative'], $result['labels'], 'créditée, vide à zéro, déjà débitrice sous zéro');
		$this->assertEquals([TRUE, NULL], $result['covered'], 'le solde couvre la ligne, la vente se paie sans bloc');
		$this->assertEquals([TRUE, NULL], $result['exact'], 'une ligne égale au solde le vide sans bloc');
		$this->assertEquals([TRUE, 'low'], $result['raised'], 'la ligne dépasse le solde : le bloc le dit, et « Vente payée » paie');
		$this->assertEquals(NULL, $result['lowered'], 'la ligne redescendue sous le solde retire le bloc, que rien ne retient');
		$this->assertEquals([TRUE, NULL], $result['other'], 'une vente sans ligne de cagnotte n a pas de bloc');
		$this->assertEquals([FALSE, NULL], $result['below'], 'une ligne négative ne se paie pas');
		$this->assertEquals(['refused'], $result['errors']);
		$this->assertEquals([TRUE, 'low'], $result['negative'], 'un solde déjà négatif se dit de même, et la vente se paie');
		$this->assertEquals([NULL, TRUE], $result['unread'], 'un solde que l onglet ne connait pas n a pas de bloc, il se relit avant');

	}

	/**
	 * Retour du 2026-11-13 : le menu du client d'une vente payée proposait « Activer la cagnotte » à un client qui en
	 * a une, la vente scellée ne portant pas ce que la vente en cours sait du client. La vue d'une vente payée dit
	 * qu'elle ne le sait pas (`customerWallet` à null), et la cagnotte se déduit alors d'un règlement par la cagnotte
	 * ou de la dernière lecture en ligne de ce client. Sans l'un ni l'autre, la réponse est null, et le menu ne
	 * propose ni crédit ni activation.
	 */
	public function testPaidSaleKnowsTheCustomerWalletOrNothing(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;

			Sale.screen = {wallet: 5, methods: [1, 5], card: {method: null, readers: []}};

			const queued = (customer, method) => Queue.create({structure: 1, market: 2, user: 3}, "k", {
				marketSequence: 1,
				...((customer === null) ? {} : {customer: customer}),
				items: [],
				payments: [{method: method, amount: 1200}]
			}, "Lucie");
			const sealed = (customer, method) => Sale.getSealedView(queued(customer, method));
			const draft = wallet => Sale.getDraftView({id: 9, customer: 12, customerWallet: wallet, payments: []});
			const Draft = context.SellingMarketDeviceDraft;
			const before = {structure: 1, market: 2, user: 3, id: 9, revision: 1, createdAt: "2026-11-13 10:00:00", customer: 12, customerName: "Lucie", discountPercent: 0, discountValue: 0, round: false, total: 0, items: [], payments: []};

			Wallet.customers.clear();

			const results = {
				view: sealed(12, 1).customerWallet,
				unknown: Wallet.hasCustomerWallet(sealed(12, 1)),
				paidByWallet: Wallet.hasCustomerWallet(sealed(12, 5)),
				anonymous: Wallet.hasCustomerWallet(sealed(null, 1)),
				draft: [Wallet.hasCustomerWallet(draft(true)), Wallet.hasCustomerWallet(draft(false))],
				draftBefore: [
					Wallet.hasCustomerWallet(draft(undefined)),
					Draft.copy(before).customerWallet,
					Wallet.hasCustomerWallet(Sale.getDraftView(Draft.copy(before))),
					Draft.copy({...before, customer: null, customerWallet: true}).customerWallet
				]
			};

			Wallet.setBalance(9, 20.0, 12);
			results.read = [Wallet.hasCustomerWallet(sealed(12, 1)), Wallet.hasCustomerWallet(sealed(13, 1)), Wallet.hasCustomerWallet(draft(undefined))];

			Wallet.setBalance(9, null, 12);
			results.readNone = [Wallet.hasCustomerWallet(sealed(12, 1)), Wallet.hasCustomerWallet(sealed(12, 5))];

			emit(results);
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(NULL, $result['view'], 'la vue d une vente payée ne porte pas la cagnotte de son client');
		$this->assertEquals(NULL, $result['unknown'], 'l onglet ne sait rien de ce client : ni crédit ni activation');
		$this->assertEquals(TRUE, $result['paidByWallet'], 'une vente réglée par la cagnotte prouve que le client en a une');
		$this->assertEquals(NULL, $result['anonymous'], 'une vente sans client n a pas de cagnotte à proposer');
		$this->assertEquals([TRUE, FALSE], $result['draft'], 'une vente en cours porte ce que la lecture de son client a dit');
		$this->assertEquals([NULL, NULL, NULL, FALSE], $result['draftBefore'], 'une vente en cours écrite avant le lot ne sait pas, et sa copie non plus : ni crédit ni activation');
		$this->assertEquals([TRUE, NULL, TRUE], $result['read'], 'la lecture en ligne d un client vaut pour ses ventes payées et sa vente d avant le lot, pas pour celles d un autre');
		$this->assertEquals([FALSE, TRUE], $result['readNone'], 'une lecture sans cagnotte propose l activation, sauf sur la vente que la cagnotte a réglée');

	}

	/**
	 * Lot G2i. Le menu de remplacement d'une vente payée propose la cagnotte à un client dont l'onglet sait qu'il en a
	 * une, si la vente ne la porte pas déjà (`SellingMarketDeviceSale.getReplaceWallet()`). L'acte part sur le moment,
	 * hors de la file : sans réseau, ou avant que la vente soit reçue sous son id, la case se grise avec sa raison.
	 */
	public function testReplaceMenuOffersTheWalletOnline(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;

			Sale.screen = {wallet: 5, methods: [1, 2, 5], card: {method: null, readers: []}};

			const view = (customer, customerWallet, more = {}) => Object.assign({
				customer: customer,
				customerWallet: customerWallet,
				state: "sent",
				saleId: 91,
				payments: [{method: 1, amount: 1200}]
			}, more);

			Wallet.customers.clear();

			const online = {
				wallet: Sale.getReplaceWallet(view(12, true), [1]),
				none: Sale.getReplaceWallet(view(12, false), [1]),
				unknown: Sale.getReplaceWallet(view(12, null), [1]),
				anonymous: Sale.getReplaceWallet(view(null, null), [1]),
				carried: Sale.getReplaceWallet(view(12, true), [1, 5]),
				queued: Sale.getReplaceWallet(view(12, true, {state: "queued", saleId: undefined}), [1])
			};

			Send.setNetwork(false);

			emit({...online, offline: Sale.getReplaceWallet(view(12, true), [1])});
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals('open', $result['wallet'], 'un client qui a une cagnotte se la voit proposer, la vente reçue et le réseau là');
		$this->assertEquals(NULL, $result['none'], 'un client sans cagnotte ne la voit pas');
		$this->assertEquals(NULL, $result['unknown'], 'un onglet qui ne sait pas ne la montre pas');
		$this->assertEquals(NULL, $result['anonymous'], 'une vente sans client non plus');
		$this->assertEquals(NULL, $result['carried'], 'une vente qui la porte déjà la retire, comme les autres modes qu elle porte');
		$this->assertEquals('offline', $result['queued'], 'une vente pas encore reçue la grise, l acte n ayant pas d id où partir');
		$this->assertEquals('offline', $result['offline'], 'sans réseau, elle se grise avec sa raison');

	}

	/**
	 * Lot G2i. Un règlement passé en cagnotte débite le client à la réponse du serveur : le solde que l'onglet connait
	 * de ce client ne vaut plus, et s'oublie pour se relire (`SellingMarketDeviceWallet.forgetCustomer()`). Un refus
	 * ne débite rien et le garde.
	 */
	public function testWalletReplaceForgetsTheCustomerBalance(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;

			Sale.screen = {wallet: 5, methods: [1, 5], card: {method: null, readers: []}};
			Sale.getScreen = () => ({qs: () => null});
			Sale.showReplaced = () => null;
			Sale.messages = {};
			Device.render = () => null;
			context.Lime = {Alert: {showStaticError() {}, hideStaticErrors() {}}};
			context.SellingMarketDeviceSeal.sealReplaceSale = () => Promise.resolve("seal");
			Store.replacePayment = () => Promise.resolve();

			const replace = verdict => {
				Send.sendReplace = () => Promise.resolve({verdict: verdict, disconnected: false});
				Wallet.customerBalances.set(12, 500);
				Sale.view = {key: input.entry.key, sequence: 4, saleId: 91, customer: 12};
				return Sale.replaceWallet({structure: 1, market: 2, user: 3}, 1, 5).then(() => Wallet.customerBalances.has(12));
			};

			replace("taken").then(taken => replace("refused").then(refused => emit({taken, refused})));
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(FALSE, $result['taken'], 'le passage en cagnotte pris fait oublier le solde d avant le débit');
		$this->assertEquals(TRUE, $result['refused'], 'un refus ne débite rien et garde le solde connu');

	}

	/**
	 * Planche caisse-cagnotte-solde-client, piste B : la carte de la vente montre le solde de la cagnotte de son client
	 * sous son nom : la dernière lecture en ligne de ce client, positive, nulle ou négative, et rien pour un client sans
	 * cagnotte, un solde que l'onglet ne connait pas ou un client anonyme. Une vente que la cagnotte règle fait oublier
	 * ce solde en partant, pour toutes les ventes de ce client, et ne le montre pas avant d'être reçue.
	 */
	public function testCardShowsTheCustomerBalanceTheTabKnows(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;

			Sale.screen = {wallet: 5, methods: [1, 5], card: {method: null, readers: []}};

			const draft = (id, customer, payments = []) => Sale.getDraftView({id: id, customer: customer, customerWallet: (customer !== null), payments: payments});
			const sealed = (customer, method, state = "sent") => Sale.getSealedView({...Queue.create({structure: 1, market: 2, user: 3}, "k", {
				marketSequence: 1,
				...((customer === null) ? {} : {customer: customer}),
				items: [],
				payments: [{method: method, amount: 1200}]
			}, "Lucie"), state: state});
			const balance = (id, value) => {
				Wallet.setBalance(id, value, 12);
				return Wallet.getCustomerBalance(draft(id, 12));
			};

			Wallet.balances.clear();
			Wallet.customers.clear();
			Wallet.customerBalances.clear();

			const results = {
				unknown: [Wallet.getCustomerBalance(draft(9, 12)), Wallet.getCustomerBalance(sealed(12, 1)), Wallet.getCustomerBalance(sealed(12, 5))],
				drafts: [balance(9, 20.0), balance(9, 0), balance(9, -4.5), balance(9, null)]
			};

			Wallet.setBalance(9, 20.0, 12);
			results.anonymous = [Wallet.getCustomerBalance(draft(9, null)), Wallet.getCustomerBalance(sealed(null, 1))];
			results.other = [Wallet.getCustomerBalance(draft(10, 12)), Wallet.getCustomerBalance(sealed(13, 1))];
			results.withLine = Wallet.getCustomerBalance(draft(9, 12, [{method: 5, amount: 1200}]));
			results.sealed = [Wallet.getCustomerBalance(sealed(12, 1)), Wallet.getCustomerBalance(sealed(12, 5)), Wallet.getCustomerBalance(sealed(12, 1, "queued")), Wallet.getCustomerBalance(sealed(12, 5, "queued"))];

			Wallet.forgetCustomerBalance({id: 9, customer: 12, customerWallet: true, payments: [{method: 1, amount: 1200}]});
			results.paidOtherwise = Wallet.getCustomerBalance(sealed(12, 1));

			Wallet.forgetCustomerBalance({id: 9, customer: 12, customerWallet: true, payments: [{method: 5, amount: 1200}]});
			results.paidByWallet = [Wallet.getCustomerBalance(sealed(12, 5)), Wallet.getCustomerBalance(draft(9, 12)), Wallet.hasCustomerWallet(sealed(12, 1))];

			// La vente reçue, la lecture suivante de ce client vaut de nouveau
			Wallet.setDebiting([], []);
			Wallet.setBalance(11, 8.0, 12);
			results.readAgain = Wallet.getCustomerBalance(sealed(12, 5));

			// La lecture à l ouverture d une vente dont le solde est inconnu
			const accept = () => [Wallet.acceptCustomerRead(draft(9, 12)), Wallet.acceptCustomerRead(sealed(12, 1)), Wallet.isCustomerPending(draft(9, 12))];

			Send.network = "online";
			results.readKnown = accept();

			Wallet.customerBalances.delete(12);
			results.readForgotten = accept();

			Wallet.setBalance(9, 20.0, 12);
			Wallet.forgetCustomerBalance({id: 9, customer: 12, customerWallet: true, payments: [{method: 5, amount: 1200}]});
			results.readDebiting = [accept()];

			Wallet.setDebiting([], [{id: 9, customer: 12, payments: [{method: 5, amount: 1200}]}]);
			results.readDebiting.push(accept());

			// Une autre lecture de ce client, au choix du client d une vente neuve, rend le solde d avant le débit
			Wallet.setBalance(16, 20.0, 12);
			results.debitingKept = [Wallet.customerBalances.has(12), Wallet.customers.get(12), Wallet.getCustomerBalance(draft(16, 12))];

			Wallet.setDebiting([sealed(12, 5, "queued")], []);
			results.readDebiting.push(accept());

			Wallet.setDebiting([sealed(12, 5, "sent"), sealed(12, 1, "queued"), sealed(13, 5, "queued")], [{id: 10, customer: 12, payments: [{method: 1, amount: 1200}]}]);
			results.readReceived = accept();

			Send.network = "offline";
			results.readOffline = accept();
			Send.network = "online";

			Wallet.failedCustomers.add(12);
			results.readFailed = accept();
			Wallet.retryCustomers();
			results.readRetried = accept();

			results.readNever = [
				Wallet.acceptCustomerRead(draft(9, null)),
				Wallet.acceptCustomerRead(sealed(null, 1)),
				Wallet.acceptCustomerRead(Sale.getDraftView({id: 9, customer: 12, customerWallet: false, payments: []})),
				Wallet.acceptCustomerRead(sealed(14, 1)),
				Wallet.isCustomerPending({...draft(9, 12), paying: true})
			];

			Wallet.setCustomer(14, null);
			results.readNoWallet = [Wallet.acceptCustomerRead(sealed(14, 1)), Wallet.acceptCustomerRead(sealed(14, 5)), Wallet.isCustomerPending(sealed(14, 5))];

			// L avoir d une vente réglée par la cagnotte, en file, la recréditera à sa réception
			Wallet.setCustomer(12, 8.0);
			Wallet.setDebiting([{...sealed(12, 5, "queued"), payments: [{method: 5, amount: -1200}]}], []);
			results.creditNote = [Wallet.getCustomerBalance(draft(9, 12)), Wallet.acceptCustomerRead(draft(9, 12))];
			Wallet.setDebiting([{...sealed(12, 5, "sent"), payments: [{method: 5, amount: -1200}]}], []);
			results.creditNote.push(Wallet.acceptCustomerRead(draft(9, 12)));

			// La lecture du client faite depuis une autre vente vaut pour la case Cagnotte de celle-ci
			Wallet.balances.set(9, 2000);
			Wallet.setCustomer(12, 8.0);
			Wallet.followCustomer(draft(9, 12));
			Wallet.followCustomer(draft(15, null));
			results.followed = [Wallet.balances.get(9), Wallet.balances.has(15)];

			emit(results);
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals([NULL, NULL, NULL], $result['unknown'], 'l onglet ne connait aucun solde : pas de ligne, même sur une vente réglée par la cagnotte');
		$this->assertEquals([2000, 0, -450, NULL], $result['drafts'], 'le solde lu pour la vente en cours, positif, nul ou négatif, et rien pour un client sans cagnotte');
		$this->assertEquals([NULL, NULL], $result['anonymous'], 'une vente sans client n a pas de solde à montrer');
		$this->assertEquals([2000, NULL], $result['other'], 'la lecture d un client vaut pour son autre vente en cours, pas pour la vente payée d un autre client');
		$this->assertEquals(2000, $result['withLine'], 'la ligne de la cagnotte de la vente ne retire pas le solde');
		$this->assertEquals([2000, 2000, 2000, NULL], $result['sealed'], 'une vente payée montre la dernière lecture de son client, sauf celle que la cagnotte règle tant qu elle n est pas reçue');
		$this->assertEquals(2000, $result['paidOtherwise'], 'une vente payée autrement ne débite rien : le solde lu vaut encore');
		$this->assertEquals([NULL, NULL, TRUE], $result['paidByWallet'], 'la vente que la cagnotte règle débitera ce solde : plus aucune vente de ce client ne le montre');
		$this->assertEquals(800, $result['readAgain'], 'et le montrent de nouveau à la lecture suivante de ce client');

		$this->assertEquals([FALSE, FALSE, FALSE], $result['readKnown'], 'un solde connu ne se relit pas à l ouverture');
		$this->assertEquals([TRUE, TRUE, TRUE], $result['readForgotten'], 'un solde oublié se relit à l ouverture d une vente de ce client, en cours ou payée, et sa ligne garde sa place');
		$this->assertEquals([[FALSE, FALSE, FALSE], [FALSE, FALSE, FALSE], [FALSE, FALSE, FALSE]], $result['readDebiting'], 'pas tant qu une vente réglée par sa cagnotte attend sa réception, du geste « Vente payée » à son numéro puis à son envoi : le serveur rendrait le solde d avant le débit');
		$this->assertEquals([TRUE, TRUE, TRUE], $result['readReceived'], 'la vente reçue, il se relit ; ni une vente réglée autrement ni celle d un autre client ne le retiennent');
		$this->assertEquals([FALSE, FALSE, FALSE], $result['readOffline'], 'rien ne se lit sans réseau');
		$this->assertEquals([FALSE, FALSE, FALSE], $result['readFailed'], 'une lecture en échec ne repart pas d elle-même');
		$this->assertEquals([TRUE, TRUE, TRUE], $result['readRetried'], 'elle repart au prochain geste ou au retour du réseau');
		$this->assertEquals([FALSE, FALSE, FALSE, TRUE, FALSE], $result['readNever'], 'ni client anonyme, ni client sans cagnotte, ni vente en train de se payer ; une vente payée dont l onglet ne sait rien du client se lit');
		$this->assertEquals([FALSE, FALSE, FALSE], $result['readNoWallet'], 'et ne se relit plus une fois lu que ce client n a pas de cagnotte, même sur une vente que sa cagnotte a réglée avant d être désactivée');
		$this->assertEquals([FALSE, TRUE, NULL], $result['debitingKept'], 'le solde lu pendant qu un débit attend ne se retient pas : aucune vente de ce client ne le montre');
		$this->assertEquals([NULL, FALSE, TRUE], $result['creditNote'], 'l avoir d une vente réglée par la cagnotte fait oublier le solde connu, qui ne se relit qu à sa réception');
		$this->assertEquals([800, FALSE], $result['followed'], 'le solde lu pour une vente en cours suit la dernière lecture de son client');

	}

	/**
	 * Retour de recette du 2026-11-12 : sur une vente que ses espèces couvrent déjà, la case Cagnotte du menu d'ajout
	 * posait une ligne à zéro, que la vente refusait en bandeau. Elle ne pose plus rien, ni à l'ajout ni dans le menu
	 * d'un règlement nul, et le règlement en place reste.
	 */
	public function testWalletAddsNothingOnASettledSale(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;
			const results = {};

			Sale.screen = {wallet: 5, methods: [1, 2, 5], card: {method: null, readers: []}};

			(async () => {

				for(const [name, {payments, from}] of Object.entries(input.cases)) {

					const draft = {id: 9, revision: 1, total: 1200, customer: 12, customerWallet: true, items: [{}], payments: payments};
					let written = null;
					let redrawn = false;

					Wallet.setBalance(9, 8.0);
					Wallet.write = (context, id, apply) => {
						written = apply(draft);
						return Promise.resolve(written.draft ?? null);
					};
					Sale.redrawSale = () => { redrawn = true; return Promise.resolve(); };
					Sale.schedulePay = () => null;

					await Wallet.request({market: 7}, null, draft, from);

					results[name] = {written: written, low: (Wallet.getShown(draft) !== null), redrawn: redrawn};

				}

				emit(results);

			})();
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'ajout' => ['payments' => [['method' => 1, 'amount' => 1200]], 'from' => NULL],
			'menu d un règlement nul' => ['payments' => [['method' => 1, 'amount' => 1200], ['method' => 2, 'amount' => 0]], 'from' => 2],
		]]);

		foreach($result as $name => $case) {
			$this->assertEquals(['written' => NULL, 'low' => FALSE, 'redrawn' => TRUE], $case, $name.' : rien ne s écrit, aucun refus ne remonte');
		}

	}

	/**
	 * Le menu du client de la caisse ouvre le crédit ou l'activation de sa cagnotte au bureau : à la fermeture du
	 * panneau, le solde se relit. Crédité, il retire le bloc du solde qu'il couvre désormais ; activée, la vente apprend
	 * que son client a une cagnotte. Une vente dont le vendeur n'a pas ouvert ce panneau ne relit rien.
	 *
	 * Retour du 2026-11-13 : la caisse scintillait à la fermeture du panneau, la relecture redessinant la vente, la
	 * marque et la liste même sans rien avoir appris. Seule la vente se redessine, quand le solde a changé, et un
	 * panneau refermé sans rien enregistrer ne redessine rien.
	 */
	public function testWalletRefreshAfterTheBureauPanel(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;
			const results = {};

			Sale.screen = {wallet: 5, methods: [1, 5], card: {method: null, readers: []}};

			(async () => {

				for(const [name, {customerWallet, payments, answer, stale, card}] of Object.entries(input.cases)) {

					const draft = {id: 9, revision: 1, total: 1200, customer: 12, customerName: "Marc", customerEmail: false, customerWallet: customerWallet, items: [{}], payments: payments};
					let written = null;
					let fetched = 0;
					const drawn = [];

					Wallet.stale.clear();
					Wallet.balances.clear();
					Wallet.customerBalances.clear();

					if(payments.length > 0) {
						Wallet.setBalance(9, 8.0, 12);
					}

					if(stale) {
						Wallet.stale.add(9);
					}

					Send.query = () => ({
						status: null,
						lockAs: function() { return this; },
						method: function() { return this; },
						url: function() { return this; },
						fetch: function() { fetched++; return Promise.resolve({grid: [], customerWallet: answer, ...(card ?? {})}); }
					});
					Wallet.write = (context, id, apply) => {
						written = apply(draft).draft;
						return Promise.resolve(written);
					};
					Sale.redraw = () => { drawn.push("caisse"); return Promise.resolve(); };
					Sale.redrawSale = () => { drawn.push("vente"); return Promise.resolve(); };
					context.SellingMarketDevice.render = () => { drawn.push("caisse"); return Promise.resolve(); };
					Sale.view = draft;
					Sale.getContainer = () => ({});
					context.SellingMarketDevice.getContext = () => ({market: 7});

					Wallet.refreshShown();
					await new Promise(resolve => setTimeout(resolve, 5));

					results[name] = {fetched: fetched, balance: Wallet.balances.get(9) ?? null, low: (Wallet.getShown(draft) !== null), customerWallet: written?.customerWallet ?? null, card: (written === null) ? null : [written.customerName, written.customerEmail], stale: Wallet.stale.has(9), drawn: drawn};

				}

				emit(results);

			})();
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'crédit qui couvre' => ['customerWallet' => TRUE, 'payments' => [['method' => 5, 'amount' => 1200]], 'answer' => 20.0, 'stale' => TRUE],
			'crédit qui ne couvre pas' => ['customerWallet' => TRUE, 'payments' => [['method' => 5, 'amount' => 1200]], 'answer' => 10.0, 'stale' => TRUE],
			'panneau refermé sans crédit' => ['customerWallet' => TRUE, 'payments' => [['method' => 5, 'amount' => 1200]], 'answer' => 8.0, 'stale' => TRUE],
			'activation' => ['customerWallet' => FALSE, 'payments' => [], 'answer' => 0.0, 'stale' => TRUE],
			'aucun panneau ouvert' => ['customerWallet' => FALSE, 'payments' => [], 'answer' => 0.0, 'stale' => FALSE],
			'fiche renommée' => ['customerWallet' => TRUE, 'payments' => [['method' => 5, 'amount' => 1200]], 'answer' => 8.0, 'stale' => TRUE, 'card' => ['customerName' => 'Marc Neuf', 'customerEmail' => FALSE]],
			'adresse ajoutée' => ['customerWallet' => TRUE, 'payments' => [['method' => 5, 'amount' => 1200]], 'answer' => 8.0, 'stale' => TRUE, 'card' => ['customerName' => 'Marc', 'customerEmail' => TRUE]],
			'fiche inchangée' => ['customerWallet' => TRUE, 'payments' => [['method' => 5, 'amount' => 1200]], 'answer' => 8.0, 'stale' => TRUE, 'card' => ['customerName' => 'Marc', 'customerEmail' => FALSE]],
		]]);

		$this->assertEquals(['fetched' => 1, 'balance' => 2000, 'low' => FALSE, 'customerWallet' => NULL, 'card' => NULL, 'stale' => FALSE, 'drawn' => ['vente']], $result['crédit qui couvre'], 'la vente seule se redessine');
		$this->assertEquals(['fetched' => 1, 'balance' => 1000, 'low' => TRUE, 'customerWallet' => NULL, 'card' => NULL, 'stale' => FALSE, 'drawn' => ['vente']], $result['crédit qui ne couvre pas']);
		$this->assertEquals(['fetched' => 1, 'balance' => 800, 'low' => TRUE, 'customerWallet' => NULL, 'card' => NULL, 'stale' => FALSE, 'drawn' => []], $result['panneau refermé sans crédit'], 'le même solde ne redessine rien');
		$this->assertEquals(['fetched' => 1, 'balance' => 0, 'low' => FALSE, 'customerWallet' => TRUE, 'card' => ['Marc', FALSE], 'stale' => FALSE, 'drawn' => []], $result['activation'], 'l écriture de la vente la redessine elle-même');
		$this->assertEquals(['fetched' => 0, 'balance' => NULL, 'low' => FALSE, 'customerWallet' => NULL, 'card' => NULL, 'stale' => FALSE, 'drawn' => []], $result['aucun panneau ouvert']);

		// Lot caisse-sans-remontage : la fiche modifiée depuis la caisse se relit par la même lecture
		$this->assertEquals(['fetched' => 1, 'balance' => 800, 'low' => TRUE, 'customerWallet' => TRUE, 'card' => ['Marc Neuf', FALSE], 'stale' => FALSE, 'drawn' => []], $result['fiche renommée'], 'la vente prend le nom relu, et son écriture la redessine');
		$this->assertEquals(['fetched' => 1, 'balance' => 800, 'low' => TRUE, 'customerWallet' => TRUE, 'card' => ['Marc', TRUE], 'stale' => FALSE, 'drawn' => []], $result['adresse ajoutée'], 'la vente apprend que son client a une adresse');
		$this->assertEquals(['fetched' => 1, 'balance' => 800, 'low' => TRUE, 'customerWallet' => NULL, 'card' => NULL, 'stale' => FALSE, 'drawn' => []], $result['fiche inchangée'], 'une fiche relue à l identique n écrit ni ne redessine rien');

	}

	/**
	 * Le solde de la cagnotte s'écrit sous les cases d'un menu des moyens tant que la case se propose avec un solde
	 * connu, débiteur sans signe. Il disparait avec elle, quand elle se grise faute de réseau ou de reste à régler, et
	 * quand le client n'a pas de cagnotte.
	 */
	public function testWalletBalanceUnderTheTiles(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;

			context.money = value => value.toFixed(2);
			Sale.screen = {wallet: 5};

			// Un DOM réduit aux sélecteurs que lit drawWalletTiles(), un attribut data-* ou une classe par terme
			const camel = name => name.replace(/-([a-z])/g, (match, letter) => letter.toUpperCase());
			const matches = (node, selector) => selector.split(",").some(part => (
				[...part.matchAll(/\[data-([a-z-]+)(?:="([^"]*)")?\]/g)].every(([, name, value]) => (value === undefined) ? node.dataset[camel(name)] !== undefined : node.dataset[camel(name)] === value) &&
				[...part.replace(/\[[^\]]*\]/g, "").matchAll(/\.([a-z-]+)/g)].every(([, name]) => node.classes.has(name))
			));

			const element = (classes, dataset, children = []) => {
				const node = {
					classes: new Set(classes),
					dataset: dataset,
					children: [],
					parentElement: null,
					textContent: "",
					classList: {remove: name => node.classes.delete(name)},
					remove() {
						if(this.parentElement !== null) {
							this.parentElement.children.splice(this.parentElement.children.indexOf(this), 1);
							this.parentElement = null;
						}
					},
					find(selector) {
						return this.children.flatMap(child => [...(matches(child, selector) ? [child] : []), ...child.find(selector)]);
					},
					qsa(selector, callback) {
						this.find(selector).forEach(callback);
					},
					qs(selector, callback) {
						const found = this.find(selector)[0] ?? null;
						if(found !== null) {
							callback(found);
						}
						return found;
					},
					closest(selector) {
						return matches(this, selector) ? this : (this.parentElement?.closest(selector) ?? null);
					}
				};
				children.forEach(child => {
					child.parentElement = node;
					node.children.push(child);
				});
				return node;
			};

			const results = {};

			for(const [name, {customerWallet, balance, network, payments}] of Object.entries(input.cases)) {

				const tile = element(["hide"], {marketDeviceAction: "wallet", method: "5"});
				const line = element(["hide"], {marketDeviceWalletBalance: "", marketDeviceLabel: "Cagnotte à {value}", marketDeviceNegative: "Cagnotte débitrice de {value}"});
				const list = element(["dropdown-list"], {}, [
					element([], {}, [
						element(["hide"], {marketDeviceWalletReason: "offline"}),
						element(["hide"], {marketDeviceWalletReason: "settled"}),
						tile
					]),
					line
				]);
				const wrapper = element([], {}, [list]);

				Wallet.balances.clear();
				if(balance !== null) {
					Wallet.balances.set(9, balance);
				}
				Send.network = network;

				Sale.drawWalletTiles(wrapper, {id: 9, sealed: false, customerWallet: customerWallet, total: 1200, items: [{}], payments: payments}, payments.map(payment => payment.method));

				results[name] = {
					tile: (tile.parentElement === null) ? null : !tile.classes.has("hide"),
					reasons: wrapper.find("[data-market-device-wallet-reason]").map(node => node.dataset.marketDeviceWalletReason),
					line: (line.parentElement === null) ? null : [line.classes.has("hide"), line.textContent]
				};

			}

			emit(results);
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'solde positif' => ['customerWallet' => TRUE, 'balance' => 1000, 'network' => 'online', 'payments' => []],
			'solde nul' => ['customerWallet' => TRUE, 'balance' => 0, 'network' => 'online', 'payments' => []],
			'solde débiteur' => ['customerWallet' => TRUE, 'balance' => -400, 'network' => 'online', 'payments' => []],
			'solde inconnu hors réseau' => ['customerWallet' => TRUE, 'balance' => NULL, 'network' => 'offline', 'payments' => []],
			'rien à régler' => ['customerWallet' => TRUE, 'balance' => 1000, 'network' => 'online', 'payments' => [['method' => 3, 'amount' => 1200]]],
			'client sans cagnotte' => ['customerWallet' => FALSE, 'balance' => NULL, 'network' => 'online', 'payments' => []],
		]]);

		$this->assertEquals(['tile' => TRUE, 'reasons' => [], 'line' => [FALSE, 'Cagnotte à 10.00']], $result['solde positif']);
		$this->assertEquals(['tile' => TRUE, 'reasons' => [], 'line' => [FALSE, 'Cagnotte à 0.00']], $result['solde nul']);
		$this->assertEquals(['tile' => TRUE, 'reasons' => [], 'line' => [FALSE, 'Cagnotte débitrice de 4.00']], $result['solde débiteur'], 'le solde débiteur s écrit sans signe');
		$this->assertEquals(['tile' => NULL, 'reasons' => ['offline'], 'line' => NULL], $result['solde inconnu hors réseau'], 'la case grisée ne laisse pas de solde sous les cases');
		$this->assertEquals(['tile' => NULL, 'reasons' => ['settled'], 'line' => NULL], $result['rien à régler']);
		$this->assertEquals(['tile' => NULL, 'reasons' => [], 'line' => NULL], $result['client sans cagnotte']);

	}

	/**
	 * La relecture qui suit le panneau du bureau et la lecture de l'ouverture ou du retour du réseau tiennent le même
	 * verrou : la relecture attend la lecture en vol, et une lecture demandée pendant la relecture la reprend. Aucune ne
	 * lève, et la vente n'est plus à relire.
	 */
	public function testWalletRefreshWaitsForTheReadingInFlight(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;
			const locked = new Set();
			let fetches = 0;
			let answer = 8;

			// Le verrou d Ajax.Query, propre au nœud et à la portée de lockAs(), qui lève avant toute promesse
			Send.query = node => ({
				scope: "",
				status: null,
				lockAs: function(scope) { this.scope = scope; return this; },
				method: function() { return this; },
				url: function() { return this; },
				fetch: function() {
					const lock = node.lock + this.scope;
					if(locked.has(lock)) {
						throw "LOCK_FAILED";
					}
					locked.add(lock);
					fetches++;
					const value = answer;
					return sleep(5).then(() => {
						locked.delete(lock);
						return {customerWallet: value};
					});
				}
			});

			const container = {lock: "sale"};
			const contextPage = {market: 7};
			const draft = {id: 9, revision: 1, total: 1200, customer: 12, customerWallet: true, items: [{}], payments: [{method: 5, amount: 1200}]};

			Sale.screen = {wallet: 5, methods: [1, 5], card: {method: null, readers: []}};
			Sale.redrawSale = () => Promise.resolve();
			Wallet.write = () => Promise.resolve();
			Wallet.balances.clear();
			Wallet.stale.add(9);
			Send.network = "online";

			let thrown = null;

			try {

				// La lecture de l ouverture est en vol quand le panneau se ferme
				const first = Wallet.read(contextPage, container, draft);
				answer = 20;
				const refreshed = Wallet.refresh(contextPage, container, draft);

				// Le retour du réseau relit pendant la relecture
				const during = Wallet.read(contextPage, container, draft);

				Promise.all([first, refreshed, during]).then(([balanceFirst, , balanceDuring]) => emit({
					thrown: thrown,
					fetches: fetches,
					balanceFirst: balanceFirst,
					balanceDuring: balanceDuring,
					balance: Wallet.balances.get(9),
					low: (Wallet.getShown(draft) !== null),
					stale: Wallet.stale.has(9),
					reading: Wallet.reading.size
				}));

			} catch(error) {
				emit({thrown: String(error)});
			}
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals([
			'thrown' => NULL,
			'fetches' => 2,
			'balanceFirst' => 800,
			'balanceDuring' => 2000,
			'balance' => 2000,
			'low' => FALSE,
			'stale' => FALSE,
			'reading' => 0
		], $result);

	}

	/**
	 * La vente payée ou partagée ouverte à côté de l'écran resté monté (lot vente-payee). Sous elle, le rechargement de la
	 * page entière, ou de la vente reçue en haut des couches, se prend sur place, alors qu'un panneau ouvert au-dessus
	 * d'elle se recharge seul. Deux lignes cliquées avant la première réponse se lisent l'une après l'autre, et la
	 * dernière demandée reste montrée. Une vente reçue encore hors de l'historique se quitte sans retour arrière, et la
	 * vente de l'appareil qu'elle cache n'est pas montrée.
	 */
	public function testReceivedSaleBesideTheScreen(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const results = {};

			const panel = {id: "panel"};
			const node = () => ({dataset: {}, classList: {add() {}, remove() {}}, isConnected: true, remove() { this.isConnected = false; }});
			let received = null;
			let layers = [];
			const journal = [];

			context.Lime = {History: {
				getElementsOfLayers: () => layers,
				pushLayer: (element, onPop, url) => { layers.push(element); journal.push("push:" + url); },
				popLayer: element => { layers = layers.filter(layer => layer !== element); journal.push("pop"); }
			}};
			context.history = {state: null, replaceState: (state, title, url) => journal.push("replace:" + url)};

			Sale.getScreen = () => ({});
			Sale.getReceived = () => received;
			Sale.getContainer = () => null;
			Sale.select = () => null;
			Sale.selectTop = () => null;
			Sale.writeAddress = () => journal.push("address");

			const reload = layer => Device.acceptAbsorbReload("/selling/sale:doSendTicket", [["ajaxReload", "/caisse/7/vente/12", layer, false, ""]]);

			received = node();
			layers = [received];
			results.page = reload(false);
			results.receivedOnTop = reload(true);
			layers = [received, panel];
			results.panelOnTop = reload(true);
			results.pageUnderPanel = reload(false);
			results.navigation = Device.acceptAbsorbReload("/selling/sale:doSendTicket", [["ajaxNavigation", "/caisse/7/vente/12", false]]);

			received = null;
			Sale.view = null;
			results.withoutReceived = reload(true);

			// La première ligne répond après la seconde
			layers = [];
			const reads = [];
			Sale.createReceived = () => received = node();
			Sale.readReceived = (target, url) => {
				reads.push("start:" + url);
				return new Promise(resolve => setTimeout(() => {
					reads.push("end:" + url);
					resolve(true);
				}, (url === "/a") ? 20 : 1));
			};

			const link = (url, path) => ({dataset: {marketDeviceReceived: url}, pathname: path, href: path});

			(async () => {

				await Promise.all([Sale.showReceived(link("/a", "/caisse/7/vente/1")), Sale.showReceived(link("/b", "/caisse/7/vente/2"))]);

				results.reads = reads;
				results.path = received.dataset.path;
				results.layers = layers.length;
				results.journal = journal.splice(0);

				received.dataset.path = "/caisse/7/vente/2";
				Sale.current = {draft: 3};
				results.shownUnderReceived = Sale.isShown("draft", 3, null);

				// Hors de l historique, la vente reçue se quitte sur place
				layers = [];
				Sale.leaveReceived = target => { journal.push("leave"); received = null; };
				await Sale.closeReceived();
				results.closed = journal.splice(0);
				results.receivedAfter = received;

				emit(results);

			})();
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertTrue($result['page'], 'la page entière se relit sur place');
		$this->assertTrue($result['receivedOnTop'], 'la vente reçue en haut des couches aussi');
		$this->assertFalse($result['panelOnTop'], 'un panneau au-dessus se recharge seul');
		$this->assertTrue($result['pageUnderPanel'], 'la page entière sous un panneau se relit sur place');
		$this->assertFalse($result['navigation'], 'une navigation n est pas un rechargement');
		$this->assertFalse($result['withoutReceived'], 'sans vente reçue ni vente ouverte, la page se recharge');

		$this->assertEquals(['start:/a', 'end:/a', 'start:/b', 'end:/b'], $result['reads'], 'les deux lectures l une après l autre');
		$this->assertEquals('/caisse/7/vente/2', $result['path'], 'la dernière ligne cliquée reste montrée');
		$this->assertEquals(1, $result['layers'], 'une seule couche');
		$this->assertEquals(['push:/caisse/7/vente/1', 'replace:/caisse/7/vente/2'], $result['journal'], 'la seconde prend la place de la première sur la même entrée');

		$this->assertFalse($result['shownUnderReceived'], 'la vente de l appareil cachée n est pas montrée');
		$this->assertEquals(['leave'], $result['closed'], 'sans retour arrière');
		$this->assertEquals(NULL, $result['receivedAfter']);

	}

	/**
	 * Le transfert dans le menu d'une vente (planche R18, E1) : un poste seul sur le marché ne le propose pas, ni grisé ni
	 * sans réseau, puisqu'il n'a personne à qui transférer. Avec un autre poste ouvert, il reparaît, grisé sous sa raison
	 * ou proposé.
	 */
	public function testTransferHiddenWhenAlone(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Share = context.SellingMarketDeviceShare;
			const states = {};

			for(const [name, {targets, network, charge, payments}] of Object.entries(input.cases)) {
				Share.targets = targets;
				Send.network = network;
				Sale.drafts = [];
				states[name] = Sale.getTransferState({id: 1, charge: (charge === null) ? null : {state: charge}, payments: payments});
			}

			emit(states);
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'seul en ligne' => ['targets' => 0, 'network' => 'online', 'charge' => NULL, 'payments' => []],
			'seul sans réseau' => ['targets' => 0, 'network' => 'offline', 'charge' => NULL, 'payments' => []],
			'seul, carte sur le TPE' => ['targets' => 0, 'network' => 'online', 'charge' => 'sent', 'payments' => []],
			'un autre poste en ligne' => ['targets' => 1, 'network' => 'online', 'charge' => NULL, 'payments' => []],
			'un autre poste sans réseau' => ['targets' => 1, 'network' => 'offline', 'charge' => NULL, 'payments' => []],
			'un autre poste, carte sur le TPE' => ['targets' => 1, 'network' => 'online', 'charge' => 'sent', 'payments' => []],
		]]);

		$this->assertEquals([
			'seul en ligne' => NULL,
			'seul sans réseau' => NULL,
			'seul, carte sur le TPE' => NULL,
			'un autre poste en ligne' => 'transfer',
			'un autre poste sans réseau' => 'transfer-offline',
			'un autre poste, carte sur le TPE' => 'transfer-charging',
		], $result);

	}

	/**
	 * Glaçon de la tablette du 19/11 : un vendeur restait à « Postes 1 » quand un autre poste s'ouvrait, jusqu'à un
	 * rechargement. Le partage relit le nombre de postes quand celui des autres postes change, et seulement alors : le
	 * premier partage trouve celui que la page a rendu, et un partage qui ne change rien ne coûte aucune requête.
	 */
	public function testShareRefreshesThePostesWhenAnotherPosteChanges(): void {

		$result = $this->evaluate('
			const Share = context.SellingMarketDeviceShare;
			const journal = [];

			context.document.querySelectorAll = () => [];
			context.document.querySelector = () => null;
			Device.refreshCancel = () => journal.push("refresh");

			const receive = async targets => {
				await Share.receive({market: 2}, {shared: [], targets: targets, targetsHtml: "", transferred: [], received: [], others: []});
				journal.push(targets);
			};

			receive(1)
				.then(() => receive(1))
				.then(() => receive(2))
				.then(() => receive(0))
				.then(() => emit(journal));
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals([1, 1, 'refresh', 2, 'refresh', 0], $result);

	}

	/**
	 * Lot G2l, glaçon g2ij : un poste ne voyait ni la vente qu'un autre envoyait ni son avoir avant un rechargement, la
	 * liste ne se relisant que sur les ventes en cours partagées. Le partage et la relecture d'un écran sans poste rendent
	 * aussi l'état des ventes du marché, que la caisse compare à celui de sa liste : elle se relit quand il diffère, et
	 * seulement alors. Une liste qui n'en porte pas, ou un onglet d'avant le lot qui n'en diffuse pas, ne relit rien.
	 */
	public function testShareRefreshesTheListWhenTheSalesChange(): void {

		$result = $this->evaluate('
			const Share = context.SellingMarketDeviceShare;
			const results = {};
			let shown = null;
			let refreshed = 0;

			context.document.querySelectorAll = () => [];
			context.document.querySelector = selector => (selector === "[data-market-device-sales]" && shown !== null) ? {dataset: {marketDeviceSales: shown}} : null;
			context.SellingMarketDeviceSale.refreshList = () => {
				refreshed++;
				return Promise.resolve();
			};

			const json = sales => ({shared: [], targets: 0, targetsHtml: "", transferred: [], received: [], others: [], ...((sales === undefined) ? {} : {sales: sales})});

			const play = async () => {

				for(const [name, [list, sales]] of Object.entries(input.cases)) {

					shown = list;
					refreshed = 0;

					await Share.receive({market: 2}, json(sales ?? undefined));
					Share.compare({market: 2}, [], sales ?? undefined);

					results[name] = refreshed;

				}

				emit(results);

			};

			play();
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'inchangées' => ['3-41-2026-11-20 03:40:00', '3-41-2026-11-20 03:40:00'],
			'une vente de plus' => ['3-41-2026-11-20 03:40:00', '4-42-2026-11-20 03:40:00'],
			'une vente annulée' => ['3-41-2026-11-20 03:40:00', '3-41-2026-11-20 03:41:02'],
			'liste sans état' => [NULL, '4-42-2026-11-20 03:40:00'],
			'réponse sans état' => ['3-41-2026-11-20 03:40:00', NULL],
		]]);

		$this->assertEquals(0, $result['inchangées'], 'rien ne se relit');
		$this->assertEquals(2, $result['une vente de plus'], 'le partage puis la relecture d\'un écran sans poste relisent la liste');
		$this->assertEquals(2, $result['une vente annulée'], 'un statut changé de même');
		$this->assertEquals(0, $result['liste sans état'], 'une liste rendue sans poste ne compare pas');
		$this->assertEquals(0, $result['réponse sans état'], 'un onglet d\'avant le lot ne fait rien relire');

	}

	/**
	 * Lot R13b, reprise de la relecture : la session perdue se dit sur la marque, avec ou sans l'offre. La lecture du
	 * service ne l'affiche plus en bandeau, et la marque est alors le seul signal d'un poste qui encaisse sans réseau.
	 */
	public function testMarkSaysTheSessionLostWithOrWithoutTheOffer(): void {

		$result = $this->evaluate('
			const shown = {};

			Device.showClose = () => null;
			Device.showChargingReason = () => null;
			Send.network = "online";
			Send.disconnected = true;

			for(const offer of [false, true]) {

				const nodes = ["open", "disconnected", "login"].map(value => {
					const node = {dataset: {marketDeviceState: value}, hidden: null};
					node.classList = {toggle: (name, force) => node.hidden = force};
					return node;
				});

				Device.getMark = () => ({
					dataset: offer ? {offline: ""} : {},
					qsa: (selector, callback) => (selector === "[data-market-device-state]") ? nodes.forEach(callback) : null
				});

				Device.paintMark({entry: copy(state.entry), sales: [], drafts: []});

				shown[offer ? "offer" : "noOffer"] = nodes.filter(node => node.hidden === false).map(node => node.dataset.marketDeviceState);

			}

			emit(shown);
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(['disconnected'], $result['noOffer'], 'sans l\'offre');
		$this->assertEquals(['disconnected'], $result['offer'], 'avec l\'offre, la marque reste le signal de la session perdue');

	}

	protected function getNotPaidScenario(string $scenario): string {

		return '
			const contextPage = {structure: 1, market: 2, user: 3};
			const screen = input.screen;
			const Draft = context.SellingMarketDeviceDraft;

			let draft = Draft.apply(Draft.create(contextPage, 7, "2026-10-20 10:00:00"), {action: "step", parent: 11, delta: 1}, screen).draft;

			if(input.customer) {
				draft = Draft.apply(draft, {action: "customer", customer: 12, customerName: "Martine Dupont", discount: 10, grid: {11: {unitPrice: 2.2, unitPriceInitial: null, steps: [], volumes: []}}}, screen).draft;
			}

			state.draft = draft;
			let answer = null;

			Store.readDraft = (entry, id) => sleep(1).then(() => (state.draft === null || state.draft.id !== id) ? null : copy(state.draft));
			Store.deleteDraft = (entry, id, revision) => sleep(1).then(() => {
				state.journal.push("delete:" + revision);
				if(state.draft !== null && state.draft.revision === revision) {
					state.draft = null;
					return true;
				}
				return false;
			});
			Store.draw = (entry, expected, sale) => sleep(1).then(() => {
				state.journal.push("draw:" + sale.sequence);
				state.entry.sequence = sale.sequence;
				state.sales.push(sale);
				state.draft = null;
				return true;
			});

			// La clé d envoi gardée avec la vente, comme le fait SellingMarketDeviceStore.keepNotPaidKey()
			const keys = [];

			Store.keepNotPaidKey = (entry, id, revision, key) => sleep(1).then(() => {
				if(state.draft === null || state.draft.id !== id || state.draft.revision !== revision) {
					return null;
				}
				if((state.draft.notPaid ?? null) !== null && state.draft.notPaid.revision === revision) {
					return state.draft.notPaid.key;
				}
				state.draft = {...state.draft, notPaid: {key: key, revision: revision}};
				return key;
			});

			context.Ajax.Query = class {
				constructor(node) {
					this.node = node ?? null;
					this.status = null;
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
					if(this.address === "/selling/marketDevice:doSendNotPaid") {
						state.journal.push("notPaid:" + (this.node === null ? "sans nœud" : this.node.name) + ":" + Object.keys(JSON.parse(this.posted.sale)).join(","));
						keys.push(JSON.parse(this.posted.sale).notPaidKey);
						return answer(this);
					}
					state.journal.push("send:" + JSON.parse(this.posted.sale).marketSequence);
					return sleep(1).then(() => ({verdict: "setAside", disconnected: false}));
				}
			};

			const node = {name: "vente"};

			'.$scenario;

	}

	/**
	 * E1 et E2 de la sécurité : seule une réponse qui nomme la vente créée l'efface, à la révision envoyée. Un refus
	 * lisible ou brut la garde, ce dernier sous `Sale::canNotSell`. Le différé ne tire aucun numéro et ne touche pas à
	 * la file (E3). Une vente sans client ne part pas.
	 */
	public function testNotPaidOutcomes(): void {

		$scenario = $this->getNotPaidScenario('
			const answers = {
				sent: query => sleep(1).then(() => ({sale: 42})),
				refused: query => sleep(1).then(() => ({})),
				raw: query => sleep(1).then(() => {
					query.status = 403;
					return Promise.reject("");
				}),
				html: query => sleep(1).then(() => {
					query.status = 200;
					return Promise.reject("<html>");
				})
			};

			answer = answers[input.answer];

			Device.notPaid(contextPage, node, 7, draft.revision, screen).then(({result}) => emit({
				result: result,
				draft: state.draft === null ? null : state.draft.revision,
				sequence: state.entry.sequence,
				chain: [state.entry.chainHash, state.entry.cryptoKey],
				sales: state.sales.length,
				journal: state.journal
			}));
		');

		$input = ['entry' => $this->getEntry(), 'sales' => [], 'screen' => $this->getScreen(), 'customer' => TRUE];
		$body = 'notPaid:vente:key,customer,discountPercent,discountValue,round,items,total,createdAt,notPaidKey';

		$sent = $this->evaluate($scenario, ['answer' => 'sent'] + $input);

		$this->assertEquals('sent', $sent['result']);
		$this->assertEquals(NULL, $sent['draft'], 'la vente enregistrée quitte l\'appareil');
		$this->assertEquals([$body, 'delete:1'], $sent['journal'], 'le corps du différé, posté depuis la vente, puis l\'effacement à la révision envoyée');
		$this->assertEquals([1, 0], [$sent['sequence'], $sent['sales']], 'aucun numéro tiré, la file intacte');
		$this->assertEquals(['h1', 'clé'], $sent['chain'], 'la chaîne et la clé du poste ne bougent pas (E3)');

		$refused = $this->evaluate($scenario, ['answer' => 'refused'] + $input);

		$this->assertEquals('refused', $refused['result']);
		$this->assertEquals(1, $refused['draft'], 'la vente refusée reste telle quelle');
		$this->assertEquals([$body], $refused['journal']);
		$this->assertEquals(['h1', 'clé'], $refused['chain']);

		$raw = $this->evaluate($scenario, ['answer' => 'raw'] + $input);

		$this->assertEquals(['refused' => 'Sale::canNotSell'], $raw['result'], 'un 4xx brut montre un message que l\'écran sait montrer');
		$this->assertEquals(1, $raw['draft']);

		$html = $this->evaluate($scenario, ['answer' => 'html'] + $input);

		$this->assertEquals('lost', $html['result'], 'une page qui n\'est pas du json ne dit rien de la vente');
		$this->assertEquals(1, $html['draft']);
		$this->assertEquals([1, 0], [$html['sequence'], $html['sales']]);
		$this->assertEquals(['h1', 'clé'], $html['chain']);

		$anonymous = $this->evaluate($scenario, ['answer' => 'sent', 'customer' => FALSE] + $input);

		$this->assertEquals(['refused' => 'Sale::market.customer'], $anonymous['result'], 'une vente sans client ne part pas');
		$this->assertEquals([], $anonymous['journal'], 'aucune requête');

	}

	/**
	 * Lot notpaid-cle : le différé part sous une clé d'envoi de 32 caractères hexadécimaux. « Renvoyer » après un envoi
	 * resté sans réponse repart sous la même clé, que le serveur reconnait ; la vente changée entre-temps en tire une
	 * autre, la même clé sous un autre contenu étant refusée. Une vente changée pendant que la clé s'écrit ne part pas.
	 */
	public function testNotPaidResendsUnderTheSameKey(): void {

		$scenario = $this->getNotPaidScenario('
			answer = query => sleep(1).then(() => {
				query.status = 0;
				return Promise.reject("");
			});

			const play = async () => {

				const first = await Device.notPaid(contextPage, node, 7, 1, screen);
				const second = await Device.notPaid(contextPage, node, 7, 1, screen);

				state.draft = {...state.draft, revision: 2};

				const third = await Device.notPaid(contextPage, node, 7, 2, screen);

				// Un autre onglet change la vente entre la lecture et l écriture de la clé
				const keep = Store.keepNotPaidKey;
				Store.keepNotPaidKey = (entry, id, revision, key) => {
					state.draft = {...state.draft, revision: 3};
					return keep(entry, id, revision, key);
				};

				const fourth = await Device.notPaid(contextPage, node, 7, 2, screen);

				emit({results: [first.result, second.result, third.result, fourth.result], keys: keys});

			};

			play();
		');

		$result = $this->evaluate($scenario, ['entry' => $this->getEntry(), 'sales' => [], 'screen' => $this->getScreen(), 'customer' => TRUE]);

		$this->assertEquals(['lost', 'lost', 'lost', 'changed'], $result['results']);
		$this->assertEquals(3, count($result['keys']), 'la vente changée pendant l\'écriture de la clé ne part pas');
		$this->assertEquals(1, preg_match('/^[0-9a-f]{32}$/', $result['keys'][0]), 'la forme que le serveur accepte : '.$result['keys'][0]);
		$this->assertEquals($result['keys'][0], $result['keys'][1], 'le renvoi repart sous la clé du premier envoi');
		$this->assertTrue($result['keys'][2] !== $result['keys'][0], 'la vente changée tire une autre clé');
		$this->assertEquals(1, preg_match('/^[0-9a-f]{32}$/', $result['keys'][2]));

	}

	/**
	 * E1 de la sécurité et point 3 de l'architecte : sans réponse dans le délai, la vente reste, et la réponse
	 * tardive dit seule ce qu'elle est devenue. Enregistrée, elle s'efface à la révision envoyée ; changée entre-temps
	 * par un autre onglet, elle reste. Après un envoi resté sans réponse, « Encaisser autrement » tire le numéro qui
	 * suit le dernier, sans en réutiliser aucun (E3).
	 */
	public function testNotPaidWithoutAnswer(): void {

		$scenario = $this->getNotPaidScenario('
			answer = query => sleep(400).then(() => ({sale: 42}));

			const play = async () => {

				const {result, response} = await Device.notPaid(contextPage, node, 7, draft.revision, screen);
				const afterTimeout = {result: result, draft: state.draft === null ? null : state.draft.revision, sequence: state.entry.sequence, chain: [state.entry.chainHash, state.entry.cryptoKey]};

				if(input.changed) {
					state.draft = {...state.draft, revision: state.draft.revision + 1};
				}

				const late = await response;
				const afterLate = {late: late, draft: state.draft === null ? null : state.draft.revision, chain: [state.entry.chainHash, state.entry.cryptoKey]};

				let paid = null;

				if(input.payOtherwise) {
					paid = await Device.pay(contextPage, 7, state.draft.revision, screen);
					await sleep(50);
				}

				emit({
					afterTimeout: afterTimeout,
					afterLate: afterLate,
					paid: paid,
					sequence: state.entry.sequence,
					journal: state.journal,
					draft: state.draft,
					queued: JSON.stringify(state.sales)
				});

			};

			play();
		');

		$input = ['entry' => $this->getEntry(), 'sales' => [], 'screen' => $this->getScreen(), 'customer' => TRUE];
		$body = 'notPaid:vente:key,customer,discountPercent,discountValue,round,items,total,createdAt,notPaidKey';

		$late = $this->evaluate($scenario, ['changed' => FALSE, 'payOtherwise' => FALSE] + $input);

		$this->assertEquals(['result' => 'lost', 'draft' => 1, 'sequence' => 1, 'chain' => ['h1', 'clé']], $late['afterTimeout'], 'sans réponse, la vente reste, et ni le numéro, ni la chaîne, ni la clé du poste n\'avancent (E3)');
		$this->assertEquals(['late' => 'sent', 'draft' => NULL, 'chain' => ['h1', 'clé']], $late['afterLate'], 'la réponse tardive efface la vente envoyée, sans toucher à la chaîne ni à la clé');
		$this->assertEquals([$body, 'delete:1'], $late['journal']);

		$changed = $this->evaluate($scenario, ['changed' => TRUE, 'payOtherwise' => FALSE] + $input);

		$this->assertEquals(['late' => 'sent', 'draft' => 2, 'chain' => ['h1', 'clé']], $changed['afterLate'], 'une vente changée depuis l\'envoi reste');

		$paid = $this->evaluate($scenario, ['changed' => TRUE, 'payOtherwise' => TRUE] + $input);

		$this->assertEquals('queued', $paid['paid'], 'la vente s\'encaisse autrement');
		$this->assertEquals(2, $paid['sequence'], 'elle prend le numéro qui suit le dernier tiré');
		$this->assertEquals([$body, 'delete:1', 'draw:2', 'send:2'], $paid['journal'], 'un seul numéro tiré, aucun par le différé');
		$this->assertEquals(NULL, $paid['draft'], 'la vente payée quitte l\'appareil, avec la grille qu\'elle gardait');
		$this->assertFalse(str_contains($paid['queued'], 'grid'), 'la vente en file ne porte rien de la grille');
		$this->assertTrue(str_contains($paid['queued'], '"unitPrice":22000'), 'la vente en file porte le prix que la grille a donné à la ligne');

	}

	/**
	 * Lot caisse-sans-remontage : un panneau du bureau ouvert depuis le client d'une vente et enregistré répond par le
	 * rechargement de la page (`ReloadAction`). Pour les trois actions de la liste, écran de la caisse monté sur une
	 * vente, la caisse le prend à son compte : panneaux fermés, client relu, message de l'action rendu, et aucune
	 * demande de page. Toute autre réponse, toute autre action, ou une page sans l'écran, se recharge comme sans la
	 * caisse.
	 */
	public function testReloadAbsorbedByTheScreen(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const Wallet = context.SellingMarketDeviceWallet;
			const journal = [];
			const results = {};

			context.URL = URL;
			context.location = {href: "http://caisse.test/caisse/2/?draft=9"};
			context.Lime = {
				Dropdown: {purge: () => { journal.push("menus"); return Promise.resolve(); }},
				Panel: {purge: () => journal.push("panneaux")},
				History: {purgeLayers: () => { journal.push("couches"); return Promise.resolve(); }}
			};

			// Le panneau du bureau ouvert, qui recharge la page à sa fermeture
			const panel = {dataset: {close: "reload"}};
			context.qsa = (selector, each) => (selector === ".panel") ? each(panel) : null;

			// La classe du cadriciel, dont la caisse ne surcharge que la réponse qui porte un rechargement pris sur place
			class Parent {
				requestedWith = "query";
				context = null;
				isWaiter = false;
				renderOk(json) { journal.push("page"); return Promise.resolve(false); }
			}

			context.Ajax = {
				Instruction: class {
					constructor(json, requestedWith, context) { this.json = json; }
					render() {
						journal.push("instructions:" + this.json.__instructions + (this.json.__redirect === undefined ? "" : " avec redirection"));
						return false;
					}
				}
			};

			const Query = Device.getAnswerless(Parent);

			Sale.refreshList = () => { journal.push("colonne"); return Promise.resolve(); };
			Wallet.setStale = view => journal.push("à relire:" + view.id);
			Wallet.refreshShown = () => { journal.push("relecture"); return sleep(2).then(() => journal.push("solde relu")); };

			(async () => {

				for(const [name, {url, redirects, screen, view}] of Object.entries(input.cases)) {

					Sale.getScreen = () => screen ? {} : null;
					Sale.view = view ? {id: 9} : null;

					const query = new Query();
					query.fetchUrl = url;
					await query.renderOk(redirects === null ? {__instructions: "message"} : {__instructions: "message", __redirect: redirects});

					await sleep(5);

					results[name] = journal.splice(0).concat(panel.dataset.close === undefined ? ["panneau sans rechargement"] : []);
					panel.dataset.close = "reload";

				}

				emit(results);

			})();
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'fiche du client' => ['url' => '/selling/customer:doUpdate', 'redirects' => [['ajaxReload', NULL, FALSE, TRUE, '']], 'screen' => TRUE, 'view' => TRUE],
			'crédit' => ['url' => 'http://caisse.test/payment/wallet:doCreate', 'redirects' => [['ajaxReload', NULL, FALSE, TRUE, 'payment\\Wallet::created']], 'screen' => TRUE, 'view' => TRUE],
			'activation' => ['url' => '/payment/wallet:doEnable?x=1', 'redirects' => [['ajaxReload', NULL, FALSE, TRUE, 'payment\\Wallet::enabled']], 'screen' => TRUE, 'view' => TRUE],
			'action hors liste' => ['url' => '/selling/customer:doUpdateStatus', 'redirects' => [['ajaxReload', NULL, FALSE, TRUE, '']], 'screen' => TRUE, 'view' => TRUE],
			'page sans écran' => ['url' => '/payment/wallet:doCreate', 'redirects' => [['ajaxReload', NULL, FALSE, TRUE, '']], 'screen' => FALSE, 'view' => TRUE],
			'écran sans vente' => ['url' => '/payment/wallet:doCreate', 'redirects' => [['ajaxReload', NULL, FALSE, TRUE, '']], 'screen' => TRUE, 'view' => FALSE],
			'rechargement de couche' => ['url' => '/payment/wallet:doCreate', 'redirects' => [['ajaxReload', NULL, TRUE, FALSE, '']], 'screen' => TRUE, 'view' => TRUE],
			'navigation' => ['url' => '/payment/wallet:doCreate', 'redirects' => [['ajaxNavigation', '/client/12', FALSE]], 'screen' => TRUE, 'view' => TRUE],
			'http' => ['url' => '/payment/wallet:doCreate', 'redirects' => [['http', '/client/12', NULL, NULL]], 'screen' => TRUE, 'view' => TRUE],
			'deux redirections' => ['url' => '/payment/wallet:doCreate', 'redirects' => [['ajaxReload', NULL, FALSE, TRUE, ''], ['ajaxReload', NULL, FALSE, TRUE, '']], 'screen' => TRUE, 'view' => TRUE],
			'sans redirection' => ['url' => '/payment/wallet:doCreate', 'redirects' => NULL, 'screen' => TRUE, 'view' => TRUE],
		]]);

		// Le message de l'action ne se rend qu'une fois le solde relu
		$absorbed = ['à relire:9', 'menus', 'panneaux', 'couches', 'relecture', 'solde relu', 'instructions:message', 'panneau sans rechargement'];

		$this->assertEquals(['à relire:9', 'menus', 'panneaux', 'couches', 'colonne', 'relecture', 'solde relu', 'instructions:message', 'panneau sans rechargement'], $result['fiche du client'], 'la fiche enregistrée ne redemande pas la page : la vente est à relire, tout se ferme, le client et la colonne se relisent, le message se rend');
		$this->assertEquals($absorbed, $result['crédit'], 'une adresse complète se lit par son chemin');
		$this->assertEquals($absorbed, $result['activation'], 'les arguments de l\'adresse ne comptent pas');

		foreach(['action hors liste', 'page sans écran', 'écran sans vente', 'rechargement de couche', 'navigation', 'http', 'deux redirections', 'sans redirection'] as $name) {
			$this->assertEquals(['page'], $result[$name], $name.' : la réponse suit le cadriciel');
		}

	}

	/**
	 * Un panneau du bureau fermé sans enregistrer rechargeait la page, donc remontait la caisse (`close: 'reload'`,
	 * mesuré dans Chrome le 2026-11-13 sur « Créditer la cagnotte »). Peint sur l'écran de la caisse pour une des
	 * actions prises sur place, il ne recharge plus. Tout autre panneau garde sa fermeture.
	 */
	public function testBureauPanelOfAnAbsorbedActionDoesNotReload(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;
			const results = {};

			context.URL = URL;
			context.location = {href: "http://caisse.test/caisse/2/?draft=9"};

			Object.entries(input.cases).forEach(([name, {close, forms, screen, view}]) => {

				Sale.getScreen = () => screen ? {} : null;
				Sale.view = view ? {id: 9} : null;

				const panel = {
					dataset: {close: close},
					querySelectorAll: () => forms.map(form => ({dataset: {ajaxForm: form}}))
				};

				Device.absorbPanelReload(panel);

				results[name] = panel.dataset.close ?? null;

			});

			emit(results);
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'crédit' => ['close' => 'reload', 'forms' => ['/payment/wallet:doCreate'], 'screen' => TRUE, 'view' => TRUE],
			'autre action' => ['close' => 'reload', 'forms' => ['/selling/customer:doUpdateStatus'], 'screen' => TRUE, 'view' => TRUE],
			'sans formulaire' => ['close' => 'reload', 'forms' => [], 'screen' => TRUE, 'view' => TRUE],
			'autre fermeture' => ['close' => 'passthrough', 'forms' => ['/payment/wallet:doEnable'], 'screen' => TRUE, 'view' => TRUE],
			'page sans écran' => ['close' => 'reload', 'forms' => ['/payment/wallet:doCreate'], 'screen' => FALSE, 'view' => TRUE],
			'écran sans vente' => ['close' => 'reload', 'forms' => ['/payment/wallet:doCreate'], 'screen' => TRUE, 'view' => FALSE],
		]]);

		$this->assertEquals(NULL, $result['crédit'], 'le panneau du crédit ne recharge plus la page à sa fermeture');
		$this->assertEquals('passthrough', $result['autre fermeture'], 'une autre fermeture ne se touche pas');

		foreach(['autre action', 'sans formulaire', 'page sans écran', 'écran sans vente'] as $name) {
			$this->assertEquals('reload', $result[$name], $name.' : le panneau recharge comme sans la caisse');
		}

	}

	/**
	 * La surcharge de la caisse repose sur des formes du cadriciel qu'elle ne possède pas : la réponse qu'elle intercepte,
	 * la forme d'un rechargement dans la réponse, et les couches de l'historique où elle inscrit ses panneaux. Ce test
	 * devient rouge si l'une d'elles bouge, avant que la caisse ne recharge ou ne se taise sans raison visible.
	 */
	public function testFrameworkContractOfTheAbsorbedReload(): void {

		$ajax = file_get_contents(LIME_DIRECTORY.'/framework/util/static/js/ajax.js');
		$lime = file_get_contents(LIME_DIRECTORY.'/framework/util/static/js/lime.js');
		$template = file_get_contents(LIME_DIRECTORY.'/framework/core/Template.php');

		$this->assertTrue(str_contains($ajax, "\trenderOk(json) {\n\n\t\treturn new Promise(resolve => {"), 'Ajax.Query::renderOk() reçoit la réponse entière et rend une promesse');
		$this->assertTrue(str_contains($ajax, 'const errors = new Ajax.Instruction(json, this.requestedWith, this.context).render();'), 'la réponse se rend par Ajax.Instruction, construite ainsi');
		$this->assertTrue(str_contains($ajax, "if(this.json.__redirect) {\n\t\t\tthis.renderRedirect(this.json.__instructions, this.json.__redirect);\n\t\t} else {\n\t\t\tthis.renderInstructions(this.json.__instructions);"), 'sans redirection, Ajax.Instruction ne rend que les instructions');
		$this->assertTrue(str_contains($ajax, '[mode, url, ...data] = redirect;') and str_contains($ajax, '[layer, purgeLayers, success] = data;'), 'un rechargement se lit mode, adresse, couche, purge, message');
		$this->assertTrue(str_contains($ajax, 'renderInstructions(__instructions)'), 'les instructions de l\'action se rendent à part');
		$this->assertTrue(str_contains($template, "['ajaxReload', NULL, FALSE, \$purgeLayers, \$success]"), 'ReloadAction écrit un rechargement de page sous cette forme');
		$this->assertTrue(str_contains($template, "['ajaxReload', NULL, TRUE, FALSE, \$success]"), 'et un rechargement de couche sous celle-ci');

		$this->assertTrue(str_contains($lime, "panel.dataset.close === 'reload' ||") and str_contains($lime, "panel.dispatchEvent(new CustomEvent('panelAfterPaint'));"), 'un panneau lit sa fermeture dans data-close et annonce qu\'il est peint');

		foreach(['static pushLayer(element, onPop, pushUrl, backReload) {', 'static popLayer(element) {', 'static getElementsOfLayers() {', 'static purgeLayers() {', 'static internalClose(panel, history = false) {', "case 'layer' :\n\t\t\t\tLime.History.popLayer(panel);", 'return Promise.all(Array.from(buttons, button => this.close(button)));', 'this.closing[button.id] ??= Promise.resolve(Lime.History.popLayer(button))'] as $form) {
			$this->assertTrue(str_contains($lime, $form), 'lime.js garde '.$form);
		}

	}

	/**
	 * Retour du 2026-11-13 sur le retour arrière : un panneau que la caisse rend sur l'appareil s'inscrit comme une
	 * couche de l'historique, une seule fois, à l'adresse de la caisse. Le retour arrière le ferme alors au lieu de
	 * quitter l'écran. Fermé par la caisse, il quitte l'historique, et ce qui suit attend qu'il l'ait quitté.
	 */
	public function testDevicePanelIsAHistoryLayer(): void {

		$result = $this->evaluate('
			const journal = [];
			const layers = [];
			const panel = {id: "panel-market-device-customer", dataset: {}};
			let open = [];

			context.location = {href: "/caisse/2/?draft=9"};
			context.qsa = () => open;
			context.Lime = {
				Panel: {
					render: () => panel,
					close: closed => journal.push("fermé:" + closed.id),
					internalClose: (closed, history) => journal.push("fermé par la couche:" + history)
				},
				History: {
					getElementsOfLayers: () => layers.map(layer => layer.element),
					pushLayer: (element, onPop, url, backReload) => layers.push({element, onPop, url, backReload}),
					popLayer: element => {
						journal.push("dépilé");
						return sleep(5).then(() => { layers.pop(); journal.push("historique revenu"); return true; });
					}
				}
			};

			(async () => {

				const rendered = Device.renderPanel({id: panel.id});
				Device.renderPanel({id: panel.id});

				const layer = {same: (rendered === panel), count: layers.length, context: panel.dataset.context, url: layers[0].url, backReload: layers[0].backReload};

				// Le retour arrière du navigateur
				layers[0].onPop(true);

				const results = {layer: layer, back: journal.splice(0)};

				open = [panel];
				await Device.closePanel().then(() => journal.push("suite"));
				results.closed = journal.splice(0);

				// Deux fermetures coup sur coup, le panneau encore ouvert tant que l historique n est pas revenu, puis un
				// panneau rendu dans la même fenêtre
				const other = {id: "panel-market-device-ticket", dataset: {}};
				layers.push({element: panel});
				const first = Device.closePanel().then(() => journal.push("suite 1"));
				const second = Device.closePanel().then(() => journal.push("suite 2"));
				context.Lime.Panel.render = () => other;
				Device.renderPanel({id: other.id});
				journal.push("couches pendant:" + layers.length);
				await Promise.all([first, second]);
				await sleep(1);
				journal.push("couches après:" + layers.map(layer => layer.element.id).join(","));
				results.twice = journal.splice(0);
				layers.splice(0);

				// Un panneau arrivé du serveur, que la caisse n a pas inscrit
				open = [{id: "panel-serveur", dataset: {}}];
				await Device.closePanel().then(() => journal.push("suite"));
				results.server = journal.splice(0);

				open = [];
				await Device.closePanel().then(() => journal.push("suite"));
				results.none = journal.splice(0);

				emit(results);

			})();
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(['same' => TRUE, 'count' => 1, 'context' => 'layer', 'url' => '/caisse/2/?draft=9', 'backReload' => NULL], $result['layer'], 'le panneau rendu deux fois ne fait qu\'une couche, à l\'adresse de la caisse, sans page à redemander');
		$this->assertEquals(['fermé par la couche:true'], $result['back'], 'le retour arrière ferme le panneau');
		$this->assertEquals(['dépilé', 'historique revenu', 'suite'], $result['closed'], 'la suite attend que le panneau ait quitté l\'historique');
		$this->assertEquals(['dépilé', 'couches pendant:1', 'historique revenu', 'suite 1', 'suite 2', 'couches après:panel-market-device-ticket'], $result['twice'], 'un second appel ne dépile rien et attend le premier, un panneau rendu entre-temps n\'entre dans l\'historique qu\'après');
		$this->assertEquals(['fermé:panel-serveur', 'suite'], $result['server'], 'un panneau du serveur se ferme comme sans la caisse');
		$this->assertEquals(['suite'], $result['none'], 'sans panneau, rien');

	}

	/**
	 * Signalé le 2026-11-20 : au téléphone, « Ajouter une remise » laissait le menu ouvert par-dessus la caisse. Le menu
	 * s'ouvre en plein écran et quitte l'historique par un retour arrière que le navigateur joue plus tard : le panneau
	 * de remise, ouvert dans le même clic, posait son entrée avant ce retour, que le retour emportait. Il attend
	 * désormais que le menu ait quitté l'historique.
	 */
	public function testDevicePanelWaitsForTheMenu(): void {

		$result = $this->evaluate('
			const journal = [];
			const layers = [];
			const panel = {id: "panel-market-device-discount", dataset: {}};

			context.location = {href: "/caisse/2/?draft=9"};
			context.Lime = {
				Panel: {render: () => panel},
				Dropdown: {
					purge: () => {
						journal.push("menu fermé");
						return sleep(5).then(() => journal.push("historique revenu"));
					}
				},
				History: {
					getElementsOfLayers: () => layers.map(layer => layer.element),
					pushLayer: element => {
						layers.push({element});
						journal.push("couche:" + element.id);
					}
				}
			};

			(async () => {

				Device.purgeDropdown();
				Device.renderPanel({id: panel.id});
				journal.push("couches pendant:" + layers.length);

				await sleep(10);

				const results = {menu: journal.splice(0), closing: Device.dropdownClosing};

				// Sans menu ouvert, le panneau suivant entre aussitôt que la fermeture vide est tenue
				context.Lime.Dropdown.purge = () => Promise.resolve();
				context.Lime.Panel.render = () => ({id: "panel-market-device-customer", dataset: {}});
				Device.purgeDropdown();
				Device.renderPanel({id: "panel-market-device-customer"});
				await sleep(1);
				results.empty = journal.splice(0);

				emit(results);

			})();
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals(['menu fermé', 'couches pendant:0', 'historique revenu', 'couche:panel-market-device-discount'], $result['menu'], 'le panneau entre dans l\'historique après le retour du menu');
		$this->assertEquals(NULL, $result['closing'], 'le retour joué, la caisse n\'attend plus rien');
		$this->assertEquals(['couche:panel-market-device-customer'], $result['empty'], 'sans menu ouvert, le panneau entre sans attendre de retour');

	}

	/**
	 * Relevé le 2026-12-07 : au retour sur la caisse depuis la fiche d'un abonnement, le solde de la cagnotte restait
	 * celui d'avant, quand une livraison marquée ou un crédit l'avait changé. Quitter la caisse rend chaque solde à
	 * relire, et le retour depuis le cache arrière du navigateur relit celui de la vente ouverte.
	 */
	public function testWalletRereadAfterLeaving(): void {

		$result = $this->evaluate('
			const Wallet = context.SellingMarketDeviceWallet;
			const read = [];

			Wallet.balances.set(11, 960);
			Wallet.balances.set(12, 500);
			Wallet.customerBalances.set(5, 960);

			Wallet.sleep();

			const slept = {stale: [...Wallet.stale].sort(), customers: Wallet.customerBalances.size};

			Wallet.refresh = (context, container, view) => { read.push("vente " + view.id); return Promise.resolve(); };
			Wallet.readCustomer = (context, container, view) => { read.push("client " + view.customer); return Promise.resolve(); };
			Device.getContext = () => ({market: 2});
			context.SellingMarketDeviceSale.getContainer = () => ({});

			(async () => {

				context.SellingMarketDeviceSale.view = {id: 11, customer: 5, sealed: false};
				await Wallet.wake();

				context.SellingMarketDeviceSale.view = {id: 13, customer: 6, sealed: true};
				await Wallet.wake();

				context.SellingMarketDeviceSale.view = {id: 14, customer: null, sealed: false};
				await Wallet.wake();

				emit({slept, read});

			})();
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals([11, 12], $result['slept']['stale'], 'chaque vente dont le solde était lu le relit à sa réouverture');
		$this->assertEquals(0, $result['slept']['customers'], 'le solde des clients se relit à l\'ouverture d\'une vente payée');
		$this->assertEquals(['vente 11', 'client 5', 'client 6'], $result['read'], 'le retour depuis le cache relit la vente ouverte, une vente payée par son client, rien sans client');

	}

	/**
	 * Signalé le 2026-12-07 : au chargement de la caisse, une vente en cours du poste figurait deux fois dans la liste
	 * jusqu'au rendu. La liste cache les lignes que le serveur rend pour ce poste d'après son id, que le premier dessin
	 * ne connaissait pas encore : il le prend de l'entrée qu'il dessine.
	 */
	public function testFirstPaintKnowsItsPoste(): void {

		$result = $this->evaluate('
			const seen = [];

			Device.id = null;
			Device.getMark = () => ({dataset: {}});
			Device.paintMark = () => null;
			context.SellingMarketDeviceSale.paintList = () => seen.push(Device.id);

			Device.paint({}, {entry: input.entry, sales: [], previous: [], drafts: []});
			Device.paint({}, {entry: null, sales: [], previous: [], drafts: []});
			Device.paint({}, {entry: {...input.entry, state: "taking"}, sales: [], previous: [], drafts: []});

			emit(seen);
		', ['entry' => $this->getEntry(), 'sales' => []]);

		$this->assertEquals([9, NULL, NULL], $result, 'le premier dessin de la liste connaît le poste de l\'appareil, et aucun sans poste tenu');

	}

	/**
	 * Retour du 2026-11-13, « ça scintille toujours un peu » : la colonne des ventes ne recrée plus ses lignes à chaque
	 * rendu. Une ligne déjà dessinée garde son nœud, une ligne changée se réécrit sur place, une ligne neuve ou
	 * retirée ne touche pas les autres, et l'ordre est celui d'un dessin sur une colonne vide.
	 */
	public function testListKeepsItsLines(): void {

		$result = $this->evaluate('
			const Sale = context.SellingMarketDeviceSale;

			context.money = value => value.toFixed(2);
			context.SellingMarketDeviceShare.flashing = new Set();
			context.SellingMarketDevice.id = 1;

			// Un DOM réduit à ce que la colonne lit et écrit
			let created = 0;
			let writes = 0;

			const element = (dataset = {}, children = []) => {

				const node = {
					serial: ++created,
					dataset: {...dataset},
					classes: new Set(),
					children: [],
					parentNode: null,
					text: "",
					get textContent() { return this.text; },
					set textContent(value) { writes++; this.text = value; },
					classList: {
						toggle: (name, force) => force ? node.classes.add(name) : node.classes.delete(name),
						add: name => node.classes.add(name),
						remove: name => node.classes.delete(name),
						contains: name => node.classes.has(name)
					},
					get nextElementSibling() {
						const siblings = this.parentNode?.children ?? [];
						return siblings[siblings.indexOf(this) + 1] ?? null;
					},
					remove() {
						if(this.parentNode !== null) {
							this.parentNode.children.splice(this.parentNode.children.indexOf(this), 1);
							this.parentNode = null;
						}
					},
					insertBefore(child, next) {
						child.remove();
						this.children.splice((next === null) ? this.children.length : this.children.indexOf(next), 0, child);
						child.parentNode = this;
					},
					find(test) {
						return this.children.flatMap(child => [...(test(child) ? [child] : []), ...child.find(test)]);
					},
					qsa(selector, callback = () => null) {
						const found = this.find(child => selector === "[data-market-device-sign]" && child.dataset.marketDeviceSign !== undefined);
						found.forEach(callback);
						return found;
					},
					qs(selector, callback = () => null) {
						const key = /data-market-device-text="([a-z]+)"/.exec(selector)?.[1] ?? null;
						const found = this.find(child => (key !== null) ? child.dataset.marketDeviceText === key : (selector === ".market-sales-item-new" && child.dataset.fresh !== undefined))[0] ?? null;
						if(found !== null) {
							callback(found);
						}
						return found;
					},
					cloneNode() {
						const copy = element(this.dataset);
						this.children.forEach(child => copy.insertBefore(child.cloneNode(), null));
						return copy;
					}
				};

				children.forEach(child => node.insertBefore(child, null));

				return node;

			};

			const line = element({}, [
				element({marketDeviceText: "label", marketDeviceLabel: "Vente de {time}", marketDeviceLabelCustomer: "{user} à {time}", marketDeviceLabelCorrection: "Avoir de {time}"}),
				element({marketDeviceText: "price"}),
				element({marketDeviceSign: "queued"}),
				element({marketDeviceSign: "charging"})
			]);

			const build = () => {

				const server = element({marketDeviceAt: "2026-11-13 10:00:00"});
				const fresh = element({fresh: ""});
				const lists = {
					draft: element({marketDeviceList: "draft"}, [fresh]),
					paid: element({marketDeviceList: "paid"}, [server])
				};
				const body = element({}, [lists.draft, lists.paid]);

				context.document = {
					querySelector: () => ({content: {firstElementChild: line}}),
					qsa: (selector, callback = () => null) => {
						const found = (selector === "[data-market-device-line]") ? body.find(node => node.dataset.marketDeviceLine !== undefined) :
							(selector === "[data-market-device-list]") ? [lists.draft, lists.paid] : [];
						found.forEach(callback);
						return found;
					},
					getElementById: () => null
				};

				return lists;

			};

			const read = lists => Object.fromEntries(Object.entries(lists).map(([name, list]) => [name, list.children.map(node => (node.dataset.marketDeviceLine === undefined) ? ((node.dataset.fresh !== undefined) ? "nouvelle" : "serveur") : [
				node.dataset.marketDeviceKey,
				node.qs("[data-market-device-text=\"label\"]").text,
				node.qs("[data-market-device-text=\"price\"]").text,
				Array.from(node.classes).sort().join(" "),
				node.qsa("[data-market-device-sign]").filter(sign => sign.classes.has("hide") === false).map(sign => sign.dataset.marketDeviceSign).join(" ")
			].join("|"))]));

			const serials = lists => Object.values(lists).flatMap(list => list.children.filter(node => node.dataset.marketDeviceLine !== undefined).map(node => node.dataset.marketDeviceKey + ":" + node.serial));

			const results = {};
			const contextPage = {market: 7};

			Sale.current = {draft: 2};
			Sale.getContainer = () => ({});

			const lists = build();

			for(const [name, lines] of Object.entries(input.steps)) {

				writes = 0;
				Sale.drawList(contextPage, lines);
				results[name] = {shown: read(lists), serials: serials(lists), writes: writes};

				// Le même dessin sur une colonne vide
				const empty = build();
				Sale.drawList(contextPage, lines);
				results[name].same = (JSON.stringify(read(empty)) === JSON.stringify(results[name].shown));

				// Les nœuds gardés restent ceux de la première colonne
				context.document.qsa = (selector, callback = () => null) => {
					const found = (selector === "[data-market-device-line]") ? [...lists.draft.children, ...lists.paid.children].filter(node => node.dataset.marketDeviceLine !== undefined) :
						(selector === "[data-market-device-list]") ? [lists.draft, lists.paid] : [];
					found.forEach(callback);
					return found;
				};

			}

			emit(results);
		', ['entry' => $this->getEntry(), 'sales' => [], 'steps' => [
			'premier dessin' => [
				['list' => 'draft', 'draft' => 1, 'id' => 1, 'key' => NULL, 'at' => '2026-11-13 10:05:00', 'customerName' => NULL, 'price' => 500, 'sign' => NULL],
				['list' => 'draft', 'draft' => 2, 'id' => 2, 'key' => NULL, 'at' => '2026-11-13 10:06:00', 'customerName' => 'Marc', 'price' => 1200, 'sign' => NULL],
			],
			'même dessin' => [
				['list' => 'draft', 'draft' => 1, 'id' => 1, 'key' => NULL, 'at' => '2026-11-13 10:05:00', 'customerName' => NULL, 'price' => 500, 'sign' => NULL],
				['list' => 'draft', 'draft' => 2, 'id' => 2, 'key' => NULL, 'at' => '2026-11-13 10:06:00', 'customerName' => 'Marc', 'price' => 1200, 'sign' => NULL],
			],
			'article ajouté' => [
				['list' => 'draft', 'draft' => 1, 'id' => 1, 'key' => NULL, 'at' => '2026-11-13 10:05:00', 'customerName' => NULL, 'price' => 500, 'sign' => NULL],
				['list' => 'draft', 'draft' => 2, 'id' => 2, 'key' => NULL, 'at' => '2026-11-13 10:06:00', 'customerName' => 'Marc', 'price' => 2400, 'sign' => 'charging'],
			],
			'vente neuve' => [
				['list' => 'draft', 'draft' => 1, 'id' => 1, 'key' => NULL, 'at' => '2026-11-13 10:05:00', 'customerName' => NULL, 'price' => 500, 'sign' => NULL],
				['list' => 'draft', 'draft' => 2, 'id' => 2, 'key' => NULL, 'at' => '2026-11-13 10:06:00', 'customerName' => 'Marc', 'price' => 2400, 'sign' => NULL],
				['list' => 'draft', 'draft' => 3, 'id' => 3, 'key' => NULL, 'at' => '2026-11-13 10:07:00', 'customerName' => NULL, 'price' => 0, 'sign' => NULL],
			],
			'vente payée' => [
				['list' => 'draft', 'draft' => 1, 'id' => 1, 'key' => NULL, 'at' => '2026-11-13 10:05:00', 'customerName' => NULL, 'price' => 500, 'sign' => NULL],
				['list' => 'paid', 'draft' => 2, 'id' => 2, 'key' => NULL, 'at' => '2026-11-13 10:06:00', 'customerName' => 'Marc', 'price' => 2400, 'sign' => 'queued'],
				['list' => 'draft', 'draft' => 3, 'id' => 3, 'key' => NULL, 'at' => '2026-11-13 10:07:00', 'customerName' => NULL, 'price' => 0, 'sign' => NULL],
			],
			'vente supprimée' => [
				['list' => 'paid', 'draft' => 2, 'id' => 2, 'key' => NULL, 'at' => '2026-11-13 10:06:00', 'customerName' => 'Marc', 'price' => 2400, 'sign' => 'queued'],
				['list' => 'draft', 'draft' => 3, 'id' => 3, 'key' => NULL, 'at' => '2026-11-13 10:07:00', 'customerName' => NULL, 'price' => 0, 'sign' => NULL],
			],
		]]);

		$first = $result['premier dessin'];

		$this->assertEquals(['draft' => ['2|Marc à 10:06:00|12.00|market-sales-item-draft selected|', '1|Vente de 10:05:00|5.00|market-sales-item-draft|', 'nouvelle'], 'paid' => ['serveur']], $first['shown'], 'les plus récentes d\'abord, avant « Nouvelle vente »');

		$same = $result['même dessin'];

		$this->assertEquals($first['serials'], $same['serials'], 'le même dessin garde les mêmes nœuds');
		$this->assertEquals(0, $same['writes'], 'et ne réécrit aucun texte');

		$added = $result['article ajouté'];

		$this->assertEquals($first['serials'], $added['serials'], 'un article ajouté garde les nœuds');
		$this->assertEquals(1, $added['writes'], 'seul le prix de la vente changée se réécrit');
		$this->assertEquals('2|Marc à 10:06:00|24.00|market-sales-item-draft selected|charging', $added['shown']['draft'][0], 'la ligne change de prix et de signe sur place');

		$new = $result['vente neuve'];

		$this->assertEquals(array_slice($new['serials'], 1), $first['serials'], 'une vente neuve arrive en tête sans toucher les autres');
		$this->assertEquals('', explode('|', $new['shown']['draft'][1])[4], 'le signe retiré se masque');

		$paid = $result['vente payée'];

		$this->assertEquals(['draft' => ['3|Vente de 10:07:00|0.00|market-sales-item-draft|', '1|Vente de 10:05:00|5.00|market-sales-item-draft|', 'nouvelle'], 'paid' => ['2|Marc à 10:06:00|24.00|market-sales-item-delivered selected|queued', 'serveur']], $paid['shown'], 'la vente payée change de liste et d\'état');
		$this->assertEquals(array_values(array_filter($new['serials'], fn(string $serial) => str_starts_with($serial, '2:'))), array_values(array_filter($paid['serials'], fn(string $serial) => str_starts_with($serial, '2:'))), 'avec le même nœud');

		$deleted = $result['vente supprimée'];

		$this->assertEquals(['draft' => ['3|Vente de 10:07:00|0.00|market-sales-item-draft|', 'nouvelle'], 'paid' => ['2|Marc à 10:06:00|24.00|market-sales-item-delivered selected|queued', 'serveur']], $deleted['shown'], 'la vente supprimée quitte la colonne');

		foreach($result as $name => $step) {
			$this->assertTrue($step['same'], $name.' : la colonne est celle d\'un dessin sur une colonne vide');
		}

	}

	/**
	 * Lot cloture-recuperer : une vente en cours qu'un autre appareil a prise pendant le silence du poste revient dans
	 * `transferred` et dans `taken`. L'appareil efface sa copie, modifiée ou non, et le dit au vendeur, une fois. Il ne
	 * dit rien d'une vente qu'il donnait lui-même (`transferring`), d'une vente enregistrée à la clôture, que `taken` ne
	 * nomme pas, ni d'une copie qu'il n'a plus.
	 */
	public function testShareSaysTheDraftsTakenElsewhere(): void {

		$result = $this->evaluate('
			const Share = context.SellingMarketDeviceShare;
			const results = {};

			context.document.querySelectorAll = () => [];
			context.document.querySelector = () => null;

			const play = async () => {

				for(const [name, {drafts, json}] of Object.entries(input.cases)) {

					const shown = [];
					let stored = copy(drafts);

					context.Lime = {Alert: {showStaticError: message => shown.push(message), showToast() {}}};

					Store.readDraft = (context, id) => Promise.resolve(copy(stored.find(draft => draft.id === id) ?? null));
					Store.deleteDraft = (context, id, revision) => {
						const before = stored.length;
						stored = stored.filter(draft => (draft.id === id && draft.revision === revision) === false);
						return Promise.resolve(stored.length < before);
					};

					const changed = await Share.receive({market: 2}, {shared: [], targets: 0, targetsHtml: "", received: [], others: [], takenMessage: "prises ailleurs", ...json});

					results[name] = {left: stored.map(draft => draft.id), shown: shown, changed: changed};

				}

				emit(results);

			};

			play();
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'prise pendant le silence' => [
				'drafts' => [['id' => 1, 'revision' => 4, 'transferring' => NULL], ['id' => 2, 'revision' => 1, 'transferring' => NULL]],
				'json' => ['transferred' => [1], 'taken' => [1]],
			],
			'deux ventes prises' => [
				'drafts' => [['id' => 1, 'revision' => 4, 'transferring' => NULL], ['id' => 2, 'revision' => 1, 'transferring' => NULL]],
				'json' => ['transferred' => [1, 2], 'taken' => [1, 2]],
			],
			'donnée par l\'appareil' => [
				'drafts' => [['id' => 1, 'revision' => 4, 'transferring' => ['target' => 5, 'ofSeller' => 'de Marc']], ['id' => 2, 'revision' => 1, 'transferring' => NULL]],
				'json' => ['transferred' => [1], 'taken' => [1]],
			],
			'enregistrée à la clôture' => [
				'drafts' => [['id' => 1, 'revision' => 4, 'transferring' => NULL], ['id' => 2, 'revision' => 1, 'transferring' => NULL]],
				'json' => ['transferred' => [1], 'taken' => []],
			],
			'réponse sans taken' => [
				'drafts' => [['id' => 1, 'revision' => 4, 'transferring' => NULL]],
				'json' => ['transferred' => [1]],
			],
			'copie déjà effacée' => [
				'drafts' => [['id' => 2, 'revision' => 1, 'transferring' => NULL]],
				'json' => ['transferred' => [1], 'taken' => [1]],
			],
		]]);

		$this->assertEquals(['left' => [2], 'shown' => ['prises ailleurs'], 'changed' => TRUE], $result['prise pendant le silence'], 'la copie s\'efface et le vendeur l\'apprend');
		$this->assertEquals(['left' => [], 'shown' => ['prises ailleurs'], 'changed' => TRUE], $result['deux ventes prises'], 'une seule phrase pour plusieurs ventes');
		$this->assertEquals(['left' => [2], 'shown' => [], 'changed' => TRUE], $result['donnée par l\'appareil'], 'une vente que l\'appareil donnait s\'efface sans rien dire');
		$this->assertEquals(['left' => [2], 'shown' => [], 'changed' => TRUE], $result['enregistrée à la clôture'], 'une vente enregistrée à la clôture n\'est pas partie ailleurs');
		$this->assertEquals(['left' => [], 'shown' => [], 'changed' => TRUE], $result['réponse sans taken'], 'une réponse d\'avant le lot efface sans rien dire');
		$this->assertEquals(['left' => [2], 'shown' => [], 'changed' => FALSE], $result['copie déjà effacée'], 'rien à effacer, rien à dire');

	}

	/**
	 * Lot cloture-recuperer : « Transférer sur cet appareil » poste la ligne et la révision que le bouton nomme, sous la
	 * clé du poste de l'appareil. Prise, la vente s'écrit comme une vente reçue, le partage part aussitôt, et elle
	 * s'ouvre. Un renvoi sans `received` retrouve la vente déjà livrée. Un refus ne fait rien de plus que la chaîne
	 * d'erreur, et sans réponse le geste dit qu'il attend le réseau. Un appareil dont le poste s'est fermé demande quand
	 * même, pour que le refus du serveur le lui dise.
	 */
	public function testPullReceivesTheSaleAndOpensIt(): void {

		$received = [
			'transfer' => 41, 'revision' => 3, 'createdAt' => '2026-12-03 10:05:00', 'customer' => NULL, 'customerName' => NULL, 'customerEmail' => FALSE,
			'total' => 600, 'discountPercent' => 0, 'discountValue' => 0, 'round' => FALSE, 'items' => [], 'payments' => [],
			'grid' => [['parent' => 8, 'price' => 100]],
			'message' => 'sur cet appareil',
		];

		$result = $this->evaluate('
			const Share = context.SellingMarketDeviceShare;
			const Sale = context.SellingMarketDeviceSale;
			const results = {};
			const button = {dataset: {marketDevicePull: "41", revision: "3", device: "5"}};
			const buttonClosing = {dataset: {marketDevicePull: "41", revision: "3", device: "5", closing: "1"}};

			const play = async () => {

				for(const [name, scene] of Object.entries(input.cases)) {

					const journal = [];
					let drafts = copy(scene.drafts);

					state.entry = scene.entry;

					context.Lime = {Alert: {showToast: toast => journal.push("pastille:" + toast.message), showStaticError: message => journal.push("erreur:" + message)}};

					context.Ajax = {
						Query: class {
							status = null;
							constructor(node) {
								journal.push("nœud:" + (node === button));
							}
							url(url) {
								this.address = url;
								return this;
							}
							body(body) {
								journal.push(this.address + " " + JSON.stringify(body));
								return this;
							}
							renderKo() {
								return Promise.resolve();
							}
							fetch() {
								this.status = scene.status;
								return sleep(1).then(() => (scene.answer === null) ? this.renderKo().then(() => Promise.reject()) : scene.answer);
							}
						}
					};

					Store.receiveDraft = (context, draft) => {
						if(drafts.some(stored => stored.transfer === draft.transfer)) {
							return Promise.resolve(false);
						}
						drafts.push(draft);
						journal.push("écrite:" + draft.transfer + ":" + Object.keys(draft.grid).join(",") + ":" + draft.transferring);
						return Promise.resolve(true);
					};
					Store.getDrafts = () => Promise.resolve(copy(drafts));

					Share.run = () => {
						journal.push("partage");
						return Promise.resolve();
					};

					Sale.getScreen = () => null;
					Sale.getToastIcon = () => "";
					Sale.showWhenReady = (context, target) => {
						journal.push("ouverte:" + (drafts.find(draft => draft.id === target.draft)?.transfer ?? "inconnue"));
						return Promise.resolve();
					};

					Device.render = () => {
						journal.push("rendu");
						return Promise.resolve();
					};
					Device.showNetwork = node => journal.push("réseau:" + (node === button));

					Send.network = "online";

					await Share.pull({structure: 1, market: 2, user: 3}, scene.closing ? buttonClosing : button);

					results[name] = {journal: journal, network: Send.network};

				}

				emit(results);

			};

			play();
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'prise' => ['entry' => $this->getEntry(), 'drafts' => [], 'status' => 200, 'answer' => ['pulled' => TRUE, 'received' => $received]],
			'renvoi' => ['entry' => $this->getEntry(), 'drafts' => [['id' => 77, 'transfer' => 41]], 'status' => 200, 'answer' => ['pulled' => TRUE, 'received' => NULL]],
			'renvoi, vente terminée' => ['entry' => $this->getEntry(), 'drafts' => [], 'status' => 200, 'answer' => ['pulled' => TRUE, 'received' => NULL]],
			'refus' => ['entry' => $this->getEntry(), 'drafts' => [], 'status' => 400, 'answer' => NULL],
			'depuis la clôture' => ['entry' => $this->getEntry(), 'drafts' => [], 'status' => 400, 'answer' => NULL, 'closing' => TRUE],
			'sans réponse' => ['entry' => $this->getEntry(), 'drafts' => [], 'status' => NULL, 'answer' => NULL],
			'poste fermé' => ['entry' => $this->getEntry(['state' => 'ended']), 'drafts' => [], 'status' => 400, 'answer' => NULL],
			'sans poste' => ['entry' => NULL, 'drafts' => [], 'status' => 400, 'answer' => NULL],
		]]);

		$post = '/selling/marketDevice:doPullDraft '.json_encode(['market' => 2, 'key' => self::KEY, 'draft' => 41, 'revision' => 3]);

		$this->assertEquals(['nœud:true', $post, 'écrite:41:8:null', 'pastille:sur cet appareil', 'partage', 'ouverte:41'], $result['prise']['journal'], 'la vente s\'écrit, se partage puis s\'ouvre');
		$this->assertEquals(['nœud:true', $post, 'partage', 'ouverte:41'], $result['renvoi']['journal'], 'la vente déjà livrée se retrouve par sa ligne');
		$this->assertEquals(['nœud:true', $post, 'partage', 'rendu'], $result['renvoi, vente terminée']['journal'], 'rien à ouvrir');
		$this->assertEquals(['journal' => ['nœud:true', $post], 'network' => 'online'], $result['refus'], 'un refus ne coupe pas le réseau');
		$this->assertEquals(['nœud:false', '/selling/marketDevice:doPullDraft '.json_encode(['market' => 2, 'key' => self::KEY, 'draft' => 41, 'revision' => 3, 'closing' => 1])], $result['depuis la clôture']['journal'], 'le bouton ouvert depuis la clôture le dit au serveur');
		$this->assertEquals(['journal' => ['nœud:true', $post, 'réseau:true'], 'network' => 'offline'], $result['sans réponse'], 'le geste attend le réseau');
		$this->assertEquals(['nœud:true', $post], $result['poste fermé']['journal'], 'un poste fermé demande, et le serveur refuse');
		$this->assertEquals(['nœud:true', '/selling/marketDevice:doPullDraft '.json_encode(['market' => 2, 'key' => '', 'draft' => 41, 'revision' => 3])], $result['sans poste']['journal'], 'un appareil sans poste aussi, sans clé');

	}

	/**
	 * Lot cloture-recuperer : le serveur rend « Transférer sur cet appareil » caché, sans savoir quel appareil lit. Le
	 * bouton se montre à l'appareil qui tient un poste ouvert autre que celui de la vente, et son clic est pris par la
	 * caisse avant les gestes de la vente ouverte.
	 */
	public function testPullButtonShowsForAnotherOpenPoste(): void {

		$result = $this->evaluate('
			const Share = context.SellingMarketDeviceShare;
			const Sale = context.SellingMarketDeviceSale;
			const results = {};

			const play = async () => {

				for(const [name, scene] of Object.entries(input.cases)) {

					const node = {hidden: "inchangé", dataset: {device: "5"}, classList: {toggle: (name, hidden) => node.hidden = hidden}};

					state.entry = scene.entry;
					Device.getContext = () => scene.context;

					Share.showPull(node);

					await sleep(10);

					results[name] = node.hidden;

				}

				const journal = [];
				const button = {dataset: {marketDevicePull: "41"}};

				Share.pull = (context, node) => {
					journal.push("pull:" + context.market + ":" + (node === button));
					return Promise.resolve();
				};

				const taken = Sale.click({
					target: {closest: selector => (selector === "[data-market-device-pull]") ? button : null},
					preventDefault: () => journal.push("prévenu"),
					stopImmediatePropagation: () => journal.push("arrêté")
				}, {structure: 1, market: 2, user: 3});

				emit({shown: results, taken: taken, journal: journal});

			};

			play();
		', ['entry' => $this->getEntry(), 'sales' => [], 'cases' => [
			'un autre poste ouvert' => ['entry' => $this->getEntry(['id' => 9]), 'context' => ['structure' => 1, 'market' => 2, 'user' => 3]],
			'le poste de la vente' => ['entry' => $this->getEntry(['id' => 5]), 'context' => ['structure' => 1, 'market' => 2, 'user' => 3]],
			'poste fermé' => ['entry' => $this->getEntry(['id' => 9, 'state' => 'ended']), 'context' => ['structure' => 1, 'market' => 2, 'user' => 3]],
			'session perdue' => ['entry' => $this->getEntry(['id' => 9, 'disconnected' => TRUE]), 'context' => ['structure' => 1, 'market' => 2, 'user' => 3]],
			'sans poste' => ['entry' => NULL, 'context' => ['structure' => 1, 'market' => 2, 'user' => 3]],
			'hors de la caisse' => ['entry' => $this->getEntry(['id' => 9]), 'context' => NULL],
		]]);

		$this->assertEquals([
			'un autre poste ouvert' => FALSE,
			'le poste de la vente' => TRUE,
			'poste fermé' => TRUE,
			'session perdue' => TRUE,
			'sans poste' => TRUE,
			'hors de la caisse' => 'inchangé',
		], $result['shown']);

		$this->assertTrue($result['taken'], 'le clic est celui de la caisse');
		$this->assertEquals(['prévenu', 'arrêté', 'pull:2:true'], $result['journal']);

	}

}
?>
