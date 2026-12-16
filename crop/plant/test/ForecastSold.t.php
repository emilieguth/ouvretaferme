<?php
namespace plant;

/**
 * Le réalisé du prévisionnel financier (`ForecastSoldLib::compute()`), calculé sans base : les deux groupes d'espèces, le
 * réalisé mois par mois arrêté au mois en cours, les prix constatés par unité vendue face au prix prévu, les séries
 * du graphique de la saison et les totaux des tuiles. Seules les unités de produit que les ventes nomment se
 * lisent en base.
 *
 * Lancement : dev/test package=plant file=ForecastSold
 */
class ForecastSoldTest extends \Test {

	const MONTHS = ['2026-04', '2026-05', '2026-06', '2026-07'];
	const CURRENT = '2026-06';

	const TOMATO = 1;
	const CARROT = 2;
	const BASIL = 3;
	const RADISH = 4;
	const LEEK = 5;

	const NAMES = [
		self::TOMATO => 'Tomate',
		self::CARROT => 'Carotte',
		self::BASIL => 'Basilic',
		self::RADISH => 'Radis',
		self::LEEK => 'Poireau',
	];

	private function getPlanned(array $planned, float $forecast = 0.0, float $plannedUndated = 0.0): array {

		return [
			'planned' => $planned,
			'plannedUndated' => $plannedUndated,
			'forecast' => $forecast,
		];

	}

	private function getSale(int $plant, string $type, \product\Unit $eUnit, string $month, float $amount, float $volume): array {

		return [
			'plant' => $plant,
			'type' => $type,
			'unit' => $eUnit,
			'month' => $month,
			'amount' => $amount,
			'amountIncludingVat' => round($amount * 1.1, 2),
			'volume' => $volume,
		];

	}

	private function getKg(): \product\Unit {
		return new \product\Unit(['id' => 1, 'fqn' => 'kg']);
	}

	private function getBunch(): \product\Unit {
		return new \product\Unit(['id' => 2, 'fqn' => 'bunch']);
	}

	private function compute(array $plants, array $prices, array $sales): array {
		return ForecastSoldLib::compute(self::MONTHS, self::CURRENT, $plants, $prices, $sales, self::NAMES);
	}

	/**
	 * Une espèce a un objectif dès qu'elle a un objectif de vente ou un plan de culture. Celles qui n'ont que des ventes
	 * sont « sans objectif », celle qui n'a rien n'est nulle part. Le premier groupe est rangé par nom, le second par
	 * réalisé décroissant.
	 */
	public function testGroups(): void {

		$sold = $this->compute([
			self::TOMATO => [Forecast::KG => $this->getPlanned(['2026-05' => 100.0], forecast: 120.0)],
			self::CARROT => [Forecast::KG => $this->getPlanned(['2026-05' => 40.0], forecast: 60.0)],
			self::LEEK => [Forecast::KG => $this->getPlanned(['2026-06' => 30.0])],
			self::BASIL => [Forecast::BUNCH => $this->getPlanned([])],
		], [], [
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', 80.0, 20.0),
			$this->getSale(self::LEEK, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', 7.0, 2.0),
			$this->getSale(self::RADISH, \selling\Sale::PRIVATE, $this->getBunch(), '2026-05', 10.0, 10.0),
			$this->getSale(self::BASIL, \selling\Sale::PRIVATE, $this->getBunch(), '2026-06', 25.0, 10.0),
		]);

		$this->assertEquals([self::CARROT, self::LEEK, self::TOMATO], array_keys($sold['groups'][ForecastSoldLib::GOAL]['plants']), 'un objectif de vente ou un plan de culture, par nom');
		$this->assertEquals([self::BASIL, self::RADISH], array_keys($sold['groups'][ForecastSoldLib::WITHOUT]['plants']), 'les ventes seules, la plus vendue d\'abord');
		$this->assertEquals(['goal', 'without'], array_keys($sold['groups']));

		$this->assertEquals(87.0, $sold['groups'][ForecastSoldLib::GOAL]['sold']);
		$this->assertEquals(35.0, $sold['groups'][ForecastSoldLib::WITHOUT]['sold']);
		$this->assertEquals(122.0, $sold['totals']['sold']);

		$carrot = $sold['groups'][ForecastSoldLib::GOAL]['plants'][self::CARROT];
		$this->assertEquals(60.0, $carrot['forecast']);
		$this->assertEquals(40.0, $carrot['planned']);
		$this->assertEquals(NULL, $carrot['sold'], 'une espèce sans vente n\'a pas de réalisé, la ligne écrit le tiret');

		$leek = $sold['groups'][ForecastSoldLib::GOAL]['plants'][self::LEEK];
		$this->assertEquals(NULL, $leek['forecast'], 'pas d\'objectif de vente');
		$this->assertEquals(30.0, $leek['planned']);

	}

	/**
	 * Le plan de culture à date s'arrête au mois en cours : les mois à venir et la part sans mois n'y sont pas. Une
	 * espèce dont tout le plan est à venir n'en a pas.
	 */
	public function testPlannedToDate(): void {

		$sold = $this->compute([
			self::TOMATO => [Forecast::KG => $this->getPlanned(['2026-05' => 100.0, '2026-06' => 50.0, '2026-07' => 300.0], plannedUndated: 20.0)],
			self::LEEK => [Forecast::KG => $this->getPlanned(['2026-07' => 30.0])],
		], [], []);

		$plants = $sold['groups'][ForecastSoldLib::GOAL]['plants'];

		$this->assertEquals(150.0, $plants[self::TOMATO]['plannedToDate'], 'mai et juin, sans juillet ni la part sans mois');
		$this->assertEquals(470.0, $plants[self::TOMATO]['planned'], 'la saison entière');
		$this->assertEquals(NULL, $plants[self::LEEK]['plannedToDate'], 'tout le plan est à venir');
		$this->assertEquals(30.0, $plants[self::LEEK]['planned']);

	}

	/** Le réalisé cumulé mois après mois, arrêté au mois en cours ; une vente hors des mois compte dans le total. */
	public function testCumulated(): void {

		$sold = $this->compute([
			self::TOMATO => [Forecast::KG => $this->getPlanned(['2026-05' => 100.0], forecast: 120.0)],
		], [], [
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-04', 10.0, 2.0),
			$this->getSale(self::TOMATO, \selling\Sale::PRO, $this->getKg(), '2026-06', 30.0, 10.0),
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-03', 5.0, 1.0),
		]);

		$tomato = $sold['groups'][ForecastSoldLib::GOAL]['plants'][self::TOMATO];

		$this->assertEquals(45.0, $tomato['sold'], 'mars compte dans le réalisé de l\'espèce');
		$this->assertEquals(['2026-04' => 10.0, '2026-05' => 10.0, '2026-06' => 40.0, '2026-07' => NULL], $tomato['soldCumulated'], 'juillet est à venir');

	}

	/**
	 * Un prix par unité vendue et par canal, celle qui rapporte le plus d'abord ; seule l'unité du prévisionnel porte
	 * le prix prévu, et un canal sans prix prévu n'en porte pas.
	 */
	public function testPrices(): void {

		$sold = $this->compute([
			self::TOMATO => [Forecast::KG => $this->getPlanned(['2026-05' => 100.0], forecast: 120.0)],
		], [
			self::TOMATO => ['kg' => [\selling\Sale::PRIVATE => 3.0, \selling\Sale::PRO => NULL]],
		], [
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-04', 20.0, 5.0),
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', 16.0, 5.0),
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getBunch(), '2026-05', 50.0, 25.0),
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, new \product\Unit(), '2026-05', 4.0, 1.0),
			$this->getSale(self::TOMATO, \selling\Sale::PRO, $this->getKg(), '2026-05', 25.0, 10.0),
			$this->getSale(self::TOMATO, \selling\Sale::PRO, $this->getKg(), '2026-06', 0.0, 0.0),
		]);

		$prices = $sold['groups'][ForecastSoldLib::GOAL]['plants'][self::TOMATO]['prices'];

		$this->assertEquals(3, count($prices[\selling\Sale::PRIVATE]), 'trois unités vendues aux particuliers');
		$this->assertEquals('bunch', $prices[\selling\Sale::PRIVATE][0]['unit']['fqn'], 'la botte rapporte le plus');
		$this->assertEquals(2.0, $prices[\selling\Sale::PRIVATE][0]['price']);
		$this->assertEquals(NULL, $prices[\selling\Sale::PRIVATE][0]['forecast'], 'la botte n\'est pas l\'unité du prévisionnel');
		$this->assertEquals(3.6, $prices[\selling\Sale::PRIVATE][1]['price'], 'le prix moyen du kg sur deux mois');
		$this->assertEquals(3.0, $prices[\selling\Sale::PRIVATE][1]['forecast'], 'le kg porte le prix prévu');
		$this->assertTrue($prices[\selling\Sale::PRIVATE][2]['unit']->empty(), 'une vente sans unité garde sa ligne');
		$this->assertEquals(NULL, $prices[\selling\Sale::PRIVATE][2]['forecast']);

		$this->assertEquals(1, count($prices[\selling\Sale::PRO]));
		$this->assertEquals(2.5, $prices[\selling\Sale::PRO][0]['price']);
		$this->assertEquals(NULL, $prices[\selling\Sale::PRO][0]['forecast'], 'pas de prix prévu aux professionnels');

	}

	/**
	 * Les séries de la saison portent les espèces qui ont un objectif de vente ou un plan de culture, pas celles qui
	 * n'ont que des ventes. Elles portent le réalisé et le plan de culture, jamais l'objectif, saisi sans mois.
	 */
	public function testSeason(): void {

		$sold = $this->compute([
			self::TOMATO => [Forecast::KG => $this->getPlanned(['2026-05' => 100.0, '2026-06' => 300.0], forecast: 200.0)],
			self::CARROT => [Forecast::KG => $this->getPlanned([], forecast: 40.0, plannedUndated: 10.0)],
			self::LEEK => [Forecast::KG => $this->getPlanned(['2026-04' => 100.0])],
		], [], [
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', 60.0, 20.0),
			$this->getSale(self::LEEK, \selling\Sale::PRIVATE, $this->getKg(), '2026-04', 50.0, 10.0),
			$this->getSale(self::RADISH, \selling\Sale::PRIVATE, $this->getBunch(), '2026-05', 500.0, 100.0),
		]);

		$monthly = $sold['season']['monthly'];

		$this->assertEquals(['2026-04' => 50.0, '2026-05' => 60.0, '2026-06' => 0.0, '2026-07' => NULL], $monthly['sold'], 'le poireau, qui n\'a qu\'un plan de culture, y est ; le radis, qui n\'a que des ventes, non');
		$this->assertEquals(['2026-04' => 100.0, '2026-05' => 100.0, '2026-06' => 300.0, '2026-07' => 0.0], $monthly['planned']);

		$cumulated = $sold['season']['cumulated'];

		$this->assertEquals(['2026-04' => 50.0, '2026-05' => 110.0, '2026-06' => 110.0, '2026-07' => NULL], $cumulated['sold']);
		$this->assertEquals(['2026-04' => 100.0, '2026-05' => 200.0, '2026-06' => 500.0, '2026-07' => 500.0], $cumulated['planned'], 'le cumul du plan de culture va au bout de la saison');

		$this->assertEquals(['monthly', 'cumulated'], array_keys($sold['season']), 'la saison rend ses deux vues, et rien à côté');
		$this->assertEquals(['sold', 'planned'], array_keys($monthly), 'la vue par mois porte le réalisé et le plan de culture, sans objectif');
		$this->assertEquals(['sold', 'planned'], array_keys($cumulated), 'le cumul aussi');
		$this->assertEquals(240.0, $sold['totals']['forecast'], 'la tuile garde l\'objectif');

	}

	/**
	 * Les saisons voisines s'ajoutent au plan de culture sur les mois de l'axe, pour les seules espèces qui ont un objectif
	 * dans la saison : la queue de la précédente en avril, la tête de la suivante en juillet. Le radis, qui n'a que des
	 * ventes, n'y entre pas. Les lignes et les tuiles restent sur la saison.
	 */
	public function testSeasonNeighbours(): void {

		$plants = [
			self::TOMATO => [Forecast::KG => $this->getPlanned(['2026-05' => 100.0, '2026-06' => 300.0], forecast: 200.0)],
			self::CARROT => [Forecast::KG => $this->getPlanned([], forecast: 40.0)],
		];

		$sales = [
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', 60.0, 20.0),
			$this->getSale(self::RADISH, \selling\Sale::PRIVATE, $this->getBunch(), '2026-05', 500.0, 100.0),
		];

		$neighbours = [
			2025 => [
				self::TOMATO => [Forecast::KG => $this->getPlanned(['2025-12' => 100.0, '2026-04' => 100.0], forecast: 80.0)],
				self::RADISH => [Forecast::KG => $this->getPlanned(['2026-04' => 999.0], forecast: 500.0)],
			],
			2027 => [
				self::TOMATO => [Forecast::KG => $this->getPlanned(['2026-07' => 50.0, '2027-01' => 150.0])],
				self::CARROT => [Forecast::KG => $this->getPlanned([], forecast: 60.0)],
			],
		];

		$alone = $this->compute($plants, [], $sales);
		$sold = ForecastSoldLib::compute(self::MONTHS, self::CURRENT, $plants, [], $sales, self::NAMES, neighbours: $neighbours);

		$monthly = $sold['season']['monthly'];

		$this->assertEquals(['2026-04' => 100.0, '2026-05' => 100.0, '2026-06' => 300.0, '2026-07' => 50.0], $monthly['planned'], 'avril porte la queue de 2025, juillet la tête de 2027, sans le radis ni les mois hors de l\'axe');
		$this->assertEquals(550.0, $sold['season']['cumulated']['planned']['2026-07'], 'le cumul compte les voisines');
		$this->assertEquals($alone['season']['monthly']['sold'], $monthly['sold'], 'le réalisé ne change pas');
		$this->assertEquals($alone['groups'], $sold['groups'], 'les lignes restent sur la saison');
		$this->assertEquals($alone['totals'], $sold['totals'], 'les tuiles aussi');

	}

	/**
	 * Une espèce qui n'a qu'un objectif, sans plan de culture daté, entre au graphique sans y rien poser ; la tuile et sa
	 * ligne gardent l'objectif.
	 */
	public function testSeasonUndated(): void {

		$sold = $this->compute([
			self::CARROT => [Forecast::KG => $this->getPlanned([], forecast: 100.0)],
		], [], []);

		$this->assertEquals([self::CARROT], array_keys($sold['groups'][ForecastSoldLib::GOAL]['plants']), 'la carotte entre au groupe à objectif');
		$this->assertEquals(0.0, array_sum($sold['season']['monthly']['planned']));
		$this->assertEquals(100.0, $sold['groups'][ForecastSoldLib::GOAL]['plants'][self::CARROT]['forecast'], 'la ligne garde l\'objectif');
		$this->assertEquals(100.0, $sold['totals']['forecast'], 'la tuile garde l\'objectif');

	}

	/** Une espèce hors du prévisionnel dont les avoirs effacent les ventes reste dans son groupe, pour que les groupes fassent le total. */
	public function testCreditNote(): void {

		$sold = $this->compute([], [], [
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', 20.0, 5.0),
			$this->getSale(self::RADISH, \selling\Sale::PRIVATE, $this->getBunch(), '2026-05', -12.0, -4.0),
		]);

		$outside = $sold['groups'][ForecastSoldLib::WITHOUT];

		$this->assertEquals([self::TOMATO, self::RADISH], array_keys($outside['plants']));
		$this->assertEquals(-12.0, $outside['plants'][self::RADISH]['sold']);
		$this->assertEquals(8.0, $outside['sold']);
		$this->assertEquals(8.0, $sold['totals']['sold']);

	}

	/** Des avoirs qui égalent les ventes laissent un réalisé de zéro, que l'écran écrit : seule une espèce sans vente n'en a pas. */
	public function testCreditNoteCancels(): void {

		$sold = $this->compute([], [], [
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', 20.0, 5.0),
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', -20.0, -5.0),
		]);

		$this->assertEquals(0.0, $sold['groups'][ForecastSoldLib::WITHOUT]['plants'][self::TOMATO]['sold']);
		$this->assertEquals(0.0, $sold['totals']['sold'], 'la tuile écrit 0 €');

	}

	/**
	 * Les montants des trois tuiles. Le plan de culture est à date, comme la pastille de chaque espèce : la tuile vaut
	 * la somme des plans à date des lignes.
	 */
	public function testTotals(): void {

		$sold = $this->compute([
			self::TOMATO => [Forecast::KG => $this->getPlanned(['2026-05' => 100.0, '2026-07' => 150.0], forecast: 200.0)],
			self::LEEK => [Forecast::KG => $this->getPlanned(['2026-05' => 50.0])],
		], [], [
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', 150.0, 50.0),
			$this->getSale(self::LEEK, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', 60.0, 20.0),
			$this->getSale(self::RADISH, \selling\Sale::PRIVATE, $this->getBunch(), '2026-05', 10.0, 10.0),
		]);

		$this->assertEquals([
			'forecast' => 200.0,
			'plannedToDate' => 150.0,
			'sold' => 220.0,
		], $sold['totals']);

		$this->assertEquals(
			$sold['totals']['plannedToDate'],
			array_sum(array_column($sold['groups'][ForecastSoldLib::GOAL]['plants'], 'plannedToDate')),
			'la tuile et les lignes portent le même plan à date'
		);

	}

	/**
	 * Chez une structure redevable de la TVA, le prix moyen aux particuliers est celui du montant TTC des ventes, face
	 * au prix prévu tel que la Saisie le porte ; le prix aux professionnels et les montants restent hors taxes.
	 */
	public function testPrivateIncludingVat(): void {

		$sold = ForecastSoldLib::compute(self::MONTHS, self::CURRENT, [
			self::TOMATO => [Forecast::KG => $this->getPlanned(['2026-05' => 100.0], forecast: 120.0)],
		], [
			self::TOMATO => ['kg' => [\selling\Sale::PRIVATE => 4.0, \selling\Sale::PRO => 3.0]],
		], [
			$this->getSale(self::TOMATO, \selling\Sale::PRIVATE, $this->getKg(), '2026-05', 80.0, 20.0),
			$this->getSale(self::TOMATO, \selling\Sale::PRO, $this->getKg(), '2026-05', 60.0, 20.0),
		], self::NAMES, privateIncludingVat: TRUE);

		$prices = $sold['groups'][ForecastSoldLib::GOAL]['plants'][self::TOMATO]['prices'];

		$this->assertEquals(4.4, $prices[\selling\Sale::PRIVATE][0]['price'], 'le montant TTC rapporté au volume');
		$this->assertEquals(4.0, $prices[\selling\Sale::PRIVATE][0]['forecast']);
		$this->assertEquals(3.0, $prices[\selling\Sale::PRO][0]['price'], 'hors taxes');
		$this->assertEquals(140.0, $sold['totals']['sold'], 'les montants restent hors taxes');

	}

	/** Chaque unité du prévisionnel se vend dans une unité de produit, que les ventes nomment par son `fqn`. */
	public function testProductUnit(): void {

		$this->assertEquals('kg', \product\UnitLib::getFqnByHarvestUnit(Forecast::KG));
		$this->assertEquals('bunch', \product\UnitLib::getFqnByHarvestUnit(Forecast::BUNCH));
		$this->assertEquals('one', \product\UnitLib::getFqnByHarvestUnit(Forecast::UNIT));

		// Le sens inverse, celui de la reprise du plan de paniers (`ForecastCompositionLib`)
		foreach([Forecast::KG, Forecast::BUNCH, Forecast::UNIT] as $unit) {
			$this->assertEquals($unit, \product\UnitLib::getHarvestUnitByFqn(\product\UnitLib::getFqnByHarvestUnit($unit)), $unit.' : aller et retour');
		}

		$this->assertEquals(NULL, \product\UnitLib::getHarvestUnitByFqn('unit'), 'l\'« unité » d\'un produit transformé n\'est pas une pièce de récolte');
		$this->assertEquals(NULL, \product\UnitLib::getHarvestUnitByFqn('gram'));
		$this->assertEquals(NULL, \product\UnitLib::getHarvestUnitByFqn(NULL));

		foreach(['kg', 'bunch', 'one'] as $fqn) {
			$this->assertTrue(\product\Unit::model()->whereFqn($fqn)->whereStructure(NULL)->exists(), 'l\'unité générique '.$fqn.' existe : une unité propre à une structure porte le même fqn, que les ventes lisent');
		}

	}

	/** Une saison sans vente ni prévisionnel : deux groupes vides, des prévus nuls et pas de réalisé. */
	public function testEmpty(): void {

		$sold = $this->compute([], [], []);

		$this->assertEquals([], $sold['groups'][ForecastSoldLib::GOAL]['plants']);
		$this->assertEquals(['forecast' => 0.0, 'plannedToDate' => 0.0, 'sold' => NULL], $sold['totals']);

	}

}
?>
