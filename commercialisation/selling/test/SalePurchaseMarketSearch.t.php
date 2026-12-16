<?php
namespace selling;

/**
 * Les recherches des achats et de la caisse, tirées de l'adresse (`SaleUi::getPurchasesSearchFields()`,
 * `SaleUi::getMarketSearchFields()`) : chaque critère se pose sous le nom que la page lit (`document`,
 * `customerName`, `deliveredAt`), et le mois s'écrit `AAAA-MM`, la forme que la page lit.
 *
 * Lancement : dev/test package=selling file=SalePurchaseMarketSearch
 */
class SalePurchaseMarketSearchTest extends \Test {

	private const URL_PURCHASES = '/ferme/1/achats';
	private const URL_MARKET = '/ferme/1/caisse';

	private function getStructure(): \structure\Structure {
		return new \structure\Structure(['id' => 1, 'createdAt' => '2025-06-12 09:00:00']);
	}

	public function testMonthsRunFromTheStartYear(): void {

		$this->setClock('2026-11-15 12:00:00');

		$fields = SaleUi::getPurchasesSearchFields($this->getStructure());
		$months = array_keys($fields[2]['values']);

		$this->assertEquals('deliveredAt', $fields[2]['name'], 'le mois se pose en deliveredAt, le paramètre que la page lit');
		$this->assertEquals(['2027-02', '2025-01'], [reset($months), end($months)], 'les mois vont de trois mois devant à janvier de l\'année de début, les plus proches d\'abord');
		$this->assertEquals([\util\DateUi::getMonthName(11, type: 'short'), '2026'], $fields[2]['calendar']['2026-11'], 'chaque mois a sa pastille de calendrier');
		$this->assertEquals(SaleUi::getMarketSearchFields($this->getStructure())[1]['values'], $fields[2]['values'], 'la caisse propose les mêmes mois');
		$this->assertEquals(['2026-12', '2026-11', '2026-10', '2026-09', '2026-08'], $fields[2]['monthsShown'], 'cinq en pastilles, le mois suivant, le courant et les trois précédents');

	}

	public function testOtherMonthsWaitForTypingOrTheSelector(): void {

		$this->setClock('2026-11-15 12:00:00');

		$suggestions = \main\OmniboxUi::getSearchSuggestions(new \Search(['customerName' => 'Halle', 'deliveredAt' => '2025-03']), SaleUi::getMarketSearchFields($this->getStructure()), self::URL_MARKET);
		$byValue = array_column(array_filter($suggestions, fn(array $suggestion) => isset($suggestion['value'])), NULL, 'value');

		$this->assertTrue(isset($byValue['2026-12']), 'le mois suivant est proposé');
		$this->assertFalse($byValue['2026-12']['searched'] ?? FALSE, 'le mois suivant se montre sans rien taper');
		$this->assertTrue($byValue['2026-07']['searched'] ?? FALSE, 'le quatrième mois avant le courant attend qu\'on tape son nom');
		$this->assertFalse($byValue['2025-03']['searched'] ?? FALSE, 'le mois retenu d\'une adresse gardée reste en vue, hors des cinq');
		$this->assertTrue($byValue['2025-03']['selected'] ?? FALSE, 'et cerné');

		$selector = end($suggestions);

		$this->assertEquals('months', $selector['value'], 'la dernière puce de la famille ouvre le sélecteur de mois');
		$this->assertTrue(str_contains($selector['months'], 'href="'.self::URL_MARKET.'?deliveredAt=2025-07&amp;customerName=Halle"'), 'un mois du sélecteur remplace le retenu et garde le point de vente');
		$this->assertTrue(str_contains($selector['months'], 'href="'.self::URL_MARKET.'?customerName=Halle"'), 'le retenu y mène à la liste sans lui');
		$this->assertEquals(0, preg_match('/href="[^"]*deliveredAt=2024-12/', $selector['months']), 'aucun mois avant janvier de l\'année de début');

		$results = array_column(\main\OmniboxUi::getSearchResults(new \Search([]), SaleUi::getMarketSearchFields($this->getStructure()), self::URL_MARKET, 'mars 2025'), 'value');
		$this->assertTrue(in_array('2025-03', $results, TRUE), 'un mois hors des cinq se trouve par son nom tapé');

	}

	public function testPurchaseTokensKeepTheOtherCriteria(): void {

		$this->setClock('2026-11-15 12:00:00');

		$fields = SaleUi::getPurchasesSearchFields($this->getStructure());
		$search = new \Search(['document' => 12, 'customerName' => 'Dupont', 'deliveredAt' => '2026-10']);

		$tokens = \main\OmniboxUi::getSearchTokens($search, $fields, self::URL_PURCHASES);

		$this->assertEquals(['12', 'Dupont', '2026-10'], array_column($tokens, 'value'), 'un jeton par critère posé, dans l\'ordre des champs');
		$this->assertEquals(self::URL_PURCHASES.'?customerName=Dupont&deliveredAt=2026-10', $tokens[0]['url'], 'la croix du numéro garde le client et le mois');
		$this->assertEquals(s("Achats en {value}", \util\DateUi::textual('2026-10-01', \util\DateUi::MONTH_YEAR)), $tokens[2]['label'], 'le mois nomme son jeton');

	}

	public function testMarketMonthIsSelectedInPlace(): void {

		$this->setClock('2026-11-15 12:00:00');

		$suggestions = \main\OmniboxUi::getSearchSuggestions(new \Search(['customerName' => 'Halle', 'deliveredAt' => '2026-10']), SaleUi::getMarketSearchFields($this->getStructure()), self::URL_MARKET);

		$october = array_values(array_filter($suggestions, fn(array $suggestion) => ($suggestion['value'] ?? NULL) === '2026-10'))[0];
		$november = array_values(array_filter($suggestions, fn(array $suggestion) => ($suggestion['value'] ?? NULL) === '2026-11'))[0];

		$this->assertTrue($october['selected'] ?? FALSE, 'le mois retenu reste dans sa rangée, cerné');
		$this->assertEquals(self::URL_MARKET.'?customerName=Halle', $october['url'], 'et mène à la liste sans lui, le point de vente gardé');
		$this->assertEquals(self::URL_MARKET.'?deliveredAt=2026-11&customerName=Halle', $november['url'], 'un autre mois remplace le retenu');

	}

	public function testUnknownMonthMakesANeutralToken(): void {

		$this->setClock('2026-11-15 12:00:00');

		$tokens = \main\OmniboxUi::getSearchTokens(new \Search(['deliveredAt' => '2019-01']), SaleUi::getMarketSearchFields($this->getStructure()), self::URL_MARKET);

		$this->assertEquals(s("{group} {value}", ['group' => s("Date"), 'value' => '2019-01']), $tokens[0]['label'], 'un mois hors de la liste filtre sous la phrase neutre');
		$this->assertEquals(self::URL_MARKET, $tokens[0]['url'], 'et sa croix le retire');

	}

}
?>
