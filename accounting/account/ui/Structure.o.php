<?php
namespace account;

/**
 * Ce que le plan comptable apporte aux écrans de base/structure, qui ne nomment aucune de ses classes.
 */
class StructureObserverUi {

	/** Le libellé de la fonctionnalité que `StructureObserverLib::getFeatures()` déclare. */
	public static function getFeatureLabels(): array {

		return [
			'account-ancillary' => s("Activités annexes"),
		];

	}

}
?>
