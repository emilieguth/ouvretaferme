<?php
namespace catalog;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/AttackBenchSecondFixture.php';

/**
 * Le banc d'attaque des catalogues (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque
 * route d'écriture ou de lecture de `catalog` qui désigne un élément, contre un élément de F1 joué par
 * l'administrateur de F2.
 *
 * Lancement : dev/test package=catalog file=AttackBench
 */
class AttackBenchTest extends CatalogFixtureTest {

	use \structure\AttackBenchFixture;
	use \structure\AttackBenchSecondFixture;

	const PAGES = ['commercialisation/catalog/page'];

	const MODULES = [
		Catalog::class,
		Offer::class,
	];

	const UNCOVERED = [];

	/** Le prix d'une offre se règle dans un catalogue. */
	const ELEMENTS = [
		'catalog/offer:doUpdatePriceSource' => 'offerInCatalog',
	];

	/** La liste des catalogues de F1 ouverte sur un catalogue de A. */
	const INPUTS = [
		'catalog/index:/ferme/{id}/catalogues' => ['catalog' => Catalog::class],
	];

	/**
	 * Les routes `->post()` rejouées : la liste des offres de catalogues que lit le formulaire de vente, et l'ajout de
	 * produits à un catalogue de A.
	 */
	const POSTS = [
		'catalog/catalog:/api/catalog/offers' => [Catalog::class, 'catalogs[]'],
		'catalog/offer:doCreateCollection' => [Catalog::class, 'catalog'],
	];

	/** Un catalogue se crée dans la structure postée : avec `structure` à B, B crée chez lui. */
	const ATTACK_A_ONLY = [
		'catalog/catalog:doCreate' => 'le catalogue se crée dans la structure postée, que canCreate borne',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [];

	protected function getTransactionModel(): \ModuleModel {
		return new \shop\DateModel();
	}

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les routes `->get()` rejouées : les catalogues de F1, désignés par la structure, que l'attaque (b) vise par la
	 * structure de B (`getStructureFields()`), et le formulaire qui ajoute des produits à un catalogue de A.
	 */
	protected static function getGetRoutes(): array {
		return [
			'catalog/index:/ferme/{id}/catalogues' => ['structureA', 'id'],
			'catalog/offer:createCollection' => [Catalog::class, 'catalog'],
		];
	}

	/** La création d'un catalogue, dans la structure postée. */
	protected static function getCreateRoutes(): array {
		return [
			'catalog/catalog:doCreate' => ['structureA', 'structure'],
		];
	}

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testCatalog(): void {
		$this->attackModule(Catalog::class);
	}

	public function testOffer(): void {
		$this->attackModule(Offer::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/**
	 * La liste des catalogues ouverte sur F2, la structure de B, et un catalogue de A : la page le cherche parmi ceux de
	 * la structure de l'adresse.
	 */
	protected static function getStructureFields(): array {
		return [
			'catalog/index:/ferme/{id}/catalogues' => 'id',
		];
	}

	/**
	 * La page montre à B son conseil de départ avant de chercher le catalogue, et l'écrit sur son compte la première fois
	 * (`TipLib::pickOne()`) : une écriture légitime, qui se lirait comme celle de la route. B l'a déjà fermé, le temps de
	 * la transaction.
	 */
	protected function replayAimed(string $key, array $input, array $address, \Closure $replay): array {

		\structure\TipLib::changeStatus($this->eUserAttacker, 'selling-catalog-start', 'closed');

		return $replay($input, $address);

	}

	/** Le catalogue de A n'est pas parmi ceux de la structure de l'adresse, qui le refuse sans le nommer. */
	protected function isRefusedAimedResponse(string $key, \Throwable $thrown): bool {
		return (
			$thrown instanceof \NotExistsAction and
			$this->isThrownAt($thrown, 'commercialisation/catalog/page/index.p.php', '$data->cCatalog->validateOffset($eCatalog);')
		);
	}

	protected static function getSecondElements(): array {

		// La liste se lit parmi les clients ou les groupes de la structure de l'offre
		$customers = [self::SECOND_DISCARDED, \selling\CustomerLib::class.'::buildCollection', '->whereStructure($e[\'structure\'])'];
		$groups = [self::SECOND_DISCARDED, \selling\CustomerGroupLib::class.'::buildCollection', '->whereStructure($e[\'structure\'])'];

		return [
			'catalog/offer:doUpdate' => [
				'limitCustomers' => $customers,
				'excludeCustomers' => $customers,
				'limitGroups' => $groups,
				'excludeGroups' => $groups,
			],
		];

	}

	/**
	 * Le formulaire d'une offre aux particuliers, posté tel que l'offre le porte, avec un client ou un groupe de particuliers
	 * dans la liste éprouvée.
	 */
	protected function createSecondInput(string $key, string $field): array {

		$eOffer = OfferLib::getById($this->createProductOffer($this->createProduct('Produit du banc '.uniqid()))['id']);

		$input = ['id' => $eOffer];

		foreach((OfferLib::getPropertiesUpdate())($eOffer) as $property) {

			// `priceInput` et `priceDiscount` sont des champs du formulaire, pas des colonnes : l'offre ne les porte pas
			$value = $eOffer[$property] ?? NULL;

			if($value !== NULL) {
				$input[$property] = is_bool($value) ? (int)$value : $value;
			}

		}

		$input[$field] = str_ends_with($field, 'Customers') ? [$this->getCustomer()] : [$this->getCustomerGroup()];

		return $input;

	}

	/** Les offres qui portent l'élément dans la liste, toutes structures. */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {
		return [Offer::model()->where('JSON_CONTAINS(`'.$field.'`, \''.$eElement['id'].'\')')->count()];
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Catalog::class => $this->createCatalog(),
			Offer::class => $this->createProductOffer($this->createProduct('Produit du banc '.uniqid())),
			'offerInCatalog' => $this->createOfferInCatalog(),
			'structureA' => $this->eStructure,
		};

	}

	private function createCatalog(): Catalog {

		$eCatalog = new Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue du banc '.uniqid(), 'type' => Catalog::PRIVATE, 'availability' => Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		CatalogLib::create($eCatalog);

		// Offer::getSelection() résout le catalogue par un cache par structure
		new \ReflectionProperty(CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	private function createOfferInCatalog(Catalog $eCatalog = new Catalog()): Offer {

		$eOffer = new Offer([
			'structure' => $this->eStructure,
			'type' => Offer::PRIVATE,
			'catalog' => $eCatalog->empty() ? $this->createCatalog() : $eCatalog,
			'product' => $this->createProduct('Produit du banc '.uniqid()),
			'price' => 3.0,
			'priceInitial' => NULL,
		]);

		// Sans build() : il jugerait le prix saisi, que le banc fixe à une valeur valide
		OfferLib::create($eOffer);

		return $eOffer;

	}

}
?>
