<?php
namespace asset;

/**
 * Aucune dotation au 145 sur un exercice au micro-BA, quelle que soit la cause de l'écart entre les deux plans. Le
 * dérogatoire est une provision réglementée (PCG, art. 214-8), qui porte l'écart entre l'amortissement déduit au
 * fiscal et le comptable. Au micro-BA, l'abattement est réputé couvrir l'amortissement linéaire (article 64 bis du
 * CGI ; BOI-BA-BASE-15-20 § 50) : aucun amortissement ne s'y déduit, donc aucun écart ne s'y constate.
 *
 * Quatre causes d'écart, sur un bien de 12 000 € mis en service le 01/01/2026 : un dégressif fiscal face à un linéaire
 * comptable, une durée fiscale plus courte, une valeur résiduelle, une durée fiscale plus longue en dégressif des deux
 * côtés. Chacune dote le 145 au réel, ce qui prouve que l'écart existe, et aucune ne le dote au micro.
 *
 * Le 145 doté au réel avant le passage au micro se reprend selon le plan pendant le micro, dans la limite du stock.
 * L'écart né de la seule résiduelle ou d'une durée fiscale plus longue fait exception : son stock reste en l'état
 * jusqu'à la sortie du bien, qui le solde (`Asset::isExcessRecoveryIn()`, `AmortizationLib::recoverExcess()`). Aucun
 * texte ne règle le sort de ce stock pendant le micro (cadre de droit arrêté le 2026-12-05) : le test fige le
 * traitement que le code retient, pas une règle de droit tranchée.
 *
 * Les exercices sont posés en mémoire, à la place de ceux que `FinancialYearLib::getAll()` aurait lus : le régime de
 * chacun est ce que le test éprouve, et aucun exercice ne s'écrit en base.
 *
 * Lancement : dev/test package=asset file=MicroExcess
 */
class MicroExcessTest extends AssetFixtureTest {

	private const FINANCIAL_YEAR_ID = 990000;

	/** Les exercices civils 2026 à 2031, au réel sauf ceux de `$micro`, ouverts. */
	private function useFinancialYears(array $micro, string $accountingMode = \financialYear\FinancialYear::ACCOUNTING): void {

		$cFinancialYear = new \Collection();

		for($year = 2031; $year >= 2026; $year--) {

			$cFinancialYear[self::FINANCIAL_YEAR_ID + $year] = new \financialYear\FinancialYear([
				'id' => self::FINANCIAL_YEAR_ID + $year,
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'status' => \financialYear\FinancialYear::OPEN,
				'closeDate' => NULL,
				'taxSystem' => in_array($year, $micro, TRUE) ? \financialYear\FinancialYear::MICRO_BA : \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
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

	/** Les quatre causes d'écart, chacune par les valeurs qui la distinguent de la fiche de base. */
	private function getProfiles(): array {

		return [
			'dégressif fiscal' => ['fiscalMode' => Asset::DEGRESSIVE],
			'durée fiscale plus courte' => ['fiscalDuration' => 36],
			'valeur résiduelle' => ['residualValue' => 3000.0],
			'durée fiscale plus longue, dégressifs' => ['economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 48, 'fiscalMode' => Asset::DEGRESSIVE],
		];

	}

	private function eAsset(array $values = []): Asset {

		$eAsset = new Asset($values + [
			'id' => NULL,
			'accountLabel' => '21540000', 'accountNumber' => '215',
			'description' => 'Pulvérisateur',
			'value' => 12000.0, 'residualValue' => 0.0, 'isGrant' => FALSE,
			'economicMode' => Asset::LINEAR, 'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR, 'fiscalDuration' => 60,
			'acquisitionDate' => '2026-01-01', 'startDate' => '2026-01-01',
			'resumeDate' => NULL, 'endedDate' => NULL,
			'economicAmortization' => 0.0, 'excessAmortization' => 0.0, 'excessRecovery' => 0.0, 'reintegratedAmortization' => 0.0,
			'status' => Asset::ONGOING,
			'cAmortization' => new \Collection(), 'cRevision' => new \Collection(), 'cDepreciation' => new \Collection(),
		]);

		$eAsset['isExcess'] = AssetLib::hasFiscalDivergence($eAsset);

		return $eAsset;

	}

	/** Par année du plan, la dotation et la reprise du 145. */
	private function excessByYear(Asset $eAsset): array {

		$byYear = [];

		foreach(AmortizationLib::computeTable($eAsset) as $period) {
			$byYear[(int)mb_substr($period['financialYear']['startDate'], 0, 4)] = [
				round($period['excessDotation'], 2),
				round($period['excessRecovery'], 2),
			];
		}

		return $byYear;

	}

	/** Ce que la clôture de l'exercice écrit au 145 et aux comptes du dérogatoire (687, 787), par compte et par sens. */
	private function closingExcessEntries(Asset $eAsset, int $year): array {

		$cOperation = AmortizationLib::amortize($this->financialYear($year), $eAsset, endDate: NULL, eJournalCode: \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN), simulate: TRUE);

		$entries = [];

		foreach($cOperation as $eOperation) {

			if(\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], ['145', '687', '787'])) {
				$entries[] = mb_substr($eOperation['accountLabel'], 0, 3).' '.$eOperation['type'];
			}

		}

		return $entries;

	}

	/** Chaque cause dote le 145 au réel : l'écart que le micro ne constate pas existe bien. */
	public function testEachProfileDotesAtReal(): void {

		$this->useFinancialYears([]);

		foreach($this->getProfiles() as $profile => $values) {

			$eAsset = $this->eAsset($values);

			$this->assertEquals(TRUE, $eAsset['isExcess'], $profile.' : la fiche est en dérogatoire');
			$this->assertTrue(array_sum(array_column($this->excessByYear($eAsset), 0)) > 0, $profile.' : le plan dote le 145 au réel');

		}

	}

	/** Tout au micro : aucune période ne dote ni ne reprend, et aucune clôture n'écrit au 145. */
	public function testNoExcessOnMicro(): void {

		$this->useFinancialYears([2026, 2027, 2028, 2029, 2030, 2031]);

		foreach($this->getProfiles() as $profile => $values) {

			$eAsset = $this->eAsset($values);

			foreach($this->excessByYear($eAsset) as $year => $excess) {
				$this->assertEquals([0.0, 0.0], $excess, $profile.', '.$year.' : ni dotation ni reprise au micro');
			}

			$this->assertEquals(FALSE, $eAsset->isExcessIn($this->financialYear(2026)), $profile.' : l\'exercice au micro ne constate pas le dérogatoire');
			$this->assertEquals([], $this->closingExcessEntries($eAsset, 2026), $profile.' : la clôture 2026 n\'écrit rien au 145');

		}

	}

	/**
	 * 2026 au réel, 2027 à 2031 au micro. 2026 dote le 145 ; le micro ne dote plus rien, même quand le fiscal dépasse
	 * encore l'économique (2027 du dégressif, 2730 contre 2400 ; 2027 et 2028 de la durée courte), et la reprise suit le
	 * plan, bornée par le stock doté : le dégressif reprend 625,50 et 752,25, puis 422,25 en 2030, le reste des 1 800,
	 * et la durée courte reprend ses 1 600 en 2029. La résiduelle seule et le fiscal plus lent ne reprennent rien.
	 */
	public function testRecoveryContinuesOnMicro(): void {

		$this->useFinancialYears([2027, 2028, 2029, 2030, 2031]);

		$expected = [
			'dégressif fiscal' => [2026 => [1800.0, 0.0], 2027 => [0.0, 0.0], 2028 => [0.0, 625.5], 2029 => [0.0, 752.25], 2030 => [0.0, 422.25]],
			'durée fiscale plus courte' => [2026 => [1600.0, 0.0], 2027 => [0.0, 0.0], 2028 => [0.0, 0.0], 2029 => [0.0, 1600.0], 2030 => [0.0, 0.0]],
			'valeur résiduelle' => [2026 => [600.0, 0.0], 2027 => [0.0, 0.0], 2028 => [0.0, 0.0], 2029 => [0.0, 0.0], 2030 => [0.0, 0.0]],
			'durée fiscale plus longue, dégressifs' => [2026 => [450.0, 0.0], 2027 => [0.0, 0.0], 2028 => [0.0, 0.0], 2029 => [0.0, 0.0], 2030 => [0.0, 0.0]],
		];

		foreach($this->getProfiles() as $profile => $values) {
			$this->assertEquals($expected[$profile], $this->excessByYear($this->eAsset($values)), $profile.' : dotation et reprise du 145 par année');
		}

		$eAsset = $this->eAsset(['fiscalMode' => Asset::DEGRESSIVE]);

		$this->assertEquals(['145 credit', '687 debit'], $this->sorted($this->closingExcessEntries($eAsset, 2026)), 'la clôture 2026 dote le dérogatoire');
		$this->assertEquals([], $this->closingExcessEntries($eAsset, 2027), 'la clôture 2027 au micro ne dote rien');
		$this->assertEquals(['145 debit', '787 credit'], $this->sorted($this->closingExcessEntries($eAsset, 2028)), 'la clôture 2028 au micro reprend le 145');

	}

	/**
	 * Sortie au 30/06/2027, au micro, du bien amorti sur 36 mois au fiscal et doté au réel en 2026. Sur le semestre, le
	 * fiscal (2 000) dépasse encore l'économique (1 200) : la période de sortie ne dote pas pour autant le 145, et la
	 * sortie n'écrit ni au 145 ni au 687.
	 */
	public function testDisposalPeriodOnMicroDotesNothing(): void {

		$this->useFinancialYears([2027, 2028, 2029, 2030, 2031]);

		$eAsset = $this->eAsset(['fiscalDuration' => 36, 'endedDate' => '2027-06-30']);
		// Le compte de la fiche, que la sortie lit pour son journal, comme `Asset::getSelection()` le délègue
		$eAsset['account?'] = \account\Account::delegate($eAsset, 'accountNumber');

		$this->assertEquals([0.0, 0.0], $this->excessByYear($eAsset)[2027], 'la période de sortie au micro ne dote ni ne reprend');

		$cOperation = AmortizationLib::amortize($this->financialYear(2027), $eAsset, endDate: '2027-06-30', eJournalCode: \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD), simulate: TRUE);

		$entries = [];

		foreach($cOperation as $eOperation) {
			$entries[] = mb_substr($eOperation['accountLabel'], 0, 3).' '.$eOperation['type'];
		}

		$this->assertEquals([], array_values(array_filter($entries, fn($entry) => in_array(mb_substr($entry, 0, 3), ['145', '687'], TRUE))), 'la sortie au micro n\'écrit ni au 145 ni au 687 : '.implode(', ', $entries));

	}

	/**
	 * L'exercice au micro qui porte la reprise d'une part conservée ne prend aucune part de dérogatoire doté ni
	 * d'excédent réintégré (`AmortizationLib::getResumedShare()`).
	 *
	 * Le dégressif doté au réel en 2026, repris au 01/07/2027 : jusqu'à la reprise, le plan fiscal dépasse l'économique
	 * de 16,50 en 2027, que le micro ne dote pas. Les 180 du 145 repris reviennent tous à 2026, aucun à 2027.
	 *
	 * La durée fiscale de 36 mois dotée au réel en 2026 (1 600), reprise au 31/12/2029 : en 2029, le fiscal est fini et
	 * l'économique de l'année dépasse le stock. Au micro, ce surplus ne se réintègre pas : les 80 réintégrés de la
	 * fiche suivent la part de l'économique, 20 par année du plan, et 2029 n'en prend pas davantage.
	 */
	public function testResumedShareOnMicro(): void {

		$this->useFinancialYears([2027, 2028, 2029, 2030, 2031]);

		$eAsset = $this->eAsset(['fiscalMode' => Asset::DEGRESSIVE, 'resumeDate' => '2027-07-01', 'excessAmortization' => 180.0]);

		$this->assertEquals([180.0, 0.0], [AmortizationLib::getAmortizedOn($eAsset, ['2026-01-01'])['excess'], AmortizationLib::getAmortizedOn($eAsset, ['2027-01-01'])['excess']], 'dégressif : les 180 du 145 repris reviennent à 2026, rien à 2027');

		$eAsset = $this->eAsset(['fiscalDuration' => 36, 'resumeDate' => '2029-12-31', 'reintegratedAmortization' => 80.0]);

		// Au temps : quatre années de plan, 20 chacune
		$this->assertEquals([20.0, 20.0], [AmortizationLib::getAmortizedOn($eAsset, ['2026-01-01'])['reintegrated'], AmortizationLib::getAmortizedOn($eAsset, ['2029-01-01'])['reintegrated']], 'durée courte : le réintégré suit l\'économique, 2029 n\'en prend pas plus');

	}

	/**
	 * La sortie d'un bien pendant le micro solde le 145 qu'il porte, comme au réel : 1 800 € repris à l'entrée dans le
	 * logiciel, débités au 145 et crédités au 78725.
	 */
	public function testDisposalOnMicroClearsStock(): void {

		$this->useFinancialYears([2027, 2028, 2029, 2030, 2031]);

		$eAsset = $this->eAsset(['fiscalMode' => Asset::DEGRESSIVE, 'excessAmortization' => 1800.0]);

		$cOperation = AmortizationLib::recoverExcess($this->financialYear(2028), $eAsset, '2028-06-30', simulate: TRUE);

		$entries = [];

		foreach($cOperation as $eOperation) {
			$entries[] = mb_substr($eOperation['accountLabel'], 0, 5).' '.$eOperation['type'].' '.number_format((float)$eOperation['amount'], 2, '.', '');
		}

		$this->assertEquals(['14500 debit 1800.00', '78725 credit 1800.00'], $this->sorted($entries), 'la sortie au micro solde le 145');

	}

	/**
	 * Les quatre régimes, 2026 au réel puis le micro. Aucune clôture au micro ne dote le 145. En engagement, celle de
	 * 2028 reprend le stock du dégressif (145 au débit, 787 au crédit), et seulement le sien ; au livre des recettes,
	 * la clôture n'écrit rien au 145.
	 */
	public function testEachRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->useFinancialYears([2027, 2028, 2029, 2030, 2031], $accountingMode);

			// Sans ConfigurationLib : la TVA se pose ici pour la matrice des régimes, pas comme un choix de la structure
			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			foreach($this->getProfiles() as $profile => $values) {

				$this->assertEquals([], $this->simulateExcess($values, 2027), $regime.', '.$profile.' : rien au 145 en 2027');
				$this->assertEquals(
					($isAccounting and $profile === 'dégressif fiscal') ? ['145 debit', '787 credit'] : [],
					$this->simulateExcess($values, 2028),
					$regime.', '.$profile.' : la reprise de 2028, sans dotation'
				);

			}

		});

	}

	/** Ce que la clôture simulée de l'exercice écrit au 145 et aux comptes du dérogatoire, par compte et par sens. */
	private function simulateExcess(array $values, int $year): array {

		$cAsset = new \Collection([$this->eAsset($values)]);
		AmortizationLib::simulate($this->financialYear($year), $cAsset);

		// Au livre des recettes, l'aperçu de clôture n'annonce rien : simulate() ne pose aucune opération sur la fiche.
		if($this->financialYear($year)->isCashReceipts()) {
			$this->assertFalse($cAsset->first()->offsetExists('operations'), $year.' : aucun aperçu au livre des recettes');
			return [];
		}

		$entries = [];

		foreach($cAsset->first()['operations'] as $eOperation) {
			if(\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], ['145', '687', '787'])) {
				$entries[] = mb_substr($eOperation['accountLabel'], 0, 3).' '.$eOperation['type'];
			}
		}

		return $this->sorted($entries);

	}

	private function sorted(array $entries): array {

		sort($entries);

		return $entries;

	}

}
?>
