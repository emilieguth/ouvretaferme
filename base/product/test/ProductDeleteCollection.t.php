<?php
namespace product;

/**
 * La suppression de produits depuis la barre de sélection de la liste (`product:doDeleteCollection`).
 *
 * Chaque produit passe par `ProductLib::delete()`, qui le retire de la base ou le passe en DELETED s'il a servi. Une
 * sélection qui porte un produit que `acceptDelete()` refuse, une famille qui a des variantes, est refusée en entier, et
 * rien n'est supprimé.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=product file=ProductDeleteCollection
 */
class ProductDeleteCollectionTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	/** L'action que lève la route, ou `aucune action`. */
	private function post(array $ids): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], ['ids' => $ids], ['ids' => $ids]];

		$level = ob_get_level();
		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'product/product:doDeleteCollection'), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			while(ob_get_level() > $level) {
				ob_end_clean();
			}
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/** L'état du produit en base, `absent` quand la ligne est partie. */
	private function status(Product $eProduct): string {

		return Product::model()
			->select(['status'])
			->whereId($eProduct['id'])
			->get()['status'] ?? 'absent';

	}

	public function testDeleteCollection(): void {

		$this->setAdminOnline();

		$eProduct = $this->createProduct('Radis rond');
		$eProductOther = $this->createProduct('Radis long');

		$this->assertEquals(\ReloadAction::class, $this->post([$eProduct['id'], $eProductOther['id']]), 'la suppression est acceptée');

		$this->assertEquals('absent', $this->status($eProduct), 'le premier produit, jamais vendu, quitte la base');
		$this->assertEquals('absent', $this->status($eProductOther), 'le second aussi');

	}

	public function testFamilyRefused(): void {

		$this->setAdminOnline();

		$eProduct = $this->createProduct('Radis rond');
		$eProductFamily = $this->createProduct('Radis mélange');

		// Une famille qui a une variante, posée sans créer la variante : seul le compteur compte pour acceptDelete()
		Product::model()->update($eProductFamily, ['variants' => 1]);

		$this->assertEquals(\NotExpectedAction::class, $this->post([$eProduct['id'], $eProductFamily['id']]), 'une sélection qui porte une famille avec variantes est refusée');

		$this->assertEquals(Product::ACTIVE, $this->status($eProduct), 'le produit seul reste');
		$this->assertEquals(Product::ACTIVE, $this->status($eProductFamily), 'la famille aussi');

	}

}
