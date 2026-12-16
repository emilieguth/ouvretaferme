<?php
namespace proof;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'proof\\File' => [
				'size' => [\portability\ExportLib::ROLE_VALUE, NULL, 'taille en octets'],
			],
			'proof\\Proof' => [
				'size' => [\portability\ExportLib::ROLE_VALUE, NULL, 'taille en octets'],
				'installments' => [\portability\ExportLib::ROLE_VALUE, NULL, 'échéances, dates et montants'],
				'vatByRate' => [\portability\ExportLib::ROLE_VALUE, NULL, 'TVA par taux'],
			],
		];

	}

}
?>
