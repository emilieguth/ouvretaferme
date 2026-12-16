<?php
namespace bank;

require_once __DIR__.'/../../../base/structure/test/PageReplayFixture.php';

/**
 * Le trop-perçu au rapprochement bancaire (chantier stripe, lot trop-percu-rapprochement, arbitré le 11/12/2026).
 *
 * Un virement qui dépasse le reste d'une vente ou d'une facture de moins que le seuil d'écart de la structure la règle
 * en entier : le règlement prend le montant du virement, la pièce passe en trop-perçu et sa fiche propose d'en choisir
 * l'issue (`ReconciliationLib::acceptOverpaid()`). Au-delà du seuil, avec une commission, sur une opération déjà
 * entamée ou une pièce déjà réglée, le règlement s'arrête au reste comme avant.
 *
 * Un virement sortant rend le trop-perçu d'une pièce dont la structure a choisi « Rembourser le client » : la pièce est
 * proposée au débit, le rapprochement crée le règlement négatif, jamais au-delà de ce qui reste à rendre, et un
 * encaissement ne la reçoit jamais.
 *
 * Lancement : dev/test package=bank file=ReconciliationOverpaid
 */
class ReconciliationOverpaidTest extends ReconciliationFixtureTest {

	use \structure\PageReplayFixture;

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';

	const GAP_MAX = 3.0;

	/** Le reste de la vente, et le virement qui le dépasse de 2,50 €, les montants de la planche. */
	const LEFT = 28.20;
	const TRANSFER = 30.70;
	const OVERPAID = 2.50;

	/** La vente rendue en partie : 30,00 réglée 32,70, la structure ayant choisi de rendre les 2,70. */
	const REFUND_PRICE = 30.00;
	const REFUND_PAID = 32.70;
	const REFUND = 2.70;

	public function setUp(): void {

		parent::setUp();

		$this->setReconciliationGapMax(self::GAP_MAX);

	}

	/** Le panneau ouvert sur l'opération, comme la page : la commission lue, ce qui manque à l'opération. */
	private function buildPanel(Cashflow $eCashflow): Reconciliation {

		\proof\CashflowLib::fillCommission(new \Collection([$eCashflow]));

		return new Reconciliation([
			'cashflow' => $eCashflow,
			'amount' => abs($eCashflow->getReconciliationMissing()),
			'source' => Reconciliation::SALE,
		]);

	}

	/** La ligne de la pièce dans le panneau par montant, avec ce que la page y pose, vide si elle n'y est pas. */
	private function findByAmount(Cashflow $eCashflow, \selling\Sale|\selling\Invoice $eDocument): \Element {

		$eReconciliation = $this->buildPanel($eCashflow);

		$cElement = ReconciliationLib::getElementsByAmount($eReconciliation, self::GAP_MAX);
		ReconciliationLib::fillGap($cElement, $eReconciliation, self::GAP_MAX);
		ReconciliationLib::fillOverpaid($cElement, $eReconciliation['cashflow']);

		return $cElement->find(fn($eElement) => ($eElement::class === $eDocument::class and $eElement->is($eDocument)), limit: 1, default: new \selling\Sale());

	}

	/** La ligne de la pièce dans le panneau du client, avec ce que la page y pose, vide si elle n'y est pas. */
	private function findByCustomer(Cashflow $eCashflow, \selling\Sale|\selling\Invoice $eDocument): \Element {

		$eReconciliation = $this->buildPanel($eCashflow);

		$cElement = ReconciliationLib::getCollectionForReconciliation(\selling\CustomerLib::getById($eDocument['customer']['id']), new \thirdParty\ThirdParty(), $eReconciliation);
		ReconciliationLib::fillOverpaid($cElement, $eReconciliation['cashflow']);

		return $cElement->find(fn($eElement) => ($eElement::class === $eDocument::class and $eElement->is($eDocument)), limit: 1, default: new \selling\Sale());

	}

	/**
	 * Le rapprochement tel que le panneau le poste sur une pièce sans règlement, rendu par son `FailWatch`, et écrit
	 * quand il passe.
	 */
	private function reconcile(Cashflow $eCashflow, \selling\Sale|\selling\Invoice $eDocument, float $amount, array $others = []): \FailWatch {

		$fw = new \FailWatch();

		$source = ($eDocument instanceof \selling\Sale) ? Reconciliation::SALE : Reconciliation::INVOICE;

		$eReconciliation = new Reconciliation(['source' => $source]);

		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => $source,
			'cashflow' => $eCashflow['id'],
			$source => $eDocument['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => $amount,
			'others' => $others,
		]);

		if($fw->ok()) {
			ReconciliationLib::create($eReconciliation);
		}

		return $fw;

	}

	private function getSale(\selling\Sale $eSale): \selling\Sale {
		return \selling\SaleLib::getById($eSale['id']);
	}

	/** Une vente de 30,00 réglée 32,70 par virement rapproché, dont la structure a choisi de rendre les 2,70. */
	private function createRefundSale(): \selling\Sale {

		$eSale = $this->createSaleForExport(self::REFUND_PRICE, \Clock::date());
		$ePayment = $this->getPaymentForReconciliation($eSale);

		ReconciliationLib::create(new Reconciliation([
			'cashflow' => $this->createBankCashflow(Cashflow::CREDIT, self::REFUND_PAID, 'Virement trop payé'),
			'source' => Reconciliation::SALE,
			'payment' => $ePayment,
			'sale' => $eSale,
			'amount' => self::REFUND_PAID,
		]));

		// Le règlement naît au prix et n'est porté au trop-perçu qu'une fois rapproché, comme au décor de OverpaidChoice
		$ePayment = $this->getPaymentForReconciliation($eSale);
		$ePayment['amountIncludingVat'] = self::REFUND_PAID;

		\payment\PaymentLib::update($ePayment, ['amountIncludingVat']);

		$eSale = $this->getSale($eSale);

		\payment\OverpaidLib::update($eSale, \selling\Sale::REFUND);

		return $this->getSale($eSale);

	}

	/** Le cas de la planche : le virement de 30,70 règle en entier la vente dont il reste 28,20. */
	public function testTransferSettlesTheSaleInFull(): void {

		$eSale = $this->createSaleForExport(self::LEFT, \Clock::date(), withPayment: FALSE);
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::TRANSFER, 'Virement de la planche');

		$eLine = $this->findByAmount($eCashflow, $eSale);

		if($this->assertDecorPresent($eLine->notEmpty(), 'la vente de 28,20 est proposée face au virement de 30,70') === FALSE) {
			return;
		}

		$this->assertTrue($eLine['reconciliationOverpaid'], 'la ligne dit que le virement la règle en entier');
		$this->assertEquals(self::OVERPAID, $eLine['gap'], 'l\'annotation lit les 2,50 de trop');
		$this->assertTrue($this->findByCustomer($eCashflow, $eSale)['reconciliationOverpaid'] ?? FALSE, 'comme dans le panneau du client');

		$fw = $this->reconcile($eCashflow, $eSale, self::TRANSFER);

		$this->assertTrue($fw->ok(), 'le rapprochement de tout le virement est accepté : '.json_encode($fw->get()));
		$this->assertEquals([self::TRANSFER], $this->getPaymentAmounts($eCashflow), 'le règlement prend le montant du virement');
		$this->assertEquals(0.0, $this->getMissing($eCashflow), 'l\'opération est soldée');

		$eSale = $this->getSale($eSale);

		$this->assertEquals(\selling\Sale::OVERPAID, $eSale['paymentStatus'], 'la vente passe en trop-perçu');
		$this->assertEquals(self::OVERPAID, $eSale->getOverpaid(), 'de 2,50');
		$this->assertTrue($eSale->acceptOverpaid(), 'sa fiche propose de traiter les 2,50');

		\payment\OverpaidLib::update($eSale, \selling\Sale::TIP);

		// Ce que la comptabilité en écrit, avec et sans choix, est éprouvé par payment OverpaidChoice
		$this->assertEquals(\selling\Sale::TIP, $this->getSale($eSale)['overpaidAllocation'], 'le choix s\'écrit sur la vente rapprochée');

	}

	/** Une facture se règle en entier de la même façon. */
	public function testTransferSettlesTheInvoiceInFull(): void {

		$eInvoice = $this->createSellingInvoice(self::LEFT);

		\selling\Invoice::model()
			->whereId($eInvoice['id'])
			->update(['status' => \selling\Invoice::GENERATED]);

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::TRANSFER, 'Virement de la facture');

		$this->assertTrue($this->findByAmount($eCashflow, $eInvoice)['reconciliationOverpaid'] ?? FALSE, 'la facture est proposée, réglée en entier');

		$fw = $this->reconcile($eCashflow, $eInvoice, self::TRANSFER);

		$this->assertTrue($fw->ok(), 'le rapprochement est accepté : '.json_encode($fw->get()));

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		$this->assertEquals(\selling\Invoice::OVERPAID, $eInvoice['paymentStatus'], 'la facture passe en trop-perçu');
		$this->assertTrue($eInvoice->acceptOverpaid(), 'sa fiche propose de traiter les 2,50');

	}

	/** Entre le reste et le virement, le montant ne solde ni la pièce ni l'opération : refusé. Le reste seul passe, comme avant. */
	public function testAmountBetweenLeftAndTransferIsRefused(): void {

		$eSale = $this->createSaleForExport(self::LEFT, \Clock::date(), withPayment: FALSE);
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::TRANSFER, 'Virement entre deux');

		$fw = $this->reconcile($eCashflow, $eSale, 29.00);

		$this->assertTrue($fw->has('Reconciliation::amount.overpaid'), 'un montant entre le reste et le virement est refusé, par son propre message');

		$fw = $this->reconcile($eCashflow, $eSale, self::LEFT);

		$this->assertTrue($fw->ok(), 'le reste seul se rapproche');
		$this->assertEquals(round(self::TRANSFER - self::LEFT, 2), $this->getMissing($eCashflow), 'et laisse l\'écart sur l\'opération');
		$this->assertEquals(\selling\Sale::PAID, $this->getSale($eSale)['paymentStatus'], 'la vente est payée, sans trop-perçu');

	}

	/** Au-delà du seuil, la vente ne se règle pas au-delà de son reste. */
	public function testBeyondTheGapIsBoundedToTheLeft(): void {

		$eSale = $this->createSaleForExport(20.00, \Clock::date(), withPayment: FALSE);
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::TRANSFER, 'Virement trop gros');

		$this->assertFalse(ReconciliationLib::acceptOverpaid($this->buildPanel($eCashflow)['cashflow'], $eSale), '10,70 de trop dépassent le seuil de 3,00');
		$this->assertFalse($this->findByCustomer($eCashflow, $eSale)['reconciliationOverpaid'] ?? TRUE, 'la ligne du client ne le propose pas');

		$this->assertTrue($this->reconcile($eCashflow, $eSale, self::TRANSFER)->has('Reconciliation::amount.tooHigh'), 'le rapprochement de tout le virement est refusé');

	}

	/** Une commission, une opération déjà entamée ou une vente déjà réglée gardent l'écart sur l'opération. */
	public function testOtherCasesKeepTheGap(): void {

		$eSale = $this->createSaleForExport(self::LEFT, \Clock::date(), withPayment: FALSE);

		$eCashflowCommission = $this->buildCashflow(Cashflow::CREDIT, self::TRANSFER);
		$eCashflowCommission['eProofCommission'] = new \proof\Proof(['amount' => 1.00]);

		$this->assertFalse(ReconciliationLib::acceptOverpaid($eCashflowCommission, $eSale), 'pas avec une commission retenue sur le virement');

		// Une opération de 60,70 dont un premier rapprochement a pris 30,00 : il lui reste 30,70
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 60.70, 'Virement de deux ventes');

		$this->assertTrue($this->reconcile($eCashflow, $this->createSaleForExport(30.00, \Clock::date(), withPayment: FALSE), 30.00)->ok(), 'la première vente se rapproche');

		$eCashflow = CashflowLib::getById($eCashflow['id']);

		$this->assertEquals(self::TRANSFER, round(abs($eCashflow->getReconciliationMissing()), 2), 'il reste 30,70 à l\'opération');
		$this->assertFalse(ReconciliationLib::acceptOverpaid($this->buildPanel($eCashflow)['cashflow'], $eSale), 'pas sur une opération déjà entamée');

		$eSalePaid = $this->createSaleForExport(self::LEFT, \Clock::date());

		$this->assertFalse($eSalePaid->acceptReconciliateOverpaid(), 'pas sur une vente qui porte déjà un règlement payé');

		$eCashflowAlone = $this->buildCashflow(Cashflow::CREDIT, self::TRANSFER);

		$this->assertTrue(ReconciliationLib::acceptOverpaid($eCashflowAlone, $eSale), 'témoin : la même vente sur un virement seul');

	}

	/** Le virement sortant qui rend la somme choisie : proposé par montant et par client, et il crée le règlement négatif. */
	public function testRefundSaleIsReconciledOnTheDebit(): void {

		$eSale = $this->createRefundSale();

		if($this->assertDecorPresent($eSale['overpaidAllocation'] === \selling\Sale::REFUND, 'la vente porte le choix « Rembourser le client »') === FALSE) {
			return;
		}

		$this->assertEquals(self::REFUND, \payment\OverpaidLib::getRefundLeft($eSale), 'il reste 2,70 à rendre');
		$this->assertFalse($eSale->acceptReconciliate(), 'la vente trop payée reste refusée à tout encaissement');

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -self::REFUND, 'Remboursement du client');

		$eLine = $this->findByAmount($eCashflow, $eSale);

		$this->assertTrue($eLine->notEmpty(), 'la vente est proposée face au débit de 2,70');
		$this->assertEquals(self::REFUND, $eLine['reconciliationRefundLeft'] ?? 0.0, 'la ligne lit le reste à rendre');
		$this->assertEquals(self::REFUND, Reconciliation::getDocumentAmountLeft($eSale), 'ce qui reste à rapprocher est le reste à rendre');
		$this->assertTrue($this->findByCustomer($eCashflow, $eSale)->notEmpty(), 'et dans le panneau du client, son règlement déjà rapproché');

		$this->assertTrue($this->findByAmount($this->createBankCashflow(Cashflow::DEBIT, -2.00, 'Remboursement partiel'), $eSale)->notEmpty(), 'un débit de 2,00 la propose, il en restera 0,70 à rendre');
		$this->assertTrue($this->findByAmount($this->createBankCashflow(Cashflow::DEBIT, -3.00, 'Remboursement trop gros'), $eSale)->empty(), 'un débit plus gros que le reste à rendre ne la propose pas');

		$fw = $this->reconcile($eCashflow, $eSale, self::REFUND);

		$this->assertTrue($fw->ok(), 'le rapprochement du débit est accepté : '.json_encode($fw->get()));
		$this->assertEquals([-self::REFUND], $this->getPaymentAmounts($eCashflow), 'il crée le règlement négatif de 2,70');
		$this->assertEquals(0.0, $this->getMissing($eCashflow), 'l\'opération est soldée');

		$eSale = $this->getSale($eSale);

		$this->assertEquals(0.0, \payment\OverpaidLib::getRefundLeft($eSale), 'plus rien à rendre');
		$this->assertEquals(self::REFUND, \payment\OverpaidLib::getRefundedFromAllocation($eSale), 'le récapitulatif lit les 2,70 rendus, « Rendu au client »');
		$this->assertFalse(\payment\OverpaidLib::isUndone($eSale), 'le choix tient');
		$this->assertFalse($eSale->acceptReconciliateRefund(), 'la vente n\'est plus proposée au débit');

	}

	/**
	 * Un encaissement ne reçoit jamais une vente qui attend un remboursement : le virement n'est pas un remboursement,
	 * et l'écriture valide `acceptReconciliate()`, qui refuse une vente trop payée (`ReconciliationLib::create()`).
	 */
	public function testCreditRefusesTheRefundSale(): void {

		$eSale = $this->createRefundSale();

		$eReconciliation = $this->buildPanel($this->createBankCashflow(Cashflow::CREDIT, self::REFUND, 'Virement reçu du même montant'));

		$this->assertFalse($eReconciliation->isRefund($eSale), 'un encaissement ne rend rien au client');
		$this->assertFalse($eSale->acceptReconciliate(), 'et l\'écriture refuse la vente trop payée');
		$this->assertEquals(0.0, $this->findByCustomer($eReconciliation['cashflow'], $eSale)['reconciliationRefundLeft'] ?? 0.0, 'la ligne du client ne dit rien à rembourser');

	}

	/** Le débit ne rend pas plus que le reste à rendre, à l'enregistrement comme à l'écriture. */
	public function testRefundBeyondTheLeftIsRefused(): void {

		$eSale = $this->createRefundSale();

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -5.00, 'Remboursement de 5,00');

		$this->assertTrue($this->reconcile($eCashflow, $eSale, 5.00)->has('Reconciliation::amount.refund'), 'l\'enregistrement refuse plus que les 2,70 à rendre');

		$isRefused = FALSE;

		try {
			ReconciliationLib::create(new Reconciliation([
				'cashflow' => $eCashflow,
				'source' => Reconciliation::SALE,
				'sale' => $eSale,
				'paymentMethod' => $this->getMethod(),
				'amount' => -3.00,
			]));
		} catch(\NotExpectedAction $e) {
			// L'action ne garde pas son texte dans `getMessage()` : la garde se reconnaît à la méthode qui l'a levée
			$isRefused = ($e->getTrace()[0]['function'] === 'lockRefund');
		}

		$this->assertTrue($isRefused, 'l\'écriture relit le reste à rendre et refuse 3,00 (`lockRefund()`)');
		$this->assertEquals([], $this->getPaymentAmounts($eCashflow), 'rien n\'est écrit');

	}

	/**
	 * Le règlement positif d'origine, encore en attente de son mouvement, n'est jamais repris par le débit, même du
	 * montant exact : `getPaymentNotReconciliated()` compare les montants en valeur absolue.
	 */
	public function testPendingPositivePaymentIsNotTaken(): void {

		$eSale = $this->createSaleForExport(self::REFUND_PRICE, \Clock::date());

		\payment\PaymentTransactionLib::createForTransaction($this->getSale($eSale), new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => self::REFUND,
			'paidAt' => \Clock::date(),
		]));

		$eSale = $this->getSale($eSale);

		if($this->assertDecorPresent($eSale['paymentStatus'] === \selling\Sale::OVERPAID, 'la vente est réglée 32,70 en deux règlements en attente') === FALSE) {
			return;
		}

		\payment\OverpaidLib::update($eSale, \selling\Sale::REFUND);

		$eSale = $this->getSale($eSale);
		$ePaymentPending = \payment\PaymentTransactionLib::getAll($eSale)->find(fn($ePayment) => $ePayment['amountIncludingVat'] === self::REFUND, limit: 1);

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -self::REFUND, 'Remboursement du même montant');

		$this->assertTrue($this->reconcile($eCashflow, $eSale, self::REFUND)->ok(), 'le débit se rapproche');
		$this->assertEquals([-self::REFUND], $this->getPaymentAmounts($eCashflow), 'il crée son règlement négatif');
		$this->assertTrue(\payment\PaymentLib::getById($ePaymentPending['id'])['cashflow']->empty(), 'le règlement positif reste en attente de son mouvement');

	}

	/** Une vente facturée rend son trop-perçu par sa facture : la vente n'est ni proposée ni acceptée au débit. */
	public function testInvoicedRefundSaleIsRefused(): void {

		$eSale = $this->createRefundSale();

		// Le décor rattache la vente à une facture sans passer par la facturation, qui exige des articles et un client
		// facturable : seul le rattachement compte pour la garde éprouvée
		$eInvoice = $this->createSellingInvoice(self::REFUND_PRICE);

		\selling\Sale::model()
			->whereId($eSale['id'])
			->update(['invoice' => $eInvoice['id']]);

		$eSale = $this->getSale($eSale);

		$this->assertEquals(\selling\Sale::REFUND, $eSale['overpaidAllocation'], 'la vente garde le choix « Rembourser le client »');
		$this->assertFalse($eSale->acceptReconciliateRefund(), 'la vente facturée n\'est pas un remboursement');

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -self::REFUND, 'Remboursement d\'une vente facturée');

		$this->assertTrue($this->findByAmount($eCashflow, $eSale)->empty(), 'elle n\'est pas proposée au débit');
		$this->assertTrue($this->reconcile($eCashflow, $eSale, self::REFUND)->has('Reconciliation::sale.direction'), 'et le débit la refuse');
		$this->assertEquals([], $this->getPaymentAmounts($eCashflow), 'rien n\'est écrit');

	}

	/** Le remboursement se rapproche avec sa vente seule. */
	public function testRefundWithOtherLinesIsRefused(): void {

		$eSale = $this->createRefundSale();
		$eSaleCreditNote = $this->createSaleForExport(-2.00, \Clock::date(), withPayment: FALSE);

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -4.70, 'Remboursement et avoir');

		$fw = $this->reconcile($eCashflow, $eSale, self::REFUND, [Reconciliation::SALE.'-'.$eSaleCreditNote['id']]);

		$this->assertTrue($fw->has('Reconciliation::others.refund'), 'refusé avec une autre ligne : '.json_encode($fw->get()));

	}

	/**
	 * Le panneau tel que la page le prépare, ouvert sur le règlement que désigne la précomptabilité ou la fiche
	 * (`payment=`), NULL quand il ne s'ouvre pas.
	 */
	private function openPanelOnPayment(Cashflow $eCashflow, \payment\Payment $ePayment): ?\stdClass {

		$thrown = $this->replayPage('bank/reconciliation', 'create', 'GET', \user\UserLib::getByEmail(self::EMAIL_ADMIN), [
			'structure' => (string)$this->eStructure['id'],
			'cashflow' => (string)$eCashflow['id'],
			'payment' => (string)$ePayment['id'],
		]);

		if($this->assertTrue($thrown instanceof \ViewAction, 'le panneau ne s\'ouvre pas : '.$this->describeThrown($thrown)) === FALSE) {
			return NULL;
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($thrown);

	}

	/**
	 * Le règlement désigné arrive coché sans être une des lignes du panneau : c'est sur lui que se calcule le
	 * montant proposé. Prévu sur une vente et pas encore payé, il fait cocher la vente, et le
	 * virement qui la règle en entier est proposé en entier.
	 */
	public function testPanelOpenedOnTheSalePayment(): void {

		$eSale = $this->createSaleForExport(self::LEFT, \Clock::date(), withPayment: FALSE);

		// Le règlement prévu au moyen choisi sur la vente, que le virement viendra payer
		\payment\PaymentTransactionLib::createForTransaction($eSale, new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::NOT_PAID,
			'amountIncludingVat' => self::LEFT,
		]));

		$ePayment = $this->getPaymentForReconciliation($this->getSale($eSale));
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::TRANSFER, 'Virement du règlement désigné');

		$data = $this->openPanelOnPayment($eCashflow, $ePayment);

		if($data === NULL) {
			return;
		}

		$this->assertTrue($data->eElementChecked instanceof \selling\Sale and $data->eElementChecked->is($eSale), 'la vente du règlement arrive cochée');
		$this->assertTrue($data->eElementChecked['reconciliationOverpaid'], 'le virement la règle en entier');
		$this->assertEquals(self::TRANSFER, round((float)$data->e['amount'], 2), 'le panneau propose tout le virement');

		// Le pied cite le compte de l'écart automatique, sous le seuil jamais le compte d'attente
		$this->assertEquals([
			'left' => (string)\account\AccountSetting::PRODUCT_OTHER_CLASS,
			'over' => (string)\account\AccountSetting::CHARGES_OTHER_CLASS,
		], $data->eCashflow['gapAccounts'], 'un virement reçu garde son reste en produit, son manque en charge');

	}

	/**
	 * Un règlement déjà payé d'une facture électronique arrive coché lui-même, et n'est jamais en trop-perçu : le
	 * panneau propose ce qui lui reste.
	 */
	public function testPanelOpenedOnTheInvoicingPayment(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$ePayment = $this->createPayment($eInvoicing);
		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, self::AMOUNT, 'Prélèvement du règlement désigné');

		$data = $this->openPanelOnPayment($eCashflow, $ePayment);

		if($data === NULL) {
			return;
		}

		$this->assertTrue($data->eElementChecked instanceof \payment\Payment and $data->eElementChecked->is($ePayment), 'le règlement arrive coché');
		$this->assertFalse($data->eElementChecked['reconciliationOverpaid'], 'un règlement n\'est jamais en trop-perçu');
		$this->assertEquals(self::AMOUNT, round((float)$data->e['amount'], 2), 'le panneau propose le montant du règlement');
		$this->assertEquals([
			'left' => (string)\account\AccountSetting::CHARGES_OTHER_CLASS,
			'over' => (string)\account\AccountSetting::PRODUCT_OTHER_CLASS,
		], $data->eCashflow['gapAccounts'], 'un prélèvement garde son reste en charge, son manque en produit');

	}

}
?>
