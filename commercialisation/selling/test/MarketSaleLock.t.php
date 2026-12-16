<?php
namespace selling;

/**
 * Ce qu'une vente de caisse refuse quand son état a changé entre l'affichage et le geste (chantier caisse,
 * lot L1c) : un article, un encaissement ou une sortie de caisse se jugent sur la vente relue sous verrou, la
 * clôture par l'API demande ce que l'écran demande, la clôture de nuit trace ce qu'elle n'a pas clos, et une
 * vente envoyée par un appareil garde son avoir.
 *
 * Lancement : dev/test package=selling file=MarketSaleLock
 */
class MarketSaleLockTest extends MarketDeviceFixtureTest {

	const KEY = '7c1d5e2a-9b3f-4a6c-8e10-2d4f6a8b0c1e';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un marché ouvert qui propose un produit du décor : une vente de caisse ne reprend que les articles de son marché. */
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

	/** Une vente en cours du marché, ouverte par l'encaissement en ligne, garnie d'un article à 12 €. */
	private function createSaleDraft(Sale $eSaleMarket): Sale {

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), 'vente du décor refusée : '.json_encode($fw->get()));

		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $eSale['id'],
			'parent' => $this->getItemMarket($eSaleMarket)['id'],
			'locked' => Item::PRICE,
			'number' => 1,
			'unitPrice' => 12.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		return SaleLib::getById($eSale['id']);

	}

	/** Ce que le panneau d'avoir poste pour l'article coché d'une vente du décor. */
	private function getInputCreditNote(Sale $eSaleMarket): array {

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
			'unitPrice' => 12.0,
			'unitPriceDiscount' => '',
			'number' => 1,
			'price' => '',
			'vatRate' => \product\ProductSetting::getVatRate($this->eStructure, $this->getVat()),
		];

		$input = ['deliveredAt' => \Clock::date()];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		return $input;

	}

	/** Ce que la caisse poste pour un « +1 » : la ligne du marché reprise dans la vente, à 5 €. */
	private function getInputItems(Sale $eSaleMarket): array {

		$id = $this->getItemMarket($eSaleMarket)['id'];

		return [
			'type' => [$id => 'parent'],
			'locked' => [$id => Item::PRICE],
			'number' => [$id => 1],
			'unitPrice' => [$id => 5.0],
			'unitPriceDiscount' => [$id => ''],
			'price' => [$id => ''],
			'packaging' => [$id => ''],
		];

	}

	private function getStatus(Sale $eSale): string {
		return Sale::model()->whereId($eSale['id'])->getValue('preparationStatus');
	}

	private function getPrice(Sale $eSale): ?float {
		return Sale::model()->whereId($eSale['id'])->getValue('priceIncludingVat');
	}

	/** Pose sur la vente un règlement du premier mode de la caisse, qui en couvre le total. */
	private function createPayment(Sale $eSale): void {

		$eMethod = \payment\MethodLib::getForMarket($this->eStructure, new Customer())->first();

		$payment = $this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eMethod['id']], get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $payment['status'], json_encode($payment['body']));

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

	public function testDeviceSaleKeepsItsCreditNote(): void {

		$eSaleMarket = $this->openMarket();

		$this->takeService($eSaleMarket, self::KEY);

		$fw = new \FailWatch();

		// La vente arrive entière, sur l'article du marché vendu 12 €
		$eSale = $this->sendFromDevice($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => 1,
			'marketChainHash' => MarketDeviceLib::chain(NULL, 1),
			'soldAt' => \Clock::date().' 08:15:00',
			'items' => [[
				'parent' => $this->getItemMarket($eSaleMarket)['id'],
				'locked' => Item::PRICE,
				'number' => 10000,
				'unitPrice' => 120000,
				'unitPriceInitial' => NULL,
				'price' => 1200,
				'packaging' => NULL,
			]],
		]);

		$this->assertTrue($fw->ok(), 'vente du décor refusée : '.json_encode($fw->get()));

		$eSale = SaleLib::getById($eSale['id']);

		$this->assertEquals(1, $eSale['marketSequence'], 'la vente du décor vient d\'un appareil');

		$fw = new \FailWatch();

		$eSaleCreditNote = SaleLib::buildCreditNote($eSale, $this->getInputCreditNote($eSaleMarket));

		$this->assertTrue($fw->ok(), 'l\'avoir se construit : '.$fw);

		SaleLib::creditNote($eSaleCreditNote);

		$this->assertTrue($fw->ok(), 'l\'avoir est créé : '.$fw);
		$this->assertTrue($eSaleCreditNote->exists(), 'l\'avoir d\'une vente d\'appareil existe');

		$eSaleCreditNote = Sale::model()
			->select(['marketDevice', 'marketSequence', 'marketChainHash', 'marketSoldAt', 'priceIncludingVat', 'duplicateOf'])
			->whereId($eSaleCreditNote['id'])
			->get();

		$this->assertTrue($eSaleCreditNote['marketDevice']->empty(), 'aucun appareil n\'a envoyé l\'avoir');
		$this->assertEquals(NULL, $eSaleCreditNote['marketSequence']);
		$this->assertEquals(NULL, $eSaleCreditNote['marketChainHash']);
		$this->assertEquals(NULL, $eSaleCreditNote['marketSoldAt']);
		$this->assertEquals(-12.0, $eSaleCreditNote['priceIncludingVat']);
		$this->assertEquals($eSale['id'], $eSaleCreditNote['duplicateOf']['id']);

		$this->assertEquals(1, Sale::model()->whereMarketDevice($eSale['marketDevice'])->count(), 'l\'appareil ne compte que sa vente');

	}

	public function testItemsAreWrittenOnASaleStillOpen(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		$fw = new \FailWatch();

		MarketLib::updateSaleItems($eSale, $this->getInputItems($eSaleMarket));

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals(5.0, $this->getPrice($eSale), 'la ligne saisie remplace celle de la vente');

	}

	/**
	 * La quantité du pavé est absolue : tapée sur un écran resté à 12 € pendant qu'un autre écran passait la vente
	 * à un autre total, elle effaçait son geste sans que personne le voie (glaçon du 2026-11-23). Elle ne s'écrit
	 * qu'au total que l'écran montrait.
	 */
	public function testItemsAreRefusedOnATotalChangedMeanwhile(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		$fw = new \FailWatch();

		MarketLib::updateSaleItems($eSale, $this->getInputItems($eSaleMarket), totalSeen: 1100);

		$this->assertTrue($fw->has('Market::saleChangedItems'), 'un total vu de 11 € sur une vente à 12 € est refusé');
		$this->assertEquals(12.0, $this->getPrice($eSale), 'la vente garde la ligne de l\'autre écran');

		$fw = new \FailWatch();

		MarketLib::updateSaleItems($eSale, $this->getInputItems($eSaleMarket), totalSeen: 1200);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals(5.0, $this->getPrice($eSale), 'au total vu, la ligne saisie remplace celle de la vente');

	}

	/**
	 * À la caisse, un prix remisé négatif sur un article à prix positif rendait la vente négative sans vente d'origine
	 * (glaçon du 2026-11-23, -5 € posé par le pavé sur des tomates).
	 */
	public function testNegativeDiscountIsRefusedAtTheCash(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		$id = $this->getItemMarket($eSaleMarket)['id'];

		$input = $this->getInputItems($eSaleMarket);
		$input['unitPriceDiscount'] = [$id => -1.0];

		$fw = new \FailWatch();

		MarketLib::updateSaleItems($eSale, $input);

		$this->assertTrue($fw->has('Item::unitPriceDiscount.negative'), 'prix remisé négatif refusé à la caisse');
		$this->assertEquals(12.0, $this->getPrice($eSale), 'la vente garde sa ligne');

	}

	/** Exécute la vraie page et rend ce qu'elle lève. Forme reprise de `base/dashboard/test/Preference.t.php`. */
	private function runPage(string $page, array $post): \Throwable {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = $post;
		$_REQUEST = $_POST;

		try {
			\Page::execute($getPages->invoke(NULL, $page), new \stdClass());
		} catch(\Throwable $e) {
			return $e;
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
		}

		return new \LogicException('l\'action '.$page.' n\'a rien levé');

	}

	/**
	 * Les articles d'une vente ordinaire se modifient par `/selling/item:doUpdateMerchant`, qui écrit sans le verrou
	 * de la caisse. Aucun écran n'y poste une vente de caisse, et une requête écrite à la main y est refusée.
	 */
	public function testMarketSaleItemsAreRefusedOnTheOrdinarySaleAction(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		$action = $this->runPageAsSeller('selling/item:doUpdateMerchant', ['id' => $eSale['id']] + $this->getInputItems($eSaleMarket));

		$this->assertTrue($action instanceof \NotExpectedAction, get_class($action).' : '.$action->getMessage());
		$this->assertEquals(12.0, $this->getPrice($eSale), 'la vente de caisse n\'a pas bougé');
		$this->assertEquals(12.0, Item::model()->whereSale($eSale)->getValue('unitPrice'));

	}

	/**
	 * Sur un marché qu'un poste de caisse tient sur la caisse de l'appareil, la page n'ouvre aucune vente en ligne (C4,
	 * lot L3c-vente) : ni un envoi qui porte un champ d'appareil, ni l'encaissement en ligne. Ailleurs, la garde laisse passer, et
	 * le refus d'un champ d'appareil reste celui de `MarketDevice::key.refused`.
	 */
	public function testOnlineSaleIsRefusedOnThePageUnderTheFlag(): void {

		$eSaleMarket = $this->openMarket();

		$this->takeService($eSaleMarket, self::KEY);

		$fail = new \ReflectionProperty(\FailAction::class, 'fail');

		foreach([
			'en ligne' => [],
			'clé' => ['key' => self::KEY],
			'clé et séquence' => ['key' => self::KEY, 'pending' => 0, 'marketSequence' => 1],
			'séquence sans clé' => ['marketSequence' => 1],
		] as $case => $input) {

			$action = $this->runPageAsSeller('selling/market:doCreateSale', ['id' => $eSaleMarket['id']] + $input);

			$this->assertTrue($action instanceof \FailAction, $case.' : '.get_class($action).' '.$action->getMessage());

			if($action instanceof \FailAction) {
				$this->assertEquals('selling\\Sale::market.online', $fail->getValue($action), $case);
			}

			$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), $case.' : aucune vente');

		}

		$this->assertEquals(0, MarketDevice::model()->whereMarket($eSaleMarket)->getValue('sequence'), 'le service n\'a pas bougé');

		$this->assertTrue($this->getMarketWithChoice($eSaleMarket)->acceptCreateMarketSaleOnline() === FALSE, 'un marché tenu par un poste');
		$this->assertTrue($this->createMarketOnline()->acceptCreateMarketSaleOnline(), 'sur l\'ancienne caisse, la vente en ligne s\'ouvre');
		$this->assertTrue($this->createMarket()->acceptCreateMarketSaleOnline(), 'sans poste ni vente, la vente en ligne s\'ouvre');

	}

	/**
	 * L'utilisateur du décor n'est membre de rien, et `canWrite` refuserait avant la question posée par le cas :
	 * il reçoit le rôle de vente dans le cache de `MemberLib`, sur la forme de `SelfConsumptionRights.t.php`.
	 */
	private function runPageAsSeller(string $page, array $post): \Throwable {
		return $this->asMember(FALSE, fn() => $this->runPage($page, $post));
	}

	/** Joue $callback sous le compte connecté, devenu vendeur de la structure, qui la gère ou non selon $admin. */
	private function asMember(bool $admin, \Closure $callback): mixed {

		$cMemberOnline = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cMemberOnlineBefore = $cMemberOnline->getValue();

		$eMember = new \structure\Member([
			'id' => 1,
			'structure' => $this->eStructure['id'],
			'role' => new \structure\Role([
				'admin' => $admin,
				'accounting' => \structure\Role::DENIED,
				'selling' => TRUE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$cMemberOnline->setValue(NULL, [
			\user\ConnectionLib::getOnline()['id'] => new \Collection([$this->eStructure['id'] => $eMember]),
		] + $cMemberOnlineBefore);

		try {
			return $callback();
		} finally {
			$cMemberOnline->setValue(NULL, $cMemberOnlineBefore);
		}

	}

	/**
	 * La gérante a clôturé la caisse pendant que le vendeur gardait l'écran d'une vente, que la clôture a annulée :
	 * son geste suivant, sur la vente comme sur « Nouvelle vente », recharge la caisse, qui dit qu'elle est clôturée.
	 */
	public function testGestureAfterTheClosingLeadsBackToTheCash(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		SaleLib::updatePreparationStatusCollection(new \Collection([SaleLib::getById($eSale['id'])]), Sale::CANCELED);
		MarketLib::close(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue(SaleLib::getById($eSaleMarket['id'])['closed'], 'la caisse du décor est clôturée');

		$url = new \ReflectionProperty(\RedirectAction::class, 'url');

		foreach([
			'+1' => ['selling/market:doStepSale', ['id' => $eSale['id'], 'item' => 0, 'step' => 1]],
			'articles' => ['selling/market:doUpdateSale', ['id' => $eSale['id']]],
			'vente payée' => ['selling/market:doPaidMarketSale', ['id' => $eSale['id'], 'total' => 1200]],
			'nouvelle vente' => ['selling/market:doCreateSale', ['id' => $eSaleMarket['id']]],
		] as $case => [$page, $post]) {

			$action = $this->runPageAsSeller($page, $post);

			$this->assertTrue($action instanceof \RedirectAction, $case.' : '.get_class($action).' '.$action->getMessage());

			if($action instanceof \RedirectAction) {
				$this->assertEquals(SaleUi::urlMarket($eSaleMarket), $url->getValue($action), $case);
			}

		}

		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'aucune vente ne s\'est ouverte');

	}

	/**
	 * Les réglages de la caisse ne s'ouvrent qu'à qui peut les enregistrer : sellingMarketSettings() et les entrées du
	 * menu demandent Configuration::canUpdate(), le droit même que selling/configuration:doUpdateMarket valide. Un
	 * vendeur, qui vend sans gérer la structure, ne l'a pas, et son enregistrement est refusé ; qui gère l'a.
	 */
	public function testSettingsOpenOnlyToWhoCanSaveThem(): void {

		$eConfiguration = Configuration::model()
			->select(Configuration::getSelection())
			->whereStructure($this->eStructure)
			->get();

		$eConfiguration['structure'] = \structure\StructureLib::getById($this->eStructure['id']);

		$this->assertTrue($this->asMember(TRUE, fn() => $eConfiguration->canUpdate()), 'qui gère la structure enregistre les réglages');
		$this->assertFalse($this->asMember(FALSE, fn() => $eConfiguration->canUpdate()), 'le vendeur ne les enregistre pas');

		$action = $this->runPageAsSeller('selling/configuration:doUpdateMarket', ['id' => $eConfiguration['id']]);

		$this->assertTrue($action instanceof \NotAllowedAction, 'l\'enregistrement du vendeur est refusé : '.get_class($action));

	}

	/**
	 * « Nouvelle vente » rejoué après une réponse perdue retrouve la vente vide que le premier appui a ouverte. Une vente
	 * qui porte un article, ou la vente vide d'un autre vendeur, ne se reprend pas.
	 */
	public function testNewSaleTakesBackTheEmptyOne(): void {

		$eSaleMarket = $this->openMarket();

		$create = function(\user\User $eUser) use($eSaleMarket): Sale {

			$fw = new \FailWatch();

			$eSale = MarketLib::createOnline(SaleLib::getById($eSaleMarket['id']), [], $eUser);

			$this->assertTrue($fw->ok(), (string)$fw);

			return $eSale;

		};

		$eUser = \user\ConnectionLib::getOnline();

		$eSaleFirst = $create($eUser);

		$this->assertTrue($create($eUser)->is($eSaleFirst), 'le second appui reprend la vente vide');
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count());

		// Un second téléphone sous le même compte a sa propre session : il ouvre sa vente, sans prendre celle du premier
		$sessionFirst = \session\SessionLib::get('sellingMarketSaleCreated');
		\session\SessionLib::delete('sellingMarketSaleCreated');

		$eSaleSecondPhone = $create($eUser);
		$this->assertFalse($eSaleSecondPhone->is($eSaleFirst), 'le second téléphone du même compte ne prend pas la vente du premier');
		$this->assertTrue($create($eUser)->is($eSaleSecondPhone), 'le second téléphone retrouve la sienne');

		SaleLib::updatePreparationStatusCollection(new \Collection([SaleLib::getById($eSaleSecondPhone['id'])]), Sale::CANCELED);
		\session\SessionLib::delete('sellingMarketSaleCreated');

		$eUserOther = $this->getUser();
		$this->assertFalse($eUserOther->is($eUser));

		// L'autre vendeur a sa session, que le décor prête puis rend au vendeur du test
		$eSaleOther = $create($eUserOther);
		$this->assertFalse($eSaleOther->is($eSaleFirst), 'la vente vide d\'un autre vendeur ne se reprend pas');

		// createFromMarket() signe la vente du compte connecté, ici le vendeur du test : le décor la rend à l'autre
		// vendeur, comme sa propre « Nouvelle vente » l'aurait signée
		Sale::model()->update($eSaleOther, ['createdBy' => $eUserOther]);

		$this->assertTrue($create($eUserOther)->is($eSaleOther), 'l\'autre vendeur retrouve sa vente vide');

		\session\SessionLib::set('sellingMarketSaleCreated', $sessionFirst);
		$this->assertTrue($create($eUser)->is($eSaleFirst), 'le vendeur garde la sienne');

		$this->createSaleDraft($eSaleMarket);

		$this->assertTrue($create($eUser)->is($eSaleFirst), 'une vente garnie ne se reprend pas');
		$this->assertEquals(4, Sale::model()->whereMarketParent($eSaleMarket)->count());

	}

	/** L'élément du vendeur date d'avant le geste de son collègue : seule la ligne relue sous verrou dit l'état. */
	public function testItemsAreRefusedOnASaleCanceledMeanwhile(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		SaleLib::updatePreparationStatusCollection(new \Collection([SaleLib::getById($eSale['id'])]), Sale::CANCELED);

		$this->assertEquals(Sale::DRAFT, $eSale['preparationStatus'], 'l\'élément du vendeur croit la vente en cours');

		$fw = new \FailWatch();

		MarketLib::updateSaleItems($eSale, $this->getInputItems($eSaleMarket));

		$this->assertTrue($fw->has('Sale::market.status'), (string)$fw);
		$this->assertEquals(1, $fw->count());
		$this->assertEquals(12.0, Item::model()->whereSale($eSale)->getValue('unitPrice'), 'la ligne de la vente annulée n\'a pas bougé');
		$this->assertEquals(1, Item::model()->whereSale($eSale)->count());

	}

	/** La ligne de la vente telle que l'API l'a chargée avant le geste du collègue : sa vente y est encore en cours. */
	private function getItemSaleRead(Sale $eSale): Item {

		return Item::model()
			->select(Item::getSelection())
			->whereSale($eSale)
			->get();

	}

	/**
	 * `POST marketSaleItem` charge la vente, puis confie l'article à `ItemLib::create()` : l'état se juge là, sur la
	 * vente relue sous verrou, puisque celle que la route a chargée date d'avant.
	 */
	public function testItemCreatedThroughTheApiIsRefusedOnASaleCanceledMeanwhile(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		$eItem = new Item(['id' => NULL, 'unitPrice' => 20.0, 'price' => 20.0] + $this->getItemSaleRead($eSale)->getArrayCopy());

		SaleLib::updatePreparationStatusCollection(new \Collection([SaleLib::getById($eSale['id'])]), Sale::CANCELED);

		$this->assertEquals(Sale::DRAFT, $eItem['sale']['preparationStatus'], 'la vente chargée par la route est encore en cours');

		$fw = new \FailWatch();

		ItemLib::create($eItem);

		$this->assertTrue($fw->has('Sale::market.status'), (string)$fw);
		$this->assertEquals(1, $fw->count());
		$this->assertEquals(1, Item::model()->whereSale($eSale)->count(), 'aucune ligne ne s\'ajoute à la vente annulée');
		$this->assertEquals(12.0, $this->getPrice($eSale), 'le montant de la vente annulée n\'a pas bougé');

	}

	/** `DELETE marketSaleItem/{id}` et la ligne que `POST marketSaleItem` remplace passent par `ItemLib::delete()`. */
	public function testItemDeletedThroughTheApiIsRefusedOnASaleCanceledMeanwhile(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		$eItem = $this->getItemSaleRead($eSale);

		SaleLib::updatePreparationStatusCollection(new \Collection([SaleLib::getById($eSale['id'])]), Sale::CANCELED);

		$this->assertTrue($eItem->acceptDelete(), 'la garde de la route, lue avant, laisse passer');

		$fw = new \FailWatch();

		ItemLib::delete($eItem);

		$this->assertTrue($fw->has('Sale::market.status'), (string)$fw);
		$this->assertEquals(1, $fw->count());
		$this->assertEquals(1, Item::model()->whereSale($eSale)->count(), 'la ligne de la vente annulée reste');
		$this->assertEquals(12.0, $this->getPrice($eSale), 'le montant de la vente annulée n\'a pas bougé');

	}

	/** Le chemin nominal des deux routes : une vente en cours prend et rend ses articles. */
	public function testItemIsWrittenThroughTheApiOnASaleStillOpen(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		$replace = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $eSale['id'],
			'parent' => $this->getItemMarket($eSaleMarket)['id'],
			'locked' => Item::PRICE,
			'number' => 2,
			'unitPrice' => 12.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $replace['status'], json_encode($replace['body']));
		$this->assertEquals(1, Item::model()->whereSale($eSale)->count(), 'la ligne précédente a cédé la place');
		$this->assertEquals(24.0, $this->getPrice($eSale));

		$delete = $this->callApi('DELETE', 'marketSaleItem/{id}', get: ['id' => $replace['body']['id']]);

		$this->assertTrue(in_array($delete['status'], [200, 204]), json_encode($delete['body']));
		$this->assertEquals(0, Item::model()->whereSale($eSale)->count());

	}

	/** La clôture du marché clôt ses ventes sans regarder leur état : une vente close se refuse, même restée en cours. */
	public function testItemsAreRefusedOnASaleClosedMeanwhile(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		// Sans le Lib : `SaleLib::closeMarket()` clôt tout le marché, quand le cas ne veut que cette vente close et encore en cours
		Sale::model()->update($eSale, ['closed' => TRUE]);

		$fw = new \FailWatch();

		MarketLib::updateSaleItems(new Sale(['closed' => FALSE] + $eSale->getArrayCopy()), $this->getInputItems($eSaleMarket));

		$this->assertTrue($fw->has('Sale::market.status'), (string)$fw);
		$this->assertEquals(12.0, Item::model()->whereSale($eSale)->getValue('unitPrice'));

	}

	public function testItemsAreRefusedOnASaleDeletedMeanwhile(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		// Sans le Lib : `SaleLib::delete()` juge si la vente se supprime, quand le cas ne veut que sa ligne absente
		Item::model()
			->whereSale($eSale)
			->delete();

		Sale::model()->delete($eSale);

		$fw = new \FailWatch();

		MarketLib::updateSaleItems($eSale, $this->getInputItems($eSaleMarket));

		$this->assertTrue($fw->has('Sale::market.status'), (string)$fw);
		$this->assertEquals(0, Item::model()->whereSale($eSale)->count(), 'aucune ligne n\'est écrite sous une vente qui n\'existe plus');

	}

	public function testPaidIsRefusedOnASaleCanceledMeanwhile(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		$this->createPayment($eSale);

		$eSale = SaleLib::getById($eSale['id']);

		SaleLib::updatePreparationStatusCollection(new \Collection([SaleLib::getById($eSale['id'])]), Sale::CANCELED);

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale($eSale);

		$this->assertTrue($fw->has('Sale::market.status'), (string)$fw);
		$this->assertEquals(Sale::CANCELED, $this->getStatus($eSale), 'une vente annulée ne ressort pas payée');

	}

	/**
	 * Le collègue a ramené la vente de 12 € à 5 €, et son règlement resté seul avec : un appelant sans écran (l'API, le
	 * retour du TPE), qui ne dit aucun total, encaisse la vente telle qu'elle est sous le verrou. Un écran resté à 12 €
	 * est refusé (MarketSaleConcurrent::testPaidRefusesATotalOtherThanTheOneSeen).
	 */
	public function testPaidJudgesTheTotalReadUnderTheLock(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		$this->createPayment($eSale);

		$eSale = SaleLib::getById($eSale['id']);

		MarketLib::updateSaleItems(SaleLib::getById($eSale['id']), $this->getInputItems($eSaleMarket));

		$this->assertEquals(12.0, $eSale['priceIncludingVat'], 'l\'élément du vendeur porte l\'ancien total');
		$this->assertEquals(5.0, $this->getPrice($eSale));

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale($eSale);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals(Sale::DELIVERED, $this->getStatus($eSale));
		$this->assertEquals(5.0, \payment\Payment::model()->whereSale($eSale)->getValue('amountIncludingVat'));

	}

	/**
	 * Deux règlements couvrent 12 €, et le collègue ramène la vente à 5 € : aucun règlement ne s'ajuste quand ils
	 * sont deux, et l'écran resté à 12 € ne doit pas faire encaisser 12 € pour 5.
	 */
	public function testPaidIsRefusedOnATotalLoweredMeanwhile(): void {

		$cMethod = \payment\MethodLib::getForMarket($this->eStructure, new Customer());

		if($this->assertDecorPresent($cMethod->count() >= 2, 'au moins 2 modes de règlement proposés en caisse sur la structure du décor') === FALSE) {
			return;
		}

		[$eMethodFirst, $eMethodSecond] = array_values($cMethod->getArrayCopy());

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		$this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eMethodFirst['id'], 'amount' => 6.0], get: ['id' => $eSale['id']]);
		$this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eMethodSecond['id']], get: ['id' => $eSale['id']]);

		$eSale = SaleLib::getById($eSale['id']);
		$eSale['cPayment'] = \payment\PaymentTransactionLib::getAll($eSale);

		$this->assertTrue(MarketLib::hasPaymentConsistency($eSale), 'les deux règlements couvrent le total que le vendeur voit');

		MarketLib::updateSaleItems(SaleLib::getById($eSale['id']), $this->getInputItems($eSaleMarket));

		$fw = new \FailWatch();

		MarketLib::doPaidMarketSale($eSale);

		$this->assertTrue($fw->has('Market::inconsistencyTotalExcess'), (string)$fw);
		$this->assertEquals(1, $fw->count());
		$this->assertEquals(Sale::DRAFT, $this->getStatus($eSale), 'la vente reste en cours');

	}

	public function testDissociateIsRefusedOnASaleCanceledMeanwhile(): void {

		$eSaleMarket = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarket);

		SaleLib::updatePreparationStatusCollection(new \Collection([SaleLib::getById($eSale['id'])]), Sale::CANCELED);

		$fw = new \FailWatch();

		MarketLib::dissociateMarketSale($eSale);

		$this->assertTrue($fw->has('Sale::market.status'), (string)$fw);
		$this->assertEquals(Sale::CANCELED, $this->getStatus($eSale));
		$this->assertEquals(Sale::SALE_MARKET, Sale::model()->whereId($eSale['id'])->getValue('profile'), 'la vente annulée reste dans sa caisse');

	}

	/** L'écran refuse l'ouverture et la clôture à une ferme école par `acceptWrite` : l'API demande la même chose. */
	public function testSchoolNeitherOpensNorClosesThroughTheApi(): void {

		$eSaleMarketOpen = $this->openMarket();

		$eSaleMarketConfirmed = $this->createMarket();

		$eStructure = new \structure\Structure([
			'id' => $this->eStructure['id'],
			'producerType' => \structure\Structure::SCHOOL,
		]);

		try {

			// Sans build() : l'étape `producerType.type` refuse SCHOOL, qu'aucun formulaire ne propose
			// parce qu'une ferme école naît de la copie de sa source. C'est cet état que le test éprouve.
			\structure\StructureLib::update($eStructure, ['producerType']);

			$this->forgetProducerType();

			$close = $this->callApi('PATCH', 'market/{id}/close', get: ['id' => $eSaleMarketOpen['id']]);

			$this->assertEquals(412, $close['status'], json_encode($close['body']));
			$this->assertEquals('market_school', $close['body'][0]['code'] ?? NULL);
			$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarketOpen));

			$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarketConfirmed['id']]);

			$this->assertEquals(412, $open['status'], json_encode($open['body']));
			$this->assertEquals('market_school', $open['body'][0]['code'] ?? NULL);
			$this->assertEquals(Sale::CONFIRMED, $this->getStatus($eSaleMarketConfirmed));

		} finally {
			$this->forgetProducerType();
		}

	}

	/** Le type de producteur d'une structure est gardé en mémoire de classe : l'oublier fait relire celui que le cas vient d'écrire. */
	private function forgetProducerType(): void {
		new \ReflectionProperty(\structure\Structure::class, 'producerType')->setValue(NULL, []);
	}

	/**
	 * `SaleLib::autoClosing()` n'est pas appelée ici : elle balaie les marchés échus de toutes les structures.
	 */
	public function testExpiredMarketRefusedLeavesATraceAndTheNextOneCloses(): void {

		$eSaleMarketRetained = $this->openMarket();
		$eSale = $this->createSaleDraft($eSaleMarketRetained);

		$this->createPayment($eSale);

		// Sans le Lib : un règlement encaissé au TPE ne se modifie plus, état que seul le retour de SumUp pose
		\payment\Payment::model()
			->whereSale($eSale)
			->update(['updatable' => FALSE]);

		$eSaleMarketFree = $this->openMarket();

		$traces = $this->getTraces(fn() => MarketLib::closeExpiredCollection(new \Collection([
			SaleLib::getById($eSaleMarketRetained['id']),
			SaleLib::getById($eSaleMarketFree['id']),
		])));

		$this->assertEquals(1, count($traces), json_encode($traces));
		$this->assertTrue(str_contains($traces[0], '#'.$eSaleMarketRetained['id'].' '), $traces[0]);
		$this->assertTrue(str_contains($traces[0], 'Market::paymentCollected'), $traces[0]);

		$this->assertEquals(Sale::SELLING, $this->getStatus($eSaleMarketRetained), 'le marché retenu reste ouvert');
		$this->assertTrue($this->getStatus($eSaleMarketFree) !== Sale::SELLING, 'le marché suivant est clôturé');

	}

}
?>
