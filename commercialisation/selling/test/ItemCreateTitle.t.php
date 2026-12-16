<?php
namespace selling;

/**
 * Les intertitres de catégorie du panneau d'ajout de produits et le critère « Catégorie » qui les suit
 * (chantier paniers, lot L0c, retours de recette du 2026-09-19).
 *
 * Ce que ce fichier garde, côté rendu :
 *  - une liste dont tous les produits sont sans catégorie n'a aucun intertitre ni critère ;
 *  - une liste qui mêle une catégorie et des produits sans catégorie porte les deux intertitres, chacun
 *    marqué `data-category` (`empty` pour les produits sans catégorie) : la recherche en déduit la
 *    catégorie de chaque ligne et masque « Non catégorisé » quand il reste seul visible
 *    (`Item.getSaleLines()`, `Item.searchSaleGroups()`, éprouvés dans Chrome) ;
 *  - le critère « Catégorie » n'apparaît qu'à partir de deux intertitres, et ses options suivent
 *    l'ordre des intertitres, « Toutes » en tête ;
 *  - les panneaux d'offres de boutique et de catalogue, qui rangent déjà les produits par onglet de
 *    catégorie, ne portent pas ce critère.
 *
 * Le décor pose deux catégories, un produit dans chacune et un produit sans catégorie, dans la
 * transaction ouverte par ApiTest et annulée en tearDown() ; la vente ne propose que ceux-là.
 *
 * Lancement : dev/test package=selling file=ItemCreateTitle
 */
class ItemCreateTitleTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function testOnlyUncategorized(): void {

		$eSale = $this->getSale();
		$eSale['cProduct'] = $eSale['cProduct']->find(fn($eProduct) => $eProduct['category']->empty());

		$this->assertTrue($eSale['cProduct']->notEmpty(), 'Le décor porte un produit sans catégorie');

		$titles = $this->getTitles($eSale);

		$this->assertEquals([], $titles, 'Seul, « Non catégorisé » ne s\'affiche pas');
		$this->assertEquals([], $this->getCategoryOptions($eSale), 'Sans intertitre, pas de critère Catégorie');

	}

	public function testOnlyOneCategory(): void {

		$eSale = $this->getSale();
		$eProduct = $eSale['cProduct']->find(fn($eProduct) => $eProduct['category']->notEmpty())->first();
		$eSale['cProduct'] = $eSale['cProduct']->find(fn($eProductFound) => $eProductFound['category']->is($eProduct['category']));

		$this->assertEquals(1, count($this->getTitles($eSale)), 'Une catégorie, un intertitre');
		$this->assertEquals([], $this->getCategoryOptions($eSale), 'Un seul intertitre, pas de critère Catégorie');

	}

	public function testCategoryOptionsFollowTitles(): void {

		$eSale = $this->getSale();

		$titles = $this->getTitles($eSale);
		$options = $this->getCategoryOptions($eSale);

		$this->assertEquals(3, count($titles), 'Deux catégories et « Non catégorisé », trois intertitres');
		$this->assertEquals(['', 'Toutes'], $options[0], 'L\'option vide est « Toutes »');
		$this->assertEquals($titles, array_slice($options, 1), 'Les options suivent les intertitres, dans leur ordre');

	}

	public function testShopDate(): void {

		$eSale = $this->getSale();

		$html = new ItemUi()->getCreateByProductField('date', $eSale['cProduct'], $eSale['cCategory'], new \Collection(), fn() => '');

		$this->assertEquals([], $this->getCategoryOptions(html: $html), 'Les onglets de catégorie tiennent déjà lieu de critère');

	}

	public function testMixed(): void {

		$eSale = $this->getSale();

		$cProductCategorized = $eSale['cProduct']->find(fn($eProduct) => $eProduct['category']->notEmpty());
		$cProductUncategorized = $eSale['cProduct']->find(fn($eProduct) => $eProduct['category']->empty());

		$this->assertTrue($cProductCategorized->notEmpty() and $cProductUncategorized->notEmpty(), 'Le décor porte un produit avec et un produit sans catégorie');

		$eProductCategorized = $cProductCategorized->first();
		$eProductUncategorized = $cProductUncategorized->first();

		$eSale['cProduct'] = new \Collection([
			$eProductCategorized['id'] => $eProductCategorized,
			$eProductUncategorized['id'] => $eProductUncategorized
		]);

		$titles = $this->getTitles($eSale);

		$this->assertEquals([
			[(string)$eProductCategorized['category']['id'], $eSale['cCategory'][$eProductCategorized['category']['id']]['name']],
			['empty', 'Non catégorisé']
		], $titles);

		$this->assertEquals([
			['', 'Toutes'],
			[(string)$eProductCategorized['category']['id'], $eSale['cCategory'][$eProductCategorized['category']['id']]['name']],
			['empty', 'Non catégorisé']
		], $this->getCategoryOptions($eSale));

	}

	/** Les intertitres rendus, dans l'ordre : [data-category, texte]. */
	private function getTitles(Sale $eSale): array {

		$titles = [];

		foreach($this->query($this->render($eSale), '//div[contains(concat(" ", @class, " "), " util-table-title ")]') as $node) {
			$titles[] = [$node->getAttribute('data-category'), trim($node->textContent)];
		}

		return $titles;

	}

	/** Les options du critère « Catégorie », dans l'ordre : [valeur, texte]. */
	private function getCategoryOptions(Sale $eSale = new Sale(), ?string $html = NULL): array {

		$options = [];

		foreach($this->query($html ?? $this->render($eSale), '//select[@name="category"]/option') as $node) {
			$options[] = [$node->getAttribute('value'), trim($node->textContent)];
		}

		return $options;

	}

	private function render(Sale $eSale): string {

		$eUserInitial = \main\MainSetting::$onlineUser;
		\main\MainSetting::$onlineUser = $this->getAdmin();

		try {
			$html = new \util\FormUi()->dynamicField($eSale, 'productsList');
		} finally {
			\main\MainSetting::$onlineUser = $eUserInitial;
		}

		return $html;

	}

	private function query(string $html, string $path): \DOMNodeList {

		// libxml ne connaît pas les balises HTML5 (svg, use) et le signale sans que cela touche la lecture
		$document = new \DOMDocument();
		$errors = libxml_use_internal_errors(TRUE);
		$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		return new \DOMXPath($document)->query($path);

	}

	/**
	 * Une vente aux particuliers préparée comme le fait la page d'ajout de produits, qui ne propose
	 * que les produits posés ici : la structure peut en porter d'autres, rangés ailleurs.
	 */
	private function getSale(): Sale {

		$cCategory = new \Collection();

		foreach(['Légumes du décor', 'Fruits du décor'] as $name) {

			$eCategory = new \product\Category([
				'structure' => $this->eStructure,
				'name' => $name.' '.uniqid(),
			]);

			\product\CategoryLib::create($eCategory);

			$cCategory[] = $eCategory;

		}

		$cProductPosed = new \Collection();

		foreach([$cCategory[0], $cCategory[1], new \product\Category()] as $position => $eCategory) {
			$eProduct = $this->createProduct('Produit '.$position.' du décor', ['category' => $eCategory]);
			$cProductPosed[$eProduct['id']] = $eProduct;
		}

		$eCustomer = $this->getCustomer();

		$eSale = new Sale([
			'structure' => $this->eStructure,
			// La liste ne sert plus qu'une vente partagée et le catalogue : une vente et la caisse prennent l'étal
			// (`StallUi::accept()`)
			'profile' => Sale::SHARED,
			'type' => Sale::PRIVATE,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'customer' => $eCustomer,
			'market' => FALSE,
			'discountPercentCalculated' => 0,
			'discountPercent' => 0,
			'discountValue' => 0,
			'offers' => FALSE
		]);

		SaleLib::fillVat($eSale);
		$eSale['taxes'] = $eSale->getTaxesFromType();
		$eSale['cCategory'] = \product\CategoryLib::getByStructure($this->eStructure, index: 'id');
		$eSale['cProduct'] = SaleLib::getForSale($eSale, excludeComposition: FALSE)->find(fn($eProduct) => $cProductPosed->offsetExists($eProduct['id']));
		$eSale['cCatalogSearch'] = \catalog\CatalogLib::getByStructure($this->eStructure, $eSale['type']);
		ItemLib::generateItemsByCustomer($eSale['cProduct'], $eSale['customer'], $eSale);
		ItemLib::fillSold($eSale);

		$this->assertEquals(3, $eSale['cProduct']->count(), 'La vente propose les trois produits posés');

		return $eSale;

	}

}
?>
