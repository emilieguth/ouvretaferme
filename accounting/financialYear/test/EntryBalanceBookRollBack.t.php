<?php
namespace financialYear;

/**
 * Le refus de l'ouverture qui suit un livre tombe dans la transaction de `FinancialYearLib::openFinancialYear()`,
 * dont le `rollBack()` remet la pile du serveur à 0 quel que soit l'étage : la transaction du test et son décor
 * sont défaits avec lui. Le cas lève en dernier et ne lit plus ensuite que ce qui aurait dû ne pas survivre. D'où
 * `CLOSED_BY_TEST`, et la classe à part (précédent : `accounting/asset/test/SaleRollBack.t.php`).
 *
 * Lancement : dev/test package=financialYear file=EntryBalanceBookRollBack
 */
class EntryBalanceBookRollBackTest extends EntryBalanceBookFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	/**
	 * L'ouverture qui suit un livre, lancée sans le solde du compte bancaire, est refusée par OpeningLib::open() dans
	 * la transaction de FinancialYearLib::openFinancialYear(), qu'elle défait avant de lever : rien de ce que la
	 * transaction portait ne survit, ni l'exercice, ni le compte bancaire ni la fiche du décor, et plus aucune
	 * transaction ne reste ouverte qu'une écriture de la page validerait ensuite.
	 *
	 * Le cadriciel n'a pas de point de sauvegarde : le rollBack() vide la pile entière, celle du harnais comprise,
	 * et emporte le décor de la méthode. Le cas lève donc en dernier et ne fait plus que lire ce qui aurait dû
	 * disparaître.
	 */
	public function testOpeningRefusedWritesNothing(): void {

		$this->setAdminOnline();

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->createYears(1952);

		$eAssetMachine = $this->createAsset('2154', 50000.00, '1950-01-01');

		$this->closePreviousYear($eFinancialYearPrevious);

		$cBankAccount = \bank\BankAccount::model()
			->select(['id'])
			->whereDescription('Compte bancaire du décor 1952')
			->getCollection();

		$this->assertEquals(1, $cBankAccount->count(), 'le compte bancaire du décor, avant l\'ouverture');

		$fail = NULL;

		try {
			FinancialYearLib::openFinancialYear($eFinancialYearNext, []);
		} catch(\FailAction $e) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e);
		}

		$this->assertEquals('FinancialYear::opening.check', $fail, 'l\'ouverture sans le solde du compte bancaire est refusée');

		$this->assertEquals([0, FALSE], [array_sum(array_column(\ModuleModel::getTransactionStates(), 'stack')), \journal\Operation::model()->pdo()->inTransaction()], 'plus aucune transaction ouverte');

		$this->assertEquals(
			[0, 0, 0, 0],
			[
				FinancialYear::model()->whereId('IN', [$eFinancialYearPrevious['id'], $eFinancialYearNext['id']])->count(),
				\journal\Operation::model()->whereFinancialYear($eFinancialYearNext)->count(),
				\bank\BankAccount::model()->whereId('IN', $cBankAccount->getIds())->count(),
				\asset\Asset::model()->whereId($eAssetMachine['id'])->count(),
			],
			'ni les exercices, ni écriture, ni le compte bancaire, ni la fiche ne survivent'
		);

	}

}
?>
