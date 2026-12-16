<?php
namespace selling;

/**
 * La recherche de la liste des clients, tirée de l'adresse (`CustomerUi::getSearchFields()`) : chaque critère
 * se pose sous le nom que la page lit (`name`, `group`, `email`, `status`), le groupe par son id. La catégorie n'en est
 * plus : elle se choisit par les tuiles de la liste (`CustomerUi::getFigures()`).
 *
 * Lancement : dev/test package=selling file=CustomerSearch
 */
class CustomerSearchTest extends \Test {

	private const URL = '/ferme/1/clients';

	private function getSearch(array $criteria): \Search {

		$cCustomerGroup = new \Collection([
			3 => new CustomerGroup(['id' => 3, 'name' => 'Restaurants', 'color' => '#1565C0']),
			8 => new CustomerGroup(['id' => 8, 'name' => 'Épiceries', 'color' => '#FFEB3B']),
		]);

		return new \Search($criteria + [
			'name' => NULL,
			'group' => new CustomerGroup(),
			'cCustomerGroup' => $cCustomerGroup,
			'email' => NULL,
			'status' => Customer::ACTIVE,
		]);

	}

	public function testGroupTravelsByItsId(): void {

		$search = $this->getSearch(['group' => new CustomerGroup(['id' => 8]), 'name' => 'Dupont']);

		$tokens = \main\OmniboxUi::getSearchTokens(CustomerUi::getSearchQuery($search), CustomerUi::getSearchFields($search), self::URL);

		$this->assertEquals(['Dupont', '8'], array_column($tokens, 'value'), 'le groupe se pose par son id');
		$this->assertEquals(s("Groupe {value}", 'Épiceries'), $tokens[1]['label'], 'et se nomme par la liste des groupes de la structure');
		$this->assertEquals(self::URL.'?name=Dupont', $tokens[1]['url'], 'sa croix garde le nom');

	}

	public function testSuggestionsPoseTheReadNames(): void {

		$search = $this->getSearch(['email' => 'gmail']);

		$urls = array_column(\main\OmniboxUi::getSearchSuggestions(CustomerUi::getSearchQuery($search), CustomerUi::getSearchFields($search), self::URL), 'url');

		$this->assertTrue(in_array(self::URL.'?group=3&email=gmail', $urls, TRUE), 'un groupe se pose en group= et garde l\'e-mail');
		$this->assertTrue(in_array(self::URL.'?status='.Customer::INACTIVE.'&email=gmail', $urls, TRUE), 'les clients désactivés se posent en status= et gardent l\'e-mail');

	}

	public function testActiveCustomersMakeNoToken(): void {

		$tokens = fn(string $status) => \main\OmniboxUi::getSearchTokens(CustomerUi::getSearchQuery($this->getSearch(['status' => $status])), CustomerUi::getSearchFields($this->getSearch([])), self::URL);

		$this->assertEquals([], $tokens(Customer::ACTIVE), 'les clients actifs sont la liste par défaut : aucun jeton');
		$this->assertEquals([Customer::INACTIVE], array_column($tokens(Customer::INACTIVE), 'value'), 'les désactivés ont leur jeton');

	}

	public function testNoGroupNoGroupField(): void {

		$search = new \Search(['group' => new CustomerGroup(), 'cCustomerGroup' => new \Collection()]);

		$this->assertEquals(['name', 'email', 'status'], array_column(CustomerUi::getSearchFields($search), 'name'), 'sans groupe, la famille Groupe ne se propose pas');

	}

	public function testUnknownGroupMakesANeutralToken(): void {

		$search = $this->getSearch(['group' => new CustomerGroup(['id' => 99])]);

		$tokens = \main\OmniboxUi::getSearchTokens(CustomerUi::getSearchQuery($search), CustomerUi::getSearchFields($search), self::URL);

		$this->assertEquals(s("{group} {value}", ['group' => s("Groupe"), 'value' => '99']), $tokens[0]['label'], 'un groupe d\'une autre structure garde la phrase neutre, sans se nommer');
		$this->assertEquals(self::URL, $tokens[0]['url'], 'et sa croix le retire');

	}

}
?>
