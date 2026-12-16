<?php
namespace selling;

/**
 * Le complément d'un panier partout où l'on nomme un panier (chantier panier, lot complement-panier, retour du
 * 2026-12-06) : une structure qui a un panier par point de distribution leur donne le même nom, et seul le
 * complément les départage. Il s'affiche même sans homonyme.
 *
 * Ce que ce fichier garde :
 *  - la **lecture** des paniers de la page Paniers et de l'analyse, des départs de « Repartir de » et des paniers de
 *    l'ardoise porte le complément : une sélection qui l'oublie fait tomber l'écran sur « Property additional is
 *    not set » ;
 *  - le complément arrive **encodé** sur la page Paniers, dans le tableau de l'analyse, dans l'en-tête de la page
 *    d'une composition, dans le choix des paniers de l'ardoise et dans son PDF, remis à l'équipe qui prépare ;
 *  - la **légende** du graphique accole le complément au nom, coupé à `CompositionSeasonUi::LEGEND_ADDITIONAL`
 *    caractères ;
 *  - un complément **absent ou vide** n'écrit rien.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=BasketAdditional
 */
class BasketAdditionalTest extends \catalog\CatalogFixtureTest {

	// Un complément qui porte des caractères à encoder, et dépasse la coupe de la légende
	const ADDITIONAL = 'Drop du <Quai> & "Halles", le jeudi de 17 h à 19 h';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	private function createBasket(string $name, ?string $additional): \product\Product {

		return $this->createProduct($name, [
			'profile' => \product\Product::BASKET,
			'compositionVisibility' => \product\Product::PRIVATE,
			'additional' => $additional,
			'plant' => NULL,
			'unit' => NULL,
			'privatePrice' => 20.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

	}

	/** Une composition du panier ce jour-là, sans suite, avec une ligne d'un légume du décor. */
	private function createComposition(\product\Product $eProductBasket, string $deliveredAt): Sale {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::COMPOSITION,
			'compositionOf' => $eProductBasket,
			'customer' => new Customer(),
			'type' => Sale::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => FALSE,
			'deliveredAt' => $deliveredAt,
		]);

		SaleLib::create($eSale);

		$this->createItem($eSale, $this->getProduct(), 2.0, 3.0, $this->getUnitKg());

		return SaleLib::getById($eSale['id']);

	}

	/** Une vente livrée de `$number` paniers ce jour-là, rattachée à la composition donnée. */
	private function createBasketSale(\product\Product $eProductBasket, string $deliveredAt, float $number, Sale $eSaleComposition): void {

		$eSale = $this->createSale(properties: [
			'deliveredAt' => $deliveredAt,
			'preparationStatus' => Sale::CONFIRMED,
		]);

		$cItem = $this->createItem($eSale, $eProductBasket, $number, 20.0);

		// La livraison et la composition se posent en direct : une vente livrée dans le passé, que SaleLib refuse
		Item::model()
			->whereId('IN', $cItem->getIds())
			->update([
				'composition' => $eSaleComposition,
				'status' => Sale::DELIVERED
			]);

		Sale::model()->update($eSale, ['preparationStatus' => Sale::DELIVERED]);

	}

	/** Un jour sans composition de la structure du décor, pour que l'ardoise et « Repartir de » ne lisent que celles du test. */
	private function getFreeDay(): string {

		$last = Sale::model()
			->select(['last' => new \Sql('MAX(deliveredAt)')])
			->whereStructure($this->eStructure)
			->whereProfile(Sale::COMPOSITION)
			->get()['last'];

		return date('Y-m-d', strtotime(max($last, date('Y-m-d')).' + 30 days'));

	}

	public function testHelper(): void {

		$this->assertEquals('', BasketUi::getAdditional(new \product\Product(['additional' => NULL])), 'sans complément');
		$this->assertTrue(str_contains(BasketUi::getAdditional(new \product\Product(['additional' => self::ADDITIONAL])), encode(self::ADDITIONAL)), 'encodé');
		$this->assertFalse(str_contains(BasketUi::getAdditional(new \product\Product(['additional' => self::ADDITIONAL])), '<Quai>'), 'jamais en clair');

	}

	/** La page Paniers et ses tuiles, sur la lecture qu'en fait la page. */
	public function testBasketPage(): void {

		$eProductWith = $this->createBasket('zz Panier / Grand', self::ADDITIONAL);
		$eProductWithout = $this->createBasket('zz Panier / Grand', NULL);

		$cProduct = BasketLib::getByStructure($this->eStructure);

		$this->assertTrue($cProduct->offsetExists($eProductWith['id']), 'le panier du test est lu');
		$this->assertEquals(self::ADDITIONAL, $cProduct[$eProductWith['id']]['additional'], 'la lecture porte le complément');
		$this->assertEquals(NULL, $cProduct[$eProductWithout['id']]['additional']);

		$cProductTest = $cProduct->find(fn(\product\Product $eProduct) => in_array($eProduct['id'], [$eProductWith['id'], $eProductWithout['id']]));

		$html = new BasketUi()->getTiles($this->eStructure, $cProductTest, $eProductWith, 'compositions');

		$this->assertEquals(1, substr_count($html, encode(self::ADDITIONAL)), 'une seule tuile porte un complément');
		$this->assertFalse(str_contains($html, '<Quai>'), 'jamais en clair');

	}

	/** L'onglet Paniers de l'analyse : le tableau de tous les paniers et la légende du graphique. */
	public function testAnalyze(): void {

		$eProductWith = $this->createBasket('zz Panier / Grand', self::ADDITIONAL);
		$eProductWithout = $this->createBasket('zz Panier / Petit', NULL);
		$year = \Clock::year() - 1;

		$this->createBasketSale($eProductWith, $year.'-03-10', 2, $this->createComposition($eProductWith, $year.'-03-10'));
		$this->createBasketSale($eProductWithout, $year.'-03-10', 1, $this->createComposition($eProductWithout, $year.'-03-10'));

		$cProduct = BasketLib::getByStructure($this->eStructure)->find(fn(\product\Product $eProduct) => in_array($eProduct['id'], [$eProductWith['id'], $eProductWithout['id']]));

		$this->assertEquals(2, $cProduct->count(), 'les deux paniers du test sont lus');

		$summary = CompositionSeasonLib::getSummaryByBaskets($this->eStructure, $cProduct, $year);
		$html = new CompositionSeasonUi()->getSummaryByBaskets($this->eStructure, $cProduct, $year, $summary);

		$this->assertTrue($summary['delivered'], 'une année de ventes livrées, qui dessine le graphique');
		$this->assertEquals(1, substr_count($html, encode(self::ADDITIONAL)), 'le complément sous le nom, dans le tableau');
		$this->assertFalse(str_contains($html, '<Quai>'), 'jamais en clair');

		$legend = new \ReflectionMethod(CompositionSeasonUi::class, 'getLegend');

		$this->assertEquals('zz Panier / Grand '.mb_substr(self::ADDITIONAL, 0, CompositionSeasonUi::LEGEND_ADDITIONAL).'…', $legend->invoke(NULL, $eProductWith), 'coupé dans la légende');
		$this->assertEquals('zz Panier / Petit', $legend->invoke(NULL, $eProductWithout), 'le nom seul, sans complément');
		$this->assertEquals('zz Panier / Petit Drop du Quai', $legend->invoke(NULL, new \product\Product(['name' => 'zz Panier / Petit', 'additional' => 'Drop du Quai'])), 'un complément court, entier');
		$this->assertTrue(str_contains($html, encode(json_encode($legend->invoke(NULL, $eProductWith)))), 'la légende du graphique');

	}

	/** « Repartir de » lit le complément des autres paniers, qu'il affiche sous leur date. */
	public function testRestart(): void {

		$day = $this->getFreeDay();

		$eProductWith = $this->createBasket('zz Panier / Grand', self::ADDITIONAL);
		$eProductOpened = $this->createBasket('zz Panier / Grand', NULL);

		$eSaleOther = $this->createComposition($eProductWith, date('Y-m-d', strtotime($day.' - 3 days')));

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'compositionOf' => $eProductOpened,
			'deliveredAt' => $day,
			'eCompositionWeekPlan' => new \toolbox\CompositionWeek()
		]);

		CompositionLib::fillRestarts($eSale);

		$this->assertTrue($eSale['cSaleOther']->offsetExists($eSaleOther['id']), 'la composition de l\'autre panier se propose');
		$this->assertEquals(self::ADDITIONAL, $eSale['cSaleOther'][$eSaleOther['id']]['compositionOf']['additional'], 'avec le complément de son panier');

	}

	/** L'en-tête de la page d'une composition, lue comme la page la lit, porte le complément sous le nom. */
	public function testHeader(): void {

		$day = $this->getFreeDay();

		$eSaleWith = $this->createComposition($this->createBasket('zz Panier / Grand', self::ADDITIONAL), $day);
		$eSaleWithout = $this->createComposition($this->createBasket('zz Panier / Grand', NULL), $day);

		$this->assertEquals(self::ADDITIONAL, $eSaleWith['compositionOf']['additional'], 'la lecture de la vente porte le complément');

		$html = new SaleUi()->getHeader($eSaleWith);

		$this->assertTrue(str_contains($html, '<div class="util-page-header-context">'.encode(self::ADDITIONAL).'</div>'), 'le complément sous le nom');
		$this->assertFalse(str_contains($html, '<Quai>'), 'jamais en clair');

		$this->assertFalse(str_contains(new SaleUi()->getHeader($eSaleWithout), 'util-page-header-context'), 'sans complément, rien sous le nom');

	}

	/** L'ardoise : le choix des paniers et le PDF, remis à l'équipe qui prépare. */
	public function testSlate(): void {

		$day = $this->getFreeDay();

		$eProductWith = $this->createBasket('zz Panier / Grand', self::ADDITIONAL);
		$eProductWithout = $this->createBasket('zz Panier / Grand', NULL);

		$eSaleWith = $this->createComposition($eProductWith, $day);
		$eSaleWithout = $this->createComposition($eProductWithout, $day);

		$slate = CompositionLib::getSlate($eSaleWith, [$eSaleWith['id'], $eSaleWithout['id']]);

		$this->assertEquals(2, $slate['cSale']->count(), 'les deux paniers montent sur l\'ardoise');
		$this->assertEquals(self::ADDITIONAL, $slate['cSale'][$eSaleWith['id']]['compositionOf']['additional'], 'la lecture porte le complément');

		$panel = new CompositionUi()->getSlatePanel($eSaleWith, $slate['cSale']);

		$this->assertEquals(1, substr_count($panel->body, encode(self::ADDITIONAL)), 'le choix des paniers');
		$this->assertFalse(str_contains($panel->body, '<Quai>'), 'jamais en clair');

		$pdf = new CompositionUi()->getSlate($this->eStructure, $eSaleWith, $slate['cSale'], $slate['lines']);

		$this->assertEquals(1, substr_count($pdf, encode(self::ADDITIONAL)), 'l\'en-tête du PDF');
		$this->assertFalse(str_contains($pdf, '<Quai>'), 'jamais en clair');

	}

}
?>
