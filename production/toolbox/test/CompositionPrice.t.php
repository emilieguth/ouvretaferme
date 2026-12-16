<?php
namespace toolbox;

require_once __DIR__.'/../../../commercialisation/quotation/test/QuotationBaseFixture.php';

/**
 * Le prix d'une espèce dans la cascade de la structure (`CompositionLib::getPrices()`, lot H du
 * découpage v12), et son emploi par la règle.
 *
 * La structure de test est F1 du décor, qui n'a rien déclaré ni rattaché à la mercuriale, et à qui
 * le test pose une espèce à elle, rattachée à une espèce partagée dont le panier compte à la botte :
 * ce que le test lui pose est donc tout ce que la cascade peut trouver. Ses prix :
 *
 * - une espèce déclarée sur trois périodes, dont deux qui se chevauchent, et rattachée au catalogue
 *   à un autre prix : le déclaré gagne, semaine par semaine ;
 * - une espèce rattachée au catalogue seul, par deux produits acceptés et un refusé : la moyenne des
 *   deux premiers ;
 * - l'espèce posée, dont le panier compte à la botte : déclaré au kilo dans la mercuriale et prévu au kilo
 *   comme à la botte, seul le prévisionnel à la botte compte ;
 * - une espèce déclarée sur une cotation de plants, dans l'unité de son panier : écartée ;
 * - une espèce sans rien : la médiane de la communauté.
 *
 * Le prévisionnel porte sur la saison 2099, qu'aucune structure ne prévoit.
 *
 * Les ventes de la structure (lot L8b, `CompositionLib::getSales()`) sont semées dans leur cache,
 * sous la clé du jour, pour que la cascade ne dépende pas de ce que la structure vend. Ce qu'elles
 * lisent en base s'éprouve à part, sur des ventes posées dans la transaction sur F1 et F2 du décor,
 * contre un compte SQL écrit d'une autre main (`testSalesScope()`).
 *
 * Isolation : une transaction par méthode, annulée en tearDown(), et les clés semées effacées au
 * même moment, le cache n'étant pas dans la transaction.
 *
 * Lancement : dev/test package=toolbox file=CompositionPrice
 */
class CompositionPriceTest extends \Test {

	use \quotation\QuotationBaseFixture;

	const SEASON = 2099;

	/**
	 * Les bornes du nombre de lignes d'avant r11, 4 et 10, que ce fichier passe à la règle : ses
	 * décomptes épinglés ont été mesurés avec elles. Les bornes réglées par formule ont leurs propres
	 * tests (`CompositionRuleTest::testLinesBounds()`).
	 */
	const LINES_MIN = 4;
	const LINES_MAX = 10;

	private \structure\Structure $eStructure;
	private array $source;

	private int $plantDeclared;
	private int $plantCatalog;
	private int $plantForecast;
	private int $plantNursery;
	private int $plantNothing;

	private array $structuresSeeded = [];

	public function setUp(): void {

		CompositionFixtureTest::open();
		CompositionFixtureTest::useSource();

		CompositionPlan::model()->beginTransaction();

		$this->source = CompositionLib::getSource();

	}

	public function tearDown(): void {

		CompositionPlan::model()->rollBack();

		foreach($this->structuresSeeded as $structureId) {
			$this->clearSales(new \structure\Structure(['id' => $structureId]));
		}

		$this->structuresSeeded = [];

	}

	/**
	 * La cascade, espèce par espèce et semaine par semaine.
	 */
	public function testCascade(): void {

		if($this->createFixture() === FALSE) {
			return;
		}

		$prices = CompositionLib::getPrices($this->getPlan(), $this->source);

		$expected = [$this->plantDeclared, $this->plantCatalog, $this->plantForecast];
		sort($expected);

		$this->assertEquals($expected, array_keys($prices), 'trois espèces chiffrées par la structure, ni la cotation de plants ni l\'espèce sans rien');
		$this->assertEquals(CompositionLib::getSeasonWeeks(), array_keys($prices[$this->plantDeclared]['weeks']), 'chaque semaine de la saison chiffrée');

		$this->assertEquals(CompositionLib::PRICE_DECLARED, $prices[$this->plantDeclared]['from'], 'le déclaré passe devant le catalogue');
		$this->assertEquals(2.0, $prices[$this->plantDeclared]['weeks'][2], 'semaine 2, jeudi 8 janvier, dans la première période');
		$this->assertEquals(2.0, $prices[$this->plantDeclared]['weeks'][13], 'semaine 13, jeudi 26 mars, encore dans la première');
		$this->assertEquals(3.0, $prices[$this->plantDeclared]['weeks'][14], 'semaine 14, jeudi 2 avril, dans la deuxième');
		$this->assertEquals(3.0, $prices[$this->plantDeclared]['weeks'][22], 'semaine 22, jeudi 28 mai, encore dans la deuxième');
		$this->assertEquals(4.0, $prices[$this->plantDeclared]['weeks'][23], 'semaine 23, jeudi 4 juin : deux périodes la couvrent, la plus récemment ouverte gagne');
		$this->assertEquals(4.0, $prices[$this->plantDeclared]['weeks'][1], 'semaine 1, jeudi 1er janvier, qu\'aucune période ne couvre : la plus récente');
		$this->assertEquals(4.0, $prices[$this->plantDeclared]['weeks'][45], 'semaine 45, après toutes les périodes : la plus récente');

		$this->assertEquals(CompositionLib::PRICE_CATALOG, $prices[$this->plantCatalog]['from'], 'le catalogue à défaut de déclaré');
		$this->assertEquals([4.5], array_values(array_unique($prices[$this->plantCatalog]['weeks'])), 'la moyenne des produits acceptés, toute l\'année');

		$this->assertEquals(CompositionLib::PRICE_FORECAST, $prices[$this->plantForecast]['from'], 'une mercuriale au kilo ne chiffre pas un panier à la botte');
		$this->assertEquals([1.8], array_values(array_unique($prices[$this->plantForecast]['weeks'])), 'le prévisionnel à la botte, et lui seul, toute l\'année');

	}

	/**
	 * Le prix de la mercuriale, déclaré ou du catalogue, se dit comme une valeur par défaut, que le
	 * champ du prix remplace (r53, « préciser que c'est la valeur par défaut »). Les autres origines
	 * gardent leur phrase.
	 */
	public function testFromDefault(): void {

		$getFrom = new \ReflectionMethod(CompositionSpeciesUi::class, 'getFrom');

		$this->assertEquals('par défaut, le prix de votre mercuriale', $getFrom->invoke(NULL, CompositionLib::PRICE_DECLARED, new CompositionSpecies()), 'le prix déclaré dans la mercuriale');
		$this->assertEquals('par défaut, le prix de votre mercuriale', $getFrom->invoke(NULL, CompositionLib::PRICE_CATALOG, new CompositionSpecies()), 'le prix du catalogue rattaché à la mercuriale');
		$this->assertEquals('prix de votre prévisionnel', $getFrom->invoke(NULL, CompositionLib::PRICE_FORECAST, new CompositionSpecies()), 'le prévisionnel garde sa phrase');

	}

	/**
	 * Un prix tapé sur une espèce du plan (lot M) passe devant toute la cascade, pour toute la saison ;
	 * les espèces qui n'en portent pas gardent la leur.
	 */
	public function testTypedFirst(): void {

		if($this->createFixture() === FALSE) {
			return;
		}

		$eCompositionPlan = $this->getPlan($this->getSpecies([$this->plantDeclared => 7.5, $this->plantNothing => 1.25, $this->plantCatalog => NULL, $this->plantForecast => NULL]));

		$source = CompositionLib::getSourceByPlan($eCompositionPlan);
		$prices = CompositionLib::getPrices($eCompositionPlan, $source);

		[$speciesDeclared, $speciesNothing, $speciesCatalog, $speciesForecast] = array_map(fn(int $plantId) => $source['speciesBare'][$plantId], [$this->plantDeclared, $this->plantNothing, $this->plantCatalog, $this->plantForecast]);

		$this->assertEquals(CompositionLib::PRICE_TYPED, $prices[$speciesDeclared]['from'], 'le prix tapé passe devant le déclaré');
		$this->assertEquals([7.5], array_values(array_unique($prices[$speciesDeclared]['weeks'])), 'le prix tapé, toute la saison');
		$this->assertEquals(CompositionLib::getSeasonWeeks(), array_keys($prices[$speciesDeclared]['weeks']), 'chaque semaine de la saison chiffrée');

		$this->assertEquals(CompositionLib::PRICE_TYPED, $prices[$speciesNothing]['from'], 'une espèce sans rien prend le prix tapé plutôt que la médiane');
		$this->assertEquals(1.25, CompositionLib::getUnitPrice(30, $speciesNothing, $source, $prices), 'la règle le lit');

		$this->assertEquals(CompositionLib::PRICE_CATALOG, $prices[$speciesCatalog]['from'], 'un prix vide laisse la cascade décider');
		$this->assertEquals(CompositionLib::PRICE_FORECAST, $prices[$speciesForecast]['from'], 'une autre espèce sans prix tapé garde le sien');

	}

	/**
	 * Un prix de la structure remplace la médiane dans la règle ; une espèce sans prix garde la
	 * médiane, filtre de dispersion compris.
	 */
	public function testPricesInRule(): void {

		if($this->createFixture() === FALSE) {
			return;
		}

		$prices = CompositionLib::getPrices($this->getPlan(), $this->source);

		$reference = CompositionLib::getLineReference(10, $this->plantDeclared, $this->source, $prices, []);
		$this->assertEquals(2.0, $reference['unitPrice'], 'une espèce ajoutée à la main prend le prix déclaré');

		$this->assertEquals(
			CompositionLib::getLineReference(10, $this->plantNothing, $this->source, [], []),
			CompositionLib::getLineReference(10, $this->plantNothing, $this->source, $prices, []),
			'une espèce sans prix garde la médiane'
		);

		// Tout ce que la proposition sert à 16 € porte un prix de structure de 1 000 € : chaque ligne
		// le fige, et la valeur du tirage, qui s'effondre sous le facteur, le prouve dans les quantités.
		$weeks = [20, 30];
		$proposal = CompositionLib::propose(16.0, 5, self::LINES_MIN, self::LINES_MAX, $weeks, NULL, self::SEASON, $this->source, [], []);

		$pricesHigh = [];

		foreach($proposal as $basket) {
			foreach($basket['lines'] as $line) {
				$pricesHigh[$line['species']] = ['from' => CompositionLib::PRICE_DECLARED, 'weeks' => array_fill_keys(CompositionLib::getSeasonWeeks(), 1000.0)];
			}
		}

		$proposalHigh = CompositionLib::propose(16.0, 5, self::LINES_MIN, self::LINES_MAX, $weeks, NULL, self::SEASON, $this->source, $pricesHigh, []);

		$priced = 0;
		$total = 0;

		foreach($proposalHigh as $week => $basket) {

			foreach($basket['lines'] as $line) {

				$total++;

				if(array_key_exists($line['species'], $pricesHigh)) {
					$priced++;
					$this->assertEquals(1000.0, $line['unitPrice'], 'semaine '.$week.', espèce '.$line['species'].' : le prix de la structure est figé');
				} else {
					$this->assertEquals(CompositionLib::getLineReference($week, $line['species'], $this->source, [], [])['unitPrice'], $line['unitPrice'], 'semaine '.$week.', espèce '.$line['species'].' : la médiane');
				}

			}

		}

		$this->assertTrue($priced > 0, 'au moins une ligne chiffrée par la structure');
		$this->assertTrue($proposalHigh !== $proposal, 'le prix de la structure change la proposition');

	}

	/**
	 * Le prix d'une ligne ajoutée à la main (`CompositionLib::getLineReference()`, lot r8), sans prix
	 * de la structure : la médiane de sa semaine quand le relevé la chiffre, et hors des semaines
	 * relevées celle de la semaine relevée la plus proche, en tournant d'une année sur l'autre et la
	 * plus petite des deux à distance égale. Le filtre de dispersion juge la médiane retenue : une
	 * semaine relevée mais dispersée reste sans prix, comme la proposition la chiffre, et ne se
	 * remplace jamais par une voisine.
	 *
	 * La semaine la plus proche est recalculée ici à part, sans la méthode qu'elle éprouve.
	 */
	public function testLineReferenceNearest(): void {

		$weeks = CompositionLib::getSeasonWeeks();
		$count = count($weeks);

		$surveyed = fn(int $week, int $plantId) => isset($this->source['prices'][$week][$plantId][$this->source['units'][$plantId]['unit']]);

		$nearest = function(int $week, int $plantId) use($count, $surveyed): ?int {

			for($distance = 0; $distance <= intdiv($count, 2); $distance++) {

				$candidates = array_unique([
					(($week - $distance - 1 + $count) % $count) + 1,
					(($week + $distance - 1) % $count) + 1,
				]);
				sort($candidates);

				foreach($candidates as $candidate) {
					if($surveyed($candidate, $plantId)) {
						return $candidate;
					}
				}

			}

			return NULL;

		};

		$price = function(int $week, int $plantId): ?float {
			$unitPrice = $this->source['prices'][$week][$plantId][$this->source['units'][$plantId]['unit']];
			return ($unitPrice['high'] < CompositionLib::DISPERSION_MAX * $unitPrice['low']) ? $unitPrice['median'] : NULL;
		};

		$cases = ['nearest' => 0, 'tie' => 0, 'wrap' => 0, 'valued' => 0, 'dispersed' => 0];
		$errors = [];

		foreach(array_keys($this->source['units']) as $plantId) {

			foreach($weeks as $week) {

				$weekNear = $nearest($week, $plantId);

				if($weekNear === NULL) {
					continue;
				}

				$expected = $price($weekNear, $plantId);
				$unitPrice = CompositionLib::getLineReference($week, $plantId, $this->source, [], [])['unitPrice'];

				if($unitPrice !== $expected) {
					$errors[] = $plantId.' semaine '.$week.' : '.var_export($unitPrice, TRUE).' au lieu de '.var_export($expected, TRUE).' (semaine '.$weekNear.')';
				}

				if($weekNear !== $week) {

					$cases['nearest']++;

					$distance = min(abs($weekNear - $week), $count - abs($weekNear - $week));
					$other = ($weekNear === (($week - $distance - 1 + $count) % $count) + 1) ? (($week + $distance - 1) % $count) + 1 : (($week - $distance - 1 + $count) % $count) + 1;

					if($other !== $weekNear and $surveyed($other, $plantId)) {
						$cases['tie']++;
					}

					if(abs($weekNear - $week) > $count / 2) {
						$cases['wrap']++;
					}

				} else if($expected === NULL) {
					$cases['dispersed']++;
				} else {
					$cases['valued']++;
				}

			}

		}

		$this->assertEquals([], array_slice($errors, 0, 5), 'prix de ligne faux : '.count($errors));

		foreach($cases as $case => $number) {
			$this->assertTrue($number > 0, 'au moins un cas '.$case.' : le contrôle ne verrait rien');
		}

	}

	/**
	 * Un plan écrit fige sur chaque ligne le prix de la cascade : celui de la structure s'il en a un,
	 * la médiane sinon.
	 */
	public function testComposeFreezesCascade(): void {

		if($this->createFixture() === FALSE) {
			return;
		}

		$eCompositionPlan = CompositionPlanLib::getForStart($this->eStructure, self::SEASON);
		$eCompositionPlan['weeks'] = $eCompositionPlan['seasonWeeks'];
		$eCompositionPlan['reference'] = CompositionPlan::COMMUNITY;
		$eCompositionPlan['climate'] = NULL;
		$eCompositionPlan['cCompositionFormula']->first()->merge(['name' => 'Le panier', 'price' => 20.0, 'baskets' => 10]);

		CompositionPlanLib::create($eCompositionPlan);

		$source = CompositionLib::getSourceByPlan($eCompositionPlan);
		$prices = CompositionLib::getPrices($eCompositionPlan, $source);

		$priced = 0;

		foreach(CompositionWeekLib::getByFormulaWithLines(CompositionFormulaLib::getByPlan($eCompositionPlan)->first(), CompositionSpeciesLib::getByPlan($eCompositionPlan)) as $eCompositionWeek) {

			foreach($eCompositionWeek['cCompositionLine'] as $eCompositionLine) {

				$speciesId = $eCompositionLine['species']['id'];
				$week = $eCompositionWeek['week'];

				if(array_key_exists($speciesId, $prices)) {
					$priced++;
					$expected = $prices[$speciesId]['weeks'][$week];
				} else {
					$expected = CompositionLib::getLineReference($week, $speciesId, $source, [], [])['unitPrice'];
				}

				$this->assertEquals($expected, $eCompositionLine['unitPrice'] === NULL ? NULL : (float)$eCompositionLine['unitPrice'], 'semaine '.$week.', espèce '.$speciesId);

			}

		}

		$this->assertTrue($priced > 0, 'au moins une ligne écrite au prix de la structure');

	}

	/**
	 * Le prix des ventes de la structure (lot L8b) chiffre une espèce que rien d'autre ne chiffre,
	 * avant la médiane, et jamais une espèce que la structure chiffre déjà elle-même : tapé,
	 * déclaré, catalogue et prévisionnel gardent la main. Il ne compte que dans l'unité du panier,
	 * comme les autres sources.
	 */
	public function testSalesAfterForecast(): void {

		if($this->createFixture() === FALSE) {
			return;
		}

		$units = $this->source['units'];
		$used = [$this->plantNursery, $this->plantDeclared, $this->plantCatalog, $this->plantForecast, $this->plantNothing];

		$plantBunch = min(array_diff(array_keys(array_filter($units, fn(array $unit) => $unit['fqn'] === 'bunch')), $used));
		$plantTyped = min(array_diff(array_keys(array_filter($units, fn(array $unit) => $unit['fqn'] !== 'bunch')), $used, [$plantBunch]));

		$this->setSales($this->eStructure, [
			$this->plantDeclared => [$units[$this->plantDeclared]['fqn'] => 99.0],
			$this->plantCatalog => [$units[$this->plantCatalog]['fqn'] => 99.0],
			$this->plantForecast => ['bunch' => 99.0],
			$this->plantNothing => [$units[$this->plantNothing]['fqn'] => 2.34],
			$plantBunch => ['kg' => 3.5],
			$plantTyped => [$units[$plantTyped]['fqn'] => 99.0],
		]);

		$eCompositionPlan = $this->getPlan($this->getSpecies([$plantTyped => 1.5, $this->plantDeclared => NULL, $this->plantCatalog => NULL, $this->plantForecast => NULL, $this->plantNothing => NULL, $plantBunch => NULL]));

		$source = CompositionLib::getSourceByPlan($eCompositionPlan);
		$prices = CompositionLib::getPrices($eCompositionPlan, $source);

		[$speciesTyped, $speciesDeclared, $speciesCatalog, $speciesForecast, $speciesNothing, $speciesBunch] = array_map(fn(int $plantId) => $source['speciesBare'][$plantId], [$plantTyped, $this->plantDeclared, $this->plantCatalog, $this->plantForecast, $this->plantNothing, $plantBunch]);

		$this->assertEquals(CompositionLib::PRICE_TYPED, $prices[$speciesTyped]['from'], 'le prix tapé passe devant les ventes');
		$this->assertEquals(CompositionLib::PRICE_DECLARED, $prices[$speciesDeclared]['from'], 'le déclaré passe devant les ventes');
		$this->assertEquals(CompositionLib::PRICE_CATALOG, $prices[$speciesCatalog]['from'], 'le catalogue passe devant les ventes');
		$this->assertEquals(CompositionLib::PRICE_FORECAST, $prices[$speciesForecast]['from'], 'le prévisionnel passe devant les ventes');

		$this->assertEquals(CompositionLib::PRICE_SALES, $prices[$speciesNothing]['from'], 'une espèce que rien d\'autre ne chiffre prend le prix de ses ventes');
		$this->assertEquals(CompositionLib::getSeasonWeeks(), array_keys($prices[$speciesNothing]['weeks']), 'chaque semaine de la saison chiffrée');
		$this->assertEquals([2.34], array_values(array_unique($prices[$speciesNothing]['weeks'])), 'le prix de ses ventes, toute la saison');
		$this->assertEquals(2.34, CompositionLib::getUnitPrice(10, $speciesNothing, $source, $prices), 'la règle le lit à la place de la médiane');

		$this->assertFalse(array_key_exists($speciesBunch, $prices), 'des ventes au kilo ne chiffrent pas un panier à la botte');

		$reference = CompositionLib::getPriceReference(10, $speciesNothing, $source, $prices);
		$from = new \ReflectionMethod(CompositionSpeciesUi::class, 'getFrom')->invoke(NULL, $reference['from'], new CompositionSpecies());

		$this->assertEquals(CompositionLib::PRICE_SALES, $reference['from'], 'le panneau de l\'espèce reçoit la provenance');
		$this->assertEquals('prix de vos ventes', $from, 'et l\'écrit');

	}

	/**
	 * Les ventes se lisent une fois par structure et par jour : la clé du jour porte ce qu'elle
	 * porte, et ce n'est qu'effacée que la base est relue. Deux structures dans la même exécution
	 * gardent chacune les leurs.
	 */
	public function testSalesCache(): void {

		[$eStructure, $eStructureOther] = $this->getStructuresSelling();

		// Les ventes relues en base portent l'espèce de chaque produit, qui vit dans la base de la structure
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		// La clé du jour, relue en base, garderait des ventes que la transaction annule
		$this->structuresSeeded[] = $eStructure['id'];

		$this->clearSales($eStructure);
		$read = CompositionLib::getSales($eStructure);

		$this->assertTrue($read !== [], 'la structure vend : le contrôle verrait une clé ignorée');

		$this->setSales($eStructure, [1 => ['kg' => 1.0]]);
		$this->setSales($eStructureOther, [2 => ['kg' => 2.0]]);

		$this->assertEquals([1 => ['kg' => 1.0]], CompositionLib::getSales($eStructure), 'la clé du jour est lue, et non la base');
		$this->assertEquals([2 => ['kg' => 2.0]], CompositionLib::getSales($eStructureOther), 'chaque structure a la sienne');
		$this->assertEquals([1 => ['kg' => 1.0]], CompositionLib::getSales($eStructure), 'la lecture d\'une autre structure n\'y touche pas');

		$this->clearSales($eStructure);

		$this->assertEquals($read, CompositionLib::getSales($eStructure), 'la clé effacée, la base est relue');

	}

	/**
	 * Ce que les ventes d'une structure retiennent, comparé à un compte SQL qui lit l'assiette par
	 * des jointures, là où `getSales()` la lit par des sous-requêtes. Deux structures, pour que les
	 * ventes de l'une ne se mêlent jamais à celles de l'autre.
	 *
	 * Chaque cas écarté est d'abord compté présent chez la structure, toutes les autres conditions
	 * remplies : c'est seulement là qu'une condition oubliée changerait le résultat.
	 */
	public function testSalesScope(): void {

		$pdo = \selling\Item::model()->pdo();
		$database = \selling\Item::model()->getDatabase();

		$structures = $this->getStructuresSelling();

		$from = $database.'.sellingItem i
			JOIN '.$database.'.product p ON p.id = i.product
			JOIN '.$this->getPlantSql($structures).' ON pl.structure = p.structure AND pl.id = p.plant
			LEFT JOIN '.$database.'.productUnit u ON u.id = i.unit';

		$conditions = [
			'window' => 'i.deliveredAt BETWEEN DATE_SUB(CURDATE(), INTERVAL 12 MONTH) AND CURDATE()',
			'delivered' => 'i.status = \'delivered\'',
			'profile' => 'i.profile IN (\'sale\', \'market\')',
			'ingredient' => 'i.ingredientOf IS NULL',
			'number' => 'i.number > 0',
			'resale' => 'i.distribution IS NULL OR i.distribution <> \'resale\'',
			'product' => 'p.profile = \'plant\'',
			'reference' => 'pl.reference IS NOT NULL',
		];

		$priced = ['type' => 'i.type = \'private\'', 'price' => 'i.price > 0'];

		$cases = [
			'revente' => [$conditions, 'resale', 'i.distribution = \'resale\''],
			'ingrédient d\'une composition' => [$conditions, 'ingredient', 'i.ingredientOf IS NOT NULL'],
			'vente non livrée' => [$conditions, 'delivered', 'i.status <> \'delivered\''],
			'vente à un professionnel, pour le prix' => [$conditions + $priced, 'type', 'i.type = \'pro\''],
			'vente de plus de douze mois' => [$conditions, 'window', 'i.deliveredAt < DATE_SUB(CURDATE(), INTERVAL 12 MONTH)'],
			'ligne d\'un autre profil' => [$conditions, 'profile', 'i.profile NOT IN (\'sale\', \'market\')'],
			'quantité négative' => [$conditions, 'number', 'i.number <= 0'],
			'prix nul, pour le prix' => [$conditions + $priced, 'price', 'i.price <= 0'],
			'produit qui n\'est pas d\'espèce' => [$conditions, 'product', 'p.profile <> \'plant\''],
			'espèce sans rattachement' => [$conditions, 'reference', 'pl.reference IS NULL'],
		];

		foreach($structures as $eStructure) {

			$structure = 'i.structure = '.(int)$eStructure['id'];

			foreach($cases as $case => [$all, $broken, $predicate]) {

				$others = array_diff_key($all, [$broken => TRUE]);
				$count = $pdo->select('SELECT COUNT(*) FROM '.$from.' WHERE '.$structure.' AND ('.implode(') AND (', $others).') AND ('.$predicate.')')->fetchColumn();

				$this->assertTrue((int)$count > 0, 'structure '.$eStructure['id'].', '.$case.' : présent, le contrôle le verrait');

			}

			$expected = [];

			foreach($pdo->select('SELECT DISTINCT pl.reference plant FROM '.$from.' WHERE '.$structure.' AND ('.implode(') AND (', $conditions).')')->fetchAll(\PDO::FETCH_COLUMN) as $plantId) {
				$expected[(int)$plantId] = [];
			}

			foreach($pdo->select('SELECT pl.reference plant, u.fqn fqn, SUM(i.price) amount, SUM(i.number * COALESCE(i.packaging, 1)) quantity
				FROM '.$from.' WHERE '.$structure.' AND ('.implode(') AND (', $conditions + $priced).') AND u.fqn IS NOT NULL
				GROUP BY p.plant, pl.reference, fqn')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
				$expected[(int)$row['plant']][$row['fqn']] = round((float)$row['amount'] / (float)$row['quantity'], 2);
			}

			ksort($expected);
			$expected = array_map(function(array $units) {
				ksort($units);
				return $units;
			}, $expected);

			// La clé du jour, relue en base, garderait des ventes que la transaction annule
			$this->structuresSeeded[] = $eStructure['id'];

			$this->clearSales($eStructure);

			\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

			$this->assertEquals($expected, CompositionLib::getSales($eStructure), 'structure '.$eStructure['id'].' : les ventes du compte SQL, et elles seules');

		}

	}

	/**
	 * Les espèces des produits de `$structures` (`structure`, `id`, `reference`) lues à part, en table
	 * SQL écrite `pl` : le compte les joint aux ventes sans joindre `plant`, par le couple, un id
	 * d'espèce ne désignant une espèce que dans sa structure.
	 */
	private function getPlantSql(array $structures): string {

		$cProduct = \product\Product::model()
			->select(['structure', 'plant'])
			->whereStructure('IN', $structures)
			->wherePlant('!=', NULL)
			->group(['structure', 'plant'])
			->getCollection(index: NULL);

		$plantIdsByStructure = [];

		foreach($cProduct as $eProduct) {
			$plantIdsByStructure[$eProduct['structure']['id']][] = $eProduct['plant']['id'];
		}

		// Chaque espèce se lit dans la base de sa structure
		$cPlant = new \Collection();

		foreach(\plant\PlantLib::getByStructures($plantIdsByStructure, ['reference']) as $cPlantStructure) {
			$cPlant->mergeCollection($cPlantStructure);
		}

		if($cPlant->empty()) {
			throw new \Exception('Aucune espèce portée par un produit : le compte SQL n\'aurait rien à joindre.');
		}

		$rows = [];

		foreach($cPlant as $ePlant) {
			$rows[] = 'ROW('.$ePlant['structure']['id'].', '.$ePlant['id'].', '.($ePlant['reference']->empty() ? 'NULL' : $ePlant['reference']['id']).')';
		}

		return '(VALUES '.implode(', ', $rows).') pl(structure, id, reference)';

	}

	/**
	 * F1 et F2 du décor, qui ne vendent pas, garnies de ventes dans la transaction du cas : sur douze
	 * mois, chacune vend deux de ses espèces, la première aux particuliers à deux prix, la seconde aux
	 * professionnels seuls. La première porte en plus une ligne par condition de l'assiette et du prix,
	 * que cette seule condition écarte : aux professionnels, en revente, ingrédient d'une composition,
	 * non livrée, de plus de douze mois, d'un achat, de quantité négative, de prix nul, d'un produit
	 * transformé, et une espèce sans rattachement en vend une. Chacune porte un prix ou une quantité
	 * qui changerait le résultat si elle comptait : ce que `testSalesScope()` doit trouver écarté.
	 */
	private function getStructuresSelling(): array {

		$eUnit = \product\Unit::model()
			->select(['id', 'fqn'])
			->whereStructure(NULL)
			->whereFqn('kg')
			->get();

		$deliveredAt = toDate(\Clock::shift('-1 month'));

		$structures = [];

		foreach([\structure\FixtureLib::F1, \structure\FixtureLib::F2] as $position => $structureId) {

			$eStructure = \structure\StructureLib::getById($structureId);

			// Les espèces des produits vivent dans la base de la structure
			\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

			[$ePlantPrivate, $ePlantPro] = \plant\Plant::model()
				->select(['id', 'reference'])
				->whereStructure($eStructure)
				->whereReference('!=', NULL)
				->sort(['id' => SORT_ASC])
				->getCollection(0, 2);

			$eProductPrivate = $this->createProductSold($eStructure, $ePlantPrivate, $eUnit, 'Produit vendu aux particuliers');
			$eProductPro = $this->createProductSold($eStructure, $ePlantPro, $eUnit, 'Produit vendu aux professionnels');

			// Des prix propres à chaque structure : les ventes de l'une, mêlées à celles de l'autre, changeraient sa moyenne
			$price = 2.0 + $position;

			$eItem = $this->createItemSold($eProductPrivate, $eUnit, $deliveredAt, 4.0, 4 * $price);
			$this->createItemSold($eProductPrivate, $eUnit, $deliveredAt, 2.0, 2 * ($price + 1.5), ['packaging' => 0.5]);
			$this->createItemSold($eProductPrivate, $eUnit, $deliveredAt, 3.0, 3 * ($price + 10), ['type' => \selling\Item::PRO]);
			$this->createItemSold($eProductPrivate, $eUnit, $deliveredAt, 3.0, 3 * ($price + 20), ['distribution' => \selling\Item::RESALE]);
			$this->createItemSold($eProductPrivate, $eUnit, $deliveredAt, 3.0, 3 * ($price + 30), ['ingredientOf' => $eItem]);
			$this->createItemSold($eProductPrivate, $eUnit, $deliveredAt, 3.0, 3 * ($price + 40), ['status' => \selling\Sale::CONFIRMED]);
			$this->createItemSold($eProductPro, $eUnit, $deliveredAt, 5.0, 5 * $price, ['type' => \selling\Item::PRO]);
			$this->createItemSold($eProductPrivate, $eUnit, toDate(\Clock::shift('-13 months')), 3.0, 3 * ($price + 50));
			$this->createItemSold($eProductPrivate, $eUnit, $deliveredAt, 3.0, 3 * ($price + 60), ['profile' => \selling\Item::PURCHASE]);
			$this->createItemSold($eProductPrivate, $eUnit, $deliveredAt, -1.0, $price + 70);
			$this->createItemSold($eProductPrivate, $eUnit, $deliveredAt, 3.0, 0.0);

			// Un produit transformé de la même espèce, et un produit d'une espèce que rien ne rattache au référentiel.
			// L'espèce s'écrit sans `build()` : il vérifierait le nom et le cycle postés depuis le formulaire
			// d'espèce, que le décor fixe lui-même.
			$ePlantWithoutReference = new \plant\Plant([
				'name' => 'Espèce sans rattachement',
				'structure' => $eStructure,
				'reference' => new \reference\Plant(),
				'cycle' => \plant\Plant::ANNUAL,
			]);

			\plant\PlantLib::create($ePlantWithoutReference);

			$this->createItemSold($this->createProductSold($eStructure, $ePlantPrivate, $eUnit, 'Produit transformé', \product\Product::FOOD), $eUnit, $deliveredAt, 3.0, 3 * ($price + 80));
			$this->createItemSold($this->createProductSold($eStructure, $ePlantWithoutReference, $eUnit, 'Produit d\'une espèce sans rattachement'), $eUnit, $deliveredAt, 3.0, 3 * ($price + 90));

			$structures[] = $eStructure;

		}

		return $structures;

	}

	/**
	 * Un produit d'espèce de la structure, par le Lib. Sans `build()` : il vérifierait le nom, l'unité
	 * et les prix postés depuis le formulaire de produit, que le décor fixe lui-même.
	 */
	private function createProductSold(\structure\Structure $eStructure, \plant\Plant $ePlant, \product\Unit $eUnit, string $name, string $profile = \product\Product::PLANT): \product\Product {

		$eProduct = new \product\Product([
			'structure' => $eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => $profile,
			'name' => $name,
			'plant' => $ePlant,
			'unit' => $eUnit,
			'duplicateOf' => new \product\Product(),
			'vat' => 2,
			'organic' => \product\Product::NO,
			'qualities' => new \Set([]),
			'private' => TRUE,
			'privatePrice' => NULL,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

		\product\ProductLib::create($eProduct);

		return $eProduct;

	}

	/**
	 * Une ligne de vente livrée aux particuliers, que `$values` détourne d'un seul critère.
	 */
	private function createItemSold(\product\Product $eProduct, \product\Unit $eUnit, string $deliveredAt, float $number, float $price, array $values = []): \selling\Item {

		// Hors du Lib et de `build()`, sur une vente qui n'existe pas : `ItemLib` n'écrit une ligne que sous
		// une vente, dont il recalcule les totaux, et une vente livrée demande un client, puis un passage
		// d'état par ligne à écarter. Les ventes de la structure ne se lisent que dans `sellingItem` et
		// `product` (`selling\ItemLib::getPrivatePricesByPlant()`).
		$eItem = new \selling\Item($values + [
			'name' => $eProduct['name'],
			'sale' => new \selling\Sale(['id' => $this->getIdAbsent(\selling\Sale::model())]),
			'structure' => $eProduct['structure'],
			'type' => \selling\Item::PRIVATE,
			'profile' => \selling\Item::SALE,
			'product' => $eProduct,
			'organic' => \selling\Item::NO,
			'qualities' => new \Set([]),
			'unit' => $eUnit,
			'unitPrice' => round($price / $number, 2),
			'number' => $number,
			'price' => $price,
			'status' => \selling\Sale::DELIVERED,
			'deliveredAt' => $deliveredAt,
		]);

		\selling\Item::model()->insert($eItem);

		return $eItem;

	}

	/**
	 * Un identifiant qu'aucune ligne du modèle ne porte.
	 */
	private function getIdAbsent(\ModuleModel $mModule): int {
		return (int)$mModule->getValue(new \Sql('MAX(id)', 'int')) + 1;
	}

	private function getSalesKey(\structure\Structure $eStructure): string {
		return 'toolbox-composition-sales-'.$eStructure['id'].'-'.\Clock::date();
	}

	/**
	 * Pose les ventes d'une structure dans la clé du jour, et vide ce que l'exécution a gardé, que
	 * `getSales()` lirait avant la clé.
	 */
	private function setSales(\structure\Structure $eStructure, array $sales): void {

		\Cache::redis()->set($this->getSalesKey($eStructure), $sales, 86400);
		$this->structuresSeeded[] = $eStructure['id'];

		$this->resetSales();

	}

	private function clearSales(\structure\Structure $eStructure): void {

		\Cache::redis()->delete($this->getSalesKey($eStructure));

		$this->resetSales();

	}

	private function resetSales(): void {
		new \ReflectionProperty(CompositionLib::class, 'sales')->setValue(NULL, []);
	}

	/**
	 * La cascade lit d'abord les prix tapés sur les espèces du plan (lot M) : elle se lit sur un plan
	 * écrit, ici sans taille et avec les seules espèces données, que la transaction du test annule.
	 */
	/**
	 * Les espèces du plan, une par fiche de `$prices` (`[id de fiche => prix tapé ou NULL]`), toutes
	 * cochées : le prix tapé se range sous l'espèce du plan, que seule la source du plan connait
	 * (`CompositionLib::getSourceByPlan()`), et une espèce hors du plan n'y a pas d'unité.
	 */
	private function getSpecies(array $prices): \Collection {

		$cCompositionSpecies = new \Collection();

		foreach($prices as $plantId => $price) {
			$cCompositionSpecies[] = new CompositionSpecies([
				...CompositionSpecies::getPlantProperties(new \reference\Plant(['id' => $plantId])),
				'name' => NULL,
				'status' => CompositionSpecies::NATURAL,
				'windowWeeks' => NULL,
				'price' => $price,
			]);
		}

		return $cCompositionSpecies;

	}

	private function getPlan(\Collection $cCompositionSpecies = new \Collection()): CompositionPlan {

		$eCompositionPlan = new CompositionPlan([
			'structure' => $this->eStructure,
			'season' => self::SEASON,
			'reference' => CompositionPlan::COMMUNITY,
			'weeks' => [1],
			'cCompositionFormula' => new \Collection(),
			'cCompositionSpecies' => $cCompositionSpecies,
		]);

		CompositionPlanLib::create($eCompositionPlan);

		return $eCompositionPlan;

	}

	/**
	 * Pose les prix de la structure de test. Rend `FALSE`, en le disant, quand la base ne porte pas
	 * de quoi les poser : le test ne verrait alors rien.
	 */
	private function createFixture(): bool {

		$units = $this->source['units'];

		// Une espèce que le départ propose et dont le panier compte à la botte, qu'une cotation partagée
		// cote au kilo. La dev n'en porte pas toujours : la cotation se pose dans la transaction, hors de
		// `build()`, qui vérifierait le formulaire d'une cotation que le décor fixe lui-même.
		$plantsBunch = array_values(array_intersect(
			array_keys(array_filter($units, fn(array $unit) => $unit['fqn'] === 'bunch')),
			CompositionLib::getProposable(CompositionLib::getSeasonWeeks(), self::SEASON, $this->source)
		));

		// Une filière de Ouvretaferme hors plants, posée quand la base ne porte pas le référentiel des relevés.
		$eSector = $this->getSectorBase(\quotation\Sector::VEGETABLE);

		$eUnitKg = \product\Unit::model()
			->select(['id'])
			->whereStructure(NULL)
			->whereFqn('kg')
			->get();

		if($this->assertDecorPresent($plantsBunch !== [] and $eSector->notEmpty() and $eUnitKg->notEmpty(), 'une espèce proposée comptée à la botte, un secteur hors plants et l\'unité du kilo') === FALSE) {
			return FALSE;
		}

		$eQuotationKg = new \quotation\Quotation([
			'community' => NULL,
			'plant' => new \reference\Plant(['id' => min($plantsBunch)]),
			'name' => 'Cotation au kilo',
			'unit' => $eUnitKg,
			'aliases' => [],
			'seasonMonths' => [],
			'sector' => $eSector,
		]);

		\quotation\Quotation::model()->insert($eQuotationKg);

		$structuresUsed = array_merge(
			\quotation\Suggestion::model()->whereStructure('!=', NULL)->getColumn('structure')->getIds(),
			\quotation\Product::model()->getColumn('structure')->getIds()
		);

		if($this->assertDecorPresent(in_array(\structure\FixtureLib::F1, $structuresUsed) === FALSE, 'F1 sans mercuriale') === FALSE) {
			return FALSE;
		}

		// L'espèce de F1 qui renvoie à l'espèce cotée au kilo, que la ferme du décor ne cultive pas. Sans
		// `build()` : il vérifierait le nom et le cycle postés depuis le formulaire d'espèce, que le décor
		// fixe lui-même.
		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

		$ePlantForecast = new \plant\Plant([
			'name' => 'Espèce du prévisionnel',
			'structure' => $this->eStructure,
			'reference' => $eQuotationKg['plant'],
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\plant\PlantLib::create($ePlantForecast);

		$this->plantForecast = $eQuotationKg['plant']['id'];

		$this->setSales($this->eStructure, []);

		// Les cotations partagées dans l'unité du panier de leur espèce, hors plants, et celles de plants.
		[$cQuotationNursery, $cQuotationMarket] = $this->getQuotationsByUnit($units);

		// Une cotation de plants et deux de marché, posées dans la transaction quand la base n'en porte pas :
		// la copie publique ne porte pas le référentiel des relevés (`quotation\QuotationBaseFixture`).
		if($cQuotationNursery->empty() or $cQuotationMarket->count() < 2) {

			$plants = array_values(array_diff(array_keys($units), [$this->plantForecast]));
			sort($plants);

			foreach([\quotation\Sector::NURSERY, \quotation\Sector::VEGETABLE, \quotation\Sector::VEGETABLE] as $index => $sector) {
				$this->createQuotationBase('zzTest cotation '.$index, [], $sector, $units[$plants[$index]]['fqn'], new \reference\Plant(['id' => $plants[$index]]));
			}

			[$cQuotationNursery, $cQuotationMarket] = $this->getQuotationsByUnit($units);

		}

		$eQuotationNursery = $cQuotationNursery->first();
		$eQuotationDeclared = $cQuotationMarket->find(fn(\quotation\Quotation $e) => $e['plant']->is($eQuotationNursery['plant']) === FALSE, limit: 1);
		$eQuotationCatalog = $cQuotationMarket->find(fn(\quotation\Quotation $e) => in_array($e['plant']['id'], [$eQuotationNursery['plant']['id'], $eQuotationDeclared['plant']['id']]) === FALSE, limit: 1);

		$this->plantNursery = $eQuotationNursery['plant']['id'];
		$this->plantDeclared = $eQuotationDeclared['plant']['id'];
		$this->plantCatalog = $eQuotationCatalog['plant']['id'];
		// Candidate de la semaine 10, où le test lit sa ligne de référence : une espèce hors de sa
		// fenêtre n'a pas de prix à y lire.
		$this->plantNothing = min(array_diff(CompositionLib::getCandidates(10, self::SEASON, NULL, $this->source), [$this->plantNursery, $this->plantDeclared, $this->plantCatalog, $this->plantForecast]));

		foreach([
			[$eQuotationDeclared, '2099-01-05', '2099-03-31', 2.0],
			[$eQuotationDeclared, '2099-04-01', '2099-06-30', 3.0],
			[$eQuotationDeclared, '2099-06-01', '2099-09-30', 4.0],
			[$eQuotationKg, '2099-01-01', '2099-12-31', 7.0],
			[$eQuotationNursery, '2099-01-01', '2099-12-31', 0.5],
		] as [$eQuotation, $startsAt, $endsAt, $price]) {

			\quotation\SuggestionLib::create(new \quotation\Suggestion([
				'structure' => $this->eStructure,
				'quotation' => $eQuotation,
				'type' => \quotation\Suggestion::PRIVATE,
				'startsAt' => $startsAt,
				'endsAt' => $endsAt,
				'price' => $price,
			]));

		}

		// Des produits de la structure n'ont pas à exister : le prix se lit sur la ligne de
		// rattachement, et l'unicité `(product, quotation)` ne demande que des identifiants distincts.
		foreach([
			[$eQuotationDeclared, \quotation\Product::ACCEPTED, 9.0],
			[$eQuotationCatalog, \quotation\Product::ACCEPTED, 4.0],
			[$eQuotationCatalog, \quotation\Product::ACCEPTED, 5.0],
			[$eQuotationCatalog, \quotation\Product::REFUSED, 100.0],
		] as $index => [$eQuotation, $status, $price]) {

			\quotation\ProductLib::create(new \quotation\Product([
				'structure' => $this->eStructure,
				'product' => new \product\Product(['id' => 2000000000 + $index]),
				'quotation' => $eQuotation,
				'status' => $status,
				'catalogPricePrivate' => $price,
			]));

		}

		foreach([
			[\plant\Forecast::BUNCH, 1.8],
			[\plant\Forecast::KG, 9.99],
		] as [$unit, $price]) {

			// Sans `build()` : il vérifierait l'espèce, l'unité et le prix postés depuis le prévisionnel, que
			// le décor fixe lui-même. La part des particuliers est celle que le formulaire poste toujours
			// (`ForecastLib::create()` en tire celle des professionnels).
			\plant\ForecastLib::create(new \plant\Forecast([
				'structure' => $this->eStructure,
				'season' => self::SEASON,
				'plant' => $ePlantForecast,
				'unit' => $unit,
				'privatePart' => 100,
				'privatePrice' => $price,
			]));

		}

		return TRUE;

	}

	/**
	 * Les cotations partagées dans l'unité du panier de leur espèce, hors l'espèce du prévisionnel : [celles de
	 * plants, les autres].
	 */
	private function getQuotationsByUnit(array $units): array {

		$cQuotation = \quotation\Quotation::model()
			->select(['id', 'plant', 'unit', 'sector' => ['sector']])
			->whereCommunity(NULL)
			->wherePlant('IN', array_keys($units))
			->sort(['id' => SORT_ASC])
			->getCollection()
			->find(fn(\quotation\Quotation $e) => $e['unit']['id'] === $units[$e['plant']['id']]['unit'] and $e['plant']['id'] !== $this->plantForecast);

		return [
			$cQuotation->find(fn(\quotation\Quotation $e) => $e['sector']['sector'] === \quotation\Sector::NURSERY),
			$cQuotation->find(fn(\quotation\Quotation $e) => $e['sector']['sector'] !== \quotation\Sector::NURSERY),
		];

	}

}
?>
