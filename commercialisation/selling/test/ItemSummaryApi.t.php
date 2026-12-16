<?php
namespace selling;

require_once __DIR__.'/../../shop/test/ShareFixture.php';

/**
 * Ce qu'il reste à livrer sur une période, `saleItemSummary` (commercialisation/selling/api/Item_0_1beta.a.php) : les
 * commandes qui comptent et celles qui ne comptent pas, les filtres, les paniers, les unités, la boutique collective
 * et les refus d'arguments.
 *
 * Les commandes du décor se livrent en juin de YEAR, année antérieure à toute vente de la structure du test, et se
 * posent par le chemin de l'écran (articles construits depuis le formulaire, vente passée dans son état), dans la
 * transaction de la méthode.
 *
 * Lancement : dev/test package=selling file=ItemSummaryApi
 */
class ItemSummaryApiTest extends \catalog\CatalogFixtureTest {

	use \shop\ShareFixture;

	const YEAR = 2012;

	const FROM = self::YEAR.'-06-01';
	const TO = self::YEAR.'-06-30';

	/** Les champs d'une ligne, et eux seuls (S4 de la fiche sécurité) */
	const FIELDS = ['product', 'productLabel', 'unit', 'unitShort', 'quantity'];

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
	 * Une commande de la structure livrée le 15 juin de YEAR, une ligne par produit à `$number` unités, par le chemin
	 * de l'écran : brouillon, articles, puis chaque état jusqu'à `$preparationStatus`.
	 */
	private function order(array $products, string $preparationStatus, array $properties = [], \structure\Structure $eStructure = new \structure\Structure(), float $number = 2.0, string $deliveredAt = self::YEAR.'-06-15'): Sale {

		$eStructure = $eStructure->empty() ? $this->eStructure : $eStructure;

		return $this->inStructure($eStructure, function() use($eStructure, $products, $properties, $preparationStatus, $number, $deliveredAt) {

			$eSale = $this->createSale($properties['customer'] ?? new Customer(), $properties + [
				'structure' => $eStructure,
				'preparationStatus' => Sale::DRAFT,
				'deliveredAt' => $deliveredAt,
			]);

			foreach($products as $eProduct) {
				$this->createItem($eSale, $eProduct, $number, 3.0, $eProduct['unit']);
			}

			$steps = match($preparationStatus) {
				Sale::DRAFT => [],
				Sale::CONFIRMED => [Sale::CONFIRMED],
				Sale::PREPARED => [Sale::CONFIRMED, Sale::PREPARED],
				Sale::DELIVERED => [Sale::CONFIRMED, Sale::DELIVERED],
				Sale::CANCELED => [Sale::CONFIRMED, Sale::CANCELED],
			};

			foreach($steps as $step) {
				SaleLib::updatePreparationStatus(SaleLib::getById($eSale['id']), $step);
			}

			return SaleLib::getById($eSale['id']);

		});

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

	private function getSummary(array $get = []): array {
		return $this->callApi('GET', 'saleItemSummary', get: $get + ['dateFrom' => self::FROM, 'dateTo' => self::TO]);
	}

	/** Les quantités rendues, par identifiant de produit */
	private function getQuantities(array $get = []): array {

		$response = $this->getSummary($get);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));

		return array_column($response['body']['list'] ?? [], 'quantity', 'product');

	}

	/**
	 * Les commandes confirmées et préparées du mois s'additionnent par produit. Une commande livrée, en brouillon,
	 * annulée, restée en panier, un marché pas encore tenu, une commande hors de la période ou d'une autre structure
	 * ne comptent pas. Chaque ligne ne porte que ses champs.
	 */
	public function testPendingOrders(): void {

		$eProduct = $this->createProductIn('Produit à livrer');
		$eProductOther = $this->createProductIn('Autre produit à livrer');
		$eProductOut = $this->createProductIn('Produit hors du cumul');

		$this->order([$eProduct], Sale::CONFIRMED);
		$this->order([$eProduct, $eProductOther], Sale::PREPARED, number: 3.0);

		$this->order([$eProductOut], Sale::DELIVERED);
		$this->order([$eProductOut], Sale::DRAFT);
		$this->order([$eProductOut], Sale::CANCELED);
		$this->order([$eProductOut], Sale::CONFIRMED, deliveredAt: self::YEAR.'-07-01');

		// Écriture directe, sur la vente et ses articles : une commande restée en panier ne naît que de la boutique, qu'un
		// décor ne parcourt pas pour un état que la route doit seulement écarter
		$eSaleBasket = $this->order([$eProductOut], Sale::DRAFT);
		Sale::model()->update($eSaleBasket, ['preparationStatus' => Sale::BASKET]);
		Item::model()->whereSale($eSaleBasket)->update(['status' => Sale::BASKET]);

		$eSaleMarket = $this->createMarket(['deliveredAt' => self::YEAR.'-06-15']);
		$this->createItem($eSaleMarket, $eProductOut, 2.0, 3.0, $eProductOut['unit']);

		$eStructureOther = $this->getStructureOther();

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'la structure F2') === FALSE) {
			return;
		}

		$this->order([$this->createProductIn('Produit de F2', $eStructureOther)], Sale::CONFIRMED, ['customer' => $this->getCustomer()], $eStructureOther);

		$this->assertEquals(
			[Sale::CONFIRMED, Sale::BASKET],
			[SaleLib::getById($eSaleMarket['id'])['preparationStatus'], Item::model()->select('status')->whereSale($eSaleBasket)->get()['status']],
			'prémisse : le marché est confirmé, le panier reste un panier'
		);

		$quantities = $this->getQuantities();

		ksort($quantities);
		$expected = [$eProduct['id'] => 5.0, $eProductOther['id'] => 3.0];
		ksort($expected);

		$this->assertEquals($expected, $quantities, 'confirmées et préparées, rien d\'autre');

		foreach($this->getSummary()['body']['list'] as $line) {
			$this->assertEquals(self::FIELDS, array_keys($line), 'les champs de la ligne de '.$line['product']);
		}

	}

	/**
	 * `preparationStatus` garde un seul état, `type` les commandes des professionnels ou des particuliers.
	 */
	public function testFilters(): void {

		$eProduct = $this->createProductIn('Produit filtré');

		$this->order([$eProduct], Sale::CONFIRMED);
		$this->order([$eProduct], Sale::PREPARED, number: 3.0);

		$this->assertEquals([$eProduct['id'] => 2.0], $this->getQuantities(['preparationStatus' => Sale::CONFIRMED]), 'les confirmées');
		$this->assertEquals([$eProduct['id'] => 3.0], $this->getQuantities(['preparationStatus' => Sale::PREPARED]), 'les préparées');

		$eProductPro = $this->createProductIn('Produit pour un pro');
		$this->order([$eProductPro], Sale::CONFIRMED, ['customer' => $this->getCustomerPro()]);

		$this->assertEquals([$eProductPro['id']], array_keys($this->getQuantities(['type' => Customer::PRO])), 'les professionnels');
		$this->assertEquals([$eProduct['id']], array_keys($this->getQuantities(['type' => Customer::PRIVATE])), 'les particuliers');

	}

	/**
	 * Un panier compte comme un panier par défaut, et par ses produits avec `composition = ingredient`. S2 : une
	 * adhésion qui regarde le détail des paniers lit le même cumul par défaut.
	 */
	public function testComposition(): void {

		$eProductBasket = $this->createProductIn('Panier à livrer');
		$eProductIngredient = $this->createProductIn('Ingrédient à livrer');

		$eSale = $this->order([$eProductBasket, $eProductIngredient], Sale::CONFIRMED);

		// Sans build() ni composition du catalogue : seuls les deux liens que lit le filtre des paniers
		// (`filterItemComposition()`) font de la première ligne un panier et de la seconde son ingrédient
		$cItem = Item::model()
			->select('id', 'product')
			->whereSale($eSale)
			->getCollection(index: 'product');

		Item::model()->update($cItem[$eProductBasket['id']], ['composition' => $eSale]);
		Item::model()->update($cItem[$eProductIngredient['id']], ['ingredientOf' => $cItem[$eProductBasket['id']]]);

		$this->assertEquals([$eProductBasket['id']], array_keys($this->getQuantities()), 'le panier par défaut');
		$this->assertEquals([$eProductBasket['id']], array_keys($this->getQuantities(['composition' => \structure\Member::COMPOSITION])), 'le panier');
		$this->assertEquals([$eProductIngredient['id']], array_keys($this->getQuantities(['composition' => \structure\Member::INGREDIENT])), 'ses produits');

		$eUser = $this->getAdmin();

		// Sans build() : un réglage d'écran s'écrit par le geste de la page, que le test remplace par sa seule valeur
		\structure\Member::model()
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->update(['viewAnalyzeComposition' => \structure\Member::INGREDIENT]);

		$this->connectByToken($eUser);

		$this->assertEquals(\structure\Member::INGREDIENT, $this->eStructure->getMember()['viewAnalyzeComposition'], 'prémisse : la personne regarde le détail des paniers');
		$this->assertEquals([$eProductBasket['id']], array_column($this->runRoute([])->getOutput()['list'], 'product'), 'le panier par défaut sous ce réglage');

	}

	/**
	 * Un produit commandé dans deux unités donne deux lignes, chacune avec son unité.
	 */
	public function testTwoUnits(): void {

		$eProduct = $this->createProductIn('Produit à deux unités');

		$eUnitKg = $this->getUnitKg();
		$eUnitBunch = $this->getUnitBunch();

		$eSale = $this->order([$eProduct], Sale::CONFIRMED);
		$this->order([$eProduct], Sale::CONFIRMED, number: 4.0);

		// Écriture directe des unités : le formulaire d'un article reprend l'unité du produit, et une ligne prend une
		// autre unité quand le produit en change entre deux commandes, ce qu'un décor n'a pas à rejouer
		$cItem = Item::model()
			->select('id', 'number')
			->whereProduct($eProduct)
			->getCollection();

		foreach($cItem as $eItem) {
			Item::model()->update($eItem, ['unit' => ($eItem['number'] === 2.0) ? $eUnitKg : $eUnitBunch]);
		}

		$lines = array_map(fn(array $line) => [$line['product'], $line['unit'], $line['quantity']], $this->getSummary()['body']['list']);
		usort($lines, fn(array $line1, array $line2) => $line1[2] <=> $line2[2]);

		$this->assertEquals([[$eProduct['id'], $eUnitKg['id'], 2.0], [$eProduct['id'], $eUnitBunch['id'], 4.0]], $lines, 'une ligne par unité');

	}

	/**
	 * La période se borne à 366 jours, les deux bornes comprises, les bornes ne s'inversent pas, et chaque filtre
	 * n'admet que ses valeurs.
	 */
	public function testArguments(): void {

		$this->assertEquals(200, $this->getSummary(['dateFrom' => '2024-01-01', 'dateTo' => '2024-12-31'])['status'], '366 jours');

		$response = $this->getSummary(['dateFrom' => '2024-01-01', 'dateTo' => '2025-01-01']);
		$this->assertEquals([400, 'Item::dateTo.periodMax'], [$response['status'], $response['body'][0]['code'] ?? NULL], '367 jours');

		$this->assertEquals(400, $this->getSummary(['dateFrom' => self::TO, 'dateTo' => self::FROM])['status'], 'bornes inversées');
		$this->assertEquals(400, $this->callApi('GET', 'saleItemSummary', get: ['dateFrom' => self::FROM])['status'], 'dateTo exigé');

		foreach([['preparationStatus' => Sale::DELIVERED], ['preparationStatus' => Sale::DRAFT], ['type' => 'other'], ['composition' => 'other']] as $get) {
			$this->assertEquals(400, $this->getSummary($get)['status'], json_encode($get));
		}

	}

	/**
	 * S5 : sur une boutique collective, la productrice ne lit que ses articles, la structure qui tient la boutique que
	 * les siens, et la commande groupée (`Sale::SHARED`) reste hors du cumul.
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
		$eProductShared = $this->createProductIn('Produit de la commande groupée', $eStructureOther);

		$this->order([$eProduct], Sale::CONFIRMED, ['shop' => $eShop]);
		$this->order([$eProductHost], Sale::CONFIRMED, ['shop' => $eShop, 'customer' => $this->getCustomer()], $eStructureOther);

		// Écriture directe du profil : la commande groupée ne naît que du paiement sur la boutique collective, qu'un décor
		// ne parcourt pas pour un profil que la route doit seulement écarter
		$eSaleShared = $this->order([$eProductShared], Sale::CONFIRMED, ['shop' => $eShop, 'customer' => $this->getCustomer()], $eStructureOther);
		Sale::model()->update($eSaleShared, ['profile' => Sale::SHARED]);
		Item::model()->whereSale($eSaleShared)->update(['profile' => Sale::SHARED]);

		$this->assertEquals([$eProduct['id']], array_keys($this->getQuantities()), 'la productrice lit ses seuls articles');

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($eStructureOther['id']);
		\structure\StructureLib::connectDatabase($eStructureOther, migrate: FALSE);

		try {
			$this->assertEquals([$eProductHost['id']], array_keys($this->getQuantities()), 'l\'animatrice lit ses seuls articles, sans la commande groupée');
		} finally {
			\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);
			\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);
		}

	}

	/** La personne en ligne sous un jeton borné à la structure du test, comme le pose `connect()`. */
	private function connectByToken(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], ['commercialisation.sales:read']);
		\structure\MemberLib::clearCache();

	}

	/** La route jouée après `authorized()`, sous un jeton qui n'est pas une clé. */
	private function runRoute(array $query): \ApiData {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		$routeInfo = new \ReflectionProperty(\Api::class, 'routes')->getValue()['GET']['saleItemSummary'];

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]), ['commercialisation.sales:read']);
		$data->eStructure = $this->eStructure;
		$data->query = $query + ['dateFrom' => self::FROM, 'dateTo' => self::TO];

		new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
		($routeInfo['callback'])($data);

		return $data;

	}

}
?>
