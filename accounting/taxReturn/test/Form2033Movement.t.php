<?php
namespace taxReturn;

/**
 * Ce que le 2033-C lit dans les écritures au-delà des soldes : les dotations et les virements des comptes 28 du cadre II
 * (TaxReturnLib::getAmortizationMovements(), case 572), et le coût des immobilisations acquises (TaxReturnLib::getAcquired(),
 * case 182).
 *
 * Décor : l'exercice 2026 de F5 (`FixtureLib`), où chaque cas pose ses pièces dans la transaction d'AccountingTest. Les
 * comptes 28 sont des sous-comptes qu'aucune écriture de F5 ne porte, ce que le test prouve avant de poser ses pièces ;
 * 182 additionne toutes les immobilisations de l'exercice, et se juge donc par différence.
 *
 * Lancement : dev/test package=taxReturn file=Form2033Movement
 */
class Form2033MovementTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const DOTATION = '28154100';
	const DOTATION_OUTSIDE = '28183100';
	const TRANSFER = '28135100';

	/** Une dotation au 68 entre en 572, un crédit 28 sans 68 n'y entre pas, et un virement de 28 à 28 se lit à part. */
	public function testAmortizationMovements(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertEquals(['dotations' => [], 'transfers' => []], $this->getOwnMovements($eFinancialYear), 'aucune écriture de F5 ne porte les sous-comptes du décor');

		$this->createPiece([
			[\journal\Operation::DEBIT, '68112', 1000.0],
			[\journal\Operation::CREDIT, '28154', 1000.0, self::DOTATION],
		]);

		$this->createPiece([
			[\journal\Operation::DEBIT, '671', 200.0],
			[\journal\Operation::CREDIT, '2818', 200.0, self::DOTATION_OUTSIDE],
		]);

		$this->createPiece([
			[\journal\Operation::DEBIT, '2813', 300.0, self::TRANSFER],
			[\journal\Operation::CREDIT, '28154', 300.0, self::DOTATION],
		]);

		$this->assertEquals([
			'dotations' => [self::DOTATION => 1000.0],
			'transfers' => [self::TRANSFER => 300.0],
		], $this->getOwnMovements($eFinancialYear), 'la dotation seule en 572, le crédit sans 68 nulle part, le virement par son débit');

	}

	/** Un achat entre en 182, un virement de poste à poste, un prêt et un dépôt n'y entrent pas, une ligne sans pièce y entre. */
	public function testAcquired(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$before = TaxReturnLib::getAcquired($eFinancialYear);

		$this->createPiece([
			[\journal\Operation::DEBIT, '2154', 5000.0],
			[\journal\Operation::CREDIT, '404', 5000.0],
		]);

		$this->assertEquals(5000.0, round(TaxReturnLib::getAcquired($eFinancialYear) - $before, 2), 'un achat de matériel');

		$this->createPiece([
			[\journal\Operation::DEBIT, '2154', 2000.0],
			[\journal\Operation::CREDIT, '231', 2000.0],
		]);

		$this->createPiece([
			[\journal\Operation::DEBIT, '274', 700.0],
			[\journal\Operation::CREDIT, '512', 700.0],
		]);

		$this->createPiece([
			[\journal\Operation::DEBIT, '2751', 100.0],
			[\journal\Operation::CREDIT, '512', 100.0],
		]);

		$this->assertEquals(5000.0, round(TaxReturnLib::getAcquired($eFinancialYear) - $before, 2), 'ni l\'immobilisation en cours passée à son compte, ni le prêt, ni le dépôt');

		$this->createPiece([
			[\journal\Operation::DEBIT, '2182', 400.0],
		], hasHash: FALSE);

		$this->assertEquals(5400.0, round(TaxReturnLib::getAcquired($eFinancialYear) - $before, 2), 'une ligne sans pièce ne se prouve pas virement, et compte');

	}

	/**
	 * Une pièce sur l'exercice 2026 de F5, une ligne par [type, compte, montant, sous-compte] : le compte doit exister au
	 * plan de F5, le sous-compte, facultatif, le prolonge. Sans hash, la ligne n'appartient à aucune pièce.
	 *
	 * @return \journal\Operation[]
	 */
	private function createPiece(array $lines, bool $hasHash = TRUE): array {

		$hash = $hasHash ? \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE) : NULL;

		$operations = [];

		foreach($lines as $line) {

			[$type, $accountNumber, $amount] = $line;

			$operations[] = \journal\OperationLib::createFromValues([
				'financialYear' => $this->financialYearByYear('2026')['id'],
				'date' => '2026-12-31',
				'accountNumber' => $accountNumber,
				'accountLabel' => $line[3] ?? \account\AccountLabelLib::pad($accountNumber),
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'description' => 'Mouvement du 2033-C',
				'type' => $type,
				'amount' => $amount,
			]);

		}

		return $operations;

	}

	/** Les mouvements des seuls sous-comptes du décor, les autres comptes 28 de F5 n'étant pas les siens. */
	private function getOwnMovements(\financialYear\FinancialYear $eFinancialYear): array {

		$accounts = array_flip([self::DOTATION, self::DOTATION_OUTSIDE, self::TRANSFER]);

		return array_map(fn(array $movements) => array_intersect_key($movements, $accounts), TaxReturnLib::getAmortizationMovements($eFinancialYear));

	}

}
?>
