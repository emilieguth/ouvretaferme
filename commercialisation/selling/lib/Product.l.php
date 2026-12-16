<?php
namespace selling;

/**
 * Ce que la fiche d'un produit de base/product montre de la vente, posé sur le produit pour ProductUi.
 */
class ProductLib {

	public static function loadDisplay(\structure\Structure $eStructure, \product\Product $eProduct, int $page = 0): void {

		BasketLib::fillCompositions($eProduct, page: $page);

		$eProduct['switchComposition'] = ItemLib::containsProductIngredient($eProduct);

		// La fiche d'un principal couvre la famille : grilles de toutes les lignes, articles et totaux
		// par l'axe productVariantOf.
		if($eProduct['variants'] > 0) {

			$eProduct['cGrid'] = GridLib::getByProducts(new \Collection([$eProduct])->mergeCollection($eProduct['cProductVariant']));

			if($eProduct['priceMode'] === \product\Product::SHARED) {
				$eProduct['cGrid'] = \product\VariantLib::applySharedGridDisplay($eProduct['cGrid']);
			}

			$eProduct['cItemSale'] = ItemLib::getSalesByProductVariantOf($eProduct);
			$eProduct['cItemPurchase'] = ItemLib::getPurchasesByProductVariantOf($eProduct);
			$eProduct['cItemYear'] = AnalyzeLib::getProductYear($eStructure, $eProduct, family: TRUE);

		} else {

			$eProduct['cGrid'] = GridLib::getByProduct($eProduct);
			$eProduct['cItemSale'] = ItemLib::getSalesByProduct($eProduct);
			$eProduct['cItemPurchase'] = ItemLib::getPurchasesByProduct($eProduct);
			$eProduct['cItemYear'] = AnalyzeLib::getProductYear($eStructure, $eProduct);

		}

	}

}
?>
