<?php
namespace selling;

/**
 * La suppression en masse des articles d'une vente (`/selling/item:doDeleteCollection`) fait ce que fait
 * la roue de chaque article (`/selling/item:doDelete`, `ItemLib::delete()`), en un recalcul de la vente.
 *
 * Ce que ce fichier garde :
 *  - la vente qui perd deux articles sur trois finit comme sa jumelle, qui les perd un par un par
 *    `delete()` : mêmes montants, même nombre d'articles ;
 *  - comme la roue, la route ne rend pas le disponible d'un catalogue, que `deleteCollection()` rend
 *    pour ses autres appelants ;
 *  - la route refuse sans rien écrire des articles d'une vente livrée, de deux ventes, d'une vente de
 *    caisse, de deux structures, ceux d'un compte sans la commercialisation, et une ligne d'ingrédient,
 *    que la roue refuse aussi.
 *
 * Décor : la structure des tests d'API, ses ventes, ses articles et son catalogue posés dans la
 * transaction de la méthode et emportés par le rollback du `tearDown()`.
 *
 * Lancement : dev/test package=selling file=ItemDeleteCollection
 */
class ItemDeleteCollectionTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetCatalogs();

	}

	/**
	 * Un article lit son catalogue dans la mémoire de `CatalogLib::deferred()`, retenue par processus hors
	 * de la transaction : sans purge, un catalogue créé après qu'un autre fichier du paquet l'a remplie
	 * n'y est pas, et le catalogue annulé de ce fichier resterait dans celle des suivants.
	 */
	private function forgetCatalogs(): void {
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);
	}

	/** Une vente en brouillon, que rien ne fige, et trois articles hors catalogue à 3, 4 et 5 €. */
	private function createSaleWithItems(): Sale {

		$eSale = $this->createSale(properties: ['preparationStatus' => Sale::DRAFT]);

		foreach([3.0, 4.0, 5.0] as $unitPrice) {
			$this->createItem($eSale, number: 2.0, unitPrice: $unitPrice);
		}

		return $eSale;

	}

	private function getItems(Sale $eSale): \Collection {

		return Item::model()
			->select(Item::getSelection())
			->whereSale($eSale)
			->sort(['unitPrice' => SORT_ASC])
			->getCollection();

	}

	private function getTotals(Sale $eSale): array {

		return Sale::model()
			->select(['items', 'priceExcludingVat', 'priceIncludingVat', 'vat'])
			->whereId($eSale['id'])
			->get()
			->extracts(['items', 'priceExcludingVat', 'priceIncludingVat', 'vat']);

	}

	/** La route jouée comme la requête ajax de la barre de sélection. Rend l'action levée. */
	private function deleteByPage(array|int $ids, string $page = 'selling/item:doDeleteCollection', string $key = 'ids'): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], [$key => $ids], [$key => $ids]];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $page), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	private function countItems(array $ids): int {
		return Item::model()->whereId('IN', $ids)->count();
	}

	public function testRouteDeletesLikeTheWheel(): void {

		$eSaleWheel = $this->createSaleWithItems();
		$eSaleBatch = $this->createSaleWithItems();

		$this->assertEquals($this->getTotals($eSaleWheel), $this->getTotals($eSaleBatch), 'les deux ventes partent égales');

		// La roue, article par article
		foreach($this->getItems($eSaleWheel)->find(fn($eItem) => $eItem['unitPrice'] < 5.0) as $eItem) {
			ItemLib::delete($eItem);
		}

		// La barre, les deux mêmes articles en une fois
		$ids = $this->getItems($eSaleBatch)->find(fn($eItem) => $eItem['unitPrice'] < 5.0)->getIds();

		$this->assertEquals('ReloadLayerAction', $this->deleteByPage($ids));
		$this->assertEquals(0, $this->countItems($ids), 'les deux articles cochés sont supprimés');

		$totals = $this->getTotals($eSaleBatch);

		$this->assertEquals(1, $totals['items'], 'il reste l\'article non coché');
		$this->assertEquals($this->getTotals($eSaleWheel), $totals, 'la vente finit comme sa jumelle passée par la roue');

	}

	/**
	 * Un article d'un catalogue en disponible saisi : `deleteCollection()` le rend à l'offre pour ses
	 * autres appelants, la roue et la route ne le rendent pas.
	 */
	public function testAvailableStaysLikeTheWheel(): void {

		$eProduct = $this->getProduct();

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Disponible '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\catalog\CatalogLib::create($eCatalog);

		$this->forgetCatalogs();

		$eOffer = new \catalog\Offer([
			'structure' => $this->eStructure,
			'type' => \catalog\Offer::PRIVATE,
			'catalog' => $eCatalog,
			'product' => $eProduct,
			'price' => 3.0,
			'priceInitial' => NULL,
			'available' => 10.0,
		]);

		\catalog\OfferLib::create($eOffer);

		$eSale = $this->createSale(properties: ['preparationStatus' => Sale::DRAFT]);
		$this->createItem($eSale, $eProduct, number: 2.0);
		$this->createItem($eSale, $eProduct, number: 3.0);

		// Sans build() : un article de vente directe ne choisit pas son catalogue, que seule une commande en
		// boutique pose. C'est par lui que `deleteCollection()` retrouve l'offre à qui rendre le disponible.
		Item::model()
			->whereSale($eSale)
			->update(['catalog' => $eCatalog]);

		$cItem = $this->getItems($eSale);

		$this->assertEquals('ReloadLayerAction', $this->deleteByPage([$cItem->first()['id']]));
		$this->assertEquals(10.0, $this->getAvailable($eOffer), 'la route ne rend pas le disponible, comme la roue');

		ItemLib::deleteCollection($eSale, $this->getItems($eSale));
		$this->assertEquals(13.0, $this->getAvailable($eOffer), 'deleteCollection() le rend à ses autres appelants');

	}

	private function getAvailable(\catalog\Offer $eOffer): float {

		return \catalog\Offer::model()
			->select('available')
			->whereId($eOffer['id'])
			->getValue('available');

	}

	public function testRouteRefusesDeliveredSale(): void {

		$eSale = $this->createSaleWithItems();
		$ids = $this->getItems($eSale)->getIds();

		// Sans build() : seul le statut compte, `Item::acceptWrite()` n'acceptant qu'une vente en brouillon, confirmée ou préparée.
		Sale::model()->update($eSale, ['preparationStatus' => Sale::DELIVERED]);

		$this->assertEquals('NotExpectedAction', $this->deleteByPage($ids));
		$this->assertEquals(3, $this->countItems($ids), 'aucun article d\'une vente livrée n\'est supprimé');

	}

	public function testRouteRefusesTwoSales(): void {

		$ids = [
			$this->getItems($this->createSaleWithItems())->first()['id'],
			$this->getItems($this->createSaleWithItems())->first()['id'],
		];

		$this->assertEquals('NotExpectedAction', $this->deleteByPage($ids));
		$this->assertEquals(2, $this->countItems($ids), 'aucun article de deux ventes n\'est supprimé');

	}

	public function testRouteRefusesMarketSale(): void {

		$eSale = $this->createSaleWithItems();
		$ids = $this->getItems($eSale)->getIds();

		// Sans build() : une vente de caisse naît de la caisse, qu'un test ne joue pas, et un brouillon de
		// caisse est précisément ce que `Item::acceptDelete()` laisse supprimer.
		Sale::model()->update($eSale, ['profile' => Sale::SALE_MARKET, 'marketParent' => $this->createMarket()]);
		Item::model()->whereSale($eSale)->update(['profile' => Sale::SALE_MARKET]);

		$this->assertEquals('NotExpectedAction', $this->deleteByPage($ids));
		$this->assertEquals(3, $this->countItems($ids), 'aucun article d\'une vente de caisse n\'est supprimé');

	}

	public function testRouteRefusesIngredient(): void {

		$cItem = $this->getItems($this->createSaleWithItems());
		$eItemIngredient = $cItem->first();

		// Sans build() : un ingrédient se copie de sa composition (`ItemLib::buildIngredients()`), ce que le
		// décor ne monte pas. Seul le lien à sa ligne compte ici.
		Item::model()->update($eItemIngredient, ['ingredientOf' => $cItem->last()]);

		$this->assertEquals('NotExpectedAction', $this->deleteByPage([$eItemIngredient['id']]));
		$this->assertEquals('NotExpectedAction', $this->deleteByPage($eItemIngredient['id'], 'selling/item:doDelete', 'id'), 'la roue refuse aussi un ingrédient');
		$this->assertEquals(1, $this->countItems([$eItemIngredient['id']]), 'l\'ingrédient n\'est pas supprimé');

	}

	public function testRouteDeletesIngredientsWithTheirLine(): void {

		$cItem = $this->getItems($this->createSaleWithItems());
		[$eItemIngredient, $eItemKept, $eItemComposed] = [$cItem->first(), $cItem->find(fn($eItem) => $eItem['unitPrice'] === 4.0)->first(), $cItem->last()];

		// Sans build(), pour la même raison que dans testRouteRefusesIngredient() : la ligne composée ne porte
		// que le lien à une composition, que lit ItemLib::deleteCollection(), et l'ingrédient le lien à sa ligne
		Item::model()->update($eItemComposed, ['composition' => $this->createSale(properties: ['preparationStatus' => Sale::DRAFT])]);
		Item::model()->update($eItemIngredient, ['ingredientOf' => $eItemComposed]);

		$this->assertEquals('ReloadLayerAction', $this->deleteByPage([$eItemComposed['id']]));
		$this->assertEquals(0, $this->countItems([$eItemComposed['id'], $eItemIngredient['id']]), 'l\'ingrédient part avec sa ligne');
		$this->assertEquals(1, $this->countItems([$eItemKept['id']]), 'l\'article qui n\'est pas coché reste');

	}

	/** Un compte qui n'a pas la commercialisation de la structure, ici le client du décor. */
	public function testRouteRefusesStranger(): void {

		$ids = $this->getItems($this->createSaleWithItems())->getIds();

		\user\ConnectionLib::setOnline($this->getUser());

		try {
			$this->assertEquals('NotAllowedAction', $this->deleteByPage($ids));
		} finally {
			$this->setAdminOnline();
		}

		$this->assertEquals(3, $this->countItems($ids), 'un compte sans la commercialisation ne supprime rien');

	}

	/**
	 * Le témoin est un article de la vente passé dans le décor à une autre structure : la page ne voit
	 * qu'une vente. `connectByIds()` refuse le premier, et les gardes de chaque article, qui lisent sa
	 * structure (`canRead()`, `acceptWrite()`), restent derrière lui.
	 */
	public function testRouteRefusesTwoStructures(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$cItem = $this->getItems($this->createSaleWithItems());
		$eItem = $cItem->first();
		$eItemForeign = $cItem->last();

		// Aucun chemin du produit ne déplace un article : build() refuserait la propriété, posée ici pour le seul témoin
		Item::model()->update(new Item(['id' => $eItemForeign['id']]), ['structure' => $this->getStructureForeign()]);

		$ids = [$eItem['id'], $eItemForeign['id']];

		$this->assertEquals('NotExpectedAction', $this->deleteByPage($ids));
		$this->assertEquals(2, $this->countItems($ids), 'aucun article de deux structures n\'est supprimé');

	}

}
?>
