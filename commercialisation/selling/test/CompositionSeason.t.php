<?php
namespace selling;

/**
 * L'année d'un panier (chantier panier, lot B2) : les années proposées, et la synthèse des
 * livraisons, sur des ventes créées par le test.
 *
 * Toutes les écritures vivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=selling file=CompositionSeason
 */
class CompositionSeasonTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	private function createBasket(string $profile = \product\Product::COMPOSITION): \product\Product {

		return $this->createProduct('zz Panier', [
			'profile' => $profile,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'privatePrice' => 12.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

	}

	/** La composition du jour : `$kilos` kilos d'un légume du décor, vendus 3 € le kilo. */
	private function createComposition(\product\Product $eProductBasket, \product\Product $eProductVegetable, string $deliveredAt, float $kilos): Sale {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::COMPOSITION,
			'compositionOf' => $eProductBasket,
			'customer' => new Customer(),
			'type' => Sale::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => FALSE,
			'deliveredAt' => $deliveredAt,
		]);

		SaleLib::create($eSale);

		$this->createItem($eSale, $eProductVegetable, $kilos, 3.0, $this->getUnitKg());

		return SaleLib::getById($eSale['id']);

	}

	/** Une vente de `$number` paniers ce jour-là, rattachée à la composition donnée. */
	private function createBasketSale(\product\Product $eProductBasket, string $deliveredAt, float $number, Sale $eSaleComposition = new Sale(), string $status = Sale::DELIVERED, Customer $eCustomer = new Customer()): Sale {

		$eSale = $this->createSale($eCustomer, [
			'deliveredAt' => $deliveredAt,
			'preparationStatus' => Sale::CONFIRMED,
		]);

		$cItem = $this->createItem($eSale, $eProductBasket, $number, 12.0);

		// La livraison et la composition du jour se posent en direct : le test veut une vente livrée
		// dans le passé, ce que le passage par SaleLib refuse à une date passée, et la composition
		// que le formulaire de vente rattacherait à la ligne
		Item::model()
			->whereId('IN', $cItem->getIds())
			->update([
				'composition' => $eSaleComposition->empty() ? NULL : $eSaleComposition,
				'status' => $status
			]);

		Sale::model()->update($eSale, ['preparationStatus' => $status]);

		return $eSale;

	}

	/** Le chiffre d'affaires de la ligne de panier, sans ses ingrédients, qui le répartissent. */
	private function getTurnover(Sale $eSale, string $field = 'netPriceExcludingVat'): float {

		return Item::model()
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->getValue(new \Sql('SUM('.$field.')', 'float'));

	}

	/**
	 * La synthèse ne compte que les livraisons de l'année, et compare la valeur de la composition au
	 * prix hors taxes du panier. Une livraison sans composition compte dans les paniers et le chiffre
	 * d'affaires, pas dans la valeur donnée en plus ni le poids.
	 */
	public function testSummary(): void {

		$eProductBasket = $this->createBasket();
		$eProductVegetable = $this->createProduct('zz Carotte');
		$year = \Clock::year() - 1;

		$eSaleComposition = $this->createComposition($eProductBasket, $eProductVegetable, $year.'-03-10', 2.0);

		$eSaleMarch = $this->createBasketSale($eProductBasket, $year.'-03-10', 2, $eSaleComposition);
		$eSaleJune = $this->createBasketSale($eProductBasket, $year.'-06-10', 3);
		$this->createBasketSale($eProductBasket, $year.'-06-17', 4, status: Sale::CONFIRMED);
		$this->createBasketSale($eProductBasket, ($year - 1).'-06-10', 5, $eSaleComposition);

		$summary = CompositionSeasonLib::getSummary($eProductBasket, $year);

		$this->assertEquals(2, $summary['deliveries'], 'deux livraisons, ni la confirmée ni celle de l\'année d\'avant');
		$this->assertEquals(5.0, $summary['baskets']);
		$this->assertEquals(round($this->getTurnover($eSaleMarch) + $this->getTurnover($eSaleJune), 2), round($summary['turnover'], 2));

		// La valeur donnée en plus se lit dans les taxes de la valeur moyenne, toutes taxes comprises ici (relecture du 2026-12-06)
		$extra = round($eSaleComposition['priceIncludingVat'] - $this->getTurnover($eSaleMarch, 'netPriceIncludingVat') / 2, 2);

		$this->assertEquals($extra, $summary['cItemDelivery'][$year.'-03-10']['extra'], 'valeur donnée en plus par panier');
		$this->assertEquals(NULL, $summary['cItemDelivery'][$year.'-06-10']['extra'], 'rien sans composition');
		$this->assertEquals(max(0.0, $extra), $summary['extraAverage'], 'la moyenne ne compte que ce qui a été donné en plus, comme le cumul');
		$this->assertEquals(max(0.0, $extra), $summary['extraTotal'], 'la tuile finit au chiffre du cumul');
		// Le panier a un prix aux particuliers : la valeur et le prix d'un panier se lisent toutes taxes comprises (retour du 2026-12-06)
		$this->assertEquals(Sale::INCLUDING, $summary['taxes'], 'les taxes du prix du panier');
		$this->assertEquals($eSaleComposition['priceIncludingVat'], $summary['compositionAverage'], 'la valeur d\'une composition toutes taxes comprises');
		$this->assertEquals(round($this->getTurnover($eSaleMarch, 'netPriceIncludingVat') / 2, 2), round($summary['basketPriceAverage'], 2), 'le prix d\'un panier, sur les seules livraisons composées comme la valeur donnée en plus');

		$figures = new CompositionSeasonUi()->getSummary($eProductBasket, $year, $summary);
		$this->assertTrue(str_contains($figures, \util\TextUi::money($eSaleComposition['priceIncludingVat'], precision: 2).' '.SaleUi::getTaxes(Sale::INCLUDING)), 'la tuile de la valeur moyenne, suivie de TTC');
		$this->assertTrue(str_contains($figures, \util\TextUi::money($this->getTurnover($eSaleMarch, 'netPriceIncludingVat') / 2, precision: 2).' '.SaleUi::getTaxes(Sale::INCLUDING)), 'face au prix d\'un panier vendu');
		$this->assertFalse(str_contains($figures, 'hors taxes, en moyenne'), 'plus de ligne qui commente la valeur moyenne');

		// L'anneau des espèces suit leurs colonnes, sous le socle de ChartUi::buildPie() (retour du 2026-12-06)
		$this->assertTrue(str_contains($figures, '<div class="hide-lg-down"><div class="analyze-pie">'), 'l\'anneau des espèces');
		$this->assertTrue(str_contains($figures, encode('UtilChart.createPie(this, [100]')), 'une seule espèce fait tout l\'anneau');

		// Un panier vendu aux seuls professionnels, prix saisi hors taxes, se lit hors taxes, et sans TVA ni l'un ni l'autre
		$eProductPro = new \product\Product(['structure' => $this->eStructure, 'vat' => $eProductBasket['vat'], 'privatePrice' => NULL]);
		$proPriceInput = $this->eStructure->conf(\product\Configuration::class)['proPriceInput'];
		$this->eStructure->conf(\product\Configuration::class)['proPriceInput'] = \product\Configuration::EXCLUDING;
		$this->assertEquals(Sale::EXCLUDING, CompositionSeasonLib::getTaxes($eProductPro), 'un prix aux professionnels saisi hors taxes');
		$this->eStructure->conf(\product\Configuration::class)['proPriceInput'] = \product\Configuration::INCLUDING;
		$this->assertEquals(Sale::INCLUDING, CompositionSeasonLib::getTaxes($eProductPro), 'un prix aux professionnels saisi toutes taxes comprises');
		$this->eStructure->conf(\product\Configuration::class)['proPriceInput'] = $proPriceInput;
		$hasVat = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = FALSE;
		$this->assertEquals(NULL, CompositionSeasonLib::getTaxes($eProductBasket), 'une structure sans TVA');
		$this->eStructure->conf()['hasVat'] = $hasVat;

		$this->assertEquals(2.0, $summary['kilos'], 'deux kilos au kilo');
		$this->assertFalse($summary['kilosEstimated']);
		$this->assertEquals(1, $summary['products']);

		$weekMarch = (int)date('W', strtotime($year.'-03-10'));
		$weekJune = (int)date('W', strtotime($year.'-06-10'));

		$this->assertEquals(2, $summary['grid']['total'], 'deux semaines livrées');
		$this->assertTrue($summary['grid']['weeks'][$weekJune], 'une semaine livrée sans composition reste livrée');
		$this->assertTrue($summary['grid']['products'][$eProductVegetable['id']]['weeks'][$weekMarch]);
		$this->assertFalse($summary['grid']['products'][$eProductVegetable['id']]['weeks'][$weekJune]);
		$this->assertTrue($summary['grid']['products'][$eProductVegetable['id']]['months'][3]);
		$this->assertEquals(1, $summary['grid']['products'][$eProductVegetable['id']]['total']);
		$this->assertEquals(count(array_filter($summary['grid']['products'], fn(array $product) => $product['product']['plant']->notEmpty())), array_sum(array_column($summary['grid']['plants'], 'products')), 'chaque espèce compte ses produits');

		$this->assertEquals(2.0, $summary['weeks'][$weekMarch]['number']);
		$this->assertEquals(max(0.0, $extra), $summary['weeks'][$weekMarch]['extraCumulative'], 'le cumul ne compte que ce qui a été donné en plus');
		$this->assertEquals(NULL, $summary['weeks'][$weekJune]['kilos'], 'pas de poids sans composition');
		$this->assertEquals(1, $summary['months'][1], 'janvier commence à la première semaine');

		$this->assertEquals(0, CompositionSeasonLib::getSummary($eProductBasket, $year + 1)['deliveries'], 'une année sans livraison');

	}

	/** L'onglet Paniers ouvre aussi une année où un panier n'a que des compositions, sans vente livrée (retour du 2026-12-06). */
	public function testYearsWithCompositions(): void {

		$eProductBasket = $this->createBasket();
		$eProductVegetable = $this->createProduct('zz Carotte');
		$year = \Clock::year() + 3;

		$this->createComposition($eProductBasket, $eProductVegetable, $year.'-04-07', 2.0);

		$this->assertEquals([$year, 2020, 2019], CompositionSeasonLib::getYears($this->eStructure, [2020, 2019]), 'l\'année composée entre en tête');
		$this->assertEquals([$year], CompositionSeasonLib::getYears($this->eStructure, [$year]), 'une année des deux côtés ne compte qu\'une fois');

	}

	/**
	 * Une année composée sans vente livrée se lit sur ses compositions : leurs produits, leur poids et
	 * leur valeur, sans paniers ni chiffre d'affaires (retour du 2026-12-05). Une vente encore confirmée
	 * ne compte pas pour une livraison.
	 */
	public function testSummaryFromCompositions(): void {

		$eProductBasket = $this->createBasket();
		$eProductVegetable = $this->createProduct('zz Carotte');
		$year = \Clock::year() - 3;

		$eSaleComposition = $this->createComposition($eProductBasket, $eProductVegetable, $year.'-04-07', 2.0);
		$this->createBasketSale($eProductBasket, $year.'-04-07', 4, $eSaleComposition, status: Sale::CONFIRMED);

		$summary = CompositionSeasonLib::getSummary($eProductBasket, $year);
		$week = (int)date('W', strtotime($year.'-04-07'));

		$this->assertFalse($summary['delivered'], 'aucune vente livrée');
		$this->assertEquals(1, $summary['deliveries'], 'la composition tient lieu de livraison');
		$this->assertEquals(0.0, $summary['baskets'], 'aucun panier');
		$this->assertEquals(0.0, $summary['turnover'], 'aucun chiffre d\'affaires');
		$this->assertEquals(NULL, $summary['extraTotal'], 'aucune valeur donnée en plus');
		$this->assertEquals(NULL, $summary['basketPriceAverage'], 'aucun prix de panier vendu');

		$figures = new CompositionSeasonUi()->getSummary($eProductBasket, $year, $summary);
		$this->assertTrue(str_contains($figures, \util\TextUi::money($eSaleComposition['priceExcludingVat'], precision: 2)), 'la valeur moyenne d\'une composition, sans vente livrée');
		$this->assertFalse(str_contains($figures, 'pour un panier vendu'), 'sans prix de panier vendu');
		$this->assertEquals(2.0, $summary['kilos'], 'le poids de la composition');
		$this->assertEquals(1, $summary['products']);
		$this->assertTrue($summary['grid']['products'][$eProductVegetable['id']]['weeks'][$week], 'la grille porte le produit');
		$this->assertEquals(round($eSaleComposition['priceExcludingVat'], 2), array_sum(array_column($summary['plants'], 'value')), 'la valeur d\'une composition compte pour un panier');

		// Dès qu'un bloc a quelque chose à montrer, aucun message ne dit ce qui manque (retour du 2026-12-05)
		$this->assertFalse(str_contains(new CompositionSeasonUi()->getSummary($eProductBasket, $year, $summary), 'util-block-empty'), 'aucun message sur une année composée sans livraison');

		$this->createBasketSale($eProductBasket, $year.'-04-14', 1, $eSaleComposition);

		$this->assertTrue(CompositionSeasonLib::getSummary($eProductBasket, $year)['delivered'], 'une vente livrée ramène la lecture des livraisons');

	}

	/**
	 * Le cumul de la valeur donnée en plus ne compte que ce qui a été donné en plus : une livraison vendue plus cher
	 * que sa composition n'en retire rien, et la courbe ne fait que monter (retour du 2026-12-05).
	 */
	public function testExtraCumulativeRises(): void {

		$eProductBasket = $this->createBasket();
		$eProductVegetable = $this->createProduct('zz Carotte');
		$year = \Clock::year() - 1;

		// Un panier à 12 € : 5 kg à 3 € donnent 3 € en plus, 2 kg à 3 € en donnent 6 de moins
		$deliveries = [$year.'-03-10' => 5.0, $year.'-04-14' => 2.0, $year.'-05-12' => 5.0];

		foreach($deliveries as $date => $kilos) {
			$eSaleComposition = $this->createComposition($eProductBasket, $eProductVegetable, $date, $kilos);
			$this->createBasketSale($eProductBasket, $date, 1, $eSaleComposition);
		}

		$summary = CompositionSeasonLib::getSummary($eProductBasket, $year);
		$cItemDelivery = $summary['cItemDelivery'];

		// La livraison vendue plus cher compte pour zéro, et la synthèse le dit sous le chiffre (glaçon du 2026-12-06)
		$this->assertEquals(1, $summary['extraNone'], 'une livraison n\'a rien donné en plus');
		$this->assertTrue(str_contains(new CompositionSeasonUi()->getSummary($eProductBasket, $year, $summary), '1 livraison n\'a rien donné en plus'), 'la synthèse le dit');

		$extraMarch = $cItemDelivery[$year.'-03-10']['extra'];
		$extraMay = $cItemDelivery[$year.'-05-12']['extra'];

		$this->assertTrue($extraMarch > 0.0 and $cItemDelivery[$year.'-04-14']['extra'] < 0.0, 'une livraison donne en plus, l\'autre en moins');
		$this->assertEquals($extraMarch, $cItemDelivery[$year.'-03-10']['extraCumulative']);
		$this->assertEquals($extraMarch, $cItemDelivery[$year.'-04-14']['extraCumulative'], 'la livraison vendue plus cher ne retire rien');
		$this->assertEquals(round($extraMarch + $extraMay, 2), $cItemDelivery[$year.'-05-12']['extraCumulative']);

	}

	/**
	 * Deux compositions livrées le même jour font une livraison, celle de la composition qui porte le
	 * plus de paniers, et un colis compte pour les paniers qu'il porte.
	 */
	public function testSameDay(): void {

		$eProductBasket = $this->createBasket();
		$eProductVegetable = $this->createProduct('zz Carotte');
		$year = \Clock::year() - 1;

		$eSaleCompositionOld = $this->createComposition($eProductBasket, $eProductVegetable, $year.'-03-03', 1.0);
		$eSaleCompositionNew = $this->createComposition($eProductBasket, $eProductVegetable, $year.'-03-10', 2.0);

		$this->createBasketSale($eProductBasket, $year.'-03-10', 1, $eSaleCompositionOld);
		$eSaleNew = $this->createBasketSale($eProductBasket, $year.'-03-10', 1, $eSaleCompositionNew);

		// Un colis de deux paniers, que le formulaire de vente poserait sur une ligne au colis
		Item::model()
			->whereSale($eSaleNew)
			->whereIngredientOf(NULL)
			->update(['packaging' => 2]);

		$summary = CompositionSeasonLib::getSummary($eProductBasket, $year);

		$this->assertEquals(1, $summary['deliveries'], 'une seule livraison');
		$this->assertEquals(3.0, $summary['baskets'], 'le colis compte deux paniers');
		$this->assertTrue($summary['cItemDelivery'][$year.'-03-10']['composition']->is($eSaleCompositionNew), 'la composition qui porte le plus de paniers');
		$this->assertEquals(2.0, $summary['kilos']);

	}

	/**
	 * Une espèce propre à la structure, sans modèle du référentiel. Elle s'écrit dans la transaction du
	 * test, que tearDown() annule.
	 */
	private function createPlant(string $name): \plant\Plant {

		$ePlant = new \plant\Plant([
			'structure' => $this->eStructure,
			'name' => $name,
			'reference' => new \reference\Plant(),
			'cycle' => \plant\Plant::ANNUAL,
			'family' => new \reference\PlantFamily(),
			'color' => '#373737',
		]);

		\plant\PlantLib::create($ePlant);

		return $ePlant;

	}

	/**
	 * La valeur de l'année, espèce par espèce, de la plus forte à la plus faible : chaque livraison
	 * compte pour ses paniers, et un produit sans espèce se range à part, en dernier. Un panier et un
	 * produit composé se lisent de la même façon.
	 */
	public function testPlants(): void {

		$ePlantLeaf = $this->createPlant('zz Laitue des paniers');
		$ePlantRoot = $this->createPlant('zz Carotte des paniers');
		$ePlantFruit = $this->createPlant('zz Courgette des paniers');
		$ePlantFlower = $this->createPlant('zz Fleur des paniers');

		$year = \Clock::year() - 1;

		foreach(\product\Product::COMPOSED as $profile) {

			$eProductBasket = $this->createBasket($profile);

			$eProductLeaf = $this->createProduct('zz Laitue', ['plant' => $ePlantLeaf]);
			$eProductRoot = $this->createProduct('zz Carotte', ['plant' => $ePlantRoot]);
			$eProductFruit = $this->createProduct('zz Courgette', ['plant' => $ePlantFruit]);
			$eProductFlower = $this->createProduct('zz Fleur', ['plant' => $ePlantFlower]);
			$eProductWithoutPlant = $this->createProduct('zz Miel', ['plant' => NULL]);

			// Mars : chaque espèce et le produit sans espèce, 3 € le kilo
			$eSaleMarch = $this->createComposition($eProductBasket, $eProductLeaf, $year.'-03-10', 1.0);

			foreach([[$eProductRoot, 2.0], [$eProductFruit, 1.0], [$eProductFlower, 1.0], [$eProductWithoutPlant, 1.0]] as [$eProduct, $kilos]) {
				$this->createItem($eSaleMarch, $eProduct, $kilos, 3.0, $this->getUnitKg());
			}

			$eSaleMarch = SaleLib::getById($eSaleMarch['id']);

			// Juin : la laitue seule
			$eSaleJune = $this->createComposition($eProductBasket, $eProductLeaf, $year.'-06-10', 2.0);

			$this->createBasketSale($eProductBasket, $year.'-03-10', 2, $eSaleMarch);
			$this->createBasketSale($eProductBasket, $year.'-06-10', 1, $eSaleJune);
			$this->createBasketSale($eProductBasket, $year.'-06-17', 1);

			$summary = CompositionSeasonLib::getSummary($eProductBasket, $year);

			$this->assertEquals([12.0, 12.0, 6.0, 6.0, 6.0], array_column($summary['plants'], 'value'), $profile.' : chaque livraison compte pour ses paniers, espèce par espèce');
			$this->assertEquals([$ePlantLeaf['id'], $ePlantRoot['id'], $ePlantFruit['id'], $ePlantFlower['id'], NULL], array_map(fn(array $plant) => $plant['plant']->empty() ? NULL : $plant['plant']['id'], $summary['plants']), $profile.' : de la plus forte valeur à la plus faible, le produit sans espèce à part');

		}

	}

	/**
	 * Les rangs de la grille de l'année, dans l'ordre alphabétique en français (retour du 2026-12-06) : un accent se
	 * range avec sa lettre, un produit sans espèce se range à son nom parmi les espèces, avant l'espèce du même nom,
	 * et les produits d'une espèce se suivent sous elle, par leur nom.
	 */
	public function testGridOrder(): void {

		$ePlantSpinach = $this->createPlant('zz Épinard des paniers');
		$ePlantTomato = $this->createPlant('zz Tomate des paniers');

		$year = \Clock::year() - 1;

		$eProductBasket = $this->createBasket(\product\Product::BASKET);

		$eProductTomato = $this->createProduct('zz Tomate ronde', ['plant' => $ePlantTomato]);
		$eProductSpinachLeaf = $this->createProduct('zz Épinard feuille', ['plant' => $ePlantSpinach]);
		$eProductSpinachBranch = $this->createProduct('zz Épinard branche', ['plant' => $ePlantSpinach]);
		$eProductCarrot = $this->createProduct('zz Carotte', ['plant' => NULL]);
		$eProductTomatoWithoutPlant = $this->createProduct('zz Tomate des paniers', ['plant' => NULL]);

		$eSale = $this->createComposition($eProductBasket, $eProductTomato, $year.'-03-10', 1.0);

		foreach([$eProductSpinachLeaf, $eProductCarrot, $eProductTomatoWithoutPlant, $eProductSpinachBranch] as $eProduct) {
			$this->createItem($eSale, $eProduct, 1.0, 3.0, $this->getUnitKg());
		}

		$this->createBasketSale($eProductBasket, $year.'-03-10', 1, SaleLib::getById($eSale['id']));

		$summary = CompositionSeasonLib::getSummary($eProductBasket, $year);

		$this->assertEquals(
			[$eProductCarrot['id'], $eProductSpinachBranch['id'], $eProductSpinachLeaf['id'], $eProductTomatoWithoutPlant['id'], $eProductTomato['id']],
			array_values(array_map(fn(array $product) => $product['product']['id'], $summary['grid']['products'])),
			'Carotte, sans espèce, à son rang, puis Épinard et ses deux produits par leur nom, puis Tomate sans espèce avant l\'espèce Tomate'
		);

		// Un produit sans espèce le dit, pour que celui rangé devant l'espèce du même nom ne se lise pas comme un groupe (retour du 2026-12-06)
		$this->assertEquals(4, substr_count(new CompositionSeasonUi()->getSummary($eProductBasket, $year, $summary), 'sans espèce'), 'Carotte et Tomate se disent sans espèce, dans la grille des semaines et dans celle des mois');

		// Le nom se coupe sur sa ligne, l'unité reste entière à sa suite (retour du 2026-12-06)
		$this->assertTrue(str_contains(new CompositionSeasonUi()->getSummary($eProductBasket, $year, $summary), '</a></span><span class="util-annotation composition-season-grid-unit">'), 'l\'unité hors du nom qui se coupe');

	}

	/**
	 * La synthèse de tous les paniers (retour du 2026-12-05) : deux paniers livrés le même jour font une seule
	 * livraison, un client compte une fois, et un panier seulement composé une année de ventes n'y compte pas.
	 * Une année sans vente livrée compte les compositions de tous les paniers.
	 */
	public function testSummaryByBaskets(): void {

		$eProductBig = $this->createBasket(\product\Product::BASKET);
		$eProductSmall = $this->createBasket(\product\Product::BASKET);
		$eProductIdle = $this->createBasket(\product\Product::BASKET);
		$eProductCarrot = $this->createProduct('zz Carotte');
		$eProductLeek = $this->createProduct('zz Poireau');
		$year = \Clock::year() - 1;

		$eSaleBig = $this->createComposition($eProductBig, $eProductCarrot, $year.'-03-10', 2.0);
		$eSaleSmall = $this->createComposition($eProductSmall, $eProductLeek, $year.'-03-10', 1.0);
		$this->createComposition($eProductIdle, $eProductLeek, $year.'-05-05', 1.0);

		$eSaleMarchBig = $this->createBasketSale($eProductBig, $year.'-03-10', 2, $eSaleBig);
		$eSaleMarchSmall = $this->createBasketSale($eProductSmall, $year.'-03-10', 3, $eSaleSmall);
		$eSaleJuneSmall = $this->createBasketSale($eProductSmall, $year.'-06-10', 1, $eSaleSmall, eCustomer: $this->getCustomerOther());

		$cProduct = new \Collection([
			$eProductBig['id'] => $eProductBig,
			$eProductSmall['id'] => $eProductSmall,
			$eProductIdle['id'] => $eProductIdle
		]);

		$summary = CompositionSeasonLib::getSummaryByBaskets($this->eStructure, $cProduct, $year);

		$this->assertTrue($summary['delivered']);
		$this->assertEquals(2, $summary['deliveries'], 'deux paniers livrés le même jour font une livraison');
		$this->assertEquals(6.0, $summary['baskets']);
		$this->assertEquals(round($this->getTurnover($eSaleMarchBig) + $this->getTurnover($eSaleMarchSmall) + $this->getTurnover($eSaleJuneSmall), 2), round($summary['turnover'], 2));
		$this->assertEquals(2, $summary['customers'], 'un client des deux paniers compte une fois');
		$this->assertEquals(2, $summary['products'], 'le panier seulement composé ne compte pas');
		$this->assertEquals(2.0, $summary['months'][$eProductBig['id']][3]);
		$this->assertEquals(1.0, $summary['months'][$eProductSmall['id']][6]);
		$this->assertEquals(0.0, array_sum($summary['months'][$eProductIdle['id']]), 'le panier seulement composé n\'a rien vendu');
		$this->assertEquals(round($eSaleBig['priceExcludingVat'] * 2 + $eSaleSmall['priceExcludingVat'] * 4, 2), round(array_sum(array_column($summary['plants'], 'value')), 2), 'les espèces des paniers vendus, chaque panier compté');

		$html = new CompositionSeasonUi()->getSummaryByBaskets($this->eStructure, $cProduct, $year, $summary);

		$this->assertTrue(str_contains($html, encode($eProductIdle['name'])), 'chaque panier a son rang');
		$this->assertFalse(str_contains($html, 'util-block-empty'));

		// Une année sans vente livrée
		$yearComposed = $year - 2;

		$eSaleComposed = $this->createComposition($eProductBig, $eProductCarrot, $yearComposed.'-04-07', 2.0);
		$this->createComposition($eProductBig, $eProductCarrot, $yearComposed.'-04-14', 2.0);
		$this->createComposition($eProductSmall, $eProductLeek, $yearComposed.'-04-07', 1.0);

		$summary = CompositionSeasonLib::getSummaryByBaskets($this->eStructure, $cProduct, $yearComposed);

		$this->assertFalse($summary['delivered']);
		$this->assertEquals(3, $summary['deliveries'], 'chaque composition de chaque panier');
		$this->assertEquals(NULL, $summary['customers']);
		$this->assertEquals(round($eSaleComposed['priceExcludingVat'], 2), round($eProductBig['summary']['compositionAverage'], 2), 'la valeur moyenne d\'une composition');
		$this->assertEquals(2, $summary['products']);

		$this->assertEquals(0, CompositionSeasonLib::getSummaryByBaskets($this->eStructure, $cProduct, $year + 1)['deliveries'], 'une année sans livraison ni composition');

	}

}
?>
