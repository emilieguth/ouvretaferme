<?php
namespace selling;

/**
 * Le verbe de la vente se dit en tête de la phrase, derrière son client ou à la fin, comme celui de toute
 * intention (HN-B115) : « Sobio vente pastèque 10 kg » est la même vente que « vente Sobio pastèque 10 kg ». Le nom d'un
 * produit peut porter le mot d'une intention, que la vente lit alors comme un mot du nom.
 */
class SaleVerbPositionTest extends \catalog\CatalogFixtureTest {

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

		// Sans `build()` : il demanderait l'adresse d'un client collectif, dont la lecture d'une vente n'a pas
		// besoin, et le test pose exactement le nom qu'il veut lire.
		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::COLLECTIVE,
			'name' => $name,
			'email' => 'entry-verb-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	public function testVerbAfterCustomer(): void {

		$letters = $this->getLetters();

		$eCustomer = $this->createCustomer('Sobio '.$letters);
		$eProduct = $this->createProduct('Pastèque '.$letters, ['privatePrice' => 2.5]);

		foreach([
			'vente Sobio '.$letters.' pastèque '.$letters.' 10 kg ',
			'Sobio '.$letters.' vente pastèque '.$letters.' 10 kg ',
			'Sobio '.$letters.' pastèque '.$letters.' 10 kg vente ',
		] as $text) {

			$reading = \entry\EntryLib::read($this->eStructure, $text);

			$this->assertEquals('sale', $reading['intention'], $text);
			$this->assertEquals(\entry\EntryLib::WRITE, $reading['outcome'], $text);
			$this->assertEquals($eCustomer['id'], $reading['object']['id'], $text);
			$this->assertEquals($eProduct['id'], $reading['lines'][0]['eProduct']['id'], $text);

		}

	}

	public function testVerbInProductName(): void {

		$letters = $this->getLetters();

		$this->createCustomer('Sobio '.$letters);
		$eProduct = $this->createProduct('Commission sur vente '.$letters, ['privatePrice' => 2.5]);

		$reading = \entry\EntryLib::read($this->eStructure, 'vente Sobio '.$letters.' commission sur vente '.$letters.' 2 ');

		$this->assertEquals(\entry\EntryLib::WRITE, $reading['outcome'], 'le mot du verbe se lit dans le nom du produit');
		$this->assertEquals($eProduct['id'], $reading['lines'][0]['eProduct']['id']);

	}

}
?>
