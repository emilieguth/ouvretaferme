<?php
namespace selling;

/**
 * Ce que base/product fait aux grilles et aux ventes (lots B3b-2b et B3b-2c du découplage de la
 * commercialisation), avec selling puis sans lui : la version publique n'a pas ce package, et le
 * geste sur le produit doit alors aboutir sans toucher à aucune grille ni à aucun article.
 *
 * Le détail de ce que chaque geste fait aux grilles est éprouvé par ProductVariant : ici, chaque
 * cas rejoue le même geste sur deux décors identiques, le premier avec selling pour que le
 * contrôle sache trouver, le second sans lui.
 *
 * Deux voies, selon que base/product appelle selling en direct ou par un événement. Un appel direct
 * se garde par `StructureSetting::hasCommercialisationApp()` : son absence se simule en retirant
 * commercialisation de `\Lime::getApps()`, après les décors. Un événement gardé (createVariant,
 * detachProduct, isUsed) se simule en retirant selling de `\Package::getObservers()`. Les deux
 * listes sont rendues en tearDown() (précédent : `commercialisation/catalog/test/ProductEvent.t.php`).
 *
 * Isolation : \dev\TransactionTest ouvre une transaction par méthode et l'annule en tearDown().
 *
 * Lancement : dev/test package=selling file=ProductEvent
 */
class ProductEventTest extends \catalog\CatalogFixtureTest {

	/** Taux de TVA 5,5 % */
	const VAT = 2;

	private array $observersInitial = [];
	private array $appsInitial = [];

	protected function getTransactionModel(): \ModuleModel {
		return new GridModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->observersInitial = \Package::getObservers();
		$this->appsInitial = \Lime::getApps();

	}

	public function tearDown(): void {

		\Package::setObservers($this->observersInitial);
		\Lime::setApps($this->appsInitial);

		parent::tearDown();

	}

	public function testANewVariantInheritsTheSharedGridOnlyThroughSelling(): void {

		foreach([TRUE, FALSE] as $observed) {

			[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily('Courge naissance '.(int)$observed, \product\Product::SHARED);

			$this->createGrid($eProductVariantFirst, 15.0);

			$this->observe('createVariant', $observed);

			$eProductVariantNew = $this->createVariant($eProductPrincipal, 'Courge naissance '.(int)$observed, 'Petite');

			$this->assertTrue($eProductVariantNew->notEmpty(), 'la variante naît dans les deux cas');

			$this->assertEquals($observed, $this->getGrid($eProductVariantNew)->notEmpty(), $observed ?
				'avec selling, la variante reçoit le prix personnalisé de sa famille' :
				'sans selling, aucune grille ne naît');

		}

	}

	public function testDeletingAProductRemovesItsGridOnlyThroughSelling(): void {

		foreach([TRUE, FALSE] as $observed) {

			$eProduct = $this->createProductPro('Courge suppression '.(int)$observed);

			$this->createGrid($eProduct, 15.0);

			$this->observe('detachProduct', $observed);

			\product\ProductLib::delete($this->reload($eProduct));

			$this->assertEquals($observed, $this->getGrid($eProduct)->empty(), $observed ?
				'avec selling, le prix personnalisé part avec le produit' :
				'sans selling, rien ne touche à la grille');

		}

	}

	public function testASoldProductIsRetainedOnlyThroughSelling(): void {

		$eProduct = $this->createProductPro('Courge vendue');

		$this->createItem($this->createSale(), $eProduct);

		$this->assertTrue(\product\ProductLib::isUsed($eProduct), 'un produit vendu est retenu');
		$this->assertFalse(\product\ProductLib::isUsed($this->createProductPro('Courge invendue')), 'un produit jamais vendu ne l\'est pas');

		$this->observe('isUsed', FALSE);

		$this->assertFalse(\product\ProductLib::isUsed($eProduct), 'sans selling, la vente ne retient plus le produit');

	}

	/**
	 * Un panier qui n'a qu'une composition, sans article et jamais vendu, passe en DELETED au lieu de s'effacer :
	 * sa composition le désigne encore (retour du 2026-12-07).
	 */
	public function testAComposedProductIsRetainedByItsComposition(): void {

		$eProduct = $this->createProduct('zz Panier supprimé', [
			'profile' => \product\Product::BASKET,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'privatePrice' => 12.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

		SaleLib::create(new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::COMPOSITION,
			'compositionOf' => $eProduct,
			'customer' => new Customer(),
			'type' => Sale::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => FALSE,
			'deliveredAt' => \Clock::date(),
		]));

		$this->assertTrue(\product\ProductLib::isUsed($eProduct), 'sa composition retient le panier');

		\product\ProductLib::delete($this->reload($eProduct));

		$this->assertEquals(\product\Product::DELETED, $this->reload($eProduct)['status'], 'il passe en supprimé et reste en base');

		// L'écran d'une autre composition du même jour lit le panier voisin, sans lever, et ne le propose plus
		$eSaleNext = new Sale([
			'structure' => $this->eStructure,
			'compositionOf' => $this->createProduct('zz Panier gardé', ['profile' => \product\Product::BASKET, 'plant' => NULL, 'unit' => NULL]),
			'deliveredAt' => \Clock::date(),
			'eCompositionWeekPlan' => new \toolbox\CompositionWeek()
		]);

		CompositionLib::fillRestarts($eSaleNext);

		$this->assertTrue($eSaleNext['cSaleOther']->empty(), 'la composition du panier supprimé ne se propose pas');

	}

	public function testTheProductListReadsSalesOnlyThroughSelling(): void {

		foreach([TRUE, FALSE] as $observed) {

			$this->withCommercialisation($observed);

			$cProduct = \product\ProductLib::getByStructure($this->eStructure, selectSales: TRUE, page: 0);

			$this->assertTrue($cProduct->notEmpty(), 'le décor porte des produits');

			$this->assertEquals($observed, $cProduct->first()->offsetExists('eItemTotal'), $observed ?
				'avec selling, chaque produit porte ses ventes' :
				'sans commercialisation, aucune vente n\'est lue');

		}

	}

	public function testUnifyingPricesSettlesGridsOnlyThroughSelling(): void {

		foreach([TRUE, FALSE] as $observed) {

			[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily('Courge regime '.(int)$observed);

			$this->createGrid($eProductVariantFirst, 15.0);
			$this->createGrid($eProductVariantSecond, 12.0);

			$this->withCommercialisation($observed);

			$this->assertEquals($observed, \product\VariantLib::countUnifyPrices($this->reload($eProductPrincipal))['grids'] !== [], $observed ?
				'avec selling, les deux prix du client sont à trancher' :
				'sans commercialisation, aucune grille n\'est en présence');

			if($observed) {

				$eGridRetained = $this->getGrid($eProductVariantSecond);

				$fw = new \FailWatch();
				$eProductPrincipalUnified = \product\VariantLib::unifyPrices($this->reload($eProductPrincipal), ['customer-'.$this->getCustomer()['id'] => $eGridRetained['id']]);
				$this->assertTrue($fw->ok(), json_encode($fw->get()));

			} else {

				$fw = new \FailWatch();
				$eProductPrincipalUnified = \product\VariantLib::unifyPrices($this->reload($eProductPrincipal));
				$this->assertTrue($fw->ok(), 'sans commercialisation, rien n\'est à trancher : '.json_encode($fw->get()));

			}

			$this->assertTrue($eProductPrincipalUnified->notEmpty(), 'la famille passe en prix commun dans les deux cas');

			$this->assertEquals($observed ? 12.0 : 15.0, (float)$this->getGrid($eProductVariantFirst)['price'], $observed ?
				'avec selling, le prix retenu vaut pour toute la famille' :
				'sans commercialisation, chaque ligne garde le sien');

		}

	}

	public function testEnablingVariantsMovesSoldItemsOnlyThroughSelling(): void {

		foreach([TRUE, FALSE] as $observed) {

			$eProduct = $this->createProductPro('Courge axe '.(int)$observed);

			$cItem = $this->createItem($this->createSale(), $eProduct);

			$this->withCommercialisation($observed);

			$eProductPrincipal = \product\VariantLib::enable($this->reload($eProduct), \product\Product::VARIANT);

			$this->assertTrue($eProductPrincipal->notEmpty(), 'les variantes s\'activent dans les deux cas');

			$eItem = Item::model()
				->select(['productVariantOf'])
				->whereId($cItem->first()['id'])
				->get();

			$this->assertEquals($observed ? $eProductPrincipal['id'] : $eProduct['id'], $eItem['productVariantOf']['id'], $observed ?
				'avec selling, la vente passée s\'agrège sous la famille' :
				'sans commercialisation, rien ne touche à l\'article');

		}

	}

	public function testASoldUnitIsRetainedOnlyThroughSelling(): void {

		foreach([TRUE, FALSE] as $observed) {

			$eUnit = $this->createUnit('caisse '.(int)$observed);

			$this->createItemByUnit($this->createSale(), $eUnit);

			$this->withCommercialisation($observed);

			$fw = new \FailWatch();

			\product\UnitLib::delete($eUnit);

			$this->assertEquals($observed, $fw->has('Unit::deleteUsed'), $observed ?
				'avec selling, une unité vendue ne se supprime pas' :
				'sans commercialisation, la vente ne la retient plus');

		}

	}

	public function testTheStockHistoryReadsTheSaleOnlyThroughSelling(): void {

		foreach([TRUE, FALSE] as $observed) {

			[$eProduct, $eSale] = $this->createStockSold('Courge historique '.(int)$observed);

			$this->withCommercialisation($observed);

			$eStock = \product\StockLib::getByProduct($eProduct)->first();

			if($observed) {
				$this->assertEquals($eSale['id'], $eStock['eSale']['id'], 'avec selling, l\'historique porte la vente du mouvement');
			} else {
				$this->assertFalse($eStock->offsetExists('eSale'), 'sans commercialisation, l\'historique ne lit aucune vente');
			}

		}

	}

	public function testDisablingStockRemovesItsSaleLinksOnlyThroughSelling(): void {

		foreach([TRUE, FALSE] as $observed) {

			[$eProduct, $eSale] = $this->createStockSold('Courge désactivée '.(int)$observed);

			$this->withCommercialisation($observed);

			\product\StockLib::disable($this->reload($eProduct));

			$this->assertEquals(0, \product\Stock::model()->whereProduct($eProduct)->count(), 'les mouvements partent dans les deux cas');
			$this->assertEquals($observed ? 0 : 1, StockSale::model()->whereSale($eSale)->count(), $observed ?
				'avec selling, le lien part avec son mouvement' :
				'sans commercialisation, rien ne touche au lien');

		}

	}

	/**
	 * Retire selling des observateurs d'un événement de product, ou l'y remet, sans toucher aux
	 * autres packages qui y répondent : catalog répond aussi à createVariant, amap à isUsed.
	 */
	private function observe(string $event, bool $observed): void {

		$observers = \Package::getObservers();
		$packages = $this->observersInitial['lib']['product'][$event];

		$observers['lib']['product'][$event] = $observed ?
			$packages :
			array_values(array_diff($packages, ['selling']));

		\Package::setObservers($observers);

	}

	/**
	 * Retire commercialisation des applications, ou l'y remet : base/product appelle alors selling
	 * en direct, ou plus du tout.
	 */
	private function withCommercialisation(bool $open): void {

		\Lime::setApps($open ?
			$this->appsInitial :
			array_values(array_diff($this->appsInitial, ['commercialisation'])));

	}

	private function reload(\product\Product $eProduct): \product\Product {
		return \product\ProductLib::getById($eProduct['id']);
	}

	private function createGrid(\product\Product $eProduct, float $price): void {

		// Écrit sans build() : seul le prix compte ici, et Grid::price.check est éprouvé par
		// GridEmptyPrice.
		GridLib::create(new Grid([
			'structure' => $this->eStructure,
			'customer' => $this->getCustomer(),
			'group' => new CustomerGroup(),
			'product' => $this->reload($eProduct),
			'price' => $price,
			'priceInitial' => NULL
		]));

	}

	/** Un produit suivi en stock dont le dernier mouvement est rattaché à une vente. */
	private function createStockSold(string $name): array {

		$eProduct = $this->createProduct($name, [
			'unit' => $this->getUnitKg()
		]);

		\product\StockLib::enable($eProduct);
		\product\StockLib::set($this->reload($eProduct), 10.0);

		$eSale = $this->createSale();

		$eStock = new \product\Stock();
		\product\StockLib::decrement($this->reload($eProduct), 2.0, $eStock);

		StockSaleLib::create(new StockSale([
			'structure' => $this->eStructure,
			'stock' => $eStock,
			'sale' => $eSale
		]));

		return [$eProduct, $eSale];

	}

	private function getGrid(\product\Product $eProduct): Grid {

		return Grid::model()
			->select(['id', 'price'])
			->whereCustomer($this->getCustomer())
			->whereProduct($eProduct)
			->get();

	}

	/** Un article hors catalogue dans une unité que nul produit ne porte, comme le formulaire le poste. */
	private function createItemByUnit(Sale $eSale, \product\Unit $eUnit): void {

		$input = [];

		$properties = [
			'product' => '',
			'nature' => Item::GOOD,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => 'Caisse du décor',
			'packaging' => '',
			'locked' => Item::PRICE,
			'unit' => $eUnit['id'],
			'unitPrice' => 3.0,
			'unitPriceDiscount' => '',
			'number' => 1.0,
			'price' => '',
			'vatRate' => \product\ProductSetting::getVatRate($this->eStructure, $this->getVat()),
		];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();
		$cItem = ItemLib::buildFromInput($eSale, $input, TRUE);
		$this->assertTrue($fw->ok(), 'article de la vente refusé : '.json_encode($fw->get()));

		ItemLib::createCollection($eSale, $cItem);

		$this->assertEquals($eUnit['id'], Item::model()->select(['unit'])->whereId($cItem->first()['id'])->get()['unit']['id'], 'le contrôle sait trouver : l\'article porte l\'unité');

	}

	private function createProductPro(string $name): \product\Product {

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::PLANT,
			'organic' => $this->eStructure['organic'],
			'qualities' => $this->eStructure['qualities'],
			'vat' => self::VAT,
			'private' => TRUE,
			'pro' => TRUE,
			'unit' => new \product\Unit(),
			'duplicateOf' => new \product\Product()
		]);

		$fw = new \FailWatch();

		$eProduct->build(\product\ProductLib::getPropertiesCreate()($eProduct), [
			'unit' => $this->getUnitKg()['id'], 'name' => $name, 'category' => '', 'profile' => \product\Product::PLANT,
			'reference' => '', 'compositionVisibility' => '', 'plant' => '', 'variety' => '', 'packaging' => '',
			'ingredients' => '', 'frozen' => '', 'allergens' => '', 'distribution' => \product\Product::PRODUCTION, 'origin' => '',
			'additional' => '', 'description' => '', 'organic' => \product\Product::NO, 'qualities' => [], 'duplicateOf' => '',
			'pro' => 1, 'private' => 1, 'proOrPrivate' => '',
			'proPrice' => 15.0, 'proPriceDiscount' => '', 'proPackaging' => '', 'privatePrice' => 20.0,
			'privatePriceDiscount' => '', 'vat' => self::VAT, 'proOrPrivatePrice' => '',
			'proAccountNumber' => '', 'privateAccountNumber' => '', 'discountable' => 1
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::create($eProduct);

		return $this->reload($eProduct);

	}

	/** @return array [contenant, variante 1, variante 2] */
	private function createFamily(string $name, string $priceMode = \product\Product::VARIANT): array {

		$eProduct = $this->createProductPro($name);

		$eProductPrincipal = \product\VariantLib::enable($this->reload($eProduct), $priceMode);

		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation des variantes refusée');

		$eProductVariantSecond = $this->createVariant($eProductPrincipal, $name, 'Grosse');

		return [
			$this->reload($eProductPrincipal),
			$this->reload($eProduct),
			$this->reload($eProductVariantSecond)
		];

	}

	/** Une variante de plus dans une famille, par le geste de la fiche produit. */
	private function createVariant(\product\Product $eProductPrincipal, string $name, string $variety): \product\Product {

		$eProductVariant = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'variantOf' => $this->reload($eProductPrincipal),
			'unit' => new \product\Unit(),
			'duplicateOf' => new \product\Product(),
			'cProductVariant' => new \Collection()
		]);

		$fw = new \FailWatch();

		$eProductVariant->build(\product\ProductLib::getPropertiesCreate()($eProductVariant), [
			'variantOf' => $eProductPrincipal['id'],
			'profile' => \product\Product::PLANT,
			'name' => $name, 'reference' => '', 'unit' => $this->getUnitKg()['id'],
			'compositionVisibility' => '', 'variety' => $variety, 'packaging' => '',
			'ingredients' => '', 'frozen' => '', 'allergens' => '',
			'additional' => '', 'description' => '', 'duplicateOf' => '',
			'pro' => 1, 'private' => 1, 'proOrPrivate' => '',
			'proPrice' => 18.0, 'proPriceDiscount' => '', 'proPackaging' => '', 'privatePrice' => 25.0,
			'privatePriceDiscount' => '', 'proOrPrivatePrice' => '', 'discountable' => 1
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::create($eProductVariant);

		return $eProductVariant;

	}

}
?>
