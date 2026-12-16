<?php
namespace selling;

/**
 * La facturation mensuelle reçoit ses ventes de la requête, en listes par client : une vente d'une autre structure, ou
 * sans client, se refuse comme une vente introuvable.
 *
 * `buildCollectionForInvoice()` lisait le client de la première vente de chaque liste borné à la structure, puis
 * validait la valeur rendue : sans ligne, `getValue()` rendait NULL, et la page s'arrêtait sur une erreur PHP au lieu
 * d'un refus (relevé par le banc d'attaque le 2026-12-07). Une vente sans client rend un client vide, déjà refusé.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=InvoiceMonthlyForeignSale
 */
class InvoiceMonthlyForeignSaleTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function testASaleOfAnotherStructureIsNotFound(): void {

		$eSale = $this->createSale();

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($eStructureOther->is($this->eStructure)) {
			$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		}

		$this->checkNotFound($eStructureOther, $eSale, 'la vente d\'une autre structure');

	}

	/** Une vente sans client, ici le marché du décor, se refuse comme une vente introuvable. */
	public function testASaleWithoutCustomerIsNotFound(): void {

		$eSale = $this->createMarket();

		if($this->assertDecorPresent($eSale['customer']->empty(), 'le marché du décor n\'a pas de client') === FALSE) {
			return;
		}

		$this->checkNotFound($this->eStructure, $eSale, 'la vente sans client');

	}

	private function checkNotFound(\structure\Structure $eStructure, Sale $eSale, string $label): void {

		$eInvoice = InvoiceLib::getNew($eStructure, Invoice::FINAL);

		try {
			InvoiceLib::buildCollectionForInvoice($eStructure, $eInvoice, [(string)$eSale['id']]);
			$thrown = NULL;
		} catch(\Throwable $thrown) {
		}

		$this->assertTrue($thrown instanceof \NotExistsAction, $label.' se refuse comme introuvable, et non par '.($thrown === NULL ? 'aucun refus' : get_class($thrown).' : '.$thrown->getMessage()));

	}

}
?>
