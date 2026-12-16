<?php
namespace selling;

/**
 * Un avoir de caisse ne rend jamais plus que sa vente (chantier caisse, lot G2a) : par article, la quantité que rendent
 * tous les avoirs de la vente ne dépasse pas la quantité vendue, une ligne ne rend pas plus cher que la vente, et le
 * montant des avoirs ne dépasse pas ce que la vente a été payée (lot G2f), chaque avoir reprenant sa remise au
 * prorata. La règle se juge à la création de l'avoir, à chaque écriture de ses lignes, par la caisse en ligne comme
 * par l'API, et à « Vente payée ».
 *
 * Le décor reprend le glaçon du 2026-11-19 : une vente de 9 articles à 2,45 €, réglée en cagnotte.
 *
 * Lancement : dev/test package=selling file=MarketCreditNoteBound
 */
class MarketCreditNoteBoundTest extends MarketDeviceFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	private function openMarket(): Sale {

		$eSaleMarket = $this->createMarket();

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']]);

		$this->assertEquals(200, $open['status'], json_encode($open['body']));

		return SaleLib::getById($eSaleMarket['id']);

	}

	private function getItemMarket(Sale $eSaleMarket): Item {

		return Item::model()
			->select(['id'])
			->whereSale($eSaleMarket)
			->get();

	}

	private function createCustomerWallet(float $balance): Customer {

		$eCustomer = $this->createCustomerIndividual();
		$eCustomer['structure'] = $this->eStructure;

		\payment\WalletLib::enable($eCustomer, $balance);

		return CustomerLib::getById($eCustomer['id']);

	}

	private function getBalance(Customer $eCustomer): ?float {
		return Customer::model()->whereId($eCustomer['id'])->getValue('wallet');
	}

	/**
	 * Une vente de la caisse en ligne à `$eCustomer`, de 9 articles à 2,45 €, réglée `$wallet` en cagnotte et le reste
	 * en espèces, puis payée comme le bouton « Vente payée ».
	 */
	private function createSalePaid(Sale $eSaleMarket, Customer $eCustomer, float $wallet, bool $round = FALSE, int $discountPercent = 0, float $number = 9.0, float $unitPrice = 2.45, string $locked = Item::PRICE, ?float $price = NULL, float $discountValue = 0.0): Sale {

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $eSale['id'],
			'parent' => $this->getItemMarket($eSaleMarket)['id'],
			'locked' => $locked,
			'number' => ($locked === Item::NUMBER) ? NULL : $number,
			'unitPrice' => $unitPrice,
			'unitPriceInitial' => NULL,
			'price' => $price,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		SaleLib::updateCustomer(SaleLib::getById($eSale['id']), $eCustomer);

		$eSale = SaleLib::getById($eSale['id']);

		foreach(\payment\PaymentTransactionLib::getAll($eSale) as $ePayment) {
			\payment\PaymentMarketLib::deleteMethod($eSale, $ePayment);
		}

		if($discountPercent > 0 or $discountValue > 0.0) {

			$eSaleDiscount = SaleLib::getById($eSale['id']);
			$eSaleDiscount['discountPercent'] = $discountPercent;
			$eSaleDiscount['discountValue'] = $discountValue;

			SaleLib::update($eSaleDiscount, ['discountPercent', 'discountValue']);

		}

		// Le bouton « Arrondir » de la caisse, qui pose l'écart en remise en euros
		if($round) {
			SaleLib::round(SaleLib::getById($eSale['id']), fillMethod: FALSE);
		}

		// Hors build() : le décor pose la part de la cagnotte au montant fixé par le cas, que la caisse en ligne n'écrit
		// qu'en complétant ce qui reste dû ou en reprenant le montant d'un autre règlement
		if($wallet > 0.0) {
			\payment\PaymentTransactionLib::createForTransaction($eSale, new \payment\Payment([
				'method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::WALLET),
				'amountIncludingVat' => $wallet,
				'status' => \payment\Payment::NOT_PAID,
			]));
		}

		if($round or $wallet < SaleLib::getById($eSale['id'])['priceIncludingVat']) {
			\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSale['id']), \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));
		}

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']));

		$this->assertTrue($fw->ok(), 'la vente est payée : '.$fw);

		return SaleLib::getById($eSale['id']);

	}

	/** L'avoir du bureau par le panneau « Créer un avoir », qui rend `$number` articles à `$unitPrice`. */
	private function createCreditNote(Sale $eSaleMarket, Sale $eSale, float $number, float $unitPrice = 2.45, string $locked = Item::PRICE, ?float $price = NULL): Sale {

		$properties = [
			'parent' => $this->getItemMarket($eSaleMarket)['id'],
			'product' => $this->getProduct()['id'],
			'nature' => Item::GOOD,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => $this->getProduct()['name'],
			'packaging' => '',
			'locked' => $locked,
			'unit' => '',
			'unitPrice' => $unitPrice,
			'unitPriceDiscount' => '',
			'number' => ($locked === Item::NUMBER) ? '' : $number,
			'price' => $price ?? '',
			'vatRate' => \product\ProductSetting::getVatRate($this->eStructure, $this->getVat()),
		];

		$input = ['deliveredAt' => \Clock::date()];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		$eSaleCreditNote = SaleLib::buildCreditNote(SaleLib::getById($eSale['id']), $input);

		SaleLib::creditNote($eSaleCreditNote);

		return $eSaleCreditNote->exists() ? SaleLib::getById($eSaleCreditNote['id']) : new Sale();

	}

	/** Ce que la caisse en ligne poste pour l'article du marché sur la vente en cours `$eSale`. */
	private function updateSaleItem(Sale $eSaleMarket, Sale $eSale, float $number, float $unitPrice = 2.45): void {

		$itemMarket = $this->getItemMarket($eSaleMarket)['id'];

		MarketLib::updateSaleItems(SaleLib::getById($eSale['id']), [
			'type' => [$itemMarket => 'parent'],
			'locked' => [$itemMarket => Item::PRICE],
			'number' => [$itemMarket => $number],
			'unitPrice' => [$itemMarket => $unitPrice],
			'unitPriceDiscount' => [$itemMarket => ''],
			'price' => [$itemMarket => ''],
			'packaging' => [$itemMarket => ''],
		]);

	}

	/** La quantité que portent les lignes de `$eSale`. */
	private function getNumber(Sale $eSale): float {

		return (float)Item::model()
			->whereSale($eSale)
			->getValue(new \Sql('SUM(number)', 'float'));

	}

	private function countCreditNotes(Sale $eSale): int {

		return Sale::model()
			->whereDuplicateOf($eSale)
			->count();

	}

	/** Le geste du glaçon : 20 articles rendus sur une vente de 9 ne font pas d'avoir. */
	public function testCreditNoteBeyondTheSaleIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 22.05);

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 20.0);

		$this->assertTrue($fw->has('Item::creditNoteNumber'), 'l\'avoir de 20 est refusé : '.$fw);
		$this->assertTrue($eSaleCreditNote->empty(), 'aucun avoir n\'est créé');
		$this->assertEquals(0, $this->countCreditNotes($eSale));
		$this->assertEquals(7.95, $this->getBalance($eCustomer), 'la cagnotte ne reçoit rien');

	}

	/** Un avoir à la quantité juste se crée et se paie, et la cagnotte retrouve ce qu'elle a payé, sans plus. */
	public function testCreditNoteOfTheWholeSalePasses(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 22.05);

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 9.0);

		$this->assertTrue($fw->ok(), 'l\'avoir de 9 est créé : '.$fw);
		$this->assertEquals(-22.05, $eSaleCreditNote['priceIncludingVat']);

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->ok(), 'l\'avoir est payé : '.$fw);
		$this->assertEquals(Sale::DELIVERED, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus']);
		$this->assertEquals(30.0, $this->getBalance($eCustomer), 'la cagnotte retrouve les 22,05 € qu\'elle a payés');

	}

	/**
	 * La cagnotte ne rend jamais plus que ce qu'elle a payé, et le reste de l'avoir ne passe pas en espèces au-delà de
	 * la vente : sur une vente réglée 10 € en cagnotte et 12,05 € en espèces, l'avoir de 20 est refusé, celui de 9 rend
	 * 10 € à la cagnotte et 12,05 € en espèces.
	 */
	public function testWalletGivesBackWhatItPaid(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 10.0);

		$fw = new \FailWatch();

		$this->createCreditNote($eSaleMarket, $eSale, 20.0);

		$this->assertTrue($fw->has('Item::creditNoteNumber'), 'l\'avoir de 20 est refusé : '.$fw);
		$this->assertEquals(20.0, $this->getBalance($eCustomer));

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 9.0);

		// Le vendeur règle en espèces ce que la cagnotte ne rend pas
		\payment\PaymentMarketLib::fillMethod($eSaleCreditNote, \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->ok(), 'l\'avoir de 9 est payé : '.$fw);

		$payments = \payment\PaymentTransactionLib::getAll(SaleLib::getById($eSaleCreditNote['id']))
			->makeArray(fn(\payment\Payment $ePayment) => [$ePayment['method']['fqn'], $ePayment['amountIncludingVat']]);

		sort($payments);

		$this->assertEquals([[\payment\MethodLib::CASH, -12.05], [\payment\MethodLib::WALLET, -10.0]], $payments);
		$this->assertEquals(30.0, $this->getBalance($eCustomer));

	}

	/**
	 * Deux avoirs de 5 sur une vente de 9 : le premier vidé laisse en créer un second (S5), et le premier ne reprend
	 * ensuite que ce que le second laisse, par la caisse en ligne comme par l'API.
	 */
	public function testTwoCreditNotesBeyondTheSale(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 22.05);

		$fw = new \FailWatch();

		$eSaleFirst = $this->createCreditNote($eSaleMarket, $eSale, 5.0);

		ItemLib::delete(ItemLib::getBySale($eSaleFirst)->first());

		$eSaleSecond = $this->createCreditNote($eSaleMarket, $eSale, 5.0);

		$this->assertTrue($fw->ok(), 'le second avoir de 5 est créé : '.$fw);
		$this->assertEquals(-5.0, $this->getNumber($eSaleSecond));

		$this->updateSaleItem($eSaleMarket, $eSaleFirst, -5.0);

		$this->assertTrue($fw->has('Item::creditNoteNumber'), 'la caisse ne rend pas 5 de plus : '.$fw);
		$this->assertEquals(0.0, $this->getNumber($eSaleFirst));

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $eSaleFirst['id'],
			'parent' => $this->getItemMarket($eSaleMarket)['id'],
			'locked' => Item::PRICE,
			'number' => -5,
			'unitPrice' => 2.45,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals('Item::creditNoteNumber', $create['body'][0]['code'] ?? NULL, 'l\'API ne rend pas 5 de plus : '.json_encode($create['body']));
		$this->assertEquals(0.0, $this->getNumber($eSaleFirst));

		$fw = new \FailWatch();

		$this->updateSaleItem($eSaleMarket, $eSaleFirst, -4.0);

		$this->assertTrue($fw->ok(), 'les 4 qui restent se rendent : '.$fw);
		$this->assertEquals(-4.0, $this->getNumber($eSaleFirst));

	}

	/**
	 * Une vente de 8 à 2,50 € remisée de 2 € est payée 18 € : son avoir complet rend 18 €, la remise portant au
	 * prorata de ce qu'il rend, et se paie.
	 */
	public function testCreditNoteOfASaleDiscountedInEuros(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 0.0, number: 8.0, unitPrice: 2.5, discountValue: 2.0);

		$this->assertEquals(18.0, $eSale['priceIncludingVat']);

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 8.0, 2.5);

		$this->assertTrue($fw->ok(), 'l\'avoir de 8 est créé : '.$fw);
		$this->assertEquals(-18.0, $eSaleCreditNote['priceIncludingVat']);
		$this->assertEquals(-20.0, $eSaleCreditNote['priceInitial'], 'l\'avoir montre ce qu\'il rend avant la remise');
		$this->assertTrue(SaleLib::getById($eSaleCreditNote['id'])->hasCreditNoteDiscount(), 'l\'avoir affiche la remise qu\'il reprend');
		$this->assertEquals(-2.0, SaleLib::getById($eSaleCreditNote['id'])->getDiscountPercentValue(), 'la remise affichée tombe sur le total');
		$this->assertFalse(SaleLib::getById($eSale['id'])->hasCreditNoteDiscount(), 'la vente affiche sa propre remise en euros');

		\payment\PaymentMarketLib::fillMethod($eSaleCreditNote, \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->ok(), 'l\'avoir est payé : '.$fw);
		$this->assertEquals(Sale::DELIVERED, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus']);

	}

	/**
	 * Une remise en pourcentage plus forte que celle de la vente, posée sur son avoir, l'emporte : l'avoir rend moins.
	 */
	public function testCreditNoteDiscountAboveTheSaleApplies(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 0.0, number: 8.0, unitPrice: 2.5, discountValue: 2.0);

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 8.0, 2.5);

		$eSaleCreditNote['discountPercent'] = 50;

		SaleLib::update($eSaleCreditNote, ['discountPercent']);

		$this->assertEquals(-10.0, SaleLib::getById($eSaleCreditNote['id'])['priceIncludingVat']);
		$this->assertFalse(SaleLib::getById($eSaleCreditNote['id'])->hasCreditNoteDiscount(), 'la remise de l\'avoir est la sienne, affichée en pourcentage');

	}

	/**
	 * Deux avoirs partiels de la même vente remisée de 2 € sur 20 €, 3 puis 5 articles, rendent 6,75 € et 11,25 € : à
	 * eux deux, les 18 € payés, et chacun se paie.
	 */
	public function testTwoPartialCreditNotesOfASaleDiscountedInEuros(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 0.0, number: 8.0, unitPrice: 2.5, discountValue: 2.0);

		$fw = new \FailWatch();

		$eSaleFirst = $this->createCreditNote($eSaleMarket, $eSale, 3.0, 2.5);

		$this->assertEquals(-6.75, $eSaleFirst['priceIncludingVat']);

		// Une vente de caisse ne prend qu'un avoir de total négatif : le premier, vidé, laisse passer le second
		ItemLib::delete(ItemLib::getBySale($eSaleFirst)->first());

		$eSaleSecond = $this->createCreditNote($eSaleMarket, $eSale, 5.0, 2.5);

		$this->assertTrue($fw->ok(), 'le second avoir est créé : '.$fw);
		$this->assertEquals(-11.25, $eSaleSecond['priceIncludingVat']);

		\payment\PaymentMarketLib::fillMethod($eSaleSecond, \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));
		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleSecond['id']));

		$this->updateSaleItem($eSaleMarket, $eSaleFirst, -3.0, 2.5);

		$this->assertEquals(-6.75, SaleLib::getById($eSaleFirst['id'])['priceIncludingVat'], 'la caisse reprend la remise au prorata');

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleFirst['id']), \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));
		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleFirst['id']));

		$this->assertTrue($fw->ok(), 'les deux avoirs sont payés : '.$fw);
		$this->assertEquals(Sale::DELIVERED, SaleLib::getById($eSaleFirst['id'])['preparationStatus']);
		$this->assertEquals(Sale::DELIVERED, SaleLib::getById($eSaleSecond['id'])['preparationStatus']);

	}

	/**
	 * L'échange du lot G2h : l'avoir de toute la vente de 8 à 2,50 €, remisée de `$discountPercent` % ou de
	 * `$discountValue` € et payée 18 €, puis un article neuf du marché à `$unitPrice` vendu sur cet avoir par la caisse.
	 */
	private function createExchange(float $unitPrice, int $discountPercent = 0, float $discountValue = 0.0): Sale {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 0.0, discountPercent: $discountPercent, number: 8.0, unitPrice: 2.5, discountValue: $discountValue);

		$this->assertEquals(18.0, $eSale['priceIncludingVat']);

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 8.0, 2.5);

		$this->assertEquals(-18.0, $eSaleCreditNote['priceIncludingVat'], 'l\'avoir sans article neuf rend ce que la vente a été payée');

		$itemMarket = $this->createItem($eSaleMarket, $this->getProductOther(), 1.0, $unitPrice)->first()['id'];

		$fw = new \FailWatch();

		MarketLib::updateSaleItems(SaleLib::getById($eSaleCreditNote['id']), [
			'type' => [$itemMarket => 'parent'],
			'locked' => [$itemMarket => Item::PRICE],
			'number' => [$itemMarket => 1.0],
			'unitPrice' => [$itemMarket => $unitPrice],
			'unitPriceDiscount' => [$itemMarket => ''],
			'price' => [$itemMarket => ''],
			'packaging' => [$itemMarket => ''],
		]);

		$this->assertTrue($fw->ok(), 'l\'article neuf est vendu sur l\'avoir : '.$fw);

		return SaleLib::getById($eSaleCreditNote['id']);

	}

	/**
	 * Sur une vente payée 18 € (20 € remisés de 2 €), échanger tout contre un article neuf à 19 € fait payer 1,00 € :
	 * la remise de la vente va aux articles rendus, jamais à l'article neuf.
	 */
	public function testExchangeSellsTheNewArticleAtItsPrice(): void {

		$eSaleExchange = $this->createExchange(19.0, discountValue: 2.0);

		$this->assertEquals(1.0, $eSaleExchange['priceIncludingVat']);

		$fw = new \FailWatch();

		\payment\PaymentMarketLib::fillMethod($eSaleExchange, \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));
		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleExchange['id']));

		$this->assertTrue($fw->ok(), 'l\'échange est payé : '.$fw);
		$this->assertEquals(Sale::DELIVERED, SaleLib::getById($eSaleExchange['id'])['preparationStatus']);

	}

	/**
	 * Le même échange contre un article à 21 € fait payer 3,00 €, le total de l'échange passant au-dessus de zéro. Une
	 * remise en euros posée sur l'échange ne s'écrit pas : l'avoir ne porte que celle de sa vente.
	 */
	public function testExchangeAboveTheSaleSellsTheNewArticleAtItsPrice(): void {

		$eSaleExchange = $this->createExchange(21.0, discountValue: 2.0);

		$this->assertEquals(3.0, $eSaleExchange['priceIncludingVat']);

		$eSaleExchange['discountValue'] = 1.0;

		SaleLib::update($eSaleExchange, ['discountValue']);

		$this->assertEquals(0.0, SaleLib::getById($eSaleExchange['id'])['discountValue']);
		$this->assertEquals(3.0, SaleLib::getById($eSaleExchange['id'])['priceIncludingVat']);

	}

	/**
	 * Une remise de 20 % posée sur l'échange à 19 € porte sur l'article neuf, et sur les articles rendus au-delà des 10 %
	 * de leur vente : le client se voit rendre 0,80 € (-16,00 + 15,20) au lieu de payer 1,00 €.
	 */
	public function testExchangeDiscountAppliesToTheNewArticle(): void {

		$eSaleExchange = $this->createExchange(19.0, discountValue: 2.0);

		$eSaleExchange['discountPercent'] = 20;

		SaleLib::update($eSaleExchange, ['discountPercent']);

		$this->assertEquals(-0.8, SaleLib::getById($eSaleExchange['id'])['priceIncludingVat']);

		// Une remise plus faible que celle de la vente ne change pas ce que rendent les articles rendus
		$eSaleExchange['discountPercent'] = 5;

		SaleLib::update($eSaleExchange, ['discountPercent']);

		$this->assertEquals(0.05, SaleLib::getById($eSaleExchange['id'])['priceIncludingVat']);

	}

	/** Une vente remisée de 10 % en pourcentage seul : l'article neuf de l'échange ne prend pas non plus ces 10 %. */
	public function testExchangeOfASaleDiscountedInPercentSellsTheNewArticleAtItsPrice(): void {

		$eSaleExchange = $this->createExchange(19.0, discountPercent: 10);

		$this->assertEquals(1.0, $eSaleExchange['priceIncludingVat']);

	}

	/**
	 * « Dupliquer » une vente de caisse remisée en fait une vente qui porte aussi `duplicateOf` sans rien rendre : sa
	 * remise porte sur tous ses articles, comme sur la vente copiée.
	 */
	public function testDuplicateOfADiscountedSaleKeepsItsDiscount(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 0.0, discountPercent: 10, number: 8.0, unitPrice: 2.5);

		$properties = [
			'parent' => $this->getItemMarket($eSaleMarket)['id'],
			'product' => $this->getProduct()['id'],
			'nature' => Item::GOOD,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => $this->getProduct()['name'],
			'packaging' => '',
			'locked' => Item::PRICE,
			'unit' => '',
			'unitPrice' => 2.5,
			'unitPriceDiscount' => '',
			'number' => 8.0,
			'price' => '',
			'vatRate' => \product\ProductSetting::getVatRate($this->eStructure, $this->getVat()),
		];

		$input = ['deliveredAt' => \Clock::date(), 'source' => 'sale-direct'];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();

		$eSaleDuplicate = SaleLib::buildDuplicate(SaleLib::getById($eSale['id']), $input);

		SaleLib::duplicate($eSaleDuplicate);

		$this->assertTrue($fw->ok(), 'la vente est dupliquée : '.$fw);
		$this->assertTrue($eSaleDuplicate['duplicateOf']->is($eSale));
		$this->assertEquals(18.0, SaleLib::getById($eSaleDuplicate['id'])['priceIncludingVat']);

	}

	/**
	 * Sur la vente de 20 € remisée de 2 €, un avoir porté à 20 € ne se paie pas : la borne est le montant payé, 18 €.
	 */
	public function testCreditNoteBeyondThePaidAmountIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 0.0, number: 8.0, unitPrice: 2.5, discountValue: 2.0);

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 8.0, 2.5);

		// Hors Lib : le total de l'avoir passe aux 20 € des lignes avant la remise, ce qu'aucun geste n'écrit plus
		Sale::model()->update($eSaleCreditNote, ['priceIncludingVat' => -20.0, 'priceExcludingVat' => -18.96]);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleCreditNote['id']), \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->has('Sale::creditNoteTotal'), 'l\'avoir de 20 € ne se paie pas : '.$fw);
		$this->assertEquals(Sale::DRAFT, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus']);

	}

	/** Une ligne d'avoir ne rend pas un article plus cher que la vente ne l'a vendu. */
	public function testUnitPriceAboveTheSaleIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 22.05);

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 1.0, 49.0);

		$this->assertTrue($fw->has('Item::creditNoteUnitPrice'), 'l\'article à 49 € est refusé : '.$fw);
		$this->assertTrue($eSaleCreditNote->empty());

	}

	/**
	 * Une ligne au montant de 4,99 € à 1 000 € rend une quantité qui s'arrête à 0 au centième : elle rend pourtant de
	 * l'argent, à un prix que la vente n'a pas pratiqué.
	 */
	public function testLineSoldByPriceRoundedToZeroIsJudged(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 22.05);

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 0.0, 1000.0, Item::NUMBER, 4.99);

		$this->assertTrue($fw->has('Item::creditNoteUnitPrice'), 'la ligne à 1 000 € est refusée : '.$fw);
		$this->assertTrue($eSaleCreditNote->empty());

	}

	/**
	 * « Vente payée » rejuge les lignes et le total sous le verrou de l'origine : un avoir écrit hors des gestes qui le
	 * jugent ne se paie pas au-delà de sa vente.
	 */
	public function testPaidJudgesTheCreditNote(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 22.05);

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 9.0);

		// Hors Lib : la ligne passe à 20 sans geste qui la juge, et les espèces suivent le total
		Item::model()
			->whereSale($eSaleCreditNote)
			->update(['number' => -20.0, 'price' => -49.0]);

		SaleLib::recalculate(SaleLib::getById($eSaleCreditNote['id']), TRUE);
		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleCreditNote['id']), \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->has('Item::creditNoteNumber'), 'l\'avoir de 20 ne se paie pas : '.$fw);
		$this->assertEquals(Sale::DRAFT, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus']);

		// Hors Lib : la ligne revient à 9, et le total de l'avoir passe à 30 € comme une remise négative le ferait
		Item::model()
			->whereSale($eSaleCreditNote)
			->update(['number' => -9.0, 'price' => -22.05]);

		Sale::model()->update($eSaleCreditNote, ['priceIncludingVat' => -30.0]);

		\payment\PaymentMarketLib::fillMethod(SaleLib::getById($eSaleCreditNote['id']), \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->has('Sale::creditNoteTotal'), 'l\'avoir de 30 € ne se paie pas : '.$fw);
		$this->assertEquals(Sale::DRAFT, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus']);
		$this->assertEquals(7.95, $this->getBalance($eCustomer), 'la cagnotte ne reçoit rien');

	}

	/**
	 * Une vente arrondie de 22,05 € à 22,00 € porte l'écart en remise : son avoir complet rend les 22,00 € payés, et
	 * se paie.
	 */
	public function testCreditNoteOfARoundedSalePasses(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 10.0, round: TRUE);

		$this->assertEquals(22.0, $eSale['priceIncludingVat']);

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 9.0);

		$this->assertEquals(-22.0, $eSaleCreditNote['priceIncludingVat']);

		\payment\PaymentMarketLib::fillMethod($eSaleCreditNote, \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->ok(), 'l\'avoir de la vente arrondie est payé : '.$fw);
		$this->assertEquals(Sale::DELIVERED, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus']);
		$this->assertEquals(30.0, $this->getBalance($eCustomer), 'la cagnotte retrouve ses 10 €, sans plus');

	}

	/**
	 * Une vente remisée de 10 % puis arrondie de 19,85 € à 19,80 € : son avoir complet reprend les deux remises et rend
	 * les 19,80 € payés.
	 */
	public function testCreditNoteOfADiscountedRoundedSalePasses(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 10.0, round: TRUE, discountPercent: 10);

		$this->assertEquals(19.8, $eSale['priceIncludingVat']);

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 9.0);

		$this->assertEquals(-19.8, $eSaleCreditNote['priceIncludingVat']);

		\payment\PaymentMarketLib::fillMethod($eSaleCreditNote, \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->ok(), 'l\'avoir de la vente remisée et arrondie est payé : '.$fw);
		$this->assertEquals(Sale::DELIVERED, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus']);

	}

	/**
	 * Une vente de 7 à 23,45 € remisée de 10 % puis arrondie : son total porte un pourcentage combiné à l'arrondi et
	 * arrêté à quatre décimales, que l'avoir complet reprend tel quel. Il rend ce qui a été payé, et se paie.
	 */
	public function testCreditNoteOfADiscountedRoundedSaleAtTheCent(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 10.0, round: TRUE, discountPercent: 10, number: 7.0, unitPrice: 23.45);

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 7.0, 23.45);

		$this->assertEquals(-1 * $eSale['priceIncludingVat'], $eSaleCreditNote['priceIncludingVat']);

		\payment\PaymentMarketLib::fillMethod($eSaleCreditNote, \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->ok(), 'l\'avoir complet est payé : '.$fw);
		$this->assertEquals(Sale::DELIVERED, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus']);

	}

	/**
	 * Une ligne vendue au montant, 5,00 € à 11,00 €, porte une quantité arrêtée au centième, 0,45 : l'avoir du même
	 * montant rend la même quantité, et se paie.
	 */
	public function testCreditNoteOfALineSoldByPricePasses(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 0.0, unitPrice: 11.0, locked: Item::NUMBER, price: 5.0);

		$this->assertEquals(0.45, $this->getNumber($eSale));

		$fw = new \FailWatch();

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 0.0, 11.0, Item::NUMBER, 5.0);

		$this->assertTrue($fw->ok(), 'l\'avoir du même montant est créé : '.$fw);
		$this->assertEquals(-5.0, $eSaleCreditNote['priceIncludingVat']);

		\payment\PaymentMarketLib::fillMethod($eSaleCreditNote, \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH));

		MarketLib::doPaidMarketSale(SaleLib::getById($eSaleCreditNote['id']));

		$this->assertTrue($fw->ok(), 'l\'avoir est payé : '.$fw);
		$this->assertEquals(Sale::DELIVERED, SaleLib::getById($eSaleCreditNote['id'])['preparationStatus']);

	}

	/** Une vente dont un avoir rend des articles ne se remet pas en cours, où ses lignes baisseraient sous ce qu'il rend. */
	public function testSaleWithACreditNoteStaysClosed(): void {

		$eSaleMarket = $this->openMarket();
		$eCustomer = $this->createCustomerWallet(30.0);

		$eSale = $this->createSalePaid($eSaleMarket, $eCustomer, 0.0);

		$this->assertTrue(SaleLib::getById($eSale['id'])->acceptStatusDraft(), 'la vente payée en espèces se remet en cours');

		$eSaleCreditNote = $this->createCreditNote($eSaleMarket, $eSale, 5.0);

		$this->assertFalse(SaleLib::getById($eSale['id'])->acceptStatusDraft(), 'la vente qui porte un avoir reste close');

		// Hors Lib : le total nul d'un échange, où la caisse en ligne vend sur l'avoir un autre article au prix de ceux qu'il
		// rend. Le décor de ce second article demanderait un autre produit au marché, sans rien changer à ce qui est jugé
		Sale::model()->update($eSaleCreditNote, ['priceIncludingVat' => 0.0]);

		$this->assertFalse(SaleLib::hasCreditNote($eSale), 'l\'échange n\'est pas un avoir de total négatif');
		$this->assertFalse(SaleLib::getById($eSale['id'])->acceptStatusDraft(), 'la vente qui porte un échange reste close');

	}

}
