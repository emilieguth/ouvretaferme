<?php
namespace asset;

/**
 * La reprise annuelle du dérogatoire bornée au solde créditeur du 145 de la fiche (`AmortizationLib::computeTheoricTable()`).
 * Les amortissements dérogatoires « sont réintégrés » par la reprise (PCG, art. 1222-78) et sont des provisions
 * réglementées (PCG, art. 214-8) : la reprise ne réintègre que ce qui a été doté, c'est la lecture de ces deux articles.
 * L'excédent de l'amortissement comptable sur le fiscal qui dépasse ce solde se réintègre hors comptabilité, sans
 * écriture (BOI-BIC-AMT-10-40-10 § 40), et le plan le rend sur chaque période (`reintegrated`).
 *
 * Sur F5 : 2025 clos, 2026 et 2027 ouverts, dotés par `AssetLib::amortizeAll()`, l'écriture de la clôture. Montants
 * posés à la main dans chaque cas.
 *
 * Lancement : dev/test package=asset file=ExcessRecoveryBound
 */
class ExcessRecoveryBoundTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * Valeur résiduelle de 200, 36 mois en comptabilité et 60 au fiscal, mis en service le 01/01/2026 : la comptabilité
	 * amortit (1 200 − 200) / 3 = 333,33 par an, le fiscal 1 200 / 5 = 240. Le 145 de la fiche ne reçoit jamais rien :
	 * l'excédent de 93,33 par an se réintègre hors comptabilité (§ 40), et les deux clôtures n'écrivent ni au 145 ni au
	 * compte de reprise, sous les quatre régimes. Au livre des recettes, la clôture n'écrit rien du tout.
	 */
	public function testSlowerFiscalClosedTwoYearsEachRegime(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');
		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear2026, $eFinancialYear2027) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			// La fiche se saisit en comptabilité complète : au livre des recettes, une fiche n'a pas de plan dérogatoire.
			$this->setRegime($eFinancialYear2026, \financialYear\FinancialYear::ACCOUNTING, TRUE);
			$this->setRegime($eFinancialYear2027, \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);

			$this->setRegime($eFinancialYear2026, $accountingMode, $hasVat);
			$this->setRegime($eFinancialYear2027, $accountingMode, $hasVat);

			AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
			AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

			$journal = $this->readJournal($eAsset);

			$this->assertEquals(
				// 333,33 + 333,33 au réel ; rien au livre des recettes
				[$isAccounting ? 666.66 : 0.0, 0.0, 0.0, 0.0, 0.0],
				[$journal['6811 debit'], $journal['145 credit'], $journal['145 debit'], $journal['excessCharge debit'], $journal['excessProduct credit']],
				$regime.' : aucune écriture au 145 ni au compte de reprise'
			);

			$table = AmortizationLib::computeTable(AssetLib::getById($eAsset['id']));

			$this->assertEquals(
				// 333,33 − 240 réintégrés chaque année, aucune reprise
				[0.0, 93.33, 0.0, 93.33],
				[
					round($this->findPeriod($table, '2026-01-01')['excessRecovery'], 2), $this->findPeriod($table, '2026-01-01')['reintegrated'],
					round($this->findPeriod($table, '2027-01-01')['excessRecovery'], 2), $this->findPeriod($table, '2027-01-01')['reintegrated'],
				],
				$regime.' : le plan ne reprend rien et réintègre l\'excédent de chaque année'
			);

			$row = $this->readRegisterRow($eAsset, $this->findFinancialYearByYear('2027'));

			$this->assertEquals(
				// 93,33 × 2 ; le 145 tel que le journal le porte ; 1 200 − (666,66 − 186,66) − 0
				[186.66, round($journal['145 credit'] - $journal['145 debit'], 2), 720.0],
				[$row['reintegrated'], $row['excess']['endFinancialYearValue'], round($row['fiscalNetValue'], 2)],
				$regime.' : le registre de 2027 cumule la réintégration, son dérogatoire égale le 145 du journal, et sa valeur nette fiscale ne retranche que le fiscal'
			);

		});

	}

	/**
	 * Le registre de fin 2026 du même bien : avant la borne, la clôture reprenait 93,33 au 145. Après, le 145 reste nul
	 * et l'excédent se réintègre : prix de revient − (cumul économique − réintégré non encore déduit) − dérogatoire non
	 * apuré (BOI-BIC-PVMV-20-10 § 180, BOI-BIC-AMT-10-40-10 § 40), soit 1 200 − (333,33 − 93,33) − 0 = 960,00, la valeur
	 * du plan fiscal (`RegisterNetValueTest`).
	 */
	public function testSlowerFiscalRegisterNetValue(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
		AssetLib::amortizeAll($eFinancialYear);

		$row = $this->readRegisterRow($eAsset, $eFinancialYear);

		$this->assertEquals(
			[333.33, 0.0, 0.0, 93.33, 960.0],
			[
				$row['economic']['endFinancialYearValue'], $row['excess']['currentFinancialYearRecovery'], $row['excess']['endFinancialYearValue'],
				$row['reintegrated'], round($row['fiscalNetValue'], 2),
			],
			'fin 2026 : aucune reprise, 93,33 réintégrés, valeur nette fiscale 960,00'
		);

		$eAssetRead = AssetLib::getById($eAsset['id']);
		$this->assertTrue(AmortizationLib::hasReintegrated($eAssetRead, AmortizationLib::computeTable($eAssetRead)), 'la fiche montre la colonne de l\'excédent non déductible');

	}

	/**
	 * Un dérogatoire ordinaire mené à son terme : 1 000 sur 60 mois en comptabilité (200 par an) et 36 au fiscal, mis en
	 * service le 01/01/2026. Le plan fiscal amortit 333,33 trois ans et laisse le centime restant à 2029 : les dotations
	 * font 3 × 133,33 = 399,99, les reprises 200 − 0,01 = 199,99 en 2029 et 200 en 2030, 399,99 : la borne ne mord sur
	 * aucune, rien ne se réintègre. Les deux plans amortissant
	 * la même base, la somme des reprises égale celle des dotations au centime, avec deux exercices dotés par la clôture
	 * comme sans, et avec une mise en service en cours de mois qui arrondit chaque annuité.
	 */
	public function testOrdinaryExcessRecoveredInFull(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear2026, ['value' => 1000.0, 'fiscalDuration' => 36]);

		$this->assertEquals([399.99, 399.99, 0.0], $this->sumExcess(AmortizationLib::computeTable(AssetLib::getById($eAsset['id']))), 'le plan reprend ce qu\'il dote, rien ne se réintègre');
		$this->assertFalse(AmortizationLib::hasReintegrated(AssetLib::getById($eAsset['id']), AmortizationLib::computeTable(AssetLib::getById($eAsset['id']))), 'la fiche ne montre pas la colonne de l\'excédent non déductible');

		AssetLib::amortizeAll($eFinancialYear2026);
		AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

		$journal = $this->readJournal($eAsset);
		$this->assertEquals([266.66, 0.0], [$journal['145 credit'], $journal['145 debit']], 'les clôtures de 2026 et 2027 dotent 133,33 chacune');

		$this->assertEquals([399.99, 399.99, 0.0], $this->sumExcess(AmortizationLib::computeTable(AssetLib::getById($eAsset['id']))), 'doté par deux clôtures, le plan reprend toujours ce qu\'il dote');

		$eAssetMidMonth = self::asset($eFinancialYear2026, ['value' => 1000.0, 'fiscalDuration' => 36, 'acquisitionDate' => '2026-03-17', 'startDate' => '2026-03-17']);
		[$dotation, $recovery, $reintegrated] = $this->sumExcess(AmortizationLib::computeTable(AssetLib::getById($eAssetMidMonth['id'])));

		$this->assertEquals([$dotation, 0.0], [$recovery, $reintegrated], 'mise en service le 17/03 : la somme des reprises égale celle des dotations, sans centime réintégré');

	}

	/**
	 * Le bien au fiscal plus lent, entré avec 30 au 145 : la clôture de 2026 reprend ces 30 et pas plus, et réintègre le
	 * reste de l'excédent, 93,33 − 30 = 63,33. La clôture de 2027 ne reprend plus rien et réintègre 93,33.
	 */
	public function testOpeningExcessSmallerThanRecovery(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = $this->assetWithOpeningExcess($eFinancialYear2026);

		AssetLib::amortizeAll($eFinancialYear2026);

		$journal = $this->readJournal($eAsset);
		$this->assertEquals([30.0, 30.0], [$journal['145 debit'], $journal['excessProduct credit']], 'la clôture de 2026 reprend le solde du 145, 30, et pas l\'écart de 93,33');

		$row = $this->readRegisterRow($eAsset, $eFinancialYear2026);

		$this->assertEquals(
			// 1 200 − (333,33 − 63,33) − 0
			[30.0, 30.0, 0.0, 63.33, 930.0],
			[
				$row['excess']['startFinancialYearValue'], $row['excess']['currentFinancialYearRecovery'], $row['excess']['endFinancialYearValue'],
				$row['reintegrated'], round($row['fiscalNetValue'], 2),
			],
			'le registre de 2026 dit la reprise du journal et réintègre le reste'
		);

		AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

		$journal = $this->readJournal($eAsset);
		$this->assertEquals([30.0, 0.0], [$journal['145 debit'], $journal['145 credit']], 'la clôture de 2027 n\'écrit rien au 145');

		$row = $this->readRegisterRow($eAsset, $this->findFinancialYearByYear('2027'));

		$this->assertEquals(
			// 63,33 + 93,33 ; 1 200 − (666,66 − 156,66) − 0
			[0.0, 0.0, 156.66, 690.0],
			[$row['excess']['currentFinancialYearRecovery'], $row['excess']['endFinancialYearValue'], $row['reintegrated'], round($row['fiscalNetValue'], 2)],
			'le registre de 2027 ne reprend rien et cumule la réintégration'
		);

	}

	/**
	 * Le bien au fiscal plus lent dont la clôture de 2026 a repris 93,33 au 145 sans dotation avant elle, comme le faisait
	 * le code d'avant la borne : son 145 est débiteur. 2026 garde la reprise que le journal porte, 2027 n'en reprend pas
	 * plus et réintègre son excédent. Le registre de 2027 lit 1 200 − (666,66 − 93,33) − (−93,33) = 720,00, la valeur
	 * fiscale vraie (1 200 − 240 × 2).
	 */
	public function testExcessAlreadyDebitedReadAsIs(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear2026, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
		AssetLib::amortizeAll($eFinancialYear2026);
		$this->writeRecoveryBeforeBound($eFinancialYear2026, $eAsset, 93.33);

		$table = AmortizationLib::computeTable(AssetLib::getById($eAsset['id']));

		$this->assertEquals(
			[93.33, 0.0, 0.0, 93.33],
			[
				$this->findPeriod($table, '2026-01-01')['excessRecovery'], $this->findPeriod($table, '2026-01-01')['reintegrated'],
				round($this->findPeriod($table, '2027-01-01')['excessRecovery'], 2), $this->findPeriod($table, '2027-01-01')['reintegrated'],
			],
			'2026 garde la reprise du journal, 2027 ne reprend rien sur un 145 débiteur'
		);

		AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

		$journal = $this->readJournal($eAsset);
		$this->assertEquals([93.33, 0.0], [$journal['145 debit'], $journal['145 credit']], 'la clôture de 2027 n\'écrit rien au 145');

		$row = $this->readRegisterRow($eAsset, $this->findFinancialYearByYear('2027'));

		$this->assertEquals(
			[-93.33, 0.0, -93.33, 93.33, 720.0],
			[
				$row['excess']['startFinancialYearValue'], $row['excess']['currentFinancialYearRecovery'], $row['excess']['endFinancialYearValue'],
				$row['reintegrated'], round($row['fiscalNetValue'], 2),
			],
			'le registre de 2027 lit le 145 débiteur tel quel et réintègre l\'excédent de 2027'
		);

	}

	/**
	 * Le bien entré avec 30 au 145, doté par la clôture de 2026, vendu 600 le 30/06/2027. La clôture a repris les 30 ; la
	 * sortie ne trouve plus rien au 145 et n'y écrit rien. Au cadre E : économique 333,33 + 165,74 = 499,07 ; réintégré
	 * 63,33 de 2026 et 165,74 − 119,33 = 46,41 de la période, 109,74 ; dérogatoire non apuré 0 ; valeur nette fiscale
	 * 1 200 − (499,07 − 109,74) − 0 = 810,67 (BOI-BIC-PVMV-20-10 § 180).
	 */
	public function testClosingThenDisposalNextYear(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = $this->assetWithOpeningExcess($eFinancialYear2026);

		AssetLib::amortizeAll($eFinancialYear2026);
		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2027-06-30', 'amountSold' => 600.0], simulate: FALSE);

		$journal = $this->readJournal($eAsset);
		$this->assertEquals([30.0, 0.0], [$journal['145 debit'], $journal['145 credit']], 'seule la clôture a repris le 145, la sortie n\'y écrit rien');

		$disposal = \taxReturn\FixedAssetLib::getAssetDisposal(AssetLib::getById($eAsset['id']), $this->findFinancialYearByYear('2027'));

		$this->assertEquals(
			[499.07, 109.74, 0.0, -109.74, 810.67],
			[$disposal['economic'], $disposal['reintegrated'], $disposal['excessRemaining'], $disposal['excess'], $disposal['netValue']],
			'le cadre E réintègre l\'excédent des deux exercices et ne retranche aucun dérogatoire'
		);

	}

	/**
	 * Le registre et l'aperçu de clôture calculent le plan de chaque fiche, et la borne lit le 145 de chacune : une seule
	 * lecture pour toutes les fiches (`AmortizationLib::fillExcessOperations()`), autant de requêtes pour une fiche au
	 * fiscal plus lent que pour trois. La clôture lit de même, et n'ajoute par fiche que ses écritures.
	 */
	public function testQueriesRegisterAndClosing(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$count = function(int $added) use($eFinancialYear): array {

			for($i = 0; $i < $added; $i++) {
				self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
			}

			$eFinancialYearRead = $this->findFinancialYearByYear('2026');

			return [
				$this->countQueries(fn() => AmortizationLib::getByFinancialYear($eFinancialYearRead, 'asset')),
				$this->countQueries(function() use($eFinancialYearRead) {
					$cAsset = AssetLib::getAssetsByFinancialYear($eFinancialYearRead);
					AmortizationLib::simulate($eFinancialYearRead, $cAsset);
					foreach($cAsset as $eAsset) {
						AmortizationLib::computeTable($eAsset);
					}
				}),
			];

		};

		// Le premier passage sur une fiche charge les réglages de la structure et du plan comptable, que les suivants
		// trouvent en mémoire : il ne compte pas, et la même fiche se compte au second.
		$count(1);

		$queriesOne = $count(0);
		$queriesThree = $count(2);
		$queriesSix = $count(3);

		$this->assertEquals([$queriesOne, $queriesOne], [$queriesThree, $queriesSix], 'registre et aperçu de clôture : autant de requêtes pour une fiche au fiscal plus lent que pour trois et pour six');

	}

	/**
	 * 1 000 sur 60 mois en comptabilité et 36 au fiscal, mis en service le 01/01/2025, dans l'exercice clos de F5, sans
	 * reprise : la fiche le permet tant que son plan court après le premier exercice de la structure (`Asset::properties()`,
	 * `resumeDate.required`). Le plan dote 133,33 en 2025, que plus aucune clôture n'écrira. Les clôtures de 2026 et 2027
	 * dotent 133,33 chacune : le 145 porte 266,66. Les reprises de 2028 (200 − 0,01 que le fiscal garde pour 2028 = 199,99)
	 * et de 2029 n'en reprennent pas plus : 2029 reprend 266,66 − 199,99 = 66,67, et réintègre 200 − 66,67 = 133,33.
	 */
	public function testClosedYearWithoutDotationNotProjected(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($this->findFinancialYearByYear('2025'), ['value' => 1000.0, 'fiscalDuration' => 36], enteredBeforeResumeRule: TRUE);

		AssetLib::amortizeAll($eFinancialYear2026);
		AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

		$journal = $this->readJournal($eAsset);
		$this->assertEquals([266.66, 0.0], [$journal['145 credit'], $journal['145 debit']], 'les clôtures de 2026 et 2027 dotent 133,33 chacune, 2025 rien');

		$table = AmortizationLib::computeTable(AssetLib::getById($eAsset['id']));

		$this->assertEquals(
			[133.33, 199.99, 66.67, 133.33],
			[
				round($this->findPeriod($table, '2025-01-01')['excessDotation'], 2),
				round($this->findPeriod($table, '2028-01-01')['excessRecovery'], 2),
				round($this->findPeriod($table, '2029-01-01')['excessRecovery'], 2),
				$this->findPeriod($table, '2029-01-01')['reintegrated'],
			],
			'les reprises de 2028 et 2029 ne dépassent pas les 266,66 que le 145 porte'
		);

	}

	/**
	 * 1 200 dont 200 de valeur résiduelle, 36 mois en comptabilité et 60 au fiscal, mis en service le 01/07/2024 (la valeur
	 * résiduelle fait la fiche dérogatoire, `Asset::isExcessProfile()` ne retenant pas un fiscal plus lent seul). Le plan
	 * part de l'exercice 2024 que la structure n'a pas, sans reprise, comme `testClosedYearWithoutDotationNotProjected()`.
	 *
	 * Économique sur 1 000 : 1 000 / 3 × 6 / 12 = 166,67 en 2024, 333,33 en 2025 et 2026, le reste 166,67 en 2027.
	 * Fiscal sur 1 200 : 240 par an, 120 en 2024, 240 de 2025 à 2028, 120 en 2029 ; le plan finit le 30/06/2029.
	 * Réintégré : 166,67 − 120 = 46,67, puis 333,33 − 240 = 93,33 en 2025 et en 2026, soit 233,33.
	 * 2027 : le fiscal (240) dépasse l'économique (166,67), mais son cumul (120 + 240 × 3 = 840) reste sous le cumul
	 * économique (1 000) : aucune avance, aucune dotation, et 240 − 166,67 = 73,33 déduits de l'excédent réintégré.
	 * 2028 : cumul fiscal 1 080, avance 80 sur l'économique soldé : 80 dotés, 240 − 80 = 160 déduits.
	 * 2029 : cumul fiscal 1 200, avance 200 dont 80 déjà dotés : 120 dotés, rien déduit.
	 * Déduit 73,33 + 160 = 233,33, ce qui a été réintégré ; doté 80 + 120 = 200, la valeur résiduelle.
	 */
	public function testSlowerFiscalMidYearCatchUpEachRegime(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');
		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear2026, $eFinancialYear2027) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$this->setRegime($eFinancialYear2026, \financialYear\FinancialYear::ACCOUNTING, TRUE);
			$this->setRegime($eFinancialYear2027, \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = self::asset($this->findFinancialYearByYear('2025'), [
				'value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36,
				'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
			]);

			$this->setRegime($eFinancialYear2026, $accountingMode, $hasVat);
			$this->setRegime($eFinancialYear2027, $accountingMode, $hasVat);

			AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
			AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

			$journal = $this->readJournal($eAsset);

			$this->assertEquals(
				// 333,33 + 166,67 au réel ; rien au livre des recettes
				[$isAccounting ? 500.0 : 0.0, 0.0, 0.0, 0.0],
				[$journal['6811 debit'], $journal['145 credit'], $journal['excessCharge debit'], $journal['145 debit']],
				$regime.' : les clôtures de 2026 et 2027 n\'écrivent rien au 145'
			);

			$table = AmortizationLib::computeTable(AssetLib::getById($eAsset['id']));

			$rows = [];
			foreach(['2024', '2025', '2026', '2027', '2028', '2029'] as $year) {
				$period = $this->findPeriod($table, $year.'-01-01');
				$rows[$year] = [round($period['excessDotation'] ?? 0, 2), $period['reintegrated'], $period['reintegratedDeducted']];
			}

			// Le plan est le même sous les quatre régimes : seul le micro écarte une fiche à seule valeur résiduelle
			// (`Asset::isExcessIn()`), et celle-ci a aussi des durées différentes.
			$this->assertEquals(
				[
					'2024' => [0.0, 46.67, 0.0],
					'2025' => [0.0, 93.33, 0.0],
					'2026' => [0.0, 93.33, 0.0],
					'2027' => [0.0, 0.0, 73.33],
					'2028' => [80.0, 0.0, 160.0],
					'2029' => [120.0, 0.0, 0.0],
				],
				$rows,
				$regime.' : dotation, réintégration et déduction de chaque exercice'
			);

			$this->assertEquals(
				[233.33, 233.33],
				[round(array_sum(array_column($rows, 1)), 2), round(array_sum(array_column($rows, 2)), 2)],
				$regime.' : la fiche déduit ce qu\'elle a réintégré, pas plus'
			);

			// Ce que la liasse en reçoit : FN en 2026, la ligne de déduction de FR en 2027, arrondies à l'euro
			$excess2026 = $this->readExcessReintegration($eAsset, '2026');
			$excess2027 = $this->readExcessReintegration($eAsset, '2027');

			$this->assertEquals(
				[[93, NULL], [NULL, 73]],
				[[$excess2026['reintegrated'], $excess2026['deducted']], [$excess2027['reintegrated'], $excess2027['deducted']]],
				$regime.' : FN en 2026, la déduction en 2027'
			);

		});

	}

	/**
	 * Le cas dégressif : 1 000 linéaire sur 36 mois en comptabilité, dégressif sur 60 au fiscal (taux 20 % × 1,75 = 35 %),
	 * mis en service le 01/01/2026.
	 *
	 * Économique 333,33 de 2026 à 2028, le centime restant en 2029. Fiscal 350, puis 35 % de 650 = 227,50, puis 35 % de
	 * 422,50 = 147,88, puis le linéaire sur les deux années restantes, plus fort que le dégressif : 274,62 / 2 = 137,31.
	 * 2026 : 16,67 dotés. 2027 : 16,67 repris, 333,33 − 227,50 − 16,67 = 89,16 réintégrés. 2028 : 185,45 réintégrés.
	 * 2029 et 2030 : le cumul fiscal (862,69 puis 1 000) ne dépasse pas l'économique soldé ; la déduction prend les
	 * 137,31 de chaque annuité, 137,30 en 2029 où l'économique porte encore le centime. Avant la borne, ces deux annuités
	 * étaient dotées au 145, sans reprise possible après la fin du plan.
	 */
	public function testDegressiveSlowerFiscalCatchUp(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), [
			'value' => 1000.0, 'economicDuration' => 36, 'fiscalMode' => Asset::DEGRESSIVE,
		]);

		$table = AmortizationLib::computeTable(AssetLib::getById($eAsset['id']));

		$rows = [];
		foreach(['2026', '2027', '2028', '2029', '2030'] as $year) {
			$period = $this->findPeriod($table, $year.'-01-01');
			$rows[$year] = [round($period['excessDotation'] ?? 0, 2), round($period['excessRecovery'] ?? 0, 2), $period['reintegrated'], $period['reintegratedDeducted']];
		}

		$this->assertEquals([
			'2026' => [16.67, 0.0, 0.0, 0.0],
			'2027' => [0.0, 16.67, 89.16, 0.0],
			'2028' => [0.0, 0.0, 185.45, 0.0],
			'2029' => [0.0, 0.0, 0.0, 137.3],
			'2030' => [0.0, 0.0, 0.0, 137.31],
		], $rows, 'dotation, reprise, réintégration et déduction de chaque exercice');

		$this->assertEquals([TRUE, TRUE], [AmortizationLib::hasReintegrated($eAsset, $table), AmortizationLib::hasReintegratedDeducted($eAsset, $table)], 'la fiche montre les deux colonnes');

	}

	/**
	 * Le bien au fiscal plus lent mis en service le 01/01/2022 et repris au 01/01/2025 : trois ans courus avant la reprise,
	 * 333,33 par an en comptabilité (999,99, le centime restant au plan d'après), 240 au fiscal. Le plan rejoué ne dote rien au 145 : le solde repris est nul, et pas
	 * 0 − 3 × 93,33 = −280 comme avant la borne. Ce qui excède le fiscal (280) n'est pas un dérogatoire, c'est une
	 * réintégration hors comptabilité.
	 */
	public function testResumedSlowerFiscalStartsAtZero(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = new Asset([
			'accountNumber' => '215', 'accountLabel' => '21540000',
			'description' => 'TEST reprise dérogatoire',
			'value' => 1200.0, 'residualValue' => 200.0,
			'acquisitionDate' => '2022-01-01', 'startDate' => '2022-01-01', 'acquisitionVat' => TRUE,
			'economicMode' => Asset::LINEAR, 'economicDuration' => 36,
			'fiscalMode' => Asset::LINEAR, 'fiscalDuration' => 60,
			'isExcess' => TRUE, 'isGrant' => FALSE,
			'excessAmortization' => 0.0, 'excessRecovery' => 0.0,
			'resumeDate' => '2025-01-01',
			'economicAmortization' => 0.0,
			'createdBy' => $this->getUser(),
		]);

		AssetLib::create($eAsset);

		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertEquals(
			[999.99, 0.0, 0.0],
			[round((float)$eAsset['economicAmortization'], 2), round((float)$eAsset['excessAmortization'], 2), round((float)$eAsset['excessRecovery'], 2)],
			'trois annuités de 333,33 courues, le 145 repris à zéro, sans dotation ni reprise'
		);

	}

	/**
	 * Le bien de `testSlowerFiscalMidYearCatchUpEachRegime()` vendu le 30/06/2027 : chaque exercice réintègre en FN
	 * l'excédent de sa période, celui de la vente compris, au nom de la fiche vendue (46,41, décidé le 2026-12-01 :
	 * BOI-BIC-AMT-10-40-10 § 40 n'en exclut pas l'exercice de la sortie). Le cadre E retranche de la valeur nette fiscale
	 * ce que les exercices d'avant n'ont pas déduit, période de sortie comprise (`\taxReturn\FixedAssetLib::classifyAsset()`),
	 * et FR de l'exercice de la vente le déduit du résultat comptable, qui porte la moins-value comptable
	 * (`\taxReturn\FixedAssetLib::getExcessReintegration()`, décidé le 2026-12-01). Chaque euro réintégré est déduit une
	 * fois, par FR : sur la suite du plan avant la vente, ou dans l'exercice de la vente.
	 */
	public function testSlowerFiscalSoldReintegrationDeductedOnce(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = $this->assetCatchingUp();

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2027-06-30', 'amountSold' => 600.0], simulate: FALSE);

		$eAsset = AssetLib::getById($eAsset['id']);
		$table = AmortizationLib::computeTable($eAsset);

		$reintegrated = round(array_sum(array_column($table, 'reintegrated')), 2);
		$deductedBefore = 0.0;
		foreach($table as $period) {
			if($period['financialYear']['startDate'] < '2027-01-01') {
				$deductedBefore = round($deductedBefore + $period['reintegratedDeducted'], 2);
			}
		}

		$this->assertEquals([279.74, 0.0], [$reintegrated, $deductedBefore], '46,67 + 93,33 + 93,33 réintégrés jusqu\'en 2026, puis 46,41 sur la période de sortie (165,74 comptables, 119,33 fiscaux), rien déduit avant la vente');

		$excess2026 = $this->readExcessReintegration($eAsset, '2026');
		$excess2027 = $this->readExcessReintegration($eAsset, '2027');

		$this->assertEquals([93, NULL, [$eAsset['id']]], [$excess2026['reintegrated'], $excess2026['deducted'], array_column($excess2026['assets'], 'id')], '2026 réintègre en FN');
		$this->assertEquals([46, 280, [[$eAsset['id'], 46.41, 279.74]]], [$excess2027['reintegrated'], $excess2027['deducted'], array_map(fn($asset) => [$asset['id'], $asset['reintegrated'], $asset['deducted']], $excess2027['assets'])], 'l\'exercice de la vente réintègre en FN l\'excédent de la période de sortie, et déduit en FR tout ce que le cadre E retranche');

		$disposal = \taxReturn\FixedAssetLib::getAssetDisposal($eAsset, $this->findFinancialYearByYear('2027'));

		$this->assertEquals(279.74, $disposal['reintegrated'], 'le cadre E déduit tout le réintégré, période de sortie comprise');

		$this->assertEquals(
			$reintegrated,
			round($deductedBefore + $excess2027['assets'][0]['deducted'], 2),
			'tout le réintégré déduit, par FR avant la vente ou dans l\'exercice de la vente, sans un euro compté deux fois'
		);

		// Chaque période du plan passe en FN de son exercice, celle de la vente comprise : sur la vie, FN égale ce que FR et
		// le cadre E déduisent. 2024, avant le premier exercice du décor, n'a pas de liasse à lire.
		$fn = [];
		foreach($table as $period) {
			if($period['financialYear']['startDate'] < '2025-01-01') {
				continue;
			}
			$excess = $this->readExcessReintegration($eAsset, mb_substr($period['financialYear']['startDate'], 0, 4));
			$fn[] = [$period['reintegrated'], round(array_sum(array_column($excess['assets'], 'reintegrated')), 2)];
		}

		$this->assertEquals(array_map(fn($pair) => [$pair[0], $pair[0]], $fn), $fn, 'FN de chaque exercice égale l\'excédent de sa période');

	}

	/**
	 * Le même bien vendu le 31/12/2027, sans clôture de 2027 : la période de sortie a l'amortissement fiscal (240) au-delà
	 * de l'économique (166,67) sans que le cumul fiscal (840) dépasse l'économique (1 000). La période de sortie du
	 * tableau ne dote rien au 145 et déduit les 73,33 sur le réintégré (`AmortizationLib::computeTable()`, garde de la
	 * période de sortie).
	 */
	public function testSlowerFiscalSoldYearEndNoDotation(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = $this->assetCatchingUp();

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2027-12-31', 'amountSold' => 600.0], simulate: FALSE);

		$eAsset = AssetLib::getById($eAsset['id']);
		$period = $this->findPeriod(AmortizationLib::computeTable($eAsset), '2027-01-01');

		$this->assertEquals([0.0, 0.0, 73.33], [round($period['excessDotation'] ?? 0, 2), $period['reintegrated'], $period['reintegratedDeducted']], 'la période de sortie déduit sans doter');

		// La déduction de la période de sortie passe par la cession, non par la suite du plan : le cadre E retranche les
		// 233,33 entiers, que FR de l'exercice de la vente déduit
		$excess2027 = $this->readExcessReintegration($eAsset, '2027');
		$disposal = \taxReturn\FixedAssetLib::getAssetDisposal($eAsset, $this->findFinancialYearByYear('2027'));

		$this->assertEquals([NULL, 233, 233.33], [$excess2027['reintegrated'], $excess2027['deducted'], $disposal['reintegrated']], 'la période de sortie n\'a pas d\'excédent à réintégrer en FN, et sa déduction passe par la cession avec tout le réintégré, en FR de l\'exercice');

	}

	/**
	 * Le journal d'une sortie dote au 145 ce que la période de sortie du tableau porte, centime pour centime
	 * (`AmortizationLib::amortize()`, qui lit `computeTable()`), et solde le 145 de la fiche par la reprise.
	 *
	 * Le bien au fiscal plus lent vendu le 31/12/2027 : la période de sortie ne dote rien (cumul fiscal 840 contre
	 * 1 000 en comptabilité), et la sortie n'écrit rien au 145 ni à la charge ou au produit du dérogatoire. Avant,
	 * elle dotait 240 − 166,67 = 73,33.
	 *
	 * Un bien au fiscal plus rapide, 3 000 sur 60 mois en comptabilité et 36 au fiscal depuis le 01/01/2024, repris
	 * le 01/01/2026 avec 1 200 d'amortissement et 800 au 145, vendu le 31/12/2026 : la période dote 1 000 − 600 = 400,
	 * et la sortie reprend 800 + 400 = 1 200.
	 */
	public function testDisposalJournalFollowsTable(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$read = function(Asset $eAsset, string $start): array {

			$eAsset = AssetLib::getById($eAsset['id']);
			$period = $this->findPeriod(AmortizationLib::computeTable($eAsset), $start);
			$journal = $this->readJournal($eAsset);

			return [
				'table' => round($period['excessDotation'] ?? 0, 2),
				'journal' => [$journal['145 credit'], $journal['excessCharge debit'], $journal['145 debit'], $journal['excessProduct credit']],
				'balance' => AmortizationLib::getExcessBalance($eAsset),
			];

		};

		$eAssetSlower = $this->assetCatchingUp();

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
		AssetLib::dispose(AssetLib::getById($eAssetSlower['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2027-12-31', 'amountSold' => 600.0], simulate: FALSE);

		$this->assertEquals(
			['table' => 0.0, 'journal' => [0.0, 0.0, 0.0, 0.0], 'balance' => 0.0],
			$read($eAssetSlower, '2027-01-01'),
			'fiscal plus lent : ni la période ni le journal ne dotent le 145'
		);

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$eAssetFaster = self::asset($eFinancialYear, [
			'value' => 3000.0, 'fiscalDuration' => 36, 'isExcess' => TRUE,
			'acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01', 'resumeDate' => '2026-01-01',
			'economicAmortization' => 1200.0, 'excessAmortization' => 800.0,
		]);

		AssetLib::dispose(AssetLib::getById($eAssetFaster['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2026-12-31', 'amountSold' => 600.0], simulate: FALSE);

		$faster = $read($eAssetFaster, '2026-01-01');

		$this->assertEquals(
			['table' => 400.0, 'journal' => [400.0, 400.0, 1200.0, 1200.0], 'balance' => 0.0],
			$faster,
			'fiscal plus rapide : la sortie dote ce que la période porte et reprend tout le 145'
		);

	}

	/**
	 * Le profil que la production porte (mesuré le 01/12 : fiches en service aux durées comptable et fiscale égales, avec
	 * valeur résiduelle) : 12 000, résiduelle 3 000, 60 mois des deux côtés, mis en service le 01/01/2026. La clôture de
	 * 2026 dote 2 400 − 1 800 = 600 au 145. Vendu le 30/06/2027, le journal de la sortie dote au 145 ce que la période de
	 * sortie porte, et la reprise solde le 145 de la fiche, ni plus ni moins : 600 plus la dotation de la période.
	 */
	public function testResidualOnlyDisposalFollowsTable(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 12000.0, 'residualValue' => 3000.0, 'economicDuration' => 60, 'fiscalDuration' => 60]);

		$this->assertTrue(AssetLib::getById($eAsset['id'])->isResidualOnlyDivergence(), 'la résiduelle est le seul écart entre les deux plans');

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));

		$this->assertEquals(600.0, $this->readJournal($eAsset)['145 credit'], 'la clôture de 2026 dote 600 au 145');

		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2027-06-30', 'amountSold' => 8000.0], simulate: FALSE);

		$eAsset = AssetLib::getById($eAsset['id']);
		$dotation = round($this->findPeriod(AmortizationLib::computeTable($eAsset), '2027-01-01')['excessDotation'], 2);
		$journal = $this->readJournal($eAsset);

		$total = round(600.0 + $dotation, 2);

		// Le solde se lit arrondi, comme le registre l'affiche : une différence de flottants rend -0.0 pour un 145 soldé
		$this->assertEquals(
			[TRUE, $total, $total, $total, 0.0],
			[$dotation > 0, $journal['145 credit'], $journal['145 debit'], $journal['excessProduct credit'], round(AmortizationLib::getExcessBalance($eAsset), 2) + 0.0],
			'la sortie dote la période du plan ('.$dotation.') et reprend tout le 145, sans plus'
		);

	}

	/**
	 * La période de sortie que le journal lit (`AmortizationLib::getDisposalPeriod()`) existe pour toute sortie qui dote
	 * le 145, et une sortie qui ne le dote pas ne la cherche pas. Trois cas :
	 * - un bien totalement amorti vendu un exercice plus tard : 1 200, résiduelle 200, 12 mois en comptabilité et 24 au
	 *   fiscal, mis en service le 01/01/2026, vendu le 30/06/2027. L'exercice de la sortie n'a plus d'amortissement
	 *   comptable, la sortie n'écrit ni dotation ni dérogatoire ;
	 * - une fiche reprise : 3 000 sur 60 mois en comptabilité et 36 au fiscal depuis le 01/01/2024, reprise le
	 *   01/01/2026 avec 1 200 d'amortissement et 800 au 145, vendue le 30/06/2026 : la période dote au 145 l'écart du
	 *   fiscal sur l'économique au prorata de la période, 198,89 mesuré ;
	 * - des exercices aux dates décalées : 2026 ramené du 01/01 au 30/06/2026, 2027 ouvert le 01/07/2026, et le même
	 *   bien neuf au 01/01/2026, sur 60 mois et 36, vendu le 31/03/2027 : la clôture du premier semestre dote
	 *   500 − 300 = 200, la période de neuf mois 750 − 450 = 300, 500 au 145 en tout, que la sortie reprend.
	 */
	public function testDisposalPeriodAlwaysFound(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$read = function(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

			$eAsset = AssetLib::getById($eAsset['id']);
			$period = $this->findPeriod(AmortizationLib::computeTable($eAsset), $eFinancialYear['startDate']);
			$journal = $this->readJournal($eAsset);

			return [round($period['excessDotation'], 2), $journal['145 credit'], AmortizationLib::getExcessBalance($eAsset)];

		};

		// Totalement amorti au 31/12/2026, vendu en 2027
		$eAssetEnded = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 12, 'fiscalDuration' => 24]);

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
		AssetLib::dispose(AssetLib::getById($eAssetEnded['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2027-06-30', 'amountSold' => 600.0], simulate: FALSE);

		$this->assertEquals(
			[0.0, 0.0, 0.0],
			[round($this->findPeriod(AmortizationLib::computeTable(AssetLib::getById($eAssetEnded['id'])), '2026-01-01')['excessDotation'], 2), $this->readJournal($eAssetEnded)['145 credit'], AmortizationLib::getExcessBalance(AssetLib::getById($eAssetEnded['id']))],
			'bien totalement amorti vendu un exercice plus tard : la sortie se passe, sans rien au 145'
		);

		// Fiche reprise, vendue au 30/06/2026
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$eAssetResumed = self::asset($eFinancialYear2026, [
			'value' => 3000.0, 'fiscalDuration' => 36, 'isExcess' => TRUE,
			'acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01', 'resumeDate' => '2026-01-01',
			'economicAmortization' => 1200.0, 'excessAmortization' => 800.0,
		]);

		AssetLib::dispose(AssetLib::getById($eAssetResumed['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2026-06-30', 'amountSold' => 600.0], simulate: FALSE);

		$this->assertEquals([198.89, 198.89, 0.0], $read($eAssetResumed, $eFinancialYear2026), 'fiche reprise : la sortie dote ce que sa période porte');

		// Exercices aux dates décalées. Sans build() : un exercice ouvert ne se raccourcit pas par l'écran une fois ses
		// écritures passées ; le décor pose les dates telles quelles, le temps de la transaction du test.
		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');

		\financialYear\FinancialYear::model()->update($eFinancialYear2026, ['endDate' => '2026-06-30']);
		\financialYear\FinancialYear::model()->update($eFinancialYear2027, ['startDate' => '2026-07-01']);
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		try {

			$eFinancialYearShifted = \financialYear\FinancialYearLib::getById($eFinancialYear2027['id']);

			$eAssetShifted = self::asset(\financialYear\FinancialYearLib::getById($eFinancialYear2026['id']), [
				'value' => 3000.0, 'fiscalDuration' => 36, 'acquisitionDate' => '2026-01-01', 'startDate' => '2026-01-01',
			]);

			AssetLib::amortizeAll(\financialYear\FinancialYearLib::getById($eFinancialYear2026['id']));
			AssetLib::dispose(AssetLib::getById($eAssetShifted['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2027-03-31', 'amountSold' => 600.0], simulate: FALSE);

			$this->assertEquals([300.0, 500.0, 0.0], $read($eAssetShifted, $eFinancialYearShifted), 'exercices décalés : la sortie dote ce que sa période porte, après les 200 du premier semestre');

		} finally {
			\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());
		}

	}

	/**
	 * L'écran de la liasse (`\taxReturn\TaxReturnLib::getData()`) lit FN et sa déduction dans le registre qu'il charge
	 * déjà : autant de requêtes pour une fiche au fiscal plus lent que pour trois et pour six.
	 */
	public function testQueriesTaxReturn(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		// La liasse lit le nom et le SIRET de la structure, que le décor du cas ne charge pas
		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$count = function(int $added) use($eFinancialYear, $eStructure): int {

			for($i = 0; $i < $added; $i++) {
				self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
			}

			$eFinancialYearRead = $this->findFinancialYearByYear('2026');
			$ancillary = \taxReturn\TaxReturnLib::getAncillary($eFinancialYearRead, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYearRead));

			return $this->countQueries(fn() => \taxReturn\TaxReturnLib::getData($eStructure, $eFinancialYearRead, TRUE, $ancillary));

		};

		// Les deux premiers passages chargent des réglages que les suivants trouvent en mémoire
		$count(1);
		$count(0);

		$queriesOne = $count(0);
		$queriesThree = $count(2);
		$queriesSix = $count(3);

		$this->assertEquals([$queriesOne, $queriesOne], [$queriesThree, $queriesSix], 'liasse : autant de requêtes pour une fiche que pour trois et pour six');

	}

	/** Le bien de 1 200 à valeur résiduelle de 200, 36 mois en comptabilité, 60 au fiscal, en service le 01/07/2024. */
	private function assetCatchingUp(): Asset {

		return self::asset($this->findFinancialYearByYear('2025'), [
			'value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36,
			'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
		]);

	}

	/** Ce que FN et sa déduction reçoivent de la fiche, lus dans le registre de l'exercice comme la liasse les lit. */
	private function readExcessReintegration(Asset $eAsset, string $year): array {

		$eFinancialYear = $this->findFinancialYearByYear($year);
		$cAsset = AssetLib::getAssetsByFinancialYear($eFinancialYear)->find(fn($eAssetRead) => $eAssetRead->is($eAsset));

		return self::getExcessReintegration($cAsset, $eFinancialYear);

	}

	/** FN et FR de l'exercice comme la liasse les lit, bornés aux fiches `$cAsset` et à leurs cessions. */
	private static function getExcessReintegration(\Collection $cAsset, \financialYear\FinancialYear $eFinancialYear): array {

		$amortizations = AmortizationLib::getByAssets($cAsset, $eFinancialYear);
		$ids = $cAsset->getIds();
		$disposals = array_filter(\taxReturn\FixedAssetLib::getDisposals($eFinancialYear, $amortizations), fn($disposal) => $disposal['type'] === 'asset' and in_array($disposal['asset'], $ids));

		return \taxReturn\FixedAssetLib::getExcessReintegration($amortizations, $eFinancialYear, $disposals);

	}

	/**
	 * La fiche d'un bien sorti pendant un exercice au micro-BA dit le réintégré qu'aucune liasse ne déduit (décidé le
	 * 2026-12-02) : le bien au fiscal plus lent vendu le 31/12/2028, après 233,33 réintégrés de 2024 à 2026. Rien
	 * pour le même bien vendu au réel le 31/12/2026, dont FR déduit le réintégré, ni pour un bien sans réintégré,
	 * 36 mois des deux côtés, vendu au micro-BA.
	 */
	public function testMicroDisposalShowsReintegrated(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears2024To2029(withMicro: TRUE);

		$read = function(array $profile, string $endedDate): array {

			$eAsset = self::asset($this->findFinancialYearByYear('2024'), $profile + [
				'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
			]);

			for($year = 2024; $year < (int)mb_substr($endedDate, 0, 4); $year++) {
				AssetLib::amortizeAll($this->findFinancialYearByYear((string)$year));
			}

			AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => $endedDate, 'amountSold' => 500.0], simulate: FALSE);

			// Ce que la page de la fiche prépare avant de la rendre (`asset/index`)
			$eAsset = AssetLib::getById($eAsset['id']);
			$eFinancialYearDisposal = AssetLib::getDisposalFinancialYear($eAsset);
			AssetLib::prepareSummary($eAsset, $eFinancialYearDisposal);
			$eAsset['eFinancialYearDisposal'] = $eFinancialYearDisposal;

			return [$eAsset['disposalFiscal']['reintegrated'], new AssetUi()->getReintegratedNotDeducted($eAsset)];

		};

		$slower = ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36, 'fiscalDuration' => 60];

		[$reintegrated, $notice] = $read($slower, '2028-12-31');

		$this->assertEquals(233.33, $reintegrated, 'vendu au micro-BA : le réintégré des exercices au réel');
		$this->assertTrue(str_contains($notice, \util\TextUi::money(233.33)), 'vendu au micro-BA : la fiche dit le réintégré qu\'aucune liasse ne déduit, avec son montant');

		[$reintegrated, $notice] = $read($slower, '2026-12-31');

		$this->assertTrue($reintegrated > 0.0, 'vendu au réel : un réintégré, que FR déduit');
		$this->assertEquals('', $notice, 'vendu au réel : rien sur la fiche');

		[$reintegrated, $notice] = $read(['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36, 'fiscalDuration' => 36], '2028-12-31');

		$this->assertEquals([0.0, ''], [$reintegrated, $notice], 'sans réintégré, vendu au micro-BA : rien sur la fiche');

	}

	/**
	 * Le bien au fiscal plus lent passé au micro-BA. 1 200, résiduelle 200, 36 mois en comptabilité et 60 au fiscal, mis
	 * en service le 01/07/2024 ; 2024 à 2026 au réel, 2027 et 2028 au micro-BA, 2029 au réel. Au réel, 600 sont admis
	 * (833,33 comptables moins 233,33 réintégrés en FN : 46,67, 93,33, 93,33). Au micro-BA, les annuités fiscales sont
	 * réputées pratiquées (CGI, art. 64 bis, II) : 240 en 2027 et en 2028, qui comprennent la part du réintégré que le
	 * fiscal aurait rattrapée, et rien ne se déduit à part. Le total admis sur la vie du bien égale sa base
	 * (BOI-BIC-AMT-10-40-10 § 40) : vendu le 31/12/2029, 600 + 480 + 120 de dérogatoire au plan de 2029, valeur nette
	 * fiscale nulle ; vendu le 31/12/2028, 600 + 480, valeur nette fiscale de 120. Ni FN ni FR en 2027 et 2028.
	 */
	public function testMicroSlowerFiscalLifeEqualsBase(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears2024To2029(withMicro: TRUE);

		$profile = ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36, 'fiscalDuration' => 60];

		foreach(['2028-12-31' => [1080.0, 120.0], '2029-12-31' => [1200.0, 0.0]] as $endedDate => [$deducted, $netValue]) {

			$life = $this->microLife($profile, $endedDate);

			$this->assertEquals([$deducted, $netValue, 480.0], [$life['deducted'], $life['netValue'], $life['reputed']], 'vendu le '.$endedDate.' : admis, valeur nette fiscale, réputé');
			$this->assertEquals(
				// Vendu en 2029, la période de sortie dote les 120 du plan au 145, et la sortie les reprend
				($endedDate === '2029-12-31') ? [120.0, 120.0] : [0.0, 0.0],
				[$life['years']['2029']['145 credit'], $life['years']['2029']['145 debit']],
				'vendu le '.$endedDate.' : le journal de 2029 porte ce que le plan dote'
			);
			$this->assertEquals(
				[[47, NULL], [93, NULL], [93, NULL], [NULL, NULL], [NULL, NULL]],
				array_map(fn($year) => [$life['years'][$year]['FN'], $life['years'][$year]['FR']], ['2024', '2025', '2026', '2027', '2028']),
				'vendu le '.$endedDate.' : FN au réel, ni FN ni FR au micro-BA'
			);

		}

	}

	/**
	 * Le profil de la production passé au micro-BA : 12 000, résiduelle 3 000, 60 mois des deux côtés, mis en service le
	 * 01/07/2024, mêmes exercices. Au réel, 6 000 sont admis (4 500 comptables et 1 500 au 145). Au micro-BA, 2 400 réputés
	 * par an, et rien au 145. Vendu le 31/12/2029, 6 000 + 4 800 + 1 200 en 2029 (900 comptables et 300 au 145) : 12 000,
	 * valeur nette fiscale nulle. Vendu le 31/12/2028, 10 800, valeur nette fiscale de 1 200.
	 */
	public function testMicroResidualOnlyLifeEqualsBase(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears2024To2029(withMicro: TRUE);

		$profile = ['value' => 12000.0, 'residualValue' => 3000.0, 'economicDuration' => 60, 'fiscalDuration' => 60];

		foreach(['2028-12-31' => [10800.0, 1200.0], '2029-12-31' => [12000.0, 0.0]] as $endedDate => [$deducted, $netValue]) {

			$life = $this->microLife($profile, $endedDate);

			$this->assertEquals([$deducted, $netValue, 4800.0], [$life['deducted'], $life['netValue'], $life['reputed']], 'vendu le '.$endedDate.' : admis, valeur nette fiscale, réputé');
			$this->assertEquals([300.0, 600.0, 600.0], [$life['years']['2024']['145 credit'], $life['years']['2025']['145 credit'], $life['years']['2026']['145 credit']], 'vendu le '.$endedDate.' : le 145 doté au réel');
			$this->assertEquals([0.0, 0.0, 0.0], [$life['years']['2027']['145 credit'], $life['years']['2027']['145 debit'], $life['years']['2028']['145 credit']], 'vendu le '.$endedDate.' : rien au 145 au micro-BA');

		}

	}

	/**
	 * Le dérogatoire ordinaire passé au micro-BA : 3 000, sans résiduelle, 60 mois en comptabilité et 36 au fiscal, mis en
	 * service le 01/07/2024, mêmes exercices. Le fiscal plus rapide reste constaté au micro-BA : le 145 porte 200, 400 et
	 * 400 au réel, 1 000 en tout, et se reprend de 100 en 2027, l'économique (600) dépassant le fiscal (500), puis de 600
	 * en 2028, sans rien réintégrer, puisque le 145 couvre l'excédent comptable. Le fiscal a tout amorti au 30/06/2027 :
	 * 3 000 admis, valeur nette fiscale nulle, aux deux dates de sortie.
	 */
	public function testMicroFasterFiscalLifeEqualsBase(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears2024To2029(withMicro: TRUE);

		$profile = ['value' => 3000.0, 'residualValue' => 0.0, 'economicDuration' => 60, 'fiscalDuration' => 36, 'isExcess' => TRUE];

		foreach(['2028-12-31', '2029-12-31'] as $endedDate) {

			$life = $this->microLife($profile, $endedDate);

			$this->assertEquals([3000.0, 0.0, 500.0], [$life['deducted'], $life['netValue'], $life['reputed']], 'vendu le '.$endedDate.' : admis, valeur nette fiscale, réputé');
			$this->assertEquals(
				[[100.0, 0.0], [600.0, 0.0]],
				[[$life['plan']['2027']['excessRecovery'], $life['plan']['2027']['reintegrated']], [$life['plan']['2028']['excessRecovery'], $life['plan']['2028']['reintegrated']]],
				'vendu le '.$endedDate.' : la reprise au micro-BA, sans réintégration'
			);
			$this->assertEquals([NULL, NULL, NULL, NULL], [$life['years']['2027']['FN'], $life['years']['2027']['FR'], $life['years']['2028']['FN'], $life['years']['2028']['FR']], 'vendu le '.$endedDate.' : ni FN ni FR au micro-BA');

		}

		$this->assertEquals([1000.0, 100.0, 600.0], [$life['years']['2024']['145 credit'] + $life['years']['2025']['145 credit'] + $life['years']['2026']['145 credit'], $life['years']['2027']['145 debit'], $life['years']['2028']['145 debit']], 'vendu le 31/12/2029 : le 145 doté au réel et repris par les clôtures au micro-BA');

	}

	/**
	 * Les deux profils dont le 145 ne se reprend pas au micro-BA (`Asset::isExcessRecoveryIn()`), mis en service le
	 * 01/01/2027 sur un exercice au micro-BA et vendus le 31/12/2028, à la fin du second : aucun stock de 145, et les
	 * amortissements linéaires sont réputés pratiqués (article 64 bis du CGI ; BOI-BA-BASE-15-20 § 50). La valeur nette
	 * fiscale vaut le prix de revient moins le linéaire de deux ans, sous les quatre régimes : 12 000 moins 2 × 2 400 pour
	 * la seule résiduelle (60 mois des deux côtés, résiduelle 3 000), 1 200 moins 2 × 240 pour le fiscal plus lent
	 * (36 mois en comptabilité, 60 au fiscal, résiduelle 200).
	 */
	public function testMicroServiceNetValueIsCostMinusLinearEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		// Une fiche ne s'acquiert pas dans le futur (acquisitionDate.future) : le test se place après la vente.
		$this->setClock('2029-01-15 12:00:00');

		$this->useYears2024To2029(withMicro: TRUE);

		$profiles = [
			'résiduelle seule' => [['value' => 12000.0, 'residualValue' => 3000.0, 'economicDuration' => 60, 'fiscalDuration' => 60], 4800.0, 7200.0],
			'fiscal plus lent' => [['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36, 'fiscalDuration' => 60], 480.0, 720.0],
		];

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($profiles) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$eFinancialYear2027 = $this->findFinancialYearByYear('2027');
			$eFinancialYear2028 = $this->findFinancialYearByYear('2028');

			foreach($profiles as $name => [$profile, $reputed, $netValue]) {

				// La fiche se saisit en comptabilité complète : au livre des recettes, une fiche n'a pas de plan dérogatoire.
				$this->setRegime($eFinancialYear2027, \financialYear\FinancialYear::ACCOUNTING, TRUE);
				$this->setRegime($eFinancialYear2028, \financialYear\FinancialYear::ACCOUNTING, TRUE);

				$eAsset = self::asset($eFinancialYear2027, $profile + ['acquisitionDate' => '2027-01-01', 'startDate' => '2027-01-01']);

				$this->setRegime($eFinancialYear2027, $accountingMode, $hasVat);
				$this->setRegime($eFinancialYear2028, $accountingMode, $hasVat);

				AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));
				AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2028-12-31', 'amountSold' => 500.0], simulate: FALSE);

				$disposal = \taxReturn\FixedAssetLib::getAssetDisposal(AssetLib::getById($eAsset['id']), $this->findFinancialYearByYear('2028'));

				$this->assertEquals(
					[$reputed, $reputed, $netValue],
					[$disposal['reputed'], $disposal['deducted'], $disposal['netValue']],
					$regime.', '.$name.' : réputé, admis, valeur nette fiscale'
				);

				$excess = $this->readExcessByYear($eAsset);

				$this->assertEquals(
					[0.0, 0.0, 0.0, 0.0],
					[$excess['2027']['145 credit'], $excess['2027']['145 debit'], $excess['2028']['145 credit'], $excess['2028']['145 debit']],
					$regime.', '.$name.' : rien au 145'
				);

			}

		});

	}

	/**
	 * Le plan fiscal plus long que le plan comptable dote le 145 après la fin du plan comptable. 1 200, résiduelle 200,
	 * 36 mois en comptabilité et 60 au fiscal, mis en service le 01/07/2024, 2024 à 2029 au réel. Le plan comptable finit
	 * le 30/06/2027 ; le fiscal dote 80 au 145 en 2028 (cumul fiscal 1 080, cumul comptable 1 000) et 120 en 2029, la
	 * valeur résiduelle en tout. La clôture de 2028 et celle de 2029 écrivent ces dotations sans dotation aux
	 * amortissements, l'aperçu les annonce, et une seconde clôture de 2029 n'écrit rien. Au livre des recettes, rien.
	 */
	public function testExcessAfterEconomicEndClosings(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears2024To2029(withMicro: FALSE);

		$years = ['2024', '2025', '2026', '2027', '2028', '2029'];

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($years) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			// La fiche se saisit en comptabilité complète : au livre des recettes, une fiche n'a pas de plan dérogatoire.
			foreach($years as $year) {
				$this->setRegime($this->findFinancialYearByYear($year), \financialYear\FinancialYear::ACCOUNTING, TRUE);
			}

			$eAsset = self::asset($this->findFinancialYearByYear('2024'), [
				'value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36, 'fiscalDuration' => 60,
				'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
			]);

			foreach($years as $year) {
				$this->setRegime($this->findFinancialYearByYear($year), $accountingMode, $hasVat);
			}

			$preview = [];

			foreach($years as $year) {

				$eFinancialYear = $this->findFinancialYearByYear($year);

				$cAsset = AssetLib::getAssetsByFinancialYear($eFinancialYear)->find(fn($eAssetRead) => $eAssetRead->is($eAsset));
				AmortizationLib::simulate($eFinancialYear, $cAsset);

				$preview[$year] = [];
				foreach($cAsset->first()['operations'] ?? new \Collection() as $eOperation) {
					$preview[$year][] = mb_substr($eOperation['accountLabel'], 0, 3).' '.$eOperation['type'].' '.round($eOperation['amount'], 2);
				}

				AssetLib::amortizeAll($eFinancialYear);

			}

			$eAsset = AssetLib::getById($eAsset['id']);
			$journal = $this->readExcessByYear($eAsset);

			$plan = [];
			foreach($years as $year) {
				$period = $this->findPeriod(AmortizationLib::computeTable($eAsset), $year.'-01-01');
				$plan[$year] = [$isAccounting ? round($period['excessDotation'], 2) : 0.0, $isAccounting ? round($period['excessRecovery'], 2) : 0.0];
			}

			$this->assertEquals(
				$plan,
				array_map(fn($excess) => [$excess['145 credit'], $excess['145 debit']], $journal),
				$regime.' : le 145 du journal suit le plan, année par année'
			);
			$this->assertEquals(
				$isAccounting ? [80.0, 120.0, 200.0] : [0.0, 0.0, 0.0],
				[$journal['2028']['145 credit'], $journal['2029']['145 credit'], round(AmortizationLib::getExcessBalance($eAsset), 2) + 0.0],
				$regime.' : 80 en 2028 et 120 en 2029, la valeur résiduelle au 145'
			);
			$this->assertEquals(
				$isAccounting ? [['145 credit', '687 debit'], ['145 credit', '687 debit']] : [[], []],
				[$this->readAccountsOn($eAsset, '2028'), $this->readAccountsOn($eAsset, '2029')],
				$regime.' : après le plan comptable, la clôture n\'écrit que le dérogatoire'
			);
			$this->assertEquals(
				$isAccounting ? [['687 debit 80', '145 credit 80'], ['687 debit 120', '145 credit 120']] : [[], []],
				[$preview['2028'], $preview['2029']],
				$regime.' : l\'aperçu annonce la dotation au 145 seule'
			);

			$operations = \journal\OperationAsset::model()->whereAsset($eAsset)->count();
			AssetLib::amortizeAll($this->findFinancialYearByYear('2029'));

			$this->assertEquals($operations, \journal\OperationAsset::model()->whereAsset($eAsset)->count(), $regime.' : une seconde clôture de 2029 n\'écrit rien');

		});

	}

	/**
	 * Le même bien vendu après la fin du plan comptable, clôtures faites jusqu'en 2028 (80 au 145). Vendu le 31/12/2029 :
	 * la période de sortie dote 120 au 145, puis la sortie reprend les 200 ; la cession admet 1 000 comptables et 200 de
	 * dérogatoire, la valeur nette fiscale est nulle, et le cadre B reprend ce que le compte reprend. Vendu le 30/06/2029,
	 * dernier jour du plan fiscal : la dernière annuité fiscale (120) couvre 180 jours, et le jour de sortie n'est pas
	 * compté, la période de sortie dote donc 120 × 179 / 180 = 119,33, puis la sortie reprend les 199,33 du 145 ; la
	 * valeur nette fiscale garde 0,67, ce jour non compté.
	 */
	public function testExcessAfterEconomicEndDisposal(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears2024To2029(withMicro: FALSE);

		foreach(['2029-12-31' => [120.0, 200.0, 1200.0, 0.0], '2029-06-30' => [119.33, 199.33, 1199.33, 0.67]] as $endedDate => [$dotation, $recovery, $deducted, $netValue]) {

			$eAsset = self::asset($this->findFinancialYearByYear('2024'), [
				'value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36, 'fiscalDuration' => 60,
				'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
			]);

			foreach(['2024', '2025', '2026', '2027', '2028'] as $year) {
				AssetLib::amortizeAll($this->findFinancialYearByYear($year));
			}

			AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => $endedDate, 'amountSold' => 500.0], simulate: FALSE);

			$eAsset = AssetLib::getById($eAsset['id']);
			$eFinancialYear = $this->findFinancialYearByYear('2029');
			$journal = $this->readExcessByYear($eAsset);
			$disposal = \taxReturn\FixedAssetLib::getAssetDisposal($eAsset, $eFinancialYear);

			$cAsset = AssetLib::getAssetsByFinancialYear($eFinancialYear)->find(fn($eAssetRead) => $eAssetRead->is($eAsset));
			$movement = \taxReturn\ProvisionLib::getExcessMovement($eFinancialYear, AmortizationLib::getByAssets($cAsset, $eFinancialYear)[0]);

			$this->assertEquals(
				[$dotation, $recovery, [], 0.0],
				[$journal['2029']['145 credit'], $journal['2029']['145 debit'], array_values(array_filter($this->readAccountsOn($eAsset, '2029'), fn($account) => in_array($account, ['681 debit', '281 credit']))), round(AmortizationLib::getExcessBalance($eAsset), 2) + 0.0],
				'vendu le '.$endedDate.' : la sortie dote la période au 145 et reprend le solde, sans dotation aux amortissements'
			);
			$this->assertEquals([$dotation, $recovery], [round($movement['dotation'], 2), round($movement['recovery'], 2)], 'vendu le '.$endedDate.' : le cadre B dit ce que le compte porte');
			$this->assertEquals([$deducted, $netValue], [$disposal['deducted'], $disposal['netValue']], 'vendu le '.$endedDate.' : admis et valeur nette fiscale de la cession');

		}

	}

	/**
	 * Le profil de la production, 12 000, résiduelle 3 000, 60 mois des deux côtés, mis en service le 01/07/2024, ne
	 * change pas : son annuité comptable ne s'arrête qu'avec le fiscal. Le 145 reçoit 300, 600, 600, 600 et 600 de 2024
	 * à 2028, puis 300 en 2029, avec la dotation aux amortissements de chaque année.
	 */
	public function testExcessAfterEconomicEndResidualOnly(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->useYears2024To2029(withMicro: FALSE);

		$eAsset = self::asset($this->findFinancialYearByYear('2024'), [
			'value' => 12000.0, 'residualValue' => 3000.0, 'economicDuration' => 60, 'fiscalDuration' => 60,
			'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
		]);

		foreach(['2024', '2025', '2026', '2027', '2028', '2029'] as $year) {
			AssetLib::amortizeAll($this->findFinancialYearByYear($year));
		}

		$journal = $this->readExcessByYear($eAsset);

		$this->assertEquals(
			['2024' => [300.0, 900.0], '2025' => [600.0, 1800.0], '2026' => [600.0, 1800.0], '2027' => [600.0, 1800.0], '2028' => [600.0, 1800.0], '2029' => [300.0, 900.0]],
			array_map(fn($excess) => [$excess['145 credit'], $excess['6811 debit']], $journal),
			'le 145 et la dotation aux amortissements de chaque année'
		);

	}

	/**
	 * Les exercices 2024 à 2029, au réel, ou avec 2027 et 2028 au micro-BA (`$withMicro`).
	 *
	 * F5 porte 2025 clos, 2026 et 2027 ouverts. 2024, 2028 et 2029 copient l'exercice 2027, avec le plan comptable
	 * dupliqué par `AccountLib::duplicateForFinancialYear()` ; 2025 est rouvert et 2027 passe au micro-BA. La fiche doit
	 * être dotée depuis sa mise en service pour que le 145 porte tout son dérogatoire. Tout vit dans la transaction du test.
	 */
	private function useYears2024To2029(bool $withMicro): void {

		$eFinancialYearModel = $this->findFinancialYearByYear('2027');
		$real = $eFinancialYearModel['taxSystem'];

		foreach(['2024' => $real, '2028' => $withMicro ? \financialYear\FinancialYear::MICRO_BA : $real, '2029' => $real] as $year => $taxSystem) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => $year.'-01-01', 'endDate' => $year.'-12-31', 'status' => \financialYear\FinancialYear::OPEN,
				'taxSystem' => $taxSystem, 'incomeTax' => NULL,
				'createdBy' => $this->getUser(),
			] + $eFinancialYearModel->extracts(['plan', 'legalCategory', 'accountingMode', 'accountingType']));

			// Sans build() : les valeurs recopiées de 2027 l'ont passé à sa création, seules les dates changent, et elles
			// ne chevauchent aucun exercice de F5 (startDate.overlap, endDate.overlap).
			\financialYear\FinancialYear::model()->insert($eFinancialYear);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);
			\account\AccountLib::duplicateForFinancialYear($eFinancialYear);

		}

		// Sans build() ni `FinancialYearLib::reopen()`, qui garde la date de clôture : le décor veut 2025 comme un exercice
		// jamais clos, pour y doter la fiche.
		\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);
		if($withMicro) {
			// Sans build() : taxSystem.operations juge le changement de régime sur les écritures de l'exercice, et le décor
			// pose le micro-BA avant toute dotation de la fiche, l'impôt vidé comme incomeTax.micro le demande.
			\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear('2027'), ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'incomeTax' => NULL]);
		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * La vie d'un bien mis en service le 01/07/2024 sur les exercices de `useYears2024To2029()` : clôtures jusqu'à l'exercice
	 * qui précède la sortie, sortie au prix de 500 à `$endedDate`, puis ce que la cession admet
	 * (`FixedAssetLib::getAssetDisposal()`), FN et FR de chaque exercice (`getExcessReintegration()`), le 145 que chaque
	 * année du journal dote et reprend, et le plan de chaque exercice.
	 */
	private function microLife(array $profile, string $endedDate): array {

		$eAsset = self::asset($this->findFinancialYearByYear('2024'), $profile + [
			'acquisitionDate' => '2024-07-01', 'startDate' => '2024-07-01',
		]);

		$endYear = (int)mb_substr($endedDate, 0, 4);

		for($year = 2024; $year < $endYear; $year++) {
			AssetLib::amortizeAll($this->findFinancialYearByYear((string)$year));
		}

		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => $endedDate, 'amountSold' => 500.0], simulate: FALSE);

		$eAsset = AssetLib::getById($eAsset['id']);

		$disposal = \taxReturn\FixedAssetLib::getAssetDisposal($eAsset, $this->findFinancialYearByYear((string)$endYear));

		$years = [];

		foreach(['2024', '2025', '2026', '2027', '2028', '2029'] as $year) {

			$eFinancialYear = $this->findFinancialYearByYear($year);
			$cAsset = AssetLib::getAssetsByFinancialYear($eFinancialYear)->find(fn($eAssetRead) => $eAssetRead->is($eAsset));
			$excess = self::getExcessReintegration($cAsset, $eFinancialYear);

			$years[$year] = ['FN' => $excess['reintegrated'], 'FR' => $excess['deducted']];

		}

		foreach($this->readExcessByYear($eAsset) as $year => $excess) {
			$years[$year] = $excess + $years[$year];
		}

		$plan = [];

		foreach(AmortizationLib::computeTable($eAsset) as $period) {
			$plan[mb_substr($period['financialYear']['startDate'], 0, 4)] = [
				'excessRecovery' => round($period['excessRecovery'], 2),
				'reintegrated' => round($period['reintegrated'], 2),
				'reintegratedDeducted' => round($period['reintegratedDeducted'], 2),
			];
		}

		return [
			'deducted' => $disposal['deducted'],
			'netValue' => $disposal['netValue'],
			'reputed' => $disposal['reputed'],
			'years' => $years,
			'plan' => $plan,
		];

	}

	/**
	 * Le 145 que le journal porte pour la fiche, au crédit et au débit, par année de 2024 à 2029, et les écritures de
	 * dotation aux amortissements (6811 au débit) de la même année.
	 */
	private function readExcessByYear(Asset $eAsset): array {

		$years = array_fill_keys(['2024', '2025', '2026', '2027', '2028', '2029'], ['145 credit' => 0.0, '145 debit' => 0.0, '6811 debit' => 0.0]);

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount', 'date']])
			->whereAsset($eAsset)
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];
			$year = mb_substr($eOperation['date'], 0, 4);

			if(str_starts_with($eOperation['accountLabel'], (string)\account\AccountSetting::EXCESS_AMORTIZATION_CLASS)) {
				$key = '145 '.$eOperation['type'];
			} else if(str_starts_with($eOperation['accountLabel'], '6811') and $eOperation['type'] === \journal\OperationElement::DEBIT) {
				$key = '6811 debit';
			} else {
				continue;
			}

			$years[$year][$key] = round($years[$year][$key] + (float)$eOperation['amount'], 2);

		}

		return $years;

	}

	/** Les comptes (trois premiers chiffres) et le sens des écritures de la fiche datées de l'année, triés. */
	private function readAccountsOn(Asset $eAsset, string $year): array {

		$accounts = [];

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'date']])
			->whereAsset($eAsset)
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {
			if(str_starts_with($eOperationAsset['operation']['date'], $year)) {
				$accounts[] = mb_substr($eOperationAsset['operation']['accountLabel'], 0, 3).' '.$eOperationAsset['operation']['type'];
			}
		}

		sort($accounts);

		return $accounts;

	}

	/** Le bien au fiscal plus lent entré dans le logiciel avec 30 de dérogatoire au 145. */
	private function assetWithOpeningExcess(\financialYear\FinancialYear $eFinancialYear): Asset {

		$eAsset = self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
		// Sans build() : le dérogatoire repris se saisit à la reprise d'une fiche, que ce décor n'a pas, il est posé tel quel.
		Asset::model()->update($eAsset, ['excessAmortization' => 30.0, 'excessRecovery' => 0.0]);

		return AssetLib::getById($eAsset['id']);

	}

	/** La ligne de la fiche au registre de l'exercice, lue comme le registre la lit. */
	private function readRegisterRow(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		foreach(AmortizationLib::getByFinancialYear($eFinancialYear, 'asset') as $row) {
			if($row['id'] === $eAsset['id']) {
				return $row;
			}
		}

		$this->assertTrue(FALSE, 'la fiche '.$eAsset['id'].' figure au registre');

		return [];

	}

	/** Les dotations, les reprises et la réintégration d'un plan, sommées au centime. */
	private function sumExcess(array $table): array {

		$sums = [0.0, 0.0, 0.0];

		foreach($table as $period) {
			$sums[0] = round($sums[0] + ($period['excessDotation'] ?? 0), 2);
			$sums[1] = round($sums[1] + ($period['excessRecovery'] ?? 0), 2);
			$sums[2] = round($sums[2] + $period['reintegrated'], 2);
		}

		return $sums;

	}

	/**
	 * Le régime ne change pas en cours d'exercice dans le produit : le cas le pose à chaque tour, comme
	 * `DisposalFiscalPlanTest::setRegime()`. FinancialYearLib mémoïse les exercices, d'où la purge.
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

	/**
	 * Les montants écrits pour la fiche, par compte et par sens. La charge et le produit du dérogatoire se lisent par les
	 * constantes de compte du plan (`AccountSetting`), que le cas suit sans les juger.
	 */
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
