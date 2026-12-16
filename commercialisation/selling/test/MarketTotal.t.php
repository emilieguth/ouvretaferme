<?php
namespace selling;

/**
 * Le total d'un marché, son nombre de ventes et ses articles valent la somme de ses ventes livrées (chantier caisse,
 * lot L1d) : la clôture les recalcule avant de signer le marché, et une vente validée les fait recalculer après
 * coup, dans une transaction à part (`MarketLib::synchronizeSaleMarket()`), qui ne touche plus un marché clos.
 *
 * La course entre deux encaissements ne se joue pas ici : en une connexion, le recalcul fait dans la transaction
 * de l'encaissement voit déjà tout. Elle se prouve au banc à processus simultanés du lot. Les cas qui éprouvent
 * `synchronizeSaleMarket()` hors transaction rendent celle de `setUp()`, encore vide, écrivent leur décor pour de
 * bon et le retirent dans un `finally` : un marché et son article, sans vente, donc sans maillon, le produit de
 * l'article et son espèce.
 *
 * Lancement : dev/test package=selling file=MarketTotal
 */
class MarketTotalTest extends MarketDeviceFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un marché ouvert qui propose l'article à 3 € du décor. */
	private function openMarket(): Sale {

		$eSaleMarket = $this->createMarket();

		$open = $this->callApi('PATCH', 'market/{id}/open', get: ['id' => $eSaleMarket['id']]);

		$this->assertEquals(200, $open['status'], json_encode($open['body']));

		return SaleLib::getById($eSaleMarket['id']);

	}

	private function getItemMarket(Sale $eSaleMarket): Item {

		return Item::model()
			->select(['id', 'number', 'price'])
			->whereSale($eSaleMarket)
			->whereProfile(Item::MARKET)
			->get();

	}

	/** Une vente en cours du marché, garnie d'un article à 12 €, et réglée en entier quand `$paid` est vrai. */
	private function createMarketSale(Sale $eSaleMarket, bool $paid): Sale {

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

		if($paid) {

			$eMethod = \payment\MethodLib::getForMarket($this->eStructure, new Customer())->first();

			$payment = $this->callApi('PATCH', 'marketSale/{id}/payment', body: ['method' => $eMethod['id']], get: ['id' => $eSale['id']]);
			$this->assertEquals(200, $payment['status'], json_encode($payment['body']));

			$pay = $this->callApi('PATCH', 'marketSale/{id}/pay', get: ['id' => $eSale['id']]);
			$this->assertEquals(200, $pay['status'], json_encode($pay['body']));

		}

		return SaleLib::getById($eSale['id']);

	}

	/** Le total, le nombre de ventes et l'article du marché tels qu'ils sont en base. */
	private function getMarket(Sale $eSaleMarket): array {

		$eSaleMarketRead = Sale::model()
			->select(['priceIncludingVat', 'marketSales'])
			->whereId($eSaleMarket['id'])
			->get();

		$eItemMarket = $this->getItemMarket($eSaleMarket);

		return [
			'total' => $eSaleMarketRead['priceIncludingVat'],
			'ventes' => $eSaleMarketRead['marketSales'],
			'quantité' => $eItemMarket['number'],
			'montant' => $eItemMarket['price'],
		];

	}

	/** Ce que les ventes livrées du marché disent qu'il vaut. */
	private function getMarketSold(Sale $eSaleMarket): array {

		$eSaleSold = Sale::model()
			->select([
				'total' => new \Sql('SUM(priceIncludingVat)', 'float'),
				'sales' => new \Sql('COUNT(*)', 'int')
			])
			->whereMarketParent($eSaleMarket)
			->wherePreparationStatus(Sale::DELIVERED)
			->get();

		$eItemMarket = $this->getItemMarket($eSaleMarket);

		$eItemSold = Item::model()
			->select([
				'number' => new \Sql('SUM(number)', 'float'),
				'price' => new \Sql('SUM(price)', 'float')
			])
			->whereParent($eItemMarket)
			->whereStatus(Sale::DELIVERED)
			->get();

		return [
			'total' => round($eSaleSold['total'] ?? 0.0, 2),
			'ventes' => $eSaleSold['sales'],
			'quantité' => round($eItemSold['number'] ?? 0.0, 4),
			'montant' => round($eItemSold['price'] ?? 0.0, 2),
		];

	}

	/** Le total et les articles que porte le dernier maillon du marché. */
	private function getMarketSigned(Sale $eSaleMarket): array {

		$eSignature = \securing\Signature::model()
			->select(['data'])
			->whereSource(\securing\Signature::SALE)
			->whereReference($eSaleMarket['id'])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertTrue($eSignature->notEmpty(), 'le marché clos est signé');

		$data = unserialize($eSignature['data']);

		return [
			'total' => $data['amountIncludingVat'],
			'montant' => array_sum(array_column($data['items'], 'price')),
		];

	}

	/**
	 * Fausse le total, le nombre de ventes et l'article du marché, comme le laissait le dernier de deux
	 * encaissements simultanés quand il ne voyait pas la vente de l'autre.
	 */
	private function falsifyMarket(Sale $eSaleMarket, float $total, int $sales): void {

		// Hors Lib et hors build() : la course qui laissait ces valeurs ne se joue pas dans une connexion, et aucun
		// geste du produit n'écrit un total de marché à la main
		$eItemMarket = $this->getItemMarket($eSaleMarket);

		Sale::model()->update($eSaleMarket, ['priceIncludingVat' => $total, 'marketSales' => $sales]);
		Item::model()->update($eItemMarket, ['number' => (float)$sales, 'price' => $total]);

	}

	public function testClosingRecalculatesTheMarketBeforeSigningIt(): void {

		$eSaleMarket = $this->openMarket();

		$this->createMarketSale($eSaleMarket, TRUE);
		$this->createMarketSale($eSaleMarket, TRUE);

		$this->assertEquals(['total' => 24.0, 'ventes' => 2, 'quantité' => 2.0, 'montant' => 24.0], $this->getMarket($eSaleMarket), 'le décor : deux ventes livrées à 12 €');

		$this->falsifyMarket($eSaleMarket, 12.0, 1);

		$fw = new \FailWatch();

		MarketLib::close(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals($this->getMarketSold($eSaleMarket), $this->getMarket($eSaleMarket), 'la clôture remet le marché à la somme de ses ventes livrées');
		$this->assertEquals(['total' => 24.0, 'montant' => 24.0], $this->getMarketSigned($eSaleMarket), 'et signe ce total-là');

	}

	/**
	 * La TVA par taux du marché suit ses ventes dès la première, et non à la seule clôture : la vue du marché la
	 * montrait à zéro sous un total juste (glaçons du 23/10, lot R5). La clôture, qui la recalcule avant de la
	 * signer, n'y change plus rien.
	 */
	public function testVatByRateFollowsTheSalesBeforeClosing(): void {

		$eSaleMarket = $this->openMarket();

		$this->createMarketSale($eSaleMarket, TRUE);
		$this->createMarketSale($eSaleMarket, TRUE);

		$selling = $this->getMarketVat($eSaleMarket);

		if($this->assertDecorPresent($selling['vat'] > 0.0, 'un article du décor soumis à la TVA') === FALSE) {
			return;
		}

		$this->assertEquals($selling['vat'], round(array_sum(array_column($selling['vatByRate'], 'vat')), 2), 'la TVA par taux vaut la TVA des ventes livrées');

		$fw = new \FailWatch();

		MarketLib::close(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals($selling['vatByRate'], $this->getMarketVat($eSaleMarket)['vatByRate'], 'la clôture signe la TVA par taux que la vue montrait');

	}

	private function getMarketVat(Sale $eSaleMarket): array {

		return Sale::model()
			->select(['vat', 'vatByRate'])
			->whereId($eSaleMarket['id'])
			->get()
			->extracts(['vat', 'vatByRate']);

	}

	/**
	 * Un encaissement ne réécrit que les articles qu'il change, et avec eux leurs ingrédients. La clôture réécrit
	 * ceux de tous les articles composés : un panier modifié pendant le marché ne laisse pas sous un article inchangé
	 * les ingrédients de son ancienne composition.
	 */
	public function testClosingRebuildsTheIngredientsOfAnUnchangedItem(): void {

		$eSaleMarket = $this->openMarket();

		$this->createMarketSale($eSaleMarket, TRUE);

		// La composition est une vente en cours du marché, dont la ligne se change par l'API : seules ses lignes
		// comptent pour les ingrédients, et un panier n'entre dans un marché que par son catalogue, que ce décor n'a pas
		$eSaleComposition = $this->createMarketSale($eSaleMarket, FALSE);

		// Hors Lib et hors build() : aucun geste ne rattache après coup une composition à un article de marché
		$eItemMarket = Item::model()
			->select(Item::getSelection())
			->whereSale($eSaleMarket)
			->whereProfile(Item::MARKET)
			->get();

		$eItemMarket['composition'] = $eSaleComposition;
		Item::model()->update($eItemMarket, ['composition' => $eSaleComposition]);
		ItemLib::updateIngredients($eItemMarket);

		$this->assertEquals([1.0], $this->getIngredientNumbers($eItemMarket), 'le décor : un ingrédient, à l\'unité');

		// La ligne de la composition passe à trois unités
		$create = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $eSaleComposition['id'],
			'parent' => $eItemMarket['id'],
			'locked' => Item::PRICE,
			'number' => 3,
			'unitPrice' => 4.0,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'packaging' => NULL
		]);

		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$fw = new \FailWatch();

		// La clôture d'un marché échu, qui annule la vente en cours tenant lieu de composition
		MarketLib::closeExpired(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(['total' => 12.0, 'ventes' => 1, 'quantité' => 1.0, 'montant' => 12.0], $this->getMarket($eSaleMarket), 'l\'article du marché n\'a pas changé');
		$this->assertEquals([3.0], $this->getIngredientNumbers($eItemMarket), 'ses ingrédients suivent la composition du jour de la clôture');

	}

	private function getIngredientNumbers(Item $eItemMarket): array {

		return Item::model()
			->select(['number'])
			->whereIngredientOf($eItemMarket)
			->getColumn('number');

	}

	/** La clôture automatique annule une vente en cours après la signature : le marché signé ne la compte pas. */
	public function testExpiredClosingSignsTheTotalWithoutTheCanceledSale(): void {

		$eSaleMarket = $this->openMarket();

		$this->createMarketSale($eSaleMarket, TRUE);
		$eSaleDraft = $this->createMarketSale($eSaleMarket, FALSE);

		$this->falsifyMarket($eSaleMarket, 0.0, 0);

		$fw = new \FailWatch();

		MarketLib::closeExpired(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(Sale::CANCELED, SaleLib::getById($eSaleDraft['id'])['preparationStatus'], 'la vente en cours est annulée');
		$this->assertEquals(['total' => 12.0, 'ventes' => 1, 'quantité' => 1.0, 'montant' => 12.0], $this->getMarket($eSaleMarket), 'le marché vaut sa seule vente livrée');
		$this->assertEquals(['total' => 12.0, 'montant' => 12.0], $this->getMarketSigned($eSaleMarket), 'comme son dernier maillon');

	}

	/** Une annulation par le gérant, puis la suppression d'une vente en cours vide, laissent le marché juste. */
	public function testCancelAndDeleteKeepTheMarketRight(): void {

		$eSaleMarket = $this->openMarket();

		$eSale = $this->createMarketSale($eSaleMarket, TRUE);
		$this->createMarketSale($eSaleMarket, TRUE);

		$fw = new \FailWatch();

		SaleLib::updatePreparationStatusCollection(new \Collection([$eSale['id'] => $eSale]), Sale::CANCELED);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(Sale::CANCELED, SaleLib::getById($eSale['id'])['preparationStatus'], 'la vente livrée est annulée');
		$this->assertEquals(['total' => 12.0, 'ventes' => 1, 'quantité' => 1.0, 'montant' => 12.0], $this->getMarket($eSaleMarket), 'le marché ne la compte plus');

		$eSaleEmpty = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']));

		SaleLib::deleteCollection(new \Collection([$eSaleEmpty['id'] => SaleLib::getById($eSaleEmpty['id'])]));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue(SaleLib::getById($eSaleEmpty['id'])->empty(), 'la vente en cours vide est supprimée');
		$this->assertEquals(['total' => 12.0, 'ventes' => 1, 'quantité' => 1.0, 'montant' => 12.0], $this->getMarket($eSaleMarket), 'le marché reste juste');

	}

	/** Dans la transaction d'un autre, le recalcul lirait la vue de cet autre : c'est une faute de l'appelant. */
	public function testSynchronizeRefusesToRunInsideATransaction(): void {

		$eSaleMarket = $this->openMarket();

		$caught = NULL;

		try {
			MarketLib::synchronizeSaleMarket($eSaleMarket);
		} catch(\Exception $exception) {
			$caught = $exception;
		}

		$this->assertTrue($caught !== NULL, 'le recalcul refuse de tourner dans la transaction du test');

	}

	/** Hors transaction, un marché en vente se remet à la somme de ses ventes livrées. */
	public function testSynchronizeRecalculatesASellingMarket(): void {

		$this->runOnDecor(Sale::SELLING, function(Sale $eSaleMarket) {

			$this->falsifyMarket($eSaleMarket, 9.0, 3);

			MarketLib::synchronizeSaleMarket($eSaleMarket);

			$this->assertEquals(['total' => 0.0, 'ventes' => 0, 'quantité' => 0.0, 'montant' => 0.0], $this->getMarket($eSaleMarket), 'le marché sans vente livrée vaut zéro');

		});

	}

	/** Un marché qui ne vend plus a été recalculé et signé par sa clôture : le recalcul n'y écrit rien. */
	public function testSynchronizeLeavesAClosedMarketUntouched(): void {

		$this->runOnDecor(Sale::DELIVERED, function(Sale $eSaleMarket) {

			$this->falsifyMarket($eSaleMarket, 9.0, 3);

			MarketLib::synchronizeSaleMarket($eSaleMarket);

			$this->assertEquals(['total' => 9.0, 'ventes' => 3, 'quantité' => 3.0, 'montant' => 9.0], $this->getMarket($eSaleMarket), 'les valeurs du marché restent celles qu\'il porte');

		});

	}

	/**
	 * Le marché verrouillé par une autre connexion, la lecture verrouillante du recalcul dépasse son attente. La vente
	 * est validée quand le recalcul passe : il rend sa transaction et laisse la main, au lieu de faire paraître la
	 * vente refusée.
	 */
	public function testSynchronizeGivesUpOnALockedMarket(): void {

		$this->runOnDecor(Sale::SELLING, function(Sale $eSaleMarket) {

			$this->falsifyMarket($eSaleMarket, 9.0, 3);

			$database = new \Database(Sale::model()->getPackage());
			$database->beginTransaction();
			$database->query('SELECT id FROM '.Sale::model()->getDatabase().'.'.Sale::model()->getTable().' WHERE id = '.$eSaleMarket['id'].' FOR UPDATE');

			$timeout = Sale::model()->pdo()->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();
			Sale::model()->pdo()->exec('SET SESSION innodb_lock_wait_timeout = 1');

			$caught = NULL;
			$traced = [];

			set_error_handler(function(int $code, string $message) use(&$traced) {
				$traced[] = $message;
				return TRUE;
			});

			try {
				MarketLib::synchronizeSaleMarket($eSaleMarket);
			} catch(\Throwable $exception) {
				$caught = $exception;
			} finally {
				restore_error_handler();
				Sale::model()->pdo()->exec('SET SESSION innodb_lock_wait_timeout = '.(int)$timeout);
				$database->rollBack();
			}

			$this->assertEquals(NULL, $caught, 'le dépassement d\'attente ne sort pas du recalcul');
			$this->assertEquals(1, count($traced), 'l\'abandon se trace, une fois');
			$this->assertFalse(Sale::model()->inTransaction(), 'le recalcul a rendu sa transaction');
			$this->assertEquals(['total' => 9.0, 'ventes' => 3, 'quantité' => 3.0, 'montant' => 9.0], $this->getMarket($eSaleMarket), 'le marché attend le geste suivant');

		});

	}

	/**
	 * Le décor validé pour de bon, sous la transaction de `setUp()` rendue : un marché en vente et son article,
	 * passé à `$preparationStatus`, puis le cas, puis le retrait du marché et de ce qu'il porte.
	 */
	private function runOnDecor(string $preparationStatus, \Closure $case): void {

		// Rien n'est encore écrit dans la transaction de setUp() : la rendre laisse la suite se valider pour de bon
		$this->getTransactionModel()->rollBack();

		$documentSales = Configuration::model()
			->whereStructure($this->eStructure)
			->getValue('documentSales');

		$market = NULL;

		try {

			$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING], $market);

			// Hors Lib et hors build() : la clôture signerait le marché, et un maillon ne se retire pas d'une chaîne
			// sans la rompre. Seul compte ici un marché qui ne vend plus
			if($preparationStatus !== Sale::SELLING) {
				Sale::model()->update($eSaleMarket, ['preparationStatus' => $preparationStatus]);
			}

			$case($eSaleMarket);

		} finally {

			// Un cas sorti en pleine transaction d'un Lib : le retrait s'y écrirait, et le rollback du tearDown() l'annulerait
			if(Sale::model()->inTransaction()) {
				Sale::model()->rollBack();
			}

			if($market !== NULL) {
				History::model()->whereSale($market)->delete();
				Item::model()->whereSale($market)->delete();
				Sale::model()->whereId($market)->delete();
			}

			ConfigurationLib::updateProperty($this->eStructure, 'documentSales', $documentSales);

			// En dernier : le produit n'a besoin que du retrait des lignes qui le citent, et son échec ne doit pas priver
			// le reste de son retrait
			$this->cleanProducts();

		}

		$this->assertEquals(
			['marché' => 0, 'articles' => 0, 'maillons' => 0],
			[
				'marché' => Sale::model()->whereId($market)->count(),
				'articles' => Item::model()->whereSale($market)->count(),
				'maillons' => \securing\Signature::model()->whereSource(\securing\Signature::SALE)->whereReference($market)->count(),
			],
			'le décor validé par le cas est retiré en entier, sans maillon'
		);

	}

}
?>
