<?php
namespace selling;

/**
 * Deux écrans de la caisse en ligne sur la même vente (chantier caisse, lot G2b) : « +1 » et « -1 » ajoutent un pas à
 * la quantité en base au lieu d'y écrire celle que l'écran visait, « Vente payée » ne paie que le total que l'écran
 * montrait, et l'appui rejoué après une réponse perdue rend la vente payée sans refus.
 *
 * Lancement : dev/test package=selling file=MarketSaleConcurrent
 */
class MarketSaleConcurrentTest extends MarketDeviceFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un marché ouvert, son article à la pièce à 2,45 €, et une vente en cours vide. */
	private function createSaleDraft(?Item &$eItemMarket = NULL): Sale {

		$eSaleMarket = $this->createMarket();

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']]);
		$this->assertEquals(200, $open['status'], json_encode($open['body']));

		$eProduct = $this->createProduct('Botte du décor G2b', ['unit' => $this->getUnitPiece()]);
		$eItemMarket = $this->createItem(SaleLib::getById($eSaleMarket['id']), $eProduct, 1.0, 2.45)->first();

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), 'vente du décor refusée : '.json_encode($fw->get()));

		return SaleLib::getById($eSale['id']);

	}

	private function step(Sale $eSale, Item $eItemMarket, int $step): void {

		$fw = new \FailWatch();

		MarketLib::stepSaleItem($eSale, $eItemMarket['id'], $step);

		$this->assertTrue($fw->ok(), (string)$fw);

	}

	private function getNumber(Sale $eSale): ?float {

		return Item::model()
			->whereSale($eSale)
			->getValue('number');

	}

	private function getPrice(Sale $eSale): ?float {
		return Sale::model()->whereId($eSale['id'])->getValue('priceIncludingVat');
	}

	private function getStatus(Sale $eSale): string {
		return Sale::model()->whereId($eSale['id'])->getValue('preparationStatus');
	}

	/** Pose sur la vente un règlement du premier mode de la caisse, qui en couvre le total. */
	private function createPayment(Sale $eSale): void {

		$eMethod = \payment\MethodLib::getForMarket($this->eStructure, new Customer())->first();

		$payment = $this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eMethod['id']], get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $payment['status'], json_encode($payment['body']));

	}

	/**
	 * Victor et Valérie voient la vente vide et appuient chacun sur « +1 » : la vente porte deux articles, et non un
	 * seul que le second écran aurait réécrit.
	 */
	public function testStepsOfTwoScreensAddUp(): void {

		$eSale = $this->createSaleDraft($eItemMarket);

		$this->step($eSale, $eItemMarket, 1);
		$this->step($eSale, $eItemMarket, 1);

		$this->assertEquals(2.0, $this->getNumber($eSale));
		$this->assertEquals(4.9, $this->getPrice($eSale));

		$this->step($eSale, $eItemMarket, -1);

		$this->assertEquals(1.0, $this->getNumber($eSale));
		$this->assertEquals(2.45, $this->getPrice($eSale));

	}

	/** Le dernier « -1 » retire la ligne, même si l'autre écran l'avait montrée à deux. */
	public function testLastStepDownDeletesTheLine(): void {

		$eSale = $this->createSaleDraft($eItemMarket);

		$this->step($eSale, $eItemMarket, 1);
		$this->step($eSale, $eItemMarket, -1);

		$this->assertEquals(0, Item::model()->whereSale($eSale)->count(), 'la ligne est retirée');
		$this->assertEquals(0.0, (float)$this->getPrice($eSale));

	}

	/**
	 * L'avoir d'une vente de caisse porte ses lignes en négatif : « +1 » y rend une unité de moins, « -1 » retire la
	 * ligne, et le « +1 » d'un article que l'avoir ne porte pas l'y vend en échange, comme son panneau, qu'il vienne de
	 * la vente d'origine ou non.
	 */
	public function testStepsOnACreditNote(): void {

		$eSale = $this->createSaleDraft($eItemMarket);

		$this->step($eSale, $eItemMarket, 1);
		$this->step($eSale, $eItemMarket, 1);
		$this->createPayment($eSale);

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']), 490);

		$this->assertTrue($fw->ok(), 'vente du décor payée : '.$fw);

		$eItemMarket = Item::model()
			->select(['id', 'product', 'name', 'vatRate'])
			->whereId($eItemMarket['id'])
			->get();

		$properties = [
			'parent' => $eItemMarket['id'],
			'product' => $eItemMarket['product']['id'],
			'nature' => Item::GOOD,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => $eItemMarket['name'],
			'packaging' => '',
			'locked' => Item::PRICE,
			'unit' => '',
			'unitPrice' => 2.45,
			'unitPriceDiscount' => '',
			'number' => 2,
			'price' => '',
			'vatRate' => $eItemMarket['vatRate'],
		];

		$input = ['deliveredAt' => \Clock::date()];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		$eSaleCreditNote = SaleLib::buildCreditNote(SaleLib::getById($eSale['id']), $input);

		$this->assertTrue($fw->ok(), 'l\'avoir se construit : '.$fw);

		SaleLib::creditNote($eSaleCreditNote);

		$eSaleCreditNote = SaleLib::getById($eSaleCreditNote['id']);

		$this->assertEquals(Sale::DRAFT, $eSaleCreditNote['preparationStatus'], 'l\'avoir de caisse reste en cours');
		$this->assertEquals(-2.0, $this->getNumber($eSaleCreditNote));

		$this->step($eSaleCreditNote, $eItemMarket, 1);

		$this->assertEquals(-1.0, $this->getNumber($eSaleCreditNote), '« +1 » rend une unité de moins');
		$this->assertEquals(-2.45, $this->getPrice($eSaleCreditNote), 'au prix unitaire de la vente');

		$this->step($eSaleCreditNote, $eItemMarket, -1);

		$this->assertEquals(0, Item::model()->whereSale($eSaleCreditNote)->count(), '« -1 » retire la ligne');

		$this->step($eSaleCreditNote, $eItemMarket, 1);

		$this->assertEquals(1.0, $this->getNumber($eSaleCreditNote), 'l\'article de la vente s\'y vend en échange');
		$this->assertEquals(2.45, $this->getPrice($eSaleCreditNote));

		$this->step($eSaleCreditNote, $eItemMarket, -1);

		$eProductOther = $this->createProduct('Salade du décor G2j', ['unit' => $this->getUnitPiece()]);
		$eItemOther = $this->createItem(SaleLib::getById($eSale['marketParent']['id']), $eProductOther, 1.0, 19.0)->first();

		$this->step($eSaleCreditNote, $eItemOther, 1);

		$this->assertEquals(1.0, $this->getNumber($eSaleCreditNote), 'un article absent de la vente s\'y vend en échange');
		$this->assertEquals(19.0, $this->getPrice($eSaleCreditNote));

		$this->step($eSaleCreditNote, $eItemOther, 1);

		$this->assertEquals(2.0, $this->getNumber($eSaleCreditNote), 'puis s\'y ajoute comme sur une vente');

	}

	/**
	 * L'écran de Valérie montre 2,45 € quand Victor a porté la vente à 4,90 € : « Vente payée » depuis son écran ne
	 * paie pas 4,90 €, et le même appui sur le total en base paie la vente.
	 */
	public function testPaidRefusesATotalOtherThanTheOneSeen(): void {

		$eSale = $this->createSaleDraft($eItemMarket);

		$this->step($eSale, $eItemMarket, 1);
		$this->createPayment($eSale);
		$this->step($eSale, $eItemMarket, 1);

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']), 245);

		$this->assertTrue($fw->has('Market::saleChanged'), (string)$fw);
		$this->assertEquals(Sale::DRAFT, $this->getStatus($eSale), 'la vente reste en cours');

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale(SaleLib::getById($eSale['id']), 490);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals(Sale::DELIVERED, $this->getStatus($eSale));
		$this->assertEquals(4.9, \payment\Payment::model()->whereSale($eSale)->getValue('amountIncludingVat'));

	}

	/**
	 * La page refuse l'appui d'un autre total en redessinant la vente avec le refus, et un écran d'avant ce lot, qui ne
	 * poste aucun total, se fait refuser de même.
	 */
	public function testPaidPageRedrawsTheSaleOnAnotherTotal(): void {

		$eSale = $this->createSaleDraft($eItemMarket);

		$this->step($eSale, $eItemMarket, 1);
		$this->createPayment($eSale);

		foreach([['id' => $eSale['id'], 'total' => 100], ['id' => $eSale['id']]] as $input) {

			$action = $this->executePage('/selling/market:doPaidMarketSale', $input, $this->getAdmin());

			$this->assertTrue($action instanceof \ViewAction, get_class($action));

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			$this->assertTrue($data->fw->has('Market::saleChanged'), (string)$data->fw);
			$this->assertEquals(Sale::DRAFT, $this->getStatus($eSale));
			$this->assertEquals(NULL, $this->getAnswerUnreadable($action), 'la vente redessinée se rend en json');

		}

	}

	/** Le second appui sur « Vente payée », après une réponse perdue, rend la vente payée comme le premier. */
	public function testPaidReplayedRendersThePaidSale(): void {

		$eSale = $this->createSaleDraft($eItemMarket);

		$this->step($eSale, $eItemMarket, 1);
		$this->createPayment($eSale);

		foreach([FALSE, TRUE] as $replayed) {

			$action = $this->executePage('/selling/market:doPaidMarketSale', ['id' => $eSale['id'], 'total' => 245], $this->getAdmin());

			$this->assertTrue($action instanceof \ReloadAction, ($replayed ? 'rejoué : ' : '').get_class($action));
			$this->assertEquals(Sale::DELIVERED, $this->getStatus($eSale));

		}

	}

	/** Le nom de l'erreur que la route lève, ou la classe de l'action quand elle ne lève pas d'erreur. */
	private function getFail(\Action $action): string {

		if($action instanceof \FailAction === FALSE) {
			return get_class($action);
		}

		return new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

	}

	/**
	 * Glaçon g2ij : « Revenir en cours », « Annuler la vente » et « Supprimer la vente », appuyés sur une vente qu'un
	 * autre écran a déjà changée, refusaient sans un mot (« Data is unexpected »). Chaque geste le dit par son message, la
	 * vente reste où l'autre écran l'a mise, et le même geste sur une vente dans l'état attendu passe comme avant.
	 */
	public function testStaleGestureSaysTheSaleChanged(): void {

		$eSale = $this->createSaleDraft($eItemMarket);

		$this->step($eSale, $eItemMarket, 1);

		// L'autre écran l'a déjà remise en cours
		$action = $this->executePage('/selling/sale:doUpdateDraftCollection', ['ids' => [$eSale['id']]], $this->getAdmin());

		$this->assertEquals('selling\Sale::statusDraftCollection', $this->getFail($action), 'revenir en cours');
		$this->assertEquals(Sale::DRAFT, $this->getStatus($eSale));

		$action = $this->executePage('/selling/sale:doUpdateCanceledCollection', ['ids' => [$eSale['id']]], $this->getAdmin());

		$this->assertTrue($action instanceof \ReloadAction, 'annuler une vente en cours : '.$this->getFail($action));
		$this->assertEquals(Sale::CANCELED, $this->getStatus($eSale));

		// L'autre écran l'a déjà annulée
		$action = $this->executePage('/selling/sale:doUpdateCanceledCollection', ['ids' => [$eSale['id']]], $this->getAdmin());

		$this->assertEquals('selling\Sale::statusCanceledCollection', $this->getFail($action), 'annuler');
		$this->assertEquals(Sale::CANCELED, $this->getStatus($eSale));

		$action = $this->executePage('/selling/sale:doUpdateDraftCollection', ['ids' => [$eSale['id']]], $this->getAdmin());

		$this->assertTrue($action instanceof \ReloadAction, 'remettre en cours une vente annulée : '.$this->getFail($action));
		$this->assertEquals(Sale::DRAFT, $this->getStatus($eSale));

		$this->createPayment($eSale);

		$this->assertTrue($this->executePage('/selling/market:doPaidMarketSale', ['id' => $eSale['id'], 'total' => 245], $this->getAdmin()) instanceof \ReloadAction, 'la vente est payée');

		// L'autre écran l'a payée pendant que celui-ci la montrait en cours
		$action = $this->executePage('/selling/market:doDelete', ['id' => $eSale['id']], $this->getAdmin());

		$this->assertEquals('selling\Sale::market.deleteStale', $this->getFail($action), 'supprimer');
		$this->assertEquals(1, Sale::model()->whereId($eSale['id'])->count(), 'la vente reste');

		$eSaleOther = $this->createSaleDraft();

		$action = $this->executePage('/selling/market:doDelete', ['id' => $eSaleOther['id']], $this->getAdmin());

		$this->assertTrue($action instanceof \RedirectAction, 'supprimer une vente en cours : '.$this->getFail($action));
		$this->assertEquals(0, Sale::model()->whereId($eSaleOther['id'])->count(), 'la vente est supprimée');

	}

}
?>
