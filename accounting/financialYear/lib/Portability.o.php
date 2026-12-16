<?php
namespace financialYear;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'financialYear\\Import' => 'imports de FEC : le fichier entier, et des règles qui mêlent des identifiants des deux bases',
		];

	}

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'financialYear\\Check' => [
				'signature' => [\portability\ExportLib::ROLE_VALUE, NULL, 'ce qu\'un point de clôture a vérifié, dont les identifiants sont ceux d\'écritures de la même base'],
			],
			'financialYear\\Pdf' => [
				'crc32' => [\portability\ExportLib::ROLE_VALUE, NULL, 'somme de contrôle'],
			],
		];

	}

}
?>
