<?php
namespace town;

/**
 * Les ventes livrées de l'étalage du bourg (`TownLib::getSales()`) : ce que chaque espèce et chaque produit ont vendu
 * hors taxes, mois par mois, entre le début de l'exercice et le dernier jour montré, pour la seule structure, et
 * seulement pour qui a le droit d'analyser les ventes.
 *
 * Les lignes se posent dans des années mortes, antérieures à toute vente du décor : ce que la lecture compte vient du
 * test seul, ce que `assertPeriodIsEmpty()` vérifie d'abord. Seuls les cas qui jouent la page passent par l'exercice
 * ouvert de F1, clos le temps du test, où ils ne regardent que la présence d'une clé.
 *
 * Lancement : dev/test package=town file=Sales
 */
class SalesTest extends \account\AccountingTest {

	/** La vente que citent les lignes du décor. La lecture éprouvée ne lit que la ligne, jamais sa vente */
	private const int SALE = 990000001;
	private const int UNIT_KG = 1;
	private const int UNIT_BUNCH = 2;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-12-31 18:00:00');

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/**
	 * Le membre connecté est une propriété de processus, que la transaction du test n'annule pas.
	 */
	public function tearDown(): void {

		\structure\MemberLib::setViewCached('viewAccountingYear', $this->eStructure, new \financialYear\FinancialYear());

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	/**
	 * Connecte un membre qui analyse la comptabilité, avec ou sans le droit d'analyser les ventes et celui d'observer la
	 * production, qui donne le plan du champ, posé dans le cache de
	 * `MemberLib` comme le fait `AssetsTest` : les droits se lisent par la chaine du produit, sans rôle écrit en base.
	 */
	private function connectAs(bool $commercialisationAnalyze, bool $productionObserve = FALSE): void {

		$eUser = new \user\User(['id' => 910501]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			// Venu aujourd'hui : la page jouée ne date pas sa visite sur un membre qui n'est pas en base
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => \structure\Role::DENIED,
				'accountingAnalyze' => TRUE,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => $productionObserve,
				'commercialisationAnalyze' => $commercialisationAnalyze,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember])] + $property->getValue());

		// L'exercice que le membre regarde, que la page jouée reprend
		\structure\MemberLib::setViewCached('viewAccountingYear', $this->eStructure, $this->financialYearByYear('2026'));

	}

	/**
	 * Un exercice du décor de test, du premier au dernier jour donnés : `getSales()` n'en lit que les deux dates.
	 */
	private function getSales(string $startDate, string $endDate, \structure\Structure $eStructure = new \structure\Structure()): array {

		$eFinancialYear = new \financialYear\FinancialYear(['startDate' => $startDate, 'endDate' => $endDate]);

		return TownLib::getSales($eStructure->empty() ? $this->eStructure : $eStructure, $eFinancialYear, \overview\AnalysisLib::getPeriods($eFinancialYear));

	}

	/**
	 * La preuve que ce que le cas comptera vient de lui seul : aucune ligne de la structure n'est livrée dans la période.
	 */
	private function assertPeriodIsEmpty(string $startDate, string $endDate): bool {

		return $this->assertEquals(
			0,
			\selling\Item::model()
				->whereStructure($this->eStructure)
				->whereDeliveredAt('BETWEEN', new \Sql(\selling\Item::model()->format($startDate).' AND '.\selling\Item::model()->format($endDate)))
				->count(),
			'aucune ligne de la structure livrée du '.$startDate.' au '.$endDate.' avant que le test ne pose les siennes'
		);

	}

	private function createPlant(string $name, ?string $fqn = NULL, \structure\Structure $eStructure = new \structure\Structure(), string $color = '#373737'): \plant\Plant {

		$ePlant = new \plant\Plant([
			'name' => $name,
			'fqn' => $fqn,
			'structure' => $eStructure->empty() ? $this->eStructure : $eStructure,
			'cycle' => \plant\Plant::ANNUAL,
			'color' => $color,
		]);

		// Sans build() : il vérifierait les bornes du formulaire d'une espèce, et le cas veut une espèce d'une structure
		// donnée, la sienne ou une autre, ce qu'aucun formulaire ne poste
		\plant\Plant::model()->insert($ePlant);

		return $ePlant;

	}

	private function createProduct(string $name, \plant\Plant $ePlant = new \plant\Plant(), \product\Product $eProductVariantOf = new \product\Product(), ?string $vignette = NULL): \product\Product {

		$eProduct = new \product\Product([
			'name' => $name,
			'vignette' => $vignette,
			'profile' => \product\Product::PLANT,
			'structure' => $this->eStructure,
			'plant' => $ePlant,
			'variantOf' => $eProductVariantOf,
			'vat' => 1,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
		]);

		// Sans build() : il refuserait à un produit l'espèce d'une structure dont son auteur n'est pas membre, et c'est
		// le cas que la lecture doit ranger sans espèce
		\product\Product::model()->insert($eProduct);

		return $eProduct;

	}

	/**
	 * Une ligne livrée de `$amount` euros hors taxes. Le produit principal d'une ligne est celui dont son produit est
	 * la variante, ou son produit même.
	 */
	private function sell(string $deliveredAt, float $amount, \product\Product $eProduct = new \product\Product(), array $properties = []): \selling\Item {

		$eProductVariantOf = new \product\Product();

		if($eProduct->notEmpty()) {
			$eProductVariantOf = $eProduct['variantOf']->empty() ? $eProduct : $eProduct['variantOf'];
		}

		$eItem = new \selling\Item($properties + [
			'name' => 'Ligne du décor',
			'sale' => new \selling\Sale(['id' => self::SALE]),
			'type' => \selling\Item::PRIVATE,
			'profile' => \selling\Item::SALE,
			'structure' => $this->eStructure,
			'product' => $eProduct,
			'productVariantOf' => $eProductVariantOf,
			'organic' => \selling\Item::NO,
			'qualities' => new \Set(),
			'unitPrice' => $amount,
			'number' => 1.0,
			'netPriceExcludingVat' => $amount,
			'status' => \selling\Sale::DELIVERED,
			'deliveredAt' => $deliveredAt,
		]);

		// Sans build() ni `SaleLib` : ils vérifieraient les bornes d'un formulaire de vente et calculeraient le net, quand
		// le cas veut exactement un statut, un profil, une date et un net, y compris ceux qu'une vente saisie ne porte pas
		\selling\Item::model()->insert($eItem);

		return $eItem;

	}

	private static function months(array $amounts): array {

		$months = array_fill(0, 12, 0.0);

		foreach($amounts as $position => $amount) {
			$months[$position] = $amount;
		}

		return $months;

	}

	/**
	 * Une ligne compte si elle est livrée, de la structure, dans l'exercice et chiffrée. Un achat se retire. Un panier
	 * composé compte par ses ingrédients dans le jeu des espèces et pour lui-même dans celui des produits. Deux variantes
	 * font une seule ligne, celle de leur produit principal. Ce qui n'a ni espèce ni produit reste compté, à part.
	 */
	public function testSalesOfTheFinancialYear(): void {

		if($this->assertPeriodIsEmpty('2009-12-01', '2011-01-31') === FALSE) {
			return;
		}

		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$ePlant = $this->createPlant('Espèce du décor T5', 'espece-du-decor-t5', color: '#b5651d');
		$ePlantOther = $this->createPlant('Espèce d\'une autre structure T5', 'espece-autre-t5', $eStructureOther);

		$eProduct = $this->createProduct('Produit à espèce', $ePlant);
		$eProductVariant = $this->createProduct('Variante du produit à espèce', $ePlant, $eProduct);
		$eProductBare = $this->createProduct('Produit sans espèce');
		$eProductBasket = $this->createProduct('Panier composé');
		$eProductForeign = $this->createProduct('Produit à espèce d\'ailleurs', $ePlantOther);

		$this->sell('2010-03-10', 100.00, $eProduct);
		$this->sell('2010-03-20', 50.00, $eProductVariant);
		$this->sell('2010-05-02', 30.00, $eProductBare);
		$this->sell('2010-05-03', 20.00);
		$this->sell('2010-07-04', 15.00, $eProductForeign);

		// Ce qui ne compte pas : hors de l'exercice par ses deux bouts, non livrée, sans net, d'une autre structure
		$this->sell('2009-12-31', 999.00, $eProduct);
		$this->sell('2011-01-01', 999.00, $eProduct);
		$this->sell('2010-06-01', 999.00, $eProduct, ['status' => \selling\Sale::CONFIRMED]);
		$this->sell('2010-06-02', 999.00, $eProduct, ['netPriceExcludingVat' => NULL]);
		$this->sell('2010-03-11', 500.00, $eProduct, ['structure' => $eStructureOther]);

		// Un achat se retire de ce que son espèce et son produit ont vendu
		$this->sell('2010-06-05', 10.00, $eProduct, ['profile' => \selling\Item::PURCHASE]);

		// Un panier à 40 € dont l'ingrédient en vaut 35
		$eItemBasket = $this->sell('2010-06-10', 40.00, $eProductBasket, ['composition' => new \selling\Sale(['id' => self::SALE + 1])]);
		$this->sell('2010-06-10', 35.00, $eProduct, ['ingredientOf' => $eItemBasket]);

		$sales = $this->getSales('2010-01-01', '2010-12-31');

		$this->assertEquals([
			'total' => self::months([2 => 150.0, 4 => 50.0, 5 => 25.0, 6 => 15.0]),
			'top' => [
				['name' => 'Espèce du décor T5', 'fqn' => 'espece-du-decor-t5', 'color' => '#b5651d', 'months' => self::months([2 => 150.0, 5 => 25.0]), 'quantity' => 4.0, 'unit' => NULL],
			],
			'others' => ['count' => 0, 'months' => self::months([])],
			'none' => self::months([4 => 50.0, 6 => 15.0]),
		], $sales['plants'], 'par espèce, avec la couleur de l\'espèce lue en base : les deux variantes ensemble, l\'ingrédient du panier et non le panier, l\'achat en moins ; sans espèce, le produit qui n\'en a pas, la ligne sans produit et l\'espèce d\'une autre structure, dont le nom ne part pas');

		$this->assertEquals([
			'total' => self::months([2 => 150.0, 4 => 50.0, 5 => 30.0, 6 => 15.0]),
			'top' => [
				['name' => 'Produit à espèce', 'fqn' => 'espece-du-decor-t5', 'color' => '#b5651d', 'vignette' => NULL, 'months' => self::months([2 => 150.0, 5 => -10.0]), 'quantity' => 3.0, 'unit' => NULL],
				['name' => 'Panier composé', 'fqn' => NULL, 'color' => NULL, 'vignette' => NULL, 'months' => self::months([5 => 40.0]), 'quantity' => 1.0, 'unit' => NULL],
				['name' => 'Produit sans espèce', 'fqn' => NULL, 'color' => NULL, 'vignette' => NULL, 'months' => self::months([4 => 30.0]), 'quantity' => 1.0, 'unit' => NULL],
				['name' => 'Produit à espèce d\'ailleurs', 'fqn' => NULL, 'color' => NULL, 'vignette' => NULL, 'months' => self::months([6 => 15.0]), 'quantity' => 1.0, 'unit' => NULL],
			],
			'others' => ['count' => 0, 'months' => self::months([])],
			'none' => self::months([4 => 20.0]),
		], $sales['products'], 'par produit, avec la couleur de son espèce et aucune sans espèce de la structure : les variantes à leur produit principal, le panier et non son ingrédient, la ligne sans produit à part, et un produit qui porte l\'espèce d\'une autre structure sans le fqn de celle-ci');

		foreach(['plants', 'products'] as $set) {

			$lines = $sales[$set];
			$sum = array_sum($lines['none']) + array_sum($lines['others']['months']) + array_sum(array_map(fn(array $line) => array_sum($line['months']), $lines['top']));

			$this->assertEquals(round(array_sum($lines['total']), 2), round($sum, 2), 'le total du jeu '.$set.' est la somme de ses lignes, des autres et du sans clé');

		}

		$this->assertEquals([], $this->getSales('2010-01-01', '2010-12-31', $eStructureOther)['plants']['top'], 'l\'autre structure ne rend que sa ligne, sans produit qu\'elle puisse nommer');
		$this->assertEquals(self::months([2 => 500.0]), $this->getSales('2010-01-01', '2010-12-31', $eStructureOther)['plants']['none'], 'et la compte sans espèce : le produit et l\'espèce cités ne sont pas les siens');
		$this->assertEquals(self::months([2 => 500.0]), $this->getSales('2010-01-01', '2010-12-31', $eStructureOther)['products']['none'], 'ni son produit, borné par la structure dans la jointure');

	}

	/**
	 * Une ligne de l'étalage s'arrondit au centime une fois, sur la somme de ses ventes du mois, comme le `ROUND(SUM())`
	 * de l'analyse : deux produits d'une espèce, ou deux variantes d'un produit, qui vendent chacun un demi-centime font un
	 * centime, et non deux. Un demi-centime seul s'arrondit au centime supérieur. L'arrondi se fait unité par unité, comme
	 * l'analyse groupe ses lignes : un demi-centime au kilo et un à la botte font deux centimes.
	 */
	public function testTurnoverRoundedOncePerLine(): void {

		if($this->assertPeriodIsEmpty('2006-01-01', '2006-12-31') === FALSE) {
			return;
		}

		$ePlant = $this->createPlant('Espèce au demi-centime T5');
		$eProduct = $this->createProduct('Produit au demi-centime T5', $ePlant);
		$eProductVariant = $this->createProduct('Variante au demi-centime T5', $ePlant, $eProduct);
		$eProductLone = $this->createProduct('Produit seul au demi-centime T5', $this->createPlant('Espèce seule au demi-centime T5'));

		$this->sell('2006-03-10', 1.005, $eProduct);
		$this->sell('2006-03-11', 1.005, $eProductVariant);
		$this->sell('2006-04-10', 1.005, $eProductLone);

		// Une espèce vendue au kilo et à la botte le même mois : deux lignes de l'analyse, arrondies chacune
		$eProductUnits = $this->createProduct('Produit à deux unités au demi-centime T5', $this->createPlant('Espèce à deux unités au demi-centime T5'));
		$this->sell('2006-05-10', 1.005, $eProductUnits, ['unit' => new \product\Unit(['id' => self::UNIT_KG])]);
		$this->sell('2006-05-11', 1.005, $eProductUnits, ['unit' => new \product\Unit(['id' => self::UNIT_BUNCH])]);

		$sales = $this->getSales('2006-01-01', '2006-12-31');
		$plants = array_column($sales['plants']['top'], NULL, 'name');
		$products = array_column($sales['products']['top'], NULL, 'name');

		$this->assertEquals(self::months([2 => 2.01]), $plants['Espèce au demi-centime T5']['months'], 'l\'espèce somme ses deux produits avant d\'arrondir');
		$this->assertEquals(self::months([2 => 2.01]), $products['Produit au demi-centime T5']['months'], 'le produit principal somme ses deux variantes avant d\'arrondir');
		$this->assertEquals(self::months([3 => 1.01]), $plants['Espèce seule au demi-centime T5']['months'], 'un demi-centime seul s\'arrondit au centime supérieur');
		$this->assertEquals(self::months([4 => 2.02]), $plants['Espèce à deux unités au demi-centime T5']['months'], 'un demi-centime au kilo et un à la botte s\'arrondissent chacun dans son unité');
		$this->assertEquals(self::months([4 => 2.02]), $products['Produit à deux unités au demi-centime T5']['months'], 'le produit de même');
		$this->assertEquals(self::months([2 => 2.01, 3 => 1.01, 4 => 2.02]), $sales['plants']['total'], 'et le total des espèces les compte ainsi');
		$this->assertEquals(self::months([2 => 2.01, 3 => 1.01, 4 => 2.02]), $sales['products']['total'], 'comme celui des produits');

	}

	/**
	 * Dix lignes au plus : la onzième rejoint « les autres », comptée. Deux cumuls égaux se rangent par identifiant.
	 */
	public function testEleventhLineJoinsTheOthers(): void {

		if($this->assertPeriodIsEmpty('2007-01-01', '2007-12-31') === FALSE) {
			return;
		}

		$this->assertEquals(10, TownSetting::SALES_TOP);

		// Douze espèces : la première vend 120 €, la dernière 10 €, et la quatrième autant que la troisième
		foreach([120.0, 110.0, 100.0, 100.0, 80.0, 70.0, 60.0, 50.0, 40.0, 30.0, 20.0, 10.0] as $position => $amount) {
			$this->sell('2007-02-15', $amount, $this->createProduct('Produit '.$position, $this->createPlant('Espèce T5 '.$position)));
		}

		$plants = $this->getSales('2007-01-01', '2007-12-31')['plants'];

		$this->assertEquals(
			['Espèce T5 0', 'Espèce T5 1', 'Espèce T5 2', 'Espèce T5 3', 'Espèce T5 4', 'Espèce T5 5', 'Espèce T5 6', 'Espèce T5 7', 'Espèce T5 8', 'Espèce T5 9'],
			array_column($plants['top'], 'name'),
			'les dix plus gros cumuls, les ex aequo dans l\'ordre de leur identifiant'
		);
		$this->assertEquals(['count' => 2, 'months' => self::months([1 => 30.0])], $plants['others'], 'les deux suivantes ensemble');
		$this->assertEquals(790.0, $plants['total'][1], 'et le total les compte toutes');

	}

	/**
	 * Une ligne de l'étalage porte la quantité vendue quand toutes ses ventes ont la même unité : le colisage la multiplie,
	 * et deux unités d'une même espèce ne s'additionnent pas, la ligne n'en dit alors aucune. L'unité que la page nomme
	 * se lit parmi les communes et celles de la structure, jamais celle d'une autre.
	 */
	public function testQuantityByUnit(): void {

		if($this->assertPeriodIsEmpty('2012-01-01', '2012-12-31') === FALSE) {
			return;
		}

		// Les unités communes viennent de la production : le cas prouve qu'elles sont celles qu'il nomme
		$units = \product\Unit::model()->select('fqn')->whereId('IN', [self::UNIT_KG, self::UNIT_BUNCH])->whereStructure(NULL)->getColumn('fqn');

		if($this->assertDecorPresent($units === ['kg', 'bunch'], 'le kilo et la botte, unités communes '.self::UNIT_KG.' et '.self::UNIT_BUNCH) === FALSE) {
			return;
		}

		$eUnitKg = new \product\Unit(['id' => self::UNIT_KG]);
		$eUnitBunch = new \product\Unit(['id' => self::UNIT_BUNCH]);

		$eProductKg = $this->createProduct('Produit au kilo T5', $this->createPlant('Espèce au kilo T5'));
		$eProductMixed = $this->createProduct('Produit à deux unités T5', $this->createPlant('Espèce à deux unités T5'));

		$this->sell('2012-03-01', 30.00, $eProductKg, ['unit' => $eUnitKg, 'number' => 2.0, 'packaging' => 1.5]);
		$this->sell('2012-04-01', 20.00, $eProductKg, ['unit' => $eUnitKg, 'number' => 3.0]);
		$this->sell('2012-03-01', 10.00, $eProductMixed, ['unit' => $eUnitKg, 'number' => 1.0]);
		$this->sell('2012-03-02', 10.00, $eProductMixed, ['unit' => $eUnitBunch, 'number' => 4.0]);

		$sales = $this->getSales('2012-01-01', '2012-12-31');
		$plants = array_column($sales['plants']['top'], NULL, 'name');
		$products = array_column($sales['products']['top'], NULL, 'name');

		$this->assertEquals(6.0, $plants['Espèce au kilo T5']['quantity'], 'deux colis de 1,5 kg et 3 kg en vrac');
		$this->assertEquals(self::UNIT_KG, $plants['Espèce au kilo T5']['unit'], 'en kilos');
		$this->assertEquals(6.0, $products['Produit au kilo T5']['quantity'], 'le produit de même');
		$this->assertEquals([NULL, NULL], [$plants['Espèce à deux unités T5']['quantity'], $plants['Espèce à deux unités T5']['unit']], 'un kilo et quatre bottes ne font pas une quantité');

		$eUnitOther = new \product\Unit([
			'singular' => 'cagette T5',
			'plural' => 'cagettes T5',
			'short' => 'cag.',
			'structure' => new \structure\Structure(['id' => \structure\FixtureLib::F2]),
			'fqn' => NULL,
			'approximate' => FALSE,
			'type' => \product\Unit::INTEGER,
		]);

		// Sans build() : une unité se crée dans la structure connectée, et le cas veut celle d'une autre
		\product\Unit::model()->insert($eUnitOther);

		$payload = ['sales' => [
			'plants' => ['top' => [['unit' => self::UNIT_KG], ['unit' => $eUnitOther['id']], ['unit' => NULL]]],
			'products' => ['top' => [['unit' => self::UNIT_KG]]],
		]];

		$cUnit = new \ReflectionMethod(TownLib::class, 'getSalesUnits')->invoke(NULL, $this->eStructure, $payload);

		$this->assertEquals([self::UNIT_KG], $cUnit->getIds(), 'l\'unité commune, pas celle d\'une autre structure');
		$this->assertTrue(new \ReflectionMethod(TownLib::class, 'getSalesUnits')->invoke(NULL, $this->eStructure, [])->empty(), 'et rien sans les ventes');

	}

	/**
	 * Les bornes sont celles de l'exercice, pas de l'année civile : un exercice de juillet à juin compte ses deux bouts et
	 * rien d'avant ni d'après, au rang de ses propres mois.
	 */
	public function testFinancialYearOffTheCalendarYear(): void {

		if($this->assertPeriodIsEmpty('2004-06-01', '2005-07-31') === FALSE) {
			return;
		}

		$eProduct = $this->createProduct('Produit d\'un exercice décalé', $this->createPlant('Espèce d\'un exercice décalé'));

		$this->sell('2004-06-30', 999.00, $eProduct);
		$this->sell('2004-07-01', 10.00, $eProduct);
		$this->sell('2004-12-31', 20.00, $eProduct);
		$this->sell('2005-01-01', 30.00, $eProduct);
		$this->sell('2005-06-30', 40.00, $eProduct);
		$this->sell('2005-07-01', 999.00, $eProduct);

		$plants = $this->getSales('2004-07-01', '2005-06-30')['plants'];

		$this->assertEquals(self::months([0 => 10.0, 5 => 20.0, 6 => 30.0, 11 => 40.0]), $plants['top'][0]['months'], 'juillet au rang 0, juin au rang 11');

		$this->assertEquals([], $this->getSales('2003-07-01', '2004-06-29'), 'un exercice sans ligne livrée ne rend rien, pas un jeu vide');

	}

	/**
	 * Sans la demande, la charge ne porte ni les ventes ni un mot de l'étalage. Avec elle et sans vente livrée, pas
	 * davantage. La clé ajoutée ne fait pas monter la version de la charge.
	 */
	public function testPayloadCarriesSalesOnlyOnRequest(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// `getTexts()` est protégée : la page ne la lit que par `get()`, qui demande une paire cuite
		$ui = new class extends TownUi {
			public function readTexts(\structure\Structure $eStructure, array $payload): array {
				return $this->getTexts($eStructure, $payload, new \Collection());
			}
		};

		$this->sell('2026-03-15', 80.00, $this->createProduct('Produit de l\'exercice ouvert', $this->createPlant('Espèce de l\'exercice ouvert')));

		// Les mots de la page portent le nom de la structure, que le test n'a pas
		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$payload = TownLib::getPayload($this->eStructure, $eFinancialYear);

		$this->assertFalse(array_key_exists('sales', $payload), 'sans la demande, la charge ne porte pas les ventes');
		$this->assertFalse(array_key_exists('sales', $ui->readTexts($eStructure, $payload)), 'ni la page un mot de l\'étalage');

		$payload = TownLib::getPayload($this->eStructure, $eFinancialYear, withSales: TRUE);

		$this->assertTrue(in_array('Espèce de l\'exercice ouvert', array_column($payload['sales']['plants']['top'], 'name')), 'avec elle, les ventes descendent');
		$this->assertEquals(['title', 'sets', 'by', 'others', 'none', 'total', 'note', 'quantities', 'pictures'], array_keys($ui->readTexts($eStructure, $payload)['sales']), 'et les mots de l\'étalage');
		$this->assertEquals(5, TownSetting::PAYLOAD_VERSION, 'la version ne monte que si une clé disparaît ou change de sens');

	}

	/**
	 * Un produit descend avec le hash de sa vignette, et la page en fait l'adresse de la photo que l'étalage pose sur sa pile,
	 * au format `m`. Cette adresse porte un argument que celle du catalogue n'a pas : la même vignette, vue au catalogue sans
	 * l'en-tête qui ouvre ses pixels au site, serait sinon reprise du cache du navigateur et refusée à la scène.
	 */
	public function testProductCarriesItsPicture(): void {

		if($this->assertPeriodIsEmpty('2003-01-01', '2003-12-31') === FALSE) {
			return;
		}

		// Un hash de vignette au format du catalogue : vingt signes, la couleur moyenne et la version 2
		$hash = 'aaaaaaaaaaaaaaaaaaaj#A9B958002';

		$this->sell('2003-04-10', 300.00, $this->createProduct('Produit en photo T5', vignette: $hash));
		$this->sell('2003-04-11', 200.00, $this->createProduct('Produit sans photo T5'));

		$sales = $this->getSales('2003-01-01', '2003-12-31');

		$this->assertEquals([['Produit en photo T5', $hash], ['Produit sans photo T5', NULL]], array_map(fn(array $line) => [$line['name'], $line['vignette']], $sales['products']['top']), 'chaque produit porte le hash de sa vignette, null sans vignette');

		$ui = new class extends TownUi {
			public function readPictures(array $products): array {
				return $this->getPictures($products);
			}
		};

		$pictures = $ui->readPictures($sales['products']);
		$catalog = new \media\ProductVignetteUi()->getUrlByElement(new \product\Product(['vignette' => $hash]), 'm');

		$this->assertEquals([$catalog.'&scene', NULL], $pictures, 'la photo au format m, versionnée comme au catalogue et séparée de son cache par son propre argument ; aucune sans vignette');

	}

	/**
	 * La quantité d'une ligne de l'étalage s'écrit à l'unité près, et se tait quand elle s'écrirait zéro : « 0 kg »
	 * démentirait la vente que la pile montre.
	 */
	public function testQuantityRoundedToZeroIsNotWritten(): void {

		$cUnit = \product\Unit::model()->select(\product\Unit::getSelection())->whereId(self::UNIT_KG)->whereStructure(NULL)->getCollection(index: 'id');

		if($this->assertDecorPresent($cUnit->offsetExists(self::UNIT_KG) and $cUnit[self::UNIT_KG]['fqn'] === 'kg', 'le kilo, unité commune '.self::UNIT_KG) === FALSE) {
			return;
		}

		// `getQuantities()` est protégée : la page ne la lit que par `getTexts()`
		$ui = new class extends TownUi {
			public function readQuantities(array $sales, \Collection $cUnit): array {
				return $this->getQuantities($sales, $cUnit);
			}
		};

		$line = fn(float $quantity) => ['unit' => self::UNIT_KG, 'quantity' => $quantity];
		$sales = ['plants' => ['top' => [$line(12.4), $line(0.4), $line(0.6), ['unit' => NULL, 'quantity' => NULL]]], 'products' => ['top' => []]];

		$this->assertEquals([TRUE, FALSE, TRUE, FALSE], array_map(fn(?string $quantity) => $quantity !== NULL, $ui->readQuantities($sales, $cUnit)['plants']), 'zéro à l\'unité près ne s\'écrit pas, un kilo arrondi si, et une ligne sous plusieurs unités n\'a pas de quantité');

	}

	/**
	 * Le rôle d'analyse de la comptabilité ouvre le bourg et pas les ventes : la page jouée par sa route ne lui envoie pas
	 * la clé `sales`, qu'elle envoie à qui analyse aussi les ventes. La paire commune, d'où viennent les véhicules, et le
	 * catalogue des espèces, qui plante le champ, descendent pour les deux, à côté de la paire du bourg.
	 */
	public function testReaderWithoutTheRightReceivesNoSales(): void {

		$this->sell('2026-03-15', 80.00, $this->createProduct('Produit de l\'exercice ouvert', $this->createPlant('Espèce de l\'exercice ouvert')));
		$this->createPiece();

		$this->connectAs(commercialisationAnalyze: FALSE);

		$this->assertTrue($this->eStructure->canAnalyzeAccounting(), 'le rôle d\'analyse entre dans le bourg');
		$this->assertFalse($this->eStructure->canAnalyzeCommercialisation(), 'sans analyser les ventes');

		$scene = $this->getPageScene();

		$this->assertTrue(array_key_exists('places', $scene['payload']), 'la page lui envoie le bourg');
		$this->assertFalse(array_key_exists('sales', $scene['payload']), 'sans les ventes livrées');
		$this->assertEquals(['alias', 'bin', 'json', 'pairs', 'species'], self::sorted(array_keys($scene['bake'])), 'le catalogue des espèces part quand même : il plante le champ, réel ou dessiné, que tout lecteur voit');
		$this->assertEquals(['town', 'scene'], array_keys($scene['bake']['pairs']), 'la paire du bourg et la paire commune, d\'où viennent le camion et le tracteur');
		$this->assertEquals(\scene\BakeLib::getPair('scene'), $scene['bake']['pairs']['scene'], 'celle du socle, à son répertoire et à ses deux empreintes');

		$this->connectAs(commercialisationAnalyze: TRUE);

		$scene = $this->getPageScene();

		$this->assertTrue(array_key_exists('sales', $scene['payload']), 'qui analyse les ventes les reçoit');
		$this->assertEquals(['alias', 'bin', 'json', 'pairs', 'species'], self::sorted(array_keys($scene['bake'])), 'avec le catalogue des espèces, que le socle des cultures lit');
		$this->assertEquals(['town', 'scene'], array_keys($scene['bake']['pairs']), 'et les deux mêmes paires');

	}

	/**
	 * Le nom de la structure, planté sur l'enseigne du bourg, est saisi par elle : il descend dans les textes de la page,
	 * échappé dans l'attribut, et ressort tel quel une fois l'attribut lu.
	 */
	public function testStructureNameReachesTheTextsEscaped(): void {

		$this->createPiece();

		// La page passe la structure entière ; le nom n'est changé qu'en mémoire, rien ne s'écrit
		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eStructure['name'] = 'Les Jardins <b>"Bio"</b> & Fils';

		$this->connectAs(commercialisationAnalyze: FALSE);

		$scene = $this->getPageScene();
		$html = new TownUi()->get($eStructure, $scene['payload'], $scene['bake'], $scene['cUnit']);

		$this->assertFalse(str_contains($html, '<b>'), 'le nom ne passe jamais en balisage dans la page');

		if($this->assertEquals(1, preg_match('/ data-texts="([^"]*)"/', $html, $match), 'la page porte ses textes dans un attribut') === FALSE) {
			return;
		}

		$texts = json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5), TRUE);

		$this->assertEquals('Les Jardins <b>"Bio"</b> & Fils', $texts['structure'] ?? NULL, 'l\'attribut lu rend le nom tel que la structure l\'a saisi');

	}

	/**
	 * Le plan du champ suit le droit de la production, comme les ventes suivent celui de leur analyse : la page jouée ne
	 * l'envoie pas au seul rôle d'analyse de la comptabilité, et l'envoie à qui observe aussi la production. La parcelle
	 * tracée se pose dans la transaction de la méthode, sur F1, qui n'en a aucune.
	 */
	public function testReaderWithoutProductionReceivesNoPlan(): void {

		$this->createPiece();

		$eZone = new \map\Zone([
			'name' => 'Parcelle du bourg',
			'structure' => $this->eStructure,
			'area' => 10000,
			'coordinates' => [[3.0994, 45.5996], [3.1006, 45.5996], [3.1006, 45.6004], [3.0994, 45.6004], [3.0994, 45.5996]],
			'seasonFirst' => NULL,
			'seasonLast' => NULL,
		]);

		// Une parcelle porte son auteur (SPECIAL(user)) : le membre fictif de connectAs() n'a pas de ligne en base. Sans
		// build(), qui vérifierait que le polygone posté est fermé et sans croisement : ce carré fermé l'est
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

		\map\ZoneLib::create($eZone);

		// Le droit se lit sur la structure entière, dont son type, que la page charge et que le test n'a pas
		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$this->connectAs(commercialisationAnalyze: FALSE);

		$this->assertFalse($eStructure->canProduction(), 'le rôle d\'analyse de la comptabilité n\'a pas le droit de la production');
		$scene = $this->getPageScene();

		$this->assertFalse(array_key_exists('plan', $scene['payload']), 'il ne reçoit pas le plan du champ');
		$this->assertFalse(str_contains(new TownUi()->get($eStructure, $scene['payload'], $scene['bake'], $scene['cUnit']), 'Parcelle du bourg'), 'et sa page, qui lui montre le champ dessiné, ne porte pas le nom de la parcelle');

		$this->connectAs(commercialisationAnalyze: FALSE, productionObserve: TRUE);

		if($this->assertDecorPresent($eStructure->canProduction(), 'F1 ouvre la production à qui l\'observe') === FALSE) {
			return;
		}

		$scene = $this->getPageScene();

		$this->assertEquals([2026], array_column($scene['payload']['plan'] ?? [], 'season'), 'qui observe la production reçoit le plan de la saison de l\'exercice');
		$html = new TownUi()->get($eStructure, $scene['payload'], $scene['bake'], $scene['cUnit']);

		$this->assertTrue(str_contains($html, '&quot;plan&quot;'), 'et sa page le porte');
		$this->assertTrue(str_contains($html, 'Parcelle du bourg'), 'avec le nom de la parcelle, que la page du lecteur sans droit n\'a pas');

	}

	/**
	 * La page ne prépare le bourg que pour un exercice clos qui a des écritures : une pièce équilibrée dans l'exercice
	 * ouvert de F1, puis sa clôture.
	 */
	private function createPiece(): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['512', \journal\Operation::DEBIT], ['701', \journal\Operation::CREDIT]] as [$accountNumber, $type]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $this->financialYearByYear('2026')['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'date' => '2026-03-15',
				'paymentDate' => NULL,
				'description' => 'Test des ventes du bourg',
				'document' => 'Test des ventes du bourg',
				'amount' => 80.00,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

		// La clôture se porte sur l'élément mémoïsé de `getAll()`, que la page reprend, sans rien écrire en base :
		// `ClosingLib::closeFinancialYear()` passerait par les contrôles de clôture et l'à-nouveau, que ce test n'éprouve
		// pas, et la page ne lit que ces deux colonnes. `tearDown()` oublie l'élément avec la mémoïsation
		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = '2026-12-31';

	}

	private static function sorted(array $values): array {

		sort($values);

		return $values;

	}

	/**
	 * La scène que la page du bourg prépare pour le membre connecté, jouée par sa route (forme de
	 * `AssetsTest::getPagePayload()`).
	 */
	private function getPageScene(): array {

		// HttpRoute pose LIME_URL, pas le lanceur de tests
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure')
		$request = ['structure' => (string)$this->eStructure['id']];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		$data = new \stdClass();
		// Ce que `main\PageLib::common()` pose en HTTP, à la main comme dans `EntryFixture.t.php` : sans la 3D, le cas ne lit pas
		// le bouton de l'éditeur d'avatar (`EntryTest::testAvatarButtonFollowsTheEditor()`)
		$data->eUserOnline = \user\ConnectionLib::getOnline();
		$data->hasAvatar = FALSE;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, '@/analyses/comptabilite-3d'), $data);
		} catch(\ViewAction) {
			return $data->scene;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		throw new \Exception('La page du bourg n\'a pas rendu sa vue');

	}

}
?>
