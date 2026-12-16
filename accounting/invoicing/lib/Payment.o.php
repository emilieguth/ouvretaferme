<?php
namespace invoicing;

class PaymentObserverLib {

	public static function paymentDeleted(\payment\Payment $ePayment): void {

		if($ePayment['source'] === \payment\Payment::INVOICING) {
			EventLib::uncashPayments($ePayment['invoicing'], new \Collection([$ePayment]));
		}

	}

	public static function paymentReplaced(\selling\Sale|\selling\Invoice|Invoicing $e, \payment\Payment $ePayment): void {

		// Une facture que la plateforme ne tient plus, ou qui vient d'une autre connexion, garde ses règlements sans déclaration
		if(
			$e instanceof Invoicing and
			$ePayment['status'] === \payment\Payment::PAID and
			$e->acceptCashed()
		) {
			EventLib::addCashEventByPayment($ePayment, $e);
		}

	}

	public static function paymentsRemoved(\structure\Structure $eStructure, \selling\Sale|\selling\Invoice|Invoicing $e, \Collection $cPayment): void {

		if($e instanceof Invoicing and $eStructure->conf(\structure\Feature::class)['hasPdp']) {
			EventLib::uncashPayments($e, $cPayment);
		}

	}

}
?>
