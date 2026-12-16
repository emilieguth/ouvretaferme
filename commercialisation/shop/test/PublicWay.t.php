<?php
namespace shop;

/**
 * Parmi les commandes en cours d'un client, une zone n'a qu'un geste plein, et des voies égales n'en
 * ont aucun. Ce qui se compte, ce sont les voies que l'écran offre, pas les ventes : deux paniers
 * d'un même client sur une livraison (boutique à plusieurs commandes par livraison) sont deux voies
 * dont aucune ne précède l'autre.
 *
 * Aucune base : les ventes sont construites à la main, seuls leur id et leur état comptent.
 *
 * Lancement : dev/test package=shop file=PublicWay
 */
class PublicWayTest extends \Test {

	public function testCurrentSalesLeadByTheirOwnWay(): void {

		$ui = new SaleUi();

		$basket1 = $this->sale(11, \selling\Sale::BASKET);
		$basket2 = $this->sale(12, \selling\Sale::BASKET);
		$confirmed1 = $this->sale(21, \selling\Sale::CONFIRMED);
		$confirmed2 = $this->sale(22, \selling\Sale::CONFIRMED);

		$this->assertEquals(21, $ui->getCurrentMainId(new \Collection([21 => $confirmed1])), 'une commande seule mène sa zone');
		$this->assertEquals(11, $ui->getCurrentMainId(new \Collection([11 => $basket1])), 'un panier seul mène sa zone');
		$this->assertEquals(11, $ui->getCurrentMainId(new \Collection([11 => $basket1, 21 => $confirmed1])), 'à côté d\'une commande confirmée, le panier à finaliser mène');
		$this->assertEquals(NULL, $ui->getCurrentMainId(new \Collection([11 => $basket1, 12 => $basket2])), 'deux paniers sont des voies égales');
		$this->assertEquals(NULL, $ui->getCurrentMainId(new \Collection([11 => $basket1, 12 => $basket2, 21 => $confirmed1])), 'deux paniers et une commande : aucune ne mène');
		$this->assertEquals(NULL, $ui->getCurrentMainId(new \Collection([21 => $confirmed1, 22 => $confirmed2])), 'deux commandes confirmées sont des voies égales');

		// La commande collective créée à la volée arrive sous la clé 0 (SaleLib::getCurrentSalesForDateShared())
		$this->assertEquals(21, $ui->getCurrentMainId(new \Collection([$confirmed1])), 'l\'id se lit sur la vente, pas sur la clé de la collection');

	}

	private function sale(int $id, string $preparationStatus): \selling\Sale {
		return new \selling\Sale(['id' => $id, 'preparationStatus' => $preparationStatus]);
	}

}
?>
