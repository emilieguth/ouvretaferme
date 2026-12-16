<?php
namespace pass;

/**
 * Les statistiques de ventes comptent un abonnement une fois : chaque livraison livrée par sa vente `PASS`, jamais la
 * souscription, dont la vente et les lignes sortent de `AnalyzeLib::filterSaleStats()` et de `filterItemStats()`.
 * L'export des ventes et le stock suivent la même règle : la livraison y entre, la souscription non.
 *
 * Lancement : dev/test package=pass file=Stats
 */
class StatsTest extends PassFixtureTest {

	public function testSubscriptionCountedOnce(): void {

		$saleBefore = $this->getSaleTurnover();
		$itemBefore = $this->getItemTurnover();

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		// La souscription, livrée et facturée, ne compte pas
		$this->assertEquals($saleBefore, $this->getSaleTurnover());
		$this->assertEquals($itemBefore, $this->getItemTurnover());

		$eDelivery = $this->getDeliveries($ePass)->first();
		$this->assertTrue(DeliveryLib::done($eDelivery));

		$eSale = \selling\SaleLib::getById(DeliveryLib::getById($eDelivery['id'])['sale']['id']);

		// La livraison compte, au prix de sa part de la souscription
		$this->assertEquals(round($saleBefore + $eSale['priceExcludingVat'], 2), $this->getSaleTurnover());
		$this->assertEquals(round($itemBefore + $eSale['priceExcludingVat'], 2), $this->getItemTurnover());

	}

	public function testExportCountsDeliveryOnce(): void {

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		$eDelivery = $this->getDeliveries($ePass)->first();
		$this->assertTrue(DeliveryLib::done($eDelivery));

		$eSaleDelivery = \selling\SaleLib::getById(DeliveryLib::getById($eDelivery['id'])['sale']['id']);
		$eSaleSubscription = \selling\SaleLib::getById($ePass['sale']['id']);

		$year = (int)substr($eSaleDelivery['deliveredAt'], 0, 4);
		$documents = array_column(\selling\AnalyzeLib::getExportSales($this->eStructure, $year), 0);

		$this->assertTrue(in_array($eSaleDelivery['document'], $documents), 'la livraison est exportée');
		$this->assertTrue(in_array($this->getProduct()['id'], array_column(\selling\AnalyzeLib::getExportItems($this->eStructure, $year), 4)), 'avec ses lignes');

		$year = (int)substr($eSaleSubscription['deliveredAt'], 0, 4);
		$documents = array_column(\selling\AnalyzeLib::getExportSales($this->eStructure, $year), 0);

		$this->assertFalse(in_array($eSaleSubscription['document'], $documents), 'la souscription ne l\'est pas');

		$products = array_column(\selling\AnalyzeLib::getExportItems($this->eStructure, $year), 4);
		$this->assertFalse(in_array($eOffer['product']['id'], $products), 'ni sa ligne');

	}

	public function testStockWithoutSubscription(): void {

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		// La souscription est livrée du jour : sa ligne ne sort pas du stock
		$this->assertFalse(\selling\ItemLib::getForPastStock($this->eStructure)->offsetExists($eOffer['product']['id']), 'la souscription ne sort pas du stock');

		$date = $this->getDeliveries($ePass)->first()['date'];
		DeliveryLib::createSales($this->eStructure, $date);

		$days = (int)new \DateTimeImmutable(\Clock::date())->diff(new \DateTimeImmutable($date))->days + 1;
		$cItem = \selling\ItemLib::getForComingDays($this->eStructure, $days);

		$this->assertTrue($cItem->offsetExists($this->getProduct()['id']), 'la livraison est à livrer');
		$this->assertFalse($cItem->offsetExists($eOffer['product']['id']), 'la souscription ne l\'est pas');

	}

	protected function getSaleTurnover(): float {

		$mSale = new \selling\SaleModel();

		\selling\AnalyzeLib::filterSaleStats($this->eStructure, $mSale, defaultProfiles: TRUE);

		return round((float)$mSale
			->select(['turnover' => new \Sql('COALESCE(SUM(priceExcludingVat), 0)', 'float')])
			->get()['turnover'], 2);

	}

	protected function getItemTurnover(): float {

		$mItem = new \selling\ItemModel();

		\selling\AnalyzeLib::filterItemStats($this->eStructure, mItem: $mItem, defaultProfiles: TRUE);

		return round((float)$mItem
			->select(['turnover' => new \Sql('COALESCE(SUM(netPriceExcludingVat), 0)', 'float')])
			->get()['turnover'], 2);

	}

}
?>
