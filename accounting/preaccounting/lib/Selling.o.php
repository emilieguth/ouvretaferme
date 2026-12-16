<?php
namespace preaccounting;

class SellingObserverLib {

	public static function invoiceDeleted(\selling\Invoice $eInvoice): void {

		if($eInvoice['structure']->conf(\structure\Feature::class)['hasAccounting']) {
			\structure\StructureLib::connectDatabase($eInvoice['structure'], FALSE);
			SuggestionLib::deleteBy(new \bank\Cashflow(), $eInvoice);
		}

	}

}
?>
