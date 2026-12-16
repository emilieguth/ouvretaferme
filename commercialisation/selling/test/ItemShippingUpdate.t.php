<?php
namespace selling;

/**
 * La ligne des frais de livraison d'une vente garde son bouton de réglage.
 *
 * Signalé le 2026-10-02 (Camille, sur Discord) : les frais de livraison posés par une commande en
 * ligne ne se retiraient plus depuis la liste des articles.
 *
 * La ligne de frais n'est pas un article qu'on modifie : `Item::acceptWrite()` la refuse, et son
 * montant se règle dans le formulaire de la vente (« Frais de livraison », vidé pour les retirer).
 * Son bouton y mène. La colonne des actions demandait `assertWrite()` à chaque article depuis le
 * 2026-09-05 (`69aaa5602`), donc `acceptWrite()` aussi, et la ligne de frais perdait son bouton sans
 * que rien d'autre ne change à l'écran.
 *
 * Le bouton suit `Sale::acceptUpdateDelivery()`, qui est ce qui met le champ dans le formulaire : une
 * vente livrée ne le montre pas, il ne mènerait à rien.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=ItemShippingUpdate
 */
class ItemShippingUpdateTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	/** La liste des articles d'une vente, telle que sa page la rend. */
	private function getList(Sale $eSale): string {

		$eSale = SaleLib::getById($eSale['id']);

		$cItem = ItemLib::getBySale($eSale, withIngredients: TRUE);
		GridLib::applyPriceStepsByCustomer($cItem, $eSale['customer'], $eSale['type']);

		return new ItemUi()->getBySale($eSale, $cItem);

	}

	private function hasShippingItem(Sale $eSale): bool {
		return ItemLib::getBySale(SaleLib::getById($eSale['id']))->find(fn(Item $eItem) => $eItem->isShipping())->notEmpty();
	}

	private function getGear(Sale $eSale): string {
		return 'href="/selling/sale:update?id='.$eSale['id'].'"';
	}

	public function testShippingLineLeadsToTheSaleForm(): void {

		$eSale = $this->createSale(properties: ['preparationStatus' => Sale::CONFIRMED, 'shipping' => 4.5]);
		$this->createItem($eSale, $this->getProduct());

		$this->assertTrue($this->hasShippingItem($eSale), 'la vente porte une ligne de frais de livraison');
		$this->assertTrue(str_contains($this->getList($eSale), $this->getGear($eSale)), 'la ligne de frais mène au formulaire de la vente, où ils se retirent');

	}

	public function testDeliveredSaleOffersNothing(): void {

		$eSale = $this->createSale(properties: ['preparationStatus' => Sale::CONFIRMED, 'shipping' => 4.5]);
		$this->createItem($eSale, $this->getProduct());

		SaleLib::updatePreparationStatus(SaleLib::getById($eSale['id']), Sale::DELIVERED);

		$this->assertTrue($this->hasShippingItem($eSale), 'la vente livrée garde sa ligne de frais');
		$this->assertFalse(str_contains($this->getList($eSale), $this->getGear($eSale)), 'livrée, le formulaire ne porte plus le champ : le bouton ne s\'affiche pas');

	}

	public function testSaleWithoutShippingHasNoGear(): void {

		$eSale = $this->createSale(properties: ['preparationStatus' => Sale::CONFIRMED]);
		$this->createItem($eSale, $this->getProduct());

		$this->assertFalse(str_contains($this->getList($eSale), $this->getGear($eSale)), 'sans frais de livraison, aucune ligne ne mène au formulaire de la vente');

	}

}
?>
