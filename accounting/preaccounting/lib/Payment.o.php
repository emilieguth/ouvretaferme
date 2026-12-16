<?php
namespace preaccounting;

class PaymentObserverLib {

	public static function paymentsReplaced(\structure\Structure $eStructure, \selling\Sale|\selling\Invoice|\invoicing\Invoicing $e): void {

		if(
			($e instanceof \selling\Invoice or $e instanceof \invoicing\Invoicing) and
			$eStructure->conf(\structure\Feature::class)['hasAccounting']
		) {

			\structure\StructureLib::connectDatabase($eStructure);

			SuggestionLib::deleteBy(new \bank\Cashflow(), $e);
			SuggestionLib::calculateForElement($eStructure, $e);

		}

	}

}
?>
