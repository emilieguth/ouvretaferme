<?php
namespace cash;

/**
 * Le signe de la correction du solde initial que le panneau « Corriger le solde initial » écrit devant le montant :
 * le même que celui que \util\TextUi::money() pose par ICU, collé au nombre, pour qu'aucun écran ne mêle deux signes
 * (décidé le 2026-12-13). Le trait d'union et le signe moins U+2212 ne se distinguent presque pas à l'œil, d'où ce
 * test, qui compare au rendu d'ICU plutôt qu'à un caractère recopié.
 *
 * Lancement : dev/test package=cash file=InitialCorrectionSign
 */
class InitialCorrectionSignTest extends \Test {

	public function testSignIsGluedToTheNumber(): void {

		$this->assertEquals('+'.\util\TextUi::money(30.0), CashUi::getInitialCorrection(new Register(['initialCorrection' => 30.0])), 'une correction en plus colle son « + » au nombre');
		$this->assertEquals(\util\TextUi::money(-30.0), CashUi::getInitialCorrection(new Register(['initialCorrection' => -30.0])), 'une correction en moins s\'écrit comme ICU écrit un négatif');

	}

	public function testNoCorrectionHasNoSign(): void {

		$this->assertEquals(\util\TextUi::money(0.0), CashUi::getInitialCorrection(new Register(['initialCorrection' => 0.0])), 'sans correction, aucun signe');

	}

}
?>
