<?php
namespace selling;

/**
 * La vente en cours de l'appareil (`static/js/marketDeviceDraft.js`, chantier caisse, lot L3c-vente), jouée sous
 * node sur le vrai `marketCalculation.js` : ce que la base partagée par les comptes du navigateur garde d'une vente
 * (D4), ce que chaque geste lui fait, ce que l'appareil refuse avant de tirer un numéro (S2), et deux onglets qui
 * jouent chacun leur geste sur la même vente sans en perdre aucun (S3). Puis le client de la vente et le paiement
 * différé (lot L3c-client) : le geste du client et sa remise, le corps du différé et l'issue de son envoi (E1). Puis
 * la grille de prix du client (lot L3c-grille) : sa copie, l'article tel que la vente le voit, les lignes qui suivent
 * l'article au choix et au retrait du client, et la grille gardée par la vente en cours.
 *
 * Les refus de forme se comparent à ceux de `MarketDeviceLib::buildContent()` sur le même contenu. Les refus que le
 * serveur ne voit qu'en construisant la vente, bornes et règlement, se comparent à lui dans `MarketDeviceScreen`,
 * sur une vente envoyée.
 *
 * Lancement : dev/test package=selling file=MarketDeviceDraft
 */
class MarketDeviceDraftTest extends \Test {

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceDraft.js';
	const QUEUE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceQueue.js';
	const CALCULATION = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketCalculation.js';
	const STORE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceStore.js';

	const KEY = '8e2c4a61-3f7d-4b90-a5c8-2d6e1f9b7a43';

	/**
	 * Ce que la page de la caisse rend à l'écran de vente, bornes lues dans le schéma : un article à 3 € au prix
	 * déduit, un article pesé à 3 € le kg dont le barème passe à 2,50 € dès 5 kg, et un article non remisable à 20 %.
	 */
	protected function getScreen(bool $round = TRUE): array {

		return [
			'bounds' => MarketDeviceLib::getBounds(),
			'articles' => [
				11 => ['vatRate' => 5.5, 'discountable' => TRUE, 'locked' => Item::PRICE, 'unitPrice' => 3.0, 'unitPriceInitial' => NULL, 'price' => NULL, 'steps' => []],
				12 => ['vatRate' => 5.5, 'discountable' => TRUE, 'locked' => Item::PRICE, 'unitPrice' => 3.0, 'unitPriceInitial' => NULL, 'price' => NULL, 'steps' => [['from' => 5, 'price' => 2.5]]],
				13 => ['vatRate' => 20.0, 'discountable' => FALSE, 'locked' => Item::PRICE, 'unitPrice' => 4.15, 'unitPriceInitial' => NULL, 'price' => NULL, 'steps' => []],
			],
			'methods' => [1, 2],
			'cash' => [1],
			'method' => 1,
			'round' => $round,
			'lines' => SellingSetting::MARKET_SALE_ITEMS,
			'payments' => SellingSetting::MARKET_SALE_PAYMENTS,
			'card' => ['method' => NULL, 'readers' => []],
		];

	}

	/**
	 * La vente se corrige sur son contenu : ni remise en euros, ni arrondi avec écart, ni carte, ni article disparu. L'avoir
	 * mire quantités, montants et règlements ; la vente neuve reprend lignes, remise et moyens de règlement, sans client ni
	 * cagnotte, et son heure d'origine survit à la recopie.
	 */
	public function testCorrectionFromAnOrigin(): void {

		$item = ['parent' => 11, 'locked' => Item::PRICE, 'number' => 40000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 1200, 'packaging' => NULL];
		$itemZero = ['parent' => 12, 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 0, 'unitPriceInitial' => NULL, 'price' => 0, 'packaging' => NULL];

		$origin = [
			'sequence' => 4, 'seal' => 'abc', 'createdAt' => '2026-11-04 17:38:14', 'customer' => 42, 'customerName' => 'Martine',
			'discountPercent' => 0, 'discountValue' => 0, 'round' => FALSE, 'grid' => [],
			'items' => [$item, $itemZero], 'payments' => [['method' => 1, 'amount' => 1200, 'traces' => []]],
		];

		$result = $this->evaluate('
			screen.correctable = [1, 2];
			const accepted = origin => Draft.acceptCorrect(origin, screen);
			const o = input.origin;
			const neuve = Draft.fillCorrected(Draft.create(poste, 9, "2026-11-04 17:52:38"), o, screen).draft;
			emit({
				plain: accepted(o),
				discountValue: accepted({...o, discountValue: 100}),
				card: accepted({...o, payments: [{method: 1, amount: 1200, checkout: 5}]}),
				notCorrectable: accepted({...o, payments: [{method: 3, amount: 1200}]}),
				article: accepted({...o, items: [{...o.items[0], parent: 99}]}),
				empty: accepted({...o, payments: [{method: 1, amount: 0}]}),
				oldScreen: Draft.acceptCorrect(o, {...screen, correctable: undefined}),
				correction: Draft.getCorrection(o),
				withoutCustomer: Draft.getCorrection({...o, customer: null}),
				neuve: neuve,
				cheque: Draft.fillCorrected(Draft.create(poste, 9, "2026-11-04 17:52:38"), {...o, payments: [{method: 2, amount: 1200, traces: []}]}, screen).draft.payments,
				mixed: Draft.fillCorrected(Draft.create(poste, 9, "2026-11-04 17:52:38"), {...o, payments: [{method: 2, amount: 500, traces: []}, {method: 1, amount: 700, traces: []}]}, screen).draft.payments,
				wallet: Draft.fillCorrected(Draft.create(poste, 9, "2026-11-04 17:52:38"), {...o, payments: [{method: 5, amount: 400, traces: []}, {method: 2, amount: 800, traces: []}]}, {...screen, methods: [1, 2, 5], wallet: 5}).draft.payments,
				copied: Draft.copy(neuve).correctedAt,
				plainCopy: Draft.copy(Draft.create(poste, 9, "2026-11-04 17:52:38")).correctedAt
			});
		', ['origin' => $origin]);

		$this->assertTrue($result['plain']);

		foreach(['discountValue', 'card', 'notCorrectable', 'article', 'empty', 'oldScreen'] as $case) {
			$this->assertFalse($result[$case], $case);
		}

		$this->assertEquals(['sequence' => 4, 'seal' => 'abc'], $result['correction']['corrects']);
		$this->assertEquals(42, $result['correction']['customer']);
		$this->assertFalse(array_key_exists('customer', $result['withoutCustomer']), 'la clé s\'omet sans client');
		$this->assertEquals([-40000, -1200, 30000], [$result['correction']['items'][0]['number'], $result['correction']['items'][0]['price'], $result['correction']['items'][0]['unitPrice']]);
		$this->assertEquals('0', json_encode($result['correction']['items'][1]['price']), 'zéro reste zéro');
		$this->assertEquals([['method' => 1, 'amount' => -1200]], $result['correction']['payments'], 'sans rien d\'autre que le mode et le montant');

		$this->assertEquals(NULL, $result['neuve']['customer']);
		$this->assertEquals(1200, $result['neuve']['total']);
		$this->assertEquals(40000, $result['neuve']['items'][0]['number']);
		$this->assertEquals([['method' => 1, 'amount' => 1200]], $result['neuve']['payments'], 'le moyen de l\'origine, sans ses traces');
		$this->assertEquals([['method' => 2, 'amount' => 1200]], $result['cheque'], 'un chèque reste un chèque, pas le moyen par défaut');
		$this->assertEquals([['method' => 2, 'amount' => 500], ['method' => 1, 'amount' => 700]], $result['mixed'], 'deux moyens gardent leurs montants');
		$this->assertEquals([['method' => 2, 'amount' => 1200]], $result['wallet'], 'la cagnotte ne se reprend pas, le reste prend le total');
		$this->assertEquals('17:38:14', $result['neuve']['correctedAt']);
		$this->assertEquals('17:38:14', $result['copied'], 'l\'heure survit à la recopie');
		$this->assertEquals(NULL, $result['plainCopy']);

	}

	/** L'écran d'une structure qui encaisse la carte par SumUp (moyen 3) sur deux TPE appariés. */
	protected function getCardScreen(): array {

		return [
			'methods' => [1, 2, 3],
			'card' => ['method' => 3, 'readers' => [['id' => 21, 'name' => 'Comptoir'], ['id' => 22, 'name' => 'Stand']]],
		] + $this->getScreen();

	}

	/**
	 * Le scénario `$scenario` joué sur une vente de 3 € réglée par carte (`sale(charge)`, sous `cardScreen`), et la
	 * carte de chaque état (`charges`), envoyée au TPE 21 sous l'id 41, demandée à 10:52:30.
	 */
	protected function evaluateCharge(string $scenario, array $input = []): mixed {

		return $this->evaluate('
			const cardScreen = input.cardScreen;
			const charges = {
				requested: {state: "requested", reader: 21, amount: 300, checkout: null, createdAt: null, requestedAt: 1761043950000},
				sent: {state: "sent", reader: 21, amount: 300, checkout: 41, createdAt: "2026-10-21 10:52:30"},
				lost: {state: "lost", reader: 21, amount: 300, checkout: 41, createdAt: "2026-10-21 10:52:30"},
				failed: {state: "failed", reader: 21, amount: 300, checkout: 41, createdAt: "2026-10-21 10:52:30"},
				found: {state: "found", reader: 21, amount: 300, checkout: 41, createdAt: "2026-10-21 10:52:30"},
				paid: {state: "paid", reader: 21, amount: 300, checkout: 41, createdAt: "2026-10-21 10:52:30"},
				attached: {state: "attached", reader: 21, amount: 300, checkout: 41, createdAt: "2026-10-21 10:52:30"}
			};
			const sale = (charge = null) => {
				let draft = Draft.create(poste, 7, "2026-10-21 10:52:00");
				draft = Draft.apply(draft, {action: "step", parent: 11, delta: 1}, cardScreen).draft;
				draft = Draft.apply(draft, {action: "paymentUpdate", from: 1, method: 3}, cardScreen).draft;
				return Draft.copy({...draft, charge: charge});
			};
			const verdict = (verdict, id = 41, amount = 300) => ({id: id, amount: amount, createdAt: "2026-10-21 10:52:30", verdict: verdict, remaining: 74});

			'.$scenario.'
		', $input + ['cardScreen' => $this->getCardScreen()]);

	}

	/**
	 * Le scénario `$scenario` joué sous node, avec `screen` (celui de `getScreen()` ou celui de `$input`), `poste`, un
	 * poste de l'appareil, et `input`, le reste de `$input`.
	 */
	protected function evaluate(string $scenario, array $input = [], string $setup = ''): mixed {

		$setup = '
			vm.runInContext(readFileSync('.json_encode(self::CALCULATION).', "utf8") + ";globalThis.SellingMarketCalculation = SellingMarketCalculation;", context);
		'.$setup;

		return MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const screen = input.screen;
			const poste = {structure: 1, market: 2, user: 3};
			const Draft = SellingMarketDeviceDraft;

			'.$scenario.'
		', json_encode($input + ['screen' => $this->getScreen()], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceDraft', setup: $setup);

	}

	/** Les clés que l'écran de l'appareil sait montrer, les seules qu'un refus de l'appareil peut rendre. */
	protected function getRefusals(): array {
		return array_keys(new \ReflectionMethod(MarketDeviceUi::class, 'getRefusals')->invoke(new MarketDeviceUi()));
	}

	/**
	 * D4 : la copie ne garde que les champs nommés, en entiers, et ne partage aucune référence avec ce qu'elle
	 * recopie. Un champ de plus, une quantité flottante ou une valeur en texte venus d'un onglet ou d'une version plus
	 * anciens n'entrent pas dans la base partagée.
	 */
	public function testCopyKeepsOnlyKnownFieldsInIntegers(): void {

		$copied = $this->evaluate('
			const draft = {
				structure: "1", market: 2, user: 3, id: 7, revision: 1, createdAt: "2026-10-18 09:00:00",
				discountPercent: 0, discountValue: 0, round: "oui", total: 300.4, intrus: "x",
				items: [{parent: 11, locked: "price", number: 12345.6, unitPrice: "30000", unitPriceInitial: undefined, price: 300, packaging: null, vatRate: 5.5}],
				payments: [{method: 1, amount: 300, intrus: true}]
			};
			const copied = Draft.copy(draft);
			draft.items[0].number = 1;
			draft.items.push({parent: 12});
			draft.payments[0].amount = 1;

			const withCustomer = Draft.copy({...draft, customer: "12", customerName: "Martine Dupont", customerEmail: true});
			const withoutCustomer = Draft.copy({...draft, customer: null, customerName: "Martine Dupont", customerEmail: true});
			const withEmailText = Draft.copy({...draft, customer: "12", customerName: "Martine Dupont", customerEmail: "oui"});

			emit([copied, [withCustomer.customer, withCustomer.customerName, withCustomer.customerEmail], [withoutCustomer.customer, withoutCustomer.customerName, withoutCustomer.customerEmail], withEmailText.customerEmail]);
		');

		[$copied, $withCustomer, $withoutCustomer, $withEmailText] = $copied;

		$this->assertEquals([
			'structure' => 1, 'market' => 2, 'user' => 3, 'id' => 7, 'revision' => 1, 'createdAt' => '2026-10-18 09:00:00',
			'customer' => NULL, 'customerName' => NULL, 'customerEmail' => FALSE, 'customerWallet' => FALSE, 'grid' => [],
			'discountPercent' => 0, 'discountValue' => 0, 'round' => FALSE, 'total' => 300,
			'items' => [['parent' => 11, 'locked' => Item::PRICE, 'number' => 12346, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL]],
			'payments' => [['method' => 1, 'amount' => 300]],
			'correctedAt' => NULL,
			'creditNote' => NULL,
			'charge' => NULL,
			'transfer' => NULL,
			'transferring' => NULL,
			'notPaid' => NULL,
		], $copied, 'les champs nommés seuls, en entiers, et rien de ce que l\'appelant change ensuite ; une vente écrite avant le client reste anonyme, sans grille ni carte');

		$this->assertEquals([12, 'Martine Dupont', TRUE], $withCustomer, 'le client en entier, son nom en texte, son adresse dite par un booléen');
		$this->assertEquals([NULL, NULL, FALSE], $withoutCustomer, 'sans client, aucun nom n\'est gardé, ni d\'adresse');
		$this->assertEquals(FALSE, $withEmailText, 'seul le booléen vrai dit que le client a une adresse');

	}

	/** Un geste rend une vente neuve, et la vente d'où il part reste telle qu'elle était. */
	public function testGestureLeavesItsSourceUntouched(): void {

		[$untouched, $number] = $this->evaluate('
			const draft = Draft.create(poste, 7, "2026-10-18 09:00:00");
			const before = JSON.stringify(draft);
			const applied = Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screen);
			applied.draft.items[0].number = 990000;
			const again = Draft.apply(applied.draft, {action: "step", parent: 11, delta: 1}, screen);
			emit([before === JSON.stringify(draft), again.draft.items[0].number]);
		');

		$this->assertTrue($untouched, 'la vente d\'où part le geste ne change pas');
		$this->assertEquals(1000000, $number, 'la vente rendue est à l\'appelant, qui la change à son gré');

	}

	/**
	 * Le « +1 » et le « -1 » d'une tuile : la ligne se crée au prix de l'article, le total et le règlement par défaut
	 * suivent, et la ligne redescendue à zéro se retire. Le barème donne son prix dès le palier atteint, et un prix
	 * saisi à la main reste.
	 */
	public function testStepsFollowTheArticleAndItsSteps(): void {

		$drafts = $this->evaluate('
			const states = [];
			let draft = Draft.create(poste, 7, "2026-10-18 09:00:00");

			draft = Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screen).draft;
			states.push(draft);

			draft = Draft.apply(draft, {action: "step", parent: 11, delta: -1}, screen).draft;
			states.push(draft);

			draft = Draft.apply(draft, {action: "line", parent: 12, locked: "price", number: "4", unitPrice: "3", unitPriceDiscount: null, price: null, packaging: null}, screen).draft;
			draft = Draft.apply(draft, {action: "step", parent: 12, delta: 1}, screen).draft;
			states.push(draft);

			draft = Draft.apply(draft, {action: "line", parent: 12, locked: "price", number: "4", unitPrice: "3", unitPriceDiscount: "2.8", price: null, packaging: null}, screen).draft;
			draft = Draft.apply(draft, {action: "step", parent: 12, delta: 1}, screen).draft;
			states.push(draft);

			emit(states.map(draft => ({items: draft.items, total: draft.total, payments: draft.payments})));
		');

		$this->assertEquals([
			'items' => [['parent' => 11, 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL]],
			'total' => 300,
			'payments' => [['method' => 1, 'amount' => 300]],
		], $drafts[0], 'la ligne se crée au prix de l\'article, réglée par le moyen par défaut');

		$this->assertEquals(['items' => [], 'total' => 0, 'payments' => [['method' => 1, 'amount' => 0]]], $drafts[1], 'la ligne à zéro se retire');

		$this->assertEquals([
			['parent' => 12, 'locked' => Item::PRICE, 'number' => 50000, 'unitPrice' => 25000, 'unitPriceInitial' => 30000, 'price' => 1250, 'packaging' => NULL],
		], $drafts[2]['items'], 'le palier de 5 kg donne 2,50 €, le prix de base devient le prix initial');

		$this->assertEquals([
			['parent' => 12, 'locked' => Item::PRICE, 'number' => 50000, 'unitPrice' => 28000, 'unitPriceInitial' => 30000, 'price' => 1400, 'packaging' => NULL],
		], $drafts[3]['items'], 'un prix saisi à la main, ni base ni palier, reste au palier suivant');

	}

	/**
	 * S3 : deux onglets jouent chacun un geste sur la même vente, lue à la même révision. Le vrai
	 * `SellingMarketDeviceStore.applyDraft()` relit la vente dans sa transaction (getStoreDouble()), et aucune ligne
	 * n'est perdue.
	 */
	public function testConcurrentGesturesLoseNoLine(): void {

		[$parents, $revision, $total] = $this->evaluate($this->getStoreDouble().'
			Store.addDraft(poste, Draft.create(poste, 7, "2026-10-18 09:00:00"))
				.then(() => Promise.all([
					Store.applyDraft(poste, 7, draft => Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screen)),
					Store.applyDraft(poste, 7, draft => Draft.apply(draft, {action: "step", parent: 13, delta: 1}, screen))
				]))
				.then(() => Store.readDraft(poste, 7))
				.then(draft => emit([draft.items.map(item => item.parent), draft.revision, draft.total]));
		', setup: $this->getStoreSetup());

		$this->assertEquals([11, 13], $parents, 'les deux lignes sont gardées');
		$this->assertEquals(3, $revision, 'chaque geste avance la révision');
		$this->assertEquals(715, $total, 'le total tient les deux lignes');

	}

	/**
	 * D1 : « Supprimer la vente » relit la vente dans sa transaction. Un geste d'un autre onglet arrivé entre
	 * l'affichage et le clic avance la révision, et la suppression jouée sur la révision montrée ne l'efface plus.
	 */
	public function testDeleteKeepsASaleChangedSinceShown(): void {

		[$deletedStale, $parents, $deletedCurrent, $after] = $this->evaluate($this->getStoreDouble().'
			const shown = Draft.create(poste, 7, "2026-10-18 09:00:00");

			Store.addDraft(poste, shown)
				.then(() => Store.applyDraft(poste, 7, draft => Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screen)))
				.then(() => Store.deleteDraft(poste, 7, shown.revision))
				.then(deletedStale => Store.readDraft(poste, 7).then(draft => [deletedStale, draft]))
				.then(([deletedStale, draft]) => Store.deleteDraft(poste, 7, draft.revision)
					.then(deletedCurrent => Store.readDraft(poste, 7)
						.then(after => emit([deletedStale, draft.items.map(item => item.parent), deletedCurrent, after === null]))));
		', setup: $this->getStoreSetup());

		$this->assertFalse($deletedStale, 'la vente changée depuis l\'affichage n\'est pas effacée');
		$this->assertEquals([11], $parents, 'la ligne de l\'autre onglet est gardée');
		$this->assertTrue($deletedCurrent, 'à la révision montrée, la vente s\'efface');
		$this->assertTrue($after, 'la vente effacée ne se relit plus');

	}

	/**
	 * Lot notpaid-cle : la clé d'envoi du paiement différé est gardée avec la vente, dans la transaction qui la relit.
	 * Le renvoi de la même révision rend la clé du premier envoi, et non celle qu'il vient de tirer. Une vente changée
	 * depuis en garde une autre, et une vente lue à une révision passée n'en reçoit aucune. La révision ne bouge pas.
	 */
	public function testNotPaidKeyIsKeptPerRevision(): void {

		$first = str_repeat('a', 32);
		$second = str_repeat('b', 32);
		$third = str_repeat('c', 32);

		$result = $this->evaluate($this->getStoreDouble().'
			const play = async () => {

				await Store.addDraft(poste, Draft.create(poste, 7, "2026-10-18 09:00:00"));

				const sent = await Store.keepNotPaidKey(poste, 7, 1, "'.$first.'");
				const resent = await Store.keepNotPaidKey(poste, 7, 1, "'.$second.'");
				const kept = await Store.readDraft(poste, 7);

				await Store.applyDraft(poste, 7, draft => Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screen));

				const stale = await Store.keepNotPaidKey(poste, 7, 1, "'.$third.'");
				const changed = await Store.keepNotPaidKey(poste, 7, 2, "'.$third.'");
				const after = await Store.readDraft(poste, 7);
				const missing = await Store.keepNotPaidKey(poste, 8, 1, "'.$third.'");
				const malformed = Draft.copy({...after, notPaid: {key: "ABC", revision: 2}}).notPaid;

				emit({sent: sent, resent: resent, kept: [kept.revision, kept.notPaid], stale: stale, changed: changed, after: [after.revision, after.notPaid], missing: missing, malformed: malformed});

			};

			play();
		', setup: $this->getStoreSetup());

		$this->assertEquals($first, $result['sent'], 'le premier envoi garde la clé tirée');
		$this->assertEquals($first, $result['resent'], 'le renvoi de la même révision repart sous la clé du premier envoi');
		$this->assertEquals([1, ['key' => $first, 'revision' => 1]], $result['kept'], 'la clé est écrite avec la vente, sans avancer sa révision');
		$this->assertEquals(NULL, $result['stale'], 'une vente lue à une révision passée ne reçoit aucune clé');
		$this->assertEquals($third, $result['changed'], 'la vente changée depuis l\'envoi tire une autre clé');
		$this->assertEquals([2, ['key' => $third, 'revision' => 2]], $result['after']);
		$this->assertEquals(NULL, $result['missing'], 'une vente absente ne reçoit aucune clé');
		$this->assertEquals(NULL, $result['malformed'], 'une clé hors de la forme du serveur n\'est pas recopiée');

	}

	/** Le vrai `SellingMarketDeviceStore`, chargé dans le contexte du calcul. */
	protected function getStoreSetup(): string {

		return '
			Object.assign(context, {window: {}, setTimeout: setTimeout});
			vm.runInContext(readFileSync('.json_encode(self::STORE).', "utf8") + ";globalThis.SellingMarketDeviceStore = SellingMarketDeviceStore;", context);
		';

	}

	/**
	 * La base doublée de `SellingMarketDeviceStore` : elle sérialise les transactions comme IndexedDB sérialise deux
	 * transactions d'écriture sur le même magasin, et rend le résultat d'une requête comme `run()` le rend.
	 */
	protected function getStoreDouble(): string {

		return '
			const Store = context.SellingMarketDeviceStore;
			const copy = value => (value === undefined) ? undefined : JSON.parse(JSON.stringify(value));
			const base = new Map();
			let queue = Promise.resolve();

			Store.notify = () => null;
			Store.run = (names, mode, callback) => {

				const transaction = queue.then(() => new Promise(resolve => {

					const requests = [];
					const write = draft => base.set(JSON.stringify([draft.structure, draft.market, draft.user, draft.id]), copy(draft));
					const value = callback({
						draft: {
							get: key => {
								const request = {result: copy(base.get(JSON.stringify(key))), onsuccess: null};
								requests.push(request);
								return request;
							},
							put: write,
							add: write,
							delete: key => base.delete(JSON.stringify(key))
						}
					});

					setTimeout(() => {
						requests.forEach(request => request.onsuccess?.());
						setTimeout(() => resolve(requests.includes(value) ? value.result : value), 0);
					}, 0);

				}));

				queue = transaction.catch(() => null);

				return transaction;

			};
		';

	}

	/**
	 * Chaque refus d'un geste rend la clé du message que l'écran en ligne montre, une de celles que l'écran de
	 * l'appareil sait montrer, et laisse la vente telle quelle.
	 */
	public function testEachRefusedGestureKeepsTheSale(): void {

		$line = ['action' => 'line', 'parent' => 11, 'locked' => Item::PRICE, 'number' => '1', 'unitPrice' => '3', 'unitPriceDiscount' => NULL, 'price' => NULL, 'packaging' => NULL];
		$priceMax = MarketDeviceLib::getBounds()['price'][1] / 100;

		$cases = [
			'article inconnu' => ['Sale::market.items', ['parent' => 99] + $line],
			'valeur déduite inconnue' => ['Sale::market.items', ['locked' => 'total'] + $line],
			'quantité en lettres' => ['Sale::market.items', ['number' => 'deux'] + $line],
			'quantité vide' => ['Item::number.empty', ['number' => ''] + $line],
			'montant vide sous une quantité déduite' => ['Item::price.locked', ['locked' => Item::NUMBER, 'price' => ''] + $line],
			'prix unitaire vide' => ['Item::unitPrice.check', ['unitPrice' => ''] + $line],
			'prix remisé égal au prix de base' => ['Item::unitPriceDiscount.value', ['unitPriceDiscount' => '3'] + $line],
			'prix remisé négatif' => ['Item::unitPriceDiscount.negative', ['unitPriceDiscount' => '-1'] + $line],
			'quantité déduite d\'un prix nul' => ['Item::unitPrice.division', ['locked' => Item::NUMBER, 'unitPrice' => '0', 'price' => '3'] + $line],
			'quantité déduite d\'un prix remisé nul' => ['Item::unitPriceDiscount.division', ['locked' => Item::NUMBER, 'unitPriceDiscount' => '0', 'price' => '3'] + $line],
			'prix unitaire déduit d\'une quantité nulle' => ['Item::number.division', ['locked' => Item::UNIT_PRICE, 'number' => '0', 'unitPrice' => NULL, 'price' => '3'] + $line],
			'montant hors de sa colonne' => ['Item::price.bounds', ['unitPrice' => (string)($priceMax + 1)] + $line],
			'remise en pourcentage décimale' => ['Sale::market.discount', ['action' => 'discount', 'discountPercent' => '2.5', 'discountValue' => NULL]],
			'remise en pourcentage négative' => ['Sale::market.discount', ['action' => 'discount', 'discountPercent' => '-1', 'discountValue' => NULL]],
			'remise au-delà de 100 %' => ['Sale::market.discount', ['action' => 'discount', 'discountPercent' => '101', 'discountValue' => NULL]],
			'remise en valeur négative' => ['Sale::market.discount', ['action' => 'discount', 'discountPercent' => NULL, 'discountValue' => '-1']],
			'remise en lettres' => ['Sale::market.discount', ['action' => 'discount', 'discountPercent' => NULL, 'discountValue' => 'un']],
			'montant réglé en lettres' => ['Payment::amountIncludingVat.check', ['action' => 'paymentAmount', 'method' => 1, 'amount' => 'trois']],
			'client à zéro' => ['Sale::market.customer', ['action' => 'customer', 'customer' => 0, 'customerName' => 'Martine', 'discount' => 0, 'grid' => (object)[]]],
			'client en texte' => ['Sale::market.customer', ['action' => 'customer', 'customer' => '12', 'customerName' => 'Martine', 'discount' => 0, 'grid' => (object)[]]],
			'client décimal' => ['Sale::market.customer', ['action' => 'customer', 'customer' => 1.5, 'customerName' => 'Martine', 'discount' => 0, 'grid' => (object)[]]],
			'client sans nom' => ['Sale::market.customer', ['action' => 'customer', 'customer' => 12, 'customerName' => NULL, 'discount' => 0, 'grid' => (object)[]]],
			'remise du client au-delà de 100 %' => ['Sale::market.customer', ['action' => 'customer', 'customer' => 12, 'customerName' => 'Martine', 'discount' => 101, 'grid' => (object)[]]],
			'remise du client en texte' => ['Sale::market.customer', ['action' => 'customer', 'customer' => 12, 'customerName' => 'Martine', 'discount' => '10', 'grid' => (object)[]]],
		] + $this->getGridRefusals();

		$results = $this->evaluate('
			const draft = Draft.apply(Draft.create(poste, 7, "2026-10-18 09:00:00"), {action: "step", parent: 11, delta: 1}, screen).draft;
			const before = JSON.stringify(draft);
			const results = {};

			Object.entries(input.cases).forEach(([name, gesture]) => {
				results[name] = [Draft.apply(draft, gesture, screen).refused ?? null, JSON.stringify(draft) === before];
			});

			const screenWithoutRound = {...screen, round: false};
			results["arrondi que la caisse ne permet pas"] = [Draft.apply(draft, {action: "round"}, screenWithoutRound).refused ?? null, JSON.stringify(draft) === before];

			try {
				Draft.apply(draft, {action: "inconnu"}, screen);
				results["geste inconnu"] = [null, false];
			} catch(error) {
				results["geste inconnu"] = ["Error", JSON.stringify(draft) === before];
			}

			emit(results);
		', ['cases' => array_map(fn(array $case): array => $case[1], $cases)]);

		$refusals = $this->getRefusals();

		foreach($cases + ['arrondi que la caisse ne permet pas' => ['Sale::market.discount'], 'geste inconnu' => ['Error']] as $name => [$expected]) {

			[$refused, $untouched] = $results[$name];

			$this->assertEquals($expected, $refused, $name);
			$this->assertTrue($untouched, $name.' : la vente reste telle quelle');

			if($expected !== 'Error') {
				$this->assertTrue(in_array($refused, $refusals, TRUE), $name.' : l\'écran de l\'appareil sait montrer '.$refused);
			}

		}

	}

	/**
	 * Le client choisi : sa remise ne s'applique qu'à une vente qui n'en porte pas, comme `SaleLib::updateCustomer()`
	 * en ligne, et le total et le règlement la suivent. Le retirer rend la vente anonyme et laisse la remise. Que la fiche
	 * porte une adresse suit le client choisi, sans l'adresse elle-même.
	 */
	public function testCustomerGesture(): void {

		$states = $this->evaluate('
			const states = [];
			const summary = draft => ({customer: draft.customer, customerName: draft.customerName, customerEmail: draft.customerEmail, discountPercent: draft.discountPercent, total: draft.total, payments: draft.payments});
			let draft = Draft.apply(Draft.create(poste, 7, "2026-10-18 09:00:00"), {action: "step", parent: 11, delta: 1}, screen).draft;

			draft = Draft.apply(draft, {action: "customer", customer: 12, customerName: "Martine Dupont", customerEmail: true, discount: 10, grid: {}}, screen).draft;
			states.push(summary(draft));

			draft = Draft.apply(draft, {action: "customer", customer: 13, customerName: "Anatole Vernier", discount: 20, grid: {}}, screen).draft;
			states.push(summary(draft));

			draft = Draft.apply(draft, {action: "customer", customer: null, customerEmail: true}, screen).draft;
			states.push(summary(draft));

			draft = Draft.apply(draft, {action: "discount", discountPercent: "5", discountValue: null}, screen).draft;
			draft = Draft.apply(draft, {action: "customer", customer: 12, customerName: "Martine Dupont", discount: 10, grid: {}}, screen).draft;
			states.push(summary(draft));

			emit(states);
		');

		$this->assertEquals(['customer' => 12, 'customerName' => 'Martine Dupont', 'customerEmail' => TRUE, 'discountPercent' => 10, 'total' => 270, 'payments' => [['method' => 1, 'amount' => 270]]], $states[0], 'la remise du client s\'applique à une vente sans remise');
		$this->assertEquals(['customer' => 13, 'customerName' => 'Anatole Vernier', 'customerEmail' => FALSE, 'discountPercent' => 10, 'total' => 270, 'payments' => [['method' => 1, 'amount' => 270]]], $states[1], 'un autre client ne remplace pas la remise posée');
		$this->assertEquals(['customer' => NULL, 'customerName' => NULL, 'customerEmail' => FALSE, 'discountPercent' => 10, 'total' => 270, 'payments' => [['method' => 1, 'amount' => 270]]], $states[2], 'la vente anonyme garde sa remise');
		$this->assertEquals(['customer' => 12, 'customerName' => 'Martine Dupont', 'customerEmail' => FALSE, 'discountPercent' => 5, 'total' => 285, 'payments' => [['method' => 1, 'amount' => 285]]], $states[3], 'une remise posée à la main reste celle du vendeur');

	}

	/** Une entrée de grille telle que la route `grid` la rend, un article à 2,20 € sans palier par défaut. */
	protected function getGridArticle(array $values = []): array {
		return $values + ['unitPrice' => 2.2, 'unitPriceInitial' => NULL, 'steps' => [], 'volumes' => []];
	}

	/** Les grilles que l'appareil refuse au choix d'un client, comme `Grid::properties()` refuserait leurs prix. */
	protected function getGridRefusals(): array {

		$customer = ['action' => 'customer', 'customer' => 12, 'customerName' => 'Martine', 'discount' => 0];

		return [
			'client sans grille' => ['Sale::market.customer', $customer],
			'grille en liste' => ['Sale::market.customer', $customer + ['grid' => []]],
			'grille d\'un article hors de l\'écran' => ['Sale::market.customer', $customer + ['grid' => [99 => $this->getGridArticle()]]],
			'prix de grille négatif' => ['Sale::market.customer', $customer + ['grid' => [11 => $this->getGridArticle(['unitPrice' => -1])]]],
			'prix de grille en lettres' => ['Sale::market.customer', $customer + ['grid' => [11 => $this->getGridArticle(['unitPrice' => 'deux'])]]],
			'prix barré de grille sous le prix' => ['Sale::market.customer', $customer + ['grid' => [11 => $this->getGridArticle(['unitPriceInitial' => 2.0])]]],
			'prix barré de grille égal au prix' => ['Sale::market.customer', $customer + ['grid' => [11 => $this->getGridArticle(['unitPriceInitial' => 2.2])]]],
			'palier de grille sans quantité' => ['Sale::market.customer', $customer + ['grid' => [11 => $this->getGridArticle(['steps' => [['from' => 0, 'price' => 2]], 'volumes' => ['dès 0']])]]],
			'palier de grille à prix négatif' => ['Sale::market.customer', $customer + ['grid' => [11 => $this->getGridArticle(['steps' => [['from' => 3, 'price' => -1]], 'volumes' => ['dès 3']])]]],
			'texte de palier qui n\'est pas une chaîne' => ['Sale::market.customer', $customer + ['grid' => [11 => $this->getGridArticle(['steps' => [['from' => 3, 'price' => 2]], 'volumes' => [3]])]]],
			'palier sans son texte' => ['Sale::market.customer', $customer + ['grid' => [11 => $this->getGridArticle(['steps' => [['from' => 3, 'price' => 2]], 'volumes' => []])]]],
		];

	}

	/**
	 * La grille recopiée en euros, sans arrondi, et une entrée qui n'a pas la forme de la route jetée : `copy()` ne
	 * connaît pas l'écran, il ne juge que des nombres et des textes.
	 */
	public function testCopyGrid(): void {

		$grid = $this->evaluate('
			emit(Draft.copy({
				...Draft.create(poste, 7, "2026-10-18 09:00:00"),
				grid: {
					11: {unitPrice: "2.2", unitPriceInitial: 2.6, steps: [{from: "4", price: 1.8333}], volumes: ["dès 4 p. 1,83 € / p."], intrus: true},
					12: {unitPrice: "deux", unitPriceInitial: null, steps: [], volumes: []},
					13: {unitPrice: 4, unitPriceInitial: null, steps: [], volumes: [{html: "<b>"}]},
					14: {unitPrice: 4, unitPriceInitial: null, steps: [{from: 2}], volumes: ["dès 2"]},
					15: {unitPrice: null, unitPriceInitial: null, steps: [], volumes: []}
				}
			}).grid);
		');

		$this->assertEquals([
			11 => ['unitPrice' => 2.2, 'unitPriceInitial' => 2.6, 'steps' => [['from' => 4, 'price' => 1.8333]], 'volumes' => ['dès 4 p. 1,83 € / p.']],
		], $grid, 'les prix en euros sans arrondi ; un prix en lettres, un texte qui n\'en est pas un, un palier sans prix et un prix nul jetés');

	}

	/**
	 * L'article tel que la vente le voit : celui du marché, sous la grille. Une entrée de la grille qui n'est pas un
	 * article de l'écran n'est jamais lue, et le « +1 » sur elle est refusé comme sur un article inconnu (B1).
	 */
	public function testArticleOutsideTheScreen(): void {

		[$article, $outside, $step] = $this->evaluate('
			const draft = {...Draft.create(poste, 7, "2026-10-18 09:00:00"), grid: {11: input.entry, 99: input.entry}};
			emit([Draft.getArticle(draft, screen, 11), Draft.getArticle(draft, screen, 99) ?? null, Draft.apply(draft, {action: "step", parent: 99, delta: 1}, screen).refused ?? null]);
		', ['entry' => $this->getGridArticle()]);

		$this->assertEquals(['vatRate' => 5.5, 'discountable' => TRUE, 'locked' => Item::PRICE, 'unitPrice' => 2.2, 'unitPriceInitial' => NULL, 'price' => NULL, 'steps' => [], 'volumes' => []], $article, 'la grille ne change que les prix et les paliers');
		$this->assertEquals(NULL, $outside, 'l\'entrée hors de l\'écran n\'est pas lue');
		$this->assertEquals('Sale::market.items', $step, 'un « +1 » sur elle est refusé');

	}

	/**
	 * Le « +1 » sur un article à grille part du prix de la grille, et ce sont les paliers de la grille qui font
	 * descendre le prix, jamais ceux du marché. Une grille gratuite donne une ligne à zéro (A6).
	 */
	public function testStepOnAGriddedArticle(): void {

		$states = $this->evaluate('
			const states = [];
			const summary = draft => draft.items.map(item => [item.parent, item.number, item.unitPrice, item.unitPriceInitial, item.price]);
			let draft = Draft.create(poste, 7, "2026-10-18 09:00:00");
			draft = Draft.apply(draft, {action: "customer", customer: 12, customerName: "Martine Dupont", discount: 0, grid: input.grid}, screen).draft;

			draft = Draft.apply(draft, {action: "step", parent: 12, delta: 1}, screen).draft;
			states.push(summary(draft));

			[1, 2, 3].forEach(() => draft = Draft.apply(draft, {action: "step", parent: 12, delta: 1}, screen).draft);
			states.push(summary(draft));

			draft = Draft.apply(draft, {action: "step", parent: 12, delta: 1}, screen).draft;
			states.push(summary(draft));

			draft = Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screen).draft;
			states.push([summary(draft)[1], draft.total]);

			emit(states);
		', ['grid' => [
			11 => $this->getGridArticle(['unitPrice' => 0]),
			12 => $this->getGridArticle(['unitPrice' => 2.8, 'steps' => [['from' => 4, 'price' => 2]], 'volumes' => ['dès 4 kg 2,00 € / kg']]),
		]]);

		$this->assertEquals([[12, 10000, 28000, NULL, 280]], $states[0], 'la ligne part du prix de la grille');
		$this->assertEquals([[12, 40000, 20000, 28000, 800]], $states[1], 'le palier de la grille donne son prix dès 4 kg');
		$this->assertEquals([[12, 50000, 20000, 28000, 1000]], $states[2], 'le palier du marché, dès 5 kg, ne s\'applique pas');
		$this->assertEquals([[11, 10000, 0, NULL, 0], 1000], $states[3], 'la grille gratuite donne une ligne à zéro');

	}

	/**
	 * Au choix du client, chaque ligne qui était au prix de son article ou à un de ses paliers suit l'article tel que
	 * la grille le donne, sa quantité gardée. Une ligne saisie à la main, une ligne dont la quantité se déduit et un
	 * article sans grille restent. Un autre client fait suivre sa grille, et le retrait du client ramène au prix du
	 * marché (H1). La remise du client ne s'applique qu'une fois.
	 */
	public function testLinesFollowTheGridOfTheCustomer(): void {

		$screen = $this->getScreen();
		$screen['articles'][14] = $screen['articles'][11];
		$screen['articles'][15] = $screen['articles'][11];

		$states = $this->evaluate('
			const states = [];
			const summary = draft => ({
				lines: Object.fromEntries(draft.items.map(item => [item.parent, [item.number, item.unitPrice, item.unitPriceInitial]])),
				discountPercent: draft.discountPercent,
				total: draft.total,
				payments: draft.payments
			});

			let draft = Draft.create(poste, 7, "2026-10-18 09:00:00");
			draft = Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screen).draft;
			draft = Draft.apply(draft, {action: "line", parent: 12, locked: "price", number: "6", unitPrice: "3", unitPriceDiscount: "2.5", price: null, packaging: null}, screen).draft;
			draft = Draft.apply(draft, {action: "line", parent: 13, locked: "price", number: "1", unitPrice: "5", unitPriceDiscount: null, price: null, packaging: null}, screen).draft;
			draft = Draft.apply(draft, {action: "line", parent: 14, locked: "number", number: null, unitPrice: "3", unitPriceDiscount: null, price: "6", packaging: null}, screen).draft;
			draft = Draft.apply(draft, {action: "step", parent: 15, delta: 1}, screen).draft;

			draft = Draft.apply(draft, {action: "customer", customer: 12, customerName: "Martine Dupont", discount: 10, grid: input.gridMartine}, screen).draft;
			states.push(summary(draft));

			draft = Draft.apply(draft, {action: "customer", customer: 13, customerName: "Anatole Vernier", discount: 20, grid: input.gridAnatole}, screen).draft;
			states.push(summary(draft));

			draft = Draft.apply(draft, {action: "customer", customer: null}, screen).draft;
			states.push({...summary(draft), customer: draft.customer, grid: draft.grid});

			emit(states);
		', [
			'screen' => $screen,
			'gridMartine' => [
				11 => $this->getGridArticle(),
				12 => $this->getGridArticle(['unitPrice' => 2.8, 'steps' => [['from' => 4, 'price' => 2]], 'volumes' => ['dès 4 kg 2,00 € / kg']]),
				13 => $this->getGridArticle(['unitPrice' => 4.0]),
				14 => $this->getGridArticle(['unitPrice' => 2.0]),
			],
			'gridAnatole' => [
				11 => $this->getGridArticle(['unitPrice' => 2.5]),
			],
		]);

		$this->assertEquals([
			11 => [10000, 22000, NULL],
			12 => [60000, 20000, 28000],
			13 => [10000, 50000, NULL],
			14 => [20000, 30000, NULL],
			15 => [10000, 30000, NULL],
		], $states[0]['lines'], 'au prix du marché ou à son palier, la ligne suit la grille ; saisie, déduite ou sans grille, elle reste');
		$this->assertEquals(10, $states[0]['discountPercent'], 'la remise du client s\'applique');
		$this->assertEquals([['method' => 1, 'amount' => $states[0]['total']]], $states[0]['payments'], 'le règlement suit le total');

		$this->assertEquals([
			11 => [10000, 25000, NULL],
			12 => [60000, 25000, 30000],
			13 => [10000, 50000, NULL],
			14 => [20000, 30000, NULL],
			15 => [10000, 30000, NULL],
		], $states[1]['lines'], 'un autre client fait suivre sa grille, et un article qu\'elle ne nomme pas revient au marché, à son palier');
		$this->assertEquals(10, $states[1]['discountPercent'], 'sa remise ne remplace pas celle posée');

		$this->assertEquals([
			11 => [10000, 30000, NULL],
			12 => [60000, 25000, 30000],
			13 => [10000, 50000, NULL],
			14 => [20000, 30000, NULL],
			15 => [10000, 30000, NULL],
		], $states[2]['lines'], 'sans client, la ligne revient au prix du marché');
		$this->assertEquals([NULL, []], [$states[2]['customer'], $states[2]['grid']], 'la grille part avec le client');
		$this->assertEquals(10, $states[2]['discountPercent'], 'la remise reste');

	}

	/** Le critère d'une ligne qui suit son article : au prix de l'article, ou à un de ses paliers depuis sa base. */
	public function testIsAtArticle(): void {

		$cases = [
			'prix barré, ligne au prix' => [TRUE, ['unitPrice' => 25000, 'unitPriceInitial' => 30000], ['unitPrice' => 2.5, 'unitPriceInitial' => 3, 'steps' => []]],
			'prix barré, ligne sans le prix barré' => [FALSE, ['unitPrice' => 25000, 'unitPriceInitial' => NULL], ['unitPrice' => 2.5, 'unitPriceInitial' => 3, 'steps' => []]],
			'sans palier, ligne au prix' => [TRUE, ['unitPrice' => 30000, 'unitPriceInitial' => NULL], ['unitPrice' => 3, 'unitPriceInitial' => NULL, 'steps' => []]],
			'sans palier, ligne remisée à la main' => [FALSE, ['unitPrice' => 20000, 'unitPriceInitial' => 30000], ['unitPrice' => 3, 'unitPriceInitial' => NULL, 'steps' => []]],
			'à paliers, ligne au palier' => [TRUE, ['unitPrice' => 25000, 'unitPriceInitial' => 30000], ['unitPrice' => 3, 'unitPriceInitial' => NULL, 'steps' => [['from' => 5, 'price' => 2.5]]]],
			'à paliers, ligne à un autre prix remisé' => [FALSE, ['unitPrice' => 20000, 'unitPriceInitial' => 30000], ['unitPrice' => 3, 'unitPriceInitial' => NULL, 'steps' => [['from' => 5, 'price' => 2.5]]]],
			'à paliers, prix du palier sans la base' => [FALSE, ['unitPrice' => 25000, 'unitPriceInitial' => NULL], ['unitPrice' => 3, 'unitPriceInitial' => NULL, 'steps' => [['from' => 5, 'price' => 2.5]]]],
		];

		$results = $this->evaluate('
			emit(Object.fromEntries(Object.entries(input.cases).map(([name, [expected, item, article]]) => [name, Draft.isAtArticle(item, article)])));
		', ['cases' => $cases]);

		foreach($cases as $name => [$expected]) {
			$this->assertEquals($expected, $results[$name], $name);
		}

	}

	/**
	 * La grille reçue au choix du client est gardée par la vente en cours, relue telle quelle après un rechargement,
	 * et un geste joué ensuite dans une autre transaction la lit encore.
	 */
	public function testGridKeptByTheDraft(): void {

		[$grid, $unitPrice] = $this->evaluate($this->getStoreDouble().'
			Store.addDraft(poste, Draft.create(poste, 7, "2026-10-18 09:00:00"))
				.then(() => Store.applyDraft(poste, 7, draft => Draft.apply(draft, {action: "customer", customer: 12, customerName: "Martine Dupont", discount: 0, grid: input.grid}, screen)))
				.then(() => Store.readDraft(poste, 7))
				.then(reloaded => Store.applyDraft(poste, 7, draft => Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screen)).then(() => reloaded))
				.then(reloaded => Store.readDraft(poste, 7).then(draft => emit([reloaded.grid, draft.items[0].unitPrice])));
		', ['grid' => [11 => $this->getGridArticle()]], setup: $this->getStoreSetup());

		$this->assertEquals([11 => $this->getGridArticle()], $grid, 'la grille est relue telle qu\'elle a été reçue');
		$this->assertEquals(22000, $unitPrice, 'le geste suivant part du prix de la grille');

	}

	/** Les gestes de règlement, comme `PaymentMarketLib::fillMethod()` les fait en ligne. */
	public function testPaymentGestures(): void {

		$payments = $this->evaluate('
			const states = [];
			let draft = Draft.create(poste, 7, "2026-10-18 09:00:00");
			draft = Draft.apply(draft, {action: "line", parent: 11, locked: "price", number: "3", unitPrice: "3", unitPriceDiscount: null, price: null, packaging: null}, screen).draft;
			states.push(draft.payments);

			draft = Draft.apply(draft, {action: "paymentAmount", method: 1, amount: "5"}, screen).draft;
			draft = Draft.apply(draft, {action: "paymentAdd", method: 2}, screen).draft;
			states.push(draft.payments);

			draft = Draft.apply(draft, {action: "paymentUpdate", method: 1, from: 2}, screen).draft;
			states.push(draft.payments);

			draft = Draft.apply(draft, {action: "paymentUpdate", method: 9, from: 2}, screen).draft;
			states.push(draft.payments);

			draft = Draft.apply(draft, {action: "paymentRemove", method: 1}, screen).draft;
			draft = Draft.apply(draft, {action: "paymentFill", method: 2}, screen).draft;
			states.push(draft.payments);

			draft = Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screen).draft;
			states.push(draft.payments);

			emit(states);
		');

		$this->assertEquals([['method' => 1, 'amount' => 900]], $payments[0], 'le moyen par défaut prend le total');
		$this->assertEquals([['method' => 1, 'amount' => 500], ['method' => 2, 'amount' => 400]], $payments[1], 'le moyen ajouté prend ce qui reste');
		$this->assertEquals([['method' => 1, 'amount' => 500], ['method' => 2, 'amount' => 400]], $payments[2], 'un moyen déjà employé ne se prend pas deux fois');
		$this->assertEquals([['method' => 1, 'amount' => 500], ['method' => 2, 'amount' => 400]], $payments[3], 'un moyen que l\'écran ne propose pas ne se prend pas');
		$this->assertEquals([['method' => 2, 'amount' => 900]], $payments[4], 'le moyen restant reprend le total');
		$this->assertEquals([['method' => 2, 'amount' => 1200]], $payments[5], 'un règlement seul suit le total');

	}

	/**
	 * « Compléter » s'arrête à zéro plutôt que de poser un règlement contre le total, comme
	 * `PaymentMarketLib::boundFill()` en ligne : sur une vente de 9 € que les espèces règlent à 12 €, l'autre moyen ne
	 * rend pas 3 € (glaçon du 19/11, vente 999922120 en ligne).
	 */
	public function testPaymentFillStopsAtZero(): void {

		$payments = $this->evaluate('
			let draft = Draft.create(poste, 7, "2026-10-18 09:00:00");
			draft = Draft.apply(draft, {action: "line", parent: 11, locked: "price", number: "3", unitPrice: "3", unitPriceDiscount: null, price: null, packaging: null}, screen).draft;
			draft = Draft.apply(draft, {action: "paymentAmount", method: 1, amount: "12"}, screen).draft;
			draft = Draft.apply(draft, {action: "paymentFill", method: 2}, screen).draft;
			const added = draft.payments;
			draft = Draft.apply(draft, {action: "paymentAmount", method: 2, amount: "1"}, screen).draft;
			draft = Draft.apply(draft, {action: "paymentFill", method: 2}, screen).draft;
			emit([added, draft.payments]);
		');

		$this->assertEquals([['method' => 1, 'amount' => 1200], ['method' => 2, 'amount' => 0]], $payments[0], 'le moyen ajouté s\'arrête à zéro, pas à -3 €');
		$this->assertEquals([['method' => 1, 'amount' => 1200], ['method' => 2, 'amount' => 0]], $payments[1], 'le moyen complété revient à zéro, pas à -3 €');

	}

	/**
	 * Une carte de 8 € payée au TPE sur une vente de 3 € (lot G1g, décidé le 2026-11-19) : « Compléter » et « Corriger le
	 * trop-perçu » rendent les 5 € de trop en espèces, et pas au-delà, comme `PaymentMarketLib::boundFill()` en ligne ;
	 * l'appareil accepte ce rendu et refuse tout autre règlement contre le total, comme `MarketLib` le refuse au serveur.
	 */
	public function testChargedExcessIsRenderedInCash(): void {

		$item = ['parent' => 11, 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL];
		$content = ['discountPercent' => 0, 'discountValue' => 0, 'round' => FALSE, 'items' => [$item]];
		$charged = ['method' => 3, 'amount' => 800, 'checkout' => 41];

		$result = $this->evaluateCharge('
			const amounts = draft => draft.payments.map(payment => [payment.method, payment.amount]);
			const charged = others => Draft.copy({...sale(), payments: [{method: 3, amount: 800, checkout: 41, reader: 21}, ...others]});
			const walletScreen = {...cardScreen, methods: [1, 2, 3, 4], wallet: 4};
			emit({
				fillCash: amounts(Draft.apply(charged([]), {action: "paymentFill", method: 1}, cardScreen).draft),
				fillOther: amounts(Draft.apply(charged([]), {action: "paymentFill", method: 2}, cardScreen).draft),
				fillBack: amounts(Draft.apply(charged([{method: 1, amount: -700}]), {action: "paymentFill", method: 1}, cardScreen).draft),
				fillBound: amounts(Draft.apply(charged([{method: 2, amount: 100}]), {action: "paymentFill", method: 1}, cardScreen).draft),
				excessCash: amounts(Draft.apply(charged([{method: 1, amount: 0}]), {action: "paymentExcess"}, cardScreen).draft),
				excessOther: amounts(Draft.apply(charged([{method: 2, amount: 0}]), {action: "paymentExcess"}, cardScreen).draft),
				fillWallet: amounts(Draft.apply(charged([{method: 4, amount: 100}]), {action: "paymentFill", method: 1}, walletScreen).draft),
				rendered: Draft.accept(input.rendered, cardScreen, 300),
				check: Draft.accept(input.check, cardScreen, 300),
				beyond: Draft.accept(input.beyond, cardScreen, 300),
				uncharged: Draft.accept(input.uncharged, cardScreen, 300),
				wallet: Draft.accept(input.wallet, walletScreen, 300)
			});
		', [
			'rendered' => ['payments' => [$charged, ['method' => 1, 'amount' => -500]]] + $content,
			'check' => ['payments' => [$charged, ['method' => 2, 'amount' => -500]]] + $content,
			'beyond' => ['payments' => [$charged, ['method' => 1, 'amount' => -600], ['method' => 2, 'amount' => 100]]] + $content,
			'uncharged' => ['payments' => [['method' => 2, 'amount' => 800], ['method' => 1, 'amount' => -500]]] + $content,
			// La cagnotte à zéro laisse la somme tomber juste : seule sa présence écarte le rendu en espèces
			'wallet' => ['payments' => [$charged, ['method' => 4, 'amount' => 0], ['method' => 1, 'amount' => -500]]] + $content,
		]);

		$this->assertEquals([[3, 800], [1, -500]], $result['fillCash'], 'les espèces ajoutées rendent les 5 € de trop');
		$this->assertEquals([[3, 800], [2, 0]], $result['fillOther'], 'un autre moyen s\'arrête à zéro');
		$this->assertEquals([[3, 800], [1, -500]], $result['fillBack'], 'les espèces complétées reviennent au trop-payé');
		$this->assertEquals([[3, 800], [2, 100], [1, -500]], $result['fillBound'], 'les espèces ne rendent pas plus que le trop-payé, même quand un autre moyen excède');
		$this->assertEquals([[3, 800], [1, -500]], $result['excessCash'], 'le trop-perçu se corrige en espèces');
		$this->assertEquals([[3, 800], [2, 0]], $result['excessOther'], 'et à zéro sur un autre moyen');
		$this->assertEquals([[3, 800], [4, 100], [1, 0]], $result['fillWallet'], 'la cagnotte garde sa règle');

		$this->assertEquals(NULL, $result['rendered'], 'les espèces rendues sont acceptées');
		$this->assertEquals('Market::paymentNegative', $result['check'], 'un autre moyen ne rend pas le trop-payé');
		$this->assertEquals('Market::paymentNegative', $result['beyond'], 'les espèces ne rendent pas plus que le trop-payé');
		$this->assertEquals('Market::paymentNegative', $result['uncharged'], 'sans carte payée au TPE, rien ne se rend');
		$this->assertEquals('Market::paymentNegative', $result['wallet'], 'la cagnotte reste hors du rendu en espèces');

	}

	/**
	 * La remise et l'arrondi : une remise retire l'arrondi, que le total suivant rendrait faux, et le total gardé
	 * suit le calcul.
	 */
	public function testDiscountAndRound(): void {

		[$discounted, $rounded, $lineChanged] = $this->evaluate('
			let draft = Draft.create(poste, 7, "2026-10-18 09:00:00");
			draft = Draft.apply(draft, {action: "line", parent: 11, locked: "price", number: "1", unitPrice: "3.33", unitPriceDiscount: null, price: null, packaging: null}, screen).draft;
			draft = Draft.apply(draft, {action: "line", parent: 13, locked: "price", number: "1", unitPrice: "4.15", unitPriceDiscount: null, price: null, packaging: null}, screen).draft;
			draft = Draft.apply(draft, {action: "discount", discountPercent: "10", discountValue: null}, screen).draft;
			const discounted = {total: draft.total, round: draft.round};
			draft = Draft.apply(draft, {action: "round"}, screen).draft;
			const rounded = {total: draft.total, round: draft.round, payments: draft.payments};
			draft = Draft.apply(draft, {action: "step", parent: 13, delta: 1}, screen).draft;
			emit([discounted, rounded, {total: draft.total, round: draft.round}]);
		');

		// 3,33 € remisé de 10 % puis 4,15 € non remisable : 2,997 € + 4,15 €, et l'arrondi de SaleLib::round() descend
		// au dixième d'euro
		$this->assertEquals(['total' => 715, 'round' => FALSE], $discounted, 'la remise ne touche que la ligne remisable');
		$this->assertEquals(['total' => 710, 'round' => TRUE, 'payments' => [['method' => 1, 'amount' => 710]]], $rounded, 'l\'arrondi rend 7,10 €, et le règlement le suit');
		$this->assertEquals(['total' => 1130, 'round' => FALSE], $lineChanged, 'une ligne changée retire l\'arrondi');

	}

	/**
	 * L'arrondi automatique de la structure (`roundAuto`) : chaque geste sur les lignes ou la remise recalcule la vente
	 * entière, puis l'arrondit, sans bouton, comme `SaleLib::recalculateRounded()` en ligne.
	 */
	public function testRoundAuto(): void {

		$totals = $this->evaluate('
			const screenAuto = {...screen, roundAuto: true};
			const totals = [];
			let draft = Draft.create(poste, 7, "2026-12-12 09:00:00");
			draft = Draft.apply(draft, {action: "line", parent: 11, locked: "price", number: "1", unitPrice: "3.33", unitPriceDiscount: null, price: null, packaging: null}, screenAuto).draft;
			totals.push([draft.total, draft.round]);
			draft = Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screenAuto).draft;
			totals.push([draft.total, draft.round]);
			draft = Draft.apply(draft, {action: "discount", discountPercent: "10", discountValue: null}, screenAuto).draft;
			totals.push([draft.total, draft.round]);
			emit(totals);
		');

		$this->assertEquals([330, TRUE], $totals[0], '3,33 € s\'arrondit à 3,30 €');
		$this->assertEquals([660, TRUE], $totals[1], 'deux articles, 6,66 €, s\'arrondissent à 6,60 €');
		$this->assertEquals([590, TRUE], $totals[2], 'remisés de 10 %, 5,99 €, ils s\'arrondissent à 5,90 €');

	}

	/** Un règlement nul se retire avant le sceau, sauf le premier d'une vente gratuite. */
	public function testPrepareDropsEmptyPayments(): void {

		[$paid, $free] = $this->evaluate('
			let draft = Draft.create(poste, 7, "2026-10-18 09:00:00");
			draft = Draft.apply(draft, {action: "step", parent: 11, delta: 1}, screen).draft;
			draft = Draft.apply(draft, {action: "paymentAdd", method: 2}, screen).draft;
			const paid = Draft.prepare(draft, screen);
			draft = Draft.apply(draft, {action: "discount", discountPercent: "100", discountValue: null}, screen).draft;
			draft = Draft.apply(draft, {action: "paymentAmount", method: 1, amount: "0"}, screen).draft;
			emit([paid.payments, Draft.prepare(draft, screen)]);
		');

		$this->assertEquals([['method' => 1, 'amount' => 300]], $paid, 'le règlement nul se retire');
		$this->assertEquals(0, $free['total'], 'la vente est gratuite');
		$this->assertEquals([['method' => 1, 'amount' => 0]], $free['payments'], 'une vente gratuite garde son premier règlement');

	}

	/**
	 * S2 : chaque contenu que le serveur refuserait, refusé par l'appareil avant de tirer un numéro. Les refus de forme
	 * sont aussi ceux de `MarketDeviceLib::buildContent()` sur le même contenu.
	 */
	public function testAcceptRefusesWhatTheServerRefuses(): void {

		$item = ['parent' => 11, 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL];
		$payment = ['method' => 1, 'amount' => 300];
		$content = ['discountPercent' => 0, 'discountValue' => 0, 'round' => FALSE, 'items' => [$item], 'payments' => [$payment]];
		$bounds = MarketDeviceLib::getBounds();

		$itemsOverLimit = [];

		for($position = 1; $position <= SellingSetting::MARKET_SALE_ITEMS + 1; $position++) {
			$itemsOverLimit[] = ['parent' => 11] + $item;
		}

		// Les cas de forme, que buildContent() juge aussi
		$shapes = [
			'aucune ligne' => ['Sale::market.items', ['items' => []] + $content],
			'lignes au-delà du plafond' => ['Sale::market.items', ['items' => $itemsOverLimit] + $content],
			'article en double' => ['Sale::market.items', ['items' => [$item, $item]] + $content],
			'valeur déduite inconnue' => ['Sale::market.items', ['items' => [['locked' => 'total'] + $item]] + $content],
			'quantité en décimal' => ['Sale::market.items', ['items' => [['number' => 1.5] + $item]] + $content],
			'prix unitaire en texte' => ['Sale::market.items', ['items' => [['unitPrice' => '30000'] + $item]] + $content],
			'colis en décimal' => ['Sale::market.items', ['items' => [['packaging' => 0.5] + $item]] + $content],
			'quantité déduite d\'un prix nul' => ['Sale::market.items', ['items' => [['locked' => Item::NUMBER, 'unitPrice' => 0] + $item]] + $content],
			'prix unitaire déduit d\'une quantité nulle' => ['Sale::market.items', ['items' => [['locked' => Item::UNIT_PRICE, 'number' => 0] + $item]] + $content],
			'règlements au-delà du plafond' => ['Sale::market.payments', ['payments' => array_fill(0, SellingSetting::MARKET_SALE_PAYMENTS + 1, ['amount' => 0] + $payment)] + $content],
			'montant réglé en décimal' => ['Sale::market.payments', ['payments' => [['amount' => 300.5] + $payment]] + $content],
			'remise en pourcentage décimale' => ['Sale::market.discount', ['discountPercent' => 2.5] + $content],
			'remise en valeur en texte' => ['Sale::market.discount', ['discountValue' => '0'] + $content],
			'arrondi en entier' => ['Sale::market.discount', ['round' => 0] + $content],
			'client nul' => ['Sale::market.customer', ['customer' => NULL] + $content],
			'client en texte' => ['Sale::market.customer', ['customer' => '12'] + $content],
			'client à zéro' => ['Sale::market.customer', ['customer' => 0] + $content],
		];

		// Les cas que le serveur ne voit qu'en construisant la vente
		$built = [
			'aucun règlement' => ['Market::emptyPayment', ['payments' => []] + $content],
			'article que l\'écran ne propose pas' => ['Sale::market.items', ['items' => [['parent' => 99] + $item]] + $content],
			'quantité hors de sa colonne' => ['Sale::market.items', ['items' => [['number' => $bounds['number'][1] + 1] + $item]] + $content],
			'colis hors de sa colonne' => ['Sale::market.items', ['items' => [['packaging' => $bounds['packaging'][1] + 1] + $item]] + $content],
			'prix unitaire hors de sa colonne' => ['Sale::market.items', ['items' => [['unitPrice' => $bounds['unitPrice'][1] + 1] + $item]] + $content],
			'prix unitaire initial hors de sa colonne' => ['Sale::market.items', ['items' => [['unitPriceInitial' => $bounds['unitPriceInitial'][1] + 1] + $item]] + $content],
			'prix initial sous le prix unitaire' => ['Item::unitPriceDiscount.value', ['items' => [['unitPriceInitial' => 30000] + $item]] + $content],
			'prix remisé négatif' => ['Item::unitPriceDiscount.negative', ['items' => [['unitPrice' => -10000, 'unitPriceInitial' => 30000, 'price' => -100] + $item], 'payments' => [['amount' => -100] + $payment]] + $content],
			'moyen que l\'écran ne propose pas' => ['Sale::market.payments', ['payments' => [['method' => 9] + $payment]] + $content],
			'remise négative' => ['Sale::market.discount', ['discountValue' => -1] + $content],
			'remise au-delà de 100 %' => ['Sale::market.discount', ['discountPercent' => 101] + $content],
			'arrondi que la caisse ne permet pas' => ['Sale::market.discount', ['round' => TRUE] + $content],
			'règlements au-delà du total' => ['Market::inconsistencyTotalExcess', ['payments' => [['amount' => 301] + $payment]] + $content],
			'règlements en deçà du total' => ['Market::inconsistencyTotal', ['payments' => [['amount' => 299] + $payment]] + $content],
			'règlement négatif sous un total positif' => ['Market::paymentNegative', ['payments' => [['amount' => 400] + $payment, ['method' => 2, 'amount' => -100]]] + $content],
		];

		$cases = $shapes + $built + ['vente réglée au centime' => [NULL, $content], 'vente réglée avec son client' => [NULL, ['customer' => 12] + $content]];

		$results = $this->evaluate('
			const results = {};
			Object.entries(input.cases).forEach(([name, content]) => {
				const accepted = (name === "arrondi que la caisse ne permet pas") ? {...screen, round: false} : screen;
				results[name] = Draft.accept(content, accepted, 300);
			});
			emit(results);
		', ['cases' => array_map(fn(array $case): array => $case[1], $cases)]);

		// Une vente à total nul ou négatif ne demande rien au client : tout écart s'y refuse sans parler d'excédent ni de
		// ce que le client doit, et aucun règlement n'y va contre le total, ainsi que le juge `MarketLib::doPaidMarketSale()`
		$credit = ['items' => [['number' => -10000, 'price' => -300] + $item]] + $content;

		$resultsNegative = $this->evaluate('
			emit({
				over: Draft.accept(input.over, screen, -300),
				under: Draft.accept(input.under, screen, -300),
				positive: Draft.accept(input.positive, screen, -300),
				zero: Draft.accept(input.zero, screen, 0),
				zeroNegative: Draft.accept(input.zeroNegative, screen, 0)
			});
		', [
			'over' => ['payments' => [['amount' => -301] + $payment]] + $credit,
			'under' => ['payments' => [['amount' => -299] + $payment]] + $credit,
			'positive' => ['payments' => [['amount' => -400] + $payment, ['method' => 2, 'amount' => 100]]] + $credit,
			'zero' => ['payments' => [['amount' => 100] + $payment]] + $credit,
			'zeroNegative' => ['payments' => [['amount' => 100] + $payment, ['method' => 2, 'amount' => -100]]] + $credit,
		]);

		$this->assertEquals('Market::inconsistencyTotalMismatch', $resultsNegative['over'], 'un avoir qui rend plus que son total');
		$this->assertEquals('Market::inconsistencyTotalMismatch', $resultsNegative['under'], 'un avoir qui rend moins que son total');
		$this->assertEquals('Market::paymentPositive', $resultsNegative['positive'], 'un règlement positif sur un avoir');
		$this->assertEquals('Market::inconsistencyTotalMismatch', $resultsNegative['zero'], 'un règlement sur un total nul');
		$this->assertEquals('Market::paymentNegative', $resultsNegative['zeroNegative'], 'deux règlements qui s\'annulent sur un total nul');

		foreach(['Market::inconsistencyTotalMismatch', 'Market::paymentPositive', 'Market::paymentNegative'] as $expected) {
			$this->assertTrue(in_array($expected, $this->getRefusals(), TRUE), 'l\'écran de l\'appareil sait montrer '.$expected);
		}

		$refusals = $this->getRefusals();

		foreach($cases as $name => [$expected]) {

			$this->assertEquals($expected, $results[$name], $name);

			if($expected !== NULL) {
				$this->assertTrue(in_array($expected, $refusals, TRUE), $name.' : l\'écran de l\'appareil sait montrer '.$expected);
			}

		}

		$eMarketDevice = new MarketDevice(['key' => self::KEY]);
		$eSale = new Sale(['marketParent' => new Sale(['id' => 2]), 'marketSequence' => 1, 'marketChainHash' => NULL, 'marketSoldAt' => '2026-10-18 09:00:00']);

		foreach($shapes as $name => [$expected, $input]) {

			$fw = new \FailWatch();

			$this->assertEquals([], MarketDeviceLib::buildContent($eMarketDevice, $eSale, $input), $name.' : le serveur ne rend aucun contenu');
			$this->assertTrue($fw->has($expected), $name.' : le serveur refuse par '.$expected.', '.json_encode($fw->get()));

		}

		$fw = new \FailWatch();

		$this->assertTrue(MarketDeviceLib::buildContent($eMarketDevice, $eSale, $content) !== [], 'le serveur rend le contenu de la vente réglée');
		$this->assertTrue($fw->ok(), 'sans refus');

		$fw = new \FailWatch();

		$this->assertEquals(12, MarketDeviceLib::buildContent($eMarketDevice, $eSale, ['customer' => 12] + $content)['customer'] ?? NULL, 'le serveur garde le client de la vente réglée');
		$this->assertTrue($fw->ok(), 'sans refus');

	}

	/**
	 * G1b : une remise ne porte jamais sur une consigne (article 14, -0,15 €). Le geste qui la pose sur une vente dont
	 * aucune ligne ne la reçoit se refuse sous la clé que la caisse en ligne rattache au champ (`Sale::properties()`,
	 * `MarketSaleApi::testDiscountRefusedWithoutLineToDiscount()`), et une remise déjà posée qui n'a plus rien à remiser
	 * reste modifiable vers zéro ou vers elle-même. La base que l'écran écrit est celle des lignes remisées.
	 */
	public function testDiscountNeverTouchesADeposit(): void {

		$screen = $this->getScreen();
		$screen['articles'][14] = ['vatRate' => 5.5, 'discountable' => TRUE, 'locked' => Item::PRICE, 'unitPrice' => -0.15, 'unitPriceInitial' => NULL, 'price' => NULL, 'steps' => []];

		$results = $this->evaluate('
			const sale = parents => parents.reduce((draft, parent) => Draft.apply(draft, {action: "step", parent: parent, delta: 1}, screen).draft, Draft.create(poste, 7, "2026-11-19 10:00:00"));
			const discount = (draft, percent, value) => Draft.apply(draft, {action: "discount", discountPercent: percent, discountValue: value}, screen);
			const summary = draft => [draft.total, Draft.calculate(draft, screen).discountBase];

			const discounted = discount(sale([11, 11, 14, 14]), "10", null).draft;
			const left = Draft.apply(discounted, {action: "remove", parent: 11}, screen).draft;

			emit({
				fixedAndDeposits: discount(sale([13, 13, 14, 14]), "10", null).refused ?? null,
				depositValue: discount(sale([14]), null, "1").refused ?? null,
				depositPercent: discount(sale([14]), "50", null).refused ?? null,
				empty: discount(sale([]), "10", null).refused ?? null,
				discounted: summary(discounted),
				left: summary(left),
				leftSame: discount(left, "10", "0").refused ?? null,
				leftNone: discount(left, "0", "0").refused ?? null,
				leftOther: discount(left, "20", null).refused ?? null
			});
		', ['screen' => $screen]);

		$this->assertEquals('Sale::discountPercent.discountable', $results['fixedAndDeposits'], 'jus non remisables et consignes');
		$this->assertEquals('Sale::discountValue.discountable', $results['depositValue'], 'consigne seule, remise en valeur');
		$this->assertEquals('Sale::discountPercent.discountable', $results['depositPercent'], 'consigne seule, remise en pourcentage');
		$this->assertEquals(NULL, $results['empty'], 'une vente vide se remise avant ses lignes, comme en ligne');
		$this->assertEquals([510, 600], $results['discounted'], '6 € remisés de 10 %, consignes rendues entières, et la base écrite');
		$this->assertEquals([-30, 0], $results['left'], 'la remise restée sur les seules consignes ne leur enlève rien');
		$this->assertEquals([NULL, NULL, 'Sale::discountPercent.discountable'], [$results['leftSame'], $results['leftNone'], $results['leftOther']], 'la remise restée se garde ou se retire, sans en poser une autre');

		$refusals = $this->getRefusals();

		foreach(['Sale::discountPercent.discountable', 'Sale::discountValue.discountable'] as $refusal) {
			$this->assertTrue(in_array($refusal, $refusals, TRUE), 'l\'écran de l\'appareil sait montrer '.$refusal);
		}

	}

	/**
	 * Le différé refusé par l'appareil avant de partir : les lignes et la remise de la vente payée, et le client, dû.
	 * Les refus de forme sont aussi ceux de `MarketDeviceLib::buildNotPaidContent()` sur le même contenu.
	 */
	public function testAcceptNotPaidRefusesWhatTheServerRefuses(): void {

		$item = ['parent' => 11, 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL];
		$content = ['key' => self::KEY, 'customer' => 12, 'discountPercent' => 0, 'discountValue' => 0, 'round' => FALSE, 'items' => [$item], 'total' => 300];

		$shapes = [
			'aucune ligne' => ['Sale::market.items', ['items' => []] + $content],
			'quantité en décimal' => ['Sale::market.items', ['items' => [['number' => 1.5] + $item]] + $content],
			'remise en pourcentage décimale' => ['Sale::market.discount', ['discountPercent' => 2.5] + $content],
			'arrondi en entier' => ['Sale::market.discount', ['round' => 0] + $content],
			'client en texte' => ['Sale::market.customer', ['customer' => '12'] + $content],
			'client nul' => ['Sale::market.customer', ['customer' => NULL] + $content],
		];

		$withoutCustomer = $content;
		unset($withoutCustomer['customer']);

		$cases = $shapes + [
			'sans client' => ['Sale::market.customer', $withoutCustomer],
			'prix initial sous le prix unitaire' => ['Item::unitPriceDiscount.value', ['items' => [['unitPriceInitial' => 30000] + $item]] + $content],
			'prix remisé négatif' => ['Item::unitPriceDiscount.negative', ['items' => [['unitPrice' => -10000, 'unitPriceInitial' => 30000, 'price' => -100] + $item], 'total' => -100] + $content],
			'vente avec son client' => [NULL, $content],
		];

		$results = $this->evaluate('
			const results = {};
			Object.entries(input.cases).forEach(([name, content]) => results[name] = Draft.acceptNotPaid(content, screen));
			emit(results);
		', ['cases' => array_map(fn(array $case): array => $case[1], $cases)]);

		$refusals = $this->getRefusals();

		foreach($cases as $name => [$expected]) {

			$this->assertEquals($expected, $results[$name], $name);

			if($expected !== NULL) {
				$this->assertTrue(in_array($expected, $refusals, TRUE), $name.' : l\'écran de l\'appareil sait montrer '.$expected);
			}

		}

		$eMarketDevice = new MarketDevice(['key' => self::KEY]);

		foreach($shapes as $name => [$expected, $input]) {

			$fw = new \FailWatch();

			$this->assertEquals([], MarketDeviceLib::buildNotPaidContent($eMarketDevice, $input), $name.' : le serveur ne rend aucun contenu');
			$this->assertTrue($fw->has($expected), $name.' : le serveur refuse par '.$expected.', '.json_encode($fw->get()));

		}

	}

	/**
	 * Le corps du différé ne porte que les clés que `MarketDeviceLib::buildNotPaidContent()` accepte, sans règlement,
	 * numéro ni heure de vente, avec l'heure où la vente a été commencée, et le client seulement quand la vente en a
	 * un. Le serveur l'accepte tel quel.
	 */
	public function testNotPaidContent(): void {

		[$withCustomer, $withoutCustomer] = $this->evaluate('
			let draft = Draft.apply(Draft.create(poste, 7, "2026-10-18 09:00:00"), {action: "step", parent: 11, delta: 1}, screen).draft;
			const withoutCustomer = Draft.getNotPaidContent(draft, screen, input.key);
			draft = Draft.apply(draft, {action: "customer", customer: 12, customerName: "Martine Dupont", discount: 10, grid: {}}, screen).draft;
			emit([Draft.getNotPaidContent(draft, screen, input.key), withoutCustomer]);
		', ['key' => self::KEY]);

		$this->assertEquals([
			'key' => self::KEY,
			'customer' => 12,
			'discountPercent' => 10,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [['parent' => 11, 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL]],
			'total' => 270,
			'createdAt' => '2026-10-18 09:00:00',
		], $withCustomer);

		$this->assertEquals(['key', 'discountPercent', 'discountValue', 'round', 'items', 'total', 'createdAt'], array_keys($withoutCustomer), 'sans client, la clé n\'y est pas');

		$fw = new \FailWatch();

		$this->assertEquals(12, MarketDeviceLib::buildNotPaidContent(new MarketDevice(['key' => self::KEY]), $withCustomer)['customer'] ?? NULL, 'le serveur accepte le corps');
		$this->assertTrue($fw->ok(), 'sans refus');

	}

	/**
	 * E1 de la sécurité : seule une réponse qui nomme la vente créée l'a enregistrée. Un refus lisible ou un 4xx n'a
	 * rien écrit. Tout le reste ne dit rien de la vente, dont un 200 qui n'est pas du json, une page 502 et une réponse
	 * qui ne nomme aucune vente.
	 */
	public function testSettleNotPaid(): void {

		$cases = [
			'vente créée' => ['sent', ['json' => ['sale' => 42]]],
			'chaîne d\'erreur' => ['refused', ['json' => ['__js' => 'errors']]],
			'vente nulle' => ['refused', ['json' => ['sale' => NULL]]],
			'vente en texte' => ['refused', ['json' => ['sale' => '42']]],
			'vente à zéro' => ['refused', ['json' => ['sale' => 0]]],
			'json nul' => ['refused', ['json' => NULL]],
			'session expirée' => ['refused', ['status' => 403]],
			'route introuvable' => ['refused', ['status' => 404]],
			'200 qui n\'est pas du json' => ['lost', ['status' => 200]],
			'erreur du serveur' => ['lost', ['status' => 500]],
			'page 502 de nginx' => ['lost', ['status' => 502]],
			'coupure' => ['lost', ['status' => NULL]],
			'délai passé' => ['lost', ['timeout' => TRUE]],
		];

		$results = $this->evaluate('
			const results = {};
			Object.entries(input.cases).forEach(([name, outcome]) => results[name] = Draft.settleNotPaid(outcome));
			emit(results);
		', ['cases' => array_map(fn(array $case): array => $case[1], $cases)], '
			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		foreach($cases as $name => [$expected]) {
			$this->assertEquals($expected, $results[$name], $name);
		}

	}

	/**
	 * Les lignes que la liste des ventes ajoute à celles du serveur : les ventes en cours à leur total gardé, les
	 * ventes qui attendent, qu'on a refusées ou mises de côté à leur règlement, les plus récentes d'abord, une vente
	 * reçue que la liste du serveur affichée ne porte pas, et la vente refusée d'un poste précédent sous la clé de son
	 * service. Chacune porte le nom de son client, et une vente écrite avant le client n'en a pas. Une vente payée se
	 * range à l'heure où elle a été commencée, et à son paiement quand sa ligne a été mise en file sans cette heure.
	 */
	public function testListLines(): void {

		$lines = $this->evaluate('
			const sale = (sequence, state, soldAt, amount) => ({sequence: sequence, state: state, sale: {soldAt: soldAt, payments: [{method: 1, amount: amount}, {method: 2, amount: 100}]}});
			emit(Draft.listLines(
				[{id: 7, createdAt: "2026-10-18 09:10:00", total: 450, customerName: "Martine Dupont"}, {id: 8, createdAt: "2026-10-18 08:50:00", total: 0}],
				[{...sale(1, "queued", "2026-10-18 09:00:00", 200), customerName: "Anatole Vernier"}, sale(2, "refused", "2026-10-18 09:20:00", 300), {...sale(3, "setAside", "2026-10-18 09:30:00", 400), sale: {...sale(3, "setAside", "2026-10-18 09:30:00", 400).sale, createdAt: "2026-10-18 08:45:00"}}, {...sale(4, "sent", "2026-10-18 09:40:00", 500), saleId: 91}, sale(5, "sending", "2026-10-18 08:40:00", 600), {...sale(6, "sent", "2026-10-18 09:50:00", 800), saleId: 92}],
				[91, 17],
				[{...sale(2, "refused", "2026-10-18 09:05:00", 1000), key: "previous"}]
			));
		', setup: '
			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		$this->assertEquals([
			['list' => 'paid', 'id' => 6, 'at' => '2026-10-18 09:50:00', 'price' => 900, 'customerName' => NULL, 'sign' => 'sent', 'key' => NULL],
			['list' => 'paid', 'id' => 2, 'at' => '2026-10-18 09:20:00', 'price' => 400, 'customerName' => NULL, 'sign' => 'refused', 'key' => NULL],
			['list' => 'draft', 'id' => 7, 'at' => '2026-10-18 09:10:00', 'price' => 450, 'customerName' => 'Martine Dupont', 'sign' => NULL, 'key' => NULL],
			['list' => 'paid', 'id' => 2, 'at' => '2026-10-18 09:05:00', 'price' => 1100, 'customerName' => NULL, 'sign' => 'refused', 'key' => 'previous'],
			['list' => 'paid', 'id' => 1, 'at' => '2026-10-18 09:00:00', 'price' => 300, 'customerName' => 'Anatole Vernier', 'sign' => 'queued', 'key' => NULL],
			['list' => 'draft', 'id' => 8, 'at' => '2026-10-18 08:50:00', 'price' => 0, 'customerName' => NULL, 'sign' => NULL, 'key' => NULL],
			['list' => 'paid', 'id' => 3, 'at' => '2026-10-18 08:45:00', 'price' => 500, 'customerName' => NULL, 'sign' => 'setAside', 'key' => NULL],
			['list' => 'paid', 'id' => 5, 'at' => '2026-10-18 08:40:00', 'price' => 700, 'customerName' => NULL, 'sign' => 'queued', 'key' => NULL],
		], $lines);

	}

	/**
	 * La vente qu'un avoir de l'appareil annule et cet avoir se listent barrés (`correctPair`) tant que l'avoir est parti
	 * ou attend de partir. Refusé ou mis de côté, il n'annule rien : ni lui ni sa vente ne le sont. La vente neuve
	 * recréée ne l'est jamais.
	 */
	public function testCorrectPairIsListed(): void {

		$result = $this->evaluate('
			const sale = (sequence, state, values = {}) => ({sequence: sequence, state: state, sale: {soldAt: "2026-11-05 21:2"+ sequence +":00", marketSeal: "s"+ sequence, payments: [{method: 1, amount: 1500}], ...values}});
			const correction = (sequence, state, origin) => sale(sequence, state, {corrects: {sequence: origin, seal: "s"+ origin}, payments: [{method: 1, amount: -1500}]});
			const marks = (sales) => Object.fromEntries(Draft.listLines([], sales, []).map(line => [line.id, line.correctPair === true]));
			emit({
				queued: marks([sale(1, "queued"), correction(2, "queued", 1), sale(3, "queued")]),
				sending: marks([sale(1, "sending"), correction(2, "sending", 1)]),
				refused: marks([sale(1, "queued"), correction(2, "refused", 1)]),
				setAside: marks([sale(1, "queued"), correction(2, "setAside", 1)]),
				sent: marks([{...sale(1, "sent"), saleId: 90}, {...correction(2, "sent", 1), saleId: 91}])
			});
		', setup: '
			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		$this->assertEquals(['1' => TRUE, '2' => TRUE, '3' => FALSE], $result['queued'], 'en file : la vente et son avoir, pas la vente neuve');
		$this->assertEquals(['1' => TRUE, '2' => TRUE], $result['sending'], 'en cours d\'envoi, de même');
		$this->assertEquals(['1' => FALSE, '2' => FALSE], $result['refused'], 'avoir refusé : rien');
		$this->assertEquals(['1' => FALSE, '2' => FALSE], $result['setAside'], 'avoir mis de côté : rien');
		$this->assertEquals(['1' => TRUE, '2' => TRUE], $result['sent'], 'reçus que la liste du serveur ne porte pas encore');

	}

	/**
	 * Une correction scelle son avoir puis la vente neuve dans la même seconde : la liste range la vente neuve au-dessus
	 * de son avoir, par le numéro du poste, que la vente neuve attende de partir ou soit encore en paiement. Le numéro ne
	 * départage que les ventes d'un même service.
	 */
	public function testCorrectionListsTheCreditBeforeTheNewSale(): void {

		$result = $this->evaluate('
			const sale = (sequence, state, at, values = {}) => ({sequence: sequence, state: state, sale: {soldAt: at, createdAt: at, payments: [{method: 1, amount: 1500}], ...values}});
			const correction = (sequence, at, origin) => sale(sequence, "queued", at, {corrects: {sequence: origin, seal: "a"}, payments: [{method: 1, amount: -1500}]});
			const ids = lines => lines.map(line => line.id);
			emit({
				queued: ids(Draft.listLines([], [sale(1, "queued", "2026-11-06 11:47:38"), correction(2, "2026-11-06 11:48:41", 1), sale(3, "queued", "2026-11-06 11:48:41")], [])),
				paying: Draft.listLines([{id: 77, createdAt: "2026-11-06 11:48:41", total: 500}], [sale(1, "queued", "2026-11-06 11:47:38"), correction(2, "2026-11-06 11:48:41", 1)], [], [], [77]).map(line => [line.id, line.draft === true]),
				previous: Draft.listLines([], [sale(2, "queued", "2026-11-06 11:48:41")], [], [{...sale(5, "refused", "2026-11-06 11:48:41"), key: "previous"}]).map(line => [line.id, line.key])
			});
		', setup: '
			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		$this->assertEquals([3, 2, 1], $result['queued'], 'la vente neuve, son avoir, puis l\'origine');
		$this->assertEquals([[77, TRUE], [2, FALSE], [1, FALSE]], $result['paying'], 'la vente neuve en paiement reste au-dessus de l\'avoir');
		$this->assertEquals([[2, NULL], [5, 'previous']], $result['previous'], 'deux services ne se départagent pas par leurs numéros');

	}

	/**
	 * L'annulation est la première moitié de la correction : le magasin écrit l'avoir et avance le poste d'un numéro
	 * dans la même transaction, sans vente en cours quand aucune ne le remplace. Un second avoir sur la même origine ne
	 * s'écrit pas.
	 */
	public function testReverseWritesTheCreditWithoutANewSale(): void {

		$result = $this->evaluate('
			const Store = context.SellingMarketDeviceStore;
			const services = new Map([[JSON.stringify([1, 2, 3]), {key: "k", state: "open", sequence: 4, chainHash: "h4"}]]);
			const sales = [];
			const drafts = [];
			const request = result => ({result: result, onsuccess: null});

			Store.notify = () => null;
			Store.run = (names, mode, callback) => {

				const requests = [];
				const read = result => {
					const value = request(JSON.parse(JSON.stringify(result ?? null)) ?? undefined);
					requests.push(value);
					return value;
				};

				const value = callback({
					service: {get: key => read(services.get(JSON.stringify(key))), put: entry => services.set(JSON.stringify([1, 2, 3]), entry)},
					sale: {index: () => ({getAll: () => read(sales)}), add: sale => sales.push(sale)},
					draft: {add: draft => drafts.push(draft)}
				});

				requests.forEach(request => request.onsuccess?.());

				return Promise.resolve(value);

			};

			const credit = sequence => ({key: "k", sequence: sequence, state: "queued", sale: {marketChainHash: "h"+ sequence, corrects: {sequence: 3, seal: "s"}}});

			Store.correct(poste, {key: "k", sequence: 4, origin: "s"}, credit(5), null)
				.then(written => Store.correct(poste, {key: "k", sequence: 5, origin: "s"}, credit(6), null).then(second => emit({
					written: written,
					second: second,
					sales: sales.map(sale => sale.sequence),
					drafts: drafts.length,
					sequence: services.get(JSON.stringify([1, 2, 3])).sequence
				})));
		', setup: $this->getStoreSetup().'
			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		$this->assertTrue($result['written'], 'l\'avoir s\'écrit');
		$this->assertEquals([5], $result['sales'], 'l\'avoir seul entre dans la file');
		$this->assertEquals(0, $result['drafts'], 'aucune vente en cours ne nait');
		$this->assertEquals(5, $result['sequence'], 'le poste avance d\'un numéro');
		$this->assertFalse($result['second'], 'un second avoir de la même vente ne s\'écrit pas');

	}

	/**
	 * R15c : une vente payée passe dans « Ventes payées » dès « Vente payée », sans attendre la fin de la pastille qui
	 * lui tire son numéro. Elle y est en file, à son heure et à son total, et garde son id de vente en cours, par lequel
	 * elle s'ouvre. Une fois numérotée, l'appareil ne la garde plus en cours et la file la porte seule : elle ne se
	 * liste jamais deux fois, ni ne disparait entre les deux.
	 */
	public function testPayingSaleIsListedPaid(): void {

		$result = $this->evaluate('
			const drafts = [{id: 7, createdAt: "2026-10-18 09:10:00", total: 450, customerName: "Martine Dupont"}, {id: 8, createdAt: "2026-10-18 08:50:00", total: 300}];
			const sealed = {sequence: 4, state: "queued", sale: {createdAt: "2026-10-18 09:10:00", soldAt: "2026-10-18 09:12:00", payments: [{method: 1, amount: 450}]}, customerName: "Martine Dupont"};
			emit({
				paying: Draft.listLines(drafts, [], [], [], [7]),
				sealed: Draft.listLines([drafts[1]], [sealed], [], [], [7]),
				before: Draft.listLines(drafts, [], [])
			});
		', setup: '
			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		$this->assertEquals([
			['list' => 'paid', 'id' => 7, 'at' => '2026-10-18 09:10:00', 'price' => 450, 'customerName' => 'Martine Dupont', 'sign' => 'queued', 'key' => NULL, 'draft' => TRUE],
			['list' => 'draft', 'id' => 8, 'at' => '2026-10-18 08:50:00', 'price' => 300, 'customerName' => NULL, 'sign' => NULL, 'key' => NULL],
		], $result['paying'], 'payée avant son numéro : dans les ventes payées, en file');

		$this->assertEquals([
			['list' => 'paid', 'id' => 4, 'at' => '2026-10-18 09:10:00', 'price' => 450, 'customerName' => 'Martine Dupont', 'sign' => 'queued', 'key' => NULL],
			['list' => 'draft', 'id' => 8, 'at' => '2026-10-18 08:50:00', 'price' => 300, 'customerName' => NULL, 'sign' => NULL, 'key' => NULL],
		], $result['sealed'], 'numérotée : la ligne de la file, à la même heure et au même total');

		$this->assertEquals(['draft', 'draft'], array_column($result['before'], 'list'), 'témoin : sans paiement en cours, les deux ventes sont en cours');

	}

	/**
	 * Une vente mise de côté que le gérant a reprise n'apparait qu'une fois (chantier caisse, lot R10) : la liste du
	 * serveur qui porte la vente née de la reprise la remplace, et tant qu'elle ne la porte pas, l'appareil garde sa
	 * ligne. Le panneau du poste la compte alors parmi les ventes reçues, comme le serveur, réseau coupé compris.
	 */
	public function testResumedSetAsideIsListedOnce(): void {

		$result = $this->evaluate('
			const sale = (sequence, state, values = {}) => ({sequence: sequence, state: state, ...values, sale: {soldAt: "2026-10-24 14:1"+ sequence +":00", payments: [{method: 1, amount: 300}]}});
			const sales = [sale(1, "sent", {saleId: 90}), sale(2, "setAside", {resumedSaleId: 91}), sale(3, "setAside"), sale(4, "queued"), sale(5, "refused")];
			const Queue = vm.runInContext("SellingMarketDeviceQueue", context);
			emit({
				shown: Draft.listLines([], sales, [90, 91]).map(line => line.id),
				notShown: Draft.listLines([], sales, [90]).map(line => line.id),
				received: Queue.countReceived(5, sales),
				receivedBefore: Queue.countReceived(5, sales.map(sale => ({...sale, resumedSaleId: undefined})))
			});
		', setup: '
			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		$this->assertEquals([5, 4, 3], $result['shown'], 'la vente reprise que la liste du serveur porte n\'est pas listée deux fois');
		$this->assertEquals([5, 4, 3, 2], $result['notShown'], 'la liste du serveur sans la reprise : la ligne de l\'appareil reste');
		$this->assertEquals(2, $result['received'], 'reçues : la vente envoyée et la vente reprise');
		$this->assertEquals(1, $result['receivedBefore'], 'témoin : sans la reprise, la mise de côté n\'est pas reçue');

	}

	/**
	 * Le nombre de ventes de l'en-tête et du menu compte les lignes payées comme le serveur compte ses ventes : une vente
	 * refusée ou mise de côté se liste dans « Ventes payées » sans entrer dans le marché, une mise de côté reprise y
	 * entre. Glaçon de la caisse tablette du 19/11, « Ventes 2 » pour une vente et une mise de côté.
	 */
	public function testEnteredLinesAreCountedLikeTheServer(): void {

		$result = $this->evaluate('
			const sale = (sequence, state, values = {}) => ({sequence: sequence, state: state, ...values, sale: {soldAt: "2026-11-19 10:1"+ sequence +":00", payments: [{method: 1, amount: 300}]}});
			const sales = [sale(1, "sent", {saleId: 90}), sale(2, "setAside", {resumedSaleId: 91}), sale(3, "setAside"), sale(4, "queued"), sale(5, "refused"), sale(6, "sending")];
			const lines = Draft.listLines([{id: 7, createdAt: "2026-11-19 10:20:00", total: 450}], sales, []);
			emit(Object.fromEntries(lines.map(line => [line.list +"-"+ line.id, Draft.isEntered(line)])));
		', setup: '
			vm.runInContext(readFileSync('.json_encode(self::QUEUE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		$this->assertEquals([
			'draft-7' => FALSE,
			'paid-6' => TRUE,
			'paid-5' => FALSE,
			'paid-4' => TRUE,
			'paid-3' => FALSE,
			'paid-2' => TRUE,
			'paid-1' => TRUE,
		], $result);

	}

	/**
	 * B1 : un id d'envoi n'entre dans la vente en cours qu'en entier strictement positif. Un id d'une autre forme fait
	 * tomber toute la carte, à l'écriture du verdict comme à la relecture de la base, et rien ne se scelle avec lui.
	 */
	public function testCheckoutIsAPositiveInteger(): void {

		$result = $this->evaluateCharge('
			const result = {};
			for(const id of ["12", 0, -1, 1.5]) {
				const settled = Draft.settleCharge(sale(charges.requested), verdict("sent", id), "sent").draft;
				const copied = Draft.copy(sale({...charges.sent, checkout: id}));
				result[JSON.stringify(id)] = [settled.charge, copied.charge, Draft.payCharge(settled, cardScreen).refused ?? null];
			}
			result.valid = [Draft.settleCharge(sale(charges.requested), verdict("sent"), "sent").draft.charge.checkout];
			emit(result);
		');

		foreach(['"12"', '0', '-1', '1.5'] as $id) {
			$this->assertEquals([NULL, NULL, 'Sale::market.checkout'], $result[$id], 'l\'id '.$id.' fait tomber la carte, et rien ne se paie');
		}

		$this->assertEquals([41], $result['valid'], 'un entier strictement positif s\'écrit');

	}

	/** La carte se garde dans chacun de ses sept états, ses champs typés, et une forme fautive tombe entière. */
	public function testCopyKeepsTheCharge(): void {

		$result = $this->evaluateCharge('
			const result = {};
			for(const [state, charge] of Object.entries(charges)) {
				result[state] = Draft.copy(sale({...charge, reader: String(charge.reader), amount: charge.amount + 0.2})).charge;
			}
			result.unknown = Draft.copy(sale({...charges.sent, state: "refunded"})).charge;
			result.paidWithoutCheckout = Draft.copy(sale({...charges.paid, checkout: null})).charge;
			result.sentWithoutCheckout = Draft.copy(sale({...charges.sent, checkout: null})).charge;
			result.requestedWithCheckout = Draft.copy(sale({...charges.requested, checkout: 41})).charge;
			result.requestedWithoutInstant = Draft.copy(sale({...charges.requested, requestedAt: null})).charge;
			result.lostWithoutCheckout = Draft.copy(sale({...charges.lost, checkout: null})).charge;
			result.older = Draft.copy({...sale(), charge: undefined}).charge;
			emit(result);
		');

		$sent = ['reader' => 21, 'amount' => 300, 'checkout' => 41, 'createdAt' => '2026-10-21 10:52:30', 'requestedAt' => NULL];

		$this->assertEquals(['state' => 'requested', 'reader' => 21, 'amount' => 300, 'checkout' => NULL, 'createdAt' => NULL, 'requestedAt' => 1761043950000], $result['requested']);

		foreach(['sent', 'lost', 'failed', 'found', 'paid', 'attached'] as $state) {
			$this->assertEquals(['state' => $state] + $sent, $result[$state], $state.' se garde, TPE et montant en entiers');
		}

		$this->assertEquals(NULL, $result['paidWithoutCheckout'], 'une carte payée sans id fait tomber la carte');

		$this->assertEquals(NULL, $result['unknown'], 'un état inconnu fait tomber la carte');
		$this->assertEquals(NULL, $result['sentWithoutCheckout'], 'un envoi parti sans id fait tomber la carte');
		$this->assertEquals(NULL, $result['requestedWithCheckout'], 'un id avant toute réponse fait tomber la carte');
		$this->assertEquals(NULL, $result['requestedWithoutInstant'], 'une demande sans son instant fait tomber la carte');
		$this->assertEquals(NULL, $result['lostWithoutCheckout'], 'un résultat perdu sans id fait tomber la carte');
		$this->assertEquals(NULL, $result['older'], 'une vente écrite avant la carte n\'en porte pas');

	}

	/**
	 * C4 : une carte attend, ou son sort est inconnu, en `requested`, `sent` et `lost` seulement. La carte grisée des
	 * autres ventes, la garde du rendu et le bloc du panneau passent par ce seul prédicat. R16 : la vente se fige entière
	 * quand le vendeur doit trancher (`found`, `attached`), ne fige que le montant de la carte quand elle attend ou est
	 * payée, et une carte en cours est celle qui attend ou qu'on a retrouvée.
	 */
	public function testIsCharging(): void {

		$result = $this->evaluateCharge('
			const read = draft => [Draft.isCharging(draft), Draft.isFrozen(draft), Draft.isLocked(draft), Draft.isChargeOpen(draft)];
			const result = {none: read(sale())};
			for(const [state, charge] of Object.entries(charges)) {
				result[state] = read(sale(charge));
			}
			emit(result);
		');

		$this->assertEquals([
			'none' => [FALSE, FALSE, FALSE, FALSE],
			'requested' => [TRUE, FALSE, TRUE, TRUE],
			'sent' => [TRUE, FALSE, TRUE, TRUE],
			'lost' => [TRUE, FALSE, TRUE, TRUE],
			'failed' => [FALSE, FALSE, FALSE, FALSE],
			'found' => [FALSE, TRUE, FALSE, TRUE],
			'paid' => [FALSE, FALSE, TRUE, FALSE],
			'attached' => [FALSE, TRUE, FALSE, FALSE],
		], $result);

	}

	/** R16 : une autre vente qui a une carte en cours retient l'annulation sans id, jamais la vente elle-même. */
	public function testHasChargeOpen(): void {

		$result = $this->evaluateCharge('
			const other = charge => Draft.copy({...sale(charge), id: 8});
			emit({
				alone: Draft.hasChargeOpen([sale(charges.requested)], 7),
				otherSent: Draft.hasChargeOpen([sale(charges.requested), other(charges.sent)], 7),
				otherFound: Draft.hasChargeOpen([sale(), other(charges.found)], 7),
				otherPaid: Draft.hasChargeOpen([sale(), other(charges.paid)], 7),
				otherFailed: Draft.hasChargeOpen([sale(), other(charges.failed)], 7),
				otherAttached: Draft.hasChargeOpen([sale(), other(charges.attached)], 7)
			});
		');

		$this->assertEquals([
			'alone' => FALSE,
			'otherSent' => TRUE,
			'otherFound' => TRUE,
			'otherPaid' => FALSE,
			'otherFailed' => FALSE,
			'otherAttached' => FALSE,
		], $result);

	}

	/**
	 * R16 : un seul envoi par vente, jamais au-delà de ce que les autres règlements laissent à régler, et jamais pendant
	 * qu'une carte attend.
	 */
	public function testRequestChargeRefusals(): void {

		$result = $this->evaluateCharge('
			const split = Draft.apply(sale(), {action: "paymentAdd", method: 1}, cardScreen).draft;
			const cash = Draft.apply(split, {action: "paymentAmount", method: 1, amount: "1"}, cardScreen).draft;
			const card = Draft.apply(cash, {action: "paymentAmount", method: 3, amount: "2"}, cardScreen).draft;
			const excess = Draft.apply(cash, {action: "paymentAmount", method: 3, amount: "2.5"}, cardScreen).draft;
			const request = draft => {
				const requested = Draft.requestCharge(draft, 21, cardScreen, 1761043950000);
				return (requested.refused !== undefined) ? requested.refused : requested.draft.charge.amount;
			};
			emit({
				whole: request(sale()),
				rest: request(card),
				excess: request(excess),
				paid: request(sale(charges.paid)),
				sent: request(sale(charges.sent)),
				requested: request(sale(charges.requested)),
				found: request(sale(charges.found)),
				failed: request(sale(charges.failed))
			});
		');

		$this->assertEquals([
			'whole' => 300,
			'rest' => 200,
			'excess' => 'MarketDevice::chargeExcess',
			'paid' => 'MarketDevice::chargePaid',
			'sent' => 'MarketDevice::chargeFrozen',
			'requested' => 'MarketDevice::chargeFrozen',
			'found' => 'MarketDevice::chargeFrozen',
			'failed' => 300,
		], $result);

	}

	/** R16 : une carte payée ne paie la vente que si ses règlements égalent son total. */
	public function testIsSettled(): void {

		$result = $this->evaluateCharge('
			const split = Draft.apply(sale(charges.paid), {action: "paymentAdd", method: 1}, cardScreen).draft;
			const short = Draft.copy({...sale(charges.paid), payments: [{method: 3, amount: 200}]});
			const completed = Draft.apply(short, {action: "paymentFill", method: 1}, cardScreen).draft;
			emit({whole: Draft.isSettled(sale(charges.paid)), split: Draft.isSettled(split), short: Draft.isSettled(short), completed: Draft.isSettled(completed)});
		');

		$this->assertEquals(['whole' => TRUE, 'split' => TRUE, 'short' => FALSE, 'completed' => TRUE], $result);

	}

	/**
	 * Ce que les règlements disent du bouton d'encaissement : aucun, une carte qui n'est pas encore passée au TPE, un reste,
	 * un trop-perçu ou le compte juste. Une carte payée compte comme un autre moyen.
	 */
	public function testGetPayment(): void {

		$result = $this->evaluateCharge('
			const payment = draft => Draft.getPayment(draft, draft.total, cardScreen);
			const withPayments = (payments, charge = null) => Draft.copy({...sale(charge), payments: payments});
			emit({
				total: sale().total,
				none: payment(withPayments([])),
				card: payment(sale()),
				paid: payment(sale(charges.paid)),
				under: payment(withPayments([{method: 1, amount: 200}])),
				over: payment(withPayments([{method: 1, amount: 500}])),
				cardWithoutReader: Draft.getPayment(sale(), sale().total, {...cardScreen, card: {...cardScreen.card, readers: []}})
			});
		');

		$this->assertEquals([
			'total' => 300,
			'none' => ['state' => 'none', 'amount' => 300],
			'card' => ['state' => 'card', 'amount' => 0],
			'paid' => ['state' => 'equal', 'amount' => 0],
			'under' => ['state' => 'under', 'amount' => 100],
			'over' => ['state' => 'over', 'amount' => 200],
			'cardWithoutReader' => ['state' => 'equal', 'amount' => 0],
		], $result);

	}

	/**
	 * « Corriger le trop-perçu » ramène la dernière ligne au reste, jamais celle d'une carte envoyée ou payée. Une ligne
	 * arrêtée à zéro passe le reste du trop-perçu à celle d'avant, en un seul geste : le second appui ne trouvait plus
	 * rien à corriger (glaçon de la tablette du 19/11, vente 999991117). Sur un total négatif, la ligne descend au total
	 * au lieu de remonter à zéro, où le trop-perçu grandissait.
	 */
	public function testPaymentExcess(): void {

		$result = $this->evaluateCharge('
			const excess = (payments, charge = null, total = 300) => Draft.apply(Draft.copy({...sale(charge), total: total, payments: payments}), {action: "paymentExcess"}, cardScreen).draft.payments;
			emit({
				last: excess([{method: 1, amount: 200}, {method: 2, amount: 300}]),
				floor: excess([{method: 1, amount: 400}, {method: 2, amount: 300}]),
				paid: excess([{method: 1, amount: 200}, {method: 3, amount: 300}], charges.paid),
				negative: excess([{method: 1, amount: -100}], null, -150)
			});
		');

		$this->assertEquals([
			'last' => [['method' => 1, 'amount' => 200], ['method' => 2, 'amount' => 100]],
			'floor' => [['method' => 1, 'amount' => 300], ['method' => 2, 'amount' => 0]],
			'paid' => [['method' => 1, 'amount' => 0], ['method' => 3, 'amount' => 300]],
			'negative' => [['method' => 1, 'amount' => -150]],
		], $result);

	}

	/** Seuls un envoi qui attend la carte et un résultat qui n'arrive plus se relisent par leur id. */
	public function testIsWatched(): void {

		$result = $this->evaluateCharge('
			const result = {none: Draft.isWatched(sale())};
			for(const [state, charge] of Object.entries(charges)) {
				result[state] = Draft.isWatched(sale(charge));
			}
			emit(result);
		');

		$this->assertEquals(['none' => FALSE, 'requested' => FALSE, 'sent' => TRUE, 'lost' => TRUE, 'failed' => FALSE, 'found' => FALSE, 'paid' => FALSE, 'attached' => FALSE], $result);

	}

	/**
	 * R1 de la relecture : la carte demandée porte l'instant de sa demande, et aucun onglet ne la reprend tant que
	 * doCharge peut encore lui répondre.
	 */
	public function testRequestDelay(): void {

		$result = $this->evaluateCharge('
			const requested = Draft.requestCharge(sale(), 21, cardScreen, 1761043950000).draft;
			emit({
				requestedAt: requested.charge.requestedAt,
				during: Draft.getRequestDelay(requested, 1761043950500, 2000),
				end: Draft.getRequestDelay(requested, 1761043952000, 2000),
				after: Draft.getRequestDelay(requested, 1761043953000, 2000),
				sent: Draft.getRequestDelay(sale(charges.sent), 1761043950500, 2000),
				none: Draft.getRequestDelay(sale(), 1761043950500, 2000)
			});
		');

		$this->assertEquals(['requestedAt' => 1761043950000, 'during' => 1500, 'end' => 0, 'after' => 0, 'sent' => 0, 'none' => 0], $result);

	}

	/**
	 * ui 1, R16 : une vente dont le vendeur doit trancher la carte refuse tous les gestes. Une carte qui attend fige la
	 * ligne de la carte, les articles, la remise, l'arrondi et le client ; payée, tout cela sauf le client. Les autres
	 * règlements restent modifiables, et la carte reste sur la vente. Une carte qui n'est pas passée laisse la vente
	 * modifiable, et le premier geste retire son bloc.
	 */
	public function testFrozenRefusesTheGestures(): void {

		$result = $this->evaluateCharge('
			const gestures = [
				{action: "step", parent: 11, delta: 1},
				{action: "remove", parent: 11},
				{action: "discount", discountPercent: "10", discountValue: null},
				{action: "round"},
				{action: "customer", customer: 12, customerName: "Martine Dupont", discount: 0, grid: {}},
				{action: "paymentAdd", method: 1},
				{action: "paymentUpdate", from: 3, method: 1},
				{action: "paymentAmount", method: 3, amount: "2"},
				{action: "paymentRemove", method: 3},
				{action: "paymentFill", method: 3}
			];
			const result = {};
			for(const state of ["requested", "sent", "lost", "found", "paid", "attached", "failed"]) {
				result[state] = gestures.map(gesture => {
					const applied = Draft.apply(sale(charges[state]), gesture, cardScreen);
					return (applied.refused !== undefined) ? applied.refused : (applied.draft.charge?.state ?? null);
				});
			}
			result.paidDiscount = Draft.apply(sale(charges.paid), {action: "customer", customer: 12, customerName: "Martine Dupont", discount: 10, grid: {}}, cardScreen).refused ?? null;
			emit(result);
		');

		foreach(['found', 'attached'] as $state) {
			$this->assertEquals(array_fill(0, 10, 'MarketDevice::chargeFrozen'), $result[$state], $state.' fige la vente');
		}

		$frozen = 'MarketDevice::chargeFrozen';

		foreach(['requested', 'sent', 'lost'] as $state) {
			$this->assertEquals([$frozen, $frozen, $frozen, $frozen, $frozen, $state, $frozen, $frozen, $frozen, $frozen], $result[$state], $state.' ne laisse que les autres règlements');
		}

		$paid = 'MarketDevice::chargePaidFrozen';

		$this->assertEquals([$paid, $paid, $paid, $paid, 'paid', 'paid', $paid, $paid, $paid, $paid], $result['paid'], 'une carte payée laisse le client et les autres règlements');
		$this->assertEquals($paid, $result['paidDiscount'], 'un client dont la remise change le total ne se choisit pas sur une carte payée');

		$this->assertEquals(array_fill(0, 10, NULL), $result['failed'], 'une carte qui n\'est pas passée laisse la vente modifiable, et le geste retire la carte');

	}

	/**
	 * B6, B8 : l'id de l'envoi ne s'écrit sur la carte que par settleCharge(). Un geste de moyen qui en porte un ne le
	 * pose ni sur la carte ni sur le règlement. Une vente relue de la base garde l'id et le TPE d'une ligne déjà payée
	 * (lot R16b), et jette un id qui n'est pas celui d'un envoi.
	 */
	public function testSettleChargeIsTheOnlyWriter(): void {

		$result = $this->evaluateCharge('
			const added = Draft.apply(Draft.apply(sale(), {action: "paymentRemove", method: 3}, cardScreen).draft, {action: "paymentAdd", method: 3, checkout: 41}, cardScreen).draft;
			const updated = Draft.apply(sale(), {action: "paymentUpdate", from: 3, method: 2, checkout: 41}, cardScreen).draft;
			const stored = Draft.copy({...sale(), payments: [{method: 3, amount: 300, checkout: 41, reader: 21}, {method: 2, amount: 100, checkout: "41", reader: 21}]});
			emit({
				added: [added.charge, added.payments],
				updated: [updated.charge, updated.payments],
				stored: stored.payments,
				settled: Draft.settleCharge(sale(charges.requested), verdict("sent"), "sent").draft.charge.checkout
			});
		');

		$this->assertEquals([NULL, [['method' => 3, 'amount' => 300]]], $result['added'], 'un geste de moyen ne pose aucun id');
		$this->assertEquals([NULL, [['method' => 2, 'amount' => 300]]], $result['updated'], 'le changement de moyen non plus');
		$this->assertEquals([['method' => 3, 'amount' => 300, 'checkout' => 41, 'reader' => 21], ['method' => 2, 'amount' => 100]], $result['stored'], 'la vente gardée garde la ligne payée et jette un id mal formé');
		$this->assertEquals(41, $result['settled'], 'settleCharge() écrit l\'id du verdict');

	}

	/**
	 * B6 : la vente ne se paie avec la carte que si le TPE a pu l'accepter, `sent`, `lost` avec un id, ou `found`.
	 * Jamais depuis `requested`, `failed` ni `attached`, et « Vente payée » sur une carte qui n'est pas passée ne scelle
	 * aucun id.
	 */
	public function testPayChargeNeverFromFailed(): void {

		$result = $this->evaluateCharge('
			const result = {};
			for(const [state, charge] of Object.entries(charges)) {
				const paid = Draft.payCharge(sale(charge), cardScreen);
				result[state] = (paid.refused !== undefined) ? paid.refused : [paid.draft.charge, paid.draft.payments];
			}
			result.none = Draft.payCharge(sale(), cardScreen).refused;
			result.lostWithoutCheckout = Draft.payCharge(sale({...charges.lost, checkout: null}), cardScreen).refused ?? null;
			result.failedPaid = Draft.prepare(sale(charges.failed), cardScreen).payments;
			emit(result);
		');

		foreach(['sent', 'lost', 'found', 'paid'] as $state) {
			$this->assertEquals([NULL, [['method' => 3, 'amount' => 300, 'checkout' => 41]]], $result[$state], $state.' paie la carte, qui se retire');
		}

		foreach(['requested', 'failed', 'attached', 'none'] as $state) {
			$this->assertEquals('Sale::market.checkout', $result[$state], $state.' ne paie pas la carte');
		}

		$this->assertEquals('Sale::market.checkout', $result['lostWithoutCheckout'], 'une réponse perdue sans id ne paie rien');
		$this->assertEquals([['method' => 3, 'amount' => 300]], $result['failedPaid'], 'une carte qui n\'est pas passée ne scelle aucun id');

	}

	/** Remarque 2 de l'architecte : un règlement par carte qui n'est plus du montant envoyé fait refuser le paiement. */
	public function testPayChargeChecksTheAmount(): void {

		$result = $this->evaluateCharge('
			emit([
				Draft.payCharge(sale({...charges.sent, amount: 299}), cardScreen).refused ?? null,
				Draft.payCharge(sale({...charges.sent, amount: 300}), cardScreen).refused ?? null
			]);
		');

		$this->assertEquals(['Sale::market.checkout', NULL], $result);

	}

	/** §3.5 : prepare() reporte l'id de l'envoi sur le seul règlement par carte, qui le porte jusqu'au sceau. */
	public function testPrepareCarriesTheCheckout(): void {

		$result = $this->evaluateCharge('
			let draft = sale();
			draft = Draft.apply(draft, {action: "paymentAdd", method: 1}, cardScreen).draft;
			draft = Draft.apply(draft, {action: "paymentAmount", method: 3, amount: "2"}, cardScreen).draft;
			draft = Draft.apply(draft, {action: "paymentAmount", method: 1, amount: "1"}, cardScreen).draft;
			const paid = Draft.payCharge(Draft.copy({...draft, charge: {...charges.sent, amount: 200}}), cardScreen).draft;
			emit(Draft.prepare(paid, cardScreen).payments);
		');

		$this->assertEquals([['method' => 3, 'amount' => 200, 'checkout' => 41], ['method' => 1, 'amount' => 100]], $result);

	}

	/**
	 * Q2 A, C1 : avec un TPE apparié, la carte ne se scelle qu'avec un id d'envoi. Sans TPE, elle se déclare comme un
	 * autre moyen, ce que le serveur accepte toujours.
	 */
	public function testAcceptRefusesACardWithoutCheckout(): void {

		$item = ['parent' => 11, 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL];
		$content = ['discountPercent' => 0, 'discountValue' => 0, 'round' => FALSE, 'items' => [$item]];

		$result = $this->evaluateCharge('
			const withoutReader = {...cardScreen, card: {method: 3, readers: []}};
			emit([
				Draft.accept({...input.content, payments: [{method: 3, amount: 300}]}, cardScreen, 300),
				Draft.accept({...input.content, payments: [{method: 3, amount: 300, checkout: 41}]}, cardScreen, 300),
				Draft.accept({...input.content, payments: [{method: 3, amount: 300, checkout: "12"}]}, cardScreen, 300),
				Draft.accept({...input.content, payments: [{method: 3, amount: 300, checkout: 0}]}, cardScreen, 300),
				Draft.accept({...input.content, payments: [{method: 3, amount: 300}]}, withoutReader, 300),
				Draft.accept({...input.content, payments: [{method: 1, amount: 300}]}, cardScreen, 300)
			]);
		', ['content' => $content]);

		$this->assertEquals(['MarketDevice::chargeRequired', NULL, 'Sale::market.payments', 'Sale::market.payments', NULL, NULL], $result, 'B1 : un id d\'envoi qui n\'est pas un entier strictement positif ne se scelle pas');
		$this->assertTrue(in_array('MarketDevice::chargeRequired', $this->getRefusals(), TRUE), 'l\'écran sait montrer le refus');

	}

	/**
	 * B2 : l'envoi relu sans id se reprend seul quand il attend la carte au même montant. Une carte passée du même
	 * montant attend le geste du vendeur. Un envoi d'un autre montant qui attend sur le TPE s'annule quand aucune vente
	 * de l'appareil ne le porte ni n'attend la réponse de son doCharge (passe ui v3), et tout autre envoi est oublié.
	 */
	public function testRecoverSentAlone(): void {

		$result = $this->evaluateCharge('
			const requested = sale(charges.requested);
			emit({
				sent: Draft.getRecoveredCharge(requested, verdict("sent"), []),
				successful: Draft.getRecoveredCharge(requested, verdict("successful"), []),
				failed: Draft.getRecoveredCharge(requested, verdict("failed"), []),
				attached: Draft.getRecoveredCharge(requested, verdict("attached"), []),
				amount: Draft.getRecoveredCharge(requested, verdict("sent", 41, 250), [], false),
				amountCarried: Draft.getRecoveredCharge(requested, verdict("sent", 41, 250), [41], false),
				amountRequested: Draft.getRecoveredCharge(requested, verdict("sent", 41, 250), [], true),
				amountSuccessful: Draft.getRecoveredCharge(requested, verdict("successful", 41, 250), [], false),
				erased: Draft.getRecoveredCharge(sale(), verdict("sent"), [], false),
				erasedSuccessful: Draft.getRecoveredCharge(sale(), verdict("successful"), [], false)
			});
		');

		$this->assertEquals([
			'sent' => 'sent', 'successful' => 'found', 'failed' => 'none', 'attached' => 'none',
			'amount' => 'cancel', 'amountCarried' => 'none', 'amountRequested' => 'none', 'amountSuccessful' => 'none',
			'erased' => 'cancel', 'erasedSuccessful' => 'none',
		], $result);

	}

	/** §10, point 3 : une carte passée dont l'id est déjà porté par la file ou par une autre vente en cours n'est pas proposée. */
	public function testRecoverRefusesAnIdOfTheQueue(): void {

		$result = $this->evaluateCharge('
			const requested = sale(charges.requested);
			const other = Draft.copy({...sale(charges.found), id: 8});
			const queued = {sale: {payments: [{method: 3, amount: 300, checkout: 41}]}};
			emit({
				queue: Draft.getRecoveredCharge(requested, verdict("successful"), Draft.getCheckouts([], [queued])),
				draft: Draft.getRecoveredCharge(requested, verdict("successful"), Draft.getCheckouts([other], [])),
				free: Draft.getRecoveredCharge(requested, verdict("successful"), Draft.getCheckouts([], [{sale: {payments: [{method: 3, amount: 300, checkout: 40}]}}]))
			});
		');

		$this->assertEquals(['queue' => 'none', 'draft' => 'none', 'free' => 'found'], $result);

	}

	/**
	 * C2 : le poste qui a déjà un envoi en attente mène à la reprise, pas à l'oubli de la carte. Un TPE qui ne reçoit
	 * pas le montant montre son bloc, et les autres refus retirent la carte.
	 */
	public function testChargeSentRecovers(): void {

		$result = $this->evaluate('
			emit({
				chargeSent: Draft.getRefusedCharge(["MarketDevice::chargeSent"], input.unreached),
				readerSent: Draft.getRefusedCharge(["ReaderCheckout::readerSent"], input.unreached),
				readerOffline: Draft.getRefusedCharge(["ReaderCheckout::readerOffline"], input.unreached),
				readerBusy: Draft.getRefusedCharge(["ReaderCheckout::readerBusy"], input.unreached),
				other: Draft.getRefusedCharge(["Sale::market.payments"], input.unreached),
				raw: Draft.getRefusedCharge([], input.unreached),
				withoutTerminal: Draft.getRefusedCharge(["ReaderCheckout::readerOffline"], [])
			});
		', ['unreached' => ['ReaderCheckout::readerOffline', 'ReaderCheckout::readerBusy', 'ReaderCheckout::readerSent']]);

		$this->assertEquals(['chargeSent' => 'recover', 'readerSent' => 'unreached', 'readerOffline' => 'unreached', 'readerBusy' => 'unreached', 'other' => 'erase', 'raw' => 'erase', 'withoutTerminal' => 'erase'], $result, 'les refus d\'un TPE non joint viennent du prestataire');

	}

	/**
	 * C3, D1 : la réponse de doCharge arrivée après son délai. Elle s'écrit si la vente l'attend encore, au même TPE et
	 * au même montant ; elle s'annule si le vendeur est passé à autre chose et que le TPE affiche le montant ; elle
	 * s'ignore sinon, et toujours quand son id est déjà porté par la vente elle-même, par une autre vente en cours ou
	 * par la file, qu'une annulation retirerait à la vente qui l'attend.
	 */
	public function testLateChargeResponse(): void {

		$result = $this->evaluateCharge('
			const request = {reader: 21, amount: 300};
			const requested = sale(charges.requested);
			emit({
				settle: Draft.getLateCharge(requested, request, verdict("sent"), []),
				settleSuccessful: Draft.getLateCharge(requested, request, verdict("successful"), []),
				otherReader: Draft.getLateCharge(requested, {reader: 22, amount: 300}, verdict("sent"), []),
				otherAmount: Draft.getLateCharge(requested, {reader: 21, amount: 250}, verdict("sent"), []),
				erased: Draft.getLateCharge(sale(), request, verdict("sent"), []),
				deleted: Draft.getLateCharge(null, request, verdict("sent"), []),
				erasedSuccessful: Draft.getLateCharge(sale(), request, verdict("successful"), []),
				sentAlready: Draft.getLateCharge(sale(charges.sent), request, verdict("sent", 42), []),
				own: Draft.getLateCharge(sale(charges.sent), request, verdict("sent"), []),
				otherDraft: Draft.getLateCharge(sale(), request, verdict("sent"), Draft.getCheckouts([Draft.copy({...sale(charges.sent), id: 8})], [])),
				queue: Draft.getLateCharge(requested, request, verdict("sent"), Draft.getCheckouts([], [{sale: {payments: [{method: 3, amount: 300, checkout: 41}]}}]))
			});
		');

		$this->assertEquals([
			'settle' => 'settle',
			'settleSuccessful' => 'settle',
			'otherReader' => 'cancel',
			'otherAmount' => 'cancel',
			'erased' => 'cancel',
			'deleted' => 'cancel',
			'erasedSuccessful' => 'ignore',
			'sentAlready' => 'cancel',
			'own' => 'ignore',
			'otherDraft' => 'ignore',
			'queue' => 'ignore',
		], $result);

	}

	/**
	 * B4, ui 2 : une carte déjà comptée n'efface la vente en cours que si c'est la vente scellée de sa propre file, au
	 * même id. Sinon la vente se fige, sans jamais perdre sa carte, et une autre vente en cours n'est pas touchée.
	 */
	public function testAttachedErasesOnlyItsSale(): void {

		$result = $this->evaluateCharge('
			const queued = {sale: {payments: [{method: 3, amount: 300, checkout: 41}]}};
			const sent = sale(charges.sent);
			const witness = Draft.copy({...sale({...charges.sent, checkout: 43}), id: 8});
			const attached = Draft.settleCharge(sent, verdict("attached"), "attached").draft;
			emit({
				queue: Draft.getAttachedCharge(sent, verdict("attached"), [queued]),
				otherQueue: Draft.getAttachedCharge(sent, verdict("attached"), [{sale: {payments: [{method: 3, amount: 300, checkout: 40}]}}]),
				otherId: Draft.getAttachedCharge(sale({...charges.sent, checkout: 42}), verdict("attached"), [queued]),
				none: Draft.getAttachedCharge(sent, verdict("attached"), []),
				attached: attached.charge,
				witness: Draft.getAttachedCharge(witness, verdict("attached"), [queued])
			});
		');

		$this->assertEquals('erase', $result['queue'], 'la vente scellée de la file porte la carte : la vente en cours n\'a plus lieu d\'être');
		$this->assertEquals('attach', $result['otherQueue']);
		$this->assertEquals('attach', $result['otherId']);
		$this->assertEquals('attach', $result['none']);
		$this->assertEquals(['state' => 'attached', 'reader' => 21, 'amount' => 300, 'checkout' => 41, 'createdAt' => '2026-10-21 10:52:30', 'requestedAt' => NULL], $result['attached'], 'la vente se fige, sa carte gardée');
		$this->assertEquals('attach', $result['witness'], 'une autre vente en cours, sous un autre id, n\'est pas effacée');

	}

	/**
	 * ui 1 : une carte qui n'est pas passée garde son bloc au rechargement. « Annuler l'envoi » et « Le TPE a refusé »
	 * retirent la carte sans ce bloc, ce sont les gestes du vendeur.
	 */
	public function testFailedKeepsItsBlock(): void {

		$result = $this->evaluateCharge('
			const failed = Draft.settleCharge(sale(charges.sent), verdict("failed"), "failed").draft;
			emit({
				copied: Draft.copy(failed).charge.state,
				cancelFailed: Draft.getCancelOutcome(verdict("failed")),
				cancelSent: Draft.getCancelOutcome(verdict("sent")),
				cancelSuccessful: Draft.getCancelOutcome(verdict("successful")),
				cancelLost: Draft.getCancelOutcome(null),
				refusedFailed: Draft.getRefusedOutcome(verdict("failed")),
				refusedLost: Draft.getRefusedOutcome(null),
				erased: Draft.setCharge(failed, null).draft.charge
			});
		');

		$this->assertEquals([
			'copied' => 'failed',
			'cancelFailed' => 'erase',
			'cancelSent' => 'keep',
			'cancelSuccessful' => 'settle',
			'cancelLost' => 'keep',
			'refusedFailed' => 'erase',
			'refusedLost' => 'erase',
			'erased' => NULL,
		], $result);

	}

	/**
	 * Point 4 du go : « Le TPE a refusé » annule l'envoi connu, pour ne pas retenir le poste jusqu'au terme de l'envoi.
	 * Si le serveur rend la carte passée, la vente se paie ; sans id, rien ne s'annule.
	 */
	public function testRefusedOnTheReaderCancels(): void {

		$result = $this->evaluateCharge('
			emit({
				cancel: Draft.getRefusedCancel(sale(charges.lost)),
				withoutCheckout: Draft.getRefusedCancel(sale({...charges.lost, checkout: null})),
				successful: Draft.getRefusedOutcome(verdict("successful")),
				failed: Draft.getRefusedOutcome(verdict("failed"))
			});
		');

		$this->assertEquals(['cancel' => 41, 'withoutCheckout' => NULL, 'successful' => 'pay', 'failed' => 'erase'], $result);

	}

	/**
	 * Lot R16 : « Vente annulée » efface la vente qui ne porte aucun règlement, et scelle celle qui en porte une avec
	 * ses règlements, sans la ligne de la carte refusée par le TPE. Une carte en cours ou passée ferme l'annulation.
	 */
	public function testCancel(): void {

		$result = $this->evaluateCharge('
			let empty = Draft.create(poste, 7, "2026-10-21 10:52:00");
			empty = Draft.apply(empty, {action: "step", parent: 11, delta: 1}, cardScreen).draft;
			empty = Draft.apply(empty, {action: "paymentAmount", method: 1, amount: "0"}, cardScreen).draft;
			let mixed = sale(null);
			mixed = Draft.apply(mixed, {action: "paymentAdd", method: 1}, cardScreen).draft;
			mixed = Draft.apply(mixed, {action: "paymentAmount", method: 1, amount: "1"}, cardScreen).draft;
			const failed = Draft.copy({...mixed, charge: charges.failed});
			emit({
				empty: Draft.getCancel(empty, cardScreen),
				cash: Draft.getCancel(sale(null), cardScreen),
				failedAlone: Draft.getCancel(sale(charges.failed), cardScreen),
				failedMixed: Draft.getCancel(failed, cardScreen),
				failedPayments: Draft.prepareCancel(failed, cardScreen).payments,
				failedTotal: Draft.prepareCancel(failed, cardScreen).total,
				sent: Draft.getCancel(sale(charges.sent), cardScreen),
				requested: Draft.getCancel(sale(charges.requested), cardScreen),
				paid: Draft.getCancel(sale(charges.paid), cardScreen)
			});
		');

		$this->assertEquals([
			'empty' => 'erase',
			'cash' => 'cancel',
			'failedAlone' => 'erase',
			'failedMixed' => 'cancel',
			'failedPayments' => [['method' => 1, 'amount' => 100]],
			'failedTotal' => 300,
			'sent' => NULL,
			'requested' => NULL,
			'paid' => NULL,
		], $result);

	}

	/**
	 * Lot R16 : une vente annulée ne demande ni la carte ni un règlement égal au total, mais garde les refus de forme,
	 * et `canceled` ne s'accepte que vrai, comme au serveur.
	 */
	public function testAcceptCanceled(): void {

		$item = ['parent' => 11, 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL];
		$content = ['discountPercent' => 0, 'discountValue' => 0, 'round' => FALSE, 'canceled' => TRUE, 'items' => [$item], 'payments' => [['method' => 1, 'amount' => 100]]];

		$result = $this->evaluate('
			emit({
				canceled: Draft.accept(input.content, screen, 300),
				notCanceled: Draft.accept({...input.content, canceled: undefined}, screen, 300),
				noItem: Draft.accept({...input.content, items: []}, screen, 0)
			});
		', ['content' => $content]);

		$this->assertEquals(NULL, $result['canceled'], 'un règlement partiel scelle une vente annulée');
		$this->assertTrue($result['notCanceled'] !== NULL, 'et se refuse sur une vente payée');
		$this->assertTrue($result['noItem'] !== NULL, 'une vente annulée garde le refus d\'une vente sans ligne');

	}

	/**
	 * Le scénario `$scenario` du lot R16b, joué sur la vente de 3 € de evaluateCharge() dont une première carte de 2 €
	 * est payée (`paid200`, `first`), puis sur la même vente dont le reste est envoyé au TPE (`remainder`), payé
	 * (`paidAgain`) ou refusé (`failedAgain`) sous l'id 42.
	 */
	protected function evaluateRemainder(string $scenario): mixed {

		return $this->evaluateCharge('
			const paid200 = {...charges.paid, amount: 200};
			const first = Draft.copy({...sale(paid200), payments: [{method: 3, amount: 200}]});
			const remainder = Draft.chargeRemainder(first, cardScreen, 1761043960000).draft;
			const paidAgain = Draft.copy({...remainder, charge: {...remainder.charge, state: "paid", checkout: 42, createdAt: "2026-10-21 10:52:40"}});
			const failedAgain = Draft.copy({...remainder, charge: {...remainder.charge, state: "failed", checkout: 42, createdAt: "2026-10-21 10:52:40"}});
			'.$scenario.'
		');

	}

	/**
	 * R16b : « Envoyer le reste au TPE » n'est accepté que sur une carte payée qui laisse un reste, au même TPE, sous
	 * le plafond des règlements. La ligne payée garde son id et son TPE, la ligne du reste naît, et la carte du reste
	 * est demandée : une seule carte attend à la fois.
	 */
	public function testChargeRemainder(): void {

		$result = $this->evaluateRemainder('
			const refusal = (draft, screen = cardScreen) => Draft.chargeRemainder(draft, screen, 1761043960000).refused ?? null;
			const withCharge = charge => Draft.copy({...first, charge: charge});
			emit({
				accepted: [remainder.payments, remainder.charge],
				sent: refusal(withCharge({...charges.sent, amount: 200})),
				requested: refusal(withCharge({...charges.requested, amount: 200})),
				failed: refusal(withCharge({...charges.failed, amount: 200})),
				none: refusal(withCharge(null)),
				whole: refusal(sale(charges.paid)),
				amountChanged: refusal(Draft.copy({...first, payments: [{method: 3, amount: 150}]})),
				cardRemoved: refusal(Draft.copy({...first, payments: [{method: 1, amount: 200}]})),
				readerRemoved: refusal(first, {...cardScreen, card: {...cardScreen.card, readers: [{id: 22, name: "Stand"}]}}),
				ceiling: refusal(first, {...cardScreen, payments: 1}),
				again: [refusal(remainder), Draft.requestCharge(remainder, 21, cardScreen, 1761043970000).refused]
			});
		');

		$this->assertEquals([
			[['method' => 3, 'amount' => 200, 'checkout' => 41, 'reader' => 21], ['method' => 3, 'amount' => 100]],
			['state' => 'requested', 'reader' => 21, 'amount' => 100, 'checkout' => NULL, 'createdAt' => NULL, 'requestedAt' => 1761043960000],
		], $result['accepted'], 'la ligne payée garde son envoi, le reste part au même TPE');
		$this->assertEquals('MarketDevice::chargeFrozen', $result['sent']);
		$this->assertEquals('MarketDevice::chargeFrozen', $result['requested']);
		$this->assertEquals('MarketDevice::chargeRemainder', $result['failed'], 'seule une carte payée envoie son reste');
		$this->assertEquals('MarketDevice::chargeRemainder', $result['none']);
		$this->assertEquals('MarketDevice::chargeRemainder', $result['whole'], 'sans reste, rien à envoyer');
		$this->assertEquals('MarketDevice::chargeRemainderAmount', $result['amountChanged'], 'la ligne de carte ne porte plus le montant payé');
		$this->assertEquals('MarketDevice::chargeRemainderAmount', $result['cardRemoved'], 'la vente n\'a plus de ligne de carte');
		$this->assertEquals('MarketDevice::chargeRemainderReader', $result['readerRemoved'], 'le TPE de la carte payée a été retiré');
		$this->assertEquals('Sale::market.payments', $result['ceiling'], 'un règlement de plus dépasserait le plafond');
		$this->assertEquals(['MarketDevice::chargeFrozen', 'MarketDevice::chargeFrozen'], $result['again'], 'une seule carte attend le TPE');

	}

	/**
	 * R16b : la ligne payée par une carte précédente ne bouge plus. payCharge() n'écrit l'id que sur la ligne du reste,
	 * les gestes de moyen ne touchent que les autres lignes, la vente reste figée et ne s'annule pas, et la ligne payée
	 * fait partie des envois que la vente porte.
	 */
	public function testPaidLineIsUntouched(): void {

		$result = $this->evaluateRemainder('
			const gesture = (draft, gesture) => {
				const applied = Draft.apply(draft, gesture, cardScreen);
				return applied.refused ?? applied.draft.payments;
			};
			const excess = Draft.copy({...paidAgain, payments: [paidAgain.payments[0], {method: 1, amount: 50}, paidAgain.payments[1]]});
			emit({
				payCharge: Draft.payCharge(paidAgain, cardScreen).draft.payments,
				stored: Draft.copy(JSON.parse(JSON.stringify(failedAgain))).payments,
				amount: gesture(failedAgain, {action: "paymentAmount", method: 3, amount: "0.5"}),
				remove: gesture(failedAgain, {action: "paymentRemove", method: 3}),
				update: gesture(failedAgain, {action: "paymentUpdate", from: 3, method: 1}),
				fill: gesture(Draft.copy({...failedAgain, payments: [failedAgain.payments[0], {method: 3, amount: 50}]}), {action: "paymentFill", method: 3}),
				excess: gesture(excess, {action: "paymentExcess"}),
				excessLast: gesture(Draft.copy({...failedAgain, payments: [{method: 1, amount: 250}, failedAgain.payments[0]]}), {action: "paymentExcess"}),
				step: gesture(failedAgain, {action: "step", parent: 11, delta: 1}),
				locked: [Draft.isLocked(failedAgain), Draft.isChargeLocked(failedAgain)],
				cancel: Draft.getCancel(failedAgain, cardScreen),
				checkouts: Draft.getCheckouts([failedAgain], []),
				readerNames: Draft.getReaderNames(paidAgain, cardScreen, true),
				late: Draft.getLateCharge(remainder, {reader: 21, amount: 100}, verdict("successful", 41, 100), []),
				recovered: [Draft.getRecoveredCharge(remainder, verdict("successful", 41, 100), []), Draft.getRecoveredCharge(remainder, verdict("successful", 43, 100), [])]
			});
		');

		$paid = ['method' => 3, 'amount' => 200, 'checkout' => 41, 'reader' => 21];

		$this->assertEquals([$paid, ['method' => 3, 'amount' => 100, 'checkout' => 42]], $result['payCharge'], 'chaque carte garde son envoi');
		$this->assertEquals([$paid, ['method' => 3, 'amount' => 100]], $result['stored'], 'la ligne payée revient de la base avec son TPE');
		$this->assertEquals([$paid, ['method' => 3, 'amount' => 50]], $result['amount']);
		$this->assertEquals([$paid], $result['remove']);
		$this->assertEquals([$paid, ['method' => 1, 'amount' => 100]], $result['update']);
		$this->assertEquals([$paid, ['method' => 3, 'amount' => 100]], $result['fill']);
		$this->assertEquals([$paid, ['method' => 1, 'amount' => 0], ['method' => 3, 'amount' => 100]], $result['excess'], 'le trop-perçu se corrige hors des cartes');
		$this->assertEquals([['method' => 1, 'amount' => 100], $paid], $result['excessLast'], 'même quand la carte du reste a échoué et que la ligne payée vient en dernier');
		$this->assertEquals('MarketDevice::chargePaidFrozen', $result['step'], 'la ligne payée fige les articles');
		$this->assertEquals([TRUE, FALSE], $result['locked']);
		$this->assertEquals(NULL, $result['cancel'], 'une carte payée ne s\'annule pas');
		$this->assertEquals([42, 41], $result['checkouts']);
		$this->assertEquals([41 => 'Comptoir', 42 => 'Comptoir'], $result['readerNames']);
		$this->assertEquals('ignore', $result['late'], 'la première carte ne se reprend pas pour le reste');
		$this->assertEquals(['none', 'found'], $result['recovered']);

	}

	/** L'écran d'une structure dont la caisse propose la cagnotte (moyen 4) à un client qui en a une. */
	protected function getWalletScreen(): array {

		return [
			'methods' => [1, 2, 4],
			'wallet' => 4,
		] + $this->getScreen();

	}

	/** Le scénario `$scenario` joué sur une vente de 6 € à un client qui a une cagnotte (`sale()`, sous `walletScreen`). */
	protected function evaluateWallet(string $scenario): mixed {

		return $this->evaluate('
			const walletScreen = input.walletScreen;
			const sale = (customerWallet = true) => {
				let draft = Draft.create(poste, 7, "2026-11-12 10:04:00");
				draft = Draft.apply(draft, {action: "step", parent: 11, delta: 1}, walletScreen).draft;
				draft = Draft.apply(draft, {action: "step", parent: 11, delta: 1}, walletScreen).draft;
				draft = Draft.apply(draft, {action: "customer", customer: 51, customerName: "Lucie Morel", customerWallet: customerWallet, discount: 0, grid: {}}, walletScreen).draft;
				return Draft.apply(draft, {action: "paymentRemove", method: 1}, walletScreen).draft;
			};

			'.$scenario.'
		', ['walletScreen' => $this->getWalletScreen()]);

	}

	/**
	 * Lot cagnotte-en-ligne : la vente ne garde de la cagnotte que le fait que son client en a une, jamais son solde.
	 * Le client sans cagnotte, ou une vente sans client, ne la porte pas, une vente écrite avant le lot dit qu'elle ne
	 * le sait pas, et la ligne de la cagnotte se recopie comme un autre règlement.
	 */
	public function testCopyKeepsTheWallet(): void {

		$result = $this->evaluateWallet('
			const draft = sale();
			emit({
				customerWallet: [Draft.copy(draft).customerWallet, Draft.copy(sale(false)).customerWallet, Draft.copy({...draft, customer: null}).customerWallet, Draft.copy({...draft, customerWallet: undefined}).customerWallet],
				payments: Draft.copy({...draft, payments: [{method: 4, amount: 600, balance: 1400}]}).payments,
				keys: Object.keys(Draft.copy({...draft, balance: 1400, wallet: {amount: 600}}))
			});
		');

		$this->assertEquals([TRUE, FALSE, FALSE, NULL], $result['customerWallet'], 'une vente écrite avant le lot ne sait pas si son client a une cagnotte');
		$this->assertEquals([['method' => 4, 'amount' => 600]], $result['payments'], 'le solde n\'entre pas dans la ligne');
		$this->assertEquals(FALSE, in_array('balance', $result['keys']), 'le solde n\'entre pas dans la vente');
		$this->assertEquals(FALSE, in_array('wallet', $result['keys']));

	}

	/**
	 * setWallet() pose la ligne de la cagnotte au montant que le vendeur a choisi, y compris la totalité quand elle
	 * fait passer le solde sous zéro, que l'appareil ignore ici, et se refuse sans cagnotte au client ou à la caisse, à
	 * zéro, ou au-delà de ce que les autres règlements laissent à régler. Posée, la ligne ne paie rien : elle suit le
	 * total, se saisit, se complète, se remplace et se retire comme un autre règlement, et ne retient que le client,
	 * dont la cagnotte paiera. Elle ne se pose jamais par l'ajout ou le changement de moyen d'un autre règlement, et un
	 * montant négatif, qui créditerait la cagnotte, se refuse à la saisie comme au paiement.
	 */
	public function testWalletGestures(): void {

		$result = $this->evaluateWallet('
			const draft = sale();
			const full = Draft.setWallet(draft, 600, walletScreen).draft;
			const partial = Draft.setWallet(draft, 450, walletScreen).draft;
			emit({
				total: draft.total,
				full: [full.payments, Draft.getPayment(full, 600, walletScreen).state, Draft.isSettled(full)],
				replaced: Draft.setWallet(partial, 600, walletScreen).draft.payments,
				refused: [
					Draft.setWallet(sale(false), 600, walletScreen).refused,
					Draft.setWallet(draft, 600, {...walletScreen, wallet: null}).refused,
					Draft.setWallet(draft, 600, {...walletScreen, methods: [1, 2]}).refused,
					Draft.setWallet(draft, 0, walletScreen).refused,
					Draft.setWallet(draft, 601, walletScreen).refused,
					Draft.setWallet(draft, 4.5, walletScreen).refused,
					Draft.setWallet({...draft, payments: [{method: 1, amount: 200}]}, 401, walletScreen).refused
				],
				followed: [
					Draft.apply(full, {action: "step", parent: 11, delta: 1}, walletScreen),
					Draft.apply(full, {action: "remove", parent: 11}, walletScreen),
					Draft.apply(full, {action: "discount", discountPercent: "10", discountValue: ""}, walletScreen)
				].map(applied => applied.refused ?? [applied.draft.total, applied.draft.payments]),
				customer: [
					Draft.apply(full, {action: "customer", customer: null}, walletScreen).refused,
					Draft.apply(full, {action: "customer", customer: 52, customerName: "Anatole Morel", customerWallet: true, discount: 0, grid: {}}, walletScreen).refused
				],
				walletPayment: [
					Draft.apply(full, {action: "paymentAmount", method: 4, amount: "1"}, walletScreen),
					Draft.apply(full, {action: "paymentUpdate", from: 4, method: 1}, walletScreen),
					Draft.apply(partial, {action: "paymentFill", method: 4}, walletScreen)
				].map(applied => applied.refused ?? applied.draft.payments),
				walletRefused: [
					Draft.apply(full, {action: "paymentAmount", method: 4, amount: "-1"}, walletScreen).refused,
					Draft.apply(Draft.apply(draft, {action: "paymentAdd", method: 1}, walletScreen).draft, {action: "paymentUpdate", from: 1, method: 4}, walletScreen).refused,
					Draft.apply(draft, {action: "paymentFill", method: 4}, walletScreen).refused,
					Draft.apply(draft, {action: "paymentAdd", method: 4}, walletScreen).refused
				],
				pay: [
					Draft.acceptWalletPay(full, walletScreen),
					Draft.acceptWalletPay(draft, walletScreen),
					Draft.acceptWalletPay({...full, payments: [{method: 4, amount: -100}]}, walletScreen),
					Draft.acceptWalletPay({...full, payments: [{method: 4, amount: 0}]}, walletScreen),
					Draft.acceptWalletPay({...full, payments: [{method: 4, amount: 0}, {method: 1, amount: full.total}]}, walletScreen),
					Draft.acceptWalletPay({...full, payments: [{method: 4, amount: 0}, {method: 1, amount: full.total - 100}]}, walletScreen),
					Draft.acceptWalletPay({...full, total: 0, payments: [{method: 4, amount: 0}, {method: 1, amount: 0}]}, walletScreen),
					Draft.acceptWalletPay({...full, payments: [{method: 4, amount: -100}]}, {...walletScreen, wallet: null})
				],
				excessWallet: Draft.apply({...partial, payments: [{method: 1, amount: 300}, ...partial.payments]}, {action: "paymentExcess"}, walletScreen).draft.payments,
				removedByGesture: Draft.apply(full, {action: "paymentRemove", method: 4}, walletScreen).draft.payments,
				partial: [partial.payments, Draft.getPayment(partial, 600, walletScreen)],
				others: Draft.apply(partial, {action: "paymentAdd", method: 1}, walletScreen).draft.payments,
				excess: Draft.apply({...partial, payments: [...partial.payments, {method: 1, amount: 300}]}, {action: "paymentExcess"}, walletScreen).draft.payments,
				free: Draft.apply(draft, {action: "step", parent: 11, delta: 1}, walletScreen).refused ?? null
			});
		');

		$this->assertEquals(600, $result['total']);
		$this->assertEquals([[['method' => 4, 'amount' => 600]], 'equal', TRUE], $result['full'], 'la cagnotte règle tout, et la vente se paie');
		$this->assertEquals([['method' => 4, 'amount' => 600]], $result['replaced'], 'une seule ligne de cagnotte');

		$this->assertEquals([
			'MarketDevice::walletRefused', 'MarketDevice::walletRefused', 'MarketDevice::walletRefused',
			'Payment::amountIncludingVat.check', 'Payment::amountIncludingVat.check', 'Payment::amountIncludingVat.check', 'Payment::amountIncludingVat.check'
		], $result['refused']);

		$this->assertEquals([
			[900, [['method' => 4, 'amount' => 900]]],
			[0, [['method' => 4, 'amount' => 0]]],
			[540, [['method' => 4, 'amount' => 540]]],
		], $result['followed'], 'les articles et la remise changent, et la ligne de la cagnotte suit le total comme un règlement seul');
		$this->assertEquals(['MarketDevice::walletCustomer', 'MarketDevice::walletCustomer'], $result['customer'], 'le client dont la cagnotte paiera ne se retire ni ne se change');
		$this->assertEquals([
			[['method' => 4, 'amount' => 100]],
			[['method' => 1, 'amount' => 600]],
			[['method' => 4, 'amount' => 600]],
		], $result['walletPayment'], 'la ligne se saisit, se remplace par un autre moyen et se complète');
		$this->assertEquals([
			'Payment::amountIncludingVat.check', 'MarketDevice::walletRefused', 'MarketDevice::walletRefused', 'MarketDevice::walletRefused',
		], $result['walletRefused'], 'un montant négatif, et la ligne posée hors de setWallet()');
		$this->assertEquals([NULL, NULL, 'MarketDevice::walletAmount', 'MarketDevice::walletAmount', NULL, 'MarketDevice::walletAmount', 'MarketDevice::walletAmount', NULL], $result['pay'], 'une ligne négative ne se paie pas, ni une ligne nulle que la vente scellerait : à côté d un règlement qui couvre la vente, elle part sans elle');
		$this->assertEquals([['method' => 1, 'amount' => 300], ['method' => 4, 'amount' => 300]], $result['excessWallet'], 'le trop-perçu se corrige sur la dernière ligne, celle de la cagnotte comprise');
		$this->assertEquals([], $result['removedByGesture'], 'la ligne se retire comme un autre règlement, rien n\'a été débité');

		$this->assertEquals([[['method' => 4, 'amount' => 450]], ['state' => 'under', 'amount' => 150]], $result['partial'], 'le solde débité laisse le reste à régler');
		$this->assertEquals([['method' => 4, 'amount' => 450], ['method' => 1, 'amount' => 150]], $result['others'], 'les autres moyens règlent le reste');
		$this->assertEquals([['method' => 4, 'amount' => 450], ['method' => 1, 'amount' => 150]], $result['excess'], 'le trop-perçu se corrige sur la dernière ligne');
		$this->assertEquals(NULL, $result['free'], 'sans ligne de cagnotte, la vente reste modifiable');

	}

	/**
	 * Glaçon de la tablette du 19/11, vente 999991117 : la cagnotte règle 6 €, les espèces 2 €, puis le total tombe à
	 * 3 €. « Corriger le trop-perçu » ramenait les espèces à zéro et s'arrêtait là : le second appui ne changeait rien, la
	 * cagnotte restait au-dessus du total et le solde annoncé était celui d'un débit de 6 €. La correction passe aux
	 * lignes d'avant tant que les règlements dépassent le total, et la cagnotte ne règle plus que le total, comme
	 * `PaymentMarketLib::boundFill()` en ligne. Ce que la cagnotte débitera, et donc ce qui restera sur son solde, est
	 * celui de la vente corrigée, la seule qui se paie.
	 */
	public function testWalletExcess(): void {

		$result = $this->evaluateWallet('
			const over = Draft.apply(Draft.copy({...sale(), payments: [{method: 4, amount: 600}, {method: 1, amount: 200}]}), {action: "step", parent: 11, delta: -1}, walletScreen).draft;
			const once = Draft.apply(over, {action: "paymentExcess"}, walletScreen).draft;
			const twice = Draft.apply(once, {action: "paymentExcess"}, walletScreen).draft;
			const before = Draft.apply(Draft.copy({...over, payments: [{method: 1, amount: 200}, {method: 4, amount: 600}]}), {action: "paymentExcess"}, walletScreen).draft;
			const negative = payments => Draft.apply(Draft.copy({...sale(), total: -100, payments: payments}), {action: "paymentExcess"}, walletScreen).draft;
			const negativeWallet = negative([{method: 4, amount: 200}]);
			const negativeCash = negative([{method: 4, amount: 200}, {method: 1, amount: 0}]);
			emit({
				negativeWallet: [negativeWallet.payments, Draft.getWalletDebit(negativeWallet, walletScreen)],
				negativeCash: [negativeCash.payments, Draft.getPayment(negativeCash, negativeCash.total, walletScreen).state],
				over: [over.total, over.payments, Draft.getWalletDebit(over, walletScreen)],
				once: [once.payments, Draft.getPayment(once, once.total, walletScreen), Draft.acceptWalletPay(once, walletScreen), Draft.getWalletDebit(once, walletScreen)],
				twice: twice.payments,
				before: before.payments,
				debit: [Draft.getWalletDebit(Draft.setWallet(sale(), 450, walletScreen).draft, walletScreen), Draft.getWalletDebit(sale(), walletScreen)]
			});
		');

		$this->assertEquals([300, [['method' => 4, 'amount' => 600], ['method' => 1, 'amount' => 200]], 300], $result['over'], 'avant la correction, la cagnotte débitera ce que la vente corrigée lui laisse');
		$this->assertEquals([
			[['method' => 4, 'amount' => 300], ['method' => 1, 'amount' => 0]],
			['state' => 'equal', 'amount' => 0],
			NULL,
			300
		], $result['once'], 'un seul appui : les espèces à zéro, la cagnotte au total, et la vente se paie');
		$this->assertEquals([['method' => 4, 'amount' => 300], ['method' => 1, 'amount' => 0]], $result['twice'], 'le second appui ne trouve plus rien à corriger');
		$this->assertEquals([['method' => 1, 'amount' => 200], ['method' => 4, 'amount' => 100]], $result['before'], 'la cagnotte en dernière ligne règle ce que les espèces laissent');
		$this->assertEquals([450, NULL], $result['debit'], 'sans trop-perçu, la ligne de la cagnotte, et rien sans elle');
		$this->assertEquals([[['method' => 4, 'amount' => 0]], 0], $result['negativeWallet'], 'sur un total négatif, la cagnotte s\'arrête à zéro, sans devenir un recrédit');
		$this->assertEquals([[['method' => 4, 'amount' => 0], ['method' => 1, 'amount' => -100]], 'equal'], $result['negativeCash'], 'sur un total négatif, la cagnotte à zéro, les espèces rendent le total, en un seul appui');

	}

	/**
	 * Le menu d'un règlement propose la cagnotte à sa place : setWalletFrom() retire ce règlement et pose la ligne de la
	 * cagnotte sous les mêmes refus que setWallet(), au montant que getWalletAmount() lui donne, la part du règlement
	 * remplacé et ce qui reste à régler. Le règlement d'une carte envoyée reste, et la cagnotte ne se remplace pas
	 * elle-même.
	 */
	public function testWalletReplacesAPayment(): void {

		$result = $this->evaluateWallet('
			const draft = Draft.apply(sale(), {action: "paymentAdd", method: 1}, walletScreen).draft;
			const partial = {...draft, payments: [{method: 1, amount: 200}, {method: 2, amount: 100}]};
			const charged = {...draft, payments: [{method: 1, amount: 600, checkout: 77}]};
			emit({
				amounts: [
					Draft.getWalletAmount(draft, null, walletScreen),
					Draft.getWalletAmount(draft, 1, walletScreen),
					Draft.getWalletAmount(partial, 1, walletScreen),
					Draft.getWalletAmount(charged, 1, walletScreen)
				],
				full: Draft.setWalletFrom(draft, 1, 600, walletScreen).draft.payments,
				partial: Draft.setWalletFrom(partial, 1, 500, walletScreen).draft.payments,
				refused: [
					Draft.setWalletFrom(draft, 2, 600, walletScreen).refused,
					Draft.setWalletFrom(draft, 4, 600, walletScreen).refused,
					Draft.setWalletFrom(charged, 1, 600, walletScreen).refused,
					Draft.setWalletFrom({...draft, customerWallet: false}, 1, 600, walletScreen).refused,
					Draft.setWalletFrom(partial, 1, 501, walletScreen).refused
				],
				untouched: draft.payments
			});
		');

		$this->assertEquals([0, 600, 500, 0], $result['amounts'], 'la cagnotte prend la part du règlement remplacé et ce qui reste, jamais une carte envoyée');
		$this->assertEquals([['method' => 4, 'amount' => 600]], $result['full'], 'le règlement remplacé se retire');
		$this->assertEquals([['method' => 2, 'amount' => 100], ['method' => 4, 'amount' => 500]], $result['partial'], 'les autres règlements restent');
		$this->assertEquals([
			'MarketDevice::walletRefused', 'MarketDevice::walletRefused', 'MarketDevice::walletRefused', 'MarketDevice::walletRefused',
			'Payment::amountIncludingVat.check'
		], $result['refused'], 'un moyen que la vente ne règle pas, la cagnotte elle-même, une carte envoyée, un client sans cagnotte, un montant au-delà du dû');
		$this->assertEquals([['method' => 1, 'amount' => 600]], $result['untouched'], 'la vente de départ ne change pas');

	}

	/**
	 * Le client relu après le panneau du bureau ouvert depuis la caisse : la vente apprend qu'il a une cagnotte, et
	 * reprend son nom et son adresse quand la fiche a été modifiée (lot caisse-sans-remontage). Une réponse sans nom
	 * garde celui de la vente. Un autre client choisi entre-temps garde ce que la vente savait du sien.
	 */
	public function testCustomerReadAfterTheBureauPanel(): void {

		$result = $this->evaluateWallet('
			const draft = sale(false);
			const card = draft => [draft.customerName, draft.customerEmail, draft.customerWallet];
			emit({
				enabled: Draft.setCustomerRead(draft, 51, {wallet: true}).draft.customerWallet,
				other: Draft.setCustomerRead(draft, 52, {wallet: true}).draft.customerWallet,
				disabled: Draft.setCustomerRead(sale(), 51, {wallet: false}).draft.customerWallet,
				untouched: draft.customerWallet,
				renamed: card(Draft.setCustomerRead(draft, 51, {wallet: false, name: "Lucie Morel-Petit", email: true}).draft),
				nameless: card(Draft.setCustomerRead(draft, 51, {wallet: true}).draft),
				otherRenamed: card(Draft.setCustomerRead(draft, 52, {wallet: true, name: "Anatole Vernier", email: true}).draft)
			});
		');

		$this->assertEquals(['Lucie Morel-Petit', TRUE, FALSE], $result['renamed'], 'la vente prend le nom et l\'adresse relus');
		$this->assertEquals(['Lucie Morel', FALSE, TRUE], $result['nameless'], 'une réponse sans nom garde celui de la vente');
		$this->assertEquals(['Lucie Morel', FALSE, FALSE], $result['otherRenamed'], 'la fiche d\'un autre client ne touche pas la vente');

		unset($result['renamed'], $result['nameless'], $result['otherRenamed']);

		$this->assertEquals(['enabled' => TRUE, 'other' => FALSE, 'disabled' => FALSE, 'untouched' => FALSE], $result);

	}

	/**
	 * La vente scelle la ligne de la cagnotte comme un autre règlement, que la réception débite. Une vente annulée ne
	 * la garde pas : rien n'a été débité.
	 */
	public function testWalletSeal(): void {

		$result = $this->evaluateWallet('
			const draft = sale();
			const full = Draft.setWallet(draft, 600, walletScreen).draft;
			const partial = Draft.apply(Draft.setWallet(draft, 450, walletScreen).draft, {action: "paymentAdd", method: 1}, walletScreen).draft;
			const content = draft => {
				const prepared = Draft.prepare(draft, walletScreen);
				return {discountPercent: draft.discountPercent, discountValue: draft.discountValue, round: draft.round, customer: draft.customer, items: prepared.items, payments: prepared.payments};
			};
			emit({
				prepared: Draft.prepare(full, walletScreen).payments,
				accept: Draft.accept(content(full), walletScreen, 600),
				cancel: [Draft.getCancel(full, walletScreen), Draft.getCancel(partial, walletScreen), Draft.getCancelPayments(partial, walletScreen)]
			});
		');

		$this->assertEquals([['method' => 4, 'amount' => 600]], $result['prepared']);
		$this->assertEquals(NULL, $result['accept']);
		$this->assertEquals(['erase', 'cancel', [['method' => 1, 'amount' => 150]]], $result['cancel'], 'une vente annulée ne garde pas la ligne de la cagnotte');

	}

}
?>
