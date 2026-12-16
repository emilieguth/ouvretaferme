<?php
namespace overview;

/**
 * Une seule déclaration de TVA pour les recettes agricoles et celles de l'activité annexe (article 298 bis,
 * III bis), bout 6, sous-lot 6c.
 *
 * Le décor est celui de l'article 75 (`journal\MicroBookFixtureTest`) : F1, une EARL avec des exercices civils
 * de 2024 à 2027, mise au simplifié agricole et assujettie. L'exercice de la page est 2024, dont les trois
 * années de référence (2021 à 2023) n'ont aucun exercice et se lisent par la saisie. Le cas de l'année de
 * création prend l'exercice 2025, dont 2024 se lit par l'exercice.
 *
 * Lancement : dev/test package=overview file=Article298Bis
 */
class Article298BisTest extends \journal\MicroBookFixtureTest {

	const DESCRIPTION = 'Recette du décor de l\'article 298 bis';

	const CLASS_SALES = '70791';
	const CLASS_DISCOUNT = '70971';
	const CLASS_AGRICULTURAL = '70111';
	const CLASS_VAT_REFUND = '74111';

	private ?bool $hasVatBefore = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->hasVatBefore = \structure\Structure::getConnected()->conf()['hasVat'];

	}

	public function tearDown(): void {

		\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatBefore;

		parent::tearDown();

	}

	/**
	 * BOI-TVA-SECT-80-10-20-30 § 270, premier exemple : recettes agricoles de 190 000, 190 000 et 100 000 €,
	 * recettes accessoires de 30 000, 45 000 et 55 000 €. Moyenne accessoire 43 333 €, sous 100 000 € et sous la
	 * moitié de la moyenne agricole, 80 000 €.
	 */
	public function testTheFirstExampleOfParagraph270IsUnderTheLimits(): void {

		$this->prepare2024();

		$this->createIncomes(2021, 190000.0, 30000.0);
		$this->createIncomes(2022, 190000.0, 45000.0);
		$this->createIncomes(2023, 100000.0, 55000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([2021, 2022, 2023], $threshold['years'], 'les trois années civiles avant l\'ouverture de l\'exercice 2024');
		$this->assertEquals([[ThresholdLib::CEILING, 43333.33, 100000], [ThresholdLib::HALF, 43333.33, 80000.0]], $this->getLines($threshold), 'moyenne taxée de 43 333,33 € contre 100 000 € et 80 000 €');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'sous les deux limites');
		$this->assertEquals(NULL, $threshold['consequence'], 'aucune conséquence');
		$this->assertFalse($threshold['isUntaxed'], 'des recettes sont taxées');
		$this->assertEquals([2021 => 30000.0, 2022 => 45000.0, 2023 => 55000.0], $threshold['annex'], 'le détail porte la part taxée (B6-A33)');

		$h = new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE);

		$this->assertTrue(str_contains($h, 'photovoltaïque'), 'le rappel du photovoltaïque hors du premier exercice (B6-9)');
		$this->assertTrue(str_contains($h, \financialYear\IncomeUi::url(2021)), 'les années saisies se rouvrent par leur lien');

	}

	/**
	 * § 270, second exemple : recettes agricoles de 220 000, 190 000 et 100 000 €, recettes accessoires de
	 * 110 000, 90 000 et 110 000 €. Moyenne accessoire 103 333 €, au-dessus de 100 000 €.
	 *
	 * Le § 270 se trompe sur la moitié, qu'il chiffre à 105 000 € : (220 000 + 190 000 + 100 000) / 3 = 170 000 €,
	 * dont la moitié fait 85 000 € (relu mot pour mot le 07/10/2026). Le test attend 85 000 €,
	 * et non le chiffre du texte : la moyenne dépasse alors les deux limites. Le dépassement du plafond seul est
	 * éprouvé par le cas du GAEC, celui de la moitié seule par le cas suivant.
	 */
	public function testTheSecondExampleOfParagraph270IsOver(): void {

		$this->prepare2024();

		$this->createIncomes(2021, 220000.0, 110000.0);
		$this->createIncomes(2022, 190000.0, 90000.0);
		$this->createIncomes(2023, 100000.0, 110000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([[ThresholdLib::CEILING, 103333.33, 100000], [ThresholdLib::HALF, 103333.33, 85000.0]], $this->getLines($threshold), 'moyenne taxée de 103 333,33 € contre 100 000 € et 85 000 €');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'au-dessus');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_GENERAL_VAT, $threshold['consequence'], 'un seul dépassement suffit (§ 330)');

	}

	/** B6-A29 : le seuil d'un GAEC s'apprécie au niveau du groupement, sans multiplication par le nombre d'associés. */
	public function testAGaecKeepsTheSingleCeiling(): void {

		$this->prepare2024();
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => 2]);

		$this->createIncomes(2021, 400000.0, 150000.0);
		$this->createIncomes(2022, 400000.0, 150000.0);
		$this->createIncomes(2023, 400000.0, 150000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([[ThresholdLib::CEILING, 150000.0, 100000], [ThresholdLib::HALF, 150000.0, 200000.0]], $this->getLines($threshold), 'deux associés, toujours 100 000 €, et sous la moitié');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'le plafond seul suffit à dépasser');

	}

	/** § 330, l'autre côté : sous 100 000 €, la seule moitié des recettes agricoles suffit à dépasser. */
	public function testTheHalfAloneIsEnough(): void {

		$this->prepare2024();

		$this->createIncomes(2021, 100000.0, 60000.0);
		$this->createIncomes(2022, 100000.0, 60000.0);
		$this->createIncomes(2023, 100000.0, 60000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([[ThresholdLib::CEILING, 60000.0, 100000], [ThresholdLib::HALF, 60000.0, 50000.0]], $this->getLines($threshold), 'sous le plafond, au-dessus de la moitié');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'au-dessus');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_GENERAL_VAT, $threshold['consequence'], 'même conséquence (R20)');

	}

	public function testUntaxedReceiptsAreSaid(): void {

		$this->prepare2024();

		$this->createIncomes(2021, 100000.0, 0.0, 30000.0);
		$this->createIncomes(2022, 100000.0, 0.0, 30000.0);
		$this->createIncomes(2023, 100000.0, 0.0, 30000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertTrue($threshold['isUntaxed'], 'les 30 000 € par an ne sont pas taxés (B6-A1)');
		$this->assertEquals(0.0, $threshold['lines'][0]['amount'], 'seule la part taxée compte');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'sous les limites');

	}

	/** B6-A3 : incomplet tant qu'une année manque, même quand les autres disent qu'il passera. */
	public function testAMissingYearIsNamed(): void {

		$this->prepare2024();

		$this->createIncomes(2021, 100000.0, 1000.0);
		$this->createIncomes(2023, 100000.0, 1000.0);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], '2022 ne se mesure pas');
		$this->assertEquals([2022], $threshold['missing'], '2022 est nommée');
		$this->assertEquals([], $threshold['lines'], 'aucune moyenne sur deux années');

		$this->assertTrue(
			str_contains(new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE), \financialYear\IncomeUi::url(2022)),
			'la saisie est offerte'
		);

	}

	/**
	 * § 280 : l'activité commence le 15/03/2024, l'exercice 2025 ne lit que 2024, couverte par l'exercice. Le
	 * plafond est réduit au prorata temporis, 100 000 × 292 / 365 = 80 000 €, et les recettes se lisent telles
	 * quelles (B6-A32, B6-A34). Une vente à 0 % n'est pas soumise à la TVA (B6-9).
	 */
	public function testTheCreationYearReducesTheCeiling(): void {

		$this->prepareVat('2025');
		$this->setStartedAt(2024);

		$eFinancialYear2024 = $this->financialYearByYear('2024');

		$this->updateFinancialYear($eFinancialYear2024, ['startDate' => '2024-03-15']);
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 10000.0, '2024-06-01', vatRate: 20.0);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 5000.0, '2024-06-01', vatRate: 0.0);

		$threshold = $this->getThreshold('2025');

		$this->assertEquals([2024], $threshold['years'], 'les premières années, l\'année précédente seule');
		$this->assertEquals([2024 => '2024-03-15'], $threshold['prorata'], 'l\'année de création se dit avec sa date de début');
		$this->assertEquals(12000.0, $threshold['annex'][2024], '10 000 € HT à 20 %, sans la vente à 0 % ni prorata des recettes');
		$this->assertEquals([ThresholdLib::CEILING, 12000.0, 80000.0], $this->getLines($threshold)[0], 'le plafond réduit à 80 000 €');

		$h = new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE);

		$this->assertTrue(str_contains($h, 'est réduit à'), 'la carte de la TVA réduit le plafond plutôt que de ramener les recettes (B6-A34)');

	}

	/**
	 * Le prorata réduit le plafond sans toucher la moitié : 90 000 € taxés sur 80 000 € de plafond, mais sous la
	 * moitié de 200 000 € agricoles réels.
	 */
	public function testTheReducedCeilingAloneIsOver(): void {

		$this->prepareVat('2025');
		$this->setStartedAt(2024);

		$eFinancialYear2024 = $this->financialYearByYear('2024');

		$this->updateFinancialYear($eFinancialYear2024, ['startDate' => '2024-03-15']);
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 75000.0, '2024-06-01', vatRate: 20.0);
		$this->createOperation($eFinancialYear2024, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 400000.0, '2024-06-01');

		$threshold = $this->getThreshold('2025');

		$this->assertEquals([[ThresholdLib::CEILING, 90000.0, 80000.0], [ThresholdLib::HALF, 90000.0, 200000.0]], $this->getLines($threshold), 'au-dessus du plafond réduit, sous la moitié des recettes réelles');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'le badge se calcule sur le plafond réduit');

	}

	/**
	 * B6-A37 : le § 280 ne réduit le plafond que « dans le cas où l'exercice comptable coïncide avec l'année
	 * civile ». Un premier exercice du 15/03/2024 au 28/02/2025 garde le plafond entier.
	 */
	public function testAShiftedCreationExerciseKeepsTheWholeCeiling(): void {

		$this->prepareVat('2025');
		$this->setStartedAt(2024);

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');

		$this->updateFinancialYear($eFinancialYear2025, ['startDate' => '2025-03-01', 'vatOptionFinancialYear' => FALSE]);
		$this->updateFinancialYear($eFinancialYear2024, ['startDate' => '2024-03-15', 'endDate' => '2025-02-28']);
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 10000.0, '2024-06-01', vatRate: 20.0);

		$threshold = $this->getThreshold('2025');

		$this->assertEquals([2024], $threshold['years'], 'les premières années, l\'année précédente seule');
		$this->assertEquals([], $threshold['prorata'], 'aucun prorata quand l\'exercice ne coïncide pas avec l\'année civile');
		$this->assertEquals([ThresholdLib::CEILING, 12000.0, 100000], $this->getLines($threshold)[0], 'le plafond reste entier');

	}

	/**
	 * B6-A36 : dans une moyenne de trois ans où entre l'année de création, le plafond reste entier. L'activité
	 * commence le 15/03/2024, l'exercice 2027 lit 2024 à 2026.
	 */
	public function testTheCreationYearInAnAverageKeepsTheWholeCeiling(): void {

		$this->prepareVat('2027');
		$this->setStartedAt(2024);

		$eFinancialYear2024 = $this->financialYearByYear('2024');

		$this->updateFinancialYear($eFinancialYear2024, ['startDate' => '2024-03-15']);
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 10000.0, '2024-06-01', vatRate: 20.0);

		$threshold = $this->getThreshold('2027');

		$this->assertEquals([2024, 2025, 2026], $threshold['years'], 'la moyenne de trois ans');
		$this->assertEquals([], $threshold['prorata'], 'aucun prorata dans la moyenne');
		$this->assertEquals([ThresholdLib::CEILING, 4000.0, 100000], $this->getLines($threshold)[0], 'le plafond reste entier');

	}

	/** B6-A30 : au premier exercice, rien n'est mesuré, ni badge ni rappel du photovoltaïque. */
	public function testTheFirstExerciseHasNoBadge(): void {

		$this->prepare2024();
		$this->setStartedAt(2024);

		$threshold = $this->getThreshold('2024');

		$this->assertTrue($threshold['isFirstExercise'], 'premier exercice');
		$this->assertEquals([], $threshold['lines'], 'rien à mesurer');

		$h = new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE);

		$this->assertFalse(str_contains($h, 'Sous les limites'), 'aucun badge');
		$this->assertFalse(str_contains($h, 'photovoltaïque'), 'aucun rappel sur ce qui ne se mesure pas');

	}

	/** B6-A27, et la structure qui n'est pas au simplifié agricole, pas assujettie ou sans activité annexe. */
	public function testOutsideThePopulationThereIsNoCard(): void {

		$this->prepare2024();

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['vatSystem' => NULL]);
		$this->assertEquals([], ThresholdLib::getVat($this->eStructure, $this->financialYearByYear('2024')), 'un régime de TVA non confirmé ne se juge pas (B6-A27)');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['vatSystem' => \financialYear\FinancialYear::REEL_SIMPLIFIE]);
		$this->assertEquals([], ThresholdLib::getVat($this->eStructure, $this->financialYearByYear('2024')), 'hors du simplifié agricole, le III bis ne joue pas');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE]);

		\structure\Structure::getConnected()->conf()['hasVat'] = FALSE;
		$this->assertEquals([], ThresholdLib::getVat($this->eStructure, $this->financialYearByYear('2024')), 'une structure non assujettie n\'a pas de carte');
		\structure\Structure::getConnected()->conf()['hasVat'] = TRUE;

		$this->setAncillaryActivity(FALSE);
		$this->assertEquals([], ThresholdLib::getVat($this->eStructure, $this->financialYearByYear('2024')), 'sans activité annexe déclarée, aucune carte');

	}

	/**
	 * Le III bis ne dépend pas de l'imposition des bénéfices : une société à l'impôt sur les sociétés, qui n'a pas
	 * de carte de l'article 75, a celle de la TVA.
	 */
	public function testACompanyAtCorporateTaxHasTheCard(): void {

		$this->prepare2024();
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['incomeTax' => \financialYear\FinancialYear::IS]);

		$thresholds = ThresholdLib::getAll($this->eStructure, $this->financialYearByYear('2024'));

		$this->assertFalse(array_key_exists(ThresholdLib::ARTICLE_75, $thresholds), 'rien ne se rattache à l\'impôt sur les sociétés');
		$this->assertTrue(array_key_exists(ThresholdLib::VAT, $thresholds), 'la TVA se suit quand même');

	}

	/** B6-A28 et B6-A31 : un exercice décalé n'a de carte que sans l'option de l'exercice, réponse donnée. */
	public function testAShiftedExerciseNeedsTheCivilYear(): void {

		$this->prepare2024();

		// Un exercice construit à partir de celui de la page, sans écriture : seule la porte est éprouvée ici, et
		// un exercice décalé en base chevaucherait celui de 2025
		$eFinancialYear = clone $this->financialYearByYear('2024');
		$eFinancialYear['endDate'] = '2025-06-30';
		$eFinancialYear['vatFrequency'] = \financialYear\FinancialYear::ANNUALLY;
		$eFinancialYear['status'] = \financialYear\FinancialYear::OPEN;
		$eFinancialYear['closeDate'] = NULL;

		$eFinancialYear['vatOptionFinancialYear'] = TRUE;
		$this->assertEquals([], ThresholdLib::getVat($this->eStructure, $eFinancialYear), 'sous l\'option, les années d\'imposition ne sont plus civiles (B6-A28)');

		$eFinancialYear['vatOptionFinancialYear'] = NULL;
		$this->assertEquals([], ThresholdLib::getVat($this->eStructure, $eFinancialYear), 'option pas encore renseignée (B6-A31)');

		$eFinancialYear['vatOptionFinancialYear'] = FALSE;
		$this->assertTrue(array_key_exists(ThresholdLib::VAT, ThresholdLib::getVat($this->eStructure, $eFinancialYear)), 'sans l\'option, les années civiles');

		$eFinancialYear['vatOptionFinancialYear'] = NULL;
		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = '2025-09-30';
		$this->assertTrue(array_key_exists(ThresholdLib::VAT, ThresholdLib::getVat($this->eStructure, $eFinancialYear)), 'un exercice clos sans réponse vaut « sans option »');

		$eFinancialYear = clone $this->financialYearByYear('2024');
		$eFinancialYear['vatFrequency'] = \financialYear\FinancialYear::ANNUALLY;
		$eFinancialYear['vatOptionFinancialYear'] = NULL;
		$this->assertTrue(array_key_exists(ThresholdLib::VAT, ThresholdLib::getVat($this->eStructure, $eFinancialYear)), 'un exercice civil se lit en années civiles sans poser la question');

	}

	/**
	 * C1 de l'architecte : avec les deux cartes, la page ne paie que la porte de la TVA de plus que l'article 75
	 * seul. Les années se lisent une fois, et la part taxée est une colonne de la requête existante (C2).
	 */
	public function testBothCardsReadTheYearsOnce(): void {

		$this->prepare2024();

		$this->createIncomes(2022, 190000.0, 30000.0);
		$this->createIncomes(2023, 190000.0, 45000.0);

		// 2024 se lit par son exercice, pour que la requête des écritures soit comptée
		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 10000.0, '2024-06-01', vatRate: 20.0);

		$eFinancialYearBoth = $this->financialYearByYear('2025');
		$this->updateFinancialYear($eFinancialYearBoth, ['vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => \financialYear\FinancialYear::IR]);
		$eFinancialYearBoth = $this->financialYearByYear('2025');

		$eFinancialYearArticle75 = clone $eFinancialYearBoth;
		$eFinancialYearArticle75['vatSystem'] = NULL;

		// Une première lecture remplit les mémos du plan et des exercices, que les deux mesures trouvent alors pleins
		ThresholdLib::getAll($this->eStructure, $eFinancialYearBoth);

		$both = $this->countQueries(fn() => ThresholdLib::getAll($this->eStructure, $eFinancialYearBoth));
		$article75 = $this->countQueries(fn() => ThresholdLib::getAll($this->eStructure, $eFinancialYearArticle75));
		$door = $this->countQueries(fn() => \structure\ConfigurationLib::getHasVatByDate($this->eStructure, $eFinancialYearBoth['startDate']));

		$thresholds = ThresholdLib::getAll($this->eStructure, $eFinancialYearBoth);

		$this->assertEquals([ThresholdLib::ARTICLE_75, ThresholdLib::VAT, ThresholdLib::REAL_NORMAL], array_keys($thresholds), 'les trois cartes du réel, dans l\'ordre de la planche');
		$this->assertEquals($article75 + $door, $both, 'la carte de la TVA ne coûte que sa porte');

	}

	/**
	 * BOI-TVA-SECT-80-10-20-30 § 290 : les recettes agricoles du plafond sont celles des opérations agricoles, et le
	 * remboursement forfaitaire n'en est pas une. L'article 75 le garde (`Article75Test`).
	 */
	public function testTheVatRefundIsNotAnAgriculturalReceipt(): void {

		$this->prepareVat('2025');
		$this->setStartedAt(2010);

		$this->createIncomes(2022, 190000.0, 30000.0);
		$this->createIncomes(2023, 190000.0, 45000.0);

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 10000.0, '2024-06-01', vatRate: 20.0);

		$before = $this->getThreshold('2025');

		$this->createOperation($eFinancialYear2024, self::CLASS_VAT_REFUND, \journal\Operation::CREDIT, 30000.0, '2024-06-01');

		$after = $this->getThreshold('2025');

		$this->assertEquals([[ThresholdLib::CEILING, 29000.0, 100000], [ThresholdLib::HALF, 29000.0, 63333.34]], $this->getLines($before), 'moyenne taxée de 29 000 € contre 100 000 € et 63 333,34 €');
		$this->assertEquals($this->getLines($before), $this->getLines($after), 'la moitié des recettes agricoles ne compte pas le remboursement forfaitaire');

	}

	/** Un rabais du 709 rangé dans la catégorie annexe vient en moins de sa part taxée, au TTC par son taux. */
	public function testADiscountComesOffTheTaxedPart(): void {

		$this->prepareVat('2025');
		$this->setStartedAt(2010);

		$this->createIncomes(2022, 190000.0, 30000.0);
		$this->createIncomes(2023, 190000.0, 45000.0);

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_DISCOUNT, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 10000.0, '2024-06-01', vatRate: 20.0);
		$this->createOperation($eFinancialYear2024, self::CLASS_DISCOUNT, \journal\Operation::DEBIT, 400.0, '2024-06-01', vatRate: 20.0);

		$this->assertEquals([ThresholdLib::CEILING, 28840.0, 100000], $this->getLines($this->getThreshold('2025'))[0], 'moyenne taxée de (30 000 + 45 000 + (10 000 - 400) × 1,2) / 3');

	}

	/** L'exercice 2024 de F1 au réel, à l'impôt sur le revenu et au simplifié agricole, assujetti, l'activité commencée bien avant. */
	private function prepare2024(): void {

		$this->prepareVat('2024');
		$this->setStartedAt(2010);

	}

	private function prepareVat(string $year): void {

		$this->updateFinancialYear($this->financialYearByYear($year), [
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			'incomeTax' => \financialYear\FinancialYear::IR,
			'vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE,
			'vatFrequency' => \financialYear\FinancialYear::ANNUALLY,
			'vatOptionFinancialYear' => NULL,
		]);

		\structure\Structure::getConnected()->conf()['hasVat'] = TRUE;
		$this->setAncillaryActivity(TRUE);

		$this->assertTrue(\structure\ConfigurationLib::getHasVatByDate($this->eStructure, $this->financialYearByYear($year)['startDate']), 'F1 est assujettie à la date de l\'exercice');

	}

	/**
	 * Une année saisie : la ligne agricole, et une ligne commerciale dont `$taxable` est soumis à la TVA, et
	 * `$untaxed` ne l'est pas. Sans build() : le décor pose des montants que le panneau accepterait tous (HT égal
	 * au TTC, aucune aide, la part taxée dans le TTC), et `createdBy`, que `SPECIAL(user)` ne peuple pas hors
	 * session web.
	 */
	private function createIncomes(int $year, float $agricultural, float $taxable, float $untaxed = 0.0): void {

		$eUser = \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get();

		\financialYear\IncomeLib::create(new \financialYear\Income([
			'year' => $year,
			'incomeCategory' => \financialYear\Income::AGRICULTURAL,
			'amountExcludingVat' => $agricultural,
			'amountIncludingVat' => $agricultural,
			'amountTaxableIncludingVat' => NULL,
			'amountSubsidy' => 0.0,
			'createdBy' => $eUser,
		]));

		\financialYear\IncomeLib::create(new \financialYear\Income([
			'year' => $year,
			'incomeCategory' => \financialYear\Income::COMMERCIAL_SALES,
			'amountExcludingVat' => $taxable + $untaxed,
			'amountIncludingVat' => $taxable + $untaxed,
			'amountTaxableIncludingVat' => $taxable,
			'amountSubsidy' => NULL,
			'createdBy' => $eUser,
		]));

	}

	private function setStartedAt(?int $startedAt): void {
		$this->eStructure['startedAt'] = $startedAt;
	}

	/** La carte de la TVA de l'exercice qui commence en `$year`. */
	private function getThreshold(string $year): array {

		$thresholds = ThresholdLib::getVat($this->eStructure, $this->financialYearByYear($year));

		$this->assertTrue(array_key_exists(ThresholdLib::VAT, $thresholds), 'la TVA est mesurée sur l\'exercice '.$year);

		return $thresholds[ThresholdLib::VAT];

	}

	/** Les lignes en [limite, montant, plafond], pour qu'une comparaison les lise d'un coup. */
	private function getLines(array $threshold): array {
		return array_map(fn(array $line) => [$line['kind'], $line['amount'], $line['limit']], $threshold['lines']);
	}

}
?>
