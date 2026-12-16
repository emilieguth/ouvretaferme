<?php
namespace selling;

/**
 * Le lien entre un mouvement de stock et la vente qui l'a causé. Il vit ici et non sur product\Stock,
 * le stock se tenant sans module de vente dans la version publique.
 */
class StockSaleLib extends StockSaleCrud {

	public static function getByStocks(\Collection $cStock): \Collection {

		return StockSale::model()
			->select([
				'stock',
				'sale' => SaleElement::getSelection()
			])
			->whereStock('IN', $cStock)
			->getCollection(index: 'stock');

	}

	// Pose sur chaque mouvement de l'historique du stock la vente qui l'a causé, vide sans vente.
	public static function fillSales(\Collection $cStock): void {

		$cStockSale = self::getByStocks($cStock);

		foreach($cStock as $eStock) {
			$eStock['eSale'] = $cStockSale->offsetExists($eStock['id']) ? $cStockSale[$eStock['id']]['sale'] : new Sale();
		}

	}

	public static function deleteBySale(Sale $eSale): void {

		$cStockSale = StockSale::model()
			->select('id')
			->whereSale($eSale)
			->getCollection();

		foreach($cStockSale as $eStockSale) {
			self::delete($eStockSale);
		}

	}

	public static function deleteByProduct(\product\Product $eProduct): void {

		$mStock = new \product\StockModel()
			->select('id')
			->whereProduct($eProduct);

		$cStockSale = StockSale::model()
			->select('id')
			->whereStock('IN', $mStock->getSql())
			->getCollection();

		foreach($cStockSale as $eStockSale) {
			self::delete($eStockSale);
		}

	}

}
?>
