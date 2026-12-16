<?php
namespace asset;

/**
 * La recherche du registre des immobilisations, tirée de l'adresse (`AmortizationUi::getRegisterSearchFields()`) :
 * un compte, un mode, un état et une borne d'acquisition se posent en `account`, `mode`, `state` et `acquired`,
 * les paramètres que la page lit, et l'onglet reste dans l'adresse de la liste.
 *
 * Lancement : dev/test package=asset file=RegisterSearch
 */
class RegisterSearchTest extends \Test {

	private const URL = '/structure/immobilisations?tab=asset';

	private function getFields(): array {

		return AmortizationUi::getRegisterSearchFields([
			'account' => ['21540000' => 'Matériel agricole'],
			'mode' => [Asset::LINEAR, Asset::WITHOUT],
			'state' => [AmortizationLib::REGISTER_STATE_DISPOSED],
			'acquired' => [AmortizationLib::REGISTER_ACQUIRED_IN.'2024', AmortizationLib::REGISTER_ACQUIRED_BEFORE.'2025', AmortizationLib::REGISTER_ACQUIRED_IN.'2025'],
		]);

	}

	private function getQuery(string $url): array {

		parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

		return $query;

	}

	public function testFields(): void {

		$fields = $this->getFields();

		$this->assertEquals(['account', 'mode', 'state', 'acquired'], array_column($fields, 'name'), 'les quatre paramètres que la page lit');
		$this->assertEquals([FALSE, TRUE, FALSE, TRUE], array_column($fields, 'chips'), 'le mode et l\'acquisition en puces');
		$this->assertEquals('Avant 2025', $fields[3]['values'][AmortizationLib::REGISTER_ACQUIRED_BEFORE.'2025'], 'une borne d\'acquisition se nomme par son année');

	}

	public function testAccountTokenIsItsNumber(): void {

		$search = new \Search(['account' => '21540000', 'mode' => Asset::LINEAR]);
		$tokens = \main\OmniboxUi::getSearchTokens($search, $this->getFields(), self::URL);

		$this->assertEquals('21540000', $tokens[0]['label'], 'le jeton d\'un compte se nomme par son numéro, que l\'intitulé ferait déborder');
		$this->assertEquals(['tab' => 'asset', 'mode' => Asset::LINEAR], $this->getQuery($tokens[0]['url']), 'sa croix garde l\'onglet et le mode');

	}

	public function testSuggestionPosesItsParameter(): void {

		$suggestions = \main\OmniboxUi::getSearchSuggestions(new \Search(['state' => AmortizationLib::REGISTER_STATE_DISPOSED]), $this->getFields(), self::URL);

		$account = array_find($suggestions, fn(array $suggestion) => $suggestion['value'] === '21540000');

		$this->assertEquals('21540000 Matériel agricole', $account['label'], 'le déroulant nomme le compte par son intitulé');
		$this->assertEquals(['tab' => 'asset', 'account' => '21540000', 'state' => AmortizationLib::REGISTER_STATE_DISPOSED], $this->getQuery($account['url']), 'un compte choisi garde l\'onglet et l\'état');

	}

}
?>
