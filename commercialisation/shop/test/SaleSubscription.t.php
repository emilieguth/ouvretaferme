<?php
namespace shop;

/**
 * La part due d'une souscription d'AMAP devant la boutique (I1, morceau 1) : l'adhérent qui commande
 * sur la date de sa distribution ne supprime ni ne modifie les lignes que le producteur lui a servies
 * (`selling\Item.subscription`). La règle vit dans `SaleLib::updateForShop()`, pas dans l'écran.
 *
 * Ce qui s'y prouve, un défaut du cadrage par méthode :
 * a. une commande garde la ligne de souscription, avec son identifiant et sa souscription : sans
 *    elle, `selectMissing()` la voit manquante et le cron suivant la sert une seconde fois ;
 * b. le même produit commandé en plus est une ligne libre, au prix de l'offre, à côté de la part due,
 *    et deux souscriptions du même produit gardent leurs deux lignes ;
 * c. une part due absente du panier posté, ce qui arrive à toute ligne de contrat sans offre sur la
 *    date, n'empêche pas d'enregistrer, et le panier prérempli ne la porte pas ;
 * d. une vente annulée du lot A ne se rattache pas à la commande collective ;
 * le point de retrait de la vente qui porte la part due reste celui de la souscription, où l'AMAP
 * distribue, quel que soit le point choisi pour le panier (arbitrage du coordinateur du 03/10) ;
 * et, conséquence de a : un panier vidé chez le producteur garde la vente qui porte la part due, et
 * n'en retire que les lignes libres.
 *
 * Décor : `\amap\SubscriptionFixtureTest`, l'adhérent étant le compte `USER` pour que la boutique le
 * reconnaisse chez le producteur. Les ventes du producteur sont créées par
 * `amap\SaleLib::createByDistribution()`, et la commande collective par
 * `SaleLib::getCurrentSalesForDateShared()`, comme la page de la boutique les obtient. Le panier se
 * pose comme `SaleSharedCancel.t.php` le pose, sans passer par le `build()` de la page.
 *
 * Lancement : dev/test package=shop file=SaleSubscription
 */
class SaleSubscriptionTest extends \amap\SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		\mail\MailSetting::$devSendOnly = [];

	}

	/** a. Le panier de l'ancien écran, qui reprenait la part due : la ligne n'est pas reconstruite. */
	public function testAnOrderKeepsTheSubscriptionLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order();

		$eItemSubscription = $this->items($scene['eSale'])->first();

		$this->assertTrue($eItemSubscription['subscription']->notEmpty(), 'témoin : la vente du producteur ne porte pas de ligne de souscription');

		$this->update($scene, [
			$this->ordered($scene['eDate'], $scene['eProduct'], 3.5),
			$this->ordered($scene['eDate'], $this->product(5.0), 5.0)
		]);

		$cItemSubscription = $this->items($scene['eSale'])->find(fn(\selling\Item $eItem) => $eItem['subscription']->notEmpty());

		$this->assertEquals([$eItemSubscription['id']], $cItemSubscription->getIds(), 'la ligne de souscription a été reconstruite par la boutique');
		$this->assertEquals($eItemSubscription['subscription']['id'], $cItemSubscription->first()['subscription']['id'], 'la ligne a perdu sa souscription');

	}

	/** b. Un panier de plus la même semaine : deux lignes, et la part due reste ce qu'elle était. */
	public function testTheSameProductOrderedOnTopIsASeparateFreeLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order();

		$eItemSubscription = $this->items($scene['eSale'])->first();

		// Une quantité égale à la part due : sans la correction, la ligne verrouillée accepte alors le
		// panier sans lever, et le compte des lignes dit le défaut plutôt qu'un refus.
		$this->update($scene, [
			$this->ordered($scene['eDate'], $scene['eProduct'], 4.0)
		]);

		$cItem = $this->items($scene['eSale']);

		$this->assertEquals(2, $cItem->count(), 'la part due et le produit commandé en plus ne font pas deux lignes');

		$eItemKept = $cItem->find(fn(\selling\Item $eItem) => $eItem['subscription']->notEmpty(), limit: 1, default: new \selling\Item());
		$eItemFree = $cItem->find(fn(\selling\Item $eItem) => $eItem['subscription']->empty(), limit: 1, default: new \selling\Item());

		$this->assertEquals($eItemSubscription['id'], $eItemKept['id'], 'la part due a été reconstruite');
		$this->assertEquals($eItemSubscription['number'], $eItemKept['number'], 'la quantité de la part due a changé');
		$this->assertEquals(\selling\Item::LOCKED, $eItemKept['customerControl'], 'la part due a perdu son verrou');

		$this->assertEquals($scene['eProduct']['id'], $eItemFree['product']['id'], 'la ligne en plus ne porte pas le produit commandé');
		$this->assertEquals(1.0, $eItemFree['number'], 'la ligne en plus ne porte pas la quantité commandée');
		$this->assertEquals(4.0, $eItemFree['unitPrice'], 'la ligne en plus ne prend pas le prix de l\'offre');
		$this->assertEquals(\selling\Item::FREE, $eItemFree['customerControl'], 'la ligne en plus a pris le contrôle de la part due');

	}

	/** b. Deux souscriptions du même produit font deux lignes, et l'index par produit en écrasait une. */
	public function testTwoSubscriptionsOfTheSameProductKeepTheirTwoLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order(subscriptions: 2);

		$cItemBefore = $this->items($scene['eSale']);

		$this->assertEquals(2, $cItemBefore->count(), 'témoin : les deux souscriptions ne font pas deux lignes');

		$this->update($scene, [
			$this->ordered($scene['eDate'], $scene['eProduct'], 3.5)
		]);

		$cItemSubscription = $this->items($scene['eSale'])->find(fn(\selling\Item $eItem) => $eItem['subscription']->notEmpty());

		$this->assertEquals($cItemBefore->getIds(), $cItemSubscription->getIds(), 'une ligne de souscription a disparu ou a été reconstruite');

	}

	/** c. La part due n'est pas dans le panier posté : l'enregistrement passe et la garde. */
	public function testAnAbsentSubscriptionLineDoesNotBlockTheOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order();

		$cItemBefore = $this->items($scene['eSale']);

		$this->assertEquals([], BasketLib::getProductsFromItem($cItemBefore), 'le panier prérempli reprend la part due, qui serait commandée une seconde fois');

		$eProductOther = $this->product(5.0);

		$this->update($scene, [
			$this->ordered($scene['eDate'], $eProductOther, 5.0)
		]);

		$cItem = $this->items($scene['eSale']);

		$this->assertTrue($cItem->offsetExists($cItemBefore->first()['id']), 'la part due absente du panier a été supprimée');
		$this->assertEquals(1, $cItem->find(fn(\selling\Item $eItem) => $eItem['product']->is($eProductOther))->count(), 'le produit commandé n\'a pas été ajouté');

	}

	/** Le point choisi pour le panier ne déplace pas la vente de la part due. */
	public function testTheSubscriptionSaleKeepsItsPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order();

		$ePointSubscription = $scene['eSale']['shopPoint'];

		$this->assertEquals($scene['ePoint']['id'], $ePointSubscription['id'], 'témoin : la vente du producteur n\'est pas au point de la souscription');

		$scene['ePoint'] = $this->otherPoint($scene['eShop']['structure']);

		// La part due reste dans le panier posté, comme l'ancien écran la reprenait : sans la correction,
		// l'enregistrement passe alors sans lever, et seul le point dit le défaut.
		$this->update($scene, [
			$this->ordered($scene['eDate'], $scene['eProduct'], 3.5),
			$this->ordered($scene['eDate'], $this->product(5.0), 5.0)
		]);

		$this->assertEquals($ePointSubscription['id'], \selling\SaleLib::getById($scene['eSale']['id'])['shopPoint']['id'], 'la vente qui porte la part due a changé de point de retrait');

	}

	/** d. Une vente annulée du lot A reste hors de la commande collective. */
	public function testACanceledSaleIsNotAttached(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->member(cancel: TRUE);

		$cSale = SaleLib::getCurrentSalesForDateShared($scene['eShop'], $scene['eDate'], $scene['eUser'], $scene['eCustomerAmap'], $scene['cCustomerExisting']);

		$this->assertTrue(\selling\SaleLib::getById($scene['eSale']['id'])['sharedParent']->empty(), 'la vente annulée est rattachée à une commande collective');
		$this->assertTrue($cSale->empty(), 'une commande collective a été ouverte pour une vente annulée');

	}

	/** Un panier vidé chez le producteur retire les lignes libres et garde la vente de la part due. */
	public function testAnEmptiedBasketKeepsTheSaleWithItsSubscriptionLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order();

		$eItemSubscription = $this->items($scene['eSale'])->first();

		// La part due reste dans le premier panier, comme l'ancien écran la reprenait : sans la
		// correction, cet enregistrement passe, et l'assertion suivante dit le défaut plutôt qu'un refus.
		$this->update($scene, [
			$this->ordered($scene['eDate'], $scene['eProduct'], 3.5),
			$this->ordered($scene['eDate'], $this->product(5.0), 5.0)
		]);

		$this->assertTrue($this->items($scene['eSale'])->offsetExists($eItemSubscription['id']), 'la part due n\'a pas survécu à la première commande');
		$this->assertEquals(3, $this->items($scene['eSale'])->count(), 'témoin : la commande n\'a pas ajouté ses deux lignes libres');

		$this->update($scene, []);

		$this->assertEquals(\selling\Sale::CONFIRMED, \selling\SaleLib::getById($scene['eSale']['id'])['preparationStatus'], 'la vente qui porte la part due a été annulée');
		$this->assertEquals([$eItemSubscription['id']], $this->items($scene['eSale'])->getIds(), 'le panier vidé n\'a pas laissé la seule part due');

	}

	// ---- Décor

	/**
	 * L'adhérent `USER` engagé sur le contrat de la scène, sa vente servie chez le producteur pour la
	 * première distribution, et ce que la page de la boutique lit pour lui sur cette date.
	 */
	private function member(int $subscriptions = 1, bool $cancel = FALSE): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eUser = $this->getUser(self::USER);

		// Une fiche par compte et par structure : celle du collectif se reprend si le décor l'a déjà.
		$eCustomerAmap = \selling\CustomerLib::getByUserAndStructure($eUser, $eStructureAmap);

		if($eCustomerAmap->empty()) {
			$eCustomerAmap = $this->customer($eStructureAmap, 'Compte', $eUser);
		}

		$eCustomerAmap = $this->addressed($eCustomerAmap);

		for($subscription = 0; $subscription < $subscriptions; $subscription++) {
			$this->engage($eStructureAmap, $eContract, $eCustomerAmap, $eProduct, $ePoint, $cDistribution);
		}

		$eDistribution = $this->nth($cDistribution, 0);

		\amap\SaleLib::createByDistribution($this->producer($eContract), $eDistribution);

		$this->connect(self::USER);

		$eDate = DateLib::getById($eDistribution['shopDate']['id']);

		$eSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereStructure($this->structureFirst)
			->whereShopDate($eDate)
			->whereProfile(\selling\Sale::SALE)
			->get();

		if($cancel) {
			$this->updatePreparationStatus($eSale, \selling\Sale::CANCELED);
		}

		$eShop = ShopLib::getById($eDate['shop']['id']);
		$eShop['structure'] = \structure\StructureLib::getById($eShop['structure']['id']);
		$eShop['ccPoint'] = PointLib::getByStructure($eShop['structure']);
		$eShop['cShare'] = ShareLib::getByShop($eShop);
		$eShop['cStructure'] = $eShop['cShare']->getColumnCollection('structure', index: 'structure');

		return [
			'eShop' => $eShop,
			'eDate' => $eDate,
			'ePoint' => $ePoint,
			'eUser' => $eUser,
			'eCustomerAmap' => $eCustomerAmap,
			'cCustomerExisting' => \selling\CustomerLib::getByUserAndStructures($eUser, $eShop['cStructure']),
			'eProduct' => $eProduct,
			'eSale' => $eSale
		];

	}

	/** La scène, et la commande collective que la page ouvre à l'adhérent pour y rattacher sa vente. */
	private function order(int $subscriptions = 1): array {

		$scene = $this->member($subscriptions);

		$eSaleShared = SaleLib::getCurrentSalesForDateShared($scene['eShop'], $scene['eDate'], $scene['eUser'], $scene['eCustomerAmap'], $scene['cCustomerExisting'])->first();

		$this->assertTrue($eSaleShared->notEmpty(), 'témoin : aucune commande collective n\'a été ouverte');

		$scene['saleReference'] = SaleLib::getReference($eSaleShared);

		return $scene;

	}

	/** L'enregistrement du panier, la commande se relisant comme la page la relit à chaque envoi. */
	private function update(array $scene, array $lines): void {

		[$eSaleReference, $cSale] = SaleLib::getWriteSaleForDate($scene['eShop'], $scene['eDate'], $scene['saleReference']);

		$basket = [];

		foreach($lines as $line) {
			$basket[$line['offer']['product']['id']] = $line;
		}

		$eSaleReference->merge([
			'shop' => $scene['eShop'],
			'shopDate' => $scene['eDate'],
			'shopPoint' => $scene['ePoint'],
			'basket' => $basket
		]);

		SaleLib::updateForShop($eSaleReference, $cSale, $scene['eUser'], []);

	}

	/**
	 * La fiche du collectif avec une adresse, comme le compte en donne une à toute fiche qu'il crée :
	 * `Shop.o.php` écrit au client de la commande à chaque enregistrement. Écrite sans `build()`
	 * (dispense des tests, CLAUDE.md) : une adresse que le schéma accepte, posée pour atteindre
	 * l'envoi et non pour éprouver la saisie. Le domaine est hors de `MailSetting::$devSendOnly`, vidé
	 * par `init()`, et `oldEmail` est posé parce que `CustomerLib::update()` le lit pour synchroniser
	 * les contacts (même geste que `amap/test/SubscriptionAcknowledgement.t.php`).
	 */
	private function addressed(\selling\Customer $eCustomer): \selling\Customer {

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);
		$eCustomer['oldEmail'] = $eCustomer['email'];
		$eCustomer['email'] = 'zztest+i1-'.$eCustomer['id'].'@example.org';
		\selling\CustomerLib::update($eCustomer, ['email']);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/** Un second lieu de retrait du collectif, que l'adhérent choisirait pour son panier. */
	private function otherPoint(\structure\Structure $eStructure): Point {

		$ePoint = new Point([
			'structure' => $eStructure,
			'type' => Point::PLACE,
			'mode' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$fw = new \FailWatch();

		$ePoint->build(PointLib::getPropertiesCreate()($ePoint), [
			'name' => 'zzTest autre lieu '.uniqid(),
			'address' => 'Place du Marché',
			'place' => '69670 Vaugneray'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

		PointLib::create($ePoint);

		return $ePoint;

	}

	/**
	 * Une ligne du panier : l'offre directe du produit sur la date, enregistrée comme le panier la lit en
	 * base, et la quantité commandée. L'enregistrement relit l'offre sous verrou par son id.
	 */
	private function ordered(Date $eDate, \product\Product $eProduct, float $price, float $number = 1.0): array {

		$eProduct = \product\ProductLib::getById($eProduct['id']);

		$eOffer = new \catalog\Offer([
			'structure' => $eProduct['structure'],
			'type' => $eDate['type'],
			'date' => $eDate,
			'catalog' => new \catalog\Catalog(),
			'product' => $eProduct,
			'packaging' => NULL,
			'price' => $price,
			'priceInitial' => NULL,
			'priceSteps' => []
		]);

		// Sans build() : une offre de date ne se construit pas seule (`getPropertiesCreate()` la refuse hors API), et
		// `Date::productsList`, qui la fait naître, refuserait ce décor, une offre directe de producteur sur une date de
		// boutique collective. Le test n'éprouve pas l'offre, il lui faut une ligne que l'enregistrement relit par son id
		\catalog\OfferLib::create($eOffer);

		return [
			'offer' => $eOffer,
			'number' => $number
		];

	}

	private function items(\selling\Sale $eSale): \Collection {

		return \selling\Item::model()
			->select(['id', 'product', 'subscription', 'number', 'unitPrice', 'customerControl', 'ingredientOf'])
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

}
?>
