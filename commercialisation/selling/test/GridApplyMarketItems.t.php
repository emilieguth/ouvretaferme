<?php
namespace selling;

/**
 * Les articles d'un marché tels qu'un client les achète (`GridLib::applyMarketItemsByCustomer()`), que la caisse en
 * ligne et la route `grid` de l'appareil lisent de la même façon (chantier caisse, lot L3c-grille) : le prix et le
 * prix barré de la grille du client, puis les paliers de cette grille, jamais ceux du produit. Sans grille, l'article
 * garde son prix et les paliers du produit.
 *
 * Lancement : dev/test package=selling file=GridApplyMarketItems
 */
class GridApplyMarketItemsTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * Un marché à trois articles : `grille` et `paliers` sur un produit à paliers dès 5 à 2,50 €, `libre` sans produit,
	 * tous à 3 €.
	 *
	 * @return array{Sale, array<string, int>, array<string, \product\Product>}
	 */
	protected function openMarket(): array {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$products = [];
		$articles = [];

		foreach(['grille', 'paliers'] as $name) {
			$products[$name] = $this->createProduct('Produit '.$name.' '.uniqid(), ['privatePrice' => 3.0, 'privatePriceSteps' => [['from' => 5, 'price' => 2.5]]]);
			$articles[$name] = $this->createItem($eSaleMarket, $products[$name])->first()['id'];
		}

		$articles['libre'] = $this->createItem($eSaleMarket)->first()['id'];

		return [$eSaleMarket, $articles, $products];

	}

	/**
	 * Une grille au client du décor. Sans build() : il aurait vérifié les prix et le produit postés par le formulaire
	 * de la grille, alors que le décor fixe lui-même ces valeurs ; l'écriture passe quand même par le Lib.
	 */
	protected function createGrid(Customer $eCustomer, \product\Product $eProduct, float $price, ?float $priceInitial, array $priceSteps): void {

		$fw = new \FailWatch();

		GridLib::create(new Grid([
			'structure' => $this->eStructure,
			'customer' => $eCustomer,
			'group' => new CustomerGroup(),
			'product' => $eProduct,
			'price' => $price,
			'priceInitial' => $priceInitial,
			'priceSteps' => $priceSteps,
		]));

		$this->assertTrue($fw->ok(), 'la grille du décor est créée : '.json_encode($fw->get()));

	}

	/** Prix, prix barré, paliers et présence d'une grille de chaque article, après le calcul pour `$eCustomer`. */
	protected function apply(Sale $eSaleMarket, Customer $eCustomer): array {

		$cItemMarket = ItemLib::getBySaleForMarketDisplay($eSaleMarket);

		GridLib::applyMarketItemsByCustomer($cItemMarket, $eCustomer, Customer::PRIVATE);

		$articles = [];

		foreach($cItemMarket as $eItem) {
			$articles[$eItem['id']] = [(float)$eItem['unitPrice'], ($eItem['unitPriceInitial'] === NULL) ? NULL : (float)$eItem['unitPriceInitial'], $eItem['priceSteps'], $eItem['grid']->notEmpty()];
		}

		ksort($articles);

		return $articles;

	}

	public function testWithoutGrid(): void {

		[$eSaleMarket, $articles] = $this->openMarket();

		$expected = [
			$articles['grille'] => [3.0, NULL, [['from' => 5, 'price' => 2.5]], FALSE],
			$articles['paliers'] => [3.0, NULL, [['from' => 5, 'price' => 2.5]], FALSE],
			$articles['libre'] => [3.0, NULL, [], FALSE],
		];

		$this->assertEquals($expected, $this->apply($eSaleMarket, new Customer()), 'sans client, le prix et les paliers du produit');
		$this->assertEquals($expected, $this->apply($eSaleMarket, $this->getCustomer()), 'un client sans grille achète comme sans client');

	}

	public function testWithGrid(): void {

		[$eSaleMarket, $articles, $products] = $this->openMarket();

		$eCustomer = $this->getCustomer();

		$this->createGrid($eCustomer, $products['grille'], 2.2, 2.6, [['from' => 4, 'price' => 1.8]]);
		$this->createGrid($eCustomer, $products['paliers'], 2.8, NULL, []);

		$this->assertEquals([
			$articles['grille'] => [2.2, 2.6, [['from' => 4, 'price' => 1.8]], TRUE],
			$articles['paliers'] => [2.8, NULL, [], TRUE],
			$articles['libre'] => [3.0, NULL, [], FALSE],
		], $this->apply($eSaleMarket, $eCustomer), 'le prix et les paliers de la grille ; une grille sans palier efface ceux du produit ; un article sans produit reste');

	}

	/** La grille se calcule une fois pour tout le marché, quel que soit son nombre d'articles. */
	public function testGridIsReadOnce(): void {

		[$eSaleMarket, , $products] = $this->openMarket();

		$eCustomer = $this->getCustomer();

		$this->createGrid($eCustomer, $products['grille'], 2.2, NULL, []);

		$cItemMarket = ItemLib::getBySaleForMarketDisplay($eSaleMarket);

		$this->assertEquals($this->countQueries(fn() => GridLib::calculateByCustomer($eCustomer)), $this->countQueries(fn() => GridLib::applyMarketItemsByCustomer($cItemMarket, $eCustomer, Customer::PRIVATE)), 'les requêtes d\'un seul calcul de la grille');
		$this->assertEquals(0, $this->countQueries(fn() => GridLib::applyMarketItemsByCustomer($cItemMarket, new Customer(), Customer::PRIVATE)), 'aucune sans client');

	}

}
?>
