<?php
namespace shop;

/**
 * Le panier rouvert sur une commande ne reprend pas la ligne de frais de livraison.
 *
 * Cas de production du 14/11/2026, vente 506202 : « Modifier ma commande » rouvrait le panier avec
 * le produit des frais de livraison, qu'aucune offre ne porte. Le panier le retirait aussitôt en
 * affichant « Un produit a été retiré de votre panier : il n'est plus disponible sur cette
 * livraison. », alors que les trois produits commandés étaient tous disponibles.
 *
 * Lancement : dev/test package=shop file=BasketShipping
 */
class BasketShippingTest extends \Test {

	public function testShippingIsNotInTheBasket(): void {

		// Des lignes construites en mémoire : getProductsFromItem() ne lit que le produit et la
		// souscription de chaque ligne, sans rien relire en base.
		$cItem = new \Collection([
			new \selling\Item([
				'product' => new \product\Product(['id' => 101, 'profile' => \product\Product::PRODUCT]),
				'subscription' => new \amap\Subscription(),
				'number' => 3.0
			]),
			new \selling\Item([
				'product' => new \product\Product(['id' => 102, 'profile' => \product\Product::SHIPPING]),
				'subscription' => new \amap\Subscription(),
				'number' => 1.0
			])
		]);

		$this->assertEquals([101 => ['number' => 3.0]], BasketLib::getProductsFromItem($cItem), 'la ligne de frais de livraison est entrée dans le panier');

	}

}
?>
