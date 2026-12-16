<?php
namespace external;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'external\\Document' => [
				'tickets' => [\portability\ExportLib::ROLE_VALUE, NULL, 'nombre de tickets'],
				'vatRates' => [\portability\ExportLib::ROLE_VALUE, NULL, 'TVA par taux'],
				'seller' => [\portability\ExportLib::ROLE_VALUE, NULL, 'émetteur tel qu\'imprimé sur le document'],
				'buyer' => [\portability\ExportLib::ROLE_VALUE, NULL, 'client tel qu\'imprimé sur le document'],
				'remarks' => [\portability\ExportLib::ROLE_VALUE, NULL, 'remarques imprimées sur le document'],
			],
		];

	}

}
?>
