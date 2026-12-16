<?php
namespace bank;

/**
 * Le moyen de paiement choisi dans le panneau de rapprochement filtre les règlements proposés.
 *
 * Signalé le 14/10/2026 par une structure : sous « Virement bancaire », la liste proposait des
 * règlements en espèces et par chèque, le champ ne servant qu'à l'enregistrement. Arbitrage du
 * même jour, « Filtre réel » : le moyen choisi borne les règlements, par client comme par montant, et
 * « Tous » les rend tous. Les documents sans règlement n'en dépendent pas, ils prendront le moyen choisi.
 *
 * Deux règles tiennent à côté du filtre :
 * - un document dont le règlement en espèces attend ne revient pas sous « Virement » comme un document
 *   sans règlement, `getElementsByAmount()` l'écartant d'après tous ses règlements ;
 * - le règlement désigné par la précomptabilité n'échappe au filtre que sous le moyen par défaut, qui est
 *   le sien.
 *
 * Lancement : dev/test package=bank file=ReconciliationMethodFilter
 */
class ReconciliationMethodFilterTest extends ReconciliationFixtureTest {

	/** Le montant de l'opération 253, celle de la capture. */
	const AMOUNT = 17.05;

	const GAP_MAX = 0.0;

	public function setUp(): void {

		parent::setUp();

		$this->setReconciliationGapMax(self::GAP_MAX);

	}

	private function getMethodCash(): \payment\Method {

		return $this->once('methodCash', fn() => self::createMethodByFqn($this->eStructure, \payment\MethodLib::CASH, 'Espèces'));

	}

	/** Une facture du montant de l'opération, et son règlement encaissé par le moyen demandé. */
	private function createInvoicePayment(\payment\Method $eMethod): \payment\Payment {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		\payment\PaymentTransactionLib::createForTransaction($eInvoice, new \payment\Payment([
			'method' => $eMethod,
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => self::AMOUNT,
			'paidAt' => \Clock::date(),
		]));

		return $this->getPaymentForReconciliation(\selling\InvoiceLib::getById($eInvoice['id']));

	}

	private function buildReconciliationForCashflow(Cashflow $eCashflow): Reconciliation {

		// Comme la page, qui lit la commission retenue sur le virement avant ses listes
		\proof\CashflowLib::fillCommission(new \Collection([$eCashflow]));

		return new Reconciliation([
			'cashflow' => $eCashflow,
			'amount' => abs($eCashflow->getReconciliationMissing()),
			'source' => Reconciliation::INVOICE,
		]);

	}

	private function getByCustomer(\payment\Payment $ePayment, Cashflow $eCashflow, \payment\Method $eMethod): \Collection {

		return ReconciliationLib::getElementsForReconciliation(
			\selling\CustomerLib::getById($ePayment['invoice']['customer']['id']),
			new \thirdParty\ThirdParty(),
			$this->buildReconciliationForCashflow($eCashflow),
			eMethod: $eMethod
		);

	}

	private function getByAmount(Cashflow $eCashflow, \payment\Method $eMethod, \Element $eElementPending = new \payment\Payment()): \Collection {

		return ReconciliationLib::getElementsByAmount($this->buildReconciliationForCashflow($eCashflow), self::GAP_MAX, $eElementPending, $eMethod);

	}

	private function has(\Collection $cElement, \selling\Sale|\selling\Invoice|\payment\Payment $eElementSearched): bool {

		return $cElement->find(fn($eElement) => ($eElement::class === $eElementSearched::class and $eElement->is($eElementSearched)))->notEmpty();

	}

	public function testChosenMethodFiltersPaymentsByCustomer(): void {

		$ePaymentTransfer = $this->createInvoicePayment($this->getMethod());
		$ePaymentCash = $this->createInvoicePayment($this->getMethodCash());

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement Thieffrain');

		$cElement = $this->getByCustomer($ePaymentTransfer, $eCashflow, $this->getMethod());
		$this->assertTrue($this->has($cElement, $ePaymentTransfer), 'sous « Virement », le règlement par virement est proposé par client');
		$this->assertFalse($this->has($cElement, $ePaymentCash), 'le règlement en espèces du même client et du même montant ne l\'est pas');

		$cElement = $this->getByCustomer($ePaymentTransfer, $eCashflow, new \payment\Method());
		$this->assertTrue($this->has($cElement, $ePaymentTransfer) and $this->has($cElement, $ePaymentCash), 'sous « Tous », les deux le sont');

	}

	public function testChosenMethodFiltersPaymentsByAmount(): void {

		$ePaymentTransfer = $this->createInvoicePayment($this->getMethod());
		$ePaymentCash = $this->createInvoicePayment($this->getMethodCash());
		$eSaleWithout = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement Thieffrain');

		$cElement = $this->getByAmount($eCashflow, $this->getMethod());
		$this->assertTrue($this->has($cElement, $ePaymentTransfer), 'sous « Virement », le règlement par virement est proposé par montant');
		$this->assertFalse($this->has($cElement, $ePaymentCash), 'le règlement en espèces ne l\'est pas');
		$this->assertTrue($this->has($cElement, $eSaleWithout), 'la vente sans règlement l\'est, elle prendra le moyen choisi');

		$cElement = $this->getByAmount($eCashflow, new \payment\Method());
		$this->assertTrue($this->has($cElement, $ePaymentTransfer) and $this->has($cElement, $ePaymentCash), 'sous « Tous », les deux règlements le sont');

	}

	/**
	 * Une vente du double de l'opération, réglée en espèces pour moitié : son règlement et son reste ont
	 * tous deux le montant de l'opération. Sous « Tous », la liste propose le règlement et écarte la vente ;
	 * sous « Virement », le règlement disparaît, et la vente ne doit pas revenir à sa place, la
	 * rapprocher lui créant un second règlement.
	 */
	public function testDocumentWithAWaitingPaymentStaysAsideUnderAnotherMethod(): void {

		$eSale = $this->createSaleForExport(round(2 * self::AMOUNT, 2), \Clock::date(), withPayment: FALSE);

		\payment\PaymentTransactionLib::createForTransaction($eSale, new \payment\Payment([
			'method' => $this->getMethodCash(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => self::AMOUNT,
			'paidAt' => \Clock::date(),
		]));

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$ePaymentCash = $this->getPaymentForReconciliation($eSale);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Versement Thieffrain');

		$cElement = $this->getByAmount($eCashflow, new \payment\Method());

		if($this->assertDecorPresent($this->has($cElement, $ePaymentCash), 'le règlement en espèces de la moitié de la vente proposé sous « Tous »') === FALSE) {
			return;
		}

		$this->assertFalse($this->has($cElement, $eSale), 'sous « Tous », la vente dont le règlement attend est écartée');

		$cElement = $this->getByAmount($eCashflow, $this->getMethod());
		$this->assertFalse($this->has($cElement, $ePaymentCash), 'sous « Virement », son règlement en espèces ne l\'est pas');
		$this->assertFalse($this->has($cElement, $eSale), 'et la vente ne revient pas comme une vente sans règlement');

	}

	public function testDesignatedPaymentEscapesOnlyItsOwnMethod(): void {

		$ePaymentCash = $this->createInvoicePayment($this->getMethodCash());

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Versement espèces');

		$cElement = $this->getByAmount($eCashflow, $this->getMethodCash(), $ePaymentCash);
		$this->assertTrue($this->has($cElement, $ePaymentCash), 'sous son propre moyen, celui du panneau par défaut, le règlement désigné est proposé par montant');

		$cElement = $this->getByAmount($eCashflow, $this->getMethod(), $ePaymentCash);
		$this->assertFalse($this->has($cElement, $ePaymentCash), 'sous « Virement » choisi, il ne l\'est plus par montant');

		$cElement = $this->getByCustomer($ePaymentCash, $eCashflow, $this->getMethod());
		$this->assertFalse($this->has($cElement, $ePaymentCash), 'ni par client');

	}

}
?>
