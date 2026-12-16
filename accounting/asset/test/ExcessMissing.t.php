<?php
namespace asset;

/**
 * Le dérogatoire qu'une clôture au réel ferait perdre à une fiche à valeur résiduelle restée hors du dérogatoire
 * (`AmortizationLib::getExcessMissing()`). Au réel, la base fiscale est le prix de revient entier
 * (BOI-BIC-AMT-10-30-20 § 20 ; article 72 du CGI ; BOI-BA-BASE-20-30-10-10 § 110), et ce qui manque sous le
 * linéaire fiscal à la clôture est perdu, sans rattrapage (article 39 B du CGI ; BOI-BIC-AMT-10-50-40 § 190).
 *
 * La fiche de référence vaut 12 000 €, résiduelle 3 000 €, linéaire sur 60 mois des deux côtés, mise en service le
 * 01/04/2026, exercices civils. Le linéaire fiscal d'une année pleine vaut 12 000 / 5 = 2 400 €, le comptable
 * 9 000 / 5 = 1 800 € : 600 € manquent sous le minimum en 2027.
 *
 * Les exercices sont posés en mémoire, comme dans ResidualExcess : le régime de chacun est ce que le test éprouve.
 *
 * Lancement : dev/test package=asset file=ExcessMissing
 */
class ExcessMissingTest extends AssetFixtureTest {

	private const FINANCIAL_YEAR_ID = 990000;

	/**
	 * Les exercices civils 2024 à 2031, clos jusqu'à `$closedUntil`, au régime `$taxSystems[année]` (réel simplifié sinon).
	 */
	private function useFinancialYears(array $taxSystems = [], string $accountingMode = \financialYear\FinancialYear::ACCOUNTING, int $closedUntil = 2026): void {

		$cFinancialYear = new \Collection();

		for($year = 2031; $year >= 2024; $year--) {

			$isClosed = ($year <= $closedUntil);

			$cFinancialYear[self::FINANCIAL_YEAR_ID + $year] = new \financialYear\FinancialYear([
				'id' => self::FINANCIAL_YEAR_ID + $year,
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'status' => $isClosed ? \financialYear\FinancialYear::CLOSE : \financialYear\FinancialYear::OPEN,
				'closeDate' => $isClosed ? ($year + 1).'-03-31' : NULL,
				'taxSystem' => $taxSystems[$year] ?? \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		}

		new \ReflectionProperty(\financialYear\FinancialYearLib::class, 'cAllByStructure')->setValue(NULL, [$this->eStructure['id'] => $cFinancialYear]);

	}

	private function financialYear(int $year): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getAll()[self::FINANCIAL_YEAR_ID + $year];

	}

	/**
	 * Une fiche créée avant que la résiduelle ouvre le dérogatoire : isExcess faux, ce que `AssetLib::create()` ne
	 * poserait plus. Elle est écrite en base, `acceptUpdateAll()` y cherchant ses dotations et ses dépréciations.
	 */
	private function eAsset(array $values = []): Asset {

		$eAsset = new Asset($values + [
			'accountLabel' => '21540000', 'accountNumber' => '215',
			'description' => 'Pulvérisateur',
			'value' => 12000.0, 'residualValue' => 3000.0, 'isGrant' => FALSE,
			'economicMode' => Asset::LINEAR, 'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR, 'fiscalDuration' => 60,
			'acquisitionDate' => '2026-04-01', 'startDate' => '2026-04-01',
			'resumeDate' => NULL, 'endedDate' => NULL,
			'economicAmortization' => 0.0, 'excessAmortization' => 0.0, 'excessRecovery' => 0.0,
			'status' => Asset::ONGOING,
			'isExcess' => FALSE,
			'createdBy' => self::getUserByStructure($this->eStructure),
		]);

		// Sans build() ni AssetLib::create() : ils poseraient isExcess, et c'est la fiche d'avant que le test éprouve.
		Asset::model()->insert($eAsset);

		// computeTable() lit les dotations posées sur la fiche : celles que le cas choisit, aucune sinon.
		$eAsset->merge($values + [
			'cAmortization' => new \Collection(),
			'cRevision' => new \Collection(),
			'cDepreciation' => new \Collection(),
		]);

		return $eAsset;

	}

	/** Le dérogatoire manquant de la fiche, ou rien si elle n'est pas retenue. */
	private function missing(int $year, Asset $eAsset): array {

		$cAssetMissing = AmortizationLib::getExcessMissing($this->financialYear($year), new \Collection([$eAsset['id'] => $eAsset]));

		return array_values($cAssetMissing->makeArray(fn($eAsset) => $eAsset['excessMissing']));

	}

	/**
	 * 2027, année pleine : 2 400 € de linéaire fiscal, 1 800 € comptables, 600 € perdus si la fiche reste hors du
	 * dérogatoire. Sans dotation enregistrée, sa modification peut encore le poser. La fiche de l'appelant garde son
	 * isExcess.
	 */
	public function testResidualLosesTheYear(): void {

		$this->useFinancialYears();

		$eAsset = $this->eAsset();
		$cAssetMissing = AmortizationLib::getExcessMissing($this->financialYear(2027), new \Collection([$eAsset['id'] => $eAsset]));

		$this->assertEquals([$eAsset['id']], $cAssetMissing->getIds(), 'la fiche est retenue');
		$this->assertEquals(600.0, $cAssetMissing[$eAsset['id']]['excessMissing'], '2 400 − 1 800');
		$this->assertEquals(TRUE, $cAssetMissing[$eAsset['id']]['isUpdatable'], 'sans dotation enregistrée, la fiche se modifie');
		$this->assertEquals(FALSE, $eAsset['isExcess'], 'la fiche lue reste hors du dérogatoire');

	}

	/**
	 * La première année, mise en service le 01/04/2026 : neuf mois, 1 800 € de linéaire fiscal contre 1 350 € comptables,
	 * 450 € perdus.
	 */
	public function testFirstYear(): void {

		$this->useFinancialYears(closedUntil: 2025);

		$this->assertEquals([450.0], $this->missing(2026, $this->eAsset()), '1 800 − 1 350');

	}

	/**
	 * 2026 clos et doté sans dérogatoire : sa part de 450 € (9 mois à 50 €) est déjà perdue et ne s'ajoute pas à
	 * 2027, qui vaut toujours 600 € (BOI-BIC-AMT-10-50-40 § 190).
	 */
	public function testClosedYearIsNotCaughtUp(): void {

		$this->useFinancialYears();

		$eAsset = $this->eAsset([
			'cAmortization' => new \Collection([
				new Amortization(['type' => Amortization::ECONOMIC, 'amount' => 1350.0, 'date' => '2026-12-31', 'financialYear' => $this->financialYear(2026)]),
			]),
		]);

		$this->assertEquals([600.0], $this->missing(2027, $eAsset), 'sans rattrapage de 2026');

	}

	/**
	 * Une dotation enregistrée fige la fiche (`Asset::acceptUpdateAll()`) : elle reste listée, sans geste.
	 */
	public function testRecordedAmortizationFreezesTheAsset(): void {

		$this->useFinancialYears();

		$eAsset = $this->eAsset();

		// Sans AmortizationLib::amortize() : la dotation de 2026 est posée seule, sans l'écriture qui la porte au journal.
		$eAmortization = new Amortization([
			'asset' => $eAsset,
			'amount' => 1350.0,
			'type' => Amortization::ECONOMIC,
			'date' => '2026-12-31',
			'financialYear' => $this->financialYear(2026),
		]);

		Amortization::model()->insert($eAmortization);

		$cAssetMissing = AmortizationLib::getExcessMissing($this->financialYear(2027), new \Collection([$eAsset['id'] => $eAsset]));

		$this->assertEquals(600.0, $cAssetMissing[$eAsset['id']]['excessMissing'] ?? NULL, 'listée');
		$this->assertEquals(FALSE, $cAssetMissing[$eAsset['id']]['isUpdatable'] ?? NULL, 'mais figée');

	}

	/**
	 * Une fiche reprise : 39 B se juge en cumul (BOI-BIC-AMT-10-50-30 § 90). Mise en service le 01/01/2023, reprise
	 * au 01/01/2026 avec 8 000 € déjà amortis en comptabilité. Fin 2026, le linéaire fiscal cumulé vaut
	 * 12 000 × 4 / 5 = 9 600 €, le comptable 9 000 € (8 000 + le reste de la base, 1 000) : 600 € manquent, et non les
	 * 1 400 € d'écart entre les annuités de l'année.
	 */
	public function testResumedLosesOnlyTheCumulativeShortfall(): void {

		$this->useFinancialYears(closedUntil: 2025);

		$eAsset = $this->eAsset(['acquisitionDate' => '2023-01-01', 'startDate' => '2023-01-01', 'resumeDate' => '2026-01-01', 'economicAmortization' => 8000.0]);

		$this->assertEquals([600.0], $this->missing(2026, $eAsset), '9 600 − 9 000');

	}

	/**
	 * Une fiche reprise au-dessus du linéaire : mise en service le 01/01/2024, 7 000 € déjà amortis en comptabilité à
	 * la reprise du 01/01/2026, contre 4 800 € de linéaire fiscal. Fin 2026, le comptable cumule 8 800 € (7 000 et
	 * 1 800 dans l'année), le linéaire 12 000 × 3 / 5 = 7 200 € : le minimum est tenu et rien n'est perdu, alors que
	 * l'écart des annuités de l'année vaut 600 €.
	 */
	public function testResumedAboveTheLinearLosesNothing(): void {

		$this->useFinancialYears(closedUntil: 2025);

		$eAsset = $this->eAsset(['acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01', 'resumeDate' => '2026-01-01', 'economicAmortization' => 7000.0]);

		$this->assertEquals([], $this->missing(2026, $eAsset), 'cumul comptable au-dessus du linéaire');

	}

	/**
	 * 39 B compare le linéaire cumulé aux amortissements effectivement pratiqués, dérogatoire compris. La fiche de
	 * testResumedLosesOnlyTheCumulativeShortfall, reprise avec 1 000 € de dérogatoire constaté et 400 € déjà repris,
	 * a pratiqué 600 € de plus que son cumul comptable : la perte annoncée sans ce solde serait fausse, la fiche n'est
	 * pas retenue. Un solde nul après reprise laisse la fiche dans le point.
	 */
	public function testResumedExcessBalanceIsNotRetained(): void {

		$this->useFinancialYears(closedUntil: 2025);

		$values = ['acquisitionDate' => '2023-01-01', 'startDate' => '2023-01-01', 'resumeDate' => '2026-01-01', 'economicAmortization' => 8000.0];

		$this->assertEquals([], $this->missing(2026, $this->eAsset($values + ['excessAmortization' => 1000.0, 'excessRecovery' => 400.0])), 'solde de dérogatoire repris');
		$this->assertEquals([600.0], $this->missing(2026, $this->eAsset($values + ['excessAmortization' => 400.0, 'excessRecovery' => 400.0])), 'dérogatoire entièrement repris');

	}

	/**
	 * Ce que l'article 39 B ne fait pas perdre, ou que ce point ne sait pas trancher, n'est pas retenu : un dégressif
	 * fiscal est régulièrement différé (BOI-BIC-AMT-10-50-40 § 250), une durée fiscale plus courte ou plus longue dépend de
	 * la durée normale d'utilisation, un dégressif des deux côtés peut rester au-dessus du linéaire. Ni une fiche déjà en
	 * dérogatoire, ni une subvention, ni un bien sorti, ni une fiche sans résiduelle, ni un exercice où la fiche n'est
	 * pas encore en service.
	 */
	public function testOnlyTheLinearResidualIsRetained(): void {

		$this->useFinancialYears();

		$cases = [
			'dégressif fiscal' => ['fiscalMode' => Asset::DEGRESSIVE],
			'durée fiscale plus courte' => ['fiscalDuration' => 36],
			'durée fiscale plus longue' => ['fiscalDuration' => 72],
			'dégressif des deux côtés' => ['economicMode' => Asset::DEGRESSIVE, 'fiscalMode' => Asset::DEGRESSIVE],
			'déjà en dérogatoire' => ['isExcess' => TRUE],
			'subvention' => ['isGrant' => TRUE],
			'sans plan fiscal' => ['fiscalMode' => Asset::WITHOUT, 'fiscalDuration' => NULL],
			'vendue' => ['status' => Asset::SOLD],
			'sans résiduelle' => ['residualValue' => 0.0],
		];

		foreach($cases as $label => $values) {
			$this->assertEquals([], $this->missing(2027, $this->eAsset($values)), $label);
		}

		$this->assertEquals([], $this->missing(2025, $this->eAsset()), 'avant la mise en service');

	}

	/**
	 * Au micro, l'abattement est réputé tenir compte du linéaire (article 64 bis du CGI) : aucune déduction n'est en
	 * jeu, rien ne se perd. Le réel normal se traite comme le simplifié.
	 */
	public function testMicroLosesNothing(): void {

		$this->useFinancialYears([2027 => \financialYear\FinancialYear::MICRO_BA]);
		$this->assertEquals([], $this->missing(2027, $this->eAsset()), 'micro-BA');

		$this->useFinancialYears([2027 => \financialYear\FinancialYear::BA_REEL_NORMAL]);
		$this->assertEquals([600.0], $this->missing(2027, $this->eAsset()), 'réel normal');

	}

	/**
	 * Les quatre régimes : à l'engagement, assujettie ou non, 600 € ; au livre des recettes, rien, la clôture n'y
	 * écrit aucune dotation.
	 */
	public function testEachRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->useFinancialYears(accountingMode: $accountingMode);

			// Sans ConfigurationLib : la TVA se pose ici pour la matrice des régimes, pas comme un choix de la structure
			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			$expected = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING) ? [600.0] : [];

			$this->assertEquals($expected, $this->missing(2027, $this->eAsset()), $accountingMode.($hasVat ? ', assujettie' : ', non assujettie'));

		});

	}

}
?>
