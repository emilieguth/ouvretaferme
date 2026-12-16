<?php
namespace cash;

class SellingObserverLib {

	// L'avoir qui vient d'être créé est peut-être celui qu'attendait un remboursement Stripe
	// déjà importé dans un cahier de caisse
	public static function creditNoteCreated(\selling\Sale $eSale): void {

		if($eSale['structure']->conf(\structure\Feature::class)['hasAccounting']) {

			\structure\StructureLib::connectDatabase($eSale['structure']);
			TransactionLib::reconciliateRefundByCreditNote(\selling\SaleLib::getById($eSale['id']));

		}

	}

	public static function saleCustomerUpdated(\selling\Sale $eSale, \selling\Customer $eCustomer): void {

		if($eSale['structure']->conf(\structure\Feature::class)['hasAccounting']) {
			\structure\StructureLib::connectDatabase($eSale['structure']);
			CashLib::transferCustomer($eSale, $eCustomer);
		}

	}

}
?>
