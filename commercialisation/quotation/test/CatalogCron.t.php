<?php
namespace quotation;

/**
 * Chaque appel de updateCatalogPrices() balaie les ventes de toutes les
 * structures (environ 45 s sur la copie de prod) : trois appels dans ce fichier.
 *
 * Photographie du cron des prix catalogue de la mercuriale
 * (quotation/page/cron/catalog.p.php → ProductLib::updateCatalogPrices()) et du
 * détachement d'un produit (QuotationLib::detachProduct()), sur un rattachement posé
 * par le décor : le produit du décor, rattaché à la cotation partagée « Courgette verte »
 * et vendu du jour pour assez que la structure compte parmi les actives du calcul
 * (`ProductLib::STRUCTURE_MINIMUM` sur `STRUCTURE_DAYS`) et le produit parmi les vendus.
 *
 * Écrit sur l'existant avant le chantier variantes-de-produits, à rejouer avant
 * chaque lot.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Aucun
 * rollBack() dans les Libs de quotation.
 *
 * Lancement : dev/test package=quotation file=CatalogCron
 */
class CatalogCronTest extends \catalog\CatalogFixtureTest {

	const STRUCTURE = 7;

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	/**
	 * Le rattachement du décor, et ce qui rend son prix calculable : une vente livrée du jour
	 * dont le montant net, remise du client déduite, dépasse le seuil d'activité de la structure.
	 */
	private function createAttachmentSold(): Product {

		$eQuotationProduct = $this->getQuotationProduct();

		$eSale = $this->createSale();
		$this->createItem($eSale, $this->getProduct(), 50.0, $this->getProduct()['privatePrice']);

		return $this->getAttachment($eQuotationProduct['product']['id']);

	}

	private function getAttachment(int $product): Product {

		return Product::model()
			->select(Product::getSelection() + [
				'quotation' => ['id', 'unit' => ['id', 'fqn']],
				// ⚠️ Recopie de la sélection de `ProductLib::updateCatalogPrices()` : elle doit lui
				// rester identique, sans quoi le calcul reçoit ici un élément que la production ne
				// lui donne jamais. `variantOf` y est entrée le 2026-09-07 avec le repli d'offre sur
				// le contenant, et en est repartie le 2026-09-08 avec lui ; l'oubli s'est
				// vu tout de suite les deux fois — c'est ce qu'on attend.
				'product' => ['id', 'privatePrice', 'proPrice', 'unit' => ['id', 'fqn', 'singular']],
			])
			->whereStructure($this->eStructure)
			->whereProduct($product)
			->whereStatus(Product::ACCEPTED)
			->get();

	}

	/** Le calcul privé, atteint par réflexion comme dans les autres tests du package. */
	private function getCatalogPrices(Product $eQuotationProduct): array {

		$date = date('Y-m-d');

		$call = fn(string $method, array $arguments) => new \ReflectionMethod(ProductLib::class, $method)->invokeArgs(NULL, $arguments);

		return $call('getCatalogPrices', [
			$eQuotationProduct,
			$call('getActiveStructures', [$date]),
			$call('getSoldProducts', [$date]),
			$call('getOfferPrices', []),
		]);

	}

	/** Passe à blanc : les comptes sont cohérents et rien n'est écrit. */
	public function testDryRunWritesNothing(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$eQuotationProduct = $this->createAttachmentSold();
		$this->assertTrue($eQuotationProduct->notEmpty(), 'le rattachement du décor se relit');

		$stats = ProductLib::updateCatalogPrices(write: FALSE);

		$this->assertEquals(Product::model()->whereStatus(Product::ACCEPTED)->count(), $stats['lines']);
		$this->assertEquals($stats['lines'], $stats['priced'] + $stats['emptied']);
		$this->assertTrue($stats['written'] <= $stats['lines']);

		$eQuotationProductAfter = $this->getAttachment($this->getProduct()['id']);
		$this->assertEquals($eQuotationProduct['catalogPriceAt'], $eQuotationProductAfter['catalogPriceAt']);
		$this->assertEquals($eQuotationProduct['catalogPricePrivate'], $eQuotationProductAfter['catalogPricePrivate']);

	}

	/** Passe réelle : un prix faux est réécrit à la valeur calculée, daté du jour. */
	public function testWriteRecomputesPrices(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$eQuotationProduct = $this->createAttachmentSold();
		$prices = $this->getCatalogPrices($eQuotationProduct);

		$this->assertTrue($prices['private'] !== NULL or $prices['pro'] !== NULL, 'le produit du décor doit avoir un prix catalogue calculable');

		Product::model()->update($eQuotationProduct, ['catalogPricePrivate' => 0.01, 'catalogPricePro' => 0.01, 'catalogPriceAt' => '2020-01-01']);

		$stats = ProductLib::updateCatalogPrices();

		$this->assertTrue($stats['written'] >= 1);

		$eQuotationProductAfter = $this->getAttachment($this->getProduct()['id']);

		$this->assertEquals($prices['private'], $eQuotationProductAfter['catalogPricePrivate']);
		$this->assertEquals($prices['pro'], $eQuotationProductAfter['catalogPricePro']);
		$this->assertEquals(date('Y-m-d'), $eQuotationProductAfter['catalogPriceAt']);

	}

	/** Un rattachement sans vente récente n'a pas de prix catalogue. */
	public function testProductWithoutSalesIsEmptied(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$eProduct = $this->createProduct('Mercuriale sans vente');

		$eQuotationProduct = new Product([
			'structure' => $this->eStructure,
			'product' => $eProduct,
			'quotation' => $this->getQuotation(),
			'status' => Product::ACCEPTED,
			'catalogPricePrivate' => 9.99,
			'catalogPricePro' => 9.99,
		]);
		ProductLib::create($eQuotationProduct);

		$this->assertEquals(['private' => NULL, 'pro' => NULL], $this->getCatalogPrices($this->getAttachment($eProduct['id'])));

		ProductLib::updateCatalogPrices();

		$eQuotationProductAfter = $this->getAttachment($eProduct['id']);
		$this->assertEquals(NULL, $eQuotationProductAfter['catalogPricePrivate']);
		$this->assertEquals(NULL, $eQuotationProductAfter['catalogPricePro']);

	}

	/** Détachement à la suppression d'un produit : ses rattachements disparaissent. */
	public function testDetachProduct(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$eProduct = $this->getQuotationProduct()['product'];

		$this->assertTrue(Product::model()->whereProduct($eProduct)->count() >= 1);

		$detached = QuotationLib::detachProduct($eProduct);

		$this->assertTrue($detached >= 1);
		$this->assertEquals(0, Product::model()->whereProduct($eProduct)->count());
		$this->assertEquals(0, QuotationLib::detachProduct($eProduct), 'plus rien à détacher');

	}

}
?>
