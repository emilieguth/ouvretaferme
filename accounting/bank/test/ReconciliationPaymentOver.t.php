<?php
namespace bank;

/**
 * Un règlement un peu plus gros que l'opération bancaire se rapproche d'elle et la solde, l'écart allant
 * en charge ou en produit à l'export (`Payment::getAccountingGap()`, éprouvé par `AccountingGap`).
 *
 * Signalé le 14/10/2026 par une structure : le règlement par virement d'une vente de caisse, 55,03 €,
 * n'était proposé ni par client ni par montant face à un crédit de 55,00 €, et l'enregistrement l'aurait
 * refusé. Arbitrage du même jour : il se rapproche, dans la limite de l'écart toléré par la
 * structure (`reconciliationDifferenceAmountMax`), et seul sur l'opération, l'export ne soldant l'écart
 * que d'un rapprochement seul (`Cashflow::acceptManageAccountingGapAutomatically()`).
 *
 * Les trois lectures de la règle tiennent à `Cashflow::getReconciliationPaymentMax()` : la liste par
 * client (`getPaymentCollectionForReconciliation()`), la liste par montant
 * (`getPaymentCollectionByAmount()`) et l'étape `reconcilable` du règlement.
 *
 * Lancement : dev/test package=bank file=ReconciliationPaymentOver
 */
class ReconciliationPaymentOverTest extends ReconciliationFixtureTest {

	/** Le montant du crédit bancaire. */
	const AMOUNT = 55.00;

	const GAP_MAX = 3.0;

	/** Un règlement à 3 centimes au-dessus du crédit, le cas signalé. */
	const PAYMENT_WITHIN = 55.03;

	/** Un règlement qui dépasse le crédit d'un centime de plus que l'écart de la structure. */
	const PAYMENT_BEYOND = 58.01;

	public function setUp(): void {

		parent::setUp();

		$this->setReconciliationGapMax(self::GAP_MAX);

	}

	/** Le règlement d'une facture du montant demandé, encaissé par virement à hauteur de la facture. */
	private function createInvoicePayment(float $amount): \payment\Payment {

		$eInvoice = $this->createSellingInvoice($amount);

		\payment\PaymentTransactionLib::createForTransaction($eInvoice, new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => $amount,
			'paidAt' => \Clock::date(),
		]));

		return $this->getPaymentForReconciliation(\selling\InvoiceLib::getById($eInvoice['id']));

	}

	/** Le panneau ouvert sur l'opération, du montant qui lui reste à rapprocher. */
	private function buildReconciliationForCashflow(Cashflow $eCashflow): Reconciliation {

		// Comme la page, qui lit la commission retenue sur le virement avant ses listes
		\proof\CashflowLib::fillCommission(new \Collection([$eCashflow]));

		return new Reconciliation([
			'cashflow' => $eCashflow,
			'amount' => abs($eCashflow->getReconciliationMissing()),
			'source' => Reconciliation::SALE,
		]);

	}

	private function isListedByCustomer(\payment\Payment $ePayment, Cashflow $eCashflow): bool {

		$eDocument = match($ePayment['source']) {
			\payment\Payment::SALE => $ePayment['sale'],
			\payment\Payment::INVOICE => $ePayment['invoice'],
		};

		$cPayment = ReconciliationLib::getPaymentCollectionForReconciliation(
			\selling\CustomerLib::getById($eDocument['customer']['id']),
			new \thirdParty\ThirdParty(),
			$this->buildReconciliationForCashflow($eCashflow),
		);

		return $cPayment->find(fn($e) => $e->is($ePayment))->notEmpty();

	}

	private function isListedByAmount(\payment\Payment $ePayment, Cashflow $eCashflow): bool {

		$cElement = ReconciliationLib::getElementsByAmount($this->buildReconciliationForCashflow($eCashflow), self::GAP_MAX);

		return $cElement->find(fn($eElement) => ($eElement instanceof \payment\Payment and $eElement->is($ePayment)))->notEmpty();

	}

	/**
	 * Le rapprochement tel que le panneau le poste : le règlement coché, pour le plus petit de son montant
	 * et de ce qui reste à rapprocher sur l'opération, comme `reconciliation.p.php` le pose. Rendu le
	 * `FailWatch`, et le rapprochement écrit quand il passe. Un montant donné remplace ce plus petit.
	 */
	private function reconcile(\payment\Payment $ePayment, Cashflow $eCashflow, ?float $amount = NULL): \FailWatch {

		$fw = new \FailWatch();

		$source = match($ePayment['source']) {
			\payment\Payment::SALE => Reconciliation::SALE,
			\payment\Payment::INVOICE => Reconciliation::INVOICE,
		};

		$eReconciliation = new Reconciliation(['source' => $source]);
		$eReconciliation['payment'] = \payment\PaymentLib::getById($ePayment['id']);

		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => $source,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => $amount ?? min(abs($ePayment['amountIncludingVat']), abs(CashflowLib::getById($eCashflow['id'])->getReconciliationMissing())),
		]);

		if($fw->ok()) {
			ReconciliationLib::create($eReconciliation);
		}

		return $fw;

	}

	/**
	 * Le chemin entier sur un règlement sous l'écart : proposé par client quand le document en a un, par
	 * montant, accepté, et l'opération soldée au montant qui lui manquait.
	 */
	private function assertSettlesTheCashflow(\payment\Payment $ePayment, bool $hasCustomer, string $label): void {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement '.$label);

		if($hasCustomer) {
			$this->assertTrue($this->isListedByCustomer($ePayment, $eCashflow), $label.' : le règlement à 55,03 € est proposé par client face au crédit de 55,00 €');
		}

		$this->assertTrue($this->isListedByAmount($ePayment, $eCashflow), $label.' : il est proposé par montant');

		$fw = $this->reconcile($ePayment, $eCashflow);

		$this->assertTrue($fw->ok(), $label.' : il est accepté à l\'enregistrement');

		$eCashflow = CashflowLib::getById($eCashflow['id']);

		$this->assertEquals(Cashflow::TOTAL, $eCashflow['reconciliationStatus'], $label.' : l\'opération est soldée');
		$this->assertEquals([self::AMOUNT], $eCashflow['cReconciliation']->getColumn('amount'), $label.' : le rapprochement porte le montant de l\'opération, pas celui du règlement');
		$this->assertEquals($eCashflow['id'], \payment\PaymentLib::getById($ePayment['id'])['cashflow']['id'], $label.' : le règlement est rattaché à l\'opération');

	}

	public function testSalePaymentOverTheCashflowSettlesIt(): void {

		$eSale = $this->createSaleForExport(self::PAYMENT_WITHIN, \Clock::date());

		$this->assertSettlesTheCashflow($this->getPaymentForReconciliation($eSale), TRUE, 'vente');

	}

	/** Le cas signalé : une vente de caisse, sans client, ne se trouve que par montant. */
	public function testSaleMarketPaymentOverTheCashflowSettlesIt(): void {

		$eSale = $this->createMarketSale(self::PAYMENT_WITHIN, \Clock::date());

		$this->assertSettlesTheCashflow($this->getPaymentForReconciliation($eSale), FALSE, 'vente de caisse');

	}

	public function testInvoicePaymentOverTheCashflowSettlesIt(): void {

		$this->assertSettlesTheCashflow($this->createInvoicePayment(self::PAYMENT_WITHIN), TRUE, 'facture');

	}

	/** Au-delà de l'écart de la structure, le règlement n'est ni proposé ni accepté. */
	public function testPaymentBeyondTheGapIsRefused(): void {

		$ePayment = $this->getPaymentForReconciliation($this->createSaleForExport(self::PAYMENT_BEYOND, \Clock::date()));
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement au-delà de l\'écart');

		$this->assertFalse($this->isListedByCustomer($ePayment, $eCashflow), 'un règlement à 3,01 € au-dessus du crédit n\'est pas proposé par client');
		$this->assertFalse($this->isListedByAmount($ePayment, $eCashflow), 'ni par montant');

		$fw = $this->reconcile($ePayment, $eCashflow);

		$this->assertTrue($fw->has('Reconciliation::payment.reconcilable'), 'et l\'enregistrement le refuse sur le règlement');
		$this->assertEquals(NULL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], 'l\'opération reste à rapprocher');

	}

	/**
	 * Rapproché pour moins que ce qui manque à l'opération, le règlement plus gros qu'elle la laisserait
	 * en partie à rapprocher, et l'export écrirait la banque au montant du règlement : refusé. Relevé par
	 * le relecteur du lot sur l'opération 297 de la même structure, 13,66 € rapprochés pour 12,00 €.
	 */
	public function testPaymentOverTheCashflowForLessIsRefused(): void {

		$ePayment = $this->getPaymentForReconciliation($this->createSaleForExport(self::PAYMENT_WITHIN, \Clock::date()));
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement rapproché pour moins');

		$fw = $this->reconcile($ePayment, $eCashflow, 50.00);

		$this->assertTrue($fw->has('Reconciliation::amount.settles'), 'le règlement à 55,03 € rapproché pour 50,00 € sur un crédit de 55,00 € est refusé');

		$eCashflow = CashflowLib::getById($eCashflow['id']);

		$this->assertEquals(NULL, $eCashflow['reconciliationStatus'], 'l\'opération reste à rapprocher');
		$this->assertTrue(\payment\PaymentLib::getById($ePayment['id'])['cashflow']->empty(), 'le règlement n\'est pas rattaché');

	}

	/**
	 * Un règlement qui n'excède pas le crédit se rapproche toujours pour une partie de lui, l'opération
	 * restant à rapprocher pour le reste.
	 */
	public function testPaymentUnderTheCashflowForLessIsAccepted(): void {

		$ePayment = $this->getPaymentForReconciliation($this->createSaleForExport(40.00, \Clock::date()));
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement plus gros que le règlement');

		$this->assertTrue($this->reconcile($ePayment, $eCashflow, 30.00)->ok(), 'un règlement de 40,00 € se rapproche pour 30,00 € sur un crédit de 55,00 €');
		$this->assertEquals(Cashflow::PARTIAL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], 'l\'opération reste rapprochée en partie');

	}

	/**
	 * Une opération qui porte déjà un rapprochement n'accepte plus qu'un règlement inférieur ou égal à son
	 * reste : l'export ne solde l'écart que d'un rapprochement seul.
	 */
	public function testPaymentOverTheRestOfAPartialCashflowIsRefused(): void {

		$ePaymentFirst = $this->getPaymentForReconciliation($this->createSaleForExport(20.00, \Clock::date()));
		$ePaymentOver = $this->getPaymentForReconciliation($this->createSaleForExport(35.03, \Clock::date()));

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement déjà rapproché en partie');

		$this->assertTrue($this->reconcile($ePaymentFirst, $eCashflow)->ok(), 'le décor : un premier règlement de 20,00 € rapproché en partie');

		$eCashflow = CashflowLib::getById($eCashflow['id']);

		$this->assertEquals(35.00, $eCashflow->getReconciliationMissing(), 'le décor : il reste 35,00 € à rapprocher');

		$this->assertFalse($this->isListedByCustomer($ePaymentOver, $eCashflow), 'un règlement de 35,03 € n\'est pas proposé par client sur le reste de 35,00 €');
		$this->assertFalse($this->isListedByAmount($ePaymentOver, $eCashflow), 'ni par montant');

		$fw = $this->reconcile($ePaymentOver, $eCashflow);

		$this->assertTrue($fw->has('Reconciliation::payment.reconcilable'), 'et l\'enregistrement le refuse sur le règlement');
		$this->assertEquals(Cashflow::PARTIAL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], 'l\'opération reste rapprochée en partie');

	}

}
?>
