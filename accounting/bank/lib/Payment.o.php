<?php
namespace bank;

class PaymentObserverLib {

	// Après le recalcul de la pièce : le mouvement libéré recalcule ses propositions sur les pièces qui restent à payer.
	public static function paymentDeletedRecalculated(\payment\Payment $ePayment): void {

		if($ePayment['cashflow']->notEmpty()) {
			\structure\StructureLib::connectDatabase($ePayment['structure'], FALSE);
			ReconciliationLib::deleteByPayment($ePayment);
		}

	}

	public static function walletCreated(\payment\Wallet $eWallet): void {

		if($eWallet['cashflow']->notEmpty()) {
			CashflowLib::associateWallet($eWallet['cashflow'], $eWallet);
		}

	}

}
?>
