<?php
namespace cash;

/**
 * Sans cahier, la page des cahiers de caisse ouvre sur une bande d'accueil (chantier ds-compta, lot 3).
 * La bande ne mène pas aux modes de règlement, le formulaire dessous étant le geste, sauf sans mode de
 * règlement actif, où elle porte l'activation d'un mode à qui en a le droit.
 *
 * Lancement : dev/test package=cash file=RegisterStart
 */
class RegisterStartTest extends \account\AccountingTest {

	public function testStartWithoutButton(): void {

		$h = new RegisterUi()->getStart(FALSE, FALSE);

		$this->assertFalse(str_contains($h, '/payment/method:manage'), 'sans lien vers les modes de règlement');

	}

	public function testStartWithoutPaymentMethod(): void {

		$h = new RegisterUi()->getStart(TRUE, TRUE);

		$this->assertTrue(str_contains($h, 'href="'.\structure\StructureUi::urlConnected('/payment/method:manage').'"'), 'un lien active un mode de règlement');

	}

	public function testStartWithoutPaymentMethodNorRight(): void {

		$h = new RegisterUi()->getStart(TRUE, FALSE);

		$this->assertFalse(str_contains($h, '/payment/method:manage'), 'sans le droit, pas de lien vers les modes de règlement');
		$this->assertTrue($h !== new RegisterUi()->getStart(FALSE, FALSE), 'mais la bande dit qui peut lever le blocage, ce qu\'elle ne dit pas quand un mode est actif');

	}

}
?>
