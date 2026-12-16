<?php
namespace asset;

/**
 * Les montants du registre des immobilisations et du tableau des amortissements (`RegisterUi::number()`) : un montant
 * nul ou qui ne vaut zéro qu'une fois arrondi au centime s'écrit « 0,00 », sans signe, et un montant absent prend la
 * valeur de la cellule vide. Un zéro signé se lirait comme une dette (décidé le 2026-12-14).
 *
 * Lancement : dev/test package=asset file=RegisterNumber
 */
class RegisterNumberTest extends \Test {

	public function testZeroHasNoSign(): void {

		$ui = new RegisterUi();

		foreach([-0.004, -1e-9, 0.004, -0.0049999, '-0.001'] as $amount) {
			$this->assertEquals('0,00', $ui->number($amount, ''), var_export($amount, TRUE).' s\'écrit « 0,00 »');
		}

		$this->assertEquals('0', $ui->number(-0.4, '', 0), 'à l\'unité, -0,4 s\'écrit « 0 »');
		$this->assertEquals(\util\TextUi::number(-0.01, 2), $ui->number(-0.005, ''), 'la demi-unité s\'arrondit loin de zéro et garde son signe');

		$this->assertEquals('', $ui->number(-0.0, ''), 'un zéro exact prend la valeur de la cellule vide, signé ou non');
		$this->assertEquals('0,00', $ui->number(-0.0, NULL), 'sans valeur de cellule vide, un zéro exact s\'écrit « 0,00 »');
		$this->assertEquals('', $ui->number(NULL, ''), 'un montant absent prend la valeur de la cellule vide');

	}

}
?>
