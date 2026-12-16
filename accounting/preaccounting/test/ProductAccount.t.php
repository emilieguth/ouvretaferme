<?php
namespace preaccounting;

/**
 * Photographie du comportement actuel de la pré-comptabilité vis-à-vis des
 * produits : produits vendus sans compte (ProductLib::countForAccountingCheck(),
 * countForAccountingCheckByMonth()), compte d'un article résolu depuis le
 * produit, son profil et la configuration (selling\Item::getAccountNumber()),
 * attribution d'un compte par lot sur les articles (selling/page/item.p.php
 * doUpdateAccountNumberCollection).
 *
 * Chaque cas lisait les ventes réelles de l'année en cours et recomptait en SQL ce que le Lib
 * comptait : un rechargement de la base déplaçait les deux côtés ensemble, et l'année qui tourne
 * finissait par vider la période. Le fichier pose désormais ses produits et ses ventes sur une
 * année révolue que la structure n'a jamais servie, et attend des nombres connus d'avance.
 *
 * Écrit sur l'existant avant le chantier variantes-de-produits, à rejouer avant
 * chaque lot.
 *
 * Isolation : une transaction par méthode, annulée en tearDown() ; la base
 * comptable de la structure est sur la même connexion. Aucun rollBack() dans
 * les Libs de preaccounting.
 *
 * Lancement : dev/test package=preaccounting file=ProductAccount
 */
class ProductAccountTest extends \catalog\CatalogFixtureTest {

	/**
	 * Une année de travail par cas, et jamais la même.
	 *
	 * Elles sont antérieures à l'existence du produit, donc aucune vente ne peut les atteindre
	 * autrement que par ici, et révolues, donc aucune horloge ne les périme.
	 *
	 * Elles diffèrent parce que `ProductLib::filterForAccountingCheck()` mémoïse les identifiants
	 * vendus dans un `static` dont la clé est (structure, début, fin). Cette mémoire survit au
	 * rollback de la transaction : deux cas qui partageraient la période, le second lirait la liste
	 * de produits que le premier a posés puis annulés, et compterait zéro sans rien dire.
	 */
	private const YEAR_NAMED = 2012;
	private const YEAR_WITHOUT_ACCOUNT = 2013;
	private const YEAR_FEC = 2014;
	private const YEAR_ACCOUNT_NUMBER = 2015;

	protected function getTransactionModel(): \ModuleModel {
		return new \product\ProductModel();
	}

	/**
	 * La configuration comptable des profils, posée par le chemin de l'écran de configuration : plant
	 * en pro et en particulier sur deux comptes distincts, service et frais de port en particulier
	 * seulement, food sans rien, ce qui donne à chaque branche de `Item::getAccountNumber()` un cas.
	 */
	public function setUp(): void {

		parent::setUp();

		self::forgetConfiguration();

		$eConfiguration = $this->eStructure->conf(\account\Configuration::class);

		$fw = new \FailWatch();

		$eConfiguration->build(['profileAccountNumber'], ['profileAccountNumber' => [
			\product\Product::PLANT => ['proAccountNumber' => '70111', 'privateAccountNumber' => '70112'],
			\product\Product::SERVICE => ['privateAccountNumber' => '706'],
			\product\Product::SHIPPING => ['privateAccountNumber' => '7085'],
		]], new \PropertyList('update'));

		\account\ConfigurationLib::update($eConfiguration, ['profileAccountNumber']);

		$fw->validate();

		self::forgetConfiguration();

	}

	public function tearDown(): void {

		parent::tearDown();

		self::forgetConfiguration();

	}

	/** `ConfigurationLib::getByStructure()` est mémoïsée par structure, hors de la transaction que le cas annule. */
	private static function forgetConfiguration(): void {
		\account\ConfigurationLib::forgetAll();
	}

	private function getSearch(int $year, array $more = []): \Search {
		return new \Search(['from' => $year.'-01-01', 'to' => $year.'-12-31'] + $more);
	}

	/** Le jour de livraison des ventes d'une année de travail. */
	private function getDeliveredDay(int $year, int $month = 8): string {
		return $year.'-'.str_pad((string)$month, 2, '0', STR_PAD_LEFT).'-25';
	}

	/**
	 * L'année de travail est-elle bien vide pour cette structure ?
	 *
	 * Ce n'est pas une lecture de l'existant dont le test dépendrait, c'est l'inverse : la preuve
	 * que ce qu'il comptera ensuite vient de lui seul.
	 */
	private function assertYearIsEmpty(int $year): bool {

		return $this->assertEquals(
			0,
			\selling\Sale::model()
				->whereStructure($this->eStructure)
				->where('EXTRACT(YEAR FROM deliveredAt) = '.$year)
				->count(),
			'aucune vente de la structure en '.$year.' avant que le test ne pose les siennes'
		);

	}

	/** Un produit qui ne porte aucun compte : le cas d'un produit neuf, la configuration ne s'appliquant qu'à la lecture. */
	private function createProductWithoutAccount(string $name, string $profile = \product\Product::PLANT): \product\Product {

		$eProduct = $this->createProduct($name, ['profile' => $profile]);

		$this->assertEquals([NULL, NULL], [$eProduct['privateAccountNumber'], $eProduct['proAccountNumber']], 'un produit neuf ne porte aucun compte');

		return $eProduct;

	}

	/** Un produit qui porte ses deux comptes, posés comme l'écran du produit les pose. */
	private function createProductWithAccounts(string $name, string $privateAccountNumber = '70112', string $proAccountNumber = '70111'): \product\Product {

		$eProduct = $this->createProduct($name);

		$eProduct['privateAccountNumber'] = $privateAccountNumber;
		$eProduct['proAccountNumber'] = $proAccountNumber;

		\product\ProductLib::update($eProduct, ['privateAccountNumber', 'proAccountNumber']);

		return \product\ProductLib::getById($eProduct['id']);

	}

	/** Une vente livrée de l'année morte, une ligne par produit. */
	private function createSaleDelivered(array $cProduct, string $deliveredAt): \selling\Sale {

		$eSale = $this->createSale($this->getCustomerOther(), [
			'deliveredAt' => $deliveredAt,
			'taxes' => \selling\Sale::EXCLUDING,
		]);

		foreach($cProduct as $eProduct) {
			$this->createItem($eSale, $eProduct, number: 2.0, unitPrice: 3.0);
		}

		return \selling\SaleLib::getById($eSale['id']);

	}

	/**
	 * La liste rendue à l'écran doit pouvoir se NOMMER : PreaccountingUi::products() passe
	 * chaque produit à ProductUi::getInfos(), qui appelle getName(). Depuis que getName()
	 * masque la variété d'un contenant (décidé le 2026-09-02), elle exige `variants`, et
	 * cette sélection est la seule du dépôt à lister `variety` sans passer par
	 * Product::getSelection() : sans ce cas, l'écran lèverait et rien ne l'aurait dit.
	 */
	public function testProductsToCheckCanBeNamed(): void {

		if($this->assertYearIsEmpty(self::YEAR_NAMED) === FALSE) {
			return;
		}

		$eProduct = $this->createProductWithoutAccount('Produit sans compte à nommer', \product\Product::FOOD);

		$this->createSaleDelivered([$eProduct], $this->getDeliveredDay(self::YEAR_NAMED));

		[$cProduct] = ProductLib::getForAccountingCheck($this->eStructure, $this->getSearch(self::YEAR_NAMED), 0);

		$this->assertEquals([$eProduct['id']], array_map(intval(...), $cProduct->getIds()), 'le produit posé, et lui seul, est à contrôler');

		foreach($cProduct as $eProductToCheck) {
			$this->assertTrue($eProductToCheck->getName() !== '', 'la liste de précomptabilité sait nommer ses produits');
		}

	}

	/** Produits sans compte : le compte, les filtres, et l'effet d'une attribution. */
	public function testProductsWithoutAccount(): void {

		if($this->assertYearIsEmpty(self::YEAR_WITHOUT_ACCOUNT) === FALSE) {
			return;
		}

		// Le profil food n'a pas de compte dans la configuration posée par setUp(), le profil plant en a un
		$eProductMissing = $this->createProductWithoutAccount('Sans compte premier', \product\Product::FOOD);
		$eProductMissingOther = $this->createProductWithoutAccount('Sans compte second', \product\Product::FOOD);
		$eProductCovered = $this->createProductWithoutAccount('Sans compte couvert par son profil', \product\Product::PLANT);
		$eProductAccounted = $this->createProductWithAccounts('Avec compte');

		$this->createSaleDelivered([$eProductMissing, $eProductAccounted], $this->getDeliveredDay(self::YEAR_WITHOUT_ACCOUNT));
		$this->createSaleDelivered([$eProductMissingOther], $this->getDeliveredDay(self::YEAR_WITHOUT_ACCOUNT, month: 9));
		$this->createSaleDelivered([$eProductCovered], $this->getDeliveredDay(self::YEAR_WITHOUT_ACCOUNT, month: 10));

		$this->assertEquals(2, ProductLib::countForAccountingCheck($this->eStructure, $this->getSearch(self::YEAR_WITHOUT_ACCOUNT)), 'les deux produits dont le profil n\'a pas de compte dans la configuration');
		$this->assertEquals(2, ProductLib::countForAccountingCheck($this->eStructure, $this->getSearch(self::YEAR_WITHOUT_ACCOUNT), searchProblems: FALSE), 'le produit qui porte son compte et celui que son profil couvre');

		// Filtres par nom et par profil
		$this->assertEquals(1, ProductLib::countForAccountingCheck($this->eStructure, $this->getSearch(self::YEAR_WITHOUT_ACCOUNT, ['name' => $eProductMissing['name']])));
		$this->assertEquals(0, ProductLib::countForAccountingCheck($this->eStructure, $this->getSearch(self::YEAR_WITHOUT_ACCOUNT, ['name' => 'Nom improbable Zz'])));
		$this->assertEquals(2, ProductLib::countForAccountingCheck($this->eStructure, $this->getSearch(self::YEAR_WITHOUT_ACCOUNT, ['profile' => \product\Product::FOOD])), 'les deux produits du profil sans compte');
		$this->assertEquals(0, ProductLib::countForAccountingCheck($this->eStructure, $this->getSearch(self::YEAR_WITHOUT_ACCOUNT, ['profile' => \product\Product::PLANT])), 'un profil couvert par la configuration ne remonte pas, même sans compte sur le produit');

		// Attribuer un compte au produit le sort du contrôle
		$eProduct = \product\ProductLib::getById($eProductMissing['id']);
		$eProduct['privateAccountNumber'] = $eProductAccounted['privateAccountNumber'];
		\product\ProductLib::update($eProduct, ['privateAccountNumber']);

		$this->assertEquals(1, ProductLib::countForAccountingCheck($this->eStructure, $this->getSearch(self::YEAR_WITHOUT_ACCOUNT)));

		// Par mois : un mois par vente, et chaque mois compté est dans la période ; octobre ne vend que le produit couvert
		$cMonth = ProductLib::countForAccountingCheckByMonth($this->eStructure, $this->getSearch(self::YEAR_WITHOUT_ACCOUNT));

		$this->assertEquals([self::YEAR_WITHOUT_ACCOUNT.'-09'], array_keys($cMonth->getArrayCopy()), 'le seul mois qui porte encore un produit sans compte, et non celui du produit couvert');

		foreach($cMonth as $month => $eMonth) {
			$this->assertTrue($month >= self::YEAR_WITHOUT_ACCOUNT.'-01' and $month <= self::YEAR_WITHOUT_ACCOUNT.'-12');
			$this->assertTrue($eMonth['count'] > 0);
		}

	}

	/** Le compte d'un article : le sien, sinon le produit ou la tête de famille d'une variante, sinon le profil dans la configuration, sinon le particulier pour un pro. */
	public function testItemAccountNumber(): void {

		$profileAccountNumber = $this->eStructure->conf(\account\Configuration::class)['profileAccountNumber'];

		$plantPro = $profileAccountNumber[\product\Product::PLANT]['proAccountNumber'] ?? NULL;
		$plantPrivate = $profileAccountNumber[\product\Product::PLANT]['privateAccountNumber'] ?? NULL;
		$servicePrivate = $profileAccountNumber[\product\Product::SERVICE]['privateAccountNumber'] ?? NULL;
		$shipping = $profileAccountNumber[\product\Product::SHIPPING]['privateAccountNumber'] ?? NULL;

		if($this->assertTrue(
			$plantPro !== NULL and $plantPrivate !== NULL and $plantPro !== $plantPrivate and $servicePrivate !== NULL and $shipping !== NULL,
			'la configuration posée par setUp() porte plant, service et frais de port : '.json_encode($profileAccountNumber)
		) === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $profileAccountNumber[\product\Product::SERVICE]['proAccountNumber'] ?? NULL, 'le profil service n\'a pas de compte professionnel');
		$this->assertEquals(NULL, $profileAccountNumber[\product\Product::FOOD]['privateAccountNumber'] ?? NULL, 'le profil food n\'est pas configuré');

		// Livré une année que la structure ne tient pas en comptabilité : sans exercice, le livre des recettes
		// ne donne pas son compte, et chaque branche se lit seule
		$item = fn(array $product, string $type, ?string $accountNumber = NULL) => new \selling\Item([
			'structure' => $this->eStructure,
			'type' => $type,
			'accountNumber' => $accountNumber,
			'deliveredAt' => self::YEAR_ACCOUNT_NUMBER.'-06-01',
			'product' => $product === [] ? new \product\Product() : new \product\Product($product + ['id' => $this->getProduct()['id'], 'variantOf' => new \product\Product()]),
		]);

		// Un compte d'achat, d'une classe que le produit ne pose jamais sur une vente
		$accountOwn = '60611';

		$this->assertEquals($accountOwn, $item(['profile' => \product\Product::PLANT, 'proAccountNumber' => $plantPro, 'privateAccountNumber' => $plantPrivate], \selling\Item::PRIVATE, $accountOwn)->getAccountNumber(), 'le compte de l\'article prime');
		$this->assertEquals(NULL, $item([], \selling\Item::PRIVATE)->getAccountNumber(), 'sans produit ni compte');
		$this->assertEquals($plantPrivate, $item(['profile' => \product\Product::PLANT, 'proAccountNumber' => NULL, 'privateAccountNumber' => $plantPrivate], \selling\Item::PRIVATE)->getAccountNumber(), 'compte particulier du produit');
		$this->assertEquals($plantPro, $item(['profile' => \product\Product::PLANT, 'proAccountNumber' => $plantPro, 'privateAccountNumber' => NULL], \selling\Item::PRO)->getAccountNumber(), 'compte pro du produit');
		$this->assertEquals($plantPrivate, $item(['profile' => \product\Product::PLANT, 'proAccountNumber' => NULL, 'privateAccountNumber' => NULL], \selling\Item::PRIVATE)->getAccountNumber(), 'profil plant dans la configuration');
		$this->assertEquals($plantPro, $item(['profile' => \product\Product::PLANT, 'proAccountNumber' => NULL, 'privateAccountNumber' => NULL], \selling\Item::PRO)->getAccountNumber(), 'profil plant dans la configuration, pro');
		$this->assertEquals($servicePrivate, $item(['profile' => \product\Product::SERVICE, 'proAccountNumber' => NULL, 'privateAccountNumber' => NULL], \selling\Item::PRIVATE)->getAccountNumber(), 'profil service');
		$this->assertEquals($servicePrivate, $item(['profile' => \product\Product::SERVICE, 'proAccountNumber' => NULL, 'privateAccountNumber' => NULL], \selling\Item::PRO)->getAccountNumber(), 'un pro sans compte pro retombe aussi sur le compte particulier de la configuration');
		$this->assertEquals($plantPrivate, $item(['profile' => \product\Product::SERVICE, 'proAccountNumber' => NULL, 'privateAccountNumber' => $plantPrivate], \selling\Item::PRO)->getAccountNumber(), 'le compte particulier du produit passe avant celui de la configuration');
		$this->assertEquals($plantPrivate, $item(['profile' => \product\Product::FOOD, 'proAccountNumber' => NULL, 'privateAccountNumber' => $plantPrivate], \selling\Item::PRO)->getAccountNumber(), 'un pro sans compte pro retombe sur le compte particulier du produit');
		$this->assertEquals(NULL, $item(['profile' => \product\Product::FOOD, 'proAccountNumber' => NULL, 'privateAccountNumber' => NULL], \selling\Item::PRO)->getAccountNumber(), 'profil food sans configuration');
		$this->assertEquals($shipping, $item(['profile' => \product\Product::SHIPPING, 'proAccountNumber' => NULL, 'privateAccountNumber' => NULL], \selling\Item::PRO)->getAccountNumber(), 'frais de port : configuration, quel que soit le type');

		// Une variante ne porte aucun compte (`Product::VARIANT_FORBIDDEN`) : elle tient ceux de sa tête de famille
		$variant = fn(?string $privateAccountNumber) => ['profile' => \product\Product::FOOD, 'proAccountNumber' => NULL, 'privateAccountNumber' => NULL, 'variantOf' => new \product\Product(['id' => $this->getProduct()['id'] + 1, 'proAccountNumber' => NULL, 'privateAccountNumber' => $privateAccountNumber])];

		$this->assertEquals($plantPrivate, $item($variant($plantPrivate), \selling\Item::PRIVATE)->getAccountNumber(), 'une variante prend le compte de sa tête de famille');
		$this->assertEquals($plantPrivate, $item($variant($plantPrivate), \selling\Item::PRO)->getAccountNumber(), 'et le compte particulier de sa tête pour un pro sans compte pro');
		$this->assertEquals(NULL, $item($variant(NULL), \selling\Item::PRIVATE)->getAccountNumber(), 'une tête sans compte laisse la variante à la configuration, ici absente');

	}

	/** Attribution par lot : les articles d'un même nom reçoivent le compte ; une classe hors 2, 4, 6, 7 est refusée. */
	public function testUpdateAccountNumberCollection(): void {

		$eSale = $this->createSaleDelivered([$this->getProduct(), $this->getProductOther()], $this->getDeliveredDay(self::YEAR_ACCOUNT_NUMBER));

		$cItem = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSale($eSale)
			->whereAccountNumber(NULL)
			->getCollection();

		$this->assertEquals(2, $cItem->count(), 'les deux articles posés naissent sans compte propre');

		$fw = new \FailWatch();

		// Un compte de vente quelconque de la classe 7 : `Item::accountNumber` ne juge que la classe,
		// jamais l'existence du compte dans le plan de la structure
		foreach($cItem as $eItem) {
			$eItem->build(['accountNumber'], ['accountNumber' => '70113'], new \PropertyList('update'));
		}

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		foreach($cItem as $eItem) {
			\selling\ItemLib::update($eItem, ['accountNumber']);
		}

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		foreach($cItem as $eItem) {
			$eItemSaved = \selling\ItemLib::getById($eItem['id']);
			$this->assertEquals('70113', $eItemSaved['accountNumber']);
			$this->assertEquals('70113', $eItemSaved->getAccountNumber());
		}

		$fw = new \FailWatch();
		$cItem->first()->build(['accountNumber'], ['accountNumber' => '512'], new \PropertyList('update'));
		$this->assertTrue($fw->has('Item::accountNumber.class'), json_encode($fw->get()));

	}

	/** FEC : le compte de chaque article d'une journée, lu par la requête du FEC (ItemLib::getAllBySalesForFec()). */
	public function testFecItemsAccount(): void {

		if($this->assertYearIsEmpty(self::YEAR_FEC) === FALSE) {
			return;
		}

		$eProductWithout = $this->createProductWithoutAccount('Sans compte pour le FEC');

		$deliveredDay = $this->getDeliveredDay(self::YEAR_FEC);

		$eSaleFirst = $this->createSaleDelivered([$this->getProduct(), $eProductWithout], $deliveredDay);
		$eSaleSecond = $this->createSaleDelivered([$this->getProductOther()], $deliveredDay);

		$cSale = \selling\SaleLib::getByDeliveredDay($this->eStructure, $deliveredDay);
		$this->assertEquals([$eSaleFirst['id'], $eSaleSecond['id']], array_map(intval(...), $cSale->getIds()), 'les deux ventes du jour posé');

		$ccItem = \selling\ItemLib::getAllBySalesForFec($cSale);

		$this->assertEquals(3, array_sum(array_map(fn($cItem) => count($cItem), $ccItem->getArrayCopy())), 'les trois articles posés');

		$profileAccountNumber = $this->eStructure->conf(\account\Configuration::class)['profileAccountNumber'];
		$withAccount = 0;

		foreach($ccItem as $sale => $cItem) {

			$this->assertTrue($cSale->offsetExists($sale));

			foreach($cItem as $eItem) {

				$eItem['structure'] = $this->eStructure;
				$accountNumber = $eItem->getAccountNumber();

				if($eItem['accountNumber'] !== NULL) {
					$this->assertEquals($eItem['accountNumber'], $accountNumber);
				} else if($eItem['product']->empty()) {
					$this->assertEquals(NULL, $accountNumber);
				} else if($eItem['product'][$eItem['type'].'AccountNumber'] !== NULL) {
					$this->assertEquals($eItem['product'][$eItem['type'].'AccountNumber'], $accountNumber);
				} else if(isset($profileAccountNumber[$eItem['product']['profile']][$eItem['type'].'AccountNumber'])) {
					$this->assertEquals($profileAccountNumber[$eItem['product']['profile']][$eItem['type'].'AccountNumber'], $accountNumber);
				} else if($eItem['type'] === \selling\Item::PRO and $eItem['product']['privateAccountNumber'] !== NULL) {
					$this->assertEquals($eItem['product']['privateAccountNumber'], $accountNumber, 'pro sans compte pro : compte particulier');
				} else if($eItem['type'] === \selling\Item::PRO and isset($profileAccountNumber[$eItem['product']['profile']]['privateAccountNumber'])) {
					$this->assertEquals($profileAccountNumber[$eItem['product']['profile']]['privateAccountNumber'], $accountNumber, 'pro sans compte pro : compte particulier de la configuration');
				} else {
					$this->assertEquals(NULL, $accountNumber, 'aucune source : pas de compte');
				}

				if($accountNumber !== NULL) {
					$withAccount++;
				}

			}

		}

		$this->assertEquals(3, $withAccount, 'le produit sans compte retombe sur le profil de la configuration');
		$this->assertEquals(0, \selling\ItemLib::getAllBySalesForFec(new \Collection())->count());

	}

	/** Produits par compte (AccountLib::countProducts()) : les inactifs exclus, les supprimés comptés. */
	public function testCountProductsByAccount(): void {

		$eProduct = $this->createProductWithAccounts('Produit compté par son compte');

		$accountPrivate = $eProduct['privateAccountNumber'];
		$accountPro = $eProduct['proAccountNumber'];

		// Un compte sans produit disparait de countProducts() : le témoin garde la ligne quand le produit suivi en sort.
		$this->createProductWithAccounts('Produit témoin du compte');

		$expected = \account\AccountLib::countProducts('private')[$accountPrivate]['count'];
		$this->assertEquals(2, $expected, 'le produit suivi et son témoin');

		$eProduct['status'] = \product\Product::INACTIVE;
		\product\ProductLib::update($eProduct, ['status']);
		$this->assertEquals($expected - 1, \account\AccountLib::countProducts('private')[$accountPrivate]['count'], 'un produit inactif sort du compte');

		$eProduct['status'] = \product\Product::DELETED;
		\product\ProductLib::update($eProduct, ['status']);
		$this->assertEquals($expected, \account\AccountLib::countProducts('private')[$accountPrivate]['count'], 'un produit supprimé y reste : photographié tel quel');

		$this->assertEquals(
			\product\Product::model()->whereStructure($this->eStructure)->whereStatus('!=', \product\Product::INACTIVE)->whereProAccountNumber($accountPro)->count(),
			\account\AccountLib::countProducts('pro')[$accountPro]['count']
		);

	}

}
?>
