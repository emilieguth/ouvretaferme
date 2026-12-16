<?php
namespace overview;

/**
 * La raison sociale imprimée en tête du bilan et du compte de résultat sort échappée. Elle se saisit sans
 * filtre sur la structure et la clôture la fige dans l'exercice : rendue telle quelle, une balise posée par un
 * administrateur de la structure s'exécutait chez les autres lecteurs, dont le rôle Comptable et le support.
 *
 * Test pur : aucune base, la structure et l'exercice sont montés en mémoire, sans écriture.
 *
 * Lancement : dev/test package=overview file=LegalNameEscaped
 */
class LegalNameEscapedTest extends \Test {

	private const LEGAL_NAME = 'Les <b>Champs</b> & Cie';
	private const ESCAPED = 'Les &lt;b&gt;Champs&lt;/b&gt; &amp; Cie';

	private function structure(): \structure\Structure {

		return new \structure\Structure([
			'id' => 1,
			'legalName' => self::LEGAL_NAME,
		]);

	}

	private function financialYear(): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			'id' => 1,
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
		]);

	}

	public function testBalanceSheetTitle(): void {

		$categories = BalanceSheetLib::getCategories();
		$zero = array_fill_keys(['currentBrut', 'currentDepreciation', 'currentNet', 'comparisonBrut', 'comparisonDepreciation', 'comparisonNet'], 0.0);

		$html = new BalanceSheetUi()->getTable(
			$this->structure(),
			$this->financialYear(),
			new \financialYear\FinancialYear(),
			array_fill_keys($categories, []),
			array_fill_keys($categories, []),
			array_fill_keys($categories, $zero),
			new \Collection(),
			hasDetail: FALSE,
			isOpening: FALSE,
		);

		$this->assertTrue(str_contains($html, self::ESCAPED.' - exercice 2025'), 'bilan : la raison sociale sort échappée en tête');
		$this->assertFalse(str_contains($html, '<b>Champs</b>'), 'bilan : la balise de la raison sociale ne passe pas');

	}

	public function testIncomeStatementTitle(): void {

		$html = new IncomeStatementUi()->getTable(
			$this->structure(),
			new \financialYear\FinancialYear(),
			$this->financialYear(),
			[
				'expenses' => ['operating' => [], 'financial' => [], 'exceptional' => []],
				'incomes' => ['operating' => [], 'financial' => [], 'exceptional' => []],
			],
			new \Collection(),
			displaySummary: FALSE,
		);

		$this->assertTrue(str_contains($html, self::ESCAPED.' - exercice 2025'), 'compte de résultat : la raison sociale sort échappée en tête');
		$this->assertFalse(str_contains($html, '<b>Champs</b>'), 'compte de résultat : la balise de la raison sociale ne passe pas');

	}

}
?>
