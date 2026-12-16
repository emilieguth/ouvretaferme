<?php
namespace preaccounting;

/**
 * Au livre des recettes, une vente se range au compte 70 quel que soit son produit
 * (`RatioTransactionLib::getAccountFromItem()`) : la structure n'a donc aucun compte à paramétrer, et
 * un article sans compte n'en manque pas. `selling\Item::getAccountNumber()` rend 70 dans ce cas, et
 * seulement si l'exercice de la livraison est connu et tenu au livre des recettes (décidé le 14/10/2026).
 *
 * Sur F1, exercice 2026 passé au régime du cas.
 *
 * Lancement : dev/test package=preaccounting file=CashReceiptsAccount
 */
class CashReceiptsAccountTest extends \account\AccountingTest {

	public function testItemWithoutAccountFallsBackOnCashReceipts(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			$expected = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => NULL,
				\financialYear\FinancialYear::CASH_RECEIPTS => (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS,
			};

			$this->assertEquals($expected, $this->createItem('2026-03-02')->getAccountNumber(), $label.', article sans produit ni compte');
			$this->assertEquals('7011', $this->createItem('2026-03-02', '7011')->getAccountNumber(), $label.', le compte de l\'article prime');

		});

	}

	public function testUnknownFinancialYearKeepsNoAccount(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		// F1 n'a pas d'exercice en 2020
		$this->assertEquals(NULL, $this->createItem('2020-03-02')->getAccountNumber(), 'livraison hors de tout exercice');

		// Les exercices d'une autre structure se lisent dans une base que la requête n'a pas ouverte
		$eItem = $this->createItem('2026-03-02');
		$eItem['structure'] = new \structure\Structure(['id' => static::STRUCTURE + 1]);

		$this->assertEquals(NULL, $eItem->getAccountNumber(), 'structure qui n\'est pas la structure connectée');

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function createItem(string $deliveredAt, ?string $accountNumber = NULL): \selling\Item {

		return new \selling\Item([
			'structure' => $this->eStructure,
			'type' => \selling\Item::PRIVATE,
			'accountNumber' => $accountNumber,
			'deliveredAt' => $deliveredAt,
			'product' => new \product\Product(),
		]);

	}

}
?>
