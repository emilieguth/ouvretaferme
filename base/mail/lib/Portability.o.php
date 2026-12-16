<?php
namespace mail;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'mail' => 'e-mails envoyés, pièces jointes, gabarits et suivi des adresses : le bac à sable n\'envoie rien',
		];

	}

}
?>
