<?php
namespace selling;

/**
 * Le garde-fou de la réponse ciblée sur l'accueil (`entry\HomeFixtureTest`), sur une vente saisie depuis son
 * champ : la vente est à préparer le jour même, ce qui fait paraître la file de ce qui attend un geste ou y
 * change une ligne.
 */
class SaleHomeTest extends \entry\HomeFixtureTest {

	private function createCustomer(string $name): Customer {

		// Sans `build()` : il demanderait l'adresse d'un client collectif, dont la vente saisie n'a pas besoin,
		// et le décor pose exactement le nom que la phrase lira.
		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::COLLECTIVE,
			'name' => $name,
			'email' => 'entry-sale-home-ai-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	private function createProduct(string $name): \product\Product {

		$vat = array_search(5.5, \product\ProductSetting::getVatRates($this->eStructure));

		$this->assertTrue($vat !== FALSE, 'le pays de la structure '.static::STRUCTURE.' connaît le taux de TVA 5,5 %');

		// Sans `build()` : le décor pose le produit au kilo et au prix que la phrase lira.
		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::PLANT,
			'distribution' => \product\Product::PRODUCTION,
			'name' => $name,
			'unit' => \product\UnitLib::getOneByStructure($this->eStructure, 'kg'),
			'plant' => $this->getPlant(),
			'variety' => NULL,
			'vat' => (int)$vat,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'private' => TRUE,
			'privatePrice' => 3.0,
			'privateStep' => NULL,
			'pro' => TRUE,
			'proPrice' => 2.0,
			'proPackaging' => NULL,
		]);

		\product\ProductLib::create($eProduct);

		return $eProduct;

	}

	/**
	 * Une vente au client et au produit du décor, faite depuis l'accueil. Les noms sont faits de lettres seules,
	 * que la lecture ne coupe pas, et différents à chaque appel : aucun homonyme de la base ne les recouvre.
	 */
	private function write(\Dom\HTMLDocument $document, string $date = ''): array {

		$letters = strtr(uniqid(), '0123456789', 'ghijklmnop');

		$this->createCustomer('Client '.$letters);
		$this->createProduct('Produit '.$letters);

		return $this->getInstructions('doWrite', [
			'prefix' => 'vente '.$date.' Client '.$letters.' produit '.$letters,
			'query' => '10 kg ',
			'origin' => 'dashboard',
			'blocks' => $this->getShown($document),
		]);

	}

	public function testSale(): void {

		$before = $this->render();

		$instructions = $this->write($before);

		$this->assertTrue($this->lastData->homeChange['columns'] !== NULL, 'la file paraît, les colonnes se rendent entières');

		$this->check($before, $instructions, 'première vente');

		$instructions = $this->write($before);

		$this->assertTrue($this->lastData->homeChange['queue'] !== NULL, 'la file se redessine seule');

		$this->check($before, $instructions, 'seconde vente');

		$cancel = $this->cancel($before, $this->lastData->reading['undo']);

		$this->assertTrue($this->lastData->homeChange['queue'] !== NULL, 'la première vente reste à préparer');

		$this->check($before, $cancel, 'annulation');

	}

	/**
	 * Le jour d'une vente ne reste pas pour la saisie suivante, qui est souvent d'un autre jour
	 * (`SaleIntentionLib::keepsDate()`), quand la vente garde son verbe.
	 */
	public function testDateNotKept(): void {

		$this->write($this->render(), 'hier');

		$this->assertEquals(date('Y-m-d', \Clock::shift('-1 DAY')), $this->lastData->reading['complements']['date'], 'la vente est datée d\'hier');
		$this->assertEquals(NULL, $this->lastData->date);

	}

}
?>
