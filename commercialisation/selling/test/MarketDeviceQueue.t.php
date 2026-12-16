<?php
namespace selling;

/**
 * Les décisions de la file d'un poste de caisse (chantier caisse, lot L3c-file), jouées sous node depuis
 * `marketDeviceQueue.js`, le module que la caisse charge : l'état d'une vente après chaque envoi, l'ordre strict des
 * envois, l'attente croissante, ce qui retient la déconnexion et le rendu, et ce que montre la marque.
 *
 * IndexedDB, les verrous, le canal et `confirm()` n'existent pas sous node : ce qui les emploie s'éprouve dans
 * Chrome, par la console.
 *
 * Lancement : dev/test package=selling file=MarketDeviceQueue
 */
class MarketDeviceQueueTest extends \Test {

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceQueue.js';
	const SALE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceSale.js';
	const STORE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceStore.js';
	const TICKET = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceTicket.js';
	const DEVICE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDevice.js';
	const SEND = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceSend.js';
	const DRAFT = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceDraft.js';

	const NOW = 1_000_000;

	/** Le module joue `$scenario` sur `$input`, que le scénario lit dans `input`, et rend ce qu'il passe à `emit()`. */
	protected function evaluate(string $scenario, array $input = [], string $setup = ''): mixed {

		return MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const Queue = SellingMarketDeviceQueue;
			'.$scenario.'
		', json_encode($input + ['now' => self::NOW], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceQueue', setup: $setup);

	}

	public function testSealedDraftIsNotTheCorrectionWrittenWithIt(): void {

		$correction = $this->getSale(2, ['sale' => ['marketSequence' => 2, 'createdAt' => self::NOW, 'corrects' => ['sequence' => 1, 'seal' => 'x']]]);
		$sale = $this->getSale(3, ['sale' => ['marketSequence' => 3, 'createdAt' => self::NOW]]);

		$result = $this->evaluate('
			emit({
				found: Queue.findFromDraft([input.correction, input.sale], input.now).sale.marketSequence,
				alone: Queue.findFromDraft([input.correction], input.now)
			});
		', ['correction' => $correction, 'sale' => $sale, 'now' => self::NOW]);

		$this->assertEquals(3, $result['found']);
		$this->assertEquals(NULL, $result['alone']);

	}

	/**
	 * Une correction se juge sur l'état de l'entrée : reçue ou en file, sans remplacement en attente, sans avoir déjà
	 * écrit, même refusé. Un ticket sorti ne l'empêche pas, l'avoir ne touchant pas à la vente (décidé le 2026-11-06). L'origine ne se montre annulée que par un avoir qui n'est ni refusé ni mis de côté.
	 */
	public function testCorrectIsJudgedOnTheEntry(): void {

		$origin = $this->getSale(1, ['state' => 'sent', 'sale' => ['marketSequence' => 1, 'marketSeal' => 'x']]);
		$correction = fn(string $state) => $this->getSale(2, ['state' => $state, 'sale' => ['marketSequence' => 2, 'corrects' => ['sequence' => 1, 'seal' => 'x']]]);

		$result = $this->evaluate('
			emit({
				accepted: Object.fromEntries(Object.entries(input.sales).map(([name, sale]) => [name, Queue.acceptCorrect(sale, input.neighbours[name] ?? [])])),
				corrected: Object.fromEntries(Object.entries(input.corrections).map(([name, sale]) => [name, Queue.isCorrected([sale], "x")])),
				other: Queue.isCorrected([input.corrections.queued], "y"),
				otherAccepted: Queue.acceptCorrect({...input.sales.sent, sale: {marketSequence: 1, marketSeal: "y"}}, [input.corrections.queued])
			});
		', [
			'sales' => [
				'sent' => $origin,
				'queued' => ['state' => 'queued'] + $origin,
				'sending' => ['state' => 'sending'] + $origin,
				'refused' => ['state' => 'refused'] + $origin,
				'setAside' => ['state' => 'setAside'] + $origin,
				'canceled' => ['sale' => ['marketSequence' => 1, 'canceled' => TRUE]] + $origin,
				'ticket' => ['ticketAt' => self::NOW] + $origin,
				'correction' => $correction('sent'),
				'alreadySent' => $origin,
				'alreadyRefused' => $origin,
			],
			'neighbours' => [
				'alreadySent' => [$correction('sent')],
				'alreadyRefused' => [$correction('refused')],
			],
			'corrections' => [
				'queued' => $correction('queued'),
				'sending' => $correction('sending'),
				'sent' => $correction('sent'),
				'refused' => $correction('refused'),
				'setAside' => $correction('setAside'),
			],
		]);

		$this->assertEquals([
			'sent' => TRUE, 'queued' => TRUE, 'sending' => TRUE,
			'refused' => FALSE, 'setAside' => FALSE, 'canceled' => FALSE, 'ticket' => TRUE, 'correction' => FALSE,
			'alreadySent' => FALSE, 'alreadyRefused' => FALSE,
		], $result['accepted']);

		$this->assertEquals(['queued' => TRUE, 'sending' => TRUE, 'sent' => TRUE, 'refused' => FALSE, 'setAside' => FALSE], $result['corrected']);
		$this->assertFalse($result['other'], 'un avoir ne vaut que pour la vente qu\'il scelle, même sous le numéro d\'une vente d\'un autre poste (lot G2i)');
		$this->assertTrue($result['otherAccepted'], 'la vente de ce numéro qu\'il ne scelle pas se corrige encore');

	}

	/** Une vente de la file, `queued` par défaut. */
	protected function getSale(int $sequence, array $properties = []): array {

		return $properties + [
			'key' => '0f3b6d21-8c4a-4e7f-b9d2-5a1c3e7f9b08',
			'sequence' => $sequence,
			'state' => 'queued',
			'attempts' => 0,
			'retryAt' => 0,
			'disconnected' => FALSE,
			'sale' => ['marketSequence' => $sequence],
		];

	}

	/**
	 * S3 : seul `show` refuse une vente. Une requête rejetée, quel que soit son statut, un délai passé, une réponse
	 * illisible et chaque `keep` la gardent en file, sans jamais la refuser : une garde de la route (drapeau retiré,
	 * droit perdu, marché introuvable) ne tient pas à la vente, et une vente refusée ne s'efface pas.
	 */
	public function testOnlyShowRefusesASale(): void {

		$outcomes = [
			'received' => ['verdict' => 'received', 'sale' => 91],
			'setAside' => ['verdict' => 'setAside'],
			'show' => ['verdict' => 'show'],
			'keep' => ['verdict' => 'keep'],
			'keep, session perdue' => ['verdict' => 'keep', 'disconnected' => TRUE],
			'400' => ['status' => 400],
			'403' => ['status' => 403],
			'404' => ['status' => 404],
			'412' => ['status' => 412],
			'500' => ['status' => 500],
			'coupure' => ['status' => NULL],
			'délai passé' => ['timeout' => TRUE],
			'verdict inconnu' => ['verdict' => 'other'],
		];

		$result = $this->evaluate('
			const settled = {};
			for(const [name, outcome] of Object.entries(input.outcomes)) {
				settled[name] = Queue.settle(input.sale, outcome, input.now);
			}
			emit(settled);
		', ['sale' => $this->getSale(1), 'outcomes' => $outcomes]);

		$this->assertEquals(['sent', 91, FALSE], [$result['received']['state'], $result['received']['saleId'], $result['received']['disconnected']], 'une vente reçue quitte la file et garde l\'id du serveur');
		$this->assertEquals('setAside', $result['setAside']['state']);
		$this->assertEquals('refused', $result['show']['state']);

		foreach(array_diff(array_keys($outcomes), ['received', 'setAside', 'show']) as $name) {

			$this->assertEquals('queued', $result[$name]['state'], $name);
			$this->assertEquals(1, $result[$name]['attempts'], $name);
			$this->assertEquals(self::NOW + 2000, $result[$name]['retryAt'], $name);
			$this->assertEquals($name === 'keep, session perdue', $result[$name]['disconnected'], $name);

		}

	}

	/** Chaque refus que le serveur fait garder (SEND_KEEP) se renvoie, et un refus montré reste sur l'appareil. */
	public function testVerdictsOfTheServerAreApplied(): void {

		$verdicts = [];

		foreach(array_merge(MarketDeviceLib::SEND_KEEP, ['Sale::market.items', 'MarketDevice::unsealed']) as $fail) {

			$fw = new \FailWatch();

			[$class, $name] = explode('::', $fail);
			('\\selling\\'.$class)::fail($name);

			$verdicts[$fail] = MarketDeviceLib::getSendVerdict($fw, new Sale());

		}

		$result = $this->evaluate('
			const states = {};
			for(const [fail, verdict] of Object.entries(input.verdicts)) {
				states[fail] = Queue.settle(input.sale, {verdict: verdict, disconnected: fail === "MarketDevice::disconnected"}, input.now).state;
			}
			emit(states);
		', ['sale' => $this->getSale(1), 'verdicts' => $verdicts]);

		foreach(MarketDeviceLib::SEND_KEEP as $fail) {
			$this->assertEquals('queued', $result[$fail], $fail);
		}

		$this->assertEquals('refused', $result['Sale::market.items']);
		$this->assertEquals('refused', $result['MarketDevice::unsealed']);

	}

	/** L'attente double à chaque renvoi, de 2 s jusqu'à 60 s, et ne descend jamais. */
	public function testBackoffDoublesUpToItsBound(): void {

		$result = $this->evaluate('
			emit([1, 2, 3, 4, 5, 6, 7, 12].map(attempts => Queue.getBackoff(attempts)));
		');

		$this->assertEquals([2000, 4000, 8000, 16000, 32000, 60000, 60000, 60000], $result);

	}

	/**
	 * Lot R8 : une requête de la caisse sans json n'est un refus que sur un 4xx, et une erreur du serveur que sur un
	 * 5xx que l'application émet. Sans réponse, sur une page de nginx (502, 503, 504) ou sur une page en 200 ou en 3xx
	 * qui n'est pas du json, un portail par exemple, personne de l'application n'a répondu : c'est une coupure.
	 */
	public function testOnlyTheApplicationAnswers(): void {

		$expected = [
			'sans réponse' => [NULL, 'unanswered'],
			'200 illisible' => [200, 'unanswered'],
			'302 illisible' => [302, 'unanswered'],
			'400' => [400, 'refused'],
			'403' => [403, 'refused'],
			'404' => [404, 'refused'],
			'408' => [408, 'refused'],
			'429' => [429, 'failed'],
			'500' => [500, 'failed'],
			'501' => [501, 'failed'],
			'502' => [502, 'unanswered'],
			'503' => [503, 'unanswered'],
			'504' => [504, 'unanswered'],
		];

		$result = $this->evaluate('
			emit(Object.fromEntries(Object.entries(input.statuses).map(([name, status]) => [name, Queue.getFailure(status)])));
		', ['statuses' => array_map(fn(array $case) => $case[0], $expected)]);

		foreach($expected as $name => [, $failure]) {
			$this->assertEquals($failure, $result[$name], $name);
		}

	}

	/**
	 * S4 : la file part dans l'ordre strict des numéros. La tête qui attend fait attendre la suivante, même prête ;
	 * seuls `force` (le rendu, la déconnexion) lève l'attente, et seule une vente refusée ou mise de côté se saute.
	 * Une session perdue suspend la file entière.
	 */
	public function testQueueKeepsItsOrder(): void {

		$cases = [
			'tête en attente' => [$this->getSale(2, ['retryAt' => self::NOW + 5000, 'attempts' => 2]), $this->getSale(3)],
			'tête prête' => [$this->getSale(3), $this->getSale(2)],
			'tête en envoi' => [$this->getSale(2, ['state' => 'sending']), $this->getSale(3)],
			'tête suspendue' => [$this->getSale(2, ['disconnected' => TRUE]), $this->getSale(3)],
			'refusée et mise de côté sautées' => [$this->getSale(1, ['state' => 'refused']), $this->getSale(2, ['state' => 'setAside']), $this->getSale(3, ['retryAt' => self::NOW + 1])],
			'rien à envoyer' => [$this->getSale(1, ['state' => 'refused']), $this->getSale(2, ['state' => 'sent', 'saleId' => 91])],
		];

		$result = $this->evaluate('
			const next = {};
			for(const [name, sales] of Object.entries(input.cases)) {
				next[name] = [Queue.getNext(sales, input.now), Queue.getNext(sales, input.now, true)];
			}
			emit(next);
		', ['cases' => $cases]);

		$this->assertEquals(['wait' => 5000], $result['tête en attente'][0], 'la vente 3, prête, ne passe pas devant');
		$this->assertEquals(2, $result['tête en attente'][1]['sale']['sequence'], 'le rendu force la tête, jamais la suivante');
		$this->assertEquals(2, $result['tête prête'][0]['sale']['sequence']);
		$this->assertEquals(2, $result['tête en envoi'][0]['sale']['sequence']);
		$this->assertEquals(['suspended' => TRUE], $result['tête suspendue'][0]);
		$this->assertEquals(['suspended' => TRUE], $result['tête suspendue'][1], 'le rendu n\'envoie rien sans session');
		$this->assertEquals(['wait' => 1], $result['refusée et mise de côté sautées'][0]);
		$this->assertEquals(3, $result['refusée et mise de côté sautées'][1]['sale']['sequence']);
		$this->assertEquals([NULL, NULL], $result['rien à envoyer']);

	}

	/**
	 * Une vente gardée garde son attente : rien dans le module ne la remet à zéro, et un nouveau renvoi la double.
	 * Seul `wake()` du stockage la lève, appelé par la reprise, le réseau revenu et l'onglet revenu au premier plan.
	 */
	public function testKeptSaleKeepsItsWait(): void {

		$result = $this->evaluate('
			const first = Queue.settle(input.sale, {status: null}, input.now);
			const second = Queue.settle(first, {verdict: "keep"}, input.now + 2000);
			emit([first, second, Queue.recover([first, {...second, state: "sending"}])]);
		', ['sale' => $this->getSale(1)]);

		[$first, $second, $recovered] = $result;

		$this->assertEquals([1, self::NOW + 2000], [$first['attempts'], $first['retryAt']]);
		$this->assertEquals([2, self::NOW + 2000 + 4000], [$second['attempts'], $second['retryAt']]);
		$this->assertEquals(['queued', 'queued'], array_column($recovered, 'state'), 'une vente restée en envoi par un onglet fermé revient en file');
		$this->assertEquals($second['retryAt'], $recovered[1]['retryAt'], 'sans perdre son attente');

	}

	/**
	 * Q1 et Q5 : une vente qui attend retient la déconnexion et le rendu ; une vente refusée retient le rendu seul,
	 * une vente mise de côté ou reçue ni l'un ni l'autre. `pending` compte les ventes qui attendent après celle qui
	 * part, et une vente reçue n'y compte jamais (H11).
	 */
	public function testWhatHoldsTheLogoutAndTheReturn(): void {

		$sales = [
			$this->getSale(1, ['state' => 'setAside']),
			$this->getSale(2),
			$this->getSale(3, ['state' => 'refused']),
			$this->getSale(4, ['state' => 'sending']),
			$this->getSale(5),
			$this->getSale(6, ['state' => 'sent', 'saleId' => 91]),
		];

		$result = $this->evaluate('
			emit({
				logout: input.sales.map(sale => Queue.blocksLogout(sale)),
				return: input.sales.map(sale => Queue.blocksReturn(sale)),
				pending: [2, 4, 5].map(sequence => Queue.getPending(input.sales, sequence)),
				waiting: Queue.countWaiting(input.sales)
			});
		', ['sales' => $sales]);

		$this->assertEquals([FALSE, TRUE, FALSE, TRUE, TRUE, FALSE], $result['logout']);
		$this->assertEquals([FALSE, TRUE, TRUE, TRUE, TRUE, FALSE], $result['return']);
		$this->assertEquals([2, 1, 0], $result['pending'], 'ni la refusée, ni la mise de côté, ni la reçue ne se comptent');
		$this->assertEquals(3, $result['waiting']);

	}

	/**
	 * Un poste ne s'efface qu'entier : une vente qui attend ou une vente refusée le retient toujours, une vente en
	 * cours seulement à la déconnexion et si elle engage un montant, comme pour le rendu (lot R9), et une vente mise de
	 * côté ou reçue jamais.
	 */
	public function testWhatHoldsTheErase(): void {

		$cases = [
			'rien' => [FALSE, [[], [], TRUE]],
			'une vente mise de côté' => [FALSE, [[$this->getSale(1, ['state' => 'setAside'])], [], TRUE]],
			'une vente reçue' => [FALSE, [[$this->getSale(1, ['state' => 'sent', 'saleId' => 91])], [], TRUE]],
			'une vente qui attend' => [TRUE, [[$this->getSale(1)], [], FALSE]],
			'une vente refusée' => [TRUE, [[$this->getSale(1, ['state' => 'refused'])], [], FALSE]],
			'une vente en cours à la déconnexion' => [TRUE, [[], [['id' => 7, 'total' => 450]], TRUE]],
			'une vente à 0 € à la déconnexion' => [FALSE, [[], [['id' => 7, 'total' => 0]], TRUE]],
			'une vente en cours d\'un poste terminé' => [FALSE, [[], [['id' => 7, 'total' => 450]], FALSE]],
		];

		$result = $this->evaluate('
			const held = {};
			for(const [name, [sales, drafts, keepDrafts]] of Object.entries(input.cases)) {
				held[name] = Queue.blocksErase(sales, drafts, keepDrafts);
			}
			emit(held);
		', ['cases' => array_map(fn(array $case): array => $case[1], $cases)], 'vm.runInContext(readFileSync('.json_encode(self::DRAFT).', "utf8"), context);');

		foreach($cases as $name => [$expected]) {
			$this->assertEquals($expected, $result[$name], $name);
		}

	}

	/**
	 * La marque montre, dans cet ordre : charger, fermeture demandée, reconnexion, vente refusée, envoi, file, poste
	 * ouvert. Une fermeture demandée que la session perdue retient demande la reconnexion. Un poste terminé, rendu ou déclaré fermé ailleurs, ne montre plus que sa file, puis charger (E7 de la
	 * recette réelle).
	 */
	public function testMarkFollowsTheQueue(): void {

		$open = ['state' => 'open'];

		$cases = [
			'load' => [NULL, []],
			'load, prise en cours' => [['state' => 'taking'], [$this->getSale(1)]],
			'returning' => [['state' => 'returning'], [$this->getSale(1)]],
			'returnLogin, fermeture demandée sans session' => [['state' => 'returning', 'disconnected' => TRUE], []],
			'login' => [$open, [$this->getSale(1, ['state' => 'refused']), $this->getSale(2, ['disconnected' => TRUE])]],
			'refused' => [$open, [$this->getSale(1, ['state' => 'refused']), $this->getSale(2, ['state' => 'sending'])]],
			'sending' => [$open, [$this->getSale(1, ['state' => 'sending']), $this->getSale(2)]],
			'queued' => [$open, [$this->getSale(1, ['state' => 'setAside']), $this->getSale(2)]],
			'open' => [$open, [$this->getSale(1, ['state' => 'setAside'])]],
			'open, vente reçue' => [$open, [$this->getSale(1, ['state' => 'sent', 'saleId' => 91])]],
			'load, poste terminé' => [['state' => 'ended'], [$this->getSale(1, ['state' => 'refused'])]],
			'queued, poste terminé qui envoie encore' => [['state' => 'ended'], [$this->getSale(1, ['state' => 'refused']), $this->getSale(2)]],
		];

		$result = $this->evaluate('
			const marks = {};
			for(const [name, [entry, sales]] of Object.entries(input.cases)) {
				marks[name] = Queue.getMark(entry, sales);
			}
			emit(marks);
		', ['cases' => $cases]);

		foreach(array_keys($cases) as $name) {
			$this->assertEquals(explode(',', $name)[0], $result[$name], $name);
		}

	}

	/**
	 * Hors ligne (lot L3d), la fermeture demandée le dit, et une vente partie sans réponse attend comme les autres ; un
	 * poste sans vente qui attend se dit hors ligne dès que le réseau manque (lot R5), et non plus seulement quand le
	 * résultat d'une carte n'arrive plus. En ligne, rien ne change.
	 */
	public function testMarkFollowsTheNetwork(): void {

		$open = ['state' => 'open'];

		$cases = [
			'closing' => [['state' => 'returning'], [], 'offline'],
			'returning, en ligne' => [['state' => 'returning'], [], 'online'],
			'queued, envoi coupé' => [$open, [$this->getSale(1, ['state' => 'sending']), $this->getSale(2)], 'offline'],
			'sending, en ligne' => [$open, [$this->getSale(1, ['state' => 'sending'])], 'online'],
			'queued, hors ligne' => [$open, [$this->getSale(1)], 'offline'],
			'offline, sans vente qui attend' => [$open, [$this->getSale(1, ['state' => 'setAside'])], 'offline'],
			'offline, sans aucune vente' => [$open, [], 'offline'],
			'load, hors ligne' => [NULL, [], 'offline'],
			'refused, hors ligne' => [$open, [$this->getSale(1, ['state' => 'refused'])], 'offline'],
			'open, en ligne sans vente qui attend' => [$open, [], 'online'],
		];

		$result = $this->evaluate('
			const marks = {};
			for(const [name, [entry, sales, network]] of Object.entries(input.cases)) {
				marks[name] = Queue.getMark(entry, sales, network);
			}
			emit(marks);
		', ['cases' => $cases]);

		foreach(array_keys($cases) as $name) {
			$this->assertEquals(explode(',', $name)[0], $result[$name], $name);
		}

	}

	/**
	 * Lot R13b : la session perdue sans vente qui attend mène à la reconnexion, en ligne et sur un poste ouvert. Une
	 * vente en file garde son état (la file dira la session à son envoi), et hors ligne, la marque le dit d'abord.
	 */
	public function testMarkSaysTheSessionLost(): void {

		$open = ['state' => 'open'];

		$cases = [
			'disconnected, sans vente' => [$open, [], 'online', TRUE],
			'disconnected, ventes reçues' => [$open, [$this->getSale(1, ['state' => 'sent'])], 'online', TRUE],
			'queued, vente qui attend' => [$open, [$this->getSale(1)], 'online', TRUE],
			'login, vente qui l\'a appris' => [$open, [$this->getSale(1, ['disconnected' => TRUE])], 'online', TRUE],
			'offline, hors ligne' => [$open, [], 'offline', TRUE],
			'returning, fermeture demandée' => [['state' => 'returning'], [], 'online', TRUE],
			'open, session valide' => [$open, [], 'online', FALSE],
		];

		$result = $this->evaluate('
			const marks = {};
			for(const [name, [entry, sales, network, disconnected]] of Object.entries(input.cases)) {
				marks[name] = Queue.getMark(entry, sales, network, disconnected);
			}
			emit(marks);
		', ['cases' => $cases]);

		foreach(array_keys($cases) as $name) {
			$this->assertEquals(explode(',', $name)[0], $result[$name], $name);
		}

	}

	/**
	 * Glaçon du 2026-11-23 : un vendeur dont le rôle de vente est retiré pendant que son poste est ouvert voyait « Hors
	 * ligne · 1 à envoyer », le serveur répondant pourtant. La marque dit le rôle retiré, avec les ventes qui attendent
	 * s'il y en a. La session perdue passe avant, le rôle ne se lisant que sous une session, et la coupure aussi : hors
	 * ligne, le serveur ne dit rien du rôle.
	 */
	public function testMarkSaysTheRoleDenied(): void {

		$open = ['state' => 'open'];

		$cases = [
			'denied, sans vente' => [$open, [], 'online', FALSE, TRUE],
			'denied, ventes reçues' => [$open, [$this->getSale(1, ['state' => 'sent'])], 'online', FALSE, TRUE],
			'deniedQueued, vente qui attend' => [$open, [$this->getSale(1)], 'online', FALSE, TRUE],
			'deniedQueued, vente en cours d\'envoi' => [$open, [$this->getSale(1, ['state' => 'sending'])], 'online', FALSE, TRUE],
			'disconnected, session perdue avant le rôle' => [$open, [], 'online', TRUE, TRUE],
			'queued, hors ligne avec une vente' => [$open, [$this->getSale(1)], 'offline', FALSE, TRUE],
			'offline, hors ligne' => [$open, [], 'offline', FALSE, TRUE],
			'returning, fermeture demandée' => [['state' => 'returning'], [], 'online', FALSE, TRUE],
			'queued, rôle rendu' => [$open, [$this->getSale(1)], 'online', FALSE, FALSE],
		];

		$result = $this->evaluate('
			const marks = {};
			for(const [name, [entry, sales, network, disconnected, denied]] of Object.entries(input.cases)) {
				marks[name] = Queue.getMark(entry, sales, network, disconnected, denied);
			}
			emit(marks);
		', ['cases' => $cases]);

		foreach(array_keys($cases) as $name) {
			$this->assertEquals(explode(',', $name)[0], $result[$name], $name);
		}

	}

	/**
	 * K5 et S5 : un message du canal ne vaut que s'il nomme le poste de la page par trois entiers, et la ligne de la
	 * file se construit champ par champ, sans rien emporter de ce que l'appelant y ajouterait, la `CryptoKey`
	 * comprise.
	 */
	public function testMessagesAndRowsAreBounded(): void {

		$context = ['structure' => 12, 'market' => 345, 'user' => 6];

		$messages = [
			'le poste' => [$context, TRUE],
			'le poste, champ de plus' => [$context + ['sale' => ['marketSeal' => 'x']], TRUE],
			'un autre marché' => [['market' => 346] + $context, FALSE],
			'un autre compte' => [['user' => 7] + $context, FALSE],
			'des chaînes' => [['structure' => '12', 'market' => '345', 'user' => '6'], FALSE],
			'un décimal' => [['market' => 345.5] + $context, FALSE],
			'incomplet' => [['structure' => 12, 'market' => 345], FALSE],
			'nul' => [NULL, FALSE],
			'texte' => ['12-345-6', FALSE],
		];

		$sale = [
			'key' => '0f3b6d21-8c4a-4e7f-b9d2-5a1c3e7f9b08',
			'marketSequence' => 4,
			'marketChainHash' => str_repeat('c', 64),
			'marketSeal' => str_repeat('d', 64),
			'soldAt' => '2026-10-18 09:05:03',
			'discountPercent' => 0,
			'discountValue' => 50,
			'round' => FALSE,
			'items' => [['parent' => 1, 'locked' => 'price', 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL, 'name' => '<img src=x>']],
			'payments' => [['method' => 2, 'amount' => 250, 'label' => '<b>']],
			'cryptoKey' => 'secret',
		];

		$result = $this->evaluate('
			const accepted = {};
			for(const [name, [data]] of Object.entries(input.messages)) {
				accepted[name] = Queue.isMessage(data, input.context);
			}
			const row = Queue.create(input.context, input.sale.key, input.sale);
			emit({
				accepted: accepted,
				row: row,
				body: Queue.getBody(row, 3),
				soldAt: Queue.getSoldAt(new Date(2026, 9, 18, 9, 5, 3)),
				noContext: Queue.isMessage(input.context, null)
			});
		', ['context' => $context, 'messages' => $messages, 'sale' => $sale]);

		foreach($messages as $name => [, $accepted]) {
			$this->assertEquals($accepted, $result['accepted'][$name], $name);
		}

		$this->assertFalse($result['noContext'], 'une page sans poste n\'accepte aucun message');

		$row = $result['row'];

		$this->assertEquals([4, 12, 345, 6, 'queued', 0, 0, FALSE, NULL], [$row['sequence'], $row['structure'], $row['market'], $row['user'], $row['state'], $row['attempts'], $row['retryAt'], $row['disconnected'], $row['saleId']]);
		$this->assertFalse(array_key_exists('cryptoKey', $row['sale']), 'la clé ne se copie pas dans la file');
		$this->assertFalse(array_key_exists('name', $row['sale']['items'][0]));
		$this->assertFalse(array_key_exists('label', $row['sale']['payments'][0]));

		$expected = $sale;
		unset($expected['cryptoKey'], $expected['items'][0]['name'], $expected['payments'][0]['label']);

		$this->assertEquals($expected + ['pending' => 3], $result['body'], 'le corps posté à doSend, avec la file qui suit');
		$this->assertEquals('2026-10-18 09:05:03', $result['soldAt']);
		$this->assertEquals(NULL, $row['customerName'], 'une vente anonyme n\'a pas de nom');

	}

	/**
	 * E4 de la sécurité : le client n'entre dans le corps que pour une vente qui en a un, à la place que le serveur
	 * lui donne, et son nom reste sur la ligne de la file, que le serveur ne reçoit jamais.
	 */
	public function testCustomerOfARow(): void {

		$context = ['structure' => 12, 'market' => 345, 'user' => 6];

		$sale = [
			'key' => '0f3b6d21-8c4a-4e7f-b9d2-5a1c3e7f9b08',
			'marketSequence' => 4,
			'marketChainHash' => str_repeat('c', 64),
			'marketSeal' => str_repeat('d', 64),
			'soldAt' => '2026-10-18 09:05:03',
			'discountPercent' => 10,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [['parent' => 1, 'locked' => 'price', 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL]],
			'payments' => [['method' => 2, 'amount' => 270]],
		];

		[$withCustomer, $withoutCustomer] = $this->evaluate('
			const row = Queue.create(input.context, input.sale.key, {...input.sale, customer: 12}, "Martine Dupont");
			const rowAnonymous = Queue.create(input.context, input.sale.key, input.sale);
			emit([
				{customerName: row.customerName, body: Queue.getBody(row, 0)},
				{customerName: rowAnonymous.customerName, body: Queue.getBody(rowAnonymous, 0)}
			]);
		', ['context' => $context, 'sale' => $sale]);

		$this->assertEquals('Martine Dupont', $withCustomer['customerName'], 'le nom reste sur la ligne');
		$this->assertEquals(12, $withCustomer['body']['customer'], 'le client part avec la vente');
		$this->assertEquals(['key', 'marketSequence', 'marketChainHash', 'marketSeal', 'soldAt', 'discountPercent', 'discountValue', 'round', 'customer', 'items', 'payments', 'pending'], array_keys($withCustomer['body']), 'le nom ne part jamais');

		$this->assertEquals(NULL, $withoutCustomer['customerName']);
		$this->assertFalse(array_key_exists('customer', $withoutCustomer['body']), 'une vente anonyme part sans la clé du client, comme avant le client');

	}

	/**
	 * ui 3, B7 : la ligne de la file garde l'id de l'envoi sur le règlement par carte, que le serveur reçoit, et le nom
	 * du TPE de chaque carte hors de la vente, que le serveur ne reçoit jamais. L'écran écrit ce nom en texte : un nom
	 * de TPE qui porte du balisage ne s'interprète ni sur la vente payée, ni sur la ligne d'une carte précédente, ni dans
	 * le bouton du reste (lot R16b), ni dans la liste des TPE.
	 */
	public function testCreateKeepsTheCheckoutAndTheReader(): void {

		$context = ['structure' => 12, 'market' => 345, 'user' => 6];
		$readerName = '<b>Comptoir</b>';

		$sale = [
			'key' => '0f3b6d21-8c4a-4e7f-b9d2-5a1c3e7f9b08',
			'marketSequence' => 4,
			'marketChainHash' => str_repeat('c', 64),
			'marketSeal' => str_repeat('d', 64),
			'soldAt' => '2026-10-21 10:53:02',
			'createdAt' => '2026-10-21 10:49:30',
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [['parent' => 1, 'locked' => 'price', 'number' => 10000, 'unitPrice' => 40000, 'unitPriceInitial' => NULL, 'price' => 400, 'packaging' => NULL]],
			'payments' => [['method' => 3, 'amount' => 300, 'checkout' => 41], ['method' => 1, 'amount' => 100]],
		];

		$row = $this->evaluate('
			const row = Queue.create(input.context, input.sale.key, input.sale, null, {41: input.readerName});
			const rowBefore = {...row, sale: {...row.sale, createdAt: undefined}};
			emit({row: row, body: Queue.getBody(row, 0), createdAt: Queue.getCreatedAt(row), createdAtBefore: Queue.getCreatedAt(rowBefore)});
		', ['context' => $context, 'sale' => $sale, 'readerName' => $readerName]);

		// Lot R5 : l'heure où la vente a été commencée part avec elle et la nomme, son paiement nomme une ligne mise en file sans elle
		$this->assertEquals('2026-10-21 10:49:30', $row['createdAt']);
		$this->assertEquals('2026-10-21 10:53:02', $row['createdAtBefore']);

		$this->assertEquals([['method' => 3, 'amount' => 300, 'checkout' => 41], ['method' => 1, 'amount' => 100]], $row['row']['sale']['payments'], 'l\'id de l\'envoi part avec son règlement');
		$this->assertEquals([41 => $readerName], $row['row']['readerNames'], 'le nom du TPE reste sur la ligne, par id d\'envoi');
		$this->assertFalse(array_key_exists('readerNames', $row['row']['sale']), 'le nom du TPE n\'entre pas dans la vente');
		$this->assertEquals(['key', 'marketSequence', 'marketChainHash', 'marketSeal', 'soldAt', 'createdAt', 'discountPercent', 'discountValue', 'round', 'items', 'payments', 'pending'], array_keys($row['body']), 'le corps de doSend ne porte pas le nom');
		$this->assertFalse(str_contains(json_encode($row['body']), 'Comptoir'), 'le nom ne part jamais au serveur');

		// Un nœud doublé, dont `innerHTML` lève : l'écran ne doit écrire le nom que par `textContent`
		$drawn = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));

			class Node {

				constructor(dataset = {}, children = {}) {
					this.dataset = {...dataset};
					this.children = children;
					this.text = null;
					this.appended = [];
					this.parentElement = null;
					this.removed = false;
					this.classes = {};
					this.classList = {remove: name => this.classes[name] = false, toggle: (name, force) => this.classes[name] = force};
					Object.values(children).forEach(child => child.parentElement = this);
				}

				set innerHTML(value) {
					throw new Error("innerHTML");
				}

				set textContent(value) {
					this.text = String(value);
				}

				get textContent() {
					return this.text;
				}

				cloneNode() {
					return new Node(this.dataset, Object.fromEntries(Object.entries(this.children).map(([selector, child]) => [selector, child.cloneNode()])));
				}

				qs(selector, callback = null) {
					const found = this.children[selector] ?? null;
					if(found !== null && callback !== null) {
						callback(found);
					}
					return found;
				}

				appendChild(child) {
					this.appended.push(child);
					child.parentElement = this;
					return child;
				}

				remove() {
					this.removed = true;
				}

			}

			const template = {content: new Node({}, {
				"[data-market-device-charge=\"paid\"]": new Node({}, {
					"[data-market-device-charge-paid]": new Node({marketDeviceLabel: "Payé au TPE « {value} »"}),
					"[data-market-device-action=\"chargeRemainder\"]": new Node({}, {"[data-market-device-label]": new Node({marketDeviceLabel: "Envoyer le reste de {amount} au TPE"})})
				}),
				"[data-market-device-charge=\"send-many\"]": new Node({}, {
					".dropdown-title": new Node({marketDeviceLabel: "Envoyer {amount} au TPE"}),
					"[data-market-device-reader]": new Node()
				})
			})};

			vm.runInContext(readFileSync(input.draft, "utf8") + ";globalThis.SellingMarketDeviceDraft = SellingMarketDeviceDraft;", context);

			const Sale = SellingMarketDeviceSale;

			Sale.screen = {card: {method: 3, readers: [{id: 21, name: input.readerName}, {id: 22, name: "Stand"}]}};
			Sale.getCardReason = () => null;

			const paid = new Node();
			Sale.drawCharge(template, paid, {sealed: true, readerNames: {41: input.readerName}}, {method: 3, amount: 300, checkout: 41}, null);

			// Une vente en cours : sa première carte payée, puis sa carte en cours payée, dont le reste part au même TPE
			const draft = {sealed: false, total: 900, charge: {state: "paid", reader: 21, amount: 300, checkout: 42}, payments: [{method: 3, amount: 500, checkout: 41, reader: 21}, {method: 3, amount: 300}]};

			const previous = new Node();
			Sale.drawCharge(template, previous, draft, draft.payments[0], "paid");

			const remainder = new Node();
			Sale.drawCharge(template, remainder, draft, draft.payments[1], "paid");

			const button = remainder.appended[0].children["[data-market-device-action=\"chargeRemainder\"]"];

			const sending = new Node();
			Sale.drawCharge(template, sending, {sealed: false}, {method: 3, amount: 300}, null);

			emit({
				paid: paid.appended[0].children["[data-market-device-charge-paid]"].text,
				previous: previous.appended[0].children["[data-market-device-charge-paid]"].text,
				remainder: [remainder.appended[0].children["[data-market-device-charge-paid]"].text, button.children["[data-market-device-label]"].text, button.classes],
				readers: sending.appended[0].appended.map(entry => [entry.dataset.marketDeviceReader, entry.text])
			});
		', json_encode(['readerName' => $readerName, 'draft' => self::DRAFT], JSON_THROW_ON_ERROR), module: self::SALE, class: 'SellingMarketDeviceSale', setup: 'context.money = value => value.toFixed(2) + " €"; context.document = {addEventListener() {}};');

		$this->assertEquals('Payé au TPE « '.$readerName.' »', $drawn['paid'], 'la vente payée écrit le nom en texte');
		$this->assertEquals('Payé au TPE « '.$readerName.' »', $drawn['previous'], 'la ligne d\'une carte précédente aussi');
		$this->assertEquals(['Payé au TPE « '.$readerName.' »', 'Envoyer le reste de 1.00 € au TPE', ['hide' => FALSE, 'disabled' => FALSE]], $drawn['remainder'], 'la carte payée propose son reste, écrit en texte');
		$this->assertEquals([[21, $readerName], [22, 'Stand']], $drawn['readers'], 'la liste des TPE écrit les noms en texte');

	}


	/**
	 * R15c : sans réseau, la carte à passer ne propose plus « Envoyer au TPE » mais ce qui reste à faire à sa place,
	 * choisir un autre moyen ou attendre le réseau. Le réseau revenu rend l'envoi seul. Une autre vente qui attend le
	 * TPE ne montre ni l'un ni l'autre, et une carte déjà partie garde son attente.
	 */
	public function testCardWithoutNetworkSaysWhatToDo(): void {

		$drawn = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));

			class Node {

				constructor(name = null) {
					this.name = name;
					this.dataset = {};
					this.appended = [];
					this.classList = {remove() {}};
				}

				cloneNode() {
					return new Node(this.name);
				}

				qs(selector) {
					return selector.startsWith("[data-market-device-charge=") ? new Node(selector.split("\"")[1]) : new Node();
				}

				appendChild(child) {
					this.appended.push(child);
					return child;
				}

			}

			vm.runInContext(readFileSync(input.draft, "utf8") + ";globalThis.SellingMarketDeviceDraft = SellingMarketDeviceDraft;", context);

			const Sale = SellingMarketDeviceSale;
			const template = {content: new Node()};

			Sale.screen = {card: {method: 3, readers: [{id: 21, name: "Comptoir"}]}};

			const shown = {};

			for(const [name, reason, charge] of [["offline", "offline", null], ["online", null, null], ["charging", "charging", null], ["waiting", "offline", "wait"]]) {
				Sale.getCardReason = () => reason;
				const payments = new Node();
				Sale.drawCharge(template, payments, {sealed: false}, {method: 3, amount: 300}, charge);
				shown[name] = payments.appended.map(row => row.name);
			}

			emit(shown);
		', json_encode(['draft' => self::DRAFT], JSON_THROW_ON_ERROR), module: self::SALE, class: 'SellingMarketDeviceSale', setup: 'context.money = value => value.toFixed(2) + " €"; context.document = {addEventListener() {}};');

		$this->assertEquals(['offline'], $drawn['offline'], 'sans réseau, ce qui reste à faire prend la place de l\'envoi');
		$this->assertEquals(['send-one'], $drawn['online'], 'le réseau revenu rend l\'envoi seul');
		$this->assertEquals([], $drawn['charging'], 'une autre vente qui attend le TPE ne montre ni l\'un ni l\'autre');
		$this->assertEquals(['wait'], $drawn['waiting'], 'une carte déjà partie garde son attente');

	}


	/** Une vente scellée telle que la caisse la met en file, au contenu figé. */
	protected function getSealedSale(int $sequence): array {

		return [
			'key' => '0f3b6d21-8c4a-4e7f-b9d2-5a1c3e7f9b08',
			'marketSequence' => $sequence,
			'marketChainHash' => str_repeat('c', 64),
			'marketSeal' => str_repeat('d', 64),
			'soldAt' => '2026-10-23 09:05:03',
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [['parent' => 1, 'locked' => 'price', 'number' => 10000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 300, 'packaging' => NULL]],
			'payments' => [['method' => 2, 'amount' => 300]],
		];

	}

	/**
	 * L5b : la ligne neuve n'a pas de ticket, et son acte n'entre dans le corps de doSend qu'une fois le ticket
	 * imprimé, à côté de `pending`. Le contenu scellé ne bouge jamais, ni à l'impression ni à l'envoi : son sceau
	 * reste celui qui a été posé.
	 */
	public function testTicketStaysOutOfTheSealedSale(): void {

		$result = $this->evaluate('
			const row = Queue.create({structure: 12, market: 345, user: 6}, input.sale.key, input.sale);
			const sealed = JSON.stringify(row.sale);
			const printed = Queue.printTicket(row, 1700000000000, "acte").sale;
			const settled = Queue.settle(printed, {verdict: "received", sale: 91, ticket: true}, input.now);
			emit({
				row: row,
				bodyBefore: Queue.getBody(row, 2),
				bodyAfter: Queue.getBody(printed, 2),
				unchanged: [printed, settled].every(sale => JSON.stringify(sale.sale) === sealed)
			});
		', ['sale' => $this->getSealedSale(4)]);

		$this->assertEquals([NULL, NULL, FALSE], [$result['row']['ticketAt'], $result['row']['ticketSeal'], $result['row']['ticketSent']], 'une ligne neuve n\'a pas de ticket');
		$this->assertFalse(array_key_exists('ticketSeal', $result['bodyBefore']), 'pas d\'acte avant le ticket');
		$this->assertEquals('acte', $result['bodyAfter']['ticketSeal'] ?? NULL, 'l\'acte part avec la vente');

		$body = $result['bodyAfter'];
		unset($body['pending'], $body['ticketSeal']);

		$this->assertEquals($this->getSealedSale(4), $body, 'le reste du corps est la vente scellée, octet pour octet');
		$this->assertTrue($result['unchanged'], 'ni l\'impression ni l\'envoi ne touchent au contenu scellé');

	}

	/**
	 * S5 : la première impression est l'original et pose l'émission. Toute suivante est un duplicata, sur la ligne
	 * inchangée, y compris quand le serveur dit l'avoir prise.
	 */
	public function testFirstPrintIsTheOriginal(): void {

		$result = $this->evaluate('
			const first = Queue.printTicket(input.sale, 1000, "acte");
			const second = Queue.printTicket(first.sale, 2000, "autre");
			const third = Queue.printTicket(second.sale, 3000, null, true);
			const online = Queue.printTicket(input.sale, 4000, null, true);
			emit({first: first, second: second, third: third, online: online});
		', ['sale' => $this->getSale(1, ['state' => 'sent', 'saleId' => 91, 'ticketAt' => NULL, 'ticketSeal' => NULL, 'ticketSent' => FALSE])]);

		$this->assertFalse($result['first']['duplicate'], 'la première est l\'original');
		$this->assertEquals([1000, 'acte', FALSE], [$result['first']['sale']['ticketAt'], $result['first']['sale']['ticketSeal'], $result['first']['sale']['ticketSent']]);

		$this->assertTrue($result['second']['duplicate'], 'la seconde est un duplicata');
		$this->assertEquals($result['first']['sale'], $result['second']['sale'], 'un duplicata ne change pas la ligne');

		$this->assertTrue($result['third']['duplicate']);
		$this->assertEquals([1000, 'acte', TRUE], [$result['third']['sale']['ticketAt'], $result['third']['sale']['ticketSeal'], $result['third']['sale']['ticketSent']], 'le serveur qui a pris l\'émission ne change que ticketSent');

		$this->assertFalse($result['online']['duplicate'], 'l\'impression passée par le serveur pose aussi l\'émission');
		$this->assertEquals([4000, NULL, TRUE], [$result['online']['sale']['ticketAt'], $result['online']['sale']['ticketSeal'], $result['online']['sale']['ticketSent']]);

	}

	/**
	 * S2 côté appareil : chaque issue de l'envoi garde l'émission, et `ticketSent` passe à vrai quand le serveur a
	 * pris l'acte, puis n'en revient jamais, pas même sur une réponse qui ne le dit plus.
	 */
	public function testSettleKeepsTheTicket(): void {

		$outcomes = [
			'reçue, acte pris' => ['verdict' => 'received', 'sale' => 91, 'ticket' => TRUE],
			'reçue, acte refusé' => ['verdict' => 'received', 'sale' => 91, 'ticket' => FALSE],
			'mise de côté, acte pris' => ['verdict' => 'setAside', 'ticket' => TRUE],
			'refusée' => ['verdict' => 'show'],
			'gardée' => ['verdict' => 'keep'],
			'coupure' => ['status' => NULL],
		];

		$result = $this->evaluate('
			const settled = {};
			for(const [name, outcome] of Object.entries(input.outcomes)) {
				settled[name] = Queue.settle(input.sale, outcome, input.now);
			}
			const sent = Queue.settle(input.sale, input.outcomes["reçue, acte pris"], input.now);
			emit({
				settled: settled,
				never: Queue.settle(sent, {verdict: "received", sale: 91, ticket: false}, input.now).ticketSent,
				setAside: Queue.settleSetAside(input.sale, {verdict: "setAside", ticket: true}).ticketSent,
				setAsideKept: Queue.settleSetAside(input.sale, {verdict: "show"}).ticketSent
			});
		', ['sale' => $this->getSale(1, ['ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE]), 'outcomes' => $outcomes]);

		foreach($outcomes as $name => $outcome) {

			$settled = $result['settled'][$name];

			$this->assertEquals([1000, 'acte'], [$settled['ticketAt'], $settled['ticketSeal']], $name.' : l\'émission reste');
			$this->assertEquals(($outcome['ticket'] ?? FALSE), $settled['ticketSent'], $name.' : l\'acte pris seulement quand le serveur le dit');

		}

		$this->assertTrue($result['never'], 'ticketSent ne repasse jamais à faux');
		$this->assertTrue($result['setAside'], 'la mise de côté demandée par le vendeur prend l\'acte aussi');
		$this->assertFalse($result['setAsideKept'], 'un refus de la mise de côté ne le prend pas');

	}

	/**
	 * L'acte attend seul une vente reçue ou mise de côté dont le ticket est sorti. Il retient l'effacement du poste,
	 * pas le rendu ni la déconnexion, et part par numéro. Une vente refusée n'a pas de ticket.
	 */
	public function testTicketWaitsForItsAct(): void {

		$printed = ['ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE];

		$cases = [
			'reçue, imprimée' => [TRUE, $this->getSale(1, ['state' => 'sent', 'saleId' => 91] + $printed)],
			'mise de côté, imprimée' => [TRUE, $this->getSale(1, ['state' => 'setAside'] + $printed)],
			'reçue, acte pris' => [FALSE, $this->getSale(1, ['state' => 'sent', 'saleId' => 91, 'ticketSent' => TRUE] + $printed)],
			'en file, imprimée' => [FALSE, $this->getSale(1, $printed)],
			'en envoi, imprimée' => [FALSE, $this->getSale(1, ['state' => 'sending'] + $printed)],
			'refusée, imprimée' => [FALSE, $this->getSale(1, ['state' => 'refused'] + $printed)],
			'reçue, sans ticket' => [FALSE, $this->getSale(1, ['state' => 'sent', 'saleId' => 91, 'ticketAt' => NULL, 'ticketSeal' => NULL, 'ticketSent' => FALSE])],
		];

		$result = $this->evaluate('
			const result = {};
			for(const [name, [, sale]] of Object.entries(input.cases)) {
				result[name] = {
					waiting: Queue.isTicketWaiting(sale),
					erase: Queue.blocksErase([sale], [], false),
					return: Queue.blocksReturn(sale),
					logout: Queue.blocksLogout(sale)
				};
			}
			const accepted = Object.fromEntries(["queued", "sending", "sent", "setAside", "refused"].map(state => [state, Queue.acceptTicket({state: state})]));
			emit({
				cases: result,
				accepted: accepted,
				next: Queue.getNextTicket(input.sales)?.sequence ?? null,
				none: Queue.getNextTicket([input.cases["reçue, acte pris"][1]])
			});
		', [
			'cases' => $cases,
			'sales' => [
				$this->getSale(5, ['state' => 'sent', 'saleId' => 95] + $printed),
				$this->getSale(2, ['state' => 'sent', 'saleId' => 92, 'ticketSent' => TRUE] + $printed),
				$this->getSale(3, ['state' => 'setAside'] + $printed),
				$this->getSale(1, $printed),
			],
		]);

		foreach($cases as $name => [$waiting, $sale]) {

			$this->assertEquals($waiting, $result['cases'][$name]['waiting'], $name.' : l\'acte attend');
			$this->assertEquals($waiting or in_array($sale['state'], ['queued', 'sending', 'refused'], TRUE), $result['cases'][$name]['erase'], $name.' : l\'effacement');

			if($waiting) {
				$this->assertFalse($result['cases'][$name]['return'], $name.' : le rendu ne l\'attend pas');
				$this->assertFalse($result['cases'][$name]['logout'], $name.' : la déconnexion ne l\'attend pas');
			}

		}

		$this->assertEquals(['queued' => TRUE, 'sending' => TRUE, 'sent' => TRUE, 'setAside' => TRUE, 'refused' => FALSE], $result['accepted'], 'une vente refusée n\'a pas de ticket');
		$this->assertEquals(3, $result['next'], 'le premier acte qui attend par numéro, ni la vente en file ni l\'acte déjà pris');
		$this->assertEquals(NULL, $result['none']);

	}

	/**
	 * Une vente imprimée en file, que le serveur valide puis dont l'acte lève une erreur : la réponse est une 500, la
	 * vente reste en file et repart avec son acte. Le renvoi tombe en rejeu et rend `received`, avec ou sans l'acte :
	 * sans lui, l'acte attend doTicket, et la vente ne reste en file sous aucune des deux réponses.
	 */
	public function testActLostWithAValidatedSaleGoesToDoTicket(): void {

		$sale = $this->getSale(4, ['ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE]);

		$result = $this->evaluate('
			const failed = Queue.settle({...input.sale, state: "sending"}, {status: 500}, 2000);
			const replayed = Queue.settle({...failed, state: "sending"}, {verdict: "received", sale: 94, disconnected: false, ticket: false}, 3000);
			const taken = Queue.settle({...failed, state: "sending"}, {verdict: "received", sale: 94, disconnected: false, ticket: true}, 3000);
			emit({
				failed: {state: failed.state, seal: Queue.getBody(failed, 0).ticketSeal ?? null},
				replayed: {state: replayed.state, saleId: replayed.saleId, next: Queue.getNextTicket([replayed])?.sequence ?? null, erase: Queue.blocksErase([replayed], [], false)},
				taken: {state: taken.state, next: Queue.getNextTicket([taken]), erase: Queue.blocksErase([taken], [], false)}
			});
		', ['sale' => $sale]);

		$this->assertEquals(['state' => 'queued', 'seal' => 'acte'], $result['failed'], 'la 500 garde la vente en file, et son renvoi porte l\'acte');
		$this->assertEquals(['state' => 'sent', 'saleId' => 94, 'next' => 4, 'erase' => TRUE], $result['replayed'], 'le rejeu sans l\'acte : vente reçue, acte en attente de doTicket, effacement retenu');
		$this->assertEquals(['state' => 'sent', 'next' => NULL, 'erase' => FALSE], $result['taken'], 'le rejeu qui prend l\'acte : plus rien n\'attend');

	}

	/** Une ligne écrite avant le lot L5b, sans aucun champ du ticket, se lit « non imprimée » partout. */
	public function testRowWrittenBeforeTheTicket(): void {

		$result = $this->evaluate('
			const sale = {...input.sale};
			emit({
				printed: Queue.isTicketPrinted(sale),
				waiting: Queue.isTicketWaiting(sale),
				erase: Queue.blocksErase([sale], [], false),
				body: Queue.getBody(sale, 0),
				original: Queue.printTicket(sale, 1000, "acte").duplicate,
				received: Queue.settle({...input.sale, state: "sending"}, {verdict: "received", sale: 91}, input.now)
			});
		', ['sale' => ['sale' => $this->getSealedSale(1)] + $this->getSale(1, ['state' => 'sent', 'saleId' => 91])]);

		$this->assertFalse($result['printed']);
		$this->assertFalse($result['waiting']);
		$this->assertFalse($result['erase'], 'une ancienne vente reçue ne retient pas l\'effacement');
		$this->assertFalse(array_key_exists('ticketSeal', $result['body']));
		$this->assertFalse($result['original'], 'sa première impression est l\'original');
		$this->assertFalse($result['received']['ticketSent'], 'reçue sans réponse sur l\'acte');
		$this->assertFalse(array_key_exists('ticketAt', $result['received']), 'l\'envoi n\'ajoute pas d\'émission');

	}

	/**
	 * Correction 1 de la sécurité (S4, S5) : seul le premier ticket d'une vente reçue, réseau là, passe par le serveur.
	 * Une vente reçue dont l'original est sorti de l'appareil sort en duplicata local même réseau revenu, sans quoi
	 * le serveur, qui n'a pas encore l'acte, la trouverait ouverte et rendrait un second original.
	 */
	public function testOnlyTheFirstTicketOfAReceivedSaleGoesOnline(): void {

		$printed = ['ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE];

		$cases = [
			'online, reçue, en ligne' => [$this->getSale(1, ['state' => 'sent', 'saleId' => 91]), 'online'],
			'local, reçue, hors ligne' => [$this->getSale(1, ['state' => 'sent', 'saleId' => 91]), 'offline'],
			'local, reçue imprimée hors ligne, réseau revenu' => [$this->getSale(1, ['state' => 'sent', 'saleId' => 91] + $printed), 'online'],
			'local, reçue imprimée, acte pris' => [$this->getSale(1, ['state' => 'sent', 'saleId' => 91, 'ticketSent' => TRUE] + $printed), 'online'],
			'local, en file, en ligne' => [$this->getSale(1), 'online'],
			'local, mise de côté, en ligne' => [$this->getSale(1, ['state' => 'setAside']), 'online'],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const paths = {};
			for(const [name, [sale, network]] of Object.entries(input.cases)) {
				paths[name] = SellingMarketDeviceTicket.getPath(sale, network);
			}
			emit(paths);
		', json_encode(['cases' => $cases], JSON_THROW_ON_ERROR), module: self::TICKET, class: 'SellingMarketDeviceTicket', setup: '
			vm.runInContext(readFileSync('.json_encode(self::MODULE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		foreach(array_keys($cases) as $name) {
			$this->assertEquals(explode(',', $name)[0], $result[$name], $name);
		}

	}

	/**
	 * `SellingMarketDeviceTicket.print()` joué sur des doubles : la base tient la ligne `state.line` et l'entrée
	 * `state.entry`, le réseau est `state.network`, doCloseTicket répond selon `state.case` (après `renderAt` ms, ou
	 * par le statut `status`) dans un délai d'envoi ramené à 30 ms, et le remplissage échoue sous `state.fillFails`.
	 * `state.journal` porte les impressions et le réseau, `state.calls` le sceau, l'émission et doCloseTicket.
	 */
	protected function evaluateTicket(string $scenario, array $input): mixed {

		return MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
			const Queue = context.SellingMarketDeviceQueue;
			const state = {network: "online", fillFails: false, case: {}, journal: [], calls: []};

			context.setTimeout = setTimeout;

			context.SellingMarketDeviceSend = {
				timeout: 30,
				get network() { return state.network; },
				setNetwork: online => state.journal.push(online ? "réseau là" : "réseau perdu"),
				flush: () => Promise.resolve(),
				query: () => ({
					status: null,
					renderOk: function() {
						state.journal.push("le serveur imprime l\'original");
						return Promise.resolve(false);
					},
					url: function() { return this; },
					body: function() { return this; },
					fetch: function() {
						state.calls.push("doCloseTicket");
						return new Promise((resolve, reject) => {
							const testCase = state.case;
							if(testCase.status !== undefined) {
								setTimeout(() => { this.status = testCase.status; reject(""); }, 5);
								return;
							}
							setTimeout(() => {
								this.status = 200;
								this.renderOk({}).then(() => setTimeout(() => resolve({}), testCase.resolveAfter ?? 0));
							}, testCase.renderAt);
						});
					}
				})
			};

			context.SellingMarketDeviceStore = {
				read: () => Promise.resolve(state.entry),
				readSale: (key, sequence) => Promise.resolve((state.line.key === key && state.line.sequence === sequence) ? state.line : null),
				printTicket: (deviceContext, key, sequence, now, seal, sent) => {
					state.calls.push("émission");
					const printed = Queue.printTicket(state.line, now, seal, sent);
					state.line = printed.sale;
					return Promise.resolve(printed.duplicate);
				}
			};

			context.SellingMarketDeviceSeal = {
				sealTicket: () => {
					state.calls.push("sceau");
					return Promise.resolve("acte");
				}
			};

			context.document = {qs: () => ({dataset: {marketDeviceTicketCss: "/selling/asset/css/pdf.css"}})};

			SellingMarketDeviceTicket.getValues = () => ({});
			SellingMarketDeviceTicket.fill = () => {
				if(state.fillFails) {
					throw new Error("gabarit incomplet");
				}
				const node = {hidden: null};
				return {node: node, querySelectorAll: () => [node]};
			};
			SellingMarketDeviceTicket.printNode = ticket => state.journal.push(ticket.node.hidden ? "l\'appareil imprime l\'original" : "l\'appareil imprime un duplicata");

			const getLine = () => ({printed: Queue.isTicketPrinted(state.line), seal: state.line.ticketSeal, sent: state.line.ticketSent});

			'.$scenario.'
		', json_encode($input, JSON_THROW_ON_ERROR), module: self::TICKET, class: 'SellingMarketDeviceTicket', setup: '
			vm.runInContext(readFileSync('.json_encode(self::MODULE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

	}

	/** Une vente reçue sans ticket et l'entrée du poste qui l'a envoyée. */
	protected function getTicketInput(): array {

		$sale = $this->getSale(1, ['state' => 'sent', 'saleId' => 91, 'ticketAt' => NULL, 'ticketSeal' => NULL, 'ticketSent' => FALSE]);

		return [
			'sale' => $sale,
			'entry' => ['id' => 41, 'key' => $sale['key'], 'state' => 'active', 'cryptoKey' => 'clé'],
		];

	}

	/**
	 * R16 : une vente annulée n'a pas de ticket. « Ticket » est refusé sur l'appareil, sans rien imprimer ni sceller,
	 * réseau là ou non : le serveur refuserait l'acte et le signalerait au gérant.
	 */
	public function testCanceledSaleHasNoTicket(): void {

		$input = $this->getTicketInput();
		$input['sale']['sale']['canceled'] = TRUE;

		$result = $this->evaluateTicket('
			const results = {};

			const play = async () => {
				for(const network of ["online", "offline"]) {

					state.network = network;
					state.journal = [];
					state.calls = [];
					state.line = input.sale;
					state.entry = input.entry;

					const print = await SellingMarketDeviceTicket.print({}, input.sale, {});

					results[network] = {print: print, journal: state.journal, calls: state.calls, line: getLine()};

				}
			};

			play().then(() => emit(results));
		', $input);

		foreach(['online', 'offline'] as $network) {
			$this->assertEquals([
				'print' => 'refused',
				'journal' => [],
				'calls' => [],
				'line' => ['printed' => FALSE, 'seal' => NULL, 'sent' => FALSE],
			], $result[$network], $network);
		}

	}

	/**
	 * « Ticket » sur une vente reçue, réseau là, selon la réponse de doCloseTicket. Sans réponse dans le délai,
	 * l'appareil imprime l'original et la réponse tardive n'imprime rien ; le geste suivant reste sur l'appareil et
	 * sort un duplicata (correction 1 de la sécurité). Un rendu commencé dans le délai l'emporte, même fini après
	 * lui : un seul original sort.
	 */
	public function testOnlineTicketFallsBackToTheDeviceWithoutAnswer(): void {

		$cases = [
			'sans réponse' => ['renderAt' => 80],
			'réponse dans le délai' => ['renderAt' => 5],
			'rendu commencé dans le délai, fini après' => ['renderAt' => 20, 'resolveAfter' => 40],
			'réseau coupé' => ['status' => NULL],
			'refus du serveur' => ['status' => 403],
		];

		$result = $this->evaluateTicket('
			const results = {};

			const play = async () => {
				for(const [name, testCase] of Object.entries(input.cases)) {

					state.case = testCase;
					state.journal = [];
					state.line = input.sale;
					state.entry = input.entry;

					const first = await SellingMarketDeviceTicket.print({}, input.sale, {});
					await sleep(120);
					const second = await SellingMarketDeviceTicket.print({}, input.sale, {});

					results[name] = {print: [first, second], journal: state.journal, line: getLine()};

				}
			};

			play().then(() => emit(results));
		', ['cases' => $cases] + $this->getTicketInput());

		$this->assertEquals([
			'print' => ['printed', 'printed'],
			'journal' => ['réseau perdu', 'l\'appareil imprime l\'original', 'l\'appareil imprime un duplicata'],
			'line' => ['printed' => TRUE, 'seal' => 'acte', 'sent' => FALSE],
		], $result['sans réponse'], 'sans réponse : l\'original de l\'appareil, la réponse tardive n\'imprime rien, puis un duplicata local');

		$this->assertEquals([
			'print' => ['printed', 'printed'],
			'journal' => ['le serveur imprime l\'original', 'réseau là', 'l\'appareil imprime un duplicata'],
			'line' => ['printed' => TRUE, 'seal' => NULL, 'sent' => TRUE],
		], $result['réponse dans le délai'], 'réponse dans le délai : l\'original du serveur, noté sur l\'appareil, puis un duplicata local');

		$this->assertEquals($result['réponse dans le délai'], $result['rendu commencé dans le délai, fini après'], 'un rendu commencé dans le délai l\'emporte sur lui');

		$this->assertEquals([
			'print' => ['printed', 'printed'],
			'journal' => ['réseau perdu', 'l\'appareil imprime l\'original', 'l\'appareil imprime un duplicata'],
			'line' => ['printed' => TRUE, 'seal' => 'acte', 'sent' => FALSE],
		], $result['réseau coupé'], 'réseau coupé : comme sans réponse');

		$this->assertEquals([
			'print' => ['failed', 'failed'],
			'journal' => ['réseau là', 'réseau là'],
			'line' => ['printed' => FALSE, 'seal' => NULL, 'sent' => FALSE],
		], $result['refus du serveur'], 'un refus du serveur n\'imprime rien, ni sur le serveur ni sur l\'appareil');

	}

	/**
	 * Les gardes de l'impression (fiche de sécurité du diff de L5b) :
	 * - R1, deux lectures : l'onglet A imprime l'original hors ligne, le réseau revient, et l'onglet B, qui tient la
	 *   vente lue avant, imprime un duplicata sur l'appareil sans appeler doCloseTicket, qui rendrait un second original ;
	 * - un gabarit incomplet échoue avant l'émission, et le geste suivant sort l'original ;
	 * - une vente d'une autre clé que celle du poste n'est ni scellée ni émise.
	 */
	public function testPrintDecidesOnTheStoredLine(): void {

		$result = $this->evaluateTicket('
			const results = {};

			const play = async () => {

				state.entry = input.entry;

				// R1 : l onglet B lit la vente avant que l onglet A imprime
				state.line = input.sale;
				state.network = "offline";
				const saleReadByB = {...input.sale};
				const printedByA = await SellingMarketDeviceTicket.print({}, input.sale, {});
				state.network = "online";
				const printedByB = await SellingMarketDeviceTicket.print({}, saleReadByB, {});
				results.twoTabs = {print: [printedByA, printedByB], journal: state.journal, calls: state.calls, line: getLine()};

				// Gabarit incomplet, hors ligne
				state.network = "offline";
				state.journal = [];
				state.calls = [];
				state.line = input.sale;
				state.fillFails = true;
				const failed = await SellingMarketDeviceTicket.print({}, input.sale, {}).then(printed => printed, error => "rejeté : " + error.message);
				const lineAfterFailure = getLine();
				state.fillFails = false;
				const next = await SellingMarketDeviceTicket.print({}, input.sale, {});
				results.fill = {print: [failed, next], lineAfterFailure: lineAfterFailure, journal: state.journal, calls: state.calls};

				// Autre clé, hors ligne : le chemin en ligne ne scelle rien, le serveur borne doCloseTicket
				state.journal = [];
				state.calls = [];
				state.line = input.sale;
				state.entry = {...input.entry, key: "6d0c2a94-3b1e-4f58-a7c3-9e2b4d8f1a65"};
				const otherKey = await SellingMarketDeviceTicket.print({}, input.sale, {});
				results.otherKey = {print: otherKey, journal: state.journal, calls: state.calls, line: getLine()};

			};

			play().then(() => emit(results));
		', $this->getTicketInput());

		$this->assertEquals([
			'print' => ['printed', 'printed'],
			'journal' => ['l\'appareil imprime l\'original', 'l\'appareil imprime un duplicata'],
			'calls' => ['sceau', 'émission', 'sceau', 'émission'],
			'line' => ['printed' => TRUE, 'seal' => 'acte', 'sent' => FALSE],
		], $result['twoTabs'], 'R1 : l\'onglet B lit la base, imprime un duplicata et n\'appelle pas doCloseTicket');

		$this->assertEquals([
			'print' => ['rejeté : gabarit incomplet', 'printed'],
			'lineAfterFailure' => ['printed' => FALSE, 'seal' => NULL, 'sent' => FALSE],
			'journal' => ['l\'appareil imprime l\'original'],
			'calls' => ['sceau', 'émission'],
		], $result['fill'], 'un gabarit incomplet n\'écrit rien, et le geste suivant sort l\'original');

		$this->assertEquals([
			'print' => 'refused',
			'journal' => [],
			'calls' => [],
			'line' => ['printed' => FALSE, 'seal' => NULL, 'sent' => FALSE],
		], $result['otherKey'], 'une vente d\'une autre clé n\'est ni scellée ni émise');

	}

	/**
	 * Un poste terminé dont un acte de ticket attend n'est pas remplacé par la prise suivante (relecture de L5b) :
	 * l'entrée neuve prendrait la même place, et plus rien n'enverrait l'acte de l'ancienne clé. Le poste se laisse
	 * remplacer une fois sa file et ses actes partis.
	 */
	public function testEndedPosteWithAWaitingActIsNotReplaced(): void {

		$printed = ['ticketAt' => 1000, 'ticketSeal' => 'acte'];

		$cases = [
			'terminé, rien ne reste' => [TRUE, 'ended', []],
			'terminé, acte en attente' => [FALSE, 'ended', [$this->getSale(1, ['state' => 'sent', 'saleId' => 91, 'ticketSent' => FALSE] + $printed)]],
			'terminé, acte d\'une mise de côté en attente' => [FALSE, 'ended', [$this->getSale(1, ['state' => 'setAside', 'ticketSent' => FALSE] + $printed)]],
			'terminé, acte pris' => [TRUE, 'ended', [$this->getSale(1, ['state' => 'sent', 'saleId' => 91, 'ticketSent' => TRUE] + $printed)]],
			'terminé, acte refusé pour de bon' => [TRUE, 'ended', [$this->getSale(1, ['state' => 'sent', 'saleId' => 91, 'ticketSent' => FALSE, 'ticketRefused' => TRUE] + $printed)]],
			'terminé, vente en file' => [FALSE, 'ended', [$this->getSale(1)]],
			'ouvert, rien ne reste' => [FALSE, 'open', []],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const results = {};

			const play = async () => {
				for(const [name, [, state, sales]] of Object.entries(input.cases)) {
					context.SellingMarketDeviceStore = {getSales: () => Promise.resolve(sales)};
					results[name] = await SellingMarketDevice.isEnded({key: "k", state: state});
				}
			};

			play().then(() => emit(results));
		', json_encode(['cases' => $cases], JSON_THROW_ON_ERROR), module: self::DEVICE, class: 'SellingMarketDevice', setup: '
			Object.assign(context, {
				window: {addEventListener() {}},
				document: {addEventListener() {}, getElementById: () => null, qsa() {}}
			});
			vm.runInContext(readFileSync('.json_encode(self::MODULE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		foreach($cases as $name => [$ended]) {
			$this->assertEquals($ended, $result[$name], $name);
		}

	}

	/**
	 * Les actes en attente du poste postés seuls à doTicket, par numéro, sous un délai ramené à 30 ms, celui d'une clé
	 * de poste précédent compris (n° 4) : un acte pris ou refusé pour de bon est noté, et le suivant part (lot R7) ;
	 * `keep`, une réponse sans verdict, une requête rejetée (403, 404, 500) ou une absence de réponse arrêtent la
	 * boucle sans rien noter, et l'acte repartira au prochain envoi. Le corps posté ne porte que le marché, la clé, le
	 * numéro et l'acte scellé. Le rôle de vente retiré, posé avant chaque cas, ne change qu'à une réponse lisible, qui
	 * dit s'il l'est encore (glaçon du 2026-11-23).
	 */
	public function testWaitingActsGoToDoTicket(): void {

		$printed = ['state' => 'sent', 'ticketAt' => 1000, 'ticketSent' => FALSE];

		$sales = [
			$this->getSale(5, ['saleId' => 95, 'ticketSeal' => 'acte-5'] + $printed),
			$this->getSale(1, ['saleId' => 91, 'ticketSeal' => 'acte-1', 'ticketSent' => TRUE] + $printed),
			$this->getSale(3, ['saleId' => 93, 'ticketSeal' => 'acte-3'] + $printed),
			$this->getSale(2, ['saleId' => 92, 'ticketSeal' => 'acte-2'] + $printed),
			$this->getSale(4, ['key' => 'cle-du-poste-precedent', 'state' => 'setAside', 'ticketSeal' => 'acte-4'] + $printed),
		];

		$cases = [
			'tous pris' => [2 => ['verdict' => 'taken'], 3 => ['verdict' => 'taken'], 4 => ['verdict' => 'taken'], 5 => ['verdict' => 'taken']],
			'refusé pour de bon' => [2 => ['verdict' => 'refused'], 3 => ['verdict' => 'taken'], 4 => ['verdict' => 'refused'], 5 => ['verdict' => 'taken']],
			'gardé' => [2 => ['verdict' => 'taken'], 3 => ['verdict' => 'keep']],
			'sans verdict' => [2 => ['ticket' => TRUE]],
			'interdit' => [2 => ['status' => 403]],
			'introuvable' => [2 => ['status' => 404]],
			'erreur du serveur' => [2 => ['status' => 500]],
			'sans réponse' => [2 => ['silence' => TRUE]],
			'rôle retiré' => [2 => ['verdict' => 'keep', 'denied' => TRUE]],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const Send = context.SellingMarketDeviceSend;
			const state = {};

			context.setTimeout = setTimeout;

			context.SellingMarketDeviceStore = {
				getSalesByPoste: () => Promise.resolve(state.sales),
				writeTicketVerdict: (deviceContext, sale, verdict) => {
					state.written.push(sale.sequence + ":" + verdict);
					state.sales = state.sales.map(line => (line.sequence === sale.sequence) ? context.SellingMarketDeviceQueue.settleTicketVerdict(line, verdict) : line);
					return Promise.resolve();
				}
			};

			Send.timeout = 30;
			Send.query = () => ({
				status: null,
				url: function(url) { this.posted = {url: url}; return this; },
				body: function(body) { this.posted.body = body; state.posted.push(this.posted); return this; },
				fetch: function() {
					const answer = state.answers[this.posted.body.sequence];
					return new Promise((resolve, reject) => {
						if(answer.silence) {
							return;
						}
						setTimeout(() => {
							if(answer.status !== undefined) {
								this.status = answer.status;
								reject("");
							} else {
								this.status = 200;
								resolve({...answer, disconnected: false});
							}
						}, 5);
					});
				}
			});

			const results = {};

			const play = async () => {
				for(const [name, answers] of Object.entries(input.cases)) {

					Object.assign(state, {sales: input.sales, answers: answers, posted: [], written: []});
					Send.network = "online";
					Send.denied = true;

					const drained = await Send.drainTickets({market: 2});

					results[name] = {
						drained: drained,
						posted: state.posted.map(posted => posted.body.sequence),
						written: state.written,
						network: Send.network,
						denied: Send.denied,
						first: state.posted[0]
					};

				}
			};

			play().then(() => emit(results));
		', json_encode(['cases' => $cases, 'sales' => $sales], JSON_THROW_ON_ERROR), module: self::SEND, class: 'SellingMarketDeviceSend', setup: '
			vm.runInContext(readFileSync('.json_encode(self::MODULE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		$this->assertEquals(['url' => '/selling/marketDevice:doTicket', 'body' => ['market' => 2, 'key' => $sales[0]['key'], 'sequence' => 2, 'ticketSeal' => 'acte-2']], $result['tous pris']['first'], 'le corps posté');

		$expected = [
			'tous pris' => [[2, 3, 4, 5], ['2:taken', '3:taken', '4:taken', '5:taken'], 'online', FALSE],
			'refusé pour de bon' => [[2, 3, 4, 5], ['2:refused', '3:taken', '4:refused', '5:taken'], 'online', FALSE],
			'gardé' => [[2, 3], ['2:taken'], 'online', FALSE],
			'sans verdict' => [[2], [], 'online', FALSE],
			'interdit' => [[2], [], 'online', TRUE],
			'introuvable' => [[2], [], 'online', TRUE],
			'erreur du serveur' => [[2], [], 'online', TRUE],
			'sans réponse' => [[2], [], 'offline', TRUE],
			'rôle retiré' => [[2], [], 'online', TRUE],
		];

		foreach($expected as $name => [$posted, $written, $network, $denied]) {
			$this->assertEquals(['drained' => TRUE, 'posted' => $posted, 'written' => $written, 'network' => $network, 'denied' => $denied], array_diff_key($result[$name], ['first' => TRUE]), $name);
		}

	}

	/**
	 * Le magasin joué sur une base doublée, dont les transactions passent une à une comme celles d'IndexedDB sur le
	 * même magasin, et dont chaque requête répond après le tour courant. `input.sales` est le contenu du magasin
	 * `sale` au départ.
	 */
	protected function evaluateStore(string $scenario, array $input): mixed {

		return MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const Store = SellingMarketDeviceStore;
			const poste = {structure: 12, market: 345, user: 6};
			const sales = new Map(input.sales.map(sale => [JSON.stringify([sale.key, sale.sequence]), sale]));

			const request = result => {
				const value = {result: result, onsuccess: null};
				setTimeout(() => value.onsuccess?.(), 0);
				return value;
			};

			const stores = {
				sale: {
					get: key => request(structuredClone(sales.get(JSON.stringify(key)))),
					put: sale => sales.set(JSON.stringify([sale.key, sale.sequence]), structuredClone(sale)),
					delete: key => sales.delete(JSON.stringify(key)),
					index: name => ({getAll: key => request([...sales.values()]
						.filter(sale => (name === "poste") ? JSON.stringify([sale.structure, sale.market, sale.user]) === JSON.stringify(key) : (sale.key === key || sale.user === key))
						.map(sale => structuredClone(sale)))})
				},
				service: {get: () => request(structuredClone(input.entry))},
				snapshot: {index: () => ({getAllKeys: () => request([])})},
				contact: {get: () => request(undefined)}
			};

			// Une transaction après l\'autre : la suivante ne commence qu\'une fois les requêtes de la précédente servies
			let queue = Promise.resolve();
			Store.run = (names, mode, callback) => {
				const run = queue.then(() => {
					const value = callback(stores);
					return new Promise(resolve => setTimeout(resolve, 5)).then(() => (value instanceof Object && "onsuccess" in value) ? value.result : value);
				});
				queue = run.catch(() => null);
				return run;
			};
			Store.notify = () => null;

			'.$scenario.'
		', json_encode($input + ['now' => self::NOW], JSON_THROW_ON_ERROR), module: self::STORE, class: 'SellingMarketDeviceStore', setup: '
			Object.assign(context, {setTimeout: setTimeout, structuredClone: structuredClone});
			vm.runInContext(readFileSync('.json_encode(self::MODULE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

	}

	/**
	 * S5 : deux onglets qui impriment ensemble n'obtiennent qu'un original, l'impression relisant la ligne dans sa
	 * transaction. Un envoi parti d'une lecture antérieure ne perd pas l'émission, et ne remet jamais `ticketSent` à
	 * faux.
	 */
	public function testStorePrintsOneOriginal(): void {

		$result = $this->evaluateStore('
			const sale = input.sales[0];
			Promise.all([
				Store.printTicket(poste, sale.key, sale.sequence, 1000, "acte"),
				Store.printTicket(poste, sale.key, sale.sequence, 1001, "acte")
			])
				.then(duplicates => Store.updateSale({...sale, state: "sent", saleId: 91}).then(() => duplicates))
				.then(duplicates => Store.getSales(sale.key).then(rows => ({duplicates: duplicates, row: rows[0]})))
				.then(first => Store.writeTicketVerdict(poste, first.row, "taken")
					.then(() => Store.updateSale({...first.row, ticketSent: false}))
					.then(() => Store.getSales(sale.key))
					.then(rows => emit({...first, sentKept: rows[0].ticketSent, missing: null})))
				.catch(error => emit({error: String(error)}));
		', ['sales' => [$this->getSale(1, ['state' => 'sending', 'ticketAt' => NULL, 'ticketSeal' => NULL, 'ticketSent' => FALSE])], 'entry' => ['key' => '0f3b6d21-8c4a-4e7f-b9d2-5a1c3e7f9b08']]);

		$this->assertEquals(NULL, $result['error'] ?? NULL);

		$duplicates = $result['duplicates'];
		sort($duplicates);

		$this->assertEquals([FALSE, TRUE], $duplicates, 'un original et un duplicata');
		$this->assertEquals([1000, 'acte', 'sent', 91], [$result['row']['ticketAt'], $result['row']['ticketSeal'], $result['row']['state'], $result['row']['saleId']], 'l\'envoi écrit son état sans effacer l\'émission');
		$this->assertTrue($result['sentKept'], 'ticketSent ne repasse jamais à faux');

	}

	/**
	 * Une vente reçue dont l'acte attend ne quitte pas l'appareil : ni quand l'écran gardé la porte, ni à la
	 * déconnexion explicite, qui lui retire les noms que seul l'écran lisait (lot R7). Une vente reçue sans ticket,
	 * dont l'acte est pris ou refusé pour de bon, s'en va comme avant.
	 */
	public function testWaitingActStaysOnTheDevice(): void {

		$printed = ['ticketAt' => 1000, 'ticketSeal' => 'acte'];
		$names = ['customerName' => 'Anatole Vernier', 'readerName' => 'TPE du stand'];

		$result = $this->evaluateStore('
			const key = input.sales[0].key;
			Store.deleteSent(poste, key, [91, 92, 93, 94])
				.then(() => Store.getSales(key))
				.then(afterSent => {
					input.sales.forEach(sale => stores.sale.put(sale));
					return Store.eraseUser(6).then(() => Store.getSales(key)).then(afterUser => emit({
						sent: afterSent.map(sale => sale.sequence),
						user: afterUser.map(sale => sale.sequence),
						namesSent: afterSent.map(sale => sale.customerName),
						namesUser: afterUser.map(sale => [sale.customerName, sale.readerName])
					}));
				})
				.catch(error => emit({error: String(error)}));
		', ['sales' => [
			$this->getSale(1, ['state' => 'sent', 'saleId' => 91, 'user' => 6, 'ticketSent' => FALSE] + $printed + $names),
			$this->getSale(2, ['state' => 'sent', 'saleId' => 92, 'user' => 6, 'ticketSent' => TRUE] + $printed + $names),
			$this->getSale(3, ['state' => 'sent', 'saleId' => 93, 'user' => 6] + $names),
			$this->getSale(4, ['state' => 'sent', 'saleId' => 93, 'user' => 6, 'ticketSent' => FALSE, 'ticketRefused' => TRUE] + $printed + $names),
		]]);

		$this->assertEquals(NULL, $result['error'] ?? NULL);
		$this->assertEquals([1], $result['sent'], 'l\'écran gardé n\'efface pas la vente dont l\'acte attend');
		$this->assertEquals(['Anatole Vernier'], $result['namesSent'], 'l\'écran gardé lui laisse ses noms');
		$this->assertEquals([1], $result['user'], 'la déconnexion non plus');
		$this->assertEquals([[NULL, NULL]], $result['namesUser'], 'la déconnexion lui retire ses noms');

	}

	/**
	 * Le verdict de doTicket sur un acte posté seul (lot R7) : `taken` le note pris, `refused` le note refusé et la
	 * vente ne retient plus l'effacement du poste ; tout autre verdict, absent compris, ne change rien. Une ligne
	 * écrite avant R7, sans `ticketRefused`, attend toujours son acte. La réduction retire les noms et garde le corps
	 * scellé, dont le duplicata s'imprime.
	 */
	public function testTicketVerdictSettlesTheAct(): void {

		$waiting = $this->getSale(1, ['state' => 'sent', 'saleId' => 91, 'ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE, 'ticketRefused' => FALSE, 'customerName' => 'Anatole Vernier', 'readerName' => 'TPE du stand', 'sale' => ['marketSequence' => 1]]);
		$before = array_diff_key($waiting, ['ticketRefused' => TRUE]);

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const Queue = SellingMarketDeviceQueue;
			const settled = verdict => Queue.settleTicketVerdict(input.waiting, verdict);
			emit({
				taken: [settled("taken").ticketSent, Queue.isTicketWaiting(settled("taken"))],
				refused: [settled("refused").ticketRefused, settled("refused").ticketSent, Queue.isTicketWaiting(settled("refused")), Queue.blocksErase([settled("refused")], [], false)],
				unchanged: ["keep", undefined, "show", "Refused", true].map(verdict => Queue.settleTicketVerdict(input.waiting, verdict) === input.waiting),
				before: [Queue.isTicketWaiting(input.before), Queue.blocksErase([input.before], [], false)],
				created: Queue.create({structure: 1, market: 2, user: 3}, "k", {marketSequence: 1, items: [], payments: []}).ticketRefused,
				reduced: Queue.reduceSent(input.waiting)
			});
		', json_encode(['waiting' => $waiting, 'before' => $before], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceQueue');

		$this->assertEquals([TRUE, FALSE], $result['taken'], 'pris');
		$this->assertEquals([TRUE, FALSE, FALSE, FALSE], $result['refused'], 'refusé, il ne retient plus le poste');
		$this->assertEquals([TRUE, TRUE, TRUE, TRUE, TRUE], $result['unchanged'], 'seules les chaînes exactes changent la ligne');
		$this->assertEquals([TRUE, TRUE], $result['before'], 'une ligne d\'avant R7 attend son acte');
		$this->assertFalse($result['created'], 'une ligne neuve porte le champ');
		// Une ligne écrite avant le lot R16b nomme son TPE par `readerName`, qui part avec les autres noms
		$this->assertEquals(array_replace(array_diff_key($waiting, ['readerName' => TRUE]), ['customerName' => NULL, 'readerNames' => NULL]), $result['reduced'], 'réduite, la ligne perd ses noms et rien d\'autre');

	}

	/**
	 * L'écriture du verdict sur la ligne relue : sous la clé de l'entrée du poste, la ligne est notée et reste ; sous
	 * une clé qu'aucune entrée ne désigne plus, ou sans entrée, elle n'était là que pour son acte et part, sur `taken`
	 * comme sur `refused`. `keep` ne touche à rien.
	 */
	public function testTicketVerdictErasesTheOrphanLine(): void {

		$printed = ['state' => 'sent', 'structure' => 12, 'market' => 345, 'user' => 6, 'ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE];

		$cases = [
			'clé de l\'entrée, pris' => ['k', 'taken', [['k', 1, TRUE, NULL]]],
			'clé de l\'entrée, refusé' => ['k', 'refused', [['k', 1, FALSE, TRUE]]],
			'clé de l\'entrée, gardé' => ['k', 'keep', [['k', 1, FALSE, NULL]]],
			'clé orpheline, pris' => ['autre', 'taken', []],
			'clé orpheline, refusé' => ['autre', 'refused', []],
			'clé orpheline, gardé' => ['autre', 'keep', [['k', 1, FALSE, NULL]]],
			'sans entrée, refusé' => [NULL, 'refused', []],
		];

		$results = [];

		foreach($cases as $name => [$entryKey, $verdict]) {

			$results[$name] = $this->evaluateStore('
				Store.writeTicketVerdict(poste, input.sales[0], input.verdict)
					.then(() => Store.getSalesByPoste(poste))
					.then(rows => emit(rows.map(row => [row.key, row.sequence, row.ticketSent, row.ticketRefused ?? null])))
					.catch(error => emit({error: String(error)}));
			', ['sales' => [$this->getSale(1, ['key' => 'k'] + $printed)], 'verdict' => $verdict] + (($entryKey === NULL) ? [] : ['entry' => ['key' => $entryKey]]));

		}

		foreach($cases as $name => [, , $expected]) {
			$this->assertEquals($expected, $results[$name], $name);
		}

	}

	/**
	 * La vente refusée d'un poste précédent, mise de côté avec un acte que le serveur n'a pas pris, reste pour cet
	 * acte au lieu de s'effacer (lot R7), passée à l'état rendu et sans ses noms ; drainTickets() la trouve parmi les
	 * actes du poste. Déjà sortie de l'état refusé par un autre onglet, elle n'est pas réécrite.
	 */
	public function testSetAsideOfAPreviousPosteKeepsItsAct(): void {

		$refused = $this->getSale(1, ['key' => 'avant', 'state' => 'refused', 'structure' => 12, 'market' => 345, 'user' => 6, 'ticketAt' => 1000, 'ticketSeal' => 'acte', 'ticketSent' => FALSE, 'customerName' => 'Anatole Vernier', 'readerName' => 'TPE du stand']);

		$result = $this->evaluateStore('
			const Queue = context.SellingMarketDeviceQueue;
			const settled = Queue.settleSetAside(input.sales[0], {verdict: "setAside", ticket: false});
			Store.keepTicket(poste, settled)
				.then(() => Store.getSalesByPoste(poste))
				.then(rows => {
					stores.sale.put({...input.sales[0], state: "setAside"});
					return Store.keepTicket(poste, {...settled, state: "sent"})
						.then(() => Store.getSalesByPoste(poste))
						.then(again => emit({rows: rows, next: Queue.getNextTicket(rows)?.sequence ?? null, again: again.map(row => row.state)}));
				})
				.catch(error => emit({error: String(error)}));
		', ['sales' => [$refused]]);

		$this->assertEquals(NULL, $result['error'] ?? NULL);
		$this->assertEquals(1, count($result['rows']), 'la ligne reste');
		$this->assertEquals(['setAside', FALSE, NULL, NULL, 'acte'], [$result['rows'][0]['state'], $result['rows'][0]['ticketSent'], $result['rows'][0]['customerName'], $result['rows'][0]['readerNames'], $result['rows'][0]['ticketSeal']], 'mise de côté, sans ses noms, avec son acte');
		$this->assertFalse(array_key_exists('readerName', $result['rows'][0]), 'le nom d\'une ligne d\'avant le lot R16b part aussi');
		$this->assertEquals(1, $result['next'], 'son acte attend parmi ceux du poste');
		$this->assertEquals(['setAside'], $result['again'], 'une ligne qui n\'est plus refusée n\'est pas réécrite');

	}

	/**
	 * Le remplacement du mode d'un règlement payé (lot R19) : il se refuse sur une carte passée au TPE, vers un mode
	 * que la vente porte déjà, et après le ticket. L'écran lit le nouveau mode et la trace de l'ancien, le corps scellé
	 * reste tel quel. En file, il attend que la vente parte ; reçue, il part avant l'acte du ticket, que l'envoi de la
	 * vente n'emporte pas tant qu'il attend, le serveur refusant un remplacement après le ticket. Refusé, l'écran
	 * revient au mode d'avant, et la trace dit le mode refusé (lot R19b). Un 4xx sans réponse lisible vaut refus. Un
	 * refus garde sous lui la trace d'un remplacement pris avant sur le même règlement, et les règlements que le serveur
	 * rend avec le refus prennent la place de ceux de l'appareil, avec les traces du serveur et les refus déjà
	 * affichés (lot R19c).
	 */
	public function testReplaceGoesBeforeTheTicket(): void {

		$sale = $this->getSale(1, ['ticketAt' => NULL, 'ticketSeal' => NULL, 'ticketSent' => FALSE, 'ticketRefused' => FALSE, 'replaces' => [], 'sale' => [
			'marketSequence' => 1,
			'payments' => [['method' => 12, 'amount' => 500], ['method' => 3, 'amount' => 180], ['method' => 7, 'amount' => 90, 'checkout' => 41]],
		]]);

		$before = array_diff_key($sale, ['replaces' => TRUE]);

		$result = $this->evaluate('
			const at = "2026-10-10 17:05:00";
			const replaced = Queue.replacePayment(input.sale, 12, 5, at, "acte");
			const printed = Queue.printTicket(replaced, 1000, "ticket").sale;
			const sent = {...printed, state: "sent", saleId: 91};
			const taken = Queue.settleReplaceVerdict(sent, "taken");
			const refused = Queue.settleReplaceVerdict(sent, "refused");
			const refusedAfterTaken = Queue.settleReplaceVerdict(Queue.replacePayment(taken, 5, 4, "2026-10-10 17:07:00", "acte"), "refused");
			const server = [
				{method: 4, amount: 500, replaces: [{fromName: "Chèque", replacedAt: "2026-10-10 17:06:00"}], target: true},
				{method: 3, amount: 180, replaces: [], target: false, external: true},
				{method: 7, amount: 90, replaces: [], target: false}
			];
			const refusedByServer = Queue.settleReplaceVerdict(sent, "refused", server);
			const lost = [{method: 6, methodName: "Bon d\'achat", amount: 500, replaces: [{fromName: "Chèque", replacedAt: "2026-10-10 17:06:00"}], target: false}, server[1], server[2]];
			const refusedWithoutTarget = Queue.settleReplaceVerdict(Queue.replacePayment(refused, 12, 4, "2026-10-10 17:08:00", "acte"), "refused", lost);
			const takenAfterServer = Queue.settleReplaceVerdict(Queue.replacePayment(refusedWithoutTarget, 6, 5, "2026-10-10 17:09:00", "acte"), "taken");
			const refusedTwiceByServer = Queue.settleReplaceVerdict(Queue.replacePayment(refused, 12, 4, "2026-10-10 17:08:00", "acte"), "refused", [{...server[0], method: 6}, server[1], server[2]]);
			emit({
				accept: [[12, 5], [12, 3], [12, 12], [7, 5], [4, 5]].map(([from, to]) => Queue.acceptReplacePayment(input.sale, from, to)),
				payments: Queue.getPayments(replaced),
				body: Queue.getSealedContent(replaced).payments,
				chained: Queue.getPayments(Queue.replacePayment(replaced, 5, 4, at, "acte")).map(payment => [payment.method, (payment.traces ?? []).map(trace => trace.from)]),
				queued: [Queue.isReplacePending(replaced), Queue.isReplaceWaiting(replaced), Queue.getBody(printed, 0).ticketSeal ?? null],
				closed: [Queue.acceptReplace(printed), Queue.acceptReplacePayment(printed, 12, 4)],
				sent: [Queue.getNextReplace([sent])?.sequence ?? null, Queue.getNextTicket([sent]), Queue.isActWaiting(sent), Queue.blocksErase([sent], [], false)],
				taken: [Queue.getNextReplace([taken]), Queue.getNextTicket([taken])?.sequence ?? null, Queue.getBody(taken, 0).ticketSeal, Queue.getPayments(taken)[0].traces[0].sent],
				refused: [Queue.isReplacePending(refused), Queue.getPayments(refused).map(payment => payment.method), Queue.getPayments(refused)[0].traces],
				refusedAfterTaken: Queue.getPayments(refusedAfterTaken)[0],
				refusedByServer: [Queue.isReplacePending(refusedByServer), Queue.getPayments(refusedByServer)],
				external: [3, 4].map(from => Queue.acceptReplacePayment({...input.sale, sale: {...input.sale.sale, payments: server}}, from, 5)),
				refusedTwiceByServer: Queue.getPayments(refusedTwiceByServer)[0].traces,
				refusedWithoutTarget: Queue.getPayments(refusedWithoutTarget)[0],
				takenAfterServer: Queue.getPayments(takenAfterServer)[0],
				verdicts: [{verdict: "taken"}, {verdict: "keep"}, {status: 404}, {status: 403}, {status: 500}, {status: 502}, {status: null}, {timeout: true}].map(outcome => Queue.getReplaceVerdict(outcome)),
				unchanged: ["keep", undefined, "show", "Taken"].map(verdict => Queue.settleReplaceVerdict(sent, verdict) === sent),
				before: [Queue.getPayments(input.before).map(payment => payment.method), Queue.isActWaiting({...input.before, state: "sent"})],
				created: Queue.create({structure: 1, market: 2, user: 3}, "k", {marketSequence: 1, items: [], payments: []}).replaces
			});
		', ['sale' => $sale, 'before' => $before]);

		$this->assertEquals([TRUE, FALSE, FALSE, FALSE, FALSE], $result['accept'], 'vers un mode libre seulement, jamais une carte passée au TPE ni un mode absent');
		$this->assertEquals([
			['method' => 5, 'amount' => 500, 'traces' => [['from' => 12, 'replacedAt' => '2026-10-10 17:05:00', 'sent' => FALSE, 'refused' => FALSE]]],
			['method' => 3, 'amount' => 180],
			['method' => 7, 'amount' => 90, 'checkout' => 41],
		], $result['payments'], 'le nouveau mode, avec la trace de l\'ancien');
		$this->assertEquals($sale['sale']['payments'], $result['body'], 'le corps scellé ne change pas');
		$this->assertEquals([[4, [12, 5]], [3, []], [7, []]], $result['chained'], 'les traces de tous les remplacements, dans l\'ordre');
		$this->assertEquals([TRUE, FALSE, NULL], $result['queued'], 'en file, il attend la vente, qui part sans l\'acte du ticket');
		$this->assertEquals([FALSE, FALSE], $result['closed'], 'le ticket ferme la vente');
		$this->assertEquals([1, NULL, TRUE, TRUE], $result['sent'], 'reçue, il part avant le ticket et retient l\'effacement');
		$this->assertEquals([NULL, 1, 'ticket', TRUE], $result['taken'], 'pris, le ticket part');
		$this->assertEquals([FALSE, [12, 3, 7], [['to' => 5, 'replacedAt' => '2026-10-10 17:05:00', 'refused' => TRUE]]], $result['refused'], 'refusé, l\'écran revient au mode d\'avant et dit le mode refusé');
		$this->assertEquals(['method' => 5, 'amount' => 500, 'traces' => [
			['from' => 12, 'replacedAt' => '2026-10-10 17:05:00', 'sent' => TRUE, 'refused' => FALSE],
			['to' => 4, 'replacedAt' => '2026-10-10 17:07:00', 'refused' => TRUE],
		]], $result['refusedAfterTaken'], 'un refus laisse la trace du remplacement pris avant lui');
		$this->assertEquals([FALSE, [
			['method' => 4, 'amount' => 500, 'traces' => [
				['fromName' => 'Chèque', 'replacedAt' => '2026-10-10 17:06:00', 'sent' => TRUE, 'refused' => FALSE],
				['to' => 5, 'replacedAt' => '2026-10-10 17:05:00', 'refused' => TRUE],
			]],
			['method' => 3, 'amount' => 180, 'external' => TRUE, 'traces' => []],
			['method' => 7, 'amount' => 90, 'checkout' => 41, 'traces' => []],
		]], $result['refusedByServer'], 'le serveur rend le mode réel et sa trace, le refus reste dessous, la carte garde son envoi et le règlement identifié par le pointage le reste');
		$this->assertEquals([FALSE, TRUE], $result['external'], 'le règlement identifié par le pointage ne se remplace plus, son voisin si');
		$this->assertEquals([
			['to' => 5, 'replacedAt' => '2026-10-10 17:05:00', 'refused' => TRUE],
			['fromName' => 'Chèque', 'replacedAt' => '2026-10-10 17:06:00', 'sent' => TRUE, 'refused' => FALSE],
			['to' => 4, 'replacedAt' => '2026-10-10 17:08:00', 'refused' => TRUE],
		], $result['refusedTwiceByServer'], 'un refus déjà affiché reste à son heure parmi les traces du serveur, le dernier dessous');
		$this->assertEquals(['method' => 6, 'methodName' => 'Bon d\'achat', 'amount' => 500, 'traces' => [
			['to' => 5, 'replacedAt' => '2026-10-10 17:05:00', 'refused' => TRUE],
			['fromName' => 'Chèque', 'replacedAt' => '2026-10-10 17:06:00', 'sent' => TRUE, 'refused' => FALSE],
			['to' => 4, 'replacedAt' => '2026-10-10 17:08:00', 'refused' => TRUE],
		]], $result['refusedWithoutTarget'], 'sans règlement visé, les refus vont au premier, avec le nom d\'un mode que l\'appareil ne connait pas');
		$this->assertEquals([5, FALSE], [$result['takenAfterServer']['method'], array_key_exists('methodName', $result['takenAfterServer'])], 'pris ensuite, le règlement quitte le nom du mode remplacé');
		$this->assertEquals(['taken', 'keep', 'refused', 'refused', 'keep', 'keep', 'keep', 'keep'], $result['verdicts'], 'un 4xx refuse, un 5xx et l\'absence de réponse gardent l\'acte');
		$this->assertEquals([TRUE, TRUE, TRUE, TRUE], $result['unchanged'], 'seules les chaînes exactes changent la ligne');
		$this->assertEquals([[12, 3, 7], FALSE], $result['before'], 'une ligne d\'avant R19 n\'a aucun remplacement');
		$this->assertEquals([], $result['created'], 'une ligne neuve porte le champ');

	}

	/**
	 * Le ticket demandé par e-mail (lot ticket-differe) : il se demande sans réseau, sur une vente en file comme
	 * reçue, compte aussitôt comme sorti, et ne part qu'une fois la vente reçue et l'acte de son ticket imprimé parti.
	 * Envoyé, l'adresse s'efface ; refusé, elle reste pour être corrigée. Une vente mise de côté la perd.
	 */
	public function testTicketEmailIsKeptUntilItIsSent(): void {

		$queued = $this->getSale(1, ['ticketAt' => NULL, 'ticketSent' => FALSE, 'ticketRefused' => FALSE, 'replaces' => [], 'ticketEmail' => NULL]);

		$result = $this->evaluate('
			const email = "zztest.ticket@example.org";
			const queued = input.queued;
			const requested = Queue.requestTicketEmail(queued, email, 5000);
			const sent = {...requested, state: "sent", saleId: 91};
			const printed = {...sent, ticketAt: 4000, ticketSeal: "acte"};
			const taken = Queue.settleTicketEmailVerdict(sent, "taken", null, 6000);
			const refused = Queue.settleTicketEmailVerdict(sent, "refused", "email", 6000);
			const lost = Queue.settleTicketEmailVerdict(sent, "refused", null, 6000);
			const setAside = Queue.settle(requested, {verdict: "setAside"}, 6000);
			const customer = Queue.requestTicketEmail(queued, null, 5000);
			emit({
				accept: [Queue.acceptTicketEmail(queued), Queue.acceptTicketEmail({...queued, state: "setAside"}), Queue.acceptTicketEmail({...queued, state: "refused"}), Queue.acceptTicketEmail({...queued, sale: {marketSequence: 1, canceled: true}}), Queue.acceptTicketEmail(sent)],
				issued: [Queue.isTicketIssued(queued), Queue.isTicketIssued(requested), Queue.isTicketPrinted(requested)],
				closed: [Queue.acceptCorrect({...requested, state: "sent"}, []), Queue.acceptReplace(sent)],
				body: Queue.getBody(requested, 0),
				waiting: [Queue.isTicketEmailWaiting(requested), Queue.isTicketEmailWaiting(sent), Queue.isActWaiting(sent), Queue.blocksErase([sent], [], false)],
				next: [Queue.getNextTicketEmail([requested]), Queue.getNextTicketEmail([sent])?.sequence ?? null, Queue.getNextTicketEmail([printed]), Queue.getNextTicket([printed])?.sequence ?? null, Queue.getNextTicketEmail([{...printed, ticketSent: true}])?.sequence ?? null],
				print: [Queue.printTicket(sent, 7000, "acte").duplicate, Queue.printTicket(sent, 7000, "acte").sale.ticketSeal, Queue.printTicket(taken, 7000, "acte").duplicate, Queue.isTicketPrinted(Queue.printTicket(taken, 7000, "acte").sale), Queue.printTicket(refused, 7000, "acte").duplicate],
				reopened: [Queue.isTicketIssued(refused), Queue.isTicketIssued(lost), Queue.isTicketIssued(taken), Queue.acceptCorrect(refused, []), Queue.isTicketDuplicate(sent), Queue.isTicketDuplicate(taken)],
				taken: [taken.ticketEmail.email, taken.ticketEmail.sentAt, Queue.isActWaiting(taken), Queue.acceptTicketEmail(taken)],
				refused: [refused.ticketEmail.email, refused.ticketEmail.refused, refused.ticketEmail.refusedAt, Queue.isActWaiting(refused), Queue.acceptTicketEmail(refused)],
				lost: [lost.ticketEmail.refused, lost.ticketEmail.email],
				unchanged: ["keep", undefined, "show"].map(verdict => Queue.settleTicketEmailVerdict(sent, verdict, null, 6000) === sent),
				setAside: [setAside.state, setAside.ticketEmail.email, Queue.isActWaiting(setAside), Queue.acceptTicketEmail(setAside)],
				customer: [customer.ticketEmail.email, customer.ticketEmail.customer],
				created: [Queue.create({structure: 1, market: 2, user: 3}, "k", {marketSequence: 1, items: [], payments: []}).ticketEmail, Queue.create({structure: 1, market: 2, user: 3}, "k", {marketSequence: 1, items: [], payments: []}, "Anatole", {}, true).customerEmail]
			});
		', ['queued' => $queued]);

		$this->assertEquals([TRUE, FALSE, FALSE, FALSE, FALSE], $result['accept'], 'en file comme reçue, jamais mise de côté, refusée ni annulée, ni deux fois de suite');
		$this->assertEquals([FALSE, TRUE, FALSE], $result['issued'], 'demandé, le ticket compte comme sorti sans être imprimé');
		$this->assertEquals([TRUE, FALSE], $result['closed'], 'la vente se corrige encore, ses règlements ne changent plus de mode');
		$this->assertFalse(array_key_exists('ticketEmail', $result['body']), 'l\'adresse ne part pas avec la vente');
		$this->assertEquals([FALSE, TRUE, TRUE, TRUE], $result['waiting'], 'elle attend la vente reçue, puis retient la ligne et l\'effacement du poste');
		$this->assertEquals([NULL, 1, NULL, 1, 1], $result['next'], 'elle part après l\'acte du ticket imprimé');
		$this->assertEquals([FALSE, 'acte', TRUE, FALSE, FALSE], $result['print'], 'en attente ou refusé, l\'e-mail n\'a rien fait sortir : l\'impression est l\'original et son acte ; parti, elle est un duplicata, sans acte');
		$this->assertEquals([FALSE, FALSE, TRUE, TRUE, FALSE, TRUE], $result['reopened'], 'une demande refusée rouvre la vente, une demande partie la garde fermée');
		$this->assertEquals([NULL, 6000, FALSE, TRUE], $result['taken'], 'envoyée, l\'adresse s\'efface, et le ticket peut repartir');
		$this->assertEquals(['zztest.ticket@example.org', 'email', 6000, FALSE, TRUE], $result['refused'], 'refusée, l\'adresse reste pour être corrigée');
		$this->assertEquals(['sale', NULL], $result['lost'], 'un autre refus ne propose pas de corriger l\'adresse, qui quitte l\'appareil');
		$this->assertEquals([TRUE, TRUE, TRUE], $result['unchanged'], 'tout autre verdict laisse la demande attendre');
		$this->assertEquals(['setAside', NULL, FALSE, FALSE], $result['setAside'], 'mise de côté, la vente perd l\'adresse, qui ne partira jamais');
		$this->assertEquals([NULL, TRUE], $result['customer'], 'vers la fiche du client, sans adresse sur l\'appareil');
		$this->assertEquals([NULL, TRUE], $result['created'], 'une vente neuve sans demande, et l\'adresse du client dite par un booléen');

	}

	/**
	 * Les demandes de ticket par e-mail en attente partent à doTicketEmail après les actes des tickets imprimés, par
	 * numéro, sous le même délai : une demande envoyée ou refusée pour de bon est notée et la suivante part ; `keep`,
	 * une absence de réponse, une erreur du serveur ou un 4xx sans verdict arrêtent la boucle sans rien noter, comme
	 * pour l'acte d'un ticket. Le corps posté porte l'adresse, ou seulement `customer` pour la fiche.
	 */
	public function testWaitingTicketEmailsGoToDoTicketEmail(): void {

		$address = 'zztest.ticket@example.org';
		$requested = fn(?string $email) => ['email' => $email, 'customer' => ($email === NULL), 'requestedAt' => 5000, 'sentAt' => NULL, 'refusedAt' => NULL, 'refused' => NULL];

		$sales = [
			$this->getSale(4, ['state' => 'sent', 'saleId' => 94, 'ticketAt' => NULL, 'ticketEmail' => $requested(NULL)]),
			$this->getSale(2, ['state' => 'sent', 'saleId' => 92, 'ticketAt' => 1000, 'ticketSeal' => 'acte-2', 'ticketSent' => FALSE, 'ticketEmail' => NULL]),
			$this->getSale(3, ['state' => 'sent', 'saleId' => 93, 'ticketAt' => NULL, 'ticketEmail' => $requested($address)]),
			$this->getSale(5, ['state' => 'queued', 'ticketAt' => NULL, 'ticketEmail' => $requested($address)]),
		];

		$cases = [
			'tous pris' => ['ticket' => ['verdict' => 'taken'], 3 => ['verdict' => 'taken'], 4 => ['verdict' => 'taken']],
			'adresse refusée' => ['ticket' => ['verdict' => 'taken'], 3 => ['verdict' => 'refused', 'reason' => 'email'], 4 => ['verdict' => 'taken']],
			'gardé' => ['ticket' => ['verdict' => 'taken'], 3 => ['verdict' => 'keep']],
			'interdit' => ['ticket' => ['verdict' => 'taken'], 3 => ['status' => 403]],
			'erreur du serveur' => ['ticket' => ['verdict' => 'taken'], 3 => ['status' => 500]],
			'sans réponse' => ['ticket' => ['verdict' => 'taken'], 3 => ['silence' => TRUE]],
			'ticket imprimé gardé' => ['ticket' => ['verdict' => 'keep']],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const Send = context.SellingMarketDeviceSend;
			const Queue = context.SellingMarketDeviceQueue;
			const state = {};

			context.setTimeout = setTimeout;

			const replace = (sale, settled) => state.sales = state.sales.map(line => (line.sequence === sale.sequence) ? settled : line);

			context.SellingMarketDeviceStore = {
				getSalesByPoste: () => Promise.resolve(state.sales),
				writeTicketVerdict: (deviceContext, sale, verdict) => {
					state.written.push(sale.sequence + ":ticket:" + verdict);
					replace(sale, Queue.settleTicketVerdict(sale, verdict));
					return Promise.resolve();
				},
				writeTicketEmailVerdict: (deviceContext, sale, verdict, reason, now) => {
					state.written.push(sale.sequence + ":email:" + verdict + ":" + reason);
					replace(sale, Queue.settleTicketEmailVerdict(sale, verdict, reason, now));
					return Promise.resolve();
				}
			};

			Send.timeout = 30;
			Send.query = () => ({
				status: null,
				url: function(url) { this.posted = {url: url}; return this; },
				body: function(body) { this.posted.body = body; state.posted.push(this.posted); return this; },
				fetch: function() {
					const answer = (this.posted.url === "/selling/marketDevice:doTicket") ? state.answers.ticket : state.answers[this.posted.body.sequence];
					return new Promise((resolve, reject) => {
						if(answer.silence) {
							return;
						}
						setTimeout(() => {
							if(answer.status !== undefined) {
								this.status = answer.status;
								reject("");
							} else {
								this.status = 200;
								resolve({...answer, disconnected: false});
							}
						}, 5);
					});
				}
			});

			const results = {};

			const play = async () => {
				for(const [name, answers] of Object.entries(input.cases)) {

					Object.assign(state, {sales: input.sales, answers: answers, posted: [], written: []});
					Send.network = "online";

					await Send.drainTickets({market: 2});

					results[name] = {
						posted: state.posted.map(posted => posted.url.split(":")[1] + ":" + posted.body.sequence),
						written: state.written,
						network: Send.network,
						bodies: state.posted.filter(posted => posted.url.endsWith("doTicketEmail")).map(posted => posted.body),
						emails: state.sales.map(sale => sale.ticketEmail?.email ?? null)
					};

				}
			};

			play().then(() => emit(results));
		', json_encode(['cases' => $cases, 'sales' => $sales], JSON_THROW_ON_ERROR), module: self::SEND, class: 'SellingMarketDeviceSend', setup: '
			vm.runInContext(readFileSync('.json_encode(self::MODULE).', "utf8") + ";globalThis.SellingMarketDeviceQueue = SellingMarketDeviceQueue;", context);
		');

		$this->assertEquals([
			['market' => 2, 'key' => $sales[0]['key'], 'sequence' => 3, 'requestedAt' => 5000, 'email' => $address],
			['market' => 2, 'key' => $sales[0]['key'], 'sequence' => 4, 'requestedAt' => 5000, 'customer' => 1],
		], $result['tous pris']['bodies'], 'les corps postés');

		$kept = [NULL, NULL, $address, $address];

		$expected = [
			'tous pris' => [['doTicket:2', 'doTicketEmail:3', 'doTicketEmail:4'], ['2:ticket:taken', '3:email:taken:null', '4:email:taken:null'], 'online', [NULL, NULL, NULL, $address]],
			'adresse refusée' => [['doTicket:2', 'doTicketEmail:3', 'doTicketEmail:4'], ['2:ticket:taken', '3:email:refused:email', '4:email:taken:null'], 'online', $kept],
			'gardé' => [['doTicket:2', 'doTicketEmail:3'], ['2:ticket:taken'], 'online', $kept],
			'interdit' => [['doTicket:2', 'doTicketEmail:3'], ['2:ticket:taken'], 'online', $kept],
			'erreur du serveur' => [['doTicket:2', 'doTicketEmail:3'], ['2:ticket:taken'], 'online', $kept],
			'sans réponse' => [['doTicket:2', 'doTicketEmail:3'], ['2:ticket:taken'], 'offline', $kept],
			'ticket imprimé gardé' => [['doTicket:2'], [], 'online', $kept],
		];

		foreach($expected as $name => [$posted, $written, $network, $emails]) {
			$this->assertEquals(['posted' => $posted, 'written' => $written, 'network' => $network, 'emails' => $emails], array_diff_key($result[$name], ['bodies' => TRUE]), $name);
		}

	}

	/**
	 * La demande d'e-mail écrite sur la ligne relue : une seconde demande ne s'écrit pas tant que la première attend.
	 * Son verdict s'écrit sur la ligne relue, sauf si une nouvelle demande, à une autre heure, l'a remplacée pendant
	 * l'envoi. Sous une clé qu'aucune entrée ne désigne plus, la ligne n'était là que pour sa demande et part.
	 */
	public function testStoreKeepsTheTicketEmailRequest(): void {

		$sale = $this->getSale(1, ['key' => 'k', 'state' => 'sent', 'saleId' => 91, 'structure' => 12, 'market' => 345, 'user' => 6, 'ticketAt' => NULL, 'ticketEmail' => NULL]);

		$cases = [
			'clé de l\'entrée' => 'k',
			'clé orpheline' => 'autre',
		];

		$results = [];

		foreach($cases as $name => $entryKey) {

			$results[$name] = $this->evaluateStore('
				const Queue = context.SellingMarketDeviceQueue;
				const sale = input.sales[0];
				const read = () => Store.getSalesByPoste(poste).then(rows => rows.map(row => row.ticketEmail));
				Store.requestTicketEmail(poste, sale.key, sale.sequence, "zztest.un@example.org", 1000)
					.then(first => Store.requestTicketEmail(poste, sale.key, sale.sequence, "zztest.deux@example.org", 1001)
						.then(second => read().then(requested => ({written: [first, second], requested: requested}))))
					.then(state => Store.getSalesByPoste(poste).then(rows => {
						const posted = rows[0];
						stores.sale.put({...posted, ticketEmail: {...posted.ticketEmail, requestedAt: 2000}});
						return Store.writeTicketEmailVerdict(poste, posted, "taken", null, 3000)
							.then(read)
							.then(replaced => {
								stores.sale.put(posted);
								return Store.writeTicketEmailVerdict(poste, posted, "refused", "email", 3000)
									.then(read)
									.then(refused => emit({...state, replaced: replaced, refused: refused}));
							});
					}))
					.catch(error => emit({error: String(error)}));
			', ['sales' => [$sale], 'entry' => ['key' => $entryKey]]);

		}

		$requested = ['email' => 'zztest.un@example.org', 'customer' => FALSE, 'requestedAt' => 1000, 'sentAt' => NULL, 'refusedAt' => NULL, 'refused' => NULL];

		foreach($cases as $name => $entryKey) {

			$result = $results[$name];

			$this->assertEquals(NULL, $result['error'] ?? NULL, $name);
			$this->assertEquals([TRUE, FALSE], $result['written'], $name.' : la seconde demande attend la première');
			$this->assertEquals([$requested], $result['requested'], $name);
			$this->assertEquals([array_replace($requested, ['requestedAt' => 2000])], $result['replaced'], $name.' : le verdict d\'une demande remplacée ne s\'écrit pas');

			$this->assertEquals(
				($entryKey === 'k') ? [array_replace($requested, ['refusedAt' => 3000, 'refused' => 'email'])] : [],
				$result['refused'],
				$name.' : refusée, l\'adresse reste ; orpheline, la ligne part'
			);

		}

	}

}
?>