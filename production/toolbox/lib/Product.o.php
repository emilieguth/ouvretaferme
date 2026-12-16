<?php
namespace toolbox;

class ProductObserverLib {

	public static function detachProduct(\product\Product $eProduct): void {

		$eStructure = \structure\StructureLib::getById($eProduct['structure']['id']);

		// Un produit se supprime depuis la base commune, et les espèces du plan de paniers vivent dans celle de la structure
		\structure\StructureLib::connectDatabase($eStructure);

		CompositionSpeciesLib::detachProduct($eStructure, $eProduct);

	}

}
?>
