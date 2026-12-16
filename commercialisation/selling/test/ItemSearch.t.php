<?php
namespace selling;

/**
 * Photographie du comportement actuel de l'ajout d'articles à une vente depuis
 * un produit (commercialisation/selling/page/item.p.php) : article préparé
 * depuis le produit et la grille du client (ItemLib::getNew()), articles
 * construits depuis le formulaire (buildFromInput()), recopie des champs du
 * produit à la création (Item::fillFromProduct()), doublon de marché, produits
 * désactivés à la duplication, frais de port.
 *
 * Écrit sur l'existant avant le chantier variantes-de-produits, à rejouer avant
 * chaque lot.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Une grille en
 * doublon et un prix de marché invalide sont refusés sans toucher à la transaction
 * de l'appelant.
 *
 * Lancement : dev/test package=selling file=ItemSearch
 */
class ItemSearchTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	/** Chaque grille de fixture est posée par ici, qui arrête la méthode dès que le Lib refuse. */
	private function createGrid(array $properties): bool {

		$fw = new \FailWatch();

		GridLib::create(new Grid(['structure' => $this->eStructure] + $properties));

		if($fw->ko()) {
			$this->assertFail('grille en doublon : '.json_encode($fw->get()));
			return FALSE;
		}

		return TRUE;

	}

	private function getSale(int $id): Sale {
		return SaleLib::getById($id);
	}

	/**
	 * Une vente brouillon, posée par le test dans sa propre transaction.
	 *
	 * Elle était lue par son id jusqu'au 2026-08-31, où un autre chantier a livré la vente témoin :
	 * acceptCreateItems() est alors passée à FALSE et la méthode a échoué sur une donnée que ce
	 * fichier ne pose pas. Un id figé n'aurait fait que déplacer la même fragilité.
	 */
	private function createSaleDraft(): Sale {

		// Sans remise ni grille : les prix attendus sont ceux du produit
		$eCustomer = $this->getCustomerOther();

		$this->assertEquals(0, $eCustomer['discount'], 'le client de la vente ne porte aucune remise');

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => Sale::NORMAL,
			'preparationStatus' => Sale::DRAFT,
			'deliveredAt' => date('Y-m-d'),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		SaleLib::create($eSale);

		return $this->getSale($eSale['id']);

	}

	/** Le POST de doCreateCollection : une colonne par propriété, une ligne par article. */
	private function getInput(array $lines): array {

		$input = [];

		foreach($lines as $position => $line) {

			$line += ['product' => '', 'nature' => Item::GOOD, 'organic' => \product\Product::NO, 'qualities' => [], 'name' => '', 'packaging' => '', 'locked' => Item::PRICE, 'unit' => '', 'unitPrice' => '', 'unitPriceDiscount' => '', 'number' => '', 'price' => '', 'vatRate' => 5.5];

			foreach($line as $property => $value) {
				$input[$property][$position] = $value;
			}

		}

		return $input;

	}

	private function getItems(Sale $eSale): \Collection {

		return Item::model()
			->select(Item::getSelection())
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** item.p.php create : l'article proposé depuis le produit, avec ou sans grille. */
	public function testGetNewFromProduct(): void {

		$eSale = $this->createSaleDraft();
		$eProduct = $this->getProduct();

		$this->assertTrue(ItemLib::isCompatible($eSale, $eProduct));
		$this->assertTrue($eSale->acceptCreateItems());

		$eItem = ItemLib::getNew($eSale, $eProduct, new Grid());

		$this->assertEquals($this->getProduct()['name'], $eItem['name']);
		$this->assertEquals($this->getProduct()['id'], $eItem['product']['id']);
		$this->assertEquals(2.7, $eItem['unitPrice'], 'prix particulier du produit');
		$this->assertEquals(NULL, $eItem['unitPriceInitial']);
		$this->assertEquals(NULL, $eItem['packaging'], 'pas de conditionnement pour un particulier');
		$this->assertEquals('kg', $eItem['unit']['fqn']);
		$this->assertEquals(Item::PRICE, $eItem['locked']);
		$this->assertEquals($eProduct['organic'], $eItem['organic']);
		$this->assertEquals(\product\ProductSetting::getVatRate($this->eStructure, $this->eStructure->conf(Configuration::class)['defaultVat']), $eItem['vatRate']);
		$this->assertTrue($eItem['grid']->empty());

		// Avec une grille : le prix de la grille remplace celui du produit
		$eItem = ItemLib::getNew($eSale, $eProduct, new Grid(['price' => 2.0, 'priceInitial' => 2.5, 'priceSteps' => []]));
		$this->assertEquals(2.0, $eItem['unitPrice']);
		$this->assertEquals(2.5, $eItem['unitPriceInitial']);
		$this->assertTrue($eItem['grid']->notEmpty());

		// Vente pro : prix pro et conditionnement pro
		$eSalePro = clone $eSale;
		$eSalePro['type'] = Customer::PRO;
		$eItem = ItemLib::getNew($eSalePro, $eProduct, new Grid());
		$this->assertEquals(1.9, $eItem['unitPrice']);
		$this->assertEquals(10.0, $eItem['packaging']);

		// Sans produit : ligne libre, sans unité ni prix
		$eItem = ItemLib::getNew($eSale, new \product\Product(), new Grid());
		$this->assertEquals(NULL, $eItem['name']);
		$this->assertTrue($eItem['unit']->empty());

		// Un produit d'une autre structure n'est pas compatible
		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);
		$eProductOther = $this->inStructure($eStructureOther, fn() => \product\Product::model()->select(['id', 'structure'])->whereStructure($eStructureOther)->sort(['id' => SORT_ASC])->get());
		$this->assertTrue($eProductOther->notEmpty(), 'la structure étrangère du décor a un produit');
		$this->assertFalse(ItemLib::isCompatible($eSale, $eProductOther));

	}

	/** Grilles tarifaires : celle du client prime sur celle de son groupe, appliquées à l'ajout d'article. */
	public function testGridByCustomerAndGroup(): void {

		$eCustomer = $this->getCustomerInGroup();
		$this->assertEquals([$this->getCustomerGroup()['id']], $eCustomer['groups'], 'le client du décor est bien dans son groupe');

		$eProduct1 = $this->getProduct();
		$eProduct2 = $this->getProductOther();

		if(
			$this->createGrid(['group' => $this->getCustomerGroup(), 'product' => $eProduct1, 'price' => 1.5]) === FALSE or
			$this->createGrid(['customer' => $eCustomer, 'product' => $eProduct1, 'price' => 2.0, 'priceInitial' => 2.5]) === FALSE or
			$this->createGrid(['group' => $this->getCustomerGroup(), 'product' => $eProduct2, 'price' => 3.5]) === FALSE
		) {
			return;
		}

		$eGrid = GridLib::calculateByCustomer($eCustomer, $eProduct1);
		$this->assertEquals(2.0, $eGrid['price'], 'la grille du client passe devant celle du groupe');
		$this->assertEquals(2.5, $eGrid['priceInitial']);

		$eGrid = GridLib::calculateByCustomer($eCustomer, $eProduct2);
		$this->assertEquals(3.5, $eGrid['price'], 'grille du groupe');

		$cGrid = GridLib::calculateByCustomer($eCustomer);
		$this->assertEquals([2.0, 3.5], [$cGrid[$this->getProduct()['id']]['price'], $cGrid[$this->getProductOther()['id']]['price']]);

		$cGrid = GridLib::calculateByGroup($this->getCustomerGroup());
		$this->assertEquals(1.5, $cGrid[$this->getProduct()['id']]['price']);

		$this->assertEquals(2, GridLib::getByProduct($eProduct1)->count());

		// L'article proposé au client porte le prix de sa grille (item.p.php create + generateItemsByCustomer)
		$eSale = $this->createSaleDraft();
		$eSale['customer'] = $eCustomer;

		$cProduct = new \Collection([$this->getProduct()['id'] => $eProduct1, $this->getProductOther()['id'] => $eProduct2]);
		$grids = ItemLib::generateItemsByCustomer($cProduct, $eCustomer, $eSale);

		$this->assertEquals(2, $grids);
		$this->assertEquals(2.0, $cProduct[$this->getProduct()['id']]['item']['unitPrice']);
		$this->assertEquals(3.5, $cProduct[$this->getProductOther()['id']]['item']['unitPrice']);

	}

	/** doCreateCollection : les articles construits depuis le formulaire, créés, et les champs recopiés du produit. */
	public function testBuildFromInputAndCreate(): void {

		$eSale = $this->createSaleDraft();

		// Un produit qui porte tout ce qu'un article recopie
		$eProduct = new \product\Product([
			'structure' => $this->eStructure, 'status' => \product\Product::ACTIVE, 'profile' => \product\Product::PLANT,
			'name' => 'Poivron recopie', 'variety' => 'Corno', 'reference' => 'POIV-01', 'origin' => 'Auvergne', 'additional' => 'Calibre 2', 'distribution' => \product\Product::PRODUCTION,
			'unit' => new \product\Unit(['id' => 374]), 'plant' => new \plant\Plant(), 'duplicateOf' => new \product\Product(),
			'vat' => 2, 'organic' => \product\Product::YES, 'qualities' => new \Set([\product\Product::DEMETER]), 'discountable' => FALSE,
			'private' => TRUE, 'privatePrice' => 3.0, 'pro' => TRUE, 'proPrice' => 2.0,
		]);
		\product\ProductLib::create($eProduct);

		$fw = new \FailWatch();

		$cItem = ItemLib::buildFromInput($eSale, $this->getInput([
			0 => ['product' => $eProduct['id'], 'unitPrice' => 3.0, 'unitPriceDiscount' => 2.5, 'number' => 2],
			1 => ['product' => $this->getProduct()['id'], 'unitPrice' => 2.7, 'number' => 1.5],
			2 => ['nature' => Item::SERVICE, 'name' => 'Livraison express', 'unitPrice' => 4.0, 'number' => 1],
		]), TRUE);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(3, $cItem->count());

		$this->assertEquals('Poivron recopie / Corno', $cItem[0]['name'], 'le nom posté est ignoré, celui du produit fait foi');
		$this->assertEquals(2.5, $cItem[0]['unitPrice']);
		$this->assertEquals(3.0, $cItem[0]['unitPriceInitial']);
		$this->assertEquals(Item::SERVICE, $cItem[2]['nature']);
		$this->assertTrue($cItem[2]['unit']->empty());

		ItemLib::createCollection($eSale, $cItem);

		$cItemSaved = $this->getItems($eSale)->find(fn($eItem) => $eItem['product']->notEmpty() and $eItem['product']->is($eProduct));
		$this->assertEquals(1, $cItemSaved->count());
		$eItemSaved = $cItemSaved->first();

		$this->assertEquals('kg', $eItemSaved['unit']['fqn']);
		$this->assertEquals('POIV-01', $eItemSaved['reference']);
		$this->assertEquals('Auvergne', $eItemSaved['origin']);
		$this->assertEquals('Calibre 2', $eItemSaved['additional']);
		$this->assertEquals(\product\Product::YES, $eItemSaved['organic']);
		$this->assertTrue($eItemSaved['qualities']->value(\product\Product::DEMETER));
		$this->assertFalse($eItemSaved['discountable']);
		$this->assertEquals(Item::GOOD, $eItemSaved['nature']);
		$this->assertEquals(\product\Product::PRODUCTION, $eItemSaved['distribution']);
		$this->assertEquals(5.0, $eItemSaved['price'], '2 × 2,50');
		// Le prix barré de la ligne suit le prix barré unitaire, comme le montant total suit le prix
		// unitaire : 2 × 3,00 avant remise contre 2 × 2,50 après (backlog n° 4, corrigé au lot L2 —
		// la colonne restait NULL alors que l'API l'expose, selling/api/Item_0_1beta.a.php:46)
		$this->assertEquals(6.0, $eItemSaved['priceInitial']);
		$this->assertEquals(3.0, $eItemSaved['unitPriceInitial']);
		$this->assertEquals($eSale['type'], $eItemSaved['type']);
		$this->assertEquals($eSale['preparationStatus'], $eItemSaved['status']);

		// Les refus : remise supérieure ou égale au prix, formulaire vide
		$fw = new \FailWatch();
		ItemLib::buildFromInput($eSale, $this->getInput([0 => ['product' => $this->getProduct()['id'], 'unitPrice' => 2.0, 'unitPriceDiscount' => 2.0, 'number' => 1]]), TRUE);
		$this->assertTrue($fw->has('Item::unitPriceDiscount.value'), json_encode($fw->get()));

		$fw = new \FailWatch();
		ItemLib::buildFromInput($eSale, [], TRUE);
		$this->assertTrue($fw->has('Item::createEmpty'), json_encode($fw->get()));

		$fw = new \FailWatch();
		$this->assertEquals(0, ItemLib::buildFromInput($eSale, [], FALSE)->count());
		$this->assertTrue($fw->ok());

		// Un produit d'une autre structure est refusé
		$eProductOther = \product\Product::model()->select('id')->whereStructure('!=', $this->eStructure)->whereStatus(\product\Product::ACTIVE)->sort(['id' => SORT_ASC])->get();
		$fw = new \FailWatch();
		ItemLib::buildFromInput($eSale, $this->getInput([0 => ['product' => $eProductOther['id'], 'unitPrice' => 1.0, 'number' => 1]]), TRUE);
		$this->assertTrue($fw->has('Item::product.loaded'), json_encode($fw->get()));

	}

	/** Marché : un produit déjà présent sur le marché ne se rajoute pas. */
	public function testMarketDuplicateIsRefused(): void {

		$eSaleMarket = $this->createMarket();
		$this->assertTrue($eSaleMarket->isMarket());

		$this->createItem($eSaleMarket, $this->getProduct());

		$eItemExisting = Item::model()
			->select(['product'])
			->whereSale($eSaleMarket)
			->whereProduct('!=', NULL)
			->whereIngredientOf(NULL)
			->get();

		$this->assertTrue($eItemExisting->notEmpty(), 'le marché du décor porte bien l\'article qui servira de doublon');

		$fw = new \FailWatch();
		ItemLib::buildFromInput($eSaleMarket, $this->getInput([0 => ['product' => $eItemExisting['product']['id'], 'unitPrice' => 1.0, 'number' => 1]]), TRUE);
		$this->assertTrue($fw->has('Item::createDuplicateProductMarket'), json_encode($fw->get()));

		// Sur une vente ordinaire, le même produit peut apparaître deux fois
		$eSale = $this->createSaleDraft();
		$fw = new \FailWatch();
		$cItem = ItemLib::buildFromInput($eSale, $this->getInput([
			0 => ['product' => $this->getProduct()['id'], 'unitPrice' => 2.7, 'number' => 1],
			1 => ['product' => $this->getProduct()['id'], 'unitPrice' => 2.7, 'number' => 2],
		]), TRUE);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(2, $cItem->count());

	}

	/**
	 * L2 · une ligne vendue depuis une variante porte le nom de sa famille. C'est le point de
	 * passage unique des documents : facture, devis, bon de livraison, étiquettes, ticket de
	 * caisse et export CSV lisent tous Item.name, jamais le produit.
	 *
	 * Le cas photographie aussi deux comportements qui ne sont pas des invariants : le nom
	 * composé cède à un nom posté en mise à jour (Item::name est dans getPropertiesUpdate(),
	 * web comme API), et deux sœurs d'une même famille s'ajoutent librement au même marché,
	 * checkMarketDuplicate() comparant des lignes vendues et non des familles.
	 */
	public function testItemNameCarriesTheProductFamily(): void {

		$eSale = $this->createSaleDraft();

		$eProductVariantFirst = $this->createProduct('Chou témoin L2');
		$eProductPrincipal = \product\VariantLib::enable($eProductVariantFirst);

		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation des variantes refusée');

		$eProductVariantSister = new \product\Product([
			'structure' => $this->eStructure, 'status' => \product\Product::ACTIVE, 'profile' => \product\Product::PLANT,
			'name' => 'Botte de trois', 'variantOf' => $eProductPrincipal,
			'unit' => new \product\Unit(['id' => 374]), 'plant' => new \plant\Plant(), 'duplicateOf' => new \product\Product(),
			'vat' => 2, 'organic' => \product\Product::NO, 'qualities' => new \Set(), 'private' => TRUE, 'privatePrice' => 4.0, 'pro' => TRUE, 'proPrice' => 3.0,
		]);

		$fw = new \FailWatch();
		\product\ProductLib::create($eProductVariantSister);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eProductSimple = $this->createProduct('Chou témoin L2 sans variante');

		$fw = new \FailWatch();
		$cItem = ItemLib::buildFromInput($eSale, $this->getInput([
			0 => ['product' => $eProductVariantSister['id'], 'unitPrice' => 4.0, 'number' => 1, 'name' => 'nom posté ignoré'],
			1 => ['product' => \product\ProductLib::getById($eProductVariantFirst['id'])['id'], 'unitPrice' => 3.0, 'number' => 1],
			2 => ['product' => $eProductSimple['id'], 'unitPrice' => 3.0, 'number' => 1],
		]), TRUE);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals('Chou témoin L2 - Botte de trois', $cItem[0]['name'], 'la sœur renommée porte sa famille');
		$this->assertEquals('Chou témoin L2', $cItem[1]['name'], 'la variante homonyme de son principal ne le répète pas');
		$this->assertEquals('Chou témoin L2 sans variante', $cItem[2]['name'], 'un produit sans variante rend le nom d\'aujourd\'hui');

		ItemLib::createCollection($eSale, $cItem);

		$cItemSaved = $this->getItems($eSale)->find(fn($eItem) => $eItem['product']->notEmpty() and $eItem['product']->is($eProductVariantSister));
		$this->assertEquals(1, $cItemSaved->count());

		$eItemSaved = $cItemSaved->first();
		$this->assertEquals('Chou témoin L2 - Botte de trois', $eItemSaved['name'], 'le nom est gelé sur la ligne, c\'est lui que les documents impriment');

		// Le contenant ne se vend pas : la porte est fermée au build, web et API
		$fw = new \FailWatch();
		ItemLib::buildFromInput($eSale, $this->getInput([0 => ['product' => $eProductPrincipal['id'], 'unitPrice' => 3.0, 'number' => 1]]), TRUE);
		$this->assertTrue($fw->has('Item::product.sellable'), json_encode($fw->get()));

		// Le nom composé n'est pas un invariant : une mise à jour le remplace par ce qui est posté
		$fw = new \FailWatch();
		$eItemSaved->build(['name'], ['name' => 'Renommé à la main'], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals('Renommé à la main', $eItemSaved['name']);

		// Deux sœurs au même marché restent deux lignes vendables distinctes
		$eSaleMarket = $this->createMarket();
		$this->assertTrue($eSaleMarket->isMarket());

		$fw = new \FailWatch();
		$cItemMarket = ItemLib::buildFromInput($eSaleMarket, $this->getInput([
			0 => ['product' => $eProductVariantFirst['id'], 'unitPrice' => 3.0, 'number' => 1],
			1 => ['product' => $eProductVariantSister['id'], 'unitPrice' => 4.0, 'number' => 1],
		]), TRUE);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(2, $cItemMarket->count());

	}

	/** Duplication et avoir : un produit supprimé n'est pas repris, un produit inactif l'est encore. */
	public function testDuplicateSkipsUnmanipulableProduct(): void {

		$eSale = $this->createSaleDraft();
		$eProductA = $this->createProduct('Duplication A');
		$eProductB = $this->createProduct('Duplication B');

		$before = ItemLib::getBySaleForDuplicate($eSale)->count();
		$creditBefore = ItemLib::getBySaleForCreditNote($eSale)->count();

		$cItem = ItemLib::buildFromInput($eSale, $this->getInput([
			0 => ['product' => $eProductA['id'], 'unitPrice' => 3.0, 'number' => 1],
			1 => ['product' => $eProductB['id'], 'unitPrice' => 3.0, 'number' => 1],
			2 => ['nature' => Item::GOOD, 'name' => 'Sans produit', 'unitPrice' => 1.0, 'number' => 1],
		]), TRUE);
		ItemLib::createCollection($eSale, $cItem);

		$this->assertEquals($before + 3, ItemLib::getBySaleForDuplicate($eSale)->count());

		$eProductB['status'] = \product\Product::DELETED;
		\product\ProductLib::update($eProductB, ['status']);

		$cItemDuplicate = ItemLib::getBySaleForDuplicate($eSale);
		$this->assertEquals($before + 2, $cItemDuplicate->count());
		$this->assertTrue($cItemDuplicate->find(fn($eItem) => $eItem['product']->notEmpty() and $eItem['product']->is($eProductB))->empty());
		$this->assertTrue($cItemDuplicate->first()['grid']->empty(), 'la grille est remise à zéro pour la nouvelle vente');

		$this->assertEquals($creditBefore + 2, ItemLib::getBySaleForCreditNote($eSale)->count());

		$eProductA['status'] = \product\Product::INACTIVE;
		\product\ProductLib::update($eProductA, ['status']);
		$this->assertEquals($before + 2, ItemLib::getBySaleForDuplicate($eSale)->count());

	}

	/** Vente par groupe de clients ou par plusieurs clients : produits proposés, articles générés, grilles du groupe. */
	public function testGenerateItemsByGroupAndCustomers(): void {

		$eSale = $this->createSaleDraft();
		$eCustomerGroup = $this->getCustomerGroup();
		$eProduct1 = $this->getProduct();
		$eProduct2 = $this->getProductOther();

		if($this->createGrid(['group' => $eCustomerGroup, 'product' => $eProduct1, 'price' => 1.5]) === FALSE) {
			return;
		}

		// Les produits d'une vente : actifs, du type de la vente, indexés par id
		$cProduct = SaleLib::getForSale($eSale);
		$this->assertTrue($cProduct->offsetExists($this->getProduct()['id']));
		$this->assertEquals(0, $cProduct->find(fn($eProduct) => $eProduct[$eSale['type']] === FALSE or $eProduct['status'] !== \product\Product::ACTIVE)->count());
		// Un produit principal à variantes n'est pas vendable (Product::acceptSell() : variants
		// === 0) et getForSale() l'écarte depuis le chantier des variantes : la référence pose
		// le même filtre, sinon elle compte des lignes que la vente ne peut pas proposer.
		$this->assertEquals(\product\Product::model()->whereStructure($this->eStructure)->whereStatus(\product\Product::ACTIVE)->where($eSale['type'], TRUE)->whereVariants(0)->count(), $cProduct->count());
		$this->assertFalse($cProduct->contains(fn($eProduct) => $eProduct['variants'] > 0), 'aucun produit principal dans les produits d\'une vente');
		$this->assertFalse(SaleLib::getForSale($eSale, excludeComposition: TRUE)->contains(fn($eProduct) => $eProduct['profile'] === \product\Product::COMPOSITION));

		// Par groupe : la grille du groupe s'applique
		$cProductGroup = new \Collection([$this->getProduct()['id'] => $eProduct1, $this->getProductOther()['id'] => $eProduct2]);
		$grids = ItemLib::generateItemsByGroup($cProductGroup, $eCustomerGroup, $eSale);
		$this->assertEquals(1, $grids);
		$this->assertEquals(1.5, $cProductGroup[$this->getProduct()['id']]['item']['unitPrice']);
		$this->assertEquals(4.0, $cProductGroup[$this->getProductOther()['id']]['item']['unitPrice']);

		// Par plusieurs clients : aucune grille, le prix du produit
		$cProductCustomers = new \Collection([$this->getProduct()['id'] => $eProduct1]);
		$cCustomer = CustomerLib::getByIds([$this->getCustomerInGroup()['id'], $this->getCustomerOther()['id']]);
		$grids = ItemLib::generateItemsByCustomers($cProductCustomers, $cCustomer, $eSale);
		$this->assertEquals(0, $grids);
		$this->assertEquals(2.7, $cProductCustomers[$this->getProduct()['id']]['item']['unitPrice']);


	}

	/** Frais de port : un article muet sur le produit SHIPPING de la structure, au montant de la vente. */
	public function testCreateShipping(): void {

		$eSale = $this->createSaleDraft();
		$eSale['shipping'] = 5.0;
		$eSale['shippingVatRate'] = 20.0;

		$eProductShipping = \product\ProductLib::getShippingByStructure($this->eStructure);
		$this->assertEquals(\product\Product::SHIPPING, $eProductShipping['profile']);

		$eItem = new Item(['sale' => $eSale, 'structure' => $this->eStructure]);
		ItemLib::createShipping($eItem, $eProductShipping);

		$eItemSaved = ItemLib::getById($eItem['id']);

		$this->assertEquals($eProductShipping['id'], $eItemSaved['product']['id']);
		$this->assertEquals(Item::SILENT, $eItemSaved['nature']);
		$this->assertEquals(1.0, $eItemSaved['number']);
		$this->assertEquals(5.0, $eItemSaved['unitPrice']);
		$this->assertEquals(5.0, $eItemSaved['price']);
		$this->assertEquals(20.0, $eItemSaved['vatRate']);
		$this->assertFalse($eItemSaved['discountable']);

	}

	/** Une grille déjà existante pour le même client et le même produit est refusée. */
	public function testGridDuplicateIsRefused(): void {

		$eCustomer = $this->getCustomerInGroup();
		$eProduct = $this->getProduct();

		GridLib::create(new Grid(['structure' => $this->eStructure, 'customer' => $eCustomer, 'product' => $eProduct, 'price' => 2.0]));

		$fw = new \FailWatch();

		GridLib::create(new Grid(['structure' => $this->eStructure, 'customer' => $eCustomer, 'product' => $eProduct, 'price' => 2.1]));

		$this->assertTrue($fw->has('Grid::customer.duplicate'), json_encode($fw->get()));

	}

	/**
	 * Un prix de marché passe par `Item::build()`, comme celui de l'API : un prix invalide se refuse sur
	 * son champ (`unitPrice[<id>]`), un prix valide revient construit, un champ vide ne touche pas à
	 * l'article, et un article d'une autre vente n'est pas accepté.
	 */
	public function testMarketInvalidPriceIsRefused(): void {

		$eSaleMarket = $this->createMarket();

		$this->createItem($eSaleMarket, $this->getProduct());

		$eItemExisting = Item::model()
			->select(['id'])
			->whereSale($eSaleMarket)
			->get();

		$id = $eItemExisting['id'];

		$fw = new \FailWatch();
		MarketLib::checkNewPrices($eSaleMarket, [$id => '1000000']);
		$this->assertEquals([['Item::unitPrice.check', 'unitPrice['.$id.']']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'un prix hors des bornes de la colonne ne se refuse pas sur le champ de l\'article');

		$fw = new \FailWatch();
		$cItem = MarketLib::checkNewPrices($eSaleMarket, [$id => '2.5']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals([2.5], $cItem->getColumn('unitPrice'));

		$this->assertTrue(MarketLib::checkNewPrices($eSaleMarket, [$id => ''])->empty(), 'un champ vide a été pris pour un prix');

		$caught = FALSE;

		try {
			MarketLib::checkNewPrices($eSaleMarket, [$id + 1000000000 => '2.5']);
		} catch(\NotExpectedAction) {
			$caught = TRUE;
		}

		$this->assertTrue($caught, 'un article étranger au marché a été accepté');

	}

}
?>
