<?php
namespace journal;

/**
 * Le livre journal filtre sur une liste de groupes d'écritures, que l'adresse porte séparés par des virgules
 * (`OperationLib::splitHashes()`) : la saisie d'une facture payée par un associé y renvoie avec son règlement, et
 * un lot de justificatifs avec tous les siens. Un seul groupe garde l'adresse d'avant. Au-delà de `HASH_LIMIT`, la
 * liste est refusée plutôt que tronquée.
 *
 * Lancement : dev/test package=journal file=OperationHashSearch
 */
class OperationHashSearchTest extends \account\AccountingTest {

	const LABEL = '60110000';

	public function testOneHashKeepsItsGroup(): void {

		$eOperationFirst = $this->createLine();
		$this->createLine();

		$this->assertEquals([$eOperationFirst['hash']], $this->getHashesFound($eOperationFirst['hash']), 'un seul groupe : l\'adresse d\'avant montre ce groupe seul');

	}

	public function testListShowsEachGroup(): void {

		$eOperationFirst = $this->createLine();
		$eOperationSecond = $this->createLine();
		$eOperationOther = $this->createLine();

		$found = $this->getHashesFound(OperationLib::joinHashes([$eOperationFirst['hash'], $eOperationSecond['hash']]));

		$this->assertEquals($this->sorted([$eOperationFirst['hash'], $eOperationSecond['hash']]), $found, 'deux groupes : le livre journal montre les deux');
		$this->assertEquals(FALSE, in_array($eOperationOther['hash'], $found, TRUE), 'et rien d\'autre');

	}

	public function testListOverTheLimitIsRefused(): void {

		$hashes = array_map(fn() => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE), range(1, OperationLib::HASH_LIMIT));

		$this->assertEquals(OperationLib::HASH_LIMIT, count(OperationLib::splitHashes(OperationLib::joinHashes($hashes))), 'à la borne, la liste passe entière');

		try {
			OperationLib::splitHashes(OperationLib::joinHashes([...$hashes, OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE)]));
			$refused = FALSE;
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertEquals(TRUE, $refused, 'au-delà, la liste est refusée, jamais tronquée');

	}

	/** Les groupes que le livre journal affiche, par le même chemin que l'écran : `applySearch()`. */
	private function getHashesFound(string $hash): array {

		$search = new \Search([
			'financialYear' => $this->eFinancialYear(),
			'hash' => $hash,
		]);

		return $this->sorted(OperationLib::applySearch($search)
			->select(['hash'])
			->getCollection()
			->getColumn('hash'));

	}

	private function sorted(array $hashes): array {

		$hashes = array_values(array_unique($hashes));
		sort($hashes);

		return $hashes;

	}

	/**
	 * Sans build() ni OperationLib::create() : le test veut un groupe d'une ligne, sans la saisie complète
	 * (contrepartie, TVA, tiers) qu'ils exigent et qui n'éprouve rien ici.
	 */
	private function createLine(): Operation {

		$eFinancialYear = $this->eFinancialYear();

		$eOperation = new Operation([
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => mb_substr(self::LABEL, 0, 3),
			'accountLabel' => self::LABEL,
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD),
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => 'TEST recherche par groupes',
			'type' => Operation::DEBIT,
			'amount' => 10.0,
		]);

		OperationLib::createCollection(new \Collection([$eOperation]));

		return OperationLib::getByHash($eOperation['hash'])->first();

	}

	private function eFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

}
?>
