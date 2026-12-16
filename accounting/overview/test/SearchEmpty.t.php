<?php
namespace overview;

/**
 * Le bilan d'un exercice vide n'offre pas de recherche (chantier ds-compta, lot 13). Depuis que la
 * recherche du bilan est une omnibox (gestion-mobile, lot 2d), la vue la construit seulement quand
 * `isBalanceSheetEmpty` est faux (`BalanceSheetEmpty.t.php`) et la passe au titre : le titre ne pose
 * plus de loupe à lui, qui doublerait l'omnibox, et ne montre que la recherche qu'on lui donne.
 *
 * Lancement : dev/test package=overview file=SearchEmpty
 */
class SearchEmptyTest extends \account\AccountingTest {

	public function testBalanceSheetTitleFollowsItsParameter(): void {

		$eStructure = \structure\StructureLib::getById(\structure\Structure::getConnected()['id']);
		$eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$this->assertEquals(0, substr_count(new HeaderUi()->getTitle($eStructure, AnalyzeLib::TAB_BALANCE_SHEET, hasData: TRUE), 'Lime.Search.toggle'), 'un bilan à montrer : pas de loupe en plus de l\'omnibox');
		$this->assertEquals(0, substr_count(new HeaderUi()->getTitle($eStructure, AnalyzeLib::TAB_BALANCE_SHEET, hasData: FALSE), 'util-omnibox'), 'un bilan vide : aucune recherche');

	}

}
?>
