<?php
namespace journal;

/**
 * Le livre des recettes donne le résultat de référence (décidé le 2026-11-07), et un investissement n'en fait pas
 * partie (décidé le 2026-11-09) : il s'amortit, il ne se retranche pas des recettes de l'année. Les lectures qui
 * reprennent ce résultat rendent donc le même chiffre pour une même année : l'écran et le PDF du livre
 * (`summarizeBook()`), la Synthèse et sa courbe (`getSynthesis()`, `AnalysisLib::getMonthlyResult()`), la
 * ventilation des analyses (`AnalysisLib::getAccountBreakdown()`) et le dossier de gestion
 * (`ManagementFileLib::computePages()`).
 *
 * Le décor de la structure porte déjà des écritures : chaque lecture est faite avant et après celles du cas, et
 * seul l'écart se juge. Le cas pose 100 € de recette (701), 40 € d'achat (606) et 1 000 € d'investissement (2154),
 * sans TVA : l'écart attendu est de 100 € de recettes, 40 € de dépenses, 1 000 € d'investissements à part et 60 €
 * de résultat, posé à la main d'après la décision du 2026-11-09 et non lu dans le code.
 *
 * Lancement : dev/test package=journal file=CashReceiptsResult
 */
class CashReceiptsResultTest extends \bank\BankFixtureTest {

	private \financialYear\FinancialYear $eFinancialYear;

	private function setRegime(string $accountingMode): void {

		$this->eFinancialYear = $this->getFinancialYear();

		// Sans build() : l'écran de l'exercice refuse de changer la tenue d'un exercice qui porte des écritures
		$values = [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		];

		\financialYear\FinancialYear::model()
			->whereId($this->eFinancialYear['id'])
			->update($values);

		$this->eFinancialYear['accountingMode'] = $values['accountingMode'];
		$this->eFinancialYear['accountingType'] = $values['accountingType'];

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function line(string $account, string $type, float $amount): void {

		OperationLib::createFromValues([
			'financialYear' => $this->eFinancialYear['id'],
			'date' => \Clock::date(),
			'accountNumber' => $account,
			'accountLabel' => \account\AccountLabelLib::pad($account),
			'journalCode' => NULL,
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'operation' => NULL,
			'description' => 'Résultat du livre des recettes (test)',
			'type' => $type,
			'amount' => $amount,
			'vatRate' => 0.0,
		]);

	}

	/** Toutes les lectures du résultat, chacune ramenée à recettes, dépenses, investissements et résultat. */
	private function read(bool $hasVat): array {

		$cFinancialYear = new \Collection([$this->eFinancialYear['id'] => $this->eFinancialYear]);

		$book = CashReceiptsBookLib::getBook(
			$this->eFinancialYear['startDate'],
			$this->eFinancialYear['endDate'],
			$cFinancialYear,
			new \Search(['financialYear' => $this->eFinancialYear])
		);

		$synthesis = CashReceiptsBookLib::getSynthesis($this->eFinancialYear['startDate'], $this->eFinancialYear['endDate'], $cFinancialYear);

		$monthly = \overview\AnalysisLib::getMonthlyResult($this->eFinancialYear);

		$charges = \overview\AnalysisLib::getAccountBreakdown($this->eFinancialYear, '6');

		$pages = \overview\ManagementFileLib::computePages($this->eStructure, $this->eFinancialYear, [\overview\ManagementFileLib::PAGE_RECEIPTS]);
		$managementFile = $pages[\overview\ManagementFileLib::PAGE_RECEIPTS]['values'][$this->eFinancialYear['id']];

		return [
			'book' => CashReceiptsBookLib::summarizeBook($book, $hasVat),
			'synthesis' => $synthesis['summary'],
			'monthlyExpenses' => round(array_sum(array_column($monthly, 'expense')), 2),
			'monthlyResult' => ($monthly === []) ? 0.0 : end($monthly)['result'],
			'charges' => round(array_sum($charges), 2),
			'managementFile' => $managementFile,
		];

	}

	public function testAnInvestmentStaysOutOfTheResult(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($accountingMode);

			$label = $accountingMode.($hasVat ? ', assujetti' : ', non assujetti');

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				// Tenu en comptabilité, l'exercice n'a pas de livre : ni recette ni investissement ne s'y range
				$this->line('2154', \journal\Operation::DEBIT, 1000.00);
				$summary = CashReceiptsBookLib::getSynthesis($this->eFinancialYear['startDate'], $this->eFinancialYear['endDate'], new \Collection([$this->eFinancialYear['id'] => $this->eFinancialYear]))['summary'];
				$this->assertFalse($summary['hasAssets'], $label.' : aucun investissement au livre');
				$this->assertEquals(0.0, $summary['result'], $label.' : aucun résultat de livre');
				return;

			}

			$before = $this->read($hasVat);

			$this->line('701', \journal\Operation::CREDIT, 100.00);
			$this->line('606', \journal\Operation::DEBIT, 40.00);
			$this->line('2154', \journal\Operation::DEBIT, 1000.00);

			$after = $this->read($hasVat);

			foreach(['book' => 'l\'écran et le PDF', 'synthesis' => 'la Synthèse'] as $source => $name) {

				$this->assertEquals(100.0, round($after[$source]['receipts'] - $before[$source]['receipts'], 2), $label.' : '.$name.', recettes');
				$this->assertEquals(40.0, round($after[$source]['expenses'] - $before[$source]['expenses'], 2), $label.' : '.$name.', dépenses sans l\'investissement');
				$this->assertEquals(1000.0, round($after[$source]['assets'] - $before[$source]['assets'], 2), $label.' : '.$name.', investissement à part');
				$this->assertEquals(60.0, round($after[$source]['result'] - $before[$source]['result'], 2), $label.' : '.$name.', résultat');
				$this->assertTrue($after[$source]['hasAssets'], $label.' : '.$name.' annonce l\'investissement');

			}

			$this->assertEquals(40.0, round($after['monthlyExpenses'] - $before['monthlyExpenses'], 2), $label.' : la courbe, dépenses');
			$this->assertEquals(60.0, round($after['monthlyResult'] - $before['monthlyResult'], 2), $label.' : la courbe, résultat cumulé');
			$this->assertEquals(40.0, round($after['charges'] - $before['charges'], 2), $label.' : la ventilation des charges, sans la classe 2');

			$this->assertEquals(100.0, round($after['managementFile']['receipts'] - $before['managementFile']['receipts'], 2), $label.' : le dossier de gestion, recettes');
			$this->assertEquals(40.0, round($after['managementFile']['expenses'] - $before['managementFile']['expenses'], 2), $label.' : le dossier de gestion, dépenses');
			$this->assertEquals(60.0, round($after['managementFile']['balance'] - $before['managementFile']['balance'], 2), $label.' : le dossier de gestion, recettes moins dépenses');
			$this->assertEquals($after['synthesis']['result'], $after['managementFile']['balance'], $label.' : le dossier de gestion rend le résultat de la Synthèse');

		});

	}

}
?>
