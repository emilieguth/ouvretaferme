<?php
namespace product;

/**
 * Le drapeau `Feature::hasBaskets`, qui ouvre l'entrée Paniers du menu des ventes, suit les paniers actifs de la
 * structure : ProductLib le recalcule à la création d'un panier, à chaque changement de type ou de statut, et à la
 * suppression d'un panier.
 *
 * Tout se pose dans la transaction, sur la F2, avec la F3 pour seconde structure.
 *
 * Lancement : dev/test package=product file=FeatureBaskets
 */
class FeatureBasketsTest extends \catalog\CatalogFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	const STRUCTURE_OTHER = \structure\FixtureLib::F3;

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	public function setUp(): void {

		parent::setUp();

		// Le décor ne porte aucun panier : le drapeau part éteint, quelle que soit la base
		$this->setFeature($this->eStructure, FALSE);
		$this->setFeature(\structure\StructureLib::getById(self::STRUCTURE_OTHER), FALSE);

	}

	/**
	 * Le rollback ne défait pas la mémoïsation de `conf()`, qui garde ce qu'elle a lu dans la transaction.
	 */
	public function tearDown(): void {

		parent::tearDown();

		\structure\FeatureLib::forget($this->eStructure);
		\structure\FeatureLib::forget(\structure\StructureLib::getById(self::STRUCTURE_OTHER));

	}

	private function setFeature(\structure\Structure $eStructure, bool $value): void {

		\structure\FeatureLib::updateFeature($eStructure, 'hasBaskets', $value);

	}

	private function hasBaskets(\structure\Structure $eStructure): bool {

		return $eStructure->conf(\structure\Feature::class)['hasBaskets'];

	}

	private function createBasket(string $name, array $properties = []): Product {

		return $this->createProduct($name, $properties + [
			'profile' => Product::BASKET,
			'compositionVisibility' => Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
		]);

	}

	private function write(Product $eProduct, array $values): void {

		$eProduct->merge($values);

		$this->inStructure($eProduct['structure'], fn() => ProductLib::update($eProduct, array_keys($values)));

	}

	public function testCreate(): void {

		$this->createBasket('zz Colis', ['profile' => Product::COMPOSITION]);
		$this->assertFalse($this->hasBaskets($this->eStructure), 'un produit composé n\'allume rien');

		$this->createBasket('zz Panier inactif', ['status' => Product::INACTIVE]);
		$this->assertFalse($this->hasBaskets($this->eStructure), 'ni un panier né désactivé');

		$this->createBasket('zz Panier');
		$this->assertTrue($this->hasBaskets($this->eStructure), 'un panier actif l\'allume');

		$this->assertFalse($this->hasBaskets(\structure\StructureLib::getById(self::STRUCTURE_OTHER)), 'chez lui seulement');

	}

	public function testStatus(): void {

		$eProductA = $this->createBasket('zz Panier A');
		$eProductB = $this->createBasket('zz Panier B');

		$this->write($eProductA, ['status' => Product::INACTIVE]);
		$this->assertTrue($this->hasBaskets($this->eStructure), 'un autre panier reste actif');

		$this->write($eProductB, ['status' => Product::INACTIVE]);
		$this->assertFalse($this->hasBaskets($this->eStructure), 'plus aucun panier actif');

		$this->write($eProductA, ['status' => Product::ACTIVE]);
		$this->assertTrue($this->hasBaskets($this->eStructure), 'une réactivation le rallume');

	}

	public function testProfile(): void {

		$eProduct = $this->createBasket('zz Colis', ['profile' => Product::COMPOSITION]);

		$this->write($eProduct, ['profile' => Product::BASKET]);
		$this->assertTrue($this->hasBaskets($this->eStructure), 'un produit composé devenu panier');

		$this->write($eProduct, ['profile' => Product::COMPOSITION]);
		$this->assertFalse($this->hasBaskets($this->eStructure), 'un panier redevenu produit composé');

	}

	public function testDelete(): void {

		$eProduct = $this->createBasket('zz Panier');

		$this->inStructure($eProduct['structure'], fn() => ProductLib::delete($eProduct));

		$this->assertTrue(Product::model()->whereId($eProduct)->exists() === FALSE, 'le panier jamais vendu quitte la base');
		$this->assertFalse($this->hasBaskets($this->eStructure), 'et le drapeau s\'éteint');

	}

	public function testOtherWritesKeepTheFlag(): void {

		$eProduct = $this->createBasket('zz Panier');

		// Une écriture qui ne touche ni le type ni le statut ne relit pas les paniers
		$this->setFeature($this->eStructure, FALSE);
		$this->write($eProduct, ['name' => 'zz Panier renommé']);

		$this->assertFalse($this->hasBaskets($this->eStructure), 'le drapeau n\'est pas relu');

	}

}
?>
