<?php
namespace api;

class DevObserverLib {

	/**
	 * Trois listes séparées : un envoi sans tâche ne partira pas, un envoi en retard attend la file, un
	 * envoi non signé attend qu'on répare le secret de son abonnement.
	 *
	 * ⚠️ Les tables des webhooks vivent dans la base commune : un contrôle pour tout le parc, sans boucle
	 * sur les structures.
	 */
	public static function integrity(): \Generator {

		yield self::check(
			WebhookDeliveryLib::getOrphans(),
			'Des envois de webhooks attendent depuis plus d\'un jour sans tâche dans la file : ils ne partiront pas'
		);

		yield self::check(
			WebhookDeliveryLib::getStuck(),
			'Des envois de webhooks attendent depuis plus d\'un jour une tâche que la file ne sert pas : le runner de '.WebhookDeliveryLib::ACTION.' ne passe pas'
		);

		yield self::check(
			WebhookDeliveryLib::getUnreadable(),
			'Des envois de webhooks n\'ont pas pu être signés : le secret de leur abonnement ne se déchiffre pas'
		);

	}

	private static function check(\Collection $cWebhookDelivery, string $message): ?array {

		if($cWebhookDelivery->empty()) {
			return NULL;
		}

		return [$message, $cWebhookDelivery->getArrayCopy()];

	}

}
?>
