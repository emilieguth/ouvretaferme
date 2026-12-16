<?php
namespace selling;

/**
 * Lot P1 du chantier panier : le pied de la fiche d'un produit trace cinq années, qui finissent à l'année en cours,
 * ou à la dernière vendue quand elle sort de ces cinq années, d'un côté ou de l'autre. Sans borne, une vente livrée
 * en l'an 5 traçait une barre par année jusqu'à aujourd'hui.
 *
 * Lot P1-client : le même pied résume les ventes d'un client sur sa fiche, sans part des ventes, chaque barre menant à
 * l'analyse du client sur son année (AnalyzeUi::getRecordFoot()). Les années sont construites en mémoire.
 *
 * Lancement : dev/test package=selling file=ProductRecordFoot
 */
class ProductRecordFootTest extends \Test {

	public function testCurrentYearSold(): void {
		$this->assertEquals([2022, 2023, 2024, 2025, 2026], AnalyzeUi::getRecordFootYears(2026, 2026), 'les cinq années jusqu\'à l\'année en cours');
	}

	public function testLastSoldWithinFiveYears(): void {
		$this->assertEquals([2022, 2023, 2024, 2025, 2026], AnalyzeUi::getRecordFootYears(2023, 2026), 'une dernière vente dans les cinq années ne déplace pas la fenêtre');
		$this->assertEquals([2022, 2023, 2024, 2025, 2026], AnalyzeUi::getRecordFootYears(2022, 2026), 'ni à la borne');
	}

	public function testLastSoldLongAgo(): void {
		$this->assertEquals([2017, 2018, 2019, 2020, 2021], AnalyzeUi::getRecordFootYears(2021, 2026), 'un produit qui ne se vend plus finit à sa dernière année vendue');
		$this->assertEquals([1, 2, 3, 4, 5], AnalyzeUi::getRecordFootYears(5, 2026), 'une vente en l\'an 5 ne trace que cinq barres');
	}

	public function testSoldNextYear(): void {
		$this->assertEquals([2023, 2024, 2025, 2026, 2027], AnalyzeUi::getRecordFootYears(2027, 2026), 'une vente livrée l\'an prochain finit la fenêtre');
	}

	public function testCustomerFoot(): void {

		$current = \Clock::year();

		$cSaleTurnover = new \Collection([
			new Sale(['year' => $current, 'turnover' => 300.0]),
			new Sale(['year' => $current - 1, 'turnover' => 600.0]),
			new Sale(['year' => $current - 3, 'turnover' => 150.0]),
		]);

		$h = AnalyzeUi::getRecordFoot($cSaleTurnover, fn(int $year) => '/selling/customer:analyze?id=5&year='.$year, share: FALSE);

		$this->assertTrue(str_contains($h, s("Ventes en {year}", ['year' => $current])), 'l\'année en cours en avant');
		$this->assertFalse(str_contains($h, s("{value} des ventes", '')), 'un client n\'a pas de part des ventes');
		$this->assertEquals(3, substr_count($h, '<a '), 'une barre cliquable par année vendue');
		$this->assertEquals(2, substr_count($h, '<span></span>'), 'une barre vide par année sans vente');
		$this->assertTrue(str_contains($h, 'href="/selling/customer:analyze?id=5&amp;year='.($current - 3).'"'), 'chaque barre mène à l\'analyse du client sur son année');
		$this->assertEquals(1, preg_match('/<a href="[^"]+year='.$current.'" class="util-bars-selected"/', $h), 'la barre de l\'année en avant est pleine');
		$this->assertTrue(str_contains($h, 'util-bars-max'), 'la meilleure année n\'est pas celle en avant, son montant borne les barres');
		$this->assertTrue(str_contains($h, 'selling-record-foot'), 'le survol est celui du produit (recordFoot.js)');

	}

	public function testCustomerFootOldYear(): void {

		$current = \Clock::year();

		$cSaleTurnover = new \Collection([
			new Sale(['year' => $current - 2, 'turnover' => 16.0]),
		]);

		$h = AnalyzeUi::getRecordFoot($cSaleTurnover, fn(int $year) => '/selling/customer:analyze?id=5&year='.$year, share: FALSE);

		$this->assertTrue(str_contains($h, s("Ventes en {year}", ['year' => $current - 2])), 'sans vente cette année, la dernière année vendue en avant');
		$this->assertEquals(1, substr_count($h, '<a '), 'une seule barre cliquable');
		$this->assertTrue(str_contains($h, '<span>'.$current.'</span>'), 'la fenêtre finit à l\'année en cours');
		$this->assertFalse(str_contains($h, 'util-bars-max'), 'l\'année en avant est la meilleure');

	}

	public function testProductFootShare(): void {

		$current = \Clock::year();

		$cItemYear = new \Collection([
			new Item(['year' => $current, 'turnover' => 490.0, 'share' => 0.4]),
			new Item(['year' => $current - 1, 'turnover' => 200.0, 'share' => NULL]),
		]);

		$h = AnalyzeUi::getRecordFoot($cItemYear, fn(int $year) => '/selling/product:analyze?id=95&year='.$year, share: TRUE);

		$this->assertEquals(2, substr_count($h, s("{value} des ventes", "")), 'la part de l\'année en avant, dans son en-tête et dans celui de sa barre, et aucune pour une année sans part');
		$this->assertTrue(str_contains($h, 'href="/selling/product:analyze?id=95&amp;year='.($current - 1).'"'), 'chaque barre mène à l\'analyse du produit sur son année');

	}

}
?>
