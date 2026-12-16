<?php
namespace cash;

/**
 * Un cahier créé sans opération ouvre sur le formulaire du solde initial, posté vers la création d'une
 * opération (chantier ds-compta, lot 11). Un cahier Stripe tire son solde du compte et ne le montre pas.
 *
 * Lancement : dev/test package=cash file=CashStart
 */
class CashStartTest extends \account\AccountingTest {

	public function testCashStartIsBandThenForm(): void {

		$eRegister = new Register([
			'id' => 1,
			'paymentMethod' => new \payment\Method(['fqn' => \payment\MethodLib::CASH]),
			'partnerStart' => FALSE,
		]);

		$h = new CashUi()->start($eRegister);

		$this->assertTrue(str_contains($h, '/cash/cash:doCreate'), 'le formulaire du solde poste vers la création d\'une opération');

		$eRegister['paymentMethod'] = new \payment\Method(['fqn' => \payment\MethodLib::ONLINE_CARD]);

		$this->assertEquals('', new CashUi()->start($eRegister), 'un cahier Stripe ne montre pas le formulaire');

	}

}
?>
