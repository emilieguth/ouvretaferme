<?php
namespace asset;

/**
 * Une valeur résiduelle ne s'amortit qu'en comptabilité. Au réel, la base fiscale est le prix de revient
 * entier, et l'écart avec la base comptable (valeur moins résiduelle) se constate en amortissement
 * dérogatoire, passé en écriture (BOI-BIC-AMT-10-30-20 § 20 et § 30 ; article 72 du CGI ;
 * BOI-BA-BASE-20-30-10-10 § 1 et § 110). Au micro-BA, l'abattement est réputé couvrir le linéaire
 * (article 64 bis du CGI) : aucun exercice n'en porte.
 *
 * La fiche de référence vaut 12 000 €, résiduelle 3 000 €, linéaire sur 60 mois des deux côtés, mise en
 * service le 01/04/2026, exercices civils. Le comptable amortit 9 000 / 60 = 150 € par mois, le fiscal
 * 12 000 / 60 = 200 € par mois, soit 50 € de dérogatoire par mois au réel.
 *
 * Les exercices sont posés en mémoire, à la place de ceux que `FinancialYearLib::getAll()` aurait lus : le
 * régime de chacun est ce que le test éprouve, et aucun exercice ne s'écrit en base.
 *
 * Lancement : dev/test package=asset file=ResidualExcess
 */
class ResidualExcessTest extends AssetFixtureTest {

	private const FINANCIAL_YEAR_ID = 990000;

	/**
	 * Les exercices 2024 à 2031 (ou de `$from` à `$to`), au régime donné par année (2024 et 2025 au réel), clos jusqu'à `$closedUntil`.
	 */
	private function useFinancialYears(array $taxSystems, string $accountingMode = \financialYear\FinancialYear::ACCOUNTING, int $closedUntil = 2025, int $from = 2024, int $to = 2031): void {

		$cFinancialYear = new \Collection();

		for($year = $to; $year >= $from; $year--) {

			$isClosed = ($year <= $closedUntil);

			$cFinancialYear[self::FINANCIAL_YEAR_ID + $year] = new \financialYear\FinancialYear([
				'id' => self::FINANCIAL_YEAR_ID + $year,
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'status' => $isClosed ? \financialYear\FinancialYear::CLOSE : \financialYear\FinancialYear::OPEN,
				'closeDate' => $isClosed ? ($year + 1).'-03-31' : NULL,
				'taxSystem' => $taxSystems[$year] ?? \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
				'plan' => \financialYear\FinancialYear::AGRICULTURAL,
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		}

		$property = new \ReflectionProperty(\financialYear\FinancialYearLib::class, 'cAllByStructure');
		$property->setValue(NULL, [$this->eStructure['id'] => $cFinancialYear]);

	}

	private function financialYear(int $year): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getAll()[self::FINANCIAL_YEAR_ID + $year];

	}

	private function eAsset(array $values = []): Asset {

		$eAsset = new Asset($values + [
			'id' => NULL,
			'accountLabel' => '21540000', 'accountNumber' => '215',
			'description' => 'Pulvérisateur',
			'value' => 12000.0, 'residualValue' => 3000.0, 'isGrant' => FALSE,
			'economicMode' => Asset::LINEAR, 'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR, 'fiscalDuration' => 60,
			'acquisitionDate' => '2026-04-01', 'startDate' => '2026-04-01',
			'resumeDate' => NULL, 'endedDate' => NULL,
			'economicAmortization' => 0.0, 'excessAmortization' => 0.0, 'excessRecovery' => 0.0, 'reintegratedAmortization' => 0.0,
			'status' => Asset::ONGOING,
			'cAmortization' => new \Collection(), 'cRevision' => new \Collection(), 'cDepreciation' => new \Collection(),
		]);

		$eAsset['isExcess'] = AssetLib::hasFiscalDivergence($eAsset);

		return $eAsset;

	}

	private function excessByYear(Asset $eAsset): array {

		$byYear = [];

		foreach(AmortizationLib::computeTable($eAsset) as $period) {
			$byYear[(int)mb_substr($period['financialYear']['startDate'], 0, 4)] = [
				round($period['amortizationValue'], 2),
				round($period['fiscalAmortizationValue'] ?? 0, 2),
				round(($period['excessDotation'] ?? 0) - ($period['excessRecovery'] ?? 0), 2),
			];
		}

		return $byYear;

	}

	private function excessTotal(array $byYear): float {

		return round(array_sum(array_column($byYear, 2)), 2);

	}

	/**
	 * Une résiduelle ouvre le dérogatoire, quel que soit le régime : c'est l'exercice qui dit s'il se constate.
	 * Ni une fiche sans résiduelle, ni une subvention, ni une fiche sans amortissement fiscal ne l'ouvrent.
	 */
	public function testResidualOpensExcess(): void {

		$this->useFinancialYears([]);

		$this->assertEquals(TRUE, $this->eAsset()['isExcess'], 'une résiduelle ouvre le dérogatoire');
		$this->assertEquals(TRUE, $this->eAsset()->isResidualOnlyDivergence(), 'et c\'est la seule divergence');
		$this->assertEquals(FALSE, $this->eAsset(['residualValue' => 0.0])['isExcess'], 'sans résiduelle, rien');
		$this->assertEquals(FALSE, $this->eAsset(['isGrant' => TRUE])['isExcess'], 'une subvention, rien');
		$this->assertEquals(FALSE, $this->eAsset(['fiscalMode' => Asset::WITHOUT, 'fiscalDuration' => NULL])['isExcess'], 'sans plan fiscal, rien');
		$this->assertEquals(FALSE, $this->eAsset(['fiscalDuration' => 36])->isResidualOnlyDivergence(), 'un profil divergent n\'est pas une résiduelle seule');

	}

	/**
	 * Cas 1, tout au réel : 450 en 2026 (9 mois), 600 de 2027 à 2030, 150 en 2031 (3 mois), soit 3 000, la
	 * résiduelle ; la valeur nette fiscale finale est nulle.
	 */
	public function testAllReal(): void {

		$this->useFinancialYears([]);

		$byYear = $this->excessByYear($this->eAsset());

		$this->assertEquals([1350.0, 1800.0, 450.0], $byYear[2026], '2026');
		$this->assertEquals([1800.0, 2400.0, 600.0], $byYear[2027], '2027');
		$this->assertEquals([1800.0, 2400.0, 600.0], $byYear[2030], '2030');
		$this->assertEquals([450.0, 600.0, 150.0], $byYear[2031], '2031');
		$this->assertEquals(3000.0, $this->excessTotal($byYear), 'le dérogatoire cumulé vaut la résiduelle');
		$this->assertEquals(12000.0, round(array_sum(array_column($byYear, 1)), 2), 'le plan fiscal amortit tout le prix de revient');

	}

	/**
	 * La clôture 2027 passe 68725 au débit et 145 au crédit, à 600 €, en plus de la dotation de 1 800 €.
	 */
	public function testClosingWritesExcess(): void {

		$this->useFinancialYears([]);

		$eAsset = $this->eAsset();

		$cOperation = AmortizationLib::amortize($this->financialYear(2027), $eAsset, endDate: NULL, eJournalCode: \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN), simulate: TRUE);

		$amounts = [];
		foreach($cOperation as $eOperation) {
			$amounts[mb_substr($eOperation['accountLabel'], 0, 3).' '.$eOperation['type']] = round($eOperation['amount'], 2);
		}

		$this->assertEquals(1800.0, $amounts['681 debit'] ?? NULL, 'dotation');
		$this->assertEquals(600.0, $amounts['687 debit'] ?? NULL, 'dotation au dérogatoire');
		$this->assertEquals(600.0, $amounts['145 credit'] ?? NULL, 'provision au 145');

	}

	/**
	 * Cas 2, micro 2026 puis réel : rien en 2026, puis l'écart de chaque année au réel, sans rattrapage
	 * (BOI-BA-REG-40-10-10 § 170) : 2 550. Réel 2026 puis micro : 450, puis rien.
	 */
	public function testRegimeChange(): void {

		$this->useFinancialYears([2026 => \financialYear\FinancialYear::MICRO_BA]);

		$byYear = $this->excessByYear($this->eAsset());

		$this->assertEquals([1350.0, 1800.0, 0.0], $byYear[2026], 'rien au micro');
		$this->assertEquals([1800.0, 2400.0, 600.0], $byYear[2027], 'l\'écart de l\'année au réel');
		$this->assertEquals(2550.0, $this->excessTotal($byYear), 'sans rattrapage de 2026');

		$this->useFinancialYears(array_fill(2027, 5, \financialYear\FinancialYear::MICRO_BA));

		$byYear = $this->excessByYear($this->eAsset());

		$this->assertEquals(450.0, $byYear[2026][2], 'au réel');
		$this->assertEquals(450.0, $this->excessTotal($byYear), 'puis rien au micro');

		$cOperation = AmortizationLib::amortize($this->financialYear(2027), $this->eAsset(), endDate: NULL, eJournalCode: \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN), simulate: TRUE);
		$this->assertEquals(0, $cOperation->find(fn($e) => str_starts_with($e['accountLabel'], '687'))->count(), 'aucun 687 à la clôture d\'un micro');

	}

	/**
	 * Au-delà du dernier exercice, le plan fabrique ses périodes, et chacune prend le régime de l'exercice existant le
	 * plus récent : le micro de 2027 vaut pour 2028 à 2031. Avant le premier, elle prend celui du premier.
	 */
	public function testFabricatedPeriodsFollowNearestYear(): void {

		$this->useFinancialYears([2027 => \financialYear\FinancialYear::MICRO_BA], from: 2026, to: 2027);

		$byYear = $this->excessByYear($this->eAsset());

		$this->assertEquals(450.0, $byYear[2026][2], '2026 au réel');
		$this->assertEquals(0.0, $byYear[2027][2], '2027 au micro');
		$this->assertEquals(0.0, $byYear[2029][2], '2029 fabriqué, au micro de 2027');
		$this->assertEquals(450.0, $this->excessTotal($byYear), 'rien après le micro');

		$this->useFinancialYears([2026 => \financialYear\FinancialYear::MICRO_BA], closedUntil: 2024, from: 2026, to: 2027);

		$byYear = $this->excessByYear($this->eAsset(['acquisitionDate' => '2025-04-01', 'startDate' => '2025-04-01']));

		$this->assertEquals(0.0, $byYear[2025][2], '2025 fabriqué, au micro du premier exercice');
		$this->assertEquals(600.0, $byYear[2028][2], '2028 fabriqué, au réel de 2027');
		$this->assertEquals(1950.0, $this->excessTotal($byYear), '600 × 3 et 150 en 2030');

	}

	/**
	 * Cas 3, une fiche reprise d'un ancien outil sans dérogatoire : mise en service le 01/01/2024, reprise au
	 * 01/01/2026 avec 3 600 € de cumul (2 × 1 800). Le plan fiscal repart du linéaire, 12 000 × 24 / 60 = 4 800,
	 * et dote 2 400 par an : 600 × 3 = 1 800 de dérogatoire. Sans la borne, la période de solde rattraperait
	 * en 2028 les 1 200 perdus (article 39 B du CGI, BOI-BIC-AMT-10-50-40 § 190).
	 */
	public function testResumedWithoutCatchUp(): void {

		$this->useFinancialYears([]);

		$byYear = $this->excessByYear($this->eAsset([
			'acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01',
			'resumeDate' => '2026-01-01', 'economicAmortization' => 3600.0,
		]));

		$this->assertEquals([1800.0, 2400.0, 600.0], $byYear[2026], '2026');
		$this->assertEquals([1800.0, 2400.0, 600.0], $byYear[2028], '2028, sans rattrapage');
		$this->assertEquals(1800.0, $this->excessTotal($byYear), 'dérogatoire des seules années reprises');

	}

	/**
	 * Cas 5, 2026 au réel clos, doté sans dérogatoire : la part de 2026 est perdue. Les années suivantes portent
	 * leur écart, sans rattrapage : 600 × 4 et 150, soit 2 550.
	 */
	public function testClosedYearKeepsRecordedExcess(): void {

		$this->useFinancialYears([], closedUntil: 2026);

		$byYear = $this->excessByYear($this->eAsset([
			'cAmortization' => new \Collection([
				new Amortization(['type' => Amortization::ECONOMIC, 'amount' => 1350.0, 'date' => '2026-12-31', 'financialYear' => $this->financialYear(2026)]),
			]),
		]));

		$this->assertEquals([1350.0, 1800.0, 0.0], $byYear[2026], 'la dotation enregistrée fait foi, sans dérogatoire');
		$this->assertEquals([1800.0, 2400.0, 600.0], $byYear[2027], '2027');
		$this->assertEquals([450.0, 600.0, 150.0], $byYear[2031], '2031');
		$this->assertEquals(2550.0, $this->excessTotal($byYear), 'sans rattrapage');

	}

	/**
	 * Une dépréciation s'enregistre avec sa révision : c'est elle que lit isResidualOnlyDivergence(), quand
	 * hasFiscalDivergence() compte les dépréciations. Les deux sources disent la même chose.
	 */
	public function testDepreciationCreatesItsRevision(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice 2026 ouvert sur la structure de référence') === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, ['residualValue' => 1000.0]);

		$this->assertEquals(TRUE, AssetLib::getById($eAsset['id'])['isExcess'], 'la résiduelle ouvre le dérogatoire à la création');

		DepreciationLib::create(new Depreciation([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'amount' => 500.0,
			'way' => Depreciation::DOTATION,
			'type' => Depreciation::NORMAL,
			'reason' => 'Sinistre',
		]));

		$eAssetRead = AssetLib::getById($eAsset['id']);

		$this->assertEquals(1, $eAssetRead['cRevision']->find(fn($e) => $e['type'] === Revision::DEPRECIATION)->count(), 'la dépréciation a sa révision');
		$this->assertEquals(FALSE, $eAssetRead->isResidualOnlyDivergence(), 'la résiduelle n\'est plus la seule divergence');

	}

	/**
	 * Le cas 1 sur les quatre régimes : en engagement, assujettie ou non, la clôture 2027 passe 600 € au 68725 ;
	 * au livre des recettes, la clôture n'écrit rien.
	 */
	public function testEachRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->useFinancialYears([], $accountingMode);

			// Sans ConfigurationLib : la TVA se pose ici pour la matrice des régimes, pas comme un choix de la structure
			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			$cAsset = new \Collection([$this->eAsset()]);
			AmortizationLib::simulate($this->financialYear(2027), $cAsset);

			$cOperation = $cAsset->first()['operations'] ?? new \Collection();
			$excess = round($cOperation->find(fn($e) => str_starts_with($e['accountLabel'], '687'))->sum('amount'), 2);

			$expected = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING) ? 600.0 : 0.0;

			$this->assertEquals($expected, $excess, $accountingMode.($hasVat ? ', assujettie' : ', non assujettie'));

		});

	}

}
?>
