<?php
namespace cash;

class StructureObserverLib {

	// Les identifiants d'une transaction chez le prestataire de paiement désignent un règlement réel, et ceux du compte
	// Stripe ou SumUp d'un cahier un compte réel, que la démonstration lirait comme relié
	public static function getDemoPropertiesExclude(): array {

		return [
			'cash\\Register' => ['stripe', 'sumup'],
			'cash\\Transaction' => ['externalId', 'paymentExternalId', 'balanceId'],
		];

	}

}
?>
