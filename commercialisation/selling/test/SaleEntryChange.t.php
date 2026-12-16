<?php
namespace selling;

/**
 * Ce qu'une vente écrite ou annulée par le champ de saisie change à la première page de la liste des ventes
 * (`SaleLib::getEntryChange()`, V1f), sur une page relue après coup avec une vente de plus.
 *
 * Aucune base : les ventes ne portent que leur id, la seule chose que la décision lit, et leur ordre est celui
 * de la liste.
 *
 * Lancement : dev/test package=selling file=SaleEntryChange
 */
class SaleEntryChangeTest extends \Test {

	private function getSales(int $number): \Collection {

		$cSale = new \Collection();

		for($id = 1; $id <= $number; $id++) {
			$cSale[$id] = new Sale(['id' => $id]);
		}

		return $cSale;

	}

	public function testWrite(): void {

		$change = SaleLib::getEntryChange($this->getSales(20), 'write', 7, FALSE);

		$this->assertEquals(7, $change['eSale']['id'], 'la vente écrite entre');
		$this->assertEquals(6, $change['previous'], 'après la précédente');
		$this->assertEquals(8, $change['next'], 'ou avant la suivante');
		$this->assertEquals(NULL, $change['removed'], 'rien ne sort d\'une page incomplète');

		$change = SaleLib::getEntryChange($this->getSales(20), 'write', 1, FALSE);
		$this->assertEquals(NULL, $change['previous'], 'la première n\'a pas de précédente');
		$this->assertEquals(2, $change['next'], 'elle se place avant la deuxième');

		$change = SaleLib::getEntryChange($this->getSales(20), 'write', 20, FALSE);
		$this->assertEquals(NULL, $change['next'], 'la dernière n\'a pas de suivante');

		$this->assertEquals(NULL, SaleLib::getEntryChange($this->getSales(20), 'write', 50, FALSE), 'une vente hors de la page ne change rien');
		$this->assertEquals(NULL, SaleLib::getEntryChange($this->getSales(20), 'write', 7, TRUE), 'une vente déjà affichée ne s\'insère pas deux fois');

	}

	public function testWriteFull(): void {

		$change = SaleLib::getEntryChange($this->getSales(101), 'write', 3, FALSE);
		$this->assertEquals(101, $change['removed'], 'la 101e sort de la page');
		$this->assertEquals(101, $change['eSaleRemoved']['id'], 'la vue reçoit la 101e pour juger de son intertitre');

		$this->assertEquals(NULL, SaleLib::getEntryChange($this->getSales(101), 'write', 101, FALSE), 'la 101e n\'y entre pas');

	}

	public function testCancel(): void {

		$this->assertEquals(NULL, SaleLib::getEntryChange($this->getSales(20), 'cancel', 50, FALSE), 'une ligne qui n\'était pas affichée ne change rien');

		$change = SaleLib::getEntryChange($this->getSales(20), 'cancel', 50, TRUE);
		$this->assertEquals(50, $change['removed'], 'la ligne affichée part');
		$this->assertTrue($change['eSale']->empty(), 'rien ne remonte d\'une page incomplète');
		$this->assertTrue($change['eSaleRemoved']->empty(), 'la vente annulée n\'est plus lue, son intertitre vient de la ligne affichée');

		$change = SaleLib::getEntryChange($this->getSales(101), 'cancel', 500, TRUE);
		$this->assertEquals(100, $change['eSale']['id'], 'la 100e remonte dans la page');
		$this->assertEquals(99, $change['previous'], 'après la 99e');

	}

}
?>
