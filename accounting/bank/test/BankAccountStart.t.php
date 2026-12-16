<?php
namespace bank;

/**
 * La page des opérations bancaires sans compte ouvre sur une bande (chantier ds-compta, lot 2). Le
 * geste n'est offert qu'à qui peut créer un compte : un observateur lit la bande sans bouton.
 *
 * Lancement : dev/test package=bank file=BankAccountStart
 */
class BankAccountStartTest extends \account\AccountingTest {

	public function testStartCarriesSingleGesture(): void {

		$eStructure = \structure\Structure::getConnected();

		$create = 'href="'.\structure\StructureUi::urlConnected('/bank/account:create', $eStructure).'"';

		$h = new BankAccountUi()->getStart($eStructure, new \financialYear\FinancialYear(), TRUE);

		$this->assertTrue(str_contains($h, $create), 'la bande ouvre la création du compte');

		$h = new BankAccountUi()->getStart($eStructure, new \financialYear\FinancialYear(), FALSE);

		$this->assertFalse(str_contains($h, $create), 'sans le droit de créer un compte, la bande n\'offre pas la création');
		$this->assertDiffer('', $h, 'mais reste affichée');

	}

}
?>
