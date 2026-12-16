<?php
namespace overview;

/**
 * La part des dettes à plus d'un an au bilan (ANC 2020-04, art. 121-2, note 1), sur le décor F5 : 2025 clos,
 * 2026 et 2027 ouverts, un compte courant d'associé libre (45511) pour seule dette.
 *
 * - les deux lignes : saisie, case vide devant un emprunt, 0 automatique sans 16 ni 4552, colonne de
 *   l'exercice comparé lue sur lui, et rien à répartir quand le Total des dettes est nul ;
 * - le préremplissage depuis le point de clôture des emprunts de l'exercice suivant ;
 * - la borne, refusée par build() au-delà du Total des dettes hors avances reçues ;
 * - des écritures qui font baisser les dettes sous la saisie : la clôture et la refermeture la refusent ;
 * - des dettes passées sous zéro : le plafond reste nul, et une case à 0 ne bloque rien ;
 * - la porte : seul un exercice ouvert et terminé, tenu en comptabilité, se saisit.
 *
 * Lancement : dev/test package=overview file=BalanceSheetDebtTerm
 */
class BalanceSheetDebtTermTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * Le lendemain de la fin de 2026 : l'exercice est terminé sans être clos, la saisie lui est ouverte.
	 */
	const AFTER_2026 = '2027-03-01 10:00:00';

	public function testWithoutLongTermDebtTheSplitIsAutomatic(): void {

		$this->setClock(self::AFTER_2026);

		$eFinancialYear = $this->financialYearByYear('2026');

		$debtTerm = $this->getDebtTerm($eFinancialYear, $this->financialYearByYear('2025'));
		$total = $this->getDebtTotal($eFinancialYear, $this->financialYearByYear('2025'));

		$this->assertTrue($debtTerm['isShown']);
		$this->assertEquals(['beyond' => 0.0, 'below' => $total['currentNet'], 'isAuto' => TRUE], $debtTerm['current'], 'sans 16 ni 4552, tout est à moins d\'un an');
		$this->assertEquals(['beyond' => 0.0, 'below' => $total['comparisonNet'], 'isAuto' => TRUE], $debtTerm['comparison'], 'idem sur l\'exercice comparé');

	}

	public function testLoanLeavesTheCaseToFill(): void {

		$this->setClock(self::AFTER_2026);

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearComparison = $this->financialYearByYear('2025');

		$this->insertLoan($eFinancialYear, '16400000', 10000.00);

		$this->assertEquals(['beyond' => NULL, 'below' => NULL, 'isAuto' => FALSE], $this->getDebtTerm($eFinancialYear, $eFinancialYearComparison)['current'], 'un emprunt demande la saisie');

		$eFinancialYear['debtBeyondOneYear'] = 8000.00;
		$eFinancialYearComparison['debtBeyondOneYear'] = 1000.00;

		$debtTerm = $this->getDebtTerm($eFinancialYear, $eFinancialYearComparison);
		$total = $this->getDebtTotal($eFinancialYear, $eFinancialYearComparison);

		$this->assertEquals(['beyond' => 8000.00, 'below' => round($total['currentNet'] - 8000.00, 2), 'isAuto' => FALSE], $debtTerm['current'], 'la part à moins d\'un an se déduit du Total des dettes');
		$this->assertEquals(['beyond' => 1000.00, 'below' => round($total['comparisonNet'] - 1000.00, 2), 'isAuto' => FALSE], $debtTerm['comparison'], 'la colonne comparée lit l\'exercice comparé, même sans emprunt');

		$eFinancialYear['debtBeyondOneYear'] = 0.00;

		$this->assertEquals(['beyond' => 0.00, 'below' => $total['currentNet'], 'isAuto' => FALSE], $this->getDebtTerm($eFinancialYear, $eFinancialYearComparison)['current'], '0 saisi devant un emprunt reste une saisie');

	}

	public function testBlockedAssociateAccountIsLongTerm(): void {

		$this->setClock(self::AFTER_2026);

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->insertLoan($eFinancialYear, '45520000', 2000.00);

		$this->assertEquals(['beyond' => NULL, 'below' => NULL, 'isAuto' => FALSE], $this->getDebtTerm($eFinancialYear, new \financialYear\FinancialYear())['current'], 'un 4552 bloqué demande la saisie');

	}

	public function testNothingToSplitWithoutDebts(): void {

		$this->setClock(self::AFTER_2026);

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->insertOperations($eFinancialYear, 'Remboursement du compte courant', [
			['45511000', \journal\Operation::DEBIT, 3000.00],
			['51200000', \journal\Operation::CREDIT, 3000.00],
		]);

		$this->assertEquals(0.0, $this->getDebtTotal($eFinancialYear, new \financialYear\FinancialYear())['currentNet'], 'le décor n\'a plus de dette');

		$debtTerm = $this->getDebtTerm($eFinancialYear, new \financialYear\FinancialYear());

		$this->assertFalse($debtTerm['isShown'], 'sans dette ni exercice comparé, les deux lignes n\'ont rien à répartir');
		$this->assertEquals(NULL, $debtTerm['comparison']);

		$this->assertTrue($this->getDebtTerm($eFinancialYear, $this->financialYearByYear('2025'))['isShown'], 'les dettes de l\'exercice comparé suffisent à montrer les deux lignes');

	}

	public function testOpeningSheetHasNoDebtTerm(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$sheet = BalanceSheetModelLib::getSheet($eFinancialYear, new \financialYear\FinancialYear(), \financialYear\DocumentLib::OPENING, FALSE)['sheet'];

		$this->assertEquals(NULL, $sheet['debtTerm'], 'à l\'ouverture, les dettes sont celles de la clôture précédente');

	}

	public function testPrefillFromTheNextLoanCheck(): void {

		$this->setClock(self::AFTER_2026);

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearNext = $this->financialYearByYear('2027');

		$this->insertLoan($eFinancialYear, '16400000', 10000.00);

		$this->assertEquals(NULL, $this->getDebtTermCurrent($eFinancialYear)['prefill'], 'rien à proposer sans point de clôture des emprunts');

		\financialYear\ReconciliationLib::recordExtracted($eFinancialYearNext, \financialYear\ReconciliationLib::CHECK_LOAN, '16400000', 6500.00);
		\financialYear\ReconciliationLib::recordExtracted($eFinancialYearNext, \financialYear\ReconciliationLib::CHECK_LOAN, '16410000', 500.25);

		$debtTermCurrent = $this->getDebtTermCurrent($eFinancialYear);

		$this->assertEquals(7000.25, $debtTermCurrent['prefill'], 'le capital restant dû de chaque emprunt à la clôture suivante');
		$this->assertEquals($eFinancialYearNext['id'], $debtTermCurrent['eFinancialYearNext']['id'], 'le lien mène au point de clôture de l\'exercice suivant');
		$this->assertEquals(NULL, $debtTermCurrent['beyond'], 'une proposition, jamais une valeur posée d\'office');

		$eFinancialYear['debtBeyondOneYear'] = 5000.00;

		$this->assertEquals(NULL, $this->getDebtTermCurrent($eFinancialYear)['prefill'], 'une case saisie ne se propose plus rien');

		$eFinancialYear['debtBeyondOneYear'] = NULL;

		$this->setClock('2026-10-08 10:00:00');

		$this->assertEquals(NULL, $this->getDebtTermCurrent($eFinancialYear)['prefill'], 'pas de proposition sur une case qui ne se saisit pas');

	}

	public function testLimitIsTheDebtsWithoutAdvances(): void {

		$this->setClock(self::AFTER_2026);

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->insertLoan($eFinancialYear, '16400000', 10000.00);
		$this->insertOperations($eFinancialYear, 'Acompte reçu sur commande', [
			['51200000', \journal\Operation::DEBIT, 400.00],
			['41910000', \journal\Operation::CREDIT, 400.00],
		]);

		$total = $this->getDebtTotal($eFinancialYear, new \financialYear\FinancialYear())['currentNet'];
		$limit = round($total - 400.00, 2);

		$this->assertEquals($limit, BalanceSheetModelLib::getDebtLimit($eFinancialYear), 'les avances et acomptes reçus sortent de la répartition');

		$this->assertFalse($this->buildDebt($eFinancialYear, (string)($limit + 0.01))->ok(), 'au-delà de la borne');
		$this->assertTrue($this->buildDebt($eFinancialYear, (string)($limit + 0.01))->has('FinancialYear::debtBeyondOneYear.limit'), 'le refus de la borne, pas celui du schéma');
		$this->assertEquals($limit, $eFinancialYear['debtLimit'], 'la borne est posée pour le message');

		$this->assertTrue($this->buildDebt($eFinancialYear, (string)$limit)->ok(), 'la borne elle-même');
		$this->assertTrue($this->buildDebt($eFinancialYear, '0')->ok(), '0');
		$this->assertTrue($this->buildDebt($eFinancialYear, '')->ok(), 'vide, la case revient à renseigner');
		$this->assertEquals(NULL, $eFinancialYear['debtBeyondOneYear']);

		$this->assertTrue($this->buildDebt($eFinancialYear, '-1')->has('FinancialYear::debtBeyondOneYear.check'), 'un montant négatif');

	}

	public function testDebtsFallingUnderTheCaseBlockTheClosing(): void {

		$this->setClock(self::AFTER_2026);

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->insertLoan($eFinancialYear, '16400000', 10000.00);

		$this->assertEquals(NULL, BalanceSheetModelLib::getDebtTermCheck($eFinancialYear), 'case vide, rien à vérifier');

		$limit = BalanceSheetModelLib::getDebtLimit($eFinancialYear);
		$eFinancialYear['debtBeyondOneYear'] = $limit;

		$this->assertEquals(['beyond' => $limit, 'limit' => $limit, 'isOver' => FALSE], BalanceSheetModelLib::getDebtTermCheck($eFinancialYear), 'saisie à la borne');

		$this->insertOperations($eFinancialYear, 'Remboursement anticipé', [
			['16400000', \journal\Operation::DEBIT, 2000.00],
			['51200000', \journal\Operation::CREDIT, 2000.00],
		]);

		$debtTerm = BalanceSheetModelLib::getDebtTermCheck($eFinancialYear);

		$this->assertEquals(round($limit - 2000.00, 2), $debtTerm['limit'], 'le remboursement fait baisser le plafond sous la saisie');
		$this->assertTrue($debtTerm['isOver']);
		$this->assertTrue($this->buildDebt($eFinancialYear, (string)$limit)->has('FinancialYear::debtBeyondOneYear.limit'), 'la saisie et la clôture tranchent de même');

		$fw = new \FailWatch();
		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$this->assertFalse(\financialYear\ClosingLib::closeFinancialYear($eStructure, $eFinancialYear), 'la clôture est refusée');
		$this->assertTrue($fw->has('FinancialYear::notClosedDebtBeyondOneYear'), 'avec sa cause');

		$this->assertTrue(\overview\BalanceSheetModelLib::isDebtTermOver(\financialYear\ClosingLib::checkReclose($eFinancialYear)['debtTerm']), 'la refermeture aussi');

		$eFinancialYear['debtBeyondOneYear'] = $debtTerm['limit'];

		$this->assertFalse(BalanceSheetModelLib::getDebtTermCheck($eFinancialYear)['isOver'], 'la saisie ramenée au plafond');

		$eFinancialYear['accountingMode'] = \financialYear\FinancialYear::CASH_RECEIPTS;

		$this->assertEquals(NULL, BalanceSheetModelLib::getDebtTermCheck($eFinancialYear), 'un livre des recettes n\'a pas de bilan à vérifier');

	}

	public function testDebtsBelowZeroLeaveZeroPossible(): void {

		$this->setClock(self::AFTER_2026);

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->insertLoan($eFinancialYear, '16400000', 10000.00);

		$limit = BalanceSheetModelLib::getDebtLimit($eFinancialYear);

		$this->insertOperations($eFinancialYear, 'Remboursement au-delà du solde', [
			['16400000', \journal\Operation::DEBIT, round($limit + 1000.00, 2)],
			['51200000', \journal\Operation::CREDIT, round($limit + 1000.00, 2)],
		]);

		$this->assertEquals(0.0, BalanceSheetModelLib::getDebtLimit($eFinancialYear), 'des dettes passées sous zéro laissent un plafond nul');
		$this->assertTrue($this->buildDebt($eFinancialYear, '0')->ok(), '0 se saisit');
		$this->assertTrue($this->buildDebt($eFinancialYear, '0.01')->has('FinancialYear::debtBeyondOneYear.limit'), 'au-delà de 0');

		$eFinancialYear['debtBeyondOneYear'] = 0.0;

		$this->assertFalse(BalanceSheetModelLib::getDebtTermCheck($eFinancialYear)['isOver'], 'une case à 0 ne bloque pas la clôture');

	}

	public function testOnlyAnOpenEndedAccountingYearAcceptsTheCase(): void {

		$this->setClock('2026-10-08 10:00:00');

		$this->assertFalse($this->financialYearByYear('2026')->acceptDebtBeyondOneYear(), 'un exercice en cours n\'est qu\'une simulation de clôture');

		$this->setClock(self::AFTER_2026);

		$this->assertTrue($this->financialYearByYear('2026')->acceptDebtBeyondOneYear(), 'ouvert et terminé');
		$this->assertFalse($this->financialYearByYear('2025')->acceptDebtBeyondOneYear(), 'clos');

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYear['accountingMode'] = \financialYear\FinancialYear::CASH_RECEIPTS;

		$this->assertFalse($eFinancialYear->acceptDebtBeyondOneYear(), 'un livre des recettes n\'a pas de bilan');

	}

	private function getDebtTerm(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): array {
		return BalanceSheetModelLib::getSheet($eFinancialYear, $eFinancialYearComparison, \financialYear\DocumentLib::CLOSING_PROVISIONAL, FALSE)['sheet']['debtTerm'];
	}

	private function getDebtTermCurrent(\financialYear\FinancialYear $eFinancialYear): array {

		$sheet = BalanceSheetModelLib::getSheet($eFinancialYear, new \financialYear\FinancialYear(), \financialYear\DocumentLib::CLOSING_PROVISIONAL, FALSE)['sheet'];

		return BalanceSheetModelLib::getDebtTermCurrent($eFinancialYear, $sheet);

	}

	private function getDebtTotal(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): array {

		$sheet = BalanceSheetModelLib::getSheet($eFinancialYear, $eFinancialYearComparison, \financialYear\DocumentLib::CLOSING_PROVISIONAL, FALSE)['sheet'];

		foreach($sheet[BalanceSheetModelLib::LIABILITIES] as $row) {

			if($row['type'] === 'total' and $row['key'] === 'debts') {
				return $row;
			}

		}

		throw new \Exception('Total des dettes absent');

	}

	private function buildDebt(\financialYear\FinancialYear $eFinancialYear, string $value): \FailWatch {

		$fw = new \FailWatch();

		$eFinancialYear->build(['debtBeyondOneYear'], ['debtBeyondOneYear' => $value], new \PropertyList('update'));

		return $fw;

	}

	private function insertLoan(\financialYear\FinancialYear $eFinancialYear, string $accountLabel, float $amount): void {

		$this->insertOperations($eFinancialYear, 'Emprunt', [
			['51200000', \journal\Operation::DEBIT, $amount],
			[$accountLabel, \journal\Operation::CREDIT, $amount],
		]);

	}

	private function insertOperations(\financialYear\FinancialYear $eFinancialYear, string $description, array $lines): void {

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		$hash = \journal\OperationLib::generateHash();

		foreach($lines as [$accountLabel, $type, $amount]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => $eJournalCode,
				'accountNumber' => $accountLabel,
				'accountLabel' => $accountLabel,
				'date' => $eFinancialYear['endDate'],
				'description' => $description,
				'document' => 'DETTE',
				'documentDate' => $eFinancialYear['endDate'],
				'amount' => $amount,
				'type' => $type,
				'hash' => $hash,
			]);

			// Hors de build() : seuls les comptes et les montants comptent pour le bilan, et la saisie
			// demanderait au décor un tiers et des comptes au plan que le test n'éprouve pas. Annulées avec la transaction.
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

}
?>
