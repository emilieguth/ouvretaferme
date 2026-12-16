<?php
namespace financialYear;

/**
 * Ce que l'exercice comptable apporte aux écrans de base/structure, qui ne nomment aucune de ses classes.
 */
class StructureObserverUi {

	/** Le libellé des fonctionnalités que `StructureObserverLib::getFeatures()` déclare. */
	public static function getFeatureLabels(): array {

		return [
			'financialYear-taxReturn' => s("Liasse fiscale"),
			'financialYear-accrual' => s("Comptabilité d'engagement"),
		];

	}

}
?>
