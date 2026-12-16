<?php
namespace product;

/**
 * Le type Panier : un panier est un produit composé de type basket, lu par Product::isBasket() et
 * listé par ProductLib::getBasketsByStructure(). Product::isComposed() couvre les deux types. Aucun
 * produit ne devient composé après sa création, mais un produit composé peut devenir un panier et
 * l'inverse (Product::getWriteProfiles()).
 *
 * Tout se pose dans la transaction, sur la F2, avec la F3 pour seconde structure.
 *
 * Lancement : dev/test package=product file=BasketType
 */
class BasketTypeTest extends \catalog\CatalogFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	const STRUCTURE_OTHER = \structure\FixtureLib::F3;

	const VAT = 'FR_VAT_NORMAL';

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	public function testIsBasket(): void {

		$this->assertTrue(new Product(['profile' => Product::BASKET])->isBasket());
		$this->assertFalse(new Product(['profile' => Product::COMPOSITION])->isBasket(), 'un produit composé');
		$this->assertFalse(new Product(['profile' => Product::PLANT])->isBasket());

	}

	public function testIsComposed(): void {

		$this->assertTrue(new Product(['profile' => Product::BASKET])->isComposed());
		$this->assertTrue(new Product(['profile' => Product::COMPOSITION])->isComposed());
		$this->assertFalse(new Product(['profile' => Product::PLANT])->isComposed());

	}

	/**
	 * Un produit composé ou un panier ne prend pas de variante, ni par le premier geste, ni par un rattachement, ni par
	 * une adresse forgée vers une famille qui en porte déjà (retour du 2026-12-05).
	 */
	public function testNoVariant(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		foreach([Product::COMPOSITION, Product::BASKET] as $profile) {

			$eProduct = new Product(['structure' => $eStructure, 'profile' => $profile, 'variantOf' => new Product(), 'variants' => 0, 'status' => Product::ACTIVE]);
			$this->assertFalse($eProduct->acceptEnableVariants(), $profile.' : aucune première variante');

			$eProduct['variants'] = 2;
			$this->assertFalse($eProduct->acceptAttachVariant(), $profile.' : aucun rattachement à une famille existante');
			$this->assertFalse(new Product(['structure' => $eStructure, 'profile' => $profile, 'variants' => 0])->acceptVariantOf($eProduct), $profile.' : aucune variante neuve dans une famille existante');

		}

		$eProduct = new Product(['structure' => $eStructure, 'profile' => Product::OTHER, 'variantOf' => new Product(), 'variants' => 0, 'status' => Product::ACTIVE]);
		$this->assertTrue($eProduct->acceptEnableVariants(), 'un autre produit prend toujours des variantes');

	}

	public function testAccountingProfile(): void {

		$this->assertEquals(Product::COMPOSITION, Product::getAccountingProfile(Product::BASKET), 'un panier garde le compte des produits composés');
		$this->assertEquals(Product::PLANT, Product::getAccountingProfile(Product::PLANT));
		$this->assertTrue(in_array(Product::BASKET, Product::getProfilesByAccounting([Product::COMPOSITION]), TRUE));

	}

	public function testWriteProfilesAtCreation(): void {

		$profiles = new Product()->getWriteProfiles();

		$this->assertTrue(in_array(Product::COMPOSITION, $profiles), 'un produit neuf peut naitre composé');
		$this->assertTrue(in_array(Product::BASKET, $profiles), 'un produit neuf peut naitre panier');
		$this->assertTrue(in_array(Product::PLANT, $profiles));

	}

	public function testWriteProfilesOnUpdate(): void {

		$eProductPlant = new Product(['id' => 1, 'profile' => Product::PLANT]);
		$this->assertFalse(in_array(Product::COMPOSITION, $eProductPlant->getWriteProfiles()), 'un produit existant ne devient pas composé');
		$this->assertFalse(in_array(Product::BASKET, $eProductPlant->getWriteProfiles()), 'ni panier');
		$this->assertTrue(in_array(Product::FOOD, $eProductPlant->getWriteProfiles()));

		$eProductComposition = new Product(['id' => 1, 'profile' => Product::COMPOSITION]);
		$this->assertEquals(Product::COMPOSED, $eProductComposition->getWriteProfiles(), 'un produit composé devient un panier, et rien d\'autre');

		$eProductBasket = new Product(['id' => 1, 'profile' => Product::BASKET]);
		$this->assertEquals(Product::COMPOSED, $eProductBasket->getWriteProfiles(), 'un panier redevient un produit composé, et rien d\'autre');

	}

	public function testBasketsByStructure(): void {

		$eProductBasket = $this->createComposition('Panier du décor B', $this->eStructure);
		$eProductBasketFirst = $this->createComposition('Panier du décor A', $this->eStructure);
		$eProductInactive = $this->createComposition('Panier du décor désactivé', $this->eStructure, Product::INACTIVE);
		$eProductForeign = $this->createComposition('Panier du décor ailleurs', new \structure\Structure(['id' => self::STRUCTURE_OTHER]));
		$eProductPlant = $this->createProduct('Légume du décor');
		$eProductComposition = $this->createComposition('Colis du décor', $this->eStructure, profile: Product::COMPOSITION);

		$cProduct = ProductLib::getBasketsByStructure($this->eStructure);

		$this->assertTrue($cProduct->offsetExists($eProductBasket['id']));
		$this->assertTrue($cProduct->offsetExists($eProductBasketFirst['id']));
		$this->assertFalse($cProduct->offsetExists($eProductInactive['id']), 'un panier désactivé');
		$this->assertFalse($cProduct->offsetExists($eProductForeign['id']), 'un panier d\'une autre structure');
		$this->assertFalse($cProduct->offsetExists($eProductPlant['id']), 'un produit qui n\'est pas composé');
		$this->assertFalse($cProduct->offsetExists($eProductComposition['id']), 'un produit composé qui n\'est pas un panier');

		$names = $cProduct->getColumn('name');
		$this->assertTrue(array_search('Panier du décor A', $names) < array_search('Panier du décor B', $names), 'paniers par nom');

	}

	protected function createComposition(string $name, \structure\Structure $eStructure, string $status = Product::ACTIVE, string $profile = Product::BASKET): Product {

		return $this->createProduct($name, [
			'structure' => $eStructure,
			'status' => $status,
			'profile' => $profile,
			'distribution' => NULL,
			'unit' => $this->getUnitPiece(),
			'plant' => NULL,
			'pro' => FALSE,
			'proPrice' => NULL,
			'compositionVisibility' => Product::PUBLIC,
		]);

	}

}
