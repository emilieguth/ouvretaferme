<?php
namespace quotation;

class ProductObserverLib {

	public static function synchronizeDependencies(\product\Product $eProduct, array $properties): void {

		if(
			in_array('distribution', $properties) and
			$eProduct['distribution'] !== \product\Product::PRODUCTION
		) {
			QuotationLib::detachProduct($eProduct);
		}

	}

	public static function detachProduct(\product\Product $eProduct): void {
		QuotationLib::detachProduct($eProduct);
	}

}
?>
