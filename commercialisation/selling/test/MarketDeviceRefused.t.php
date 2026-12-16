<?php
namespace selling;

/**
 * La vente refusée que son vendeur met de côté depuis l'appareil (chantier caisse, lot L4b), jouée sous node sur le
 * vrai `marketDeviceSale.js`, la vraie file, le vrai envoi et le vrai `marketDeviceStore.js`, la base IndexedDB
 * doublée en mémoire et le serveur doublé par cas.
 *
 * Ce qui est éprouvé : le corps posté est celui de l'envoi refusé, sceau compris, sans rien resceller ni reconstruire
 * (M2 de la sécurité) ; sur le poste en cours, chaque verdict laisse la vente où l'écran l'attend, et un poste terminé
 * s'efface une fois sa dernière vente refusée partie (B1 du plan) ; sur un poste précédent, la vente part de
 * l'appareil, et seulement si elle est encore refusée ; les ventes refusées d'un poste précédent restent à leur
 * vendeur, sur leur structure et leur marché (M4) ; la vue et le blocage du rendu qui en découlent, et le panneau du
 * poste qui les nomme.
 *
 * Lancement : dev/test package=selling file=MarketDeviceRefused
 */
class MarketDeviceRefusedTest extends MarketDeviceNodeFixtureTest {

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceSale.js';
	const DEVICE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDevice.js';
	const QUEUE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceQueue.js';
	const SEND = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceSend.js';
	const STORE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceStore.js';
	const DRAFT = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceDraft.js';
	const SEAL = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceSeal.js';

	const KEY = '0f3b6d21-8c4a-4e7f-b9d2-5a1c3e7f9b08';
	const KEY_PREVIOUS = '7d2e4a90-1b3c-4f5e-8a6b-9c0d1e2f3a4b';

	protected function getContext(array $properties = []): array {
		return $properties + ['structure' => 1, 'market' => 2, 'user' => 3];
	}

	protected function getEntry(array $properties = []): array {
		return $properties + $this->getContext() + ['key' => self::KEY, 'state' => 'open', 'sequence' => 3, 'chainHash' => 'h3'];
	}

	/** Une vente de la file, dont le corps scellé porte un client, un article et un sceau qu'aucun calcul ne refait. */
	protected function getSale(int $sequence, array $properties = []): array {

		$key = $properties['key'] ?? self::KEY;

		return $properties + $this->getContext() + [
			'key' => $key,
			'sequence' => $sequence,
			'sale' => [
				'key' => $key,
				'marketSequence' => $sequence,
				'marketChainHash' => 'chaîne-'.$sequence,
				'marketSeal' => 'sceau-'.$sequence,
				'soldAt' => sprintf('2026-10-21 10:%02d:00', 10 * $sequence),
				'discountPercent' => NULL,
				'discountValue' => NULL,
				'round' => 0,
				'customer' => 12,
				'items' => [['product' => 5, 'number' => 2, 'unitPrice' => 150, 'price' => 300]],
				'payments' => [['method' => 1, 'amount' => 300]],
			],
			'customerName' => 'Martine Dupont',
			'state' => 'refused',
			'attempts' => 0,
			'retryAt' => 0,
			'disconnected' => FALSE,
			'saleId' => NULL,
			'refusedKept' => FALSE,
		];

	}

	/**
	 * Le scénario `$scenario` joué sur l'écran de la vente, la base de l'appareil posée depuis `$input` (`entries`,
	 * `sales`), et la réponse du serveur `$input['answer']` : un corps lisible, ou `{status}` pour une requête rejetée.
	 * Le scénario lit `database`, `journal` et `posted`.
	 */
	protected function evaluate(string $scenario, array $input): mixed {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
			const copy = value => (value === undefined) ? undefined : JSON.parse(JSON.stringify(value));
			const same = (value1, value2) => JSON.stringify(value1) === JSON.stringify(value2);
			const poste = record => [record.structure, record.market, record.user];

			const database = {service: input.entries ?? [], sale: input.sales ?? []};
			const journal = [];
			const posted = [];

			Object.assign(context, {
				setTimeout: setTimeout,
				clearTimeout: clearTimeout,
				document: {
					addEventListener() {},
					getElementById: id => (id === "market-device-sale") ? {qs: (selector, found) => found({selector: selector})} : null
				},
				navigator: {locks: {request: (name, options, callback) => Promise.resolve().then(() => (callback ?? options)({name: name}))}}
			});

			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
			vm.runInContext(readFileSync('.json_encode(self::SEND).', "utf8") + ";globalThis.SellingMarketDeviceSend = SellingMarketDeviceSend;", context);
			'.self::AJAX_TIMEOUT.'
			// Le délai que la page rend (readTimeout()), qui borne chaque requête
			context.SellingMarketDeviceSend.timeout = 1000;
			vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);
			vm.runInContext(readFileSync('.json_encode(self::DRAFT).', "utf8") + ";globalThis.SellingMarketDeviceDraft = SellingMarketDeviceDraft;", context);
			vm.runInContext(readFileSync('.json_encode(self::SEAL).', "utf8") + ";globalThis.SellingMarketDeviceSeal = SellingMarketDeviceSeal;", context);

			const Queue = context.SellingMarketDeviceQueue;
			const Store = context.SellingMarketDeviceStore;

			// Une requête IndexedDB doublée : son résultat arrive après le tour courant, et la transaction rend celui de
			// la requête que le rappel lui rend, comme la vraie
			const request = result => {
				const value = {result: result, onsuccess: null, isRequest: true};
				setTimeout(() => value.onsuccess?.(), 0);
				return value;
			};

			// Chaque index filtre sur ses propres champs, comme ceux que crée open() : une lecture par le mauvais index
			// rend d autres ventes
			const indexes = {
				key: (sale, value) => sale.key === value,
				user: (sale, value) => sale.user === value,
				poste: (sale, value) => same(poste(sale), value)
			};

			const stores = {
				service: {
					get: key => request(copy(database.service.find(entry => same(poste(entry), key)))),
					delete: key => database.service = database.service.filter(entry => same(poste(entry), key) === false)
				},
				draft: {
					// Ces scènes n ont aucune vente en cours, ni donc de carte qui attende sur le TPE
					index: () => ({getAllKeys: () => request([]), getAll: () => request([])}),
					delete() {}
				},
				snapshot: {
					delete() {}
				},
				sale: {
					get: ([key, sequence]) => request(copy(database.sale.find(sale => sale.key === key && sale.sequence === sequence))),
					put: sale => database.sale = database.sale.map(saleStored => (saleStored.key === sale.key && saleStored.sequence === sale.sequence) ? copy(sale) : saleStored),
					delete: ([key, sequence]) => database.sale = database.sale.filter(sale => sale.key !== key || sale.sequence !== sequence),
					index: name => ({getAll: value => request(copy(database.sale.filter(sale => indexes[name](sale, value))))})
				}
			};

			Store.run = (names, mode, callback) => {
				const value = callback(Object.fromEntries(names.map(name => [name, stores[name]])));
				return sleep(5).then(() => (value?.isRequest === true) ? value.result : value);
			};

			// Le rendu de la caisse doublé par ce que follow() en garde : la vue de la vente que l écran montre, et
			// l effacement du poste sans le bandeau des ventes en cours, que ces scènes n ont pas
			context.SellingMarketDevice = {
				erasePoste: (contextDevice, key) => context.SellingMarketDeviceStore.erasePoste(contextDevice, key).then(result => result.erased),
				render: contextDevice => {
					const Sale = context.SellingMarketDeviceSale;
					journal.push("render");
					return Sale.readSales(contextDevice, Sale.current.key).then(sales => {
						const sale = sales.find(sale => sale.sequence === Sale.current.sequence) ?? null;
						Sale.view = (sale === null) ? null : Sale.getSealedView(sale);
					});
				}
			};

			context.MainJuiciness = {flash: node => journal.push("flash:" + node.selector)};
			context.Lime = {Alert: {hideStaticErrors: () => journal.push("hideStaticErrors")}};

			context.Ajax = {
				Query: class {
					constructor() {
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
						posted.push({address: this.address, market: this.posted.market, sale: this.posted.sale});
						if(input.answer.status !== undefined) {
							this.status = input.answer.status;
							return sleep(1).then(() => Promise.reject(new Error("rejetée")));
						}
						return sleep(1).then(() => input.answer);
					}
				}
			};
		';

		return MarketCalculationLib::evaluateByNode('
			const Sale = SellingMarketDeviceSale;

			'.$scenario.'
		', json_encode($input, JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceSale', setup: $setup);

	}

	/** « Mettre de côté » sur la vente `$sequence` de la clé `$key` (null pour le poste en cours), puis la base. */
	protected function setAside(int $sequence, ?string $key, array $input): array {

		return $this->evaluate('
			Sale.current = {sequence: input.sequence, key: input.key};
			Sale.view = null;
			Sale.setAsideRefused(input.context, {})
				.then(() => emit({entries: database.service, sales: database.sale, journal: journal, posted: posted}));
		', $input + ['context' => $this->getContext(), 'sequence' => $sequence, 'key' => $key]);

	}

	protected function find(array $sales, string $key, int $sequence): ?array {

		foreach($sales as $sale) {
			if($sale['key'] === $key and $sale['sequence'] === $sequence) {
				return $sale;
			}
		}

		return NULL;

	}

	/**
	 * M2 : la route reçoit le corps que la vente gardée porte depuis son scellement, champ pour champ et dans le même
	 * ordre, avec les ventes qui attendent derrière elle (`pending`, qui n'entre pas dans le sceau). Rien n'y est
	 * rescellé, recalculé ni retiré : le serveur rejuge le sceau d'origine.
	 */
	public function testPostedBodyIsTheRefusedSale(): void {

		$sales = [
			$this->getSale(1, ['state' => 'sent', 'saleId' => 90]),
			$this->getSale(2),
			$this->getSale(3, ['state' => 'queued']),
		];

		$result = $this->setAside(2, NULL, ['entries' => [$this->getEntry()], 'sales' => $sales, 'answer' => ['verdict' => 'keep']]);

		$this->assertEquals(1, count($result['posted']), 'un seul envoi');
		$this->assertEquals('/selling/marketDevice:doSetAsideRefused', $result['posted'][0]['address']);
		$this->assertEquals(2, $result['posted'][0]['market']);
		$this->assertEquals($sales[1]['sale'] + ['pending' => 1], json_decode($result['posted'][0]['sale'], TRUE), 'le corps scellé tel quel, et la vente qui attend derrière');

	}

	/**
	 * Le poste en cours : mise de côté, la vente reste sur l'appareil en `setAside`, que la liste montre jusqu'à
	 * l'effacement du poste ; reçue, elle devient une vente reçue sous son id ; refusée de nouveau, elle reste
	 * refusée et gardée, et son bloc se signale. Une vente gardée par le serveur, ou sans réponse, ne change pas.
	 */
	public function testSetAsideOnCurrentPoste(): void {

		$sales = [
			$this->getSale(1, ['state' => 'sent', 'saleId' => 90]),
			$this->getSale(2),
			$this->getSale(3, ['state' => 'queued']),
		];

		$refused = $sales[1];

		$cases = [
			'mise de côté' => [['verdict' => 'setAside'], array_replace($refused, ['state' => 'setAside']), FALSE],
			'reçue' => [['verdict' => 'received', 'sale' => 91], array_replace($refused, ['state' => 'sent', 'saleId' => 91]), FALSE],
			'refusée de nouveau' => [['verdict' => 'show'], array_replace($refused, ['refusedKept' => TRUE]), TRUE],
			'gardée' => [['verdict' => 'keep'], $refused, FALSE],
			'session perdue' => [['status' => 403], $refused, FALSE],
			'sans réponse' => [['status' => NULL], $refused, FALSE],
		];

		foreach($cases as $case => [$answer, $expected, $flash]) {

			$result = $this->setAside(2, NULL, ['entries' => [$this->getEntry()], 'sales' => $sales, 'answer' => $answer]);

			$this->assertEquals(3, count($result['sales']), $case.' : la vente reste sur l\'appareil');
			$this->assertEquals($expected, $this->find($result['sales'], self::KEY, 2), $case);
			$this->assertEquals($sales[2], $this->find($result['sales'], self::KEY, 3), $case.' : la vente qui attend ne bouge pas');
			$this->assertEquals(1, count($result['entries']), $case.' : le poste ouvert reste');
			$this->assertEquals($flash, in_array('flash:[data-market-device-show~="refused"]', $result['journal'], TRUE), $case.' : le bloc refusé se signale');

		}

	}

	/**
	 * B1 du plan : un poste terminé ne restait sur l'appareil que pour sa vente refusée. Elle partie, mise de côté ou
	 * reçue, il s'efface ; gardée ou refusée de nouveau, il reste.
	 */
	public function testEndedPosteErasesOnceItsRefusedSaleIsGone(): void {

		$cases = [
			'mise de côté' => [['verdict' => 'setAside'], TRUE],
			'reçue' => [['verdict' => 'received', 'sale' => 91], TRUE],
			'refusée de nouveau' => [['verdict' => 'show'], FALSE],
			'gardée' => [['verdict' => 'keep'], FALSE],
		];

		foreach($cases as $case => [$answer, $erased]) {

			$result = $this->setAside(2, NULL, ['entries' => [$this->getEntry(['state' => 'ended'])], 'sales' => [$this->getSale(2)], 'answer' => $answer]);

			$this->assertEquals($erased, ($result['entries'] === [] and $result['sales'] === []), $case);

		}

	}

	/**
	 * Un poste précédent : sa vente refusée, mise de côté ou reçue, quitte l'appareil, puisque plus aucune entrée ne
	 * désigne son poste ; refusée de nouveau, elle reste, gardée. Le poste en cours, ses ventes et un numéro qu'il
	 * porte aussi ne sont jamais touchés.
	 */
	public function testSetAsideOnPreviousPoste(): void {

		$sales = [
			$this->getSale(2, ['state' => 'queued']),
			$this->getSale(2, ['key' => self::KEY_PREVIOUS]),
			$this->getSale(3, ['key' => self::KEY_PREVIOUS, 'state' => 'sent', 'saleId' => 88]),
		];

		$cases = [
			'mise de côté' => [['verdict' => 'setAside'], NULL],
			'reçue' => [['verdict' => 'received', 'sale' => 91], NULL],
			'refusée de nouveau' => [['verdict' => 'show'], array_replace($sales[1], ['refusedKept' => TRUE])],
			'gardée' => [['verdict' => 'keep'], $sales[1]],
		];

		foreach($cases as $case => [$answer, $expected]) {

			$result = $this->setAside(2, self::KEY_PREVIOUS, ['entries' => [$this->getEntry()], 'sales' => $sales, 'answer' => $answer]);

			$this->assertEquals($sales[1]['sale'] + ['pending' => 0], json_decode($result['posted'][0]['sale'], TRUE), $case.' : le corps de la vente du poste précédent');
			$this->assertEquals($expected, $this->find($result['sales'], self::KEY_PREVIOUS, 2), $case);
			$this->assertEquals($sales[0], $this->find($result['sales'], self::KEY, 2), $case.' : le même numéro du poste en cours');
			$this->assertEquals($sales[2], $this->find($result['sales'], self::KEY_PREVIOUS, 3), $case.' : la vente reçue du poste précédent');
			$this->assertEquals(1, count($result['entries']), $case.' : le poste en cours reste');

		}

	}

	/**
	 * L'effacement d'une vente d'un poste précédent se rejuge dans sa transaction : une vente qui n'est plus refusée
	 * (un autre onglet l'a renvoyée et reçue entre la lecture et la réponse) reste.
	 */
	public function testDeleteRefusedErasesOnlyARefusedSale(): void {

		$result = $this->evaluate('
			Store.deleteRefused(input.context, input.key, 2)
				.then(() => Store.deleteRefused(input.context, input.key, 3))
				.then(() => emit(database.sale));
		', [
			'context' => $this->getContext(),
			'key' => self::KEY_PREVIOUS,
			'sales' => [
				$this->getSale(2, ['key' => self::KEY_PREVIOUS]),
				$this->getSale(3, ['key' => self::KEY_PREVIOUS, 'state' => 'sent', 'saleId' => 88]),
			],
			'answer' => [],
		]);

		$this->assertEquals([3], array_column($result, 'sequence'));

	}

	/**
	 * M4 : les ventes refusées d'un poste précédent sont celles de leur vendeur, sur la structure et le marché du
	 * poste, et jamais celles du poste en cours. Un vendeur qui partage l'appareil ne voit pas celles d'un autre, ni
	 * ne les ouvre en recopiant leur clé dans l'adresse.
	 */
	public function testRefusedByPosteBelongsToItsSeller(): void {

		$sales = [
			'précédente' => $this->getSale(2, ['key' => 'p']),
			'reçue' => $this->getSale(3, ['key' => 'p', 'state' => 'sent', 'saleId' => 88]),
			'en cours' => $this->getSale(4, ['key' => self::KEY]),
			'autre vendeur' => $this->getSale(5, ['key' => 'q', 'user' => 4]),
			'autre marché' => $this->getSale(6, ['key' => 'r', 'market' => 7]),
			'autre structure' => $this->getSale(7, ['key' => 's', 'structure' => 8]),
		];

		$result = $this->evaluate('
			const sequences = sales => sales.map(sale => sale.sequence).sort();
			Promise.all([
				Store.getRefusedByPoste(input.context, input.key),
				Store.getRefusedByPoste(input.context, null),
				Store.getRefusedByPoste({...input.context, user: 4}, null),
				Sale.readSales(input.context, "q"),
				Sale.readSales(input.context, "p")
			]).then(([previous, all, other, opened, own]) => emit({
				previous: sequences(previous),
				all: sequences(all),
				other: sequences(other),
				opened: sequences(opened),
				own: sequences(own)
			}));
		', ['context' => $this->getContext(), 'key' => self::KEY, 'entries' => [$this->getEntry()], 'sales' => array_values($sales), 'answer' => []]);

		$this->assertEquals([2], $result['previous'], 'le poste précédent de ce vendeur, sur ce marché');
		$this->assertEquals([2, 4], $result['all'], 'sans poste en cours, toutes ses ventes refusées');
		$this->assertEquals([5], $result['other'], 'l\'autre vendeur ne voit que les siennes');
		$this->assertEquals([], $result['opened'], 'la clé d\'un autre vendeur n\'ouvre rien');
		$this->assertEquals([2], $result['own'], 'sa propre clé ouvre sa vente');

	}

	/**
	 * La vue d'une vente payée : la vente mise de côté s'ouvre, en lecture seule, et dit qu'elle l'est ; la vente
	 * refusée dit si elle a été refusée aussi à la mise de côté. Le rendu du poste attend que le vendeur mette de côté
	 * tant qu'il le peut, puis seulement un administrateur. Un verdict qui ne change rien rend la même vente, que
	 * l'écran n'enregistre pas.
	 */
	public function testViewAndBlockFollowTheSale(): void {

		$result = $this->evaluate('
			const view = sale => {
				const value = Sale.getSealedView(sale);
				return (value === null) ? null : {sealed: value.sealed, refused: value.refused, refusedKept: value.refusedKept, setAside: value.setAside};
			};
			const blocked = states => Queue.getBlocked(states.map(([state, refusedKept]) => ({...input.sale, state: state, refusedKept: refusedKept})));
			emit({
				views: {
					setAside: view({...input.sale, state: "setAside"}),
					refused: view(input.sale),
					refusedKept: view({...input.sale, refusedKept: true}),
					lost: view({...input.sale, state: "lost"})
				},
				blocked: {
					none: blocked([["sent", false], ["setAside", false]]),
					refused: blocked([["refused", false]]),
					kept: blocked([["refused", true], ["setAside", false]]),
					mixed: blocked([["refused", true], ["refused", false]])
				},
				unchanged: ["keep", "reject"].map(verdict => Queue.settleSetAside(input.sale, verdict === "keep" ? {verdict: verdict, sale: null} : {status: null}) === input.sale)
			});
		', ['sale' => $this->getSale(2), 'answer' => []]);

		$this->assertEquals([
			'setAside' => ['sealed' => TRUE, 'refused' => FALSE, 'refusedKept' => FALSE, 'setAside' => TRUE],
			'refused' => ['sealed' => TRUE, 'refused' => TRUE, 'refusedKept' => FALSE, 'setAside' => FALSE],
			'refusedKept' => ['sealed' => TRUE, 'refused' => TRUE, 'refusedKept' => TRUE, 'setAside' => FALSE],
			'lost' => NULL,
		], $result['views']);

		$this->assertEquals(['none' => NULL, 'refused' => 'blocked', 'kept' => 'kept', 'mixed' => 'blocked'], $result['blocked']);
		$this->assertEquals([TRUE, TRUE], $result['unchanged'], 'gardée ou sans réponse, la même vente');

	}

	/**
	 * « Fermer le poste » sur la ligne de cet appareil dans les Réglages : seules des ventes gardées le retiennent, le
	 * serveur le ferme par `doDeclareReturned`, puis l'appareil relit son poste. Des ventes qui attendent leur envoi à
	 * côté des gardées partent d'abord, et le serveur ne ferme le poste que si elles sont toutes reçues. La séquence
	 * déclarée est celle que le serveur tient au geste, pas celle de la ligne, rendue avant les ventes reçues depuis :
	 * le double du serveur refuse toute autre séquence, comme `writeReturn()`. Un service déjà fermé ailleurs, ou
	 * absent, se relit comme à une reprise, sans rendu. Une file que le réseau retient, une vente refusée à son
	 * arrivée, une vente à mettre de côté, un service illisible, un poste déjà terminé ou rien du tout, et l'appareil
	 * le rend lui-même, comme avant. L'envoi de la file et chaque relecture du poste se font sous le verrou du poste.
	 */
	public function testSettingsCloseByServerWhenOnlyKeptSalesRemain(): void {

		$scenario = '
			const Device = SellingMarketDevice;

			Device.getContext = () => input.context;
			Device.close = () => journal.push("close");
			Device.synchronize = () => Promise.resolve(journal.push("synchronize"));
			Device.render = () => Promise.resolve(journal.push("render"));
			Device.readService = () => Promise.resolve((input.server === null) ? null : {
				service: input.server.absent ? null : {id: 66, status: input.server.status ?? "open", sequence: serverSequence},
				selling: true
			});

			// La ligne des Réglages a été rendue quand le serveur ne tenait que la première vente
			const link = {getAttribute: name => ({"post-id": "66", "post-sequence": "1", "post-origin": "settings"})[name], firstParent: () => null};

			Device.closeFromSettings(link).then(() => sleep(5)).then(() => emit(journal));
		';

		$kept = $this->getSale(2, ['refusedKept' => TRUE]);
		$queued = $this->getSale(3, ['state' => 'queued']);
		$sent = $this->getSale(3, ['state' => 'sent', 'saleId' => 91]);
		$closedByServer = ['unlock', 'post:/selling/marketDevice:doDeclareReturned:{"id":"66","sequence":3,"origin":"settings"}', 'lock', 'synchronize', 'unlock', 'render'];
		$synchronized = ['lock', 'unlock', 'lock', 'synchronize', 'unlock', 'render'];

		// `salesFlushed` et `sequenceFlushed` sont ce que la file laisse sur l'appareil et sur le serveur après son envoi,
		// absents quand elle ne part pas ; `server` à NULL est un service que l'appareil ne parvient pas à lire
		$cases = [
			'seulement des gardées, la ligne rendue avant la dernière vente' => [
				'sales' => [$this->getSale(1, ['state' => 'sent', 'saleId' => 90]), $kept, $this->getSale(3, ['state' => 'setAside'])],
				'server' => ['sequence' => 3],
				'expected' => ['lock', ...$closedByServer],
			],
			'une gardée, une en attente qui part' => [
				'sales' => [$kept, $queued],
				'salesFlushed' => [$kept, $sent],
				'server' => ['sequence' => 1, 'sequenceFlushed' => 3],
				'expected' => ['lock', 'wake', 'flush', ...$closedByServer],
			],
			'une gardée, une en cours d\'envoi qui part' => [
				'sales' => [$kept, $this->getSale(3, ['state' => 'sending'])],
				'salesFlushed' => [$kept, $sent],
				'server' => ['sequence' => 1, 'sequenceFlushed' => 3],
				'expected' => ['lock', 'wake', 'flush', ...$closedByServer],
			],
			'seulement des gardées, le service illisible' => [
				'sales' => [$kept],
				'server' => NULL,
				'expected' => ['lock', 'unlock', 'close'],
			],
			'seulement des gardées, le service déjà fermé ailleurs' => [
				'sales' => [$kept],
				'server' => ['sequence' => 1, 'status' => 'closed'],
				'expected' => $synchronized,
			],
			'seulement des gardées, le service absent' => [
				'sales' => [$kept],
				'server' => ['sequence' => 1, 'absent' => TRUE],
				'expected' => $synchronized,
			],
			'une gardée, une en attente que le réseau retient' => [
				'sales' => [$kept, $queued],
				'server' => ['sequence' => 1],
				'expected' => ['lock', 'wake', 'flush', 'unlock', 'close'],
			],
			'une gardée, une en attente refusée à son arrivée' => [
				'sales' => [$kept, $queued],
				'salesFlushed' => [$kept, $this->getSale(3)],
				'server' => ['sequence' => 1],
				'expected' => ['lock', 'wake', 'flush', 'unlock', 'close'],
			],
			'une gardée, une à mettre de côté' => [
				'sales' => [$kept, $this->getSale(3)],
				'server' => ['sequence' => 1],
				'expected' => ['lock', 'unlock', 'close'],
			],
			'rien ne retient le poste' => [
				'sales' => [$this->getSale(1, ['state' => 'sent', 'saleId' => 90])],
				'server' => ['sequence' => 1],
				'expected' => ['lock', 'unlock', 'close'],
			],
			'poste déjà terminé' => [
				'sales' => [$kept, $queued],
				'salesFlushed' => [$kept, $sent],
				'entry' => ['state' => 'ended'],
				'server' => ['sequence' => 1, 'sequenceFlushed' => 3],
				'expected' => ['lock', 'unlock', 'close'],
			],
			// Lot R5 : le poste fermé par le serveur effacerait la vente en cours, ni la file ni le service ne se lisent
			'seulement des gardées, une vente en cours à 4,50 €' => [
				'sales' => [$this->getSale(1, ['state' => 'sent', 'saleId' => 90]), $kept, $this->getSale(3, ['state' => 'setAside'])],
				'drafts' => [['id' => 7, 'total' => 450, 'charge' => NULL]],
				'server' => ['sequence' => 3],
				'expected' => ['lock', 'unlock'],
			],
		];

		foreach($cases as $case => $values) {

			$input = [
				'context' => $this->getContext(),
				'entries' => [$this->getEntry(($values['entry'] ?? []) + ['id' => 66])],
				'sales' => $values['sales'],
				'drafts' => $values['drafts'] ?? [],
				'salesFlushed' => $values['salesFlushed'] ?? NULL,
				'server' => $values['server'],
			];

			$result = MarketCalculationLib::evaluateByNode($scenario, json_encode($input, JSON_THROW_ON_ERROR), module: self::DEVICE, class: 'SellingMarketDevice', setup: '
				const input = JSON.parse(readFileSync(0, "utf8"));
				const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

				Object.assign(context, {
					setTimeout: setTimeout,
					clearTimeout: clearTimeout,
					window: {addEventListener() {}},
					document: {addEventListener() {}, getElementById: () => null, qsa() {}}
				});

				vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
				vm.runInContext(readFileSync('.json_encode(self::SEND).', "utf8") + ";globalThis.SellingMarketDeviceSend = SellingMarketDeviceSend;", context);
				'.self::AJAX_TIMEOUT.'
				// Le délai que la page rend (readTimeout()), qui borne chaque requête
				context.SellingMarketDeviceSend.timeout = 1000;
				vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);
				vm.runInContext(readFileSync('.json_encode(self::DRAFT).', "utf8") + ";globalThis.SellingMarketDeviceDraft = SellingMarketDeviceDraft;", context);

				// Le serveur doublé, qui porte la requête postée et la file envoyée dans le journal du scénario
				const journal = [];
				let sales = input.sales;
				let serverSequence = (input.server === null) ? null : input.server.sequence;

				Object.assign(context.SellingMarketDeviceStore, {
					read: () => Promise.resolve(input.entries[0]),
					getSales: () => Promise.resolve(sales),
					getDrafts: () => Promise.resolve(input.drafts),
					wake: () => Promise.resolve(journal.push("wake"))
				});

				context.SellingMarketDeviceSend.lockPoste = (contextPoste, callback) => Promise.resolve()
					.then(() => journal.push("lock"))
					.then(callback)
					.finally(() => journal.push("unlock"));
				context.SellingMarketDeviceSend.flush = () => {
					journal.push("flush");
					sales = input.salesFlushed ?? sales;
					serverSequence = input.server?.sequenceFlushed ?? serverSequence;
					return Promise.resolve(0);
				};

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
							if(this.posted.sequence !== serverSequence) {
								journal.push("refused:" + JSON.stringify(this.posted.sequence));
								return Promise.reject(new Error());
							}
							journal.push("post:" + this.address + ":" + JSON.stringify(this.posted));
							return Promise.resolve({});
						}
					}
				};
			');

			$this->assertEquals($values['expected'], $result, $case);

		}

	}

	/**
	 * Le panneau du poste nomme ses ventes refusées : le titre au singulier ou au pluriel, un lien par vente refusée, à
	 * son heure et à son montant, la phrase de la mise de côté tant qu'une vente peut l'être et celle des Réglages
	 * dès qu'une a été refusée aussi à la mise de côté, les deux ensemble quand les deux sortes se
	 * côtoient. Une vente mise de côté compte avec les ventes reçues, comme celles que le serveur met de côté seul.
	 */
	public function testPanelNamesTheRefusedSales(): void {

		$scenario = '
			const Device = SellingMarketDevice;

			Device.isSupported = () => true;
			Device.getContext = () => input.context;

			const element = (dataset = {}) => {
				const node = {dataset: dataset, hidden: false, textContent: ""};
				node.classList = {
					remove: () => node.hidden = false,
					toggle: (name, force) => node.hidden = force
				};
				return node;
			};

			const query = nodes => ({
				qs: (selector, found) => {
					const node = (nodes[selector] ?? [])[0] ?? null;
					if(node !== null && found) {
						found(node);
					}
					return node;
				},
				qsa: (selector, each) => (nodes[selector] ?? []).forEach(each)
			});

			const titles = [element({marketDeviceRefusedPlural: "one"}), element({marketDeviceRefusedPlural: "many"})];
			const count = element();
			const texts = ["one", "many", "mixed-one", "mixed-many"].map(text => element({marketDeviceRefusedText: text}));
			const kept = element();
			const links = Object.assign(element(), {children: [], replaceChildren: (...children) => links.children = children});
			const template = {content: {firstElementChild: {cloneNode: () => {
				const link = element({marketDeviceLabel: "Voir la vente de {time} ({amount})", marketDeviceLabelKept: "Voir la vente de {time} ({amount}), à refaire"});
				return {link: link, ...query({"[data-market-device-open]": [link]})};
			}}}};

			const node = Object.assign(element(), query({
				"[data-market-device-refused-plural]": titles,
				"[data-market-device-refused-count]": [count],
				"[data-market-device-refused-text]": texts,
				"[data-market-device-refused-kept]": [kept],
				"[data-market-device-refused-links]": [links],
				"template[data-market-device-refused-link]": [template]
			}));

			const received = element();
			node.parentElement = query({
				"dd[data-market-device-poste=\"received\"]": [received],
				"[data-market-device-poste=\"received\"]": [Object.assign(received, {tagName: "DD"})]
			});

			Device.showPoste(node);

			sleep(50).then(() => emit({
				block: node.hidden,
				title: titles.filter(title => title.hidden === false).map(title => title.dataset.marketDeviceRefusedPlural),
				count: count.textContent,
				text: texts.filter(text => text.hidden === false).map(text => text.dataset.marketDeviceRefusedText),
				kept: kept.hidden === false,
				links: links.children.map(line => [line.link.dataset.marketDeviceOpen, line.link.textContent]),
				received: received.textContent
			}));
		';

		$entry = $this->getEntry(['sequence' => 5]);

		$cases = [
			'une à mettre de côté' => [
				[$this->getSale(1, ['state' => 'sent', 'saleId' => 90]), $this->getSale(2), $this->getSale(3, ['state' => 'setAside']), $this->getSale(5, ['state' => 'queued'])],
				['block' => FALSE, 'title' => ['one'], 'count' => '1', 'text' => ['one'], 'kept' => FALSE, 'links' => [[2, 'Voir la vente de 10:20 (3,00 €)']], 'received' => '2'],
			],
			'deux à mettre de côté' => [
				[$this->getSale(1), $this->getSale(2)],
				['block' => FALSE, 'title' => ['many'], 'count' => '2', 'text' => ['many'], 'kept' => FALSE, 'links' => [[1, 'Voir la vente de 10:10 (3,00 €)'], [2, 'Voir la vente de 10:20 (3,00 €)']], 'received' => '3'],
			],
			'une à mettre de côté, une gardée' => [
				[$this->getSale(1, ['state' => 'sent', 'saleId' => 90]), $this->getSale(2), $this->getSale(3, ['state' => 'setAside']), $this->getSale(4, ['refusedKept' => TRUE]), $this->getSale(5, ['state' => 'queued'])],
				['block' => FALSE, 'title' => ['many'], 'count' => '2', 'text' => ['mixed-one'], 'kept' => TRUE, 'links' => [[2, 'Voir la vente de 10:20 (3,00 €)'], [4, 'Voir la vente de 10:40 (3,00 €), à refaire']], 'received' => '1'],
			],
			'deux à mettre de côté, une gardée' => [
				[$this->getSale(1), $this->getSale(2, ['refusedKept' => TRUE]), $this->getSale(3)],
				['block' => FALSE, 'title' => ['many'], 'count' => '3', 'text' => ['mixed-many'], 'kept' => TRUE, 'links' => [[1, 'Voir la vente de 10:10 (3,00 €)'], [3, 'Voir la vente de 10:30 (3,00 €)'], [2, 'Voir la vente de 10:20 (3,00 €), à refaire']], 'received' => '2'],
			],
			'toutes refusées aussi à la mise de côté' => [
				[$this->getSale(2, ['refusedKept' => TRUE])],
				['block' => FALSE, 'title' => ['one'], 'count' => '1', 'text' => [], 'kept' => TRUE, 'links' => [[2, 'Voir la vente de 10:20 (3,00 €), à refaire']], 'received' => '4'],
			],
			'avant la mise de côté' => [
				[$this->getSale(2)],
				['block' => FALSE, 'title' => ['one'], 'count' => '1', 'text' => ['one'], 'kept' => FALSE, 'links' => [[2, 'Voir la vente de 10:20 (3,00 €)']], 'received' => '4'],
			],
			'mise de côté' => [
				[$this->getSale(2, ['state' => 'setAside'])],
				['block' => TRUE, 'title' => ['one'], 'count' => '0', 'text' => [], 'kept' => FALSE, 'links' => [], 'received' => '4'],
			],
		];

		foreach($cases as $case => [$sales, $expected]) {

			$result = MarketCalculationLib::evaluateByNode($scenario, json_encode(['context' => $this->getContext(), 'entries' => [$entry], 'sales' => $sales], JSON_THROW_ON_ERROR), module: self::DEVICE, class: 'SellingMarketDevice', setup: '
				const input = JSON.parse(readFileSync(0, "utf8"));
				const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

				// lime.js n\'entre pas dans le contexte : money() y est doublé au format qu\'il rend
				Object.assign(context, {
					setTimeout: setTimeout,
					money: value => value.toFixed(2).replace(".", ",") + " €",
					window: {addEventListener() {}},
					document: {addEventListener() {}, getElementById: () => null, qsa() {}}
				});

				vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
				vm.runInContext(readFileSync('.json_encode(self::SEND).', "utf8") + ";globalThis.SellingMarketDeviceSend = SellingMarketDeviceSend;", context);
				'.self::AJAX_TIMEOUT.'
				// Le délai que la page rend (readTimeout()), qui borne chaque requête
				context.SellingMarketDeviceSend.timeout = 1000;
				vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);

				// Aucune vente en cours n\'attend sa carte : le panneau ne montre que les ventes refusées
				Object.assign(context.SellingMarketDeviceStore, {
					read: () => Promise.resolve(input.entries[0]),
					getSales: () => Promise.resolve(input.sales),
					getDrafts: () => Promise.resolve([])
				});
			');

			$this->assertEquals($expected, $result, $case);

		}

	}


	/**
	 * Une vente mise de côté que le gérant n'a pas reprise reste listée sur l'appareil, même quand une autre mise de
	 * côté sous le même numéro l'a été (SEQUENCE_REUSED, chantier caisse, lot R10) : la reprise se reconnait au numéro et
	 * à l'empreinte de la forme scellée, que l'appareil recalcule comme MarketDeviceSetAsideLib::getSha256() sur le
	 * contenu que le serveur a gardé. Les deux empreintes viennent ici du serveur.
	 */
	public function testResumedIsMatchedBySequenceAndSha256(): void {

		$body = [
			'key' => self::KEY,
			'marketSequence' => 3,
			'marketChainHash' => 'c3',
			'marketSeal' => 'sceau-3',
			'soldAt' => '2026-10-21 10:30:00',
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'customer' => 12,
			'items' => [['parent' => 5, 'locked' => Item::PRICE, 'number' => 2000, 'unitPrice' => 150, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL]],
			'payments' => [['method' => 1, 'amount' => 300]],
		];

		$content = [
			'market' => 2,
			'key' => self::KEY,
			'sequence' => 3,
			'chainHash' => 'c3',
			'soldAt' => $body['soldAt'],
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'customer' => 12,
			'items' => $body['items'],
			'payments' => $body['payments'],
		];

		// L'autre envoi mis de côté sous le même numéro, réglé autrement
		$contentOther = ['payments' => [['method' => 2, 'amount' => 300]]] + $content;

		$result = $this->evaluate('
			const Draft = context.SellingMarketDeviceDraft;
			const result = {};
			Store.markResumed(input.context, input.key, [{sequence: 3, sha256: input.sha256Other, sale: 91}])
				.then(() => {
					result.other = database.sale[0].resumedSaleId ?? null;
					result.listedOther = Draft.listLines([], database.sale, [91]).map(line => line.id);
					return Store.markResumed(input.context, input.key, [{sequence: 3, sha256: input.sha256Other, sale: 91}, {sequence: 3, sha256: input.sha256, sale: 92}]);
				})
				.then(() => {
					result.own = database.sale[0].resumedSaleId ?? null;
					result.listedOwn = Draft.listLines([], database.sale, [91, 92]).map(line => line.id);
					emit(result);
				});
		', [
			'entries' => [$this->getEntry()],
			'sales' => [$this->getSale(3, ['state' => 'setAside', 'sale' => $body])],
			'context' => $this->getContext(),
			'key' => self::KEY,
			'sha256' => MarketDeviceSetAsideLib::getSha256($content),
			'sha256Other' => MarketDeviceSetAsideLib::getSha256($contentOther),
			'answer' => [],
		]);

		$this->assertEquals(NULL, $result['other'], 'la reprise de l\'autre mise de côté du même numéro ne marque pas la vente de l\'appareil');
		$this->assertEquals([3], $result['listedOther'], 'la vente en attente reste listée');
		$this->assertEquals(92, $result['own'], 'la reprise de sa propre mise de côté la marque : l\'empreinte recalculée sur l\'appareil est celle du serveur');
		$this->assertEquals([], $result['listedOwn'], 'reprise, elle sort de la liste de l\'appareil');

	}

}
?>
