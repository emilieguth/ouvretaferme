<?php
namespace external;

/**
 * Un produit que l'import cite, par une ligne ou par une correspondance retenue, passe en supprimé au lieu de
 * partir de la base : la ligne le lit alors désactivé et le nomme (R-13), et la correspondance ne désigne pas
 * une ligne absente, dont le profil manquerait à `Line::acceptProfile()`.
 *
 * Lancement : dev/test package=external file=ProductDelete
 */
class ProductDeleteTest extends ImportFixtureTest {

	public function testCitedByLine(): void {

		$this->setClock(self::NOW);

		$eProduct = $this->createProduct('Carotte cave');

		$eDocument = $this->createDocument();
		$this->associate($eDocument, ['Carotte Conservation' => $eProduct]);

		$this->delete($eProduct);

		$this->assertEquals(\product\Product::DELETED, $this->getStatus($eProduct), 'le produit d\'une ligne reste en base');

		$eLine = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === 'Carotte Conservation')->first();

		$this->assertTrue($eLine['product']->empty(), 'la ligne se lit à associer');
		$this->assertEquals($eProduct['id'], $eLine['eProductDisabled']['id'], 'la ligne nomme le produit supprimé');

	}

	public function testCitedByMapping(): void {

		$this->setClock(self::NOW);

		$eProduct = $this->createProduct('Carotte cave');

		$eMapping = new Mapping([
			'number' => '14',
			'label' => 'Carotte Conservation',
			'product' => $eProduct
		]);

		Mapping::model()->insert($eMapping);

		$this->delete($eProduct);

		$this->assertEquals(\product\Product::DELETED, $this->getStatus($eProduct), 'le produit d\'une correspondance reste en base');

		// La relecture de l'écran « Ventes à importer » applique la correspondance au document neuf
		$eDocument = $this->createDocument();
		$eLine = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === 'Carotte Conservation')->first();

		$this->assertTrue($eLine['product']->empty(), 'la correspondance vers un produit supprimé ne s\'applique pas');

	}

	public function testNotCited(): void {

		$eProduct = $this->createProduct('Carotte cave');

		$this->delete($eProduct);

		$this->assertTrue($this->getStatus($eProduct) === NULL, 'un produit que l\'import ne cite pas part de la base');

	}

	private function delete(\product\Product $eProduct): void {

		\product\ProductLib::delete(\product\Product::model()
			->select(['id', 'structure', 'profile', 'variantOf', 'variants'])
			->whereId($eProduct['id'])
			->get());

	}

	private function getStatus(\product\Product $eProduct): ?string {

		return \product\Product::model()
			->whereId($eProduct['id'])
			->getValue('status');

	}

}
?>
