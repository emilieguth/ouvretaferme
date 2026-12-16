<?php
namespace bank;

/**
 * Une opération bancaire rapprochée de plusieurs lignes en un geste (demande de Kévin, La ferme
 * gourmande, reprise le 02/10/2026).
 *
 * Son terminal de carte remet chaque jour plusieurs paiements en un seul crédit : la remise de 68,26 € du
 * 26/09 réunit les ventes de caisse 919, 920 et 921, réglées par carte 19,30, 22,38 et 26,58 €. Le
 * panneau ne laissait cocher qu'une ligne, et le reste se rapprochait en rouvrant le panneau autant de
 * fois qu'il y avait de ventes, sans que rien ne l'indique.
 *
 * Les lignes se cochent désormais ensemble : la première porte le rapprochement, les suivantes partent
 * avec lui (`others`), chacune pour son reste entier, et leur total ne dépasse pas ce qui reste à
 * rapprocher sur l'opération. Le cas reprend les montants de Kévin.
 *
 * Lancement : dev/test package=bank file=ReconciliationSeveral
 */
class ReconciliationSeveralTest extends ReconciliationFixtureTest {

	/**
	 * Le geste du panneau : la page fait de la première ligne cochée le rapprochement et passe les
	 * suivantes dans `others`. Un règlement déjà saisi se coche sous `payment-<id>`, un document sous
	 * `<source>-<id>`.
	 */
	private function reconcile(Cashflow $eCashflow, array $documents, ?float $amount = NULL, array $creditNotes = []): \FailWatch {

		$fw = new \FailWatch();

		[$kind, $id] = explode('-', array_shift($documents), 2);

		$input = [
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'creditNotes' => $creditNotes,
			'others' => $documents,
		];

		if($kind === 'payment') {

			$ePayment = \payment\PaymentLib::getById($id);
			$eReconciliation = new Reconciliation(['source' => $ePayment['source'], 'payment' => $ePayment]);

			$input += [
				'source' => $ePayment['source'],
				'payment' => $ePayment['id'],
				'amount' => $amount ?? abs($ePayment['amountIncludingVat']),
			];

		} else {

			$eReconciliation = new Reconciliation(['source' => $kind]);

			$input += [
				'source' => $kind,
				$kind => $id,
				'amount' => $amount ?? abs(Reconciliation::getAmountLeft(ReconciliationLib::getSaleForStructure($id))),
			];

		}

		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), $input);

		if($fw->ok()) {
			ReconciliationLib::create($eReconciliation);
		}

		return $fw;

	}

	private function createSalePaid(float $amount): \payment\Payment {

		return $this->getPaymentForReconciliation($this->createSaleForExport($amount, \Clock::date()));

	}

	private function createSaleUnpaid(float $amount): \selling\Sale {

		return $this->createSaleForExport($amount, \Clock::date(), withPayment: FALSE);

	}

	/** La remise de Kévin : trois paiements par carte déjà saisis, rapprochés d'un seul crédit. */
	public function testThreePaymentsSettleOneDeposit(): void {

		$cPayment = new \Collection([
			$this->createSalePaid(19.30),
			$this->createSalePaid(22.38),
			$this->createSalePaid(26.58),
		]);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 68.26, 'Remise carte 25/09');

		$fw = $this->reconcile($eCashflow, $cPayment->makeArray(fn($ePayment) => 'payment-'.$ePayment['id']));

		$this->assertTrue($fw->ok(), 'les trois paiements entrent ensemble');
		$this->assertEquals([22.38, 26.58, 19.30], $this->getReconciliationAmounts($eCashflow), 'un rapprochement par ligne, les lignes suivantes avant la première');
		$this->assertEquals([19.30, 22.38, 26.58], $this->getPaymentAmounts($eCashflow), 'chaque paiement saisi est posé sur la remise, aucun n\'est créé');
		$this->assertEquals(0.0, $this->getMissing($eCashflow), 'la remise est rapprochée en entier');
		$this->assertEquals(Cashflow::TOTAL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], 'la remise est soldée');

	}

	/** Des ventes sans règlement : chacune reçoit un règlement de son reste, et ce qui manque se rapproche ensuite. */
	public function testSalesWithoutPaymentLeaveTheRest(): void {

		$eSaleFirst = $this->createSaleUnpaid(10.00);
		$eSaleSecond = $this->createSaleUnpaid(15.00);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 30.00, 'Virement de deux ventes');

		$fw = $this->reconcile($eCashflow, ['sale-'.$eSaleFirst['id'], 'sale-'.$eSaleSecond['id']]);

		$this->assertTrue($fw->ok(), 'les deux ventes entrent ensemble');
		$this->assertEquals([15.00, 10.00], $this->getPaymentAmounts($eCashflow), 'un règlement créé par vente, de son reste entier');
		$this->assertEquals(5.0, $this->getMissing($eCashflow), 'il reste 5 € sur le virement');
		$this->assertTrue(CashflowLib::getById($eCashflow['id'])->acceptReconciliate(), 'le reste se rapproche encore : le panneau se rouvre dessus');

	}

	public function testTheTotalCannotExceedTheOperation(): void {

		$ePaymentFirst = $this->createSalePaid(20.00);
		$ePaymentSecond = $this->createSalePaid(15.00);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 30.00, 'Remise trop petite');

		$fw = $this->reconcile($eCashflow, ['payment-'.$ePaymentFirst['id'], 'payment-'.$ePaymentSecond['id']]);

		$this->assertTrue($fw->has('Reconciliation::others.tooHigh'), '20 et 15 ne tiennent pas dans 30');
		$this->assertEquals([], $this->getReconciliationAmounts($eCashflow), 'rien n\'est rapproché');

	}

	public function testEachLineIsReconciledWhole(): void {

		$ePaymentFirst = $this->createSalePaid(20.00);
		$ePaymentSecond = $this->createSalePaid(5.00);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 30.00, 'Remise partielle');

		$fw = $this->reconcile($eCashflow, ['payment-'.$ePaymentFirst['id'], 'payment-'.$ePaymentSecond['id']], 10.00);

		$this->assertTrue($fw->has('Reconciliation::others.whole'), 'la première ligne ne se rapproche pas pour une partie quand une autre l\'accompagne');
		$this->assertEquals([], $this->getReconciliationAmounts($eCashflow), 'rien n\'est rapproché');

	}

	public function testTheSameDocumentIsRefusedTwice(): void {

		$eSale = $this->createSaleUnpaid(20.00);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 50.00, 'Vente cochée deux fois');

		$fw = $this->reconcile($eCashflow, ['sale-'.$eSale['id'], 'sale-'.$eSale['id']]);

		$this->assertTrue($fw->has('Reconciliation::others.duplicate'), 'la même vente ne se règle pas deux fois');
		$this->assertEquals([], $this->getReconciliationAmounts($eCashflow), 'rien n\'est rapproché');

	}

	public function testACreditNoteNeedsASingleDocument(): void {

		$eSaleFirst = $this->createSaleUnpaid(20.00);
		$eSaleSecond = $this->createSaleUnpaid(10.00);
		$eSaleCreditNote = $this->createSaleUnpaid(-5.00);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 50.00, 'Avoir et deux ventes');

		$fw = $this->reconcile($eCashflow, ['sale-'.$eSaleFirst['id'], 'sale-'.$eSaleSecond['id']], creditNotes: ['sale-'.$eSaleCreditNote['id']]);

		$this->assertTrue($fw->has('Reconciliation::others.creditNotes'), 'un avoir ne se répartit pas entre plusieurs ventes');
		$this->assertEquals([], $this->getReconciliationAmounts($eCashflow), 'rien n\'est rapproché');

	}

	/**
	 * Deux règlements d'une même vente, deux chèques remis ensemble par exemple : chacun se coche, la
	 * vente n'est pas cochée deux fois.
	 */
	public function testTwoPaymentsOfOneSale(): void {

		[$ePaymentFirst, $ePaymentSecond] = $this->createSaleWithTwoPayments(20.00);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 20.00, 'Deux chèques d\'une vente');

		$fw = $this->reconcile($eCashflow, ['payment-'.$ePaymentFirst['id'], 'payment-'.$ePaymentSecond['id']]);

		$this->assertTrue($fw->ok(), 'les deux règlements de la vente entrent ensemble');
		$this->assertEquals(0.0, $this->getMissing($eCashflow), 'la remise est rapprochée en entier');

	}

	public function testADocumentAndItsOwnPaymentAreRefused(): void {

		$eSale = $this->createSaleUnpaid(20.00);
		$ePayment = $this->addPayment($eSale, 10.00);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 50.00, 'Vente et son règlement');

		$fw = $this->reconcile($eCashflow, ['payment-'.$ePayment['id'], 'sale-'.$eSale['id']]);

		$this->assertTrue($fw->has('Reconciliation::others.duplicate'), 'la vente se réglerait par son règlement et par un second');
		$this->assertEquals([], $this->getReconciliationAmounts($eCashflow), 'rien n\'est rapproché');

	}

	public function testACreditNoteIsNotAmongSeveralLines(): void {

		$eSale = $this->createSaleUnpaid(20.00);
		$eSaleCreditNote = $this->createSaleUnpaid(-5.00);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 50.00, 'Vente et avoir cochés');

		$fw = $this->reconcile($eCashflow, ['sale-'.$eSale['id'], 'sale-'.$eSaleCreditNote['id']]);

		$this->assertTrue($fw->has('Reconciliation::others.compensation'), 'l\'avoir viendrait en déduction d\'un total qui l\'additionne');
		$this->assertEquals([], $this->getReconciliationAmounts($eCashflow), 'rien n\'est rapproché');

	}

	/**
	 * Le premier règlement d'une vente déjà rapproché ailleurs : il reste 10 € sur la vente, donc aucun
	 * contrôle de montant ne le refuse, seul l'état du règlement.
	 */
	public function testAReconciledPaymentIsRefused(): void {

		[$ePaymentReconciled, ] = $this->createSaleWithTwoPayments(20.00);

		$eCashflowReconciled = $this->createBankCashflow(Cashflow::CREDIT, 10.00, 'Remise déjà rapprochée');
		$this->assertTrue($this->reconcile($eCashflowReconciled, ['payment-'.$ePaymentReconciled['id']])->ok(), 'le premier règlement est rapproché seul');

		$ePayment = $this->createSalePaid(10.00);
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 20.00, 'Remise qui le reprendrait');

		$fw = $this->reconcile($eCashflow, ['payment-'.$ePayment['id'], 'payment-'.$ePaymentReconciled['id']]);

		$this->assertTrue($fw->has('Reconciliation::others.check'), 'un règlement déjà rapproché ne se reprend pas');
		$this->assertEquals([], $this->getReconciliationAmounts($eCashflow), 'rien n\'est rapproché');

	}

	private function addPayment(\selling\Sale $eSale, float $amount): \payment\Payment {

		\payment\PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => $amount,
			'paidAt' => \Clock::date(),
		]));

		return $this->getPaymentForReconciliation($eSale);

	}

	/** Une vente réglée en deux moitiés : rend ses deux règlements. */
	private function createSaleWithTwoPayments(float $amount): array {

		$eSale = $this->createSaleUnpaid($amount);

		$this->addPayment($eSale, $amount / 2);
		$this->addPayment($eSale, $amount / 2);

		$selection = \payment\Payment::getSelection() + [
			'sale' => \selling\Sale::getSelection(),
			'invoice' => \selling\Invoice::getSelection(),
		];

		return \payment\PaymentTransactionLib::getAll($eSale, $selection)->getArrayCopy();

	}

}
?>
