<?php
namespace selling;

/**
 * La clôture de la caisse demandée par un utilisateur est refusée tant qu'une vente en cours a un montant
 * différent de zéro, à l'écran comme par l'API, et la clôture automatique continue de tout annuler. Une vente
 * livrée dont le règlement diffère du total retient le marché, le jour comme la nuit, tant qu'elle se corrige. Le
 * panneau de clôture liste ces ventes à la place du bouton, et le formulaire de création d'un marché cède
 * la place au geste qui manque quand la structure n'a aucun produit à proposer. Une vente en cours sans paiement
 * restée sur un poste de caisse retient aussi la clôture (lot cloture-recuperer) : le panneau ne garde son
 * formulaire que pour l'appareil qui tient ce poste.
 *
 * Lancement : dev/test package=selling file=MarketClose
 */
class MarketCloseTest extends \catalog\CatalogFixtureTest {

	const KEY = '6b1d4f2a-8c3e-4a5b-9d7f-2e1c0b9a8d73';
	const KEY_OTHER = '0c9e8d7b-6a5f-4e3d-8b2c-1a0f9e8d7c62';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un marché ouvert qui propose un produit du décor : une vente de caisse ne reprend que les articles de son marché. */
	private function openMarket(): Sale {

		$eSaleMarket = $this->createMarket();

		$this->createItem($eSaleMarket, $this->getProduct(), 1.0, 3.0);

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']]);

		$this->assertEquals(200, $open['status'], json_encode($open['body']));

		return $this->getSale($eSaleMarket['id']);

	}

	private function getSale(int $id): Sale {

		return Sale::model()
			->select(Sale::getSelection())
			->whereId($id)
			->get();

	}

	/** Une vente en cours du marché, garnie d'un article quand un prix unitaire est donné. */
	private function createSaleDraft(Sale $eSaleMarket, ?float $unitPrice): Sale {

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($this->getSale($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), 'vente du décor refusée : '.json_encode($fw->get()));

		if($unitPrice !== NULL) {

			$eItemMarket = Item::model()
				->select(['id'])
				->whereSale($eSaleMarket)
				->get();

			$create = $this->callApi('POST', 'marketSaleItem', body: [
				'sale' => $eSale['id'],
				'parent' => $eItemMarket['id'],
				'locked' => Item::PRICE,
				'number' => 1,
				'unitPrice' => $unitPrice,
				'unitPriceInitial' => NULL,
				'price' => NULL,
				'packaging' => NULL
			]);

			$this->assertEquals(201, $create['status'], json_encode($create['body']));

		}

		return $this->getSale($eSale['id']);

	}

	private function close(Sale $eSaleMarket): \FailWatch {

		$fw = new \FailWatch();

		MarketLib::close($this->getSale($eSaleMarket['id']));

		return $fw;

	}

	private function getStatus(Sale $eSale): string {
		return Sale::model()->select(['preparationStatus'])->whereId($eSale)->get()['preparationStatus'];
	}

	public function testUnfinishedSaleRefusesTheClosing(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleDraft = $this->createSaleDraft($eSaleMarket, 3.0);

		$this->assertEquals(3.0, $eSaleDraft['priceIncludingVat']);

		$fw = $this->close($eSaleMarket);

		$this->assertEquals('selling\Market::saleUnfinished', $fw->getLast());
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarket));
		$this->assertEquals(Sale::DRAFT, $this->getStatus($eSaleDraft));

	}

	/** Le refus ne regarde pas qui a ouvert la vente : celle d'un autre vendeur retient la clôture comme la sienne. */
	public function testUnfinishedSaleOfAnotherSellerRefusesTheClosing(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleDraft = $this->createSaleDraft($eSaleMarket, 3.0);

		// Hors Lib et hors build() : `createdBy` n'est écrit que par SaleLib::create(), d'après l'utilisateur
		// connecté, et le décor a besoin d'une vente ouverte par quelqu'un d'autre sans changer de session
		Sale::model()->update($eSaleDraft, ['createdBy' => $this->getUser()]);

		$fw = $this->close($eSaleMarket);

		$this->assertEquals('selling\Market::saleUnfinished', $fw->getLast());
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarket));

	}

	public function testSaleWithoutAmountDoesNotRefuseTheClosing(): void {

		$eSaleMarket = $this->openMarket();

		$eSaleEmpty = $this->createSaleDraft($eSaleMarket, NULL);
		$eSaleZero = $this->createSaleDraft($eSaleMarket, 0.0);

		$this->assertEquals(NULL, $eSaleEmpty['priceIncludingVat']);
		$this->assertEquals(0.0, $eSaleZero['priceIncludingVat']);
		$this->assertEquals(1, $eSaleZero['items']);

		$fw = $this->close($eSaleMarket);

		$this->assertFalse($fw->has('Market::saleUnfinished'), json_encode($fw->get()));
		$this->assertEquals(Sale::CANCELED, $this->getStatus($eSaleEmpty));
		$this->assertEquals(Sale::CANCELED, $this->getStatus($eSaleZero));
		$this->assertTrue($this->getStatus($eSaleMarket) !== Sale::SELLING);

	}

	public function testClosingIsAcceptedOnceTheSaleIsCanceled(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleDraft = $this->createSaleDraft($eSaleMarket, 3.0);

		$this->assertEquals('selling\Market::saleUnfinished', $this->close($eSaleMarket)->getLast());

		SaleLib::updatePreparationStatusCollection(new \Collection([$eSaleDraft]), Sale::CANCELED);

		$fw = $this->close($eSaleMarket);

		$this->assertFalse($fw->has('Market::saleUnfinished'), json_encode($fw->get()));
		$this->assertTrue($this->getStatus($eSaleMarket) !== Sale::SELLING);
		$this->assertEquals(Sale::CANCELED, $this->getStatus($eSaleDraft));

	}

	public function testClosingIsAcceptedOnceTheSaleIsPaid(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleDraft = $this->createSaleDraft($eSaleMarket, 3.0);

		$this->assertEquals(400, $this->callApi('PATCH', 'market/{id}/close', get: ['id' => $eSaleMarket['id']])['status']);

		$eMethod = \payment\MethodLib::getForMarket($this->eStructure, new Customer())->first();

		$this->assertEquals(200, $this->callApi('PATCH', 'marketSale/{id}/payment', body: [
			'method' => $eMethod['id']
		], get: ['id' => $eSaleDraft['id']])['status']);

		$this->assertEquals(200, $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $eSaleDraft['id']])['status']);

		$close = $this->callApi('PATCH', 'market/{id}/close', get: ['id' => $eSaleMarket['id']]);

		$this->assertEquals(200, $close['status'], json_encode($close['body']));
		$this->assertEquals(Sale::DELIVERED, $this->getStatus($eSaleDraft));
		$this->assertTrue($this->getStatus($eSaleMarket) !== Sale::SELLING);

	}

	public function testApiRefusesTheClosingWithTheSameFail(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleDraft = $this->createSaleDraft($eSaleMarket, 3.0);

		$close = $this->callApi('PATCH', 'market/{id}/close', get: ['id' => $eSaleMarket['id']]);

		$this->assertEquals(400, $close['status'], json_encode($close['body']));
		$this->assertTrue(str_contains(json_encode($close['body']), 'saleUnfinished'), json_encode($close['body']));
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarket));
		$this->assertEquals(Sale::DRAFT, $this->getStatus($eSaleDraft));

	}

	/**
	 * La clôture automatique n'a personne à qui demander de terminer une vente : elle annule tout, comme avant.
	 * `SaleLib::autoClosing()` n'est pas appelée ici : elle balaie les marchés de toutes les structures.
	 */
	public function testExpiredClosingCancelsUnfinishedSales(): void {

		$eSaleMarket = $this->openMarket();
		$eSaleDraft = $this->createSaleDraft($eSaleMarket, 3.0);

		$fw = new \FailWatch();

		MarketLib::closeExpired($this->getSale($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(Sale::CANCELED, $this->getStatus($eSaleDraft));
		$this->assertTrue($this->getStatus($eSaleMarket) !== Sale::SELLING);

	}

	/** Une vente du marché payée par l'API, dont le règlement couvre le total : ce que fait la caisse en ligne. */
	private function createSalePaid(Sale $eSaleMarket, float $unitPrice): Sale {

		$eSale = $this->createSaleDraft($eSaleMarket, $unitPrice);

		$eMethod = \payment\MethodLib::getForMarket($this->eStructure, new Customer())->first();

		$this->assertEquals(200, $this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eMethod['id']], get: ['id' => $eSale['id']])['status']);
		$this->assertEquals(200, $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $eSale['id']])['status']);

		return $this->getSale($eSale['id']);

	}

	/**
	 * Hors Lib et hors build() : `doPaidMarketSale()` refuse un règlement différent du total, et cet état n'existe en
	 * base que par un défaut. Le statut de paiement se recalcule ensuite par le Lib, comme après tout règlement.
	 */
	private function setPaymentAmount(Sale $eSale, float $amount): void {

		\payment\Payment::model()
			->whereSale($eSale)
			->update(['amountIncludingVat' => $amount]);

		\payment\PaymentTransactionLib::recalculate($eSale, \payment\PaymentTransactionLib::getAll($eSale));

	}

	/** Les traces que `trigger_error()` laisse pendant `$run`, que personne ne lit à l'écran. */
	private function getTraces(\Closure $run): array {

		$traces = [];

		set_error_handler(function(int $level, string $message) use (&$traces): bool {
			$traces[] = $message;
			return TRUE;
		});

		try {
			$run();
		} finally {
			restore_error_handler();
		}

		return $traces;

	}

	public function testDeliveredSaleWithAPaymentGapRefusesTheClosing(): void {

		foreach([1.0 => Sale::PARTIAL_PAID, 5.0 => Sale::OVERPAID] as $amount => $paymentStatus) {

			$eSaleMarket = $this->openMarket();

			$eSale = $this->createSalePaid($eSaleMarket, 3.0);
			$this->setPaymentAmount($eSale, (float)$amount);

			$this->assertEquals($paymentStatus, $this->getSale($eSale['id'])['paymentStatus']);

			$fw = $this->close($eSaleMarket);

			$this->assertEquals('selling\Market::inconsistencyTotalClose', $fw->getLast());
			$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarket), 'le marché reste ouvert');
			$this->assertEquals(Sale::DELIVERED, $this->getStatus($eSale));
			$this->assertFalse($this->getSale($eSale['id'])['closed'], 'la vente reste corrigeable');

		}

	}

	public function testApiRefusesTheClosingOnAPaymentGap(): void {

		$eSaleMarket = $this->openMarket();

		$eSale = $this->createSalePaid($eSaleMarket, 3.0);
		$this->setPaymentAmount($eSale, 1.0);

		$close = $this->callApi('PATCH', 'market/{id}/close', get: ['id' => $eSaleMarket['id']]);

		$this->assertEquals(400, $close['status'], json_encode($close['body']));
		$this->assertTrue(str_contains(json_encode($close['body']), 'inconsistencyTotalClose'), json_encode($close['body']));
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarket));

	}

	/** Le geste que le refus demande : la vente revient en cours, se règle juste, et le marché se clôture. */
	public function testClosingIsAcceptedOnceTheSaleIsCorrected(): void {

		$eSaleMarket = $this->openMarket();

		$eSale = $this->createSalePaid($eSaleMarket, 3.0);
		$this->setPaymentAmount($eSale, 1.0);

		$this->assertEquals('selling\Market::inconsistencyTotalClose', $this->close($eSaleMarket)->getLast());

		$fw = new \FailWatch();

		SaleLib::updatePreparationStatusCollection(SaleLib::getByIds([$eSale['id']]), Sale::DRAFT);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(Sale::DRAFT, $this->getStatus($eSale));

		$eMethod = \payment\MethodLib::getForMarket($this->eStructure, new Customer())->first();

		$this->assertEquals(200, $this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eMethod['id']], get: ['id' => $eSale['id']])['status']);
		$this->assertEquals(200, $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $eSale['id']])['status']);

		$this->assertEquals(Sale::PAID, $this->getSale($eSale['id'])['paymentStatus']);

		$fw = $this->close($eSaleMarket);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($this->getStatus($eSaleMarket) !== Sale::SELLING);

	}

	/** Une vente livrée sans rien d'encaissé est un paiement différé : ni son total ni l'absence de règlement ne retiennent le marché. */
	public function testDeliveredSaleWithoutSuccessfulPaymentDoesNotRefuseTheClosing(): void {

		$eSaleMarket = $this->openMarket();

		$eSaleNotPaid = $this->createSalePaid($eSaleMarket, 3.0);

		// Hors Lib et hors build() : ces deux états, relevés sur des ventes livrées de marchés ouverts, ne s'atteignent
		// plus par un geste de la caisse. Le statut est ce qui compte ici, build() n'en vérifierait que la valeur
		\payment\Payment::model()
			->whereSale($eSaleNotPaid)
			->update(['status' => \payment\Payment::NOT_PAID, 'paidAt' => NULL]);

		Sale::model()->update($eSaleNotPaid, ['paymentStatus' => Sale::NOT_PAID, 'paymentAmount' => NULL]);

		$eSaleNull = $this->createSalePaid($eSaleMarket, 3.0);

		\payment\Payment::model()
			->whereSale($eSaleNull)
			->delete();

		Sale::model()->update($eSaleNull, ['paymentStatus' => NULL, 'paymentAmount' => NULL]);

		$traces = $this->getTraces(function() use ($eSaleMarket, &$fw) {
			$fw = $this->close($eSaleMarket);
		});

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals([], $traces);
		$this->assertTrue($this->getStatus($eSaleMarket) !== Sale::SELLING);

	}

	/**
	 * Une vente que plus rien ne corrige, son ticket parti, son règlement encaissé au TPE ou figé, ne retient pas le
	 * marché : il resterait ouvert pour toujours. La clôture passe et se trace, à la main comme la nuit.
	 */
	public function testPaymentGapWithoutGestureLeavesATraceAndCloses(): void {

		$cases = [
			'ticket' => fn(Sale $eSale) => SaleLib::close($eSale),
			// Hors Lib : un règlement encaissé au TPE ne se modifie plus, état que seul le retour de SumUp pose
			'TPE' => fn(Sale $eSale) => \payment\Payment::model()->whereSale($eSale)->update(['updatable' => FALSE]),
			// Hors Lib : `PaymentLib::update()` ignore un tel règlement, et ces drapeaux se posent hors de ce que le décor monte
			'règlement closed' => fn(Sale $eSale) => \payment\Payment::model()->whereSale($eSale)->update(['closed' => TRUE]),
			'règlement locked' => fn(Sale $eSale) => \payment\Payment::model()->whereSale($eSale)->update(['locked' => TRUE])
		];

		foreach($cases as $case => $freeze) {

			foreach([FALSE, TRUE] as $expired) {

				$eSaleMarket = $this->openMarket();

				$eSale = $this->createSalePaid($eSaleMarket, 3.0);
				$this->setPaymentAmount($eSale, 1.0);

				$freeze($this->getSale($eSale['id']));

				$fw = NULL;

				$traces = $this->getTraces(function() use ($eSaleMarket, $expired, &$fw) {

					if($expired) {
						MarketLib::closeExpiredCollection(new \Collection([SaleLib::getById($eSaleMarket['id'])]));
					} else {
						$fw = $this->close($eSaleMarket);
					}

				});

				if($fw !== NULL) {
					$this->assertTrue($fw->ok(), $case.' '.json_encode($fw->get()));
				}

				$this->assertEquals(1, count($traces), $case.' '.json_encode($traces));
				$this->assertTrue(str_contains($traces[0], '#'.$eSale['id']), $case.' '.$traces[0]);
				$this->assertTrue($this->getStatus($eSaleMarket) !== Sale::SELLING, $case.' : le marché se clôture');

			}

		}

	}

	/** Un règlement seulement pointé ne fige rien, la réouverture le dissocie : la vente se corrige encore et retient le marché. */
	public function testPaymentGapOnAPointedPaymentRefusesTheClosing(): void {

		$eSaleMarket = $this->openMarket();

		$eSale = $this->createSalePaid($eSaleMarket, 3.0);
		$this->setPaymentAmount($eSale, 1.0);

		// Hors Lib : le pointage du cahier SumUp pose cet identifiant à partir d'une transaction que ce décor n'a pas
		\payment\Payment::model()->whereSale($eSale)->update(['externalId' => 'pointage-du-test']);

		$this->assertEquals('selling\Market::inconsistencyTotalClose', $this->close($eSaleMarket)->getLast());
		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarket), 'le marché reste ouvert');

	}

	/**
	 * La nuit, personne ne voit le refus : le marché reste ouvert pour qu'on puisse encore corriger la vente, se trace à
	 * chaque passage, et n'arrête pas les marchés suivants.
	 */
	public function testExpiredMarketWithAPaymentGapStaysOpenWithATrace(): void {

		$eSaleMarketRetained = $this->openMarket();

		$eSale = $this->createSalePaid($eSaleMarketRetained, 3.0);
		$this->setPaymentAmount($eSale, 1.0);

		$eSaleMarketFree = $this->openMarket();

		$this->createSalePaid($eSaleMarketFree, 3.0);

		$traces = $this->getTraces(fn() => MarketLib::closeExpiredCollection(new \Collection([
			SaleLib::getById($eSaleMarketRetained['id']),
			SaleLib::getById($eSaleMarketFree['id']),
		])));

		$this->assertEquals(1, count($traces), json_encode($traces));
		$this->assertTrue(str_contains($traces[0], '#'.$eSaleMarketRetained['id'].' '), $traces[0]);
		$this->assertTrue(str_contains($traces[0], 'Market::inconsistencyTotalClose'), $traces[0]);

		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarketRetained), 'le marché retenu reste ouvert');
		$this->assertTrue($this->getStatus($eSaleMarketFree) !== Sale::SELLING, 'le marché suivant est clôturé');
		$this->assertFalse($this->getSale($eSale['id'])['closed'], 'la vente se corrige encore');

	}

	public function testUnfinishedPredicate(): void {

		$cases = [
			[Sale::SALE_MARKET, Sale::DRAFT, 3.0, TRUE],
			[Sale::SALE_MARKET, Sale::DRAFT, -3.0, TRUE],
			[Sale::SALE_MARKET, Sale::DRAFT, 0.004, FALSE],
			[Sale::SALE_MARKET, Sale::DRAFT, 0.0, FALSE],
			[Sale::SALE_MARKET, Sale::DRAFT, NULL, FALSE],
			[Sale::SALE_MARKET, Sale::DELIVERED, 3.0, FALSE],
			[Sale::SALE_MARKET, Sale::CANCELED, 3.0, FALSE],
			[Sale::SALE, Sale::DRAFT, 3.0, FALSE],
			[Sale::MARKET, Sale::DRAFT, 3.0, FALSE],
		];

		foreach($cases as [$profile, $preparationStatus, $priceIncludingVat, $expected]) {

			$eSale = new Sale([
				'profile' => $profile,
				'preparationStatus' => $preparationStatus,
				'priceIncludingVat' => $priceIncludingVat
			]);

			$this->assertEquals($expected, $eSale->isMarketSaleUnfinished(), $profile.' '.$preparationStatus.' '.json_encode($priceIncludingVat));

		}

	}

	/** Un marché posté sans gamme de produits est refusé avec un message, et non plus par un bandeau vide. */
	public function testMarketWithoutSourceIsRefusedWithAMessage(): void {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::MARKET
		]);

		$fw = new \FailWatch();

		$eSale->build(['source'], []);

		$this->assertTrue($fw->has('Sale::source.check'), json_encode($fw->get()));

		$message = AlertUi::getError('Sale::source.check', []);

		$this->assertTrue(is_string($message) and $message !== '');

	}

	/** Le panneau de création, préparé comme `selling/page/sale.p.php` le prépare. */
	private function renderCreate(string $profile, Customer $eCustomer, bool $withProducts): string {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => $profile,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'customer' => $eCustomer
		]);

		SaleLib::fillForCreate($eSale);

		if($withProducts === FALSE) {
			$eSale['cProduct'] = new \Collection();
		}

		ItemLib::fillSold($eSale);

		if($eCustomer->notEmpty()) {

			SaleLib::fillVat($eSale);

			$eSale['taxes'] = $eSale->getTaxesFromType();
			$eSale['cCategory'] = \product\CategoryLib::getByStructure($eSale['structure'], index: 'id');
			$eSale['nGrid'] = ItemLib::generateItemsByCustomer($eSale['cProduct'], $eSale['customer'], $eSale);

		} else {
			$eSale['nGrid'] = 0;
		}

		return new SaleUi()->create($eSale)->body;

	}

	public function testMarketWithoutProductShowsTheMissingStep(): void {

		$this->getProduct();

		$body = $this->renderCreate(Sale::MARKET, $this->getCustomer(), FALSE);

		$this->assertTrue(str_contains($body, \structure\StructureUi::urlSellingProducts($this->eStructure)));
		$this->assertFalse(str_contains($body, '<form'));
		$this->assertFalse(str_contains($body, 'name="source"'));

	}

	/** Avant le choix du point de vente, les produits ne sont pas encore lus : le formulaire reste, même sur une structure garnie. */
	public function testMarketWithoutCustomerKeepsTheForm(): void {

		$this->getProduct();

		$body = $this->renderCreate(Sale::MARKET, new Customer(), TRUE);

		$this->assertFalse(str_contains($body, \structure\StructureUi::urlSellingProducts($this->eStructure)));
		$this->assertTrue(str_contains($body, 'data-wrapper'));

	}

	public function testMarketWithProductsKeepsTheForm(): void {

		$this->getProduct();

		$body = $this->renderCreate(Sale::MARKET, $this->getCustomer(), TRUE);

		$this->assertFalse(str_contains($body, \structure\StructureUi::urlSellingProducts($this->eStructure)));
		$this->assertTrue(str_contains($body, 'data-wrapper'));

	}

	/** La sortie ne vaut que pour un marché : une vente ordinaire sans produit garde son formulaire. */
	public function testSaleWithoutProductKeepsTheForm(): void {

		$body = $this->renderCreate(Sale::SALE, $this->getCustomer(), FALSE);

		$this->assertFalse(str_contains($body, \structure\StructureUi::urlSellingProducts($this->eStructure)));
		$this->assertTrue(str_contains($body, 'data-wrapper'));

	}

	/** Le panneau de clôture, préparé comme `selling/page/market.p.php` le prépare. */
	private function renderClose(Sale $eSaleMarket): \Panel {

		$eSaleMarket = SaleLib::getById($eSaleMarket['id']);
		MarketLib::applyDeviceChoice(new \Collection([$eSaleMarket]));

		$ccSaleMarket = SaleLib::getByParent($eSaleMarket);
		$eSaleMarket['cPayment'] = \payment\PaymentMarketLib::calculateAggregation($eSaleMarket, $ccSaleMarket);
		\payment\PaymentMarketLib::applySales($eSaleMarket['cPayment'], $ccSaleMarket);

		$cSaleUnfinished = $ccSaleMarket->offsetExists(Sale::DRAFT)
			? $ccSaleMarket[Sale::DRAFT]->find(fn(Sale $eSale) => $eSale->isMarketSaleUnfinished())
			: new \Collection();

		return new MarketUi()->close($eSaleMarket, $cSaleUnfinished, 0.0, 0, NULL, '', \payment\TerminalLib::getClosingIntegration($eSaleMarket['structure']), new \Collection(), new \Collection(), \selling\MarketDeviceLib::getCardsNone(), FALSE, 0, new \Collection(), new \Collection());

	}

	public function testClosePanelListsUnfinishedSalesInsteadOfTheButton(): void {

		$eSaleMarket = $this->openMarket();

		$eSaleDraft = $this->createSaleDraft($eSaleMarket, 3.0);
		$eSaleZero = $this->createSaleDraft($eSaleMarket, 0.0);

		$panel = $this->renderClose($eSaleMarket);

		$this->assertTrue(str_contains($panel->body, '/vente/'.$eSaleDraft['id'].'?menu'));
		$this->assertFalse(str_contains($panel->body, '/vente/'.$eSaleZero['id'].'?menu'));
		$this->assertEquals(NULL, $panel->dialogOpen, 'la clôture serait refusée : le panneau n\'est pas un formulaire');
		$this->assertTrue(str_contains($panel->footer, 'Lime.Panel.closeLast()'));

	}

	public function testClosePanelKeepsTheButtonWithoutUnfinishedSale(): void {

		$eSaleMarket = $this->openMarket();

		$this->createSaleDraft($eSaleMarket, 0.0);

		$panel = $this->renderClose($eSaleMarket);

		$this->assertTrue(str_contains($panel->dialogOpen, 'data-ajax-form="/selling/market:doClose"'), 'le panneau est le formulaire de la clôture');
		$this->assertTrue(str_contains($panel->footer, 'Lime.Panel.closeLast()'));

	}

	/** Un poste de caisse ouvert sur le marché par l'administrateur du décor, sur le modèle de `MarketDeviceFixtureTest::takeService()`. */
	private function takeDevice(Sale $eSaleMarket, string $key): MarketDevice {

		$fw = new \FailWatch();

		$eSaleMarket = SaleLib::getById($eSaleMarket['id']);
		MarketLib::applyDeviceChoice(new \Collection([$eSaleMarket]));

		$eMarketDevice = new MarketDevice([
			'structure' => $eSaleMarket['structure'],
			'market' => $eSaleMarket,
			'key' => $key,
			'secret' => hash('sha256', 'secret '.$key),
			'user' => $this->getAdmin(),
		]);

		MarketDeviceLib::create($eMarketDevice);

		$this->assertTrue($fw->ok(), 'le poste est pris : '.json_encode($fw->get()));

		return $eMarketDevice;

	}

	/** Le poste partage une vente en cours sans paiement, l'article du marché à 3 € une fois, et rend sa ligne. */
	private function shareDraft(MarketDevice $eMarketDevice): MarketDeviceDraft {

		$fw = new \FailWatch();

		$eItemMarket = Item::model()
			->select(['id'])
			->whereSale($eMarketDevice['market'])
			->get();

		MarketDeviceDraftLib::share($eMarketDevice, [[
			'id' => 1,
			'revision' => 1,
			'createdAt' => '2026-10-30 11:52:08',
			'customer' => NULL,
			'total' => 300,
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [[
				'parent' => $eItemMarket['id'],
				'locked' => Item::PRICE,
				'number' => 10000,
				'unitPrice' => 30000,
				'unitPriceInitial' => NULL,
				'price' => 300,
				'packaging' => NULL,
			]],
			'payments' => [],
		]]);

		$this->assertTrue($fw->ok(), 'le partage passe : '.json_encode($fw->get()));

		return MarketDeviceDraft::model()
			->select(['id'])
			->whereMarketDevice($eMarketDevice)
			->get();

	}

	/**
	 * La vraie page `->read('close')` en GET sous l'administrateur du décor, et le panneau que sa vue rend de ses
	 * données. Forme reprise de `MarketDeviceScreenTest::runSales()`.
	 *
	 * @return array{\stdClass, \Panel}
	 */
	private function runClose(Sale $eSaleMarket): array {

		$this->setAdminOnline();

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_GET = ['id' => $eSaleMarket['id']];
		$_REQUEST = $_GET;

		$action = NULL;

		try {
			\Page::execute($getPages->invoke(NULL, 'selling/market:close'), new \stdClass());
		} catch(\ViewAction $e) {
			$action = $e;
		} finally {
			$_GET = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
		}

		$this->assertTrue($action !== NULL, 'la page de la clôture rend sa vue');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return [$data, new MarketUi()->close($data->e, $data->cSaleUnfinished, $data->priceIncludingVat, $data->marketSales, $data->averageBasket, '', $data->integration, $data->cMarketDevice, $data->cUserMarketDevice, $data->cardsToVerify, $data->hasCorrectionRefused, $data->setAsideUnreadable, $data->cMarketDeviceDraftSilent, $data->cMarketDeviceDraftHeld)];

	}

	public function testClosePanelIsNotAFormWhileEveryDeviceWaits(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);
		$eMarketDeviceOther = $this->takeDevice($eSaleMarket, self::KEY_OTHER);

		$eMarketDeviceDraft = $this->shareDraft($eMarketDevice);
		$eMarketDeviceDraftOther = $this->shareDraft($eMarketDeviceOther);

		[$data, $panel] = $this->runClose($eSaleMarket);

		$this->assertEquals([$eMarketDeviceDraft['id'], $eMarketDeviceDraftOther['id']], $data->cMarketDeviceDraftHeld->getIds(), 'les deux ventes retiennent la clôture');
		$this->assertEquals([$eMarketDeviceDraftOther['id']], $data->cMarketDevice[$eMarketDevice['id']]['cMarketDeviceDraftOther']->getIds(), 'le premier poste attend la vente du second');
		$this->assertEquals([$eMarketDeviceDraft['id']], $data->cMarketDevice[$eMarketDeviceOther['id']]['cMarketDeviceDraftOther']->getIds(), 'le second poste attend la vente du premier');
		$this->assertEquals([1, 1], array_values($data->cMarketDevice->getColumn('draftsHeld')), 'chaque poste compte sa vente');

		$this->assertEquals(NULL, $panel->dialogOpen, 'aucun appareil ne peut clôturer : le panneau n\'est pas un formulaire');

		// L'origine que lit la page de la vente pour offrir le transfert d'un poste qui répond (sellingMarketSharedShown())
		$url = MarketDeviceDraftUi::url($data->e, $eMarketDeviceDraft, 'close');

		$this->assertTrue(str_ends_with($url, '&origin=close'));
		$this->assertTrue(str_contains($panel->body, 'href="'.$url.'"'), 'la ligne ouvre la vente depuis la clôture');
		$this->assertFalse(str_contains($panel->body, 'href="'.MarketDeviceDraftUi::url($data->e, $eMarketDeviceDraft).'"'), 'aucun lien du panneau ne l\'ouvre sans son origine');

		$fw = $this->close($eSaleMarket);

		$this->assertEquals('selling\Market::draftsHeld', $fw->getLast(), 'le serveur refuse la clôture que le panneau ne propose pas');

	}

	public function testClosePanelKeepsTheFormForTheDeviceThatHoldsTheDrafts(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);
		$eMarketDeviceOther = $this->takeDevice($eSaleMarket, self::KEY_OTHER);

		$eMarketDeviceDraft = $this->shareDraft($eMarketDevice);

		[$data, $panel] = $this->runClose($eSaleMarket);

		$this->assertTrue($data->cMarketDevice[$eMarketDevice['id']]['cMarketDeviceDraftOther']->empty(), 'le poste qui tient la vente n\'attend personne');
		$this->assertEquals([$eMarketDeviceDraft['id']], $data->cMarketDevice[$eMarketDeviceOther['id']]['cMarketDeviceDraftOther']->getIds(), 'l\'autre poste attend cette vente');
		$this->assertEquals([1, 0], array_values($data->cMarketDevice->getColumn('draftsHeld')));

		// Le bouton de la clôture porte le poste de l'appareil auquel il s'adresse (SellingMarketDevice.showClose())
		$this->assertTrue(str_contains($panel->dialogOpen, 'data-ajax-form="/selling/market:doClose"'), 'le panneau reste le formulaire de la clôture');
		$this->assertTrue(str_contains($panel->footer, 'data-market-device-close-for="'.$eMarketDevice['id'].'"'), 'le bouton du poste qui tient la vente');
		$this->assertFalse(str_contains($panel->footer, 'data-market-device-close-for="'.$eMarketDeviceOther['id'].'"'), 'pas de bouton pour le poste qui attend');
		$this->assertFalse(str_contains($panel->footer, 'data-market-device-close-for=""'), 'ni pour l\'appareil sans poste');

	}

	public function testAverageBasketLeavesCreditNotesOut(): void {

		$sale = fn(float $price) => new Sale(['priceIncludingVat' => $price, 'priceExcludingVat' => $price]);

		$this->assertEquals(5.0, MarketLib::getAverageBasket(new \Collection([$sale(4.0), $sale(6.0), $sale(-4.0)])), 'l\'avoir ne compte ni dans le montant ni dans le nombre');
		$this->assertEquals(NULL, MarketLib::getAverageBasket(new \Collection([$sale(4.0), $sale(-4.0)])), 'une vente et son avoir ne font pas deux ventes');
		$this->assertEquals(0.0, MarketLib::getAverageBasket(new \Collection([$sale(0.0), $sale(0.0)])), 'une vente à zéro reste une vente');

	}

}
?>
