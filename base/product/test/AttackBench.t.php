<?php
namespace product;

require_once __DIR__.'/../../structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque des produits (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque route
 * d'écriture ou de lecture de `product` qui désigne un élément, contre un élément de F1 joué par l'administrateur de
 * F2.
 *
 * Les produits, leurs catégories, leurs unités, leur configuration et les favoris du stock vivent dans la base
 * commune, où la structure est une colonne. L'import et l'export des produits (`csv`) désignent la structure
 * elle-même, que le banc rejoue sur F1.
 *
 * Lancement : dev/test package=product file=AttackBench
 */
class AttackBenchTest extends \catalog\CatalogFixtureTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['base/product/page'];

	const MODULES = [
		Category::class,
		Configuration::class,
		Product::class,
		StockBookmark::class,
		Unit::class,
		\structure\Structure::class,
	];

	const UNCOVERED = [];

	/**
	 * Les gestes d'une famille portent sur son principal, chacun dans l'état que son `accept*` demande : prix communs
	 * pour les séparer, prix propres pour les unifier, une seule variante pour dissoudre la famille, deux pour les
	 * ordonner. Les gestes du stock portent sur un produit qui le suit, son activation sur un produit qui ne le suit pas.
	 * La liste des variantes s'ouvre sur une famille, et l'offre qui les propose sur une structure qui ne la tient pas.
	 */
	const ELEMENTS = [
		'product/product:attachVariant' => 'family',
		'product/product:doSeparatePrices' => 'familyShared',
		'product/product:unifyPrices' => 'family',
		'product/product:doUnifyPrices' => 'family',
		'product/product:doUpdatePositions' => 'family',
		'product/product:doDisableVariants' => 'familySingle',
		'product/stock:doEnableStock' => 'productWithoutStock',
		'product/stock:update' => 'productWithStock',
		'product/stock:increment' => 'productWithStock',
		'product/stock:decrement' => 'productWithStock',
		'product/stock:doUpdate' => 'productWithStock',
		'product/stock:doDisableStock' => 'productWithStock',
		'product/product:variantOffer' => 'productWithoutVariants',
		'product/variant:list' => 'family',
	];

	/** L'ordre des variantes d'une famille, que le témoin poste vide ; la quantité d'un stock. */
	const INPUTS = [
		'product/category:doIncrementPosition' => ['increment' => 1],
		'product/product:doUpdatePositions' => ['positions' => '[]'],
		'product/stock:doUpdate' => ['quantity' => 1],
	];

	/**
	 * La recherche des produits d'une structure, désignée par `structure`, et celle des produits qu'une famille peut
	 * rattacher, désignée par son principal dans `id`.
	 */
	const POSTS = [
		'product/product:query' => ['structureA', 'structure'],
		'product/variant:query' => [Product::class, 'id'],
	];

	/**
	 * La recherche, la liste des catégories, celle des unités et le formulaire d'ajout au stock lisent la structure
	 * postée : avec `structure` à B, B lit ses propres produits. Une catégorie, une unité ou un produit se créent dans
	 * la structure postée : avec `structure` à B, B crée chez lui.
	 */
	const ATTACK_A_ONLY = [
		'product/product:query' => 'les produits se lisent sur la structure postée, que canWrite borne',
		'product/category:manage' => 'les catégories se lisent sur la structure postée, que canSelling borne',
		'product/unit:manage' => 'les unités se lisent sur la structure postée, que canManage et acceptUnits bornent',
		'product/stock:add' => 'le formulaire se lit sur la structure postée, que canWrite borne',
		'product/category:create' => 'la catégorie se crée dans la structure postée, que canCreate borne',
		'product/category:doCreate' => 'la catégorie se crée dans la structure postée, que canCreate borne',
		'product/unit:create' => 'l\'unité se crée dans la structure postée, que canCreate et acceptUnits bornent',
		'product/unit:doCreate' => 'l\'unité se crée dans la structure postée, que canCreate et acceptUnits bornent',
		'product/product:create' => 'le produit se crée dans la structure postée, que canCreate borne',
		'product/product:doCreate' => 'le produit se crée dans la structure postée, que canCreate borne',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [];

	/** F1 a perdu l'offre des variantes pour la route en cours, que `createElement()` lui rend avant la suivante. */
	private bool $withoutVariants = FALSE;

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Sans le package des abonnements, toute structure tient l'offre des variantes (`StructureLib::acceptFeature()`) :
	 * la page refuse le témoin dans son action, après ses contrôles. Le banc des abonnements
	 * (`ProductAttackBenchSubscription`) retire l'offre à F1, et son témoin va au bout.
	 */
	protected static function getWitnessStopped(): array {
		return [
			'product/product:variantOffer' => 'NotExpectedAction : la structure tient déjà l\'offre des variantes, que seul le package des abonnements retire',
		];
	}

	/** Retire à F1 l'offre des variantes. Sans le package des abonnements, aucune offre ne se retire. */
	protected function withdrawVariants(): void {
	}

	/** Rend à F1 l'offre des variantes, que `withdrawVariants()` a retirée. */
	protected function restoreVariants(): void {
	}

	/** Vide la mémoire des offres, que l'annulation de la transaction laisse telle que la méthode l'a remplie. */
	protected function clearOffers(): void {
	}

	/**
	 * Les routes `->get()` rejouées : la liste des produits de F1, désignée par la structure de l'adresse, dont
	 * l'attaque (b) rejoue (a) ; les listes des catégories et des unités, et le formulaire d'ajout au stock, désignés
	 * par la structure postée ; le formulaire des comptes de produits, désignés par leurs identifiants.
	 */
	protected static function getGetRoutes(): array {
		return [
			'product/index:/ferme/{id}/produits' => ['structureA', 'id'],
			'product/category:manage' => ['structureA', 'structure'],
			'product/unit:manage' => ['structureA', 'structure'],
			'product/stock:add' => ['structureA', 'structure'],
			'product/product:updateAccountNumber' => [Product::class, 'ids'],
			'product/product:deleteCollection' => [Product::class, 'ids'],
		];
	}

	/** Les formulaires et les créations d'une catégorie, d'une unité et d'un produit, sur la structure postée. */
	protected static function getCreateRoutes(): array {
		return [
			'product/category:create' => ['structureA', 'structure'],
			'product/category:doCreate' => ['structureA', 'structure'],
			'product/unit:create' => ['structureA', 'structure'],
			'product/unit:doCreate' => ['structureA', 'structure'],
			'product/product:create' => ['structureA', 'structure'],
			'product/product:doCreate' => ['structureA', 'structure'],
		];
	}

	public function setUp(): void {

		parent::setUp();

		$this->withoutVariants = FALSE;

		$this->setUpAttackers();

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->clearOffers();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testCategory(): void {
		$this->attackModule(Category::class);
	}

	public function testConfiguration(): void {
		$this->attackModule(Configuration::class);
	}

	public function testProduct(): void {
		$this->attackModule(Product::class);
	}

	public function testStockBookmark(): void {
		$this->attackModule(StockBookmark::class);
	}

	public function testUnit(): void {
		$this->attackModule(Unit::class);
	}

	public function testStructure(): void {
		$this->attackModule(\structure\Structure::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function createElement(string $element): \Element {

		if($this->withoutVariants) {
			$this->restoreVariants();
			$this->withoutVariants = FALSE;
		}

		return match($element) {
			Category::class => $this->createCategory(),
			Configuration::class => $this->getConfiguration(),
			Product::class => $this->createProduct('Produit du banc '.uniqid()),
			StockBookmark::class => $this->createStockBookmark(),
			Unit::class => $this->createUnit('banc '.substr(uniqid(), -8)),
			\structure\Structure::class, 'structureA' => $this->eStructure,
			'family' => $this->createFamily(2, Product::VARIANT),
			'familyShared' => $this->createFamily(2, Product::SHARED),
			'familySingle' => $this->createFamily(1, Product::VARIANT),
			'productWithStock' => $this->createProductWithStock(),
			'productWithoutStock' => $this->createProduct('Produit du banc '.uniqid()),
			'productWithoutVariants' => $this->createProductWithoutVariants(),
		};

	}

	private function createCategory(): Category {

		$eCategory = new Category([
			'structure' => $this->eStructure,
			'name' => 'Catégorie du banc '.uniqid(),
			'icon' => NULL,
		]);

		// Sans build() : il jugerait le nom et l'icône saisis, que le banc fixe à des valeurs valides
		CategoryLib::create($eCategory);

		return $eCategory;

	}

	/** La configuration des produits de F1, qui naît avec la structure. */
	private function getConfiguration(): Configuration {

		$eConfiguration = Configuration::model()
			->select(Configuration::getSelection())
			->whereStructure($this->eStructure)
			->get();

		$this->assertTrue($eConfiguration->notEmpty(), 'la structure '.static::STRUCTURE.' porte sa configuration des produits');

		return $eConfiguration;

	}

	/**
	 * Le principal d'une famille née par `VariantLib::enable()`, dont le produit d'origine est la première variante, et
	 * qui reçoit ses sœurs comme le formulaire de création d'une variante les crée.
	 */
	private function createFamily(int $variants, string $priceMode): Product {

		$eProductPrincipal = VariantLib::enable($this->createProduct('Famille du banc '.uniqid()), $priceMode);

		$this->assertTrue($eProductPrincipal->notEmpty(), 'la famille du banc créée');

		for($index = 1; $index < $variants; $index++) {
			$this->createProduct('Variante du banc '.uniqid(), ['variantOf' => $eProductPrincipal]);
		}

		return ProductLib::getById($eProductPrincipal['id']);

	}

	private function createProductWithStock(): Product {

		$eProduct = $this->createProduct('Produit du banc '.uniqid());

		StockLib::enable($eProduct);

		return ProductLib::getById($eProduct['id']);

	}

	/** Un produit de F1 sans l'offre des variantes : la page ne la propose qu'à une structure qui ne la tient pas. */
	private function createProductWithoutVariants(): Product {

		$eProduct = $this->createProduct('Produit du banc '.uniqid());

		$this->withdrawVariants();
		$this->withoutVariants = TRUE;

		return $eProduct;

	}

	/** Un favori du stock, retenu comme une tâche de récolte le retient pour un produit (`StockLib::remember()`). */
	private function createStockBookmark(): StockBookmark {

		$eProduct = $this->createProduct('Produit du banc '.uniqid());

		// La tâche n'est lue que pour sa structure, son espèce, son unité, sa variété et son calibre : elle n'existe pas en base
		$eTask = new \series\Task([
			'structure' => $this->eStructure,
			'plant' => $eProduct['plant'],
			'harvestUnit' => \series\Task::KG,
			'variety' => new \plant\Variety(),
			'harvestSize' => new \plant\Size(),
		]);

		StockLib::remember($eTask, $eProduct);

		return StockBookmark::model()
			->select(StockBookmark::getSelection())
			->whereProduct($eProduct)
			->get();

	}

}
?>
