<?php
namespace util;

/**
 * Le toutes taxes comprises d'un montant hors taxes, AmountUi::fromExcluding() et AmountUi::vatFromExcluding().
 *
 * 21 € HT à 5,5 % font 1,155 € de TVA, arrondis à 1,16 €, et 22,16 € TTC : c'est ce que rend la vente, et ce que
 * refait le destinataire d'une facture électronique (BR-S-09). Multiplié par 1 + 5,5 / 100, le hors taxes
 * donnait 22,154999… en flottant, arrondis à 22,15 €, et la facture portait 1,15 € de TVA.
 *
 * Lancement : dev/test package=util file=Amount
 */
class AmountTest extends \Test {

	public function testHalfCentRoundsUp(): void {

		$this->assertEquals(22.16, AmountUi::fromExcluding(21.0, 5.5), '21 € HT à 5,5 %');
		$this->assertEquals(1.16, AmountUi::vatFromExcluding(21.0, 5.5), '1,155 € de TVA');

		$this->assertEquals(-22.16, AmountUi::fromExcluding(-21.0, 5.5), 'un avoir, au même centime');
		$this->assertEquals(-1.16, AmountUi::vatFromExcluding(-21.0, 5.5), 'la TVA d\'un avoir');

	}

	/**
	 * Le TTC égale le HT plus la TVA (BR-CO-15), et la TVA le HT multiplié par le taux, arrondi au centime
	 * (BR-S-09), calculé ici en centimes entiers, sur les taux français et tous les montants de 0,01 € à 1 000 €.
	 */
	public function testEveryCentMatchesDecimalArithmetic(): void {

		$failures = [];

		foreach([20.0, 10.0, 8.5, 5.5, 2.1, 1.75, 1.05, 0.9] as $vatRate) {

			$basis = (int)round($vatRate * 100);

			for($cents = 1; $cents <= 100000; $cents++) {

				$product = $cents * $basis;
				$vatCents = intdiv($product, 10000) + (($product % 10000 >= 5000) ? 1 : 0);

				$excluding = $cents / 100;

				if(
					(int)round(AmountUi::vatFromExcluding($excluding, $vatRate) * 100) !== $vatCents or
					(int)round(AmountUi::fromExcluding($excluding, $vatRate) * 100) !== $cents + $vatCents
				) {
					$failures[] = $excluding.' € à '.$vatRate.' %';
				}

			}

		}

		$this->assertEquals([], array_slice($failures, 0, 5), count($failures).' montants s\'écartent du calcul décimal');

	}

}
?>
