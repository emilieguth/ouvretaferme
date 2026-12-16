<?php
namespace shop;

/**
 * La vente qui porte la part due d'une souscription d'AMAP devant les tâches de la boutique qui
 * sortent une vente du panier (lot garde-boutique-part-due).
 *
 * L'adhérent commande des achats en plus sur la date de sa distribution, sa commande collective attend
 * la carte au panier, et il l'abandonne. La vente de son producteur porte alors, à côté des achats en
 * plus, la ligne de souscription servie par la passe des ventes (`selling\Item.subscription`). Trois
 * tâches la sortent du panier :
 * a. la fermeture du créneau (`DateLib::close()`), qui annule ce qui reste au panier ;
 * b. la tentative de carte expirée après la livraison (`SharedPaymentLib::expire()`, puis `close()`),
 *    qui annule ;
 * c. la même tentative expirée avant la livraison, qui passe la vente à l'état expiré, et que la
 *    fermeture du créneau annule ensuite.
 * La tâche de nettoyage des paniers (`SaleLib::cancelExpired()`) mène au cas c pour une vente d'une
 * commande collective, et sort elle-même du panier une vente qui n'en a pas.
 *
 * Chaque cas établit d'abord que le panier est servi après la tâche : son rang sur la feuille de
 * distribution du producteur (`amap\SheetLib::getRow()`), avec ses paniers comptés. Puis il dit ce que
 * devient la part due : la vente reste confirmée, ne garde que la ligne de souscription, quitte la
 * commande collective, et la feuille la porte comme vente du jour à régler. L'achat en plus retiré rend
 * sa disponibilité une fois, même quand deux tâches passent sur la vente (c).
 *
 * Une vente dont un règlement de carte est payé n'est pas gardée : elle est annulée avec ses achats en
 * plus, comme avant (`SaleLib::keepSubscriptionDue()`).
 *
 * L'état de départ, une vente d'AMAP au panier rattachée à une commande collective au panier, ne se
 * pose pas ici par le geste qui le fabrique : `SaleLib::updateForShop()` recopie l'état de la commande
 * collective sur chaque vente qu'il enregistre, et la commande ne reste au panier que si la carte lui
 * est proposée (`SharedPaymentLib::isCardOffered()`), ce qui demande les connexions Stripe du décor de
 * `SharedCardFixtureTest`. Les achats en plus s'ajoutent par `updateForShop()` sous une commande
 * confirmée, puis la commande et la vente passent au panier par `selling\SaleLib::updatePreparationStatus()`,
 * qui pose leur expiration, et l'expiration est reculée comme le temps passé la recule.
 *
 * Décor : `\amap\SubscriptionFixtureTest`, l'adhérent étant le compte fictif `userEmployee`.
 *
 * Lancement : dev/test package=shop file=SaleSubscriptionClose
 */
class SaleSubscriptionCloseTest extends \amap\SubscriptionFixtureTest {

	const AVAILABLE = 10.0;

	public function init(): void {

		parent::init();

		\mail\MailSetting::$devSendOnly = [];

	}

	/** a. La fermeture du créneau, la vente encore au panier. */
	public function testTheDateCloseKeepsTheSubscriptionSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->abandoned();

		$this->backdate($scene['eDistribution'], 1);

		DateLib::close(DateLib::getById($scene['eDate']['id']));

		$this->assertServed($scene);
		$this->assertKept($scene);

	}

	/**
	 * Une vente expirée avant ce lot, ses achats en plus déjà rendus à leur offre : la fermeture du créneau
	 * l'annule comme avant, sans rendre une seconde fois leur disponibilité.
	 */
	public function testAnExpiredSaleIsNotKept(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->abandoned();

		// L'expiration telle que `SharedPaymentLib::close()` la faisait avant la garde
		$this->updatePreparationStatus($scene['eSaleShared'], \selling\Sale::EXPIRED);
		$this->updatePreparationStatus($scene['eSale'], \selling\Sale::EXPIRED);
		\catalog\OfferLib::addAvailable(\selling\ItemLib::getBySale($scene['eSale']));

		$this->backdate($scene['eDistribution'], 1);

		DateLib::close(DateLib::getById($scene['eDate']['id']));

		$this->assertEquals(\selling\Sale::CANCELED, $this->sale($scene['eSale'])['preparationStatus'], 'la vente expirée est gardée');
		$this->assertEquals(self::AVAILABLE, $this->available($scene), 'l\'achat en plus de la vente expirée rend sa disponibilité une seconde fois');

	}

	/**
	 * Deux tâches sur la même vente, la seconde l'ayant lue au panier avant que la première la garde : la
	 * seconde ne la garde pas une seconde fois, et ne la rend pas à son appelant, qui l'annulerait.
	 */
	public function testASaleSettledByAnotherTaskIsLeftAlone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->abandoned();

		$cSaleRead = new \Collection([$this->sale($scene['eSale'])]);

		SharedPaymentLib::expire($this->sale($scene['eSaleShared']));

		[$cSaleLeft, $cSaleKept] = SaleLib::keepSubscriptionDue($cSaleRead);

		$this->assertTrue($cSaleLeft->empty(), 'la vente gardée par l\'autre tâche est rendue à l\'appelant, qui l\'annulerait');
		$this->assertTrue($cSaleKept->empty(), 'la vente gardée par l\'autre tâche est gardée une seconde fois');

		$this->assertKept($scene);

	}

	/**
	 * Un règlement de carte payé sur la vente, `settle()` interrompu : elle n'est pas gardée. Le règlement
	 * resté ouvert, que la fermeture du créneau laisse à `SharedPaymentLib::expire()`, est éprouvé par
	 * `SharedCardSubscriptionTest`.
	 */
	public function testAPaidCardPaymentIsNotKept(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->abandoned();

		$eSale = $this->sale($scene['eSale']);
		$eMethod = \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::ONLINE_CARD);

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::SALE,
			'sale' => $eSale,
			'customer' => $eSale['customer'],
			'structure' => $eSale['structure'],
			'amountIncludingVat' => $eSale['priceIncludingVat'],
			'method' => $eMethod,
			'methodName' => 'Carte bancaire par Stripe',
			'externalId' => 'pi_zzGardeBoutique'.uniqid(),
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date()
		]);

		// Sans `build()` : un règlement de carte s'écrit au prélèvement, par Stripe, que le décor n'a pas
		\payment\Payment::model()->insert($ePayment);

		$this->backdate($scene['eDistribution'], 1);

		DateLib::close(DateLib::getById($scene['eDate']['id']));

		$this->assertEquals(\selling\Sale::CANCELED, $this->sale($scene['eSale'])['preparationStatus'], 'la vente au règlement payé est gardée');
		$this->assertEquals(2, $this->items($scene['eSale'])->count(), 'la vente au règlement payé perd son achat en plus');

	}

	/** b. La tentative de carte expirée après la livraison. */
	public function testTheCardExpiredAfterDeliveryKeepsTheSubscriptionSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->abandoned();

		$this->backdate($scene['eDistribution'], 1);

		SharedPaymentLib::expire($this->sale($scene['eSaleShared']));

		$this->assertServed($scene);
		$this->assertKept($scene);

	}

	/** c. La tentative expirée avant la livraison, puis la fermeture du créneau. */
	public function testTheCardExpiredBeforeDeliveryKeepsTheSubscriptionSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->abandoned();

		SharedPaymentLib::expire($this->sale($scene['eSaleShared']));

		$this->assertServed($scene);
		$this->assertKept($scene);

		$this->backdate($scene['eDistribution'], 1);

		DateLib::close(DateLib::getById($scene['eDate']['id']));

		$this->assertServed($scene);
		$this->assertKept($scene);

	}

	/** c, par la tâche de nettoyage des paniers, qui expire la commande collective avant la livraison. */
	public function testTheBasketCleanKeepsTheSubscriptionSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->abandoned();

		SaleLib::cancelExpired();

		$this->assertServed($scene);
		$this->assertKept($scene);

	}

	/**
	 * La tâche de nettoyage des paniers devant une vente au panier hors de toute commande collective, celle
	 * d'une boutique qui n'est pas partagée : elle la sort du panier elle-même, sans `SharedPaymentLib::expire()`.
	 */
	public function testTheBasketCleanKeepsASaleOutsideASharedOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->abandoned();

		// Posé sans Lib, comme l'expiration du décor : aucun geste ne sort une vente de sa commande collective
		// en la laissant au panier. La commande collective n'expire plus, la tâche ne lit que la vente.
		\selling\Sale::model()
			->whereId($scene['eSale']['id'])
			->update(['sharedParent' => NULL, 'shopShared' => FALSE]);

		\selling\Sale::model()
			->whereId($scene['eSaleShared']['id'])
			->update(['expiresAt' => new \Sql('NOW() + INTERVAL 1 HOUR')]);

		SaleLib::cancelExpired();

		$this->assertServed($scene);
		$this->assertKept($scene);

	}

	// ---- Ce qui se constate

	/** Le panier est servi : son rang est sur la feuille du producteur, ses paniers comptés. */
	private function assertServed(array $scene): void {

		$eSubscriptionRow = $this->row($scene);

		$this->assertTrue($eSubscriptionRow->notEmpty(), 'le panier n\'est plus sur la feuille de distribution du producteur');

		if($eSubscriptionRow->empty()) {
			return;
		}

		$this->assertEquals(1.0, (float)array_sum($eSubscriptionRow['cSubscriptionLine']->getColumn('numberDistribution')), 'le panier n\'est plus compté au producteur sur la feuille');

	}

	/** La part due reste à régler : vente confirmée, ligne de souscription seule, vente du jour sur la feuille. */
	private function assertKept(array $scene): void {

		$eSale = $this->sale($scene['eSale']);

		$this->assertEquals(\selling\Sale::CONFIRMED, $eSale['preparationStatus'], 'la vente qui porte la part due n\'est plus confirmée');
		$this->assertEquals([$scene['eItemSubscription']['id']], $this->items($scene['eSale'])->getIds(), 'la vente ne garde pas sa seule ligne de souscription');
		$this->assertTrue($eSale['sharedParent']->empty(), 'la vente reste rattachée à la commande collective abandonnée');

		$eSubscriptionRow = $this->row($scene);

		$this->assertEquals($scene['eSale']['id'], $eSubscriptionRow->empty() ? NULL : ($eSubscriptionRow['eSale']['id'] ?? NULL), 'la feuille ne porte plus la vente du jour, la part due n\'est plus à régler');

		$this->assertEquals(self::AVAILABLE, $this->available($scene), 'l\'achat en plus retiré ne rend pas sa disponibilité une fois et une seule');

	}

	// ---- Décor

	/**
	 * L'adhérent engagé sur le contrat de la scène, sa vente servie chez le producteur pour la première
	 * distribution avec un achat en plus, et la commande collective qui la porte, toutes deux au panier
	 * et expirées : la carte a été abandonnée.
	 */
	private function abandoned(): array {

		$this->connect($this->userProducer);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eUser = $this->getUser($this->userEmployee);

		$eCustomerAmap = \selling\CustomerLib::getByUserAndStructure($eUser, $eStructureAmap);

		if($eCustomerAmap->empty()) {
			$eCustomerAmap = $this->customer($eStructureAmap, 'Adhérent', $eUser, 'zztest.garde-boutique@example.org');
		}

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerAmap, $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);
		$eProducer = $this->producer($eContract);

		\amap\SaleLib::createByDistribution($eProducer, $eDistribution);

		\user\ConnectionLib::setOnline($eUser);

		$eDate = DateLib::getById($eDistribution['shopDate']['id']);

		$eSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereStructure($this->structureFirst)
			->whereShopDate($eDate)
			->whereProfile(\selling\Sale::SALE)
			->get();

		$this->assertTrue($eSale->notEmpty(), 'témoin : la passe des ventes n\'a pas servi l\'adhérent');

		$eItemSubscription = $this->items($eSale)->first();

		$this->assertTrue($eItemSubscription !== NULL and $eItemSubscription['subscription']->is($eSubscription), 'témoin : la vente ne porte pas la ligne de souscription');

		$eShop = ShopLib::getById($eDate['shop']['id']);
		$eShop['structure'] = \structure\StructureLib::getById($eShop['structure']['id']);
		$eShop['ccPoint'] = PointLib::getByStructure($eShop['structure']);
		$eShop['cShare'] = ShareLib::getByShop($eShop);
		$eShop['cStructure'] = $eShop['cShare']->getColumnCollection('structure', index: 'structure');

		$eSaleShared = SaleLib::getCurrentSalesForDateShared($eShop, $eDate, $eUser, $eCustomerAmap, \selling\CustomerLib::getByUserAndStructures($eUser, $eShop['cStructure']))->first();

		$this->assertTrue($eSaleShared !== NULL and $eSaleShared->notEmpty(), 'témoin : aucune commande collective n\'a été ouverte');

		// L'achat en plus, enregistré comme la page l'enregistre
		[$eSaleReference, $cSale] = SaleLib::getWriteSaleForDate($eShop, $eDate, SaleLib::getReference($eSaleShared));

		$eOffer = $this->dateOffer($eDate, $this->product(5.0));

		$eSaleReference->merge([
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopPoint' => $ePoint,
			'basket' => [$eOffer['product']['id'] => ['offer' => $eOffer, 'number' => 1.0]]
		]);

		SaleLib::updateForShop($eSaleReference, $cSale, $eUser, []);

		$this->assertEquals(2, $this->items($eSale)->count(), 'témoin : l\'achat en plus n\'a pas rejoint la vente de la part due');
		$this->assertEquals(self::AVAILABLE - 1.0, \catalog\Offer::model()->select('available')->whereId($eOffer['id'])->get()['available'], 'témoin : l\'achat en plus n\'a pas pris sa disponibilité');

		// La carte abandonnée : la commande et la vente au panier, leur expiration passée
		$this->updatePreparationStatus($eSaleShared, \selling\Sale::BASKET);
		$this->updatePreparationStatus($eSale, \selling\Sale::BASKET);

		\selling\Sale::model()
			->whereId('IN', [$eSaleShared['id'], $eSale['id']])
			->update(['expiresAt' => new \Sql('NOW() - INTERVAL 1 MINUTE')]);

		$this->assertEquals(\selling\Sale::BASKET, $this->sale($eSale)['preparationStatus'], 'témoin : la vente de la part due n\'est pas au panier');
		$this->assertTrue($this->sale($eSale)['sharedParent']->is($eSaleShared), 'témoin : la vente n\'est pas rattachée à la commande collective');

		return [
			'eDistribution' => $eDistribution,
			'eDate' => $eDate,
			'eProducer' => $eProducer,
			'eSubscription' => $eSubscription,
			'eSale' => $eSale,
			'eSaleShared' => $eSaleShared,
			'eItemSubscription' => $eItemSubscription,
			'eOffer' => $eOffer
		];

	}

	/** Le rang de la souscription sur la feuille du producteur, tel que la page le lit. */
	private function row(array $scene): \amap\Subscription {

		return \amap\SheetLib::getRow(\amap\DistributionLib::getById($scene['eDistribution']['id']), $this->producer($scene['eSubscription']['contract']), $scene['eSubscription']['id']);

	}

	private function available(array $scene): float {
		return \catalog\Offer::model()->select('available')->whereId($scene['eOffer']['id'])->get()['available'];
	}

	private function sale(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale['id'])
			->get();

	}

	/**
	 * Une offre directe du produit sur la date, comme `SaleSubscriptionTest::ordered()` la pose : sans
	 * `build()`, une offre de date ne se construisant pas seule hors de l'API.
	 */
	private function dateOffer(Date $eDate, \product\Product $eProduct): \catalog\Offer {

		$eProduct = \product\ProductLib::getById($eProduct['id']);

		$eOffer = new \catalog\Offer([
			'structure' => $eProduct['structure'],
			'type' => $eDate['type'],
			'date' => $eDate,
			'catalog' => new \catalog\Catalog(),
			'product' => $eProduct,
			'packaging' => NULL,
			'price' => 5.0,
			'available' => self::AVAILABLE,
			'priceInitial' => NULL,
			'priceSteps' => []
		]);

		\catalog\OfferLib::create($eOffer);

		return $eOffer;

	}

	private function items(\selling\Sale $eSale): \Collection {

		return \selling\Item::model()
			->select(['id', 'product', 'subscription', 'number', 'customerControl'])
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

}
?>
