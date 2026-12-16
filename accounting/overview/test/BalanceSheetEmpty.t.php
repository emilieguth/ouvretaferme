<?php
namespace overview;

/**
 * Le bilan d'un exercice sans écriture. Le calcul rend alors une rubrique par catégorie et non un
 * tableau vide : la page affichait un bilan à 0 € et l'avertissement de clôture provisoire, sans jamais
 * atteindre l'écran vide (`BalanceSheetUi::getEmpty()`).
 *
 * Test pur : aucune base, les rubriques sont injectées telles que le calcul les rend.
 *
 * Lancement : dev/test package=overview file=BalanceSheetEmpty
 */
class BalanceSheetEmptyTest extends \Test {

	private function lines(): array {

		return array_fill_keys(BalanceSheetLib::getCategories(), []);

	}

	private function linesWithBank(): array {

		$lines = $this->lines();
		$lines['currentAssets'] = [['class' => '512']];

		return $lines;

	}

	public function testEmptyFinancialYearHasNoBalanceSheet(): void {

		$this->assertTrue(BalanceSheetLib::isEmpty($this->lines(), \financialYear\DocumentLib::CLOSING_PROVISIONAL, 0), 'clôture provisoire sans écriture : écran vide malgré les rubriques');
		$this->assertTrue(BalanceSheetLib::isEmpty($this->linesWithBank(), \financialYear\DocumentLib::CLOSING_PROVISIONAL, 0), 'clôture provisoire sans écriture : écran vide même avec des lignes à zéro');
		$this->assertTrue(BalanceSheetLib::isEmpty($this->linesWithBank(), \financialYear\DocumentLib::OPENING, 0), 'ouverture figée sans écriture : écran vide');
		$this->assertFalse(BalanceSheetLib::isEmpty($this->linesWithBank(), \financialYear\DocumentLib::CLOSING_PROVISIONAL, 1), 'une écriture suffit à rendre le bilan');

	}

	public function testProvisionalOpeningShowsThePreviousClosing(): void {

		$this->assertFalse(BalanceSheetLib::isEmpty($this->linesWithBank(), \financialYear\DocumentLib::OPENING_PROVISIONAL, 0), 'l\'ouverture provisoire montre la clôture de l\'exercice précédent, même sur un exercice vide');
		$this->assertTrue(BalanceSheetLib::isEmpty($this->lines(), \financialYear\DocumentLib::OPENING_PROVISIONAL, 0), 'exercice précédent sans écriture, ou premier exercice : l\'ouverture provisoire n\'a aucune ligne, écran vide');

	}

	public function testNoLineIsEmpty(): void {

		$this->assertTrue(BalanceSheetLib::isEmpty([], \financialYear\DocumentLib::OPENING_PROVISIONAL, 0), 'aucune rubrique : écran vide');
		$this->assertTrue(BalanceSheetLib::isEmpty($this->lines(), \financialYear\DocumentLib::CLOSING_PROVISIONAL, 3), 'des rubriques sans ligne, même avec des écritures : écran vide');

	}

}
