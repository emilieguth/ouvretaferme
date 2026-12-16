<?php
namespace overview;

/**
 * Tests d'intégration du compte de résultat (IncomeStatementLib) sur la structure de référence #7.
 *
 * Lancement : dev/test package=overview file=IncomeStatement
 */
class IncomeStatementTest extends \account\AccountingTest {

	const YEAR = '2025';

	/**
	 * Cohérence : le résultat agrégé par computeResult() (produits − charges, groupé par classe à 1 chiffre)
	 * doit égaler le net du compte de résultat détaillé getResultOperationsByFinancialYear()
	 * (mêmes montants, mais répartis par catégorie operating/financial/exceptional).
	 * Contrôle croisé des deux calculs de résultat.
	 */
	public function testResultatCoherent(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$eEmpty = new \financialYear\FinancialYear();

		$result = IncomeStatementLib::computeResult($eFinancialYear);

		$resultData = IncomeStatementLib::getResultOperationsByFinancialYear($eFinancialYear, isDetailed: FALSE, eFinancialYearComparison: $eEmpty);

		$sumCurrent = function(array $sections): float {
			$total = 0.0;
			foreach($sections as $lines) { // operating / financial / exceptional
				foreach($lines as $line) {
					$total += $line['current'];
				}
			}
			return $total;
		};

		$incomes = empty($resultData) ? 0.0 : $sumCurrent($resultData['incomes']);
		$expenses = empty($resultData) ? 0.0 : $sumCurrent($resultData['expenses']);

		$this->assertEquals(
			round($result, 2),
			round($incomes - $expenses, 2),
			'computeResult == (produits − charges) du compte de résultat '.self::YEAR
		);

	}

}
?>
