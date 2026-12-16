<?php
namespace selling;

/**
 * Ce que le glaçon toxique des clients du 2026-11-30 a fait passer, éprouvé sur la donnée.
 *
 * Un nom saisi perd ses contrôles de sens d'écriture et ses caractères nuls : le premier retournait tout ce qui
 * suit le nom dans une phrase ou un champ, le second s'affichait « � ». Un % ou un _ tapé dans une recherche de
 * client ou de groupe se cherche tel quel, au lieu de rendre toute la liste.
 *
 * Les clients et le groupe sont montés dans la transaction de la méthode.
 *
 * Lancement : dev/test package=selling file=CustomerNameSearch
 */
class CustomerNameSearchTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	private function buildName(array $input): Customer {

		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'user' => new \user\User(),
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
		]);

		$fw = new \FailWatch();

		$eCustomer->build(array_keys($input), $input, new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'le nom est accepté : '.implode(', ', array_keys($input)));

		return $eCustomer;

	}

	public function testDirectionControlsAndNulLeaveTheName(): void {

		$eCustomer = $this->buildName(['firstName' => "zz\u{202E}Lucie\0", 'lastName' => "Mar\u{2066}tin"]);

		$this->assertEquals('zzLucie', $eCustomer['firstName'], 'le contrôle de sens et le caractère nul partent du prénom');
		$this->assertEquals('Martin', $eCustomer['lastName'], 'l\'isolement de sens part du nom');

	}

	public function testNameOfControlsOnlyIsEmpty(): void {

		$eCustomer = $this->buildName(['firstName' => "\u{202E}\0", 'lastName' => 'Martin']);

		$this->assertEquals(NULL, $eCustomer['firstName'], 'un prénom fait seulement de caractères invisibles est vide, et non une chaîne vide');

		$eCustomer = $this->buildName(['firstName' => "\u{202E} \u{202E}", 'lastName' => "Martin\u{202C} "]);

		$this->assertEquals(NULL, $eCustomer['firstName'], 'une espace entre deux contrôles ne fait pas un prénom');
		$this->assertEquals('Martin', $eCustomer['lastName'], 'l\'espace qui suivait un contrôle part avec lui');

	}

	public function testJokersAreSearchedAsTyped(): void {

		$eCustomer = $this->getCustomer();
		$eCustomerOther = $this->getCustomerOther();

		$found = fn(string $query) => CustomerLib::getFromQuery($query, $this->eStructure)->getIds();

		foreach(['%', '_'] as $joker) {
			$this->assertEquals([], array_intersect($found($joker), [$eCustomer['id'], $eCustomerOther['id']]), 'la saisie « '.$joker.' » ne rend pas les clients dont le nom ne la porte pas');
		}

		$this->assertTrue(in_array($eCustomerOther['id'], $found($eCustomerOther['name'])), 'un nom tapé en entier trouve toujours son client');

		$search = new \Search(['name' => '%']);
		$cCustomerList = CustomerLib::applySearch(Customer::model()->select('id')->whereStructure($this->eStructure), $search)->getCollection(index: 'id');
		$this->assertFalse($cCustomerList->offsetExists($eCustomerOther['id']), 'la recherche de la liste, ?name=%, ne rend pas tous les clients');

	}

	public function testGroupJokersAreSearchedAsTyped(): void {

		$eCustomerGroup = new CustomerGroup([
			'structure' => $this->eStructure,
			'name' => 'zzGroupe 100% local '.uniqid(),
			'type' => Customer::PRIVATE,
			'color' => '#373737',
		]);

		CustomerGroupLib::create($eCustomerGroup);

		$this->assertTrue(in_array($eCustomerGroup['id'], CustomerGroupLib::getFromQuery('100%', $this->eStructure, Customer::PRIVATE)->getIds()), 'un % tapé trouve le groupe qui le porte');
		$this->assertFalse(in_array($eCustomerGroup['id'], CustomerGroupLib::getFromQuery('_', $this->eStructure, Customer::PRIVATE)->getIds()), 'un _ tapé ne rend pas un groupe dont le nom ne le porte pas');

	}

}
?>
