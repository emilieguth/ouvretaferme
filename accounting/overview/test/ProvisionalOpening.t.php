<?php
namespace overview;

/**
 * Bilan d'ouverture PROVISOIRE (BalanceSheetLib::getProvisionalOpeningData) : position d'ouverture
 * calculée à partir des écritures quand les à-nouveau ne sont pas générés. Doit égaler le bilan de
 * clôture de l'exercice précédent, et s'équilibrer. Premier exercice (pas de N-1) → bilan vide.
 *
 * Sur F5 : 2027 créé sans à-nouveau, après 2026 ouvert sur l'à-nouveau de 2025, premier exercice,
 * clos avec ses pièces.
 *
 * L'ouverture provisoire est le bilan de N-1 : l'égalité ne garde que le choix de l'exercice reporté,
 * et c'est l'équilibre, sur un bilan non vide, qui contrôle le calcul.
 *
 * Lancement : dev/test package=overview file=ProvisionalOpening
 */
class ProvisionalOpeningTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testProvisionalOpeningEqualsPreviousClosing(): void {

		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		[, $opening] = BalanceSheetLib::getProvisionalOpeningData($eFinancialYear2027);
		[, $closing] = BalanceSheetLib::getData($eFinancialYear2026, new \financialYear\FinancialYear(), isDetailed: FALSE);

		foreach(BalanceSheetLib::getCategories() as $category) {
			$this->assertEquals(
				$this->net($closing, $category),
				$this->net($opening, $category),
				'ouverture provisoire 2027 ['.$category.'] == clôture 2026'
			);
		}

		$actif = round($this->net($opening, 'fixedAssets') + $this->net($opening, 'currentAssets'), 2);
		$passif = round($this->net($opening, 'equity') + $this->net($opening, 'provisions') + $this->net($opening, 'debts'), 2);

		$this->assertTrue($actif > 0.0, 'ouverture provisoire 2027 non vide (actif '.$actif.')');
		$this->assertEquals($actif, $passif, 'ouverture provisoire 2027 équilibrée (actif '.$actif.' == passif '.$passif.')');

	}

	public function testFirstExerciseHasEmptyProvisionalOpening(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		$this->assertTrue(\financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear)->empty(), '2025 est le premier exercice de la structure');

		[$data, $totals] = BalanceSheetLib::getProvisionalOpeningData($eFinancialYear);

		foreach(BalanceSheetLib::getCategories() as $category) {
			$this->assertEquals([], $data[$category], 'ouverture provisoire vide ['.$category.']');
			$this->assertEquals(0.0, $this->net($totals, $category), 'total ouverture provisoire nul ['.$category.']');
		}

	}

	private function net(array $totals, string $category): float {

		return round($totals[$category]['currentNet'], 2);

	}

}
?>
