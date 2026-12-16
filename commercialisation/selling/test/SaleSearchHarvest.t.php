<?php
namespace selling;

/**
 * Le champ vide qui lit une récolte trouve aussi les produits dont le nom commence par la frappe : « courges et pot »
 * nomme la courge, et Courges et potimarrons se propose en vente à la suite, qu'Entrée ne prend pas à la place de la
 * récolte (HN-B126).
 */
class SaleSearchHarvestTest extends \entry\EntryFixtureTest {

	private function search(string $text): array {

		$cElement = new \Collection();
		$readings = [];

		$reading = \entry\EntryLib::read($this->eStructure, $text, [], $cElement, $readings);

		$search = \entry\EntryLib::search($this->eStructure, $text, ['cell' => NULL], $reading, $readings);

		$families = array_values(array_filter($search['families'], fn(array $family) => $family['intention'] === 'sale'));

		$results = \entry\EntryUi::getResults($this->eStructure, $reading, $cElement, [], search: $search);
		$resultsSale = array_values(array_filter($results, fn(array $result) => str_starts_with((string)($result['value'] ?? ''), 'search:sale:')));

		return [$reading, $families[0] ?? NULL, $resultsSale];

	}

	private function createProduct(string $name): \product\Product {

		$vat = array_search(5.5, \product\ProductSetting::getVatRates($this->eStructure));

		// Sans `build()` : il vérifierait un produit posté depuis son formulaire, alors que le décor fixe lui-même le
		// nom qu'il veut trouver et rien d'autre ne compte ici.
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
			'pro' => FALSE,
			'proPrice' => NULL,
			'proPackaging' => NULL,
		]);

		\product\ProductLib::create($eProduct);

		return $eProduct;

	}

	public function testProductAfterPlant(): void {

		$this->createCultivationInPhase(TRUE);

		$ePlant = $this->getPlant();
		$name = implode(' ', \entry\EntryLib::split($ePlant['name']));

		$eProduct = $this->createProduct($ePlant['name'].' et potimarrons');

		[$reading, $family, $resultsSale] = $this->search($name.' et pot');

		$this->assertEquals(['harvest', $ePlant['id']], [$reading['intention'], $reading['object']['id']], 'la frappe lit la récolte de l\'espèce');
		$this->assertTrue($family !== NULL and $family['cElementSearched']->offsetExists($eProduct['id']), 'le produit se propose en vente à la suite');
		$this->assertEquals([TRUE], array_values(array_unique(array_map(fn(array $result) => $result['explicit'] ?? FALSE, $resultsSale))), 'Entrée ne passe pas de la récolte à la vente : le produit ne se prend qu\'en le visant');

		[$reading, $family, $resultsSale] = $this->search($name.' ');

		$this->assertEquals([NULL, TRUE], [$reading['refusal'], $family !== NULL], 'l\'espèce nommée attend sa quantité, et le produit se trouve aussi');
		$this->assertEquals([TRUE], array_values(array_unique(array_map(fn(array $result) => $result['explicit'] ?? FALSE, $resultsSale))), 'Entrée attend la quantité, sans prendre le produit');

		[$reading, $family] = $this->search($name.' 3 kg');

		$this->assertEquals('harvest', $reading['intention']);
		$this->assertEquals(NULL, $family, 'une quantité ne commence aucun nom de produit');

	}

}
?>
