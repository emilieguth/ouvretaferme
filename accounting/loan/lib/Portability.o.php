<?php
namespace loan;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'loan\\Reading' => [
				'values' => [\portability\ExportLib::ROLE_VALUE, NULL, 'ce qui a été lu d\'un tableau d\'emprunt, dont les identifiants sont ceux de lignes de la même base'],
			],
		];

	}

}
?>
