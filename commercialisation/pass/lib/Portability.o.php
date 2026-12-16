<?php
namespace pass;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Les modules communs du package qu'une copie emporte, bornés par leur colonne `structure`. */
	public static function getExportModulesCommon(): array {

		return [
			'pass\\Offer' => 'offres d\'abonnement de la structure',
			'pass\\OfferProduct' => 'contenu de ses offres',
			'pass\\Pass' => 'abonnements de ses clients',
			'pass\\PassProduct' => 'contenu figé de chaque abonnement',
			'pass\\Delivery' => 'livraisons de chaque abonnement',
			'pass\\Payment' => 'échéances de chaque abonnement réglé en plusieurs fois',
		];

	}

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'pass\\Offer' => [
				'dates' => [\portability\ExportLib::ROLE_VALUE, NULL, 'dates de livraison'],
				'closedDates' => [\portability\ExportLib::ROLE_VALUE, NULL, 'dates fermées'],
				'shops' => [\portability\ExportLib::ROLE_JSON, 'shop\\Shop', 'liste de boutiques'],
			],
		];

	}

}
?>
