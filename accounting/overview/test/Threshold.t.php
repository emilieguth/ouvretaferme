<?php
namespace overview;

/**
 * Le micro-BIC et le micro-BNC de l'activité annexe sur la page de l'exercice (bout 6, sous-lot 6a).
 *
 * Le décor est celui des éditions du micro (`journal\MicroBookFixtureTest`) : F1, une EARL au réel avec
 * des exercices civils de 2024 à 2027, devient dans la transaction de chaque méthode l'entreprise individuelle
 * au micro-BA qu'il faut. Les recettes portent des sous-comptes que le plan de F1 n'a pas (7079x), rangés
 * par le test lui-même : les écritures de F1 sur ses propres comptes n'ont pas de catégorie et ne comptent
 * dans aucun seuil.
 *
 * `structure.startedAt` se pose par chaque cas sur la structure du test, que la page passe de même : la
 * valeur de F1 en dev (2020) ne dit rien de ce qu'un cas éprouve.
 *
 * Lancement : dev/test package=overview file=Threshold
 */
class ThresholdTest extends \journal\MicroBookFixtureTest {

	const DESCRIPTION = 'Recette du décor des seuils';

	const CLASS_SALES = '70791';
	const CLASS_SERVICES = '70792';
	const CLASS_NON_COMMERCIAL = '70793';
	const CLASS_NON_COMMERCIAL_DISCOUNT = '70973';
	const CLASS_FURNISHED = '70794';
	const CLASS_FURNISHED_CLASSIFIED = '70795';
	const CLASS_GRANT_SALES = '74191';
	const CLASS_GRANT_NON_COMMERCIAL = '74193';
	const CLASS_INVESTMENT_GRANT_NON_COMMERCIAL = '74793';
	const CLASS_DISPOSAL_NON_COMMERCIAL = '75793';
	const CLASS_SUNDRY_NON_COMMERCIAL = '75883';
	const CLASS_INDEMNITY_NON_COMMERCIAL = '75873';
	const CLASS_SUNDRY_AGRICULTURAL = '75881';
	const CLASS_INDEMNITY_AGRICULTURAL = '75871';

	public function testOnlyAnIndividualMicroBaWithACategoryHasThresholds(): void {

		$this->setMicroBa(2026);
		$this->setStartedAt(2020);

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->setAncillaryActivity(TRUE);
		$this->assertEquals([], ThresholdLib::getMicro($this->eStructure, $eFinancialYear), 'aucune catégorie rangée, aucun seuil');

		$this->createAccount(self::CLASS_NON_COMMERCIAL, $this->financialYearByYear('2025'), \account\Account::NON_COMMERCIAL);
		$this->assertEquals([ThresholdLib::MICRO_BNC], array_keys(ThresholdLib::getMicro($this->eStructure, $this->financialYearByYear('2026'))), 'une catégorie non commerciale rangée sur une année de référence ouvre le micro-BNC, et lui seul');

		$this->setAncillaryActivity(FALSE);
		$this->assertEquals([], ThresholdLib::getMicro($this->eStructure, $this->financialYearByYear('2026')), 'sans activité annexe déclarée, aucun seuil');

		$this->setAncillaryActivity(TRUE);

		$this->updateFinancialYear($this->financialYearByYear('2026'), ['legalCategory' => 6598]);
		$this->assertEquals([], ThresholdLib::getMicro($this->eStructure, $this->financialYearByYear('2026')), 'une EARL au micro-BA n\'a ni micro-BIC ni micro-BNC');

		$this->updateFinancialYear($this->financialYearByYear('2026'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE]);
		$this->assertEquals([], ThresholdLib::getMicro($this->eStructure, $this->financialYearByYear('2026')), 'l\'entreprise individuelle au réel attend l\'article 75 (6b)');

		$this->updateFinancialYear($this->financialYearByYear('2026'), ['taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE]);
		$this->assertEquals([], ThresholdLib::getMicro($this->eStructure, $this->financialYearByYear('2026')), 'la micro-entreprise n\'a pas les cartes de l\'activité annexe');
		$this->assertTrue(array_key_exists(ThresholdLib::MICRO_ENTREPRISE, ThresholdLib::getAll($this->eStructure, $this->financialYearByYear('2026'))), 'elle a la sienne');

	}

	/**
	 * La carte d'une micro-entreprise : le total de l'exercice civil, celui du livre-journal, 741 compris, et aucun
	 * verdict, même à 250 000 €, faute de savoir quel seuil vaut pour elle. Les seuils sont ceux du barème
	 * (BOI-BAREME-000044 § 1, § 10, § 20 et § 50) : 188 700 €, 77 700 € et 15 000 € pour 2025, 203 100 €, 83 600 €
	 * et 15 000 € pour 2026 ; 2029, que le barème ne donne pas, reste inconnu.
	 */
	public function testTheMicroEntrepriseCardHasNoVerdict(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setStartedAt(2020);
			$this->setAncillaryActivity(FALSE);

			$this->updateFinancialYear($this->financialYearByYear('2025'), ['taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE, 'accountingMode' => $accountingMode]);
			$eFinancialYear = $this->financialYearByYear('2025');

			$before = ThresholdLib::getMicroEntreprise($eFinancialYear)[ThresholdLib::MICRO_ENTREPRISE];

			$this->createOperation($eFinancialYear, '701', \journal\Operation::CREDIT, 250000.0);
			$this->createOperation($eFinancialYear, '741', \journal\Operation::CREDIT, 1000.0);

			$thresholds = ThresholdLib::getAll($this->eStructure, $eFinancialYear);
			$card = $thresholds[ThresholdLib::MICRO_ENTREPRISE];

			$this->assertEquals(251000.0, round($card['total'] - $before['total'], 2), $regime.' : la vente et l\'aide du 741');
			$this->assertEquals(1000.0, round($card['aid'] - $before['aid'], 2), $regime.' : l\'aide du 741 est la part hors ventes');
			$this->assertEquals(
				round(array_sum(array_column(\journal\IncomeBookLib::getBook(2025)['sections'], 'total')), 2),
				$card['total'],
				$regime.' : la carte de l\'exercice civil égale le livre-journal de l\'année'
			);
			$this->assertEquals(NULL, $card['state'], $regime.' : aucun verdict');
			$this->assertFalse(array_key_exists(ThresholdLib::MICRO_ENTREPRISE, ThresholdLib::getSummary($thresholds)), $regime.' : la synthèse ne la retient pas');
			$this->assertEquals(2025, $card['year'], $regime.' : l\'exercice 2025 juge les revenus 2025');

			$this->assertEquals([188700, 77700, 77700, 15000, 77700, 77700], array_values(array_column($card['activities'], 'threshold')), $regime.' : les seuils 2025');

			// La carte se rend sans lever : son allure se juge dans Chrome
			$this->assertTrue(new ThresholdUi(isCashReceipts: FALSE)->getPanel($eFinancialYear, $thresholds, FALSE, FALSE) instanceof \Panel, $regime.' : le panneau se rend avec la carte');

		});

		$this->assertEquals([203100, 83600, 83600, 15000, 83600, 83600], array_values(array_column(ThresholdLib::getMicroEntrepriseActivities(2026), 'threshold')), 'les seuils 2026');
		$this->assertEquals([NULL, NULL, NULL, NULL, NULL, NULL], array_values(array_column(ThresholdLib::getMicroEntrepriseActivities(2029), 'threshold')), 'un millésime absent du barème reste inconnu');

	}

	public function testUnderTheLimits(): void {

		$this->prepareNonCommercial(2026, [2025 => 4250.0, 2024 => 5543.0]);

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);

		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'sous le seuil les deux années');
		$this->assertEquals(2026, $threshold['year'], 'l\'exercice 2026 juge les revenus 2026');
		$this->assertEquals([2025, 2024], $threshold['years'], 'sur 2025 puis 2024');
		$this->assertEquals([[2025, 4250.0, 83600], [2024, 5543.0, 83600]], $this->getLines($threshold), 'chaque année au seuil des revenus 2026, à 83 600 €');
		$this->assertEquals(NULL, $threshold['consequence'], 'aucune conséquence sous les limites');

	}

	public function testAnAvoirComesOff(): void {

		$this->prepareNonCommercial(2026, [2025 => 4250.0, 2024 => 0.0]);

		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_NON_COMMERCIAL, \journal\Operation::DEBIT, 250.0, '2025-09-01');
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_NON_COMMERCIAL, \journal\Operation::CREDIT, 999.0, '2025-01-01', isOpening: TRUE);

		$this->assertEquals([2025, 4000.0, 83600], $this->getLines($this->getThreshold(2026, ThresholdLib::MICRO_BNC))[0], 'l\'avoir vient en moins, l\'à-nouveau ne compte pas');

	}

	/**
	 * Un rabais du 709 rangé dans la catégorie vient en moins de ses recettes. Non rangé, il n'est lu par aucune
	 * catégorie, comme toute vente non rangée.
	 */
	public function testADiscountComesOffItsCategory(): void {

		$this->prepareNonCommercial(2026, [2025 => 4250.0, 2024 => 0.0]);

		$this->createAccount(self::CLASS_NON_COMMERCIAL_DISCOUNT, $this->financialYearByYear('2025'), \account\Account::NON_COMMERCIAL);
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_NON_COMMERCIAL_DISCOUNT, \journal\Operation::DEBIT, 250.0, '2025-09-01');
		$this->createOperation($this->financialYearByYear('2025'), '709', \journal\Operation::DEBIT, 100.0, '2025-09-01');

		$this->assertEquals([2025, 4000.0, 83600], $this->getLines($this->getThreshold(2026, ThresholdLib::MICRO_BNC))[0], 'le rabais rangé vient en moins, le 709 non rangé ne compte pas');

	}

	public function testThePreviousYearAloneDecides(): void {

		$this->prepareNonCommercial(2026, [2025 => 90000.0, 2024 => 50000.0]);

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], '2025 au-dessus de 83 600 €');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_NEXT, $threshold['consequence'], '2024 sous le seuil : le régime tient en 2026, 2026 décidera de 2027');

	}

	public function testTwoYearsAboveEndTheRegime(): void {

		$this->prepareNonCommercial(2026, [2025 => 90000.0, 2024 => 85000.0]);

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'les deux années au-dessus');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_NOW, $threshold['consequence'], 'le régime cesse dès les revenus 2026 (BOI-BNC-DECLA-20-10 § 100)');

	}

	public function testTheYearBeforeAloneChangesNothing(): void {

		$this->prepareNonCommercial(2026, [2025 => 10000.0, 2024 => 90000.0]);

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], '2024 seule au-dessus : 2025 sous le seuil suffit au régime de 2026');
		$this->assertEquals(NULL, $threshold['consequence'], 'aucune conséquence');

	}

	/** Une recette de 80 000 € en 2024 dépasse le seuil des revenus 2025 (77 700 €), pas celui des revenus 2026 (83 600 €). */
	public function testTheThresholdIsTheJudgedYearOne(): void {

		$this->prepareNonCommercial(2026, [2025 => 0.0, 2024 => 80000.0]);
		$this->setMicroBa(2025);

		$threshold2025 = $this->getThreshold(2025, ThresholdLib::MICRO_BNC);
		$this->assertEquals([2024, 80000.0, 77700], $this->getLines($threshold2025)[0], 'l\'exercice 2025 compare 2024 au seuil des revenus 2025');
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold2025['state'], '2024 au-dessus et 2023 hors de Ouvretaferme : la question ne se tranche pas');
		$this->assertEquals([2023], $threshold2025['missing'], '2023 manque');

		$threshold2026 = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals([2024, 80000.0, 83600], $this->getLines($threshold2026)[1], 'l\'exercice 2026 compare la même année au seuil des revenus 2026');
		$this->assertEquals(ThresholdLib::UNDER, $threshold2026['state'], 'sous les limites en 2026');

	}

	/** B6-A25 : 2023 n'a aucun exercice, 2024 en a un qui ne commence qu'en février. Sans invitation à saisir au micro. */
	public function testAYearWithoutExerciseIsNotAPartialYear(): void {

		$this->prepareNonCommercial(2026, [2025 => 0.0, 2024 => 1000.0]);
		$this->setMicroBa(2025);

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['startDate' => '2024-02-01']);

		$threshold = $this->getThreshold(2025, ThresholdLib::MICRO_BNC);
		$this->assertEquals([2023, 2024], $threshold['missing'], 'les deux années manquent');
		$this->assertEquals([2024], $threshold['partial'], 'seule 2024 est couverte en partie');
		$this->assertEquals([], $threshold['unranged'], 'aucun exercice non rangé');

		$html = new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE);

		$this->assertFalse(str_contains($html, \financialYear\IncomeUi::url(2023)), 'le micro n\'invite pas à saisir (B6-A23)');

	}

	public function testAPreviousYearWithAHoleIsMissing(): void {

		$this->prepareNonCommercial(2026, [2025 => 1000.0, 2024 => 1000.0]);

		$this->updateFinancialYear($this->financialYearByYear('2025'), ['startDate' => '2025-02-01']);

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], 'janvier 2025 n\'est couvert par aucun exercice');
		$this->assertEquals([2025], $threshold['missing'], '2025 manque, 2024 est lue');
		$this->assertEquals([2025], $threshold['partial'], 'un exercice touche 2025 sans la couvrir (B6-A25)');
		$this->assertEquals([[2024, 1000.0, 83600]], $this->getLines($threshold), 'seule 2024 a sa ligne');

	}

	/**
	 * B6-A6 : deux années de référence closes avant que l'annexe soit rangée. Leurs 708 ne se distinguent pas
	 * des recettes agricoles, et ces années ne se lisent pas à 0 €.
	 */
	public function testAYearWithoutCategoryIsNotReadAsZero(): void {

		$this->setMicroBa(2026);
		$this->setStartedAt(2020);
		$this->setAncillaryActivity(TRUE);

		$this->createAccount(self::CLASS_NON_COMMERCIAL, $this->financialYearByYear('2026'), \account\Account::NON_COMMERCIAL);

		foreach(['2025', '2024'] as $year) {
			$this->createOperation($this->financialYearByYear($year), '70800', \journal\Operation::CREDIT, 90000.0, $year.'-06-01');
			$this->updateFinancialYear($this->financialYearByYear($year), ['status' => \financialYear\FinancialYear::CLOSE]);
		}

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], 'deux années sans catégorie ne disent pas « sous les limites »');
		$this->assertEquals([2024, 2025], $threshold['missing'], 'les deux années sont nommées, dans l\'ordre chronologique');
		$this->assertEquals([], $this->getLines($threshold), 'aucune ligne à 0 €');
		$this->assertEquals([2024, 2025], array_keys($threshold['unranged']), 'les deux années manquent faute de rangement, pas faute d\'exercice (B6-A15)');

		$html = new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE);

		$this->assertFalse(str_contains($html, \financialYear\IncomeUi::url(2024)), 'le micro ne lit pas la saisie et n\'y invite pas');
		$this->assertFalse(str_contains($html, AncillaryResultUi::urlRange(\structure\Structure::getConnected(), $this->financialYearByYear('2024'))), 'un exercice clos ne se range plus (B6-A16)');

	}

	/** Le micro-BIC des revenus 2024 n'est pas dans les constantes, le micro-BNC l'est (77 700 € de 2023 à 2025). */
	public function testAnUnknownVintageIsSaid(): void {

		$this->setMicroBa(2024);
		$this->setStartedAt(2020);
		$this->setAncillaryActivity(TRUE);

		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_SALES);

		$threshold = $this->getThreshold(2024, ThresholdLib::MICRO_BIC);
		$this->assertFalse($threshold['isKnown'], 'le micro-BIC des revenus 2024 n\'est pas dans les constantes');
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], 'un millésime absent laisse la carte incomplète');

		$this->createAccount(self::CLASS_NON_COMMERCIAL, $this->financialYearByYear('2024'), \account\Account::NON_COMMERCIAL);

		$this->assertTrue($this->getThreshold(2024, ThresholdLib::MICRO_BNC)['isKnown'], 'le micro-BNC des revenus 2024 est à 77 700 €');

	}

	/** La scène a7 de la planche : les services au-dessus en 2025, le global en dessous. */
	public function testMicroBicComparesTheGlobalAndEachCategory(): void {

		$this->setMicroBa(2026);
		$this->setStartedAt(2020);
		$this->setAncillaryActivity(TRUE);

		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_SERVICES, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_SERVICES);

		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_SALES, \journal\Operation::CREDIT, 38900.0, '2025-06-01');
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_SERVICES, \journal\Operation::CREDIT, 86200.0, '2025-06-01');
		$this->createOperation($this->financialYearByYear('2024'), self::CLASS_SALES, \journal\Operation::CREDIT, 41200.0, '2024-06-01');
		$this->createOperation($this->financialYearByYear('2024'), self::CLASS_SERVICES, \journal\Operation::CREDIT, 79500.0, '2024-06-01');

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BIC);

		$this->assertEquals([
			[2025, 125100.0, 203100],
			[2025, 86200.0, 83600],
			[2024, 120700.0, 203100],
			[2024, 79500.0, 83600],
		], $this->getLines($threshold), 'par année, le global au 1° puis les services au 2°, sans ligne de meublé non rangé');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'les services de 2025 dépassent');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_NEXT, $threshold['consequence'], '2024 reste sous ses deux limites');
		$this->assertEquals(\account\Account::COMMERCIAL_SERVICES, $threshold['overKind'], 'seuls les services dépassent');

	}

	/**
	 * Le meublé classé et les chambres d'hôtes sont des prestations du 2° (article 50-0 du CGI, 1, 2° ;
	 * BOI-BIC-DECLA-10-10-20 § 180) : leurs recettes s'ajoutent aux services sous la limite de 83 600 €, et au global.
	 * 50 000 € de services et 40 000 € de chambres d'hôtes font 90 000 €, au-dessus, quand chacun reste en dessous.
	 */
	public function testFurnishedClassifiedCountsWithServices(): void {

		$this->setMicroBa(2026);
		$this->setStartedAt(2020);
		$this->setAncillaryActivity(TRUE);

		$this->createAccount(self::CLASS_SERVICES, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_SERVICES);
		$this->createAccount(self::CLASS_FURNISHED_CLASSIFIED, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_FURNISHED_CLASSIFIED);

		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_SERVICES, \journal\Operation::CREDIT, 50000.0, '2025-06-01');
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_FURNISHED_CLASSIFIED, \journal\Operation::CREDIT, 40000.0, '2025-06-01');
		$this->createOperation($this->financialYearByYear('2024'), self::CLASS_FURNISHED_CLASSIFIED, \journal\Operation::CREDIT, 30000.0, '2024-06-01');

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BIC);

		$this->assertEquals([
			[2025, 90000.0, 203100],
			[2025, 90000.0, 83600],
			[2024, 30000.0, 203100],
			[2024, 30000.0, 83600],
		], $this->getLines($threshold), 'le meublé classé compte au global et avec les services, sans ligne propre');
		$this->assertEquals(\account\Account::COMMERCIAL_SERVICES, $threshold['overKind'], 'la limite des services dépasse par leur somme');

	}

	/** Sans compte de services, le meublé classé seul porte la ligne de la limite du 2°. */
	public function testFurnishedClassifiedAloneHasTheServicesLimit(): void {

		$this->setMicroBa(2026);
		$this->setStartedAt(2020);
		$this->setAncillaryActivity(TRUE);

		$this->createAccount(self::CLASS_FURNISHED_CLASSIFIED, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_FURNISHED_CLASSIFIED);

		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_FURNISHED_CLASSIFIED, \journal\Operation::CREDIT, 12000.0, '2025-06-01');

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BIC);

		$this->assertEquals([
			[2025, 12000.0, 203100],
			[2025, 12000.0, 83600],
			[2024, 0.0, 203100],
			[2024, 0.0, 83600],
		], $this->getLines($threshold), 'le global et la limite du 2°');

	}

	/** L'exemple du BOI-BIC-DECLA-10-10-20 § 35 : 100 000 € sur 153 jours font 238 562 € en année entière. */
	public function testTheCreationYearIsBroughtToAWholeYear(): void {

		$this->prepareCreation();
		$this->setStartedAt(2024);

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals([2024 => '2024-08-01'], $threshold['prorata'], 'l\'année de création se dit avec sa date de début');
		$this->assertEquals([2024, 238562.09, 83600], $this->getLines($threshold)[1], '100 000 × 365 / 153');

	}

	public function testWithoutStartedAtThereIsNoProrata(): void {

		$this->prepareCreation();
		$this->setStartedAt(NULL);

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals([], $threshold['prorata'], 'sans date de début de l\'activité, aucune année n\'est une année de création');
		$this->assertEquals([2024], $threshold['missing'], 'un premier exercice ouvert en août laisse 2024 incomplète');
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], '2025 au-dessus, et 2024 ne se lit pas');

	}

	public function testAYearBeforeTheActivityIsNotMissing(): void {

		$this->prepareNonCommercial(2026, [2025 => 90000.0, 2024 => 0.0]);
		$this->setStartedAt(2025);

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals([], $threshold['missing'], '2024 précède l\'activité');
		$this->assertEquals([[2025, 90000.0, 83600]], $this->getLines($threshold), 'seule 2025 a sa ligne');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_NEXT, $threshold['consequence'], 'une seule année au-dessus');

	}

	/** Une structure créée l'année jugée n'a aucune année à comparer : aucune carte (verdict du maquetteur). */
	public function testAStructureCreatedTheJudgedYearHasNoCard(): void {

		$this->prepareNonCommercial(2026, [2025 => 0.0, 2024 => 0.0]);
		$this->setStartedAt(2026);

		$this->assertEquals([], ThresholdLib::getMicro($this->eStructure, $this->financialYearByYear('2026')), 'ni ligne ni année absente, pas de carte');

	}

	/** Un exercice décalé juge les revenus de l'année où il se termine, et lit une année sur deux exercices. */
	public function testAShiftedExerciseJudgesItsEndYear(): void {

		$this->prepareShifted(rangedFrom: '2025');

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals(2026, $threshold['year'], 'du 01/07/2025 au 30/06/2026 : les revenus 2026');
		$this->assertEquals([2025, 2024], $threshold['years'], 'sur 2025 et 2024');
		$this->assertEquals([[2025, 90000.0, 83600]], $this->getLines($threshold), 'les 90 000 € du 01/03/2025 sont lus sur l\'exercice qui finit au 30/06/2025');
		$this->assertEquals([2024], $threshold['missing'], 'l\'exercice 2023-2024 n\'est pas rangé : 2024 ne se lit pas');

	}

	/** B6-A6 : un seul exercice non rangé qui recoupe l'année suffit à ne pas la lire. */
	public function testAShiftedExerciseAdoptingTheAnnexDoesNotReadItsPastAtZero(): void {

		$this->prepareShifted(rangedFrom: '2026');

		$threshold = $this->getThreshold(2026, ThresholdLib::MICRO_BNC);
		$this->assertEquals([2024, 2025], $threshold['missing'], 'le premier semestre 2025 est sur un exercice non rangé');
		$this->assertEquals([], $this->getLines($threshold), 'aucune ligne à 0 €');
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], 'ni sous ni au-dessus');

	}

	/**
	 * Une subvention est une recette du micro-BNC (BOI-BNC-BASE-20-20 § 110), pas du chiffre d'affaires du
	 * micro-BIC (BOI-BIC-DECLA-10-10-20 § 1). La quote-part virée au résultat (747) ne compte pas : au micro-BNC,
	 * la subvention d'équipement compte l'année de son encaissement (§ 130 et § 140).
	 */
	public function testAGrantCountsAsNonCommercialIncome(): void {

		$this->prepareNonCommercial(2026, [2025 => 4000.0, 2024 => 0.0]);

		$this->createAccount(self::CLASS_GRANT_NON_COMMERCIAL, $this->financialYearByYear('2024'), \account\Account::NON_COMMERCIAL);
		$this->createAccount(self::CLASS_INVESTMENT_GRANT_NON_COMMERCIAL, $this->financialYearByYear('2024'), \account\Account::NON_COMMERCIAL);
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_GRANT_NON_COMMERCIAL, \journal\Operation::CREDIT, 1500.0, '2025-09-01');
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_INVESTMENT_GRANT_NON_COMMERCIAL, \journal\Operation::CREDIT, 700.0, '2025-09-01');

		$this->assertEquals([2025, 5500.0, 83600], $this->getLines($this->getThreshold(2026, ThresholdLib::MICRO_BNC))[0], 'la subvention rangée compte, le 747 non');

		$sections = \journal\IncomeBookLib::getSections('2025-01-01', '2025-12-31', new \Collection([$this->financialYearByYear('2025')['id'] => $this->financialYearByYear('2025')]));
		$this->assertEquals(5500.0, $sections[\account\Account::NON_COMMERCIAL]['total'], 'la case 5HQ du livre lit la même subvention, sans le 747');

	}

	public function testAGrantDoesNotCountAsCommercialIncome(): void {

		$this->setMicroBa(2026);
		$this->setStartedAt(2020);
		$this->setAncillaryActivity(TRUE);

		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_GRANT_SALES, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_SALES);
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_SALES, \journal\Operation::CREDIT, 12000.0, '2025-06-01');
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_GRANT_SALES, \journal\Operation::CREDIT, 3000.0, '2025-06-01');

		$this->assertEquals([2025, 12000.0, 203100], $this->getLines($this->getThreshold(2026, ThresholdLib::MICRO_BIC))[0], 'la subvention rangée en vente ne compte pas au micro-BIC');

		$sections = \journal\IncomeBookLib::getSections('2025-01-01', '2025-12-31', new \Collection([$this->financialYearByYear('2025')['id'] => $this->financialYearByYear('2025')]));
		$this->assertEquals(12000.0, $sections[\account\Account::COMMERCIAL_SALES]['total'], 'ni dans la case du livre');

	}

	/**
	 * Une annexe commerciale et non commerciale fait masse de ses recettes au seuil du micro-BNC (article 96 B du
	 * CGI) : 2025 dépasse 83 600 € à deux, sans que chaque part dépasse le sien. Sans meublé non classé, la part
	 * commerciale n'a plus de limite propre à juger, donc plus de carte.
	 */
	public function testAMixedAnnexSumsItsIncomeAtTheMicroBncThreshold(): void {

		$this->prepareMixed();

		$thresholds = ThresholdLib::getMicro($this->eStructure, $this->financialYearByYear('2026'));
		$this->assertEquals([ThresholdLib::MICRO_BNC], array_keys($thresholds), 'une seule carte, celle de la masse');

		$threshold = $thresholds[ThresholdLib::MICRO_BNC];
		$this->assertTrue($threshold['isMixed'], 'la carte sait qu\'elle fait masse');
		$this->assertEquals([[2025, 90000.0, 83600], [2024, 50000.0, 83600]], $this->getLines($threshold), 'ventes et recettes non commerciales ensemble');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'la masse de 2025 dépasse');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_NEXT, $threshold['consequence'], '2024 reste en dessous');

	}

	/** Le plafond du meublé de tourisme non classé continue de juger la part commerciale (96 B, troisième phrase, qui renvoie à l'article 50-0). */
	public function testAMixedAnnexKeepsTheFurnishedLimit(): void {

		$this->prepareMixed();

		$this->createAccount(self::CLASS_FURNISHED, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_FURNISHED);
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_FURNISHED, \journal\Operation::CREDIT, 16000.0, '2025-06-01');

		$thresholds = ThresholdLib::getMicro($this->eStructure, $this->financialYearByYear('2026'));
		$this->assertEquals([ThresholdLib::MICRO_BIC, ThresholdLib::MICRO_BNC], array_keys($thresholds), 'la part commerciale garde sa carte pour le meublé');

		$this->assertEquals([[2025, 16000.0, 15000], [2024, 0.0, 15000]], $this->getLines($thresholds[ThresholdLib::MICRO_BIC]), 'le meublé seul, sans global ni services');
		$this->assertEquals(\account\Account::COMMERCIAL_FURNISHED, $thresholds[ThresholdLib::MICRO_BIC]['overKind'], 'le meublé dépasse');
		$this->assertEquals([2025, 106000.0, 83600], $this->getLines($thresholds[ThresholdLib::MICRO_BNC])[0], 'le meublé entre aussi dans la masse');

	}

	/**
	 * Un compte non commercial rangé qui n'a rien encaissé ne fait pas masse : l'annexe reste commerciale, et ses
	 * ventes se jugent au micro-BIC.
	 */
	public function testAnEmptyNonCommercialAccountDoesNotMakeTheAnnexMixed(): void {

		$this->setMicroBa(2026);
		$this->setStartedAt(2020);
		$this->setAncillaryActivity(TRUE);

		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_NON_COMMERCIAL, $this->financialYearByYear('2024'), \account\Account::NON_COMMERCIAL);
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_SALES, \journal\Operation::CREDIT, 100000.0, '2025-06-01');

		$thresholds = ThresholdLib::getMicro($this->eStructure, $this->financialYearByYear('2026'));

		$this->assertEquals(ThresholdLib::UNDER, $thresholds[ThresholdLib::MICRO_BIC]['state'], 'les ventes restent sous les limites du micro-BIC');
		$this->assertEquals([2025, 100000.0, 203100], $this->getLines($thresholds[ThresholdLib::MICRO_BIC])[0], 'au seuil global des ventes');
		$this->assertFalse($thresholds[ThresholdLib::MICRO_BNC]['isMixed'], 'pas de masse sans recette non commerciale');

	}

	/**
	 * Les produits divers de gestion courante (758), indemnités du 7587 comprises, rangés en non commerciale sont
	 * des recettes du micro-BNC (BOI-BNC-DECLA-20-10 § 40, § 60 et § 80), le 757 non. Les sections
	 * agricoles n'en lisent pas davantage qu'avant : le 7587 seul, pas le reste du 758.
	 */
	public function testSundryIncomeCountsAsNonCommercialIncome(): void {

		$this->prepareNonCommercial(2026, [2025 => 4000.0, 2024 => 0.0]);

		foreach([self::CLASS_SUNDRY_NON_COMMERCIAL, self::CLASS_INDEMNITY_NON_COMMERCIAL, self::CLASS_DISPOSAL_NON_COMMERCIAL] as $class) {
			$this->createAccount($class, $this->financialYearByYear('2024'), \account\Account::NON_COMMERCIAL);
		}

		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_SUNDRY_NON_COMMERCIAL, \journal\Operation::CREDIT, 300.0, '2025-09-01');
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_INDEMNITY_NON_COMMERCIAL, \journal\Operation::CREDIT, 200.0, '2025-09-01');
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_DISPOSAL_NON_COMMERCIAL, \journal\Operation::CREDIT, 900.0, '2025-09-01');
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_SUNDRY_AGRICULTURAL, \journal\Operation::CREDIT, 50.0, '2025-09-01');
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_INDEMNITY_AGRICULTURAL, \journal\Operation::CREDIT, 70.0, '2025-09-01');

		$this->assertEquals([2025, 4500.0, 83600], $this->getLines($this->getThreshold(2026, ThresholdLib::MICRO_BNC))[0], 'le 758 et le 7587 rangés comptent, le 757 non');

		$sections = \journal\IncomeBookLib::getSections('2025-01-01', '2025-12-31', new \Collection([$this->financialYearByYear('2025')['id'] => $this->financialYearByYear('2025')]));
		$this->assertEquals(4500.0, $sections[\account\Account::NON_COMMERCIAL]['total'], 'la case 5HQ du livre lit les mêmes recettes');
		$this->assertEquals(70.0, $sections[\journal\IncomeBookLib::AGRICULTURAL]['total'], 'la section agricole lit le 7587 non rangé, pas le reste du 758');

	}

	/**
	 * L'exercice de l'année jugée au micro-BA, et les recettes non commerciales des années de référence au 1er
	 * juin. Le compte se crée une seule fois, sur le plus ancien exercice : `AccountLib::create()` le recopie
	 * dans les exercices suivants, et un second appel sur l'un d'eux heurterait l'unicité (exercice, numéro).
	 */
	private function prepareNonCommercial(int $year, array $amounts): void {

		$this->setMicroBa($year);
		$this->setStartedAt(2020);
		$this->setAncillaryActivity(TRUE);

		ksort($amounts);

		$isCreated = FALSE;

		foreach($amounts as $yearRead => $amount) {

			$eFinancialYear = $this->findFinancialYearByYear((string)$yearRead);

			if($eFinancialYear->empty()) {
				continue;
			}

			if($isCreated === FALSE) {
				$this->createAccount(self::CLASS_NON_COMMERCIAL, $eFinancialYear, \account\Account::NON_COMMERCIAL);
				$isCreated = TRUE;
			}

			if($amount > 0) {
				$this->createOperation($eFinancialYear, self::CLASS_NON_COMMERCIAL, \journal\Operation::CREDIT, $amount, $yearRead.'-06-01');
			}

		}

	}

	/**
	 * Les exercices de F1 décalés au 1er juillet : 2023-2024, 2024-2025 (clos) et 2025-2026, celui de la page.
	 * Le compte non commercial est rangé à partir de l'exercice qui se termine en `$rangedFrom`, et 90 000 € sont
	 * encaissés le 01/03/2025, sur l'exercice 2024-2025. Les exercices se lisent avant le décalage :
	 * `financialYearByYear()` les retrouve par l'année où ils commencent.
	 */
	private function prepareShifted(string $rangedFrom): void {

		$this->setMicroBa(2026);
		$this->setStartedAt(2020);
		$this->setAncillaryActivity(TRUE);

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->updateFinancialYear($eFinancialYear2024, ['startDate' => '2023-07-01', 'endDate' => '2024-06-30']);
		$this->updateFinancialYear($eFinancialYear2025, ['startDate' => '2024-07-01', 'endDate' => '2025-06-30']);
		$this->updateFinancialYear($eFinancialYear2026, ['startDate' => '2025-07-01', 'endDate' => '2026-06-30']);

		$eFinancialYearRanged = match($rangedFrom) {
			'2025' => $eFinancialYear2025,
			'2026' => $eFinancialYear2026,
		};

		$this->createAccount(self::CLASS_NON_COMMERCIAL, $eFinancialYearRanged, \account\Account::NON_COMMERCIAL);
		$this->createOperation($eFinancialYear2025, self::CLASS_NON_COMMERCIAL, \journal\Operation::CREDIT, 90000.0, '2025-03-01');

		$this->updateFinancialYear($eFinancialYear2025, ['status' => \financialYear\FinancialYear::CLOSE]);

	}

	/** Le premier exercice de F1 ouvert le 01/08/2024, 100 000 € dessus, et 90 000 € en 2025. */
	private function prepareCreation(): void {

		$this->prepareNonCommercial(2026, [2025 => 90000.0, 2024 => 0.0]);

		$eFinancialYear2024 = $this->financialYearByYear('2024');

		$this->updateFinancialYear($eFinancialYear2024, ['startDate' => '2024-08-01']);
		$this->createOperation($eFinancialYear2024, self::CLASS_NON_COMMERCIAL, \journal\Operation::CREDIT, 100000.0, '2024-09-01');

	}

	private function setStartedAt(?int $startedAt): void {
		$this->eStructure['startedAt'] = $startedAt;
	}

	/** Une annexe de ventes et de recettes non commerciales, 90 000 € en 2025 et 50 000 € en 2024. */
	private function prepareMixed(): void {

		$this->setMicroBa(2026);
		$this->setStartedAt(2020);
		$this->setAncillaryActivity(TRUE);

		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_NON_COMMERCIAL, $this->financialYearByYear('2024'), \account\Account::NON_COMMERCIAL);

		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_SALES, \journal\Operation::CREDIT, 50000.0, '2025-06-01');
		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_NON_COMMERCIAL, \journal\Operation::CREDIT, 40000.0, '2025-06-01');
		$this->createOperation($this->financialYearByYear('2024'), self::CLASS_SALES, \journal\Operation::CREDIT, 30000.0, '2024-06-01');
		$this->createOperation($this->financialYearByYear('2024'), self::CLASS_NON_COMMERCIAL, \journal\Operation::CREDIT, 20000.0, '2024-06-01');

	}

	/** Les seuils de l'exercice qui se termine en `$year`. */
	private function getThreshold(int $year, string $type): array {

		$eFinancialYear = \financialYear\FinancialYearLib::getAll()->find(fn(\financialYear\FinancialYear $eFinancialYear) => str_starts_with($eFinancialYear['endDate'], (string)$year), limit: 1);

		$thresholds = ThresholdLib::getMicro($this->eStructure, $eFinancialYear);

		$this->assertTrue(array_key_exists($type, $thresholds), 'le seuil '.$type.' est mesuré sur l\'exercice '.$year);

		return $thresholds[$type];

	}

	/** Les lignes en [année, montant, limite], pour qu'une comparaison les lise d'un coup. */
	private function getLines(array $threshold): array {
		return array_map(fn(array $line) => [$line['year'], $line['amount'], $line['limit']], $threshold['lines']);
	}

}
?>
