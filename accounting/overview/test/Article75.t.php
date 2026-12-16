<?php
namespace overview;

/**
 * Le rattachement de l'activité annexe au bénéfice agricole (article 75) et la saisie d'une année que
 * Ouvretaferme n'a pas (bout 6, sous-lot 6b).
 *
 * Le décor est celui des seuils (`journal\MicroBookFixtureTest`) : F1, une EARL au réel avec des exercices
 * civils de 2024 à 2027. L'exercice de la page est 2024, dont les trois années de référence (2021 à 2023)
 * n'ont aucun exercice : elles se lisent toutes par la saisie, et les écritures de F1 sur ses propres comptes
 * n'y entrent pas. Le cas de la saisie remplacée prend l'exercice 2025, dont 2024 est lue par l'exercice.
 *
 * Lancement : dev/test package=overview file=Article75
 */
class Article75Test extends \journal\MicroBookFixtureTest {

	const DESCRIPTION = 'Recette du décor de l\'article 75';

	const CLASS_SALES = '70791';
	const CLASS_DISCOUNT = '70971';
	const CLASS_VAT_REFUND = '74111';
	const CLASS_GRANT_ANNEX = '74191';
	const CLASS_GRANT_AGRICULTURAL = '74121';
	const CLASS_REBATE_ANNEX = '75491';
	const CLASS_INDEMNITY_ANNEX = '75871';
	const CLASS_SUNDRY_ANNEX = '75881';
	const CLASS_DISPOSAL_ANNEX = '75791';
	const CLASS_SUNDRY_AGRICULTURAL = '75882';

	/**
	 * BOI-BA-CHAMP-10-40 § 310 : recettes agricoles de 100 000, 88 000 et 91 000 €, recettes annexes de
	 * 40 000, 17 000 et 25 000 € (non commerciales et commerciales ensemble). Moyenne annexe 27 333 €, sous
	 * 100 000 € et sous la moitié de la moyenne agricole, 46 500 € : l'annexe se rattache.
	 */
	public function testTheExampleOfParagraph310IsUnderTheLimits(): void {

		$this->prepareExample();

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([2021, 2022, 2023], $threshold['years'], 'les trois années civiles avant l\'ouverture de l\'exercice 2024');
		$this->assertEquals([], $threshold['missing'], 'aucune année ne manque');
		$this->assertEquals([2021, 2022, 2023], $threshold['entered'], 'les trois années viennent de la saisie');
		$this->assertEquals([[ThresholdLib::CEILING, 27333.33, 100000], [ThresholdLib::HALF, 27333.33, 46500.0]], $this->getLines($threshold), 'moyenne annexe de 27 333,33 € contre 100 000 € et 46 500 €');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'sous les deux limites');
		$this->assertEquals(NULL, $threshold['consequence'], 'aucune conséquence');

		$h = new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE);

		$this->assertTrue(str_contains($h, \financialYear\IncomeUi::url(2021)), 'les années saisies se rouvrent par leur lien');

	}

	public function testAMissingYearIsNamed(): void {

		$this->prepareExample();

		\financialYear\IncomeLib::delete(\financialYear\IncomeLib::getByYear(2022)[\financialYear\Income::AGRICULTURAL]);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], 'sans recettes agricoles, 2022 ne se mesure pas');
		$this->assertEquals([2022], $threshold['missing'], '2022 est nommée');
		$this->assertEquals([], $threshold['lines'], 'aucune moyenne sur deux années');

		$this->assertTrue(
			str_contains(new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE), \financialYear\IncomeUi::url(2022)),
			'le bouton saisit l\'année'
		);

	}

	/** B6-A21 : un exercice décalé, ouvert et non rangé couvre deux années lues, son bouton ne se pose qu'une fois. */
	public function testAShiftedExerciseIsRangedOnce(): void {

		$this->prepareExample();

		// Un exercice construit à la main : le décor n'a pas d'exercice décalé ouvert, et seule la carte est éprouvée ici
		$eFinancialYear = new \financialYear\FinancialYear([
			'id' => 999999,
			'status' => \financialYear\FinancialYear::OPEN,
			'startDate' => '2022-07-01',
			'endDate' => '2023-06-30',
		]);

		$threshold = $this->getThreshold('2024');
		$threshold['missing'] = [2022, 2023];
		$threshold['entered'] = [2021];
		$threshold['unranged'] = [
			2022 => new \Collection([$eFinancialYear['id'] => $eFinancialYear]),
			2023 => new \Collection([$eFinancialYear['id'] => $eFinancialYear]),
		];

		$html = new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE);

		$this->assertEquals(1, substr_count($html, AncillaryResultUi::urlRange(\structure\Structure::getConnected(), $eFinancialYear)), 'un seul bouton pour l\'exercice');
		$this->assertTrue(str_contains($html, \financialYear\IncomeUi::url(2022)) and str_contains($html, \financialYear\IncomeUi::url(2023)), 'un bouton de saisie par année');

	}

	/** B6-A25 : 2022 n'a ni exercice ni saisie, l'exercice 2024 ne commence qu'en février. L'année couverte en partie ne se dit pas comme une année sans exercice. */
	public function testAYearWithoutExerciseIsNotAPartialYear(): void {

		$this->prepareExample();

		\financialYear\IncomeLib::delete(\financialYear\IncomeLib::getByYear(2022)[\financialYear\Income::AGRICULTURAL]);
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['startDate' => '2024-02-01']);

		$threshold = $this->getThreshold('2025');

		$this->assertEquals([2022, 2024], $threshold['missing'], '2022 et 2024 manquent');
		$this->assertEquals([2024], $threshold['partial'], 'seule 2024 est couverte en partie');

		$html = new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE);

		$thresholdWithoutPartial = $threshold;
		$thresholdWithoutPartial['partial'] = [];

		$this->assertDiffer(new ThresholdUi(isCashReceipts: FALSE)->getList([$thresholdWithoutPartial], TRUE), $html, 'l\'année couverte en partie se dit autrement qu\'une année sans exercice');
		$this->assertTrue(str_contains($html, \financialYear\IncomeUi::url(2022)) and str_contains($html, \financialYear\IncomeUi::url(2024)), 'un bouton de saisie par année');

	}

	public function testAnAncillaryCategoryWithoutLineCountsZero(): void {

		$this->prepareExample();

		\financialYear\IncomeLib::delete(\financialYear\IncomeLib::getByYear(2023)[\financialYear\Income::COMMERCIAL_SALES]);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([], $threshold['missing'], '2023 garde sa ligne agricole : la saisie de l\'année est faite');
		$this->assertEquals(19000.0, $threshold['lines'][0]['amount'], '(40 000 + 17 000 + 0) / 3');

	}

	public function testTheExerciseWinsOverTheEntry(): void {

		$this->prepareExample();
		$this->createIncomes(2024, ['agricultural' => 50000.0, 'annex' => [\financialYear\Income::COMMERCIAL_SALES => 99999.0]]);

		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2024'), \account\Account::COMMERCIAL_SALES);
		$this->createOperation($this->financialYearByYear('2024'), self::CLASS_SALES, \journal\Operation::CREDIT, 20000.0, '2024-06-01', vatRate: 10.0);

		$threshold = $this->getThreshold('2025');

		$this->assertEquals([2022, 2023, 2024], $threshold['years'], 'l\'exercice 2025 lit 2022 à 2024');
		$this->assertEquals([2022, 2023], $threshold['entered'], '2022 et 2023 restent saisies');
		$this->assertEquals([2024], array_keys($threshold['replaced']), 'la saisie de 2024 n\'est plus lue');
		$this->assertEquals(22000.0, $threshold['annex'][2024], '2024 vient de l\'exercice, 20 000 € HT à 10 %, et non des 99 999 € saisis');

	}

	/** Un rabais du 709 rangé dans la catégorie annexe vient en moins de ses recettes, au TTC par son taux. */
	public function testADiscountComesOffItsCategory(): void {

		$this->prepareExample();

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_DISCOUNT, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 20000.0, '2024-06-01', vatRate: 10.0);
		$this->createOperation($eFinancialYear2024, self::CLASS_DISCOUNT, \journal\Operation::DEBIT, 400.0, '2024-06-01', vatRate: 10.0);

		$threshold = $this->getThreshold('2025');

		$this->assertEquals(21560.0, $threshold['annex'][2024], '(20 000 - 400) € HT à 10 %');

	}

	/**
	 * BOI-BA-CHAMP-10-40 § 270 et § 280 : une subvention se compte du côté de l'activité qu'elle aide. Rangée dans
	 * l'annexe, elle s'ajoute à ses recettes, hors taxe puisqu'elle n'en porte pas ; non rangée, elle reste agricole.
	 */
	public function testAGrantRangedInTheAnnexIsAnAncillaryReceipt(): void {

		$this->prepareExample();

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_GRANT_ANNEX, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 20000.0, '2024-06-01', vatRate: 10.0);
		$this->createOperation($eFinancialYear2024, self::CLASS_GRANT_ANNEX, \journal\Operation::CREDIT, 5000.0, '2024-06-01');

		$before = $this->getThreshold('2025');

		$this->assertEquals(27000.0, $before['annex'][2024], '20 000 € HT à 10 %, et les 5 000 € de la subvention rangée');

		$this->createOperation($eFinancialYear2024, self::CLASS_GRANT_AGRICULTURAL, \journal\Operation::CREDIT, 30000.0, '2024-06-01');

		$after = $this->getThreshold('2025');

		$this->assertEquals(27000.0, $after['annex'][2024], 'la subvention non rangée ne touche pas l\'annexe');
		$this->assertEquals(5000.0, round($after['lines'][1]['limit'] - $before['lines'][1]['limit'], 2), 'elle entre dans la moyenne agricole, dont la moitié monte de 5 000 €');

	}

	/**
	 * BOI-BA-CHAMP-10-40 § 280 : tout produit rangé dans l'annexe compte avec ses recettes, ristourne (754),
	 * indemnité (7587) et produit divers (758) comme la subvention, mais pas une cession (757). Un produit divers
	 * non rangé ne se lit pas plus qu'avant du côté agricole.
	 */
	public function testEveryProductRangedInTheAnnexIsAnAncillaryReceipt(): void {

		$this->prepareExample();

		$eFinancialYear2024 = $this->financialYearByYear('2024');

		foreach([self::CLASS_SALES, self::CLASS_REBATE_ANNEX, self::CLASS_INDEMNITY_ANNEX, self::CLASS_SUNDRY_ANNEX, self::CLASS_DISPOSAL_ANNEX] as $class) {
			$this->createAccount($class, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		}

		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 20000.0, '2024-06-01', vatRate: 10.0);

		$before = $this->getThreshold('2025');

		$this->createOperation($eFinancialYear2024, self::CLASS_REBATE_ANNEX, \journal\Operation::CREDIT, 1000.0, '2024-06-01');
		$this->createOperation($eFinancialYear2024, self::CLASS_INDEMNITY_ANNEX, \journal\Operation::CREDIT, 2000.0, '2024-06-01');
		$this->createOperation($eFinancialYear2024, self::CLASS_SUNDRY_ANNEX, \journal\Operation::CREDIT, 3000.0, '2024-06-01');
		$this->createOperation($eFinancialYear2024, self::CLASS_DISPOSAL_ANNEX, \journal\Operation::CREDIT, 4000.0, '2024-06-01');
		$this->createOperation($eFinancialYear2024, self::CLASS_SUNDRY_AGRICULTURAL, \journal\Operation::CREDIT, 30000.0, '2024-06-01');

		$after = $this->getThreshold('2025');

		$this->assertEquals(28000.0, $after['annex'][2024], '22 000 € de ventes TTC, et 6 000 € de 754, 7587 et 758 rangés, sans le 757');
		$this->assertEquals($before['lines'][1]['limit'], $after['lines'][1]['limit'], 'le 758 non rangé ne touche pas la moitié agricole');

	}

	/**
	 * BOI-BA-CHAMP-10-40 § 280 : les recettes agricoles sont l'ensemble des produits d'exploitation, et le
	 * remboursement forfaitaire en est un. La carte de la TVA l'écarte (`Article298BisTest`).
	 */
	public function testTheVatRefundIsAnAgriculturalReceipt(): void {

		$this->prepareExample();

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear2024, self::CLASS_SALES, \journal\Operation::CREDIT, 20000.0, '2024-06-01', vatRate: 10.0);

		$before = $this->getThreshold('2025');

		$this->createOperation($eFinancialYear2024, self::CLASS_VAT_REFUND, \journal\Operation::CREDIT, 30000.0, '2024-06-01');

		$after = $this->getThreshold('2025');

		$this->assertEquals(ThresholdLib::HALF, $after['lines'][1]['kind'], 'la seconde ligne est la moitié des recettes agricoles');
		$this->assertEquals(5000.0, round($after['lines'][1]['limit'] - $before['lines'][1]['limit'], 2), 'les 30 000 € du remboursement forfaitaire de 2024 entrent dans la moyenne agricole, dont la moitié monte de 5 000 €');

	}

	public function testAnExerciseWithoutCategoryLeavesTheAnnexToTheEntry(): void {

		$this->prepareExample();
		$this->createIncomes(2024, ['agricultural' => 50000.0, 'annex' => [\financialYear\Income::COMMERCIAL_SALES => 30000.0]]);

		$threshold = $this->getThreshold('2025');

		$this->assertEquals([2022, 2023, 2024], $threshold['entered'], 'sans compte rangé, l\'annexe de 2024 se lit par la saisie (B6-A6)');
		$this->assertEquals(30000.0, $threshold['annex'][2024], 'les 30 000 € saisis');

	}

	public function testAGaecMultipliesTheCeiling(): void {

		$this->prepareExample();

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => 3]);
		$this->assertEquals([ThresholdLib::GROUP, 27333.33, 300000], $this->getLines($this->getThreshold('2024'))[0], 'trois associés, 300 000 €');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['associates' => 6]);
		$this->assertEquals(400000, $this->getThreshold('2024')['lines'][0]['limit'], 'quatre associés au plus');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['associates' => NULL]);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals(NULL, $threshold['lines'][0]['limit'], 'associés non renseignés, jamais un seul');
		$this->assertTrue($threshold['associatesMissing'], 'la carte le dit');
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], 'sous la moitié, le seuil du groupement reste à mesurer');

	}

	public function testTheConsequenceDependsOnTheForm(): void {

		$this->prepareExample();
		$this->createIncomes(2021, ['agricultural' => 100000.0, 'annex' => [\financialYear\Income::NON_COMMERCIAL => 10000.0, \financialYear\Income::COMMERCIAL_SALES => 200000.0]]);

		$threshold = $this->getThreshold('2024');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'moyenne annexe au-dessus des deux limites');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_CORPORATE_TAX, $threshold['consequence'], 'une société avec du commercial relèverait de l\'impôt sur les sociétés');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);
		$this->assertEquals(ThresholdLib::CONSEQUENCE_DETACHED, $this->getThreshold('2024')['consequence'], 'l\'entreprise individuelle déclarerait l\'annexe dans sa catégorie');

	}

	public function testOnlyNonCommercialStaysOutOfCorporateTax(): void {

		$this->setUp2024();
		$this->createIncomes(2021, ['agricultural' => 10000.0, 'annex' => [\financialYear\Income::NON_COMMERCIAL => 50000.0]]);
		$this->createIncomes(2022, ['agricultural' => 10000.0, 'annex' => [\financialYear\Income::NON_COMMERCIAL => 50000.0]]);
		$this->createIncomes(2023, ['agricultural' => 10000.0, 'annex' => [\financialYear\Income::NON_COMMERCIAL => 50000.0]]);

		$this->assertEquals(ThresholdLib::CONSEQUENCE_SEPARATE, $this->getThreshold('2024')['consequence'], 'une société au seul non commercial déclare l\'annexe à part');

	}

	public function testTheFirstYearsReadThePreviousYearOnly(): void {

		$this->prepareExample();
		$this->setStartedAt(2022);

		$threshold = $this->getThreshold('2024');

		$this->assertTrue($threshold['isFirstYears'], 'troisième année de l\'activité');
		$this->assertEquals([2023], $threshold['years'], '2023 seule');
		$this->assertEquals(25000.0, $threshold['lines'][0]['amount'], 'les recettes annexes de 2023, sans moyenne');
		$this->assertEquals(45500.0, $threshold['lines'][1]['limit'], 'la moitié des recettes agricoles de 2023');

		$this->setStartedAt(2024);

		$threshold = $this->getThreshold('2024');

		$this->assertTrue($threshold['isFirstExercise'], 'premier exercice');
		$this->assertEquals([], $threshold['lines'], 'rien à mesurer');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'rattachable de droit');
		$this->assertFalse(str_contains(new ThresholdUi(isCashReceipts: FALSE)->getList([$threshold], TRUE), 'Sous les limites'), 'aucun badge au premier exercice (B6-A17)');

	}

	public function testOutsideThePopulationThereIsNoCard(): void {

		$this->prepareExample();

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['incomeTax' => \financialYear\FinancialYear::IS]);
		$this->assertEquals([], ThresholdLib::getArticle75($this->eStructure, $this->financialYearByYear('2024')), 'à l\'impôt sur les sociétés, rien ne se rattache');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['incomeTax' => NULL, 'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 'taxSystem' => \financialYear\FinancialYear::MICRO_BA]);
		$this->assertEquals([], ThresholdLib::getArticle75($this->eStructure, $this->financialYearByYear('2024')), 'une entreprise individuelle au micro-BA relève des micros (6a)');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE]);
		$this->setAncillaryActivity(FALSE);
		$this->assertEquals([], ThresholdLib::getArticle75($this->eStructure, $this->financialYearByYear('2024')), 'sans activité annexe déclarée, aucune carte');

	}

	public function testASecondEntryUpdatesTheYear(): void {

		$this->prepareExample();

		$cIncome = \financialYear\IncomeLib::getByYear(2021);

		$eIncome = $cIncome[\financialYear\Income::AGRICULTURAL];
		$eIncome['amountExcludingVat'] = 120000.0;
		$eIncome['amountIncludingVat'] = 120000.0;

		// Le dernier journal avant le geste : un saveYear() qui ne journaliserait plus ferait sinon relire une trace antérieure
		$logBefore = (int)\securing\Log::model()->getValue(new \Sql('MAX(id)', 'int'));

		\financialYear\IncomeLib::saveYear(
			2021,
			new \Collection([\financialYear\Income::AGRICULTURAL => $eIncome]),
			new \Collection([\financialYear\Income::NON_COMMERCIAL => $cIncome[\financialYear\Income::NON_COMMERCIAL]])
		);

		$cIncome = \financialYear\IncomeLib::getByYear(2021);

		$this->assertEquals([\financialYear\Income::AGRICULTURAL, \financialYear\Income::COMMERCIAL_SALES], $cIncome->getKeys(), 'la ligne vidée est retirée, aucune ligne de plus');
		$this->assertEquals(120000.0, $cIncome[\financialYear\Income::AGRICULTURAL]['amountIncludingVat'], 'la ligne agricole est mise à jour');

		$eLog = \securing\Log::model()
			->select(['data'])
			->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_INCOME)
			->whereId('>', $logBefore)
			->get();

		$this->assertTrue($eLog->notEmpty(), 'l\'enregistrement d\'une année se journalise (B6-A14)');
		$this->assertEquals(2021, $eLog['data']['year'], 'le journal nomme l\'année');
		$this->assertEquals(120000.0, (float)$eLog['data']['amounts'][\financialYear\Income::AGRICULTURAL]['includingVat'], 'le journal garde le TTC écrit');
		$this->assertEquals([\financialYear\Income::NON_COMMERCIAL], $eLog['data']['deleted'], 'le journal nomme la catégorie retirée');

	}

	public function testTheBuildRefusesInconsistentAmounts(): void {

		$this->setUp2024();

		$eIncome = new \financialYear\Income(['year' => 2021, 'incomeCategory' => \financialYear\Income::AGRICULTURAL]);

		$fw = new \FailWatch();

		$eIncome->buildIndex(\financialYear\Income::getPropertiesByCategory(\financialYear\Income::AGRICULTURAL), [
			'amountExcludingVat' => [\financialYear\Income::AGRICULTURAL => '1000'],
			'amountIncludingVat' => [\financialYear\Income::AGRICULTURAL => '900'],
			'amountSubsidy' => [\financialYear\Income::AGRICULTURAL => '1200'],
		], \financialYear\Income::AGRICULTURAL);

		$this->assertTrue($fw->has('Income::amountIncludingVat.excludingVat'), 'un TTC sous le HT est refusé');
		$this->assertTrue($fw->has('Income::amountSubsidy.excludingVat'), 'des aides au-delà du HT sont refusées');
		$this->assertFalse($eIncome->offsetExists('amountTaxableIncludingVat'), 'la part taxée ne se construit pas pour l\'activité agricole');

		$eIncomeAnnex = new \financialYear\Income(['year' => 2021, 'incomeCategory' => \financialYear\Income::NON_COMMERCIAL]);

		$eIncomeAnnex->buildIndex(\financialYear\Income::getPropertiesByCategory(\financialYear\Income::NON_COMMERCIAL), [
			'amountExcludingVat' => [\financialYear\Income::NON_COMMERCIAL => '1000'],
			'amountIncludingVat' => [\financialYear\Income::NON_COMMERCIAL => '1100'],
			'amountTaxableIncludingVat' => [\financialYear\Income::NON_COMMERCIAL => ''],
		], \financialYear\Income::NON_COMMERCIAL);

		$this->assertEquals(0.0, $eIncomeAnnex['amountTaxableIncludingVat'], 'une part taxée vide vaut zéro (B6-A1)');
		$this->assertFalse($eIncomeAnnex->offsetExists('amountSubsidy'), 'les aides ne se construisent pas pour une catégorie annexe');

		$eIncomeWithoutExcludingVat = new \financialYear\Income(['year' => 2021, 'incomeCategory' => \financialYear\Income::COMMERCIAL_SALES]);

		$eIncomeWithoutExcludingVat->buildIndex(\financialYear\Income::getPropertiesByCategory(\financialYear\Income::COMMERCIAL_SALES), [
			'amountExcludingVat' => [\financialYear\Income::COMMERCIAL_SALES => ''],
			'amountIncludingVat' => [\financialYear\Income::COMMERCIAL_SALES => '100'],
			'amountTaxableIncludingVat' => [\financialYear\Income::COMMERCIAL_SALES => '200'],
		], \financialYear\Income::COMMERCIAL_SALES);

		$this->assertTrue($fw->has('Income::amountExcludingVat.check'), 'un HT vide est refusé');
		$this->assertTrue($fw->has('Income::amountTaxableIncludingVat.includingVat'), 'le refus du HT ne tait pas celui de la part taxée au-delà du TTC');

	}

	/** L'exercice 2024 de F1 au réel et à l'impôt sur le revenu, une activité commencée bien avant, la porte ouverte. */
	private function setUp2024(): void {

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => \financialYear\FinancialYear::IR]);
		$this->setStartedAt(2010);
		$this->setAncillaryActivity(TRUE);

	}

	/** Les montants du § 310, HT égal au TTC. */
	private function prepareExample(): void {

		$this->setUp2024();

		$this->createIncomes(2021, ['agricultural' => 100000.0, 'annex' => [\financialYear\Income::NON_COMMERCIAL => 10000.0, \financialYear\Income::COMMERCIAL_SALES => 30000.0]]);
		$this->createIncomes(2022, ['agricultural' => 88000.0, 'annex' => [\financialYear\Income::NON_COMMERCIAL => 2000.0, \financialYear\Income::COMMERCIAL_SALES => 15000.0]]);
		$this->createIncomes(2023, ['agricultural' => 91000.0, 'annex' => [\financialYear\Income::NON_COMMERCIAL => 0.0, \financialYear\Income::COMMERCIAL_SALES => 25000.0]]);

	}

	/**
	 * Une année saisie, ou ressaisie : les lignes existantes de l'année sont remplacées. Sans build() : le décor
	 * pose des montants que le panneau accepterait tous (HT égal au TTC, aucune aide, rien de taxé), et
	 * `createdBy`, que `SPECIAL(user)` ne peuple pas hors session web.
	 */
	private function createIncomes(int $year, array $amounts): void {

		foreach(\financialYear\IncomeLib::getByYear($year) as $eIncome) {
			\financialYear\IncomeLib::delete($eIncome);
		}

		$eUser = \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get();

		$lines = [\financialYear\Income::AGRICULTURAL => $amounts['agricultural']] + $amounts['annex'];

		foreach($lines as $category => $amount) {

			\financialYear\IncomeLib::create(new \financialYear\Income([
				'year' => $year,
				'incomeCategory' => $category,
				'amountExcludingVat' => $amount,
				'amountIncludingVat' => $amount,
				'amountTaxableIncludingVat' => ($category === \financialYear\Income::AGRICULTURAL) ? NULL : 0.0,
				'amountSubsidy' => ($category === \financialYear\Income::AGRICULTURAL) ? 0.0 : NULL,
				'createdBy' => $eUser,
			]));

		}

	}

	private function setStartedAt(?int $startedAt): void {
		$this->eStructure['startedAt'] = $startedAt;
	}

	/** La carte de l'article 75 de l'exercice qui commence en `$year`. */
	private function getThreshold(string $year): array {

		$thresholds = ThresholdLib::getArticle75($this->eStructure, $this->financialYearByYear($year));

		$this->assertTrue(array_key_exists(ThresholdLib::ARTICLE_75, $thresholds), 'l\'article 75 est mesuré sur l\'exercice '.$year);

		return $thresholds[ThresholdLib::ARTICLE_75];

	}

	/** Les lignes en [limite, montant, plafond], pour qu'une comparaison les lise d'un coup. */
	private function getLines(array $threshold): array {
		return array_map(fn(array $line) => [$line['kind'], $line['amount'], $line['limit']], $threshold['lines']);
	}

}
?>
