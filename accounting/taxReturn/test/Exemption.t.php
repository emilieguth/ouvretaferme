<?php
namespace taxReturn;

/**
 * L'exonération des plus-values des petites entreprises (article 151 septies du CGI), chantier cession-immo, lot L9.
 *
 * Les seuils viennent du II du texte (350 000 € et 450 000 €, bornes comprises), la fenêtre des recettes du IV, les
 * cinq ans et le sinistre du V, la compensation du VI, la DEP de l'article 73 du CGI, II, 4, et l'exemple 3 du § 490 de
 * BOI-BIC-PVMV-40-10-10-20 (exercices clos au 30/09).
 *
 * Décor : F1, une EARL aux exercices civils 2024 à 2027 (`journal\MicroBookFixtureTest`), que chaque cas fait
 * entreprise individuelle au régime qu'il lui faut. L'exercice de cession est 2024 : ses deux années, 2022 et 2023,
 * n'ont aucun exercice et se lisent par la saisie, aux montants du cas. Les cas qui lisent des exercices les posent
 * avant ceux de F1 (2009 à 2013), avec leurs seules écritures, et jugent un exercice de cession en mémoire.
 *
 * Lancement : dev/test package=taxReturn file=Exemption
 */
class ExemptionTest extends \journal\MicroBookFixtureTest {

	const DESCRIPTION = 'Recette du décor du 151 septies';

	const CLASS_AGRICULTURAL = '70111';
	const CLASS_SALES = '70791';

	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getAdministrator());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	// ----- Les recettes -----

	/** Au micro-BA, la moyenne des recettes est au plus de 193 800 €, sous le premier seuil : rien ne se lit. */
	public function testMicroReadsNoReceipts(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA);

		$exemption = $this->getSmallBusiness();

		$this->assertEquals(1.0, $exemption['rate'], 'exonération totale');
		$this->assertEquals(ExemptionLib::MICRO, $exemption['reason'], 'par le régime');
		$this->assertEquals(NULL, $exemption['receipts'], 'sans moyenne lue');
		$this->assertEquals([2022, 2023], $exemption['years'], 'les deux années civiles d\'avant la clôture');

	}

	/** « Inférieures ou égales à 350 000 € » : la borne est exonérée en totalité. */
	public function testTotalLimitIsIncluded(): void {

		$this->prepare();
		$this->createIncome(2022, 350000.0);
		$this->createIncome(2023, 350000.0);

		$exemption = $this->getSmallBusiness();

		$this->assertEquals(350000.0, $exemption['receipts'], 'la moyenne HT des deux années saisies');
		$this->assertEquals(1.0, $exemption['rate'], 'exonération totale à la borne');
		$this->assertEquals(ExemptionLib::RECEIPTS, $exemption['reason']);

	}

	/** Entre les seuils, le taux est (450 000 − R) / 100 000 : 400 000 € de moyenne en exonèrent la moitié. */
	public function testPartialRate(): void {

		$this->prepare();
		$this->createIncome(2022, 300000.0);
		$this->createIncome(2023, 500000.0);

		$exemption = $this->getSmallBusiness();

		$this->assertEquals(400000.0, $exemption['receipts'], 'la moyenne et non la dernière année');
		$this->assertEquals(0.5, $exemption['rate'], 'la moitié');

	}

	/** « Supérieures ou égales à 450 000 € » : rien n'est exonéré à la borne, et 1 000 € en dessous en exonèrent 1 %. */
	public function testPartialLimitIsExcluded(): void {

		$this->prepare();
		$this->createIncome(2022, 450000.0);
		$this->createIncome(2023, 450000.0);

		$this->assertEquals(0.0, $this->getSmallBusiness()['rate'], 'aucune exonération à la borne');

		$this->updateIncome(2023, 448000.0);

		$this->assertEquals(0.01, $this->getSmallBusiness()['rate'], '449 000 € de moyenne');

	}

	public function testAMissingYearIsToVerify(): void {

		$this->prepare();
		$this->createIncome(2022, 100000.0);

		$exemption = $this->getSmallBusiness();

		$this->assertEquals(NULL, $exemption['rate'], 'à vérifier');
		$this->assertEquals(ExemptionLib::RECEIPTS_MISSING, $exemption['reason']);
		$this->assertEquals([2023], $exemption['yearsMissing'], 'l\'année à saisir');
		$this->assertEquals(NULL, $exemption['receipts'], 'aucune moyenne sur une seule année');

	}

	/**
	 * L'écran de l'exonération partage les années à saisir entre celles qu'on saisit soi-même et celles qui restent
	 * au comptable, sans en perdre une ; un utilisateur déconnecté ne se voit proposer aucune saisie.
	 */
	public function testLinksShareTheMissingYears(): void {

		$this->prepare();
		$this->createIncome(2022, 100000.0);

		// Le droit sur l'année de création lit le type de la structure, que seule la structure lue en entier connaît
		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$exemption = ExemptionLib::applyLinks($this->getSmallBusiness(), $eStructure, new \financialYear\FinancialYear());

		$this->assertEquals(\law\ReferenceLib::getUrl(ExemptionLib::REFERENCE, \law\ReferenceLib::getVersion(ExemptionLib::REFERENCE)), $exemption['url'], 'le lien vers l\'article');

		$years = array_merge($exemption['yearsWritable'], $exemption['yearsUnwritable']);
		sort($years);

		$this->assertEquals([2023], $years, 'chaque année à saisir, une fois');

		\user\ConnectionLib::setOnline(new \user\User());

		$exemption = ExemptionLib::applyLinks($this->getSmallBusiness(), $eStructure, new \financialYear\FinancialYear());

		$this->assertEquals([[], [2023], FALSE], [$exemption['yearsWritable'], $exemption['yearsUnwritable'], $exemption['canWriteStartedAt']], 'rien à saisir sans connexion');

	}

	// ----- Ce qui revient à la liasse -----
	// `isLeftToTaxReturn` seul : `canTaxReturn` ne se juge pas sur F1, qui n'est pas dans la bêta de la liasse. La bêta
	// est couverte par financialYear/Feature, le droit d'écrire sur une liasse déposée ou non par taxReturn/Entry.

	/** Des recettes toutes saisissables se saisissent, et le calcul les reprend : rien ne revient à la liasse. */
	public function testReceiptsAllWritableAreNotLeftToTheTaxReturn(): void {

		$this->prepare();

		$exemption = ExemptionLib::applyLinks($this->getSmallBusiness(), \structure\StructureLib::getById($this->eStructure['id']), new \financialYear\FinancialYear());

		$this->assertEquals([[2022, 2023], [2022, 2023]], [$exemption['yearsMissing'], $exemption['yearsWritable']], 'les deux années se saisissent');
		$this->assertFalse($exemption['isLeftToTaxReturn'], 'rien ne revient à la liasse');

	}

	/** Une année encore ouverte ne se saisit pas (IncomeLib::acceptYear()) : la part exonérée revient à la liasse. */
	public function testReceiptsPartlyWritableAreLeftToTheTaxReturn(): void {

		$this->prepare();
		$this->setClock('2023-06-01 12:00:00');

		$exemption = ExemptionLib::applyLinks($this->getSmallBusiness(), \structure\StructureLib::getById($this->eStructure['id']), new \financialYear\FinancialYear());

		$this->assertEquals([[2022], [2023]], [$exemption['yearsWritable'], $exemption['yearsUnwritable']], '2022 se saisit, pas 2023');
		$this->assertTrue($exemption['isLeftToTaxReturn'], 'la part exonérée revient à la liasse');

	}

	/** Un exercice décalé tenu ailleurs ne se remplace par aucune saisie : la part exonérée revient à la liasse. */
	public function testExercisesMissingAreLeftToTheTaxReturn(): void {

		$this->prepare(startedAt: 2000);

		$this->createOperation($this->insertFinancialYear('2010-07-01', '2011-06-30'), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 300000.0, '2011-03-01');

		$exemption = ExemptionLib::applyLinks($this->getSmallBusiness($this->getFinancialYearInMemory('2011-07-01', '2012-06-30')), \structure\StructureLib::getById($this->eStructure['id']), new \financialYear\FinancialYear());

		$this->assertEquals([ExemptionLib::RECEIPTS_MISSING, []], [$exemption['reason'], $exemption['yearsMissing']], 'des exercices manquent, aucune année');
		$this->assertTrue($exemption['isLeftToTaxReturn'], 'la part exonérée revient à la liasse');

	}

	/** Une activité annexe non rattachée et une DEP possible, lue ou non, laissent la part exonérée à la liasse. */
	public function testAncillaryAndDepAreLeftToTheTaxReturn(): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$this->prepare(startedAt: 2000);
		$this->setAncillaryActivity(TRUE);
		$this->prepareAncillary();

		$exemption = ExemptionLib::applyLinks($this->getSmallBusiness($this->getFinancialYearInMemory('2013-01-01', '2013-12-31')), $eStructure, new \financialYear\FinancialYear());

		$this->assertEquals(ExemptionLib::ANCILLARY, $exemption['reason']);
		$this->assertTrue($exemption['isLeftToTaxReturn'], 'l\'activité annexe revient à la liasse');

		$this->setAncillaryActivity(FALSE);
		$this->prepare(\financialYear\FinancialYear::MICRO_BA);
		$this->saveDepReported($this->financialYearByYear('2024'), 5000);

		$cases = [
			ExemptionLib::DEP => $this->disposal(isHeldTwoYears: FALSE, entryDate: '2024-03-01', shortGain: 2000.0),
			ExemptionLib::DEP_UNREAD => $this->disposal(isHeldTwoYears: FALSE, entryDate: '2023-06-01', shortGain: 2000.0),
		];

		foreach($cases as $reason => $disposal) {

			$exemption = ExemptionLib::applyLinks(ExemptionLib::applyAmounts($this->getSmallBusiness(), [$disposal]), $eStructure, new \financialYear\FinancialYear());

			$this->assertEquals($reason, $exemption['reason']);
			$this->assertTrue($exemption['isLeftToTaxReturn'], $reason.' revient à la liasse');

		}

	}

	/**
	 * Une année d'avant la création compte pour zéro (BOI-BIC-PVMV-40-10-10-20 § 190). Les cinq ans manquent, et le
	 * taux des recettes reste celui qu'un sinistre retient.
	 */
	public function testAYearBeforeTheStartCountsZero(): void {

		$this->prepare(startedAt: 2023);
		$this->createIncome(2023, 800000.0);

		$exemption = $this->getSmallBusiness();

		$this->assertEquals(400000.0, $exemption['receipts'], '2022 compte pour zéro, sans saisie');
		$this->assertEquals([], $exemption['yearsMissing'], 'et ne se demande pas');
		$this->assertEquals(0.5, $exemption['receiptsRate'], 'le taux des recettes');
		$this->assertEquals(0.0, $exemption['rate'], 'mais une activité de moins de cinq ans');
		$this->assertEquals(ExemptionLib::ACTIVITY, $exemption['reason']);

	}

	/**
	 * L'exemple 3 du § 490 : des exercices clos au 30/09 font, pour l'exercice clos le 30/09/N, la moyenne des exercices
	 * clos les 30/09/N-1 et N-2. Celui du 30/09/N-3 n'en est pas.
	 */
	public function testParagraph490Example3(): void {

		$this->prepare(startedAt: 2000);

		$this->createOperation($this->insertFinancialYear('2009-10-01', '2010-09-30'), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 900000.0, '2010-03-01');
		$this->createOperation($this->insertFinancialYear('2010-10-01', '2011-09-30'), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 300000.0, '2011-03-01');
		$this->createOperation($this->insertFinancialYear('2011-10-01', '2012-09-30'), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 500000.0, '2012-03-01');

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2012-10-01', '2013-09-30'));

		$this->assertEquals([2011, 2012], $exemption['years']);
		$this->assertEquals(400000.0, $exemption['receipts'], 'les exercices clos en 2011 et 2012, sans celui de 2010');
		$this->assertEquals(0.5, $exemption['rate']);

	}

	/**
	 * Un exercice de dix-huit mois clos en N-1 se ramène à douze mois, et l'année N-2 qu'il couvre n'a pas d'exercice
	 * clos : la moyenne ne porte que sur lui. L'exercice d'avant, clos en N-3, n'est pas dans la fenêtre, alors que
	 * la chaîne des exercices précédents l'aurait pris.
	 */
	public function testAnEighteenMonthExerciseIsProrated(): void {

		$this->prepare(startedAt: 2000);

		$this->createOperation($this->insertFinancialYear('2010-01-01', '2010-12-31'), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 900000.0, '2010-06-01');
		$this->createOperation($this->insertFinancialYear('2011-01-01', '2012-06-30'), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 540000.0, '2011-06-01');

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2012-07-01', '2013-12-31'));

		$this->assertEquals([2011, 2012], $exemption['years']);
		$this->assertEquals(360000.0, $exemption['receipts'], '540 000 € sur dix-huit mois, 360 000 € sur douze');
		$this->assertEquals([], $exemption['yearsMissing'], '2011 est couverte par l\'exercice de dix-huit mois');
		$this->assertEquals(0.9, $exemption['rate']);

	}

	/**
	 * Un exercice de Ouvretaferme ouvert en cours d'année ne couvre pas cette année : son début appartient à un exercice
	 * tenu ailleurs, qui a pu s'y clôturer, et l'année se saisit. Le taux reste à vérifier jusque-là.
	 */
	public function testAnExerciseOpenedDuringTheYearDoesNotCoverIt(): void {

		$this->prepare(startedAt: 2000);

		$this->createOperation($this->insertFinancialYear('2011-07-01', '2012-12-31'), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 540000.0, '2012-06-01');

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2013-01-01', '2013-12-31'));

		$this->assertEquals([2011], $exemption['yearsMissing'], 'le début de 2011 est hors de Ouvretaferme');
		$this->assertEquals(NULL, $exemption['rate'], 'à vérifier');
		$this->assertEquals(ExemptionLib::RECEIPTS_MISSING, $exemption['reason']);

	}

	/**
	 * En deuxième année de Ouvretaferme, à exercices décalés : le premier, du 01/07/2010 au 30/06/2011, ne couvre 2010
	 * qu'en partie, et l'exercice clos le 30/06/2010, tenu ailleurs, est dans la fenêtre. Le taux est à vérifier.
	 */
	public function testAShiftedExerciseInTheSecondYearIsToVerify(): void {

		$this->prepare(startedAt: 2000);

		$this->createOperation($this->insertFinancialYear('2010-07-01', '2011-06-30'), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 300000.0, '2011-03-01');

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2011-07-01', '2012-06-30'));

		$this->assertEquals([2010, 2011], $exemption['years']);
		$this->assertEquals(NULL, $exemption['rate'], 'à vérifier');
		$this->assertEquals(ExemptionLib::RECEIPTS_MISSING, $exemption['reason']);
		$this->assertEquals([], $exemption['yearsMissing'], 'un exercice décalé ne se saisit pas');

	}

	/** L'année de création n'a rien avant son premier exercice : ouvert en cours d'année, il la couvre. */
	public function testTheCreationYearIsCoveredByAnExerciseOpenedDuringIt(): void {

		$this->prepare(startedAt: 2011);

		$this->createOperation($this->insertFinancialYear('2011-07-01', '2012-12-31'), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 540000.0, '2012-06-01');

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2013-01-01', '2013-12-31'));

		$this->assertEquals([], $exemption['yearsMissing'], 'rien ne précède l\'exercice en 2011');
		$this->assertEquals(360000.0, $exemption['receipts'], 'l\'exercice seul, ramené à douze mois');
		$this->assertEquals(0.9, $exemption['receiptsRate']);

	}

	/**
	 * Les recettes annexes ne comptent que rattachées au bénéfice agricole par l'article 75 du CGI : la carte des seuils
	 * en juge, et une carte qui ne rattache pas laisse le taux à vérifier.
	 */
	public function testAnAncillaryActivityNotAttachedIsToVerify(): void {

		$this->prepare(startedAt: 2000);
		$this->setAncillaryActivity(TRUE);

		[$eFinancialYear2011, $eFinancialYear2012] = $this->prepareAncillary();

		$this->assertTrue(\overview\ThresholdLib::getArticle75($this->eStructure, $eFinancialYear2012)[\overview\ThresholdLib::ARTICLE_75]['state'] !== \overview\ThresholdLib::UNDER, 'la carte de 2012 ne rattache pas l\'annexe');

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2013-01-01', '2013-12-31'));

		$this->assertEquals(NULL, $exemption['rate'], 'à vérifier');
		$this->assertEquals(ExemptionLib::ANCILLARY, $exemption['reason']);

	}

	/** Une structure sans activité annexe déclarée n'a pas de carte de l'article 75 : rien ne s'ajoute à l'agricole. */
	public function testWithoutAncillaryActivityOnlyAgriculturalCounts(): void {

		$this->prepare(startedAt: 2000);
		$this->setAncillaryActivity(FALSE);

		[$eFinancialYear2011, $eFinancialYear2012] = $this->prepareAncillary();

		$this->assertEquals([], \overview\ThresholdLib::getArticle75($this->eStructure, $eFinancialYear2012), 'aucune carte');

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2013-01-01', '2013-12-31'));

		$this->assertEquals(400000.0, $exemption['receipts'], 'l\'agricole seul, sans les 300 000 € de ventes rangées en annexe');
		$this->assertEquals(0.5, $exemption['rate']);

	}

	/**
	 * Une société au micro-BA déclare toujours son annexe à part (BOI-BA-CHAMP-10-40 § 230) : sous le seuil de l'impôt
	 * sur les sociétés, ses recettes annexes ne s'ajoutent pas pour autant, et le taux reste à vérifier.
	 */
	public function testACompanyAtMicroBaNeverAddsItsAncillary(): void {

		// 6598, l'EARL
		$this->prepare(startedAt: 2000, legalCategory: 6598);
		$this->setAncillaryActivity(TRUE);

		$this->createIncome(2009, 300000.0);
		$this->createIncome(2010, 300000.0);

		$eFinancialYear2011 = $this->insertFinancialYear('2011-01-01', '2011-12-31');
		$eFinancialYear2012 = $this->insertFinancialYear('2012-01-01', '2012-12-31');

		// Le compte rangé sur 2011 aussi : un exercice sans catégorie rangée laisse son année à la saisie
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2011, \financialYear\Income::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2012, \financialYear\Income::COMMERCIAL_SALES);

		$this->createOperation($eFinancialYear2011, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 300000.0, '2011-06-01');
		$this->createOperation($eFinancialYear2012, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 500000.0, '2012-06-01');
		$this->createOperation($eFinancialYear2012, self::CLASS_SALES, \journal\Operation::CREDIT, 10000.0, '2012-06-01');

		$article75 = \overview\ThresholdLib::getArticle75($this->eStructure, $this->getFinancialYear($eFinancialYear2012['id']))[\overview\ThresholdLib::ARTICLE_75];
		$this->assertEquals([\overview\ThresholdLib::UNDER, FALSE], [$article75['state'], $article75['isCorporateTaxOnly']], 'au réel, la carte de 2012 rattache l\'annexe');
		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2013-01-01', '2013-12-31'));
		$this->assertEquals([ExemptionLib::RECEIPTS, 405000.0], [$exemption['receiptsReason'], $exemption['receipts']], 'au réel, l\'annexe rattachée s\'ajoute');

		$this->updateFinancialYear($eFinancialYear2012, ['taxSystem' => \financialYear\FinancialYear::MICRO_BA]);

		$article75 = \overview\ThresholdLib::getArticle75($this->eStructure, $this->getFinancialYear($eFinancialYear2012['id']))[\overview\ThresholdLib::ARTICLE_75];
		$this->assertEquals([\overview\ThresholdLib::UNDER, TRUE], [$article75['state'], $article75['isCorporateTaxOnly']], 'au micro-BA, sous le seuil de l\'impôt sur les sociétés');

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2013-01-01', '2013-12-31'));

		$this->assertEquals(NULL, $exemption['rate'], 'à vérifier');
		$this->assertEquals(ExemptionLib::ANCILLARY, $exemption['reason']);

	}

	/** Le remboursement forfaitaire de TVA n'est pas une recette (BOI-BIC-PVMV-40-10-10-20 § 420). */
	public function testTheVatRefundIsNotAReceipt(): void {

		$this->prepare(startedAt: 2000);

		$eFinancialYear2011 = $this->insertFinancialYear('2011-01-01', '2011-12-31');
		$eFinancialYear2012 = $this->insertFinancialYear('2012-01-01', '2012-12-31');

		$this->createOperation($eFinancialYear2011, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 350000.0, '2011-06-01');
		$this->createOperation($eFinancialYear2012, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 350000.0, '2012-06-01');
		$this->createOperation($eFinancialYear2012, '74111', \journal\Operation::CREDIT, 20000.0, '2012-06-01');

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2013-01-01', '2013-12-31'));

		$this->assertEquals(350000.0, $exemption['receipts'], 'sans le 741');
		$this->assertEquals(1.0, $exemption['rate']);

	}

	/**
	 * Un rabais du 709 au débit vient en moins des recettes, et le 741 reste dehors (BOI-BIC-PVMV-40-10-10-20
	 * § 410 et 420) : (350 000 + 350 000 - 10 000) / 2.
	 */
	public function testADiscountComesOffTheReceiptsWithoutTheVatRefund(): void {

		$this->prepare(startedAt: 2000);

		$eFinancialYear2011 = $this->insertFinancialYear('2011-01-01', '2011-12-31');
		$eFinancialYear2012 = $this->insertFinancialYear('2012-01-01', '2012-12-31');

		$this->createOperation($eFinancialYear2011, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 350000.0, '2011-06-01');
		$this->createOperation($eFinancialYear2012, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 350000.0, '2012-06-01');
		$this->createOperation($eFinancialYear2012, '709', \journal\Operation::DEBIT, 10000.0, '2012-06-01');
		$this->createOperation($eFinancialYear2012, '74111', \journal\Operation::CREDIT, 20000.0, '2012-06-01');

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2013-01-01', '2013-12-31'));

		$this->assertEquals(345000.0, $exemption['receipts'], 'les ventes moins le rabais, sans le 741');

	}

	/**
	 * Un GAEC compte les recettes du groupement, sans les multiplier par le nombre d'associés (article 151 septies du
	 * CGI, IV, dernier alinéa) : à 400 000 € en moyenne, le taux du II, 2° c est (450 000 - 400 000) / 100 000.
	 */
	public function testAGaecCountsTheReceiptsOfTheGroup(): void {

		$this->prepare(legalCategory: \structure\StructureSetting::CATEGORIE_GAEC);
		$this->createIncome(2022, 400000.0);
		$this->createIncome(2023, 400000.0);

		$exemption = $this->getSmallBusiness();

		$this->assertEquals(0.5, $exemption['rate'], 'la moitié, comme pour toute société');
		$this->assertEquals(ExemptionLib::RECEIPTS, $exemption['reason']);
		$this->assertEquals(400000.0, $exemption['receipts'], 'les recettes du GAEC entier');

	}

	// ----- Les cinq ans -----

	/**
	 * Les cinq ans courent jusqu'à la clôture, de date à date : au 31/12/2024, une activité de 2019 les a, une de 2020
	 * les a si elle a commencé le 1er janvier, une de 2021 ne les a pas.
	 */
	public function testFiveYearsAtTheClosing(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: 2019);

		$this->assertEquals(TRUE, $this->getSmallBusiness()['activity'], 'créée en 2019');
		$this->assertEquals(1.0, $this->getSmallBusiness()['rate']);

		$this->setStartedAt(2020);

		$exemption = $this->getSmallBusiness();

		$this->assertEquals(NULL, $exemption['activity'], 'créée en 2020, selon le jour');
		$this->assertEquals(NULL, $exemption['rate'], 'à vérifier');
		$this->assertEquals(ExemptionLib::ACTIVITY_UNDECIDED, $exemption['reason']);
		$this->assertEquals(['2024-12-31', '2020-01-01'], [$exemption['endDate'], $exemption['limitDate']], 'cinq ans si l\'activité a commencé au plus tard le 01/01/2020');

		$this->setStartedAt(2021);

		$exemption = $this->getSmallBusiness();

		$this->assertEquals(FALSE, $exemption['activity'], 'créée en 2021');
		$this->assertEquals(0.0, $exemption['rate'], 'aucune exonération');
		$this->assertEquals(ExemptionLib::ACTIVITY, $exemption['reason']);

	}

	/** Un exercice clos le 30/06/2025, pour une activité de 2020 : selon le jour de la création, les cinq ans sont là ou non. */
	public function testAShiftedExerciseMayStraddleFiveYears(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: 2020);

		$exemption = $this->getSmallBusiness($this->getFinancialYearInMemory('2024-07-01', '2025-06-30'));

		$this->assertEquals(NULL, $exemption['activity'], 'l\'année ne tranche pas');
		$this->assertEquals(NULL, $exemption['rate'], 'à vérifier');
		$this->assertEquals(ExemptionLib::ACTIVITY_UNDECIDED, $exemption['reason']);
		$this->assertEquals('2020-07-01', $exemption['limitDate'], 'cinq ans si l\'activité a commencé au plus tard le 01/07/2020');

	}

	public function testWithoutStartedAtTheRateIsToVerify(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: NULL);

		$exemption = $this->getSmallBusiness();

		$this->assertEquals(NULL, $exemption['rate'], 'à vérifier');
		$this->assertEquals(ExemptionLib::STARTED_AT_MISSING, $exemption['reason']);
		$this->assertEquals(1.0, $exemption['receiptsRate'], 'les recettes, elles, sont acquises');

	}

	// ----- Une cession -----

	/** Un terrain garde son taux, sauf s'il est à bâtir (article 1594-0 G du CGI), ce que la fiche fait dire. */
	public function testALandKeepsItsRate(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA);

		$asset = ExemptionLib::applyToAsset($this->getSmallBusiness(), $this->disposal(accountLabel: '21110000', longGain: 5000.0));

		$this->assertEquals(1.0, $asset['rate']);
		$this->assertEquals(TRUE, $asset['isLand'], 'sauf terrain à bâtir');

		$this->assertEquals(FALSE, ExemptionLib::applyToAsset($this->getSmallBusiness(), $this->disposal(longGain: 5000.0))['isLand'], 'un matériel n\'est pas un terrain');

	}

	/**
	 * Un matériel roulant, au 2154 comme au 2182, acquis sur un exercice où la DEP a été rapportée et cédé moins de
	 * deux ans après, n'est pas exonéré (article 73 du CGI, II, 4), sauf exceptions que la fiche ne connaît pas : à
	 * vérifier. L'apport de la fiche seule n'en est pas une, et un exercice d'acquisition hors de Ouvretaferme laisse
	 * la DEP inconnue.
	 */
	public function testARollingStockAfterAReportedDepIsToVerify(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA);

		$exemption = $this->getSmallBusiness();
		$disposal = fn(string $accountLabel = '21540000', string $disposalReason = \asset\Asset::SALE, bool $isHeldTwoYears = FALSE) => $this->disposal(accountLabel: $accountLabel, disposalReason: $disposalReason, isHeldTwoYears: $isHeldTwoYears, entryDate: '2024-03-01', shortGain: 2000.0);

		$this->assertEquals(1.0, ExemptionLib::applyToAsset($exemption, $disposal())['rate'], 'sans DEP rapportée, exonéré');

		$this->saveDepReported($this->financialYearByYear('2024'), 5000);

		$this->assertEquals(5000.0, EntryLib::getDepReported($this->financialYearByYear('2024')), 'la ligne de FP');

		$asset = ExemptionLib::applyToAsset($exemption, $disposal());

		$this->assertEquals(NULL, $asset['rate'], 'à vérifier');
		$this->assertEquals(ExemptionLib::DEP, $asset['reason']);

		$this->assertEquals(ExemptionLib::DEP, ExemptionLib::applyToAsset($exemption, $disposal(accountLabel: '21820000'))['reason'], 'le matériel de transport aussi');
		$this->assertEquals(ExemptionLib::DEP, ExemptionLib::applyToAsset($exemption, $disposal(disposalReason: \asset\Asset::CONTRIBUTION))['reason'], 'l\'apport d\'une fiche aussi');
		$this->assertEquals(1.0, ExemptionLib::applyToAsset($exemption, $disposal(isHeldTwoYears: TRUE))['rate'], 'ni au-delà de deux ans');
		$this->assertEquals(1.0, ExemptionLib::applyToAsset($exemption, $disposal(accountLabel: '21550000'))['rate'], 'ni pour l\'outillage');

		$asset = ExemptionLib::applyToAsset($exemption, $this->disposal(isHeldTwoYears: FALSE, entryDate: '2023-06-01', shortGain: 2000.0));

		$this->assertEquals(NULL, $asset['rate'], 'acquis sur un exercice hors de Ouvretaferme, à vérifier');
		$this->assertEquals(ExemptionLib::DEP_UNREAD, $asset['reason']);

	}

	/**
	 * Sans les cinq ans, un sinistre reste exonéré au taux de ses recettes (article 151 septies du CGI, V), pour sa
	 * seule plus-value (BOI-BIC-PVMV-40-10-10-30 § 30) : la vente d'à côté ne l'est pas.
	 */
	public function testALossWithoutFiveYearsIsExemptAlone(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: 2022);

		$exemption = $this->getSmallBusiness();

		$disposalLoss = $this->disposal(disposalReason: \asset\Asset::LOSS, shortGain: 1000.0);
		$disposalSale = $this->disposal(longGain: 500.0);

		$asset = ExemptionLib::applyToAsset($exemption, $disposalLoss);

		$this->assertEquals(1.0, $asset['rate'], 'le sinistre');
		$this->assertEquals(ExemptionLib::LOSS, $asset['reason']);

		$this->assertEquals(0.0, ExemptionLib::applyToAsset($exemption, $disposalSale)['rate'], 'la vente');

		$amounts = ExemptionLib::applyAmounts($exemption, [$disposalLoss, $disposalSale]);

		$this->assertEquals(ExemptionLib::LOSS, $amounts['reason']);
		$this->assertEquals([1000, 500], [$amounts['short'], $amounts['long']], 'les nets de l\'exercice');
		$this->assertEquals([1000, 0], [$amounts['shortExempt'], $amounts['longExempt']], 'la plus-value du sinistre seule');

	}

	/**
	 * Un sinistre indemnisé après l'exercice de la sortie (FixedAssetLib::classifyLoss()) : l'exercice de la sortie ne
	 * porte aucun résultat et n'exonère rien, celui de l'accord exonère la plus-value de la cession entière.
	 */
	public function testALossIndemnifiedAfterTheExitIsExemptAtTheAccord(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: 2022);

		$exemption = $this->getSmallBusiness();

		$financialYears = [
			['startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'isMicro' => FALSE, 'isReputed' => FALSE],
			['startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'isMicro' => FALSE, 'isReputed' => FALSE],
		];

		$eFinancialYear2025 = new \financialYear\FinancialYear(['id' => 2025, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31']);
		$eFinancialYear2026 = new \financialYear\FinancialYear(['id' => 2026, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31']);

		$eAsset = new \asset\Asset([
			'id' => 1,
			'accountLabel' => '21540000',
			'description' => 'Tracteur 6120M',
			'status' => \asset\Asset::SCRAPPED,
			'disposalReason' => \asset\Asset::LOSS,
			'endedDate' => '2025-06-30',
			'amountSold' => 64000.0,
			'indemnityDate' => '2026-02-10',
			'value' => 60000.0,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 120,
			'acquisitionDate' => '2019-03-15',
			'startDate' => '2019-03-15',
		]);

		$amortization = [
			'economic' => ['endFinancialYearValue' => 38000.0],
			'excess' => ['endFinancialYearValue' => 0.0],
			'reintegrated' => 0.0,
			'reintegratedOnDisposal' => 0.0,
		];

		$ended = FixedAssetLib::classifyLoss($eAsset, $amortization, $financialYears, 0.0, $eFinancialYear2025, $eFinancialYear2025, FALSE, 22000.0);
		$indemnity = FixedAssetLib::classifyLoss($eAsset, $amortization, $financialYears, 0.0, $eFinancialYear2026, $eFinancialYear2025, FALSE, 22000.0);

		$amountsEnded = ExemptionLib::applyAmounts($exemption, [$ended]);
		$this->assertEquals([0, 0, 0, 0], [$amountsEnded['short'], $amountsEnded['long'], $amountsEnded['shortExempt'], $amountsEnded['longExempt']], 'rien à exonérer l\'exercice de la sortie');

		$amountsIndemnity = ExemptionLib::applyAmounts($exemption, [$indemnity]);
		$this->assertEquals(ExemptionLib::LOSS, $amountsIndemnity['reason']);
		$this->assertEquals([38000, 4000], [$amountsIndemnity['shortExempt'], $amountsIndemnity['longExempt']], 'la cession entière exonérée à l\'accord');

	}

	// ----- Les montants de l'exercice -----

	/**
	 * L'exemple du § 30 de BOI-BIC-PVMV-40-10-10-30 : sans les cinq ans, deux plus-values de sinistre de 3 000 € et
	 * 1 500 € et une moins-value de sinistre de 500 € exonèrent leur net, 4 000 €, et la vente d'à côté rien.
	 */
	public function testAmountsOfALossAreNetOfItsLosses(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: 2022);

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [
			$this->disposal(disposalReason: \asset\Asset::LOSS, shortGain: 3000.0),
			$this->disposal(disposalReason: \asset\Asset::LOSS, shortGain: 1500.0),
			$this->disposal(disposalReason: \asset\Asset::LOSS, shortLoss: 500.0),
			$this->disposal(shortGain: 2000.0),
		]);

		$this->assertEquals(ExemptionLib::LOSS, $amounts['reason']);
		$this->assertEquals(6000, $amounts['short'], 'le net de l\'exercice');
		$this->assertEquals([4000, 0], [$amounts['shortExempt'], $amounts['longExempt']], 'le net du sinistre');

	}

	/** Le taux s'applique aux nets après compensation (VI), et une moins-value nette n'exonère rien. */
	public function testAmountsAreNetOfLosses(): void {

		$this->prepare();
		$this->createIncome(2022, 400000.0);
		$this->createIncome(2023, 400000.0);

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [
			$this->disposal(longGain: 1000.0),
			$this->disposal(longLoss: 400.0),
			$this->disposal(shortGain: 300.0),
			$this->disposal(shortLoss: 700.0),
		]);

		$this->assertEquals(0.5, $amounts['rate']);
		$this->assertEquals([-400, 600], [$amounts['short'], $amounts['long']], 'les nets');
		$this->assertEquals([0, 300], [$amounts['shortExempt'], $amounts['longExempt']], 'la moitié du long terme net, rien du court terme');

	}

	/** Hors conditions, les montants sont nuls avec leur raison, et non vides. */
	public function testAmountsOutOfConditionsAreZero(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: 2022);

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [$this->disposal(longGain: 1000.0)]);

		$this->assertEquals(ExemptionLib::ACTIVITY, $amounts['reason']);
		$this->assertEquals([0, 0], [$amounts['shortExempt'], $amounts['longExempt']]);

	}

	/**
	 * Sans plus-value, rien ne s'exonère : un exercice à vérifier rend 0, avec son taux, et l'absence de plus-value
	 * nette pour raison, avant la condition qui manque (L9c).
	 */
	public function testAmountsWithoutGainAreZero(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: NULL);

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [$this->disposal(shortLoss: 1500.0)]);

		$this->assertEquals(NULL, $amounts['rate'], 'le taux de l\'exercice, tel quel');
		$this->assertEquals(ExemptionLib::NO_GAIN, $amounts['reason']);
		$this->assertEquals([0, 0], [$amounts['shortExempt'], $amounts['longExempt']]);

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: 2022);

		$this->assertEquals(ExemptionLib::NO_GAIN, ExemptionLib::applyAmounts($this->getSmallBusiness(), [$this->disposal(longLoss: 1500.0)])['reason'], 'avant les cinq ans');

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), []);

		$this->assertEquals([0, 0], [$amounts['shortExempt'], $amounts['longExempt']], 'sans aucune cession');

	}

	/**
	 * L'absence de plus-value se décide sur les nets de même terme, pas cession par cession : une plus-value de
	 * 1 000 € sous une moins-value de 3 000 € ne laisse rien à exonérer, même sous un taux à vérifier.
	 */
	public function testANegativeNetIsZeroUnderARateToVerify(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: NULL);

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [
			$this->disposal(longGain: 1000.0),
			$this->disposal(longLoss: 3000.0),
		]);

		$this->assertEquals(NULL, $amounts['rate']);
		$this->assertEquals(ExemptionLib::NO_GAIN, $amounts['reason']);
		$this->assertEquals([0, 0], [$amounts['shortExempt'], $amounts['longExempt']], 'un net négatif rend 0');

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [
			$this->disposal(shortGain: 2000.0),
			$this->disposal(longGain: 1000.0),
			$this->disposal(longLoss: 3000.0),
		]);

		$this->assertEquals([NULL, 0], [$amounts['shortExempt'], $amounts['longExempt']], 'chaque terme sur son net');
		$this->assertEquals(ExemptionLib::STARTED_AT_MISSING, $amounts['reason'], 'un terme positif garde la raison de l\'exercice');

	}

	/**
	 * W : la reprise d'une provision de titre n'est pas une plus-value de cession (article 151 septies du CGI, II), et
	 * reste hors du net exonérable. La dotation y vient en moins, par prudence. Les trois mouvements viennent de trois
	 * titres : un titre cédé ne reçoit plus de dotation ni de reprise à partir du jour de sa sortie.
	 */
	public function testTitleProvisionRecoveriesStayOutDotationsComeIn(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: NULL);

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [
			$this->disposal(longGain: 1000.0),
			$this->provision(FixedAssetLib::PROVISION_DISPOSAL, 300.0),
			$this->provision(FixedAssetLib::PROVISION_RECOVERY, 200.0),
			$this->provision(FixedAssetLib::PROVISION_DOTATION, 400.0),
		]);

		$this->assertEquals(600, $amounts['long'], 'la plus-value de cession moins la dotation, sans les reprises');
		$this->assertEquals(500, $amounts['recovery'], 'les deux reprises, que le panneau de la liasse retire du 2139-Bis');
		$this->assertEquals(NULL, $amounts['longExempt'], 'à vérifier, sur ce net');
		$this->assertEquals(['short' => NULL, 'long' => NULL], ExemptionLib::getTaxed($amounts, ['short' => 0, 'long' => 1100]), 'rien ne se dit imposable sous un montant à vérifier');

		$this->prepare(\financialYear\FinancialYear::MICRO_BA);

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [
			$this->disposal(longGain: 1000.0),
			$this->provision(FixedAssetLib::PROVISION_RECOVERY, 300.0),
			$this->provision(FixedAssetLib::PROVISION_DOTATION, 300.0),
		]);

		$this->assertEquals([700, 300], [$amounts['longExempt'], $amounts['recovery']], 'l\'exemple de la planche de L9c');
		$this->assertEquals(['short' => NULL, 'long' => 300], ExemptionLib::getTaxed($amounts, ['short' => 0, 'long' => 1000]), 'la reprise reste imposable');

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [
			$this->disposal(longGain: 1000.0),
			$this->provision(FixedAssetLib::PROVISION_DOTATION, 1200.0),
		]);

		$this->assertEquals(0, $amounts['longExempt'], 'une dotation plus forte que la plus-value ne laisse rien à exonérer');

	}

	/** Une cession à vérifier laisse l'exercice à vérifier. */
	public function testAmountsToVerify(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA);
		$this->saveDepReported($this->financialYearByYear('2024'), 5000);

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [
			$this->disposal(longGain: 1000.0),
			$this->disposal(isHeldTwoYears: FALSE, entryDate: '2024-03-01', shortGain: 2000.0),
		]);

		$this->assertEquals(NULL, $amounts['rate']);
		$this->assertEquals(ExemptionLib::DEP, $amounts['reason']);
		$this->assertEquals([NULL, NULL], [$amounts['shortExempt'], $amounts['longExempt']]);
		$this->assertEquals([2000, 1000], [$amounts['short'], $amounts['long']], 'les nets restent lisibles');

	}

	/** Un sinistre exonéré lu avant une cession à vérifier n'exonère plus rien : tout l'exercice est à vérifier. */
	public function testALossBeforeACessionToVerifyIsToVerify(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA, startedAt: 2022);
		$this->saveDepReported($this->financialYearByYear('2024'), 5000);

		$amounts = ExemptionLib::applyAmounts($this->getSmallBusiness(), [
			$this->disposal(disposalReason: \asset\Asset::LOSS, longGain: 1000.0),
			$this->disposal(disposalReason: \asset\Asset::LOSS, isHeldTwoYears: FALSE, entryDate: '2024-03-01', shortGain: 2000.0),
		]);

		$this->assertEquals(NULL, $amounts['rate']);
		$this->assertEquals(ExemptionLib::DEP, $amounts['reason']);
		$this->assertEquals([NULL, NULL], [$amounts['shortExempt'], $amounts['longExempt']]);

	}

	/** La fiche et le panneau ne lisent rien sans plus-value classée, ni à l'impôt sur les sociétés. */
	public function testNothingIsReadWithoutAGain(): void {

		$this->prepare(\financialYear\FinancialYear::MICRO_BA);

		$eFinancialYear = $this->financialYearByYear('2024');

		$this->assertEquals([], \asset\AssetLib::getFiscalExemption($this->eStructure, $eFinancialYear, []), 'aucune ventilation');
		$this->assertEquals([], \asset\AssetLib::getFiscalExemption($this->eStructure, $eFinancialYear, $this->disposal(longLoss: 1000.0)), 'une moins-value');
		$this->assertEquals([], \asset\AssetLib::getFiscalExemption($this->eStructure, $eFinancialYear, ['isClassified' => FALSE] + $this->disposal(longGain: 1000.0)), 'une cession à classer');

		$eFinancialYearCorporate = clone $eFinancialYear;
		$eFinancialYearCorporate['incomeTax'] = \financialYear\FinancialYear::IS;

		$this->assertEquals([], \asset\AssetLib::getFiscalDisposal(new \asset\Asset(), $eFinancialYearCorporate), 'à l\'impôt sur les sociétés, aucune ventilation à exonérer');

		$this->assertEquals(1.0, \asset\AssetLib::getFiscalExemption($this->eStructure, $eFinancialYear, $this->disposal(longGain: 1000.0))['rate'], 'une plus-value se lit');

	}

	// ----- Outils -----

	/**
	 * L'exercice 2024 de F1 en entreprise individuelle à l'impôt sur le revenu, au régime demandé, et l'activité
	 * commencée l'année demandée.
	 */
	private function prepare(string $taxSystem = \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, ?int $startedAt = 2010, int $legalCategory = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL): void {

		$this->updateFinancialYear($this->financialYearByYear('2024'), [
			'legalCategory' => $legalCategory,
			'taxSystem' => $taxSystem,
			'incomeTax' => \financialYear\FinancialYear::IR,
		]);

		$this->setStartedAt($startedAt);

	}

	private function setStartedAt(?int $startedAt): void {
		$this->eStructure['startedAt'] = $startedAt;
	}

	private function getSmallBusiness(\financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): array {

		return ExemptionLib::getSmallBusiness($this->eStructure, $eFinancialYear->empty() ? $this->financialYearByYear('2024') : $eFinancialYear);

	}

	/** Un exercice de cession que le cas juge sans l'écrire : seule sa clôture, son régime et sa forme comptent. */
	private function getFinancialYearInMemory(string $startDate, string $endDate): \financialYear\FinancialYear {

		$eFinancialYear = clone $this->financialYearByYear('2024');
		$eFinancialYear['startDate'] = $startDate;
		$eFinancialYear['endDate'] = $endDate;

		return $eFinancialYear;

	}

	/**
	 * Un exercice clos au réel avant ceux de F1. Hors Lib et hors build() : FinancialYearLib::create() dupliquerait le
	 * plan comptable et écrirait au journal de sécurité, dont le cas ne lit rien, et build() refuserait un exercice
	 * clos à sa création et antérieur au premier de la structure, ce qu'est l'historique que pose le cas.
	 */
	private function insertFinancialYear(string $startDate, string $endDate): \financialYear\FinancialYear {

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => $startDate,
			'endDate' => $endDate,
			'status' => \financialYear\FinancialYear::CLOSE,
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			'incomeTax' => \financialYear\FinancialYear::IR,
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'createdBy' => $this->getAdministrator(),
		] + $this->financialYearByYear('2024')->extracts(['plan', 'legalCategory']));

		\financialYear\FinancialYear::model()->insert($eFinancialYear);

		$this->forget();

		return \financialYear\FinancialYearLib::getAll()->find(fn(\financialYear\FinancialYear $eFinancialYearAll) => $eFinancialYearAll->is($eFinancialYear))->first();

	}

	/** 2011 et 2012 aux recettes agricoles de 300 000 € et 500 000 €, et 300 000 € de ventes rangées en annexe sur 2012. */
	private function prepareAncillary(): array {

		$eFinancialYear2011 = $this->insertFinancialYear('2011-01-01', '2011-12-31');
		$eFinancialYear2012 = $this->insertFinancialYear('2012-01-01', '2012-12-31');

		$this->createAccount(self::CLASS_SALES, $eFinancialYear2012, \financialYear\Income::COMMERCIAL_SALES);

		$this->createOperation($eFinancialYear2011, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 300000.0, '2011-06-01');
		$this->createOperation($eFinancialYear2012, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 500000.0, '2012-06-01');
		$this->createOperation($eFinancialYear2012, self::CLASS_SALES, \journal\Operation::CREDIT, 300000.0, '2012-06-01');

		return [$eFinancialYear2011, $this->getFinancialYear($eFinancialYear2012['id'])];

	}

	private function getFinancialYear(int $id): \financialYear\FinancialYear {
		return \financialYear\FinancialYearLib::getAll()->find(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['id'] === $id)->first();
	}

	/** La ligne Agricole d'une année saisie. Sans build() : `createdBy`, que `SPECIAL(user)` ne peuple pas hors session web. */
	private function createIncome(int $year, float $excludingVat): void {

		\financialYear\IncomeLib::create(new \financialYear\Income([
			'year' => $year,
			'incomeCategory' => \financialYear\Income::AGRICULTURAL,
			'amountExcludingVat' => $excludingVat,
			'amountIncludingVat' => round($excludingVat * 1.1, 2),
			'amountTaxableIncludingVat' => NULL,
			'amountSubsidy' => 0.0,
			'createdBy' => $this->getAdministrator(),
		]));

	}

	private function updateIncome(int $year, float $excludingVat): void {

		$eIncome = \financialYear\IncomeLib::getByYear($year)[\financialYear\Income::AGRICULTURAL];
		$eIncome['amountExcludingVat'] = $excludingVat;
		$eIncome['amountIncludingVat'] = round($excludingVat * 1.1, 2);

		// Sans build() : il vérifierait l'année et le signe des montants que le décor pose lui-même, sans $_POST à valider
		\financialYear\IncomeLib::update($eIncome, ['amountExcludingVat', 'amountIncludingVat']);

	}

	private function saveDepReported(\financialYear\FinancialYear $eFinancialYear, int $value): void {

		// Sans build() : il vérifierait la valeur saisie dans la case, que le décor fixe lui-même faute de $_POST
		EntryLib::saveLine(new Entry([
			'financialYear' => $eFinancialYear,
			'code' => ResultLib::REINTEGRATIONS,
			'key' => ResultLib::DEP_REPORTED,
			'value' => $value,
		]), NULL);

	}

	/** Une ligne de provision de titre au cadre E, comme FixedAssetLib::getProvisions() la rend. */
	private function provision(string $way, float $amount): array {

		[$column, $result] = match($way) {
			FixedAssetLib::PROVISION_DOTATION => [FixedAssetLib::LONG_LOSS, -$amount],
			FixedAssetLib::PROVISION_RECOVERY, FixedAssetLib::PROVISION_DISPOSAL => [FixedAssetLib::LONG_GAIN, $amount],
		};

		$amounts = array_fill_keys(array_keys(FixedAssetLib::COLUMNS), 0.0);
		$amounts[$column] = $amount;

		return [
			'type' => 'provision',
			'way' => $way,
			'accountLabel' => '27100000',
			'disposalReason' => NULL,
			'price' => NULL,
			'isClassified' => TRUE,
			'result' => $result,
			'amounts' => $amounts,
			'cases' => array_map(fn(float $amount) => (int)round($amount), $amounts),
		];

	}

	/** Une cession classée du cadre E, réduite à ce que lisent l'exonération et les totaux. */
	private function disposal(string $accountLabel = '21540000', string $disposalReason = \asset\Asset::SALE, bool $isHeldTwoYears = TRUE, string $entryDate = '2015-01-01', float $shortGain = 0.0, float $longGain = 0.0, float $shortLoss = 0.0, float $longLoss = 0.0): array {

		$amounts = [
			FixedAssetLib::SHORT_GAIN => $shortGain,
			FixedAssetLib::LONG_GAIN => $longGain,
			FixedAssetLib::SHORT_LOSS => $shortLoss,
			FixedAssetLib::LONG_LOSS => $longLoss,
		];

		return [
			'type' => 'asset',
			'accountLabel' => $accountLabel,
			'disposalReason' => $disposalReason,
			'price' => 10000.0,
			'deferred' => 0.0,
			'lossReintegrated' => 0.0,
			'lossDeducted' => 0.0,
			'isClassified' => TRUE,
			'isHeldTwoYears' => $isHeldTwoYears,
			'entryDate' => $entryDate,
			'result' => round($shortGain + $longGain - $shortLoss - $longLoss, 2),
			'amounts' => $amounts,
			'cases' => array_map(fn(float $amount) => (int)round($amount), $amounts),
		];

	}

	private function getAdministrator(): \user\User {

		return \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get()['user'];

	}

}
?>
