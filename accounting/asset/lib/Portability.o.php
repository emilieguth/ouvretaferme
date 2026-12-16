<?php
namespace asset;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'asset\\Asset' => [
				'economicDuration' => [\portability\ExportLib::ROLE_VALUE, NULL, 'durée en mois'],
				'fiscalDuration' => [\portability\ExportLib::ROLE_VALUE, NULL, 'durée en mois'],
			],
			'asset\\Import' => [
				'assets' => [\portability\ExportLib::ROLE_VALUE, NULL, 'nombre de fiches créées'],
			],
		];

	}

}
?>
