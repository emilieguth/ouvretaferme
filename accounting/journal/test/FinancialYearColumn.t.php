<?php
namespace journal;

/**
 * Les lectures d'un exercice suivent le rattachement de l'écriture (`journalOperation.financialYear`), et non sa date.
 *
 * Au changement de SIRET, une écriture validée reste dans l'exercice de l'ancienne entité alors qu'elle est datée
 * après sa fin : elle ne doit compter que dans cet exercice, jamais dans celui de la nouvelle entité, qui couvre sa
 * date. Le décor pose cette écriture sur F7, qui tient deux exercices ouverts qui se suivent, 2026 et 2027 : rattachée
 * à 2026, datée du 15 janvier 2027. Le produit refuse de l'écrire (la date sort de l'exercice), d'où l'`insert()`
 * direct, dans la transaction de la méthode.
 *
 * Chaque lecture se lit avant et après la pose, sur les deux exercices : elle bouge sous 2026 et reste la même sous
 * 2027. Une lecture qui bornerait encore par les dates ferait l'inverse.
 *
 * Lancement : dev/test package=journal file=FinancialYearColumn
 */
class FinancialYearColumnTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	const DATE = '2027-01-15';

	private \financialYear\FinancialYear $eFinancialYear;
	private \financialYear\FinancialYear $eFinancialYearNext;
	private string $hash;

	public function testJournalAndFec(): void {

		$this->assertFollows('le journal et le FEC (`applySearch()`)', function(\financialYear\FinancialYear $eFinancialYear) {
			[$cOperation] = OperationLib::getAllForJournal(page: NULL, search: new \Search(['financialYear' => $eFinancialYear]));
			return $cOperation->find(fn($eOperation) => $eOperation['hash'] === $this->hash)->count();
		});

		$this->assertFollows('le contrôle avant le FEC (`checkDataForFec()`)', fn($eFinancialYear) => \financialYear\FecLib::checkDataForFec(\structure\StructureLib::getById(self::STRUCTURE), $eFinancialYear)['hasJournal']);

		$this->assertFollows('la balance (`TrialBalance`)', fn($eFinancialYear) => TrialBalanceLib::extractByAccounts(new \Search(['precision' => 8]), $eFinancialYear));

		$this->assertFollows('les écritures à étaler (`getForDeferral()`)', fn($eFinancialYear) => OperationLib::getForDeferral('', $eFinancialYear, \account\AccountSetting::CHARGE_ACCOUNT_CLASS)->find(fn($eOperation) => $eOperation['hash'] === $this->hash)->count());

		$this->assertFollows('les comptes d\'associés (`getAssociateAccounts()`)', fn($eFinancialYear) => OperationLib::getAssociateAccounts($eFinancialYear)->getArrayCopy());
		// Arrêté à la clôture, comme l'état d'un exercice terminé
		$this->assertFollows('l\'état des clients (`ThirdPartyBalanceLib::getByFinancialYear()`)', fn($eFinancialYear) => ThirdPartyBalanceLib::getByFinancialYear($eFinancialYear, ThirdPartyBalanceLib::CUSTOMER, $eFinancialYear['endDate'], TRUE));

	}

	/** Le contrôle des nouvelles dates d'un exercice : l'écriture de 2026 datée hors de 2026 se perdrait. */
	public function testDatesChange(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$before = OperationLib::countByOldDatesButNotNewDate($this->eFinancialYear, $this->eFinancialYear['startDate'], $this->eFinancialYear['endDate']);
		$beforeNext = OperationLib::countByOldDatesButNotNewDate($this->eFinancialYearNext, $this->eFinancialYearNext['startDate'], $this->eFinancialYearNext['endDate']);

		$this->insertEntry();

		$this->assertEquals($before + count(self::getLines()), OperationLib::countByOldDatesButNotNewDate($this->eFinancialYear, $this->eFinancialYear['startDate'], $this->eFinancialYear['endDate']), 'chaque ligne de 2026 datée hors de 2026 se compte');
		$this->assertEquals($beforeNext, OperationLib::countByOldDatesButNotNewDate($this->eFinancialYearNext, $this->eFinancialYearNext['startDate'], $this->eFinancialYearNext['endDate']), 'rien ne change pour 2027');

	}

	/** La garde d'écriture d'`OperationLib` : une ligne d'un exercice clos ne s'écrit plus, même datée dans un exercice ouvert. */
	public function testOpenFinancialYearCondition(): void {

		if($this->prepare() === FALSE) {
			return;
		}
		$this->insertEntry();

		$condition = new \ReflectionMethod(OperationLib::class, 'addOpenFinancialYearCondition');
		$ids = Operation::model()->whereHash($this->hash)->getColumn('id');

		$this->assertEquals(count(self::getLines()), $condition->invoke(NULL)->whereId('IN', $ids)->count(), '2026 ouvert, ses lignes s\'écrivent');

		\financialYear\FinancialYear::model()->update($this->eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE]);
		$this->forgetOpenFinancialYears();

		$this->assertEquals(0, $condition->invoke(NULL)->whereId('IN', $ids)->count(), '2026 clos, ses lignes ne s\'écrivent plus, bien que datées dans 2027 ouvert');

		$this->forgetOpenFinancialYears();

	}

	/** Un cumul jusqu'à la clôture compte les exercices qui la précèdent : 2027 comptait déjà l'écriture par sa date, 2026 la compte désormais par son rattachement. */
	public function testClosing(): void {

		$this->assertCumulates('les ventes déjà au journal (`ClosingAccrualLib::getHashesImported()`)', fn($eFinancialYear) => $this->invoke(\financialYear\ClosingAccrualLib::class, 'getHashesImported', new \Collection([new \payment\Payment(['accountingHash' => $this->hash])]), $eFinancialYear));

		$this->assertCumulates('les documents déjà au journal (`ClosingAccrualLib::filterNotImported()`)', fn($eFinancialYear) => $this->invoke(\financialYear\ClosingAccrualLib::class, 'filterNotImported', new \Collection([new \selling\Invoice(['accountingHash' => $this->hash])]), $eFinancialYear)->count());

		$this->assertCumulates('les acomptes (`ClosingAccrualLib::getDepositsBySale()`)', fn($eFinancialYear) => $this->invoke(\financialYear\ClosingAccrualLib::class, 'getDepositsBySale', new \Collection([new \payment\Payment([
			'invoiceProfile' => \payment\Payment::DEPOSIT,
			'accountingHash' => $this->hash,
			'amountIncludingVat' => 60.0,
		])]), $eFinancialYear, fn() => 1)['deposits']);

		$enteredInJournal = fn(\financialYear\FinancialYear $eFinancialYear) => $this->invoke(\financialYear\ClosingDeferralLib::class, 'getEnteredInJournal', \structure\Structure::getConnected(), $eFinancialYear, [
			['eSale' => new \selling\Sale(['id' => 0, 'accountingHash' => $this->hash, 'invoice' => new \selling\Invoice()])],
		]);

		$this->assertCumulates('les ventes d\'abonnement au journal (`ClosingDeferralLib::getEnteredInJournal()`)', fn($eFinancialYear) => array_column($enteredInJournal($eFinancialYear), 'total'));

		// La part de l'exercice, elle, n'est pas un cumul
		$this->assertFollows('les ventes d\'abonnement de l\'exercice (`ClosingDeferralLib::getEnteredInJournal()`)', fn($eFinancialYear) => (float)array_sum(array_column($enteredInJournal($eFinancialYear), 'year')));

	}

	public function testStatements(): void {

		$this->assertFollows('le résultat (`IncomeStatementLib::computeResult()`)', fn($eFinancialYear) => \overview\IncomeStatementLib::computeResult($eFinancialYear));

		$this->assertFollows('le compte de résultat (`IncomeStatementLib::getResultOperationsByFinancialYear()`)', fn($eFinancialYear) => \overview\IncomeStatementLib::getResultOperationsByFinancialYear($eFinancialYear, FALSE, new \financialYear\FinancialYear()));

		$this->assertFollows('les soldes intermédiaires de gestion (`SigLib::compute()`)', fn($eFinancialYear) => \overview\SigLib::compute($eFinancialYear));

		$this->assertFollows('le bilan (`BalanceSheetLib::getOperations()`)', fn($eFinancialYear) => $this->invoke(\overview\BalanceSheetLib::class, 'getOperations', $eFinancialYear, new \financialYear\FinancialYear(), FALSE, new \Collection())->getArrayCopy());

		$this->assertFollows('les soldes de la liasse (`TaxReturnLib::getBalances()`)', fn($eFinancialYear) => \taxReturn\TaxReturnLib::getBalances($eFinancialYear));

		$this->assertFollows('les mouvements de la liasse (`TaxReturnLib::getMovements()`)', fn($eFinancialYear) => \taxReturn\TaxReturnLib::getMovements($eFinancialYear));

		$this->assertFollows('les cessions de la liasse (`FixedAssetLib::getDisposals()`)', fn($eFinancialYear) => \taxReturn\FixedAssetLib::getDisposals($eFinancialYear, []));

		$this->assertFollows('la taxe ADAR (`AdarLib`)', fn($eFinancialYear) => [
			$this->invoke(\vat\AdarLib::class, 'getTaxableBase', $eFinancialYear),
			\vat\AdarLib::getSubsidyAccounts($eFinancialYear),
		]);

	}

	public function testAnalysis(): void {

		$this->assertFollows('la trésorerie de la synthèse (`AnalysisLib::getTreasury()`)', fn($eFinancialYear) => \overview\AnalysisLib::getTreasury($eFinancialYear));
		$this->assertFollows('les charges par compte (`AnalysisLib::getAccountBreakdown()`)', fn($eFinancialYear) => \overview\AnalysisLib::getAccountBreakdown($eFinancialYear, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS));
		$this->assertFollows('la trésorerie par compte (`AnalysisLib::getTreasuryByAccount()`)', fn($eFinancialYear) => \overview\AnalysisLib::getTreasuryByAccount($eFinancialYear));
		$this->assertFollows('le patrimoine (`AnalysisLib::getAssets()`)', fn($eFinancialYear) => \overview\AnalysisLib::getAssets($eFinancialYear));
		$this->assertFollows('les emprunts (`AnalysisLib::getLoans()`)', fn($eFinancialYear) => \overview\AnalysisLib::getLoans($eFinancialYear));

		// Les séries par mois ne gardent que les mois de l'exercice : l'écriture datée après n'en montre aucun sous 2026,
		// et ne doit plus apparaître en janvier 2027 sous 2027, à une horloge qui place ce mois dans la série
		$this->setClock('2027-03-15 12:00:00');

		$this->assertLeaves('la trésorerie par mois (`AnalysisLib::getMonthlyTreasury()`)', fn($eFinancialYear) => \overview\AnalysisLib::getMonthlyTreasury($eFinancialYear));
		$this->assertLeaves('la TVA par mois (`AnalysisLib::getMonthlyVat()`)', fn($eFinancialYear) => \overview\AnalysisLib::getMonthlyVat($eFinancialYear));
		$this->assertLeaves('le résultat par mois (`AnalysisLib::getMonthlyResult()`)', fn($eFinancialYear) => \overview\AnalysisLib::getMonthlyResult($eFinancialYear));

	}

	public function testAssets(): void {

		$this->assertFollows('les subventions (`getGrantBrutDiscrepancies()`)', fn($eFinancialYear) => \asset\AssetLib::getGrantBrutDiscrepancies($eFinancialYear));
		$this->assertFollows('les immobilisations (`getBrutDiscrepancies()`)', fn($eFinancialYear) => \asset\AssetLib::getBrutDiscrepancies($eFinancialYear, new \Collection()));
		$this->assertFollows('les amortissements (`getAmortizationDiscrepancies()`)', fn($eFinancialYear) => \asset\AssetLib::getAmortizationDiscrepancies($eFinancialYear));
		// Le registre et le journal y comptent la même dotation : seul 2027, qui la comptait au journal sans le registre, bougeait
		$this->assertLeaves('les amortissements à passer (`getUnbookedAmortization()`)', fn($eFinancialYear) => \asset\AssetLib::getUnbookedAmortization($eFinancialYear));
		$this->assertFollows('les amortissements dérogatoires sans fiche (`getOrphanExcessBalance()`)', fn($eFinancialYear) => \asset\AssetLib::getOrphanExcessBalance($eFinancialYear));
		$this->assertFollows('les immobilisations au bilan (`getDataForBalanceSheet()`)', fn($eFinancialYear) => \asset\AssetLib::getDataForBalanceSheet($eFinancialYear, new \financialYear\FinancialYear(), FALSE));
		$this->assertFollows('les immobilisations sans fiche (`getWithoutAsset()`)', fn($eFinancialYear) => OperationLib::getWithoutAsset($eFinancialYear)->getIds());
		$this->assertFollows('les charges qui ressemblent à une immobilisation (`getPotentialAssets()`)', fn($eFinancialYear) => OperationLib::getPotentialAssets($eFinancialYear)->getIds());

	}

	/**
	 * Un cumul jusqu'à la clôture : l'écriture rattachée à 2026 y entre sous 2026, bien que datée après.
	 */
	private function assertCumulates(string $what, \Closure $read): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$before = $read($this->eFinancialYear);

		$this->insertEntry();

		$this->assertDiffer($before, $read($this->eFinancialYear), $what.' : l\'écriture rattachée à 2026 y entre, bien que datée du '.self::DATE);

		$this->removeEntry();

	}

	/**
	 * Une série par mois : l'écriture rattachée à 2026 ne s'ajoute pas au mois de 2027 qui couvre sa date.
	 */
	private function assertLeaves(string $what, \Closure $read): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$beforeNext = $read($this->eFinancialYearNext);

		$this->insertEntry();

		$this->assertEquals($beforeNext, $read($this->eFinancialYearNext), $what.' : elle n\'entre pas dans 2027, dont les dates la couvrent');

		$this->removeEntry();

	}

	/**
	 * Lit avant et après la pose, sur les deux exercices.
	 */
	private function assertFollows(string $what, \Closure $read): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$before = $read($this->eFinancialYear);
		$beforeNext = $read($this->eFinancialYearNext);

		$this->insertEntry();

		$this->assertDiffer($before, $read($this->eFinancialYear), $what.' : l\'écriture rattachée à 2026 y entre, bien que datée du '.self::DATE);
		$this->assertEquals($beforeNext, $read($this->eFinancialYearNext), $what.' : elle n\'entre pas dans 2027, dont les dates la couvrent');

		$this->removeEntry();

	}

	private function prepare(): bool {

		$this->eFinancialYear = $this->findFinancialYearByYear('2026');
		$this->eFinancialYearNext = $this->findFinancialYearByYear('2027');

		return $this->assertDecorPresent(
			$this->eFinancialYear->notEmpty() and $this->eFinancialYearNext->notEmpty() and $this->eFinancialYear['endDate'] < self::DATE and $this->eFinancialYearNext['startDate'] <= self::DATE,
			'F7 tient un exercice 2026 et un exercice 2027 qui couvre le '.self::DATE
		);

	}

	/**
	 * Une ligne par compte qu'une lecture du lot filtre, sous le même `hash` : charge et banque, immobilisation et
	 * associé, amortissement, subvention d'investissement, vente et subvention taxables, acompte, cession, emprunt, dérogatoire.
	 *
	 * @return list<array{string, string, float, ?string}>
	 */
	private static function getLines(): array {

		return [
			// Au-dessus du seuil d'immobilisation, pour que getPotentialAssets() la propose
			['60640000', Operation::DEBIT, 600.0, NULL],
			['51200000', Operation::CREDIT, 600.0, NULL],
			['21540000', Operation::DEBIT, 200.0, NULL],
			['45510000', Operation::CREDIT, 200.0, NULL],
			['68110000', Operation::DEBIT, 30.0, NULL],
			['28154000', Operation::CREDIT, 30.0, NULL],
			['51200000', Operation::DEBIT, 50.0, NULL],
			['13130000', Operation::CREDIT, 50.0, NULL],
			['41100000', Operation::DEBIT, 80.0, NULL],
			['70110000', Operation::CREDIT, 80.0, Operation::VAT_STD],
			['51200000', Operation::DEBIT, 40.0, NULL],
			['74100000', Operation::CREDIT, 40.0, Operation::VAT_STD],
			['51200000', Operation::DEBIT, 60.0, NULL],
			['41910000', Operation::CREDIT, 60.0, NULL],
			['67500000', Operation::DEBIT, 20.0, NULL],
			['77500000', Operation::CREDIT, 20.0, NULL],
			['51200000', Operation::DEBIT, 70.0, NULL],
			['16410000', Operation::CREDIT, 70.0, NULL],
			['68725000', Operation::DEBIT, 10.0, NULL],
			['14500000', Operation::CREDIT, 10.0, NULL],
		];

	}

	private function insertEntry(): void {

		$this->hash = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);

		foreach(self::getLines() as [$accountLabel, $type, $amount, $vatRule]) {

			// Sans `build()` ni `OperationLib::create()` : l'un et l'autre refusent une date hors de l'exercice, qui est justement l'état éprouvé
			$eOperation = new Operation([
				'accountNumber' => rtrim($accountLabel, '0'),
				'accountLabel' => $accountLabel,
				'date' => self::DATE,
				'description' => 'Écriture restée dans son exercice',
				'document' => 'L4A',
				'documentDate' => self::DATE,
				'amount' => $amount,
				'type' => $type,
				'vatRule' => $vatRule,
				'financialYear' => $this->eFinancialYear,
				'hash' => $this->hash,
				'journalCode' => JournalCodeLib::getByCode(JournalSetting::JOURNAL_CODE_OD),
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			Operation::model()->insert($eOperation);

		}

	}

	private function removeEntry(): void {

		Operation::model()->whereHash($this->hash)->delete();

	}

	private function invoke(string $class, string $method, mixed ...$arguments): mixed {

		return new \ReflectionMethod($class, $method)->invoke(NULL, ...$arguments);

	}

	private function forgetOpenFinancialYears(): void {

		new \ReflectionProperty(\financialYear\FinancialYearLib::class, 'cOpenFinancialYearByStructure')->setValue(NULL, []);

	}

}
?>
