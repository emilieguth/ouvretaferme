<?php
namespace selling;

/**
 * La duplication d'une vente propose, pour une ligne tirée d'un produit, le taux que porte le produit au moment de la
 * duplication, et non celui de la vente copiée (`ItemLib::getBySaleForDuplicate()`).
 *
 * Constaté en production le 2026-11-14 : un produit passé à 0 % est resté à 5,5 % sur une suite de marchés dupliqués
 * chacun du précédent, le taux du premier se recopiant de marché en marché.
 *
 * Lancement : dev/test package=selling file=SaleDuplicateVatRate
 */
class SaleDuplicateVatRateTest extends MarketDeviceFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function testItemTakesTheCurrentRateOfItsProduct(): void {

		$eSaleMarket = $this->createMarket();
		$eProduct = $this->getProduct();

		$this->assertTrue($eSaleMarket['structure']->conf()['hasVat'], 'la structure du décor est redevable de la TVA');

		$this->setProductVat($eProduct, 2);
		$this->setItemVatRate($eSaleMarket, 5.5);

		// Le taux du produit change après le marché
		$this->setProductVat($eProduct, 0);

		$cItem = ItemLib::getBySaleForDuplicate(SaleLib::getById($eSaleMarket['id']));

		$this->assertEquals(1, $cItem->count(), 'le marché porte la ligne du produit');
		$this->assertEquals(0.0, $cItem->first()['vatRate'], 'la ligne prend le taux du produit, pas celui du marché copié');

	}

	public function testItemOfAProductWithAnUnknownRateIsRefused(): void {

		$eSaleMarket = $this->createMarket();
		$eProduct = $this->getProduct();

		$this->setProductVat($eProduct, \product\ProductSetting::VAT_UNKNOWN);

		$eSale = SaleLib::getById($eSaleMarket['id']);
		$eSale['cItem'] = ItemLib::getBySaleForDuplicate($eSale);

		$eItem = $eSale['cItem']->first();
		$this->assertEquals(NULL, $eItem['vatRate'], 'un taux inconnu ne se remplace pas par celui du marché copié');

		// Ce que le panneau poste pour cette ligne, son taux caché vide comme le formulaire le rend
		$id = $eItem['id'];

		$fw = new \FailWatch();

		SaleLib::buildDuplicate($eSale, [
			'deliveredAt' => $eSale['deliveredAt'],
			'preparationStatus' => $eSale['preparationStatus'],
			'source' => 'sale-direct',
			'productsList' => '1',
			'product' => [$id => $eProduct['id']],
			'name' => [$id => $eItem['name']],
			'unit' => [$id => $eItem['unit']->empty() ? '' : $eItem['unit']['id']],
			'organic' => [$id => $eItem['organic']],
			'qualities' => [$id => $eItem['qualities']],
			'locked' => [$id => $eItem['locked']],
			'packaging' => [$id => ''],
			'vatRate' => [$id => ''],
			'number' => [$id => 1],
			'unitPrice' => [$id => 3.0],
			'unitPriceDiscount' => [$id => ''],
			'price' => [$id => ''],
		]);

		$this->assertTrue($fw->has('Item::vatRate.vat'), 'la ligne au taux inconnu est refusée : '.(string)$fw);

	}

	private function setProductVat(\product\Product $eProduct, int $vat): void {

		// Sans build() : le test pose le taux du produit, dont il éprouve la lecture, pas sa saisie
		\product\Product::model()->update($eProduct, ['vat' => $vat]);

	}

	private function setItemVatRate(Sale $eSaleMarket, float $vatRate): void {

		// Sans build() : la ligne du marché garde le taux que le produit portait à sa création
		Item::model()
			->whereSale($eSaleMarket)
			->update(['vatRate' => $vatRate]);

	}

}
?>
