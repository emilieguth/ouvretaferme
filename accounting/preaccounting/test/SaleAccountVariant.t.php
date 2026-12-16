<?php
namespace preaccounting;

/**
 * Le produit qui reçoit le compte posé depuis l'écran des ventes.
 *
 * Une variante ne porte aucun compte (`Product::VARIANT_FORBIDDEN`) : depuis le lot 0 des variantes
 * (31/08/2026), ses comptes sont ceux du produit principal. `getTargetsByCouples()` désignait pourtant
 * la variante elle-même, que `ProductLib::update()` refusait par `Product::variantForbidden` : le
 * concombre d'une structure ne pouvait recevoir aucun compte au cahier de caisse de septembre.
 *
 * Un produit supprimé refuse aussi l'écriture (`Product::acceptWrite()`), et le geste levait alors
 * « can not validate acceptUpdate » : une vente pro des courgettes de la même structure, le 01/09/2026, portait
 * un produit supprimé depuis. Le compte va alors sur l'article.
 *
 * Aucune écriture : tout se construit en mémoire, `getTargetsByCouples()` étant pure.
 *
 * Lancement : dev/test package=preaccounting file=SaleAccountVariant
 */
class SaleAccountVariantTest extends \Test {

	private const HEAD = 1000;
	private const VARIANT = 1001;

	public function testVariantTargetsItsHead(): void {

		$targets = SaleAccountLib::getTargetsFromItems($this->buildItems($this->buildHead(NULL)));

		$this->assertEquals([self::HEAD.'|privateAccountNumber'], array_keys($targets['products']), 'le compte va à la tête, jamais à la variante');
		$this->assertEquals([], $targets['items'], 'aucun article ne reçoit de surcharge');

	}

	public function testVariantOfHeadWithAccountTargetsTheItem(): void {

		$targets = SaleAccountLib::getTargetsFromItems($this->buildItems($this->buildHead('706')));

		$this->assertEquals([], $targets['products'], 'la tête porte déjà son compte, elle ne se réécrit pas');
		$this->assertEquals([self::VARIANT], array_keys($targets['items']), 'l\'article reçoit la surcharge, comme pour un produit sans variante');

	}

	public function testDeletedHeadTargetsTheItem(): void {

		$targets = SaleAccountLib::getTargetsFromItems($this->buildItems($this->buildHead(NULL, \product\Product::DELETED)));

		$this->assertEquals([], $targets['products'], 'une tête supprimée ne s\'écrit plus');
		$this->assertEquals([self::VARIANT], array_keys($targets['items']), 'l\'article reçoit le compte');

	}

	public function testDeletedProductTargetsTheItem(): void {

		$eItem = new \selling\Item([
			'id' => self::HEAD,
			'type' => \selling\Item::PRO,
			'product' => new \product\Product(['id' => self::HEAD, 'status' => \product\Product::DELETED, 'proAccountNumber' => NULL, 'privateAccountNumber' => NULL, 'variantOf' => new \product\Product()]),
		]);

		$targets = SaleAccountLib::getTargetsFromItems(new \Collection([self::HEAD => $eItem]));

		$this->assertEquals([], $targets['products'], 'un produit supprimé ne s\'écrit plus');
		$this->assertEquals([self::HEAD], array_keys($targets['items']), 'l\'article reçoit le compte');

	}

	private function buildHead(?string $privateAccountNumber, string $status = \product\Product::ACTIVE): \product\Product {
		return new \product\Product(['id' => self::HEAD, 'status' => $status, 'proAccountNumber' => NULL, 'privateAccountNumber' => $privateAccountNumber]);
	}

	private function buildItems(\product\Product $eProductHead): \Collection {

		$eItem = new \selling\Item([
			'id' => self::VARIANT,
			'type' => \selling\Item::PRIVATE,
			'product' => new \product\Product([
				'id' => self::VARIANT,
				'status' => \product\Product::ACTIVE,
				'proAccountNumber' => NULL,
				'privateAccountNumber' => NULL,
				'variantOf' => $eProductHead,
			]),
		]);

		return new \Collection([self::VARIANT => $eItem]);

	}

}
?>
