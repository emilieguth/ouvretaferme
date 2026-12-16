<?php
namespace financialYear;

/**
 * L'affectation du résultat quand il n'y a rien à affecter (chantier ds-compta, lot 10) : la zone ne
 * propose aucune répartition. Un résultat à affecter ouvre sur ses règles, un résultat jamais porté au
 * compte de résultat ne propose lui non plus rien à répartir.
 *
 * Lancement : dev/test package=financialYear file=ResultAllocationEmpty
 */
class ResultAllocationEmptyTest extends \account\AccountingTest {

	public function testNothingToAllocateIsAnEmptyBlock(): void {

		$eStructure = \structure\Structure::getConnected();

		$h = new ResultAllocationUi()->index($eStructure, new FinancialYear(['id' => 1]), new FinancialYear(), 0.0, new \Collection(), 0.0, [], [], FALSE);

		$this->assertFalse(str_contains($h, 'id="account-allocation-counter"'), 'pas d\'exercice précédent : rien à répartir');

		[, $eFinancialYearPrevious] = $this->getFinancialYears();

		$h = new ResultAllocationUi()->index($eStructure, new FinancialYear(['id' => 2]), $eFinancialYearPrevious, 0.0, new \Collection(), 0.0, [], [], TRUE);

		$this->assertFalse(str_contains($h, 'id="account-allocation-counter"'), 'résultat nul : rien à répartir');

	}

	/**
	 * Aucune structure de dev ne montre un résultat à affecter ni un résultat jamais porté au compte de
	 * résultat : les deux états se rendent ici, à partir d'exercices construits en mémoire.
	 */
	public function testResultToAllocateOpensOnRules(): void {

		$eStructure = \structure\Structure::getConnected();
		[$eFinancialYear, $eFinancialYearPrevious] = $this->getFinancialYears();

		$h = new ResultAllocationUi()->index($eStructure, $eFinancialYear, $eFinancialYearPrevious, 1250.0, new \Collection(), 1250.0, ['120' => 1250.0], [], TRUE, 0);

		$this->assertDiffer($h, new ResultAllocationUi()->index($eStructure, $eFinancialYear, $eFinancialYearPrevious, 1250.0, new \Collection(), 1250.0, ['120' => 1250.0], [], TRUE, 2), 'après deux clôtures, plus de règles');

	}

	/**
	 * Un premier exercice dont l'ouverture a porté un résultat au compte 12 ouvre sur la répartition.
	 */
	public function testFirstFinancialYearOpensOnTheAllocation(): void {

		$eStructure = \structure\Structure::getConnected();
		[$eFinancialYear] = $this->getFinancialYears();

		foreach([1250.0, -800.0] as $result) {

			$h = new ResultAllocationUi()->index($eStructure, $eFinancialYear, new FinancialYear(), (float)$result, new \Collection(), abs((float)$result), ['120' => (float)$result], [], TRUE, 0);

			$this->assertTrue(str_contains($h, 'id="account-allocation-counter"'), $result.' : le compteur de ce qui reste à répartir');

		}

		$this->assertEquals(s("Affectation du résultat"), new ResultAllocationUi()->panel($eStructure, $eFinancialYear, new FinancialYear(), 1250.0, new \Collection(), 1250.0, ['120' => 1250.0], [], TRUE)->title, 'le titre du panneau sans année');

	}

	public function testResultNeverCarriedIsAnEmptyBlock(): void {

		$eStructure = \structure\Structure::getConnected();
		[$eFinancialYear, $eFinancialYearPrevious] = $this->getFinancialYears();

		$h = new ResultAllocationUi()->index($eStructure, $eFinancialYear, $eFinancialYearPrevious, 1250.0, new \Collection(), 1250.0, ['120' => 1250.0], [], FALSE);

		$this->assertFalse(str_contains($h, 'id="account-allocation-counter"'), 'résultat jamais porté : rien à répartir');
		$this->assertTrue(str_contains($h, '/grand-livre"'), 'avec le lien vers le grand livre');

	}

	/**
	 * Le rappel de la synthèse est le bouton qui ouvre l'écran d'affectation. Sur un premier exercice
	 * dont le bilan d'ouverture a crédité le compte 12, il n'a pas à mener à « Rien à affecter ».
	 */
	public function testReminderHiddenWithoutResultToAllocate(): void {

		$eStructure = \structure\Structure::getConnected();
		[$eFinancialYear] = $this->getFinancialYears();

		$eFinancialYear['unallocatedResult'] = ['120' => ['accountLabel' => '120', 'total' => 1250.0]];
		$eFinancialYear['isResultAllocationLate'] = FALSE;

		$eFinancialYear['hasAllocationResult'] = FALSE;
		$h = new FinancialYearUi()->getResultAllocationReminder($eStructure, $eFinancialYear);

		$this->assertEquals('', $h, 'compte 12 crédité sans résultat de l\'exercice précédent : pas de rappel ni de bouton');

		$eFinancialYear['hasAllocationResult'] = TRUE;
		$h = new FinancialYearUi()->getResultAllocationReminder($eStructure, $eFinancialYear);

		$this->assertTrue(str_contains($h, '/financialYear/allocation'), 'résultat à affecter : le bouton mène à l\'écran d\'affectation');

	}

	/**
	 * Exercices en mémoire, sans écriture en base : seuls les champs que l'écran lit sont posés, et la
	 * catégorie juridique d'entreprise individuelle épargne au rendu la décision d'assemblée.
	 */
	private function getFinancialYears(): array {

		$eFinancialYear = new FinancialYear([
			'id' => 2,
			'status' => FinancialYear::OPEN,
			'startDate' => '2026-01-01',
			'endDate' => '2026-12-31',
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

		$eFinancialYearPrevious = new FinancialYear([
			'id' => 1,
			'status' => FinancialYear::CLOSE,
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

		return [$eFinancialYear, $eFinancialYearPrevious];

	}

}
?>
