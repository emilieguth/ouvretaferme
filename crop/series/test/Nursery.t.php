<?php
namespace series;

/**
 * Ce que la Pépinière compte (`NurseryLib::getWeeks()`) et ce que sa page retient de l'adresse (`series/nursery`).
 *
 * Le décor est monté dans la transaction de la méthode : des séries en planches de 100 m, 2 rangs à 25 cm, soit
 * 800 plants par culture, élevées en plants, avec un semis en pépinière et, selon le cas, une plantation. Une plaque
 * de 104 trous porte 7,7 plateaux de ces 800 plants, 8 arrondis, une plaque de 112 trous 7,2, 8 arrondis.
 *
 * Les semaines sont celles d'une saison de la structure hôte que rien d'autre n'occupe : la structure du décor n'a
 * ni intervention ni série hors de celles des cas.
 *
 * Lancement : dev/test package=series file=Nursery
 */
class NurseryTest extends SeriesFixtureTest {

	/**
	 * La lecture des interventions charge le matériel de la structure dans un cache du processus, que la transaction
	 * annulée ne vide pas : un cas suivant y chercherait en vain la plaque qu'il crée.
	 */
	public function tearDown(): void {

		$this->resetToolCache();

		parent::tearDown();

	}

	/**
	 * Une saison sans semis en pépinière n'a ni semaine, ni plaque, ni semaine choisie.
	 */
	public function testEmptySeason(): void {

		$nursery = NurseryLib::getWeeks($this->eStructure, $this->getSeason());

		$this->assertEquals([], $nursery['weeks'], 'aucune semaine occupée');
		$this->assertTrue($nursery['cCultivation']->empty(), 'aucune culture');
		$this->assertTrue($nursery['cTool']->empty(), 'aucune plaque');
		$this->assertEquals(NULL, $nursery['busiest'], 'aucune semaine choisie');

		$this->assertEquals(0, $this->runPage($this->getSeason(), [])->nSeries, 'la page attend les séries de la saison');

	}

	/**
	 * La pépinière d'une année porte tout ce qui y est de janvier à décembre, quelle que soit la saison de la série :
	 * une série de la saison suivante semée à l'automne y entre, une série de la saison semée l'année d'avant n'en
	 * garde que ses semaines de janvier, et une sortie avant janvier n'y est pas.
	 */
	public function testCalendarYear(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$season = $this->getSeason();
		$eToolTray = $this->createTray(104);

		$eCultivationNext = $this->createNursery($season.'-W50', [$eToolTray], ($season + 1).'-W03', season: $season + 1);
		$eCultivationAcross = $this->createNursery(($season - 1).'-W51', [$eToolTray], $season.'-W02', season: $season);
		$eCultivationBefore = $this->createNursery(($season - 1).'-W40', [$eToolTray], $season.'-W01', season: $season);

		$nursery = NurseryLib::getWeeks($this->eStructure, $season);

		$this->assertEquals([$eCultivationNext['id'], $eCultivationAcross['id']], $nursery['cCultivation']->getKeys(), 'la série de la saison suivante entre, la sortie avant janvier n\'y est pas');
		$this->assertEquals([$season.'-W01', $season.'-W50', $season.'-W51', $season.'-W52'], array_slice(array_keys($nursery['weeks']), 0, 4), 'seules les semaines de l\'année comptent');
		$this->assertEquals($season.'-W'.getWeeksInYear($season), array_key_last($nursery['weeks']), 'jusqu\'à la dernière semaine de l\'année');

		$nursery = NurseryLib::getWeeks($this->eStructure, $season + 1);

		$this->assertTrue($nursery['cCultivation']->offsetExists($eCultivationNext['id']), 'la même série dans l\'année de sa saison');
		$this->assertEquals([($season + 1).'-W01', ($season + 1).'-W02'], array_keys($nursery['weeks']), 'pour ses semaines de janvier');

		// Une semaine d'une autre année que celle de la page porte son année, celles de l'année non
		$html = $this->render($this->runPage($season, ['week' => $season.'-W51']));

		$this->assertTrue(str_contains($html, s("À planter en {week}", ['week' => s("s{week}, {year}", ['week' => 3, 'year' => $season + 1])])), 'la plantation de l\'année suivante porte son année');
		$this->assertTrue(str_contains($html, s("semée en {week}", ['week' => s("s{value}", 50)]).'&nbsp;·'), 'le semis de l\'année de la page, sans année');

		$html = $this->render($this->runPage($season, ['week' => $season.'-W01']));

		$this->assertTrue(str_contains($html, s("semée en {week}", ['week' => s("s{week}, {year}", ['week' => 51, 'year' => $season - 1])])), 'le semis de l\'année d\'avant porte son année');

	}

	/**
	 * Une culture entre en pépinière la semaine de son semis et en sort la semaine de sa plantation, qui n'est plus
	 * comptée.
	 */
	public function testPlantation(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);
		$eCultivation = $this->createNursery($this->week(10), [$eToolTray], $this->week(14));

		$nursery = NurseryLib::getWeeks($this->eStructure, $this->getSeason());
		$eCultivationRead = $nursery['cCultivation'][$eCultivation['id']];

		$this->assertEquals([$this->week(10), $this->week(14), 'plantation'], [$eCultivationRead['nurseryStart'], $eCultivationRead['nurseryEnd'], $eCultivationRead['nurseryEndKind']], 'entrée au semis, sortie à la plantation');
		$this->assertEquals([800, 8], [$eCultivationRead['youngPlants'], $eCultivationRead['trays']], '800 plants sur 8 plateaux de 104');
		$this->assertEquals([$this->week(10), $this->week(11), $this->week(12), $this->week(13)], array_keys($nursery['weeks']), 'la semaine de plantation n\'est plus en pépinière');
		$this->assertEquals(['trays' => [$eToolTray['id'] => 8], 'cultivations' => 1, 'without' => 0], $nursery['weeks'][$this->week(13)], 'la dernière semaine porte ses plateaux');
		$this->assertEquals([$eToolTray['id']], $nursery['cTool']->getKeys(), 'la plaque employée');
		$this->assertEquals(8, $nursery['cTool'][$eToolTray['id']]['peak'], 'son plus fort nombre de plateaux');

	}

	/**
	 * Sans plantation, la culture reste la durée médiane de son espèce sur les saisons précédentes, un écart hors
	 * des bornes n'y entrant pas, et 4 semaines sans historique.
	 */
	public function testMedianAndDefault(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);

		$ePlantHistory = $this->createPlant();
		$previous = $this->getSeason() - 1;

		$this->createNursery($previous.'-W10', [$eToolTray], $previous.'-W16', $ePlantHistory, $previous);
		$this->createNursery($previous.'-W10', [$eToolTray], $previous.'-W18', $ePlantHistory, $previous);
		$this->createNursery($previous.'-W10', [$eToolTray], $previous.'-W20', $ePlantHistory, $previous);
		// 30 semaines : au-delà de SEEDLING_GAP_MAX, une saisie contradictoire
		$this->createNursery($previous.'-W10', [$eToolTray], $previous.'-W40', $ePlantHistory, $previous);

		$eCultivationMedian = $this->createNursery($this->week(10), [$eToolTray], NULL, $ePlantHistory);
		$eCultivationDefault = $this->createNursery($this->week(10), [$eToolTray], NULL);

		$cCultivation = NurseryLib::getWeeks($this->eStructure, $this->getSeason())['cCultivation'];

		$this->assertEquals([$this->week(18), 'median'], [$cCultivation[$eCultivationMedian['id']]['nurseryEnd'], $cCultivation[$eCultivationMedian['id']]['nurseryEndKind']], 'la médiane de 6, 8 et 10 semaines');
		$this->assertEquals([$this->week(14), 'default'], [$cCultivation[$eCultivationDefault['id']]['nurseryEnd'], $cCultivation[$eCultivationDefault['id']]['nurseryEndKind']], '4 semaines sans historique');

	}

	/**
	 * Une culture sans plaque, et une culture dont aucune tranche ne connaît ses plants, sont comptées sans plateau.
	 */
	public function testWithout(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);

		$eCultivationNoTool = $this->createNursery($this->week(10), [], $this->week(12));
		$eCultivationNoPlants = $this->createNursery($this->week(10), [$eToolTray], $this->week(12), plants: FALSE);

		$nursery = NurseryLib::getWeeks($this->eStructure, $this->getSeason());

		$this->assertEquals(['trays' => [], 'cultivations' => 2, 'without' => 2], $nursery['weeks'][$this->week(10)], 'deux cultures sans plateau');

		$eCultivationRead = $nursery['cCultivation'][$eCultivationNoTool['id']];
		$this->assertEquals([TRUE, NULL, 800], [$eCultivationRead['eToolTray']->empty(), $eCultivationRead['trays'], $eCultivationRead['youngPlants']], 'sans plaque, les plants restent connus');

		$eCultivationRead = $nursery['cCultivation'][$eCultivationNoPlants['id']];
		$this->assertEquals([TRUE, NULL, NULL], [$eCultivationRead['eToolTray']->is($eToolTray), $eCultivationRead['trays'], $eCultivationRead['youngPlants']], 'sans plants, la plaque reste connue');

		$this->assertTrue($nursery['cTool']->empty(), 'aucune plaque n\'est employée');
		$this->assertEquals($this->week(10), $nursery['busiest'], 'sans plateau, la première semaine occupée');

	}

	/**
	 * Les plateaux sont ceux de la première plaque dans l'ordre où l'intervention porte son matériel, posé ici à
	 * rebours des identifiants : les suivantes sont des plaques possibles.
	 */
	public function testFirstTray(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTrayFirst = $this->createTray(104);
		$eToolTraySecond = $this->createTray(112);

		$eCultivation = $this->createNursery($this->week(10), [$eToolTraySecond, $eToolTrayFirst], $this->week(12));

		$nursery = NurseryLib::getWeeks($this->eStructure, $this->getSeason());
		$eCultivationRead = $nursery['cCultivation'][$eCultivation['id']];

		$this->assertTrue($eCultivationRead['eToolTray']->is($eToolTraySecond), 'la plaque posée en premier');
		$this->assertEquals([$eToolTrayFirst['id']], $eCultivationRead['cToolTrayOther']->getKeys(), 'l\'autre plaque, possible');
		$this->assertEquals([$eToolTraySecond['id'] => 8], $nursery['weeks'][$this->week(10)]['trays'], 'seuls ses plateaux comptent');

	}

	/**
	 * Chaque culture est arrondie au plateau entier avant la somme : deux cultures de 7,2 plateaux en occupent 16,
	 * pas 15.
	 */
	public function testRounding(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(112);

		$this->createNursery($this->week(10), [$eToolTray], $this->week(12));
		$this->createNursery($this->week(10), [$eToolTray], $this->week(12));

		$nursery = NurseryLib::getWeeks($this->eStructure, $this->getSeason());

		$this->assertEquals([$eToolTray['id'] => 16], $nursery['weeks'][$this->week(10)]['trays'], '8 + 8 plateaux');

	}

	/**
	 * Un second semis de la même culture ne la date pas et n'apporte pas son matériel : le premier compte.
	 */
	public function testSecondSowing(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);
		$eToolTrayOther = $this->createTray(112);

		$eCultivation = $this->createNursery($this->week(10), [$eToolTray], $this->week(14));
		$this->createTaskSeedling($eCultivation, [$eToolTrayOther], $this->week(12));

		$nursery = NurseryLib::getWeeks($this->eStructure, $this->getSeason());
		$eCultivationRead = $nursery['cCultivation'][$eCultivation['id']];

		$this->assertEquals($this->week(10), $eCultivationRead['nurseryStart'], 'le premier semis date l\'entrée');
		$this->assertTrue($eCultivationRead['eToolTray']->is($eToolTray), 'la plaque du premier semis');
		$this->assertEquals(1, $nursery['weeks'][$this->week(12)]['cultivations'], 'la culture n\'est comptée qu\'une fois');

	}

	/**
	 * La semaine choisie par défaut porte le plus de plateaux, la plus tôt à égalité.
	 */
	public function testBusiest(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);

		$this->createNursery($this->week(10), [$eToolTray], $this->week(12));
		$this->createNursery($this->week(20), [$eToolTray], $this->week(22));

		$this->assertEquals($this->week(10), NurseryLib::getWeeks($this->eStructure, $this->getSeason())['busiest'], 'à égalité, la plus tôt');

		$this->createNursery($this->week(21), [$eToolTray], $this->week(22));

		$this->assertEquals($this->week(21), NurseryLib::getWeeks($this->eStructure, $this->getSeason())['busiest'], 'la plus chargée');

	}

	/**
	 * Un plateau enregistré sans taille prend 60 × 40 cm, et sa place se compte en m² comme celle des autres.
	 */
	public function testPlaceWithTheDefaultSize(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);
		$this->createNursery($this->week(10), [$eToolTray], $this->week(12));

		$nursery = NurseryLib::getWeeks($this->eStructure, $this->getSeason());
		$place = NurseryLib::getPlace($nursery, 10);

		// 60 × 40 cm, 0,24 m² ; 8 plateaux, 1,92 m²
		$this->assertEquals([\work\Tool::TRAY_LENGTH_DEFAULT, \work\Tool::TRAY_WIDTH_DEFAULT], [$eToolTray['routineValue']['length'], $eToolTray['routineValue']['width']], 'la taille par défaut');
		$this->assertEquals([$nursery['busiest'], 1.92, []], [$place['busiest'], $place['values'][$this->week(10)], $place['short']], 'la place de la semaine, et aucune semaine où la place manque');
		$this->assertEquals(1.92, $nursery['cCultivation']->first()['area'], 'la place de la culture');

	}

	/**
	 * Deux plateaux de tailles différentes : la semaine la plus chargée en m² n'est plus celle des plateaux. La surface
	 * de la pépinière dit les semaines où la place manque.
	 */
	public function testPlaceInArea(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		// 53 × 31 cm, 0,1643 m² ; 8 plateaux, 1,31 m². 20 × 10 cm, 0,02 m² ; 16 plateaux, 0,32 m²
		$eToolLarge = $this->createTray(104, ['length' => 53, 'width' => 31]);
		$eToolSmall = $this->createTray(112, ['length' => 20, 'width' => 10]);

		$this->createNursery($this->week(10), [$eToolLarge], $this->week(12));
		$this->createNursery($this->week(20), [$eToolSmall], $this->week(22));
		$this->createNursery($this->week(20), [$eToolSmall], $this->week(22));

		$nursery = NurseryLib::getWeeks($this->eStructure, $this->getSeason());
		$this->assertEquals($this->week(20), $nursery['busiest'], 'en plateaux, la semaine des deux cultures');

		$place = NurseryLib::getPlace($nursery, NULL);
		$this->assertEquals([1.31, 0.32], [$place['values'][$this->week(10)], $place['values'][$this->week(20)]], 'la place de chaque semaine');
		$this->assertEquals($this->week(10), $place['busiest'], 'en m², la semaine des grands plateaux');
		$this->assertEquals([], $place['short'], 'sans surface, aucune semaine où la place manque');

		$areas = [];
		foreach($nursery['cCultivation'] as $eCultivation) {
			$areas[] = $eCultivation['area'];
		}
		sort($areas);
		$this->assertEquals([0.16, 0.16, 1.31], $areas, 'chaque culture et sa place');

		$place = NurseryLib::getPlace($nursery, 1);
		$this->assertTrue(in_array($this->week(10), $place['short'], TRUE), 'au-dessus de la surface');
		$this->assertFalse(in_array($this->week(20), $place['short'], TRUE), 'sous la surface');

		$this->assertEquals([], NurseryLib::getPlace($nursery, 2)['short'], 'une surface assez grande');

		$this->assertEquals(
			[[$this->week(2), $this->week(4)], [$this->week(6), $this->week(6)]],
			NurseryLib::getRuns([$this->week(2), $this->week(3), $this->week(4), $this->week(6)]),
			'les semaines où la place manque, en suites'
		);

	}

	/**
	 * La liste de la semaine choisie : les cultures présentes, rangées par semaine de sortie.
	 */
	public function testGroups(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);

		$eCultivationLate = $this->createNursery($this->week(10), [$eToolTray], $this->week(16));
		$eCultivationEarly = $this->createNursery($this->week(11), [$eToolTray], $this->week(13));
		$this->createNursery($this->week(13), [$eToolTray], $this->week(15));

		$cCultivation = NurseryLib::getWeeks($this->eStructure, $this->getSeason())['cCultivation'];
		$groups = NurseryLib::getGroups($cCultivation, $this->week(12));

		$this->assertEquals([$this->week(13), $this->week(16)], array_keys($groups), 'par semaine de sortie, la plus proche d\'abord');
		$this->assertEquals([$eCultivationEarly['id']], $groups[$this->week(13)]->getKeys(), 'sortie en s13');
		$this->assertEquals([$eCultivationLate['id']], $groups[$this->week(16)]->getKeys(), 'sortie en s16 ; la culture semée en s13 n\'y est pas encore');

	}

	/**
	 * Triée par plateau, la liste groupe ses cultures par plateau, dans l'ordre des noms et sans plateau en dernier ;
	 * triée par surface, elle les met à plat, la plus grande surface d'abord avec « - », sans surface en dernier ; un
	 * tri inconnu de l'adresse revient au groupe par semaine de plantation.
	 */
	public function testGroupsSorted(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolLarge = $this->createTray(104, ['length' => 53, 'width' => 31]);
		$eToolSmall = $this->createTray(112, ['length' => 20, 'width' => 10]);

		$eCultivationLarge = $this->createNursery($this->week(10), [$eToolLarge], $this->week(16));
		$eCultivationSmall = $this->createNursery($this->week(11), [$eToolSmall], $this->week(13));
		$eCultivationWithout = $this->createNursery($this->week(11), [], $this->week(14));

		// La surface de chaque culture est posée par getPlace(), que la page appelle avant getGroups()
		$nursery = NurseryLib::getWeeks($this->eStructure, $this->getSeason());
		NurseryLib::getPlace($nursery, NULL);
		$cCultivation = $nursery['cCultivation'];

		$byName = [$eToolLarge['id'], $eToolSmall['id']];
		usort($byName, fn(int $id1, int $id2) => strcasecmp(($id1 === $eToolLarge['id'] ? $eToolLarge : $eToolSmall)['name'], ($id2 === $eToolLarge['id'] ? $eToolLarge : $eToolSmall)['name']));

		$groups = NurseryLib::getGroups($cCultivation, $this->week(12), 'tray');
		$this->assertEquals([...$byName, 0], array_keys($groups), 'par plateau, dans l\'ordre des noms, sans plateau en dernier');
		$this->assertEquals([$eCultivationWithout['id']], $groups[0]->getKeys(), 'la culture sans plateau');

		$groups = NurseryLib::getGroups($cCultivation, $this->week(12), 'tray-');
		$this->assertEquals([...array_reverse($byName), 0], array_keys($groups), 'à rebours, sans plateau toujours en dernier');

		$groups = NurseryLib::getGroups($cCultivation, $this->week(12), 'area-');
		$this->assertEquals([0], array_keys($groups), 'par surface, un seul groupe');
		$this->assertEquals([$eCultivationLarge['id'], $eCultivationSmall['id'], $eCultivationWithout['id']], $groups[0]->getKeys(), 'la plus grande surface d\'abord, sans surface en dernier');

		$groups = NurseryLib::getGroups($cCultivation, $this->week(12), 'area');
		$this->assertEquals([$eCultivationSmall['id'], $eCultivationLarge['id'], $eCultivationWithout['id']], $groups[0]->getKeys(), 'à rebours, sans surface toujours en dernier');

		$data = $this->runPage($this->getSeason(), ['week' => $this->week(12), 'sort' => 'stock']);
		$this->assertEquals([NULL, [$this->week(13), $this->week(14), $this->week(16)]], [$data->search->getSort(), array_keys($data->groups)], 'un tri inconnu groupe par semaine de plantation');

		$data = $this->runPage($this->getSeason(), ['week' => $this->week(12), 'sort' => 'area-']);
		$html = $this->render($data);
		$this->assertEquals([0, FALSE], [array_keys($data->groups)[0], str_contains($html, 'class="tr-title"')], 'triée par surface, la liste n\'a pas de tête de groupe');
		$this->assertTrue(str_contains($html, 'sort=area-'), 'le tri suit dans les liens des semaines');

	}

	/**
	 * La page retient une semaine de l'adresse seulement si la structure ouvre son année, et ses graphiques montrent
	 * l'année civile de la saison quand l'adresse n'en demande pas d'autre.
	 */
	public function testPage(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);
		$this->createNursery($this->week(10), [$eToolTray], $this->week(14));

		$data = $this->runPage($this->getSeason(), ['week' => $this->week(12)]);
		$this->assertEquals($this->week(12), $data->week, 'la semaine demandée');
		$this->assertEquals([$this->week(14)], array_keys($data->groups), 'sa liste');
		$this->assertTrue($data->open, 'le bloc des plateaux déplié par défaut, replié au téléphone par nursery.js');

		$data = $this->runPage($this->getSeason(), ['week' => $this->week(12), 'open' => '0']);
		$this->assertFalse($data->open, 'replié quand l\'adresse le garde');

		// Sans semaine retenue, la semaine du jour quand l'année de la saison la compte, sinon la plus chargée
		$data = $this->runPage($this->getSeason(), []);
		$default = in_array(\Clock::week(), $data->yearWeeks, TRUE) ? \Clock::week() : $this->week(10);
		$this->assertEquals($default, $data->week, 'sans semaine, celle du jour, sinon la plus chargée');

		$season = $this->getSeason();
		$this->assertEquals([$season.'-W01', $season.'-W'.getWeeksInYear($season)], [$data->yearWeeks[0], end($data->yearWeeks)], 'les graphiques vont de la première à la dernière semaine de la saison');
		$this->assertEquals($data->yearWeeks, array_keys($data->weekMonths), 'l\'en-tête des semaines suit les graphiques');

		$data = $this->runPage($this->getSeason(), ['week' => '1999-W10']);
		$this->assertEquals($default, $data->week, 'une année que la structure n\'ouvre pas, comme sans semaine');

		$data = $this->runPage($this->getSeason(), ['week' => '<b>']);
		$this->assertEquals($default, $data->week, 'une semaine mal écrite, comme sans semaine');

		$data = $this->runPage($this->getSeason() + 1, ['week' => ($this->getSeason() + 1).'-W12']);
		$this->assertEquals([0, FALSE], [$data->nSeries, property_exists($data, 'week')], 'une saison sans série attend ses séries, sans lire la semaine demandée');

		// Une saison qui a ses séries et une année sans rien en pépinière : la page garde le bloc et ses flèches, sans semaine
		if($this->assertDecorPresent($this->eStructure->conf(\map\Configuration::class)->checkSeason($this->getSeason() + 1), 'la saison qui suit ouverte par la structure') === FALSE) {
			return;
		}

		$data = $this->runPage($this->getSeason(), ['year' => (string)($this->getSeason() + 1)]);
		$this->assertEquals([$this->getSeason() + 1, NULL, []], [$data->year, $data->week, $data->groups], 'une année vide n\'a ni semaine ni liste');

		// Ni lien vers l'approvisionnement ni pastilles : rien n'est à choisir dans une année vide, la surface reste
		$html = $this->render($data);
		$this->assertFalse(str_contains($html, \structure\StructureUi::urlCultivationSeedling($this->eStructure, $this->getSeason())), 'aucun lien vers l\'approvisionnement');
		$this->assertFalse(str_contains($html, '/work/tool:create?structure='.$this->eStructure['id'].'&amp;routineName=tray'), 'aucune pastille, ni celle de l\'ajout d\'un plateau');
		$this->assertTrue(str_contains($html, '/map/configuration:updateNursery?structure='.$this->eStructure['id']), 'la surface reste à renseigner');

	}

	/**
	 * Une année dont aucun semis en pépinière n'a de plateau garde le lien de la surface, l'ajout d'un plateau et la
	 * liste de la semaine.
	 */
	public function testWithoutTrayRendered(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$this->createNursery($this->week(10), [], $this->week(12));

		$data = $this->runPage($this->getSeason(), ['week' => $this->week(10)]);
		$this->assertTrue($data->nursery['cTool']->empty(), 'aucun plateau dans l\'année');

		$html = $this->render($data);
		$this->assertTrue(str_contains($html, '/map/configuration:updateNursery?structure='.$this->eStructure['id']), 'la surface reste à renseigner');
		$this->assertEquals($data->trays !== NULL, str_contains($html, '/work/tool:create?structure='.$this->eStructure['id'].'&amp;routineName=tray'), 'l\'ajout d\'un plateau pour qui gère la structure');
		$this->assertEquals([$this->week(12)], array_keys($data->groups), 'la liste de la semaine reste');

		// Un plateau que l'année n'emploie pas reste choisi d'une adresse qui le nomme, avec son stock et sa roue
		$this->createTray(104);

		$data = $this->runPage($this->getSeason(), ['week' => $this->week(10), 'chart' => '1']);
		$this->assertEquals(1, $data->chart, 'le plateau choisi');
		$this->assertTrue(str_contains($this->render($data), 'class="nursery-param" data-chart="1"'), 'ses paramètres montrés, les autres cachés');

	}

	/**
	 * L'année montrée change sans changer la saison : celle de la saison par défaut, celle de `year` quand la structure
	 * ouvre cette saison, et celle de la semaine demandée, qui l'emporte sur `year`. Une semaine d'une autre année ne
	 * redirige plus vers sa saison.
	 */
	public function testYear(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$season = $this->getSeason();
		$next = $season + 1;

		if($this->assertDecorPresent($this->eStructure->conf(\map\Configuration::class)->checkSeason($next), 'la saison qui suit ouverte par la structure') === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);
		$this->createNursery($this->week(10), [$eToolTray], $this->week(14));
		$eCultivationNext = $this->createNursery($next.'-W20', [$eToolTray], $next.'-W24', season: $next);

		$data = $this->runPage($season, []);
		$this->assertEquals([$season, $season], [$data->season, $data->year], 'par défaut, l\'année de la saison');

		$data = $this->runPage($season, ['year' => (string)$next]);
		$this->assertEquals([$season, $next], [$data->season, $data->year], 'l\'année demandée, la saison gardée');
		$this->assertEquals([$next.'-W01', $next.'-W'.getWeeksInYear($next)], [$data->yearWeeks[0], end($data->yearWeeks)], 'les graphiques sur l\'année demandée');
		$this->assertEquals([$eCultivationNext['id']], $data->nursery['cCultivation']->getKeys(), 'ce qui est en pépinière cette année-là, et rien de l\'année de la saison');
		$this->assertEquals([$next.'-W20', $next.'-W20'], [$data->place['busiest'], $data->nursery['busiest']], 'les chiffres de tête sur l\'année demandée');

		$default = in_array(\Clock::week(), $data->yearWeeks, TRUE) ? \Clock::week() : $next.'-W20';
		$this->assertEquals($default, $data->week, 'sans semaine, celle du jour dans l\'année demandée, sinon la plus chargée');

		foreach(['1999', '0', '-1', 'abc', ''] as $year) {
			$data = $this->runPage($season, ['year' => $year]);
			$this->assertEquals($season, $data->year, 'une année que la structure n\'ouvre pas, ou mal écrite, montre la saison ('.$year.')');
		}

		$data = $this->runPage($season, ['year' => [(string)$next]]);
		$this->assertEquals($season, $data->year, 'une année en tableau montre la saison');

		// Une semaine de l'année suivante, d'une flèche ou du menu de la semaine, montre son année sur la même saison, le
		// bloc des plateaux dans l'état que l'adresse lui donne
		foreach([['open' => '0'], ['open' => '1'], []] as $open) {
			$action = $this->executePage($season, ['week' => $next.'-W22'] + $open);
			$this->assertTrue($action instanceof \ViewAction, 'une semaine d\'une autre année ne redirige plus');
			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			$this->assertEquals([$season, $next, $next.'-W22', [$next.'-W24']], [$data->season, $data->year, $data->week, array_keys($data->groups)], 'son année, sa semaine et sa liste, la saison gardée');
			$this->assertEquals($open['open'] ?? '1', $data->open ? '1' : '0', 'l\'état du bloc gardé');
		}

		// Le lien de l'année suivante garde le pli et le numéro de la semaine, pas le graphique, désigné par un rang que
		// l'autre année ne partage pas
		$html = $this->render($this->runPage($season, ['week' => $this->week(48), 'chart' => '1', 'open' => '0']));
		$this->assertTrue(str_contains($html, \structure\StructureUi::urlCultivationNursery($this->eStructure, $season).'?week='.$next.'-W48&open=0"'), 'la semaine 48 de l\'année suivante, sans le graphique choisi');
		$this->assertTrue(str_contains($html, encode('?week=__CURRENT__&open=0&chart=1')), 'le menu des semaines garde le graphique choisi');

		$data = $this->runPage($season, ['week' => $this->week(12), 'year' => (string)$next]);
		$this->assertEquals([$season, $this->week(12)], [$data->year, $data->week], 'la semaine l\'emporte sur l\'année');

	}

	/**
	 * Les flèches de l'année gardent le numéro de la semaine choisie, ramené à la dernière semaine d'une année plus
	 * courte. Le ramené ne s'éprouve que sur une saison de 53 semaines (2026, 2032) ; sur une autre, le numéro passe tel
	 * quel et le cas le vérifie aussi.
	 */
	public function testYearKeepsWeek(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$season = $this->getSeason();
		$configuration = $this->eStructure->conf(\map\Configuration::class);

		if($this->assertDecorPresent($configuration->checkSeason($season + 1), 'la saison qui suit ouverte par la structure') === FALSE) {
			return;
		}

		$this->createNursery($this->week(10), [$this->createTray(104)], $this->week(14));

		$last = getWeeksInYear($season);
		$base = \structure\StructureUi::urlCultivationNursery($this->eStructure, $season);

		$html = $this->render($this->runPage($season, ['week' => $this->week($last)]));

		// L'année d'avant n'a de flèche que si la structure ouvre sa saison
		foreach(array_filter([$season - 1, $season + 1], fn(int $year) => $configuration->checkSeason($year)) as $year) {
			$expected = $year.'-W'.sprintf('%02d', min($last, getWeeksInYear($year)));
			$this->assertTrue(str_contains($html, $base.'?week='.$expected.'&open=1"'), 'la dernière semaine de '.$season.' mène à '.$expected);
		}

		$data = $this->runPage($season, ['week' => ($season + 1).'-W'.sprintf('%02d', min($last, getWeeksInYear($season + 1)))]);
		$this->assertEquals($season + 1, $data->year, 'le lien suivi montre l\'année suivante');

	}

	/**
	 * Un semis en pépinière sans plateau offre le choix des plateaux actifs de la structure à qui peut le modifier au
	 * planning, et le lien vers sa série à qui ne le peut pas.
	 */
	public function testTrayChoice(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);
		$eCultivation = $this->createNursery($this->week(10), [], $this->week(14));

		$data = $this->runPage($this->getSeason(), ['week' => $this->week(10)]);
		$eTask = $data->nursery['cCultivation'][$eCultivation['id']]['eTaskSeedling'];

		$this->assertEquals(ACTION_SEMIS_PEPINIERE, $eTask['action']['fqn'], 'le semis que la page lit');
		$this->assertTrue($eTask['canTray'], 'qui gère la structure choisit le plateau');
		$this->assertTrue($data->nursery['cToolChoice']->offsetExists($eToolTray['id']), 'le plateau de la structure est proposé');
		$this->assertTrue(str_contains($this->render($data), 'post-tool="'.$eToolTray['id'].'"'), 'et rendu dans le choix');

		$data = $this->asMember(TRUE, fn() => $this->runPage($this->getSeason(), ['week' => $this->week(10)]));
		$this->assertFalse($data->nursery['cCultivation'][$eCultivation['id']]['eTaskSeedling']['canTray'], 'qui analyse seulement ne choisit pas');
		$this->assertFalse(str_contains($this->render($data), '/series/task:doUpdateTray'), 'aucun choix rendu pour qui analyse seulement');

	}

	/**
	 * Choisir un plateau remplace celui du semis, le reste du matériel gardé ; un outil qui n'est pas un plateau actif
	 * de la structure, une intervention qui n'est pas un semis en pépinière, une culture qui n'est pas élevée en plants et
	 * un membre sans le planning sont refusés.
	 */
	public function testUpdateTray(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);
		$eToolOther = $this->createTray(112);
		$eCultivation = $this->createNursery($this->week(10), [], $this->week(14));

		$cTask = Task::model()->select(['id', 'action' => ['fqn']])->whereCultivation($eCultivation)->getCollection();
		$eTask = $cTask->find(fn(Task $eTask) => $eTask['action']['fqn'] === ACTION_SEMIS_PEPINIERE)->first();
		$eTaskPlantation = $cTask->find(fn(Task $eTask) => $eTask['action']['fqn'] === ACTION_PLANTATION)->first();

		$read = fn(Task $eTask) => Task::model()->select('tools')->whereId($eTask['id'])->getValue('tools');

		$this->assertEquals(\ReloadAction::class, $this->executeUpdateTray($eTask['id'], $eToolTray['id']), 'qui gère la structure choisit le plateau');
		$this->assertEquals([$eToolTray['id']], $read($eTask), 'le plateau écrit sur le semis');

		// Un autre plateau remplace le premier : la Pépinière ne lit qu'un plateau par semis
		$this->assertEquals(\ReloadAction::class, $this->executeUpdateTray($eTask['id'], $eToolOther['id']), 'un autre plateau');
		$this->assertEquals([$eToolOther['id']], $read($eTask), 'le premier remplacé');

		$this->assertEquals([$eToolOther['id']], NurseryLib::getWeeks($this->eStructure, $this->getSeason())['cTool']->getKeys(), 'la Pépinière compte le plateau choisi');

		$fw = new \FailWatch();
		$eToolNotTray = new \work\Tool(['structure' => $this->eStructure]);
		$eToolNotTray->build(\work\ToolLib::getPropertiesCreate(), ['name' => 'Outil '.uniqid(), 'action' => $this->getAction(ACTION_SEMIS_PEPINIERE)['id']]);
		$fw->validate();
		\work\ToolLib::create($eToolNotTray);
		// Sans `build()`, qui refuse la routine plateau hors du semis en pépinière : le cas veut un plateau que seule une
		// base plus ancienne ou une écriture directe porterait
		$eToolOtherAction = $this->createTray(104);
		\work\Tool::model()->update($eToolOtherAction, ['action' => $this->getAction(ACTION_PLANTATION)]);

		// Sans `build()` non plus : un plateau sans intervention, que toute intervention accepte
		$eToolNoAction = $this->createTray(104);
		\work\Tool::model()->update($eToolNoAction, ['action' => new \work\Action()]);

		$this->resetToolCache();

		$refused = [
			'un outil inconnu' => [$eTask['id'], PHP_INT_MAX],
			'un outil de la structure qui n\'est pas un plateau' => [$eTask['id'], $eToolNotTray['id']],
			'un plateau d\'une autre intervention' => [$eTask['id'], $eToolOtherAction['id']],
			'une intervention qui n\'est pas un semis en pépinière' => [$eTaskPlantation['id'], $eToolTray['id']],
			'une intervention qui n\'est pas un semis en pépinière, avec un plateau sans intervention' => [$eTaskPlantation['id'], $eToolNoAction['id']],
		];

		foreach($refused as $case => [$task, $tool]) {
			$this->assertEquals(\FailAction::class, $this->executeUpdateTray($task, $tool), 'refusé : '.$case);
		}

		// Sans `build()`, qui recalculerait l'implantation : le cas veut une culture qui n'est plus élevée en plants
		Cultivation::model()->update($eCultivation, ['seedling' => Cultivation::SOWING]);
		$this->assertEquals(\FailAction::class, $this->executeUpdateTray($eTask['id'], $eToolTray['id']), 'refusé : une culture qui n\'est pas élevée en plants');
		Cultivation::model()->update($eCultivation, ['seedling' => Cultivation::YOUNG_PLANT]);

		\work\Tool::model()->update($eToolTray, ['status' => \work\Tool::INACTIVE]);
		$this->resetToolCache();
		$this->assertEquals(\FailAction::class, $this->executeUpdateTray($eTask['id'], $eToolTray['id']), 'refusé : un plateau retiré');

		$this->assertEquals(\NotAllowedAction::class, $this->asMember(TRUE, fn() => $this->executeUpdateTray($eTask['id'], $eToolOther['id'])), 'refusé à qui analyse seulement');

		$this->assertEquals([$eToolOther['id']], $read($eTask), 'le matériel inchangé après les refus');
		$this->assertEquals([], $read($eTaskPlantation), 'la plantation inchangée');

		// Un plateau retiré que le semis porte encore est remplacé lui aussi : la Pépinière lirait le premier par identifiant
		Task::model()->update($eTask, ['tools' => [$eToolTray['id'], $eToolOther['id']]]);
		$this->assertEquals(\ReloadAction::class, $this->executeUpdateTray($eTask['id'], $eToolOther['id']), 'le plateau en place choisi de nouveau');
		$this->assertEquals([$eToolOther['id']], $read($eTask), 'le plateau retiré remplacé');

	}

	/**
	 * Les plateaux actifs de la structure qui ne comptent aucun plateau dans l'année sont rendus à part, après les
	 * autres, sans remplissage.
	 */
	public function testUnusedTray(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolUsed = $this->createTray(104);
		$eToolUnused = $this->createTray(112);
		$this->createNursery($this->week(10), [$eToolUsed], $this->week(14));

		$nursery = NurseryLib::getWeeks($this->eStructure, $this->getSeason());
		$this->assertEquals([$eToolUsed['id']], $nursery['cTool']->getKeys(), 'le plateau utilisé');
		$this->assertTrue($nursery['cToolUnused']->offsetExists($eToolUnused['id']), 'le plateau sans semis à part');
		$this->assertFalse($nursery['cToolUnused']->offsetExists($eToolUsed['id']), 'jamais les deux');
		$this->assertEquals(0, $nursery['cToolUnused'][$eToolUnused['id']]['peak'], 'sans remplissage');

	}

	/**
	 * Joue `series/task:doUpdateTray` comme un choix de la liste de la Pépinière, et rend la classe de ce qu'il a levé,
	 * l'action ou l'exception d'un refus.
	 */
	private function executeUpdateTray(int $task, int $tool): string {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = [];
		$_POST = ['id' => (string)$task, 'structure' => (string)$this->eStructure['id'], 'tool' => (string)$tool];
		$_REQUEST = $_POST;

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'series/task:doUpdateTray'), $data);
			return 'aucune action';
		} catch(\Throwable $e) {
			return get_class($e);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
		}

	}

	/**
	 * Un plateau sans stock porte une alerte, dont le lien vers son formulaire n'est préparé que pour qui gère la
	 * structure, comme la pastille d'ajout d'un plateau : la page s'ouvre aussi à qui ne fait qu'analyser la production.
	 */
	public function testStockLink(): void {

		if($this->requireNursery() === FALSE or $this->requireMember() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);
		$this->createNursery($this->week(10), [$eToolTray], $this->week(14));

		$this->assertTrue($this->eStructure->canManage(), 'le membre du décor gère la structure');

		$link = '/work/tool:update?structure='.$this->eStructure['id'].'&id='.$eToolTray['id'];

		$data = $this->runPage($this->getSeason(), []);
		$eTool = $data->nursery['cTool'][$eToolTray['id']];
		$this->assertEquals([NULL, TRUE], [$eTool['stock'], $eTool['canWrite']], 'qui gère la structure suit le lien');
		$this->assertTrue(str_contains($this->render($data), $link), 'le lien est rendu pour qui gère la structure');

		$data = $this->asMember(TRUE, fn() => $this->runPage($this->getSeason(), []));
		$this->assertFalse($data->nursery['cTool'][$eToolTray['id']]['canWrite'], 'qui analyse seulement lit l\'alerte sans lien');
		$this->assertFalse(str_contains($this->render($data), $link), 'le lien n\'est pas rendu pour qui analyse seulement');

		// La pastille d'ajout d'un plateau suit le même droit
		$create = '/work/tool:create?structure='.$this->eStructure['id'].'&amp;routineName=tray';
		$this->assertEquals(NULL, $data->trays, 'qui analyse seulement n\'a pas la pastille d\'ajout');
		$this->assertFalse(str_contains($this->render($data), $create), 'ni son lien');

		$data = $this->runPage($this->getSeason(), []);
		$this->assertTrue($data->trays >= 1, 'qui gère la structure compte ses plateaux');
		$this->assertTrue(str_contains($this->render($data), $create), 'et reçoit la pastille d\'ajout');

		// Une structure sans aucun plateau en compte 0, que la pastille nomme : SUM() d'aucune ligne vaudrait NULL
		$this->assertEquals(0, \work\ToolLib::countByStructure($this->eStructure, 'routine-absente')[\work\Tool::ACTIVE], 'aucun matériel compte 0');

		// Le graphique choisi revient d'une adresse qui le nomme, la surface sinon
		$this->assertEquals(1, $this->runPage($this->getSeason(), ['chart' => '1'])->chart, 'le plateau choisi reste choisi');
		$this->assertEquals(0, $this->runPage($this->getSeason(), ['chart' => '99'])->chart, 'un rang inconnu montre la surface');
		$this->assertEquals(0, $this->runPage($this->getSeason(), ['chart' => '-1'])->chart, 'un rang négatif aussi');

		// Le formulaire qu'elle ouvre choisit d'avance le semis en pépinière, sans quoi un plateau ne s'enregistre pas
		$eToolNew = \work\ToolLib::getNewTool($this->eStructure, 'tray');
		$this->assertEquals(ACTION_SEMIS_PEPINIERE, $eToolNew['action']['fqn'], 'le plateau neuf porte son intervention');

	}

	/**
	 * La prochaine intervention à faire d'une culture en pépinière est son semis, puis sa plantation, puis plus rien.
	 */
	public function testTaskNext(): void {

		if($this->requireNursery() === FALSE) {
			return;
		}

		$eToolTray = $this->createTray(104);
		$eCultivation = $this->createNursery($this->week(10), [$eToolTray], $this->week(14));

		$next = fn() => NurseryLib::getWeeks($this->eStructure, $this->getSeason())['cCultivation'][$eCultivation['id']]['eTaskNext'];

		$eTaskSeedling = $next();
		$this->assertEquals(ACTION_SEMIS_PEPINIERE, $eTaskSeedling['action']['fqn'], 'le semis à faire');

		Task::model()->update($eTaskSeedling, ['status' => Task::DONE, 'doneWeek' => $this->week(10)]);

		$eTaskPlantation = $next();
		$this->assertEquals([ACTION_PLANTATION, Task::TODO], [$eTaskPlantation['action']['fqn'], $eTaskPlantation['status']], 'le semis fait, la plantation à faire');

		Task::model()->update($eTaskPlantation, ['status' => Task::DONE, 'doneWeek' => $this->week(14)]);

		$this->assertTrue($next()->empty(), 'plus rien à faire');

	}

	/**
	 * « Fait » ne s'offre qu'à qui peut cocher l'intervention au planning : la coche du planning, postée par la Pépinière,
	 * fait l'intervention à la semaine du jour sans lire l'écran de la semaine.
	 */
	public function testDone(): void {

		if($this->requireNursery() === FALSE or $this->requireMember() === FALSE) {
			return;
		}

		// La semaine du jour entre le semis prévu en s10 et celui prévu en s30 : seul le premier se coche
		$this->setClock(date('Y-m-d', strtotime($this->week(20).'-4')).' 10:00:00');

		$eToolTray = $this->createTray(104);
		$eCultivation = $this->createNursery($this->week(10), [$eToolTray], $this->week(14));
		$eCultivationLater = $this->createNursery($this->week(30), [$eToolTray], $this->week(34));

		$data = $this->runPage($this->getSeason(), ['week' => $this->week(10)]);
		$eTask = $data->nursery['cCultivation'][$eCultivation['id']]['eTaskNext'];
		$this->assertFalse($data->nursery['cCultivation'][$eCultivationLater['id']]['eTaskNext']['canDone'], 'une intervention prévue après la semaine du jour ne se coche pas d\'ici');
		$valid = $this->eStructure->conf(\map\Configuration::class)->isSeasonValid(week_year(\Clock::week()));

		$this->assertEquals($valid, $eTask['canDone'], 'qui gère la structure coche, sur une semaine du jour acceptée');
		$this->assertEquals($valid, str_contains($this->render($data), 'id="nursery-task-'.$eTask['id'].'"'), 'sa coche est rendue');

		$data = $this->asMember(TRUE, fn() => $this->runPage($this->getSeason(), ['week' => $this->week(10)]));
		$this->assertFalse($data->nursery['cCultivation'][$eCultivation['id']]['eTaskNext']['canDone'], 'qui analyse seulement ne coche pas');
		$this->assertFalse(str_contains($this->render($data), 'data-planning-task-done'), 'aucune coche rendue pour qui analyse seulement');

		if($this->assertDecorPresent($valid, 'la semaine du jour acceptée par la structure, pour jouer la coche') === FALSE) {
			return;
		}

		$action = $this->executeDone($eTask['id']);
		$this->assertTrue($action instanceof \ViewAction, 'la coche répond');

		$dataDone = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		$this->assertTrue($dataDone->nursery, 'avec l\'origin de la Pépinière');
		$this->assertFalse(property_exists($dataDone, 'cTask'), 'l\'écran de la semaine n\'est pas lu');

		$eTaskAfter = Task::model()->select('status', 'doneWeek')->whereId($eTask['id'])->get();
		$this->assertEquals([Task::DONE, \Clock::week()], [$eTaskAfter['status'], $eTaskAfter['doneWeek']], 'faite à la semaine du jour');

		$result = $this->asMember(TRUE, function() use($eCultivation) {
			$eTaskPlantation = NurseryLib::getWeeks($this->eStructure, $this->getSeason())['cCultivation'][$eCultivation['id']]['eTaskNext'];
			return $this->executeDone($eTaskPlantation['id']);
		});
		$this->assertFalse($result instanceof \ViewAction, 'refusée à qui analyse seulement');

	}

	/**
	 * Joue `planning/taskWeek:doDone` comme la coche d'une ligne de la Pépinière (`PlanningTask.getBody()`), et rend
	 * ce qu'il a levé, l'action ou l'exception d'un refus.
	 */
	private function executeDone(int $task): mixed {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = [];
		$_POST = ['id' => (string)$this->eStructure['id'], 'week' => \Clock::week(), 'origin' => 'nursery', 'task' => (string)$task];
		$_REQUEST = $_POST;

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'planning/taskWeek:doDone'), $data);
			return NULL;
		} catch(\Throwable $e) {
			return $e;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
		}

	}

	/**
	 * La page reste fermée à qui n'est pas en ligne, et au membre qui n'a pas le droit d'analyser la production.
	 */
	public function testPageRefused(): void {

		$this->assertFalse($this->asMember(FALSE, fn() => $this->executePage($this->getSeason(), [])) instanceof \ViewAction, 'aucune page rendue au membre sans le droit');

		\user\ConnectionLib::setOnline(new \user\User());

		$this->assertFalse($this->executePage($this->getSeason(), []) instanceof \ViewAction, 'aucune page rendue');

	}

	/**
	 * La surface de la pépinière ne s'écrit que par qui gère la structure, et seulement sur la configuration de la
	 * structure que l'adresse ouvre.
	 */
	public function testUpdateNursery(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eConfiguration = $this->eStructure->conf(\map\Configuration::class);
		$read = fn() => \map\Configuration::model()->select('nurseryArea')->whereId($eConfiguration['id'])->getValue('nurseryArea');

		$before = $read();

		$this->assertEquals(\ReloadAction::class, $this->executeUpdateNursery($this->eStructure['id'], $eConfiguration['id'], '37'), 'qui gère la structure enregistre');
		$this->assertEquals(37, $read(), 'la surface enregistrée');

		$this->assertTrue(\ReloadAction::class !== $this->executeUpdateNursery($this->eStructure['id'], $eConfiguration['id'], '0'), 'une surface nulle refusée');
		$this->assertEquals(37, $read(), 'la surface inchangée après un refus');

		$result = $this->asMember(TRUE, fn() => $this->executeUpdateNursery($this->eStructure['id'], $eConfiguration['id'], '50'));
		$this->assertTrue(\ReloadAction::class !== $result, 'qui analyse seulement ne l\'enregistre pas');
		$this->assertEquals(37, $read(), 'la surface inchangée pour qui analyse seulement');

		$this->assertTrue(\ReloadAction::class !== $this->executeUpdateNursery($this->eStructure['id'], $eConfiguration['id'] + 1, '50'), 'un id de configuration que la base de la structure n\'a pas');
		$this->assertEquals(37, $read(), 'la surface inchangée pour un id inconnu');

		\map\Configuration::model()->update($eConfiguration, ['nurseryArea' => $before]);

	}

	/**
	 * Joue `map/configuration:doUpdateNursery` comme un envoi du panneau, et rend la classe de ce qu'il a levé, l'action
	 * ou l'exception d'un refus.
	 */
	private function executeUpdateNursery(int $structure, int $id, string $area): string {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = [];
		$_POST = ['structure' => (string)$structure, 'id' => (string)$id, 'nurseryArea' => $area];
		$_REQUEST = $_POST;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'map/configuration:doUpdateNursery'), new \stdClass());
			return 'aucune action';
		} catch(\Throwable $e) {
			return get_class($e);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
		}

	}

	/**
	 * Joue `$run` sous un membre qui ne gère pas la structure, avec ou sans le droit d'analyser la production. Il n'a
	 * pas d'adhésion en base : seul le cache de MemberLib le fait exister, et il est rendu tel quel à la fin.
	 */
	private function asMember(bool $productionAnalyze, \Closure $run): mixed {

		$cache = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cacheBefore = $cache->getValue();
		$eUserBefore = \user\ConnectionLib::getOnline();

		try {

			$eUser = new \user\User(['id' => PHP_INT_MAX]);
			\user\ConnectionLib::setOnline($eUser);

			$eRole = new \structure\Role([
				'admin' => FALSE,
				'fqn' => NULL,
				'accounting' => \structure\Role::DENIED,
				'accountingAnalyze' => FALSE,
				'accountingProof' => FALSE,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => $productionAnalyze,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]);

			$cache->setValue(NULL, $cacheBefore + [
				$eUser['id'] => new \Collection([$this->eStructure['id'] => new \structure\Member(['structure' => $this->eStructure['id'], 'role' => $eRole])]),
			]);

			return $run();

		} finally {
			$cache->setValue(NULL, $cacheBefore);
			\user\ConnectionLib::setOnline($eUserBefore);
		}

	}

	private function requireNursery(): bool {
		return (
			$this->requireAction(ACTION_SEMIS_PEPINIERE) and
			$this->requireAction(ACTION_PLANTATION)
		);
	}

	private function week(int $number): string {
		return $this->getSeason().'-W'.sprintf('%02d', $number);
	}

	private function resetToolCache(): void {
		new \ReflectionProperty(\work\ToolCrud::class, 'cache')->setValue(NULL, []);
	}

	private function createTray(int $value, ?array $size = NULL): \work\Tool {

		$fw = new \FailWatch();

		$eToolTray = new \work\Tool(['structure' => $this->eStructure]);
		$eToolTray->build(\work\ToolLib::getPropertiesCreate(), [
			'name' => 'Plaque '.uniqid(),
			'action' => $this->getAction(ACTION_SEMIS_PEPINIERE)['id'],
			'routineName' => 'tray',
			'routineValue' => ['value' => $value] + ($size ?? []),
		]);

		$fw->validate();

		\work\ToolLib::create($eToolTray);

		$this->resetToolCache();

		return $eToolTray;

	}

	/**
	 * Une culture élevée en plants dans sa propre série, semée en pépinière avec ce matériel et plantée la semaine
	 * donnée. Sans longueur de planches, la série ne dit pas combien de plants elle porte.
	 */
	private function createNursery(string $sowing, array $tools, ?string $plantation, \plant\Plant $ePlant = new \plant\Plant(), ?int $season = NULL, bool $plants = TRUE): Cultivation {

		$ePlant = $ePlant->notEmpty() ? $ePlant : $this->createPlant();

		if($season === NULL) {
			$eSeries = $this->createSeriesBed('Série en planches '.uniqid());
		} else {
			$eSeries = $this->createSeries('Série '.uniqid(), $season);
		}

		$eCultivation = $this->createCultivation($eSeries, $ePlant);

		// Sans `build()`, qui lirait l'implantation dans le formulaire de la culture : le décor la pose telle que les
		// quantités du cas l'attendent, 2 rangs de 4 plants au mètre, soit 800 plants sur 100 m.
		Cultivation::model()->update($eCultivation, [
			'seedling' => Cultivation::YOUNG_PLANT,
			'seedlingSeeds' => 1,
			'rows' => 2,
			'plantSpacing' => 25.0,
			'rowSpacing' => 30.0,
			'density' => 10.0,
		]);

		$this->createSlice($eCultivation, $this->createVariety($ePlant));

		if($plants === FALSE) {
			// Sans `build()`, qui vérifierait la longueur saisie : le cas veut une série dont rien ne donne le nombre
			// de plants.
			Series::model()->update($eSeries, ['lengthTarget' => NULL]);
		}

		$this->createTaskSeedling($eCultivation, $tools, $sowing);

		if($plantation !== NULL) {
			$this->createTask($eCultivation, ACTION_PLANTATION, Task::TODO, $plantation);
		}

		return $eCultivation;

	}

	private function createTaskSeedling(Cultivation $eCultivation, array $tools, string $week): Task {

		$eTask = $this->createTask($eCultivation, ACTION_SEMIS_PEPINIERE, Task::TODO, $week);

		if($tools !== []) {
			// Sans `build()`, qui rangerait le matériel dans l'ordre du formulaire : le cas éprouve l'ordre posé.
			Task::model()->update($eTask, ['tools' => array_map(fn(\work\Tool $eTool) => $eTool['id'], $tools)]);
		}

		return $eTask;

	}

	/** Joue la page comme une requête GET de la personne en ligne, et rend ce qu'elle a préparé. */
	private function render(\stdClass $data): string {

		return new \series\NurseryUi()->get($data->eStructure, $data->eConfiguration, $data->season, $data->year, $data->nursery, $data->place, $data->yearWeeks, $data->weekMonths, $data->week, $data->groups, $data->open, $data->trays, $data->chart, $data->search);

	}

	private function runPage(int $season, array $get): \stdClass {

		$action = $this->executePage($season, $get);

		if($action instanceof \ViewAction === FALSE) {
			throw new \Exception('series/nursery a levé '.get_class($action));
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function executePage(int $season, array $get): \Action {

		// `StructureLib::load()` vérifie la connexion, dont la redirection lit `LIME_URL`, que la ligne de commande ne pose pas
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = ['id' => (string)$this->eStructure['id'], 'season' => (string)$season] + $get;
		$_POST = [];
		$_REQUEST = $_GET;

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\Page::execute([['series/nursery', '/ferme/{id}/pepiniere/{season}', [], NULL]], $data);
		} catch(\Action $eAction) {
			return $eAction;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
		}

		throw new \Exception('series/nursery n\'a levé aucune action');

	}

}
?>
