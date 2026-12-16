<?php
namespace selling;

/**
 * Le calcul de caisse du navigateur (`static/js/marketCalculation.js`, chantier caisse, lot L3a) rend ce que le
 * serveur écrit, sur les valeurs limites que les ventes de la base n'ont pas forcément : moitiés de centime, colis,
 * les trois `locked`, remises, arrondi de caisse, plusieurs taux de TVA, bornes des colonnes.
 *
 * Le serveur est l'oracle, et non une copie de son calcul. Le module calcule la vente, puis elle part par
 * `MarketLib::createFromMarket()` comme d'un appareil : avec les lignes que le module a déduites et un règlement égal
 * au total qu'il a trouvé. Le serveur ne l'écrit que s'il retrouve chaque ligne et ce total au centime
 * (`acceptMarketDeviceItems()`, `acceptMarketDeviceSale()`), et la vente écrite se relit par
 * `MarketCalculationLib::getSalesForBench()`, le chemin du banc, pour comparer la TVA par taux, le hors taxes et
 * la remise.
 *
 * Chaque cas de la grille est une méthode, avec son décor. Un total refusé se voit après l'écriture, et son
 * `rollBack()` vide la pile des transactions, celle du test comprise, avec le décor qu'elle portait
 * (`MarketDeviceAtomic`) : le cas s'arrête sur un échec qui le dit, et la méthode suivante rouvre sa transaction et
 * refait son décor. Que le serveur sache mettre un tel total de côté est éprouvé par
 * `MarketDeviceAtomic::testSaleWhosePaymentsDoNotSettleItIsSetAside()`.
 *
 * Lancement : dev/test package=selling file=MarketCalculation
 */
class MarketCalculationTest extends MarketDeviceFixtureTest {

	const KEY = '3b9d6e27-8f41-4c5a-a2e8-71d0c4b9f613';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * Les cas, en décimales pour se lire : remise en %, remise en valeur en centimes comme l'appareil la scelle,
	 * arrondi de caisse, puis les lignes. Chaque ligne nomme son article par son taux, suivi de `-fixe` s'il n'est pas
	 * remisable, et la valeur que `locked` désigne y est indifférente, le module la déduit.
	 */
	const CASES = [
		'moitié de centime, 0,285 × 1' => [0, 0, FALSE, [['5.5', Item::PRICE, 1, 0.285, 0, NULL]]],
		'moitié de centime, 1,005 × 1' => [0, 0, FALSE, [['5.5', Item::PRICE, 1, 1.005, 0, NULL]]],
		'moitié de centime, 2,675 × 3' => [0, 0, FALSE, [['5.5', Item::PRICE, 3, 2.675, 0, NULL]]],
		'quantité déduite, 2,01 € à 6 €' => [0, 0, FALSE, [['5.5', Item::NUMBER, 0, 6, 2.01, NULL]]],
		'prix unitaire déduit, 7,12 € pour 1,25' => [0, 0, FALSE, [['5.5', Item::UNIT_PRICE, 1.25, 0, 7.12, NULL]]],
		'prix unitaire déduit, 10 € pour 3' => [0, 0, FALSE, [['5.5', Item::UNIT_PRICE, 3, 0, 10, NULL]]],
		'colis, prix déduit' => [0, 0, FALSE, [['20', Item::PRICE, 3, 2.2, 0, 0.75]]],
		'colis, quantité déduite' => [0, 0, FALSE, [['20', Item::NUMBER, 0, 1.3, 7, 2.5]]],
		'colis, prix unitaire déduit' => [0, 0, FALSE, [['20', Item::UNIT_PRICE, 2, 0, 9.99, 0.5]]],
		'grandes quantités' => [0, 0, FALSE, [['5.5', Item::PRICE, 123.4567, 9.8765, 0, NULL]]],
		'ligne négative près de zéro' => [0, 0, FALSE, [['5.5', Item::PRICE, 2, 1.5, 0, NULL], ['20', Item::PRICE, -1, 0.005, 0, NULL]]],
		'remise de 15 %, une ligne non remisable' => [15, 0, FALSE, [['5.5', Item::PRICE, 1.37, 3.33, 0, NULL], ['10-fixe', Item::PRICE, 2, 4.15, 0, NULL], ['20', Item::NUMBER, 0, 2.6, 3.17, NULL]]],
		'remise de 1,37 €' => [0, 137, FALSE, [['5.5', Item::PRICE, 1.37, 3.33, 0, NULL], ['10-fixe', Item::PRICE, 2, 4.15, 0, NULL], ['20', Item::PRICE, 1, 2.99, 0, NULL]]],
		'remise de 10 % et de 0,55 €' => [10, 55, FALSE, [['5.5', Item::PRICE, 0.733, 4.1, 0, NULL], ['20', Item::PRICE, 3, 1.15, 0, NULL]]],
		'remise plus grande que la vente' => [0, 5000, FALSE, [['5.5', Item::PRICE, 2, 3.5, 0, NULL], ['10-fixe', Item::PRICE, 1, 5, 0, NULL]]],
		'remise sur des lignes toutes non remisables' => [10, 0, FALSE, [['10-fixe', Item::PRICE, 2, 4.15, 0, NULL]]],
		'trois taux dans le désordre, 20 puis 5,5 puis 10' => [7, 0, FALSE, [['20', Item::PRICE, 1, 3.57, 0, NULL], ['5.5', Item::PRICE, 1.234, 2.95, 0, NULL], ['10', Item::PRICE, 3, 1.11, 0, NULL], ['20-bis', Item::PRICE, 1, 0.99, 0, NULL]]],
		'quatre taux dont 2,1' => [0, 0, FALSE, [['2.1', Item::PRICE, 1, 12.34, 0, NULL], ['5.5', Item::PRICE, 1, 7.96, 0, NULL], ['10', Item::PRICE, 1, 1.01, 0, NULL], ['20', Item::PRICE, 1, 0.07, 0, NULL]]],
		'arrondi de caisse' => [0, 0, TRUE, [['5.5', Item::PRICE, 1, 12.37, 0, NULL]]],
		'arrondi de caisse et remise de 12 %' => [12, 0, TRUE, [['5.5', Item::PRICE, 1.5, 3.33, 0, NULL], ['20', Item::PRICE, 1, 4.99, 0, NULL]]],
		'arrondi de caisse, remise en valeur et ligne non remisable' => [0, 33, TRUE, [['5.5', Item::PRICE, 2, 2.79, 0, NULL], ['10-fixe', Item::PRICE, 1, 6.43, 0, NULL]]],
		// La vente signalée le 27/11 : 23,70 € remisés de 5 % font 22,515 €, affichés 22,52 €, que l'arrondi rendait à 22,49 €
		'arrondi de caisse et remise de 5 %, 23,70 €' => [5, 0, TRUE, [['5.5', Item::PRICE, 1, 1, 0, NULL], ['5.5-bis', Item::PRICE, 1, 1, 0, NULL], ['5.5-ter', Item::PRICE, 1, 1.6, 0, NULL], ['5.5-quater', Item::PRICE, 1, 20.1, 0, NULL]]],
		'arrondi de caisse et remise de 5 %, deux taux' => [5, 0, TRUE, [['5.5', Item::PRICE, 1, 0.1, 0, NULL], ['20', Item::PRICE, 1, 1.06, 0, NULL]]],
		'remise de 5 %, deux taux, sans arrondi' => [5, 0, FALSE, [['5.5', Item::PRICE, 1, 0.1, 0, NULL], ['20', Item::PRICE, 1, 1.06, 0, NULL]]],
		// Le produit a cessé d'être remisable après que l'article du marché en a copié la remise : la ligne vendue
		// suit le produit (`ItemLib::prepareCreate()`), et un module qui suivrait l'article ne retrouverait pas le total
		'remise de 10 %, produit devenu non remisable' => [10, 0, FALSE, [['5.5', Item::PRICE, 1, 4.37, 0, NULL], ['20-devenu-fixe', Item::PRICE, 2, 3.15, 0, NULL]]],
		// Une consigne est un prix unitaire négatif, rendu au client : aucune remise ne la diminue (G1b, glaçon du 19/11)
		'remise de 10 %, consignes' => [10, 0, FALSE, [['5.5', Item::PRICE, 2, 2.45, 0, NULL], ['20', Item::PRICE, 2, -0.15, 0, NULL]]],
		'remise de 10 %, consignes et lignes non remisables' => [10, 0, FALSE, [['5.5-fixe', Item::PRICE, 2, 2.45, 0, NULL], ['20', Item::PRICE, 2, -0.15, 0, NULL]]],
		'remise de 6 €, plus grande que les lignes remisables, avec consignes' => [0, 600, FALSE, [['5.5', Item::PRICE, 2, 2.45, 0, NULL], ['20', Item::PRICE, 2, -0.15, 0, NULL]]],
		// Des ventes en écart dans le banc, que le serveur d'aujourd'hui calcule comme le module sur les mêmes lignes
		'banc, vente 1485' => [0, 0, FALSE, [['5.5', Item::NUMBER, 0, 3.3, 4.67, NULL], ['5.5-bis', Item::NUMBER, 0, 4.3, 1.29, NULL], ['5.5-ter', Item::PRICE, 1, 1.3, 0, NULL], ['5.5-quater', Item::NUMBER, 0, 6, 2.01, NULL]]],
		'banc, vente 1699' => [0, 0, FALSE, [['5.5', Item::NUMBER, 0, 2.7, 3.02, NULL], ['5.5-bis', Item::NUMBER, 0, 2.6, 2.04, NULL], ['5.5-ter', Item::NUMBER, 0, 3, 0.84, NULL], ['5.5-quater', Item::PRICE, 1, 1.3, 0, NULL], ['5.5-quinquies', Item::NUMBER, 0, 3.8, 0.76, NULL]]],
	];

	public function testHalfCent0285(): void {
		$this->playCase('moitié de centime, 0,285 × 1');
	}

	public function testHalfCent1005(): void {
		$this->playCase('moitié de centime, 1,005 × 1');
	}

	public function testHalfCent2675(): void {
		$this->playCase('moitié de centime, 2,675 × 3');
	}

	public function testNumberDeduced(): void {
		$this->playCase('quantité déduite, 2,01 € à 6 €');
	}

	public function testUnitPriceDeduced(): void {
		$this->playCase('prix unitaire déduit, 7,12 € pour 1,25');
	}

	public function testUnitPriceDeducedByThree(): void {
		$this->playCase('prix unitaire déduit, 10 € pour 3');
	}

	public function testPackagingPriceDeduced(): void {
		$this->playCase('colis, prix déduit');
	}

	public function testPackagingNumberDeduced(): void {
		$this->playCase('colis, quantité déduite');
	}

	public function testPackagingUnitPriceDeduced(): void {
		$this->playCase('colis, prix unitaire déduit');
	}

	public function testLargeNumbers(): void {
		$this->playCase('grandes quantités');
	}

	/** Le module sait la calculer, mais hors d'un avoir le serveur écarte une quantité négative. */
	public function testNegativeLineNearZero(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', TRUE);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY);

		$case = 'ligne négative près de zéro';
		$input = $this->getInput(self::CASES[$case], $this->createItemsParent($eSaleMarket, self::CASES[$case]));

		$sale = $this->recalculate($input);

		$this->assertEquals(NULL, $sale['refused'], 'le module calcule la vente');

		$eSale = $this->sendCalculated($eSaleMarket, $input, $sale['calculated']);

		$this->assertFalse($eSale->exists(), 'aucune vente écrite');
		$this->assertEquals(MarketDeviceSetAside::MISMATCH, $this->getSetAsideReason($eSaleMarket), 'mise de côté');

	}

	public function testDiscountPercent(): void {
		$this->playCase('remise de 15 %, une ligne non remisable');
	}

	public function testDiscountValue(): void {
		$this->playCase('remise de 1,37 €');
	}

	public function testDiscountPercentAndValue(): void {
		$this->playCase('remise de 10 % et de 0,55 €');
	}

	public function testDiscountAboveTheSale(): void {
		$this->playCase('remise plus grande que la vente');
	}

	public function testDiscountOnNonDiscountableLines(): void {
		$this->playCase('remise sur des lignes toutes non remisables');
	}

	public function testThreeRatesUnsorted(): void {
		$this->playCase('trois taux dans le désordre, 20 puis 5,5 puis 10');
	}

	public function testFourRates(): void {
		$this->playCase('quatre taux dont 2,1');
	}

	public function testRound(): void {
		$this->playCase('arrondi de caisse');
	}

	public function testRoundAndDiscountPercent(): void {
		$this->playCase('arrondi de caisse et remise de 12 %');
	}

	public function testRoundAndDiscountValue(): void {
		$this->playCase('arrondi de caisse, remise en valeur et ligne non remisable');
	}

	/** La remise en pourcentage compte pour 1,18 €, ce que le total affiché retire, et l'arrondi atteint 22,50 €. */
	public function testRoundAndDiscountPercentReachTheTenCents(): void {
		$this->assertEquals(2250, $this->playCase('arrondi de caisse et remise de 5 %, 23,70 €')['priceIncludingVat'] ?? NULL, 'le total arrondi');
	}

	/**
	 * 1,11 € sur deux taux : une remise de 0,01 € fait déjà passer les deux taux au centime inférieur ensemble, et aucune
	 * remise au centime ne donne 1,10 €. L'arrondi s'arrête au premier total sous celui visé
	 * (`SaleLib::getRoundDiscountValue()`).
	 */
	public function testRoundOverTwoRatesMayEndOneCentBelow(): void {
		$this->assertEquals(109, $this->playCase('arrondi de caisse et remise de 5 %, deux taux')['priceIncludingVat'] ?? NULL, 'le total arrondi');
	}

	/** Le bouton de l'écran en ligne annonce le total que l'arrondi écrira, 1,09 €, et non les 1,10 € visés. */
	public function testRoundButtonAnnouncesTheWrittenTotal(): void {

		$eSale = SaleLib::getById($this->playCase('remise de 5 %, deux taux, sans arrondi')['sale'] ?? NULL);

		$this->assertEquals(1.11, $eSale['priceIncludingVat'], 'le total avant l\'arrondi');

		SaleLib::applyRound($eSale);

		$this->assertEquals(1.09, $eSale['priceRounded'], 'le total annoncé');

		SaleLib::round($eSale, fillMethod: FALSE);

		$this->assertEquals(1.09, SaleLib::getById($eSale['id'])['priceIncludingVat'], 'le total écrit est celui annoncé');

	}

	public function testDiscountableFollowsTheProduct(): void {
		$this->playCase('remise de 10 %, produit devenu non remisable');
	}

	/** Le taux ne porte que sur les jus : 4,90 € remisés de 10 %, moins les deux consignes rendues entières. */
	public function testDiscountPercentLeavesDepositsAlone(): void {
		$this->assertEquals([411, 490], $this->getTotalAndBase($this->playCase('remise de 10 %, consignes')), 'le total et la base de la remise');
	}

	/** Le glaçon de la tablette : la remise sur la seule consigne remisable faisait passer le total de 4,60 € à 4,63 €. */
	public function testDiscountNeverRaisesTheTotal(): void {
		$this->assertEquals([460, 0], $this->getTotalAndBase($this->playCase('remise de 10 %, consignes et lignes non remisables')), 'le total et la base de la remise');
	}

	/** La remise s'arrête à sa base, les jus : les consignes restent rendues, et la remise écrite est celle qui a porté. */
	public function testDiscountValueStopsAtItsBase(): void {

		$calculated = $this->playCase('remise de 6 €, plus grande que les lignes remisables, avec consignes');

		$this->assertEquals([-30, 490], $this->getTotalAndBase($calculated), 'le total et la base de la remise');
		$this->assertEquals(490, $calculated['discountValue'] ?? NULL, 'la remise écrite');

	}

	/**
	 * Les ventes que le serveur ne reçoit pas d'un appareil, calculées par le module seul : la consigne seule, que
	 * le lot G1a fait entrer au marché, et l'avoir, dont l'origine est jugée ailleurs (`MarketDeviceCorrect`). Une
	 * consigne seule n'a rien à remiser, et l'avoir d'une vente remisée rend ce qu'elle a coûté, au centime.
	 */
	public function testDiscountOnDepositsAloneAndOnTheirCreditNote(): void {

		$input = fn(int $discountPercent, array $items): array => [
			'taxes' => Sale::INCLUDING,
			'discountPercent' => $discountPercent,
			'discountValue' => 0,
			'round' => FALSE,
			'bounds' => MarketDeviceLib::getBounds(),
			'items' => array_map(fn(array $item, int $position): array => ['parent' => $position + 1, 'locked' => Item::PRICE, 'number' => $item[0] * 10000, 'unitPrice' => $item[1], 'unitPriceInitial' => NULL, 'price' => 0, 'packaging' => NULL, 'vatRate' => 5.5, 'discountable' => TRUE], $items, array_keys($items)),
		];

		$deposit = [1, -1500];
		$juice = [2, 24500];

		$sales = [
			'consigne seule, remise de 50 %' => [[-15, 0], $input(50, [$deposit])],
			'consigne seule, remise de 10 %' => [[-15, 0], $input(10, [$deposit])],
			'vente remisée de 10 %, avec consignes' => [[411, 490], $input(10, [$juice, [2, -1500]])],
			'son avoir' => [[-411, -490], $input(10, [[-2, 24500], [-2, -1500]])],
		];

		$results = MarketCalculationLib::recalculateByNode(array_map(fn(string $name, array $sale): array => ['id' => $name, 'input' => $sale[1]], array_keys($sales), $sales));

		foreach($results as $result) {
			$this->assertEquals($sales[$result['id']][0], $this->getTotalAndBase($result['calculated']), $result['id'].' : le total et la base de la remise');
		}

	}

	/** Le total d'une vente calculée et la base de sa remise, en centimes. */
	protected function getTotalAndBase(?array $calculated): array {
		return [$calculated['priceIncludingVat'] ?? NULL, $calculated['discountBase'] ?? NULL];
	}

	public function testBenchSale1485(): void {
		$this->playCase('banc, vente 1485');
	}

	public function testBenchSale1699(): void {
		$this->playCase('banc, vente 1699');
	}

	/**
	 * Un cas de `CASES`, sur son propre marché : le module calcule la vente, le serveur la reçoit comme d'un appareil
	 * et doit l'écrire, puis la vente écrite se relit et se compare au calcul du module. Rend le calcul du module, que
	 * le cas peut juger à part, ou `NULL` sur un échec déjà dit.
	 */
	protected function playCase(string $case): ?array {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', TRUE);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY);

		$input = $this->getInput(self::CASES[$case], $this->createItemsParent($eSaleMarket, self::CASES[$case]));

		$sale = $this->recalculate($input);

		if($this->assertEquals(NULL, $sale['refused'], $case.' : le module calcule la vente') === FALSE) {
			return NULL;
		}

		$failed = NULL;

		try {
			$eSale = $this->sendCalculated($eSaleMarket, $input, $sale['calculated']);
		} catch(\Throwable $exception) {
			$failed = $exception;
		}

		// Un total refusé a vidé la pile des transactions et emporté le décor, l'appareil compris, dont la mise de
		// côté ne trouve plus la ligne : rien de ce qui suivrait ne serait annulé
		if(Sale::model()->inTransaction() === FALSE) {
			$this->assertTrue(FALSE, $case.' : le serveur ne trouve pas le total du module, '.$sale['calculated']['priceIncludingVat'].' centimes, et l\'annulation a emporté la transaction du cas');
			return NULL;
		}

		if($failed !== NULL) {
			throw $failed;
		}

		if($eSale->exists() === FALSE) {
			$this->assertTrue(FALSE, $case.' : le serveur met la vente de côté ('.$this->getSetAsideReason($eSaleMarket).') au lieu de l\'écrire');
			return NULL;
		}

		$written = iterator_to_array(MarketCalculationLib::getSalesForBench(saleIds: [$eSale['id']]), FALSE);

		if($this->assertEquals(1, count($written), $case.' : la vente écrite se relit par le banc') === FALSE) {
			return NULL;
		}

		$this->assertEquals([], MarketCalculationLib::compare($written[0]['written'], $sale['calculated']), $case.' : la vente écrite est celle que le module calcule');

		// La vente écrite se relit par son id, pour éprouver ce que l'écran en ligne en fait ensuite
		return $sale['calculated'] + ['sale' => $eSale['id']];

	}

	/**
	 * Les articles du marché que nomment les lignes d'un cas. Un article `-devenu-fixe` est écrit remisable, puis son
	 * produit cesse de l'être : l'article garde la remise qu'il a copiée, et le cas éprouve laquelle des deux la ligne
	 * vendue suit.
	 */
	protected function createItemsParent(Sale $eSaleMarket, array $case): array {

		$items = [];

		foreach(array_unique(array_column($case[3], 0)) as $name) {

			$isFixed = str_ends_with($name, '-fixe');
			$isFixedLater = str_ends_with($name, '-devenu-fixe');

			$eItemParent = $this->createItemParent($eSaleMarket, 'Article à '.$name, (float)strtok($name, '-'), ($isFixed === FALSE or $isFixedLater));

			if($isFixedLater) {

				$eProduct = \product\Product::model()
					->select(\product\Product::getSelection())
					->whereId($eItemParent['product'])
					->get();

				$eProduct['discountable'] = FALSE;

				// Le décor veut la seule remise du produit changée, que l'écran de modification n'isole pas. build() n'y
				// vérifierait qu'un booléen que le test pose lui-même, sans $_POST à valider
				\product\ProductLib::update($eProduct, ['discountable']);

				$eItemParent = $this->getItemParentForSale($eItemParent);

				if($this->assertTrue($eItemParent['discountable'] and $eItemParent['product']['discountable'] === FALSE, $name.' : l\'article reste remisable, son produit ne l\'est plus') === FALSE) {
					throw new \Exception('décor sans divergence entre l\'article et son produit');
				}

			}

			$items[$name] = $eItemParent;

		}

		return $items;

	}

	/** L'entrée du module pour un cas : la forme scellée, en entiers, avec le taux de chaque article et la remise de la ligne. */
	protected function getInput(array $case, array $items): array {

		[$discountPercent, $discountValue, $round, $lines] = $case;

		return [
			'taxes' => Sale::INCLUDING,
			'discountPercent' => $discountPercent,
			'discountValue' => $discountValue,
			'round' => $round,
			'bounds' => MarketDeviceLib::getBounds(),
			'items' => array_map(fn(array $line) => $this->getInputItem($items[$line[0]], $line), $lines),
		];

	}

	protected function getInputItem(Item $eItemParent, array $line, ?float $unitPriceInitial = NULL): array {

		[, $locked, $number, $unitPrice, $price, $packaging] = $line;

		return [
			'parent' => $eItemParent['id'],
			'locked' => $locked,
			'number' => (int)round($number * 10000),
			'unitPrice' => (int)round($unitPrice * 10000),
			'unitPriceInitial' => ($unitPriceInitial === NULL) ? NULL : (int)round($unitPriceInitial * 10000),
			'price' => (int)round($price * 100),
			'packaging' => ($packaging === NULL) ? NULL : (int)round($packaging * 10000),
			'vatRate' => $eItemParent['vatRate'],
			'discountable' => MarketCalculationLib::getDiscountable($eItemParent),
		];

	}

	/** Une vente par le module, lue jusqu'au bout : la fin du générateur est ce qui lit le code de sortie de node. */
	protected function recalculate(array $input): array {
		return iterator_to_array(MarketCalculationLib::recalculateByNode([['id' => 1, 'input' => $input]]), FALSE)[0];
	}

	/** La vente envoyée comme l'appareil l'enverrait après le calcul du module : ses lignes, et un règlement de son total. */
	protected function sendCalculated(Sale $eSaleMarket, array $input, array $calculated): Sale {

		return $this->sendFromDevice($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => 1,
			'marketChainHash' => MarketDeviceLib::chain(NULL, 1),
			'soldAt' => \Clock::date().' 10:00:00',
			'discountPercent' => $input['discountPercent'],
			'discountValue' => $input['discountValue'],
			'round' => $input['round'],
			'items' => $calculated['items'],
			'payments' => [['method' => $this->getMethod()['id'], 'amount' => $calculated['priceIncludingVat']]],
		]);

	}

	protected function getSetAsideReason(Sale $eSaleMarket): ?string {

		return MarketDeviceSetAside::model()
			->whereMarket($eSaleMarket)
			->sort(['id' => SORT_DESC])
			->getValue('reason');

	}

	/**
	 * Les taux s'ordonnent comme les lignes les font apparaître, et non par valeur : le module en dépend pour l'ordre
	 * de ses sommes, et le serveur aussi, qui relit les lignes par `id` croissant.
	 */
	public function testRatesKeepTheirOrderOfAppearance(): void {

		$case = self::CASES['trois taux dans le désordre, 20 puis 5,5 puis 10'];

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY);

		$input = $this->getInput($case, $this->createItemsParent($eSaleMarket, $case));
		$sale = $this->recalculate($input);

		$this->assertEquals([20.0, 5.5, 10.0], array_map(fn(array $vatByRate) => (float)$vatByRate['vatRate'], $sale['calculated']['vatByRate']), 'le module garde l\'ordre d\'apparition');

		$eSale = $this->sendCalculated($eSaleMarket, $input, $sale['calculated']);

		if($this->assertTrue($eSale->exists(), 'le serveur écrit la vente') === FALSE) {
			return;
		}

		$vatByRate = Sale::model()
			->whereId($eSale)
			->getValue('vatByRate');

		$this->assertEquals([20.0, 5.5, 10.0], array_map(fn(array $vatByRate) => (float)$vatByRate['vatRate'], $vatByRate), 'le serveur garde le même ordre');

	}

	/**
	 * Un prix déduit ou un prix initial hors des bornes de sa colonne : le serveur met la vente de côté avant toute
	 * écriture (`acceptMarketDeviceItems()`), et le module la refuse au lieu de la calculer.
	 */
	public function testOutOfBoundsIsRefusedWhereTheServerSetsItAside(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY);

		$eItemParent = $this->createItemParent($eSaleMarket, 'Article hors bornes', 5.5, TRUE);

		$cases = [
			'prix déduit de 9 999 990 €' => $this->getInputItem($eItemParent, ['', Item::PRICE, 1000, 9999.99, 0, NULL]),
			'prix initial de 9 999 990 €' => $this->getInputItem($eItemParent, ['', Item::NUMBER, 0, 1, 1000, NULL], 9999.99),
		];

		$sequence = 0;

		foreach($cases as $case => $item) {

			$input = ['taxes' => Sale::INCLUDING, 'discountPercent' => 0, 'discountValue' => 0, 'round' => FALSE, 'bounds' => MarketDeviceLib::getBounds(), 'items' => [$item]];

			$sale = $this->recalculate($input);

			$this->assertTrue($sale['refused'] !== NULL and str_contains($sale['refused'], 'bornes'), $case.' : le module refuse la vente ('.json_encode(array_diff_key($sale, ['input' => TRUE])).')');

			// La ligne telle que l'appareil la scellerait, avec la valeur saisie : c'est le serveur qui en déduit le reste
			$sequence++;

			$eSale = $this->sendFromDevice($eSaleMarket, [
				'key' => self::KEY,
				'pending' => 0,
				'marketSequence' => $sequence,
				'marketChainHash' => $this->getChainHash($sequence),
				'soldAt' => \Clock::date().' 10:00:00',
				'items' => [array_diff_key($item, ['vatRate' => TRUE, 'discountable' => TRUE])],
				'payments' => [['method' => $this->getMethod()['id'], 'amount' => 100]],
			]);

			$this->assertFalse($eSale->exists(), $case.' : le serveur n\'écrit pas la vente');
			$this->assertEquals(MarketDeviceSetAside::MISMATCH, $this->getSetAsideReason($eSaleMarket), $case.' : le serveur la met de côté pour un calcul qui ne retombe pas');

		}

	}

	protected function getChainHash(int $sequence): string {

		$chainHash = NULL;

		for($position = 1; $position <= $sequence; $position++) {
			$chainHash = MarketDeviceLib::chain($chainHash, $position);
		}

		return $chainHash;

	}

	/** Les bornes se jugent au centime près, bornes comprises, comme `Item::model()->check()`. */
	public function testBoundsAreInclusive(): void {

		$bounds = MarketDeviceLib::getBounds();

		$checked = MarketCalculationLib::evaluateByNode('
			const bounds = JSON.parse(readFileSync(0, "utf8"));
			emit([bounds.price[1] / 100, bounds.price[1] / 100 + 0.01, bounds.price[0] / 100, bounds.price[0] / 100 - 0.01].map(value => {
				try {
					SellingMarketCalculation.checkBounds(value, bounds.price, "Le prix");
					return true;
				} catch(error) {
					return (error.refused === true) ? false : error.message;
				}
			}));
		', json_encode($bounds));

		$this->assertEquals([TRUE, FALSE, TRUE, FALSE], $checked, 'la borne haute et la borne basse passent, le centime au-delà non');

		foreach([[$bounds['price'][1] / 100, TRUE], [$bounds['price'][1] / 100 + 0.01, FALSE], [$bounds['price'][0] / 100, TRUE], [$bounds['price'][0] / 100 - 0.01, FALSE]] as [$value, $expected]) {
			$this->assertEquals($expected, Item::model()->check('price', round($value, 2)), 'le serveur juge '.$value.' de la même façon');
		}

	}

	/** Une vente hors du régime TTC est refusée par le module, sans calcul que le serveur ne pourrait confirmer. */
	public function testOtherTaxesAreRefused(): void {

		$sales = [];

		foreach([Sale::EXCLUDING, NULL] as $taxes) {
			$sales[] = ['id' => (string)$taxes, 'input' => ['taxes' => $taxes, 'discountPercent' => 0, 'discountValue' => 0, 'round' => FALSE, 'bounds' => MarketDeviceLib::getBounds(), 'items' => []]];
		}

		foreach(MarketCalculationLib::recalculateByNode($sales) as $sale) {
			$this->assertTrue($sale['refused'] !== NULL, 'taxes « '.$sale['id'].' » : refusé');
		}

	}

	/** Une erreur du calcul arrête node, et le banc avec lui : elle ne passe jamais pour un refus ni pour un accord. */
	public function testNodeErrorIsNeverAResult(): void {

		$thrown = FALSE;
		$results = 0;

		try {

			foreach(MarketCalculationLib::recalculateByNode([['id' => 1, 'input' => ['taxes' => Sale::INCLUDING, 'items' => NULL]]]) as $sale) {
				$results++;
			}

		} catch(\Exception $exception) {
			$thrown = $this->assertTrue(str_contains($exception->getMessage(), 'node s\'est arrêté'), 'le message dit que node s\'est arrêté : '.$exception->getMessage());
		}

		$this->assertTrue($thrown, 'l\'erreur de node lève une exception');
		$this->assertEquals(0, $results, 'aucun calcul n\'est rendu');

	}

	/**
	 * Un node qui ne rend plus la main, sur un module dont le calcul ne finit jamais : le banc s'arrête après le délai
	 * dit, l'arrête, et ne rend aucun calcul. Le délai est ramené à 2 s pour que le test ne dure pas celui du banc.
	 */
	public function testSilentNodeStopsTheBench(): void {

		$module = tempnam(sys_get_temp_dir(), 'marketCalculation');
		file_put_contents($module, 'class SellingMarketCalculation { static calculate() { for(;;) {} } }');

		$thrown = NULL;
		$results = 0;
		$startedAt = hrtime(TRUE);

		try {

			foreach(MarketCalculationLib::recalculateByNode([['id' => 1, 'input' => []]], 2, $module) as $sale) {
				$results++;
			}

		} catch(\Exception $exception) {
			$thrown = $exception->getMessage();
		} finally {
			unlink($module);
		}

		$seconds = (hrtime(TRUE) - $startedAt) / 1e9;

		$this->assertEquals('node n\'a rien lu ni rendu depuis 2 s, 1 envois sans réponse', $thrown, 'le délai lève une exception qui le dit');
		$this->assertEquals(0, $results, 'aucun calcul n\'est rendu');
		$this->assertTrue($seconds >= 2 and $seconds < 10, 'le banc s\'arrête après le délai, et node avec lui : '.round($seconds, 1).' s');

	}

	/**
	 * `SellingMarketCalculation.round()` contre `round()` de PHP, sur une grille fixe de valeurs, positives et
	 * négatives, aux décimales qu'emploie le calcul. Le PHP de comparaison est celui qui exécute le test : une montée
	 * de version qui changerait son arrondi fait passer ce test au rouge.
	 */
	public function testRoundIsPhpRound(): void {

		mt_srand(20261017);

		$values = [0.285, 1.005, 2.675, -0.005, -0.5, 0.5, -1.5, 1.5, -0.0049, 5.055, 7.545, 0.335, 4.4999999999999];

		for($i = 0; $i < 100000; $i++) {
			$values[] = match($i % 5) {
				0 => mt_rand(-2000000, 2000000) / 1000,
				1 => mt_rand(-99999999, 99999999) / 100000,
				2 => mt_rand(0, 9999) / 100 * mt_rand(1, 99999) / 10000,
				3 => mt_rand(0, 99999) / 100 / (1 + [2.1, 5.5, 10, 20][$i % 4] / 100),
				4 => mt_rand(-999, 999) / 100 * ((100 - mt_rand(0, 999999) / 10000) / 100),
			};
		}

		$pairs = [];

		foreach($values as $value) {
			foreach([0, 1, 2, 4] as $places) {
				$pairs[] = [$value, $places];
			}
		}

		// Le zéro négatif ne survit pas à JSON.stringify() : node le signale à part
		$rounded = MarketCalculationLib::evaluateByNode('
			const pairs = JSON.parse(readFileSync(0, "utf8"));
			emit(pairs.map(([value, places]) => {
				const rounded = SellingMarketCalculation.round(value, places);
				return [rounded, Object.is(rounded, -0)];
			}));
		', json_encode($pairs));

		if($this->assertEquals(count($pairs), count($rounded), 'node rend chaque valeur') === FALSE) {
			return;
		}

		$gaps = [];

		foreach($pairs as $position => [$value, $places]) {

			$expected = round($value, $places);
			[$calculated, $isNegativeZero] = $rounded[$position];

			if(
				(float)$calculated !== $expected or
				$isNegativeZero !== ($expected === 0.0 and fdiv(1, $expected) < 0)
			) {
				$gaps[] = sprintf('%.17g', $value).' à '.$places.' : PHP '.sprintf('%.17g', $expected).', module '.json_encode($calculated);
			}

		}

		$this->assertEquals([], array_slice($gaps, 0, 10), count($gaps).' écarts sur '.count($pairs).' arrondis');

	}

	/**
	 * `SellingMarketCalculation.getStepUnitPrice()`, qui donne son prix au « +1 » d'une tuile, contre
	 * `Item::getPriceStepsUnitPrice()` sur une grille : sous le premier palier, au palier exact, entre deux paliers,
	 * au-delà du dernier, en quantité décimale, sur un barème vide, et sous un prix saisi à la main.
	 */
	public function testStepUnitPriceIsTheServerOne(): void {

		$cases = [];

		foreach([[], [['from' => 5, 'price' => 2.5], ['from' => 10, 'price' => 2.0]]] as $steps) {
			foreach([[3.0, NULL], [2.5, 3.0], [2.0, 3.0], [2.8, 3.0], [2.8, NULL]] as [$unitPrice, $unitPriceInitial]) {
				foreach([0.5, 4.999, 5.0, 7.25, 10.0, 12.0] as $number) {
					$cases[] = ['steps' => $steps, 'unitPrice' => $unitPrice, 'unitPriceInitial' => $unitPriceInitial, 'number' => $number];
				}
			}
		}

		$prices = MarketCalculationLib::evaluateByNode('
			const cases = JSON.parse(readFileSync(0, "utf8"));
			emit(cases.map(({steps, unitPrice, unitPriceInitial, number}) => SellingMarketCalculation.getStepUnitPrice(steps, unitPriceInitial ?? unitPrice, unitPrice, number)));
		', json_encode($cases, JSON_PRESERVE_ZERO_FRACTION));

		foreach($cases as $position => $case) {

			$eItem = new Item(['priceSteps' => $case['steps'], 'unitPrice' => $case['unitPrice'], 'unitPriceInitial' => $case['unitPriceInitial']]);

			$this->assertEquals($eItem->getPriceStepsUnitPrice($case['number']), (float)$prices[$position], json_encode($case));

		}

	}

	/**
	 * `SellingMarketCalculation.getRound()`, le total que l'écran propose d'arrondir : celui que `SaleLib::round()`
	 * rend, le total descendu au dixième d'euro, et le total lui-même quand il y est déjà.
	 */
	public function testRoundProposedIsTheServerOne(): void {

		$sale = fn(int $discountPercent, array $prices): array => [
			'taxes' => Sale::INCLUDING,
			'discountPercent' => $discountPercent,
			'discountValue' => 0,
			'round' => FALSE,
			'bounds' => MarketDeviceLib::getBounds(),
			'items' => array_map(fn(int $price, int $position): array => ['parent' => $position + 1, 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => $price * 100, 'unitPriceInitial' => NULL, 'price' => 0, 'packaging' => NULL, 'vatRate' => 5.5, 'discountable' => TRUE], $prices, array_keys($prices)),
		];

		$rounded = MarketCalculationLib::evaluateByNode('
			const sales = JSON.parse(readFileSync(0, "utf8"));
			emit(sales.map(sale => SellingMarketCalculation.getRound(sale)));
		', json_encode([$sale(0, [1237]), $sale(0, [1230]), $sale(0, [999, 1]), $sale(10, [333])]));

		// 12,37 € ; 12,30 € ; 9,99 € et 0,01 € ; 3,33 € remisé de 10 %, soit 3,00 €
		$this->assertEquals([1230, 1230, 1000, 300], $rounded);

	}

	/**
	 * `SellingMarketCalculation.getMoney()` rend les colonnes de `MarketUi::getSummary()` : les billets de 5, 10, 20
	 * et 50 € qui dépassent le total, puis les multiples de 5, 10 et 20 € qui le suivent, posés ici à la main.
	 */
	public function testMoneyIsTheOnlineOne(): void {

		$money = MarketCalculationLib::evaluateByNode('
			const totals = JSON.parse(readFileSync(0, "utf8"));
			emit(totals.map(total => SellingMarketCalculation.getMoney(total)));
		', json_encode([0, 715, 500, 5000, 12340]));

		$columns = fn(array $given, int $total): array => array_map(fn(int $value): array => ['given' => $value, 'change' => $value - $total], $given);

		$this->assertEquals($columns([500, 1000, 2000, 5000], 0), $money[0], '0 €');
		$this->assertEquals($columns([1000, 2000, 5000], 715), $money[1], '7,15 €');
		$this->assertEquals($columns([1000, 2000, 5000], 500), $money[2], '5 € tout rond');
		$this->assertEquals($columns([5500, 6000], 5000), $money[3], '50 € tout rond');
		$this->assertEquals($columns([12500, 13000, 14000], 12340), $money[4], '123,40 €');

	}

}
?>
