<?php
namespace selling;

/**
 * Le tableau « Par espèce » des meilleures ventes se trie par volume et par prix.
 *
 * Demande du 2026-10-01 (Ben, Jardins Duranty) : l'onglet « Par produit » proposait ces deux tris,
 * l'onglet « Par espèce » ne proposait que l'espèce et les ventes.
 *
 * Une espèce porte une ligne par unité de vente (kilo, pièce, botte), rangées par chiffre
 * d'affaires, et un kilo ne se compare pas à une botte. Le tri porte donc sur la première ligne
 * affichée, celle de l'unité qui vend le plus : `AnalyzeLib::getPlants()` la pose sur l'espèce en
 * `quantity` et `average`.
 *
 * Le décor est choisi pour que les trois tris rendent trois ordres différents, et pour qu'un tri
 * sur la plus grande quantité de l'espèce, au lieu de celle de son unité principale, en rende un
 * quatrième :
 *
 *   espèce A · 10 kg à 2 € et 30 pièces à 0,50 € · unité principale le kilo
 *   espèce B · 4 kg à 6 €
 *   espèce C · 20 bottes à 0,90 €
 *
 *   ventes    A, B, C
 *   volume    C, A, B   (A, C, B si l'on triait sur les 30 pièces)
 *   prix      B, A, C
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=AnalyzePlantSort
 */
class AnalyzePlantSortTest extends \catalog\CatalogFixtureTest {

	/** Antérieure à toute vente réelle de la structure : seules les ventes du test s'y trouvent. */
	const YEAR = 2012;

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	private function createPlant(string $name): \plant\Plant {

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
	 * Une vente livrée dans l'année YEAR, une ligne par entrée `[produit, quantité, prix unitaire]`,
	 * par le chemin de l'écran : les statistiques ne comptent que les lignes livrées.
	 */
	private function sell(array $lines): void {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::SALE,
			'customer' => $this->getCustomerOther(),
			'type' => Customer::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => Sale::NORMAL,
			'preparationStatus' => Sale::DRAFT,
			'deliveredAt' => self::YEAR.'-06-15',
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
	 * Les trois espèces du décor et leurs ventes.
	 *
	 * @return \plant\Plant[] indexées A, B, C
	 */
	private function createSoldPlants(): array {

		$plants = [
			'A' => $this->createPlant('Ai tri A'),
			'B' => $this->createPlant('Ai tri B'),
			'C' => $this->createPlant('Ai tri C'),
		];

		$this->sell([
			[$this->createProduct('Ai tri A kilo '.uniqid(), ['plant' => $plants['A'], 'unit' => $this->getUnitKg()]), 10, 2.0],
			[$this->createProduct('Ai tri A pièce '.uniqid(), ['plant' => $plants['A'], 'unit' => $this->getUnitPiece()]), 30, 0.5],
			[$this->createProduct('Ai tri B kilo '.uniqid(), ['plant' => $plants['B'], 'unit' => $this->getUnitKg()]), 4, 6.0],
			[$this->createProduct('Ai tri C botte '.uniqid(), ['plant' => $plants['C'], 'unit' => $this->getUnitBunch()]), 20, 0.9],
		]);

		return $plants;

	}

	private function getPlants(): \Collection {
		return AnalyzeLib::getStructurePlants($this->eStructure, self::YEAR, NULL, NULL, new \Search());
	}

	/** L'ordre des espèces du décor dans le tableau rendu, en lettres : « CAB ». */
	private function getOrder(array $plants, string $sort, bool $compare = FALSE): string {

		// getBestPlantsTable() est protégée : la sous-classe l'ouvre au test sans changer ce qu'elle rend
		$ui = new class extends AnalyzeUi {

			public function table(\Collection $cPlant, int $year, \Search $search, \Collection $cPlantCompare): string {
				return $this->getBestPlantsTable($cPlant, $year, cPlantCompare: $cPlantCompare, yearCompare: $year - 1, search: $search);
			}

		};

		$cPlant = $this->getPlants();

		$h = $ui->table($cPlant, self::YEAR, new \Search()->sort($sort), $compare ? $this->getPlants() : new \Collection());

		$positions = [];

		foreach($plants as $letter => $ePlant) {

			$position = strpos($h, encode($ePlant['name']));

			$this->assertTrue($position !== FALSE, 'le tableau rend l\'espèce '.$letter);

			$positions[$letter] = $position;

		}

		asort($positions);

		return implode('', array_keys($positions));

	}

	public function testPlantCarriesItsMainUnit(): void {

		$plants = $this->createSoldPlants();

		$cPlant = $this->getPlants();

		$this->assertEquals(3, $cPlant->count(), 'l\'année du test ne porte que les trois espèces du décor');

		$ePlant = $cPlant[$plants['A']['id']];

		$this->assertEquals(2, $ePlant['cItem']->count(), 'l\'espèce A vend en deux unités');
		$this->assertEquals($this->getUnitKg()['id'], $ePlant['cItem']->first()['unit']['id'], 'et le kilo vient en tête, il vend le plus');
		$this->assertEquals(10.0, $ePlant['quantity'], 'le volume de l\'espèce est celui de son unité principale, pas les 30 pièces');
		$this->assertEquals($ePlant['cItem']->first()['average'], $ePlant['average'], 'et son prix aussi');

		$this->assertEquals(4.0, $cPlant[$plants['B']['id']]['quantity'], 'une espèce à une seule unité porte la sienne');
		$this->assertEquals(20.0, $cPlant[$plants['C']['id']]['quantity'], 'quelle que soit cette unité');

	}

	public function testThreeSortsGiveThreeOrders(): void {

		$plants = $this->createSoldPlants();

		$this->assertEquals('ABC', $this->getOrder($plants, 'turnover-'), 'par ventes décroissantes');
		$this->assertEquals('CAB', $this->getOrder($plants, 'quantity-'), 'par volume décroissant');
		$this->assertEquals('BAC', $this->getOrder($plants, 'quantity'), 'par volume croissant');
		$this->assertEquals('BAC', $this->getOrder($plants, 'average-'), 'par prix décroissant');
		$this->assertEquals('CAB', $this->getOrder($plants, 'average'), 'par prix croissant');

	}

	public function testComparisonSortsTheSameWay(): void {

		$plants = $this->createSoldPlants();

		$this->assertEquals('CAB', $this->getOrder($plants, 'quantity-', compare: TRUE), 'par volume décroissant, en comparaison');
		$this->assertEquals('BAC', $this->getOrder($plants, 'average-', compare: TRUE), 'par prix décroissant, en comparaison');

	}

	public function testHeadersOfferTheSorts(): void {

		$this->createSoldPlants();

		$ui = new class extends AnalyzeUi {

			public function table(\Collection $cPlant, int $year, \Collection $cPlantCompare): string {
				return $this->getBestPlantsTable($cPlant, $year, cPlantCompare: $cPlantCompare, yearCompare: $year - 1, search: new \Search()->sort('turnover-'));
			}

		};

		foreach(['le tableau' => new \Collection(), 'la comparaison' => $this->getPlants()] as $case => $cPlantCompare) {

			$h = $ui->table($this->getPlants(), self::YEAR, $cPlantCompare);

			$this->assertEquals(1, substr_count($h, 'sort=quantity-'), $case.' propose le tri par volume, décroissant d\'abord');
			$this->assertEquals(1, substr_count($h, 'sort=average-'), $case.' propose le tri par prix, décroissant d\'abord');

		}

	}

}
?>
