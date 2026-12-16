<?php
namespace selling;

/**
 * Les totaux d'une facture adressée à un professionnel suivent l'arithmétique d'EN 16931, que la plateforme
 * agréée recalcule à la réception : la base de chaque taux est la somme des lignes au centime (BR-S-08), le
 * total hors taxes la somme des bases (BR-CO-10), la TVA la base multipliée par le taux puis arrondie
 * (BR-S-09), le total toutes taxes comprises la base augmentée de la TVA (BR-CO-15).
 *
 * Le 30/10/2026, la facture 39491, saisie toutes taxes comprises, est refusée avant envoi (BR-CO-10) : son
 * total hors taxes, déduit du total toutes taxes comprises des ventes, s'écartait d'un centime de la somme de
 * ses lignes. Trois lignes à 3,00 € TTC à 5,5 % reproduisent l'écart : chacune vaut 2,84 € HT, soit 8,52 €,
 * alors que 9,00 € TTC donnaient 8,53 € HT.
 *
 * Les ventes sont construites en mémoire, avec leurs lignes telles que `SaleLib::fillItems()` les charge :
 * rien n'est lu ni écrit en base.
 *
 * Lancement : dev/test package=selling file=InvoiceTotalsByLines
 */
class InvoiceTotalsByLinesTest extends \Test {

	/**
	 * @param array $lines Par ligne, le taux et le montant hors taxes, à 4 décimales comme la ligne le porte
	 */
	private function getSale(array $lines): Sale {

		$cItem = new \Collection();

		foreach($lines as [$vatRate, $netPriceExcludingVat]) {
			$cItem[] = new Item([
				'vatRate' => $vatRate,
				'netPriceExcludingVat' => $netPriceExcludingVat,
			]);
		}

		return new Sale(['cItem' => $cItem]);

	}

	/**
	 * Chaque égalité qu'EN 16931 impose, vérifiée sur les totaux rendus. Les montants sont comparés au centime,
	 * comme ils s'écrivent dans le document.
	 */
	private function assertStandard(array $totals, \Collection $cSale, string $label): void {

		$lines = [];

		foreach($cSale as $eSale) {
			foreach($eSale['cItem'] as $eItem) {
				$lines[(string)$eItem['vatRate']] = round(($lines[(string)$eItem['vatRate']] ?? 0.0) + round($eItem['netPriceExcludingVat'], 2), 2);
			}
		}

		$this->assertEquals(round(array_sum($lines), 2), $totals['priceExcludingVat'], $label.', BR-CO-10');

		$vat = 0.0;

		foreach($totals['vatByRate'] as $vatByRate) {

			$base = $lines[(string)$vatByRate['vatRate']];

			$this->assertEquals(round($base * $vatByRate['vatRate'] / 100, 2), $vatByRate['vat'], $label.' à '.$vatByRate['vatRate'].' %, BR-S-09');

			$vat += $vatByRate['vat'];

		}

		$this->assertEquals(count($lines), count($totals['vatByRate']), $label.', un total par taux');
		$this->assertEquals(round($vat, 2), $totals['vat'], $label.', BR-CO-14');
		$this->assertEquals(round($totals['priceExcludingVat'] + $totals['vat'], 2), $totals['priceIncludingVat'], $label.', BR-CO-15');

	}

	public function testIncludingFollowsTheLines(): void {

		$cSale = new \Collection([$this->getSale([[5.5, 2.84], [5.5, 2.84], [5.5, 2.84]])]);

		$totals = InvoiceLib::getTotalsByLines($cSale, Invoice::INCLUDING);

		$this->assertStandard($totals, $cSale, 'trois lignes à 3,00 € TTC');
		$this->assertEquals(8.52, $totals['priceExcludingVat'], 'le hors taxes est la somme des lignes, et non 8,53 €');
		$this->assertEquals(0.47, $totals['vat'], 'la TVA de 8,52 € à 5,5 %');
		$this->assertEquals(8.99, $totals['priceIncludingVat'], 'le toutes taxes comprises s\'écarte d\'un centime des 9,00 € saisis');
		$this->assertEquals([['vatRate' => 5.5, 'amount' => 8.99, 'vat' => 0.47]], $totals['vatByRate'], 'saisie toutes taxes comprises, le montant du taux est toutes taxes comprises');

	}

	public function testExcludingRoundsEachLine(): void {

		$cSale = new \Collection([
			$this->getSale([[5.5, 2.8436], [5.5, 2.8436], [20.0, 1.6583]]),
			$this->getSale([[5.5, 4.6445], [20.0, 10.2917]]),
		]);

		$totals = InvoiceLib::getTotalsByLines($cSale, Invoice::EXCLUDING);

		$this->assertStandard($totals, $cSale, 'deux ventes, deux taux');
		$this->assertEquals(10.32, $totals['vatByRate'][0]['amount'], 'à 5,5 %, chaque ligne est arrondie avant la somme : 2,84 + 2,84 + 4,64, et non 10,33');
		$this->assertEquals(11.95, $totals['vatByRate'][1]['amount'], 'à 20 %, 1,66 + 10,29');

	}

	public function testCreditNoteKeepsItsSign(): void {

		$cSale = new \Collection([$this->getSale([[5.5, -2.84], [5.5, -2.84], [5.5, -2.84]])]);

		$totals = InvoiceLib::getTotalsByLines($cSale, Invoice::INCLUDING);

		$this->assertStandard($totals, $cSale, 'un avoir');
		$this->assertEquals(-8.99, $totals['priceIncludingVat'], 'l\'avoir est le miroir de la facture');

	}

	public function testWithoutVat(): void {

		$cSale = new \Collection([$this->getSale([[0.0, 12.5], [0.0, 7.25]])]);

		$totals = InvoiceLib::getTotalsByLines($cSale, Invoice::EXCLUDING);

		$this->assertStandard($totals, $cSale, 'sans TVA');
		$this->assertEquals(19.75, $totals['priceIncludingVat'], 'sans TVA, le toutes taxes comprises est le hors taxes');

	}

}
?>
