<?php
namespace selling;

/**
 * Qui ouvre l'analyse des ventes par son adresse.
 *
 * Le menu ne montre « Analyse des ventes » qu'à qui porte `canAnalyzeCommercialisation()`
 * (`structure\MenuUi`), et les exports du package demandent ce droit (`page/csv.p.php`). L'adresse
 * d'un écran d'analyse s'ouvre par le même droit que le lien qui y mène, pas par la seule lecture
 * de la structure ou du client, qui admettent aussi un vendeur. Ce test tient les deux moitiés sur
 * chaque route : refusée à qui n'a pas le droit, calculée pour qui l'a.
 *
 * Le test pose ses ventes, livrées dans l'année YEAR, dans la transaction de la méthode. Le membre
 * connecté est posé dans le cache de `MemberLib` par réflexion, comme dans
 * `SelfConsumptionRightsTest`, sans rôle ni compte en base, et ses vues sont celles que les routes
 * jouées demandent, pour qu'aucune ne cherche à les enregistrer sur un membre qui n'est pas en base.
 *
 * Lancement : dev/test package=selling file=AnalyzeRights
 */
class AnalyzeRightsTest extends \catalog\CatalogFixtureTest {

	/**
	 * L'année des ventes posées par le test : révolue, donc aucune horloge ne la périme, et assez
	 * ancienne pour qu'aucune vente du décor ne s'y mêle.
	 */
	const YEAR = 2012;

	/** Un identifiant d'utilisateur par jeu de droits : `MemberLib::$cMemberOnline` est indexé par utilisateur. */
	private int $userId = 910700;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function init(): void {

		parent::init();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	public function setUp(): void {

		parent::setUp();

		$this->forgetYears();

	}

	/**
	 * Le membre connecté est une propriété de processus : un utilisateur fictif laissé connecté
	 * suivrait les tests suivants du package.
	 */
	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		$this->forgetYears();

		parent::tearDown();

	}

	/**
	 * `AnalyzeLib::getYears()` garde les années vendues une journée dans Redis, que la transaction
	 * n'annule pas : oubliées avant, pour que l'écran voie l'année du test, et après, pour qu'elle ne
	 * reste pas proposée sur la structure du décor.
	 */
	private function forgetYears(): void {
		\Cache::redis()->delete('structure-sales-'.$this->eStructure['id'].'-'.\Clock::date());
	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	private function connectAs(bool $selling, bool $commercialisationAnalyze, ?string $transaction = NULL): void {

		$eUser = new \user\User(['id' => $this->userId++]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			// Venu aujourd'hui : la page jouée ne date pas sa visite sur un membre qui n'est pas en base
			'visitedAt' => \Clock::datetime(),
			'viewAnalyzeYear' => self::YEAR,
			'viewAnalyzeComposition' => \structure\Member::COMPOSITION,
			'viewSellingCategory' => \structure\Member::ITEM,
			'viewSellingType' => NULL,
			'viewSellingTransaction' => $transaction,
			// Aucun exercice regardé : le chargement de la structure prend alors le premier, sans rien écrire
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => \structure\Role::DENIED,
				'accountingAnalyze' => FALSE,
				'selling' => $selling,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => $commercialisationAnalyze,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember])] + $property->getValue());

	}

	/**
	 * Une famille dont la variante a été vendue dans l'année YEAR au client du décor, par le chemin de
	 * l'écran : ligne bâtie depuis le formulaire, vente passée en livrée, les statistiques ne comptant
	 * que les lignes livrées. Rend la tête de la famille.
	 */
	private function createFamilySold(): \product\Product {

		// Hors espèce, comme les produits d'`AnalyzeFamilyTest` : les agrégats par famille n'en lisent pas
		$eProduct = $this->createProduct('Ai analyse '.uniqid(), ['plant' => new \plant\Plant()]);

		// L'année d'avant aussi, pour que l'adresse de comparaison ait de quoi comparer
		foreach([self::YEAR, self::YEAR - 1] as $year) {

			$eSale = $this->createSale($this->getCustomerOther(), [
				'preparationStatus' => Sale::DRAFT,
				'deliveredAt' => $year.'-06-15',
			]);

			$this->createItem($eSale, $eProduct, 2.0);

			SaleLib::updatePreparationStatus(SaleLib::getById($eSale['id']), Sale::DELIVERED);

		}

		$fw = new \FailWatch();

		$eProductPrincipal = \product\VariantLib::enable(\product\ProductLib::getById($eProduct['id']));

		$this->assertTrue($fw->ok(), 'la famille n\'a pas pu être créée : '.json_encode($fw->get()));

		return $eProductPrincipal;

	}

	/**
	 * Les trois adresses de l'écran, avec les paramètres que chacune porte.
	 */
	private function getScreenRoutes(): array {

		$url = 'ferme/'.$this->eStructure['id'].'/analyses/ventes';
		$input = ['id' => (string)$this->eStructure['id']];

		return [
			$url => $input,
			$url.'/'.self::YEAR.'/'.\structure\Member::ITEM => $input + ['year' => (string)self::YEAR, 'category' => \structure\Member::ITEM],
			$url.'/'.self::YEAR.'/'.\structure\Member::ITEM.'/compare/'.(self::YEAR - 1) => $input + ['year' => (string)self::YEAR, 'category' => \structure\Member::ITEM, 'compare' => (string)(self::YEAR - 1)],
		];

	}

	/**
	 * Joue une adresse pour le membre connecté, avec les paramètres que HttpRoute tire de l'adresse
	 * et de sa requête. Rend la classe de l'action qui la conclut et ce que la page a préparé.
	 */
	private function play(string $url, array $input): array {

		// HttpRoute pose LIME_URL, pas le lanceur de tests
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$input, [], $input];

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $url), $data);
		} catch(\Action $action) {
			return [get_class($action), $data];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		return ['aucune action', $data];

	}

	public function testSellerWithoutAnalysisRightIsRefusedTheScreen(): void {

		$this->createFamilySold();

		$this->connectAs(selling: TRUE, commercialisationAnalyze: FALSE);

		$this->assertTrue($this->eStructure->canSelling(), 'témoin : le vendeur ouvre la structure et ses ventes');
		$this->assertFalse($this->eStructure->canAnalyzeCommercialisation(), 'témoin : il n\'a pas le droit d\'analyse');

		foreach($this->getScreenRoutes() as $url => $input) {

			[$action] = $this->play($url, $input);

			$this->assertEquals('NotAllowedAction', $action, '/'.$url.' s\'ouvre à un vendeur sans le droit d\'analyse');

		}

	}

	public function testAnalysisRoleOpensTheScreen(): void {

		$eProductPrincipal = $this->createFamilySold();

		$this->connectAs(selling: FALSE, commercialisationAnalyze: TRUE);

		$this->assertFalse($this->eStructure->canSelling(), 'témoin : le rôle d\'analyse ne vend pas');
		$this->assertTrue($this->eStructure->canAnalyzeCommercialisation(), 'témoin : il a le droit d\'analyse');

		foreach($this->getScreenRoutes() as $url => $input) {

			[$action, $data] = $this->play($url, $input);

			$this->assertEquals('ViewAction', $action, '/'.$url.' ne se rend pas à qui a le droit d\'analyse');

			if($action !== 'ViewAction') {
				continue;
			}

			$this->assertEquals(self::YEAR, $data->year, '/'.$url.' ne calcule pas l\'année du test');
			$this->assertEquals([$eProductPrincipal['id']], array_values($data->cItemProduct->getColumnCollection('product')->getIds()), '/'.$url.' ne rend pas la famille vendue dans l\'année');

			if(array_key_exists('compare', $input)) {
				$this->assertEquals(self::YEAR - 1, $data->yearCompare, '/'.$url.' ne compare pas à l\'année d\'avant');
				$this->assertEquals([$eProductPrincipal['id']], array_values($data->cItemProductCompare->getColumnCollection('product')->getIds()), '/'.$url.' ne rend pas la famille vendue l\'année d\'avant');
			}

		}

	}

	/**
	 * Les années proposées sont celles de la structure : la vue ventes ou achats du premier membre qui ouvre l'écran
	 * ne les choisit ni pour lui ni pour les suivants, le cache les servant à tous.
	 */
	public function testYearsDoNotFollowTheViewOfAMember(): void {

		$this->createFamilySold();

		$this->connectAs(selling: FALSE, commercialisationAnalyze: TRUE, transaction: \structure\Member::PURCHASE);

		$this->assertEquals([Sale::PURCHASE], Sale::getStatsProfiles($this->eStructure), 'témoin : ce membre ne regarde que les achats');

		[$yearsPurchase] = AnalyzeLib::getYears($this->eStructure);

		$this->assertTrue(in_array(self::YEAR, $yearsPurchase), 'l\'année vendue est proposée à qui regarde les achats');

		$this->connectAs(selling: FALSE, commercialisationAnalyze: TRUE, transaction: \structure\Member::SALE);

		[$yearsSale] = AnalyzeLib::getYears($this->eStructure);

		$this->assertEquals($yearsPurchase, $yearsSale, 'le membre suivant reçoit les mêmes années');

		// Relues sans le cache : la liste ne tient pas à l'ordre des lecteurs
		$this->forgetYears();

		[$yearsSaleFresh] = AnalyzeLib::getYears($this->eStructure);

		$this->assertEquals($yearsPurchase, $yearsSaleFresh, 'et les mêmes s\'il ouvre l\'écran le premier');

	}

	/**
	 * Le détail d'une famille, chargé par le chevron de l'écran : le même droit que lui, et lui seul.
	 */
	public function testVariantsFollowTheScreen(): void {

		$eProductPrincipal = $this->createFamilySold();

		$url = 'ferme/'.$this->eStructure['id'].'/analyses/ventes/variantesAi';
		// Le chevron poste l'unité de la ligne qu'il déplie, une famille en comptant une par unité vendue
		$input = ['id' => (string)$this->eStructure['id'], 'product' => (string)$eProductPrincipal['id'], 'unit' => (string)$this->getUnitKg()['id'], 'year' => (string)self::YEAR];

		$this->connectAs(selling: TRUE, commercialisationAnalyze: FALSE);

		[$action] = $this->play($url, $input);

		$this->assertEquals('NotAllowedAction', $action, 'le détail d\'une famille s\'ouvre à un vendeur sans le droit d\'analyse');

		$this->connectAs(selling: FALSE, commercialisationAnalyze: TRUE);

		[$action, $data] = $this->play($url, $input);

		$this->assertEquals('ViewAction', $action, 'le rôle d\'analyse seul voit le chevron et ne peut pas l\'ouvrir');

		if($action === 'ViewAction') {
			$this->assertEquals(1, $data->cItemVariant->count(), 'le détail ne rend pas la variante vendue dans l\'année');
		}

		[$action] = $this->play($url, ['product' => ''] + $input);

		$this->assertEquals('NotExistsAction', $action, 'le détail se rend sans produit');

	}

	/**
	 * Le droit d'analyse vaut pour la structure de l'adresse : la tête d'une famille d'une autre
	 * structure n'y entre pas, quel que soit le droit du membre ici.
	 */
	public function testVariantsRefuseTheFamilyOfAnotherStructure(): void {

		// Une autre structure du décor, citée par sa constante : le produit n'y vit que le temps de la transaction
		$eProductForeign = $this->createProduct('Ai analyse ailleurs '.uniqid(), [
			'structure' => new \structure\Structure(['id' => \structure\FixtureLib::F5]),
			// Hors espèce, comme la famille du test
			'plant' => new \plant\Plant(),
		]);

		// Sans `build()` : `variants` n'est pas une propriété de formulaire, seul le rattachement d'une
		// variante la fait avancer, et ce rattachement connecterait l'autre structure. La route ne lit
		// que le compteur, pour dire si le produit est la tête d'une famille.
		$eProductForeign['variants'] = 1;
		\product\ProductLib::update($eProductForeign, ['variants']);

		$this->assertEquals(1, \product\ProductLib::getById($eProductForeign['id'])['variants'], 'témoin : le produit de l\'autre structure n\'est pas une tête de famille, la route le refuserait pour cela');

		$this->connectAs(selling: FALSE, commercialisationAnalyze: TRUE);

		[$action] = $this->play('ferme/'.$this->eStructure['id'].'/analyses/ventes/variantesAi', [
			'id' => (string)$this->eStructure['id'],
			'product' => (string)$eProductForeign['id'],
			'year' => (string)self::YEAR,
		]);

		$this->assertEquals('NotExpectedAction', $action, 'le détail s\'ouvre sur la famille d\'une autre structure');

	}

	/**
	 * L'analyse d'un client, que sa fiche ne propose qu'à qui a le droit d'analyse (`CustomerUi`).
	 */
	public function testCustomerAnalysisFollowsItsLink(): void {

		$eProductPrincipal = $this->createFamilySold();

		$input = ['id' => (string)$this->getCustomerOther()['id'], 'year' => (string)self::YEAR];

		$this->connectAs(selling: TRUE, commercialisationAnalyze: FALSE);

		[$action] = $this->play('selling/customer:analyze', $input);

		$this->assertEquals('NotAllowedAction', $action, 'l\'analyse d\'un client s\'ouvre à un vendeur sans le droit d\'analyse');

		$this->connectAs(selling: TRUE, commercialisationAnalyze: TRUE);

		[$action, $data] = $this->play('selling/customer:analyze', $input);

		$this->assertEquals('ViewAction', $action, 'l\'analyse d\'un client ne se rend pas au vendeur qui a le droit d\'analyse');

		if($action === 'ViewAction') {
			$this->assertEquals([$eProductPrincipal['id']], array_values($data->cItemProduct->getColumnCollection('product')->getIds()), 'l\'analyse du client ne rend pas la famille qu\'il a achetée dans l\'année');
		}

	}

	/**
	 * La synthèse d'un panier est l'onglet Paniers de l'analyse des ventes (retour du 2026-12-05) : le droit
	 * d'analyse l'ouvre, sans celui de la vente, qui n'ouvre que la page Paniers. Les anciennes adresses de la
	 * synthèse y mènent.
	 */
	public function testBasketTabsFollowTheAnalysisRight(): void {

		// Une vente livrée dans l'année, sans laquelle l'analyse n'a aucune année à ouvrir
		$this->createFamilySold();

		$eProduct = $this->createProduct('Ai panier '.uniqid(), [
			'profile' => \product\Product::BASKET,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
		]);

		$input = ['id' => (string)$this->eStructure['id'], 'panier' => (string)$eProduct['id']];
		$url = 'ferme/'.$this->eStructure['id'].'/paniers';

		$urlAnalyze = 'ferme/'.$this->eStructure['id'].'/analyses/ventes/'.self::YEAR.'/'.BasketUi::TAB;
		$inputAnalyze = $input + ['year' => (string)self::YEAR, 'category' => BasketUi::TAB];

		$this->connectAs(selling: TRUE, commercialisationAnalyze: FALSE);

		$this->assertEquals('ViewAction', $this->play($url, $input)[0], 'témoin : le vendeur ouvre les compositions');
		$this->assertEquals('NotAllowedAction', $this->play($urlAnalyze, $inputAnalyze)[0], 'la synthèse s\'ouvre à un vendeur sans le droit d\'analyse');
		$this->assertEquals('PermanentRedirectAction', $this->play($url.'/synthese', $input)[0], 'l\'ancienne adresse de la synthèse ne mène plus à l\'analyse');

		$this->connectAs(selling: FALSE, commercialisationAnalyze: TRUE);

		$this->assertEquals('NotAllowedAction', $this->play($url, $input)[0], 'la page Paniers s\'ouvre sans le droit de la vente');

		[$action, $data] = $this->play($urlAnalyze, $inputAnalyze);

		$this->assertEquals('ViewAction', $action, 'la synthèse ne se rend pas à qui a le droit d\'analyse');

		if($action === 'ViewAction') {
			$this->assertTrue($data->eProduct->is($eProduct), 'la synthèse n\'ouvre pas le panier demandé');
		}

	}

}
?>
