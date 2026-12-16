<?php
namespace cash;

/**
 * Une banque peut rester sans numéro de compte tant qu'aucune écriture ne lui est rattachée, et ses
 * opérations se rapprochent quand même d'un cahier. La ligne de caisse rapprochée n'a alors pas de
 * contrepartie : FecCashLib la signale comme telle, sans lire le plan à une clé NULL, et la
 * précomptabilité dit qu'il manque le numéro de la banque.
 *
 * Sur F1, exercice 2026 au réel.
 *
 * Lancement : dev/test package=cash file=BankAccountWithoutNumberFec
 */
class BankAccountWithoutNumberFecTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testCashflowOfBankWithoutNumberIsMissing(): void {

		$this->setAdminOnline();

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() : la tenue d'un exercice se choisit à son ouverture, le cas ne lit que l'export
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'accountingType' => \financialYear\FinancialYear::CASH,
		]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eRegister = $this->createRegisterOpen();

		$eBankAccount = new \bank\BankAccount([
			'description' => 'Banque sans numéro '.uniqid(),
		]);

		\bank\BankAccountLib::create($eBankAccount);

		// Sans build() : la création donne à la banque sa subdivision de 5121 ; le cas éprouvé est celui d'une
		// banque restée sans numéro, créée sans exercice ouvert ou avant que la création ne lui en donne un
		\bank\BankAccount::model()->update($eBankAccount, ['accountNumber' => NULL]);

		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 30.0, 'Remise en banque sans numéro');

		// Sans build() : l'opération est posée sur la banque sans numéro, ce que l'import d'un relevé de cette banque fait
		\bank\Cashflow::model()->update($eCashflow, ['account' => $eBankAccount['id']]);

		$eCash = SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id'], 30.0);
		$this->assertTrue($eCash->notEmpty(), 'la ligne rapprochée est écrite');

		// Sans passer par la clôture du cahier : l'export ne lit que les lignes validées, et c'est l'export qu'on éprouve
		Cash::model()->update($eCash, ['status' => Cash::VALID]);

		$cCash = \preaccounting\CashLib::getForAccountingCheck($this->eStructure, new \Search(['from' => \Clock::date(), 'to' => \Clock::date(), 'register' => $eRegister]), FALSE);

		$deprecations = [];
		set_error_handler(function(int $errno, string $message) use (&$deprecations): bool {
			$deprecations[] = $message;
			return TRUE;
		}, E_DEPRECATED);

		try {

			$fecCash = new \preaccounting\FecCashLib(
				\account\AccountLib::askAll($this->eStructure, $eFinancialYear),
				eStructure: $this->eStructure,
				search: new \Search([
					'cRegister' => RegisterLib::getAll(),
					'cMethod' => \payment\MethodLib::getByStructure($this->eStructure, NULL, FALSE),
				]),
				cCash: $cCash,
				withWaitingAccount: TRUE,
			);

			$fecCash->generate();

		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $deprecations, 'aucune lecture du plan à une clé NULL');

		$missing = $fecCash->getMissingByCash();

		$this->assertTrue(isset($missing[$eCash['id']]['reasons'][\preaccounting\FecLib::MISSING_BANK_ACCOUNT]), 'la ligne rapprochée signale la banque sans numéro');

	}

}
?>
