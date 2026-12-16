<?php
namespace projection;

/**
 * Ce que le prévisionnel financier apporte aux écrans de base/structure, qui ne nomment aucune de ses classes.
 */
class StructureObserverUi {

	/** Le libellé de la fonctionnalité que `StructureObserverLib::getFeatures()` déclare. */
	public static function getFeatureLabels(): array {

		return [
			'projection-projection' => s("Prévisionnel financier"),
		];

	}

}
?>
