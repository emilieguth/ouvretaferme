<?php
namespace account;

/**
 * Choix du compte pour loger un écart de règlement (AccountLib::getGapAccountNumber()).
 *
 * En dessous du seuil de la structure, l'écart est subi et se solde en charge (658) ou en
 * produit (758). Au-delà, il part en compte d'attente (471) : son solde bloque la clôture,
 * ce qui force l'utilisateur à trancher (avoir, remboursement). Au livre des recettes, qui n'a pas de
 * compte d'attente à solder, l'écart est une recette ou une dépense quel que soit son montant.
 *
 * Le seuil réel de la structure de référence sert de pivot, sans le modifier.
 *
 * Lancement : dev/test package=account file=GapAccount
 */
class GapAccountTest extends AccountingTest {

	private float $max;

	private function getFinancialYearAccounting(): \financialYear\FinancialYear {
		return new \financialYear\FinancialYear(['id' => 1, 'accountingMode' => \financialYear\FinancialYear::ACCOUNTING]);
	}

	private function getFinancialYearCashReceipts(): \financialYear\FinancialYear {
		return new \financialYear\FinancialYear(['id' => 1, 'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);
	}

	public function init(): void {

		parent::init();

		$this->max = (float)\structure\Structure::getConnected()->conf(Configuration::class)['reconciliationDifferenceAmountMax'];

	}

	public function testUnderThresholdCredit(): void {

		$this->assertEquals(
			(string)AccountSetting::PRODUCT_OTHER_CLASS,
			AccountLib::getGapAccountNumber($this->max - 0.01, \journal\Operation::CREDIT, $this->getFinancialYearAccounting())
		);

	}

	public function testUnderThresholdDebit(): void {

		$this->assertEquals(
			(string)AccountSetting::CHARGES_OTHER_CLASS,
			AccountLib::getGapAccountNumber($this->max - 0.01, \journal\Operation::DEBIT, $this->getFinancialYearAccounting())
		);

	}

	/** Le seuil lui-même reste géré automatiquement : seul ce qui le dépasse part en attente. */
	public function testOnThreshold(): void {

		$this->assertEquals(
			(string)AccountSetting::PRODUCT_OTHER_CLASS,
			AccountLib::getGapAccountNumber($this->max, \journal\Operation::CREDIT, $this->getFinancialYearAccounting())
		);

	}

	public function testOverThreshold(): void {

		$this->assertEquals(
			(string)AccountSetting::WAITING_ACCOUNT_SUBCLASS,
			AccountLib::getGapAccountNumber($this->max + 0.01, \journal\Operation::CREDIT, $this->getFinancialYearAccounting())
		);

		$this->assertEquals(
			(string)AccountSetting::WAITING_ACCOUNT_SUBCLASS,
			AccountLib::getGapAccountNumber($this->max + 0.01, \journal\Operation::DEBIT, $this->getFinancialYearAccounting())
		);

	}

	/** Au livre des recettes, 758 ou 658 de part et d'autre du seuil, jamais 471. */
	public function testCashReceiptsNeverWaiting(): void {

		foreach([$this->max - 0.01, $this->max, $this->max + 0.01, $this->max * 100] as $amount) {

			$this->assertEquals(
				(string)AccountSetting::PRODUCT_OTHER_CLASS,
				AccountLib::getGapAccountNumber($amount, \journal\Operation::CREDIT, $this->getFinancialYearCashReceipts()),
				'recette pour un écart de '.$amount
			);

			$this->assertEquals(
				(string)AccountSetting::CHARGES_OTHER_CLASS,
				AccountLib::getGapAccountNumber($amount, \journal\Operation::DEBIT, $this->getFinancialYearCashReceipts()),
				'dépense pour un écart de '.$amount
			);

		}

	}

	/** Sans exercice à la date de la ligne, la règle de la comptabilité s'applique. */
	public function testEmptyFinancialYear(): void {

		$this->assertEquals(
			(string)AccountSetting::WAITING_ACCOUNT_SUBCLASS,
			AccountLib::getGapAccountNumber($this->max + 0.01, \journal\Operation::CREDIT, new \financialYear\FinancialYear())
		);

	}

}
