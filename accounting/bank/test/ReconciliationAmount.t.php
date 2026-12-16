<?php
namespace bank;

/**
 * Ce que le panneau de rapprochement propose quand il s'ouvre sur le montant du mouvement, sans client
 * ni tiers choisi (chantier virements de marché, lot 2).
 *
 * La liste réunit les règlements en attente, les ventes sans règlement, les factures et les factures
 * électroniques dont le montant approche ce qui reste à rapprocher : à l'écart de la structure près
 * (`reconciliationDifferenceAmountMax`), jamais au-dessus, sur la fenêtre de
 * `CashSetting::PARTNER_DELAY_RECONCILIATION` de chaque côté de la date du mouvement, hors les groupés
 * de marché que le partage a éclatés et les ventes de caisse dont le groupé est déjà traité. Elle se
 * rend triée montant exact d'abord, puis par proximité de la date du mouvement, puis du reste, et bornée à
 * `BankSetting::RECONCILIATION_BY_AMOUNT_MAX` propositions (montant exact d'abord depuis le 07/10/2026).
 *
 * Depuis le 07/10/2026, le panneau part du libellé : la liste par montant ne sert plus que lorsque le
 * libellé ne désigne aucun client ou tiers qui ait un document à rapprocher (`reconciliation.p.php`).
 *
 * Depuis l'étape 2, la liste du client (`getElementsForReconciliation()`) se rend dans le même ordre, le
 * règlement que la précomptabilité a désigné prend la tête de la liste par montant s'il n'y figure pas, et
 * le second passage d'un rapprochement partiel rouvre sur la contrepartie du dernier rapprochement écrit
 * (`getByCashflow()`, `getCounterpartByReconciliation()`). Depuis la recette du 23/09, une contrepartie dont
 * tout est rapproché ne rouvre pas (décision B), et la ligne seule d'une liste que l'utilisateur n'a pas
 * choisie arrive cochée, sur le client rouvert comme sur le montant (décision A, `getElementChecked()`).
 *
 * Chaque contrôle sait échouer sur un seul geste, vérifié le 23/09/2026 :
 * - la tolérance : `$gapMax` remplacé par 0 dans `getPaymentCollectionByAmount()` ;
 * - la fenêtre : `getWindow()` ramené au passé seul ;
 * - le groupé traité : `joinMarketHandled()` retiré de la requête des ventes ;
 * - l'ordre : le `sort()` SQL retiré et `sortByProximity()` rendu sans trier ;
 * - le montant exact d'abord : la première clé de `sortByProximity()` retirée (vérifié le 07/10/2026) ;
 * - la contrepartie : `getCounterpartByPayment()` ramené à `$ePayment['sale']['customer']` ;
 * - la borne : le `slice()` de `getElementsByAmount()` retiré ;
 * - le reste nul : le `> 0` de `getCollectionByAmount()` retiré sur les ventes ;
 * - le règlement désigné : la mise en tête de `getElementsByAmount()` retirée ;
 * - la liste du client : le `sortByProximity()` de `getElementsForReconciliation()` retiré ;
 * - le second passage : le tri de `getByCashflow()` inversé ;
 * - la contrepartie épuisée : la garde des listes vides de `getCounterpartByCashflow()` retirée ;
 * - la ligne seule : le `count() === 1` de `getElementChecked()` retiré ;
 * - le zéro : l'étape `positive` retirée, le 0 retombe dans `tooHigh` qui ne le nomme pas, le -1 passe
 *   et le champ vidé fait lever un `TypeError` dans `tooHigh` (mesuré avant la correction, 15:45).
 * - le règlement annoncé : `getPendingElement()` rendant le règlement tel quel, le panneau lève sur
 *   `abs(null)` (relevé en production le 11/10/2026) ;
 * - le règlement de facture : `getInvoiceSelection()` ramenée à l'ancienne sélection sans `paymentStatus` ni
 *   `priceIncludingVat`, avertissements nommés ; `appendCollection()` rétabli, le règlement n'est plus
 *   proposé ni sur le montant ni sur le client (vérifié le 24/09/2026).
 *
 * Lancement : dev/test package=bank file=ReconciliationAmount
 */
class ReconciliationAmountTest extends ReconciliationFixtureTest {

	const AMOUNT = 42.60;

	const GAP_MAX = 3.0;

	public function init(): void {

		parent::init();

		// Le rapprochement lit la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/** Le rapprochement tel que le panneau le pose à l'ouverture : le mouvement, et ce qu'il reste à rapprocher. */
	private function buildReconciliationByAmount(float $amount, string $date): Reconciliation {

		return new Reconciliation([
			'cashflow' => $this->buildCashflow(Cashflow::CREDIT, $amount, $date),
			'amount' => $amount,
			'source' => Reconciliation::SALE,
		]);

	}

	/** Le rapprochement tel que le second passage le pose : le mouvement lu en base, et ce qu'il lui reste. */
	private function buildReconciliationByCashflow(Cashflow $eCashflow): Reconciliation {

		return new Reconciliation([
			'cashflow' => $eCashflow,
			'amount' => abs($eCashflow->getReconciliationMissing()),
			'source' => Reconciliation::SALE,
		]);

	}

	/**
	 * Le rapprochement tel que le panneau le poste sur une vente réglée par virement, rendu par son
	 * `FailWatch` : le règlement est relu par le Lib avant `build()`, comme la page le fait.
	 */
	private function buildFromInput(float|string $amount, \selling\Sale $eSale): \FailWatch {

		$fw = new \FailWatch();

		$ePayment = $this->getPaymentForReconciliation($eSale);
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du montant à contrôler', \Clock::date());

		$eReconciliation = new Reconciliation(['source' => Reconciliation::SALE]);
		$eReconciliation['payment'] = \payment\PaymentLib::getById($ePayment['id']);

		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => $amount,
		]);

		return $fw;

	}

	/** Les propositions du panneau pour un crédit du montant, daté du jour sauf mention. */
	private function listByAmount(float $amount = self::AMOUNT, string $date = ''): \Collection {

		$this->setReconciliationGapMax(self::GAP_MAX);

		return ReconciliationLib::getElementsByAmount($this->buildReconciliationByAmount($amount, $date ?: \Clock::date()), self::GAP_MAX);

	}

	private function containsPayment(\Collection $cElementByAmount, int $paymentId): bool {

		return $cElementByAmount->find(fn($eElement) => ($eElement instanceof \payment\Payment and $eElement['id'] === $paymentId))->notEmpty();

	}

	private function containsElement(\Collection $cElementByAmount, \selling\Sale|\selling\Invoice $eElementExpected): bool {

		return $cElementByAmount->find(fn($eElement) => ($eElement::class === $eElementExpected::class and $eElement->is($eElementExpected)))->notEmpty();

	}

	/** Le cas du chantier : le virement d'un client de marché, et la vente de caisse du montant exact est proposée. */
	public function testExactSaleMarketPaymentIsListed(): void {

		$eSaleMarket = $this->createMarket([self::AMOUNT], \Clock::date());

		$cElementByAmount = $this->listByAmount();

		$this->assertTrue($this->containsPayment($cElementByAmount, $this->getMarketSalePayments($eSaleMarket)[0]), 'le règlement de la vente de caisse du montant exact est proposé');
		$this->assertFalse($this->containsPayment($cElementByAmount, $this->getMarketPaymentGroup($eSaleMarket)['id']), 'le règlement groupé du marché par virement, éclaté d\'office, ne l\'est pas');

	}

	/**
	 * La tolérance est l'écart de la structure, des deux côtés du reste : un règlement plus gros que le
	 * mouvement le solde, l'écart allant en charge (`Cashflow::getReconciliationPaymentMax()`).
	 */
	public function testToleranceFollowsTheStructureSetting(): void {

		$eSaleMarket = $this->createMarket([self::AMOUNT - 2.99, self::AMOUNT - 3.01, self::AMOUNT + 2.99, self::AMOUNT + 3.01], \Clock::date());

		[$within, $beyond, $aboveWithin, $aboveBeyond] = $this->getMarketSalePayments($eSaleMarket);

		$cElementByAmount = $this->listByAmount();

		$this->assertTrue($this->containsPayment($cElementByAmount, $within), 'un règlement à 2,99 € sous le reste est proposé, l\'écart de la structure étant de 3 €');
		$this->assertFalse($this->containsPayment($cElementByAmount, $beyond), 'un règlement à 3,01 € sous le reste ne l\'est pas');
		$this->assertTrue($this->containsPayment($cElementByAmount, $aboveWithin), 'un règlement à 2,99 € au-dessus du reste est proposé');
		$this->assertFalse($this->containsPayment($cElementByAmount, $aboveBeyond), 'un règlement à 3,01 € au-dessus du reste ne l\'est pas');

	}

	/** La fenêtre va des deux côtés de la date du mouvement : un marché livré après le crédit est proposé. */
	public function testWindowGoesBothWays(): void {

		$delay = \cash\CashSetting::PARTNER_DELAY_RECONCILIATION;

		$eSaleMarketBefore = $this->createMarket([self::AMOUNT], date('Y-m-d', strtotime('-'.($delay - 1).' month')));
		$eSaleMarketAfter = $this->createMarket([self::AMOUNT], date('Y-m-d', strtotime('+'.($delay - 1).' month')));
		$eSaleMarketTooOld = $this->createMarket([self::AMOUNT], date('Y-m-d', strtotime('-'.($delay + 1).' month')));
		$eSaleMarketTooLate = $this->createMarket([self::AMOUNT], date('Y-m-d', strtotime('+'.($delay + 1).' month')));

		$cElementByAmount = $this->listByAmount();

		$this->assertTrue($this->containsPayment($cElementByAmount, $this->getMarketSalePayments($eSaleMarketBefore)[0]), 'un règlement dans la fenêtre, avant le mouvement, est proposé');
		$this->assertTrue($this->containsPayment($cElementByAmount, $this->getMarketSalePayments($eSaleMarketAfter)[0]), 'un règlement dans la fenêtre, après le mouvement, l\'est aussi');
		$this->assertFalse($this->containsPayment($cElementByAmount, $this->getMarketSalePayments($eSaleMarketTooOld)[0]), 'un règlement plus vieux que la fenêtre est écarté');
		$this->assertFalse($this->containsPayment($cElementByAmount, $this->getMarketSalePayments($eSaleMarketTooLate)[0]), 'un règlement plus récent que la fenêtre l\'est aussi');

	}

	/**
	 * Un marché et un mode se traitent d'un seul côté : le groupé traité sort ses ventes de caisse de la liste.
	 * Sur une carte, que la liste propose des deux côtés tant que rien n'est traité : en espèces ou en chèque,
	 * la vente de caisse n'y est jamais à côté du groupé (`BankSetting::RECONCILIATION_MARKET_GROUPED_METHODS`).
	 */
	public function testSaleMarketPaymentOfAHandledGroupIsNotListed(): void {

		$eMethodCard = self::createMethodByFqn($this->eStructure, \payment\MethodLib::CARD, 'Carte bancaire');

		$eSaleMarket = $this->createMarket([self::AMOUNT], \Clock::date(), $eMethodCard);

		$ePaymentSale = \payment\Payment::model()
			->select('id')
			->join(\selling\Sale::model(), 'm1.sale = m2.id')
			->where('m2.marketParent', $eSaleMarket['id'])
			->where('m1.method', $eMethodCard)
			->get();

		$ePaymentGroup = \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($eSaleMarket)
			->whereMethod($eMethodCard)
			->get();

		$cElementByAmount = $this->listByAmount();

		$this->assertTrue($this->containsPayment($cElementByAmount, $ePaymentSale['id']), 'la vente de caisse par carte est proposée tant que le groupé n\'est pas traité');
		$this->assertTrue($this->containsPayment($cElementByAmount, $ePaymentGroup['id']), 'et le groupé par carte, non éclaté, l\'est aussi');

		\payment\PaymentAccountingLib::setImported($ePaymentGroup, 'decor-'.$eSaleMarket['id']);

		$cElementByAmount = $this->listByAmount();

		$this->assertFalse($this->containsPayment($cElementByAmount, $ePaymentSale['id']), 'la vente de caisse sort de la liste une fois le groupé en compta');
		$this->assertFalse($this->containsPayment($cElementByAmount, $ePaymentGroup['id']), 'et le groupé en compta n\'y est plus non plus');

	}

	/** Les documents sans règlement du montant sont proposés avec les règlements : une vente, une facture. */
	public function testSaleWithoutPaymentAndInvoiceAreListed(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);
		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		\selling\Invoice::model()
			->whereId($eInvoice['id'])
			->update(['status' => \selling\Invoice::GENERATED]);

		$cElementByAmount = $this->listByAmount();

		$this->assertTrue($this->containsElement($cElementByAmount, $eSale), 'la vente sans règlement du montant est proposée');
		$this->assertTrue($this->containsElement($cElementByAmount, $eInvoice), 'la facture du montant est proposée');

	}

	/**
	 * Un reste inférieur à l'écart de la structure descend la borne basse sous zéro : un document qui n'attend
	 * plus rien n'entre pas pour autant dans la liste.
	 */
	public function testSettledDocumentIsNotListedUnderTheGap(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		\selling\Sale::model()
			->whereId($eSale['id'])
			->update(['paymentAmount' => self::AMOUNT]);

		$this->assertFalse($this->containsElement($this->listByAmount(2.00), $eSale), 'une vente soldée n\'est pas proposée à un reste sous l\'écart');

	}

	/** Un document dont le règlement est déjà proposé ne l'est pas une seconde fois par lui-même. */
	public function testDocumentOfAListedPaymentIsNotListedTwice(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date());

		$cElementByAmount = $this->listByAmount();

		$this->assertTrue($this->containsPayment($cElementByAmount, $this->getPaymentForReconciliation($eSale)['id']), 'le règlement de la vente est proposé');
		$this->assertFalse($this->containsElement($cElementByAmount, $eSale), 'la vente elle-même ne l\'est pas');

	}

	/** L'ordre : le montant exact d'abord, puis la date la plus proche du mouvement, puis le montant le plus proche du reste. */
	public function testOrderIsTheExactAmountThenTheDate(): void {

		$eSaleMarketThree = $this->createMarket([self::AMOUNT], date('Y-m-d', strtotime('-3 days')));
		$eSaleMarketToday = $this->createMarket([self::AMOUNT - 0.50, self::AMOUNT], \Clock::date());

		[$todayNear, $todayExact] = $this->getMarketSalePayments($eSaleMarketToday);

		// Trois règlements, autant que la liste en montre (`BankSetting::RECONCILIATION_BY_AMOUNT_MAX`).
		$expected = [$todayExact, $this->getMarketSalePayments($eSaleMarketThree)[0], $todayNear];

		// La structure de décor porte ses propres règlements de ce montant, plus anciens : ils suivent
		// les trois du cas, et n'entrent pas dans l'ordre comparé.
		$ids = $this->listByAmount()
			->find(fn($eElement) => $eElement instanceof \payment\Payment)
			->getIds();

		$this->assertEquals(
			$expected,
			array_values(array_filter($ids, fn($id) => in_array($id, $expected, TRUE))),
			'le règlement du jour au montant exact d\'abord, puis celui à 3 jours au montant exact, puis celui du jour à 0,50 € près'
		);

	}

	/** La liste est bornée : un mouvement d'un montant courant ne rend pas des centaines de lignes. */
	public function testTheListIsCapped(): void {

		$max = BankSetting::RECONCILIATION_BY_AMOUNT_MAX;

		$this->createMarket(array_fill(0, $max + 1, self::AMOUNT), \Clock::date());

		$this->assertEquals($max, $this->listByAmount()->count(), 'la liste est bornée à '.$max.' propositions');

	}

	/** La contrepartie d'une vente de caisse est le point de vente de son marché, que la sélection du panneau charge. */
	public function testCounterpartIsTheCustomerOfTheMarket(): void {

		$eSaleMarket = $this->createMarket([self::AMOUNT], \Clock::date());

		$paymentId = $this->getMarketSalePayments($eSaleMarket)[0];

		$ePayment = $this->listByAmount()->find(fn($eElement) => ($eElement instanceof \payment\Payment and $eElement['id'] === $paymentId))->first();

		$this->assertTrue($ePayment['sale']['customer']->empty(), 'la vente de caisse du décor ne porte pas de client, comme en production');

		[$eCustomer, $eThirdParty] = ReconciliationLib::getCounterpartByPayment($ePayment);

		$this->assertEquals($this->getCustomerCollective()['id'], $eCustomer['id'], 'la contrepartie est le point de vente du marché');
		$this->assertTrue($eThirdParty->empty(), 'et aucun tiers');

	}

	/** Le règlement de la vente de caisse d'un marché, chargé comme le panneau le charge. */
	private function getMarketSalePayment(\selling\Sale $eSaleMarket, int $index): \payment\Payment {

		$eSaleCash = \selling\SaleLib::getById(\selling\Sale::model()
			->select('id')
			->whereMarketParent($eSaleMarket)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getIds()[$index]);

		return $this->getPaymentForReconciliation($eSaleCash);

	}

	/** Le règlement que la précomptabilité a désigné ouvre la liste, sans y figurer deux fois. */
	public function testPendingPaymentIsListedFirstAndOnce(): void {

		$eSaleMarket = $this->createMarket([self::AMOUNT - 10.00, self::AMOUNT], \Clock::date());

		$ePaymentBeyond = $this->getMarketSalePayment($eSaleMarket, 0);
		$ePaymentExact = $this->getMarketSalePayment($eSaleMarket, 1);

		$this->setReconciliationGapMax(self::GAP_MAX);

		$eReconciliation = $this->buildReconciliationByAmount(self::AMOUNT, \Clock::date());

		$cElementByAmount = ReconciliationLib::getElementsByAmount($eReconciliation, self::GAP_MAX);
		$this->assertFalse($this->containsPayment($cElementByAmount, $ePaymentBeyond['id']), 'à 10,00 € du reste, le règlement n\'est pas proposé par le montant');

		$cElementWithBeyond = ReconciliationLib::getElementsByAmount($eReconciliation, self::GAP_MAX, $ePaymentBeyond);
		$this->assertEquals($ePaymentBeyond['id'], $cElementWithBeyond->first()['id'], 'désigné, il ouvre la liste');
		$this->assertEquals($cElementByAmount->count() + 1, $cElementWithBeyond->count(), 'ajouté à la liste par montant, qui ne change pas');

		$cElementWithExact = ReconciliationLib::getElementsByAmount($eReconciliation, self::GAP_MAX, $ePaymentExact);
		$this->assertEquals($cElementByAmount->count(), $cElementWithExact->count(), 'un règlement désigné déjà proposé par le montant n\'est pas ajouté');
		$this->assertEquals(1, $cElementWithExact->find(fn($eElement) => ($eElement instanceof \payment\Payment and $eElement->is($ePaymentExact)))->count(), 'et n\'y figure qu\'une fois');

	}

	/** La liste du client se rend dans l'ordre de la liste par montant : la date la plus proche du mouvement d'abord, règlements et documents confondus. */
	public function testCustomerListIsOrderedByProximity(): void {

		$eSaleTen = $this->createSale(self::AMOUNT, date('Y-m-d', strtotime('-10 days')));
		$eSaleThree = $this->createSale(self::AMOUNT, date('Y-m-d', strtotime('-3 days')), withPayment: FALSE);
		$eSaleToday = $this->createSale(self::AMOUNT, \Clock::date());

		$expected = [
			['payment', $this->getPaymentForReconciliation($eSaleToday)['id']],
			['sale', $eSaleThree['id']],
			['payment', $this->getPaymentForReconciliation($eSaleTen)['id']],
		];

		$cElement = ReconciliationLib::getElementsForReconciliation($this->getCustomer(), new \thirdParty\ThirdParty(), $this->buildReconciliationByAmount(self::AMOUNT, \Clock::date()));

		$listed = [];

		foreach($cElement as $eElement) {
			$listed[] = [($eElement instanceof \payment\Payment) ? 'payment' : 'sale', $eElement['id']];
		}

		$this->assertEquals(
			$expected,
			array_values(array_filter($listed, fn($key) => in_array($key, $expected, TRUE))),
			'le règlement du jour, puis la vente sans règlement à 3 jours, puis le règlement à 10 jours'
		);

	}

	/** Le second passage d'un rapprochement partiel rouvre sur la contrepartie du dernier rapprochement écrit. */
	public function testSecondPassReopensOnTheLastCounterpart(): void {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 200.00, 'Virement de deux clients', \Clock::date());

		$this->assertTrue(ReconciliationLib::getByCashflow($eCashflow)->empty(), 'aucun rapprochement avant le premier passage');

		$eSale = $this->createSale(self::AMOUNT, \Clock::date());
		$ePayment = $this->getPaymentForReconciliation($eSale);
		$this->createSale(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		ReconciliationLib::create(new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::SALE,
			'payment' => $ePayment,
			'sale' => $eSale,
			'amount' => self::AMOUNT,
		]));

		$eCashflow = CashflowLib::getById($eCashflow['id']);
		$this->assertEquals(Cashflow::PARTIAL, $eCashflow['reconciliationStatus'], 'le mouvement est partiellement rapproché');

		$cReconciliation = ReconciliationLib::getByCashflow($eCashflow);
		$this->assertEquals(1, $cReconciliation->count(), 'un rapprochement');

		[$eCustomer, $eThirdParty] = ReconciliationLib::getCounterpartByCashflow($eCashflow, $this->buildReconciliationByCashflow($eCashflow));
		$this->assertEquals($this->getCustomer()['id'], $eCustomer['id'], 'le second passage rouvre sur le client de la vente, à qui il reste une vente sans règlement');
		$this->assertTrue($eThirdParty->empty(), 'et aucun tiers');

		$eSaleMarket = $this->createMarket([self::AMOUNT, self::AMOUNT], \Clock::date());
		$ePaymentCash = $this->getMarketSalePayment($eSaleMarket, 0);

		ReconciliationLib::create(new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::SALE,
			'payment' => $ePaymentCash,
			'sale' => $ePaymentCash['sale'],
			'amount' => self::AMOUNT,
		]));

		$eCashflow = CashflowLib::getById($eCashflow['id']);

		$cReconciliation = ReconciliationLib::getByCashflow($eCashflow);
		$this->assertEquals(2, $cReconciliation->count(), 'deux rapprochements, du premier au dernier écrit');
		$this->assertTrue($cReconciliation->first()['id'] < $cReconciliation->last()['id'], 'dans l\'ordre où ils ont été écrits');

		[$eCustomer, $eThirdParty] = ReconciliationLib::getCounterpartByCashflow($eCashflow, $this->buildReconciliationByCashflow($eCashflow));
		$this->assertEquals($this->getCustomerCollective()['id'], $eCustomer['id'], 'le troisième passage rouvre sur le point de vente du marché, contrepartie du dernier geste, à qui il reste une vente de caisse');
		$this->assertTrue($eThirdParty->empty(), 'et aucun tiers');

	}

	/** Un mouvement sans rapprochement (trois mouvements `partial` orphelins existent en dev) rouvre sans contrepartie, sans lever. */
	public function testSecondPassWithoutReconciliationHasNoCounterpart(): void {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 200.00, 'Virement sans rapprochement', \Clock::date());

		[$eCustomer, $eThirdParty] = ReconciliationLib::getCounterpartByCashflow($eCashflow, $this->buildReconciliationByCashflow($eCashflow));

		$this->assertTrue($eCustomer->empty(), 'aucun client');
		$this->assertTrue($eThirdParty->empty(), 'aucun tiers');

	}

	/** Le dernier rapprochement porte une facture : le second passage rouvre sur le client de la facture. */
	public function testSecondPassReopensOnTheInvoiceCustomer(): void {

		$eReconciliation = $this->createInvoiceReconciled(100.00, 100.00, 150.00);
		$eCashflow = CashflowLib::getById($eReconciliation['cashflow']['id']);

		$this->assertEquals(Cashflow::PARTIAL, $eCashflow['reconciliationStatus'], 'le mouvement est partiellement rapproché');

		$this->createSale(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		[$eCustomer, $eThirdParty] = ReconciliationLib::getCounterpartByCashflow($eCashflow, $this->buildReconciliationByCashflow($eCashflow));

		$this->assertEquals(\selling\InvoiceLib::getById($eReconciliation['invoice']['id'])['customer']['id'], $eCustomer['id'], 'le client de la facture');
		$this->assertTrue($eThirdParty->empty(), 'et aucun tiers');

	}

	/** Décision B du 23/09 : une contrepartie dont tout est rapproché ne rouvre pas, le panneau repart sur le montant. */
	public function testSecondPassOnASettledCounterpartHasNoCounterpart(): void {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 200.00, 'Virement d\'un client soldé', \Clock::date());

		$eSale = $this->createSale(self::AMOUNT, \Clock::date());

		ReconciliationLib::create(new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::SALE,
			'payment' => $this->getPaymentForReconciliation($eSale),
			'sale' => $eSale,
			'amount' => self::AMOUNT,
		]));

		$eCashflow = CashflowLib::getById($eCashflow['id']);
		$eReconciliation = $this->buildReconciliationByCashflow($eCashflow);

		$this->assertEquals(Cashflow::PARTIAL, $eCashflow['reconciliationStatus'], 'le mouvement est partiellement rapproché');
		$this->assertEquals($this->getCustomer()['id'], ReconciliationLib::getCounterpartByReconciliation(ReconciliationLib::getByCashflow($eCashflow)->last())[0]['id'], 'le dernier rapprochement porte bien le client');
		$this->assertTrue(ReconciliationLib::getElementsForReconciliation($this->getCustomer(), new \thirdParty\ThirdParty(), $eReconciliation)->empty(), 'à qui il ne reste rien à rapprocher');

		[$eCustomer, $eThirdParty] = ReconciliationLib::getCounterpartByCashflow($eCashflow, $eReconciliation);
		$this->assertTrue($eCustomer->empty(), 'le second passage ne rouvre pas sur lui');
		$this->assertTrue($eThirdParty->empty(), 'ni sur un tiers');

		$this->createSale(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		[$eCustomer, $eThirdParty] = ReconciliationLib::getCounterpartByCashflow($eCashflow, $eReconciliation);
		$this->assertEquals($this->getCustomer()['id'], $eCustomer['id'], 'dès qu\'une vente lui reste, le second passage rouvre sur lui');

	}

	/** Décision A du 23/09 : la ligne seule d'une liste que l'utilisateur n'a pas choisie arrive cochée, jamais celle d'une liste choisie. */
	public function testSingleLineOfAReopenedCustomerIsChecked(): void {

		$eReconciliation = $this->buildReconciliationByAmount(self::AMOUNT, \Clock::date());
		$eThirdParty = new \thirdParty\ThirdParty();
		$ePaymentNone = new \payment\Payment();

		$eSale = $this->createSale(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$cElement = ReconciliationLib::getElementsForReconciliation($this->getCustomer(), $eThirdParty, $eReconciliation);
		$this->assertEquals(1, $cElement->count(), 'une seule ligne au client');

		$eElementChecked = ReconciliationLib::getElementChecked($cElement, $ePaymentNone, isChosen: FALSE);
		$this->assertTrue($eElementChecked instanceof \selling\Sale and $eElementChecked->is($eSale), 'rouvert sur le client, elle arrive cochée');

		$this->assertTrue(ReconciliationLib::getElementChecked($cElement, $ePaymentNone, isChosen: TRUE)->empty(), 'sur le client choisi par l\'utilisateur, rien n\'est coché');

		$eSaleSecond = $this->createSale(self::AMOUNT, \Clock::date());
		$ePaymentSecond = $this->getPaymentForReconciliation($eSaleSecond);

		$cElement = ReconciliationLib::getElementsForReconciliation($this->getCustomer(), $eThirdParty, $eReconciliation);
		$this->assertEquals(2, $cElement->count(), 'deux lignes au client');

		$this->assertTrue(ReconciliationLib::getElementChecked($cElement, $ePaymentNone, isChosen: FALSE)->empty(), 'à deux lignes, rien n\'est coché');

		$eElementChecked = ReconciliationLib::getElementChecked($cElement, $ePaymentSecond, isChosen: FALSE);
		$this->assertTrue($eElementChecked instanceof \payment\Payment and $eElementChecked->is($ePaymentSecond), 'le règlement désigné par la précomptabilité est coché quel que soit le nombre de lignes');

	}

	/** Recette du 23/09 : un montant à zéro se refuse par son nom, `tooHigh` reste au dépassement. */
	public function testZeroIsRefusedByItsOwnName(): void {

		$eSale = $this->createSale(self::AMOUNT, \Clock::date());

		$fw = $this->buildFromInput(0.0, $eSale);
		$this->assertTrue($fw->has('Reconciliation::amount.positive'), 'le zéro est refusé par positive');
		$this->assertFalse($fw->has('Reconciliation::amount.tooHigh'), 'et non par tooHigh');

		$fw = $this->buildFromInput(-1.0, $eSale);
		$this->assertTrue($fw->has('Reconciliation::amount.positive'), 'un montant négatif aussi');

		$fw = $this->buildFromInput('', $eSale);
		$this->assertTrue($fw->has('Reconciliation::amount.positive'), 'et le champ vidé, que le cadriciel rend NULL');

		$fw = $this->buildFromInput(self::AMOUNT + 1.0, $eSale);
		$this->assertTrue($fw->has('Reconciliation::amount.tooHigh'), 'le dépassement reste refusé par tooHigh');
		$this->assertFalse($fw->has('Reconciliation::amount.positive'), 'et par lui seul');

		$this->assertTrue($this->buildFromInput(self::AMOUNT, $eSale)->ok(), 'le montant du règlement passe');

	}

	/**
	 * Erreur de production du 24/09 sur une structure : la ligne d'un règlement de facture lit l'état de
	 * règlement et le montant de sa facture (`PaymentTransactionUi::getSinglePaymentMethodName()`), que la
	 * sélection du rapprochement doit donc charger. Elle ne les lit que sur une liste d'une seule proposition,
	 * celle du mouvement de production, et c'est ainsi que la ligne est rendue ici.
	 *
	 * La vente réglée du même montant est là pour la seconde moitié du cas : les règlements de vente et de
	 * facture se lisent par deux requêtes, et `appendCollection()` écartait le règlement de facture qui
	 * arrivait au rang d'un règlement de vente, sur la liste par montant comme sur celle du client.
	 */
	public function testInvoicePaymentIsListedAndReadsItsInvoice(): void {

		$this->createSale(self::AMOUNT, \Clock::date());

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		\payment\PaymentTransactionLib::createForTransaction($eInvoice, new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => self::AMOUNT,
			'paidAt' => \Clock::date(),
		]));

		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoice)->first();

		$cElementByAmount = $this->listByAmount();
		$this->assertTrue($this->containsPayment($cElementByAmount, $ePayment['id']), 'le règlement de la facture est proposé sur le montant');

		$cElementByCustomer = ReconciliationLib::getElementsForReconciliation($this->getCustomer(), new \thirdParty\ThirdParty(), $this->buildReconciliationByAmount(self::AMOUNT, \Clock::date()));
		$this->assertTrue($this->containsPayment($cElementByCustomer, $ePayment['id']), 'et sur le client');

		$warnings = [];
		set_error_handler(function(int $errno, string $message) use(&$warnings) {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			foreach([$cElementByAmount, $cElementByCustomer] as $cElement) {
				$ePaymentListed = $cElement->find(fn($eElement) => ($eElement instanceof \payment\Payment and $eElement->is($ePayment)))->first();
				\payment\PaymentTransactionUi::getSinglePaymentMethodName($ePaymentListed, new \Collection([$ePaymentListed]), $ePaymentListed['invoice']);
			}
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'la ligne du règlement lit sa facture sans avertissement');

	}

	/**
	 * Le règlement annoncé d'une vente sans trace, que la précomptabilité envoie au panneau : il n'a
	 * pas de montant et ne se rapproche pas lui-même, c'est sa vente que le panneau coche. Relevé en
	 * production le 11/10/2026 (une structure, règlement 183296), où le panneau levait sur `abs(null)`.
	 */
	public function testAnnouncedPaymentChecksItsSale(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		\payment\PaymentTransactionLib::updateNotPaidMethod(\selling\SaleLib::getById($eSale['id']), $this->getMethod());

		$ePaymentAnnounced = \payment\PaymentTransactionLib::getAll($eSale)->first();
		$this->assertEquals(\payment\Payment::NOT_PAID, $ePaymentAnnounced['status'], 'la vente porte un règlement annoncé');
		$this->assertEquals(NULL, $ePaymentAnnounced['amountIncludingVat'], 'sans montant');

		$ePaymentPending = ReconciliationLib::getPendingPayment($ePaymentAnnounced['id']);
		$eElementPending = ReconciliationLib::getPendingElement($ePaymentPending);

		$this->assertTrue($eElementPending instanceof \selling\Sale, 'le panneau propose la vente');
		$this->assertEquals($eSale['id'], $eElementPending['id'], 'celle que le règlement annonce');
		$this->assertEquals(self::AMOUNT, Reconciliation::getDocumentAmountLeft($eElementPending), 'pour ce qui reste à régler');

		$this->setReconciliationGapMax(self::GAP_MAX);

		$cElement = ReconciliationLib::getElementsByAmount($this->buildReconciliationByAmount(self::AMOUNT, \Clock::date()), self::GAP_MAX, $eElementPending);
		$this->assertTrue($cElement->first() instanceof \selling\Sale and $cElement->first()['id'] === $eSale['id'], 'la vente ouvre la liste');
		$this->assertEquals(1, $cElement->find(fn($eElement) => ($eElement instanceof \selling\Sale and $eElement->is($eSale)))->count(), 'et n\'y figure qu\'une fois');

		$ePaymentPaid = $this->getPaymentForReconciliation($this->createSaleForExport(self::AMOUNT, \Clock::date()));
		$this->assertEquals($ePaymentPaid['id'], ReconciliationLib::getPendingElement(ReconciliationLib::getPendingPayment($ePaymentPaid['id']))['id'], 'un règlement encaissé se propose lui-même');

	}

}
?>
