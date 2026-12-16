<?php
namespace financialYear;

/**
 * Les lectures en base du point des emprunts débiteurs : les comptes d'emprunt de l'exercice, leur
 * à-nouveau, et les deux refus, de clôture et de refermeture, qui lisent la même liste que l'écran.
 * Le registre lui-même, sans base, est éprouvé par ClosingChecks. Le refus des comptes d'attente, dont
 * dépend le cas de l'emprunt créditeur, y est borné aux comptes que le PCG fait reclasser.
 *
 * Sur F7 : 2026, premier exercice, ouvert, sans aucune écriture, avec un journal de bilan (ODB).
 *
 * Lancement : dev/test package=financialYear file=ClosingLoanDebit
 */
class ClosingLoanDebitTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	/**
	 * La prime de remboursement (169) est débitrice par nature : ce n'est pas un emprunt, et elle ne
	 * bloque rien.
	 */
	public function testLoanBalancesLeaveBondPremiumOut(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->write($eFinancialYear, '2026-03-15', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['16400000', \journal\Operation::CREDIT, 1000.0],
			['51200000', \journal\Operation::DEBIT, 1000.0],
		]);
		$this->write($eFinancialYear, '2026-03-15', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['16900000', \journal\Operation::DEBIT, 200.0],
			['51200000', \journal\Operation::CREDIT, 200.0],
		]);

		$loanBalances = ClosingLib::getLoanBalances($eFinancialYear);

		$this->assertEquals(['16400000'], array_map(strval(...), array_keys($loanBalances)), 'le 169 n\'est pas un compte d\'emprunt');
		$this->assertEquals([], ClosingLib::getLoanDebitAccounts($loanBalances), 'aucun emprunt débiteur');

	}

	/**
	 * Un capital restant dû saisi à la main au premier jour, dans le journal de bilan, est un
	 * à-nouveau même sans `isOpening` : c'est la saisie que le bloc du point propose. Une écriture du
	 * même jour dans un autre journal n'en est pas un.
	 */
	public function testOpeningEnteredByHand(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eJournalCodeBilan = \journal\JournalCodeLib::getForBilan()->first();

		if($this->assertDecorPresent($eJournalCodeBilan !== NULL, 'F7 a un journal de bilan') === FALSE) {
			return;
		}

		$this->write($eFinancialYear, '2026-01-01', $eJournalCodeBilan['code'], [
			['16400000', \journal\Operation::CREDIT, 1000.0],
			['10100000', \journal\Operation::DEBIT, 1000.0],
		]);
		$this->write($eFinancialYear, '2026-01-01', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['16410000', \journal\Operation::DEBIT, 50.0],
			['51200000', \journal\Operation::CREDIT, 50.0],
		]);
		$this->write($eFinancialYear, '2026-06-15', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['16400000', \journal\Operation::DEBIT, 1300.0],
			['51200000', \journal\Operation::CREDIT, 1300.0],
		]);

		$this->assertTrue(FinancialYearLib::hasOpeningOperations($eFinancialYear), 'la saisie au premier jour dans le journal de bilan est un à-nouveau');

		$balances = $this->fillOpening($eFinancialYear);

		$this->assertEquals(1000.0, $balances['16400000']['opening'], 'à-nouveau créditeur lu sur la saisie à la main');
		$this->assertEquals(0.0, $balances['16400000']['openingDebit'], 'aucun débit à l\'ouverture');
		$this->assertEquals(0.0, $balances['16410000']['opening'], 'une écriture du premier jour hors journal de bilan n\'est pas un à-nouveau');

		$this->assertEquals(['16400000', '16410000'], array_map(strval(...), array_keys(ClosingLib::getLoanDebitAccounts($balances))), 'les remboursements dépassent le report créditeur, et le 16410000 n\'a que des débits');

	}

	/**
	 * Neuf bases sur 736 n'ont aucun journal de bilan. Le report s'y reconnaît alors à `isOpening`
	 * seul, et la lecture ne doit pas écrire une condition vide.
	 */
	public function testOpeningWithoutBilanJournal(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Écriture de masse, sans build() : le cas éprouve une base que le produit ne fabrique pas, un
		// plan sans aucun journal de bilan. La transaction du test l'annule, et tearDown() vide le cache.
		\journal\JournalCode::model()
			->whereIsBilan(TRUE)
			->update(['isBilan' => FALSE]);
		\journal\JournalCodeLib::clearCache();

		$this->assertTrue(\journal\JournalCodeLib::getForBilan()->empty(), 'plus aucun journal de bilan');

		$this->write($eFinancialYear, '2026-01-01', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['16400000', \journal\Operation::CREDIT, 700.0],
			['10100000', \journal\Operation::DEBIT, 700.0],
		], isOpening: TRUE);

		$this->assertTrue(FinancialYearLib::hasOpeningOperations($eFinancialYear), 'le report marqué isOpening est reconnu');
		$this->assertEquals(700.0, $this->fillOpening($eFinancialYear)['16400000']['opening'], 'à-nouveau lu sans journal de bilan');

	}

	/**
	 * La clôture et la refermeture refusent un emprunt débiteur, hors livre des recettes, par la même
	 * liste que le point de l'écran.
	 */
	public function testCloseAndRecloseRefuseLoanDebit(): void {

		$this->write($this->financialYearByYear('2026'), '2026-03-15', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['16400000', \journal\Operation::DEBIT, 806.52],
			['51200000', \journal\Operation::CREDIT, 806.52],
		]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$eFinancialYear = $this->financialYearByYear('2026');
			$eFinancialYear['accountingMode'] = $accountingMode;

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			if($eFinancialYear->isCashReceipts()) {

				$check = ClosingLib::checkReclose($eFinancialYear);
				$this->assertEquals([], $check['loanDebitAccounts'] ?? [], $label.'la refermeture ne regarde pas les emprunts');

			} else {

				$fw = new \FailWatch();
				$this->assertFalse(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), $label.'clôture refusée');
				$this->assertTrue($fw->has('FinancialYear::notClosedLoanDebit'), $label.'refusée pour l\'emprunt débiteur');

				$this->assertEquals(['16400000'], array_map(strval(...), array_keys(ClosingLib::checkReclose($eFinancialYear)['loanDebitAccounts'])), $label.'refermeture refusée pour l\'emprunt débiteur');

			}

		});

	}

	/** Un emprunt créditeur ne fait refuser ni la clôture ni la refermeture. */
	public function testCreditLoanDoesNotRefuse(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Un compte d'attente non soldé : la clôture se refuse pour cela, et le cas ne peut pas clôturer pour de bon.
		$this->write($eFinancialYear, '2026-03-15', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['16400000', \journal\Operation::CREDIT, 806.52],
			['51200000', \journal\Operation::DEBIT, 806.52],
		]);
		$this->write($eFinancialYear, '2026-03-16', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['47100000', \journal\Operation::DEBIT, 10.0],
			['51200000', \journal\Operation::CREDIT, 10.0],
		]);

		$fw = new \FailWatch();
		$this->assertFalse(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), 'clôture refusée faute de compte d\'attente soldé');
		$this->assertTrue($fw->has('FinancialYear::notClosedWaitingAccount'), 'le refus attendu est bien levé');
		$this->assertFalse($fw->has('FinancialYear::notClosedLoanDebit'), 'aucun refus pour l\'emprunt');

		$this->assertEquals([], ClosingLib::checkReclose($eFinancialYear)['loanDebitAccounts'] ?? [], 'aucun emprunt débiteur à la refermeture');

	}

	/**
	 * Le refus des comptes d'attente, sur lequel le cas précédent s'appuie, ne vise que les 470 à 473 : seules
	 * les subdivisions 471 à 473 sont reclassées en fin d'exercice (PCG, art. 1214-47). Un mali de fusion du 4781
	 * et une différence de conversion du 476 gardent leur solde et ne bloquent rien ; un 471 posé ensuite
	 * bloque toujours, seul.
	 */
	public function testWaitingAccountRefusalLeavesMergerOut(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->write($eFinancialYear, '2026-03-15', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['47810000', \journal\Operation::DEBIT, 120.0],
			['47600000', \journal\Operation::DEBIT, 15.0],
			['51200000', \journal\Operation::CREDIT, 135.0],
		]);

		$this->assertEquals([], \journal\OperationLib::getWaitingAccountValues($eFinancialYear), 'le 4781 et le 476 non soldés ne font pas refuser la clôture');

		$this->write($eFinancialYear, '2026-03-16', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['47100000', \journal\Operation::DEBIT, 10.0],
			['51200000', \journal\Operation::CREDIT, 10.0],
		]);

		$this->assertEquals(['47100000'], array_map(strval(...), array_keys(\journal\OperationLib::getWaitingAccountValues($eFinancialYear))), 'seul le 471 est un compte d\'attente à solder');

		$fw = new \FailWatch();
		$this->assertFalse(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), 'clôture refusée pour le 471');
		$this->assertTrue($fw->has('FinancialYear::notClosedWaitingAccount'), 'le refus attendu est bien levé');

	}

	/**
	 * Le bouton de saisie du bloc préremplit le compte de l'emprunt. La page de saisie le retrouve
	 * par AccountLib::ask() : c'est ce compte qui doit revenir, et pas seulement un numéro dans l'URL.
	 */
	public function testLoanDebitEntryFindsTheLoanAccount(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->write($eFinancialYear, '2026-03-15', \journal\JournalSetting::JOURNAL_CODE_OD, [
			['16400000', \journal\Operation::DEBIT, 806.52],
			['51200000', \journal\Operation::CREDIT, 806.52],
		]);

		$cAccount = \account\AccountLib::deferred($this->eStructure, $eFinancialYear);
		$balances = ClosingLib::withLoanReconciliation($this->fillOpening($eFinancialYear), new \Collection(), new \Collection(), cAccount: $cAccount);
		$balances = ClosingLib::withLoanDebitCause($balances, new FinancialYear());

		// Le point tel que getChecks() le pose sur un premier exercice
		$eFinancialYearPrevious = new FinancialYear(FinancialYearLib::getPreviousFinancialYearDates($eFinancialYear));

		$check = [
			'eFinancialYearPrevious' => $eFinancialYearPrevious,
			'eFinancialYearBeforePrevious' => new FinancialYear(FinancialYearLib::getPreviousFinancialYearDates($eFinancialYearPrevious)),
			'eJournalCodeBilan' => \journal\JournalCodeLib::getForBilan()->first() ?? new \journal\JournalCode(),
		];

		$h = new \ReflectionMethod(FinancialYearUi::class, 'getLoanDebit')->invoke(new FinancialYearUi(), $this->eStructure, $eFinancialYear, $check, '16400000', $balances['16400000']);

		if($this->assertDecorPresent(preg_match('/[?&]account=([0-9]+)/', $h, $match) === 1, 'le bloc préremplit un compte') === FALSE) {
			return;
		}

		$eAccount = \account\AccountLib::ask((int)$match[1], $this->eStructure, $eFinancialYear);

		$this->assertTrue($eAccount->notEmpty(), 'la saisie retrouve un compte');
		$this->assertEquals($balances['16400000']['entryAccounts']['loan']['eAccount']['id'], $eAccount['id'], 'la saisie retrouve le compte de l\'emprunt');
		$this->assertTrue(str_starts_with('16400000', (string)$eAccount['class']), 'le compte retrouvé est un compte 164');

	}

	private function fillOpening(FinancialYear $eFinancialYear): array {

		return \journal\TrialBalanceLib::fillOpening(
			ClosingLib::getLoanBalances($eFinancialYear),
			new \Search(['accountLabel' => \account\AccountSetting::LOANS_CLASS, 'precision' => 8]),
			$eFinancialYear
		);

	}

	/** Un groupe d'écritures, chaque ligne [compte, sens, montant]. */
	private function write(FinancialYear $eFinancialYear, string $date, string $journalCode, array $lines, bool $isOpening = FALSE, ?string $document = 'PIECE-1'): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$accountLabel, $type, $amount]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => \journal\JournalCodeLib::askByCode($journalCode),
				'accountNumber' => rtrim($accountLabel, '0'),
				'accountLabel' => $accountLabel,
				'date' => $date,
				'description' => 'Emprunt',
				'document' => $document,
				'documentDate' => $document === NULL ? NULL : $date,
				'amount' => $amount,
				'type' => $type,
				'hash' => $hash,
				'isOpening' => $isOpening,
			]);

			// Sans build() ni OperationLib : le cas pose des soldes tels qu'ils sont en base, un emprunt
			// débiteur ou un report hors de tout journal de bilan, et build() ne vérifierait que les
			// champs d'un formulaire de saisie que le cas ne reproduit pas.
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

}
?>
