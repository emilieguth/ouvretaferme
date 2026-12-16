<?php
namespace journal;

/**
 * La recherche des comptes de tiers, tirée de l'adresse (`ThirdPartyBalanceUi::getSearchFields()`) : un tiers,
 * une date d'arrêté, les tiers soldés et les écritures lettrées se posent en `thirdParty`, `date`, `settled`
 * et `lettered`, les paramètres que la page et les liens des autres écrans (`urlFiltered()`) posent. Le côté
 * et la lecture restent dans l'adresse de la liste.
 *
 * Lancement : dev/test package=journal file=ThirdPartyBalanceSearch
 */
class ThirdPartyBalanceSearchTest extends \Test {

	private const URL = '/structure/journal/comptes-de-tiers?side=supplier&view=aged';

	private function getFields(array $filters = []): array {

		$rowsAll = [
			'a-12' => ['key' => 'a-12', 'name' => 'Semences du Val', 'accounts' => ['4010001']],
			'b-401' => ['key' => 'b-401', 'name' => NULL, 'accounts' => ['4010002', '4010003']],
		];

		return ThirdPartyBalanceUi::getSearchFields($rowsAll, ['2026-10-31', '2026-09-30'], TRUE, TRUE, $filters);

	}

	private function getQuery(string $url): array {

		parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

		return $query;

	}

	private function getToken(array $tokens, string $value): array {
		return array_find($tokens, fn(array $token) => $token['value'] === $value);
	}

	public function testFieldsInTheOrderOfTheList(): void {

		$this->assertEquals(['settled', 'lettered', 'date', 'thirdParty'], array_column($this->getFields(), 'name'), 'les réglages devant les tiers, qui peuvent être des centaines');

		$fields = ThirdPartyBalanceUi::getSearchFields([], [], FALSE, FALSE, []);

		$this->assertEquals(['date', 'thirdParty'], array_column($fields, 'name'), 'sans tiers soldé ni écriture lettrée, leurs familles ne se proposent pas');

	}

	public function testTokens(): void {

		$filters = ['date' => '2026-10-31', 'lettered' => '1'];
		$search = new \Search(['thirdParty' => 'b-401'] + $filters);
		$tokens = \main\OmniboxUi::getSearchTokens($search, $this->getFields($filters), self::URL);

		$this->assertEquals(3, count($tokens), 'un jeton par critère posé');
		$this->assertEquals('4010002, 4010003', $this->getToken($tokens, 'b-401')['label'], 'un tiers sans nom se nomme par ses comptes');
		$this->assertEquals(s("Au {value}", \util\DateUi::numeric('2026-10-31')), $this->getToken($tokens, '2026-10-31')['label'], 'la date d\'arrêté dit qu\'elle en est une');
		$this->assertEquals(['side' => 'supplier', 'view' => 'aged', 'lettered' => '1', 'date' => '2026-10-31'], $this->getQuery($this->getToken($tokens, 'b-401')['url']), 'retirer le tiers garde le côté, la lecture et les autres critères');

	}

	public function testDateOutOfTheChoicesIsNamed(): void {

		$filters = ['date' => '2026-10-15'];
		$tokens = \main\OmniboxUi::getSearchTokens(new \Search($filters), $this->getFields($filters), self::URL);

		$this->assertEquals(s("Au {value}", \util\DateUi::numeric('2026-10-15')), $tokens[0]['label'], 'une date posée à la main se nomme comme les autres');

	}

	public function testThirdPartySuggestion(): void {

		$suggestions = \main\OmniboxUi::getSearchSuggestions(new \Search(['settled' => '1']), $this->getFields(['settled' => '1']), self::URL);

		$named = array_find($suggestions, fn(array $suggestion) => ($suggestion['value'] ?? NULL) === 'a-12');

		$this->assertEquals('Semences du Val 4010001', $named['label'], 'le déroulant nomme le tiers et ses comptes');
		$this->assertEquals(['side' => 'supplier', 'view' => 'aged', 'thirdParty' => 'a-12', 'settled' => '1'], $this->getQuery($named['url']), 'choisir un tiers pose thirdParty=');

	}

}
?>
