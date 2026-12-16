<?php
namespace bank;

require_once __DIR__.'/../../../base/structure/test/PageReplayFixture.php';

/**
 * Un règlement posté que l'étape `reconcilable` refuse est refusé par la route, qui n'écrit rien.
 *
 * `payment` se construit avant le document qu'il règle (`ReconciliationLib::getPropertiesCreate()`), et l'étape
 * `source` de la vente, de la facture ou de la facture électronique relit ce document sur le règlement. Le panneau ne
 * posait `payment` sur le rapprochement qu'au premier document coché : posté seul et refusé, il manquait à
 * l'élément, et l'étape `source` levait une `Error` (500) au lieu du refus.
 *
 * Le règlement est celui de la structure, plus gros que ce qui manque à l'opération : `reconcilable` le refuse pour
 * son montant (`Cashflow::getReconciliationPaymentMax()`).
 *
 * Lancement : dev/test package=bank file=ReconciliationPaymentRefused
 */
class ReconciliationPaymentRefusedTest extends ReconciliationFixtureTest {

	use \structure\PageReplayFixture;

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';

	const PAID = 100.0;

	/** Ce que manque l'opération, bien en deçà du règlement. */
	const MISSING = 10.0;

	public function testSalePaymentRefused(): void {

		$eSale = $this->createSaleForExport(self::PAID, \Clock::date());

		$this->checkRefused(Reconciliation::SALE, $this->getPaymentForReconciliation($eSale), 'règlement de vente');

	}

	public function testInvoicePaymentRefused(): void {

		$eInvoice = $this->createSellingInvoice(self::PAID);

		\payment\PaymentTransactionLib::createForTransaction($eInvoice, new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => self::PAID,
			'paidAt' => \Clock::date(),
		]));

		$this->checkRefused(Reconciliation::INVOICE, $this->getPaymentForReconciliation($eInvoice), 'règlement de facture');

	}

	public function testInvoicingPaymentRefused(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::PAID);

		$this->checkRefused(Reconciliation::INVOICING, $this->createPayment($eInvoicing), 'règlement de facture électronique');

	}

	private function checkRefused(string $source, \payment\Payment $ePayment, string $label): void {

		if($this->assertDecorPresent($ePayment->notEmpty(), 'le '.$label.' du décor') === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::MISSING, 'Virement du règlement refusé');

		$thrown = $this->replayPage('bank/reconciliation', 'doCreate', 'POST', \user\UserLib::getByEmail(self::EMAIL_ADMIN), [
			'structure' => (string)$this->eStructure['id'],
			'cashflow' => (string)$eCashflow['id'],
			'source' => $source,
			'payment' => (string)$ePayment['id'],
			'paymentMethod' => (string)$ePayment['method']['id'],
			'amount' => (string)self::MISSING,
		]);

		$this->assertTrue($thrown instanceof \FailAction, $label.' : la route refuse au lieu de lever, '.$this->describeThrown($thrown));

		if($thrown instanceof \FailAction) {
			$this->assertTrue($thrown->getFailWatch()->has('Reconciliation::payment.reconcilable'), $label.' : le refus est celui du règlement, '.$this->describeThrown($thrown));
		}

		$this->assertEquals(0, Reconciliation::model()->whereCashflow($eCashflow)->count(), $label.' : aucun rapprochement écrit');

	}

}
?>
