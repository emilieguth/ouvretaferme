<?php
namespace invoicing;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'invoicing' => 'factures électroniques, rattachées sans vide possible à la connexion de la plateforme agréée, qui ne part pas',
		];

	}

}
?>
