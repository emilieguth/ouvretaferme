<?php
namespace shop;

/**
 * Le libellé des types d'événements que la boutique déclare à l'API (`ApiObserverLib::getWebhookTypes()`).
 */
class ApiObserverUi {

	/**
	 * @return array<string, string>
	 */
	public static function getWebhookTypeLabels(): array {

		return [
			ApiObserverLib::WEBHOOK_SALE_RECEIVED => s("Commande reçue"),
			ApiObserverLib::WEBHOOK_SHARED_SALE_RECEIVED => s("Commande collective reçue"),
			ApiObserverLib::WEBHOOK_SALE_UPDATED => s("Commande modifiée par le client"),
			ApiObserverLib::WEBHOOK_SHARED_SALE_UPDATED => s("Commande collective modifiée par le client"),
			ApiObserverLib::WEBHOOK_SALE_CANCELED => s("Commande annulée"),
			ApiObserverLib::WEBHOOK_SHARED_SALE_CANCELED => s("Commande collective annulée"),
			ApiObserverLib::WEBHOOK_DATE_ORDERS_CLOSED => s("Fin des commandes d'une date de vente"),
		];

	}

	/**
	 * Une commande collective ne nait que dans une boutique collective : sans elle, ses types ne partent
	 * jamais, ce que le panneau de souscription dit à qui les coche. Une commande modifiée n'est annoncée que
	 * modifiée par le client (`SaleLib::emitByCustomerUpdate()`) : les gestes de la structure sur une commande
	 * n'ont ni point de passage unique ni journal. La modification réécrit les lignes de chaque vente de la
	 * commande sans savoir lesquelles ont changé (`SaleLib::updateForShop()`), d'où l'annonce à chaque
	 * producteur. La fin des commandes part de la passe horaire de `DateLib::end()`, d'où son retard, et sa
	 * marque ne garde que le jour, d'où le silence sur une fin déplacée dans la journée.
	 *
	 * @return array<string, string>
	 */
	public static function getWebhookTypeConditions(): array {

		$condition = s("Envoyé seulement si la structure tient une boutique collective.");

		return [
			ApiObserverLib::WEBHOOK_SHARED_SALE_RECEIVED => $condition,
			ApiObserverLib::WEBHOOK_SALE_UPDATED => s("Envoyé quand le client modifie sa commande, pas quand la structure la modifie. Dans une boutique collective, chaque producteur de la commande le reçoit, même si ses articles n'ont pas changé."),
			ApiObserverLib::WEBHOOK_SHARED_SALE_UPDATED => s("Envoyé quand le client modifie sa commande, et seulement si la structure tient une boutique collective."),
			ApiObserverLib::WEBHOOK_SHARED_SALE_CANCELED => $condition,
			ApiObserverLib::WEBHOOK_DATE_ORDERS_CLOSED => s("Envoyé de 10 à 70 minutes après la fin des commandes, aux producteurs d'une boutique collective comme à la structure qui la tient. Une fin des commandes déplacée dans la même journée n'est pas annoncée une seconde fois. Dans une AMAP, un producteur désigné sur la date le reçoit à la fermeture de ses commandes, et l'AMAP et les autres producteurs à la dernière fermeture de la date."),
		];

	}

}
?>
