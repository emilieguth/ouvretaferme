<?php
namespace bank;

/**
 * Le relevé bancaire en PDF (`StatementLib`), hors rendu : ce que la page de téléchargement résout
 * avant de lancer node, et ce que la page rendue lit.
 *
 * Les contrats que le document ne peut pas rappeler :
 * - **la période vient du panneau et d'elle seule** : ses raccourcis (le mois en cours, les trois
 *   précédents, les deux derniers exercices) et ses refus, rattachés à ses deux champs ;
 * - **les supprimées n'y figurent jamais** (R14) ;
 * - **les lignes vont de la plus ancienne à la plus récente**, avec leurs annotations seulement quand
 *   l'interrupteur les montre, et les totaux se lisent en valeur absolue ;
 * - **la colonne « Comptabilité »** (R16 bis) porte le document rapproché, les comptes des écritures
 *   sans la classe de banque, et la lettre des lignes de tiers à l'engagement seulement.
 *
 * Toutes les opérations sont posées sur un compte neuf du décor, dans la transaction de la méthode :
 * aucun cas ne dépend de ce que porte la structure hôte.
 *
 * Lancement : dev/test package=bank file=Statement
 */
class StatementTest extends BankFixtureTest {

	private function getYear(): string {
		return date('Y');
	}

	private function createFinancialYear(string $startDate, string $endDate): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			'startDate' => $startDate,
			'endDate' => $endDate,
		]);

	}

	/**
	 * Le mois en cours et les trois précédents, qui reculent sur l'année d'avant en janvier, puis les
	 * deux exercices les plus récents dans l'ordre où la structure les charge ; sans exercice, les mois
	 * seulement (X1).
	 */
	public function testShortcuts(): void {

		$this->setClock('2027-01-15');

		$cFinancialYear = new \Collection([
			$this->createFinancialYear('2026-07-01', '2027-06-30'),
			$this->createFinancialYear('2025-07-01', '2026-06-30'),
			$this->createFinancialYear('2024-07-01', '2025-06-30'),
		]);

		$shortcuts = StatementLib::getShortcuts($cFinancialYear);

		$this->assertEquals(
			[
				['2027-01-01', '2027-01-31', TRUE],
				['2026-12-01', '2026-12-31', FALSE],
				['2026-11-01', '2026-11-30', FALSE],
				['2026-10-01', '2026-10-31', FALSE],
				['2026-07-01', '2027-06-30', FALSE],
				['2025-07-01', '2026-06-30', FALSE],
			],
			array_map(fn(array $shortcut) => [$shortcut['periodStart'], $shortcut['periodEnd'], $shortcut['current']], $shortcuts),
			'quatre mois dont le mois en cours, janvier reculant sur l\'année d\'avant, puis les deux exercices les plus récents'
		);

		$this->assertEquals('2026-07-01', $shortcuts[4]['eFinancialYear']['startDate'], 'le raccourci porte son exercice, que l\'interface nomme');

		$this->assertEquals(5, count(StatementLib::getShortcuts(new \Collection([$this->createFinancialYear('2026-01-01', '2026-12-31')]))), 'un seul exercice, un seul raccourci d\'exercice');
		$this->assertEquals(4, count(StatementLib::getShortcuts(new \Collection())), 'sans exercice, les mois seulement');

		$this->setClock('2027-03-31');

		$this->assertEquals(['2027-02-01', '2027-02-28'], [StatementLib::getShortcuts(new \Collection())[1]['periodStart'], StatementLib::getShortcuts(new \Collection())[1]['periodEnd']], 'un 31 recule sur le mois précédent entier, pas sur le 3 mars');

	}

	/**
	 * Les refus de la période, rattachés à ses deux champs ; un seul jour est une période.
	 */
	public function testCheckPeriod(): void {

		$check = function(mixed $periodStart, mixed $periodEnd): array {
			$fw = new \FailWatch();
			StatementLib::checkPeriod($periodStart, $periodEnd);
			return array_column($fw->get(), 1);
		};

		$this->assertEquals([], $check('2026-03-01', '2026-03-31'), 'un mois');
		$this->assertEquals([], $check('2026-03-01', '2026-03-01'), 'un seul jour');
		$this->assertEquals(['Statement::periodStart.check', 'Statement::periodEnd.check'], $check(NULL, ''), 'sans date');
		$this->assertEquals(['Statement::periodEnd.check'], $check('2026-03-01', '2026-02-30'), 'une date qui n\'existe pas');
		$this->assertEquals(['Statement::periodEnd.consistency'], $check('2026-03-01', '2026-02-28'), 'la fin avant le début');

	}

	/**
	 * R14 : les supprimées sortent du relevé.
	 */
	public function testSearchDropsDeleted(): void {

		$year = $this->getYear();

		$this->createBankCashflow(Cashflow::CREDIT, 10.0, 'Gardée', $year.'-02-10');
		$this->createBankCashflow(Cashflow::DEBIT, -20.0, 'Voisine', $year.'-02-11');
		$eCashflowDeleted = $this->createBankCashflow(Cashflow::DEBIT, -1.0, 'Supprimée', $year.'-02-12');

		$eCashflowDeleted['status'] = Cashflow::DELETED;
		Cashflow::model()->select('status')->update($eCashflowDeleted);

		$search = StatementLib::getSearch($this->getBankAccount(), $year.'-02-01', $year.'-02-28');

		$this->assertEquals(2, StatementLib::count($search), 'les deux opérations non supprimées du mois');

	}

	public function testCashflowsAndTotals(): void {

		$this->setAdminOnline();

		$year = $this->getYear();

		$eCashflowLate = $this->createBankCashflow(Cashflow::DEBIT, -25.34, 'Cotisation', $year.'-03-15');
		$eCashflowEarly = $this->createBankCashflow(Cashflow::CREDIT, 100.0, 'Vente', $year.'-03-02');
		$eCashflowMiddle = $this->createBankCashflow(Cashflow::DEBIT, -4.66, 'Frais', $year.'-03-10');

		foreach(['Première', 'Seconde'] as $text) {
			AnnotationLib::create(new Annotation(['cashflow' => $eCashflowMiddle, 'text' => $text]));
		}

		$search = StatementLib::getSearch($this->getBankAccount(), $year.'-03-01', $year.'-03-31');

		$cCashflow = StatementLib::getCashflows($search, TRUE, FALSE);

		$this->assertEquals([$eCashflowEarly['id'], $eCashflowMiddle['id'], $eCashflowLate['id']], $cCashflow->getIds(), 'de la plus ancienne à la plus récente');

		// La collection est une liste dans l'ordre du relevé, pas un index par identifiant.
		[$eCashflowFirst, $eCashflowSecond] = [$cCashflow[0], $cCashflow[1]];

		$this->assertEquals(0, $eCashflowFirst['cAnnotation']->count(), 'aucune annotation sur la voisine');
		$this->assertEquals(['Première', 'Seconde'], $eCashflowSecond['cAnnotation']->getColumn('text'), 'les annotations de l\'opération, dans l\'ordre du fil');

		$this->assertEquals(
			['debit' => 30.0, 'credit' => 100.0, 'annotated' => 1],
			StatementLib::getTotals($cCashflow, TRUE),
			'débit en valeur absolue, crédit, une opération annotée'
		);

		$search = StatementLib::getSearch($this->getBankAccount(), $year.'-03-01', $year.'-03-31');

		$cCashflow = StatementLib::getCashflows($search, FALSE, FALSE);

		$this->assertFalse($cCashflow[1]->offsetExists('cAnnotation'), 'sans l\'interrupteur, les annotations ne sont pas lues');

		$this->assertEquals(
			['debit' => 30.0, 'credit' => 100.0, 'annotated' => 0],
			StatementLib::getTotals($cCashflow, FALSE),
			'sans l\'interrupteur, aucune annotée'
		);

	}

	/**
	 * Les comptes et la lettre. La ligne de tiers est posée par le modèle sur la ligne de charge d'une
	 * allocation : c'est l'import des règlements qui l'écrit à l'engagement, et le relevé ne lit que son
	 * compte, sa lettre et son exercice.
	 */
	public function testAccounting(): void {

		if($this->requireAllocationDecor(-30.0) === FALSE) {
			return;
		}

		$this->setAdminOnline();
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$eCashflowLettered = $this->createAllocatedCashflow(-30.0);
		$eCashflowUnlettered = $this->createAllocatedCashflow(-12.0);
		$eCashflowPartial = $this->createAllocatedCashflow(-18.0);
		$eReconciliation = $this->createSaleReconciled(45.0);

		$this->setThirdPartyLine($eCashflowLettered, 'AC', \Clock::date());
		$this->setThirdPartyLine($eCashflowUnlettered, NULL, NULL);
		$this->setThirdPartyLine($eCashflowPartial, 'ad', NULL);

		$read = function(bool $hasAccounting): \Collection {
			$search = StatementLib::getSearch($this->getBankAccount(), \Clock::date(), \Clock::date());
			$cCashflow = StatementLib::getCashflows($search, FALSE, $hasAccounting);
			$cCashflowById = new \Collection();
			foreach($cCashflow as $eCashflow) {
				$cCashflowById[$eCashflow['id']] = $eCashflow;
			}
			return $cCashflowById;
		};

		$cCashflow = $read(TRUE);

		$thirdPartyLabel = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS);

		$this->assertEquals([$thirdPartyLabel], $cCashflow[$eCashflowLettered['id']]['accounts'], 'les comptes des écritures, sans la classe de banque');
		$this->assertEquals([], $cCashflow[$eCashflowLettered['id']]['letterings'], 'en trésorerie, aucune lettre');
		$this->assertEquals([[], 0.0], [$cCashflow[$eCashflowPartial['id']]['letteringsPartial'], $cCashflow[$eCashflowUnlettered['id']]['unletteredAmount']], 'en trésorerie, ni lettre partielle ni montant « non lettré »');
		$this->assertEquals([$eReconciliation['id']], $cCashflow[$eReconciliation['cashflow']['id']]['cReconciliation']->getIds(), 'le rapprochement de l\'opération est lu');
		$this->assertEquals([], $cCashflow[$eReconciliation['cashflow']['id']]['accounts'], 'une opération rapprochée sans écriture n\'a pas de compte');

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		$cCashflow = $read(TRUE);

		$this->assertEquals(['AC'], $cCashflow[$eCashflowLettered['id']]['letterings'], 'à l\'engagement, la lettre de la ligne de tiers');
		$this->assertEquals([[], 0.0], [$cCashflow[$eCashflowLettered['id']]['letteringsPartial'], $cCashflow[$eCashflowLettered['id']]['unletteredAmount']], 'une ligne lettrée n\'est ni partielle ni « non lettrée »');
		$this->assertEquals([[], [], 12.0], [$cCashflow[$eCashflowUnlettered['id']]['letterings'], $cCashflow[$eCashflowUnlettered['id']]['letteringsPartial'], $cCashflow[$eCashflowUnlettered['id']]['unletteredAmount']], 'à l\'engagement, une ligne de tiers sans lettre donne son montant « non lettré »');
		$this->assertEquals([[], ['ad'], 0.0], [$cCashflow[$eCashflowPartial['id']]['letterings'], $cCashflow[$eCashflowPartial['id']]['letteringsPartial'], $cCashflow[$eCashflowPartial['id']]['unletteredAmount']], 'une ligne d\'un groupe partiel donne sa lettre partielle, et ne compte pas comme « non lettrée »');

		$cCashflow = $read(FALSE);

		$this->assertFalse($cCashflow[$eCashflowLettered['id']]->offsetExists('cOperationCashflow'), 'sans la colonne, les écritures ne sont pas lues');
		$this->assertFalse($cCashflow[$eCashflowLettered['id']]->offsetExists('accounts'), 'sans la colonne, rien n\'est posé');

	}

	/** La ligne de charge de l'allocation devient une ligne fournisseur, lettrée, partielle (en minuscules, sans date) ou non. */
	private function setThirdPartyLine(Cashflow $eCashflow, ?string $lettering, ?string $letteredAt): void {

		$cOperation = \journal\OperationCashflowLib::getOperationsByCashflows([$eCashflow['id']]);

		foreach($cOperation as $eOperation) {

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS)) {
				continue;
			}

			\journal\Operation::model()
				->whereId($eOperation['id'])
				->update([
					'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS),
					'lettering' => $lettering,
					'letteredAt' => $letteredAt,
				]);

		}

	}

	/** Comme `CashflowLinkAccrualTest` : la tenue de l'exercice du décor, que le rollback rend. */
	private function setAccountingType(string $accountingType): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingType' => $accountingType]);

		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
