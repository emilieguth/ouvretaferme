<?php
namespace overview;

/**
 * La carte de l'article 75 d'une société au micro-BA (multi-activités, bout 9). L'article 75 ne s'y applique pas,
 * et l'annexe d'une société s'y déclare toujours à part (BOI-BA-CHAMP-10-40 §§ 200 et 230) : la carte n'y juge
 * que le seuil de l'impôt sur les sociétés, qui ne compte que les recettes commerciales (article 206, 2 du CGI,
 * § 220), avec les limites de l'article 75 (§ 450).
 *
 * Le décor est celui des seuils (`journal\MicroBookFixtureTest`) : F1, une EARL, ses exercices civils de 2024 à
 * 2027. L'exercice jugé est 2024 au micro-BA, dont les trois années de référence (2021 à 2023) se lisent par la
 * saisie ; le cas des écritures prend l'exercice 2025, dont 2024 se lit par l'exercice.
 *
 * Lancement : dev/test package=overview file=Article75MicroBa
 */
class Article75MicroBaTest extends \journal\MicroBookFixtureTest {

	const DESCRIPTION = 'Recette du décor de l\'article 75 au micro-BA';

	const CLASS_COMMERCIAL = '70791';
	const CLASS_NON_COMMERCIAL = '70792';

	/** L'exemple du brief : 60 000 € commerciaux et 60 000 € non commerciaux contre 300 000 € agricoles restent hors de l'IS. */
	public function testTheNonCommercialDoesNotCount(): void {

		$this->prepare(['commercial' => 60000.0, 'nonCommercial' => 60000.0, 'agricultural' => 300000.0]);

		$threshold = $this->getThreshold('2024');

		$this->assertTrue($threshold['isCorporateTaxOnly'], 'une société au micro-BA ne juge que l\'impôt sur les sociétés');
		$this->assertEquals([[ThresholdLib::CEILING, 60000.0, 100000], [ThresholdLib::HALF, 60000.0, 150000.0]], $this->getLines($threshold), 'le seul commercial contre les deux limites');
		$this->assertEquals([2021 => 60000.0, 2022 => 60000.0, 2023 => 60000.0], $threshold['annex'], 'le détail des années ne compte que le commercial');
		$this->assertEquals([ThresholdLib::UNDER, NULL], [$threshold['state'], $threshold['consequence']], 'sous le seuil, aucune conséquence');

		$this->updateFinancialYear($this->financialYearByYear('2024'), ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE]);

		$threshold = $this->getThreshold('2024');

		$this->assertFalse($threshold['isCorporateTaxOnly'], 'au réel, la carte reste celle du rattachement');
		$this->assertEquals(120000.0, $threshold['lines'][0]['amount'], 'au réel, toute l\'annexe compte');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_CORPORATE_TAX, $threshold['consequence'], 'au réel, l\'annexe au-dessus du plafond fait relever de l\'IS');

	}

	public function testTheCommercialOverTheLimitsLeadsToCorporateTax(): void {

		$this->prepare(['commercial' => 150000.0, 'nonCommercial' => 0.0, 'agricultural' => 300000.0]);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([ThresholdLib::OVER, ThresholdLib::CONSEQUENCE_CORPORATE_TAX], [$threshold['state'], $threshold['consequence']], 'au-dessus du plafond, l\'impôt sur les sociétés');

	}

	/** Au micro-BA, le non commercial ne déclenche rien, et jamais une déclaration à part que la société fait déjà. */
	public function testOnlyNonCommercialStaysUnder(): void {

		$this->prepare(['commercial' => 0.0, 'nonCommercial' => 200000.0, 'agricultural' => 10000.0]);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([ThresholdLib::UNDER, NULL], [$threshold['state'], $threshold['consequence']], 'ni IS ni CONSEQUENCE_SEPARATE');

	}

	/** Une année lue par l'exercice range ses recettes par la catégorie de chaque compte, comme la saisie. */
	public function testTheExerciseSeparatesTheCommercial(): void {

		$this->prepare(['commercial' => 0.0, 'nonCommercial' => 0.0, 'agricultural' => 300000.0]);
		$this->updateFinancialYear($this->financialYearByYear('2025'), ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'incomeTax' => \financialYear\FinancialYear::IR]);

		$eFinancialYear2024 = $this->financialYearByYear('2024');

		$this->createAccount(self::CLASS_COMMERCIAL, $eFinancialYear2024, \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_NON_COMMERCIAL, $eFinancialYear2024, \account\Account::NON_COMMERCIAL);
		$this->createOperation($eFinancialYear2024, self::CLASS_COMMERCIAL, \journal\Operation::CREDIT, 30000.0, '2024-06-01');
		$this->createOperation($eFinancialYear2024, self::CLASS_NON_COMMERCIAL, \journal\Operation::CREDIT, 90000.0, '2024-06-01');

		$threshold = $this->getThreshold('2025');

		$this->assertEquals([2022, 2023], $threshold['entered'], '2022 et 2023 saisies, 2024 lue par l\'exercice');
		$this->assertEquals(30000.0, $threshold['annex'][2024], 'le compte commercial seul, sans les 90 000 € non commerciaux');

	}

	public function testAGaecMultipliesTheCeilingOnTheCommercial(): void {

		$this->prepare(['commercial' => 150000.0, 'nonCommercial' => 100000.0, 'agricultural' => 400000.0]);
		$this->updateFinancialYear($this->financialYearByYear('2024'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => 2]);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([ThresholdLib::GROUP, 150000.0, 200000], $this->getLines($threshold)[0], 'deux associés, 200 000 €, contre le seul commercial');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'les 100 000 € non commerciaux ne font pas dépasser');

	}

	/** La deuxième et la troisième année se jugent sur l'année civile précédente seule, comme au réel (CGI 75, 3e alinéa, par le renvoi du § 220). */
	public function testTheFirstYearsReadThePreviousYearOnly(): void {

		$this->prepare(['commercial' => 60000.0, 'nonCommercial' => 60000.0, 'agricultural' => 300000.0]);
		$this->createIncomes(2023, ['commercial' => 160000.0, 'nonCommercial' => 0.0, 'agricultural' => 300000.0]);
		$this->setStartedAt(2022);

		$threshold = $this->getThreshold('2024');

		$this->assertEquals([2023], $threshold['years'], '2023 seule');
		$this->assertEquals([ThresholdLib::OVER, ThresholdLib::CONSEQUENCE_CORPORATE_TAX], [$threshold['state'], $threshold['consequence']], 'les 160 000 € commerciaux de 2023, sans moyenne');

		$this->setStartedAt(2024);

		$threshold = $this->getThreshold('2024');

		$this->assertTrue($threshold['isFirstExercise'], 'premier exercice');
		$this->assertTrue($threshold['isCorporateTaxOnly'], 'la carte du premier exercice ne parle que de l\'impôt sur les sociétés');

	}

	/** L'exercice 2024 de F1, une EARL au micro-BA et à l'impôt sur le revenu, une activité commencée bien avant, et ses trois années de référence. */
	private function prepare(array $amounts): void {

		$this->updateFinancialYear($this->financialYearByYear('2024'), [
			'legalCategory' => 6598,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'incomeTax' => \financialYear\FinancialYear::IR,
		]);

		$this->setStartedAt(2010);
		$this->setAncillaryActivity(TRUE);

		foreach([2021, 2022, 2023] as $year) {
			$this->createIncomes($year, $amounts);
		}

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

		$lines = [
			\financialYear\Income::AGRICULTURAL => $amounts['agricultural'],
			\financialYear\Income::COMMERCIAL_SALES => $amounts['commercial'],
			\financialYear\Income::NON_COMMERCIAL => $amounts['nonCommercial'],
		];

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

	private function setStartedAt(int $startedAt): void {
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
