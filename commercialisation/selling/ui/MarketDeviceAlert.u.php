<?php
namespace selling;

class MarketDeviceAlertUi {

	public static function p(string $property): \PropertyDescriber {

		$d = MarketDeviceAlert::model()->describer($property, [
			'reason' => s("Motif"),
		]);

		switch($property) {

			case 'reason' :
				$d->values = [
					MarketDeviceAlert::SEQUENCE_GAP => s("Vente manquante"),
					MarketDeviceAlert::CHAIN_BROKEN => s("Chaîne des ventes rompue"),
					MarketDeviceAlert::AFTER_CLOSE => s("Vente reçue après la clôture"),
					MarketDeviceAlert::SEQUENCE_REUSED => s("Numéro de vente déjà utilisé"),
					MarketDeviceAlert::TICKET_CANCELED => s("Ticket imprimé pour une vente annulée"),
				];
				break;

		}

		return $d;

	}

}
?>
