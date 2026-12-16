<?php
namespace quotation;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'quotation' => 'mercuriale d\'un réseau : collectes, réponses et prix de ses adhérents',
		];

	}

}
?>
