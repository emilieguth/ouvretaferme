<?php
namespace external;

/**
 * c1 refusé : le produit créé depuis une ligne (R-17) n'est associé que s'il est créé, et s'il passe le
 * contrôle d'un produit choisi (`Line::properties()`). Une référence déjà prise est refusée par
 * `ProductLib::create()` sans lever ; un profil qu'aucune ligne ne reçoit ne se voit qu'une fois le
 * produit en base. Dans les deux cas, la ligne garde ce qu'elle avait.
 *
 * ⚠️ `LineLib::createProduct()` annule par `rollBack()`, qui remet la pile du serveur à 0 quel que soit
 * l'étage (`framework/core/Module.php`) : la transaction du test et son décor sont défaits avec lui. Le
 * cas vérifie le nom du refus, que plus aucune transaction n'est ouverte et qu'aucun produit n'est resté
 * en base, d'où `CLOSED_BY_TEST` et la classe à part (précédent : `ImportRollBack.t.php`).
 *
 * Lancement : dev/test package=external file=LineCreateProduct
 */
class LineCreateProductTest extends ImportFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	public function testReferenceDuplicate(): void {

		$this->setClock(self::NOW);

		$reference = 'SCALE'.uniqid();

		$eProductExisting = $this->createProduct('Aubergine existante '.uniqid());

		$eProductExisting = \product\ProductLib::getById($eProductExisting['id']);
		$eProductExisting['reference'] = $reference;
		\product\ProductLib::update($eProductExisting, ['reference']);

		$name = 'Aubergine créée '.uniqid();

		$this->assertRefused(
			$this->getLineAssociated(),
			$this->getProduct($name, \product\Product::PLANT) + ['reference' => $reference],
			'Product::reference.duplicate'
		);

		$this->assertEquals(0, \product\Product::model()->whereName($name)->count(), 'un produit refusé reste en base');

	}

	public function testProfileService(): void {

		$this->setClock(self::NOW);

		$name = 'Service créé '.uniqid();

		$this->assertRefused(
			$this->getLineAssociated(),
			$this->getProduct($name, \product\Product::SERVICE),
			'Line::product.check'
		);

		$this->assertEquals(0, \product\Product::model()->whereName($name)->count(), 'le produit refusé à l\'association reste en base');

	}

	/**
	 * Une ligne déjà associée, pour qu'un refus qui l'écraserait se voie avant l'annulation.
	 */
	private function getLineAssociated(): Line {

		$eDocument = $this->createDocument(settled: FALSE);

		$eLine = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === 'Aubergine Violette')->first();
		$eLine['document'] = $this->getDocument($eDocument);

		$eLine->build(LineLib::getPropertiesUpdate('product'), ['product' => $this->createProduct('Aubergine associée '.uniqid())['id']], new \PropertyList('update'));
		LineLib::associate($eLine, 'product');

		return $eLine;

	}

	private function getProduct(string $name, string $profile): array {

		return [
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => $profile,
			'name' => $name,
			'unit' => \product\UnitLib::getOneByStructure($this->eStructure, 'kg'),
			'plant' => new \plant\Plant(),
			'variantOf' => new \product\Product(),
			'duplicateOf' => new \product\Product(),
			'cProductVariant' => new \Collection(),
			'vat' => 2,
			'organic' => \product\Product::NO,
			'qualities' => new \Set([]),
			'private' => TRUE,
			'privatePrice' => 3.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		];

	}

	private function assertRefused(Line $eLine, array $product, string $failExpected): void {

		$productAssociated = $eLine['product']['id'];

		// Sans build() : le produit est celui qu'un formulaire valide posterait, le test éprouve ce que
		// createProduct() fait d'un refus qui ne tient pas à la saisie
		$eProduct = new \product\Product($product);

		$fw = new \FailWatch();

		try {

			LineLib::createProduct($eLine, $eProduct);

			$this->assertFail('le produit a été créé et associé');

		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has($failExpected), 'refus inattendu : '.$fw);
		$this->assertFalse(\product\Product::model()->inTransaction(), 'le refus n\'a pas défait la transaction');
		$this->assertEquals($productAssociated, $eLine['product']['id'], 'la ligne a perdu son produit en mémoire');

	}

}
?>
