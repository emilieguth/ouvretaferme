<?php
namespace journal;

/**
 * Les groupes d'écritures déséquilibrés quand un groupe a des lignes dans un journal de bilan.
 *
 * Signalé le 09/11/2026 sur une structure : onze virements entre compte courant et compte sur livret,
 * chacun saisi au 5123 dans l'OD de bilan et au 5121 dans l'OD, étaient annoncés déséquilibrés par
 * le livre journal et retenus par la clôture. Le compte écartait les lignes de bilan une à une, et
 * il ne restait de chaque virement que sa ligne au 5121.
 *
 * Sur F7 : 2026.
 *
 * Lancement : dev/test package=journal file=UnbalancedBilan
 */
class UnbalancedBilanTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	private \financialYear\FinancialYear $eFinancialYear;

	public function setUp(): void {

		parent::setUp();

		$this->eFinancialYear = $this->findFinancialYearByYear('2026');

		$this->assertTrue(JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD_BILAN)['isBilan'], 'précondition : l\'OD de bilan est un journal de bilan');

	}

	public function testBalancedTransferAcrossJournalsIsNotUnbalanced(): void {

		$before = OperationLib::countUnbalanced($this->eFinancialYear);

		$hash = $this->writeGroup([
			['51230000', JournalSetting::JOURNAL_CODE_OD_BILAN, Operation::CREDIT, 600.00],
			['51210000', JournalSetting::JOURNAL_CODE_OD, Operation::DEBIT, 600.00],
		]);

		$this->assertEquals($before, OperationLib::countUnbalanced($this->eFinancialYear), 'un virement équilibré sur deux journaux n\'est pas compté');
		$this->assertFalse($this->listsHash($hash), 'ni listé dans les écritures déséquilibrées');

	}

	public function testUnbalancedGroupAcrossJournalsIsListedWhole(): void {

		$before = OperationLib::countUnbalanced($this->eFinancialYear);

		$hash = $this->writeGroup([
			['51230000', JournalSetting::JOURNAL_CODE_OD_BILAN, Operation::CREDIT, 600.00],
			['51210000', JournalSetting::JOURNAL_CODE_OD, Operation::DEBIT, 500.00],
		]);

		$this->assertEquals($before + 1, OperationLib::countUnbalanced($this->eFinancialYear), 'un groupe vraiment déséquilibré reste compté');

		[$cOperation] = OperationLib::getUnbalanced(new \Search(['financialYear' => $this->eFinancialYear]));

		$this->assertEquals(2, $cOperation->find(fn($eOperation) => $eOperation['hash'] === $hash)->count(), 'ses deux lignes sont listées, celle de bilan comprise');

	}

	/** Un groupe tenu tout entier dans un journal de bilan reste hors du compte, comme avant. */
	public function testGroupEntirelyInBilanIsNotCounted(): void {

		$before = OperationLib::countUnbalanced($this->eFinancialYear);

		$hash = $this->writeGroup([
			['51230000', JournalSetting::JOURNAL_CODE_OD_BILAN, Operation::DEBIT, 1890.01],
			['10120000', JournalSetting::JOURNAL_CODE_OD_BILAN, Operation::CREDIT, 1000.00],
		]);

		$this->assertEquals($before, OperationLib::countUnbalanced($this->eFinancialYear), 'groupe de bilan seul : non compté');
		$this->assertFalse($this->listsHash($hash), 'ni listé');

	}

	private function listsHash(string $hash): bool {

		[$cOperation] = OperationLib::getUnbalanced(new \Search(['financialYear' => $this->eFinancialYear]));

		return $cOperation->contains(fn($eOperation) => $eOperation['hash'] === $hash);

	}

	/**
	 * Sans build() ni la saisie : la saisie refuserait le groupe déséquilibré que deux des cas
	 * éprouvent, et le compte ne lit que les lignes en base.
	 */
	private function writeGroup(array $lines): string {

		$hash = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$accountLabel, $journalCode, $type, $amount]) {

			$eOperation = new Operation([
				'financialYear' => $this->eFinancialYear,
				'journalCode' => JournalCodeLib::askByCode($journalCode),
				'accountNumber' => substr($accountLabel, 0, 4),
				'accountLabel' => $accountLabel,
				'date' => '2026-03-15',
				'description' => 'Virement interne',
				'document' => 'VIR-2026',
				'documentDate' => '2026-03-15',
				'amount' => $amount,
				'type' => $type,
				'hash' => $hash,
				'createdBy' => \user\ConnectionLib::getOnline(),
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			Operation::model()->insert($eOperation);

		}

		return $hash;

	}

}
?>
