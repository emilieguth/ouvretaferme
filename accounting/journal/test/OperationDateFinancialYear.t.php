<?php
namespace journal;

/**
 * Une écriture appartient à l'exercice de sa date, dans tous les régimes (`OperationLib::prepareOperations()`).
 * Les bilans, les soldes et le dossier de gestion lisent un exercice par sa colonne `financialYear` : une écriture
 * datée de N-1 et rattachée à N y compterait deux fois, ou nulle part.
 *
 * La F1 porte 2026 et 2027 ouverts : la saisie peut viser l'un ou l'autre, ce qui est le cas où le formulaire
 * rattacherait une date au mauvais. Le régime se pose sur les deux exercices, par une écriture directe : le cas
 * éprouve la saisie, pas les contrôles croisés du changement de régime que `FinancialYearLib::update()` ferait
 * tourner.
 *
 * Lancement : dev/test package=journal file=OperationDateFinancialYear
 */
class OperationDateFinancialYearTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas
		\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

	}

	/**
	 * Une écriture datée de N-1 et postée sur N est refusée, N-1 et N ouverts, dans les quatre régimes. La même
	 * écriture datée de N passe : c'est la date qui est refusée, pas la saisie.
	 */
	public function testRefusesADateOfThePreviousFinancialYear(): void {

		$eFinancialYearPrevious = $this->financialYearByYear('2026');
		$eFinancialYear = $this->financialYearByYear('2027');

		$this->assertTrue($eFinancialYearPrevious->acceptAdd() and $eFinancialYear->acceptAdd(), 'décor : 2026 et 2027 sont ouverts tous les deux');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYearPrevious, $eFinancialYear) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			\financialYear\FinancialYear::model()
				->whereId('IN', [$eFinancialYearPrevious['id'], $eFinancialYear['id']])
				->update([
					'accountingMode' => $accountingMode,
					'accountingType' => match($accountingMode) {
						\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
						\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
					},
				]);

			// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$fw = new \FailWatch();

			$cOperation = $this->prepare($eFinancialYear, $eFinancialYearPrevious['endDate']);

			$this->assertTrue($cOperation->empty(), $label.' : aucune écriture préparée');
			$this->assertEquals('journal\\Operation::date.check', $fw->getLast(), $label.' : le refus porte sur la date');

			$fw = new \FailWatch();

			$cOperation = $this->prepare($eFinancialYear, $eFinancialYear['startDate']);

			$this->assertFalse($fw->ko(), $label.' : datée de son exercice, l\'écriture passe');
			$this->assertEquals([$eFinancialYear['id']], array_unique($cOperation->getColumnCollection('financialYear')->getIds()), $label.' : et reste dans son exercice');

		});

	}

	/**
	 * Les chemins qui écrivent sans passer par la saisie (générateurs, imports, modification d'une écriture)
	 * lèvent sur une date hors de l'exercice au lieu de l'écrire : aucune saisie n'y arrive, son refus
	 * venant avant avec son message.
	 */
	public function testWritingOutsideTheFinancialYearThrows(): void {

		$eFinancialYearPrevious = $this->financialYearByYear('2026');
		$eFinancialYear = $this->financialYearByYear('2027');

		$writes = [
			'create()' => fn() => OperationLib::create($this->operation($eFinancialYear, $eFinancialYearPrevious['endDate'])),
			'createCollection()' => fn() => OperationLib::createCollection(new \Collection([
				$this->operation($eFinancialYear, $eFinancialYear['startDate']),
				$this->operation($eFinancialYear, $eFinancialYearPrevious['endDate']),
			])),
			'update()' => fn() => OperationLib::update(new Operation([
				'id' => 1,
				'financialYear' => $eFinancialYear,
				'date' => $eFinancialYearPrevious['endDate'],
			]), ['date']),
		];

		$count = Operation::model()->whereFinancialYear($eFinancialYear)->count();

		foreach($writes as $label => $write) {
			$this->assertWriteRefused($write, $label.' : une date de l\'exercice précédent s\'écrit sur l\'exercice suivant');
		}

		$this->assertEquals($count, Operation::model()->whereFinancialYear($eFinancialYear)->count(), 'aucune ligne écrite, pas même la première du lot');

		OperationLib::createCollection(new \Collection([$this->operation($eFinancialYear, $eFinancialYear['endDate'])]));

		$this->assertEquals($count + 1, Operation::model()->whereFinancialYear($eFinancialYear)->count(), 'datée de son exercice, l\'écriture s\'écrit');

	}

	private function operation(\financialYear\FinancialYear $eFinancialYear, string $date): Operation {

		$class = '60611';

		// Sans build() : le cas éprouve le filet de l'écriture en base, que la saisie n'atteint pas
		return new Operation([
			'financialYear' => $eFinancialYear,
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD),
			'date' => $date,
			'description' => 'TEST écriture hors de son exercice',
			'amount' => 100,
			'type' => Operation::DEBIT,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'accountNumber' => $class,
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
		]);

	}

	private function prepare(\financialYear\FinancialYear $eFinancialYear, string $date): \Collection {

		$class = '60611';

		return OperationLib::prepareOperations($this->eStructure, [
			'financialYear' => $eFinancialYear['id'],
			'date' => [$date],
			'description' => ['TEST écriture hors de son exercice'],
			'amount' => [100],
			'type' => [Operation::DEBIT],
			'accountLabel' => [\account\AccountLabelLib::pad($class)],
			'accountNumber' => [$class],
			'vatRate' => [0],
		]);

	}

}
?>
