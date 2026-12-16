<?php
namespace selling;

/**
 * Quantité d'une ligne de vente au dix-millième, `selling\Item.number` et `packaging`.
 *
 * Une structure qui vend au poids reçoit de son atelier de découpe un colis pesé au gramme, et
 * facture ce poids-là : la colonne s'arrêtait au centième, donc 6,2385 kg devenait 6,24 kg et le
 * prix facturé ne correspondait plus à l'étiquette du colis. Les quantités suivent désormais les
 * prix unitaires, passés à quatre décimales le 29/01/2026, et la ligne de facture électronique
 * reçue (`invoicing\Line.number`), qui les porte déjà.
 *
 * Le contrôle porte sur les trois chemins qui écrivent la quantité : celui qu'on saisit, celui que
 * le verrou déduit du prix, et celui que l'écran affiche.
 *
 * Lancement : dev/test package=selling file=ItemQuantityDecimal
 */
class ItemQuantityDecimalTest extends \catalog\CatalogFixtureTest {

	/** Le poids d'un colis pesé au gramme, le cas qui a motivé le changement. */
	private const NUMBER = 6.2385;

	private const UNIT_PRICE = 12.40;

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	private function createItemWithNumber(float $number, float $unitPrice = self::UNIT_PRICE): Item {

		$cItem = $this->createItem($this->createSale(), $this->getProduct(), number: $number, unitPrice: $unitPrice);

		return ItemLib::getById($cItem->first()['id']);

	}

	/** La quantité saisie revient de la base telle quelle, et le montant se calcule dessus. */
	public function testQuantityKeepsFourDecimals(): void {

		$eItem = $this->createItemWithNumber(self::NUMBER);

		$this->assertEquals(self::NUMBER, $eItem['number'], 'la quantité saisie au dix-millième revient intacte de la base');
		$this->assertEquals(77.36, $eItem['price'], 'le montant vaut 12,40 × 6,2385 arrondi au centime, et non 12,40 × 6,24');

	}

	/** Le montant reste au centime : élargir la quantité ne déplace pas la monnaie. */
	public function testAmountStaysOnTwoDecimals(): void {

		$eItem = $this->createItemWithNumber(self::NUMBER);

		$this->assertEquals(2, Item::model()->getPropertyDecimal('price'), 'un montant se facture au centime');
		$this->assertEquals(round($eItem['price'], 2), $eItem['price'], 'le montant écrit ne porte pas de millièmes d\'euro');

	}

	/**
	 * Le verrou NUMBER déduit la quantité du montant : elle se pose au centième. Personne n'a pesé
	 * 0,8133 kg, et le marché affichait ces quatre décimales sur chaque article vendu au prix.
	 */
	public function testDerivedQuantityStaysOnTwoDecimals(): void {

		$eItem = $this->createItemWithNumber(1.0);

		$eItem['locked'] = Item::NUMBER;
		$eItem['price'] = 10.0;
		$eItem['unitPrice'] = 3.0;

		ItemLib::update($eItem, ['locked', 'price', 'unitPrice']);

		$this->assertEquals(3.33, ItemLib::getById($eItem['id'])['number'], '10 € à 3 €/kg font 3,33 kg, pas 3,3333 kg');

	}

	/** L'affichage est le dernier endroit où une décimale se perd, et il est partagé par tous les écrans. */
	public function testDisplayShowsFourDecimals(): void {

		$this->assertTrue(str_contains(\product\UnitUi::getValue(self::NUMBER, 'kg'), '6,2385'), 'la quantité affichée porte ses quatre décimales');
		$this->assertTrue(str_contains(\product\UnitUi::getValue(2.5, 'kg'), '2,5'), 'une quantité courte ne gagne pas de zéros');

	}

}
?>
