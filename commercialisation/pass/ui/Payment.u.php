<?php
namespace pass;

/**
 * Les échéances d'un abonnement : la description de leurs propriétés.
 */
class PaymentUi {

	public static function p(string $property): \PropertyDescriber {

		$d = Payment::model()->describer($property, [
			'dueAt' => s("Date"),
			'amount' => s("Montant"),
			'cardFailure' => s("Raison du refus"),
		]);

		switch($property) {

			case 'cardFailure' :
				$d->values = [
					Payment::DECLINED => s("Carte refusée par la banque"),
					Payment::EXPIRED => s("Carte expirée"),
					Payment::INSUFFICIENT => s("Fonds insuffisants"),
					Payment::AUTHENTICATION => s("Validation du client demandée par la banque"),
					Payment::UNREACHABLE => s("Prestataire de paiement injoignable"),
					Payment::OTHER => s("Aucune raison donnée"),
				];
				break;

		}

		return $d;

	}

}
?>
