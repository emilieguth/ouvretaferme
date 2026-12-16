<?php
namespace product;

/**
 * Test bout-en-bout du stock : l'historique des mouvements (product\Stock) et les trois gestes que
 * la ressource product porte — poser un solde, le faire varier, ouvrir et fermer le suivi.
 *
 * Chaque écriture vérifie les deux effets, la ligne au journal et le solde du produit : c'est ce
 * dernier que le reste du produit affiche, et il se recalcule dans le même passage.
 *
 * Lancement : dev/test package=product file=StockApi
 */
class StockApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new StockModel();
	}

	/** Le produit du décor, dont le suivi du stock est ouvert. */
	private function getProductStocked(): Product {

		return $this->once('productStocked', function() {

			StockLib::enable($this->getProduct());

			return ProductLib::getById($this->getProduct()['id']);

		});

	}

	/** Un mouvement de plus que la page n'en rend : la liste doit s'arrêter à la limite demandée. */
	public function testList(): void {

		$eProduct = $this->getProductStocked();

		$this->assertTrue($eProduct->notEmpty(), 'le décor pose un produit qui suit son stock');

		for($quantity = 1; $quantity <= 21; $quantity++) {
			StockLib::set($eProduct, (float)$quantity);
		}

		$response = $this->callApi('GET', 'stockList', get: ['product' => $eProduct['id'], 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertEquals(20, count($response['body']['list']), 'la liste s\'arrête à la limite');

		foreach($response['body']['list'] as $stock) {
			$this->assertEquals($eProduct['id'], $stock['product']);
			$this->assertTrue(array_key_exists('createdAt', $stock), 'la date du mouvement accompagne la ligne');
			$this->assertFalse(array_key_exists('createdBy', $stock));
		}

	}

	/**
	 * Le produit cadre la requête : la table n'a d'index que sur lui, et une liste bornée à la seule
	 * structure balaierait la clé primaire.
	 */
	public function testListRequiresProduct(): void {

		$response = $this->callApi('GET', 'stockList', get: ['limit' => 20]);

		$this->assertEquals(400, $response['status']);

	}

	/** Poser un solde : la quantité devient le stock, et une ligne entre au journal. */
	public function testSetStock(): void {

		$eProduct = $this->getProductStocked();

		$before = Stock::model()->whereProduct($eProduct)->count();

		$response = $this->callApi('PATCH', 'product/{id}/stock', body: [
			'quantity' => 42.0,
			'comment' => 'Inventaire API'
		], get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(42.0, $response['body']['stock'] ?? NULL, 'la quantité devient le solde');

		$this->assertEquals($before + 1, Stock::model()->whereProduct($eProduct)->count(), 'une ligne entre au journal');

		$eStock = Stock::model()
			->select(['quantity', 'balance', 'comment'])
			->whereProduct($eProduct)
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals('Inventaire API', $eStock['comment']);
		$this->assertEquals(42.0, $eStock['balance'], 'le solde après mouvement est enregistré');

	}

	/** Faire varier : la quantité s'ajoute au solde plutôt que de le remplacer. */
	public function testIncrementStock(): void {

		$eProduct = $this->getProductStocked();

		$this->callApi('PATCH', 'product/{id}/stock', body: ['quantity' => 10.0], get: ['id' => $eProduct['id']]);

		$plus = $this->callApi('PATCH', 'product/{id}/stock', body: [
			'quantity' => 4.0,
			'sign' => '+'
		], get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $plus['status']);
		$this->assertEquals(14.0, $plus['body']['stock'] ?? NULL, 'la quantité s\'ajoute');

		$moins = $this->callApi('PATCH', 'product/{id}/stock', body: [
			'quantity' => 6.0,
			'sign' => '-'
		], get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $moins['status']);
		$this->assertEquals(8.0, $moins['body']['stock'] ?? NULL, 'et se retire');

	}

	/**
	 * Un signe que l'écran ne connaît pas est refusé avant toute écriture.
	 *
	 * Ce cas ne signale pas sa propre régression : le contrôle retiré, le `match` sans `default` lève
	 * une UnhandledMatchError qui interrompt la méthode sans compter d'échec. Le contrôle du .a.php
	 * sert donc à rendre un refus lisible plutôt qu'une erreur serveur, et c'est le nombre
	 * d'assertions qui baisse s'il disparaît.
	 */
	public function testStockRejectsUnknownSign(): void {

		$eProduct = $this->getProductStocked();

		$before = Product::model()->whereId($eProduct)->getValue('stock');

		$response = $this->callApi('PATCH', 'product/{id}/stock', body: [
			'quantity' => 5.0,
			'sign' => '*'
		], get: ['id' => $eProduct['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('unknown_sign', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals($before, Product::model()->whereId($eProduct)->getValue('stock'), 'le refus n\'a rien écrit');

	}

	/** Un produit qui ne suit pas son stock n'en reçoit pas. */
	public function testStockRejectsProductWithoutStock(): void {

		$eProduct = $this->getProduct();

		$this->assertEquals(Product::INACTIVE, $eProduct['stockStatus'], 'le produit du décor ne suit pas son stock');

		$response = $this->callApi('PATCH', 'product/{id}/stock', body: ['quantity' => 5.0], get: ['id' => $eProduct['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Product::stock.inactive', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(AlertUi::getError('Product::stock.inactive', []), $response['body'][0]['message'] ?? NULL);

	}

	/** Ouvrir puis fermer le suivi. */
	public function testEnableAndDisableStock(): void {

		$eProduct = $this->getProduct();

		$this->assertEquals(Product::INACTIVE, $eProduct['stockStatus'], 'le produit du décor ne suit pas son stock');

		$enable = $this->callApi('PATCH', 'product/{id}/enableStock', get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $enable['status']);
		$this->assertEquals(Product::ACTIVE, $enable['body']['stockStatus'] ?? NULL);

		$disable = $this->callApi('PATCH', 'product/{id}/disableStock', get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $disable['status']);
		$this->assertEquals(Product::INACTIVE, $disable['body']['stockStatus'] ?? NULL);
		// `??` ne distingue pas une clé absente d'une valeur nulle, et c'est bien la valeur qu'on vérifie
		$this->assertTrue(array_key_exists('stock', $disable['body']), 'le solde est rendu');
		$this->assertEquals(NULL, $disable['body']['stock'], 'fermer le suivi efface le solde');

	}

	/**
	 * Une tête de famille ne suit jamais de stock : elle ne se vend pas, et chaque variante tient le
	 * sien. Elle n'est pas non plus dans la liste des produits de l'API, mais la garde ne tient pas à
	 * cela : elle vit sur l'élément.
	 */
	public function testEnableStockRejectsFamilyHead(): void {

		$eProduct = VariantLib::enable($this->getProduct());
		$this->assertTrue($eProduct->notEmpty(), 'les variantes s\'activent sur le produit du décor');

		$response = $this->callApi('PATCH', 'product/{id}/enableStock', get: ['id' => $eProduct['id']]);

		$this->assertEquals(404, $response['status'], 'un contenant n\'est pas un produit de l\'API');

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'stock/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
