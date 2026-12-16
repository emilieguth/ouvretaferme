<?php
namespace financialYear;

/**
 * Clore un exercice sans aucune écriture produit son archive. `SigLib::compute()` et
 * `IncomeStatementLib::getResultOperationsByFinancialYear()` signalent un exercice vide par un
 * tableau vide, que la génération de l'archive lisait comme un exercice renseigné : environ 150
 * notices, puis un TypeError dans `generateIncomeStatement()`, après que la clôture avait déjà
 * été validée. L'exercice ressortait clos sans archive. Cas vu le 2026-09-29 par le chantier tech,
 * sur un décor dont l'exercice 2024 est vide.
 *
 * L'exercice vide est construit dans la transaction : les écritures de l'exercice de référence
 * sont retirées par le modèle, `OperationLib::delete()` refusant de toucher une écriture validée
 * alors que le test ne veut qu'un exercice sans écriture, annulé à la fin.
 *
 * Lancement : dev/test package=financialYear file=ArchiveEmptyYear
 */
class ArchiveEmptyYearTest extends \account\AccountingTest {

	public function testEmptyYearIsArchived(): void {

		$eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->delete();

		\journal\Operation::model()
			->where('date BETWEEN '.\journal\Operation::model()->format($eFinancialYear['startDate']).' AND '.\journal\Operation::model()->format($eFinancialYear['endDate']))
			->delete();

		$this->assertEquals([], \overview\SigLib::compute($eFinancialYear));

		// Archive::model()->insert() plutôt que ArchiveLib::create() : le test ne génère que les deux
		// documents en cause, un par un, pour que l'échec nomme celui qui lève.
		$eArchive = new Archive([
			'reason' => Archive::CLOSING,
			'financialYear' => $eFinancialYear,
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		Archive::model()->insert($eArchive);

		foreach([ArchiveSetting::SIG, ArchiveSetting::INCOME_STATEMENT] as $type) {

			$eArchiveDocument = new ArchiveDocument([
				'type' => $type,
				'archive' => $eArchive,
			]);

			ArchiveDocumentLib::create($eArchiveDocument);

			$this->assertTrue($eArchiveDocument['csv'] !== '', $type);

			$csv[$type] = $eArchiveDocument['csv'];

		}

		// Chaque solde intermédiaire sort à zéro, et non en cellule vide.
		$amounts = array_map(fn(string $line) => str_getcsv($line, ';', '"', '')[1], array_slice(explode("\n", $csv[ArchiveSetting::SIG]), 1));
		$this->assertEquals(array_fill(0, count(\overview\SigLib::ACCOUNTS_ORDER), '0'), $amounts);

		$lines = explode("\n", $csv[ArchiveSetting::INCOME_STATEMENT]);
		$this->assertEquals(4, count($lines), 'compte de résultat : en-tête et trois sous-totaux');

	}

	/**
	 * L'exercice qui suit un exercice vide s'ouvre sans rien à reporter. `OpeningLib::open()` sortait
	 * alors avant de noter l'à-nouveau, et `acceptCloseView()`, qui l'exige dès qu'un exercice précède,
	 * fermait pour de bon l'écran de clôture du nouvel exercice. Remonté le 2026-09-29 par le chantier
	 * tech, à la suite du cas ci-dessus.
	 *
	 * Deux exercices de 1931 et 1932, loin de ceux de la structure 7, pour qu'aucune écriture ne s'y
	 * trouve.
	 */
	public function testEmptyOpeningSetsOpeningBalance(): void {

		$cFinancialYear = new \Collection();

		foreach([1931, 1932] as $year) {

			$cFinancialYear[$year] = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => FinancialYear::ACCOUNTING,
				'accountingType' => FinancialYear::ACCRUAL,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
			], origin: 'onboarding');

		}

		OpeningLib::open($cFinancialYear[1931], $cFinancialYear[1932], []);

		$this->assertEquals(0, \journal\Operation::model()->whereFinancialYear($cFinancialYear[1932])->count(), 'rien à reporter');

		$eFinancialYear = FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereId($cFinancialYear[1932]['id'])
			->get();

		$this->assertTrue($eFinancialYear['hasOpeningBalance'], 'l\'à-nouveau vide est noté');
		$this->assertTrue($eFinancialYear->acceptCloseView(), 'l\'écran de clôture reste ouvert');

	}

}
?>
