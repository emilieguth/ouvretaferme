<?php
namespace catalog;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Les modules communs du package qu'une copie emporte, bornés par leur colonne `structure`. */
	public static function getExportModulesCommon(): array {

		return [
			'catalog\\Catalog' => 'catalogues de la structure',
			'catalog\\Offer' => 'offres de ses catalogues et de ses ventes',
		];

	}

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'catalog\\Offer' => [
				'priceSteps' => [\portability\ExportLib::ROLE_VALUE, NULL, 'paliers de prix, quantités et montants'],
				'limitCustomers' => [\portability\ExportLib::ROLE_JSON, 'selling\\Customer', 'liste de clients'],
				'limitGroups' => [\portability\ExportLib::ROLE_JSON, 'selling\\CustomerGroup', 'liste de groupes de clients'],
				'limitShops' => [\portability\ExportLib::ROLE_JSON, 'shop\\Shop', 'liste de boutiques'],
				'excludeCustomers' => [\portability\ExportLib::ROLE_JSON, 'selling\\Customer', 'liste de clients'],
				'excludeGroups' => [\portability\ExportLib::ROLE_JSON, 'selling\\CustomerGroup', 'liste de groupes de clients'],
				'excludeShops' => [\portability\ExportLib::ROLE_JSON, 'shop\\Shop', 'liste de boutiques'],
			],
		];

	}

}
?>
