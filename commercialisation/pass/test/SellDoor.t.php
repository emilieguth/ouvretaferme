<?php
namespace pass;

/**
 * Chaque porte qui pose un produit sur une ligne vendable le juge par `Product::acceptSell()`, sur
 * l'élément que sa propre sélection a chargé. Le produit arrive comme un POST ou un corps d'API le
 * poste, par son seul identifiant : c'est la sélection de la porte, et non celle du test, qui
 * doit porter chaque colonne que la règle lit. Le 2026-11-29, la règle a lu `profile` en plus de
 * `variants`, et la porte de l'offre de catalogue, qui ne chargeait que `variants`, levait au lieu
 * de juger (`POST catalogOffer`).
 *
 * Pour chaque porte : un produit ordinaire passe, ce qui fait lire la règle sur l'élément de la
 * porte, et c'est cette moitié qui garde la sélection. Le produit d'un abonnement est refusé, sans
 * exception ; seule l'offre de catalogue le refuse par la règle, les trois autres portes l'écartant
 * plus tôt sur son statut `SPECIAL` (`Item::product.loaded`, `whereStatus()` de la grille,
 * `pass\OfferLib::filterProducts()`).
 *
 * Portes : `catalog\Offer::product.check`, `selling\Grid::product.sellable`,
 * `selling\Item::product.sellable`, `pass\OfferProduct::product.owned`, et le menu d'une variante
 * de la fiche produit (`selling\ProductUi::getVariantEntries()`), sur les variantes que
 * charge la page (`VariantLib::getByVariantOf()`).
 *
 * Lancement : dev/test package=pass file=SellDoor
 */
class SellDoorTest extends PassFixtureTest {

	public function testCatalogOffer(): void {

		$build = function(int $productId): \FailWatch {

			$fw = new \FailWatch();

			$eOffer = new \catalog\Offer(['structure' => $this->eStructure]);
			$eOffer->build(['product'], ['product' => $productId], new \PropertyList('create'));

			return $fw;

		};

		$this->assertTrue($build($this->getProduct()['id'])->ok(), 'un produit ordinaire est accepté');

		$fw = $build($this->getProductPass()['id']);
		$this->assertTrue($fw->has('Offer::product.check'), json_encode($fw->get()));

	}

	public function testGrid(): void {

		$eCustomer = $this->getCustomer();

		$build = function(int $productId) use($eCustomer): \FailWatch {

			$fw = new \FailWatch();

			$eGrid = new \selling\Grid(['structure' => $this->eStructure]);
			$eGrid->build(\selling\GridLib::getPropertiesCreate(), [
				'customer' => $eCustomer['id'],
				'group' => '',
				'product' => $productId,
				'price' => 5.0,
				'priceDiscount' => ''
			], new \PropertyList('create'));

			return $fw;

		};

		$fw = $build($this->getProduct()['id']);
		$this->assertTrue($fw->ok(), 'un produit ordinaire est accepté : '.json_encode($fw->get()));

		$fw = $build($this->getProductPass()['id']);
		$this->assertTrue($fw->has('Grid::product.sellable'), json_encode($fw->get()));

	}

	public function testItem(): void {

		$eSale = $this->createSale(properties: ['preparationStatus' => \selling\Sale::DRAFT]);

		$build = function(\product\Product $eProduct) use($eSale): \FailWatch {

			$fw = new \FailWatch();

			\selling\ItemLib::buildFromInput($eSale, [
				'product' => [0 => $eProduct['id']],
				'nature' => [0 => \selling\Item::GOOD],
				'organic' => [0 => \product\Product::NO],
				'qualities' => [0 => []],
				'name' => [0 => $eProduct['name']],
				'packaging' => [0 => ''],
				'locked' => [0 => \selling\Item::PRICE],
				'unit' => [0 => ''],
				'unitPrice' => [0 => 3.0],
				'unitPriceDiscount' => [0 => ''],
				'number' => [0 => 1],
				'price' => [0 => ''],
				'vatRate' => [0 => 5.5]
			], TRUE);

			return $fw;

		};

		$fw = $build($this->getProduct());
		$this->assertTrue($fw->ok(), 'un produit ordinaire est accepté : '.json_encode($fw->get()));

		$fw = $build($this->getProductPass());
		$this->assertTrue($fw->has('Item::product.loaded'), json_encode($fw->get()));

	}

	public function testPassOfferProduct(): void {

		$build = function(\product\Product $eProduct): \FailWatch {

			$fw = new \FailWatch();

			OfferLib::buildProducts(new Offer(['structure' => $this->eStructure]), [$eProduct['id']], [$eProduct['id'] => 1]);

			return $fw;

		};

		$fw = $build($this->getProduct());
		$this->assertTrue($fw->ok(), 'un produit ordinaire est accepté : '.json_encode($fw->get()));

		$fw = $build($this->getProductPass());
		$this->assertTrue($fw->has('OfferProduct::product.owned'), json_encode($fw->get()));

	}

	public function testVariantMenu(): void {

		$eProductPrincipal = \product\VariantLib::enable(\product\ProductLib::getById($this->getProduct()['id']), \product\Product::VARIANT);
		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation des variantes refusée');

		$eProductPrincipal = \product\ProductLib::getById($eProductPrincipal['id']);

		// Ce que la fiche produit passe au menu (`product/page/product.p.php`, update)
		$cProductVariant = \product\VariantLib::getByVariantOf($eProductPrincipal);
		$this->assertEquals(1, $cProductVariant->count());

		$this->assertTrue(\selling\ProductUi::getVariantEntries($eProductPrincipal, $cProductVariant->first()) !== '', 'la variante vendable reçoit l\'entrée de prix personnalisé');

	}

	private function getProductPass(): \product\Product {

		$eProduct = \product\ProductLib::getById($this->createOffer()['product']['id']);

		$this->assertEquals(\product\Product::PASS, $eProduct['profile']);

		return $eProduct;

	}

}
?>
