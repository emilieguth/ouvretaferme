<?php
namespace selling;

/**
 * Test bout-en-bout de l'API publique selling\SharedSale
 * (commercialisation/selling/api/SharedSale_0_1beta.a.php), les commandes de boutique partagée.
 *
 * La structure du test tient les deux rôles selon le cas. Animatrice, elle porte une commande groupée
 * répartie entre elle et la seconde structure du décor ; productrice, elle porte une vente d'une
 * commande groupée que la seconde anime. Les cas les fabriquent comme
 * shop\SaleLib::createSharedByShop(), dans la transaction du test : `SaleLib::create()` écrit dans la
 * base commune et ne connecte pas la structure de la vente.
 *
 * Lancement : dev/test package=selling file=SharedSaleApi
 */
class SharedSaleApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** La seconde structure du décor, qui partage la commande groupée avec celle du test. */
	private function getStructureOther(): \structure\Structure {

		return $this->once('structureOther', function() {

			$eStructure = \structure\Structure::model()
				->select(['id', 'type'])
				->whereId(\structure\FixtureLib::F2)
				->get();

			$this->assertTrue($eStructure->notEmpty(), 'le décor porte sa seconde structure');

			return $eStructure;

		});

	}

	/** La vente de la structure du test dans une commande groupée que l'autre structure anime. */
	private function getChildSale(): Sale {

		[, $cSale] = $this->createSharedSale($this->getStructureOther(), $this->eStructure);

		return $cSale->find(fn($eSale) => $eSale['structure']['id'] === $this->eStructure['id'])->first();

	}

	/**
	 * La boutique collective de la commande, que la commande et ses ventes portent comme `createSharedByShop()` les
	 * pose : c'est d'elle que le réalignement de la commande tire ce qu'il admet (`shop\SaleLib::synchronizeShared()`).
	 */
	private function createSharedShop(\structure\Structure $eStructureHost, \structure\Structure $eStructureProducer): \shop\Shop {

		$eShop = new \shop\Shop([
			'name' => 'Boutique de la commande groupée',
			'fqn' => 'test-api-shared-sale-'.uniqid(),
			'structure' => $eStructureHost,
			'type' => \shop\Shop::PRIVATE,
			'shared' => TRUE,
			'hasPoint' => FALSE,
			'customDisplay' => \shop\Shop::LINE,
			'productInput' => \shop\Shop::PLUS_MINUS
		]);

		// Sans build() : il jugerait l'adresse (fqn), le paiement et le partage que règle le gérant ; le test fixe des valeurs uniques et valides
		$this->inStructure($eStructureHost, fn() => \shop\ShopLib::create($eShop));

		// Sans ShareLib::create(), qui relit la boutique de l'animatrice sous la structure qui entre : la seule ligne de
		// la participation, écrite sous sa structure, le test éprouvant les ventes de la commande et non l'entrée
		$eShare = new \shop\Share([
			'shop' => $eShop,
			'structure' => $eStructureProducer,
			'position' => 1
		]);

		$this->inStructure($eStructureProducer, fn() => \shop\Share::model()->insert($eShare));

		return $eShop;

	}

	/**
	 * Une commande groupée chez l'animatrice, avec deux ventes de producteurs : l'une chez elle,
	 * l'autre chez une structure tierce. C'est le cas courant, une commande étant répartie entre 1,85
	 * producteur en moyenne.
	 */
	private function createSharedSale(\structure\Structure $eStructureHost = new \structure\Structure(), \structure\Structure $eStructureProducer = new \structure\Structure()): array {

		if($eStructureHost->empty()) {
			$eStructureHost = $this->eStructure;
			$eStructureProducer = $this->getStructureOther();
		}

		$eCustomer = $this->getCustomer();

		$eShop = $this->createSharedShop($eStructureHost, $eStructureProducer);

		$eShared = new Sale([
			'structure' => $eStructureHost,
			'profile' => Sale::SHARED,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => Sale::INCLUDING,
			'hasVat' => FALSE,
			'preparationStatus' => Sale::CONFIRMED,
			'deliveredAt' => date('Y-m-d'),
			'sharedSales' => 2,
			'priceIncludingVat' => 30.0,
			'priceExcludingVat' => 30.0,
			'shop' => $eShop,
			'shopDate' => new \shop\Date()
		]);

		$this->inStructure($eStructureHost, fn() => SaleLib::create($eShared));

		$cSale = new \Collection();

		foreach([$eStructureHost, $eStructureProducer] as $eStructure) {

			$eSale = new Sale([
				'structure' => $eStructure,
				'profile' => Sale::SALE,
				'customer' => $eCustomer,
				'sharedParent' => $eShared,
				'sharedCustomer' => $eCustomer,
				'comment' => 'Commentaire interne de '.$eStructure['id'],
				'type' => $eCustomer['type'],
				'taxes' => Sale::INCLUDING,
				'hasVat' => FALSE,
				'preparationStatus' => Sale::CONFIRMED,
				'deliveredAt' => date('Y-m-d'),
				'shop' => $eShop,
				'shopDate' => new \shop\Date()
			]);

			$this->inStructure($eStructure, fn() => SaleLib::create($eSale));

			$cSale[] = $eSale;

		}

		return [$eShared, $cSale];

	}

	/**
	 * Le cloisonnement, d'abord : la structure du test n'anime aucune boutique partagée, elle ne
	 * doit donc voir aucune des commandes groupées des autres, même celles où elle produit.
	 */
	public function testListExcludesOtherStructures(): void {

		[$eShared] = $this->createSharedSale($this->getStructureOther(), $this->eStructure);

		$response = $this->callApi('GET', 'sharedSaleList', get: ['limit' => 100]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(0, $response['body']['count']);

		// Le contrôle sait trouver : la commande existe bien, chez l'autre structure
		$this->assertEquals(1, $this->inStructure($this->getStructureOther(), fn() => Sale::model()->whereId($eShared['id'])->whereProfile(Sale::SHARED)->count()));

	}

	/** Une commande groupée d'une autre structure ne se lit pas, même en connaissant son id. */
	public function testReadRejectsOtherStructure(): void {

		[$eSale] = $this->createSharedSale($this->getStructureOther(), $this->eStructure);

		$this->assertEquals($this->getStructureOther()['id'], $eSale['structure']['id']);

		$this->assertEquals(404, $this->callApi('GET', 'sharedSale/{id}', get: ['id' => $eSale['id']])['status']);

	}

	/**
	 * Lecture seule : rien dans le produit ne crée ni ne modifie une commande groupée à la main, elle
	 * naît de la boutique et se recalcule quand une vente de producteur bouge.
	 */
	public function testWriteIsNotExposed(): void {

		[$eShared] = $this->createSharedSale();

		foreach([
			['POST', 'sharedSale', 'unknown_route'],
			['PUT', 'sharedSale/{id}', 'method_not_allowed'],
			['DELETE', 'sharedSale/{id}', 'method_not_allowed'],
		] as [$method, $route, $code]) {

			$response = $this->callApi($method, $route, body: ['comment' => 'TEST'], get: ['id' => $eShared['id']]);

			$this->assertEquals($code, $response['body'][0]['code'] ?? NULL);

		}

	}

	public function testRead(): void {

		[$eShared] = $this->createSharedSale();

		$response = $this->callApi('GET', 'sharedSale/{id}', get: ['id' => $eShared['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eShared['id'], $response['body']['id'] ?? NULL);
		$this->assertEquals(2, $response['body']['salesCount'] ?? NULL);
		$this->assertEquals(30.0, $response['body']['priceIncludingVat'] ?? NULL);
		$this->assertEquals(FALSE, $response['body']['hasVat'] ?? NULL);

		// Une commande groupée n'a pas d'articles à elle : son contenu est chez les producteurs
		$this->assertFalse(array_key_exists('items', $response['body']));
		$this->assertFalse(array_key_exists('itemsCount', $response['body']));
		// Ni facture, ni remise, ni document : elle est répartie, pas facturée
		$this->assertFalse(array_key_exists('invoice', $response['body']));
		$this->assertFalse(array_key_exists('discountPercent', $response['body']));

	}

	/**
	 * Les ventes des producteurs sortent toutes, y compris celles des autres structures : l'animateur
	 * prépare la distribution, et le cadrage tient à la commande parente, qui n'est lisible que par lui.
	 */
	public function testSalesList(): void {

		[$eShared, $cSale] = $this->createSharedSale();

		$response = $this->callApi('GET', 'sharedSale/{id}/salesList', get: ['id' => $eShared['id'], 'limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(2, $response['body']['count']);

		$structures = array_column($response['body']['list'], 'structure');

		$this->assertEquals(2, count(array_unique($structures)));
		$this->assertTrue(in_array($this->eStructure['id'], $structures));

		// Chaque vente dit à quelle commande groupée elle appartient
		foreach($response['body']['list'] as $sale) {
			$this->assertEquals($eShared['id'], $sale['sharedParent'] ?? NULL);
		}

		// Le commentaire interne reste à la structure qui tient la vente, l'animateur ne lit que le sien
		foreach($response['body']['list'] as $sale) {

			$expected = ($sale['structure'] === $this->eStructure['id']) ? 'Commentaire interne de '.$this->eStructure['id'] : NULL;

			$this->assertEquals($expected, $sale['comment'] ?? NULL, 'le commentaire interne de la vente de la structure '.$sale['structure']);

			// Comme `secured`, qui ne dit que le refus d'une suppression que seule la structure de la vente peut demander
			$this->assertEquals($sale['structure'] === $this->eStructure['id'], array_key_exists('secured', $sale), 'secured n\'est rendu que sur la vente de la structure '.$this->eStructure['id'].', ici celle de la structure '.$sale['structure']);

		}

	}

	/**
	 * Un article libre dans chaque vente de producteur, sous l'unité donnée.
	 */
	private function createItems(\Collection $cSale, \product\Unit $eUnit): void {

		foreach($cSale as $eSale) {

			$eSale['vatApplication'] = Sale::NORMAL;

			// Sans build() : il vérifierait le produit et les bornes des montants, et l'article libre posé
			// ici ne sert qu'à être relu
			$this->inStructure($eSale['structure'], fn() => ItemLib::createCollection($eSale, new \Collection([
				new Item([
					'sale' => $eSale,
					'structure' => $eSale['structure'],
					'product' => new \product\Product(),
					'unit' => $eUnit,
					'nature' => Item::GOOD,
					'name' => 'Article de '.$eSale['structure']['id'],
					'unitPrice' => 3.0,
					'unitPriceInitial' => NULL,
					'packaging' => NULL,
					'locked' => Item::PRICE,
					'organic' => \product\Product::NO,
					'qualities' => new \Set(),
					'number' => 2.0,
					'price' => 6.0,
				])
			])));

		}

	}

	/**
	 * Les articles de toutes les ventes de producteurs, pour que l'animateur compte ce qu'il distribue :
	 * sale/{id}/itemsList lui répond 404 sur la vente d'un autre producteur. Chaque ligne d'un autre
	 * dit sa vente et son producteur, et garde son compte comptable.
	 */
	public function testItemsList(): void {

		[$eShared, $cSale] = $this->createSharedSale();

		$this->createItems($cSale, new \product\Unit());

		$eSaleOther = $cSale->find(fn($eSale) => $eSale['structure']['id'] !== $this->eStructure['id'])->first();

		// Le contrôle sait trouver : la vente du producteur reste fermée par sa propre route
		$this->assertEquals(404, $this->callApi('GET', 'sale/{id}/itemsList', get: ['id' => $eSaleOther['id']])['status']);

		$response = $this->callApi('GET', 'sharedSale/{id}/itemsList', get: ['id' => $eShared['id'], 'limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(2, $response['body']['count']);

		foreach($response['body']['list'] as $item) {

			$this->assertEquals(2.0, $item['number'] ?? NULL);

			if($item['name'] === 'Article de '.$this->eStructure['id']) {
				$this->assertTrue(array_key_exists('accountNumber', $item), 'la ligne de l\'animateur garde son compte comptable');
				$this->assertTrue(array_key_exists('discountable', $item), 'et sa remise');
				$this->assertFalse(array_key_exists('structure', $item));
			} else {
				$this->assertEquals($eSaleOther['id'], $item['sale'] ?? NULL, 'la ligne d\'un producteur dit sa vente');
				$this->assertEquals($eSaleOther['structure']['id'], $item['structure'] ?? NULL, 'la ligne d\'un producteur dit son producteur');
				$this->assertFalse(array_key_exists('accountNumber', $item), 'le compte comptable du producteur ne sort pas');
				$this->assertFalse(array_key_exists('discountable', $item), 'ni sa remise, que seule sa page de vente montre');
			}

		}

		// Une commande groupée d'une autre structure ne livre pas ses articles
		[$eSaleSharedOther] = $this->createSharedSale($this->getStructureOther(), $this->eStructure);

		$this->assertEquals(404, $this->callApi('GET', 'sharedSale/{id}/itemsList', get: ['id' => $eSaleSharedOther['id']])['status']);

	}

	/**
	 * Le nom du producteur et le libellé de l'unité, que l'animateur lit sur la page de la date, sortent
	 * en clair avec la ligne d'un autre producteur et sa vente : il ne peut lire ni la fiche du
	 * producteur, ni ses unités, unit/{id} ne répondant qu'à la structure qui les tient.
	 */
	public function testProducerNameAndUnitLabels(): void {

		$eUnit = $this->inStructure($this->getStructureOther(), fn() => \product\Unit::model()
			->select(\product\Unit::getSelection())
			->whereStructure($this->getStructureOther())
			->sort(['id' => SORT_ASC])
			->get());

		if($this->assertDecorPresent($eUnit->notEmpty(), 'la seconde structure du décor a ses unités') === FALSE) {
			return;
		}

		$structureName = \structure\Structure::model()
			->select('name')
			->whereId($this->getStructureOther())
			->getValue('name');

		[$eShared, $cSale] = $this->createSharedSale();

		$this->createItems($cSale, $eUnit);

		// Contrôle du contrôle : l'unité du producteur reste illisible par sa propre route
		$this->assertEquals(404, $this->callApi('GET', 'unit/{id}', get: ['id' => $eUnit['id']])['status']);

		$items = $this->callApi('GET', 'sharedSale/{id}/itemsList', get: ['id' => $eShared['id'], 'limit' => 50])['body']['list'];
		$itemOther = current(array_filter($items, fn(array $item) => array_key_exists('structure', $item)));

		$this->assertEquals($structureName, $itemOther['structureName'] ?? NULL, 'la ligne d\'un producteur dit son nom');
		$this->assertEquals(
			['singular' => $eUnit['singular'], 'plural' => $eUnit['plural'], 'short' => $eUnit['short']],
			$itemOther['unitLabels'] ?? NULL,
			'la ligne d\'un producteur dit les libellés de son unité'
		);

		$itemSelf = current(array_filter($items, fn(array $item) => array_key_exists('structure', $item) === FALSE));

		$this->assertFalse(array_key_exists('structureName', $itemSelf), 'la ligne de l\'animateur ne répète pas son propre nom');

		$sales = $this->callApi('GET', 'sharedSale/{id}/salesList', get: ['id' => $eShared['id'], 'limit' => 50])['body']['list'];

		foreach($sales as $sale) {

			$expected = ($sale['structure'] === $this->eStructure['id']) ? $this->eStructure['name'] : $structureName;

			$this->assertEquals($expected, $sale['structureName'] ?? NULL, 'la vente de la structure '.$sale['structure'].' dit le nom de son producteur');

		}

	}

	/**
	 * Un panier d'un autre producteur sort ses ingrédients comme ses lignes, avec le nom du producteur et
	 * les libellés de l'unité : leur sélection ne les chargeait pas, et la route levait (« Undefined array
	 * key "singular" », signalé le 10/11/2026).
	 */
	public function testIngredientCarriesProducerNameAndUnitLabels(): void {

		$eUnit = $this->inStructure($this->getStructureOther(), fn() => \product\Unit::model()
			->select(\product\Unit::getSelection())
			->whereStructure($this->getStructureOther())
			->sort(['id' => SORT_ASC])
			->get());

		if($this->assertDecorPresent($eUnit->notEmpty(), 'la seconde structure du décor a ses unités') === FALSE) {
			return;
		}

		[$eShared, $cSale] = $this->createSharedSale();

		$eSaleOther = $cSale->find(fn($eSale) => $eSale['structure']['id'] !== $this->eStructure['id'])->first();
		$eSaleOther['vatApplication'] = Sale::NORMAL;

		$line = fn(string $name, array $values) => new Item($values + [
			'sale' => $eSaleOther,
			'structure' => $eSaleOther['structure'],
			'product' => new \product\Product(),
			'unit' => $eUnit,
			'nature' => Item::GOOD,
			'name' => $name,
			'unitPrice' => 3.0,
			'unitPriceInitial' => NULL,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'number' => 1.0,
			'price' => 3.0,
		]);

		// Sans build() : le panier ne sert qu'à être relu. createCollection() ne pose la composition que
		// depuis le produit, qu'un article libre n'a pas : elle s'écrit ensuite, et n'a qu'à être une vente
		// pour que la ligne sorte ses ingrédients
		$eItemBasket = $line('Panier', []);
		$this->inStructure($eSaleOther['structure'], function() use($eSaleOther, $eItemBasket, $line) {
			ItemLib::createCollection($eSaleOther, new \Collection([$eItemBasket]));
			Item::model()->update($eItemBasket, ['composition' => $eSaleOther]);
			ItemLib::createCollection($eSaleOther, new \Collection([$line('Ingrédient', ['ingredientOf' => $eItemBasket])]));
		});

		$response = $this->callApi('GET', 'sharedSale/{id}/itemsList', get: ['id' => $eShared['id'], 'limit' => 50]);

		$this->assertEquals(200, $response['status']);

		$basket = current(array_filter($response['body']['list'], fn(array $item) => $item['name'] === 'Panier'));
		$ingredient = $basket['ingredients'][0] ?? [];

		$this->assertEquals($this->getStructureOther()['id'], $ingredient['structure'] ?? NULL, 'l\'ingrédient dit son producteur');
		$this->assertTrue(($ingredient['structureName'] ?? NULL) !== NULL, 'l\'ingrédient dit le nom de son producteur');
		$this->assertEquals(
			['singular' => $eUnit['singular'], 'plural' => $eUnit['plural'], 'short' => $eUnit['short']],
			$ingredient['unitLabels'] ?? NULL,
			'l\'ingrédient dit les libellés de son unité'
		);

	}

	/**
	 * Côté producteur : sa vente porte son rattachement, sans quoi rien ne dirait qu'elle vient d'une
	 * commande groupée ni qui est le client de la boutique.
	 */
	public function testSaleCarriesSharedParent(): void {

		$eSale = $this->getChildSale();

		$this->assertTrue($eSale->notEmpty());

		$response = $this->callApi('GET', 'sale/{id}', get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eSale['sharedParent']['id'], $response['body']['sharedParent'] ?? NULL);
		$this->assertTrue(array_key_exists('sharedCustomer', $response['body']));
		$this->assertEquals($this->eStructure['id'], $response['body']['structure'] ?? NULL);

	}

	/** Une vente ordinaire n'a aucun de ces trois champs, plutôt que trois valeurs nulles. */
	public function testOrdinarySaleHasNoSharedFields(): void {

		$eSale = $this->createSale();

		$this->assertTrue($eSale['sharedParent']->empty());

		$response = $this->callApi('GET', 'sale/{id}', get: ['id' => $eSale['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertFalse(array_key_exists('sharedParent', $response['body']));
		$this->assertFalse(array_key_exists('sharedCustomer', $response['body']));
		$this->assertFalse(array_key_exists('structure', $response['body']));

	}

	/** Un producteur retrouve ses propres ventes d'une commande groupée, sans pouvoir lire celle-ci. */
	public function testSaleListFilterBySharedParent(): void {

		$eSale = $this->getChildSale();

		$response = $this->callApi('GET', 'saleList', get: [
			'sharedParent' => $eSale['sharedParent']['id'],
			'limit' => 50
		]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0);

		$expected = Sale::model()
			->whereStructure($this->eStructure)
			->whereProfile(Sale::SALE)
			->whereSharedParent($eSale['sharedParent'])
			->count();

		$this->assertEquals($expected, $response['body']['count']);

		// La commande groupée elle-même appartient à l'animateur, pas au producteur
		$this->assertEquals(404, $this->callApi('GET', 'sharedSale/{id}', get: ['id' => $eSale['sharedParent']['id']])['status']);

	}

}
?>
