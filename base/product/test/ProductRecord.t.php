<?php
namespace product;

/**
 * Lot P1 du chantier panier : la fiche produit ne montre le multiple de vente d'un public que s'il diffère de celui
 * que le produit pose de lui-même (0,5 kg aux particuliers pour un produit au kilo, 100 g au gramme, 1 sinon, et
 * 1 aux pros). La forme des rangées (colis en précision, prix barré, « dès ») se juge dans Chrome.
 *
 * Les produits sont construits en mémoire : rien n'est lu ni écrit en base.
 *
 * Lancement : dev/test package=product file=ProductRecord
 */
class ProductRecordTest extends \Test {

	private function getProduct(string $unit = 'kg'): Product {

		return new Product([
			'unit' => new Unit(['id' => 1, 'fqn' => $unit]),
			'privateStep' => NULL,
			'proStep' => NULL,
		]);

	}

	public function testPrivateStep(): void {

		$eProduct = $this->getProduct();

		$eProduct['privateStep'] = 0.25;
		$this->assertEquals(0.25, ProductUi::getStepDisplayed($eProduct, 'private'), 'un multiple de 0,25 kg se montre');

		$eProduct['privateStep'] = 1.0;
		$this->assertEquals(1.0, ProductUi::getStepDisplayed($eProduct, 'private'), 'au kilo, 1 kg n\'est pas le multiple par défaut');

		$eProduct['privateStep'] = 0.5;
		$this->assertEquals(NULL, ProductUi::getStepDisplayed($eProduct, 'private'), 'au kilo, 0,5 kg est le multiple par défaut');

		$eProduct['privateStep'] = NULL;
		$this->assertEquals(NULL, ProductUi::getStepDisplayed($eProduct, 'private'), 'sans multiple, rien à montrer');

	}

	public function testProStep(): void {

		$eProduct = $this->getProduct();

		$eProduct['proStep'] = 1.0;
		$this->assertEquals(NULL, ProductUi::getStepDisplayed($eProduct, 'pro'), '1 est le multiple pro par défaut');

		$eProduct['proStep'] = 5.0;
		$this->assertEquals(5.0, ProductUi::getStepDisplayed($eProduct, 'pro'), 'un multiple pro de 5 se montre');

		$eProduct['proStep'] = NULL;
		$this->assertEquals(NULL, ProductUi::getStepDisplayed($eProduct, 'pro'), 'sans multiple, rien à montrer');

	}

	public function testGram(): void {

		$eProduct = $this->getProduct('gram');

		$eProduct['privateStep'] = 100.0;
		$this->assertEquals(NULL, ProductUi::getStepDisplayed($eProduct, 'private'), 'au gramme, 100 g est le multiple par défaut');

		$eProduct['privateStep'] = 250.0;
		$this->assertEquals(250.0, ProductUi::getStepDisplayed($eProduct, 'private'), 'au gramme, 250 g se montre');

	}

	public function testUnitWithoutDefault(): void {

		$eProduct = $this->getProduct();
		$eProduct['unit'] = new Unit();

		$eProduct['privateStep'] = 1.0;
		$this->assertEquals(NULL, ProductUi::getStepDisplayed($eProduct, 'private'), 'sans unité, le multiple par défaut est 1');

		$eProduct['privateStep'] = 0.5;
		$this->assertEquals(0.5, ProductUi::getStepDisplayed($eProduct, 'private'), 'sans unité, 0,5 se montre');

	}

	/**
	 * Sans le droit d'écrire, ici faute d'une structure que la personne gère, l'interrupteur ne porte pas la route qui
	 * changerait l'état, et il est verrouillé, comme celui d'un client. C'est un contrat de comportement, pas une forme
	 * d'écran.
	 */
	public function testToggleWithoutWrite(): void {

		$eProduct = new Product([
			'id' => 1,
			'structure' => new \structure\Structure(),
			'status' => Product::ACTIVE
		]);

		$this->assertFalse($eProduct->canWrite(), 'sans structure gérée, pas de droit d\'écrire');

		$switch = new ProductUi()->toggle($eProduct, words: TRUE);

		$this->assertFalse(str_contains($switch, 'data-ajax'), 'aucune route sur un interrupteur sans droit');
		$this->assertTrue(str_contains($switch, ' disabled'), 'l\'interrupteur sans droit est verrouillé');

	}

}
?>
