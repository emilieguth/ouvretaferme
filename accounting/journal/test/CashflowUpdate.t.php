<?php
namespace journal;

/**
 * Régression : en modifiant un groupe d'écritures rattaché à un cashflow, l'écriture de
 * banque (512) ne doit PAS être recréée à 0 €.
 *
 * Cause du bug : createBankOperationFromCashflow calculait le montant via
 * $eCashflow->getReconciliationMissing() sur un objet PÉRIMÉ (chargé par doUpdate AVANT que
 * deleteByHash ne supprime l'ancien groupe). Cet objet voyait encore l'ancienne écriture 512
 * → « reste à allouer » = 0 → 512 recréé à 0. Fix : recharger le cashflow frais via
 * \bank\CashflowLib::getReconciliationMissing($id).
 *
 * Données : l'allocation du décor bancaire (un salaire en 64111 et sa contrepartie 512, sans TVA),
 * posée dans la transaction de la méthode sur l'exercice ouvert de la structure 7. Le test empruntait
 * le mouvement 1496 de la production et son groupe, que tout rechargement de la base déplaçait.
 *
 * Lancement : dev/test package=journal file=CashflowUpdate
 */
class CashflowUpdateTest extends \bank\BankFixtureTest {

	private const AMOUNT = -2048.93;

	/** Étape 1 (bas niveau) : même avec un cashflow périmé, la ligne 512 prend le bon montant. */
	public function testBankLineRecomputedFromFreshCashflow(): void {

		if($this->requireAllocationDecor(self::AMOUNT) === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(self::AMOUNT);
		$hash = $this->getAllocationHash($eCashflow);

		$this->assertTrue($eCashflow->notEmpty(), 'le mouvement alloué du décor existe');

		$expected = round(abs($eCashflow['amount']), 2);

		// L'objet chargé est « périmé » : il voit encore l'ancien 512 → reste à allouer = 0.
		$this->assertEquals(0.0, round($eCashflow->getReconciliationMissing(), 2), 'objet périmé : tout alloué (le piège)');

		// Première chose que fait l'update : supprimer l'ancien groupe (+ détacher le cashflow).
		$newHash = OperationLib::generateHash(JournalSetting::HASH_LETTER_CASHFLOW);
		OperationLib::deleteByHash($hash, $newHash);

		// Régénération du 512 avec l'objet TOUJOURS périmé : le fix recharge frais → bon montant.
		$eOperationDefault = new Operation([
			'financialYear' => $this->getFinancialYear(),
			'paymentMethod' => $this->getMethod(),
			'journalCode' => $this->getJournalCode(self::AMOUNT),
			'hash' => $newHash,
			'thirdParty' => new \thirdParty\ThirdParty(),
		]);

		$eBank = OperationLib::createBankOperationFromCashflow($eCashflow, $eOperationDefault, 'TEST');

		$this->assertTrue($eBank['amount'] > 0, 'le 512 ne doit pas être à 0');
		$this->assertEquals($expected, round($eBank['amount'], 2), 'le 512 = montant du cashflow');

	}

	/** Étape 2 (end-to-end) : via prepareOperations(update), le 512 régénéré garde le bon montant. */
	public function testUpdateKeeps512Amount(): void {

		if($this->requireAllocationDecor(self::AMOUNT) === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(self::AMOUNT);
		$expected = round(abs($eCashflow['amount']), 2);

		// On reconstruit le $_POST du formulaire à partir des lignes NON bancaires du groupe.
		// prepareOperations lit certains champs via POST() (superglobal) → on le peuple aussi.
		$_POST = $this->buildInputFromGroup($eCashflow);

		$cOperation = OperationLib::prepareOperations($this->eStructure, $_POST, 'update', $eCashflow);

		$this->assertTrue($cOperation->count() >= 2, 'le groupe régénéré contient au moins 2 écritures');

		// La ligne banque (512)
		[, $eBank] = $this->splitAllocation($cOperation);

		$this->assertTrue($eBank !== NULL and $eBank->notEmpty(), 'une écriture 512 est générée');
		$this->assertTrue($eBank['amount'] > 0, 'le 512 ne doit pas être à 0');
		$this->assertEquals($expected, round($eBank['amount'], 2), 'le 512 = montant du cashflow');

		// Le groupe est équilibré
		$debit = $cOperation->reduce(fn($e, $c) => $c + ($e['type'] === Operation::DEBIT ? $e['amount'] : 0), 0.0);
		$credit = $cOperation->reduce(fn($e, $c) => $c + ($e['type'] === Operation::CREDIT ? $e['amount'] : 0), 0.0);
		$this->assertTrue(abs(round($debit - $credit, 2)) <= 0.005, 'groupe équilibré (D='.round($debit, 2).' C='.round($credit, 2).')');

	}

	/**
	 * Le panneau d'un groupe rattaché poste les identifiants de ses lignes et recrée la contrepartie de banque :
	 * une survenance distincte de la date reste à tout le groupe, contrepartie comprise.
	 */
	public function testUpdateKeepsADistinctOccurrenceOnTheBankLine(): void {

		if($this->requireAllocationDecor(self::AMOUNT) === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(self::AMOUNT);
		$hash = $this->getAllocationHash($eCashflow);

		// Sans build() : aucun geste ne sépare encore la survenance de la date, le cas pose celle qu'un redatage laisserait
		$occurredAt = $this->getFinancialYear()['startDate'];

		Operation::model()
			->whereHash($hash)
			->update(['occurredAt' => $occurredAt]);

		$_POST = $this->buildInputFromGroup($eCashflow, withIds: TRUE);

		$cOperation = OperationLib::prepareOperations($this->eStructure, $_POST, 'update', $eCashflow);

		$this->assertTrue($cOperation->notEmpty(), 'la correction est enregistrée');

		$cOperationGroup = Operation::model()
			->select(['accountLabel', 'occurredAt'])
			->whereHash($cOperation->first()['hash'])
			->getCollection();

		$this->assertEquals(1, $cOperationGroup->find(fn(Operation $e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS))->count(), 'la contrepartie de banque est recréée');
		$this->assertEquals([$occurredAt], array_values(array_unique($cOperationGroup->getColumn('occurredAt'))), 'tout le groupe garde la survenance, contrepartie de banque comprise');

	}

	/**
	 * Reconstruit le tableau $_POST attendu par prepareOperations depuis les lignes non bancaires du groupe. Avec les
	 * identifiants, comme les poste le panneau, le groupe se réécrit en place ; sans eux, il se reconstruit.
	 */
	private function buildInputFromGroup(\bank\Cashflow $eCashflow, bool $withIds = FALSE): array {

		$hash = $this->getAllocationHash($eCashflow);
		$cOperation = OperationLib::getByHash($hash);

		$input = [
			'financialYear' => $this->getFinancialYear()['id'],
			'hash' => $hash,
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'journalCode' => $this->getJournalCode(self::AMOUNT)['id'],
			'paymentDate' => $cOperation->first()['paymentDate'] ?? $cOperation->first()['date'],
		];

		$index = 0;
		foreach($cOperation as $eOperation) {

			// On saute la ligne banque : elle est régénérée automatiquement.
			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS)) {
				continue;
			}

			if($withIds) {
				$input['id'][$index] = $eOperation['id'];
			}

			$input['accountNumber'][$index] = $eOperation['accountNumber'];
			$input['accountLabel'][$index] = $eOperation['accountLabel'];
			$input['amount'][$index] = (string)$eOperation['amount'];
			$input['type'][$index] = $eOperation['type'];
			$input['date'][$index] = $eOperation['date'];
			$input['description'][$index] = $eOperation['description'];
			$input['document'][$index] = $eOperation['document'];
			$input['vatRate'][$index] = (string)($eOperation['vatRate'] ?? 0);
			$input['vatRule'][$index] = $eOperation['vatRule'] ?? '';
			$input['vatValue'][$index] = '0';
			$input['thirdParty'][$index] = $eOperation['thirdParty']['id'] ?? '';

			$index++;
		}

		return $input;

	}

}
?>
