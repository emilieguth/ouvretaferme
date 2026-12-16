<?php
namespace shop;

require_once __DIR__.'/ShareFixture.php';

/**
 * La bascule d'une boutique personnelle en boutique collective (lot 9 du chantier commercialisation,
 * planche validée le 20/09) : `ShopLib::share()`, et le relevé que le panneau affiche avant de la
 * déclencher, `ShopLib::getShareSummary()`.
 *
 * Ce qui est éprouvé tient à ce qu'une boutique collective ne lit plus les mêmes liens qu'une
 * personnelle : elle sert les catalogues des participations et non les catalogues de ses dates, et
 * la liste d'une livraison groupe les commandes par `sharedCustomer`. Une bascule qui ne reprendrait
 * pas ces deux liens viderait les livraisons en cours sans rien signaler.
 *
 * Décor : la structure 7 de `CatalogFixtureTest`, une boutique personnelle, ses livraisons à venir
 * (l'une à catalogue, deux directes) et une livraison passée, témoin de ce que la bascule ne touche
 * pas. Tout est posé dans la transaction de la méthode.
 *
 * Lancement : dev/test package=shop file=ShareShop
 */
class ShareShopTest extends \catalog\CatalogFixtureTest {

	use ShareFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function testSummaryCountsUpcomingOnly(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());

		$eCatalog = $this->createCatalog();
		$eDateCatalog = $this->createDate($eShop, 3, [$eCatalog['id']]);
		$eDateDirect = $this->createDate($eShop, 5, NULL, [$this->getProduct(), $this->getProductOther()]);
		$this->createDate($eShop, -3, NULL, [$this->getProduct()]);

		$summary = ShopLib::getShareSummary($eShop);

		$this->assertEquals([$eDateCatalog['id'], $eDateDirect['id']], $summary['cDate']->getIds(), 'le relevé ne porte que les livraisons à venir');
		$this->assertEquals(2, $summary['dates']);
		$this->assertEquals(2, $summary['outCatalogOffers'], 'les produits choisis un par un de la livraison passée ne comptent pas');
		$this->assertEquals([$eCatalog['id']], $summary['cCatalog']->getIds());
		$this->assertTrue($summary['hasCatalogToShare'], 'une livraison sur catalogue ouvre la bascule');

	}

	public function testShareKeepsCatalogDates(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());

		$eCatalog = $this->createCatalog();
		$eDate = $this->createDate($eShop, 3, [$eCatalog['id']]);

		ShopLib::share($eShop);

		$this->assertTrue(ShopLib::getById($eShop['id'])['shared'], 'la boutique est collective');
		$this->assertEquals(1, Share::model()->whereShop($eShop)->whereStructure($this->eStructure)->count(), 'la propriétaire y est un producteur comme un autre');

		$cRange = Range::model()->select(['catalog', 'status'])->whereShop($eShop)->getCollection();

		$this->assertEquals([$eCatalog['id']], $cRange->getColumnCollection('catalog')->getIds(), 'le catalogue déjà servi est rattaché à la boutique');
		$this->assertEquals([Range::AUTO], array_values(array_unique($cRange->getColumn('status'))), 'et il sera proposé aux livraisons suivantes');

		$this->assertEquals([$eCatalog['id']], DateLib::getById($eDate['id'])['catalogs'], 'la livraison garde son catalogue');

	}

	public function testShareDeletesOutCatalogOffers(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());

		$eCatalog = $this->createCatalog();
		$eDateCatalog = $this->createDate($eShop, 3, [$eCatalog['id']]);
		$eDateDirect = $this->createDate($eShop, 5, NULL, [$this->getProduct(), $this->getProductOther()]);

		ShopLib::share($eShop);

		$this->assertEquals(0, \catalog\Offer::model()->whereDate('IN', [$eDateCatalog['id'], $eDateDirect['id']])->count(), 'les produits choisis un par un sont effacés des livraisons à venir');

		$cRange = Range::model()->select(['catalog'])->whereShop($eShop)->getCollection();

		$this->assertEquals([$eCatalog['id']], $cRange->getColumnCollection('catalog')->getIds(), 'la bascule ne crée aucun catalogue : seul celui déjà servi est rattaché à la boutique');

		$this->assertEquals([$eCatalog['id']], DateLib::getById($eDateCatalog['id'])['catalogs'], 'la livraison sur catalogue garde le sien');
		$this->assertEquals([$eCatalog['id']], DateLib::getById($eDateDirect['id'])['catalogs'], 'et celle qui n\'en avait pas sert le catalogue de la boutique plutôt que de rester vide');

	}

	public function testShareNeedsOneCatalogDate(): void {

		$eShopWithout = $this->createShop('Boutique sans catalogue '.uniqid());
		$this->createDate($eShopWithout, 3, NULL, [$this->getProduct()]);

		$this->assertFalse(ShopLib::hasCatalogToShare($eShopWithout), 'une boutique dont les livraisons à venir n\'ont aucun catalogue ne perdrait que des produits');
		$this->assertFalse($eShopWithout->acceptShareCatalog(), 'et l\'action le refuse, pas seulement l\'écran');
		$this->assertFalse(ShopLib::getShareSummary($eShopWithout)['hasCatalogToShare'], 'le panneau le sait avant de proposer le geste');

		$eShopMixed = $this->createShop('Boutique mêlée '.uniqid());
		$this->createDate($eShopMixed, 3, NULL, [$this->getProduct()]);
		$this->createDate($eShopMixed, 5, [$this->createCatalog()['id']]);

		$this->assertTrue(ShopLib::hasCatalogToShare($eShopMixed), 'une seule livraison sur catalogue suffit');

		$eShopEmptied = $this->createShop('Boutique vidée '.uniqid());
		$this->createDate($eShopEmptied, 3, []);

		$this->assertFalse(ShopLib::hasCatalogToShare($eShopEmptied), 'une liste de catalogues vide n\'est pas un catalogue');

		$eShopUpcomingNone = $this->createShop('Boutique sans livraison à venir '.uniqid());

		$this->assertTrue(ShopLib::hasCatalogToShare($eShopUpcomingNone), 'une boutique sans livraison à venir n\'a rien à convertir et bascule');

		$this->createDate($eShopUpcomingNone, -3, NULL, [$this->getProduct()]);

		$this->assertTrue(ShopLib::hasCatalogToShare($eShopUpcomingNone), 'une livraison passée ne pèse pas dans la règle');

	}

	public function testShareLeavesPastDateAlone(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());

		$this->createDate($eShop, 3, NULL, [$this->getProduct()]);
		$eDatePast = $this->createDate($eShop, -3, NULL, [$this->getProductOther()]);

		$eSalePast = $this->createShopSale($eShop, $eDatePast, \selling\Sale::DELIVERED);

		ShopLib::share($eShop);

		$this->assertEquals(NULL, DateLib::getById($eDatePast['id'])['catalogs'], 'une livraison passée reste une livraison directe');
		$this->assertEquals(1, \catalog\Offer::model()->whereDate($eDatePast)->count(), 'et garde ses produits');
		$this->assertTrue(\selling\SaleLib::getById($eSalePast['id'])['sharedCustomer']->empty(), 'sa commande n\'est pas rattachée à un client de la boutique');

	}

	public function testShareNamesSharedCustomer(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());

		$eDate = $this->createDate($eShop, 3, NULL, [$this->getProduct()]);

		$eSale = $this->createShopSale($eShop, $eDate, \selling\Sale::CONFIRMED);

		ShopLib::share($eShop);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals($eSale['customer']['id'], $eSale['sharedCustomer']['id'], 'la liste de la livraison groupe les commandes par ce client');
		$this->assertFalse($eSale['shopShared'], 'et cette colonne reste ce qu\'elle dit : la commande est d\'avant la bascule');

	}

	public function testFrozenSaleKeepsItsRegime(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());

		$eDate = $this->createDate($eShop, 3, NULL, [$this->getProduct()]);
		$eSale = $this->createShopSale($eShop, $eDate, \selling\Sale::CONFIRMED);

		$eSale['shop'] = $eShop;
		$eSale['shopDate'] = $eDate;

		$this->assertTrue($eSale->hasShopRegime(), 'avant la bascule, la commande est du régime de sa boutique');
		$this->assertTrue($eSale->acceptUpdateByCustomer(), 'et son client la modifie encore');

		ShopLib::share($eShop);

		$eSale['shop'] = ShopLib::getById($eShop['id']);

		$this->assertFalse($eSale->isSharedRegime(), 'la commande garde le régime sous lequel elle a été passée');
		$this->assertFalse($eSale->hasShopRegime(), 'que la boutique ne partage plus');
		$this->assertFalse($eSale->acceptUpdateByCustomer(), 'son client ne la modifie donc plus');
		$this->assertFalse($eSale->acceptUpdatePaymentByCustomer(), 'ni son mode de règlement');

	}

	public function testFrozenSaleIsReadAlone(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());

		$eDate = $this->createDate($eShop, 3, NULL, [$this->getProduct()]);
		$eSale = $this->createShopSale($eShop, $eDate, \selling\Sale::CONFIRMED);

		ShopLib::share($eShop);

		$eShop = ShopLib::getById($eShop['id']);

		[$eSaleReference, $cSale] = SaleLib::getWriteSaleForDate($eShop, $eDate, SaleLib::getReference($eSale));

		$this->assertEquals($eSale['id'], $eSaleReference['id'], 'la commande d\'avant la bascule se relit par son lien de confirmation');
		$this->assertEquals([$eSale['id']], $cSale->getColumn('id'), 'et se lit seule, comme au jour où elle a été passée');

	}

	public function testFrozenSaleIsRefusedByUpdate(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());

		$eDate = $this->createDate($eShop, 3, NULL, [$this->getProduct()]);
		$eSale = $this->createShopSale($eShop, $eDate, \selling\Sale::BASKET);

		ShopLib::share($eShop);

		[$eSaleReference, $cSale] = SaleLib::getWriteSaleForDate(ShopLib::getById($eShop['id']), $eDate, SaleLib::getReference($eSale));

		$refused = FALSE;

		try {
			SaleLib::updateForShop($eSaleReference, $cSale, $this->getUser(), []);
		} catch(\Exception $e) {
			$refused = ($e->getMessage() === 'Shop regime security');
		}

		$this->assertTrue($refused, 'un POST sur une commande d\'avant la bascule est refusé par le serveur, pas seulement absent de l\'écran');

	}

	public function testFrozenSaleIsNotAttachedToMother(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());

		$eDate = $this->createDate($eShop, 3, NULL, [$this->getProduct()]);
		$eSale = $this->createShopSale($eShop, $eDate, \selling\Sale::CONFIRMED);

		ShopLib::share($eShop);

		$eShop = ShopLib::getById($eShop['id']);
		$eShop['ccPoint'] = PointLib::getByStructure($this->eStructure);
		$eDate['shop'] = $eShop;

		$cSale = SaleLib::getCurrentSalesForDateShared($eShop, $eDate, $this->getUser(), $this->getCustomer(), new \Collection([$this->eStructure['id'] => $this->getCustomer()]));

		$this->assertTrue(\selling\SaleLib::getById($eSale['id'])['sharedParent']->empty(), 'la commande d\'avant la bascule n\'est pas rattachée à une commande collective neuve');
		$this->assertFalse(in_array($eSale['id'], $cSale->getColumn('id')), 'et le panier du client ne la reprend pas');

	}

	public function testUnshareSummaryCountsEmptiedDates(): void {

		$this->requireStructureForeign();

		$eShop = $this->createShop('Boutique à rendre personnelle '.uniqid());

		$eCatalogOwned = $this->createCatalog();
		$eDateKept = $this->createDate($eShop, 3, [$eCatalogOwned['id']]);
		$eDateEmptied = $this->createDate($eShop, 5, NULL, [$this->getProduct()]);

		ShopLib::share($eShop);

		// La bascule a rendu la livraison directe dépendante d'un catalogue : les éléments du décor
		// portent encore ce qu'ils valaient avant, et un rattachement lit leurs catalogues
		$eCatalogGuest = $this->joinGuest($eShop, [DateLib::getById($eDateKept['id']), DateLib::getById($eDateEmptied['id'])]);

		$summary = ShopLib::getUnshareSummary(ShopLib::getById($eShop['id']));

		$this->assertEquals(1, $summary['producers'], 'le producteur invité quitte la boutique, la propriétaire non');
		$this->assertEquals([$eCatalogGuest['id']], array_values(array_diff($summary['cDate'][$eDateEmptied['id']]['catalogs'], $summary['catalogsOwned'])), 'la livraison des produits choisis à la main ne tient plus que par le catalogue de l\'invité');
		$this->assertEquals(0, $summary['emptied'], 'aucune livraison n\'est vidée tant que le catalogue de la bascule y reste');

		DateLib::updateCatalogsOwned(new \Collection([DateLib::getById($eDateEmptied['id'])]), [$eCatalogGuest['id']]);

		$summary = ShopLib::getUnshareSummary(ShopLib::getById($eShop['id']));

		$this->assertEquals(1, $summary['emptied'], 'une livraison qui ne tient que par le catalogue de l\'invité n\'aura plus aucun produit');

	}

	public function testUnshareKeepsOwnedCatalogsAndPastDates(): void {

		$this->requireStructureForeign();

		$eShop = $this->createShop('Boutique à rendre personnelle '.uniqid());

		$eCatalogOwned = $this->createCatalog();
		$eDate = $this->createDate($eShop, 3, [$eCatalogOwned['id']]);
		$eDatePast = $this->createDate($eShop, -3, [$eCatalogOwned['id']]);

		ShopLib::share($eShop);

		$eCatalogGuest = $this->joinGuest($eShop, [DateLib::getById($eDate['id']), DateLib::getById($eDatePast['id'])]);

		ShopLib::unshare(ShopLib::getById($eShop['id']));

		$this->assertFalse(ShopLib::getById($eShop['id'])['shared'], 'la boutique est de nouveau personnelle');

		$this->assertEquals([$eCatalogOwned['id']], DateLib::getById($eDate['id'])['catalogs'], 'la livraison à venir ne garde que le catalogue de la propriétaire');
		$this->assertEquals($this->sortIds([$eCatalogOwned['id'], $eCatalogGuest['id']]), $this->sortIds(DateLib::getById($eDatePast['id'])['catalogs']), 'la livraison passée garde tout ce qu\'elle a servi, elle est le compte-rendu de ses commandes');

	}

	public function testUnshareRemovesSharesAndRanges(): void {

		$this->requireStructureForeign();

		$eShop = $this->createShop('Boutique à rendre personnelle '.uniqid());

		$this->createDate($eShop, 3, NULL, [$this->getProduct()]);

		ShopLib::share($eShop);

		$this->joinGuest($eShop, []);

		ShopLib::unshare(ShopLib::getById($eShop['id']));

		$this->assertEquals(0, Share::model()->whereShop($eShop)->count(), 'plus aucune participation, celle de la propriétaire comprise');
		$this->assertEquals(0, Range::model()->whereShop($eShop)->count(), 'ni aucun rattachement de catalogue');
		$this->assertEquals(0, ShareLib::getByShop($eShop)->count(), 'et la mémoïsation des participations ne rend plus celles d\'avant le retour');

	}

	public function testWaitingCardPaymentBlocksUntilPaid(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());
		$eDate = $this->createDate($eShop, 3, NULL, [$this->getProduct()]);

		$eSale = $this->createShopSale($eShop, $eDate, \selling\Sale::BASKET);
		$checkoutId = $this->createCardPayment($eSale);

		$this->assertEquals(1, ShopLib::getShareSummary($eShop)['waitingCard'], 'le panneau compte la commande qui attend son paiement par carte');
		$this->assertFalse(ShopLib::getById($eShop['id'])->acceptCutPayment(), 'la bascule est refusée tant que le client paie');

		// Stripe règle la carte, comme le webhook : le geste « Payé » ne passe plus une carte en ligne payée à la main
		$paymentIntentId = 'pi_test_'.uniqid();
		\payment\PaymentOnlineLib::associateCheckoutExternalId($this->eStructure, $checkoutId, $paymentIntentId);
		\payment\PaymentOnlineLib::payByPaymentIntentId(\selling\SaleLib::getById($eSale['id']), $paymentIntentId, 10.0);

		$this->assertTrue(ShopLib::getById($eShop['id'])->acceptCutPayment(), 'le paiement réglé ouvre la bascule');

	}

	public function testWaitingCardPaymentBlocksUntilExpired(): void {

		$eShop = $this->createShop('Boutique à rendre personnelle '.uniqid());
		$eDate = $this->createDate($eShop, 3, NULL, [$this->getProduct()]);

		ShopLib::share($eShop);

		$eSale = $this->createShopSale($eShop, $eDate, \selling\Sale::BASKET);
		$this->createCardPayment($eSale);

		$this->assertEquals(1, ShopLib::getUnshareSummary(ShopLib::getById($eShop['id']))['waitingCard'], 'le retour compte aussi la commande qui attend');
		$this->assertFalse(ShopLib::getById($eShop['id'])->acceptCutPayment(), 'le retour coupe aussi le paiement, il est refusé de la même façon');

		\selling\SaleLib::updatePreparationStatus($eSale, \selling\Sale::EXPIRED);

		$this->assertTrue(ShopLib::getById($eShop['id'])->acceptCutPayment(), 'le panier abandonné ne retient plus rien');

	}

	public function testWaitingOfflinePaymentDoesNotBlock(): void {

		$eShop = $this->createShop('Boutique à basculer '.uniqid());
		$eDate = $this->createDate($eShop, 3, NULL, [$this->getProduct()]);

		$eSale = $this->createShopSale($eShop, $eDate, \selling\Sale::BASKET);

		\payment\PaymentTransactionLib::createForTransaction($eSale, new \payment\Payment([
			'method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH),
			'status' => \payment\Payment::NOT_PAID
		]));

		$this->assertTrue(ShopLib::getById($eShop['id'])->acceptCutPayment(), 'seul un paiement par carte en cours retient la bascule');

	}

	// ---- Décor

	/**
	 * Le paiement que pose `SaleLib::createCardPayment()` quand le client part chez Stripe, sans
	 * l'appel à Stripe : c'est l'identifiant de session qui le distingue d'un paiement en attente.
	 */
	private function createCardPayment(\selling\Sale $eSale): string {

		$checkoutId = 'cs_test_'.uniqid();

		\payment\PaymentTransactionLib::createForTransaction($eSale, new \payment\Payment([
			'method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::ONLINE_CARD),
			'status' => \payment\Payment::NOT_PAID,
			'onlineCheckoutId' => $checkoutId
		]));

		return $checkoutId;

	}

	/**
	 * Un producteur invité sur une boutique collective : sa participation, son catalogue et le
	 * rattachement qui le sert sur les livraisons données.
	 *
	 * @return \catalog\Catalog le catalogue de l'invité, celui que le retour doit retirer
	 */
	private function joinGuest(\shop\Shop $eShop, array $dates): \catalog\Catalog {

		$eStructureGuest = $this->getStructureForeign();

		$eCatalog = $this->createCatalog('Catalogue de l\'invité '.uniqid(), $eStructureGuest);

		$this->joinAsProducer($eShop, $eStructureGuest);

		// Le rattachement est une ligne de l'invité, qui l'écrit
		$this->inStructure($eStructureGuest, fn() => RangeLib::create(new Range([
			'shop' => $eShop,
			'structure' => $eStructureGuest,
			'catalog' => $eCatalog,
			'status' => Range::AUTO,
			'department' => new Department(),
			'cDate' => new \Collection($dates)
		])));

		return $eCatalog;

	}

	/**
	 * `$catalogs` NULL pose une livraison directe, un tableau une livraison à catalogue. `$cProduct`
	 * y accroche des produits choisis un par un, ce que seule une livraison directe accepte.
	 */
	private function createDate(\shop\Shop $eShop, int $days, ?array $catalogs, array $products = []): Date {

		$cOffer = new \Collection();

		foreach($products as $eProduct) {
			$cOffer[] = new \catalog\Offer([
				'catalog' => new \catalog\Catalog(),
				'product' => $eProduct,
				'price' => 3.0,
				'priceInitial' => NULL
			]);
		}

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime(($days - 4).' day')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime(($days - 1).' day')),
			'deliveryDate' => date('Y-m-d', strtotime($days.' day')),
			'points' => [],
			'catalogs' => $catalogs,
			'source' => ($catalogs === NULL) ? 'date-direct' : 'date-catalog',
			'cOffer' => $cOffer
		]);

		DateLib::create($eDate);

		return $eDate;

	}

	private function createCatalog(string $name = '', \structure\Structure $eStructure = new \structure\Structure()): \catalog\Catalog {

		if($eStructure->empty()) {
			$eStructure = $this->eStructure;
		}

		$eCatalog = new \catalog\Catalog(['structure' => $eStructure]);

		$fw = new \FailWatch();

		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), [
			'name' => ($name === '') ? 'Catalogue du décor '.uniqid() : $name,
			'type' => \catalog\Catalog::PRIVATE,
			'availability' => \catalog\Catalog::CUSTOM
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		// Le catalogue est une ligne de sa structure, qui l'écrit
		$this->inStructure($eStructure, fn() => \catalog\CatalogLib::create($eCatalog));

		return $eCatalog;

	}

	private function createShopSale(\shop\Shop $eShop, Date $eDate, string $status): \selling\Sale {

		return parent::createSale(new \selling\Customer(), [
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopShared' => FALSE,
			'preparationStatus' => $status,
			'deliveredAt' => $eDate['deliveryDate']
		]);

	}

	private function sortIds(array $ids): array {

		sort($ids);

		return $ids;

	}

}
?>
