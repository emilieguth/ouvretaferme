<?php
namespace pass;

/**
 * Un panier composé dans le contenu d'une offre : la vente d'une livraison porte ses ingrédients, comme une vente
 * ordinaire (`\selling\ItemLib::createIngredients()`), et les garde quand la livraison est décalée.
 *
 * Décor : un panier composé, sa composition à partir d'aujourd'hui sur la salade du décor, et une offre à rythme
 * qui le livre seul.
 *
 * Lancement : dev/test package=pass file=DeliveryComposition
 */
class DeliveryCompositionTest extends PassFixtureTest {

	public function testIngredientsBeforeAndAfterMove(): void {

		$eProductComposite = $this->createComposite();

		$ePass = $this->subscribe($this->createOffer([], [$eProductComposite['id'] => 1]));

		$this->assertEquals(1, DeliveryLib::createSales($this->eStructure, $this->getDeliveries($ePass)->first()['date']));

		$eDelivery = $this->getDeliveries($ePass)->first();

		$cItemIngredient = $this->getIngredients($eDelivery['sale']);

		$this->assertEquals([$this->getProductContent()['id']], $cItemIngredient->getColumnCollection('product')->getIds(), 'la vente de la livraison porte l\'ingrédient du panier');
		$this->assertEquals([$eDelivery['date']], array_values(array_unique($cItemIngredient->getColumn('deliveredAt'))));

		$moves = DeliveryLib::getMoveDates($eDelivery);
		$eDelivery['date'] = end($moves);

		$this->assertTrue(DeliveryLib::move($eDelivery));

		$cItemIngredientMoved = $this->getIngredients($eDelivery['sale']);

		$this->assertEquals($cItemIngredient->getIds(), $cItemIngredientMoved->getIds(), 'la livraison décalée garde les ingrédients de sa vente');
		$this->assertEquals([end($moves)], array_values(array_unique($cItemIngredientMoved->getColumn('deliveredAt'))), 'les ingrédients suivent la date de la livraison');

	}

	private function getIngredients(\selling\Sale $eSale): \Collection {

		return \selling\Item::model()
			->select(['id', 'product', 'deliveredAt', 'ingredientOf'])
			->whereSale($eSale)
			->where('ingredientOf IS NOT NULL')
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** Un panier aux particuliers, sans espèce ni unité, et sa composition d'aujourd'hui : une salade du décor. */
	private function createComposite(): \product\Product {

		$eProduct = $this->createProduct('Panier composé du décor', [
			'profile' => \product\Product::COMPOSITION,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'privatePrice' => 15.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		// Posée par `SaleLib::create()`, comme `selling/test/Composition.t.php` le fait pour une seconde structure :
		// l'écran de composition lit la structure connectée, que ce décor n'éprouve pas
		$eSaleComposition = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::COMPOSITION,
			'compositionOf' => $eProduct,
			'customer' => new \selling\Customer(),
			'type' => \selling\Sale::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => $eStructure->hasVat(),
			'deliveredAt' => \Clock::date(),
		]);

		\selling\SaleLib::create($eSaleComposition);

		$eProductContent = $this->getProductContent();

		\selling\ItemLib::createCollection($eSaleComposition, new \Collection([
			new \selling\Item([
				'sale' => $eSaleComposition,
				'structure' => $eStructure,
				'customer' => new \selling\Customer(),
				'name' => $eProductContent['name'],
				'product' => $eProductContent,
				'price' => 8.0,
				'unitPrice' => 4.0,
				'unitPriceInitial' => NULL,
				'number' => 2,
				'vatRate' => 20.0,
				'organic' => \selling\Item::NO,
				'qualities' => new \Set(),
				'locked' => \selling\Item::PRICE,
				'packaging' => NULL,
				'discountable' => FALSE,
			])
		]));

		return $eProduct;

	}

}
?>
