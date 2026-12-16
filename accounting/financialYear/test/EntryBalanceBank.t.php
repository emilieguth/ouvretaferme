<?php
namespace financialYear;

/**
 * Les comptes bancaires dont le bilan d'entrée qui suit un livre demande le solde (EntryBalanceLib::getBookBankAccounts()).
 * Un compte ne date ni son ouverture ni sa fermeture : un compte actif est proposé, un compte désactivé seulement
 * s'il a bougé dans la dernière année du livre (décidé le 2026-11-12), un compte en cours de connexion jamais.
 *
 * Décor à une année lointaine, la transaction du harnais annulée après la méthode.
 *
 * Lancement : dev/test package=financialYear file=EntryBalanceBank
 */
class EntryBalanceBankTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testBankAccounts(): void {

		// La méthode ne lit que les deux bornes de l'exercice du livre.
		$eFinancialYearPrevious = new FinancialYear(['startDate' => '1990-01-01', 'endDate' => '1990-12-31']);

		$eBankAccountActive = $this->createBankAccount(\bank\BankAccount::ACTIVE);

		$eBankAccountClosedInYear = $this->createBankAccount(\bank\BankAccount::INACTIVE);
		$this->createCashflow($eBankAccountClosedInYear, '1990-12-31', \bank\Cashflow::WAITING);

		$eBankAccountClosedBefore = $this->createBankAccount(\bank\BankAccount::INACTIVE);
		$this->createCashflow($eBankAccountClosedBefore, '1989-12-31', \bank\Cashflow::WAITING);
		$this->createCashflow($eBankAccountClosedBefore, '1991-01-01', \bank\Cashflow::WAITING);

		$eBankAccountDeletedInYear = $this->createBankAccount(\bank\BankAccount::INACTIVE);
		$this->createCashflow($eBankAccountDeletedInYear, '1990-06-15', \bank\Cashflow::DELETED);

		$eBankAccountInitializing = $this->createBankAccount(\bank\BankAccount::INITIALIZING);
		$this->createCashflow($eBankAccountInitializing, '1990-06-15', \bank\Cashflow::WAITING);

		$ids = EntryBalanceLib::getBookBankAccounts($eFinancialYearPrevious)->getIds();

		$this->assertTrue(in_array($eBankAccountActive['id'], $ids), 'un compte actif sans mouvement est proposé');
		$this->assertTrue(in_array($eBankAccountClosedInYear['id'], $ids), 'un compte désactivé qui a bougé le dernier jour du livre est proposé');
		$this->assertFalse(in_array($eBankAccountClosedBefore['id'], $ids), 'un compte désactivé qui n\'a bougé qu\'avant et après l\'année du livre est écarté');
		$this->assertFalse(in_array($eBankAccountDeletedInYear['id'], $ids), 'un mouvement supprimé ne compte pas');
		$this->assertFalse(in_array($eBankAccountInitializing['id'], $ids), 'un compte en cours de connexion n\'est pas proposé');

	}

	private function createBankAccount(string $status): \bank\BankAccount {

		$eBankAccount = new \bank\BankAccount([
			'description' => 'Compte du décor du bilan d\'entrée '.uniqid(),
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
		]);

		\bank\BankAccountLib::create($eBankAccount);

		if($status !== \bank\BankAccount::ACTIVE) {
			$eBankAccount['status'] = $status;
			\bank\BankAccountLib::update($eBankAccount, ['status']);
		}

		return $eBankAccount;

	}

	/**
	 * Sans build() : le décor veut un mouvement d'une année que l'import d'un relevé ne pose pas d'office, sur un
	 * compte déjà désactivé, que l'import refuse ; seuls sa date, son compte et son état comptent ici.
	 */
	private function createCashflow(\bank\BankAccount $eBankAccount, string $date, string $status): void {

		\bank\CashflowLib::create(new \bank\Cashflow([
			'date' => $date,
			'bookingDate' => $date,
			'type' => \bank\Cashflow::CREDIT,
			'amount' => 10.0,
			'memo' => 'Mouvement du décor',
			'fitid' => 'TEST-'.uniqid(),
			'account' => $eBankAccount,
			'import' => \bank\BankFixtureTest::createImport($eBankAccount),
			'status' => $status,
		]));

	}

}
?>
