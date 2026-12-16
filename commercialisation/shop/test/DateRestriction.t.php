<?php
namespace shop;

require_once __DIR__.'/ShareFixture.php';

/**
 * Les restrictions d'une offre sur l'écran d'une livraison collective (« Uniquement vendu à », « Non vendu à »,
 * `OfferUi::getLimits()`) ne nomment que les clients et les groupes de la structure qui ouvre l'écran.
 *
 * Correctif de brèche du 08/12 (chantier open-source, lot 15b-banc-d-attaque, B-animateur) : `DateLib::loadManagement()`
 * chargeait les fiches clients et les groupes restreints de toutes les offres de la date, et la structure qui anime
 * une boutique collective lisait sur la liste des produits le nom des clients auxquels chaque producteur réservait ses
 * offres. Elle ne lit pas ces fiches ailleurs (`shop/api/Share_0_1beta.a.php`). Elle lit désormais leur nombre.
 *
 * Décor en transaction : une boutique collective de F1, où F1 et F2 entrent comme productrices. Une offre de F2
 * réservée à un client de F2 et interdite à un groupe de F2, une offre de F1 réservée à un client de F1, et une
 * livraison qui porte les deux catalogues. L'écran est chargé puis rendu comme la page le fait
 * (`DateLib::loadManagement()`, puis `OfferUi::getUpdateDate()`).
 *
 * Lancement : dev/test package=shop file=DateRestriction
 */
class DateRestrictionTest extends \catalog\CatalogFixtureTest {

	use ShareFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function testTheHostReadsOnlyTheCountOfAProducerRestrictions(): void {

		$eStructureB = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureB->notEmpty(), 'la structure F2 du décor, productrice de la boutique') === FALSE) {
			return;
		}

		[$eShop, $eDate, $eCustomerA, $eCustomerB, $eCustomerGroupB] = $this->scene($eStructureB);

		foreach([[new \structure\Structure(), 'sans producteur choisi'], [$eStructureB, 'le producteur choisi']] as [$eStructureSelected, $case]) {

			[$eDateLoaded, $html] = $this->load($this->eStructure, $eShop, $eDate, $eStructureSelected);

			$this->assertFalse($eDateLoaded['cCustomer']->offsetExists($eCustomerB['id']), 'l\'animateur, '.$case.', reçoit la fiche du client réservé par son producteur');
			$this->assertFalse($eDateLoaded['cCustomerGroup']->offsetExists($eCustomerGroupB['id']), 'l\'animateur, '.$case.', reçoit le groupe de clients interdit par son producteur');
			$this->assertFalse(str_contains($html, encode($eCustomerB['name'])), 'l\'animateur, '.$case.', lit le nom du client réservé par son producteur');
			$this->assertFalse(str_contains($html, encode($eCustomerGroupB['name'])), 'l\'animateur, '.$case.', lit le nom du groupe interdit par son producteur');
			$this->assertTrue(str_contains($html, 'Uniquement vendu à 1 client'), 'l\'animateur, '.$case.', ne lit plus que l\'offre de son producteur est réservée');
			$this->assertTrue(str_contains($html, 'Non vendu à 1 groupe'), 'l\'animateur, '.$case.', ne lit plus que l\'offre de son producteur est interdite à un groupe');

		}

		[$eDateLoaded, $html] = $this->load($this->eStructure, $eShop, $eDate, new \structure\Structure());

		$this->assertTrue($eDateLoaded['cCustomer']->offsetExists($eCustomerA['id']), 'l\'animateur ne reçoit plus le client réservé de sa propre offre');
		$this->assertTrue(str_contains($html, encode($eCustomerA['name'])), 'l\'animateur ne lit plus le nom du client réservé de sa propre offre');

	}

	public function testTheProducerStillReadsItsOwnRestrictions(): void {

		$eStructureB = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureB->notEmpty(), 'la structure F2 du décor, productrice de la boutique') === FALSE) {
			return;
		}

		[$eShop, $eDate, $eCustomerA, $eCustomerB, $eCustomerGroupB] = $this->scene($eStructureB);

		$eShopB = $this->inStructure($eStructureB, fn() => ShopLib::getById($eShop['id']));
		$eShopB['cShare'] = ShareLib::getByShop($eShopB);

		$eStructureSelected = DateLib::calculateStructureSelected($eShopB, $eStructureB, FALSE, 0);
		$this->assertTrue($eStructureSelected->is($eStructureB), 'le producteur ne retombe pas sur ses propres offres');

		[$eDateLoaded, $html] = $this->inStructure($eStructureB, fn() => $this->load($eStructureB, $eShopB, $eDate, $eStructureSelected));

		$this->assertTrue($eDateLoaded['cCustomer']->offsetExists($eCustomerB['id']), 'le producteur ne reçoit plus la fiche de son client réservé');
		$this->assertTrue($eDateLoaded['cCustomerGroup']->offsetExists($eCustomerGroupB['id']), 'le producteur ne reçoit plus son groupe interdit');
		$this->assertTrue(str_contains($html, encode($eCustomerB['name'])), 'le producteur ne lit plus le nom de son client réservé');
		$this->assertTrue(str_contains($html, encode($eCustomerGroupB['name'])), 'le producteur ne lit plus le nom de son groupe interdit');
		$this->assertFalse($eDateLoaded['cCustomer']->offsetExists($eCustomerA['id']), 'le producteur reçoit la fiche du client réservé par l\'animateur');

	}

	/**
	 * Une livraison qui a une vente porte aussi les produits vendus hors de ses offres (`OfferLib::aggregateBySales()`),
	 * dont les listes d'exclusion valent NULL : les restrictions se chargent avant qu'ils rejoignent la liste.
	 */
	public function testADateWithASaleStillLoads(): void {

		$eStructureB = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureB->notEmpty(), 'la structure F2 du décor, productrice de la boutique') === FALSE) {
			return;
		}

		[$eShop, $eDate, $eCustomerA, $eCustomerB, $eCustomerGroupB] = $this->scene($eStructureB);

		$eProductSold = $this->createProduct('Produit vendu hors offre '.uniqid(), ['plant' => new \plant\Plant()]);

		$this->createItem($this->createSale($eCustomerA, [
			'shop' => $eShop,
			'shopDate' => $eDate,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => $eDate['deliveryDate'],
		]), $eProductSold);

		[$eDateLoaded, $html] = $this->load($this->eStructure, $eShop, $eDate, new \structure\Structure());

		$this->assertTrue(str_contains($html, $eProductSold['name']), 'le produit vendu hors des offres n\'est pas sur la liste de la livraison');
		$this->assertFalse(str_contains($html, encode($eCustomerB['name'])), 'l\'animateur lit le nom du client réservé par son producteur sur une livraison qui a une vente');

	}

	/** L'écran tel que la page le charge et le rend, du point de vue de `$eStructure`. */
	private function load(\structure\Structure $eStructure, Shop $eShop, Date $eDateSeed, \structure\Structure $eStructureSelected): array {

		$eDate = DateLib::getById($eDateSeed['id']);
		$eDate['shop'] = $eShop;

		DateLib::loadManagement($eStructure, $eShop, $eDate, $eStructureSelected, \structure\Member::CUSTOMER, 0, eStructureBound: $eShop->getStructureBound($eStructure));

		return [$eDate, new \catalog\OfferUi()->getUpdateDate($eStructure, $eShop, $eDate, FALSE)];

	}

	private function scene(\structure\Structure $eStructureB): array {

		$eShop = $this->createShop('Boutique collective restreinte '.uniqid(), ['shared' => TRUE, 'hasPoint' => FALSE]);

		$this->joinAsProducer($eShop, $this->eStructure);
		$this->joinAsProducer($eShop, $eStructureB);

		$eCustomerA = $this->getCustomer();

		$eCustomerB = new \selling\Customer([
			'structure' => $eStructureB,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => 'Client',
			'lastName' => 'Restreint'.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build() : il jugerait l'adresse et les coordonnées que le formulaire exige, sans rapport avec la restriction éprouvée
		$this->inStructure($eStructureB, fn() => \selling\CustomerLib::create($eCustomerB));
		$eCustomerB = $this->inStructure($eStructureB, fn() => \selling\CustomerLib::getById($eCustomerB['id']));

		$eCustomerGroupB = new \selling\CustomerGroup([
			'structure' => $eStructureB,
			'name' => 'Groupe restreint '.uniqid(),
			'type' => \selling\CustomerGroup::PRIVATE,
		]);

		// Sans build() : la restriction éprouvée ne lit le groupe que par son identifiant et son nom, et la couleur garde le défaut du schéma
		$this->inStructure($eStructureB, fn() => \selling\CustomerGroupLib::create($eCustomerGroupB));

		$eCatalogA = $this->createCatalogOffer($eShop, $this->eStructure, ['limitCustomers' => [$eCustomerA['id']]]);
		$eCatalogB = $this->createCatalogOffer($eShop, $eStructureB, ['limitCustomers' => [$eCustomerB['id']], 'excludeGroups' => [$eCustomerGroupB['id']]]);

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => new \DateTimeImmutable(\Clock::datetime())->modify('-1 day')->format('Y-m-d H:i:s'),
			'orderEndAt' => new \DateTimeImmutable(\Clock::datetime())->modify('+2 days')->format('Y-m-d H:i:s'),
			'deliveryDate' => new \DateTimeImmutable(\Clock::date())->modify('+3 days')->format('Y-m-d'),
			'points' => [],
			'catalogs' => [$eCatalogA['id'], $eCatalogB['id']],
			'source' => 'date-catalog',
		]);

		// Sans build() : il jugerait les dates de commande et de livraison saisies, que le décor fixe à des valeurs valides
		DateLib::create($eDate);

		$eShop['cShare'] = ShareLib::getByShop($eShop);

		return [$eShop, $eDate, $eCustomerA, $eCustomerB, $eCustomerGroupB];

	}

	/** Un catalogue de `$eStructure`, sa gamme dans la boutique, et une offre dont `$limits` dit les restrictions. */
	private function createCatalogOffer(Shop $eShop, \structure\Structure $eStructure, array $limits): \catalog\Catalog {

		$eProduct = $this->createProduct('Produit restreint '.uniqid(), ['structure' => $eStructure, 'plant' => new \plant\Plant()]);

		$eCatalog = new \catalog\Catalog([
			'structure' => $eStructure,
			'name' => 'Catalogue restreint '.uniqid(),
			'type' => \catalog\Catalog::PRIVATE,
			'availability' => \catalog\Catalog::CUSTOM,
		]);

		// Sans build() : il ne jugerait que le nom, le type et la disponibilité, que le décor pose valides
		$this->inStructure($eStructure, fn() => \catalog\CatalogLib::create($eCatalog));

		$eOffer = new \catalog\Offer($limits + [
			'structure' => $eStructure,
			'type' => \catalog\Offer::PRIVATE,
			'shop' => new Shop(),
			'date' => new Date(),
			'catalog' => $eCatalog,
			'product' => $eProduct,
			'price' => 1.0,
			'priceInitial' => NULL,
		]);

		// Sans build() : le panneau de l'offre borne ses listes à la structure (`CustomerLib::buildCollection()`), et le décor n'y met que les siens
		$this->inStructure($eStructure, fn() => \catalog\OfferLib::create($eOffer));

		// Sans build() : il jugerait le catalogue parmi ceux que le formulaire propose, et le décor prend celui qu'il vient de poser
		RangeLib::create(new Range([
			'shop' => $eShop,
			'structure' => $eStructure,
			'catalog' => $eCatalog,
			'department' => new Department(),
			'status' => Range::MANUAL,
			'cDate' => new \Collection(),
		]));

		return $eCatalog;

	}

}
?>
