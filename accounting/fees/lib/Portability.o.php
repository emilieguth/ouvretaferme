<?php
namespace fees;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'fees\\History' => [
				'snapshot' => [\portability\ExportLib::ROLE_EMPTY, NULL, 'photo du dépôt, qui cite les identifiants des tiers de la structure en production'],
			],
		];

	}

}
?>
