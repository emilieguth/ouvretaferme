<?php
namespace amap;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module d'un package fermé
 * (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'amap' => 'contrats et distributions d\'une AMAP, qui est une autre structure',
		];

	}

}
?>
