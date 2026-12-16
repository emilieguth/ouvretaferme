<?php
namespace bank;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Le rôle des colonnes du package que leur modèle ne dit pas : le rôle, le module visé, la raison. */
	public static function getExportProperties(): array {

		return [
			'bank\\Cashflow' => [
				'remittance' => [\portability\ExportLib::ROLE_VALUE, NULL, 'lignes de libellé envoyées par la banque'],
			],
			'bank\\Import' => [
				'result' => [\portability\ExportLib::ROLE_VALUE, NULL, 'compte rendu d\'un import : références que la banque donne à ses mouvements, compteurs, et identifiants d\'imports de la même base'],
			],
		];

	}

}
?>
