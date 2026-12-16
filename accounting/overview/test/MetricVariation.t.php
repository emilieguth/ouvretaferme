<?php
namespace overview;

/**
 * L'écart sous les chiffres clés de la synthèse d'un exercice (`AnalysisUi::getResults()`), écrit par
 * `\main\DesignUi::getFigureVariation()` à partir de ce que rend `AnalysisLib::getMetrics()`.
 *
 * Les attendus sont posés à la main : deux montants qui s'affichent pareil à l'euro s'écrivent « = »,
 * un pourcentage arrondi à zéro « 0 % », l'un et l'autre sans ton, et un indicateur à zéro des deux
 * côtés n'écrit rien. Hors de ces cas, les quatre indicateurs se lisent « plus haut vaut mieux » : une
 * hausse en vert, une baisse en rouge, la référence de l'écart hors de sa teinte.
 *
 * Test de rendu pur : aucune base, les montants sont injectés comme `SigLib::compute()` les produit.
 *
 * Lancement : dev/test package=overview file=MetricVariation
 */
class MetricVariationTest extends \Test {

	private function financialYearComparison(): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			'id' => 11,
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
		]);

	}

	/**
	 * Ce que la tuile doit passer au socle : le test juge le texte et le ton choisis, pas le balisage, qui
	 * appartient à getFigureVariation().
	 */
	private function expected(string $text, string $tone = '', bool $compared = TRUE): string {
		return \main\DesignUi::getFigureVariation($text, $tone, $compared ? s("par rapport à {year}", ['year' => '2025']) : '');
	}

	/** L'écart rendu sous le chiffre d'affaires, ou '' quand la tuile n'en porte pas. */
	private function variation(float $amount, ?float $comparison): string {

		$metrics = AnalysisLib::getMetrics(
			values: [SigLib::CHIFFRE_AFFAIRES => $amount],
			valuesComparison: ($comparison === NULL) ? [] : [SigLib::CHIFFRE_AFFAIRES => $comparison],
			treasury: NULL,
			treasuryComparison: NULL
		);

		$h = new AnalysisUi()->getResults([AnalysisLib::METRIC_TURNOVER => $metrics[AnalysisLib::METRIC_TURNOVER]], $this->financialYearComparison());

		// L'écart ne contient aucun div : le premier qui se ferme après lui est le sien
		return preg_match('#<div class="util-figure-variation.*?</div>#', $h, $match) ? $match[0] : '';

	}

	public function testNothingToCompare(): void {

		$this->assertEquals('', $this->variation(1000.0, NULL), 'sans exercice comparé, rien sous le chiffre');
		$this->assertEquals('', $this->variation(0.0, 0.0), 'à zéro des deux côtés, rien sous le chiffre');
		$this->assertEquals('', $this->variation(0.4, -0.3), 'deux montants qui s\'affichent à 0 €, rien sous le chiffre');

	}

	public function testEqualAmounts(): void {

		$this->assertEquals($this->expected('='), $this->variation(10000.0, 10000.0), 'deux montants égaux');
		$this->assertEquals($this->expected('='), $this->variation(100.4, 99.6), '100 € des deux côtés à l\'affichage, et non « +1 % » en vert');
		$this->assertEquals($this->expected('='), $this->variation(-2500.2, -2499.8), 'deux pertes égales à l\'euro');

	}

	public function testPercentRoundedToZero(): void {

		$this->assertEquals($this->expected('0 %'), $this->variation(10001.0, 10000.0), 'un euro de plus sur 10 000, 0 % sans ton');
		$this->assertEquals($this->expected('0 %'), $this->variation(9999.0, 10000.0), 'un euro de moins sur 10 000, 0 % sans ton ni « -0 »');

	}

	public function testRiseAndFall(): void {

		$this->assertEquals($this->expected('+12 %', 'good'), $this->variation(11200.0, 10000.0), 'une hausse en vert, la référence hors de la teinte');
		$this->assertEquals($this->expected('-7 %', 'bad'), $this->variation(9300.0, 10000.0), 'une baisse en rouge, la référence hors de la teinte');

	}

	public function testNotComparable(): void {

		$this->assertEquals($this->expected('Non comparable à 2025', compared: FALSE), $this->variation(500.0, 0.0), 'une base nulle');
		$this->assertEquals($this->expected('Non comparable à 2025', compared: FALSE), $this->variation(-500.0, 1000.0), 'un changement de signe');
		$this->assertEquals($this->expected('Non comparable à 2025', compared: FALSE), $this->variation(20000.0, 1000.0), 'un écart au-delà de 999 %');

	}

	/** Sans trésorerie tenue (livre des recettes), les trois autres indicateurs portent chacun leur écart. */
	public function testWithoutTreasury(): void {

		$metrics = AnalysisLib::getMetrics(
			values: [SigLib::CHIFFRE_AFFAIRES => 11200.0, SigLib::EBE => 0.0, SigLib::RESULTAT_NET => 5000.0],
			valuesComparison: [SigLib::CHIFFRE_AFFAIRES => 10000.0, SigLib::EBE => 0.0, SigLib::RESULTAT_NET => 5000.0],
			treasury: NULL,
			treasuryComparison: NULL
		);

		$h = new AnalysisUi()->getResults($metrics, $this->financialYearComparison());

		$this->assertEquals([AnalysisLib::METRIC_TURNOVER, AnalysisLib::METRIC_EBE, AnalysisLib::METRIC_RESULT], array_keys($metrics), 'trois indicateurs, sans la trésorerie');
		$this->assertTrue(str_contains($h, $this->expected('+12 %', 'good')), 'le chiffre d\'affaires en hausse');
		$this->assertTrue(str_contains($h, $this->expected('=')), 'le résultat égal');
		$this->assertEquals(2, preg_match_all('#<div class="util-figure-variation#', $h), 'l\'EBE à zéro des deux côtés n\'écrit rien');

	}

}
