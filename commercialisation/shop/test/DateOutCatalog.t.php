<?php
namespace shop;

/**
 * Les produits hors catalogue (lot 10 du chantier commercialisation, arbitrage du 19/09, réponse A) :
 *
 * - une date à catalogue n'accepte plus d'ajout de produit un par un (`Date::acceptAddOffer()`) ;
 * - une date qui prend un catalogue retire de la vente les produits choisis un par un que ce catalogue
 *   contient, sans rien annoncer avant l'enregistrement (recette du 20/09), les autres restent
 *   « Hors catalogue » ;
 * - une vente passée sur un produit retiré garde ses lignes ;
 * - une date supprimée emporte ses produits hors catalogue, que `DateLib::delete()` laissait orphelins
 *   dès que la date avait pris un catalogue.
 *
 * Décor : la boutique de `CatalogFixtureTest` (structure 7), une date directe portant trois produits
 * choisis un par un, et des catalogues créés dans la transaction de la méthode.
 *
 * Lancement : dev/test package=shop file=DateOutCatalog
 */
class DateOutCatalogTest extends \catalog\CatalogFixtureTest {

	private Shop $eShop;

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function init(): void {

		parent::init();

		\mail\MailSetting::$devSendOnly = [];

	}

	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eShop = $this->getShop();

	}

	public function testAcceptAddOffer(): void {

		$eDate = $this->createDirectDate();
		$this->assertTrue($eDate->acceptAddOffer(), 'une date directe accepte un produit de plus');

		$eDate['catalogs'] = [$this->createCatalog()['id']];
		$this->assertFalse($eDate->acceptAddOffer(), 'une date qui a pris un catalogue n\'accepte plus de produit un par un');

		$eDate['catalogs'] = [];
		$this->assertTrue($eDate->acceptAddOffer(), 'une date dont le dernier catalogue a été supprimé se remplit produit par produit');

	}

	public function testTakeCatalog(): void {

		$eDate = $this->createDirectDate();

		$eCatalog = $this->createCatalog();
		$this->createOffer($eCatalog, $this->getProduct());
		$this->createOffer($eCatalog, $this->getProductOther());

		$eCatalogOther = $this->createCatalog();
		$this->createOffer($eCatalogOther, $this->getProductThird());

		$eSale = $this->createSale($this->getCustomer(), ['shop' => $this->eShop, 'shopDate' => $eDate]);
		$this->createItem($eSale, $this->getProduct());

		// Un enregistrement qui ne touche pas aux catalogues ne retire rien
		DateLib::update($eDate, ['orderEndAt']);
		$this->assertEquals(3, $this->getDirectProducts($eDate)->count());

		$eDate['catalogs'] = [$eCatalog['id']];
		DateLib::update($eDate, ['catalogs']);

		$this->assertEquals([$this->getProductThird()['id']], $this->getDirectProducts($eDate)->getIds(), 'seul le produit absent du catalogue reste, hors catalogue');
		$this->assertEquals(1, \selling\Item::model()->whereSale($eSale)->count(), 'la vente garde sa ligne');

		// Un second catalogue retire à son tour ce qu'il contient
		$eDate['catalogs'] = [$eCatalog['id'], $eCatalogOther['id']];
		DateLib::update($eDate, ['catalogs']);

		$this->assertEquals([], $this->getDirectProducts($eDate)->getIds());

	}

	public function testReleaseCatalog(): void {

		$eDate = $this->createDirectDate();

		$eCatalog = $this->createCatalog();
		$this->createOffer($eCatalog, $this->getProduct());

		// Rester une date directe ne retire rien
		$eDate['catalogs'] = NULL;
		DateLib::update($eDate, ['catalogs']);

		$this->assertEquals(3, $this->getDirectProducts($eDate)->count());

	}

	public function testDeleteKeepsNoOffer(): void {

		$eDate = $this->createDirectDate();

		$eCatalog = $this->createCatalog();
		$this->createOffer($eCatalog, $this->getProduct());

		$eDate['catalogs'] = [$eCatalog['id']];
		DateLib::update($eDate, ['catalogs']);

		$this->assertEquals(2, $this->getDirectProducts($eDate)->count(), 'deux produits restent hors catalogue');

		DateLib::delete($eDate);

		$this->assertEquals(0, \catalog\Offer::model()->whereDate($eDate)->count(), 'une date à catalogue supprimée n\'abandonne pas ses produits hors catalogue');

	}

	public function testButtons(): void {

		$eDate = $this->createDirectDate();
		$this->assertTrue(str_contains($this->getButtons($eDate), 'offer:createCollection'), 'une date directe garde son bouton d\'ajout');

		$eDate['catalogs'] = [$this->createCatalog()['id']];
		$h = $this->getButtons($eDate);

		$this->assertFalse(str_contains($h, 'offer:createCollection'), 'une date à catalogue n\'a plus de bouton d\'ajout');

	}

	// ---- Décor

	/** Une date directe, livrée dans trois jours, qui porte les trois produits du décor choisis un par un. */
	private function createDirectDate(): Date {

		$cOffer = new \Collection();

		foreach([$this->getProduct(), $this->getProductOther(), $this->getProductThird()] as $eProduct) {
			$cOffer[] = new \catalog\Offer([
				'catalog' => new \catalog\Catalog(),
				'product' => $eProduct,
				'price' => 3.0,
				'priceInitial' => NULL
			]);
		}

		$eDate = new Date([
			'shop' => $this->eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime('-1 hour')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+2 day')),
			'deliveryDate' => date('Y-m-d', strtotime('+3 day')),
			'points' => [],
			'catalogs' => NULL,
			'source' => 'date-direct',
			'cOffer' => $cOffer
		]);

		DateLib::create($eDate);

		$eDate = DateLib::getById($eDate['id']);
		$eDate['shop'] = $this->eShop;

		return $eDate;

	}

	private function createCatalog(): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue test '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\catalog\CatalogLib::create($eCatalog);

		return $eCatalog;

	}

	private function createOffer(\catalog\Catalog $eCatalog, \product\Product $eProduct): void {

		\catalog\OfferLib::create(new \catalog\Offer([
			'structure' => $this->eStructure,
			'type' => \catalog\Offer::PRIVATE,
			'catalog' => $eCatalog,
			'product' => $eProduct,
			'price' => 4.0,
			'priceInitial' => NULL
		]));

	}

	/** Les produits choisis un par un de la date. */
	private function getDirectProducts(Date $eDate): \Collection {

		return \catalog\Offer::model()
			->select(['product'])
			->whereDate($eDate)
			->whereCatalog(NULL)
			->sort(['product' => SORT_ASC])
			->getColumn('product');

	}

	private function getButtons(Date $eDate): string {

		$eDate['nProduct'] = 3;

		return new \ReflectionMethod(DateUi::class, 'getProductsButtons')->invoke(new DateUi(), $eDate);

	}

}
?>
