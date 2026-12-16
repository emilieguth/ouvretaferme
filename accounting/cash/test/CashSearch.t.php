<?php
namespace cash;

/**
 * La recherche du cahier de caisse, tirée de l'adresse (`CashOmniboxUi::getSearchFields()`) : chaque lien
 * pose les paramètres que la page lit (`type`, `source`, `accountNumber`), et garde le cahier.
 *
 * Lancement : dev/test package=cash file=CashSearch
 */
class CashSearchTest extends \Test {

	private const URL = '/structure/cahier-de-caisse?register=5';

	private function getFields(bool $usesAccounts): array {
		return new CashOmniboxUi()->getSearchFields(new Register(['isCashReceipts' => FALSE, 'usesAccounts' => $usesAccounts]));
	}

	private function getQuery(string $url): array {

		parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

		return $query;

	}

	public function testFieldsAreTheParametersOfThePage(): void {

		$this->assertEquals(['type', 'source', 'accountNumber'], array_column($this->getFields(TRUE), 'name'), 'les trois paramètres que la page lit');
		$this->assertEquals(['type', 'source'], array_column($this->getFields(FALSE), 'name'), 'sans numéro de compte, sa famille ne se propose pas');
		$this->assertEquals(array_keys(CashSetting::SEARCH_SOURCES), array_map(strval(...), array_keys($this->getFields(FALSE)[1]['values'])), 'chaque famille d\'opérations se propose');

	}

	/** Au plan des associations, les apports sont ceux d'un membre (`CashUi::isMemberDate()`, que la page lit). */
	public function testPrivateFamilyNamesTheMember(): void {

		$register = new Register(['isCashReceipts' => FALSE, 'usesAccounts' => FALSE]);

		$this->assertEquals("Apports et prélèvements de l'exploitant", new CashOmniboxUi()->getSearchFields($register)[1]['values']['private'], 'l\'exploitant hors du plan des associations');
		$this->assertEquals('Apports et sorties des membres', new CashOmniboxUi(isMember: TRUE)->getSearchFields($register)[1]['values']['private'], 'un membre au plan des associations');

	}

	public function testTokensKeepTheRegister(): void {

		$search = new \Search(['type' => Cash::DEBIT, 'source' => 'sell']);
		$tokens = \main\OmniboxUi::getSearchTokens($search, $this->getFields(TRUE), self::URL);

		$this->assertEquals(2, count($tokens), 'un jeton par critère posé');
		$this->assertEquals(['register' => '5', 'source' => 'sell'], $this->getQuery($tokens[0]['url']), 'la croix du mouvement garde le cahier et l\'opération');
		$this->assertEquals(['register' => '5', 'type' => Cash::DEBIT], $this->getQuery($tokens[1]['url']), 'la croix de l\'opération garde le cahier et le mouvement');

	}

	public function testSuggestionReplacesItsFamily(): void {

		$search = new \Search(['type' => Cash::DEBIT]);
		$suggestions = \main\OmniboxUi::getSearchSuggestions($search, $this->getFields(TRUE), self::URL);

		$credit = array_find($suggestions, fn(array $suggestion) => ($suggestion['value'] ?? NULL) === Cash::CREDIT);

		$this->assertEquals(['register' => '5', 'type' => Cash::CREDIT], $this->getQuery($credit['url']), 'l\'autre mouvement remplace le premier');

		$debit = array_find($suggestions, fn(array $suggestion) => ($suggestion['value'] ?? NULL) === Cash::DEBIT);

		$this->assertTrue($debit['selected'] ?? FALSE, 'le mouvement posé reste dans sa rangée de puces');
		$this->assertEquals(self::URL, $debit['url'], 'et mène au cahier sans lui');

	}

}
?>
