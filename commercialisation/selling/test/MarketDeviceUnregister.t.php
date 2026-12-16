<?php
namespace selling;

/**
 * La désinscription du service worker de la caisse sur les pages d'un compte hors drapeau (chantier caisse, lot L3d),
 * jouée sous node depuis `marketDeviceUnregister.js`, seul fichier que ces pages chargent, sur une base, des
 * inscriptions et un Cache Storage doublés.
 *
 * Ce qui est éprouvé : elle ne demande les inscriptions que si la base de la caisse existe et n'ouvre la base que
 * sur une inscription de `/caisse/` (S2.5) ; elle ne crée jamais la base ; elle vide toujours `contact`, qui
 * rouvrirait hors ligne la caisse du vendeur précédent sur un appareil partagé (K3) ; un appareil qui tient un poste
 * garde son service worker et son instantané ; sinon elle désinscrit, retire les caches de la caisse, vide aussi
 * `snapshot` et efface les ventes reçues qu'il servait à montrer, sans jamais toucher à la file (H5, H11).
 *
 * Lancement : dev/test package=selling file=MarketDeviceUnregister
 */
class MarketDeviceUnregisterTest extends \Test {

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceUnregister.js';

	// Une vente de chaque état que la file connait : seule la vente reçue part avec les écrans gardés
	const SALES = [
		['key' => 'k3', 'sequence' => 1, 'state' => 'queued'],
		['key' => 'k3', 'sequence' => 2, 'state' => 'sent', 'customerName' => 'Anatole Vernier', 'readerName' => 'TPE du stand'],
		['key' => 'k3', 'sequence' => 3, 'state' => 'sending'],
		['key' => 'k3', 'sequence' => 4, 'state' => 'refused'],
		['key' => 'k3', 'sequence' => 5, 'state' => 'setAside'],
	];

	const SETUP = '
		const input = JSON.parse(readFileSync(0, "utf8"));
		const origin = "http://www.dev.test";

		const state = {};

		const later = callback => setTimeout(callback, 0);

		const request = (result, onRun = () => null) => {
			const value = {result: result, onsuccess: null, onerror: null};
			later(() => { onRun(); value.onsuccess?.(); });
			return value;
		};

		const database = {
			transaction: (names, mode) => {
				const transaction = {oncomplete: null, onerror: null};
				transaction.objectStore = name => {
					if(state.case.stores.includes(name) === false) {
						throw new Error("NotFoundError " + name);
					}
					return {
						count: () => request(state.case.postes, () => state.journal.push("count:" + name)),
						clear: () => state.journal.push("clear:" + name),
						getAll: () => request(state.case.sales, () => state.journal.push("getAll:" + name)),
						delete: key => state.journal.push("delete:" + name + ":" + JSON.stringify(key)),
						put: value => state.journal.push("put:" + name + ":" + JSON.stringify(value))
					};
				};
				later(() => later(() => transaction.oncomplete?.()));
				return transaction;
			},
			close: () => state.journal.push("close")
		};

		Object.assign(context, {
			setTimeout: setTimeout,
			location: {origin: origin},
			window: {indexedDB: {}},
			indexedDB: {
				databases: () => Promise.resolve(state.case.database ? [{name: "selling-market-device"}] : []),
				open: (name, version) => {
					state.journal.push("open" + (version === undefined ? "" : ":" + version));
					const value = {result: null, error: null, onsuccess: null, onerror: null, onupgradeneeded: null};
					later(() => {
						if(state.case.database) {
							value.result = database;
							value.onsuccess?.();
						} else {
							value.transaction = {abort: () => {
								state.journal.push("abort");
								value.error = new Error("AbortError");
								later(() => value.onerror?.());
							}};
							value.onupgradeneeded?.({oldVersion: 0});
						}
					});
					return value;
				}
			},
			navigator: {
				serviceWorker: {
					getRegistrations: () => {
						state.journal.push("getRegistrations");
						return Promise.resolve(state.case.scopes.map(scope => ({
							scope: origin + scope,
							unregister: () => {
								state.journal.push("unregister:" + scope);
								return Promise.resolve(true);
							}
						})));
					}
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
	';

	public function testUnregistersOnlyWhatItMust(): void {

		$cases = [
			'aucune base' => ['database' => FALSE, 'scopes' => ['/caisse/'], 'postes' => 0, 'stores' => []],
			'base sans inscription de la caisse' => ['database' => TRUE, 'scopes' => ['/autre/'], 'postes' => 0, 'stores' => ['service', 'snapshot', 'contact', 'sale'], 'sales' => self::SALES],
			'poste tenu' => ['database' => TRUE, 'scopes' => ['/caisse/'], 'postes' => 1, 'stores' => ['service', 'snapshot', 'contact', 'sale'], 'sales' => self::SALES],
			'aucun poste' => ['database' => TRUE, 'scopes' => ['/autre/', '/caisse/'], 'postes' => 0, 'stores' => ['service', 'snapshot', 'contact', 'sale'], 'sales' => self::SALES],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
			const results = {};
			const play = async () => {
				for(const [name, testCase] of Object.entries(input.cases)) {
					state.case = testCase;
					state.journal = [];
					SellingMarketDeviceUnregister.run();
					await sleep(50);
					results[name] = state.journal;
				}
			};
			play().then(() => emit(results));
		', json_encode(['cases' => $cases], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceUnregister', setup: self::SETUP);

		$this->assertEquals([], $result['aucune base'], 'sans base, ni inscription demandée ni base ouverte');
		$this->assertEquals(['getRegistrations'], $result['base sans inscription de la caisse']);
		$this->assertEquals([
			'getRegistrations', 'open', 'count:service',
			'clear:contact',
			'getAll:sale', 'put:sale:{"key":"k3","sequence":2,"state":"sent","customerName":null,"readerNames":null}',
			'close'
		], $result['poste tenu'], 'un poste tenu garde le service worker, son instantané et sa file, pas le contact ni les noms de ses ventes reçues');
		$this->assertEquals([
			'getRegistrations', 'open', 'count:service',
			'unregister:/caisse/',
			'delete:selling-caisse-17',
			'clear:snapshot', 'clear:contact',
			'getAll:sale', 'delete:sale:["k3",2]',
			'close'
		], $result['aucun poste'], 'seule la caisse est désinscrite, avec ses ventes reçues, et la file reste');

	}

	/**
	 * Une vente reçue dont le ticket est entre les mains du client, et dont le serveur n'a pas pris l'acte, reste sur
	 * l'appareil désinscrit (lot L5b), sans le nom du client ni celui du TPE (lot R7), y compris sous la clé d'un poste
	 * précédent que plus aucune entrée ne désigne : la prochaine prise de son vendeur l'enverra. Un acte refusé pour de
	 * bon ne la retient plus. Un remplacement de mode de règlement qui n'est pas parti la retient de même (lot R19), et
	 * un ticket demandé par e-mail qui n'est pas parti aussi. Ce sont les règles de `SellingMarketDeviceQueue.isActWaiting()`
	 * et `reduceSent()`, que ce script recopie faute de charger la file, et le test confronte les deux sur les mêmes lignes.
	 */
	public function testWaitingActStaysReducedAfterTheUnregister(): void {

		// Une ligne écrite avant le lot R16b nomme son unique TPE par `readerName`, les suivantes chaque TPE par id d'envoi
		$names = ['customerName' => 'Anatole Vernier', 'readerName' => 'TPE du stand'];
		$namesByCheckout = ['customerName' => 'Anatole Vernier', 'readerNames' => [41 => 'TPE du stand', 42 => 'Comptoir']];

		$sales = [
			['key' => 'k3', 'sequence' => 1, 'state' => 'sent'] + $names,
			['key' => 'k3', 'sequence' => 2, 'state' => 'sent', 'ticketAt' => NULL, 'ticketSeal' => NULL, 'ticketSent' => FALSE] + $names,
			['key' => 'k3', 'sequence' => 3, 'state' => 'sent', 'ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE] + $names,
			['key' => 'k3', 'sequence' => 4, 'state' => 'sent', 'ticketAt' => 1000, 'ticketSeal' => NULL, 'ticketSent' => TRUE] + $names,
			['key' => 'k3', 'sequence' => 5, 'state' => 'setAside', 'ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE] + $names,
			['key' => 'k3', 'sequence' => 6, 'state' => 'sent', 'ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE, 'ticketRefused' => TRUE] + $names,
			['key' => 'k2', 'sequence' => 7, 'state' => 'sent', 'saleId' => 97, 'ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE] + $namesByCheckout,
			['key' => 'k3', 'sequence' => 8, 'state' => 'sent', 'ticketAt' => NULL, 'replaces' => [['from' => 12, 'to' => 3, 'replacedAt' => '2026-10-10 17:05:00', 'seal' => 'acte', 'sent' => FALSE, 'refused' => FALSE]]] + $names,
			['key' => 'k3', 'sequence' => 9, 'state' => 'sent', 'ticketAt' => NULL, 'replaces' => [['from' => 12, 'to' => 3, 'replacedAt' => '2026-10-10 17:05:00', 'seal' => 'acte', 'sent' => TRUE, 'refused' => FALSE]]] + $names,
			['key' => 'k3', 'sequence' => 10, 'state' => 'sent', 'ticketAt' => NULL, 'ticketEmail' => ['email' => 'zztest.ticket@example.org', 'customer' => FALSE, 'requestedAt' => 1000, 'sentAt' => NULL, 'refusedAt' => NULL, 'refused' => NULL]] + $names,
			['key' => 'k3', 'sequence' => 11, 'state' => 'sent', 'ticketAt' => NULL, 'ticketEmail' => ['email' => NULL, 'customer' => FALSE, 'requestedAt' => 1000, 'sentAt' => 2000, 'refusedAt' => NULL, 'refused' => NULL]] + $names,
		];

		$result = MarketCalculationLib::evaluateByNode('
			vm.runInContext(readFileSync('.json_encode(LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceQueue.js').', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			const Queue = context.SellingMarketDeviceQueue;
			state.case = {database: true, scopes: ["/caisse/"], postes: 0, stores: ["service", "snapshot", "contact", "sale"], sales: input.sales};
			state.journal = [];
			SellingMarketDeviceUnregister.run();
			setTimeout(() => emit({
				written: state.journal.filter(entry => entry.startsWith("delete:sale:") || entry.startsWith("put:sale:")),
				writtenByQueue: input.sales
					.filter(sale => sale.state === "sent")
					.map(sale => Queue.isActWaiting(sale) ?
						"put:sale:" + JSON.stringify(Queue.reduceSent(sale)) :
						"delete:sale:" + JSON.stringify([sale.key, sale.sequence]))
			}), 50);
		', json_encode(['sales' => $sales], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceUnregister', setup: self::SETUP);

		$this->assertEquals([
			'delete:sale:["k3",1]',
			'delete:sale:["k3",2]',
			'put:sale:'.json_encode(array_replace(array_diff_key($sales[2], ['readerName' => TRUE]), ['customerName' => NULL, 'readerNames' => NULL])),
			'delete:sale:["k3",4]',
			'delete:sale:["k3",6]',
			'put:sale:'.json_encode(array_replace($sales[6], ['customerName' => NULL, 'readerNames' => NULL])),
			'put:sale:'.json_encode(array_replace(array_diff_key($sales[7], ['readerName' => TRUE]), ['customerName' => NULL, 'readerNames' => NULL])),
			'delete:sale:["k3",9]',
			'put:sale:'.json_encode(array_replace(array_diff_key($sales[9], ['readerName' => TRUE]), ['customerName' => NULL, 'readerNames' => NULL])),
			'delete:sale:["k3",11]',
		], $result['written'], 'partent les ventes reçues sans acte, ou dont l\'acte est pris ou refusé ; celles dont un acte attend restent, sans les noms');
		$this->assertEquals($result['writtenByQueue'], $result['written'], 'les règles recopiées écrivent ce que la file écrit, sur les mêmes lignes');

	}

	/**
	 * Lot R13c : `run()` est le premier onrender des pages connectées hors de la caisse. Un IndexedDB coupé (`null`,
	 * Firefox qui le désactive) ou interdit (un accès qui lève, cookies bloqués) n'en fait sortir aucune exception, qui
	 * ferait tomber les onrender suivants de la page, et rien n'est demandé au navigateur.
	 */
	public function testUnusableIndexedDBThrowsNothing(): void {

		$result = MarketCalculationLib::evaluateByNode('
			const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
			const results = {};

			const play = async () => {

				for(const name of ["null", "accès qui lève"]) {

					state.case = {database: true, scopes: ["/caisse/"], postes: 0, stores: ["service", "snapshot", "contact", "sale"], sales: []};
					state.journal = [];

					if(name === "null") {
						context.window.indexedDB = null;
						context.indexedDB = null;
					} else {
						const forbidden = {get() { throw new Error("SecurityError"); }, configurable: true};
						Object.defineProperty(context.window, "indexedDB", forbidden);
						Object.defineProperty(context, "indexedDB", forbidden);
					}

					let thrown = null;

					try {
						SellingMarketDeviceUnregister.run();
					} catch(error) {
						thrown = error.message;
					}

					await sleep(50);

					results[name] = {thrown: thrown, journal: state.journal};

				}

			};

			play().then(() => emit(results));
		', '{}', module: self::MODULE, class: 'SellingMarketDeviceUnregister', setup: self::SETUP);

		foreach(['null', 'accès qui lève'] as $name) {
			$this->assertEquals(NULL, $result[$name]['thrown'], $name.' : aucune exception, les onrender suivants se jouent');
			$this->assertEquals([], $result[$name]['journal'], $name.' : rien n\'est demandé au navigateur');
		}

	}

	/**
	 * Sans `indexedDB.databases()`, l'inscription se cherche quand même ; une base absente qui s'ouvrirait alors n'est
	 * pas créée, la montée de version étant abandonnée.
	 */
	public function testNeverCreatesTheDatabase(): void {

		$result = MarketCalculationLib::evaluateByNode('
			state.case = {database: false, scopes: ["/caisse/"], postes: 0, stores: []};
			state.journal = [];
			context.indexedDB.databases = undefined;
			SellingMarketDeviceUnregister.run();
			setTimeout(() => emit(state.journal), 50);
		', '{}', module: self::MODULE, class: 'SellingMarketDeviceUnregister', setup: self::SETUP);

		$this->assertEquals(['getRegistrations', 'open', 'abort'], $result);

	}

}
?>
