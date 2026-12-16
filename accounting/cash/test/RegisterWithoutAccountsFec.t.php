<?php
namespace cash;

/**
 * Au réel, un cahier peut ne pas tenir de numéros de compte (`hasAccounts` faux) : son compte est NULL,
 * la précomptabilité bloque son import et invite à le configurer, mais l'onglet des règlements et
 * l'export lisent quand même ses lignes. FecCashLib leur donne alors un compte vide, sans lire le
 * plan à une clé NULL.
 *
 * Sur F1, exercice 2026 au réel.
 *
 * Lancement : dev/test package=cash file=RegisterWithoutAccountsFec
 */
class RegisterWithoutAccountsFecTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testRegisterWithoutAccountGetsAnEmptyAccount(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() : la tenue d'un exercice se choisit à son ouverture, le cas ne lit que l'export
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'accountingType' => \financialYear\FinancialYear::CASH,
		]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eRegister = $this->createRegisterOpen(hasAccounts: FALSE);
		$this->assertEquals(NULL, $eRegister['accountNumber'], 'le cahier sans numéros n\'a pas de compte');

		$eCash = new Cash([
			'register' => $eRegister,
			'source' => Cash::BALANCE,
			'type' => Cash::CREDIT,
			'date' => \Clock::date(),
			'amountIncludingVat' => 12.0,
			'amountExcludingVat' => 12.0,
			'vat' => 0.0,
			'vatRate' => 0.0,
			'description' => 'Écart de caisse',
		]);

		CashLib::create($eCash);

		// Sans passer par la clôture du cahier : l'export ne lit que les lignes validées, et c'est l'export qu'on éprouve
		Cash::model()->update($eCash, ['status' => Cash::VALID]);

		$cCash = \preaccounting\CashLib::getForAccountingCheck($this->eStructure, new \Search(['from' => \Clock::date(), 'to' => \Clock::date(), 'register' => $eRegister]), FALSE);

		$deprecations = [];
		set_error_handler(function(int $errno, string $message) use (&$deprecations): bool {
			$deprecations[] = $message;
			return TRUE;
		}, E_DEPRECATED);

		try {

			[$fec, ] = new \preaccounting\FecCashLib(
				\account\AccountLib::askAll($this->eStructure, $eFinancialYear),
				eStructure: $this->eStructure,
				search: new \Search([
					'cRegister' => RegisterLib::getAll(),
					'cMethod' => \payment\MethodLib::getByStructure($this->eStructure, NULL, FALSE),
				]),
				cCash: $cCash,
				withWaitingAccount: TRUE,
			)->generate();

		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $deprecations, 'aucune lecture du plan à une clé NULL');

		$accounts = array_map(fn(array $line) => (string)$line[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL], $fec);
		$this->assertEquals(2, count($accounts), 'l\'écart donne ses deux lignes');
		$this->assertTrue(in_array('', $accounts, TRUE), 'la ligne de caisse est rendue, sans compte');

	}

}
