<?php
namespace pass;

/**
 * La vente d'une livraison porte le nom du contenu figé à la souscription, et non celui que le produit a pris depuis
 * (`\selling\Item::fillFromProduct()`, ligne de profil PASS).
 *
 * - « Créer les ventes » de la liste de préparation (`DeliveryLib::createSales()`) ;
 * - « Marquer livrée » d'une livraison dont la vente n'existe pas encore (`DeliveryLib::done()`).
 *
 * Isolation : la transaction de la méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=pass file=FrozenName
 */
class FrozenNameTest extends PassFixtureTest {

	public function testRenamedProduct(): void {

		$eProduct = $this->createProduct('Courgette souscrite', [
			'privatePrice' => 2.7,
			'vat' => $this->getVat(5.5),
		]);

		$ePass = $this->subscribe($this->createOffer([], [
			$eProduct['id'] => 1,
		]));

		$eProduct['name'] = 'Courgette renommée';

		$this->inStructure($this->eStructure, fn() => \product\ProductLib::update($eProduct, ['name']));

		$this->assertEquals('Courgette renommée', \product\ProductLib::getById($eProduct['id'])['name'], 'le produit est renommé');

		$cDelivery = $this->getDeliveries($ePass);

		// « Créer les ventes » de la liste de préparation
		$this->assertEquals(1, DeliveryLib::createSales($this->eStructure, $cDelivery->first()['date']));
		$this->assertFrozenName($this->getDeliveries($ePass)->first());

		// « Marquer livrée » d'une livraison dont la vente n'existe pas encore
		$cDelivery->next();
		$eDelivery = $cDelivery->current();

		$this->assertTrue($eDelivery['sale']->empty(), 'la deuxième livraison n\'a pas encore de vente');
		$this->assertTrue(DeliveryLib::done($eDelivery));
		$this->assertFrozenName($this->getDeliveries($ePass)->offsetGet(1));

	}

	private function assertFrozenName(Delivery $eDelivery): void {

		$this->assertTrue($eDelivery['sale']->notEmpty(), 'la livraison a sa vente');

		$cItem = \selling\Item::model()
			->select(['name'])
			->whereSale($eDelivery['sale'])
			->getCollection();

		$this->assertEquals(
			['Courgette souscrite'],
			array_values($cItem->getColumn('name')),
			'la ligne porte le nom figé à la souscription'
		);

	}

}
?>
