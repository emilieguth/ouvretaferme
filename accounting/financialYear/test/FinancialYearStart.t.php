<?php
namespace financialYear;

/**
 * La bande de démarrage d'un exercice sans écriture (`FinancialYearUi::getStart()`, lot 8 du chantier
 * ds-compta). Sous chaque tenue, elle dit ce que les premières écritures rendront éditable : sans offre
 * d'historique, le livre des recettes n'avait que son titre.
 *
 * Tout se rend en mémoire, sans base.
 *
 * Lancement : dev/test package=financialYear file=FinancialYearStart
 */
class FinancialYearStartTest extends \Test {

	private function render(string $accountingMode): string {

		$eStructure = new \structure\Structure(['id' => 1, 'hasAccountingHelp' => FALSE]);

		$eFinancialYear = new FinancialYear([
			'id' => 101,
			'startDate' => '2026-01-01',
			'endDate' => '2026-12-31',
			'accountingMode' => $accountingMode,
		]);

		return new FinancialYearUi()->getStart($eStructure, $eFinancialYear, FALSE, FALSE, FALSE, new \company\AccountingHelp());

	}

	public function testCashReceiptsBandHasItsSentence(): void {

		$this->assertDiffer($this->render(FinancialYear::ACCOUNTING), $this->render(FinancialYear::CASH_RECEIPTS), 'livre des recettes sans offre d\'historique : la bande a sa phrase, qui n\'est pas celle du bilan');

	}

}
