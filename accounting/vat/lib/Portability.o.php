<?php
namespace vat;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'vat\\DeclarationPurchase' => 'TVA d\'achats déduite avant leur règlement, rattachée sans vide possible à une facture électronique, qui ne part pas',
		];

	}

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'vat\\Declaration' => [
				'associates' => [\portability\ExportLib::ROLE_VALUE, NULL, 'nombre d\'associés'],
				'data' => [\portability\ExportLib::ROLE_VALUE, NULL, 'montants par case'],
				'collectedData' => [\portability\ExportLib::ROLE_VALUE, NULL, 'montants par case, et factures reçues comptées en identifiants, dates et montants, sans donnée qui nomme quelqu\'un'],
			],
		];

	}

}
?>
