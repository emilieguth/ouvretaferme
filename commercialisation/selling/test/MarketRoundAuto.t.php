<?php
namespace selling;

/**
 * L'arrondi de caisse repart de la remise du vendeur : la part de la remise en euros qui vient de l'arrondi
 * (`Sale::discountRound`) se retire avant chaque recalcul, puis la vente s'arrondit de nouveau
 * (`SaleLib::recalculateRounded()`). Sans cela, un arrondi s'empilait sur le précédent : une vente arrondie de
 * 8,02 € à 8,00 €, dont l'article passait à 8,10 €, retombait à 8,00 € au second arrondi.
 *
 * Avec l'arrondi automatique (`Configuration::marketRoundAuto`), chaque article ajouté, modifié ou retiré sur la caisse
 * en ligne recalcule la vente entière, puis l'arrondit.
 *
 * Lancement : dev/test package=selling file=MarketRoundAuto
 */
class MarketRoundAutoTest extends MarketDeviceFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function testEachGestureRoundsTheWholeSale(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRoundAuto', TRUE);

		[$eSale, $itemMarket] = $this->createSaleOnline();

		$this->setPrice($eSale, $itemMarket, 12.37);
		$this->assertTotals([12.30, 0.07, 0.07], $eSale, 'un article à 12,37 €');

		$this->setPrice($eSale, $itemMarket, 12.40);
		$this->assertTotals([12.40, 0.0, 0.0], $eSale, 'l\'article passe à 12,40 € : l\'arrondi d\'avant se retire');

		$this->setPrice($eSale, $itemMarket, 12.45);
		$this->assertTotals([12.40, 0.05, 0.05], $eSale, 'l\'article passe à 12,45 €');

		$eSaleUpdate = SaleLib::getById($eSale['id']);
		$eSaleUpdate['discountValue'] = 1.0;
		SaleLib::update($eSaleUpdate, ['discountValue']);

		$this->assertTotals([11.40, 1.05, 0.05], $eSale, 'le vendeur pose 1 € de remise : la vente s\'arrondit par-dessus');
		$this->assertEquals(1.0, SaleLib::getById($eSale['id'])->getDiscountValueSeller(), 'la remise du vendeur reste la sienne');

		$this->setPrice($eSale, $itemMarket, 13.0);
		$this->assertTotals([12.0, 1.0, 0.0], $eSale, 'l\'article passe à 13 € : il ne reste que la remise du vendeur');

	}

	/** Un pourcentage seul, comme celui que pose le client choisi, garde l'arrondi à part, que le recalcul retire. */
	public function testAPercentAloneKeepsTheRoundApart(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRoundAuto', TRUE);

		[$eSale, $itemMarket] = $this->createSaleOnline();

		$this->setPrice($eSale, $itemMarket, 12.37);
		$this->assertTotals([12.30, 0.07, 0.07], $eSale, 'un article à 12,37 €');

		$eSaleUpdate = SaleLib::getById($eSale['id']);
		$eSaleUpdate['discountPercent'] = 10;
		SaleLib::update($eSaleUpdate, ['discountPercent']);

		$eSaleRead = SaleLib::getById($eSale['id']);

		$this->assertEquals(11.10, $eSaleRead['priceIncludingVat'], '12,37 € remisés de 10 % font 11,13 €, arrondis à 11,10 €');
		$this->assertEquals(0.0, $eSaleRead->getDiscountValueSeller(), 'l\'ancien arrondi ne devient pas une remise du vendeur');

	}

	public function testTheButtonDoesNotStackRounds(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', TRUE);

		[$eSale, $itemMarket] = $this->createSaleOnline();

		$this->setPrice($eSale, $itemMarket, 12.37);
		$this->assertTotals([12.37, 0.0, 0.0], $eSale, 'sans arrondi automatique, la vente garde son total');

		SaleLib::round(SaleLib::getById($eSale['id']), fillMethod: FALSE);
		$this->assertTotals([12.30, 0.07, 0.07], $eSale, 'le bouton arrondit');

		$this->setPrice($eSale, $itemMarket, 12.40);
		$this->assertTotals([12.33, 0.07, 0.07], $eSale, 'sans arrondi automatique, l\'arrondi d\'avant reste tant qu\'on ne rappuie pas');

		SaleLib::round(SaleLib::getById($eSale['id']), fillMethod: FALSE);
		$this->assertTotals([12.40, 0.0, 0.0], $eSale, 'le second arrondi repart de la remise du vendeur au lieu de s\'ajouter au premier');

	}

	/** Une vente en cours de la caisse en ligne et l'article du marché qu'elle vend. */
	private function createSaleOnline(): array {

		$eSaleMarket = $this->createMarket();

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']]);
		$this->assertEquals(200, $open['status'], json_encode($open['body']));

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));
		$this->assertTrue($fw->ok(), 'vente du décor refusée : '.json_encode($fw->get()));

		$itemMarket = Item::model()
			->select(['id'])
			->whereSale($eSaleMarket)
			->get()['id'];

		return [$eSale, $itemMarket];

	}

	/** Le geste de la caisse en ligne sur un article : une unité au prix `$unitPrice`. */
	private function setPrice(Sale $eSale, int $itemMarket, float $unitPrice): void {

		$fw = new \FailWatch();

		MarketLib::updateSaleItems(SaleLib::getById($eSale['id']), [
			'type' => [$itemMarket => 'parent'],
			'locked' => [$itemMarket => Item::PRICE],
			'number' => [$itemMarket => 1],
			'unitPrice' => [$itemMarket => $unitPrice],
			'unitPriceDiscount' => [$itemMarket => ''],
			'price' => [$itemMarket => ''],
			'packaging' => [$itemMarket => ''],
		]);

		$this->assertTrue($fw->ok(), (string)$fw);

	}

	/** Le total, la remise en euros et sa part d'arrondi, relus en base. */
	private function assertTotals(array $expected, Sale $eSale, string $message): void {

		$eSaleRead = Sale::model()
			->select(['priceIncludingVat', 'discountValue', 'discountRound'])
			->whereId($eSale)
			->get();

		$this->assertEquals($expected, [$eSaleRead['priceIncludingVat'], $eSaleRead['discountValue'], $eSaleRead['discountRound']], $message);

	}

}
