<?php
namespace taxReturn;

/**
 * La dotation au 687 nu que le 5F du 2149 lit à la contrepartie de sa pièce (TaxReturnLib::getExcessChargeBare()) : le
 * dérogatoire quand la pièce crédite le 145, borné à ce crédit, et rien quand elle crédite un 28, amortissement
 * exceptionnel.
 *
 * Décor : l'exercice 2026 de F5 (`FixtureLib`), où chaque cas pose ses pièces dans la transaction d'AccountingTest.
 * Aucune écriture de F5 ne porte le 687 nu, ce que le test prouve avant de poser les siennes.
 *
 * Lancement : dev/test package=taxReturn file=Form2143ExcessCharge
 */
class Form2143ExcessChargeTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testExcessChargeBare(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertEquals(0.0, TaxReturnLib::getExcessChargeBare($eFinancialYear), 'aucune écriture de F5 ne porte le 687 nu');

		$this->createPiece([
			[\journal\Operation::DEBIT, '687', 400.0],
			[\journal\Operation::CREDIT, '145', 400.0],
		]);

		$this->assertEquals(400.0, TaxReturnLib::getExcessChargeBare($eFinancialYear), 'un 687 nu contre le 145 dote le dérogatoire');

		$this->createPiece([
			[\journal\Operation::DEBIT, '687', 250.0],
			[\journal\Operation::CREDIT, '2815', 250.0],
		]);

		$this->assertEquals(400.0, TaxReturnLib::getExcessChargeBare($eFinancialYear), 'un 687 nu contre un 28 est un amortissement exceptionnel, hors du 5F');

		$this->createPiece([
			[\journal\Operation::DEBIT, '687', 300.0],
			[\journal\Operation::CREDIT, '145', 100.0],
			[\journal\Operation::CREDIT, '2815', 200.0],
		]);

		$this->assertEquals(500.0, TaxReturnLib::getExcessChargeBare($eFinancialYear), 'une pièce mêlée ne compte que le crédit du 145');

		$this->createPiece([
			[\journal\Operation::DEBIT, '687', 80.0],
			[\journal\Operation::CREDIT, '145', 80.0],
		], isOpening: TRUE);

		$this->assertEquals(500.0, TaxReturnLib::getExcessChargeBare($eFinancialYear), 'les à-nouveaux restent dehors');

	}

	/** Une extourne passée sur une pièce à part se retranche de la dotation : 100, puis − 40. */
	public function testReversalOnItsOwnPiece(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->createPiece([
			[\journal\Operation::DEBIT, '687', 100.0],
			[\journal\Operation::CREDIT, '145', 100.0],
		]);

		$this->createPiece([
			[\journal\Operation::CREDIT, '687', 40.0],
			[\journal\Operation::DEBIT, '145', 40.0],
		]);

		$this->assertEquals(60.0, TaxReturnLib::getExcessChargeBare($eFinancialYear), 'une extourne au 687 nu contre le 145 se retranche, comme au 6872');

	}

	/** Une extourne plus forte que la dotation rend un net négatif, que le 5F additionne aux nets du 6872. */
	public function testReversalAboveTheCharge(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->createPiece([
			[\journal\Operation::DEBIT, '687', 100.0],
			[\journal\Operation::CREDIT, '145', 100.0],
		]);

		$this->createPiece([
			[\journal\Operation::CREDIT, '687', 150.0],
			[\journal\Operation::DEBIT, '145', 150.0],
		]);

		$this->assertEquals(-50.0, TaxReturnLib::getExcessChargeBare($eFinancialYear), 'le net du 687 nu se rend signé, sans plancher');

	}

	/** Une dotation au 68725 et une extourne au 687 nu contre le 145 dans le même exercice : le 5F lit les deux au net. */
	public function testReversalBesideTheOwnAccount(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->createPiece([
			[\journal\Operation::CREDIT, '687', 40.0],
			[\journal\Operation::DEBIT, '145', 40.0],
		]);

		$amounts = Provision2143Lib::getAmounts([
			'68725000' => ['opening' => 0.0, 'debit' => 100.0, 'credit' => 0.0],
		], TaxReturnLib::getExcessChargeBare($eFinancialYear));

		$this->assertEquals(60, $amounts['movements']['5F'], '100 au 68725, moins l\'extourne de 40 au 687 nu');

	}

	/** Une extourne au 687 nu contre un 28 annule un amortissement exceptionnel : le net du 145 est nul, elle reste dehors. */
	public function testReversalAgainstAmortization(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->createPiece([
			[\journal\Operation::DEBIT, '687', 100.0],
			[\journal\Operation::CREDIT, '145', 100.0],
		]);

		$this->createPiece([
			[\journal\Operation::CREDIT, '687', 30.0],
			[\journal\Operation::DEBIT, '2815', 30.0],
		]);

		$this->createPiece([
			[\journal\Operation::CREDIT, '687', 20.0],
			[\journal\Operation::DEBIT, '2815', 20.0],
			[\journal\Operation::CREDIT, '145', 5.0],
			[\journal\Operation::DEBIT, '512', 5.0],
		]);

		$this->assertEquals(100.0, TaxReturnLib::getExcessChargeBare($eFinancialYear), 'une extourne contre le 2815 reste dehors, même dans une pièce qui crédite le 145');

	}

	/**
	 * Une pièce sur l'exercice 2026 de F5, une ligne par [type, compte, montant], le compte au plan de F5.
	 */
	private function createPiece(array $lines, bool $isOpening = FALSE): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$type, $accountNumber, $amount]) {

			$eOperation = \journal\OperationLib::createFromValues([
				'financialYear' => $this->financialYearByYear('2026')['id'],
				'date' => '2026-12-31',
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'description' => 'Dotation du 5F',
				'type' => $type,
				'amount' => $amount,
			]);

			if($isOpening) {
				// Un décor d'à-nouveau : la saisie n'ouvre pas d'à-nouveau à la main, le test pose la colonne sur sa ligne
				\journal\Operation::model()->update($eOperation, ['isOpening' => TRUE]);
			}

		}

	}

}
?>
