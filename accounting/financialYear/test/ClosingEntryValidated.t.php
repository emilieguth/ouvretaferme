<?php
namespace financialYear;

/**
 * Une écriture de clôture validée tient sa place dans la séquence continue des numéros que le FEC exige (LPF,
 * art. A47 A-1), comme toute écriture numérotée : réécrire le point qui l'a passée la supprimerait, et laisserait
 * un trou dans la séquence. La réécriture est donc refusée, et la correction passe par une écriture nouvelle.
 *
 * L'écriture se numérote par le geste du produit, `OperationLib::lockUntil()`, sur l'exercice 2026 ouvert de F1.
 *
 * Lancement : dev/test package=financialYear file=ClosingEntryValidated
 */
class ClosingEntryValidatedTest extends \account\AccountingTest {

	public function testNumberedClosingEntryIsNotDeleted(): void {

		$eOperation = $this->getStored($this->createOperation(\journal\JournalSetting::HASH_LETTER_RECONCILIATION));

		\journal\OperationLib::lockUntil($eOperation);

		$this->assertTrue($this->getStored($eOperation)['number'] !== NULL, 'le verrou numérote l\'écriture de clôture');

		$this->assertWriteRefused(fn() => \journal\OperationLib::deleteClosingEntry($eOperation['hash']), 'la suppression d\'une écriture de clôture numérotée est refusée');

		$this->assertEquals(1, \journal\OperationLib::getByHash($eOperation['hash'])->count(), 'une écriture de clôture numérotée n\'est pas supprimée');

	}

	public function testUnnumberedClosingEntryIsDeleted(): void {

		$eOperation = $this->createOperation(\journal\JournalSetting::HASH_LETTER_RECONCILIATION);

		\journal\OperationLib::deleteClosingEntry($eOperation['hash']);

		$this->assertEquals(0, \journal\OperationLib::getByHash($eOperation['hash'])->count(), 'avant le verrou, l\'écriture de clôture se remplace');

	}

	public function testIsValidated(): void {

		$eOperation = $this->getStored($this->createOperation(\journal\JournalSetting::HASH_LETTER_RECONCILIATION));

		$this->assertEquals(
			[FALSE, FALSE, FALSE],
			[\journal\OperationLib::isValidated([]), \journal\OperationLib::isValidated([NULL]), \journal\OperationLib::isValidated([$eOperation['hash']])],
			'ni une liste vide, ni un point sans écriture, ni une écriture non numérotée ne sont validés'
		);

		\journal\OperationLib::lockUntil($eOperation);

		$this->assertEquals(
			[TRUE, TRUE],
			[\journal\OperationLib::isValidated([$eOperation['hash']]), \journal\OperationLib::isValidated([NULL, $eOperation['hash']])],
			'numérotée, l\'écriture est validée, seule ou parmi d\'autres hash'
		);

	}

	/**
	 * Le chemin du produit : le point réécrit son groupe à chaque enregistrement, et c'est là que la suppression
	 * avait lieu.
	 */
	public function testAValidatedPointIsNotRewritten(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eReconciliation = $this->writeSocial($eFinancialYear, \account\AccountSetting::MSA_CLASS, \account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS);
		$hash = $eReconciliation['hash'];

		\journal\OperationLib::lockUntil(\journal\OperationLib::getByHash($hash)->first());

		$this->assertWriteRefused(fn() => $this->writeSocial($eFinancialYear, \account\AccountSetting::MSA_CLASS, \account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS), 'la réécriture d\'un point validé est refusée');

		$this->assertEquals(
			[2, $hash],
			[\journal\OperationLib::getByHash($hash)->count(), $this->getHolder($eFinancialYear, ReconciliationLib::CHECK_SOCIAL, \account\AccountSetting::MSA_CLASS)['hash']],
			'le groupe validé reste entier, et le point le désigne toujours'
		);

	}

	/**
	 * La garde porte sur le groupe que le geste remplace, pas sur le point : un autre compte du même point, qui
	 * n'a encore rien passé, s'écrit après le verrou.
	 */
	public function testAnotherAccountOfThePointStillWrites(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eReconciliation = $this->writeSocial($eFinancialYear, \account\AccountSetting::MSA_CLASS, \account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS);

		\journal\OperationLib::lockUntil(\journal\OperationLib::getByHash($eReconciliation['hash'])->first());

		$eReconciliationOther = $this->writeSocial($eFinancialYear, \account\AccountSetting::EMPLOYEE_OTHER_SOCIAL_CLASS, \account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS);

		$this->assertEquals(2, \journal\OperationLib::getByHash($eReconciliationOther['hash'])->count(), 'l\'autre compte du point passe son écriture');

	}

	/**
	 * La part privée passe toutes ses charges d'un geste, toutes datées de la clôture : le verrou les numérote donc
	 * ensemble, et le geste entier est refusé sans qu'aucun groupe ne bouge.
	 */
	public function testAValidatedPrivateShareIsNotRewritten(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$groups = [
			'60610000' => $this->getLines('60610000', '10800000', 30.0),
			'60620000' => $this->getLines('60620000', '10800000', 40.0),
		];

		ClosingPrivateShareLib::writeEntry($eFinancialYear, $this->getPrivateShareHolders($eFinancialYear), $groups, 'Part privée');

		$cReconciliation = $this->getPrivateShareHolders($eFinancialYear);
		$hashes = $cReconciliation->getColumn('hash');

		\journal\OperationLib::lockUntil(\journal\OperationLib::getByHash(end($hashes))->first());

		$this->assertWriteRefused(fn() => ClosingPrivateShareLib::writeEntry($eFinancialYear, $cReconciliation, $groups, 'Part privée'), 'la réécriture d\'une part privée validée est refusée');

		$this->assertEquals(
			[2, 2],
			array_map(fn($hash) => \journal\OperationLib::getByHash($hash)->count(), array_values($hashes)),
			'les deux groupes restent entiers'
		);

	}

	private function writeSocial(FinancialYear $eFinancialYear, string $class, string $chargeClass): Reconciliation {

		$accountLabel = \account\AccountLabelLib::pad($class);

		ReconciliationLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_SOCIAL, $accountLabel),
			$this->getLines(\account\AccountLabelLib::pad($chargeClass), $accountLabel, 50.0),
			'Régularisation sociale'
		);

		return $this->getHolder($eFinancialYear, ReconciliationLib::CHECK_SOCIAL, $class);

	}

	private function getHolder(FinancialYear $eFinancialYear, string $checkKey, string $class): Reconciliation {

		return Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereCheckKey($checkKey)
			->whereAccountLabel(\account\AccountLabelLib::pad($class))
			->get();

	}

	private function getPrivateShareHolders(FinancialYear $eFinancialYear): \Collection {

		return Reconciliation::model()
			->select(Reconciliation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereCheckKey(ReconciliationLib::CHECK_PRIVATE_SHARE)
			->getCollection(index: 'accountLabel');

	}

	/**
	 * Un groupe équilibré, débit puis crédit, tel que ReconciliationLib::getOperations() le lit.
	 */
	private function getLines(string $debitLabel, string $creditLabel, float $amount): array {

		$lines = [];

		foreach([$debitLabel => \journal\Operation::DEBIT, $creditLabel => \journal\Operation::CREDIT] as $accountLabel => $type) {

			$lines[] = [
				'eAccount' => \account\AccountLib::askByClass(mb_substr($accountLabel, 0, 3)),
				'accountLabel' => $accountLabel,
				'eThirdParty' => new \thirdParty\ThirdParty(),
				'description' => NULL,
				'document' => NULL,
				'type' => $type,
				'amount' => $amount,
			];

		}

		return $lines;

	}

	/**
	 * L'écriture relue comme la relit la suppression de son groupe.
	 */
	private function getStored(\journal\Operation $eOperation): \journal\Operation {
		return \journal\OperationLib::getByHash($eOperation['hash'])->first();
	}

	private function createOperation(string $hashLetter): \journal\Operation {

		$eFinancialYear = $this->financialYearByYear('2026');

		return \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['endDate'],
			'accountNumber' => '606',
			'accountLabel' => '60610000',
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash($hashLetter),
			'description' => 'Écriture de clôture',
			'type' => \journal\Operation::DEBIT,
			'amount' => 120.0,
		]);

	}

}
?>
