<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * La part vidée d'une commande sur une boutique collective (lot 11 du chantier commercialisation, recette du
 * 19/09) : le client qui retire au panier tous ses produits de chez un producteur annule sa commande chez lui
 * à la validation, les autres parts restent commandées. Il n'y a pas d'autre geste pour annuler chez un seul
 * producteur, il a été retiré comme confus.
 *
 * Décor : la boutique collective de `ShopSharedFixtureTest`, une date ouverte à la commande, une vente
 * partagée et une vente fille chez chacun des producteurs A et B. Aucun geste du produit ne pose une vente
 * fille sans passer par le panier : le profil, le parent et le compte client se posent par le modèle.
 *
 * Lancement : dev/test package=shop file=SaleSharedCancel
 */
class SaleSharedCancelTest extends ShopSharedFixtureTest {

	use \structure\StructureConnectionFixture;

	private \user\User $eUserCustomer;

	public function init(): void {

		parent::init();

		\mail\MailSetting::$devSendOnly = [];

		$this->eUserCustomer = \user\UserLib::getById($this->getAdmin()['id'], \user\User::getSelection());

	}

	public function testEmptiedSharedIsCanceled(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[$eShop, $eDate, $eSaleReference] = $this->createOrder();

		$cSale = $this->getSales($eSaleReference);

		$eOffer = $this->createProducerOffer($this->eStructureA, $eDate);

		$eSaleReference->merge([
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopPoint' => new Point(),
			'basket' => [
				$eOffer['product']['id'] => ['offer' => $eOffer, 'number' => 2.0]
			]
		]);

		SaleLib::updateForShop($eSaleReference, $cSale, $this->eUserCustomer, []);

		$this->assertEquals(\selling\Sale::CANCELED, $this->getStatus($cSale[$this->eStructureB['id']]), 'la part vidée est annulée');
		$this->assertEquals(\selling\Sale::CONFIRMED, $this->getStatus($cSale[$this->eStructureA['id']]), 'l\'autre part reste commandée');
		$this->assertEquals(\selling\Sale::CONFIRMED, $this->getStatus($eSaleReference), 'la commande reste ouverte');

		$this->assertEquals([$this->eStructureA['id']], $this->getKeys($this->getSales($eSaleReference)));

	}

	/**
	 * Le client vide sa part chez A pour commander chez B, où il n'avait plus de vente : la part de A s'annule
	 * après la création de celle de B, sans quoi la commande, un instant sans vente, s'annulerait avec elle.
	 */
	public function testMovedShareKeepsShared(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[$eShop, $eDate, $eSaleReference] = $this->createOrder();

		\selling\SaleLib::delete($this->getSales($eSaleReference)[$this->eStructureB['id']]);

		$cSale = $this->getSales($eSaleReference);

		$eOffer = $this->createProducerOffer($this->eStructureB, $eDate);

		$eSaleReference->merge([
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopPoint' => new Point(),
			'basket' => [
				$eOffer['product']['id'] => ['offer' => $eOffer, 'number' => 2.0]
			]
		]);

		SaleLib::updateForShop($eSaleReference, $cSale, $this->eUserCustomer, []);

		$this->assertEquals(\selling\Sale::CANCELED, $this->getStatus($cSale[$this->eStructureA['id']]), 'la part vidée est annulée');
		$this->assertEquals(\selling\Sale::CONFIRMED, $this->getStatus($eSaleReference), 'la commande reste ouverte');
		$this->assertEquals([$this->eStructureB['id']], $this->getKeys($this->getSales($eSaleReference)));

		// Rétablie en fin de modification, une commande annulée en chemin aurait déjà annoncé son annulation
		$canceled = \selling\History::model()
			->whereSale($eSaleReference)
			->whereEvent(\selling\Event::model()->select('id')->whereFqn('sale-'.\selling\Sale::CANCELED)->get())
			->count();

		$this->assertEquals(0, $canceled, 'la commande n\'a pas été annulée en chemin');

	}

	/**
	 * Un producteur supprime sa vente depuis ses ventes, hors du panier du client (La Sauce Locale, 13/10) :
	 * la commande suit ce qui lui reste, et s'annule avec sa dernière vente au lieu de rester confirmée et vide.
	 */
	public function testDeletedShareSynchronizesShared(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[, , $eSaleReference] = $this->createOrder();

		$cSale = $this->getSales($eSaleReference);

		\selling\SaleLib::delete($cSale[$this->eStructureB['id']]);

		$eSaleShared = $this->getSale($eSaleReference);

		$this->assertEquals(1, $eSaleShared['sharedSales'], 'la commande ne compte plus que la vente restante');
		$this->assertEquals(\selling\Sale::CONFIRMED, $eSaleShared['preparationStatus'], 'la commande reste ouverte tant qu\'une vente la porte');

		\selling\SaleLib::delete($cSale[$this->eStructureA['id']]);

		$eSaleShared = $this->getSale($eSaleReference);

		$this->assertEquals(0, $eSaleShared['sharedSales'], 'la commande ne compte plus aucune vente');
		$this->assertEquals(\selling\Sale::CANCELED, $eSaleShared['preparationStatus'], 'la commande sans vente est annulée');

	}

	/**
	 * Un producteur annule sa vente au lieu de la supprimer : la commande suit de même, et ne reste pas
	 * confirmée sans vente.
	 */
	public function testCanceledShareSynchronizesShared(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[, , $eSaleReference] = $this->createOrder();

		$cSale = $this->getSales($eSaleReference);

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([$cSale[$this->eStructureB['id']]]), \selling\Sale::CANCELED);

		$eSaleShared = $this->getSale($eSaleReference);

		$this->assertEquals(1, $eSaleShared['sharedSales'], 'la commande ne compte plus que la vente restante');
		$this->assertEquals(\selling\Sale::CONFIRMED, $eSaleShared['preparationStatus'], 'la commande reste ouverte tant qu\'une vente la porte');

		\selling\SaleLib::updatePreparationStatusCollection(new \Collection([$cSale[$this->eStructureA['id']]]), \selling\Sale::CANCELED);

		$eSaleShared = $this->getSale($eSaleReference);

		$this->assertEquals(0, $eSaleShared['sharedSales'], 'la commande ne compte plus aucune vente');
		$this->assertEquals(\selling\Sale::CANCELED, $eSaleShared['preparationStatus'], 'la commande sans vente est annulée');

	}

	/**
	 * Un producteur qui a quitté la boutique garde ses ventes et annule la sienne, sous sa structure : la commande
	 * suit, sans que son départ fasse refuser le réalignement.
	 */
	public function testDepartedProducerCancelsItsSale(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[$eShop, , $eSaleReference] = $this->createOrder();

		$eShare = Share::model()
			->select(Share::getSelection())
			->whereShop($eShop)
			->whereStructure($this->eStructureB)
			->get();

		ShareLib::delete($eShare);

		$eSaleB = $this->getSales($eSaleReference)[$this->eStructureB['id']];

		$this->inStructure($this->eStructureB, fn() => \selling\SaleLib::updatePreparationStatusCollection(new \Collection([$eSaleB]), \selling\Sale::CANCELED));

		$eSaleShared = $this->getSale($eSaleReference);

		$this->assertEquals(1, $eSaleShared['sharedSales'], 'la commande ne compte plus que la vente restante');
		$this->assertEquals(\selling\Sale::CONFIRMED, $eSaleShared['preparationStatus'], 'la commande reste ouverte tant qu\'une vente la porte');

	}

	/**
	 * Une vente retirée de sa boutique garde sa commande : son annulation, sous sa structure, la réaligne encore, la
	 * boutique se lisant alors sur la commande.
	 */
	public function testSaleWithoutShopSynchronizesShared(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[, , $eSaleReference] = $this->createOrder();

		$eSaleB = $this->getSales($eSaleReference)[$this->eStructureB['id']];

		// Sans `build()` ni Lib : l'état d'une copie de vente fille, que `SaleLib::getClone()` détache de la boutique en gardant la commande
		\selling\Sale::model()->update($eSaleB, ['shop' => NULL, 'shopDate' => NULL]);
		$eSaleB['shop'] = new Shop();
		$eSaleB['shopDate'] = new Date();

		$this->inStructure($this->eStructureB, fn() => \selling\SaleLib::updatePreparationStatusCollection(new \Collection([$eSaleB]), \selling\Sale::CANCELED));

		$eSaleShared = $this->getSale($eSaleReference);

		$this->assertEquals(1, $eSaleShared['sharedSales'], 'la commande ne compte plus que la vente restante');

	}

	/**
	 * Une copie de vente fille rangée dans une autre boutique garde sa commande : son annulation la réaligne, sur la
	 * boutique de la commande et non sur la sienne.
	 */
	public function testSaleInAnotherShopSynchronizesShared(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[, , $eSaleReference] = $this->createOrder();

		$eShopOther = $this->createSharedShop();
		$eSaleB = $this->getSales($eSaleReference)[$this->eStructureB['id']];

		// Sans `build()` ni Lib : une copie de vente fille garde sa commande, et la vente se range ici dans une autre boutique
		\selling\Sale::model()->update($eSaleB, ['shop' => $eShopOther]);
		$eSaleB['shop'] = $eShopOther;

		$this->inStructure($this->eStructureB, fn() => \selling\SaleLib::updatePreparationStatusCollection(new \Collection([$eSaleB]), \selling\Sale::CANCELED));

		$eSaleShared = $this->getSale($eSaleReference);

		$this->assertEquals(1, $eSaleShared['sharedSales'], 'la commande ne compte plus que la vente restante');

	}

	/**
	 * Le client annule sa commande : la vente commune s'annule avec ses ventes et garde ce qu'il avait commandé,
	 * au lieu d'être réalignée à zéro à mesure que ses ventes s'annulent.
	 */
	public function testCanceledByCustomerKeepsShared(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[$eShop, $eDate, $eSaleReference] = $this->createOrder();

		// La commande n'est annulable que par le client qui l'a passée
		\selling\Customer::model()->update($eSaleReference['customer'], ['user' => $this->eUserCustomer]);

		SaleLib::synchronizeShared($this->getSales($eSaleReference)->first());

		$eSaleReference = $this->getSale($eSaleReference);

		$this->assertEquals(2, $eSaleReference['sharedSales'], 'la commande compte ses deux ventes');

		SaleLib::cancelForShop($eShop, $eDate, $eSaleReference, $this->getSales($eSaleReference));

		$eSaleShared = $this->getSale($eSaleReference);

		$this->assertEquals(\selling\Sale::CANCELED, $eSaleShared['preparationStatus'], 'la commande est annulée');
		$this->assertEquals(2, $eSaleShared['sharedSales'], 'la commande annulée compte encore ses deux ventes');
		$this->assertEquals($eSaleReference['priceIncludingVat'], $eSaleShared['priceIncludingVat'], 'la commande annulée garde son montant');

	}

	/**
	 * Un producteur reprend sa vente, une pesée, un article ajouté ou retiré : la commande du client suit son
	 * montant, au lieu de garder celui de la commande passée (886 commandes désalignées sur la copie du 15/10).
	 */
	public function testRecalculatedShareSynchronizesShared(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[, , $eSaleReference] = $this->createOrder();

		$cSale = $this->getSales($eSaleReference);
		$eSaleA = $cSale[$this->eStructureA['id']];

		$fw = new \FailWatch();

		$cItem = \selling\ItemLib::buildFromInput($eSaleA, [
			'product' => [''], 'nature' => [\selling\Item::SERVICE], 'organic' => [\product\Product::NO], 'qualities' => [[]],
			'name' => ['Pesée'], 'packaging' => [''], 'locked' => [\selling\Item::PRICE], 'unit' => [''],
			'unitPrice' => [8.4], 'unitPriceDiscount' => [''], 'number' => [1], 'price' => [''], 'vatRate' => [5.5],
		], TRUE);

		$this->assertTrue($fw->ok(), 'l\'article du décor se construit : '.json_encode($fw->get()));

		\selling\ItemLib::createCollection($eSaleA, $cItem);

		$eSaleShared = $this->getSale($eSaleReference);

		$this->assertEquals(2, $eSaleShared['sharedSales'], 'la commande compte ses deux ventes');
		$this->assertEquals(20.4, $eSaleShared['priceIncludingVat'], 'la commande suit l\'article ajouté chez A');

		\selling\ItemLib::deleteCollection($eSaleA, \selling\ItemLib::getBySale($eSaleA));

		$eSaleShared = $this->getSale($eSaleReference);

		$this->assertEquals(12.0, $eSaleShared['priceIncludingVat'], 'la commande suit la vente de A vidée de ses articles');

	}

	// ---- Décor

	/** Une date ouverte à la commande, une vente partagée et une vente fille chez A et chez B. */
	private function createOrder(): array {

		$eShop = $this->createSharedShop();
		$eDate = $this->createDate($eShop, 3);

		$eShop = ShopLib::getById($eShop['id']);
		$eShop['structure'] = \structure\StructureLib::getById($eShop['structure']);
		$eShop['cStructure'] = new \Collection([
			$this->eStructureA['id'] => $this->eStructureA,
			$this->eStructureB['id'] => $this->eStructureB
		]);

		$eShop['cShare'] = ShareLib::getByShop($eShop);

		$eDate = DateLib::getById($eDate['id']);

		$eSaleReference = $this->createSale($eShop, $eDate);
		\selling\Sale::model()->update($eSaleReference, ['profile' => \selling\Sale::SHARED]);
		\selling\Customer::model()->update($eSaleReference['customer'], ['email' => 'zztest.client.collective@example.org']);

		foreach([$this->eStructureA, $this->eStructureB] as $eStructure) {

			$eSale = $this->createSale($eShop, $eDate, \selling\Sale::CONFIRMED, $eStructure);

			\selling\Sale::model()->update($eSale, ['sharedParent' => $eSaleReference]);
			\selling\Customer::model()->update($eSale['customer'], ['user' => $this->eUserCustomer]);

		}

		return [$eShop, $eDate, $this->getSale($eSaleReference)];

	}

	/** Comme `getSalesByReference()`, que la page lit pour une commande collective. */
	private function getSales(\selling\Sale $eSaleReference): \Collection {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereSharedParent($eSaleReference)
			->wherePreparationStatus('IN', SaleLib::getValidStatuses())
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'structure');

	}

	private function getSale(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale['id'])
			->get();

	}

	private function getStatus(\selling\Sale $eSale): string {
		return $this->getSale($eSale)['preparationStatus'];
	}

	/** Une offre directe d'un produit du producteur sur la date, enregistrée comme le panier la lit en base. */
	private function createProducerOffer(\structure\Structure $eStructure, Date $eDate): \catalog\Offer {

		$eProduct = new \product\Product([
			'structure' => $eStructure,
			'name' => 'zzTest produit collective '.uniqid(),
			'profile' => \product\Product::OTHER,
			'distribution' => \product\Product::PRODUCTION,
			'pro' => FALSE,
			'private' => TRUE,
			'privatePrice' => 6.0,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			// Une vente avec TVA refuse un produit au taux inconnu (`Product::acceptVatRate()`)
			'vat' => \product\ProductSetting::getStartVat($eStructure),
			'discountable' => TRUE,
			'duplicateOf' => new \product\Product()
		]);

		\product\ProductLib::create($eProduct);

		$eOffer = new \catalog\Offer([
			'structure' => $eStructure,
			'type' => $eDate['type'],
			'date' => $eDate,
			'catalog' => new \catalog\Catalog(),
			'product' => \product\ProductLib::getById($eProduct['id']),
			'packaging' => NULL,
			'price' => 6.0,
			'priceInitial' => NULL,
			'priceSteps' => []
		]);

		// Sans build() : une offre de date ne se construit pas seule (`getPropertiesCreate()` la refuse hors API), et
		// `Date::productsList`, qui la fait naître, refuserait ce décor, une offre directe de producteur sur une date de
		// boutique collective. Le test n'éprouve pas l'offre, il lui faut une ligne que l'enregistrement relit par son id
		\catalog\OfferLib::create($eOffer);

		return $eOffer;

	}

	private function getKeys(\Collection $c): array {
		return array_keys($c->getArrayCopy());
	}

}
?>
