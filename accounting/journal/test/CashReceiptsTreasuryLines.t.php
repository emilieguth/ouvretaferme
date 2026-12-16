<?php
namespace journal;

/**
 * La contrepartie de trésorerie des journaux d'achat et de vente, au livre des recettes.
 *
 * Deux ventes identiques ne s'affichaient pas pareil : celle née d'une ligne bancaire portait sa
 * ligne 512 (`OperationLib::createBankOperationFromCashflow()`), celle générée depuis le module de
 * vente ne l'avait jamais (`preaccounting\FecLib` saute la génération des contreparties quand le
 * mode est le livre des recettes). Mesuré sur une structure : 21 écritures de vente sans ligne
 * de banque, 14 avec.
 *
 * Le livre des recettes n'ayant pas de partie double, c'est la ligne de banque qui est de trop à
 * l'écran : elle répète le montant déjà porté par la ligne de produit ou de charge.
 *
 * Lancement : dev/test package=journal file=CashReceiptsTreasuryLines
 */
class CashReceiptsTreasuryLinesTest extends \account\AccountingTest {

	private function cOperation(string $journalCode): \Collection {

		$eJournalCode = new JournalCode(['id' => 1, 'code' => $journalCode]);

		return new \Collection([
			new Operation(['id' => 1, 'accountNumber' => '70', 'journalCode' => $eJournalCode]),
			new Operation(['id' => 2, 'accountNumber' => '44571', 'journalCode' => $eJournalCode]),
			new Operation(['id' => 3, 'accountNumber' => '512', 'journalCode' => $eJournalCode]),
			new Operation(['id' => 4, 'accountNumber' => '531', 'journalCode' => $eJournalCode]),
		]);

	}

	private function eFinancialYear(string $accountingMode): \financialYear\FinancialYear {

		$eFinancialYear = clone \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eFinancialYear['accountingMode'] = $accountingMode;

		return $eFinancialYear;

	}

	public function testSellJournalLosesItsTreasuryLines(): void {

		$cOperation = OperationLib::withoutTreasuryLines(
			$this->cOperation(JournalSetting::JOURNAL_CODE_SELL),
			$this->eFinancialYear(\financialYear\FinancialYear::CASH_RECEIPTS)
		);

		$this->assertEquals([1, 2], array_values($cOperation->getIds()), 'seules la vente et sa TVA restent');

	}

	public function testBuyJournalLosesItsTreasuryLines(): void {

		$cOperation = OperationLib::withoutTreasuryLines(
			$this->cOperation(JournalSetting::JOURNAL_CODE_BUY),
			$this->eFinancialYear(\financialYear\FinancialYear::CASH_RECEIPTS)
		);

		$this->assertEquals([1, 2], array_values($cOperation->getIds()), 'le journal d\'achat suit la même règle');

	}

	/** Le journal de banque et celui de caisse gardent les leurs : c'est tout leur objet. */
	public function testBankAndCashJournalsKeepTheirLines(): void {

		foreach([JournalSetting::JOURNAL_CODE_BANK, JournalSetting::JOURNAL_CODE_CASH] as $code) {

			$cOperation = OperationLib::withoutTreasuryLines(
				$this->cOperation($code),
				$this->eFinancialYear(\financialYear\FinancialYear::CASH_RECEIPTS)
			);

			$this->assertEquals([1, 2, 3, 4], array_values($cOperation->getIds()), $code.' garde ses lignes de trésorerie');

		}

	}

	/** Et en plan comptable, rien ne bouge nulle part. */
	public function testAccountingModeKeepsEverything(): void {

		$cOperation = OperationLib::withoutTreasuryLines(
			$this->cOperation(JournalSetting::JOURNAL_CODE_SELL),
			$this->eFinancialYear(\financialYear\FinancialYear::ACCOUNTING)
		);

		$this->assertEquals([1, 2, 3, 4], array_values($cOperation->getIds()), 'la partie double garde ses contreparties');

	}

	/**
	 * find() rend une nouvelle collection quand filter() mute la sienne : la source doit survivre à
	 * l'appel, la page s'en sert encore.
	 */
	public function testTheSourceCollectionIsNotMutated(): void {

		$cOperation = $this->cOperation(JournalSetting::JOURNAL_CODE_SELL);

		OperationLib::withoutTreasuryLines($cOperation, $this->eFinancialYear(\financialYear\FinancialYear::CASH_RECEIPTS));

		$this->assertEquals(4, $cOperation->count(), 'la collection passée en argument est intacte');

	}

}
?>
