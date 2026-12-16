<?php
namespace selling;

/**
 * Le bloc « Produits les plus vendus » de l'accueil, par produit et par espèce.
 *
 * Le palmarès se range par produit, et par espèce quand son menu le demande, rangé alors comme
 * l'analyse des ventes par espèce : même première espèce, même montant, qui additionne toutes ses
 * unités. L'année et le mois se rangent chacun sur leurs propres montants, et ce qui passe
 * `DashboardLib::MAX_TOP` se compte dans les « autres ».
 *
 * Le décor, sur YEAR et en montants hors taxes, est choisi pour que l'année et le mois ne rendent pas
 * le même ordre, et pour que la vue par espèce ne recopie pas la vue par produit : B mène les produits
 * du mois, A, qui vend en deux unités, mène ses espèces.
 *
 *   mars   C botte 27 €
 *   juin   A kilo 20 €, A pièce 15 €, B kilo 24 €, C botte 18 €, D kilo 10 €, E kilo 8 €
 *
 *   année, par produit   C botte 45, B 24, A kilo 20, A pièce 15, D 10 · un autre (E)
 *   mois, par produit    B 24, A kilo 20, C botte 18, A pièce 15, D 10 · un autre (E)
 *   année, par espèce    C 45, A 35, B 24, D 10, E 8
 *   mois, par espèce     A 35, B 24, C 18, D 10, E 8
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=DashboardTop
 */
class DashboardTopTest extends \catalog\CatalogFixtureTest {

	/** Antérieure à toute vente réelle de la structure : seules les ventes du test s'y trouvent. */
	const YEAR = 2012;

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	private function createPlant(string $name): \plant\Plant {

		// `build()` vérifierait le nom, la famille et la couleur qu'un formulaire poste : l'espèce n'est ici
		// qu'un regroupement de produits, et aucune de ces valeurs n'entre dans ce que le test mesure.
		$ePlant = new \plant\Plant([
			'structure' => $this->eStructure,
			'name' => $name.' '.uniqid(),
			'reference' => new \plant\Plant(),
			'cycle' => \plant\Plant::ANNUAL,
			'family' => new \reference\PlantFamily(),
			'color' => '#373737',
		]);

		\plant\PlantLib::create($ePlant);

		return \plant\PlantLib::getById($ePlant['id']);

	}

	/**
	 * Une vente livrée le jour donné, une ligne par entrée `[produit, quantité, prix unitaire]`, par le
	 * chemin de l'écran : le palmarès ne compte que les lignes livrées.
	 */
	private function sell(string $date, array $lines): void {

		// `build()` vérifierait le client et la date qu'un formulaire de vente poste ; la vente ne fait que
		// porter ses articles, construits eux par `buildFromInput()`, et c'est leur somme que le test lit.
		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::SALE,
			'customer' => $this->getCustomerOther(),
			'type' => Customer::PRIVATE,
			'taxes' => Sale::EXCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => Sale::NORMAL,
			'preparationStatus' => Sale::DRAFT,
			'deliveredAt' => $date,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		SaleLib::create($eSale);

		$eSale = SaleLib::getById($eSale['id']);

		$input = [];

		foreach($lines as $position => [$eProduct, $number, $unitPrice]) {

			$line = ['product' => $eProduct['id'], 'nature' => Item::GOOD, 'organic' => \product\Product::NO, 'qualities' => [], 'name' => '', 'packaging' => '', 'locked' => Item::PRICE, 'unit' => '', 'unitPrice' => $unitPrice, 'unitPriceDiscount' => '', 'number' => $number, 'price' => '', 'vatRate' => \product\ProductSetting::getVatRate($this->eStructure, $this->getVat())];

			foreach($line as $property => $value) {
				$input[$property][$position] = $value;
			}

		}

		$fw = new \FailWatch();

		$cItem = ItemLib::buildFromInput($eSale, $input, TRUE);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ItemLib::createCollection($eSale, $cItem);

		SaleLib::updatePreparationStatus(SaleLib::getById($eSale['id']), Sale::DELIVERED);

	}

	/**
	 * Le décor de l'en-tête, vu au 20 juin de YEAR.
	 *
	 * @return array{plants: \plant\Plant[], products: \product\Product[]} indexés par leur lettre
	 */
	private function createSales(): array {

		$plants = [];

		foreach(['A', 'B', 'C', 'D', 'E'] as $letter) {
			$plants[$letter] = $this->createPlant('Ai palmarès '.$letter);
		}

		$products = [
			'A kilo' => $this->createProduct('Ai palmarès A kilo '.uniqid(), ['plant' => $plants['A'], 'unit' => $this->getUnitKg()]),
			'A pièce' => $this->createProduct('Ai palmarès A pièce '.uniqid(), ['plant' => $plants['A'], 'unit' => $this->getUnitPiece()]),
			'B kilo' => $this->createProduct('Ai palmarès B kilo '.uniqid(), ['plant' => $plants['B'], 'unit' => $this->getUnitKg()]),
			'C botte' => $this->createProduct('Ai palmarès C botte '.uniqid(), ['plant' => $plants['C'], 'unit' => $this->getUnitBunch()]),
			'D kilo' => $this->createProduct('Ai palmarès D kilo '.uniqid(), ['plant' => $plants['D'], 'unit' => $this->getUnitKg()]),
			'E kilo' => $this->createProduct('Ai palmarès E kilo '.uniqid(), ['plant' => $plants['E'], 'unit' => $this->getUnitKg()]),
		];

		$this->sell(self::YEAR.'-03-10', [
			[$products['C botte'], 30, 0.9],
		]);

		$this->sell(self::YEAR.'-06-15', [
			[$products['A kilo'], 10, 2.0],
			[$products['A pièce'], 30, 0.5],
			[$products['B kilo'], 4, 6.0],
			[$products['C botte'], 20, 0.9],
			[$products['D kilo'], 5, 2.0],
			[$products['E kilo'], 2, 4.0],
		]);

		$this->setClock(self::YEAR.'-06-20 10:00:00');

		return ['plants' => $plants, 'products' => $products];

	}

	/** Les lettres et les montants d'une période du palmarès, dans l'ordre où le bloc les range. */
	private function read(array $period, array $elements, string $key): array {

		$letters = [];

		foreach($period['products'] as $line) {

			$letter = array_search($line[$key]['id'], array_map(fn($e) => $e['id'], $elements), TRUE);

			$letters[] = [$letter === FALSE ? '?' : $letter, round($line['turnover'], 2)];

		}

		return [$letters, $period['others']];

	}

	public function testTheTopGroupsByProduct(): void {

		['products' => $products] = $this->createSales();

		$top = DashboardLib::load('selling-top', $this->eStructure);

		$this->assertEquals(SellingSetting::DASHBOARD_TOP_PRODUCT, $top['view'], 'la vue par produit par défaut');
		$this->assertEquals([self::YEAR, 6], [$top['year'], $top['month']], 'l\'année et le mois sont ceux de l\'horloge');

		$this->assertEquals([[['C botte', 45.0], ['B kilo', 24.0], ['A kilo', 20.0], ['A pièce', 15.0], ['D kilo', 10.0]], 1], $this->read($top['periods']['year'], $products, 'product'), 'l\'année se range sur ses montants, mars compris, et E passe dans les autres');
		$this->assertEquals([[['B kilo', 24.0], ['A kilo', 20.0], ['C botte', 18.0], ['A pièce', 15.0], ['D kilo', 10.0]], 1], $this->read($top['periods']['month'], $products, 'product'), 'le mois se range sur les siens, sans mars');

		$this->assertEquals([NULL], array_unique(array_column($top['periods']['year']['products'], 'plant')), 'la vue par produit ne porte que des produits');

	}

	public function testTheTopGroupsByPlant(): void {

		['plants' => $plants] = $this->createSales();

		$top = DashboardLib::load('selling-top', $this->eStructure, SellingSetting::DASHBOARD_TOP_PLANT);

		$this->assertEquals(SellingSetting::DASHBOARD_TOP_PLANT, $top['view'], 'la vue par espèce sur demande');

		$this->assertEquals([[['C', 45.0], ['A', 35.0], ['B', 24.0], ['D', 10.0], ['E', 8.0]], 0], $this->read($top['periods']['year'], $plants, 'plant'), 'une espèce additionne ses unités sur l\'année');
		$this->assertEquals([[['A', 35.0], ['B', 24.0], ['C', 18.0], ['D', 10.0], ['E', 8.0]], 0], $this->read($top['periods']['month'], $plants, 'plant'), 'et sur le mois, où A passe devant B, qui mène les produits');

		$this->assertEquals([NULL], array_unique(array_column($top['periods']['year']['products'], 'product')), 'la vue par espèce ne porte que des espèces');

		$ePlantFirst = AnalyzeLib::getPlants($this->eStructure, self::YEAR)->first();

		$this->assertEquals([$plants['C']['id'], 45.0], [$ePlantFirst['id'], round($ePlantFirst['turnover'], 2)], 'la première espèce et son montant sont ceux de l\'analyse par espèce');

	}

}
