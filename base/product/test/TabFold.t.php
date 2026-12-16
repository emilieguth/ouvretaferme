<?php
namespace product;

/**
 * Lot T4 ter du chantier production-finir : les catégories et les catalogues gardent un onglet chacun,
 * quel que soit leur nombre. La rangée se replie seule en onglet-menu quand elle déborde
 * (`tabs-h-fold`, `Lime.TabFold`), ce qui ne se décide qu'à l'écran : le serveur ne pose plus de seuil
 * au-delà duquel il rendait un bouton de menu (`btn-group`) à la place de la rangée. Ce sont des
 * onglets de tête (`\main\DesignUi::getPageTabs()`), dont le repli se pose sur `tabs-page-head`.
 *
 * Les deux rangées sont rendues par des méthodes protégées de leur UI, appelées ici par réflexion sur
 * des éléments construits en mémoire : rien n'est lu ni écrit en base.
 *
 * Lancement : dev/test package=product file=TabFold
 */
class TabFoldTest extends \Test {

	private function render(object $ui, string $method, mixed ...$arguments): string {
		return new \ReflectionMethod($ui, $method)->invoke($ui, ...$arguments);
	}

	public function testCategoriesFold(): void {

		$cCategory = new \Collection();
		$products = [];

		foreach(range(1, 12) as $id) {
			$cCategory[$id] = new Category(['id' => $id, 'name' => 'Catégorie '.$id, 'icon' => NULL]);
			$products[$id] = $id;
		}

		$products[''] = 3;

		$search = new \Search(['category' => $cCategory[2]]);

		$html = $this->render(new ProductUi(), 'getCategories', $cCategory, $products, $search);

		$this->assertTrue(str_contains($html, 'tabs-h-fold'), 'la rangée se replie quand elle déborde');
		$this->assertEquals(1, substr_count($html, 'class="tab-item selected"'), 'la catégorie cherchée est l\'onglet ouvert');

	}

	public function testCatalogsFold(): void {

		$cCatalog = new \Collection();
		$products = [];

		foreach(range(1, 12) as $id) {
			$cCatalog[$id] = new \catalog\Catalog(['id' => $id, 'name' => 'Catalogue '.$id, 'type' => \catalog\Catalog::PRIVATE]);
			$products[$id] = $id;
		}

		$html = $this->render(new \catalog\CatalogUi(), 'getCatalogs', $cCatalog, $products, $cCatalog[5]);

		$this->assertTrue(str_contains($html, 'tabs-h-fold'), 'la rangée se replie quand elle déborde');
		$this->assertEquals(1, substr_count($html, 'class="tab-item selected"'), 'le catalogue choisi est l\'onglet ouvert');

	}

}
?>
