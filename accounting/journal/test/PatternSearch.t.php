<?php
namespace journal;

/**
 * La recherche de la bibliothèque des trames, tirée de l'adresse (`PatternUi::getLibrarySearchFields()`) :
 * un compte se pose en `account=`, le paramètre que la page lit.
 *
 * Lancement : dev/test package=journal file=PatternSearch
 */
class PatternSearchTest extends \Test {

	private const URL = '/structure/journal/trames';

	private const ACCOUNTS = ['401' => 'Fournisseurs', '6061' => 'Fournitures non stockables'];

	public function testAccountIsNamedByItsNumber(): void {

		$fields = PatternUi::getLibrarySearchFields(self::ACCOUNTS);

		$this->assertEquals('401 Fournisseurs', $fields[0]['values']['401'], 'le déroulant nomme le compte par son intitulé');

		$tokens = \main\OmniboxUi::getSearchTokens(new \Search(['account' => '6061']), $fields, self::URL);

		$this->assertEquals('6061', $tokens[0]['label'], 'le jeton par son numéro seul');
		$this->assertEquals(self::URL, $tokens[0]['url'], 'sa croix mène à la bibliothèque entière');

	}

	public function testSuggestionPosesAccount(): void {

		$suggestions = \main\OmniboxUi::getSearchSuggestions(new \Search([]), PatternUi::getLibrarySearchFields(self::ACCOUNTS), self::URL);

		$this->assertEquals([self::URL.'?account=401', self::URL.'?account=6061'], array_column($suggestions, 'url'), 'chaque compte se pose en account=');

	}

	public function testUnknownAccountMakesANeutralToken(): void {

		$tokens = \main\OmniboxUi::getSearchTokens(new \Search(['account' => '999']), PatternUi::getLibrarySearchFields(self::ACCOUNTS), self::URL);

		$this->assertEquals(s("{group} {value}", ['group' => s("Compte"), 'value' => '999']), $tokens[0]['label'], 'un compte qu\'aucune trame ne porte prend la phrase neutre');
		$this->assertEquals(self::URL, $tokens[0]['url'], 'et sa croix le retire');

	}

}
?>
