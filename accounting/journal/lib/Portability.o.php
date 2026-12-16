<?php
namespace journal;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'journal\\Operation' => [
				'number' => [\portability\ExportLib::ROLE_VALUE, NULL, 'numéro d\'écriture'],
			],
			'journal\\Pattern' => [
				'used' => [\portability\ExportLib::ROLE_VALUE, NULL, 'nombre d\'emplois'],
			],
		];

	}

}
?>
