<?php
namespace journal;

/**
 * Une modification en masse du journal refuse un journal vide.
 *
 * Quand les écritures cochées n'ont pas toutes le même journal, le panneau s'ouvre sans valeur commune,
 * et le menu proposait « < Choisir > ». Enregistrer sans choisir postait un journal vide, que build()
 * accepte parce que la colonne est nullable : le groupe entier perdait son journal, puis la trace de
 * sécurité levait sur le journal vide, sans identifiant.
 *
 * Lancement : dev/test package=journal file=BatchJournalCode
 */
class BatchJournalCodeTest extends \account\AccountingTest {

	public function testAnEmptyJournalIsRefused(): void {

		$cOperation = $this->createGroup();
		$eJournalCode = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD);

		$refused = FALSE;

		try {
			OperationLib::updateByHash($cOperation, ['journalCode'], ['journalCode' => '']);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'un journal vide est refusé');

		foreach(OperationLib::getByHash($cOperation->first()['hash']) as $eOperation) {
			$this->assertTrue($eOperation['journalCode']->is($eJournalCode), 'l\'écriture #'.$eOperation['id'].' garde son journal');
		}

	}

	/** Le témoin : un journal choisi s'écrit sur tout le groupe. */
	public function testAChosenJournalIsWritten(): void {

		$cOperation = $this->createGroup();
		$eJournalCode = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_BUY);

		OperationLib::updateByHash($cOperation, ['journalCode'], ['journalCode' => $eJournalCode['id']]);

		foreach(OperationLib::getByHash($cOperation->first()['hash']) as $eOperation) {
			$this->assertTrue($eOperation['journalCode']->is($eJournalCode), 'l\'écriture #'.$eOperation['id'].' passe au journal choisi');
		}

	}

	/** Un groupe de deux écritures au journal des opérations diverses. */
	private function createGroup(): \Collection {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		$hash = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);
		$eAccount = \account\AccountLib::askByClass('601', $eFinancialYear);

		foreach([Operation::DEBIT, Operation::CREDIT] as $type) {

			OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad($eAccount['class']),
				'date' => $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'TEST journal en masse',
				'document' => NULL,
				'documentDate' => NULL,
				'amount' => 100.00,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

		$cOperation = OperationLib::getByHash($hash);

		$this->assertEquals(2, $cOperation->count(), 'le groupe posé compte 2 écritures');

		return $cOperation;

	}

}
?>
