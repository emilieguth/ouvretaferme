<?php
namespace selling;

/**
 * Des frais de livraison se posent sur une vente même quand la structure n'a plus son produit de
 * livraison.
 *
 * Erreur de production du 2026-10-02 sur `selling/sale:doUpdate` : « Property nature of Element
 * selling\Item is not set ». Une structure n'a aucun produit de profil `shipping`, alors que
 * toutes les autres en ont un (1 sur 6 705 dans la copie de production du 30/09). Seule la création
 * de la structure le pose, et son statut `special` le met hors de portée de tout geste de la
 * structure : elle ne pouvait ni le reposer ni contourner l'erreur.
 *
 * `ProductLib::getShippingByStructure()` rendait alors un produit vide, la ligne de frais naissait
 * sans produit, et `ItemLib::prepareCreate()` réclamait la nature qu'un produit lui aurait donnée. Il
 * recrée désormais le produit manquant.
 *
 * Le cache Redis n'est pas annulé avec la transaction : la clé est effacée avant et après chaque cas,
 * sinon elle garderait pendant 24 h un produit que l'annulation a retiré de la base.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=SaleShippingProductMissing
 */
class SaleShippingProductMissingTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	private function forgetShipping(): void {
		\product\ProductLib::deleteShippingCache($this->eStructure);
	}

	private function countShipping(): int {

		return \product\Product::model()
			->whereStructure($this->eStructure)
			->whereProfile(\product\Product::SHIPPING)
			->count();

	}

	public function testShippingIsSetWithoutShippingProduct(): void {

		$this->forgetShipping();

		try {

			// Un retrait direct et non `ProductLib::delete()` : le produit de livraison est `special`,
			// aucun chemin du produit ne le supprime, et c'est justement l'état qu'on reproduit
			\product\Product::model()
				->whereStructure($this->eStructure)
				->whereProfile(\product\Product::SHIPPING)
				->delete();

			$this->assertEquals(0, $this->countShipping(), 'la structure n\'a plus de produit de livraison');

			$eSale = $this->createSale(properties: ['preparationStatus' => Sale::CONFIRMED]);
			$this->createItem($eSale, $this->getProduct());

			$eSale = SaleLib::getById($eSale['id']);
			$eSale['shipping'] = 2.0;

			SaleLib::update($eSale, ['shipping']);

			$this->assertEquals(1, $this->countShipping(), 'le produit de livraison manquant est recréé');

			$eProductShipping = \product\ProductLib::getShippingByStructure($this->eStructure);

			$eItemShipping = Item::model()
				->select(['unitPrice', 'nature'])
				->whereSale($eSale)
				->whereProduct($eProductShipping)
				->get();

			$this->assertTrue($eItemShipping->notEmpty(), 'la vente porte sa ligne de frais de livraison');
			$this->assertEquals(2.0, $eItemShipping['unitPrice'], 'au montant posé');
			$this->assertEquals(Item::SILENT, $eItemShipping['nature'], 'avec la nature que le produit de livraison lui donne');

		} finally {
			$this->forgetShipping();
		}

	}

	public function testShippingProductIsNotDuplicated(): void {

		$this->forgetShipping();

		try {

			$this->assertEquals(1, $this->countShipping(), 'le décor porte son produit de livraison');

			$eProductShipping = \product\ProductLib::getShippingByStructure($this->eStructure);

			$this->assertTrue($eProductShipping->notEmpty(), 'il est rendu');
			$this->assertEquals(1, $this->countShipping(), 'et aucun second n\'est créé');

		} finally {
			$this->forgetShipping();
		}

	}

}
?>
