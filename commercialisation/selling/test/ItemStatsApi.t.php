<?php
namespace selling;

require_once __DIR__.'/../../shop/test/ShareFixture.php';

/**
 * Le cumul des ventes par produit d'une période, `saleItemStats` (commercialisation/selling/api/Item_0_1beta.a.php) :
 * les chiffres des onglets Produits et Boutiques de l'analyse des ventes sur la même période, ce qui compte comme vendu,
 * les filtres et leurs refus, les droits de la page et la boutique collective.
 *
 * Les ventes du décor sont livrées en juin de YEAR, année antérieure à toute vente de la structure du test, et posées
 * par le chemin de l'écran (articles construits depuis le formulaire, vente passée en livrée), dans la transaction
 * de la méthode.
 *
 * Lancement : dev/test package=selling file=ItemStatsApi
 */
class ItemStatsApiTest extends \catalog\CatalogFixtureTest {

	use \shop\ShareFixture;

	const YEAR = 2012;

	const FROM = self::YEAR.'-06-01';
	const TO = self::YEAR.'-06-30';

	/** Les champs d'une ligne, et eux seuls (S4 de la fiche sécurité) */
	const FIELDS = ['product', 'productName', 'unit', 'unitShort', 'quantity', 'priceExcludingVat', 'average'];

	const EMAIL_PLANNING = 'decor.f1.planning@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function tearDown(): void {

		\user\ConnectionLib::unrestrict();
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	private function getStructureOther(): \structure\Structure {

		return $this->once('structureOther', fn() => \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F2)
			->get());

	}

	/**
	 * Une vente de la structure, livrée le 15 juin de YEAR, une ligne par produit à `$number` unités, par le chemin de
	 * l'écran : brouillon, articles, puis livrée, ce qui pose le montant net que comptent les statistiques.
	 * `$properties` complète la vente (boutique, profil, état).
	 */
	private function sell(array $products, array $properties = [], string $preparationStatus = Sale::DELIVERED, \structure\Structure $eStructure = new \structure\Structure(), float $number = 2.0): Sale {

		$eStructure = $eStructure->empty() ? $this->eStructure : $eStructure;

		return $this->inStructure($eStructure, function() use($eStructure, $products, $properties, $preparationStatus, $number) {

			$eSale = $this->createSale(properties: $properties + [
				'structure' => $eStructure,
				'preparationStatus' => Sale::DRAFT,
				'deliveredAt' => self::YEAR.'-06-15',
			]);

			foreach($products as $eProduct) {
				$this->createItem($eSale, $eProduct, $number, 3.0, $eProduct['unit']);
			}

			if($preparationStatus !== Sale::DRAFT) {
				SaleLib::updatePreparationStatus(SaleLib::getById($eSale['id']), $preparationStatus);
			}

			return SaleLib::getById($eSale['id']);

		});

	}

	/** Un marché livré le 15 juin de YEAR, qui a vendu deux unités de chaque produit. */
	private function sellAtMarket(array $products): Sale {

		$eSaleMarket = $this->createMarket(['deliveredAt' => self::YEAR.'-06-15', 'customer' => $this->getCustomer()]);

		foreach($products as $eProduct) {
			$this->createItem($eSaleMarket, $eProduct, 2.0, 3.0, $eProduct['unit']);
		}

		SaleLib::updatePreparationStatus(SaleLib::getById($eSaleMarket['id']), Sale::SELLING);
		SaleLib::updatePreparationStatus(SaleLib::getById($eSaleMarket['id']), Sale::DELIVERED);

		// Écriture directe, en masse sur les articles du marché : leurs quantités et montants cumulent les ventes de
		// caisse (MarketLib::updateSaleMarket()), qu'un décor ne passe pas une à une par une caisse ouverte et ses postes
		Item::model()
			->whereSale($eSaleMarket)
			->update(['number' => 2.0, 'price' => 6.0, 'netPriceIncludingVat' => 6.0, 'netPriceExcludingVat' => 5.6872]);

		return SaleLib::getById($eSaleMarket['id']);

	}

	private function createProductIn(string $name, \structure\Structure $eStructure = new \structure\Structure()): \product\Product {

		if($eStructure->empty()) {
			return $this->createProduct($name.' '.uniqid());
		}

		return $this->createProduct($name.' '.uniqid(), [
			'structure' => $eStructure,
			'unit' => new \product\Unit(),
			'plant' => new \plant\Plant(),
		]);

	}

	private function getStats(array $get = []): array {
		return $this->callApi('GET', 'saleItemStats', get: $get + ['dateFrom' => self::FROM, 'dateTo' => self::TO]);
	}

	/** Les lignes rendues, par identifiant de produit */
	private function getLines(array $get = []): array {

		$response = $this->getStats($get);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));

		return array_column($response['body']['list'] ?? [], NULL, 'product');

	}

	/**
	 * Le cumul du mois est celui de l'onglet Produits de la page sur le même mois, ligne à ligne : quantité, montant
	 * et prix moyen. Une vente annulée ou encore en brouillon ne compte pas, et chaque ligne ne porte que ses champs.
	 */
	public function testSameAsTheProductsTab(): void {

		$eProduct = $this->createProductIn('Produit vendu');
		$eProductCanceled = $this->createProductIn('Produit annulé');

		$this->sell([$eProduct]);
		$this->sell([$eProduct]);
		$this->sell([$eProductCanceled], preparationStatus: Sale::CANCELED);
		$this->sell([$eProductCanceled], preparationStatus: Sale::DRAFT);

		$lines = $this->getLines();

		$this->assertEquals([$eProduct['id']], array_keys($lines), 'seul le produit livré compte');

		$line = $lines[$eProduct['id']];

		$this->assertEquals(self::FIELDS, array_keys($line), 'les champs d\'une ligne');
		$this->assertEquals([$eProduct['name'], $eProduct['unit']['id'], 4.0], [$line['productName'], $line['unit'], $line['quantity']], 'le produit, son unité et la quantité des deux ventes');

		$this->setAdminOnline();

		$cItemWeb = AnalyzeLib::getStructureProducts($this->eStructure, self::YEAR, 6, NULL, new \Search());

		$this->assertEquals(
			$cItemWeb->makeArray(fn(Item $eItem) => [$eItem['product']['id'], round($eItem['quantity'], 4), $eItem['turnover'], round($eItem['average'], 2)]),
			array_values(array_map(fn(array $line) => [$line['product'], $line['quantity'], $line['priceExcludingVat'], $line['average']], $lines)),
			'les chiffres de l\'onglet Produits de juin'
		);

	}

	/**
	 * Une vente suivie d'un retour de la même quantité laisse une quantité et un montant nuls : la ligne reste, et son
	 * prix moyen vaut null, comme la case vide de l'onglet Produits.
	 */
	public function testReturnedProduct(): void {

		$eProduct = $this->createProductIn('Produit rendu');

		$this->sell([$eProduct]);
		$this->sell([$eProduct], number: -2.0);

		$line = $this->getLines()[$eProduct['id']] ?? NULL;

		$this->assertEquals([0.0, 0.0, NULL], [$line['quantity'] ?? 'absent', $line['priceExcludingVat'] ?? 'absent', array_key_exists('average', $line ?? []) ? $line['average'] : 'absent'], 'quantité et montant nuls, pas de prix moyen');

	}

	/**
	 * Une boutique ne rend que ses ventes, comme l'onglet Boutiques ; un marché ne rend que ses articles ;
	 * `profile = sale` compte une vente d'abonnement et pas le marché, `profile = market` ne rend que le marché.
	 */
	public function testFilters(): void {

		$eShop = $this->getShop();

		$eProductShop = $this->createProductIn('Produit de boutique');
		$eProductDirect = $this->createProductIn('Produit en direct');
		$eProductPass = $this->createProductIn('Produit d\'abonnement');
		$eProductMarket = $this->createProductIn('Produit de marché');

		$this->sell([$eProductShop], ['shop' => $eShop]);
		$this->sell([$eProductDirect]);
		$this->sell([$eProductPass], ['profile' => Sale::PASS]);
		$eSaleMarket = $this->sellAtMarket([$eProductMarket]);

		$this->assertEquals([$eProductShop['id']], array_keys($this->getLines(['shop' => $eShop['id']])), 'la boutique');

		$this->setAdminOnline();
		$cItemWeb = AnalyzeLib::getShopProducts($eShop, $this->eStructure, self::YEAR, 6, NULL);
		$this->assertEquals($cItemWeb->makeArray(fn(Item $eItem) => [$eItem['product']['id'], $eItem['turnover']]), array_map(fn(array $line) => [$line['product'], $line['priceExcludingVat']], array_values($this->getLines(['shop' => $eShop['id']]))), 'les chiffres de l\'onglet Boutiques de juin');

		$this->assertEquals([$eProductMarket['id']], array_keys($this->getLines(['market' => $eSaleMarket['id']])), 'le marché');
		$this->assertEquals([$eProductMarket['id']], array_keys($this->getLines(['profile' => Sale::MARKET])), 'les marchés');

		$sale = array_keys($this->getLines(['profile' => Sale::SALE]));
		sort($sale);
		$expected = [$eProductShop['id'], $eProductDirect['id'], $eProductPass['id']];
		sort($expected);

		$this->assertEquals($expected, $sale, 'hors caisse, abonnement compris');

		$all = array_keys($this->getLines());
		sort($all);
		$expected[] = $eProductMarket['id'];
		sort($expected);

		$this->assertEquals($expected, $all, 'sans filtre, tout');

	}

	/**
	 * Le cumul découpé par pas (lot L18) : par mois, une ligne par produit et par mois au premier jour du mois, dont les
	 * quantités s'additionnent en celles du cumul sans pas ; par semaine, au lundi de la semaine ISO. Chaque ligne porte
	 * les champs du cumul et le premier jour de son pas, et rien d'autre (S10 de la fiche sécurité).
	 */
	public function testSteps(): void {

		$eProduct = $this->createProductIn('Produit de deux mois');

		$this->sell([$eProduct]);
		$this->sell([$eProduct], ['deliveredAt' => self::YEAR.'-07-10'], number: 3.0);

		$period = ['dateFrom' => self::YEAR.'-06-01', 'dateTo' => self::YEAR.'-07-31'];

		$response = $this->getStats($period + ['step' => \learning\UsageLib::MONTH]);
		$this->assertEquals(200, $response['status'], json_encode($response['body']));

		$lines = $response['body']['list'];

		$this->assertEquals([[...self::FIELDS, 'date']], array_values(array_unique(array_map(fn(array $line) => array_keys($line), $lines), SORT_REGULAR)), 'les champs d\'une ligne découpée');
		$this->assertEquals([[$eProduct['id'], self::YEAR.'-06-01', 2.0], [$eProduct['id'], self::YEAR.'-07-01', 3.0]], array_map(fn(array $line) => [$line['product'], $line['date'], $line['quantity']], $lines), 'une ligne par mois, du plus ancien au plus récent');

		$total = $this->getLines($period)[$eProduct['id']];
		$this->assertEquals([$total['quantity'], $total['priceExcludingVat']], [array_sum(array_column($lines, 'quantity')), round(array_sum(array_column($lines, 'priceExcludingVat')), 2)], 'les mois s\'additionnent en le cumul sans pas');

		$weeks = $this->getStats($period + ['step' => \learning\UsageLib::WEEK])['body']['list'];
		$this->assertEquals([self::YEAR.'-06-11', self::YEAR.'-07-09'], array_column($weeks, 'date'), 'le lundi de la semaine du 15 juin et celui du 10 juillet');

		$response = $this->getStats($period + ['step' => 'day']);
		$this->assertEquals(400, $response['status'], 'un pas inconnu');

	}

	/**
	 * Sans step, la réponse ne change pas : les sept champs du cumul, sans date, les produits rangés par montant.
	 */
	public function testWithoutStep(): void {

		$eProduct = $this->createProductIn('Produit en tête');
		$eProductSecond = $this->createProductIn('Produit second');

		$this->sell([$eProduct], number: 5.0);
		$this->sell([$eProductSecond]);

		$response = $this->getStats();

		$this->assertEquals([self::FIELDS], array_values(array_unique(array_map(fn(array $line) => array_keys($line), $response['body']['list']), SORT_REGULAR)), 'les champs de L11, sans date');
		$this->assertEquals([$eProduct['id'], $eProductSecond['id']], array_column($response['body']['list'], 'product'), 'le plus vendu en tête');

	}

	/**
	 * `plant` ne garde que les produits de l'espèce, `product` un seul produit, et une variante passée rend son produit
	 * principal, sur lequel les lignes cumulent ses ventes.
	 */
	public function testProductAndPlant(): void {

		$eProduct = $this->createProductIn('Produit de l\'espèce');
		$eProductWithout = $this->createProduct('Produit sans espèce '.uniqid(), ['plant' => new \plant\Plant()]);
		$eProductVariant = $this->createProductIn('Variante');

		// Écriture directe : le lien d'une variante à son principal se pose par l'écran des variantes, qu'un décor ne
		// rejoue pas, et seul ce lien sert ici, pour que la vente de la variante se cumule sur le principal
		\product\Product::model()->update($eProductVariant, ['variantOf' => $eProduct]);

		$this->sell([$eProduct, $eProductWithout]);
		$this->sell([\product\ProductLib::getById($eProductVariant['id'])]);

		$byPlant = $this->getLines(['plant' => $this->getPlant()['id']]);
		$this->assertEquals([$eProduct['id']], array_keys($byPlant), 'l\'espèce, sans le produit qui n\'en a pas');
		$this->assertEquals(4.0, $byPlant[$eProduct['id']]['quantity'], 'la variante se cumule sur son principal');

		$this->assertEquals([$eProductWithout['id']], array_keys($this->getLines(['product' => $eProductWithout['id']])), 'un seul produit');
		$this->assertEquals([$eProduct['id']], array_keys($this->getLines(['product' => $eProductVariant['id']])), 'une variante rend son principal');

		$lines = $this->getStats(['plant' => $this->getPlant()['id'], 'step' => \learning\UsageLib::MONTH])['body']['list'];
		$this->assertEquals([[$eProduct['id'], self::YEAR.'-06-01']], array_map(fn(array $line) => [$line['product'], $line['date']], $lines), 'l\'espèce, découpée par mois');

	}

	/**
	 * S7 : un produit ou une espèce d'une autre structure rendent le même 404 qu'un identifiant absent.
	 */
	public function testProductAndPlantOfOtherStructure(): void {

		$eStructureOther = $this->getStructureOther();

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'la structure F2') === FALSE) {
			return;
		}

		$eProductOther = $this->createProductIn('Produit de F2', $eStructureOther);

		$ePlantOther = new \plant\Plant([
			'structure' => $eStructureOther,
			'name' => 'Espèce de F2 '.uniqid(),
			'reference' => new \reference\Plant(),
			'cycle' => \plant\Plant::ANNUAL,
			'family' => new \reference\PlantFamily(),
			'color' => '#373737',
		]);

		$this->inStructure($eStructureOther, fn() => \plant\PlantLib::create($ePlantOther));

		foreach([['product' => $eProductOther['id']], ['product' => 999999999], ['plant' => $ePlantOther['id']], ['plant' => 999999999]] as $get) {

			$response = $this->getStats($get);

			$this->assertEquals([404, 'not_found'], [$response['status'], $response['body'][0]['code'] ?? NULL], json_encode($get));

		}

	}

	/**
	 * Découpé, le cumul refuse de rendre plus de lignes que sa borne, abaissée ici à une ligne, et ne la regarde pas
	 * sans pas.
	 */
	public function testStepLines(): void {

		$this->sell([$this->createProductIn('Produit un'), $this->createProductIn('Produit deux')]);

		$lines = \selling\SellingSetting::$productsStepLines;
		\selling\SellingSetting::$productsStepLines = 1;

		try {

			$response = $this->getStats(['step' => \learning\UsageLib::MONTH]);
			$this->assertEquals([400, 'Item::step.lines'], [$response['status'], $response['body'][0]['code'] ?? NULL], 'deux lignes au-delà d\'une');

			$this->assertEquals(200, $this->getStats()['status'], 'sans pas, la borne ne s\'applique pas');

		} finally {
			\selling\SellingSetting::$productsStepLines = $lines;
		}

	}

	/**
	 * Une boutique ou un marché d'une autre structure rendent le même 404 qu'un identifiant absent.
	 */
	public function testOtherStructure(): void {

		$eStructureOther = $this->getStructureOther();

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'la structure F2') === FALSE) {
			return;
		}

		$eShopOther = $this->inStructure($eStructureOther, fn() => $this->createShop('Boutique F2', ['structure' => $eStructureOther]));
		$eSaleMarketOther = $this->inStructure($eStructureOther, fn() => $this->createMarket(['structure' => $eStructureOther]));

		foreach([['shop' => $eShopOther['id']], ['shop' => 999999999], ['market' => $eSaleMarketOther['id']], ['market' => 999999999]] as $get) {

			$response = $this->getStats($get);

			$this->assertEquals([404, 'not_found'], [$response['status'], $response['body'][0]['code'] ?? NULL], json_encode($get));

		}

		// Une vente de la structure n'est pas un marché
		$eSale = $this->sell([$this->createProductIn('Produit en direct')]);

		$this->assertEquals(404, $this->getStats(['market' => $eSale['id']])['status'], 'une vente qui n\'est pas un marché');

	}

	/**
	 * La période se borne à 366 jours, les deux bornes comprises, et deux filtres ensemble sont refusés.
	 */
	public function testArguments(): void {

		$this->assertEquals(200, $this->getStats(['dateFrom' => '2024-01-01', 'dateTo' => '2024-12-31'])['status'], '366 jours');

		$response = $this->getStats(['dateFrom' => '2024-01-01', 'dateTo' => '2025-01-01']);
		$this->assertEquals([400, 'Item::dateTo.periodMax'], [$response['status'], $response['body'][0]['code'] ?? NULL], '367 jours');

		$response = $this->getStats(['dateFrom' => self::TO, 'dateTo' => self::FROM]);
		$this->assertEquals(400, $response['status'], 'bornes inversées');

		$response = $this->callApi('GET', 'saleItemStats', get: ['dateFrom' => self::FROM]);
		$this->assertEquals(400, $response['status'], 'dateTo exigé');

		foreach([['shop' => 1, 'market' => 1], ['shop' => 1, 'profile' => Sale::MARKET], ['market' => 1, 'profile' => Sale::SALE]] as $get) {
			$response = $this->getStats($get);
			$this->assertEquals([400, 'Item::filters.exclusive'], [$response['status'], $response['body'][0]['code'] ?? NULL], json_encode($get));
		}

		$response = $this->getStats(['profile' => 'purchase']);
		$this->assertEquals(400, $response['status'], 'les achats ne sont pas un profil');

	}

	/**
	 * S5 : sur une boutique collective, la productrice ne lit que ses articles, et la structure qui tient la boutique
	 * que les siens, comme l'onglet Boutiques.
	 */
	public function testSharedShop(): void {

		$eStructureOther = $this->getStructureOther();

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'la structure F2') === FALSE) {
			return;
		}

		// La boutique collective est tenue par F2 et rejointe par la structure du test
		$eShop = $this->inStructure($eStructureOther, fn() => $this->createShop('Boutique collective F2', ['structure' => $eStructureOther, 'shared' => TRUE, 'hasPoint' => FALSE]));
		$this->joinAsProducer($eShop, $this->eStructure);

		$eProduct = $this->createProductIn('Produit de la productrice');
		$eProductHost = $this->createProductIn('Produit de l\'animatrice', $eStructureOther);

		$this->sell([$eProduct], ['shop' => $eShop]);
		$this->sell([$eProductHost], ['shop' => $eShop, 'customer' => $this->getCustomer()], eStructure: $eStructureOther);

		$this->assertEquals([$eProduct['id']], array_keys($this->getLines(['shop' => $eShop['id']])), 'la productrice lit ses seuls articles de la boutique rejointe');

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($eStructureOther['id']);
		\structure\StructureLib::connectDatabase($eStructureOther, migrate: FALSE);

		try {
			$this->assertEquals([$eProductHost['id']], array_keys($this->getLines(['shop' => $eShop['id']])), 'l\'animatrice lit ses seuls articles');
		} finally {
			\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);
			\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);
		}

	}

	/**
	 * Les droits de la page, jugés avant toute lecture : sans l'analyse des ventes, refusé, et avec elle, une boutique
	 * reste refusée à qui ne gère pas, avant de savoir si elle existe. La personne du planning de F1 sous un jeton qui
	 * n'est pas une clé, comme `product/test/RoleGuardApi` : `authorized()` ne sert aujourd'hui ces jetons qu'à un
	 * administrateur, le test joue donc la route après lui.
	 */
	public function testRights(): void {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_PLANNING)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$eRole = \structure\Member::model()
			->select(['role' => \structure\Role::getSelection()])
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->get()['role'];

		$eRole['commercialisationAnalyze'] = FALSE;
		\structure\RoleLib::update($eRole, ['commercialisationAnalyze']);

		// Avant la personne du jeton : la boutique du décor se crée sous l'administrateur
		$eShop = $this->getShop();

		$this->connectByToken($eUser);

		$this->assertEquals('user_not_allowed', $this->getRefusal([]), 'sans l\'analyse des ventes');
		$this->assertEquals('user_not_allowed', $this->getRefusal(['shop' => '999999999']), 'sans l\'analyse des ventes, avant la boutique');
		$this->assertEquals('user_not_allowed', $this->getRefusal(['product' => '999999999']), 'sans l\'analyse des ventes, avant le produit');
		$this->assertEquals('user_not_allowed', $this->getRefusal(['plant' => '999999999']), 'sans l\'analyse des ventes, avant l\'espèce');

		$eRole['commercialisationAnalyze'] = TRUE;
		\structure\RoleLib::update($eRole, ['commercialisationAnalyze']);
		$this->connectByToken($eUser);

		$this->assertEquals([TRUE, FALSE], [$this->eStructure->canAnalyzeCommercialisation(), $this->eStructure->canManage()], 'prémisse : la personne analyse sans gérer');
		$this->assertEquals(NULL, $this->getRefusal([]), 'avec l\'analyse des ventes');
		$this->assertEquals('user_not_allowed', $this->getRefusal(['shop' => (string)$eShop['id']]), 'une boutique sans gérer');
		$this->assertEquals('user_not_allowed', $this->getRefusal(['shop' => '999999999']), 'une boutique absente sans gérer');

		// Sans la lecture de la caisse : un filtre des marchés est refusé
		$this->assertEquals('scope_not_allowed', $this->getRefusal(['profile' => Sale::MARKET], ['commercialisation.sales:read']), 'les marchés sans le scope de la caisse');
		$this->assertEquals('scope_not_allowed', $this->getRefusal(['market' => '999999999'], ['commercialisation.sales:read']), 'un marché sans le scope de la caisse');

	}

	/**
	 * Sans le scope de la caisse, le cumul laisse les marchés de côté, dans la requête.
	 */
	public function testWithoutMarketScope(): void {

		$eProductDirect = $this->createProductIn('Produit en direct');
		$this->sell([$eProductDirect]);
		$this->sellAtMarket([$this->createProductIn('Produit de marché')]);

		$this->connectByToken($this->getAdmin());

		$this->assertEquals([$eProductDirect['id']], $this->getProducts(['commercialisation.sales:read']), 'sans le scope de la caisse');
		$this->assertEquals(2, count($this->getProducts(['commercialisation.sales:read', 'commercialisation.market:read'])), 'avec lui');

	}

	/**
	 * S3 : le cumul ne suit pas les réglages d'écran de la personne du jeton. Une adhésion qui regarde les achats
	 * (`viewSellingTransaction`) et le détail des paniers (`viewAnalyzeComposition`) lit le même cumul qu'avec les
	 * réglages par défaut.
	 */
	public function testViewsOfTheMember(): void {

		$eProduct = $this->createProductIn('Panier vendu');
		$eProductIngredient = $this->createProductIn('Ingrédient du panier');

		$eSale = $this->sell([$eProduct, $eProductIngredient]);

		// Sans build() ni composition du catalogue : seuls les deux liens que lit le filtre des paniers
		// (`filterItemComposition()`) font de la première ligne un panier et de la seconde son ingrédient, ce que
		// l'affichage par défaut et l'affichage des ingrédients séparent
		$cItem = Item::model()
			->select('id', 'product')
			->whereSale($eSale)
			->getCollection(index: 'product');

		Item::model()->update($cItem[$eProduct['id']], ['composition' => $eSale]);
		Item::model()->update($cItem[$eProductIngredient['id']], ['ingredientOf' => $cItem[$eProduct['id']]]);

		$eUser = $this->getAdmin();

		$this->connectByToken($eUser);
		$expected = $this->runRoute([], ['commercialisation.sales:read', 'commercialisation.market:read'])->getOutput()['list'];

		$this->assertEquals([$eProduct['id']], array_column($expected, 'product'), 'prémisse : le panier sans son ingrédient, réglages par défaut');

		// Sans build() : un réglage d'écran s'écrit par le geste de la page, que le test remplace par sa seule valeur
		\structure\Member::model()
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->update([
				'viewSellingTransaction' => \structure\Member::PURCHASE,
				'viewAnalyzeComposition' => \structure\Member::INGREDIENT,
			]);

		$this->connectByToken($eUser);

		$this->assertEquals([\structure\Member::PURCHASE, \structure\Member::INGREDIENT], [$this->eStructure->getMember()['viewSellingTransaction'], $this->eStructure->getMember()['viewAnalyzeComposition']], 'prémisse : la personne regarde les achats et les ingrédients');
		$this->assertEquals($expected, $this->runRoute([], ['commercialisation.sales:read', 'commercialisation.market:read'])->getOutput()['list'], 'le même cumul sous ces réglages');

	}

	/** La personne en ligne sous un jeton borné à la structure du test, comme le pose `connect()`. */
	private function connectByToken(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], ['commercialisation.sales:read', 'commercialisation.market:read']);
		\structure\MemberLib::clearCache();

	}

	private function getRouteInfo(): array {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		return new \ReflectionProperty(\Api::class, 'routes')->getValue()['GET']['saleItemStats'];

	}

	/** La route jouée après `authorized()`, sous un jeton qui n'est pas une clé : ce qu'elle rend, ou l'exception. */
	private function runRoute(array $query, array $scopes): \ApiData {

		$routeInfo = $this->getRouteInfo();

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]), $scopes);
		$data->eStructure = $this->eStructure;
		$data->query = $query + ['dateFrom' => self::FROM, 'dateTo' => self::TO];

		new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
		($routeInfo['callback'])($data);

		return $data;

	}

	private function getRefusal(array $query, array $scopes = ['commercialisation.sales:read', 'commercialisation.market:read']): ?string {

		try {
			$this->runRoute($query, $scopes);
		} catch(\ApiException $e) {
			return $e->getCode();
		}

		return NULL;

	}

	private function getProducts(array $scopes): array {
		return array_column($this->runRoute([], $scopes)->getOutput()['list'], 'product');
	}

}
?>
