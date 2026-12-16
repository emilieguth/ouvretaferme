<?php
namespace cash;

/**
 * Un formulaire d'opération de caisse parle le régime de l'année où l'opération s'écrira, pas celui de l'année du
 * jour : une sortie datée d'une année au livre des recettes est une « Sortie », la même datée d'une année en
 * comptabilité complète un « Débit », et le texte d'un écart suit. L'année est celle de la date d'import, comme à
 * l'écriture (`SuggestionLib::import()`) : une date déjà validée entre au cahier à la première date ouverte. Une
 * opération déjà au cahier, elle, parle le régime de sa propre date, même validée.
 *
 * F5 porte 2026 et 2027 ouverts. Le régime se pose sur les deux par une écriture directe : le cas éprouve la lecture
 * de l'année, pas les contrôles croisés du changement de régime que `FinancialYearLib::update()` ferait tourner.
 *
 * Lancement : dev/test package=cash file=CashReceiptsByDate
 */
class CashReceiptsByDateTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testTheYearOfTheDateGivesTheRegime(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');
		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');

		if($this->assertDecorPresent($eFinancialYear2026->notEmpty() and $eFinancialYear2027->notEmpty(), 'les exercices 2026 et 2027 de F5') === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear2026, $eFinancialYear2027) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$accountingModeOther = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::CASH_RECEIPTS,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::ACCOUNTING,
			};

			$this->setAccountingMode($eFinancialYear2026, $accountingMode);
			$this->setAccountingMode($eFinancialYear2027, $accountingModeOther);

			// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$isCashReceipts2026 = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$eRegister = new Register(['closedAt' => NULL]);

			$this->assertEquals($isCashReceipts2026, RegisterLib::isCashReceiptsByDate($eRegister, '2026-12-31'), $label.' : une opération du 31/12/2026 parle le régime de 2026');
			$this->assertEquals($isCashReceipts2026 === FALSE, RegisterLib::isCashReceiptsByDate($eRegister, '2027-01-01'), $label.' : celle du 01/01/2027 le régime de 2027');

			$eRegisterClosed = new Register(['closedAt' => '2027-01-10']);

			$this->assertEquals($isCashReceipts2026 === FALSE, RegisterLib::isCashReceiptsByDate($eRegisterClosed, '2026-12-20'), $label.' : sur un cahier validé jusqu\'au 10/01/2027, une opération du 20/12/2026 s\'écrit en 2027 et en parle le régime');

			$eCashValid = new Cash([
				'register' => $eRegisterClosed,
				'date' => '2026-12-20',
				'status' => Cash::VALID,
			]);

			$this->assertEquals($isCashReceipts2026, RegisterLib::isCashReceiptsByCash($eCashValid), $label.' : la même opération, déjà validée au cahier, reste écrite en 2026 et en parle le régime');

		});

	}

	/**
	 * Le livre des recettes se tient en trésorerie (`FinancialYear::accountingType`), la comptabilité complète du
	 * décor à l'engagement.
	 */
	private function setAccountingMode(\financialYear\FinancialYear $eFinancialYear, string $accountingMode): void {

		// Sans build() : le cas pose le régime d'un exercice qui a déjà des écritures, ce que l'écran refuserait
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

	}

}
?>
