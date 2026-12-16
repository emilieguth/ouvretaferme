<?php
namespace overview;

/**
 * Le seuil du micro-BA (article 69, I) et celui d'un GAEC (article 71, 1°), bout 6, sous-lot 6d.
 *
 * Le décor est celui de l'article 75 (`journal\MicroBookFixtureTest`) : F1, une EARL avec des exercices civils
 * de 2024 à 2027, devient dans la transaction de chaque méthode l'exploitation au micro-BA qu'il faut. L'exercice
 * de la page est 2024 : ses trois années (2021 à 2023) n'ont aucun exercice et se lisent par la saisie, dont les
 * montants sont ceux du cas. Les cas qui lisent un exercice (2024) ne comparent que ce que leurs écritures y
 * ajoutent, F1 portant ses propres recettes, et le tiennent en trésorerie : F1 est à l'engagement, qui ne couvre
 * pas une année du micro-BA (R45).
 *
 * Les hypothèses tranchées ont chacune leur cas : les trois années toujours divisées par
 * trois (B6-A40), les recettes retenues pour le seuil de R47, le seuil des revenus de l'année jugée (Q-a).
 *
 * Lancement : dev/test package=overview file=Article69
 */
class Article69Test extends \journal\MicroBookFixtureTest {

	const DESCRIPTION = 'Recette du décor de l\'article 69';

	const CLASS_SALES = '70791';
	const CLASS_AGRICULTURAL = '70111';
	const CLASS_SUBSIDY = '74411';
	const CLASS_VAT_REFUND = '74111';
	const CLASS_INVESTMENT_GRANT = '74711';

	public function testAnIndividualUnderTheThreshold(): void {

		$this->prepareIndividual();
		$this->createIncomes(2021, 100000.0);
		$this->createIncomes(2022, 120000.0);
		$this->createIncomes(2023, 140000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals(2024, $threshold['year'], 'l\'exercice 2024 juge les revenus 2024');
		$this->assertEquals([2021, 2022, 2023], $threshold['years'], 'les trois années civiles d\'avant');
		$this->assertEquals([[ThresholdLib::CEILING, 120000.0, 120000]], $this->getLines($threshold), 'la moyenne HT égale au seuil ne le dépasse pas');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'sous le seuil');
		$this->assertEquals(NULL, $threshold['consequence'], 'aucune conséquence');
		$this->assertEquals([2021 => 100000.0, 2022 => 120000.0, 2023 => 140000.0], $threshold['receipts'], 'le détail nomme les trois années, en HT');

	}

	public function testAnIndividualOverTheThreshold(): void {

		$this->prepareIndividual();
		$this->createIncomes(2021, 100001.0);
		$this->createIncomes(2022, 120000.0);
		$this->createIncomes(2023, 140000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([[ThresholdLib::CEILING, 120000.33, 120000]], $this->getLines($threshold), 'un euro de plus sur trois ans');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'un seul dépassement suffit, sans seconde année (B6-A2)');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_REAL, $threshold['consequence'], 'le régime réel dès les revenus de l\'année jugée');

	}

	public function testAnEnteredYearIsReadExcludingVat(): void {

		$this->prepareIndividual();
		$this->createIncomes(2021, 90000.0);
		$this->createIncomes(2022, 90000.0);
		$this->createIncomes(2023, 120000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([2021, 2022, 2023], $threshold['entered'], 'les trois années se lisent par la saisie');
		$this->assertEquals(100000.0, $threshold['lines'][0]['amount'], 'la moyenne du HT, pas du TTC saisi à côté');

	}

	/** B6-A41 : une saisie garde ses aides dans le HT. */
	public function testSubsidiesStayInAnEnteredYear(): void {

		$this->prepareIndividual();
		$this->createIncomes(2021, 120000.0, 30000.0);
		$this->createIncomes(2022, 120000.0);
		$this->createIncomes(2023, 120000.0);

		$this->assertEquals(120000.0, $this->getThreshold('2024')['lines'][0]['amount'], 'les 30 000 € d\'aides restent dans les 120 000 € saisis');

	}

	/**
	 * R47 côté exercice : le HT des écritures et les aides PAC comptés, ni le remboursement forfaitaire de TVA
	 * (§ 400) ni la quote-part de subvention d'investissement (§ 340).
	 */
	public function testAnExerciseIsReadExcludingVatWithSubsidies(): void {

		$this->prepareIndividual('2025');
		$this->createIncomes(2022, 50000.0);
		$this->createIncomes(2023, 50000.0);

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->setCash($eFinancialYear2024);
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \financialYear\Income::COMMERCIAL_SALES);

		$before = $this->getThreshold('2025');

		$this->assertEquals([], $before['missing'], 'l\'exercice 2024 range une catégorie, il se lit');
		$this->assertEquals([2022, 2023], $before['entered'], '2022 et 2023 par la saisie');

		$this->createOperation($eFinancialYear2024, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 1000.0, '2024-06-01', vatRate: 5.5);
		$this->createOperation($eFinancialYear2024, self::CLASS_SUBSIDY, \journal\Operation::CREDIT, 2000.0, '2024-06-01');
		$this->createOperation($eFinancialYear2024, self::CLASS_VAT_REFUND, \journal\Operation::CREDIT, 500.0, '2024-06-01');
		$this->createOperation($eFinancialYear2024, self::CLASS_INVESTMENT_GRANT, \journal\Operation::CREDIT, 4000.0, '2024-06-01');

		$after = $this->getThreshold('2025');

		$this->assertEquals(3000.0, round($after['receipts'][2024] - $before['receipts'][2024], 2), 'la vente en HT et l\'aide PAC, sans le remboursement forfaitaire ni la quote-part de subvention d\'investissement');

	}

	public function testAMissingYearIsIncomplete(): void {

		$this->prepareIndividual();
		$this->createIncomes(2021, 200000.0);
		$this->createIncomes(2022, 200000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([2023], $threshold['missing'], '2023 manque');
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], 'incomplet, même avec deux années au-dessus (R17, B6-A3)');
		$this->assertEquals([], $threshold['lines'], 'aucune moyenne sur deux années');
		$this->assertEquals([2021 => 200000.0, 2022 => 200000.0, 2023 => NULL], $threshold['receipts'], 'les années connues en regard de celle qui manque');
		$this->assertEquals(120000, $threshold['limit'], 'la limite des revenus 2024, montrée sans moyenne');

	}

	/** La synthèse ne montre que les seuils dépassés (décidé le 23/10) : le panneau garde les autres. */
	public function testSummaryShowsOnlyTheThresholdsOver(): void {

		$this->prepareIndividual();
		$this->createIncomes(2021, 100000.0);
		$this->createIncomes(2022, 120000.0);

		$thresholds = ThresholdLib::getAll($this->eStructure, $this->financialYearByYear('2024'));

		$this->assertEquals(ThresholdLib::INCOMPLETE, $thresholds[ThresholdLib::MICRO_BA]['state'], '2023 manque');
		$this->assertFalse(array_key_exists(ThresholdLib::MICRO_BA, ThresholdLib::getSummary($thresholds)), 'incomplet, pas de carte sur la synthèse');

		$this->createIncomes(2023, 140000.0);

		$thresholds = ThresholdLib::getAll($this->eStructure, $this->financialYearByYear('2024'));

		$this->assertEquals(ThresholdLib::UNDER, $thresholds[ThresholdLib::MICRO_BA]['state'], 'la moyenne égale au seuil');
		$this->assertFalse(array_key_exists(ThresholdLib::MICRO_BA, ThresholdLib::getSummary($thresholds)), 'sous le seuil, pas de carte sur la synthèse');

	}

	public function testSummaryShowsAThresholdOver(): void {

		$this->prepareIndividual();
		$this->createIncomes(2021, 100001.0);
		$this->createIncomes(2022, 120000.0);
		$this->createIncomes(2023, 140000.0);

		$thresholds = ThresholdLib::getAll($this->eStructure, $this->financialYearByYear('2024'));

		$this->assertEquals(ThresholdLib::OVER, $thresholds[ThresholdLib::MICRO_BA]['state'], 'un euro de plus sur trois ans');
		$this->assertEquals([ThresholdLib::MICRO_BA], array_keys(array_intersect_key(ThresholdLib::getSummary($thresholds), [ThresholdLib::MICRO_BA => TRUE])), 'au-dessus, la carte est sur la synthèse');

	}

	/** Sans moyenne, la limite du groupement se montre telle qu'aucune moyenne ne la change encore (article 71, 1°). */
	public function testAGaecMissingAYearShowsItsLimit(): void {

		$this->prepareGaec(3);
		$this->createIncomes(2021, 100000.0);
		$this->createIncomes(2022, 100000.0);

		$this->assertEquals(360000, $this->getThreshold('2024')['limit'], 'trois associés, 3 × 120 000');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['associates' => 6]);
		$this->assertEquals(432000.0, $this->getThreshold('2024')['limit'], 'six associés, 60 % × 120 000 × 6');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['associates' => NULL]);
		$threshold = $this->getThreshold('2024');
		$this->assertEquals([NULL, TRUE], [$threshold['limit'], $threshold['associatesMissing']], 'sans associés, aucune limite, et la carte le dit');

	}

	/** B6-A40 : une année d'avant le début de l'activité compte pour zéro, sans prorata de l'année de création. */
	public function testTheYearsBeforeTheStartCountZero(): void {

		$this->prepareIndividual();
		$this->setStartedAt(2022);
		$this->createIncomes(2022, 60000.0);
		$this->createIncomes(2023, 120000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([2021, 2022, 2023], $threshold['years'], 'toujours trois années');
		$this->assertEquals([2021], $threshold['before'], '2021 précède l\'activité');
		$this->assertEquals([], $threshold['missing'], 'elle ne manque pas');
		$this->assertEquals([2022, 2023], $threshold['entered'], 'aucune saisie ne la remplit');
		$this->assertEquals([[ThresholdLib::CEILING, 60000.0, 120000]], $this->getLines($threshold), 'divisé par trois, et les 60 000 € de l\'année de création sans prorata');
		$this->assertEquals([2021 => 0.0, 2022 => 60000.0, 2023 => 120000.0], $threshold['receipts'], 'l\'année d\'avant l\'activité compte pour zéro');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'le badge dès les premières années');

	}

	public function testTheCreationExerciseCountsThreeZeros(): void {

		$this->prepareIndividual();
		$this->setStartedAt(2024);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([2021, 2022, 2023], $threshold['before'], 'les trois années précèdent l\'activité');
		$this->assertEquals([], $threshold['missing'], 'aucune ne manque');
		$this->assertEquals([[ThresholdLib::CEILING, 0.0, 120000]], $this->getLines($threshold), 'une moyenne de zéro');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'le badge reste');
		$this->assertEquals([2021 => 0.0, 2022 => 0.0, 2023 => 0.0], $threshold['receipts'], 'trois années à zéro');

	}

	public function testAGaecOfFourKeepsTheWholeLimit(): void {

		$this->prepareGaec(4);
		$this->createIncomes(2021, 450000.0);
		$this->createIncomes(2022, 450000.0);
		$this->createIncomes(2023, 450000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([[ThresholdLib::GROUP, 450000.0, 480000]], $this->getLines($threshold), 'quatre associés et une moyenne sous le plafond du groupement, la limite entière fois quatre');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'sous le seuil du groupement');

	}

	/**
	 * Pour les revenus 2023, la limite entière fois le nombre d'associés tant que la moyenne du groupement n'excède
	 * pas 367 000 € (article 71, 1°, version du 03/06/2023), soit 4 × 91 900 €.
	 */
	public function testAGaecBefore2024KeepsItsGroupLimit(): void {

		$this->prepareGaec(4);
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['startDate' => '2023-01-01', 'endDate' => '2023-12-31']);
		$this->createIncomes(2020, 360000.0);
		$this->createIncomes(2021, 360000.0);
		$this->createIncomes(2022, 360000.0);

		$threshold = $this->getThreshold('2023');

		$this->assertEquals([[ThresholdLib::GROUP, 360000.0, 367000]], $this->getLines($threshold), 'quatre associés sous les 367 000 € du groupement : 4 × 91 900 € borné par l\'article 71, 1°');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'sous le seuil du groupement des revenus 2023');

	}

	public function testAGaecOfFiveTakesSixtyPercent(): void {

		$this->prepareGaec(5);
		$this->createIncomes(2021, 350000.0);
		$this->createIncomes(2022, 350000.0);
		$this->createIncomes(2023, 380000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([[ThresholdLib::GROUP, 360000.0, 360000.0]], $this->getLines($threshold), 'cinq associés, 60 % de la limite fois cinq');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'égal, pas au-dessus');

	}

	public function testAGaecOverTheGroupLimitTakesSixtyPercent(): void {

		$this->prepareGaec(3);
		$this->createIncomes(2021, 500000.0);
		$this->createIncomes(2022, 500000.0);
		$this->createIncomes(2023, 500000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([[ThresholdLib::GROUP, 500000.0, 216000.0]], $this->getLines($threshold), 'au-dessus du plafond du groupement, 60 % de la limite fois trois');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'au-dessus');

	}

	public function testAGaecWithoutAssociatesIsIncomplete(): void {

		$this->prepareGaec(NULL);
		$this->createIncomes(2021, 100000.0);
		$this->createIncomes(2022, 100000.0);
		$this->createIncomes(2023, 100000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([[ThresholdLib::GROUP, 100000.0, NULL]], $this->getLines($threshold), 'jamais un seul associé par défaut');
		$this->assertTrue($threshold['associatesMissing'], 'la carte le dit');
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], 'le seuil reste à mesurer');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['associates' => 0]);

		$this->assertTrue($this->getThreshold('2024')['associatesMissing'], 'zéro associé ne vaut pas mieux');

	}

	/**
	 * B6-A38, B6-A45 : les associés en âge de la retraite, hors périmètre, se disent sur la carte d'un GAEC jugé sur
	 * les revenus 2025 ou avant, jamais à compter des revenus 2026, où ils comptent comme les autres.
	 */
	public function testAGaecUntil2025IsToldAboutRetiredAssociates(): void {

		$this->prepareGaec(2);
		$this->createIncomes(2021, 100000.0);
		$this->createIncomes(2022, 100000.0);
		$this->createIncomes(2023, 100000.0);

		$this->assertTrue(str_contains($this->render($this->getThreshold('2024')), 'en âge de la retraite'), 'la phrase pour les revenus 2024');

		$this->prepareGaec(2, '2025');
		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2024'), \financialYear\Income::COMMERCIAL_SALES);

		$this->assertEquals(ThresholdLib::MICRO_BA_RETIRED_UNTIL, $this->getThreshold('2025')['year'], 'l\'exercice 2025 juge les revenus 2025');
		$this->assertTrue(str_contains($this->render($this->getThreshold('2025')), 'en âge de la retraite'), 'la phrase pour les revenus 2025');

		$this->prepareGaec(2, '2026');
		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2025'), \financialYear\Income::COMMERCIAL_SALES);

		$this->assertEquals(2026, $this->getThreshold('2026')['year'], 'l\'exercice 2026 juge les revenus 2026');
		$this->assertFalse(str_contains($this->render($this->getThreshold('2026')), 'en âge de la retraite'), 'rien à compter des revenus 2026');

		$this->updateFinancialYear($this->financialYearByYear('2025'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);

		$this->assertFalse(str_contains($this->render($this->getThreshold('2025')), 'en âge de la retraite'), 'jamais hors d\'un GAEC');

	}

	/**
	 * B6-A44 : l'EARL unipersonnelle issue d'une transformation compte les recettes de l'exploitation individuelle
	 * pour les années d'avant le début. Ouvretaferme ne connaît ni la forme ni la transformation : la phrase se dit à
	 * toute société dont une année lue compte pour zéro, et la mesure n'en change pas.
	 */
	public function testACompanyWithAYearAtZeroIsToldAboutTheTransformedEarl(): void {

		$this->prepareGaec(2);
		$this->setStartedAt(2022);
		$this->createIncomes(2022, 60000.0);
		$this->createIncomes(2023, 120000.0);

		$threshold = $this->getThreshold('2024');
		$h = $this->render($threshold);

		$this->assertEquals([2021], $threshold['before'], '2021 compte pour zéro');
		$this->assertEquals([[ThresholdLib::GROUP, 60000.0, 240000]], $this->getLines($threshold), 'la moyenne reste divisée par trois');
		$this->assertTrue(str_contains($h, 'EARL unipersonnelle'), 'la phrase sur la carte d\'une société');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([2021], $threshold['before'], 'l\'entreprise individuelle a bien une année à zéro');
		$this->assertFalse(str_contains($this->render($threshold), 'EARL unipersonnelle'), 'jamais sur une entreprise individuelle');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC]);
		$this->setStartedAt(2010);
		$this->createIncomes(2021, 60000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([], $threshold['before'], 'aucune année à zéro');
		$this->assertFalse(str_contains($this->render($threshold), 'EARL unipersonnelle'), 'rien sans année à zéro');

	}

	/** Q-a : l'exercice N lit N-3 à N-1 et les compare au seuil des revenus N. */
	public function testTheThresholdIsTheOneOfTheJudgedYear(): void {

		$this->prepareIndividual('2026');
		$this->createIncomes(2023, 100000.0);
		$this->setCash($this->financialYearByYear('2024'));
		$this->setCash($this->financialYearByYear('2025'));
		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2024'), \financialYear\Income::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2025'), \financialYear\Income::COMMERCIAL_SALES);

		$threshold = $this->getThreshold('2026');

		$this->assertEquals([2023, 2024, 2025], $threshold['years'], '2023 à 2025');
		$this->assertEquals(129200, $threshold['lines'][0]['limit'], 'le seuil des revenus 2026, pas celui de 2025');

	}

	/** B6-A42 : un exercice décalé, comme celui d'une structure (01/12/2025 au 31/12/2026), juge l'année où il se clôt. */
	public function testAShiftedExerciseJudgesTheClosingYear(): void {

		$eFinancialYear = $this->prepareShifted();

		$threshold = ThresholdLib::getMicroBa($this->eStructure, $eFinancialYear)[ThresholdLib::MICRO_BA];

		$this->assertEquals(2026, $threshold['year'], 'les revenus 2026, année de la clôture');
		$this->assertEquals([2023, 2024, 2025], $threshold['years'], '2023 à 2025, pas 2022 à 2024');
		$this->assertEquals([], $threshold['missing'], '2025 se lit par ses deux exercices rangés');
		$this->assertEquals(129200, $threshold['lines'][0]['limit'], 'le seuil des revenus 2026');

	}

	/**
	 * C2 de l'architecte sur un exercice décalé : l'article 75 lit 2022 à 2024, le micro-BA 2023 à 2025. Les années
	 * de l'article 75 n'ont que du non commercial, au-dessus de la limite du groupement, que le seuil de l'impôt sur
	 * les sociétés ne compte pas ; l'exercice 2025, que seul le micro-BA lit, range une catégorie commerciale qui ne
	 * doit pas se glisser dans l'article 75.
	 */
	public function testAShiftedExerciseLeavesTheArticle75Alone(): void {

		$eFinancialYear = $this->prepareShifted(\financialYear\Income::NON_COMMERCIAL, [\financialYear\Income::NON_COMMERCIAL => 400000.0]);

		$this->updateFinancialYear($eFinancialYear, ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => 2, 'incomeTax' => \financialYear\FinancialYear::IR]);
		$this->createIncomes(2022, 90000.0, annex: [\financialYear\Income::NON_COMMERCIAL => 400000.0]);

		$eFinancialYear = $this->getFinancialYear($eFinancialYear['id']);
		$eFinancialYear['vatSystem'] = NULL;

		$all = ThresholdLib::getAll($this->eStructure, $eFinancialYear);
		$alone = ThresholdLib::getArticle75($this->eStructure, $eFinancialYear)[ThresholdLib::ARTICLE_75];

		$this->assertEquals([2022, 2023, 2024], $all[ThresholdLib::ARTICLE_75]['years'], 'l\'article 75 garde les années d\'avant l\'ouverture');
		$this->assertEquals(2025, $all[ThresholdLib::ARTICLE_75]['year'], 'et l\'année de l\'ouverture');
		$this->assertEquals([2023, 2024, 2025], $all[ThresholdLib::MICRO_BA]['years'], 'le micro-BA celles d\'avant la clôture');
		$this->assertEquals([ThresholdLib::UNDER, NULL], [$all[ThresholdLib::ARTICLE_75]['state'], $all[ThresholdLib::ARTICLE_75]['consequence']], 'au micro-BA, l\'annexe non commerciale ne compte pas au seuil de l\'impôt sur les sociétés (bout 9)');
		$this->assertEquals($alone, $all[ThresholdLib::ARTICLE_75], 'la carte de l\'article 75 est la même, lue seule ou avec le micro-BA');

	}

	public function testAnUnknownThresholdIsIncomplete(): void {

		$this->prepareIndividual();
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['startDate' => '2015-01-01', 'endDate' => '2015-12-31']);
		$this->createIncomes(2012, 10000.0);
		$this->createIncomes(2013, 10000.0);
		$this->createIncomes(2014, 10000.0);

		$threshold = $this->getThreshold('2015');

		$this->assertFalse($threshold['isKnown'], 'le micro-BA n\'existe qu\'à partir des revenus 2016');
		$this->assertEquals([[ThresholdLib::CEILING, 10000.0, NULL]], $this->getLines($threshold), 'la moyenne, sans limite');
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], 'jamais sous un seuil inconnu');
		$this->assertEquals(5, $threshold['thirdPartyFactor'], 'et cinq fois avant les revenus 2020');

	}

	/**
	 * Les limites d'avant le barème viennent des versions passées de l'article 69, I : 85 800 € pour les revenus
	 * 2020 à 2022 (version du 25/07/2020), 91 900 € pour 2023 (version du 03/06/2023).
	 */
	public function testAPastThresholdIsKnown(): void {

		$this->prepareIndividual();
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['startDate' => '2022-01-01', 'endDate' => '2022-12-31']);
		$this->createIncomes(2019, 90000.0);
		$this->createIncomes(2020, 90000.0);
		$this->createIncomes(2021, 90000.0);

		$threshold = $this->getThreshold('2022');

		$this->assertTrue($threshold['isKnown'], 'le seuil des revenus 2022 est connu');
		$this->assertEquals([[ThresholdLib::CEILING, 90000.0, 85800]], $this->getLines($threshold), 'une moyenne de 90 000 € sur 85 800 €');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'au-dessus de la limite des revenus 2022');
		$this->assertEquals(3, $threshold['thirdPartyFactor'], 'les recettes pour des tiers comptent trois fois à partir des revenus 2020');

	}

	public function testOutsideThePopulationThereIsNoCard(): void {

		$this->prepareIndividual();

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE]);
		$this->assertEquals([], ThresholdLib::getMicroBa($this->eStructure, $this->financialYearByYear('2024')), 'au réel, pas de micro-BA');

	}

	/**
	 * Le micro-BA est un seuil de l'activité agricole : sa carte paraît sans activité annexe déclarée (décidé le
	 * 2026-11-09), sans compte à ranger, et ses années manquantes se saisissent depuis elle, recettes agricoles seules.
	 */
	public function testWithoutAncillaryActivityTheCardShows(): void {

		$this->prepareIndividual();

		// Tous au micro-BA : ni le réel normal ni le réel simplifié n'ouvrent la saisie à sa place
		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_BA]);
		}

		$this->setAncillaryActivity(FALSE);

		$threshold = ThresholdLib::getMicroBa($this->eStructure, $this->financialYearByYear('2024'));

		$this->assertTrue(isset($threshold[ThresholdLib::MICRO_BA]), 'sans activité annexe déclarée, la carte du micro-BA paraît');
		$this->assertEquals([2021, 2022, 2023], $threshold[ThresholdLib::MICRO_BA]['years'], 'elle lit 2021 à 2023');
		$this->assertEquals([], $threshold[ThresholdLib::MICRO_BA]['unranged'], 'aucun compte à ranger, donc aucun lien vers l\'écran de l\'annexe');
		$this->assertTrue(new \financialYear\Income()->acceptCreate(), 'la saisie d\'une année manquante s\'ouvre depuis la carte');
		$this->assertEquals([\financialYear\Income::AGRICULTURAL], \financialYear\IncomeLib::getCategories(new \Collection()), 'recettes agricoles seules');

	}

	/**
	 * Sans activité annexe déclarée, toute ligne d'un exercice se range en agricole, et l'achat-revente du 707 reste
	 * pourtant hors du seuil : il relève du micro-BIC (BOI-BA-CHAMP-10-40 § 200 et § 250), qu'une activité annexe ait été
	 * déclarée ou non.
	 */
	public function testWithoutAncillaryActivityA707StaysOutOfTheThreshold(): void {

		$this->prepareIndividual('2025');
		$this->setAncillaryActivity(FALSE);
		$this->createIncomes(2022, 50000.0);
		$this->createIncomes(2023, 50000.0);

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->setCash($eFinancialYear2024);

		$before = $this->getThreshold('2025');

		$this->assertEquals([], $before['missing'], 'sans activité annexe, l\'exercice 2024 se lit sans compte à ranger');

		$this->createOperation($eFinancialYear2024, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 1000.0, '2024-06-01');
		$this->createOperation($eFinancialYear2024, '707', \journal\Operation::CREDIT, 3000.0, '2024-06-01');

		$after = $this->getThreshold('2025');

		$this->assertEquals(1000.0, round($after['receipts'][2024] - $before['receipts'][2024], 2), 'la vente agricole compte, l\'achat-revente du 707 non');

	}

	/**
	 * C2 de l'architecte : une société au micro-BA dans ses premières années (2022) puis à son premier exercice
	 * (2024). L'article 75 lit 2023 seule puis rien, le micro-BA toujours 2021 à 2023. L'annexe de 2023 est non
	 * commerciale et dépasse la limite du groupement, que le seuil de l'impôt sur les sociétés ne compte pas. 2022, que
	 * seul le micro-BA lit, porte 300 000 € commerciaux qui feraient passer l'article 75 au-dessus du seuil s'ils s'y
	 * glissaient.
	 */
	public function testTheSharedReadingLeavesTheArticle75Alone(): void {

		$this->prepareIndividual();
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => 2, 'incomeTax' => \financialYear\FinancialYear::IR]);
		$this->createIncomes(2022, 50000.0, annex: [\financialYear\Income::COMMERCIAL_SALES => 300000.0]);
		$this->createIncomes(2023, 60000.0, annex: [\financialYear\Income::NON_COMMERCIAL => 300000.0]);

		foreach([2022 => [2023], 2024 => []] as $startedAt => $yearsArticle75) {

			$this->setStartedAt($startedAt);

			$eFinancialYear = $this->financialYearByYear('2024');
			$eFinancialYear['vatSystem'] = NULL;

			$all = ThresholdLib::getAll($this->eStructure, $eFinancialYear);
			$alone = ThresholdLib::getArticle75($this->eStructure, $eFinancialYear)[ThresholdLib::ARTICLE_75];

			$this->assertEquals($yearsArticle75, $all[ThresholdLib::ARTICLE_75]['years'], 'activité commencée en '.$startedAt.', les années de l\'article 75');
			$this->assertEquals([2021, 2022, 2023], $all[ThresholdLib::MICRO_BA]['years'], 'activité commencée en '.$startedAt.', le micro-BA lit les trois');
			$this->assertEquals($alone, $all[ThresholdLib::ARTICLE_75], 'activité commencée en '.$startedAt.', la carte de l\'article 75 est la même, lue seule ou avec le micro-BA');

		}

		$this->setStartedAt(2022);

		$eFinancialYear = $this->financialYearByYear('2024');
		$eFinancialYear['vatSystem'] = NULL;

		$threshold = ThresholdLib::getAll($this->eStructure, $eFinancialYear)[ThresholdLib::ARTICLE_75];

		$this->assertEquals([ThresholdLib::UNDER, NULL], [$threshold['state'], $threshold['consequence']], 'au micro-BA, ni les 300 000 € non commerciaux de 2023 ni les 300 000 € commerciaux de 2022, que seul le micro-BA lit, ne comptent au seuil de l\'impôt sur les sociétés (bout 9)');

	}

	/**
	 * C1 : une société au micro-BA lit ses années une fois pour l'article 75 et le micro-BA, qui n'y ajoute qu'une
	 * requête, celle de ses recettes retenues (R47), dès qu'une de ses années se lit par un exercice : ici 2024.
	 */
	public function testACompanyReadsTheYearsOnce(): void {

		$this->prepareIndividual('2025');
		$this->updateFinancialYear($this->financialYearByYear('2025'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => 2, 'incomeTax' => \financialYear\FinancialYear::IR]);
		$this->createIncomes(2022, 50000.0);
		$this->createIncomes(2023, 50000.0);
		$this->setCash($this->financialYearByYear('2024'));
		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2024'), \financialYear\Income::COMMERCIAL_SALES);

		$eFinancialYearBoth = $this->financialYearByYear('2025');
		$eFinancialYearBoth['vatSystem'] = NULL;

		$eFinancialYearArticle75 = clone $eFinancialYearBoth;
		$eFinancialYearArticle75['taxSystem'] = \financialYear\FinancialYear::BA_REEL_SIMPLIFIE;

		// Une première lecture remplit les mémos du plan et des exercices, que les deux mesures trouvent alors pleins
		ThresholdLib::getAll($this->eStructure, $eFinancialYearBoth);

		$both = $this->countQueries(fn() => ThresholdLib::getAll($this->eStructure, $eFinancialYearBoth));
		$article75 = $this->countQueries(fn() => ThresholdLib::getAll($this->eStructure, $eFinancialYearArticle75));
		$realNormal = $this->countQueries(fn() => ThresholdLib::getRealNormal($this->eStructure, $eFinancialYearArticle75));

		$this->assertEquals([ThresholdLib::ARTICLE_75, ThresholdLib::MICRO_BA], array_keys(ThresholdLib::getAll($this->eStructure, $eFinancialYearBoth)), 'les deux cartes, dans l\'ordre de la planche');
		$this->assertEquals([ThresholdLib::ARTICLE_75, ThresholdLib::REAL_NORMAL], array_keys(ThresholdLib::getAll($this->eStructure, $eFinancialYearArticle75)), 'au réel, l\'article 75 et le réel normal, jamais le micro-BA');
		$this->assertEquals([], ThresholdLib::getAll($this->eStructure, $eFinancialYearBoth)[ThresholdLib::MICRO_BA]['missing'], '2024 se lit par son exercice');
		$this->assertEquals($article75 - $realNormal + 1, $both, 'la carte du micro-BA ne coûte que la requête de ses recettes, le réel normal lisant ses propres exercices');

	}

	/** Remarque 2 de l'architecte : une entreprise individuelle lit à part le micro-BIC et le micro-BA, et la dépense est connue. */
	public function testAnIndividualReadsTheMicroBicApart(): void {

		$this->prepareIndividual();
		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2024'), \financialYear\Income::COMMERCIAL_SALES);

		$eFinancialYear = $this->financialYearByYear('2024');
		$eFinancialYear['vatSystem'] = NULL;

		ThresholdLib::getAll($this->eStructure, $eFinancialYear);

		$all = $this->countQueries(fn() => ThresholdLib::getAll($this->eStructure, $eFinancialYear));
		$micro = $this->countQueries(fn() => ThresholdLib::getMicro($this->eStructure, $eFinancialYear));
		$microBa = $this->countQueries(fn() => ThresholdLib::getMicroBa($this->eStructure, $eFinancialYear));

		$this->assertEquals([ThresholdLib::MICRO_BIC, ThresholdLib::MICRO_BA], array_keys(ThresholdLib::getAll($this->eStructure, $eFinancialYear)), 'le micro-BIC puis le micro-BA');
		$this->assertEquals($micro + $microBa, $all, 'deux lectures, rien de plus');

	}

	/** Audit du 14/10/2026, C8 : au réel simplifié, la moyenne des trois exercices précédents égale au seuil ne le dépasse pas. */
	public function testRealNormalUnderTheThreshold(): void {

		$this->prepareRealNormal();
		$this->createIncomes(2021, 391000.0);
		$this->createIncomes(2022, 391000.0);
		$this->createIncomes(2023, 391000.0);

		$threshold = $this->getRealNormalThreshold('2024');

		$this->assertEquals([['2021-01-01', '2021-12-31'], ['2022-01-01', '2022-12-31'], ['2023-01-01', '2023-12-31']], $this->getPeriods($threshold), 'les trois exercices civils d\'avant 2024, absents et saisis');
		$this->assertEquals([2021, 2022, 2023], $threshold['entered'], 'trois années saisies');
		$this->assertEquals([[ThresholdLib::CEILING, 391000.0, 391000]], $this->getLines($threshold), 'le seuil de 2024');
		$this->assertEquals([ThresholdLib::UNDER, NULL], [$threshold['state'], $threshold['consequence']], 'égal, pas au-dessus');

	}

	/** Article 69, II b et III : un euro de plus sur trois exercices fait relever du réel normal dès l'exercice qui les suit. */
	public function testRealNormalOverTheThreshold(): void {

		$this->prepareRealNormal();
		$this->createIncomes(2021, 391001.0);
		$this->createIncomes(2022, 391000.0);
		$this->createIncomes(2023, 391000.0);

		$threshold = $this->getRealNormalThreshold('2024');

		$this->assertEquals([[ThresholdLib::CEILING, 391000.33, 391000]], $this->getLines($threshold));
		$this->assertEquals([ThresholdLib::OVER, ThresholdLib::CONSEQUENCE_REAL_NORMAL], [$threshold['state'], $threshold['consequence']]);

		$this->assertEquals([391001.0, 391000.0, 391000.0], array_column($threshold['exercises'], 'amount'), 'le détail donne les recettes de chaque exercice');

	}

	/** BOI-BA-REG-10-20-10 § 155 : un exercice que la structure tient se lit sur ses écritures, HT, avec les aides d'exploitation. */
	public function testRealNormalReadsTheExercises(): void {

		$this->prepareRealNormal('2025');
		$this->createIncomes(2022, 50000.0);
		$this->createIncomes(2023, 50000.0);

		$eFinancialYear2024 = $this->financialYearByYear('2024');

		$before = $this->getRealNormalThreshold('2025');

		$this->assertEquals([2022, 2023], $before['entered'], '2022 et 2023 par la saisie');
		$this->assertEquals($eFinancialYear2024['id'], $before['exercises'][2]['eFinancialYear']['id'], '2024 par son exercice');

		$this->createOperation($eFinancialYear2024, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 1000.0, '2024-06-01', vatRate: 5.5);
		$this->createOperation($eFinancialYear2024, self::CLASS_SUBSIDY, \journal\Operation::CREDIT, 2000.0, '2024-06-01');
		$this->createOperation($eFinancialYear2024, self::CLASS_VAT_REFUND, \journal\Operation::CREDIT, 500.0, '2024-06-01');
		$this->createOperation($eFinancialYear2024, self::CLASS_INVESTMENT_GRANT, \journal\Operation::CREDIT, 4000.0, '2024-06-01');

		$after = $this->getRealNormalThreshold('2025');

		$this->assertEquals(3000.0, round($after['exercises'][2]['amount'] - $before['exercises'][2]['amount'], 2), 'la vente en HT et l\'aide d\'exploitation, sans le remboursement forfaitaire ni la quote-part de subvention d\'investissement');

	}

	/** Un rabais du 709 au débit vient en moins de la vente, en HT comme elle (BOI-BA-REG-10-20-10 § 180). */
	public function testRealNormalTakesTheDiscountOff(): void {

		$this->prepareRealNormal('2025');
		$this->createIncomes(2022, 50000.0);
		$this->createIncomes(2023, 50000.0);

		$eFinancialYear2024 = $this->financialYearByYear('2024');

		$before = $this->getRealNormalThreshold('2025');

		$this->createOperation($eFinancialYear2024, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 100.0, '2024-06-01', vatRate: 5.5);
		$this->createOperation($eFinancialYear2024, '709', \journal\Operation::DEBIT, 2.0, '2024-06-01', vatRate: 5.5);

		$after = $this->getRealNormalThreshold('2025');

		$this->assertEquals(98.0, round($after['exercises'][2]['amount'] - $before['exercises'][2]['amount'], 2), 'la vente de 100 € HT moins son rabais de 2 € HT');

	}

	/** Article 69, V : en trésorerie, la carte n'a que les encaissements, et le dit. */
	public function testRealNormalSaysCollectedOnACashExercise(): void {

		$this->prepareRealNormal('2025');
		$this->createIncomes(2022, 50000.0);
		$this->createIncomes(2023, 50000.0);
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['accountingType' => \financialYear\FinancialYear::CASH]);

		$threshold = $this->getRealNormalThreshold('2025');

		$this->assertEquals([FALSE, FALSE, TRUE], array_column($threshold['exercises'], 'isCash'), 'seul 2024 est tenu en trésorerie');

		$thresholdAccrual = $threshold;
		$thresholdAccrual['exercises'][2]['isCash'] = FALSE;

		$this->assertDiffer($this->renderRealNormal($thresholdAccrual), $this->renderRealNormal($threshold), 'l\'exercice en trésorerie se dit autrement qu\'un exercice à l\'engagement');

	}

	/** BOI-BAREME-000044 § 30 : l'exercice 2026 se compare à 421 000 €. */
	public function testRealNormalTakesTheThresholdOfTheJudgedYear(): void {

		$this->prepareRealNormal('2026');
		$this->createIncomes(2023, 100000.0);

		$this->assertEquals(421000, $this->getRealNormalThreshold('2026')['lines'][0]['limit'], 'le seuil de 2026, pas celui de 2025');

	}

	/** Avant le barème, la version passée de l'article 69, II b : 365 000 € pour 2020 à 2022 (version du 25/07/2020). */
	public function testRealNormalBefore2024ReadsThePastVersion(): void {

		$this->prepareRealNormal();
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['startDate' => '2021-01-01', 'endDate' => '2021-12-31']);
		$this->createIncomes(2018, 100000.0);
		$this->createIncomes(2019, 100000.0);
		$this->createIncomes(2020, 100000.0);

		$this->assertEquals([[ThresholdLib::CEILING, 100000.0, 365000]], $this->getLines($this->getRealNormalThreshold('2021')), 'le seuil des revenus 2021');

	}

	/** R17 : un exercice civil absent et sans saisie laisse la carte à mesurer, et sa saisie se propose. */
	public function testRealNormalMissingCivilExerciseIsIncomplete(): void {

		$this->prepareRealNormal();
		$this->createIncomes(2021, 450000.0);
		$this->createIncomes(2022, 450000.0);

		$threshold = $this->getRealNormalThreshold('2024');

		$this->assertEquals([2023], $threshold['missing'], '2023 manque');
		$this->assertEquals([ThresholdLib::INCOMPLETE, []], [$threshold['state'], $threshold['lines']], 'aucune moyenne sur deux exercices quand le troisième a existé');

	}

	/** Sans début d'activité, un exercice qui manque a pu ne jamais exister : la carte le dit. */
	public function testRealNormalAsksTheStartWhenAnExerciseIsMissing(): void {

		$this->prepareRealNormal();
		$this->createIncomes(2022, 450000.0);
		$this->createIncomes(2023, 450000.0);

		$this->assertFalse($this->getRealNormalThreshold('2024')['isStartedAtMissing'], 'le début d\'activité connu, rien à demander');

		$this->setStartedAt(NULL);
		$threshold = $this->getRealNormalThreshold('2024');

		$this->assertEquals([[2021], ThresholdLib::INCOMPLETE, TRUE], [$threshold['missing'], $threshold['state'], $threshold['isStartedAtMissing']], '2021 manque, peut-être parce qu\'elle précède l\'activité');

		$this->setStartedAt(2022);
		$threshold = $this->getRealNormalThreshold('2024');

		$this->assertEquals([[], ThresholdLib::UNDER, FALSE], [$threshold['missing'], $threshold['state'], $threshold['isStartedAtMissing']], 'l\'activité commencée en 2022, 2021 n\'est plus demandée et compte pour zéro');

		$this->setStartedAt(NULL);
		$this->createIncomes(2021, 450000.0);

		$this->assertFalse($this->getRealNormalThreshold('2024')['isStartedAtMissing'], 'rien ne manque, rien à demander');

	}

	/** Un exercice absent entre deux exercices connus appartient à l'activité : l'année du début ne le lèverait pas. */
	public function testRealNormalMissingBetweenExercisesAsksNoStart(): void {

		$this->prepareRealNormal();
		$this->createIncomes(2021, 450000.0);
		$this->createIncomes(2023, 450000.0);
		$this->setStartedAt(NULL);

		$threshold = $this->getRealNormalThreshold('2024');

		$this->assertEquals([[2022], ThresholdLib::INCOMPLETE, FALSE], [$threshold['missing'], $threshold['state'], $threshold['isStartedAtMissing']], '2022 manque après 2021, l\'activité avait commencé');

	}

	/** La saisie ne complète qu'une année civile : un exercice décalé absent laisse la carte à mesurer, en le nommant. */
	public function testRealNormalMissingShiftedExerciseIsIncomplete(): void {

		$this->prepareRealNormal();

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->updateFinancialYear($eFinancialYear2024, ['startDate' => '2023-07-01', 'endDate' => '2024-06-30']);

		$threshold = ThresholdLib::getRealNormal($this->eStructure, $this->getFinancialYear($eFinancialYear2024['id']))[ThresholdLib::REAL_NORMAL];

		$this->assertEquals([['2020-07-01', '2021-06-30'], ['2021-07-01', '2022-06-30'], ['2022-07-01', '2023-06-30']], $this->getPeriods($threshold), 'trois exercices de douze mois, décalés comme celui de la carte');
		$this->assertEquals([[], ThresholdLib::INCOMPLETE], [$threshold['missing'], $threshold['state']], 'aucune année à saisir, et rien à mesurer');

	}

	/** BOI-BA-REG-10-10 § 20 et § 110 : les années d'avant le début de l'activité comptent pour zéro, la moyenne porte toujours sur trois ans. */
	public function testRealNormalYearsBeforeTheStartCountForZero(): void {

		$this->prepareRealNormal();
		$this->setStartedAt(2023);
		$this->createIncomes(2023, 450000.0);

		$threshold = $this->getRealNormalThreshold('2024');

		$this->assertEquals([['2023-01-01', '2023-12-31']], $this->getPeriods($threshold), 'l\'exercice 2022 aurait fini avant le début de l\'activité');
		$this->assertEquals([[ThresholdLib::CEILING, 150000.0, 391000]], $this->getLines($threshold), '450 000 sur trois ans, sous le seuil');
		$this->assertEquals([['2021-12-31', '2022-12-31'], TRUE, ThresholdLib::UNDER], [$threshold['endDatesWithout'], $threshold['isCivilWithout'], $threshold['state']], '2021 et 2022 comptent pour zéro');

		$this->setStartedAt(2024);
		$this->assertEquals([], ThresholdLib::getRealNormal($this->eStructure, $this->financialYearByYear('2024')), 'au premier exercice, rien à mesurer');

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->updateFinancialYear($eFinancialYear2024, ['startDate' => '2024-04-01']);
		$this->assertEquals([], ThresholdLib::getRealNormal($this->eStructure, $this->getFinancialYear($eFinancialYear2024['id'])), 'un premier exercice ouvert en cours d\'année n\'a pas de précédent, bien que celui-ci finirait dans l\'année du début');

	}

	/** Deux exercices au-dessus du seuil en moyenne sur deux ans ne le sont plus sur trois, l'année d'avant le début comptant pour zéro. */
	public function testRealNormalTwoExercisesAverageOnThreeYears(): void {

		$this->prepareRealNormal();
		$this->setStartedAt(2022);
		$this->createIncomes(2022, 500000.0);
		$this->createIncomes(2023, 500000.0);

		$threshold = $this->getRealNormalThreshold('2024');

		$this->assertEquals([['2022-01-01', '2022-12-31'], ['2023-01-01', '2023-12-31']], $this->getPeriods($threshold), 'les deux exercices depuis le début');
		$this->assertEquals([[ThresholdLib::CEILING, 333333.33, 391000]], $this->getLines($threshold), '1 000 000 sur trois ans, et non 500 000 sur deux');
		$this->assertEquals([['2021-12-31'], ThresholdLib::UNDER], [$threshold['endDatesWithout'], $threshold['state']], '2021 compte pour zéro, la carte passe sous le seuil');

	}

	/** Sur un exercice décalé, les périodes d'avant le début se nomment par leur date de clôture, douze mois avant le premier exercice. */
	public function testRealNormalShiftedYearsBeforeTheStart(): void {

		$this->prepareRealNormal();
		$this->setStartedAt(2022);

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->updateFinancialYear($eFinancialYear2024, ['startDate' => '2023-07-01', 'endDate' => '2024-06-30']);

		$threshold = ThresholdLib::getRealNormal($this->eStructure, $this->getFinancialYear($eFinancialYear2024['id']))[ThresholdLib::REAL_NORMAL];

		$this->assertEquals([['2022-07-01', '2023-06-30']], $this->getPeriods($threshold), 'l\'exercice clos en 2022 aurait commencé avant le début de l\'activité');
		$this->assertEquals([['2021-06-30', '2022-06-30'], FALSE], [$threshold['endDatesWithout'], $threshold['isCivilWithout']], 'les périodes closes le 30/06/2021 et le 30/06/2022 comptent pour zéro');

	}

	/** BOI-BAREME-000044 § 40 : un GAEC prend 60 % de la limite par associé, dès deux associés et au-delà de quatre. */
	public function testRealNormalGaecTakesSixtyPercent(): void {

		$this->prepareRealNormal();
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => 2]);
		$this->createIncomes(2021, 450000.0);
		$this->createIncomes(2022, 450000.0);
		$this->createIncomes(2023, 450000.0);

		$threshold = $this->getRealNormalThreshold('2024');

		$this->assertEquals([[ThresholdLib::GROUP, 450000.0, 469200.0]], $this->getLines($threshold), 'deux associés, 60 % de la limite fois deux');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'sous le seuil du groupement');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['associates' => 6]);
		$this->assertEquals([[ThresholdLib::GROUP, 450000.0, 1407600.0]], $this->getLines($this->getRealNormalThreshold('2024')), 'six associés, sans plafond');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['associates' => NULL]);
		$threshold = $this->getRealNormalThreshold('2024');
		$this->assertEquals([TRUE, ThresholdLib::INCOMPLETE], [$threshold['associatesMissing'], $threshold['state']], 'sans associés, la limite reste à mesurer');

	}

	/** La carte du réel normal se montre au réel simplifié, hors impôt sur les sociétés, avec ou sans activité annexe. */
	public function testRealNormalPopulation(): void {

		$this->prepareIndividual();
		$this->assertEquals([], ThresholdLib::getRealNormal($this->eStructure, $this->financialYearByYear('2024')), 'au micro-BA, pas de réel normal');

		$this->prepareRealNormal();
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['incomeTax' => \financialYear\FinancialYear::IS]);
		$this->assertEquals([], ThresholdLib::getRealNormal($this->eStructure, $this->financialYearByYear('2024')), 'à l\'impôt sur les sociétés, pas de réel normal');

		$this->prepareRealNormal();
		$this->setAncillaryActivity(FALSE);
		$this->assertTrue(array_key_exists(ThresholdLib::REAL_NORMAL, ThresholdLib::getRealNormal($this->eStructure, $this->financialYearByYear('2024'))), 'sans activité annexe déclarée, la carte se montre');
		$this->assertEquals([\financialYear\Income::AGRICULTURAL], \financialYear\IncomeLib::getCategories(new \Collection()), 'et la saisie s\'ouvre sur la seule activité agricole');
		$this->assertTrue(new \financialYear\Income()->acceptCreate(), 'la saisie s\'accepte hors de la porte de l\'annexe');

	}

	/** Lot régime : au réel normal, la carte des seuils reste fermée, et la carte de la liasse mesure les mêmes recettes. */
	public function testRealNormalIsMeasuredOnARealNormalExercise(): void {

		$this->prepareRealNormal();
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['taxSystem' => \financialYear\FinancialYear::BA_REEL_NORMAL]);
		$this->createIncomes(2021, 391001.0);
		$this->createIncomes(2022, 391000.0);
		$this->createIncomes(2023, 391000.0);

		$eFinancialYear = $this->financialYearByYear('2024');

		$this->assertEquals([], ThresholdLib::getRealNormal($this->eStructure, $eFinancialYear), 'pas de carte des seuils au réel normal');
		$this->assertTrue(ThresholdLib::acceptMeasureRealNormal($eFinancialYear), 'la mesure s\'ouvre au réel normal');

		$threshold = ThresholdLib::measureRealNormal($this->eStructure, $eFinancialYear);

		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'les recettes justifient le réel normal');
		$this->assertEquals(391000.0, $threshold['limitReference'], 'le seuil de 2024, tel que la loi l\'énonce');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['incomeTax' => \financialYear\FinancialYear::IS]);
		$this->assertFalse(ThresholdLib::acceptMeasureRealNormal($this->financialYearByYear('2024')), 'à l\'impôt sur les sociétés, pas de mesure');

	}

	/** Lot régime : la référence d'un GAEC est la part de 60 % par associé exploitant, et une année sans barème n'en a pas. */
	public function testRealNormalReference(): void {

		$this->assertEquals(421000.0, ThresholdLib::getRealNormalReference(2026, FALSE));
		$this->assertEquals(252600.0, ThresholdLib::getRealNormalReference(2026, TRUE));
		$this->assertEquals(NULL, ThresholdLib::getRealNormalReference(2015, FALSE), 'aucun seuil emprunté à une autre année');

	}

	private function prepareRealNormal(string $year = '2024'): void {

		$this->prepareIndividual($year);
		$this->updateFinancialYear($this->financialYearByYear($year), ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => \financialYear\FinancialYear::IR]);

	}

	/** La carte du réel normal de l'exercice qui commence en `$year`. */
	private function getRealNormalThreshold(string $year): array {

		$thresholds = ThresholdLib::getRealNormal($this->eStructure, $this->financialYearByYear($year));

		$this->assertTrue(array_key_exists(ThresholdLib::REAL_NORMAL, $thresholds), 'le réel normal est mesuré sur l\'exercice '.$year);

		return $thresholds[ThresholdLib::REAL_NORMAL];

	}

	/** Les exercices de la carte du réel normal en [début, fin]. */
	private function getPeriods(array $threshold): array {
		return array_map(fn(array $exercise) => [$exercise['startDate'], $exercise['endDate']], $threshold['exercises']);
	}

	private function renderRealNormal(array $threshold): string {
		return new ThresholdUi(isCashReceipts: FALSE)->getList([ThresholdLib::REAL_NORMAL => $threshold], FALSE);
	}

	/** L'exercice `$year` de F1 en entreprise individuelle au micro-BA, une activité commencée bien avant, la porte ouverte. */
	private function prepareIndividual(string $year = '2024'): void {

		$this->updateFinancialYear($this->financialYearByYear($year), [
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
		]);

		$this->setStartedAt(2010);
		$this->setAncillaryActivity(TRUE);

	}

	/**
	 * L'exercice d'une structure sur F1 : 2026 ouvert le 01/12/2025, 2025 clos la veille. 2024, 2025 et 2026 rangent une
	 * catégorie pour que 2024 et 2025 se lisent par leurs exercices, 2023 se saisit. L'exercice 2025 range une
	 * catégorie commerciale, les deux autres `$category`, et la saisie de 2023 porte l'annexe `$annex2023`.
	 */
	private function prepareShifted(string $category = \financialYear\Income::COMMERCIAL_SALES, array $annex2023 = []): \financialYear\FinancialYear {

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->prepareIndividual('2026');
		$this->updateFinancialYear($eFinancialYear2025, ['endDate' => '2025-11-30']);
		$this->updateFinancialYear($eFinancialYear2026, ['startDate' => '2025-12-01']);
		$this->setCash($eFinancialYear2024);
		$this->setCash($eFinancialYear2025);
		$this->setCash($eFinancialYear2026);

		// À rebours : un compte créé se recopie sur les exercices suivants qui ne l'ont pas encore
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2026, $category);
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2025, \financialYear\Income::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, $category);

		$this->createIncomes(2023, 100000.0, annex: $annex2023);

		return $this->getFinancialYear($eFinancialYear2026['id']);

	}

	/** Par son id : un exercice décalé commence l'année d'avant, que `financialYearByYear()` confondrait. */
	private function getFinancialYear(int $id): \financialYear\FinancialYear {
		return \financialYear\FinancialYearLib::getAll()->find(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['id'] === $id)->first();
	}

	private function prepareGaec(?int $associates, string $year = '2024'): void {

		$this->prepareIndividual($year);
		$this->updateFinancialYear($this->financialYearByYear($year), ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => $associates]);

	}

	/**
	 * La ligne Agricole d'une année saisie, le TTC au-dessus du HT pour qu'une lecture du TTC se voie, et une ligne
	 * annexe par catégorie de `$annex`. Sans build() : le décor pose des montants que le panneau accepterait tous,
	 * et `createdBy`, que `SPECIAL(user)` ne peuple pas hors session web.
	 */
	private function createIncomes(int $year, float $excludingVat, float $subsidy = 0.0, array $annex = []): void {

		$eUser = \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get();

		\financialYear\IncomeLib::create(new \financialYear\Income([
			'year' => $year,
			'incomeCategory' => \financialYear\Income::AGRICULTURAL,
			'amountExcludingVat' => $excludingVat,
			'amountIncludingVat' => round($excludingVat * 1.1, 2),
			'amountTaxableIncludingVat' => NULL,
			'amountSubsidy' => $subsidy,
			'createdBy' => $eUser,
		]));

		foreach($annex as $category => $amount) {

			\financialYear\IncomeLib::create(new \financialYear\Income([
				'year' => $year,
				'incomeCategory' => $category,
				'amountExcludingVat' => $amount,
				'amountIncludingVat' => $amount,
				'amountTaxableIncludingVat' => 0.0,
				'amountSubsidy' => NULL,
				'createdBy' => $eUser,
			]));

		}

	}

	/**
	 * Les exercices tenus en trésorerie, que le micro-BA lit, quand F1 les tient à l'engagement. Sans build(), comme
	 * `updateFinancialYear()` : la tenue d'un exercice clos ne se change pas par un formulaire.
	 */
	private function setCash(\financialYear\FinancialYear $eFinancialYear): void {
		$this->updateFinancialYear($eFinancialYear, ['accountingType' => \financialYear\FinancialYear::CASH]);
	}

	private function setStartedAt(?int $startedAt): void {
		$this->eStructure['startedAt'] = $startedAt;
	}

	/** La carte du micro-BA de l'exercice qui commence en `$year`. */
	private function getThreshold(string $year): array {

		$thresholds = ThresholdLib::getMicroBa($this->eStructure, $this->financialYearByYear($year));

		$this->assertTrue(array_key_exists(ThresholdLib::MICRO_BA, $thresholds), 'le micro-BA est mesuré sur l\'exercice '.$year);

		return $thresholds[ThresholdLib::MICRO_BA];

	}

	/** Les lignes en [genre, montant, limite], pour qu'une comparaison les lise d'un coup. */
	private function getLines(array $threshold): array {
		return array_map(fn(array $line) => [$line['kind'], $line['amount'], $line['limit']], $threshold['lines']);
	}

	private function render(array $threshold): string {
		return new ThresholdUi(isCashReceipts: FALSE)->getList([ThresholdLib::MICRO_BA => $threshold], FALSE);
	}

}
?>
