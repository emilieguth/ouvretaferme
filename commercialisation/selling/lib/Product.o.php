<?php
namespace selling;

class ProductObserverLib {

	// En prix de famille, les prix personnalisés valent pour toute la famille : la ligne qui vient de
	// naître reçoit les grilles de ses sœurs.
	public static function createVariant(\product\Product $eProductVariant): void {

		if($eProductVariant['priceModePrincipal'] === \product\Product::SHARED) {
			GridLib::extendToProduct($eProductVariant);
		}

	}

	public static function detachProduct(\product\Product $eProduct): void {
		GridLib::detachProduct($eProduct);
	}

	public static function isUsed(\product\Product $eProduct): bool {

		return (
			Item::model()
				->whereProduct($eProduct)
				->exists() or
			// L'axe d'agrégation compte autant que la ligne vendue : une variante supprimée en douceur
			// laisse des articles qui désignent son principal.
			Item::model()
				->whereProductVariantOf($eProduct)
				->exists() or
			// Une composition pointe son produit composé sans le vendre : effacé, il laisserait des compositions qui
			// désignent un produit absent, que l'écran de composition lirait sans ses colonnes (retour du 2026-12-07)
			Sale::model()
				->whereCompositionOf($eProduct)
				->exists()
		);

	}

	public static function unifyPrices(\product\Product $eProductPrincipal, \Collection $cGridRetained): void {

		foreach($cGridRetained as $eGridRetained) {
			GridLib::synchronizeFamily($eGridRetained);
		}

	}

}
?>
