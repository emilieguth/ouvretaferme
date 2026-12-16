<?php
namespace taxReturn;

/**
 * Le signe d'un montant que les écrans de la liasse écrivent eux-mêmes devant abs() : le même que celui que
 * \util\TextUi::number() pose par ICU, collé au nombre, pour qu'aucun écran ne mêle deux signes (décidé le
 * 2026-12-11). Le trait d'union et le signe moins U+2212 ne se distinguent presque pas à l'œil, d'où ce test, qui
 * compare au rendu d'ICU plutôt qu'à un caractère recopié.
 *
 * Lancement : dev/test package=taxReturn file=AmountSign
 */
class AmountSignTest extends \Test {

	/** Ce qui a changé depuis le dépôt : un montant négatif, déposé ou calculé aujourd'hui. */
	public function testDepositSigned(): void {

		$ui = new class extends DepositUi {
			public function signed(int $value): string {
				return $this->getSigned($value);
			}
		};

		$this->assertEquals(\util\TextUi::number(-1200, 0), $ui->signed(-1200), 'un négatif s\'écrit comme ICU l\'écrit');
		$this->assertEquals(\util\TextUi::number(1200, 0), $ui->signed(1200), 'un positif sans signe');

	}

	/**
	 * Le calcul de la valeur nette fiscale d'une cession, les provisions pour vaches et l'historique d'une immobilisation
	 * passent l'opposé du montant à money() : un montant nul n'y prend aucun signe, un amortissement dérogatoire non repris
	 * à 0 compris.
	 */
	public function testMoneyOpposite(): void {

		$this->assertEquals(\util\TextUi::money(0.0), \util\TextUi::money(-0.0), 'un zéro opposé reste sans signe');
		$this->assertEquals('-'.\util\TextUi::money(1431.0), \util\TextUi::money(-1431.0), 'un négatif se colle au nombre');

	}

	/**
	 * Le détail d'une ligne de la liasse écrit ses montants en euros entiers : une reprise de subventions qui
	 * s'arrondit à zéro, ou qui vaut -0.0, s'y écrit « 0 », sans signe.
	 */
	public function testDetailZeroHasNoSign(): void {

		$eFinancialYear = new \financialYear\FinancialYear(['startDate' => '2025-01-01', 'endDate' => '2025-12-31']);

		foreach([-0.0, -0.4, 0.4] as $amount) {

			$panel = new LineUi()->getMicroGrantsDetail(new \structure\Structure(), $eFinancialYear, ['grants' => [], 'amount' => $amount], FALSE);

			$this->assertTrue(str_contains($panel->body, '<td class="text-end">0</td>'), 'une reprise de '.$amount.' s\'écrit « 0 »');
			$this->assertEquals(0, preg_match('/>[-\x{2212}]0</u', $panel->body), 'une reprise de '.$amount.' ne prend aucun signe');

		}

	}

	/** L'exonération des plus-values : un négatif, puis un positif qui compose un total. */
	public function testExemptionAmount(): void {

		$ui = new class extends ExemptionUi {
			public function amount(?int $value, string $sign = ''): string {
				return $this->getAmount($value, $sign);
			}
		};

		$this->assertEquals(\util\TextUi::number(-1200, 0), $ui->amount(-1200), 'un négatif s\'écrit comme ICU l\'écrit');
		$this->assertEquals('+'.\util\TextUi::number(300, 0), $ui->amount(300, '+'), 'le « + » d\'un terme se colle au nombre, comme le signe d\'un négatif');
		$this->assertEquals(\util\TextUi::number(300, 0), $ui->amount(300), 'un positif hors d\'un total reste sans signe');
		$this->assertEquals('', $ui->amount(0), 'un zéro reste vide');

	}

}
?>
