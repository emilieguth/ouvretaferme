<?php
namespace financialYear;

/**
 * Ce que le contrôle des archives du rejeu tient pour une donnée bougée depuis l'archive (`RejeuLib::countMovedSince()`),
 * côté comptes : un compte créé après l'archive ne fait bouger un document autre que le plan comptable que si une
 * écriture de l'exercice l'emploie. Une migration qui ajoute un compte vide à chaque plan ne doit pas faire passer
 * une régression pour une donnée bougée.
 *
 * Les comptes et les écritures sont posés dans la transaction du test, sans `build()` : il refuse une écriture dans un
 * exercice clos, et c'est l'exercice clos que le rejeu compare à ses archives. Les dates de création sont écrites en
 * clair autour d'une archive datée de 2090, après tout ce que le décor porte, pour que seul ce que le test pose compte.
 *
 * Lancement : dev/test package=financialYear file=RejeuMovedSince
 */
class RejeuMovedSinceTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const ARCHIVED_AT = '2090-01-01 00:00:00';
	const BEFORE = '2089-06-01 00:00:00';
	const AFTER = '2090-06-01 00:00:00';

	// Une classe qu'aucun plan ne livre, pour qu'aucune écriture du décor ne l'emploie
	const CLASS_NEW = '4679991';

	public function testAccountWithoutOperation(): void {

		if($this->assertDecorPresent($this->findFinancialYearByYear('2025')->notEmpty(), 'un exercice 2025 sur F5') === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2025');

		$this->createAccount($eFinancialYear, self::AFTER);

		$moved = RejeuLib::countMovedSince($eFinancialYear, self::ARCHIVED_AT);

		$this->assertEquals(1, $moved['accounts'], 'le compte créé après l\'archive est compté pour le plan comptable');
		$this->assertEquals(0, $moved['accountsWritten'], 'sans écriture, il ne fait pas bouger les autres documents');

	}

	public function testAccountWithOperation(): void {

		if($this->assertDecorPresent($this->findFinancialYearByYear('2025')->notEmpty(), 'un exercice 2025 sur F5') === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2025');

		$this->createAccount($eFinancialYear, self::AFTER);
		$this->createOperation($eFinancialYear, \account\AccountLabelLib::pad(self::CLASS_NEW));

		$moved = RejeuLib::countMovedSince($eFinancialYear, self::ARCHIVED_AT);

		$this->assertEquals(0, $moved['operations'], 'décor : l\'écriture, antérieure à l\'archive, ne bouge pas elle-même');
		$this->assertEquals(1, $moved['accountsWritten'], 'une écriture de l\'exercice sur le compte créé après l\'archive fait bouger la donnée');

	}

	public function testAccountWithOperationOnSubAccount(): void {

		if($this->assertDecorPresent($this->findFinancialYearByYear('2025')->notEmpty(), 'un exercice 2025 sur F5') === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2025');

		$this->createAccount($eFinancialYear, self::AFTER);
		$this->createOperation($eFinancialYear, self::CLASS_NEW.'5');

		$this->assertEquals(1, RejeuLib::countMovedSince($eFinancialYear, self::ARCHIVED_AT)['accountsWritten'], 'une écriture sur un sous-compte emploie le compte, qui nomme sa ligne');

	}

	public function testAccountCreatedBeforeArchive(): void {

		if($this->assertDecorPresent($this->findFinancialYearByYear('2025')->notEmpty(), 'un exercice 2025 sur F5') === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2025');

		$this->createAccount($eFinancialYear, self::BEFORE);
		$this->createOperation($eFinancialYear, \account\AccountLabelLib::pad(self::CLASS_NEW));

		$moved = RejeuLib::countMovedSince($eFinancialYear, self::ARCHIVED_AT);

		$this->assertEquals(0, $moved['accounts'], 'un compte créé avant l\'archive ne compte pas');
		$this->assertEquals(0, $moved['accountsWritten'], 'même employé par une écriture');

	}

	public function testOperationOfAnotherFinancialYear(): void {

		if($this->assertDecorPresent(
			$this->findFinancialYearByYear('2025')->notEmpty() and $this->findFinancialYearByYear('2026')->notEmpty(),
			'des exercices 2025 et 2026 sur F5'
		) === FALSE) {
			return;
		}

		$eFinancialYear = $this->financialYearByYear('2025');

		$this->createAccount($eFinancialYear, self::AFTER);
		$this->createOperation($this->financialYearByYear('2026'), \account\AccountLabelLib::pad(self::CLASS_NEW));

		$this->assertEquals(0, RejeuLib::countMovedSince($eFinancialYear, self::ARCHIVED_AT)['accountsWritten'], 'une écriture d\'un autre exercice sur le compte ne compte pas');

	}

	// Sans build() : la création d'un compte par le produit le date de l'instant, et le test le place avant ou après l'archive
	private function createAccount(FinancialYear $eFinancialYear, string $createdAt): void {

		$eAccount = new \account\Account([
			'financialYear' => $eFinancialYear,
			'class' => self::CLASS_NEW,
			'description' => 'Compte du test du rejeu',
			'custom' => TRUE,
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			'createdAt' => $createdAt,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		\account\Account::model()->insert($eAccount);

	}

	// Sans build() : il refuse une écriture dans un exercice clos, celui que le rejeu compare à ses archives
	private function createOperation(FinancialYear $eFinancialYear, string $accountLabel): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => self::CLASS_NEW,
			'accountLabel' => $accountLabel,
			'description' => 'Écriture du test du rejeu',
			'type' => \journal\Operation::DEBIT,
			'amount' => 10.00,
			'createdAt' => self::BEFORE,
			'updatedAt' => self::BEFORE,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

}
?>
