<?php
namespace product;

/**
 * La recherche par nom de la liste des produits (`ProductLib::applySearch()`) cherche chaque mot
 * tapé dans le nom ou dans la variété, comme la liste écrit « Nom / Variété ».
 *
 * Isolation : \dev\ApiTest ouvre une transaction par méthode et l'annule en tearDown(). L'unité,
 * la TVA et l'administrateur en ligne viennent du décor `CatalogFixtureTest`.
 *
 * Lancement : dev/test package=product file=ProductNameSearch
 */
class ProductNameSearchTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	private function create(string $name, string $variety): Product {

		$eProduct = new Product([
			'structure' => $this->eStructure,
			'status' => Product::ACTIVE,
			'profile' => Product::PLANT,
			'organic' => $this->eStructure['organic'],
			'qualities' => $this->eStructure['qualities'],
			'vat' => ProductLib::getDefaultVat($this->eStructure),
			'private' => TRUE,
			'pro' => TRUE,
			'unit' => new Unit(),
			'duplicateOf' => new Product()
		]);

		$input = [
			'unit' => $this->getUnitKg()['id'], 'name' => $name, 'category' => '', 'profile' => Product::PLANT,
			'reference' => '', 'compositionVisibility' => '', 'plant' => '', 'variety' => $variety, 'packaging' => '',
			'ingredients' => '', 'frozen' => '', 'allergens' => '', 'distribution' => Product::PRODUCTION, 'origin' => '',
			'additional' => '', 'description' => '', 'organic' => Product::NO, 'qualities' => [], 'duplicateOf' => '',
			'pro' => 1, 'private' => 1, 'proOrPrivate' => '',
			'proPrice' => 15.0, 'proPriceDiscount' => '', 'proPackaging' => '', 'privatePrice' => 20.0,
			'privatePriceDiscount' => '', 'vat' => $this->getVat(), 'proOrPrivatePrice' => '',
			'proAccountNumber' => '', 'privateAccountNumber' => '', 'discountable' => 1
		];

		$fw = new \FailWatch();

		$eProduct->build(ProductLib::getPropertiesCreate()($eProduct), $input, new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ProductLib::create($eProduct);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return ProductLib::getById($eProduct['id']);

	}

	private function getListIds(string $name): array {

		return ProductLib::getByStructure($this->eStructure, search: new \Search(['name' => $name]))->getIds();

	}

	/** Un mot de la variété seul trouve le produit, et pas un produit d'une autre variété. */
	public function testSearchFindsTheVariety(): void {

		$eProductChard = $this->create('Zzblette', 'Cardes Zzjessica');
		$eProductCarrot = $this->create('Zzcarotte', 'Zznantaise');

		$ids = $this->getListIds('Zzjessica');

		$this->assertTrue(in_array($eProductChard['id'], $ids), 'la variété n\'est pas cherchée');
		$this->assertFalse(in_array($eProductCarrot['id'], $ids), 'un produit d\'une autre variété est trouvé');

	}

	/** Le nom et la variété se cherchent ensemble, dans n'importe quel ordre. */
	public function testSearchCombinesNameAndVariety(): void {

		$eProductChard = $this->create('Zzblette', 'Cardes Zzjessica');

		$this->assertTrue(in_array($eProductChard['id'], $this->getListIds('Zzblette Zzjessica')));
		$this->assertTrue(in_array($eProductChard['id'], $this->getListIds('zzjessica  ZZBLETTE')));

	}

	/** Chaque mot tapé est exigé : un mot que le produit ne porte pas l'écarte. */
	public function testSearchRequiresEveryWord(): void {

		$this->create('Zzblette', 'Cardes Zzjessica');
		$this->create('Zzcarotte', 'Zznantaise');

		$this->assertEquals([], $this->getListIds('Zzblette Zznantaise'));
		$this->assertEquals(0, array_sum(ProductLib::countByStructure($this->eStructure, new \Search(['name' => 'Zzblette Zznantaise']))));

	}

	/** Ce que la recherche trouvait déjà, elle le trouve encore : le nom entier, espaces compris. */
	public function testSearchStillFindsTheName(): void {

		$eProductTomato = $this->create('Zztomate ancienne', 'Cœur de bœuf');

		$this->assertTrue(in_array($eProductTomato['id'], $this->getListIds('Zztomate ancienne')));
		$this->assertTrue(in_array($eProductTomato['id'], $this->getListIds('zztomate cœur de bœuf')));

	}

	/** La variété d'une variante remonte sa famille, comme son nom. */
	public function testSearchByVarietyOfAVariantRaisesItsPrincipal(): void {

		$eProductFirst = $this->create('Zzblette', 'Cardes Zzjessica');

		$eProductPrincipal = VariantLib::enable($eProductFirst, Product::VARIANT);

		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation des variantes refusée');

		$this->assertEquals([$eProductPrincipal['id']], $this->getListIds('Zzjessica'));

	}

}
?>
