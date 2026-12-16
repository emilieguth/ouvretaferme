<?php
namespace amap;

/**
 * Ce que l'AMAP déclare au registre des fonctionnalités de base/structure.
 */
class StructureObserverUi {

	/** Le libellé de la fonctionnalité que `StructureObserverLib::getFeatures()` déclare. */
	public static function getFeatureLabels(): array {

		return [
			'amap-amap' => s("AMAP"),
		];

	}

}
?>
