<?php
namespace financialYear;

/**
 * L'exercice qui suit un livre des recettes ne s'ouvre que sur un bilan d'entrée composé à neuf, en compta
 * complète, au réel comme resté au micro-BA (EntryBalanceLib::isEntryBalance()) : un livre n'a pas de bilan, rien
 * ne se reporte de lui. Hors du dispositif, une société par exemple, il ne s'ouvre pas. Après un exercice tenu
 * selon le plan comptable, l'ouverture reste acceptée, une fois le précédent clos.
 *
 * Deux exercices isolés, 1931 clos puis 1932 ouvert sans date d'ouverture, loin des années du décor F1 ; la
 * transaction du harnais les annule.
 *
 * Lancement : dev/test package=financialYear file=OpeningAfterCashReceipts
 */
class OpeningAfterCashReceiptsTest extends \account\AccountingTest {

	private function createYear(string $year): FinancialYear {

		return FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => $year.'-01-01',
			'endDate' => $year.'-12-31',
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => FinancialYear::CASH,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		], origin: 'onboarding');

	}

	public function testOpenFollowsThePreviousMode(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYearPrevious = $this->createYear('1931');
		$eFinancialYear = $this->createYear('1932');

		$this->assertOpen($eFinancialYearPrevious, $eFinancialYear, ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE], fn(string $accountingMode) => TRUE, 'vers le réel');

	}

	public function testTowardsMicro(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYearPrevious = $this->createYear('1935');
		$eFinancialYear = $this->createYear('1936');

		$this->assertOpen($eFinancialYearPrevious, $eFinancialYear, ['taxSystem' => FinancialYear::MICRO_BA], fn(string $accountingMode) => TRUE, 'vers une compta complète au micro-BA');

	}

	public function testRefusedOutsideEntryBalance(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYearPrevious = $this->createYear('1939');
		$eFinancialYear = $this->createYear('1940');

		$this->assertOpen($eFinancialYearPrevious, $eFinancialYear, [
			'taxSystem' => FinancialYear::MICRO_BA,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
		], fn(string $accountingMode) => ($accountingMode === FinancialYear::ACCOUNTING), 'vers une société au micro-BA');

	}

	/**
	 * Sans build() : le cas veut l'exercice ouvert dans le régime et la forme demandés, ce que l'écran des
	 * paramètres ne change pas une fois l'exercice créé.
	 */
	private function assertOpen(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, array $values, \Closure $expected, string $case): void {

		FinancialYear::model()->update($eFinancialYear, $values);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYearPrevious, $eFinancialYear, $expected, $case) {

			$label = $case.', '.$accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			// Sans build() : le cas veut 1931 clos et tenu dans le mode du parcours, ce que ni la création ni
			// la clôture ne posent sans écrire le reste d'une vraie clôture.
			FinancialYear::model()->update($eFinancialYearPrevious, [
				'accountingMode' => $accountingMode,
				'taxSystem' => match($accountingMode) {
					FinancialYear::CASH_RECEIPTS => FinancialYear::MICRO_BA,
					FinancialYear::ACCOUNTING => FinancialYear::BA_REEL_SIMPLIFIE,
				},
				'status' => FinancialYear::CLOSE,
				'closeDate' => '1932-03-31',
			]);
			FinancialYearLib::deleteCache($this->eStructure);

			$this->assertEquals(
				$expected($accountingMode),
				FinancialYearLib::getById($eFinancialYear['id'])->acceptOpen(),
				$label.'l\'ouverture suit le mode du précédent'
			);

		});

	}

}
?>
