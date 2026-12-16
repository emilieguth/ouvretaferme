<?php
namespace plant;

/**
 * Les chiffres clés de la saison du prévisionnel financier (`ForecastMonthUi::getFigures()`) et le chiffre
 * d'affaires d'une prévision (`Forecast::getSales()`), que `ForecastMonthLib` somme avant l'interface.
 *
 * Rien n'est lu ni écrit en base : les prévisions sont construites à la main.
 *
 * Lancement : dev/test package=plant file=ForecastFigures
 */
class ForecastFiguresTest extends \Test {

	public function testSales(): void {

		$eForecast = new Forecast([
			'privatePrice' => 4.0,
			'privatePart' => 25,
			'proPrice' => 2.0,
			'proPart' => 75,
		]);

		$this->assertEquals(250.0, $eForecast->getSales(100), '100 kg, 25 % à 4 € et 75 % à 2 €');

		$eForecast = new Forecast([
			'privatePrice' => 3.0,
			'privatePart' => 100,
			'proPrice' => NULL,
			'proPart' => 0,
		]);

		$this->assertEquals(300.0, $eForecast->getSales(100), 'sans prix professionnel, tout part aux particuliers');

	}

	public function testFigures(): void {

		$month = ['plants' => [], 'withoutYield' => 0];

		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="utf-8"?>'.new ForecastMonthUi()->getFigures(new \structure\Structure(), 3, 2026, $month, [
			'plannedTotal' => 0.0,
			'forecastTotal' => 1250.0,
			'gap' => NULL,
		]), LIBXML_NOERROR);
		$xpath = new \DOMXPath($document);

		$figures = $xpath->query('//div[@class="util-figure"]');

		$this->assertEquals(3, $figures->length, 'les objectifs de vente, le plan de culture et les espèces');

		$labels = [];
		foreach($xpath->query('//div[@class="util-figure-label util-figure-label-top"]') as $label) {
			$labels[] = trim($label->textContent);
		}
		$this->assertEquals([s("Objectifs de vente"), s("Plan de culture"), s("Espèces")], $labels, 'les espèces après le plan de culture');

		foreach($figures as $figure) {
			$this->assertEquals(1, $xpath->query('div[@class="util-figure-label util-figure-label-top"]', $figure)->length, 'l\'intitulé au-dessus de la valeur');
		}

		$values = [];

		foreach($xpath->query('//div[@class="util-figure-value"]') as $value) {
			$values[] = trim($value->textContent);
		}

		$this->assertEquals(\util\TextUi::money(1250.0, precision: 0), $values[0], 'les objectifs de vente arrondis à l\'euro');
		$this->assertEquals(strip_tags(\util\TextUi::none()), $values[1], 'un total nul rend le tiret');
		$this->assertEquals('3', $values[2], 'les espèces du tableau');
		$this->assertEquals(0, $xpath->query('//div[@class="util-figure-variation"]')->length, 'un plan de culture à zéro n\'a pas d\'écart à des objectifs');

		$figures = new ForecastMonthUi()->getFigures(new \structure\Structure(), 3, 2026, $month, ['plannedTotal' => 900.0, 'forecastTotal' => 1250.0, 'gap' => -28]);
		$this->assertTrue(str_contains($figures, '<div class="util-figure-variation">'.s("{value} % des objectifs", '-28').'</div>'), 'l\'écart aux objectifs sous le total');

		$this->assertFalse(str_contains(new ForecastMonthUi()->getFigures(new \structure\Structure(), 3, 2026, $month, ['plannedTotal' => 100.0, 'forecastTotal' => 0.0, 'gap' => NULL]), 'util-figure-variation'), 'pas d\'écart sans objectif');

	}

	public function testFiguresWithoutAmount(): void {

		$totals = ['plannedTotal' => 0.0, 'forecastTotal' => 0.0, 'gap' => NULL];

		$this->assertEquals('<div id="forecast-month-figures"></div>', new ForecastMonthUi()->getFigures(new \structure\Structure(), 3, 2026, ['plants' => [], 'withoutYield' => 2], $totals), 'ni objectif ni plan de culture, la rangée reste vide, cultures sans rendement comprises');

		$figures = new ForecastMonthUi()->getFigures(new \structure\Structure(), 3, 2026, ['plants' => [], 'withoutYield' => 0], ['plannedTotal' => 0.0, 'forecastTotal' => 80.0, 'gap' => NULL]);
		$this->assertTrue(str_contains($figures, s("Objectifs de vente")), 'un objectif chiffré suffit à montrer la rangée');

	}

}
?>
