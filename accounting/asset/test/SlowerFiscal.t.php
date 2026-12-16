<?php
namespace asset;

/**
 * La durée fiscale plus longue que la durée comptable, sans valeur résiduelle (`Asset::hasSlowerFiscalDivergence()`).
 * L'amortissement comptable ne se déduit que dans la limite de l'amortissement fiscal (article 39 du CGI, 1, 2°) :
 * l'excédent de chaque année se réintègre hors comptabilité, puis se déduit sur la durée restante ou à la sortie
 * (BOI-BIC-AMT-10-40-10 § 40), sans jamais dépasser ce qui a été passé en comptabilité (BOI-BIC-AMT-10-50-10 § 100).
 * Le 145 ne naît que d'une annuité fiscale plus forte que la dotation (article 39 B du CGI). Au micro-BA, l'abattement
 * est réputé couvrir le linéaire (BOI-BA-BASE-15-20 § 50) : rien ne s'y réintègre.
 *
 * Sur F5 : 2026 et 2027 ouverts, dotés par `AssetLib::amortizeAll()`, l'écriture de la clôture. Montants posés à la
 * main dans chaque cas.
 *
 * Lancement : dev/test package=asset file=SlowerFiscal
 */
class SlowerFiscalTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Le prédicat, sur des fiches en mémoire : il ne lit que les modes, les durées et la nature de subvention. */
	public function testPredicate(): void {

		$asset = fn(array $values): Asset => new Asset($values + [
			'isGrant' => FALSE,
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 36,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
		]);

		$this->assertEquals(
			[TRUE, TRUE, FALSE, FALSE, FALSE, FALSE, FALSE],
			[
				$asset([])->hasSlowerFiscalDivergence(),
				$asset(['economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 48, 'fiscalMode' => Asset::DEGRESSIVE])->hasSlowerFiscalDivergence(),
				$asset(['economicDuration' => 60])->hasSlowerFiscalDivergence(),
				$asset(['economicDuration' => 60, 'fiscalDuration' => 36])->hasSlowerFiscalDivergence(),
				$asset(['isGrant' => TRUE])->hasSlowerFiscalDivergence(),
				$asset(['fiscalMode' => Asset::WITHOUT, 'fiscalDuration' => NULL])->hasSlowerFiscalDivergence(),
				$asset(['economicMode' => Asset::WITHOUT, 'economicDuration' => NULL])->hasSlowerFiscalDivergence(),
			],
			'36/60 linéaire, 48/60 dégressif : suivis ; durées égales, fiscal plus court, subvention, sans fiscal, sans plan comptable : non'
		);

	}

	/**
	 * 1 000 sur 36 mois en comptabilité et 60 au fiscal, linéaires, mis en service le 01/01/2026. La comptabilité amortit
	 * 333,33 trois ans et laisse le centime restant à 2029, comme tout plan linéaire du produit
	 * (`ExcessRecoveryBoundTest::testOrdinaryExcessRecoveredInFull()`) ; le fiscal amortit 200 par an jusqu'en 2030.
	 * L'excédent réintégré vaut 133,33 trois ans, soit 399,99, puis se déduit par l'annuité fiscale au-delà de la dotation,
	 * 200 − 0,01 = 199,99 en 2029 et 200 en 2030 : la somme déduite égale la somme réintégrée. Les clôtures de 2026 et 2027 n'écrivent rien au 145 ni aux comptes du dérogatoire, sous les quatre
	 * régimes, et rien du tout au livre des recettes.
	 */
	public function testLinearPlanEachRegime(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');
		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear2026, $eFinancialYear2027) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			// La fiche se saisit en comptabilité complète : au livre des recettes, le mode économique est forcé à « Sans »
			$this->setRegime($eFinancialYear2026, \financialYear\FinancialYear::ACCOUNTING, TRUE);
			$this->setRegime($eFinancialYear2027, \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1000.0, 'economicDuration' => 36, 'fiscalDuration' => 60]);

			$this->assertTrue($eAsset['isExcess'], $regime.' : la fiche est suivie dès sa création');
			$this->assertFalse($eAsset->isExcessDotationPossible(), $regime.' : un plan fiscal linéaire plus long ne dote jamais le 145');

			$this->setRegime($eFinancialYear2026, $accountingMode, $hasVat);
			$this->setRegime($eFinancialYear2027, $accountingMode, $hasVat);

			AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
			AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

			$journal = $this->readJournal($eAsset);

			$this->assertEquals(
				// 333,33 + 333,33 au réel ; rien au livre des recettes
				[$isAccounting ? 666.66 : 0.0, 0.0, 0.0, 0.0, 0.0],
				[$journal['6811 debit'], $journal['145 credit'], $journal['145 debit'], $journal['excessCharge debit'], $journal['excessProduct credit']],
				$regime.' : aucune écriture au 145 ni aux comptes du dérogatoire'
			);

			$table = AmortizationLib::computeTable(AssetLib::getById($eAsset['id']));

			$this->assertEquals(
				[
					'2026-01-01' => [333.33, 200.0, 133.33, 0.0],
					'2027-01-01' => [333.33, 200.0, 133.33, 0.0],
					'2028-01-01' => [333.33, 200.0, 133.33, 0.0],
					'2029-01-01' => [0.01, 200.0, 0.0, 199.99],
					'2030-01-01' => [0.0, 200.0, 0.0, 200.0],
				],
				$this->describePlan($table, ['2026-01-01', '2027-01-01', '2028-01-01', '2029-01-01', '2030-01-01']),
				$regime.' : dotation, annuité fiscale, excédent réintégré et excédent déduit de chaque année'
			);

			$this->assertEquals(
				[0.0, 0.0, 399.99, 399.99],
				$this->sumExcess($table),
				$regime.' : ni dotation ni reprise au 145, 399,99 réintégrés et 399,99 déduits'
			);

		});

	}

	/**
	 * Ce que la liasse reçoit du cas de référence : 1 000 sur 36 mois en comptabilité et 60 au fiscal, linéaires, mis en
	 * service le 01/07/2024. La comptabilité dote 333,33 en 2025 et en 2026 contre 200 au fiscal : FN réintègre 133 chaque
	 * année, à l'euro. En 2027 elle finit son plan avec 166,67 contre 200 au fiscal : FR déduit 33, et FN ne reçoit rien.
	 * La liasse se lit en comptabilité d'engagement, au réel.
	 */
	public function testReferenceTaxReturn(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		foreach(['2025', '2026', '2027'] as $year) {
			$this->setRegime($this->findFinancialYearByYear($year), \financialYear\FinancialYear::ACCOUNTING, TRUE);
		}

		$eAsset = self::asset($this->findFinancialYearByYear('2025'), [
			'value' => 1000.0, 'economicDuration' => 36, 'fiscalDuration' => 60,
			'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
		]);

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
		AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

		$cases = [];
		foreach(['2025', '2026', '2027'] as $year) {
			$excess = $this->readExcessReintegration($eAsset, $year);
			$cases[$year] = [$excess['reintegrated'], $excess['deducted']];
		}

		$this->assertEquals(
			['2025' => [133, NULL], '2026' => [133, NULL], '2027' => [NULL, 33]],
			$cases,
			'FN réintègre l\'excédent de 2025 et de 2026, FR déduit en 2027 l\'annuité fiscale au-delà de la dotation'
		);

	}

	/**
	 * Le cas de référence vendu 600 le 30/06/2026, en comptabilité d'engagement au réel. La période de sortie dote 165,74
	 * contre 200 × 165,74 / 333,33 = 99,44 au fiscal, au même prorata : elle réintègre 66,30. Le stock réintégré,
	 * 66,67 + 133,33 + 66,30 = 266,30, n'a rien déduit avant la vente, et se déduit entier à la sortie
	 * (BOI-BIC-AMT-10-40-10 § 40) : le cadre E le retranche de la valeur nette fiscale, FR de 2026 le déduit, à 266, et
	 * FN de 2026 réintègre l'excédent de la période de sortie, à 66. Aucun 145 à reprendre : la sortie n'écrit rien au 145
	 * ni aux comptes du dérogatoire.
	 */
	public function testReferenceDisposal(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		foreach(['2025', '2026', '2027'] as $year) {
			$this->setRegime($this->findFinancialYearByYear($year), \financialYear\FinancialYear::ACCOUNTING, TRUE);
		}

		$eAsset = self::asset($this->findFinancialYearByYear('2025'), [
			'value' => 1000.0, 'economicDuration' => 36, 'fiscalDuration' => 60,
			'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
		]);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2026-06-30', 'amountSold' => 600.0], simulate: FALSE);

		$eAsset = AssetLib::getById($eAsset['id']);
		$table = AmortizationLib::computeTable($eAsset);

		$this->assertEquals(
			[[165.74, 99.44, 66.3], [0.0, 0.0, 266.3, 0.0]],
			[
				[round($this->findPeriod($table, '2026-01-01')['amortizationValue'], 2), round($this->findPeriod($table, '2026-01-01')['fiscalAmortizationValue'], 2), round($this->findPeriod($table, '2026-01-01')['reintegrated'], 2)],
				$this->sumExcess($table),
			],
			'la période de sortie réintègre 66,30 ; ni dotation ni reprise au 145, 266,30 réintégrés, rien déduit avant la vente'
		);

		$journal = $this->readJournal($eAsset);

		$this->assertEquals(
			[0.0, 0.0, 0.0, 0.0],
			[$journal['145 credit'], $journal['145 debit'], $journal['excessCharge debit'], $journal['excessProduct credit']],
			'la sortie n\'écrit rien au 145 ni aux comptes du dérogatoire'
		);

		$excess = $this->readExcessReintegration($eAsset, '2026');
		$disposal = \taxReturn\FixedAssetLib::getAssetDisposal($eAsset, $this->findFinancialYearByYear('2026'));

		$this->assertEquals(
			[66, 266, 266.3],
			[$excess['reintegrated'], $excess['deducted'], $disposal['reintegrated']],
			'FN réintègre l\'excédent de la période de sortie, FR déduit tout le stock que le cadre E retranche'
		);

	}

	/**
	 * Le mode ne change pas la règle (BOI-BIC-AMT-10-50-10 § 70 et § 80) : la déduction de chaque année est l'annuité
	 * fiscale. Sans valeur résiduelle, les deux plans amortissent la même base, donc les dotations au 145 égalent ses
	 * reprises, et la somme déduite la somme réintégrée.
	 *
	 * - Économique dégressif sur 36 mois, fiscal linéaire sur 60 : le cumul fiscal reste sous le cumul comptable, aucun
	 *   145, comme l'annonce `isExcessDotationPossible()`.
	 * - Deux plans dégressifs, 48 et 60 mois : la fiche est suivie et peut doter le 145.
	 */
	public function testDegressivePlans(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->setRegime($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, TRUE);

		$eAssetEconomic = self::asset($eFinancialYear, ['value' => 1000.0, 'economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 36, 'fiscalDuration' => 60]);

		$this->assertTrue($eAssetEconomic['isExcess'], 'dégressif 36 contre linéaire 60 : la fiche est suivie');
		$this->assertFalse($eAssetEconomic->isExcessDotationPossible(), 'dégressif 36 contre linéaire 60 : aucun 145 possible');

		[$dotation, $recovery, $reintegrated, $deducted] = $this->sumExcess(AmortizationLib::computeTable($eAssetEconomic));

		$this->assertEquals([0.0, 0.0], [$dotation, $recovery], 'dégressif 36 contre linéaire 60 : ni dotation ni reprise au 145');
		$this->assertTrue($reintegrated > 0.0, 'dégressif 36 contre linéaire 60 : un excédent se réintègre');
		$this->assertEquals($reintegrated, $deducted, 'dégressif 36 contre linéaire 60 : la somme déduite égale la somme réintégrée');

		$eAssetBoth = self::asset($eFinancialYear, ['value' => 1000.0, 'economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 48, 'fiscalMode' => Asset::DEGRESSIVE, 'fiscalDuration' => 60]);

		$this->assertTrue($eAssetBoth['isExcess'], 'deux dégressifs 48 et 60 : la fiche est suivie');
		$this->assertTrue($eAssetBoth->isExcessDotationPossible(), 'deux dégressifs 48 et 60 : le 145 est possible');

		[$dotation, $recovery, $reintegrated, $deducted] = $this->sumExcess(AmortizationLib::computeTable($eAssetBoth));

		$this->assertEquals($dotation, $recovery, 'deux dégressifs 48 et 60 : le 145 se solde');
		$this->assertEquals($reintegrated, $deducted, 'deux dégressifs 48 et 60 : la somme déduite égale la somme réintégrée');

	}

	/**
	 * Au micro-BA, aucun amortissement ne se déduit (BOI-BA-BASE-15-20 § 50) : la période de 2026 ne réintègre rien,
	 * celle de 2027 au réel réintègre 333,33 − 200 = 133,33. Le bien du cas linéaire.
	 */
	public function testMicroReintegratesNothing(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');
		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->setRegime($eFinancialYear2026, \financialYear\FinancialYear::ACCOUNTING, TRUE);
		$this->setRegime($eFinancialYear2027, \financialYear\FinancialYear::ACCOUNTING, TRUE);

		$eAsset = self::asset($eFinancialYear2026, ['value' => 1000.0, 'economicDuration' => 36, 'fiscalDuration' => 60]);

		// Sans build() : l'écran de l'exercice refuse de changer le régime d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear2026, ['taxSystem' => \financialYear\FinancialYear::MICRO_BA]);
		\financialYear\FinancialYear::model()->update($eFinancialYear2027, ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$table = AmortizationLib::computeTable(AssetLib::getById($eAsset['id']));

		$this->assertEquals(
			[0.0, 133.33],
			[$this->findPeriod($table, '2026-01-01')['reintegrated'], $this->findPeriod($table, '2027-01-01')['reintegrated']],
			'2026 au micro ne réintègre rien, 2027 au réel réintègre son excédent'
		);

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));

		$journal = $this->readJournal($eAsset);

		$this->assertEquals([0.0, 0.0], [$journal['145 credit'], $journal['excessCharge debit']], 'la clôture au micro n\'écrit rien au 145');

	}

	/**
	 * Passé du micro-BA au réel, le plan garde ses annuités d'origine (articles 38 sexdecies L et M de l'annexe III au
	 * CGI, quand la durée restante retenue est le reste du plan). Le bien du cas linéaire, mis en service le 01/07/2024 :
	 * 30 mois écoulés au 01/01/2027, il entre au bilan fiscal pour 1 000 × 30 / 60 = 500 et s'amortit 200 par an sur les
	 * 30 mois restants, 200 en 2027, 200 en 2028 et 100 en 2029. La comptabilité a doté 166,67 en 2024 puis 333,33
	 * deux ans, et finit son plan en 2027 avec 166,67, sa valeur nette au passage. L'annuité fiscale au-delà de la
	 * dotation se déduit hors comptabilité, 200 − 166,67 = 33,33 en 2027, puis 200 et 100, soit 500 admis au réel avec
	 * la dotation de 2027 ; le cumul admis, 500 réputés au micro puis 500, ne dépasse jamais le cumul comptabilisé
	 * (BOI-BIC-AMT-10-50-10 § 100). Au micro, rien ne se réintègre ni ne se déduit.
	 */
	public function testLinearPassageOnFirstJanuary2027(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');
		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear2025, $eFinancialYear2026, $eFinancialYear2027) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear2026, \financialYear\FinancialYear::ACCOUNTING, TRUE);
			$this->setRegime($eFinancialYear2027, \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = self::asset($eFinancialYear2026, [
				'value' => 1000.0, 'economicDuration' => 36, 'fiscalDuration' => 60,
				'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
			]);

			$this->setRegime($eFinancialYear2026, $accountingMode, $hasVat);
			$this->setRegime($eFinancialYear2027, $accountingMode, $hasVat);
			$this->setTaxSystems([$eFinancialYear2025, $eFinancialYear2026], $eFinancialYear2027);

			$eAsset = AssetLib::getById($eAsset['id']);
			$table = AmortizationLib::computeTable($eAsset);

			$this->assertEquals(
				[
					'2024-01-01' => [166.67, 100.0, 0.0, 0.0],
					'2025-01-01' => [333.33, 200.0, 0.0, 0.0],
					'2026-01-01' => [333.33, 200.0, 0.0, 0.0],
					'2027-01-01' => [166.67, 200.0, 0.0, 33.33],
					'2028-01-01' => [0.0, 200.0, 0.0, 200.0],
					'2029-01-01' => [0.0, 100.0, 0.0, 100.0],
				],
				$this->describePlan($table, ['2024-01-01', '2025-01-01', '2026-01-01', '2027-01-01', '2028-01-01', '2029-01-01']),
				$regime.' : rien au micro, puis l\'annuité fiscale au-delà de la dotation déduite au réel'
			);

			$this->assertEquals(
				['date' => '2027-01-01', 'netValue' => 166.67, 'entryValue' => 500.0, 'isDegressive' => FALSE],
				AssetLib::getRealPassage($eAsset, \financialYear\FinancialYearLib::getAll(), $table),
				$regime.' : la valeur nette comptable et la valeur d\'entrée au passage du 01/01/2027'
			);

		});

	}

	/**
	 * Ce que la fiche montre du passage au réel (`AssetLib::getRealPassage()`), sur 1 000 mis en service le 01/01/2026,
	 * 2026 au micro-BA et 2027 au réel : 12 mois écoulés, valeur d'entrée 1 000 × 48 / 60 = 800.
	 * - linéaire 36/60 sans passage, 2026 et 2027 au réel : rien ;
	 * - linéaire 36/60 avec passage : valeur nette 1 000 − 333,33 = 666,67, sans la limite du dégressif ;
	 * - dégressifs 48/60 avec passage : 1 000 × 25 % × 1,25 = 312,50 dotés en 2026, valeur nette 687,50, et la limite
	 *   du dégressif ;
	 * - linéaire mis en service le 01/01/2027, après le passage : rien.
	 */
	public function testRealPassageEachRegime(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');
		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear2025, $eFinancialYear2026, $eFinancialYear2027) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear2026, \financialYear\FinancialYear::ACCOUNTING, TRUE);
			$this->setRegime($eFinancialYear2027, \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAssetLinear = self::asset($eFinancialYear2026, ['value' => 1000.0, 'economicDuration' => 36, 'fiscalDuration' => 60]);
			$eAssetDegressive = self::asset($eFinancialYear2026, ['value' => 1000.0, 'economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 48, 'fiscalMode' => Asset::DEGRESSIVE, 'fiscalDuration' => 60]);
			// Une acquisition ne se saisit pas dans le futur
			$this->setClock('2027-01-15 12:00:00');
			$eAssetAfter = self::asset($eFinancialYear2027, ['value' => 1000.0, 'economicDuration' => 36, 'fiscalDuration' => 60]);

			$this->setRegime($eFinancialYear2026, $accountingMode, $hasVat);
			$this->setRegime($eFinancialYear2027, $accountingMode, $hasVat);

			$passage = function(Asset $eAsset): array {
				$eAsset = AssetLib::getById($eAsset['id']);
				return AssetLib::getRealPassage($eAsset, \financialYear\FinancialYearLib::getAll(), AmortizationLib::computeTable($eAsset));
			};

			$this->setTaxSystems([$eFinancialYear2025], $eFinancialYear2026, $eFinancialYear2027);

			$this->assertEquals([], $passage($eAssetLinear), $regime.' : linéaire sans passage au réel pendant son plan');

			$this->setTaxSystems([$eFinancialYear2025, $eFinancialYear2026], $eFinancialYear2027);

			$this->assertEquals(
				['date' => '2027-01-01', 'netValue' => 666.67, 'entryValue' => 800.0, 'isDegressive' => FALSE],
				$passage($eAssetLinear),
				$regime.' : linéaire passé au réel le 01/01/2027'
			);

			$this->assertEquals(
				['date' => '2027-01-01', 'netValue' => 687.5, 'entryValue' => 800.0, 'isDegressive' => TRUE],
				$passage($eAssetDegressive),
				$regime.' : dégressif passé au réel le 01/01/2027'
			);

			$this->assertEquals([], $passage($eAssetAfter), $regime.' : linéaire mis en service au premier jour du réel');

		});

	}

	/**
	 * Les exercices désignés au micro-BA, les suivants au réel simplifié. Sans build() : l'écran de l'exercice refuse
	 * de changer le régime d'un exercice clos ou qui porte des écritures.
	 *
	 * @param \financialYear\FinancialYear[] $micro
	 */
	private function setTaxSystems(array $micro, \financialYear\FinancialYear ...$real): void {

		foreach($micro as $eFinancialYear) {
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_BA]);
		}

		foreach($real as $eFinancialYear) {
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE]);
		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Ce que FN et FR reçoivent de la fiche, lus dans le registre de l'exercice comme la liasse les lit, avec sa cession
	 * (`ExcessRecoveryBoundTest::readExcessReintegration()`).
	 */
	private function readExcessReintegration(Asset $eAsset, string $year): array {

		$eFinancialYear = $this->findFinancialYearByYear($year);
		$cAsset = AssetLib::getAssetsByFinancialYear($eFinancialYear)->find(fn($eAssetRead) => $eAssetRead->is($eAsset));

		$amortizations = AmortizationLib::getByAssets($cAsset, $eFinancialYear);
		$ids = $cAsset->getIds();
		$disposals = array_filter(\taxReturn\FixedAssetLib::getDisposals($eFinancialYear, $amortizations), fn($disposal) => $disposal['type'] === 'asset' and in_array($disposal['asset'], $ids));

		return \taxReturn\FixedAssetLib::getExcessReintegration($amortizations, $eFinancialYear, $disposals);

	}

	/** Dotation, annuité fiscale, excédent réintégré et excédent déduit, au centime, de chaque période demandée. */
	private function describePlan(array $table, array $starts): array {

		$plan = [];

		foreach($starts as $start) {
			$period = $this->findPeriod($table, $start);
			$plan[$start] = [round($period['amortizationValue'], 2), round($period['fiscalAmortizationValue'], 2), round($period['reintegrated'], 2), round($period['reintegratedDeducted'], 2)];
		}

		return $plan;

	}

	/** Les dotations et les reprises au 145, l'excédent réintégré et l'excédent déduit d'un plan, sommés au centime. */
	private function sumExcess(array $table): array {

		$sums = [0.0, 0.0, 0.0, 0.0];

		foreach($table as $period) {
			$sums[0] = round($sums[0] + ($period['excessDotation'] ?? 0), 2);
			$sums[1] = round($sums[1] + ($period['excessRecovery'] ?? 0), 2);
			$sums[2] = round($sums[2] + $period['reintegrated'], 2);
			$sums[3] = round($sums[3] + $period['reintegratedDeducted'], 2);
		}

		return $sums;

	}

	/**
	 * Le régime ne change pas en cours d'exercice dans le produit : le cas le pose à chaque tour, comme
	 * `ExcessRecoveryBoundTest::setRegime()`. FinancialYearLib mémoïse les exercices, d'où la purge.
	 */
	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures,
		// et la porte de l'assujettissement ne se rouvre pas sur un exercice qui a sa réponse.
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : \financialYear\FinancialYear::ACCRUAL,
		]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, '2026-01-01');

	}

	/** Les montants écrits pour la fiche, par compte et par sens, lus par les constantes de compte du plan. */
	private function readJournal(Asset $eAsset): array {

		$classes = [
			'6811' => '6811',
			'excessCharge' => \account\AccountSetting::EXCESS_AMORTIZATION_CHARGE_CLASS,
			'145' => (string)\account\AccountSetting::EXCESS_AMORTIZATION_CLASS,
			'excessProduct' => \account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS,
		];

		$journal = array_fill_keys(['6811 debit', 'excessCharge debit', '145 credit', '145 debit', 'excessProduct credit'], 0.0);

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eAsset)
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];

			foreach(array_keys($journal) as $key) {

				[$name, $type] = explode(' ', $key);

				if(str_starts_with($eOperation['accountLabel'], $classes[$name]) and $eOperation['type'] === $type) {
					$journal[$key] = round($journal[$key] + (float)$eOperation['amount'], 2);
				}

			}

		}

		return $journal;

	}

	private function findPeriod(array $table, string $start): array {

		foreach($table as $period) {
			if($period['financialYear']['startDate'] === $start) {
				return $period;
			}
		}

		$this->assertTrue(FALSE, 'le tableau a une ligne ouverte le '.$start);

		return [];

	}

}
?>
