<?php
namespace catalog;

/**
 * Ce que base/product fait aux offres de catalogue (lot B3b-1 du découplage de la commercialisation),
 * avec catalog puis sans lui : la version publique n'a pas ce package, et le geste sur le produit doit
 * alors aboutir sans toucher à aucune offre.
 *
 * Le détail de ce que chaque geste fait aux offres est éprouvé par OfferVariant : ici, chaque cas
 * rejoue le même geste sur deux décors identiques, le premier avec catalog pour que le contrôle
 * sache trouver, le second sans lui.
 *
 * Deux voies, selon que base/product appelle catalog en direct ou par un événement. Un appel direct
 * se garde par `StructureSetting::hasCommercialisationApp()` : son absence se simule en retirant
 * commercialisation de `\Lime::getApps()`, après les décors. Un événement gardé (createVariant,
 * synchronizeDependencies, isUsed, unifyPrices) se simule en retirant catalog de
 * `\Package::getObservers()`. Les deux listes sont rendues en tearDown() (précédent :
 * `commercialisation/selling/test/ConfigurationEvent.t.php`).
 *
 * Isolation : \dev\TransactionTest ouvre une transaction par méthode et l'annule en tearDown().
 *
 * Lancement : dev/test package=catalog file=ProductEvent
 */
class ProductEventTest extends CatalogFixtureTest {

	/** Taux de TVA 5,5 % */
	const VAT = 2;

	private array $observersInitial = [];
	private array $appsInitial = [];

	protected function getTransactionModel(): \ModuleModel {
		return new OfferModel();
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

	public function testANewVariantJoinsTheCatalogueOnlyThroughCatalog(): void {

		foreach([TRUE, FALSE] as $observed) {

			[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily('Courge naissance '.(int)$observed);
			$eCatalog = $this->createCatalog('Catalogue naissance '.(int)$observed);

			$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
				'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
			]);

			$this->observe('createVariant', $observed);

			$eProductVariantNew = $this->createVariant($eProductPrincipal, 'Courge naissance '.(int)$observed, 'Petite');

			$this->assertTrue($eProductVariantNew->notEmpty(), 'la variante naît dans les deux cas');

			$this->assertEquals($observed, $this->getOffer($eCatalog, $eProductVariantNew)->notEmpty(), $observed ?
				'avec catalog, la variante rejoint le catalogue de sa famille' :
				'sans catalog, aucune offre ne naît');

		}

	}

	public function testTheProductPriceReachesItsOffersOnlyThroughCatalog(): void {

		foreach([TRUE, FALSE] as $observed) {

			$eProduct = $this->createProductPro('Courge prix '.(int)$observed);
			$eCatalog = $this->createCatalog('Catalogue prix '.(int)$observed);

			// Au prix du produit, l'offre déclare le suivre
			$this->createOffers($eCatalog, [0 => $eProduct['id']], [
				'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
			]);

			$this->assertEquals(Offer::PRODUCT, $this->getOffer($eCatalog, $eProduct)['priceSource'], 'le contrôle sait trouver : l\'offre suit le prix du produit');

			$this->observe('synchronizeDependencies', $observed);

			$this->updatePrivatePrice($eProduct, 33.0);

			$this->assertEquals($observed ? 33.0 : 20.0, (float)$this->getOffer($eCatalog, $eProduct)['price'], $observed ?
				'avec catalog, l\'offre reprend le prix écrit' :
				'sans catalog, l\'offre garde le sien');

		}

	}

	public function testAnOfferRetainsTheProductOnlyThroughCatalog(): void {

		$eProduct = $this->createProductPro('Courge usage');
		$eCatalog = $this->createCatalog('Catalogue usage');

		$this->createOffers($eCatalog, [0 => $eProduct['id']], [
			'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
		]);

		$this->assertTrue(\product\ProductLib::isUsed($eProduct), 'un produit au catalogue est retenu');
		$this->assertFalse(\product\ProductLib::isUsed($this->createProductPro('Courge libre')), 'un produit sans offre ne l\'est pas');

		$this->observe('isUsed', FALSE);

		$this->assertFalse(\product\ProductLib::isUsed($eProduct), 'sans catalog, l\'offre ne retient plus le produit');

	}

	/**
	 * Retenu par son offre, le produit passe en supprimé dans les deux cas : isUsed, événement gardé, répond
	 * encore par catalog quand la commercialisation est retirée de la liste des applications. L'événement ne part
	 * qu'avec le package analyze (`ProductLib::isUsed()`) : la copie publique, qui ne l'a pas, ne demande plus rien à
	 * personne sans commercialisation, et la ligne quitte la base.
	 */
	public function testDeletingAProductRemovesItsOffersOnlyThroughCatalog(): void {

		foreach([TRUE, FALSE] as $observed) {

			$eProduct = $this->createProductPro('Courge suppression '.(int)$observed);
			$eCatalog = $this->createCatalog('Catalogue suppression '.(int)$observed);

			$this->createOffers($eCatalog, [0 => $eProduct['id']], [
				'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
			]);

			$this->withCommercialisation($observed);

			\product\ProductLib::delete($this->reload($eProduct));

			if($observed or \structure\StructureSetting::hasAnalyzePackage()) {
				$this->assertEquals(\product\Product::DELETED, $this->reload($eProduct)['status'], 'retenu par son offre, le produit passe en supprimé dans les deux cas');
			} else {
				$this->assertTrue($this->reload($eProduct)->empty(), 'sans analyze ni commercialisation, rien ne retient le produit, qui quitte la base');
			}

			$this->assertEquals($observed, $this->getOffer($eCatalog, $eProduct)->empty(), $observed ?
				'avec catalog, son offre part avec lui' :
				'sans commercialisation, rien ne touche à l\'offre');

		}

	}

	public function testEnablingVariantsCreatesTheHeadOnlyThroughCatalog(): void {

		foreach([TRUE, FALSE] as $observed) {

			$eProduct = $this->createProductPro('Courge activation '.(int)$observed);
			$eCatalog = $this->createCatalog('Catalogue activation '.(int)$observed);

			$this->createOffers($eCatalog, [0 => $eProduct['id']], [
				'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
			]);

			$this->withCommercialisation($observed);

			$eProductPrincipal = \product\VariantLib::enable($this->reload($eProduct), \product\Product::VARIANT);

			$this->assertTrue($eProductPrincipal->notEmpty(), 'les variantes s\'activent dans les deux cas');

			$this->assertEquals($observed, $this->getOffer($eCatalog, $eProductPrincipal)->notEmpty(), $observed ?
				'avec catalog, la tête naît dans le catalogue' :
				'sans commercialisation, aucune tête');

		}

	}

	public function testUnifyingPricesRealignsTheHeadOnlyThroughCatalog(): void {

		foreach([TRUE, FALSE] as $observed) {

			[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily('Courge regime '.(int)$observed);
			$eCatalog = $this->createCatalog('Catalogue regime '.(int)$observed);

			$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
				'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
			]);

			$this->assertEquals(NULL, $this->getOffer($eCatalog, $eProductPrincipal)['priceSource'], 'le contrôle sait trouver : en prix propre, la tête ne porte aucun prix');

			$this->observe('unifyPrices', $observed);

			\product\VariantLib::unifyPrices($this->reload($eProductPrincipal));

			$this->assertEquals($observed ? Offer::PRODUCT : NULL, $this->getOffer($eCatalog, $eProductPrincipal)['priceSource'], $observed ?
				'avec catalog, la tête passée en prix commun suit son contenant' :
				'sans catalog, elle reste sans prix');

		}

	}

	public function testSeparatingPricesRealignsTheHeadOnlyThroughCatalog(): void {

		foreach([TRUE, FALSE] as $observed) {

			[$eProductPrincipal, $eProductVariantFirst] = $this->createFamily('Courge separation '.(int)$observed, \product\Product::SHARED);
			$eCatalog = $this->createCatalog('Catalogue separation '.(int)$observed);

			$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id']], [
				'available' => [0 => ''], 'price' => [0 => 20.0], 'priceDiscount' => [0 => '']
			]);

			$this->assertEquals(Offer::PRODUCT, $this->getOffer($eCatalog, $eProductPrincipal)['priceSource'], 'le contrôle sait trouver : en prix commun, la tête suit son contenant');

			$this->withCommercialisation($observed);

			\product\VariantLib::separatePrices($this->reload($eProductPrincipal));

			$this->assertEquals($observed ? NULL : Offer::PRODUCT, $this->getOffer($eCatalog, $eProductPrincipal)['priceSource'], $observed ?
				'avec catalog, la tête revenue en prix propre n\'en porte plus' :
				'sans commercialisation, elle garde le prix commun');

		}

	}

	public function testAProductLeavingItsFamilyDetachesItsOfferOnlyThroughCatalog(): void {

		foreach([TRUE, FALSE] as $observed) {

			[$eProductPrincipal, $eProductVariantFirst, $eProductVariantSecond] = $this->createFamily('Courge sortie '.(int)$observed, \product\Product::SHARED);
			$eCatalog = $this->createCatalog('Catalogue sortie '.(int)$observed);

			$this->createOffers($eCatalog, [0 => $eProductVariantFirst['id'], 1 => $eProductVariantSecond['id']], [
				'available' => [0 => '', 1 => ''], 'price' => [0 => 7.5, 1 => 7.5], 'priceDiscount' => [0 => '', 1 => '']
			]);

			$this->assertTrue($this->getOffer($eCatalog, $eProductVariantSecond)['variantOf']->notEmpty(), 'le contrôle sait trouver : la ligne est rattachée avant le geste');

			$this->withCommercialisation($observed);

			$eProductVariant = $this->reload($eProductVariantSecond);

			$fw = new \FailWatch();
			$eProductVariant->build(['variantOf'], ['variantOf' => ''], new \PropertyList('update'));

			$this->assertTrue($fw->ok(), json_encode($fw->get()));

			\product\ProductLib::update($eProductVariant, ['variantOf']);

			$this->assertEquals($observed, $this->getOffer($eCatalog, $eProductVariantSecond)['variantOf']->empty(), $observed ?
				'avec catalog, la ligne se détache de la famille quittée' :
				'sans commercialisation, rien ne touche à son rattachement');

		}

	}

	/**
	 * Retire catalog des observateurs d'un événement de product, ou l'y remet, sans toucher aux
	 * autres packages qui y répondent : analyze répond aussi à isUsed.
	 */
	private function observe(string $event, bool $observed): void {

		$observers = \Package::getObservers();
		$packages = $this->observersInitial['lib']['product'][$event];

		$observers['lib']['product'][$event] = $observed ?
			$packages :
			array_values(array_diff($packages, ['catalog']));

		\Package::setObservers($observers);

	}

	/**
	 * Retire commercialisation des applications, ou l'y remet : base/product appelle alors catalog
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

	/** Rejoue product.p.php doUpdate sur le seul prix particulier. */
	private function updatePrivatePrice(\product\Product $eProduct, float $price): void {

		$eProduct = $this->reload($eProduct);

		$fw = new \FailWatch();

		$l = new \PropertyList('update');
		$eProduct->build(['privatePrice', 'privatePriceDiscount'], ['privatePrice' => $price, 'privatePriceDiscount' => ''], $l);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\product\ProductLib::update($eProduct, $l->getBuilt());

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

	/** Rejoue catalog.p.php doCreate. */
	private function createCatalog(string $name): Catalog {

		$eCatalog = new Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(CatalogLib::getPropertiesCreate(), ['name' => $name, 'type' => Catalog::PRIVATE, 'availability' => Catalog::CUSTOM], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		CatalogLib::create($eCatalog);

		// Offer::getSelection() résout le catalogue par CatalogLib::ask(), mémoïsé par structure :
		// un catalogue créé après la première lecture y serait invisible.
		new \ReflectionProperty(CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	/** Rejoue offer.p.php doCreateCollection sur un catalogue. */
	private function createOffers(Catalog $eCatalog, array $products, array $input): void {

		$fw = new \FailWatch();

		$cProduct = \product\ProductLib::getForType($this->eStructure, $eCatalog['type']);
		$cOffer = OfferLib::prepareCollection($eCatalog, $cProduct, $products, $input);

		if($fw->ok()) {
			OfferLib::createCollection($eCatalog, $cOffer);
		}

		// Une ligne refusée par buildIndex() ne produit pas d'offre, et « pas d'offre » se lit
		// exactement comme le cas sans observateur : le vert pour la mauvaise raison.
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

	}

	private function getOffer(Catalog $eCatalog, \product\Product $eProduct): Offer {

		return Offer::model()
			->select(Offer::getSelection())
			->whereCatalog($eCatalog)
			->whereProduct($eProduct)
			->get();

	}

}
?>
