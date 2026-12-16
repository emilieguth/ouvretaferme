<?php
namespace overview;

/**
 * Le seuil du réel simplifié d'une société à l'impôt sur les sociétés (article 302 septies A bis du CGI, IV), lot
 * 2033 de la liasse fiscale, R5, D9, CL-02 et CL-04.
 *
 * Le décor est celui du micro (`journal\MicroBookFixtureTest`) : F1, une EARL avec des exercices civils de 2024 à
 * 2027, passe à l'impôt sur les sociétés dans la transaction de chaque méthode. L'exercice jugé est 2026 : ses deux
 * années, 2025 et 2024, se lisent sur les exercices de F1, qui portent leurs propres ventes. Les cas comparent donc
 * ce que leurs écritures y ajoutent, ou posent un montant qui dépasse le seuil quelles que soient ces ventes. Les cas
 * de la saisie jugent 2025, dont l'année 2023 n'a aucun exercice.
 *
 * Lancement : dev/test package=overview file=Article302SeptiesABis
 */
class Article302SeptiesABisTest extends \journal\MicroBookFixtureTest {

	const DESCRIPTION = 'Recette du décor de l\'article 302 septies A bis';

	const CLASS_SALES = '70111';
	const CLASS_SERVICES = '70611';
	const CLASS_SUBSIDY = '74411';

	/** Ni le micro-BA, ni l'impôt sur le revenu : seule une société au réel à l'impôt sur les sociétés a la carte. */
	public function testPopulation(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => \financialYear\FinancialYear::IR]);
		$this->assertEquals([], ThresholdLib::getRealSimplified($this->eStructure, $this->financialYearByYear('2026')), 'à l\'impôt sur le revenu, pas de carte');

		$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'incomeTax' => \financialYear\FinancialYear::IS]);
		$this->assertEquals([], ThresholdLib::getRealSimplified($this->eStructure, $this->financialYearByYear('2026')), 'au micro, pas de carte');

		$this->prepareCorporateTax();
		$this->assertFalse($this->getThreshold('2026')['isRealNormal'], 'au réel simplifié');

		$this->prepareCorporateTax(\financialYear\FinancialYear::BA_REEL_NORMAL);
		$this->assertTrue($this->getThreshold('2026')['isRealNormal'], 'au réel normal aussi (D9)');

		$this->assertEquals([], ThresholdLib::getRealNormal($this->eStructure, $this->financialYearByYear('2026')), 'jamais le réel normal de l\'article 69 à l\'impôt sur les sociétés');

	}

	/** CL-04 : l'année civile précédente et la suivante, au barème de l'année où se clôt l'exercice. */
	public function testUnderTheThreshold(): void {

		$this->prepareCorporateTax();

		$threshold = $this->getThreshold('2026');

		$this->assertEquals(2026, $threshold['year'], 'l\'exercice 2026 est jugé sur le barème 2026');
		$this->assertEquals([2025, 2024], $threshold['years'], 'les deux années civiles d\'avant');
		$this->assertEquals([2025, 2024], array_column($threshold['lines'], 'year'), 'chacune se lit sur son exercice');
		$this->assertEquals([945000, 945000], array_column($threshold['lines'], 'limit'), 'le seuil des ventes de biens');
		$this->assertEquals([ThresholdLib::UNDER, NULL], [$threshold['state'], $threshold['consequence']], 'sous le seuil, aucune conséquence');

	}

	/** III b, second alinéa : la première année au-dessus garde le régime, la seconde le fait cesser. */
	public function testTheFirstYearOverKeepsTheRegime(): void {

		$this->prepareCorporateTax();
		$this->raise(2025, 945000.01);

		$threshold = $this->getThreshold('2026');

		$this->assertEquals(945000.01, $threshold['lines'][0]['amount'], 'un centime au-dessus en 2025');
		$this->assertEquals([ThresholdLib::OVER, ThresholdLib::CONSEQUENCE_NEXT], [$threshold['state'], $threshold['consequence']], 'au-dessus, toléré pour 2026');
		$this->assertTrue(array_key_exists(ThresholdLib::REAL_SIMPLIFIED, ThresholdLib::getSummary([ThresholdLib::REAL_SIMPLIFIED => $threshold])), 'la synthèse le montre');

		$this->raise(2024, 945000.01);

		$threshold = $this->getThreshold('2026');

		$this->assertEquals([ThresholdLib::OVER, ThresholdLib::CONSEQUENCE_NOW], [$threshold['state'], $threshold['consequence']], 'deux années au-dessus, le réel normal dès 2026');

	}

	/** Égal au seuil, le chiffre d'affaires ne le dépasse pas. */
	public function testEqualToTheThreshold(): void {

		$this->prepareCorporateTax();
		$this->raise(2025, 945000.0);

		$this->assertEquals(ThresholdLib::UNDER, $this->getThreshold('2026')['state']);

	}

	/** D9 : au réel normal, le seuil dépassé justifie le régime, et sous le seuil le réel simplifié serait ouvert. */
	public function testRealNormal(): void {

		$this->prepareCorporateTax(\financialYear\FinancialYear::BA_REEL_NORMAL);

		$threshold = $this->getThreshold('2026');

		$this->assertEquals([ThresholdLib::UNDER, ThresholdLib::CONSEQUENCE_REAL_SIMPLIFIED], [$threshold['state'], $threshold['consequence']], 'sous le seuil, le réel simplifié serait ouvert');

		$this->raise(2025, 2000000.0);
		$this->raise(2024, 2000000.0);

		$threshold = $this->getThreshold('2026');

		$this->assertEquals([ThresholdLib::OVER, NULL], [$threshold['state'], $threshold['consequence']], 'au-dessus, rien ne change');
		$this->assertEquals([], ThresholdLib::getSummary([ThresholdLib::REAL_SIMPLIFIED => $threshold]), 'et la synthèse ne le montre pas');

	}

	/** La saisie d'une année que lit la carte se dit en chiffre d'affaires, celle des autres années en recettes. */
	public function testTheEntryOfAReadYearIsTurnover(): void {

		$this->assertEquals(FALSE, \financialYear\IncomeLib::isTurnover(2025), 'à l\'impôt sur le revenu, 2025 se saisit en recettes');

		$this->prepareCorporateTax();

		$this->assertEquals(
			[2023 => FALSE, 2024 => TRUE, 2025 => TRUE],
			[2023 => \financialYear\IncomeLib::isTurnover(2023), 2024 => \financialYear\IncomeLib::isTurnover(2024), 2025 => \financialYear\IncomeLib::isTurnover(2025)],
			'l\'exercice 2026 à l\'IS lit 2024 et 2025 en chiffre d\'affaires'
		);

	}

	/** L. 162-4 du CIBS : le seuil est celui de l'activité principale, et les services se rangent comme au 2033-B (218). */
	public function testServicesTakeTheirThresholdWhenTheyLead(): void {

		$this->prepareCorporateTax();

		$before = $this->getThreshold('2026');
		$services = $before['turnover'][2025][ThresholdLib::SERVICES];

		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_SERVICES, \journal\Operation::CREDIT, 300000.0, '2025-06-01');

		$threshold = $this->getThreshold('2026');

		$this->assertEquals(round($services + 300000.0, 2), $threshold['turnover'][2025][ThresholdLib::SERVICES], 'le 706 en services');
		$this->assertEquals([ThresholdLib::SERVICES, 286000], [$threshold['lines'][0]['kind'], $threshold['lines'][0]['limit']], 'le seuil des services, qui portent la plus grande part');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'au-dessus des 286 000 €');
		$this->assertEquals([ThresholdLib::SERVICES => 286000], $threshold['limitsNamed'], 'le texte nomme le seuil des services');

	}

	/** Les aides d'exploitation (74) n'entrent pas dans le chiffre d'affaires. */
	public function testSubsidiesStayOut(): void {

		$this->prepareCorporateTax();

		$before = $this->getThreshold('2026')['lines'][0]['amount'];

		$this->createOperation($this->financialYearByYear('2025'), self::CLASS_SUBSIDY, \journal\Operation::CREDIT, 50000.0, '2025-06-01');

		$this->assertEquals($before, $this->getThreshold('2026')['lines'][0]['amount'], 'l\'aide ne change rien');

	}

	/** Une année sans exercice se lit dans la saisie : toutes les catégories, sans les aides, les services à part. */
	public function testAnEnteredYear(): void {

		$this->prepareCorporateTax(year: '2025');
		$this->createIncomes(2023, 300000.0, 20000.0, [\financialYear\Income::COMMERCIAL_SERVICES => 50000.0, \financialYear\Income::COMMERCIAL_SALES => 10000.0]);

		$threshold = $this->getThreshold('2025');

		$this->assertEquals([2024, 2023], $threshold['years'], 'l\'exercice 2025 lit 2024 et 2023');
		$this->assertEquals([2023], $threshold['entered'], '2023 par la saisie');
		$this->assertEquals([ThresholdLib::SALES => 290000.0, ThresholdLib::SERVICES => 50000.0], $threshold['turnover'][2023], 'l\'agricole sans ses aides et les ventes en ventes de biens, les services à part');
		$this->assertEquals([2023, 340000.0, 840000], [$threshold['lines'][1]['year'], $threshold['lines'][1]['amount'], $threshold['lines'][1]['limit']], 'au barème 2025');

	}

	/**
	 * Les meublés, classés ou non, et les chambres d'hôtes d'une année saisie vont aux autres activités : la
	 * fourniture du logement du 1° est l'hôtellerie (BOI-BAREME-000044-20260819, A, remarque 1, B et C).
	 */
	public function testEnteredFurnishedRentalsAreServices(): void {

		$this->prepareCorporateTax(year: '2025');
		$this->createIncomes(2023, 100000.0, 0.0, [\financialYear\Income::COMMERCIAL_FURNISHED => 40000.0, \financialYear\Income::COMMERCIAL_FURNISHED_CLASSIFIED => 30000.0]);

		$threshold = $this->getThreshold('2025');

		$this->assertEquals([ThresholdLib::SALES => 100000.0, ThresholdLib::SERVICES => 70000.0], $threshold['turnover'][2023], 'le meublé non classé et le meublé classé avec les services, l\'agricole en ventes de biens');

	}

	/** N-1 au-dessus sans N-2 : la tolérance ne se juge pas, la carte est incomplète. */
	public function testAMissingYearBeforeAYearOverIsIncomplete(): void {

		$this->prepareCorporateTax(year: '2025');

		$this->assertEquals(ThresholdLib::UNDER, $this->getThreshold('2025')['state'], 'N-1 sous le seuil, N-2 ne manque à rien');

		$this->raise(2024, 840000.01, '2025');

		$threshold = $this->getThreshold('2025');

		$this->assertEquals([ThresholdLib::INCOMPLETE, [2023]], [$threshold['state'], $threshold['missing']], '2023 manque pour savoir si la tolérance a servi');

	}

	/** Le III c, au 01/01/2027, fixe des montants que le barème ne publie pas encore : aucun seuil emprunté à 2026. */
	public function testAnUnknownThresholdIsIncomplete(): void {

		$this->prepareCorporateTax(year: '2027');

		$threshold = $this->getThreshold('2027');

		$this->assertFalse($threshold['isKnown'], 'le barème 2027 n\'est pas connu');
		$this->assertEquals([NULL, NULL], array_column($threshold['lines'], 'limit'), 'les montants sans limite');
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state']);

	}

	/** CL-04 : un exercice décalé est jugé sur l'année où il se clôt, et ses années restent civiles. */
	public function testAShiftedExerciseReadsCivilYears(): void {

		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->prepareCorporateTax();
		$this->updateFinancialYear($eFinancialYear2025, ['endDate' => '2025-11-30']);
		$this->updateFinancialYear($eFinancialYear2026, ['startDate' => '2025-12-01', 'endDate' => '2026-11-30']);
		$this->createOperation($eFinancialYear2026, self::CLASS_SALES, \journal\Operation::CREDIT, 945000.01, '2025-12-15');

		$thresholds = ThresholdLib::getRealSimplified($this->eStructure, \financialYear\FinancialYearLib::getAll()->find(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear->is($eFinancialYear2026))->first());
		$threshold = $thresholds[ThresholdLib::REAL_SIMPLIFIED];

		$this->assertEquals([2026, [2025, 2024]], [$threshold['year'], $threshold['years']], 'jugé en 2026, sur 2025 et 2024');
		$this->assertTrue($threshold['lines'][0]['amount'] > 945000.0, 'la vente de décembre 2025, sur l\'exercice qui s\'ouvre, compte dans l\'année civile 2025');

	}

	/** Chaque état se rend sans erreur, au réel simplifié comme au réel normal. */
	public function testEachStateRenders(): void {

		$this->prepareCorporateTax();
		$this->raise(2025, 945000.01);

		foreach([\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL] as $taxSystem) {

			$this->prepareCorporateTax($taxSystem);

			$this->assertTrue(new ThresholdUi(isCashReceipts: FALSE)->getList(ThresholdLib::getRealSimplified($this->eStructure, $this->financialYearByYear('2026')), TRUE) !== '', $taxSystem.' au-dessus');

		}

		$this->prepareCorporateTax(year: '2027');
		$this->assertTrue(new ThresholdUi(isCashReceipts: FALSE)->getList(ThresholdLib::getRealSimplified($this->eStructure, $this->financialYearByYear('2027')), TRUE) !== '', 'barème inconnu');

	}

	/** L'exercice `$year` de F1 en société à l'impôt sur les sociétés, au régime `$taxSystem`, l'activité commencée bien avant. */
	private function prepareCorporateTax(string $taxSystem = \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, string $year = '2026'): void {

		$this->updateFinancialYear($this->financialYearByYear($year), ['taxSystem' => $taxSystem, 'incomeTax' => \financialYear\FinancialYear::IS]);
		$this->eStructure['startedAt'] = 2010;

	}

	/**
	 * Une vente qui porte le chiffre d'affaires de l'année `$year` à `$amount`, quelles que soient les ventes de F1,
	 * lues sur la carte de l'exercice `$judged`.
	 */
	private function raise(int $year, float $amount, string $judged = '2026'): void {

		$line = array_find($this->getThreshold($judged)['lines'], fn(array $line) => $line['year'] === $year);

		$this->createOperation($this->financialYearByYear((string)$year), self::CLASS_SALES, \journal\Operation::CREDIT, round($amount - $line['amount'], 2), $year.'-06-01');

	}

	/** La carte de l'exercice qui commence en `$year`. */
	private function getThreshold(string $year): array {

		$thresholds = ThresholdLib::getRealSimplified($this->eStructure, $this->financialYearByYear($year));

		$this->assertTrue(array_key_exists(ThresholdLib::REAL_SIMPLIFIED, $thresholds), 'le réel simplifié est mesuré sur l\'exercice '.$year);

		return $thresholds[ThresholdLib::REAL_SIMPLIFIED];

	}

	/**
	 * La ligne Agricole d'une année saisie et une ligne par catégorie de `$annex`. Sans build(), comme dans le test de
	 * l'article 69 : le décor pose des montants que le panneau accepterait tous, et `createdBy`, que `SPECIAL(user)`
	 * ne peuple pas hors session web.
	 */
	private function createIncomes(int $year, float $excludingVat, float $subsidy, array $annex): void {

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

}
?>
