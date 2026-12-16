<?php
namespace bank;

class SellingObserverLib {

	public static function invoiceCreated(\selling\Invoice $eInvoice): void {

		if($eInvoice['structure']->conf(\structure\Feature::class)['hasAccounting']) {
			\structure\StructureLib::connectDatabase($eInvoice['structure']);
			ReconciliationLib::associateInvoice($eInvoice);
		}

	}

	public static function invoiceCanceled(\selling\Invoice $eInvoice): void {

		if($eInvoice['structure']->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return;
		}

		\structure\StructureLib::connectDatabase($eInvoice['structure']);

		foreach($eInvoice['cPayment'] as $ePayment) {
			if($ePayment['cashflow']->notEmpty()) {
				// Ne pas utiliser searchByPaymentAndDelete car si le payment est closed => échec.
				ReconciliationLib::deleteByPayment($ePayment);
			}
		}

	}

	public static function saleCanceled(\selling\Sale $eSale): void {

		if($eSale['structure']->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return;
		}

		$cPayment = \payment\PaymentTransactionLib::getAll($eSale);

		\structure\StructureLib::connectDatabase($eSale['structure'], FALSE);

		foreach($cPayment as $ePayment) {
			if($ePayment['cashflow']->notEmpty()) {
				ReconciliationLib::searchByPaymentAndDelete($ePayment);
			}
		}

	}

}
?>
