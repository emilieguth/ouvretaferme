<?php
namespace selling;

/**
 * Les produits vendus (chantier paniers, lot L0c) : le critère « Vendus ces 15, 30, 60 jours » du
 * panneau d'ajout de produits. Une seule lecture, bornée par la plus grande fenêtre de SOLD_DAYS, rend
 * pour chaque produit le nombre de jours depuis sa dernière vente ; le js filtre sur la fenêtre choisie.
 *
 * Ce que ce fichier garde :
 *  - la fenêtre se lit sur la date de livraison de la ligne, jour même compris, de J − 59 à J : une
 *    vente livrée il y a 59 jours compte, une vente livrée il y a 60 jours ou demain ne compte pas ;
 *  - le nombre de jours est celui de la vente la plus récente ;
 *  - seules comptent les ventes confirmées à livrées : un brouillon n'est pas une vente ;
 *  - seules comptent les lignes vendues, pas les ingrédients d'une composition de panier ;
 *  - la lecture est bornée par la structure de la vente ouverte ;
 *  - la vente ouverte ne compte pas dans ses propres vendus (décidé le 2026-09-18).
 *
 * Les ventes sont montées par l'API, le geste réel, sur un produit et un panier que le décor du catalogue
 * pose dans la transaction de la méthode : aucune ligne ne les a encore livrés.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=ItemSold
 */
class ItemSoldTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function testWindow(): void {

		$eProduct = $this->getQuietProduct();

		$days = max(SellingSetting::SOLD_DAYS);

		$this->createSaleByApi($eProduct, $this->getDay(-$days), Sale::DELIVERED);
		$this->assertFalse($this->isSold($eProduct, $this->eStructure), 'Livré il y a '.$days.' jours : hors de la fenêtre');

		$this->createSaleByApi($eProduct, $this->getDay(1), Sale::CONFIRMED);
		$this->assertFalse($this->isSold($eProduct, $this->eStructure), 'Livré demain : pas encore vendu');

		$this->createSaleByApi($eProduct, $this->getDay(-($days - 1)), Sale::DELIVERED);
		$this->assertEquals($days - 1, $this->getSoldDays($eProduct, $this->eStructure), 'Livré il y a '.($days - 1).' jours : premier jour de la fenêtre');

		$this->createSaleByApi($eProduct, $this->getDay(-20), Sale::DELIVERED);
		$this->assertEquals(20, $this->getSoldDays($eProduct, $this->eStructure), 'La vente la plus récente l\'emporte');

	}

	public function testToday(): void {

		$eProduct = $this->getQuietProduct();

		$this->createSaleByApi($eProduct, \Clock::date(), Sale::CONFIRMED);
		$this->assertEquals(0, $this->getSoldDays($eProduct, $this->eStructure), 'Livré aujourd\'hui : dernier jour de la fenêtre');

	}

	public function testDraft(): void {

		$eProduct = $this->getQuietProduct();

		$this->createSaleByApi($eProduct, \Clock::date(), Sale::DRAFT);
		$this->assertFalse($this->isSold($eProduct, $this->eStructure), 'Un brouillon n\'est pas une vente');

	}

	public function testComposition(): void {

		$eProduct = $this->getQuietProduct();

		// Un panier n'est pas une denrée : ni espèce ni unité, c'est le contenant que ses compositions remplissent.
		$eProductComposition = $this->createProduct('Panier du décor', [
			'profile' => \product\Product::COMPOSITION,
			'plant' => NULL,
			'unit' => NULL,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProductComposition['id'],
			'deliveredAt' => $this->getFreeCompositionDay($eProductComposition),
			'productsList' => [$this->getItem($eProduct)]
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$this->assertFalse($this->isSold($eProduct, $this->eStructure), 'Un ingrédient de composition n\'est pas une vente');

	}

	public function testOtherStructure(): void {

		$eProduct = $this->getQuietProduct();

		$this->createSaleByApi($eProduct, \Clock::date(), Sale::DELIVERED);

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$eStructureOther = $this->getStructureForeign();

		$this->assertTrue($this->isSold($eProduct, $this->eStructure));
		$this->assertFalse($this->isSold($eProduct, $eStructureOther), 'Les ventes d\'une structure ne comptent pas pour une autre');

	}

	public function testOpenSale(): void {

		$eProduct = $this->getQuietProduct();

		$eSaleOpen = new Sale(['id' => $this->createSaleByApi($eProduct, \Clock::date(), Sale::CONFIRMED)]);

		$this->assertFalse($this->isSold($eProduct, $this->eStructure, $eSaleOpen), 'La vente ouverte ne compte pas dans ses propres vendus');

		$this->createSaleByApi($eProduct, \Clock::date(), Sale::CONFIRMED);
		$this->assertTrue($this->isSold($eProduct, $this->eStructure, $eSaleOpen), 'Une autre vente du même produit compte');

	}

	private function isSold(\product\Product $eProduct, \structure\Structure $eStructure, Sale $eSaleOpen = new Sale()): bool {
		return ($this->getSoldDays($eProduct, $eStructure, $eSaleOpen) !== NULL);
	}

	private function getSoldDays(\product\Product $eProduct, \structure\Structure $eStructure, Sale $eSaleOpen = new Sale()): ?int {

		$eProductCopy = new \product\Product(['id' => $eProduct['id']]);

		$eSale = new Sale([
			'structure' => $eStructure,
			'cProduct' => new \Collection([$eProductCopy['id'] => $eProductCopy])
		]);

		if($eSaleOpen->notEmpty()) {
			$eSale['id'] = $eSaleOpen['id'];
		}

		ItemLib::fillSold($eSale);

		return $eProductCopy['soldDays'];

	}

	/** Un produit vendable, posé par le cas : aucune ligne ne l'a encore livré. */
	private function getQuietProduct(): \product\Product {

		$eProduct = $this->createProduct('Produit sans vente du décor');

		$this->assertFalse($this->isSold($eProduct, $this->eStructure), 'Un produit qui vient d\'être posé n\'a aucune vente');

		return $eProduct;

	}

	private function getDay(int $days): string {
		return date('Y-m-d', strtotime(\Clock::date().' '.($days < 0 ? '- '.abs($days) : '+ '.$days).' days'));
	}

	/** Un jour de la fenêtre où ce panier n'est pas encore composé : hors fenêtre, la ligne serait écartée pour une autre raison. */
	private function getFreeCompositionDay(\product\Product $eProductComposition): string {

		$taken = Sale::model()
			->select(['deliveredAt'])
			->whereCompositionOf($eProductComposition)
			->whereDeliveredAt('BETWEEN', new \Sql(Sale::model()->format($this->getDay(-(min(SellingSetting::SOLD_DAYS) - 1))).' AND '.Sale::model()->format(\Clock::date())))
			->getColumn('deliveredAt');

		$days = array_values(array_diff(array_map(fn(int $day) => $this->getDay(-$day), range(0, min(SellingSetting::SOLD_DAYS) - 1)), $taken));

		$this->assertTrue($days !== [], 'Le panier doit avoir un jour libre dans la fenêtre');

		return $days[0];

	}

	private function createSaleByApi(\product\Product $eProduct, string $deliveredAt, string $preparationStatus): int {

		$eCustomer = $this->getCustomer();

		$response = $this->callApi('POST', 'sale', body: [
			'customer' => $eCustomer['id'],
			'deliveredAt' => $deliveredAt,
			'shipping' => NULL,
			'preparationStatus' => $preparationStatus,
			'productsList' => [$this->getItem($eProduct)]
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		return $response['body']['id'];

	}

	private function getItem(\product\Product $eProduct): array {

		return [
			'product' => $eProduct['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'number' => 1,
			'price' => NULL,
			'vatRate' => 5.5
		];

	}

}
?>
