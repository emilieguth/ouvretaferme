<?php
namespace toolbox;

/**
 * Les semaines à court d'espèces (planche paniers-court, piste A) : une semaine dont le panier
 * tient le plancher des organes et où une famille, feuille, racine ou fruit, n'a aucune ligne. La
 * tuile les compte (`CompositionLib::getSummary()`) et la bande de la famille les marque
 * (`CompositionLib::applyShortToGrid()`), sur le même calcul (`CompositionLib::getShort()`) : la
 * marque pleine quand une espèce de la famille est de saison sans être servie, cerclée quand
 * aucune ne l'est.
 *
 * Le calcul se fait sur les lignes servies, pas sur `relaxedFloor`, que seule la composition
 * écrit : une semaine corrigée à la main garde ce que la règle avait relâché, même quand la
 * correction a comblé la famille. Le dernier cas l'éprouve par le chemin d'une case allumée
 * (`build()` puis `CompositionLineLib::create()`).
 *
 * Les lignes proposées et les semaines sont écrites telles que `CompositionLib::compose()` les
 * écrit, par les Lib et sans `build()` : c'est l'état que la proposition produit, `relaxedFloor`
 * compris, que `CompositionWeekLib::getPropertiesCreate()` ne construit pas.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=toolbox file=CompositionShort
 */
class CompositionShortTest extends \dev\TransactionTest {

	private \structure\Structure $eStructure;
	private \product\Unit $eUnit;

	protected function getTransactionModel(): \ModuleModel {
		return CompositionPlan::model();
	}

	public function setUp(): void {

		CompositionFixtureTest::open();
		CompositionFixtureTest::useSource();

		parent::setUp();

		$this->eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);

		// Ses espèces vivent dans la base de la structure, que la migration de la dev a déjà mise à jour
		\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

		$this->eUnit = \product\Unit::model()
			->select(['id', 'singular'])
			->whereStructure(NULL)
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * Semaine 10, sans fruit alors qu'un fruit est de saison : marque pleine. Semaine 11, sans fruit
	 * et sans aucun fruit de saison : marque cerclée. Semaine 12, les trois familles servies : rien.
	 * Semaine 13, trois lignes sans fruit : sous le plancher, la règle n'y tient pas les familles, et
	 * la semaine n'est pas à court. La tuile compte les deux semaines marquées.
	 */
	public function testShortSeason(): void {

		$decor = $this->createDecor([10, 11, 12, 13]);

		[$eCompositionSpeciesLeaf1, $eCompositionSpeciesLeaf2] = $decor['leaf'];
		[$eCompositionSpeciesRoot1, $eCompositionSpeciesRoot2] = $decor['root'];
		[$eCompositionSpeciesFruit1, $eCompositionSpeciesFruit2] = $decor['fruit'];

		foreach([10, 11] as $week) {
			$eCompositionWeek = $this->createWeek($decor['eCompositionFormula'], $week, [CompositionWeek::FRUIT]);
			foreach([$eCompositionSpeciesLeaf1, $eCompositionSpeciesLeaf2, $eCompositionSpeciesRoot1, $eCompositionSpeciesRoot2] as $eCompositionSpecies) {
				$this->createLine($eCompositionWeek, $eCompositionSpecies);
			}
		}

		$eCompositionWeek12 = $this->createWeek($decor['eCompositionFormula'], 12);
		foreach([$eCompositionSpeciesLeaf1, $eCompositionSpeciesRoot1, $eCompositionSpeciesFruit1, $eCompositionSpeciesFruit2] as $eCompositionSpecies) {
			$this->createLine($eCompositionWeek12, $eCompositionSpecies);
		}

		$eCompositionWeek13 = $this->createWeek($decor['eCompositionFormula'], 13);
		foreach([$eCompositionSpeciesLeaf1, $eCompositionSpeciesLeaf2, $eCompositionSpeciesRoot1] as $eCompositionSpecies) {
			$this->createLine($eCompositionWeek13, $eCompositionSpecies);
		}

		$this->assertEquals(4, CompositionLib::FLOOR_FROM, 'le plancher que la semaine 13 laisse de côté');

		// Le premier fruit est de saison en 10 et en 12, le second en 12 seulement : aucun en 11.
		$windows = [
			$eCompositionSpeciesLeaf1['id'] => [10, 11, 12, 13],
			$eCompositionSpeciesLeaf2['id'] => [10, 11, 13],
			$eCompositionSpeciesRoot1['id'] => [10, 11, 12, 13],
			$eCompositionSpeciesRoot2['id'] => [10, 11],
			$eCompositionSpeciesFruit1['id'] => [10, 12],
			$eCompositionSpeciesFruit2['id'] => [12],
		];

		$read = $this->read($decor['eCompositionPlan'], $decor['eCompositionFormula'], $windows, $this->getSource());

		$this->assertEquals([10 => [\plant\Plant::FRUIT], 11 => [\plant\Plant::FRUIT]], $read['short'], 'semaines à court et famille absente');
		$this->assertEquals(2, $read['summary']['weeksShort'], 'la tuile compte les semaines marquées');
		$this->assertEquals([
			\plant\Plant::LEAF => [],
			\plant\Plant::ROOT => [],
			\plant\Plant::FRUIT => [10 => TRUE, 11 => FALSE],
		], $read['marks'], 'pleine en 10, un fruit de saison non servi ; cerclée en 11, rien de saison');

	}

	/**
	 * Une famille à court qui n'a aucun rang dans la grille reçoit une bande vide, à sa place, et ses
	 * semaines y sont cerclées : sans elle, la tuile compterait des semaines que rien ne marque.
	 */
	public function testShortFamilyWithoutRow(): void {

		$decor = $this->createDecor([10]);

		$eCompositionWeek = $this->createWeek($decor['eCompositionFormula'], 10, [CompositionWeek::FRUIT]);
		foreach(array_merge($decor['leaf'], $decor['root']) as $eCompositionSpecies) {
			$this->createLine($eCompositionWeek, $eCompositionSpecies);
		}

		// Les fruits du plan n'ont pas de saison et ne sont pas servis : la grille ne leur donne aucun rang.
		$windows = [];

		foreach(array_merge($decor['leaf'], $decor['root']) as $eCompositionSpecies) {
			$windows[$eCompositionSpecies['id']] = [10];
		}

		$read = $this->read($decor['eCompositionPlan'], $decor['eCompositionFormula'], $windows, $this->getSource());

		$this->assertEquals([\plant\Plant::LEAF, \plant\Plant::ROOT], array_column($read['grid'], 'organ'), 'la grille seule n\'a pas de bande Fruit');
		$this->assertEquals([\plant\Plant::LEAF, \plant\Plant::ROOT, \plant\Plant::FRUIT], array_column($read['gridShort'], 'organ'), 'la bande Fruit est ajoutée à sa place');
		$this->assertEquals([10 => FALSE], $read['marks'][\plant\Plant::FRUIT], 'cerclée');
		$this->assertEquals(1, $read['summary']['weeksShort'], 'la tuile compte la semaine marquée');

		// La semaine repasse sous le plancher : plus rien à court, mais la bande Fruit reste, pour qu'une
		// réponse ciblée trouve sa tête au geste suivant.
		CompositionLineLib::delete(CompositionLineLib::getByWeek($eCompositionWeek)->first());

		$read = $this->read($decor['eCompositionPlan'], $decor['eCompositionFormula'], $windows, $this->getSource());

		$this->assertEquals(0, $read['summary']['weeksShort'], 'une semaine de trois lignes n\'est pas à court');
		$this->assertEquals([\plant\Plant::LEAF, \plant\Plant::ROOT, \plant\Plant::FRUIT], array_column($read['gridShort'], 'organ'), 'la bande Fruit reste sans semaine à court');
		$this->assertEquals([], $read['marks'][\plant\Plant::FRUIT], 'sans marque');

	}

	/**
	 * Une retouche à la main qui comble la famille fait tomber la marque et le compte de la tuile, alors
	 * que `relaxedFloor` garde le fruit relâché par la composition.
	 */
	public function testShortAfterManualLine(): void {

		$decor = $this->createDecor([10]);

		$eCompositionWeek = $this->createWeek($decor['eCompositionFormula'], 10, [CompositionWeek::FRUIT]);
		foreach(array_merge($decor['leaf'], $decor['root']) as $eCompositionSpecies) {
			$this->createLine($eCompositionWeek, $eCompositionSpecies);
		}

		$eCompositionSpeciesFruit = $decor['fruit'][0];

		// Le fruit est de saison et candidat en 10, sans y être servi.
		$windows = [];
		$shares = [];

		foreach(array_merge($decor['leaf'], $decor['root'], [$eCompositionSpeciesFruit]) as $eCompositionSpecies) {
			$windows[$eCompositionSpecies['id']] = [10];
			$shares[$eCompositionSpecies['id']] = 0.5;
		}

		$source = $this->getSource($shares, [10]);

		$read = $this->read($decor['eCompositionPlan'], $decor['eCompositionFormula'], $windows, $source);

		$this->assertEquals([10 => TRUE], $read['marks'][\plant\Plant::FRUIT], 'avant la retouche, marque pleine');
		$this->assertEquals(1, $read['summary']['weeksShort'], 'avant la retouche, une semaine à court');

		// Le chemin d'une case allumée sur la grille (`compositionLine:doCreate`).
		$eCompositionLine = new CompositionLine(['week' => $eCompositionWeek, 'origin' => CompositionLine::USER]);

		$fw = new \FailWatch();

		$eCompositionLine->build(['species'], ['species' => $eCompositionSpeciesFruit['id']], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('ligne refusée : '.json_encode($fw->get())));

		CompositionLineLib::create($eCompositionLine);

		$eCompositionWeekRead = CompositionWeekLib::getByFormula($decor['eCompositionFormula'])->first();

		$this->assertTrue($eCompositionWeekRead['amended'], 'la semaine est corrigée');
		$this->assertTrue($eCompositionWeekRead['relaxedFloor']->value(CompositionWeek::FRUIT), 'relaxedFloor garde le fruit relâché : il ne suit pas la retouche');

		$read = $this->read($decor['eCompositionPlan'], $decor['eCompositionFormula'], $windows, $source);

		$this->assertEquals([], $read['short'], 'après la retouche, plus de semaine à court');
		$this->assertEquals([], $read['marks'][\plant\Plant::FRUIT], 'la marque tombe');
		$this->assertEquals(0, $read['summary']['weeksShort'], 'la tuile ne compte plus la semaine');

	}

	/**
	 * Ce que l'écran lit de la taille, sur le chemin de `CompositionPlanLib::getForScreen()` : le
	 * résumé de la tuile, la grille, et la grille marquée avec ses marques par organe, `$source` disant
	 * quelles espèces sont candidates.
	 */
	private function read(CompositionPlan $eCompositionPlan, CompositionFormula $eCompositionFormula, array $windows, array $source): array {

		$cCompositionSpecies = CompositionSpeciesLib::getByPlan($eCompositionPlan);
		$cCompositionWeek = CompositionWeekLib::getByFormulaWithLines($eCompositionFormula, $cCompositionSpecies);

		$grid = CompositionLib::getGrid($cCompositionWeek, 2099, $windows, $source, $cCompositionSpecies);
		$short = CompositionLib::getShort($cCompositionWeek);
		$gridShort = CompositionLib::applyShortToGrid($grid, $short);

		$marks = [];

		foreach($gridShort as $group) {
			if($group['organ'] !== NULL) {
				$marks[$group['organ']] = $group['short'];
			}
		}

		return [
			'summary' => CompositionLib::getSummary($cCompositionWeek),
			'short' => $short,
			'grid' => $grid,
			'gridShort' => $gridShort,
			'marks' => $marks,
		];

	}

	/**
	 * Un plan de la saison 2099 sur `$weeks`, une taille, et deux espèces de chaque famille, prises
	 * dans le référentiel partagé parmi celles dont l'organe est qualifié.
	 */
	private function createDecor(array $weeks): array {

		$eCompositionPlan = new CompositionPlan([
			'structure' => $this->eStructure,
			'season' => 2099,
			'reference' => CompositionPlan::COMMUNITY,
			'weeks' => $weeks,
			'cCompositionFormula' => new \Collection(),
			'cCompositionSpecies' => new \Collection(),
		]);

		CompositionPlanLib::create($eCompositionPlan);

		$eCompositionFormula = new CompositionFormula([
			'plan' => $eCompositionPlan,
			'name' => 'Panier de test',
			'price' => 10.0,
			'baskets' => 10,
			'position' => 0,
		]);

		CompositionFormulaLib::create($eCompositionFormula);

		$decor = [
			'eCompositionPlan' => $eCompositionPlan,
			'eCompositionFormula' => $eCompositionFormula,
		];

		foreach(['leaf' => \plant\Plant::LEAF, 'root' => \plant\Plant::ROOT, 'fruit' => \plant\Plant::FRUIT] as $key => $organ) {
			$decor[$key] = $this->createSpecies($eCompositionPlan, $organ);
		}

		return $decor;

	}

	private function createSpecies(CompositionPlan $eCompositionPlan, string $organ): array {

		$cPlant = \reference\Plant::model()
			->select(['id', 'name', 'organ'])
			->whereOrgan($organ)
			->sort(['id' => SORT_ASC])
			->getCollection(0, 2);

		if($cPlant->count() < 2) {
			throw new \Exception('le référentiel ne porte pas deux espèces d\'organe '.$organ);
		}

		$species = [];

		foreach($cPlant as $ePlant) {

			$eCompositionSpecies = new CompositionSpecies([
				'plan' => $eCompositionPlan,
				...CompositionSpecies::getPlantProperties($ePlant),
				'status' => CompositionSpecies::CUSTOM,
				'windowWeeks' => [],
			]);

			// Sans build() : c'est le décor du test. `CUSTOM` sur une saison vide est la forme que
			// `CompositionSpecies::properties()` admet, et la grille reçoit la saison par `$windows`.
			CompositionSpeciesLib::create($eCompositionSpecies);

			$species[] = $eCompositionSpecies;

		}

		return $species;

	}

	private function createWeek(CompositionFormula $eCompositionFormula, int $week, array $relaxedFloor = []): CompositionWeek {

		$eCompositionWeek = new CompositionWeek([
			'formula' => $eCompositionFormula,
			'week' => $week,
			'relaxedFloor' => new \Set($relaxedFloor),
		]);

		// Sans build() : `relaxedFloor` n'est pas constructible à la création
		// (`CompositionWeekLib::getPropertiesCreate()`), et c'est l'état que la composition écrit.
		CompositionWeekLib::create($eCompositionWeek);

		return $eCompositionWeek;

	}

	private function createLine(CompositionWeek $eCompositionWeek, CompositionSpecies $eCompositionSpecies): void {

		// Sans build() : une ligne proposée s'écrit telle que la composition l'écrit.
		CompositionLineLib::create(new CompositionLine([
			'week' => $eCompositionWeek,
			'species' => $eCompositionSpecies,
			'unit' => $this->eUnit,
			'quantity' => 1.0,
			'quantityProposed' => 1.0,
			'unitPrice' => 2.0,
			'origin' => CompositionLine::PROPOSED,
		]));

	}

	/**
	 * Un relevé construit, tel que la source d'un plan le sert (`CompositionLib::getSourceByPlan()`) :
	 * chaque espèce de `$shares` (`[id d'espèce du plan => part]`) candidate sur `$weeks`, dans l'unité
	 * de test et avec un prix. Une espèce de saison que la règle n'a pas servie a ainsi son rang dans la
	 * grille, comme à l'écran.
	 */
	private function getSource(array $shares = [], array $weeks = []): array {

		$source = [
			'availability' => [],
			'seasons' => [],
			'units' => [],
			'prices' => [],
			'frequency' => ['byWeek' => [], 'byYear' => []],
			'organs' => [],
			'cabbages' => [],
			'plants' => [],
			'speciesBare' => [],
		];

		$cCompositionSpecies = ($shares === []) ?
			new \Collection() :
			CompositionSpecies::model()
				->select(['id', 'plant', 'plantReference'])
				->whereId('IN', array_keys($shares))
				->getCollection(index: 'id');

		foreach($shares as $speciesId => $share) {

			$plantId = $cCompositionSpecies[$speciesId]->getPlant()['id'];

			$source['plants'][$speciesId] = $plantId;
			$source['speciesBare'][$plantId] = $speciesId;
			$source['units'][$speciesId] = ['unit' => $this->eUnit['id'], 'quantity' => 1.0, 'minimum' => NULL, 'step' => 0.1];
			$source['frequency']['byYear'][$speciesId] = $share;

			foreach($weeks as $week) {
				$source['availability'][$week][$plantId] = 10;
				$source['prices'][$week][$speciesId][$this->eUnit['id']] = ['contributors' => 10, 'median' => 2.0, 'low' => 2.0, 'high' => 2.0];
			}

		}

		return $source;

	}

}
?>
