<?php
namespace journal;

/**
 * Une borne de montant qui vaut zéro filtre le livre journal comme les autres.
 *
 * La recherche par montant pose amountMin et amountMax à partir du montant et de sa marge
 * (journal/page/operations.p.php). Une recherche de 0,00 € sans marge donne deux bornes à zéro :
 * elles doivent ne garder que les écritures à zéro, et non rendre tout le livre journal.
 *
 * Lancement : dev/test package=journal file=OperationAmountSearch
 */
class OperationAmountSearchTest extends \account\AccountingTest {

	const LABEL = '60110000';

	public function testZeroBoundsExcludeOtherAmounts(): void {

		$eOperation = $this->createLine(100.0);

		$this->assertEquals(FALSE, $this->isFound($eOperation, 0.0, 0.0), 'une recherche de 0,00 € sans marge ne rend pas une écriture de 100,00 €');

	}

	public function testZeroLowerBoundStillApplies(): void {

		$eOperation = $this->createLine(100.0);

		$this->assertEquals(TRUE, $this->isFound($eOperation, 0.0, 200.0), 'la fourchette de 0 à 200 € contient l\'écriture de 100,00 €');
		$this->assertEquals(FALSE, $this->isFound($eOperation, 0.0, 50.0), 'celle de 0 à 50 € ne la contient pas');

	}

	/**
	 * Ce que le livre journal affiche sous ces bornes, interrogé par le même chemin que l'écran :
	 * applySearch(), et non une requête réécrite pour le test.
	 */
	private function isFound(Operation $eOperation, float $amountMin, float $amountMax): bool {

		$search = new \Search([
			'financialYear' => $this->eFinancialYear(),
			'amountMin' => $amountMin,
			'amountMax' => $amountMax,
		]);

		$operationIds = OperationLib::applySearch($search)
			->select(['id'])
			->getCollection()
			->getIds();

		return in_array($eOperation['id'], $operationIds);

	}

	/**
	 * Sans build() ni OperationLib::create() : le test veut une écriture seule, d'un montant choisi,
	 * sans la saisie complète (contrepartie, TVA, tiers) qu'ils exigent et qui n'éprouve rien ici.
	 */
	private function createLine(float $amount): Operation {

		$eFinancialYear = $this->eFinancialYear();

		$eOperation = new Operation([
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => mb_substr(self::LABEL, 0, 3),
			'accountLabel' => self::LABEL,
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD),
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => 'TEST recherche par montant',
			'type' => Operation::DEBIT,
			'amount' => $amount,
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
