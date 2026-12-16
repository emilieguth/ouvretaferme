<?php
namespace shop;

/**
 * Le panier d'un adhérent dont la commande porte la part due d'une souscription d'AMAP (I1,
 * morceau 2). La part due n'est jamais dans le panier posté : un panier vide n'est donc pas une
 * commande vide, il retire les produits pris en plus et laisse la part due.
 *
 * Ce qui s'y prouve :
 * - l'étape `productsBasket` de `selling\Sale` accepte un panier vide quand la commande porte une
 *   part due, et le refuse toujours sur une commande qui n'en porte pas ;
 * - le minimum de commande ne s'applique pas à un panier vidé sur une commande qui porte une part
 *   due : il compte le panier libre (arbitrage du coordinateur du 03/10), et un panier libre vide
 *   n'est pas une commande en dessous du minimum, c'est l'absence de commande en plus.
 *
 * - `:getBasket` rend le panier d'une commande qui ne porte que sa part due, page et vue comprises,
 *   jusqu'au JSON que le navigateur reçoit ;
 * - une commande qui porte une part due ne s'annule pas depuis la boutique : l'annulation emporterait
 *   la vente du producteur (arbitrage du coordinateur du 03/10, après la contre-recette).
 *
 * Le disponible des cartes et la barre de la page de la date n'ont pas de test ici : ils se
 * recettent à l'écran, sur la date d'une AMAP dont une commande porte une part due.
 *
 * Décor : `\amap\SubscriptionFixtureTest`, l'adhérent étant le compte `USER`. Les helpers de décor
 * reprennent ceux de `SaleSubscription.t.php`, que ce lot ne modifie pas.
 *
 * Lancement : dev/test package=shop file=BasketDue
 */
class BasketDueTest extends \amap\SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		\mail\MailSetting::$devSendOnly = [];

	}

	/** Un panier vide sur la commande qui porte la part due : l'étape le laisse passer, vide. */
	public function testAnEmptyBasketIsAcceptedWhenTheSaleCarriesAPartDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order();

		[$eSaleReference, $cSale] = SaleLib::getWriteSaleForDate($scene['eShop'], $scene['eDate'], $scene['saleReference']);

		$cItem = \selling\ItemLib::getBySales($cSale, withIngredients: TRUE, public: TRUE);

		// Le témoin lit la part due sans `BasketLib::getItemsDue()`, que le correctif ajoute : sans lui, le
		// test doit rougir sur l'assertion qui suit, et non sur une méthode absente.
		$this->assertTrue($cItem->contains(fn(\selling\Item $eItem) => $eItem['subscription']->notEmpty()), 'témoin : la commande ne porte pas de part due');

		$fw = $this->buildBasket($eSaleReference, $scene, $cItem);

		$this->assertFalse($fw->has('Sale::productsBasket.check'), 'un panier vide est refusé sur une commande qui porte une part due');
		$this->assertTrue(
			$eSaleReference->offsetExists('basket') and $eSaleReference['basket'] === [],
			'le panier vide ne se pose pas vide, et `updateForShop()` l\'attend'
		);

	}

	/** Témoin du précédent : sans part due, un panier vide reste refusé. */
	public function testAnEmptyBasketIsStillRefusedWithoutAPartDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order();

		$eSaleCreate = new \selling\Sale([
			'shop' => $scene['eShop']
		]);

		$fw = $this->buildBasket($eSaleCreate, $scene, new \Collection());

		$this->assertTrue($fw->has('Sale::productsBasket.check'), 'un panier vide est accepté sur une commande neuve');

	}

	/** Les produits pris en plus se retirent tous, même sous le minimum de commande. */
	public function testAnEmptiedBasketIgnoresTheOrderMinimumWhenTheSaleCarriesAPartDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order();

		// Le minimum est posé sur la boutique en mémoire seulement : `applyShopOrderMin()` le lit sur la
		// boutique que porte la commande, et le test n'a rien à écrire en base pour l'atteindre.
		$scene['eShop']['orderMin'] = 10.0;

		$eItemDue = $this->items($scene['eSale'])->first();

		$this->update($scene, [
			$this->ordered($scene['eDate'], $this->product(5.0), 5.0, 3.0)
		]);

		$this->assertEquals(2, $this->items($scene['eSale'])->count(), 'témoin : la commande au-dessus du minimum n\'a pas ajouté sa ligne');

		$refused = FALSE;

		try {
			$this->update($scene, []);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertFalse($refused, 'le minimum de commande refuse de retirer les produits pris en plus');
		$this->assertEquals([$eItemDue['id']], $this->items($scene['eSale'])->getIds(), 'le panier vidé n\'a pas laissé la seule part due');

	}

	/**
	 * Le panier d'une commande dont la part due est seule : la page le prépare au lieu de renvoyer à la
	 * boutique, et la vue le rend. La vue est jouée parce que c'est elle qui a cassé en contre-recette :
	 * un test de la seule page passait.
	 */
	public function testGetBasketRendersAnOrderCarryingOnlyItsPartDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order();

		$this->setClock($scene['eDate']['orderStartAt']);

		$path = 'shop/public/'.$scene['eShop']['fqn'].'/'.$scene['eDate']['id'].'/:getBasket';

		$action = $this->executeRoute($path, ['reference' => $scene['saleReference']], ['products' => []]);

		$this->assertTrue($action instanceof \ViewAction, 'la page ne rend pas le panier : '.($action === NULL ? 'aucune action' : get_class($action)));

		if($action instanceof \ViewAction === FALSE) {
			return;
		}

		$json = $this->renderJson($action, '/shop/public/{fqn}/{date}/:getBasket');

		$this->assertEquals([], $json['basketProducts'], 'le panier du navigateur ne revient pas vide');
		$this->assertTrue(str_contains($json['basketSummary'], 'Dû au titre de mes contrats'), 'le panier ne montre pas la part due');

		// Sans produit en plus, le tableau des produits en plus n'a pas d'en-tête : celui qui reste est celui de la part due.
		$this->assertEquals(1, substr_count($json['basketSummary'], '<th class="text-end hide-xs-down">Prix unitaire</th>'), 'le tableau de la part due ne porte pas les intitulés du tableau voisin');

		// Sans produit en plus, le total de la semaine se pose dans le tableau de la part due, dont il
		// partage les colonnes : seul, dans une table à une ligne, il ne s'étirerait pas sous 576 px.
		$summary = $json['basketSummary'];
		$due = substr($summary, strpos($summary, 'id="shop-basket-summary-due"'), strpos($summary, 'id="shop-basket-summary-list"') - strpos($summary, 'id="shop-basket-summary-due"'));

		$this->assertTrue(str_contains($due, 'Total de la semaine, contrats compris'), 'le total de la semaine n\'est pas dans le tableau de la part due');
		$this->assertEquals(1, substr_count($summary, 'Total de la semaine, contrats compris'), 'le total de la semaine est rendu deux fois');

		$priceDue = round(\selling\Item::model()
			->select(['price'])
			->whereSale($scene['eSale'])
			->whereSubscription('!=', NULL)
			->getCollection()
			->sum('price'), 2);

		$this->assertTrue($priceDue > 0, 'témoin : la commande ne porte pas de part due');
		$this->assertEquals($priceDue, $json['basketPriceDue'], 'le titre « Valider ma commande » ne reçoit pas la part due');

	}

	/** L'annulation depuis la boutique refuse une commande qui porte une part due, et la vente reste confirmée. */
	public function testCancelIsRefusedWhenTheSaleCarriesAPartDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->order();

		$this->setClock($scene['eDate']['orderStartAt']);

		[$eSaleReference, $cSale] = SaleLib::getWriteSaleForDate($scene['eShop'], $scene['eDate'], $scene['saleReference']);

		$this->assertTrue($eSaleReference->acceptUpdateByCustomer(), 'témoin : la commande ne se modifie pas, l\'annulation serait refusée pour une autre raison');

		$fail = NULL;

		try {
			SaleLib::cancelForShop($scene['eShop'], $scene['eDate'], $eSaleReference, $cSale);
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
		}

		$this->assertEquals('selling\Sale::cancelByCustomer', $fail, 'l\'annulation d\'une commande qui porte une part due n\'est pas refusée');

		$status = \selling\Sale::model()
			->select('preparationStatus')
			->whereId($scene['eSale']['id'])
			->get()['preparationStatus'];

		$this->assertEquals(\selling\Sale::CONFIRMED, $status, 'la vente du producteur a été annulée');

	}

	// ---- Décor

	/**
	 * Une route POST jouée comme le routeur la joue, avec ses arguments d'adresse (`reference`) et son
	 * corps. Les deux se posent ensemble, ce que `executePageAction()` du décor d'AMAP ne fait pas.
	 */
	private function executeRoute(string $path, array $get, array $post): ?\Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, $post, $get + $post];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return NULL;
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/** Ce que la vue JSON pousse au navigateur, sur ce que la page a préparé. Forme reprise de `renderView()`. */
	private function renderJson(\ViewAction $action, string $name): array {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		require_once \Package::getFileFromUri('shop/public', 'view');

		$view = \View::get($name, $action);
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		return $template->export();

	}


	/**
	 * L'étape `productsBasket` jouée comme `:doUpdateSale` la joue, sur un panier vide. Aucune offre
	 * n'est lue : un panier vide n'en consulte pas, et l'étape n'attend que la présence de la liste.
	 * L'heure se pose dans la période de la date, l'étape refusant une date qui ne prend pas de commande.
	 */
	private function buildBasket(\selling\Sale $eSale, array $scene, \Collection $cItem): \FailWatch {

		$this->setClock($scene['eDate']['orderStartAt']);

		$eDate = $scene['eDate'];
		$eDate['cOffer'] = new \Collection();

		$eSale->merge([
			'shopDate' => $eDate,
			'cItem' => $cItem
		]);

		$_POST = ['products' => []];

		$fw = new \FailWatch();

		$eSale->build(['productsBasket'], $_POST);

		return $fw;

	}

	/**
	 * L'adhérent `USER` engagé sur le contrat de la scène, sa vente servie chez le producteur pour la
	 * première distribution, et la commande collective que la page lui ouvre pour l'y rattacher.
	 */
	private function order(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eUser = $this->getUser(self::USER);

		$eCustomerAmap = \selling\CustomerLib::getByUserAndStructure($eUser, $eStructureAmap);

		if($eCustomerAmap->empty()) {
			$eCustomerAmap = $this->customer($eStructureAmap, 'Compte', $eUser);
		}

		$eCustomerAmap = $this->addressed($eCustomerAmap);

		$this->engage($eStructureAmap, $eContract, $eCustomerAmap, $eProduct, $ePoint, $cDistribution);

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

		$eShop = ShopLib::getById($eDate['shop']['id']);
		$eShop['structure'] = \structure\StructureLib::getById($eShop['structure']['id']);
		$eShop['ccPoint'] = PointLib::getByStructure($eShop['structure']);
		$eShop['cShare'] = ShareLib::getByShop($eShop);
		$eShop['cStructure'] = $eShop['cShare']->getColumnCollection('structure', index: 'structure');

		$cCustomerExisting = \selling\CustomerLib::getByUserAndStructures($eUser, $eShop['cStructure']);

		$eSaleShared = SaleLib::getCurrentSalesForDateShared($eShop, $eDate, $eUser, $eCustomerAmap, $cCustomerExisting)->first();

		$this->assertTrue($eSaleShared->notEmpty(), 'témoin : aucune commande collective n\'a été ouverte');

		return [
			'eShop' => $eShop,
			'eDate' => $eDate,
			'ePoint' => $ePoint,
			'eUser' => $eUser,
			'eSale' => $eSale,
			'saleReference' => SaleLib::getReference($eSaleShared)
		];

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
	 * La fiche du collectif avec une adresse : `Shop.o.php` écrit au client de la commande à chaque
	 * enregistrement. Écrite sans `build()` (dispense des tests, CLAUDE.md) : une adresse que le schéma
	 * accepte, posée pour atteindre l'envoi et non pour éprouver la saisie. Le domaine est hors de
	 * `MailSetting::$devSendOnly`, vidé par `init()`, et `oldEmail` est posé parce que
	 * `CustomerLib::update()` le lit pour synchroniser les contacts.
	 */
	private function addressed(\selling\Customer $eCustomer): \selling\Customer {

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);
		$eCustomer['oldEmail'] = $eCustomer['email'];
		$eCustomer['email'] = 'zztest+i1-'.$eCustomer['id'].'@example.org';
		\selling\CustomerLib::update($eCustomer, ['email']);

		return \selling\CustomerLib::getById($eCustomer['id']);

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
			->select(['id', 'product', 'subscription', 'number'])
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

}
?>
