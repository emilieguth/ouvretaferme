<?php
namespace catalog;

class ProductObserverLib {

	public static function createVariant(\product\Product $eProductVariant): void {

		// Une variante née après coup rejoint les catalogues de sa famille, en vente ou non selon
		// la question posée à sa création. Les chemins qui ne la posent pas (import CSV,
		// duplication, activation des variantes) l'y font entrer éteinte : une mise en vente ne se
		// décide pas toute seule.
		$eProductVariant['offerStatus'] ??= Offer::INACTIVE;

		OfferLib::createByVariant($eProductVariant, $eProductVariant['offerStatus']);

	}

	public static function synchronizeDependencies(\product\Product $eProduct, array $properties): void {
		OfferLib::synchronizeByProduct($eProduct, $properties);
	}

	public static function isUsed(\product\Product $eProduct): bool {
		return OfferLib::existsByProduct($eProduct);
	}

	public static function unifyPrices(\product\Product $eProductPrincipal): void {
		OfferLib::synchronizeFamilyPrice($eProductPrincipal);
	}

}
?>
