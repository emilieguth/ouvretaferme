<?php
namespace selling;

/**
 * Prix unitaire d'une ligne de vente hors et toutes taxes, Item::getUnitPriceExcludingVat() et
 * Item::getUnitPriceIncludingVat().
 *
 * Le prix unitaire net se déduit du montant net de la ligne divisé par la quantité, parce que le
 * net porte la remise globale et le rééquilibrage des arrondis (ItemLib::balanceNetPricingField())
 * que `unitPrice` ne connaît pas. Une ligne à quantité nulle n'a plus rien à diviser : 373 lignes
 * facturées du parc de développement portent `number = 0` au 05/09/2026, toutes à montant nul,
 * et 348 d'entre elles gardent un `unitPrice` renseigné. L'envoi de la facture #30623 au PDP
 * s'est arrêté sur la première d'entre elles (Division by zero, Item.e.php:48).
 *
 * Sur une telle ligne, le prix unitaire est celui saisi, replacé dans le mode de taxes de la
 * vente comme le fait déjà getUnitInitialPriceExcludingVat() : la ligne s'écrit alors quantité 0,
 * prix saisi, montant 0, ce que le PDF de la facture montre déjà et ce que EN 16931 accepte.
 *
 * Le même chantier a montré que `vatRate` est un pourcentage (5.5, jamais 0.055 : cf.
 * ItemLib::getPriceIncludingVat(), qui divise par 100) alors que les deux getters du prix initial
 * l'ajoutaient à 1 tel quel : sur une vente TTC, un prix initial de 10 à 5,5 % sortait à 1,54 hors
 * taxes au lieu de 9,48. Le prix de référence (BT-148) et la remise (BT-147) des lignes remisées
 * d'une vente TTC étaient donc faux dans l'UBL, sur 884 lignes facturées du parc de développement.
 *
 * Lancement : dev/test package=selling file=ItemUnitPrice
 */
class ItemUnitPriceTest extends \Test {

	private function prepare(string $taxes, ?float $number, ?float $packaging, float $unitPrice, float $vatRate, float $netExcludingVat, float $netIncludingVat, ?float $unitPriceInitial = NULL): Item {

		return new Item([
			'sale' => new Sale(['taxes' => $taxes]),
			'number' => $number,
			'packaging' => $packaging,
			'unitPrice' => $unitPrice,
			'unitPriceInitial' => $unitPriceInitial,
			'vatRate' => $vatRate,
			'netPriceExcludingVat' => $netExcludingVat,
			'netPriceIncludingVat' => $netIncludingVat,
		]);

	}

	/** Le cas ordinaire ne bouge pas : le net divisé par la quantité, colisage compris. */
	public function testNetPriceIsDividedByQuantity(): void {

		$eItem = $this->prepare(Sale::EXCLUDING, 3.0, NULL, 2.50, 5.5, 7.20, 7.596);

		$this->assertEquals(2.40, $eItem->getUnitPriceExcludingVat(), 'net HT 7,20 sur 3 unités : la remise globale est dans le net, pas dans unitPrice');
		$this->assertEquals(2.53, $eItem->getUnitPriceIncludingVat(), 'net TTC 7,596 sur 3 unités');

		$eItem = $this->prepare(Sale::EXCLUDING, 2.0, 5.0, 2.50, 5.5, 25.0, 26.375);

		$this->assertEquals(2.50, $eItem->getUnitPriceExcludingVat(), 'deux colis de cinq : la quantité facturée est de dix');
		$this->assertEquals(2.64, $eItem->getUnitPriceIncludingVat(), 'idem toutes taxes');

	}

	/** La ligne qui a fait tomber l'envoi : quantité 0, prix saisi 10 sur une vente HT. */
	public function testZeroQuantityFallsBackToUnitPrice(): void {

		$eItem = $this->prepare(Sale::EXCLUDING, 0.0, NULL, 10.0, 5.5, 0.0, 0.0);

		$this->assertEquals(10.0, $eItem->getUnitPriceExcludingVat(), 'vente HT : le prix saisi est déjà hors taxes');
		$this->assertEquals(10.55, $eItem->getUnitPriceIncludingVat(), 'vente HT : le prix toutes taxes s\'obtient en appliquant le taux');

		$eItem = $this->prepare(Sale::INCLUDING, 0.0, 5.0, 10.0, 5.5, 0.0, 0.0);

		$this->assertEquals(9.48, $eItem->getUnitPriceExcludingVat(), 'vente TTC : le prix saisi est toutes taxes, on retire le taux');
		$this->assertEquals(10.0, $eItem->getUnitPriceIncludingVat(), 'vente TTC : le prix saisi est rendu tel quel');

	}

	/** Le schéma admet aussi une quantité absente ; elle se traite comme une quantité nulle. */
	public function testNullQuantityFallsBackToUnitPrice(): void {

		$eItem = $this->prepare(Sale::EXCLUDING, NULL, NULL, 4.0, 0.0, 0.0, 0.0);

		$this->assertEquals(4.0, $eItem->getUnitPriceExcludingVat(), 'quantité absente, taux nul');
		$this->assertEquals(4.0, $eItem->getUnitPriceIncludingVat(), 'quantité absente, taux nul, toutes taxes');

	}

	/** Le prix initial suit la même conversion, avec le taux lu en pourcentage. */
	public function testInitialPriceReadsRateAsPercent(): void {

		$eItem = $this->prepare(Sale::INCLUDING, 1.0, NULL, 8.0, 5.5, 7.58, 8.0, unitPriceInitial: 10.0);

		$this->assertEquals(9.48, $eItem->getUnitInitialPriceExcludingVat(), 'vente TTC : 10 / 1,055, et non 10 / 6,5');
		$this->assertEquals(10.0, $eItem->getUnitInitialPriceIncludingVat(), 'vente TTC : le prix initial saisi est toutes taxes');

		$eItem = $this->prepare(Sale::EXCLUDING, 1.0, NULL, 8.0, 20.0, 8.0, 9.6, unitPriceInitial: 10.0);

		$this->assertEquals(10.0, $eItem->getUnitInitialPriceExcludingVat(), 'vente HT : le prix initial saisi est hors taxes');
		$this->assertEquals(12.0, $eItem->getUnitInitialPriceIncludingVat(), 'vente HT : 10 x 1,20, et non 10 x 21');

	}

}
