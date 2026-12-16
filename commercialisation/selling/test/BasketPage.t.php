<?php
namespace selling;

/**
 * La page Paniers (chantier panier, lot B1) : les paniers qu'elle propose, celui qu'elle choisit,
 * la prochaine livraison qu'elle annonce, l'entrée du menu et le refus d'une structure sans panier.
 *
 * Toutes les écritures vivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=selling file=BasketPage
 */
class BasketPageTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * Le rollback ne défait pas la mémoïsation de `conf()`, qui garde le drapeau `hasBaskets` lu dans la transaction.
	 */
	public function tearDown(): void {

		parent::tearDown();

		\structure\FeatureLib::forget($this->eStructure);

	}

	private function createBasket(string $name, array $properties = []): \product\Product {

		return $this->createProduct($name, $properties + [
			'profile' => \product\Product::BASKET,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'privatePrice' => 12.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

	}

	/** Une composition du panier, qui commence le jour donné et finit la veille de la suivante. */
	private function createComposition(\product\Product $eProduct, string $deliveredAt): Sale {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::COMPOSITION,
			'compositionOf' => $eProduct,
			'customer' => new Customer(),
			'type' => Sale::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => FALSE,
			'deliveredAt' => $deliveredAt,
		]);

		SaleLib::create($eSale);

		return $eSale;

	}

	/**
	 * Une vente du jour donné qui porte `$number` paniers, rattachés à la composition donnée ou à
	 * aucune, comme une ligne vendue avant que la composition existe.
	 */
	private function createBasketSale(\product\Product $eProduct, string $deliveredAt, float $number, string $status = Sale::CONFIRMED, Sale $eSaleComposition = new Sale(), ?int $packaging = NULL): Sale {

		$eSale = $this->createSale(properties: [
			'deliveredAt' => $deliveredAt,
			'preparationStatus' => $status,
		]);

		$cItem = $this->createItem($eSale, $eProduct, $number, 12.0);

		// La composition et le colis se posent en direct : le formulaire de vente rattache la composition
		// du jour à la ligne, et le test veut aussi la ligne qui n'en a pas
		Item::model()
			->whereId('IN', $cItem->getIds())
			->update([
				'composition' => $eSaleComposition->empty() ? NULL : $eSaleComposition,
				'packaging' => $packaging
			]);

		return $eSale;

	}

	/** La page ne propose que les paniers actifs de la structure, par nom. */
	public function testBaskets(): void {

		$eProductB = $this->createBasket('zz Panier B');
		$eProductA = $this->createBasket('zz Panier A');
		$eProductInactive = $this->createBasket('zz Panier C', ['status' => \product\Product::INACTIVE]);
		$eProductVegetable = $this->createProduct('zz Carotte');

		$cProduct = BasketLib::getByStructure($this->eStructure);

		$this->assertTrue($cProduct->offsetExists($eProductB['id']), 'un panier actif');
		$this->assertTrue($cProduct->offsetExists($eProductA['id']), 'l\'autre');
		$this->assertFalse($cProduct->offsetExists($eProductInactive['id']), 'pas un panier désactivé');
		$this->assertFalse($cProduct->offsetExists($eProductVegetable['id']), 'pas un produit ordinaire');

		$names = array_values(array_map(fn($eProduct) => $eProduct['name'], $cProduct->getArrayCopy()));
		$this->assertTrue(array_search('zz Panier A', $names) < array_search('zz Panier B', $names), 'par nom');

	}

	/** Un identifiant qui n'est pas un panier de la structure ramène au premier, jamais au panier d'une autre. */
	public function testSelected(): void {

		$this->createBasket('zz Panier B');
		$eProductA = $this->createBasket('zz Panier A');

		$cProduct = BasketLib::getByStructure($this->eStructure);
		$eProductFirst = $cProduct->first();

		$this->assertTrue(BasketLib::getSelected($cProduct, $eProductA['id'])->is($eProductA), 'le panier demandé');
		$this->assertTrue(BasketLib::getSelected($cProduct, NULL)->is($eProductFirst), 'le premier sans demande');

		if($this->requireStructureForeign()) {
			$eProductForeign = $this->inStructure($this->getStructureForeign(), fn() => $this->createBasket('zz Panier étranger', ['structure' => $this->getStructureForeign()]));
			$this->assertTrue(BasketLib::getSelected($cProduct, $eProductForeign['id'])->is($eProductFirst), 'le panier d\'une autre structure ramène au premier');
		}

	}

	/**
	 * La prochaine livraison est la première à venir, aujourd'hui compris, qu'une composition y soit
	 * rattachée ou non. Un brouillon ne compte pas, une livraison passée ni un avoir non plus, et les
	 * ventes d'un autre panier n'y entrent pas.
	 */
	public function testNextDelivery(): void {

		$eProductA = $this->createBasket('zz Panier A');
		$eProductB = $this->createBasket('zz Panier B');

		$today = \Clock::date();
		$next = date('Y-m-d', strtotime($today.' + 3 days'));
		$later = date('Y-m-d', strtotime($today.' + 10 days'));
		$past = date('Y-m-d', strtotime($today.' - 3 days'));

		$eProductA['structure'] = $this->eStructure;

		$this->assertEquals([], BasketLib::getNextDelivery($eProductA), 'aucune vente à venir');

		$this->createBasketSale($eProductA, $past, 4);
		$this->createBasketSale($eProductA, $next, 1, Sale::DRAFT);

		$this->assertEquals([], BasketLib::getNextDelivery($eProductA), 'ni le passé ni un brouillon');

		// L'avoir d'un panier, avant la livraison et le jour même : il ne livre rien (glaçon du 2026-12-05)
		$this->createBasketSale($eProductA, $today, -1);
		$this->createBasketSale($eProductA, $next, -1);

		$this->assertEquals([], BasketLib::getNextDelivery($eProductA), 'un avoir n\'ouvre pas de livraison');

		$this->createBasketSale($eProductA, $later, 5);
		$this->createBasketSale($eProductA, $next, 2);
		$this->createBasketSale($eProductA, $next, 1, packaging: 2);
		$this->createBasketSale($eProductB, $today, 3);

		$delivery = BasketLib::getNextDelivery($eProductA);

		$this->assertEquals($next, $delivery['date'], 'la première livraison à venir, sans celle d\'un autre panier');
		$this->assertEquals(NULL, $delivery['compositionId'], 'sans composition sur les lignes du jour');

	}

	/**
	 * La composition livrée est celle que portent les lignes du jour ; sans elle, celle qui vaut ce
	 * jour-là, la plus récente qui commence avant.
	 */
	public function testSaleDelivered(): void {

		$eProduct = $this->createBasket('zz Panier A');

		$today = \Clock::date();
		$next = date('Y-m-d', strtotime($today.' + 3 days'));

		$eSaleOld = $this->createComposition($eProduct, date('Y-m-d', strtotime($today.' - 20 days')));
		$eSaleCurrent = $this->createComposition($eProduct, date('Y-m-d', strtotime($today.' - 5 days')));

		$this->createBasketSale($eProduct, $next, 1);

		$deliver = function() use($eProduct): Sale {
			BasketLib::fillCompositions($eProduct);
			return $eProduct['eSaleDelivered'];
		};

		$this->assertTrue($deliver()->is($eSaleCurrent), 'sans composition sur les lignes, celle qui vaut ce jour-là');

		$this->createBasketSale($eProduct, $next, 1, eSaleComposition: $eSaleOld);

		$this->assertTrue($deliver()->is($eSaleOld), 'celle que portent les lignes du jour');

	}

	/**
	 * Chaque composition reçoit ses livraisons à venir, de sa date jusqu'à sa fin, avec les paniers du jour ;
	 * le passé, un brouillon, un avoir et un autre panier n'y entrent pas.
	 */
	public function testUpcomingDeliveries(): void {

		$eProduct = $this->createBasket('zz Panier A');
		$eProductOther = $this->createBasket('zz Panier B');

		$today = \Clock::date();
		$day = fn(int $days) => date('Y-m-d', strtotime($today.' '.($days < 0 ? '- '.abs($days) : '+ '.$days).' days'));

		$eSaleCurrent = $this->createComposition($eProduct, $day(-10));
		$eSaleNext = $this->createComposition($eProduct, $day(7));

		$this->createBasketSale($eProduct, $day(-3), 4);
		$this->createBasketSale($eProduct, $day(2), 1, Sale::DRAFT);
		$this->createBasketSale($eProduct, $day(2), 2);
		$this->createBasketSale($eProduct, $day(2), 1, packaging: 2);
		$this->createBasketSale($eProduct, $day(0), 1);
		$this->createBasketSale($eProduct, $day(9), 3);
		$this->createBasketSale($eProductOther, $day(2), 5);
		// Deux avoirs d'un panier : seul un jour, puis un jour de livraison (glaçon du 2026-12-05)
		$this->createBasketSale($eProduct, $day(1), -1);
		$this->createBasketSale($eProduct, $day(2), -1);

		BasketLib::fillCompositions($eProduct);

		$get = fn(Sale $eSale) => $eProduct['cSaleComposition']->find(fn($e) => $e->is($eSale))->first();
		$eSaleCurrent = $get($eSaleCurrent);
		$eSaleNext = $get($eSaleNext);

		$numbers = fn(Sale $eSale) => array_map(fn(array $delivery) => $delivery['number'], $eSale['compositionDeliveries']);

		$this->assertEquals([$day(0) => 1.0, $day(2) => 4.0], $numbers($eSaleCurrent), 'aujourd\'hui compris, jusqu\'à la veille de la suivante, un colis de deux compris, sans les avoirs');
		$this->assertEquals([$day(9) => 3.0], $numbers($eSaleNext), 'la suivante, sans fin, prend la suite');
		$this->assertEquals(2, count(explode(',', $eSaleCurrent['compositionDeliveries'][$day(2)]['sales'])), 'le lien du jour nomme ses deux ventes, ni le brouillon, ni l\'avoir, ni l\'autre panier');

	}

	/** Une structure sans panier n'a pas d'entrée au menu, et sa page répond qu'elle n'existe pas. */
	/**
	 * Les compositions se lisent par pages de dix, les plus récentes en tête et toutes dépliées, sur la fiche comme dans
	 * Paniers (retours du 2026-12-05).
	 */
	public function testCompositionsPages(): void {

		$eProduct = $this->createBasket('zz Panier A');
		$year = \Clock::year() - 2;

		$ids = [];

		for($day = 1; $day <= BasketLib::COMPOSITIONS + 1; $day++) {
			$ids[] = $this->createComposition($eProduct, $year.'-03-'.sprintf('%02d', $day))['id'];
		}

		BasketLib::fillCompositions($eProduct);

		$this->assertEquals(BasketLib::COMPOSITIONS, $eProduct['cSaleComposition']->count(), 'dix sur la première page');
		$this->assertEquals(BasketLib::COMPOSITIONS + 1, $eProduct['compositionsFound'], 'toutes comptées');
		$this->assertEquals(end($ids), $eProduct['cSaleComposition']->first()['id'], 'la plus récente en tête');
		$this->assertTrue($eProduct['cSaleComposition']->last()->offsetExists('compositionGauge'), 'la dernière de la page dépliée, avec sa jauge');

		BasketLib::fillCompositions($eProduct, $year.'-01-01', 1);

		$this->assertEquals([$ids[0]], $eProduct['cSaleComposition']->getIds(), 'la plus ancienne, seule sur la seconde page de l\'année');
		$this->assertEquals(1, $eProduct['compositionsPage']);

		BasketLib::fillCompositions($eProduct, ($year + 1).'-01-01');

		$this->assertEquals(1, $eProduct['cSaleComposition']->count(), 'l\'année suivante, la dernière composition, qui vaut encore');

		// La page montre l'année en cours et ce qui est à venir, et ignore l'année d'une adresse (retour du 2026-12-06)
		$eSaleNext = $this->createComposition($eProduct, (\Clock::year() + 1).'-01-05');

		$data = new \stdClass();
		$this->assertTrue($this->runRoute('selling/basket', '/ferme/{id}/paniers', 'GET', ['id' => (string)$this->eStructure['id'], 'panier' => (string)$eProduct['id'], 'year' => (string)$year], data: $data) instanceof \ViewAction, 'la page s\'affiche');
		$this->assertEquals([$eSaleNext['id'], end($ids)], $data->eProduct['cSaleComposition']->getIds(), 'la composition de l\'année suivante, et celle qui valait jusqu\'à elle, l\'année de l\'adresse ignorée');

	}

	/**
	 * Le bilan des paniers mène à l'année précédente jusqu'au 31 mars, à l'année en cours à partir du 1er avril, et la
	 * page Paniers montre toujours l'année en cours, sans choix d'année (retour du 2026-12-06).
	 */
	public function testAnalyzeYear(): void {

		$this->setClock('2027-03-31 23:59:00');
		$this->assertEquals(2026, BasketUi::getAnalyzeYear(), 'le 31 mars, l\'année précédente');

		$this->setClock('2027-04-01 00:00:00');
		$this->assertEquals(2027, BasketUi::getAnalyzeYear(), 'le 1er avril, l\'année en cours');

		$this->setClock('2027-01-01 00:00:00');
		$this->assertEquals(2026, BasketUi::getAnalyzeYear(), 'le 1er janvier, l\'année précédente');

		$this->setClock('2027-12-31 23:59:00');
		$this->assertEquals(2027, BasketUi::getAnalyzeYear(), 'le 31 décembre, l\'année en cours');

		$this->assertFalse(str_contains(new BasketUi()->getHeader(), 'Année'), 'aucun choix d\'année en tête');
		$this->assertEquals(\structure\StructureUi::urlSellingBaskets($this->eStructure), BasketUi::url($this->eStructure), 'une adresse sans année');

	}

	public function testWithoutBasket(): void {

		// Le décor ne porte aucun panier
		$this->assertTrue(\product\ProductLib::getBasketsByStructure($this->eStructure)->empty(), 'le décor sans panier');

		// Le drapeau d'une base de dev peut dater d'avant le décor : la structure le recalcule
		\product\ProductLib::updateHasBaskets($this->eStructure);

		$this->assertFalse(in_array('basket', \structure\MenuLib::getCategories($this->eStructure, 'selling')), 'pas d\'entrée au menu');

		$this->assertTrue($this->runPage() instanceof \NotExistsAction, 'la page n\'existe pas');

		// Un produit composé n'est pas un panier : seul le type Panier ouvre la page
		$this->createBasket('zz Colis A', ['profile' => \product\Product::COMPOSITION]);

		$this->assertFalse(in_array('basket', \structure\MenuLib::getCategories($this->eStructure, 'selling')), 'pas d\'entrée pour un produit composé');

		$eProduct = $this->createBasket('zz Panier A');

		$this->assertTrue(in_array('basket', \structure\MenuLib::getCategories($this->eStructure, 'selling')), 'une entrée avec un panier');

		$this->assertTrue($this->runPage() instanceof \ViewAction, 'et la page s\'affiche');

		// Le dernier panier désactivé retire l'entrée
		$eProduct['status'] = \product\Product::INACTIVE;
		$this->inStructure($this->eStructure, fn() => \product\ProductLib::update($eProduct, ['status']));

		$this->assertFalse(in_array('basket', \structure\MenuLib::getCategories($this->eStructure, 'selling')), 'plus d\'entrée une fois le panier désactivé');

	}

	/**
	 * Le passage au type Panier prend un produit composé nommé « panier », casse ignorée, quand une de ses compositions
	 * porte surtout des produits d'une espèce, mais ni un nom sans composition, ni une composition sans légumes, ni
	 * « Panière », ni un produit supprimé, ni un panier.
	 */
	public function testCompositionsToConvert(): void {

		$composition = ['profile' => \product\Product::COMPOSITION];

		// Les produits du décor portent une espèce, sauf à le retirer
		$eProductCarrot = $this->createProduct('zz Carotte');
		$eProductLeek = $this->createProduct('zz Poireau');
		$eProductJam = $this->createProduct('zz Confiture', ['plant' => NULL]);
		$eProductJuice = $this->createProduct('zz Jus', ['plant' => NULL]);

		$eProductAlone = $this->createBasket('zz Panier sans composition', $composition);

		$eProductGift = $this->createBasket('zz Panier gourmand', $composition);
		$this->createCompositionWith($eProductGift, [$eProductJam, $eProductJuice, $eProductCarrot]);

		$eProductVegetables = $this->createBasket('zz Petit PANIER de saison', $composition);
		$this->createCompositionWith($eProductVegetables, [$eProductCarrot, $eProductJam]);

		$eProductInactive = $this->createBasket('zz Panier inactif', $composition + ['status' => \product\Product::INACTIVE]);
		$this->createCompositionWith($eProductInactive, [$eProductCarrot, $eProductLeek, $eProductJam]);

		$eProductPaniere = $this->createBasket('zz Panière garnie', $composition);
		$this->createCompositionWith($eProductPaniere, [$eProductCarrot, $eProductLeek]);

		$eProductDeleted = $this->createBasket('zz Panier supprimé', $composition + ['status' => \product\Product::DELETED]);
		$this->createCompositionWith($eProductDeleted, [$eProductCarrot]);

		$eProductAlready = $this->createBasket('zz Panier déjà');
		$this->createCompositionWith($eProductAlready, [$eProductCarrot]);

		$cProduct = BasketLib::getCompositionsToConvert();

		$this->assertFalse($cProduct->offsetExists($eProductAlone['id']), 'pas un nom sans composition');
		$this->assertFalse($cProduct->offsetExists($eProductGift['id']), 'pas une composition sans légumes');
		$this->assertTrue($cProduct->offsetExists($eProductVegetables['id']), 'un nom en capitales, une composition à moitié de légumes');
		$this->assertTrue($cProduct->offsetExists($eProductInactive['id']), 'un produit désactivé');
		$this->assertFalse($cProduct->offsetExists($eProductPaniere['id']), 'pas « Panière »');
		$this->assertFalse($cProduct->offsetExists($eProductDeleted['id']), 'pas un produit supprimé');
		$this->assertFalse($cProduct->offsetExists($eProductAlready['id']), 'pas un panier');

	}

	/** Une composition du jour, une ligne par produit donné. */
	private function createCompositionWith(\product\Product $eProductComposition, array $products): void {

		$eSale = $this->createComposition($eProductComposition, \Clock::date());

		foreach($products as $eProduct) {
			$this->createItem($eSale, $eProduct);
		}

	}

	/**
	 * « Nouvelle vente » depuis la page Paniers ne propose que le panier, et la création refuse tout autre produit
	 * posté avec lui (retour du 2026-12-05).
	 */
	public function testCreateCollectionBasket(): void {

		$eProductBasket = $this->createBasket('zz Panier A');
		$eProduct = $this->createProduct('zz Carotte A');
		$eCustomer = $this->getCustomer();

		$eAction = $this->runRoute('selling/sale', 'createCollection', 'GET', ['structure' => $this->eStructure['id'], 'basket' => $eProductBasket['id'], 'customer' => $eCustomer['id']]);

		$this->assertTrue($eAction instanceof \ViewAction, 'le panneau s\'ouvre');
		$cProduct = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($eAction)->e['cProduct'];

		$this->assertEquals([$eProductBasket['id']], $cProduct->getIds(), 'avec le seul panier');
		$this->assertTrue($cProduct->first()['checked'], 'déjà au bon');
		$this->assertEquals(1, $cProduct->first()['item']['number'], 'à une unité, comme après « +1 »');

		// Un produit qui n'est pas un panier, ou le panier d'une autre structure, n'ouvre pas le panneau
		$eProductBasketOther = $this->createBasket('zz Panier B');
		\product\Product::model()->update($eProductBasketOther, ['structure' => new \structure\Structure(['id' => $this->eStructure['id'] + 1])]);

		$eAction = $this->runRoute('selling/sale', 'createCollection', 'GET', ['structure' => $this->eStructure['id'], 'basket' => $eProduct['id'], 'customer' => $eCustomer['id']]);
		$this->assertTrue($eAction instanceof \NotExpectedAction, 'un produit qui n\'est pas un panier est refusé');

		$eAction = $this->runRoute('selling/sale', 'createCollection', 'GET', ['structure' => $this->eStructure['id'], 'basket' => $eProductBasketOther['id'], 'customer' => $eCustomer['id']]);
		$this->assertTrue($eAction instanceof \NotExpectedAction, 'le panier d\'une autre structure est refusé');

		$post = [
			'structure' => $this->eStructure['id'],
			'basket' => $eProductBasket['id'],
			'customers' => [$eCustomer['id']],
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => Sale::CONFIRMED,
			'source' => 'sale-direct',
			'product' => [0 => $eProduct['id']],
			'nature' => [0 => Item::GOOD],
			'organic' => [0 => \product\Product::NO],
			'qualities' => [0 => []],
			'name' => [0 => $eProduct['name']],
			'packaging' => [0 => ''],
			'locked' => [0 => Item::PRICE],
			'unit' => [0 => ''],
			'unitPrice' => [0 => 2.0],
			'unitPriceDiscount' => [0 => ''],
			'number' => [0 => 1],
			'price' => [0 => ''],
			'vatRate' => [0 => 5.5],
		];

		$this->assertTrue($this->runRoute('selling/sale', 'doCreateCollection', 'POST', [], $post) instanceof \NotExpectedAction, 'un autre produit que le panier est refusé');

		$this->assertTrue($this->runRoute('selling/sale', 'doCreateCollection', 'POST', [], ['basket' => $eProductBasketOther['id']] + $post) instanceof \NotExpectedAction, 'le panier d\'une autre structure est refusé à la création');

		$post['product'] = [0 => $eProductBasket['id']];
		$post['name'] = [0 => $eProductBasket['name']];

		$this->assertTrue($this->runRoute('selling/sale', 'doCreateCollection', 'POST', [], $post) instanceof \RedirectAction, 'le panier seul crée la vente');
		$this->assertTrue(Item::model()->whereProduct($eProductBasket)->exists(), 'qui porte le panier');

	}

	/**
	 * La case « Remplacer le panier par la liste de ses articles » : la vente reçoit les articles de la composition du
	 * jour à leurs prix, multipliés par le nombre de paniers, sans la ligne du panier (retour du 2026-12-06).
	 */
	public function testCreateCollectionBasketReplaced(): void {

		$eProductBasket = $this->createBasket('zz Panier remplacé');
		$eProductCarrot = $this->createProduct('zz Carotte remplacée');
		$eProductLeek = $this->createProduct('zz Poireau remplacé');
		$eCustomer = $this->getCustomer();

		$eSaleComposition = $this->createComposition($eProductBasket, \Clock::date());
		$this->createItem($eSaleComposition, $eProductCarrot, 2.0, 3.0);
		$this->createItem($eSaleComposition, $eProductLeek, 1.0, 4.5);

		// Le formulaire dit ce que vaudra la vente pour un panier
		$eAction = $this->runRoute('selling/sale', 'createCollection', 'GET', ['structure' => $this->eStructure['id'], 'basket' => $eProductBasket['id'], 'customer' => $eCustomer['id']]);
		$dataForm = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($eAction);
		$eSaleForm = $dataForm->e;

		$this->assertEquals(['value' => 10.5, 'valueDiscountable' => 10.5, 'articles' => 2, 'discountMin' => 25, 'discountMax' => 25], $eSaleForm['basketReplacement'], 'la valeur et les articles d\'un panier, et la remise du client');

		// Le pied du bon reprend les articles de la case cochée, et le client ajouté depuis la recherche revient dans
		// le champ sans perdre la vente (glaçon du 2026-12-06)
		$panel = new SaleUi()->createCollection($eSaleForm, $dataForm->cCustomerGroup);

		$this->assertTrue(str_contains($panel->body, 'data-articles="2"'), 'la case donne au pied le nombre d\'articles');
		$this->assertTrue(str_contains($panel->body, '&quot;origin&quot;:&quot;field&quot;') or str_contains($panel->body, '"origin":"field"'), 'la recherche du client propose un client rendu au champ');

		// Un panier réservé aux professionnels garde le panneau complet : le panier en décide, pas le type de la vente,
		// encore vide tant qu'aucun client n'est choisi
		$eSaleForm['basket']['private'] = FALSE;
		$panelPro = new SaleUi()->createCollection($eSaleForm, $dataForm->cCustomerGroup);
		$eSaleForm['basket']['private'] = TRUE;

		$this->assertFalse(str_contains($panelPro->body, 'origin&quot;:&quot;field') or str_contains($panelPro->body, '"origin":"field"'), 'un panier pour les professionnels ne rend pas le client au champ');

		// La case suit la date et les clients du formulaire : un second client sans remise ouvre la fourchette
		$eCustomerSecond = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
			'user' => new \user\User(),
			'firstName' => 'zz Second',
			'lastName' => 'Client '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);
		// Sans build() : il jugerait la saisie d'une fiche client, le test n'a besoin que d'un second client sans remise
		CustomerLib::create($eCustomerSecond);

		$replacement = fn(string $date, array $customers) => new \ReflectionProperty(\ViewAction::class, 'data')->getValue(
			$this->runRoute('selling/sale', 'getBasketReplacement', 'GET', ['structure' => $this->eStructure['id'], 'basket' => $eProductBasket['id'], 'deliveredAt' => $date, 'customers' => $customers, 'basketReplace' => 1])
		);

		$data = $replacement(\Clock::date(), [$eCustomer['id'], $eCustomerSecond['id']]);
		$this->assertEquals([['value' => 10.5, 'valueDiscountable' => 10.5, 'articles' => 2, 'discountMin' => 0, 'discountMax' => 25], 2, TRUE], [$data->replacement, $data->customers, $data->checked], 'deux clients aux remises différentes');

		// La remise ne porte que sur les articles que la vente remisera
		// Sans ProductLib : le test ne change que ce drapeau du produit, que la vente reprend à la création de ses articles
		\product\Product::model()->update($eProductLeek, ['discountable' => FALSE]);
		$this->assertEquals(6.0, $replacement(\Clock::date(), [$eCustomer['id']])->replacement['valueDiscountable'], 'les carottes seules reçoivent la remise');
		\product\Product::model()->update($eProductLeek, ['discountable' => TRUE]);

		$data = $replacement(date('Y-m-d', strtotime(\Clock::date().' - 10 days')), [$eCustomer['id']]);
		$this->assertEquals(NULL, $data->replacement, 'pas de composition à cette date');

		$post = [
			'structure' => $this->eStructure['id'],
			'basket' => $eProductBasket['id'],
			'basketReplace' => 1,
			'customers' => [$eCustomer['id']],
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => Sale::CONFIRMED,
			'source' => 'sale-direct',
			'product' => [0 => $eProductBasket['id']],
			'nature' => [0 => Item::GOOD],
			'organic' => [0 => \product\Product::NO],
			'qualities' => [0 => []],
			'name' => [0 => $eProductBasket['name']],
			'packaging' => [0 => ''],
			'locked' => [0 => Item::PRICE],
			'unit' => [0 => ''],
			'unitPrice' => [0 => 12.0],
			'unitPriceDiscount' => [0 => ''],
			'number' => [0 => 2],
			'price' => [0 => ''],
			'vatRate' => [0 => 5.5],
		];

		$this->assertTrue($this->runRoute('selling/sale', 'doCreateCollection', 'POST', [], $post) instanceof \RedirectAction, 'la vente est créée');

		$eSale = Sale::model()
			->select(['id', 'priceIncludingVat'])
			->whereCustomer($eCustomer)
			->whereProfile(Sale::SALE)
			->sort(['id' => SORT_DESC])
			->get();

		$cItem = Item::model()
			->select(['product', 'number', 'unitPrice', 'price'])
			->whereSale($eSale)
			->getCollection(index: 'product');

		$this->assertFalse($cItem->offsetExists($eProductBasket['id']), 'sans la ligne du panier');
		$this->assertEquals(2, $cItem->count(), 'avec les articles de la composition');
		$this->assertEquals([4.0, 3.0, 12.0], [$cItem[$eProductCarrot['id']]['number'], $cItem[$eProductCarrot['id']]['unitPrice'], $cItem[$eProductCarrot['id']]['price']], 'deux carottes par panier, pour deux paniers, à leur prix');
		$this->assertEquals([2.0, 4.5, 9.0], [$cItem[$eProductLeek['id']]['number'], $cItem[$eProductLeek['id']]['unitPrice'], $cItem[$eProductLeek['id']]['price']], 'un poireau par panier');
		// La remise de 25 % du client du décor vaut pour ces articles comme pour toute vente
		$this->assertEquals(15.75, (float)$eSale['priceIncludingVat'], 'la vente vaut ses articles, 21 €, et non deux paniers à 12 €');

		// Sans composition à la date de la vente, la case refuse la création
		$post['deliveredAt'] = date('Y-m-d', strtotime(\Clock::date().' - 10 days'));
		$this->assertTrue($this->runRoute('selling/sale', 'doCreateCollection', 'POST', [], $post) instanceof \FailAction, 'pas de composition, pas de remplacement');

		// Un article que la vente ne peut pas porter est nommé sur la case, et rien n'est créé
		$post['deliveredAt'] = \Clock::date();
		// Sans ProductLib : le test pose l'état d'un produit supprimé depuis la composition, que la composition garde
		\product\Product::model()->update($eProductLeek, ['status' => \product\Product::DELETED]);

		$eAction = $this->runRoute('selling/sale', 'doCreateCollection', 'POST', [], $post);
		$this->assertTrue($eAction instanceof \FailAction, 'un article refusé, pas de vente');
		$this->assertEquals([['Sale::basketReplace.article', ['article' => $eProductLeek['name']]]], array_map(fn(array $fail) => [$fail[1], $fail[2]], $eAction->getFailWatch()->get()), 'le seul refus nomme l\'article, sur la case, sans celui de sa ligne');

		\product\Product::model()->update($eProductLeek, ['status' => \product\Product::ACTIVE]);

		// Case décochée, la vente porte le panier
		unset($post['basketReplace']);
		$this->assertTrue($this->runRoute('selling/sale', 'doCreateCollection', 'POST', [], $post) instanceof \RedirectAction, 'la vente du panier est créée');
		$this->assertEquals(1, Item::model()->whereProduct($eProductBasket)->whereIngredientOf(NULL)->whereProfile(Item::SALE)->count(), 'elle porte la ligne du panier');

	}

	private function runPage(): \Action {
		return $this->runRoute('selling/basket', '/ferme/{id}/paniers', 'GET', ['id' => (string)$this->eStructure['id']]);
	}

	private function runRoute(string $page, string $route, string $requestMethod, array $get, array $post = [], \stdClass $data = new \stdClass()): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, $requestMethod);

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = $get;
		$_POST = $post;
		$_REQUEST = $get + $post;

		try {
			\Page::execute([[$page, $route, [], NULL]], $data);
		} catch(\Action $eAction) {
			return $eAction;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
		}

		throw new \Exception('La page n\'a levé aucune action');

	}

}
?>
