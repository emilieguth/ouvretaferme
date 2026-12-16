<?php
namespace aggregate;

/**
 * Ce que les trois lectures de l'agrégé rendent à la composition, et ce qu'elles taisent.
 *
 * Elles sont la matière de la règle : un seuil mal appliqué ne se verrait à l'écran que par une
 * proposition plausible, jamais par une erreur. Chaque contrôle est donc écrit d'une seconde main,
 * en SQL, et chaque exclusion est éprouvée avec la preuve que la base de dev porte bien le cas
 * qu'elle doit écarter — sans quoi un contrôle qui ne trouve rien passerait pour réussi.
 *
 * 1. la disponibilité compte des **structures distinctes** et non des cultures, et le seuil de
 *    `SLOT_STRUCTURES_MIN` écarte réellement des couples que la base porte ;
 * 2. le palier d'altitude ne peut que rétrécir l'échantillon, jamais l'élargir ;
 * 3. la quantité de référence est la médiane haute du relevé, et le seuil porte sur des
 *    contributeurs distincts ;
 * 4. le prix reprend exactement les lignes en ligne de `aggregatePrice`, et laisse les autres ;
 * 5. le poids d'un mois dans les ventes d'une espèce n'existe que pour une case servie ; ses
 *    totaux, lus dans `SaleTotal`, comptent aussi les cases sous le seuil que `Sale` n'écrit pas, et
 *    un total absent vaut la somme des cases servies ; aucun total écrit ne laisse deviner, par
 *    différence, un reste de moins de structures que le seuil ;
 * 6. la modulation ne remplit que les paires que les paniers partagés ne mesurent pas, et une
 *    espèce sans poids pour le mois garde sa part à l'année ;
 * 7. une table des ventes vide rend, octet pour octet, la fréquence des seuls paniers partagés ;
 * 8. la version change à chaque publication des ventes, même à contenu égal, et se lit en une
 *    requête qui rend les cinq maximums que cinq lectures séparées rendraient.
 *
 * ⚠️ Ce que ce découpage ne voit pas : la justesse des centiles `low` et `high`, qui sont posés par
 * la passe de prix et seulement relus ici.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Elle fige un instantané (la passe
 * de prix tourne la nuit, et deux lectures d'un même test doivent voir les mêmes lignes), et elle
 * efface ce que les méthodes 5 à 8 écrivent dans `aggregateSale` et `aggregateSaleTotal`, la même base que les autres tables
 * de l'agrégé (`Module::beginTransaction()` compte par serveur).
 *
 * Lancement : dev/test package=aggregate file=CompositionSource
 */
class CompositionSourceTest extends \Test {

	public function setUp(): void {
		Cultivation::model()->beginTransaction();
	}

	public function tearDown(): void {
		Cultivation::model()->rollBack();
	}

	private function getDatabase(): string {
		return Cultivation::model()->getDatabase();
	}

	private function invoke(string $method, mixed ...$arguments): mixed {
		return new \ReflectionMethod(CompositionSourceLib::class, $method)->invoke(NULL, ...$arguments);
	}

	public function testAvailabilityCountsDistinctStructures(): void {

		$database = $this->getDatabase();

		$rows = Cultivation::model()->pdo()->select(
			'SELECT c.plant plant, j.w week, COUNT(DISTINCT c.structure) structures, COUNT(*) cultivations'
			.' FROM '.$database.'.aggregateCultivation c'
			.' JOIN JSON_TABLE(c.harvestWeeks, "$[*]" COLUMNS (w INT PATH "$")) j'
			.' WHERE c.online = 1'
			.' GROUP BY c.plant, j.w'
			.' HAVING structures >= '.CultivationSetting::SLOT_STRUCTURES_MIN
		)->fetchAll(\PDO::FETCH_ASSOC);

		$expected = [];
		$duplicated = 0;

		foreach($rows as $row) {

			$expected[(int)$row['week']][(int)$row['plant']] = (int)$row['structures'];

			if((int)$row['cultivations'] > (int)$row['structures']) {
				$duplicated++;
			}

		}

		if($duplicated === 0) {
			$this->assertFail('aucune structure de la base de dev ne récolte deux fois la même espèce la même semaine : le compte par structure ne se distinguerait pas du compte par culture');
			return;
		}

		$availabilityByWeek = CompositionSourceLib::getAvailabilityByWeek();

		foreach($expected as $week => $structuresByPlant) {
			ksort($structuresByPlant);
			$expected[$week] = $structuresByPlant;
		}

		foreach($availabilityByWeek as $week => $structuresByPlant) {
			ksort($structuresByPlant);
			$availabilityByWeek[$week] = $structuresByPlant;
		}

		ksort($expected);

		$this->assertEquals($expected, $availabilityByWeek, 'disponibilité, semaine par semaine');

	}

	public function testAvailabilityThresholdExcludes(): void {

		$database = $this->getDatabase();

		$rows = Cultivation::model()->pdo()->select(
			'SELECT c.plant plant, j.w week, COUNT(DISTINCT c.structure) structures'
			.' FROM '.$database.'.aggregateCultivation c'
			.' JOIN JSON_TABLE(c.harvestWeeks, "$[*]" COLUMNS (w INT PATH "$")) j'
			.' WHERE c.online = 1'
			.' GROUP BY c.plant, j.w'
			.' HAVING structures BETWEEN 1 AND '.(CultivationSetting::SLOT_STRUCTURES_MIN - 1)
		)->fetchAll(\PDO::FETCH_ASSOC);

		if($rows === []) {
			$this->assertFail('la base de dev n\'a aucun couple (espèce, semaine) sous le seuil : le contrôle ne verrait rien');
			return;
		}

		$availabilityByWeek = CompositionSourceLib::getAvailabilityByWeek();

		$leaked = [];

		foreach($rows as $row) {

			if(isset($availabilityByWeek[(int)$row['week']][(int)$row['plant']])) {
				$leaked[] = 'espèce '.$row['plant'].' en semaine '.$row['week'].' ('.$row['structures'].' structures)';
			}

		}

		$this->assertEquals([], $leaked, 'couples sous le seuil rendus quand même : '.implode(' · ', $leaked));

	}

	public function testAvailabilityAltitudeNarrows(): void {

		$availabilityByWeek = CompositionSourceLib::getAvailabilityByWeek();
		$band = array_key_first(CultivationSetting::ALTITUDES);
		$availabilityBand = CompositionSourceLib::getAvailabilityByWeek($band);

		$wider = [];

		foreach($availabilityBand as $week => $structuresByPlant) {

			foreach($structuresByPlant as $plantId => $structures) {

				if($structures > ($availabilityByWeek[$week][$plantId] ?? 0)) {
					$wider[] = 'espèce '.$plantId.' en semaine '.$week;
				}

			}

		}

		$this->assertEquals([], $wider, 'le palier « '.$band.' » élargit l\'échantillon : '.implode(' · ', $wider));
		$this->assertTrue(count($availabilityBand, COUNT_RECURSIVE) < count($availabilityByWeek, COUNT_RECURSIVE), 'le palier « '.$band.' » ne retire rien');

	}

	public function testQuantityMedianAndThreshold(): void {

		$database = $this->getDatabase();

		$rows = CompositionItem::model()->pdo()->select(
			'SELECT i.plant plant, i.unit unit, COUNT(DISTINCT c.contributor) contributors, GROUP_CONCAT(i.quantity ORDER BY i.quantity ASC) quantities'
			.' FROM '.$database.'.aggregateCompositionItem i'
			.' JOIN '.$database.'.aggregateComposition c ON c.id = i.composition'
			.' WHERE i.online = 1 AND i.quantity IS NOT NULL AND i.unit IS NOT NULL'
			.' GROUP BY i.plant, i.unit'
		)->fetchAll(\PDO::FETCH_ASSOC);

		$quantityByPlantUnit = CompositionSourceLib::getQuantityByPlantUnit();

		$below = 0;
		$wrong = [];

		foreach($rows as $row) {

			$plantId = (int)$row['plant'];
			$unitId = (int)$row['unit'];
			$rendered = $quantityByPlantUnit[$plantId][$unitId]['quantity'] ?? NULL;

			if((int)$row['contributors'] < CultivationSetting::SLOT_STRUCTURES_MIN) {

				$below++;

				if($rendered !== NULL) {
					$wrong[] = 'couple ('.$plantId.', '.$unitId.') sous le seuil et rendu';
				}

				continue;

			}

			// ⚠️ GROUP_CONCAT est tronqué à 1 024 octets : un couple qui dépasse est écarté du
			// contrôle plutôt que comparé à une médiane fausse.
			$quantities = array_map(floatval(...), explode(',', $row['quantities']));

			if(strlen($row['quantities']) >= 1000) {
				continue;
			}

			$median = $quantities[intdiv(count($quantities), 2)];
			$minimum = $quantities[intdiv(count($quantities), 10)];

			if($rendered === NULL or abs($rendered - $median) > 0.001) {
				$wrong[] = 'couple ('.$plantId.', '.$unitId.') : '.var_export($rendered, TRUE).' au lieu de '.$median;
			} else if(abs($quantityByPlantUnit[$plantId][$unitId]['minimum'] - $minimum) > 0.001) {
				$wrong[] = 'couple ('.$plantId.', '.$unitId.') : minimum '.$quantityByPlantUnit[$plantId][$unitId]['minimum'].' au lieu de '.$minimum;
			} else if($quantityByPlantUnit[$plantId][$unitId]['contributors'] !== (int)$row['contributors']) {
				$wrong[] = 'couple ('.$plantId.', '.$unitId.') : '.$quantityByPlantUnit[$plantId][$unitId]['contributors'].' contributeurs au lieu de '.$row['contributors'];
			}

		}

		if($below === 0) {
			$this->assertFail('la base de dev n\'a aucun couple (espèce, unité) sous le seuil de contributeurs : le contrôle ne verrait rien');
			return;
		}

		$this->assertEquals([], $wrong, 'quantités de référence : '.implode(' · ', $wrong));

	}

	/**
	 * La part d'une espèce dans les paniers partagés, recomptée en SQL : à la semaine, seules les
	 * paires au seuil de contributeurs sont rendues ; à l'année, toutes. Lue avant la modulation par
	 * les ventes, qui remplit justement les paires sous le seuil.
	 */
	public function testFrequencyAndThreshold(): void {

		$database = $this->getDatabase();

		$rows = CompositionItem::model()->pdo()->select(
			'SELECT c.week week, i.plant plant, COUNT(DISTINCT i.composition) items, COUNT(DISTINCT c.contributor) contributors, t.total total'
			.' FROM '.$database.'.aggregateCompositionItem i'
			.' JOIN '.$database.'.aggregateComposition c ON c.id = i.composition AND c.online = 1'
			.' JOIN (SELECT week, COUNT(*) total FROM '.$database.'.aggregateComposition WHERE online = 1 GROUP BY week) t ON t.week = c.week'
			.' WHERE i.online = 1'
			.' GROUP BY c.week, i.plant, t.total'
		)->fetchAll(\PDO::FETCH_ASSOC);

		$frequency = CompositionSourceLib::getCompositionFrequency();

		$below = 0;
		$wrong = [];

		foreach($rows as $row) {

			$week = (int)$row['week'];
			$plantId = (int)$row['plant'];
			$rendered = $frequency['byWeek'][$week][$plantId] ?? NULL;

			if((int)$row['contributors'] < CultivationSetting::SLOT_STRUCTURES_MIN) {

				$below++;

				if($rendered !== NULL) {
					$wrong[] = 'paire ('.$week.', '.$plantId.') sous le seuil et rendue';
				}

				continue;

			}

			$expected = (int)$row['items'] / (int)$row['total'];

			if($rendered === NULL or abs($rendered - $expected) > 0.000001) {
				$wrong[] = 'paire ('.$week.', '.$plantId.') : '.var_export($rendered, TRUE).' au lieu de '.$expected;
			}

		}

		if($below === 0 or count($rows) === $below) {
			$this->assertFail('la base de dev n\'a pas de paire des deux côtés du seuil : le contrôle ne verrait rien');
			return;
		}

		$this->assertEquals([], $wrong, 'part à la semaine : '.implode(' · ', $wrong));

		$years = CompositionItem::model()->pdo()->select(
			'SELECT i.plant plant, COUNT(DISTINCT i.composition) / (SELECT COUNT(*) FROM '.$database.'.aggregateComposition WHERE online = 1) share'
			.' FROM '.$database.'.aggregateCompositionItem i'
			.' JOIN '.$database.'.aggregateComposition c ON c.id = i.composition AND c.online = 1'
			.' WHERE i.online = 1'
			.' GROUP BY i.plant'
		)->fetchAll(\PDO::FETCH_KEY_PAIR);

		$this->assertEquals(count($years), count($frequency['byYear']), 'espèces à l\'année');

		$wrong = [];

		foreach($years as $plantId => $share) {

			if(abs(($frequency['byYear'][$plantId] ?? -1) - (float)$share) > 0.0001) {
				$wrong[] = $plantId;
			}

		}

		$this->assertEquals([], $wrong, 'part à l\'année : '.implode(', ', $wrong));

		// Une espèce est au panier ou n'y est pas : deux lignes du même panier (deux variétés, deux
		// unités) ne la comptent qu'une fois. Le contrôle n'éprouve ce cas que si la base en porte.
		$doubles = (int)CompositionItem::model()->pdo()->select(
			'SELECT COUNT(*) FROM (SELECT i.composition FROM '.$database.'.aggregateCompositionItem i'
			.' JOIN '.$database.'.aggregateComposition c ON c.id = i.composition AND c.online = 1'
			.' WHERE i.online = 1 GROUP BY i.composition, i.plant HAVING COUNT(*) > 1) d'
		)->fetchColumn();

		if($doubles === 0) {
			$this->assertFail('la base de dev n\'a aucun panier qui porte une espèce sur deux lignes : le contrôle ne verrait rien');
			return;
		}

		$over = [];

		foreach($frequency['byWeek'] as $week => $shares) {
			foreach($shares as $plantId => $share) {
				if($share > 1) {
					$over[] = '('.$week.', '.$plantId.') '.round($share, 2);
				}
			}
		}

		$this->assertEquals([], $over, 'part au-dessus de 1 sur '.$doubles.' paniers qui portent une espèce deux fois : '.implode(' · ', $over));

	}

	/**
	 * Le poids d'un mois sur des cases semées, passées par la projection, dont les totaux se
	 * calculent à la main. Dix structures servent chaque case servie ; deux groupes de neuf autres,
	 * A et B, portent les cases sous le seuil.
	 *
	 * - Janvier n'a aucune case sous le seuil : pas de total écrit, il vaut ses cases servies, 400 €.
	 * - Février porte 500 € sous le seuil, du seul groupe A : son reste ne passe pas le seuil, le total
	 *   n'est pas écrit et vaut ses cases servies, 100 €.
	 * - L'espèce 1 porte 400 € sous le seuil, des groupes A et B, 18 structures : son total est écrit,
	 *   500 €. L'espèce 2 n'a pas de reste et vaut ses cases servies, 400 €.
	 * - L'année porte les mêmes 18 structures en reste : son total est écrit, 1 100 €.
	 */
	public function testSaleSeasonalityWeights(): void {

		$groupA = range(11, 19);
		$groupB = range(20, 28);

		$this->seedSales([
			[1, 1, 100.0],
			[1, 2, 300.0, $groupA],
			[1, 3, 100.0, $groupB],
			[2, 1, 300.0],
			[2, 2, 100.0],
			[3, 2, 200.0, $groupA],
		]);

		$this->assertEquals(['1-1', '2-1', '2-2'], array_keys($this->getSales()), 'seules les cases servies sont écrites');
		$this->assertEquals(['année' => 1100.0, 'espèce 1' => 500.0], $this->getTotals(), 'seuls les totaux dont le reste passe le seuil sont écrits');

		$seasonality = $this->invoke('getSaleSeasonality');

		$this->assertEquals([1, 2], array_keys($seasonality), 'seules les espèces qui ont une case servie ont un poids');
		$this->assertEquals([1], array_keys($seasonality[1]), 'une case sous le seuil n\'a pas de poids, même pour une espèce qui en a un autre mois');

		// (100 / 400) / (500 / 1 100), (300 / 400) / (400 / 1 100), (100 / 100) / (400 / 1 100).
		$this->assertEquals(0.55, round($seasonality[1][1], 6), 'poids de l\'espèce 1 en janvier, sur le total écrit de l\'espèce');
		$this->assertEquals(2.0625, round($seasonality[2][1], 6), 'poids de l\'espèce 2 en janvier, sur les cases servies de l\'espèce et du mois');
		$this->assertEquals(2.75, round($seasonality[2][2], 6), 'poids de l\'espèce 2 en février, sur les seules cases servies du mois, son total n\'étant pas écrit');

	}

	/**
	 * Sur la table de dev, chaque total écrit laisse un reste d'au moins le seuil de structures, et
	 * chaque total absent est remplacé à la lecture par la somme des cases servies : rien ne se
	 * déduit par différence qui réunisse moins de structures que le seuil.
	 */
	public function testNoTotalRevealsARemainderBelowThreshold(): void {

		\selling\SaleProjectionLib::project();

		$cells = new \ReflectionMethod(\selling\SaleProjectionLib::class, 'getCells')->invoke(NULL, \selling\PriceProjectionLib::getStructureIds());
		$structuresTotal = new \ReflectionMethod(\selling\SaleProjectionLib::class, 'countStructures')->invoke(NULL, $cells);

		$remainders = [];

		foreach($cells as $plantId => $months) {
			foreach($months as $month => $cell) {
				if(Sale::model()->wherePlant($plantId)->whereMonth($month)->exists() === FALSE) {
					$remainders['espèce '.$plantId] = ($remainders['espèce '.$plantId] ?? []) + $cell['structureIds'];
					$remainders['mois '.$month] = ($remainders['mois '.$month] ?? []) + $cell['structureIds'];
					$remainders['année'] = ($remainders['année'] ?? []) + $cell['structureIds'];
				}
			}
		}

		$totals = $this->getTotals();

		if(count(array_filter(array_keys($totals), fn(string $label) => str_starts_with($label, 'espèce '))) === 0) {
			$this->assertFail('la base de dev n\'a aucun total d\'espèce écrit : le contrôle ne verrait rien');
			return;
		}

		$below = [];

		foreach(array_keys($totals) as $label) {

			$contributors = count($remainders[$label] ?? []);

			if(
				$contributors < CultivationSetting::SLOT_STRUCTURES_MIN or
				$contributors * 100 / $structuresTotal < CultivationSetting::SLOT_STRUCTURES_SHARE_MIN
			) {
				$below[] = $label.' ('.$contributors.' structures)';
			}

		}

		$this->assertEquals([], $below, 'totaux écrits dont le reste est sous le seuil');

		$months = array_filter(array_keys($totals), fn(string $label) => str_starts_with($label, 'mois '));
		$this->assertEquals(12, count($months), 'les douze mois de la base de dev ont un reste au-dessus du seuil, donc un total écrit');

		$sales = [];

		foreach(Sale::model()->select(['plant', 'amount'])->getCollection() as $eSale) {
			$sales['espèce '.$eSale['plant']['id']] = ($sales['espèce '.$eSale['plant']['id']] ?? 0.0) + $eSale['amount'];
		}

		$read = $this->invoke('getSaleSeasonality');
		$missing = array_diff_key($sales, $totals);

		if($missing === []) {
			$this->assertFail('la base de dev n\'a aucune espèce servie sans total : la reprise par les cases servies ne se verrait pas');
			return;
		}

		$this->assertEquals(array_keys($sales), array_map(fn(int $plantId) => 'espèce '.$plantId, array_keys($read)), 'une espèce sans total garde son poids');

	}

	/**
	 * La modulation sur une fréquence et une saisonnalité semées, à la semaine 10 (mars) et à la
	 * semaine 15 (avril).
	 */
	public function testApplySeasonalityFillsOnlyMissingPairs(): void {

		$march = CultivationProjectionLib::getMonth(10);
		$april = CultivationProjectionLib::getMonth(15);

		if($march === $april) {
			$this->assertFail('les semaines 10 et 15 tombent dans le même mois : le contrôle ne distinguerait pas deux mois');
			return;
		}

		$frequency = [
			'byWeek' => [10 => [1 => 0.5]],
			'byYear' => [1 => 0.3, 2 => 0.2, 3 => 0.1, 4 => 0.4],
		];

		$seasonality = [
			1 => [$march => 2.0],
			2 => [$march => 1.5],
			4 => [$april => 6.0],
			5 => [$march => 3.0],
		];

		$modulated = $this->invoke('applySeasonality', $frequency, $seasonality);

		$this->assertEquals(0.5, $modulated['byWeek'][10][1], 'une part mesurée par les paniers partagés est gardée telle quelle');
		$this->assertEquals(0.3, round($modulated['byWeek'][10][2], 6), 'une paire sans part mesurée vaut la part à l\'année fois le poids du mois');
		$this->assertFalse(isset($modulated['byWeek'][10][3]), 'une espèce sans saison de vente reste plate à l\'année');
		$this->assertFalse(isset($modulated['byWeek'][10][4]), 'une espèce sans poids pour ce mois reste plate à l\'année ce mois-là');
		$this->assertEquals(2.4, round($modulated['byWeek'][15][4], 6), 'une part modulée peut dépasser 1');
		$this->assertFalse(isset($modulated['byWeek'][10][5]), 'une espèce absente des paniers partagés n\'entre pas par les ventes');
		$this->assertEquals($frequency['byYear'], $modulated['byYear'], 'la part à l\'année ne change pas');

		$weeksExpected = array_values(array_filter(range(1, 52), fn(int $week) => CultivationProjectionLib::getMonth($week) === $march));
		$weeksFound = array_keys(array_filter($modulated['byWeek'], fn(array $shares) => isset($shares[2])));
		sort($weeksFound);

		$this->assertEquals($weeksExpected, $weeksFound, 'l\'espèce 2 est modulée sur toutes les semaines de mars et seulement celles-là');

	}

	/**
	 * Sans vente publiée, la lecture rend la fréquence des seuls paniers partagés, à l'octet près ;
	 * avec la table de dev, elle en diffère, ce qui prouve que la comparaison sait distinguer.
	 */
	public function testEmptySalesLeaveFrequencyUnchanged(): void {

		$composition = serialize(CompositionSourceLib::getCompositionFrequency());

		if(Sale::model()->count() === 0) {
			$this->assertFail('la base de dev n\'a aucune case des ventes : jouer selling\SaleProjectionLib::project(), sans quoi le contrôle ne distingue rien');
			return;
		}

		$this->assertDiffer($composition, serialize(CompositionSourceLib::getFrequency()), 'avec des ventes en ligne, la fréquence doit être modulée');

		$this->seedSales([]);

		$this->assertEquals($composition, serialize(CompositionSourceLib::getFrequency()), 'sans vente, la fréquence est celle des paniers partagés');

	}

	/**
	 * Une publication change la version même quand elle rend les mêmes cases : c'est ce qui garantit
	 * qu'une version gardée en cache n'a jamais été remplacée.
	 */
	public function testVersionFollowsSales(): void {

		$rows = [[1, 1, 10.0]];

		$this->seedSales($rows);
		$first = CompositionSourceLib::getVersion();

		$this->seedSales($rows);
		$second = CompositionSourceLib::getVersion();

		$this->assertDiffer($first, $second, 'une seconde publication des mêmes cases change la version');

		$this->assertEquals($second, CompositionSourceLib::getVersion(), 'sans publication, la version ne bouge pas');

	}

	/**
	 * La version se lit en une requête (chantier Performances des paniers, P5), et rend exactement
	 * les cinq maximums que cinq lectures séparées rendraient : le plus grand `id` en ligne de chaque
	 * table publiée par projection, le plus grand `id` de `Sale`. Le contrôle est écrit en SQL, d'une
	 * seconde main, et la publication préalable garantit que `Sale` n'est pas vide, donc que le
	 * dernier terme compare un nombre et non deux chaînes vides.
	 */
	public function testVersionReadsOnce(): void {

		$this->seedSales([[1, 1, 10.0]]);

		$database = $this->getDatabase();
		$pdo = Cultivation::model()->pdo();

		$expected = [];

		foreach([Cultivation::model(), Composition::model(), CompositionItem::model(), Price::model()] as $mModule) {
			$expected[] = $pdo->select('SELECT MAX(id) value FROM '.$database.'.'.$mModule->getTable().' WHERE online = 1')->fetch()['value'];
		}

		$expected[] = $pdo->select('SELECT MAX(id) value FROM '.$database.'.'.Sale::model()->getTable())->fetch()['value'];

		$this->assertDiffer(NULL, end($expected), 'la publication a écrit des ventes');

		$queries = $this->countQueries(function() use(&$version) {
			$version = CompositionSourceLib::getVersion();
		});

		$this->assertEquals(implode('-', $expected), $version, 'la version rend les cinq maximums lus séparément');
		$this->assertEquals(1, $queries, 'la version se lit en une requête');

	}

	/**
	 * Le prix d'ouverture d'un plan : la médiane haute des valeurs de panier en ligne, à l'euro.
	 */
	public function testBasketPriceMedian(): void {

		$database = $this->getDatabase();

		$values = array_map(floatval(...), CompositionItem::model()->pdo()->select(
			'SELECT value FROM '.$database.'.aggregateComposition WHERE online = 1 AND value IS NOT NULL ORDER BY value ASC'
		)->fetchAll(\PDO::FETCH_COLUMN));

		if($values === []) {
			$this->assertFail('la base de dev n\'a aucun panier partagé valorisé : le contrôle ne verrait rien');
			return;
		}

		$this->assertEquals((int)round($values[intdiv(count($values), 2)]), CompositionSourceLib::getBasketPriceMedian(), 'prix médian');

		// Les trois repères encadrent la médiane dans l'ordre : un indice inversé rendrait un
		// premier quartile au-dessus du troisième sans que la médiane, elle, ne bouge.
		$this->assertEquals([
			'low' => (int)round($values[intdiv(count($values), 4)]),
			'median' => (int)round($values[intdiv(count($values), 2)]),
			'high' => (int)round($values[intdiv(3 * count($values), 4)]),
		], CompositionSourceLib::getBasketPriceQuartiles(), 'quartiles du prix');

	}

	public function testPriceMirrorsOnlineRows(): void {

		$database = $this->getDatabase();

		$counts = Price::model()->pdo()->select(
			'SELECT SUM(online = 1) online, SUM(online = 0) offline FROM '.$database.'.aggregatePrice'
		)->fetch(\PDO::FETCH_ASSOC);

		if((int)$counts['online'] === 0) {
			$this->assertFail('la base de dev n\'a aucun prix en ligne : le contrôle ne verrait rien');
			return;
		}

		$priceByWeek = CompositionSourceLib::getPriceByWeek();

		$cells = 0;

		foreach($priceByWeek as $priceByPlant) {

			foreach($priceByPlant as $priceByUnit) {
				$cells += count($priceByUnit);
			}

		}

		$this->assertEquals((int)$counts['online'], $cells, 'prix rendus');

		if((int)$counts['offline'] === 0) {
			$this->assertFail('la base de dev n\'a aucun prix hors ligne : rien ne prouve que le filtre écarte');
			return;
		}

		$row = Price::model()->pdo()->select(
			'SELECT week, plant, unit FROM '.$database.'.aggregatePrice WHERE online = 0 LIMIT 1'
		)->fetch(\PDO::FETCH_ASSOC);

		$this->assertFalse(
			isset($priceByWeek[(int)$row['week']][(int)$row['plant']][(int)$row['unit']]),
			'un prix hors ligne est rendu : semaine '.$row['week'].', espèce '.$row['plant'].', unité '.$row['unit']
		);

	}

	/**
	 * Remplace les tables des ventes, dans la transaction du test, par ce qu'une projection écrirait
	 * de cases `[espèce, mois, montant en euros, structures]`. Sans structures, la case réunit les dix
	 * premières, juste assez pour passer le seuil.
	 */
	private function seedSales(array $rows): void {

		$cells = [];

		foreach($rows as $row) {
			[$plantId, $month, $amount] = $row;
			$cells[$plantId][$month] = [
				'amount' => (int)round($amount * 10000),
				'structureIds' => array_fill_keys($row[3] ?? range(1, CultivationSetting::SLOT_STRUCTURES_MIN), TRUE),
			];
		}

		$projection = fn(string $method, mixed ...$arguments) => new \ReflectionMethod(\selling\SaleProjectionLib::class, $method)->invoke(NULL, ...$arguments);

		$projection('publish', $projection('getSales', $cells), $projection('getTotals', $cells));

	}

	/**
	 * Les totaux écrits, `['année' | 'mois <n>' | 'espèce <id>' => montant]`.
	 */
	private function getTotals(): array {

		$totals = [];

		foreach(SaleTotal::model()->select(['plant', 'month', 'amount'])->getCollection() as $eSaleTotal) {

			if($eSaleTotal['plant']->notEmpty()) {
				$label = 'espèce '.$eSaleTotal['plant']['id'];
			} else if($eSaleTotal['month'] !== NULL) {
				$label = 'mois '.$eSaleTotal['month'];
			} else {
				$label = 'année';
			}

			$totals[$label] = $eSaleTotal['amount'];

		}

		ksort($totals);

		return $totals;

	}

	/**
	 * Les cases écrites, `['espèce-mois' => montant]`.
	 */
	private function getSales(): array {

		$sales = [];

		foreach(Sale::model()->select(['plant', 'month', 'amount'])->getCollection() as $eSale) {
			$sales[$eSale['plant']['id'].'-'.$eSale['month']] = $eSale['amount'];
		}

		ksort($sales);

		return $sales;

	}

}
?>
