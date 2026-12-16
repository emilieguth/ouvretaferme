<?php
namespace invoicing;

/**
 * La recherche des factures électroniques, tirée de l'adresse (`InvoicingUi::getSearchFields()`) : une adresse,
 * un tiers, un numéro et une année se posent en `address`, `seller` ou `buyer`, `number` et `date`, les
 * paramètres que la page lit.
 *
 * Lancement : dev/test package=invoicing file=InvoicingSearch
 */
class InvoicingSearchTest extends \Test {

	private const URL = '/structure/facturation-electronique/achats/';

	private const CRITERIA = [
		'thirdParties' => [12 => 'Semences du Val', 31 => 'Terreaux de l\'Ouest'],
		'numbers' => ['F-2026-7' => 'F-2026-7'],
		'years' => ['2026' => '2026', '2025' => '2025'],
	];

	private function getQuery(string $url): array {

		parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

		return $query;

	}

	public function testFields(): void {

		$fields = InvoicingUi::getSearchFields('seller', ['0225:123', '0225:456'], self::CRITERIA, []);

		$this->assertEquals(['state', 'date', 'address', 'seller', 'number'], array_column($fields, 'name'), 'l\'état des tuiles et l\'année en tête, puis les paramètres que la page lit, le tiers selon le sens');
		$this->assertEquals([], array_find(InvoicingUi::getSearchFields('buyer', ['0225:123'], self::CRITERIA, []), fn(array $field) => $field['name'] === 'address')['values'], 'une seule adresse n\'a rien à distinguer');

	}

	public function testTokensAndSuggestions(): void {

		$fields = InvoicingUi::getSearchFields('seller', [], self::CRITERIA, []);
		$search = new \Search(['seller' => 12, 'date' => '2026']);

		$tokens = \main\OmniboxUi::getSearchTokens($search, $fields, self::URL);

		$this->assertEquals('Semences du Val', $tokens[1]['label'], 'un tiers se nomme par la liste relevée sur les factures');
		$this->assertEquals(['date' => '2026'], $this->getQuery($tokens[1]['url']), 'sa croix garde l\'année');

		$suggestions = \main\OmniboxUi::getSearchSuggestions($search, $fields, self::URL);
		$other = array_find($suggestions, fn(array $suggestion) => $suggestion['value'] === '31');

		$this->assertEquals(['seller' => '31', 'date' => '2026'], $this->getQuery($other['url']), 'un autre tiers remplace le premier et garde l\'année');

	}

	public function testQueryCarriesTheThirdPartyId(): void {

		$search = new \Search([
			'direction' => Invoicing::IN,
			'seller' => new \thirdParty\ThirdParty(['id' => 12]),
			'buyer' => new \thirdParty\ThirdParty(['id' => 31]),
			'number' => 'F-2026-7',
			'date' => '2026',
			'page' => 3,
		]);

		$query = InvoicingUi::getSearchQuery($search);

		$this->assertEquals(['address' => NULL, 'seller' => 12, 'number' => 'F-2026-7', 'date' => '2026', 'state' => NULL], $query->properties, 'aux achats, le fournisseur voyage par son id, sans le client ni la page');

		$search->set('direction', Invoicing::OUT);
		$search->set('seller', new \thirdParty\ThirdParty());

		$this->assertEquals(31, InvoicingUi::getSearchQuery($search)->get('buyer'), 'aux ventes, le client');
		$this->assertEquals(NULL, InvoicingUi::getSearchQuery(new \Search(['direction' => Invoicing::IN, 'seller' => new \thirdParty\ThirdParty()]))->get('seller'), 'sans tiers choisi, rien ne voyage');

		$search->set('state', Invoicing::STATE_REFUSED);
		$this->assertEquals(Invoicing::STATE_REFUSED, InvoicingUi::getSearchQuery($search)->get('state'), 'l\'état d\'une tuile voyage avec les autres critères');

	}

	public function testUnknownValueMakesANeutralToken(): void {

		$tokens = \main\OmniboxUi::getSearchTokens(new \Search(['number' => 'X-1']), InvoicingUi::getSearchFields('seller', [], self::CRITERIA, []), self::URL);

		$this->assertEquals(s("{group} {value}", ['group' => s("Numéro"), 'value' => 'X-1']), $tokens[0]['label'], 'un numéro qu\'aucune facture ne porte prend la phrase neutre');
		$this->assertEquals(self::URL, $tokens[0]['url'], 'et sa croix le retire');

	}

}
?>
