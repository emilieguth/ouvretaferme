<?php
namespace shop;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Les modules communs du package qu'une copie emporte, bornés par leur colonne `structure`. */
	public static function getExportModulesCommon(): array {

		return [
			'shop\\Date' => 'ventes ouvertes dans les boutiques de la structure',
			'shop\\Point' => 'points de retrait et de livraison de la structure',
			'shop\\Shop' => 'boutiques de la structure',
		];

	}

	/** Les modules communs sans colonne `structure` qui suivent un parent emporté : la propriété qui le vise, puis la raison. */
	public static function getExportModulesChild(): array {

		return [
			'shop\\Department' => ['shop', 'rayons d\'une boutique de la structure'],
		];

	}

	/** Les référentiels communs du package : aucune ligne ne part, leurs identifiants restent dans la copie. */
	public static function getExportModulesReference(): array {

		return [
			'shop\\Design' => 'référentiel des habillages de boutique',
		];

	}

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'shop\\Range' => 'catalogue d\'une structure rattaché à la boutique d\'une autre',
			'shop\\Redirect' => 'anciennes adresses d\'une boutique',
			'shop\\Share' => 'participation d\'une structure à la boutique d\'une autre',
			'shop\\ShopInvite' => 'lien d\'une boutique à une invitation, qui ne part pas',
		];

	}

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'shop\\Date' => [
				'points' => [\portability\ExportLib::ROLE_JSON, 'shop\\Point', 'liste de points de retrait'],
				'catalogs' => [\portability\ExportLib::ROLE_JSON, 'catalog\\Catalog', 'liste de catalogues, dont ceux d\'autres structures dans une boutique partagée'],
			],
			'shop\\Department' => [
				'catalogs' => [\portability\ExportLib::ROLE_JSON, 'catalog\\Catalog', 'liste de catalogues, dont ceux d\'autres structures dans une boutique partagée'],
			],
			'shop\\Point' => [
				'orderMin' => [\portability\ExportLib::ROLE_VALUE, NULL, 'minimum de commande'],
				'shippingUntil' => [\portability\ExportLib::ROLE_VALUE, NULL, 'seuil de frais de livraison'],
			],
			'shop\\Shop' => [
				'orderMin' => [\portability\ExportLib::ROLE_VALUE, NULL, 'minimum de commande'],
				'shippingUntil' => [\portability\ExportLib::ROLE_VALUE, NULL, 'seuil de frais de livraison'],
				'limitCustomers' => [\portability\ExportLib::ROLE_JSON, 'selling\\Customer', 'liste de clients'],
				'limitGroups' => [\portability\ExportLib::ROLE_JSON, 'selling\\CustomerGroup', 'liste de groupes de clients'],
			],
		];

	}

}
?>
