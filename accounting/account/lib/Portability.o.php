<?php
namespace account;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'account\\AncillaryMove' => [
				'operations' => [\portability\ExportLib::ROLE_JSON, 'journal\\Operation', 'liste des écritures déplacées'],
				'cashes' => [\portability\ExportLib::ROLE_JSON, 'cash\\Cash', 'lignes de cahier de caisse en clés, chacune avec son empreinte comptable'],
				'products' => [\portability\ExportLib::ROLE_JSON, 'product\\Product', 'produits en clés, chacun avec les propriétés basculées'],
			],
			'account\\Configuration' => [
				'profileAccountNumber' => [\portability\ExportLib::ROLE_VALUE, NULL, 'numéros de compte par profil de produit'],
				'proofMissingThreshold' => [\portability\ExportLib::ROLE_VALUE, NULL, 'seuil en montant'],
				'proofAccountAmount' => [\portability\ExportLib::ROLE_VALUE, NULL, 'seuil en montant'],
			],
		];

	}

}
?>
