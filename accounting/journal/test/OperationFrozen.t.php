<?php
namespace journal;

/**
 * Une écriture validée est intangible (LPF, art. A47 A-1) : une fois numérotée par le verrouillage, elle ne se
 * modifie ni ne se supprime plus. La même écriture, avant le verrou, accepte les deux : c'est le numéro qui la
 * fige, pas sa nature.
 *
 * L'écriture se numérote par le geste du produit, `OperationLib::lockUntil()`, sur l'exercice 2026 ouvert de F1.
 *
 * Lancement : dev/test package=journal file=OperationFrozen
 */
class OperationFrozenTest extends \account\AccountingTest {

	public function testNumberedEntryIsFrozen(): void {

		$eOperation = $this->getStored($this->createOperation(JournalSetting::HASH_LETTER_WRITE));

		$this->assertEquals([TRUE, TRUE], [$eOperation->acceptUpdate(), $eOperation->acceptDelete()], 'avant le verrou, l\'écriture se modifie et se supprime');

		OperationLib::lockUntil($eOperation);

		// lockUntil() numérote par une écriture de masse : l'élément en mémoire n'a pas le numéro
		$eOperationLocked = $this->getStored($eOperation);

		$this->assertTrue($eOperationLocked['number'] !== NULL, 'le verrou numérote l\'écriture');
		$this->assertEquals([FALSE, FALSE], [$eOperationLocked->acceptUpdate(), $eOperationLocked->acceptDelete()], 'numérotée, elle ne se modifie ni ne se supprime');

		try {
			OperationLib::deleteByHash($eOperationLocked['hash']);
			$this->assertTrue(FALSE, 'la suppression de son groupe est refusée');
		} catch(\NotExpectedAction) {
			$this->assertEquals(1, OperationLib::getByHash($eOperationLocked['hash'])->count(), 'rien n\'a été supprimé');
		}

	}

	/**
	 * L'écriture relue comme la relit la suppression de son groupe, avec les liens que lisent les gardes.
	 */
	private function getStored(Operation $eOperation): Operation {
		return OperationLib::getByHash($eOperation['hash'])->first();
	}

	private function createOperation(string $hashLetter): Operation {

		$eFinancialYear = $this->financialYearByYear('2026');

		return OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => '606',
			'accountLabel' => '60610000',
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => OperationLib::generateHash($hashLetter),
			'description' => 'Écriture figée par le verrou',
			'type' => Operation::DEBIT,
			'amount' => 120.0,
		]);

	}

}
?>
