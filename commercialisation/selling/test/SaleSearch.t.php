<?php
namespace selling;

/**
 * Un client ou un produit se trouve depuis le champ vide, sans verbe, alors que la vente ne se devine pas : le
 * choisir pose le verbe (HN-B114). Un nom mal tapé s'y propose parmi les noms proches, sans se choisir seul.
 */
class SaleSearchTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * Un mot de lettres seules, différent à chaque appel : le décor ne doit retrouver aucun homonyme dans la base.
	 */
	private function getLetters(): string {
		return strtr(uniqid(), '0123456789', 'ghijklmnop');
	}

	private function createCustomer(string $name): Customer {

		// Sans `build()` : il demanderait l'adresse d'un client collectif, dont la recherche n'a pas besoin, et le
		// test pose exactement le nom qu'il veut trouver.
		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::COLLECTIVE,
			'name' => $name,
			'email' => 'entry-search-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	private function search(string $text): array {

		$cElement = new \Collection();
		$readings = [];

		$reading = \entry\EntryLib::read($this->eStructure, $text, [], $cElement, $readings);

		$search = \entry\EntryLib::search($this->eStructure, $text, ['cell' => NULL], $reading, $readings);

		foreach($search['families'] as $family) {
			if($family['intention'] === 'sale') {
				return [$reading, $search, $family];
			}
		}

		return [$reading, $search, NULL];

	}

	/**
	 * Les suggestions de cette valeur. Le refus que la liste porte en tête n'en a pas : il ne se choisit pas.
	 */
	private function findResults(array $results, string $value): array {
		return array_values(array_filter($results, fn(array $result) => ($result['value'] ?? NULL) === $value));
	}

	/**
	 * Sans verbe, le début du nom d'un client le propose en vente, comme celui d'un produit, qui attend son client.
	 */
	public function testFoundWithoutVerb(): void {

		$letters = $this->getLetters();

		$eCustomer = $this->createCustomer('Zk'.$letters.' marché');
		$eProduct = $this->createProduct('Zk'.$letters.' botte');

		[$reading, $search, $family] = $this->search('zk'.$letters);

		$this->assertEquals(NULL, $reading['intention'], 'la vente ne se devine pas');
		$this->assertFalse($search['close']);
		$this->assertTrue($family !== NULL, 'la vente trouve quelque chose');
		$this->assertTrue($family['cElement']->offsetExists($eCustomer['id']), 'le client');
		$this->assertTrue($family['cElementSearched']->offsetExists($eProduct['id']), 'le produit');

		$values = array_column(\entry\EntryUi::getResults($this->eStructure, $reading, new \Collection(), [], search: $search), 'value');

		$this->assertTrue(in_array('search:sale:object:'.$eCustomer['id'], $values, TRUE), 'le client se choisit en vente');
		$this->assertTrue(in_array('search:sale:held:'.$eProduct['id'], $values, TRUE), 'le produit attend son client');

	}

	/**
	 * Le produit choisi avant son client devient la ligne de la vente une fois le client choisi : la phrase relue
	 * porte le client, puis le produit par son jeton (`EntryField.releaseHeld()`).
	 */
	public function testHeldProductBecomesLine(): void {

		$letters = $this->getLetters();

		$eCustomer = $this->createCustomer('Zk'.$letters);
		$eProduct = $this->createProduct('Zq'.$letters);

		[, $search, $family] = $this->search('zq'.$letters);

		$eProductName = $family['cElementSearched'][$eProduct['id']];

		$reading = \entry\EntryLib::read($this->eStructure, 'vente '.$eCustomer['name'].' '.$eProductName['name'], ['lines' => [$eProduct['id']]]);

		$this->assertEquals($eCustomer['id'], $reading['object']['id']);
		$this->assertEquals($eProduct['id'], $reading['lines'][0]['eProduct']['id'], 'le produit est la ligne de la vente');

	}

	/**
	 * Le nom d'un client mal tapé le propose parmi les noms proches, sans verbe ni client choisi. Sous le verbe, la
	 * liste vide des clients cède aussi la place à ses noms proches.
	 */
	public function testTypoProposed(): void {

		$letters = $this->getLetters();

		$eCustomer = $this->createCustomer('Zk'.$letters);
		$typo = 'zk'.substr_replace($letters, 'zz', 4, 1);

		[$reading, $search, $family] = $this->search($typo);

		$this->assertEquals(NULL, $reading['intention']);
		$this->assertTrue($search['close'], 'des noms proches');
		$this->assertTrue($family !== NULL and $family['cElement']->offsetExists($eCustomer['id']), 'le client en est');

		$results = \entry\EntryUi::getResults($this->eStructure, $reading, new \Collection(), [], search: $search);
		$resultsCustomer = $this->findResults($results, 'search:sale:object:'.$eCustomer['id']);

		$this->assertEquals(1, count($resultsCustomer), 'le client se propose');
		$this->assertTrue($resultsCustomer[0]['explicit'] ?? FALSE, 'Entrée ne le choisit pas');

		$cElement = new \Collection();
		$reading = \entry\EntryLib::read($this->eStructure, 'vente '.$typo, cElement: $cElement);

		$this->assertTrue($reading['object']->empty(), 'aucun client choisi');

		// Comme `entry.p.php` : la liste montrée passe par l'intention, qui la borne.
		$cElementClose = \entry\EntryLib::getShownClose(SaleIntentionLib::class, $this->eStructure, $reading, \entry\EntryLib::findClose($cElement, $reading['pending']));

		$this->assertTrue($cElementClose->offsetExists($eCustomer['id']), 'le client proche est proposé');

		$results = \entry\EntryUi::getResults($this->eStructure, $reading, new \Collection(), [], cElementClose: $cElementClose);
		$resultsCustomer = $this->findResults($results, 'object:'.$eCustomer['id']);

		$this->assertEquals(1, count($resultsCustomer), 'sous le verbe, le client se propose');
		$this->assertTrue($resultsCustomer[0]['explicit'] ?? FALSE, 'sous le verbe, Entrée ne le choisit pas');

	}

	/**
	 * Les noms proches se rangent du plus proche au plus loin, et non par usage puis par nom comme les clients d'une
	 * frappe juste : celui qui s'écarte de deux lettres vient après celui qui ne s'écarte que d'une, même quand son nom
	 * le place avant.
	 */
	public function testCloseRanked(): void {

		$letters = $this->getLetters();

		$eCustomerFar = $this->createCustomer('Zkaagg'.$letters);
		$eCustomerNear = $this->createCustomer('Zkbggg'.$letters);

		$cElement = new \Collection();
		$reading = \entry\EntryLib::read($this->eStructure, 'vente zkgggg'.$letters, cElement: $cElement);

		$cElementClose = \entry\EntryLib::getShownClose(SaleIntentionLib::class, $this->eStructure, $reading, \entry\EntryLib::findClose($cElement, $reading['pending']));

		$this->assertEquals([$eCustomerNear['id'], $eCustomerFar['id']], $cElementClose->getKeys(), 'sous le verbe');

		[, , $family] = $this->search('zkgggg'.$letters);

		$this->assertEquals([$eCustomerNear['id'], $eCustomerFar['id']], $family['cElement']->getKeys(), 'depuis le champ vide');

	}

}
?>
