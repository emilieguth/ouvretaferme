<?php
namespace overview;

/**
 * Présentation du bilan selon le PCG modifié par le règlement ANC 2022-06.
 *
 * - Aucune compensation entre un poste d'actif et un poste de passif (PCG art. 112-2). Deux comptes 512
 *   de sens opposés se lisent l'un à l'actif, l'autre aux dettes (PCG art. 1215-51), un compte
 *   fournisseur débiteur à l'actif (PCG art. 1214-40). La TVA déductible est une créance et la TVA
 *   collectée une dette (PCG art. 1214-44), qu'aucun texte ne permet de compenser (PCG art. 1011-5).
 * - Sur un compte collectif, le solde se juge tiers par tiers (PCG art. 1214-40), y compris quand
 *   l'à-nouveau l'a reporté en une ligne sans tiers.
 * - Les provisions (15) forment une rubrique du passif distincte des dettes (PCG art. 821-1, et
 *   PCG art. 822-1 pour le système abrégé).
 *
 * Sur F5, exercice 2026 ouvert sur l'à-nouveau de 2025. Chaque cas pose ses pièces en opérations
 * diverses et lit l'écart avec le bilan d'avant, pour ne dépendre que de ce qu'il écrit.
 *
 * Lancement : dev/test package=overview file=BalanceSheetCompensation
 */
class BalanceSheetCompensationTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const BANK_MAIN = '51210000';
	const BANK_OVERDRAFT = '51220000';
	const SUPPLIER_DEBIT = '40100001';
	const SUPPLIER_CREDIT = '40100002';
	const VAT_DEDUCTIBLE = '44566000';
	const VAT_COLLECTED = '44571000';
	const SUPPLIER = '40100000';
	const BANK = '51200000';
	const PURCHASE = '60100000';
	const PROVISION = '15100000';
	const PROVISION_CHARGE = '68150000';

	public function testDecouvertNonCompense(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		[$dataBefore, $totalsBefore] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: TRUE);

		// Un virement du second compte vers le premier, plus grand que ce que le second a jamais porté
		$this->createPiece($eFinancialYear, '2026-03-02', self::BANK_MAIN, self::BANK_OVERDRAFT, 1000.0);

		[$data, $totals] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: TRUE);

		$this->assertEquals(1000.0, $this->gap($dataBefore, $data, 'currentAssets', '512'), 'le compte débiteur monte l\'actif de 1 000 €');
		$this->assertEquals(1000.0, $this->gap($dataBefore, $data, 'debts', '512'), 'le découvert de l\'autre compte va aux dettes');
		$this->assertEquals(1000.0, round($data['debts'][self::BANK_OVERDRAFT]['currentNet'], 2), 'le détail des dettes porte le compte à découvert');
		$this->assertBalanced($totals);

	}

	public function testFournisseurDebiteur(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		[$dataBefore, ] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: FALSE);

		$this->createPiece($eFinancialYear, '2026-03-03', self::SUPPLIER_DEBIT, self::SUPPLIER_CREDIT, 300.0);

		[$data, $totals] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: FALSE);

		$this->assertEquals(300.0, $this->gap($dataBefore, $data, 'currentAssets', '401'), 'le fournisseur débiteur va à l\'actif');
		$this->assertEquals(300.0, $this->gap($dataBefore, $data, 'debts', '401'), 'le fournisseur créditeur reste aux dettes');
		$this->assertBalanced($totals);

	}

	public function testTvaNonCompensee(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		[$dataBefore, ] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: FALSE);

		$this->createPiece($eFinancialYear, '2026-03-05', self::VAT_DEDUCTIBLE, self::VAT_COLLECTED, 200.0);

		[$data, $totals] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: FALSE);

		$this->assertEquals(200.0, $this->gap($dataBefore, $data, 'currentAssets', '445'), 'la TVA déductible va à l\'actif');
		$this->assertEquals(200.0, $this->gap($dataBefore, $data, 'debts', '445'), 'la TVA collectée reste aux dettes');
		$this->assertBalanced($totals);

	}

	public function testFournisseursDeSensOpposes(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		[$dataBefore, ] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: FALSE);

		$this->createSuppliers($eFinancialYear, '2026-03-06');

		[$data, $totals] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: FALSE);

		$this->assertEquals(300.0, $this->gap($dataBefore, $data, 'currentAssets', '401'), 'le fournisseur payé d\'avance va à l\'actif');
		$this->assertEquals(500.0, $this->gap($dataBefore, $data, 'debts', '401'), 'le fournisseur à payer reste aux dettes');
		$this->assertBalanced($totals);

	}

	/**
	 * L'à-nouveau de 2027 reporte le 401 en une seule ligne sans tiers, créditrice de 200 €, comme
	 * l'ouverture d'un exercice tenu en trésorerie : le bilan de 2027 doit retrouver les deux
	 * fournisseurs de 2026, à l'ouverture comme à la clôture.
	 */
	public function testANouveauSansTiers(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearNext = $this->financialYearByYear('2027');

		[$dataOpeningBefore, ] = BalanceSheetLib::getData($eFinancialYearNext, new \financialYear\FinancialYear(), isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);
		[$dataBefore, ] = BalanceSheetLib::getData($eFinancialYearNext, new \financialYear\FinancialYear(), isDetailed: FALSE);

		$this->createSuppliers($eFinancialYear, '2026-03-06');
		$this->createOpening($eFinancialYearNext, self::SUPPLIER, \journal\Operation::CREDIT, 200.0);
		$this->createOpening($eFinancialYearNext, self::BANK, \journal\Operation::DEBIT, 200.0);

		[$dataOpening, ] = BalanceSheetLib::getData($eFinancialYearNext, new \financialYear\FinancialYear(), isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);
		[$data, $totals] = BalanceSheetLib::getData($eFinancialYearNext, new \financialYear\FinancialYear(), isDetailed: FALSE);

		$this->assertEquals(300.0, $this->gap($dataOpeningBefore, $dataOpening, 'currentAssets', '401'), 'à l\'ouverture, le fournisseur payé d\'avance est à l\'actif');
		$this->assertEquals(500.0, $this->gap($dataOpeningBefore, $dataOpening, 'debts', '401'), 'à l\'ouverture, le fournisseur à payer est aux dettes');
		$this->assertEquals(300.0, $this->gap($dataBefore, $data, 'currentAssets', '401'), 'à la clôture, le fournisseur payé d\'avance est à l\'actif');
		$this->assertEquals(500.0, $this->gap($dataBefore, $data, 'debts', '401'), 'à la clôture, le fournisseur à payer est aux dettes');
		$this->assertBalanced($totals);

	}

	public function testProvisionsRubriquePropre(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		[, $totalsBefore] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: FALSE);

		$this->createPiece($eFinancialYear, '2026-03-04', self::PROVISION_CHARGE, self::PROVISION, 500.0);

		[$data, $totals] = BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: FALSE);

		$this->assertEquals(500.0, round($data['provisions']['151']['currentNet'], 2), 'la provision pour risques est dans sa rubrique');
		$this->assertFalse(isset($data['debts']['151']), 'la provision n\'est pas une dette');
		$this->assertEquals(round($totalsBefore['debts']['currentNet'], 2), round($totals['debts']['currentNet'], 2), 'les dettes ne bougent pas');
		$this->assertBalanced($totals);

	}

	private function gap(array $before, array $after, string $category, string $class): float {

		$value = fn(array $data) => isset($data[$category][$class]) ? $data[$category][$class]['currentNet'] : 0.0;

		return round($value($after) - $value($before), 2);

	}

	private function assertBalanced(array $totals): void {

		$actif = round($totals['fixedAssets']['currentNet'] + $totals['currentAssets']['currentNet'], 2);
		$passif = round($totals['equity']['currentNet'] + $totals['provisions']['currentNet'] + $totals['debts']['currentNet'], 2);

		$this->assertEquals($actif, $passif, 'bilan équilibré (actif '.$actif.' == passif '.$passif.')');

	}

	/** Un fournisseur payé 300 € d'avance, un autre qui attend 500 €, sur le même compte. */
	private function createSuppliers(\financialYear\FinancialYear $eFinancialYear, string $date): void {

		$this->createPiece($eFinancialYear, $date, self::SUPPLIER, self::BANK, 300.0, eThirdPartyDebit: $this->createThirdParty());
		$this->createPiece($eFinancialYear, $date, self::PURCHASE, self::SUPPLIER, 500.0, eThirdPartyCredit: $this->createThirdParty());

	}

	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty([
			'name' => 'Fournisseur du décor '.uniqid(),
		]);

		// Sans build() : il ne vérifierait que le nom, que le test pose lui-même.
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	/**
	 * Une ligne d'à-nouveau sans tiers, comme OpeningLib l'écrit en trésorerie. Insertion directe :
	 * build() ne construit pas isOpening, que seule l'ouverture pose, et c'est lui que le bilan lit.
	 */
	private function createOpening(\financialYear\FinancialYear $eFinancialYear, string $accountLabel, string $type, float $amount): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
			'account' => \account\AccountLib::askByClass(mb_substr($accountLabel, 0, 3)),
			'accountNumber' => mb_substr($accountLabel, 0, 3),
			'accountLabel' => $accountLabel,
			'date' => $eFinancialYear['startDate'],
			'documentDate' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'À-nouveau du décor ('.$accountLabel.')',
			'document' => 'À-nouveau du décor',
			'amount' => $amount,
			'type' => $type,
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED),
			'isOpening' => TRUE,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/**
	 * Une pièce à deux lignes, $debit au débit et $credit au crédit. Le numéro de compte est la classe à
	 * trois chiffres, seule assurée d'exister dans le plan de comptes du décor ; le numéro complet
	 * distingue les comptes d'une même classe.
	 */
	private function createPiece(\financialYear\FinancialYear $eFinancialYear, string $date, string $debit, string $credit, float $amount, \thirdParty\ThirdParty $eThirdPartyDebit = new \thirdParty\ThirdParty(), \thirdParty\ThirdParty $eThirdPartyCredit = new \thirdParty\ThirdParty()): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		foreach([[$debit, \journal\Operation::DEBIT, $eThirdPartyDebit], [$credit, \journal\Operation::CREDIT, $eThirdPartyCredit]] as [$accountLabel, $type, $eThirdParty]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'date' => $date,
				'accountNumber' => mb_substr($accountLabel, 0, 3),
				'accountLabel' => $accountLabel,
				'journalCode' => $eJournalCode['id'],
				'hash' => $hash,
				'description' => 'Pièce du décor ('.$accountLabel.')',
				'type' => $type,
				'amount' => $amount,
				'thirdParty' => $eThirdParty->empty() ? NULL : $eThirdParty['id'],
			]);

		}

	}

}
?>
