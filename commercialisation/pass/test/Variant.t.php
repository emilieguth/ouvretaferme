<?php
namespace pass;

/**
 * Un abonnement dont le contenu porte une variante : le nom d'une variante se lit avec celui de son principal
 * (`\product\Product::getNameWithPrincipal()`), donc le produit que la souscription charge pour figer son nom doit
 * porter le nom du principal.
 *
 * - la souscription fige le nom de la variante avec son principal (`PassLib::buildProducts()`, contenu lu par
 *   `OfferProduct::getSelection()`) ;
 * - « Créer les ventes » et « Marquer livrée » créent la ligne de vente de la variante (`DeliveryLib::buildSale()`),
 *   qui garde ce nom figé (`\selling\Item::fillFromProduct()`, ligne de profil PASS).
 *
 * Isolation : la transaction de la méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=pass file=Variant
 */
class VariantTest extends PassFixtureTest {

	public function testSubscribeAndCreateSales(): void {

		$ePass = $this->subscribe($this->createVariantOffer());

		$cPassProduct = PassLib::getProducts($ePass);
		$this->assertEquals(
			['Ail famille du décor - Ail rose du décor', 'Salade du décor'],
			array_values($cPassProduct->getColumn('name')),
			'la souscription fige le nom de la variante avec son principal'
		);

		$cDelivery = $this->getDeliveries($ePass);

		// « Créer les ventes » de la liste de préparation
		$this->assertEquals(1, DeliveryLib::createSales($this->eStructure, $cDelivery->first()['date']));
		$this->assertVariantItem($this->getDeliveries($ePass)->first());

		// « Marquer livrée » d'une livraison dont la vente n'existe pas encore
		$cDelivery->next();
		$eDelivery = $cDelivery->current();

		$this->assertTrue($eDelivery['sale']->empty(), 'la deuxième livraison n\'a pas encore de vente');
		$this->assertTrue(DeliveryLib::done($eDelivery));
		$this->assertVariantItem($this->getDeliveries($ePass)->offsetGet(1));

	}

	// Une offre dont le contenu est une variante de la famille « Ail famille du décor » et la salade du décor
	private function createVariantOffer(): Offer {

		$eProduct = $this->createProduct('Ail rose du décor', [
			'privatePrice' => 3.5,
			'vat' => $this->getVat(20.0),
		]);

		$eProductPrincipal = $this->inStructure($this->eStructure, fn() => \product\VariantLib::enable($eProduct, \product\Product::VARIANT, 'Ail famille du décor'));

		$eProductVariant = \product\ProductLib::getById($eProduct['id']);
		$this->assertEquals($eProductPrincipal['id'], $eProductVariant['variantOf']['id'], 'le produit est devenu la première variante de la famille');

		return $this->createOffer([], [
			$eProductVariant['id'] => 1,
			$this->getProductContent()['id'] => 2,
		]);

	}

	private function assertVariantItem(Delivery $eDelivery): void {

		$this->assertTrue($eDelivery['sale']->notEmpty(), 'la livraison a sa vente');

		$cItem = \selling\Item::model()
			->select(['name'])
			->whereSale($eDelivery['sale'])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertEquals(
			['Ail famille du décor - Ail rose du décor', 'Salade du décor'],
			array_values($cItem->getColumn('name')),
			'la ligne de la variante porte le nom de son principal'
		);

	}

}
?>
