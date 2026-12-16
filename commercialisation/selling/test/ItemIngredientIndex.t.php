<?php
namespace selling;

/**
 * Les lignes d'une vente rangées par produit gardent la composition de leurs produits composés.
 *
 * Relevé le 07/11/2026 : la page d'une vente de caisse rangeait ses lignes par produit sans leurs
 * ingrédients, et ItemUi::getComposition(), qui lit cItemIngredient sous chaque produit composé,
 * levait « Call to a member function empty() on null » (rejoué sur la vente 483809 de la copie de
 * production). Chargés avec les lignes et rangés avec elles, un ingrédient prenait la clé de la ligne
 * principale du même produit.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=ItemIngredientIndex
 */
class ItemIngredientIndexTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function testIngredientsStayUnderTheirLineWhenIndexedByProduct(): void {

		$eProduct = $this->getProduct();
		$eProductComposition = $this->createProduct('Panier du décor', ['profile' => \product\Product::COMPOSITION, 'plant' => NULL, 'unit' => NULL]);

		$eSale = $this->createSale();
		$eItemMain = $this->createItem($eSale, $eProduct, number: 2.0)->first();
		$eItemComposition = $this->createItem($eSale, $eProductComposition)->first();

		// La composition et son ingrédient sont posés en base sans build() : ce qui se contrôle ici est le
		// rangement des lignes à la lecture, et la vente qui porte la composition n'a pas d'importance.
		// L'ingrédient a le produit d'une ligne principale de la vente, le cas qui faisait collision.
		$eComposition = $this->createSale();
		Item::model()->update($eItemComposition, ['composition' => $eComposition]);

		$eItemIngredient = Item::model()
			->select(Item::model()->getProperties())
			->whereId($eItemMain)
			->get();

		unset($eItemIngredient['id']);
		$eItemIngredient['ingredientOf'] = $eItemComposition;
		$eItemIngredient['number'] = 5.0;

		Item::model()->insert($eItemIngredient);

		$cItem = ItemLib::getBySale($eSale, withIngredients: TRUE, index: 'product');

		$this->assertTrue($cItem[$eProduct['id']]->is($eItemMain), 'sous la clé du produit, la ligne principale et non son homonyme en ingrédient');
		$this->assertEquals(2, $cItem->count(), 'deux lignes principales, l\'ingrédient reste sous sa ligne');

		$cItemIngredient = $cItem[$eProductComposition['id']]['cItemIngredient'];
		$this->assertEquals(1, $cItemIngredient->count(), 'le produit composé porte son ingrédient');
		$this->assertTrue($cItemIngredient->first()->is($eItemIngredient), 'l\'ingrédient est celui de la composition');

	}

}
