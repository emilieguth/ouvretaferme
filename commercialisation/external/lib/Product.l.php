<?php
namespace external;

class ProductLib {

	/**
	 * Une ligne ou une correspondance retenue cite le produit : il passe en supprimé au lieu de partir, pour
	 * que la ligne le lise désactivé et le nomme (R-13), et que la correspondance ne désigne pas une ligne
	 * absente. Elles vivent dans la base de la structure, que seule une structure dont la base porte déjà
	 * les tables du package a, et qui s'ouvre sans migrer : une suppression de produit n'a pas à en jouer.
	 */
	public static function isProductUsed(\product\Product $eProduct): bool {

		$eProduct->expects(['structure']);

		$bases = \structure\StructureLib::getDatabasesWithTable(Mapping::model()->getTable());

		if(isset($bases[$eProduct['structure']['id']]) === FALSE) {
			return FALSE;
		}

		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById($eProduct['structure']['id']), migrate: FALSE);

		return (
			Mapping::model()
				->whereProduct($eProduct)
				->exists() or
			Line::model()
				->whereProduct($eProduct)
				->exists()
		);

	}

}
?>
