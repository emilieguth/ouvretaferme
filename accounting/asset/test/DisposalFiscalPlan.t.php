<?php
namespace asset;

/**
 * La dotation de la période de sortie d'un bien à plan fiscal linéaire, sur chacun de ses deux plans
 * (`AmortizationLib::computeAmortizationUntil()`). Quand le plan fiscal diffère de l'économique, par la base
 * (valeur résiduelle, BOI-BIC-AMT-10-30-20 § 20, comme `ResidualExcessTest`), par la durée, par le mode
 * (dégressif économique) ou par une dépréciation, que le plan fiscal ignore, l'écart de la période se dote en
 * dérogatoire au crédit du 145, que la sortie reprend en entier. Le tableau de la fiche, sa valeur nette
 * fiscale, le panneau Céder et le journal le disent ensemble.
 *
 * Sur F5, exercice 2026 ouvert : chaque fiche sort le 30/06/2026, soit 179 jours d'une année commerciale de 360
 * depuis le 01/01/2026. Montants posés à la main dans chaque cas.
 *
 * Lancement : dev/test package=asset file=DisposalFiscalPlan
 */
class DisposalFiscalPlanTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	private const ENDED_DATE = '2026-06-30';

	/** Valeur résiduelle de 200, mise en service dans l'outil le 01/01/2026, vendue 1 000. */
	public function testResidualInToolSold(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
		]);

		$this->assertDisposal($eFinancialYear, $eAsset, 1000.0, [
			// (1 200 − 200) / 5 × 179 / 360
			'economic' => 99.44,
			// 1 200 / 5 × 179 / 360
			'fiscal' => 119.33,
			// 119,33 − 99,44
			'excessDotation' => 19.89,
			// seul le 145 de la période, crédité par la sortie
			'excessRecovery' => 19.89,
			// 1 200 − 99,44, et 1 000 − 1 100,56
			'netValue' => 1100.56,
			'result' => -100.56,
			// 1 200 − 99,44 − 19,89, et 1 000 − 1 080,67
			'fiscalNetValue' => 1080.67,
			'fiscalResult' => -80.67,
		]);

	}

	/** La même, reprise au 01/01/2026 après deux annuités : cumul 400, dérogatoire repris 80, vendue 700. */
	public function testResidualResumedSold(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 400.0,
		]);

		// (240 − 200) × 2
		$this->assertEquals(80.0, (float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery'], 'la fiche entre avec deux années de dérogatoire');

		$this->assertDisposal($eFinancialYear, $eAsset, 700.0, [
			'economic' => 99.44,
			'fiscal' => 119.33,
			'excessDotation' => 19.89,
			// 80 + 19,89
			'excessRecovery' => 99.89,
			// 1 200 − 400 − 99,44, et 700 − 700,56
			'netValue' => 700.56,
			'result' => -0.56,
			// 1 200 − 480 − 119,33, et 700 − 600,67
			'fiscalNetValue' => 600.67,
			'fiscalResult' => 99.33,
		]);

	}

	/** Sans valeur résiduelle, 60 mois en comptabilité et 36 en fiscal, mise en service le 01/01/2026, vendue 1 000. */
	public function testShorterFiscalDurationSold(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'fiscalDuration' => 36,
		]);

		$this->assertTrue($eAsset['isExcess'], 'la durée fiscale plus courte ouvre le dérogatoire');

		$this->assertDisposal($eFinancialYear, $eAsset, 1000.0, [
			// 1 200 / 5 × 179 / 360
			'economic' => 119.33,
			// 1 200 / 3 × 179 / 360
			'fiscal' => 198.89,
			// 198,89 − 119,33
			'excessDotation' => 79.56,
			'excessRecovery' => 79.56,
			// 1 200 − 119,33, et 1 000 − 1 080,67
			'netValue' => 1080.67,
			'result' => -80.67,
			// 1 200 − 198,89, et 1 000 − 1 001,11
			'fiscalNetValue' => 1001.11,
			'fiscalResult' => -1.11,
		]);

	}

	/**
	 * Dégressif sur 120 mois en comptabilité, linéaire sur 36 en fiscal, mis en service le 01/01/2026, vendu 1 000.
	 * Le dégressif compte les mois entiers et exclut celui de la cession, le linéaire compte les jours.
	 */
	public function testDegressiveEconomicLinearFiscalSold(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'economicMode' => Asset::DEGRESSIVE,
			'economicDuration' => 120,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 36,
		]);

		$this->assertTrue($eAsset['isExcess'], 'la durée fiscale plus courte ouvre le dérogatoire');

		$this->assertDisposal($eFinancialYear, $eAsset, 1000.0, [
			// 1 200 × 10 % × 2,25 × 5 / 12, janvier à mai
			'economic' => 112.5,
			// 1 200 / 3 × 179 / 360
			'fiscal' => 198.89,
			// 198,89 − 112,50
			'excessDotation' => 86.39,
			'excessRecovery' => 86.39,
			// 1 200 − 112,50, et 1 000 − 1 087,50
			'netValue' => 1087.5,
			'result' => -87.5,
			// 1 200 − 198,89, et 1 000 − 1 001,11
			'fiscalNetValue' => 1001.11,
			'fiscalResult' => -1.11,
		]);

	}

	/**
	 * Bien de 1 000 sur 60 mois, mis en service le 01/01/2024, repris au 01/01/2026 avec un cumul de 400, déprécié de
	 * 100 sur 2025, vendu 450. Le plan économique repart de 500 sur les 36 mois restants, le fiscal ignore la
	 * dépréciation et garde 200 par an. La période de sortie transfère l'écart des deux annuités du 29 au 28 (avis
	 * CNC 2006-12), et le comptable rejoint le fiscal sans dérogatoire. La sortie passe au 657 la valeur moins les
	 * amortissements, transfert compris, et reprend au 7816 ce qui reste au 29. Avant, l'écart allait au 145 et
	 * déduisait la dépréciation une seconde fois.
	 */
	public function testDepreciatedSoldDuringYear(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1000.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 400.0,
		]);

		\user\ConnectionLib::setOnline($this->getUser());

		// Sans build() : le formulaire de dépréciation n'accepte plus de saisie sur l'exercice clos que le décor vise,
		// et borne le montant par une valeur à la clôture que le décor pose lui-même.
		DepreciationLib::create(new Depreciation([
			'asset' => AssetLib::getById($eAsset['id']),
			'financialYear' => $eFinancialYearClosed,
			'amount' => 100.0,
			'type' => Depreciation::NORMAL,
			'way' => Depreciation::DOTATION,
			'reason' => 'Décor',
		]));

		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertFalse($eAsset['isExcess'], 'la dépréciation n\'ouvre pas le dérogatoire');

		$this->assertDisposal($eFinancialYear, $eAsset, 450.0, [
			// (1 000 − 400 − 100) / 3 = 166,67 par an, × 179 / 360
			'economic' => 82.87,
			// 1 000 / 5 × 179 / 360
			'fiscal' => 99.44,
			// Le transfert de 99,44 − 82,87 = 16,57 porte le comptable au fiscal
			'excessDotation' => 0.0,
			'excessRecovery' => 0.0,
			// 1 000 − 400 − 82,87 − 100, et 450 − 417,13 : le transfert passe du 29 au 28 sans changer la valeur nette
			'netValue' => 417.13,
			'result' => 32.87,
			// 1 000 − 400 − 99,44, et 450 − 500,56
			'fiscalNetValue' => 500.56,
			'fiscalResult' => -50.56,
		], depreciation: 100.0, transfer: 16.57);

	}

	/**
	 * Valeur résiduelle de 200, 36 mois en comptabilité et 60 en fiscal, mise en service le 01/01/2026, vendue 1 000 : le
	 * fiscal amortit moins vite que la comptabilité, et le 145 de la fiche n'a jamais rien reçu. La sortie n'y reprend
	 * rien (`AmortizationLib::getExcessAvailableOnDisposal()`). La valeur nette fiscale ne retranche que l'amortissement
	 * fiscal, admis en déduction : l'excédent comptable se réintègre (`AmortizationLib::getReintegrated()`).
	 */
	public function testSlowerFiscalDurationSold(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
			'economicDuration' => 36,
		]);

		$this->assertTrue($eAsset['isExcess'], 'la valeur résiduelle ouvre le dérogatoire');

		$this->assertSlowerFiscalDisposal($eAsset, self::ENDED_DATE, 1000.0, [
			// (1 200 − 200) / 3 × 179 / 360
			'economic' => 165.74,
			// 1 200 / 5 × 179 / 360
			'fiscal' => 119.33,
			// aucune écriture au 145 avant la sortie
			'excessBefore' => 0.0,
			// 1 200 − 165,74
			'netValue' => 1034.26,
			// 1 000 − 1 034,26
			'result' => -34.26,
			// 1 200 − 119,33 : l'excédent de 46,41 que le 145 ne reprend pas n'est pas admis en déduction
			'fiscalNetValue' => 1080.67,
			// 1 000 − 1 080,67
			'fiscalResult' => -80.67,
		]);

	}

	/**
	 * Le même bien, doté par la clôture de 2026 (333,33 en comptabilité, 240 au fiscal), puis vendu 600 le 30/06/2027.
	 * Cette clôture ne reprend rien au 145, qu'aucune dotation n'a crédité (`AmortizationLib::computeTheoricTable()`), et
	 * réintègre l'excédent de 93,33 hors comptabilité : la sortie trouve le 145 à zéro et n'y écrit rien. Le 145 débiteur
	 * d'une clôture d'avant la borne est le cas de `testTaxReturnDisposalExcessDebited()`.
	 */
	public function testSlowerFiscalDurationExcessDebitedSold(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
			'economicDuration' => 36,
		]);

		AmortizationLib::amortize($eFinancialYear, AssetLib::getById($eAsset['id']), endDate: NULL, eJournalCode: \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN), simulate: FALSE);

		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertSlowerFiscalDisposal($eAsset, '2027-06-30', 600.0, [
			// 1 000 / 3 × 179 / 360
			'economic' => 165.74,
			// 1 200 / 5 × 179 / 360
			'fiscal' => 119.33,
			// La clôture de 2026 ne reprend pas l'écart de 333,33 − 240 sur un 145 vide
			'excessBefore' => 0.0,
			// 1 200 − 333,33 − 165,74
			'netValue' => 700.93,
			// 600 − 700,93
			'result' => -100.93,
			// 1 200 − 240 − 119,33 : seuls les amortissements fiscaux de 2026 et de la période sont admis en déduction,
			// l'excédent comptable de 93,33 puis de 46,41 se réintègre
			'fiscalNetValue' => 840.67,
			// 600 − 840,67
			'fiscalResult' => -240.67,
		]);

	}

	/**
	 * Le bien de `testSlowerFiscalDurationSold` sous les quatre régimes : la sortie n'écrit rien au 145, et la plus-value
	 * fiscale part de 1 200 moins l'amortissement fiscal de la période, 119,33, que l'exercice soit au réel ou au livre
	 * des recettes, où il est l'amortissement linéaire réputé.
	 */
	public function testSlowerFiscalDurationSoldEachRegime(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// La fiche se saisit en comptabilité complète : au livre des recettes, une fiche n'a pas de plan dérogatoire.
			$this->setRegime($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = self::asset($this->findFinancialYearByYear('2026'), [
				'value' => 1200.0,
				'residualValue' => 200.0,
				'economicDuration' => 36,
			]);

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eFinancialYearRegime = $this->findFinancialYearByYear('2026');

			AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->input(1000.0), simulate: FALSE);

			$journal = $this->readJournal($eAsset);

			$eAssetSheet = AssetLib::getById($eAsset['id']);
			AssetLib::prepareSummary($eAssetSheet, $eFinancialYearRegime);

			$this->assertEquals(
				[0.0, 0.0, 1080.67, -80.67],
				[$journal['145 credit'], $journal['145 debit'], $eAssetSheet['disposalFiscal']['netValue'], $eAssetSheet['disposalFiscal']['result']],
				$regime.' : aucune écriture au 145, valeur nette fiscale 1 200 − 119,33 et résultat fiscal 1 000 − 1 080,67'
			);

		});

	}

	/**
	 * Le bien à seule valeur résiduelle, cédé pour moitié le 30/06/2026 (`AssetLib::disposePartially()`) : la sortie
	 * reprend au 145 la part cédée de son solde (`recoverExcess()`), et la ligne de la sortie du tableau dit le même
	 * montant, lu au journal de la fiche cédée.
	 */
	public function testResidualPartlySoldRecovery(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0]);
		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), ['disposedValue' => '600'] + $this->input(500.0), sale: FALSE);

		$journal = $this->readJournal($eAsset);

		$eAssetSheet = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetSheet, $this->findFinancialYearByYear('2026'));

		$this->assertEquals(
			// 19,89 × 600 / 1 200
			[9.95, 9.95],
			[$journal['145 debit'], $eAssetSheet['excessRecoveredOnDisposal']],
			'la ligne de la sortie reprend la part cédée, comme le journal'
		);

	}

	/**
	 * Le bien au fiscal plus lent entré avec 30 au 145, sinistré pour moitié le 30/06/2026, l'indemnité accordée le
	 * 10/02/2027 : le cadre E de 2027 lit sa part sortie (`AssetLib::getPartialDisposalProjection()`), dont le solde du
	 * 145 se calcule sur le dérogatoire repris ramené à la moitié, et non sur celui de la fiche entière. L'excédent
	 * comptable de la période de sortie que ce solde ne couvre pas se réintègre.
	 */
	public function testPartlyLostIndemnityAfterDisposal(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = $this->assetWithOpeningExcess($eFinancialYear);
		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), ['disposedValue' => '600', 'disposalReason' => Asset::LOSS, 'endedDate' => self::ENDED_DATE, 'amountSold' => '500', 'indemnityDate' => '2027-02-10'], sale: FALSE);
		// La date d'accord n'est posée par la sortie qu'au chemin web ; le décor la fixe telle qu'il l'éprouve.
		Asset::model()->update(AssetLib::getById($eAsset['id']), ['indemnityDate' => '2027-02-10']);

		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');
		$disposals = \taxReturn\FixedAssetLib::getDisposals($eFinancialYear2027, AmortizationLib::getByFinancialYear($eFinancialYear2027, 'asset'));
		$disposal = array_values(array_filter($disposals, fn(array $disposal) => $disposal['asset'] === $eAsset['id']))[0];

		$this->assertEquals(
			// 15 au 145 pour la moitié ; l'excédent de la période de sortie qui le dépasse, réintégré
			[8.2, 0.0, -8.2],
			[$disposal['reintegrated'], $disposal['excessRemaining'], $disposal['excess']],
			'la part sortie lit son propre solde du 145'
		);

	}

	/**
	 * Le même bien cédé pour moitié le 30/06/2026 : la fiche calcule son plan, puis sa cession au cadre E
	 * (`FixedAssetLib::getAssetDisposal()`) sur la même instance. La part sortie ne reprend pas le solde du 145 que
	 * le plan de la fiche entière a gardé.
	 */
	public function testPartlySoldAfterPlan(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = $this->assetWithOpeningExcess($eFinancialYear);
		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), ['disposedValue' => '600'] + $this->input(500.0), sale: FALSE);

		$eAssetSheet = AssetLib::getById($eAsset['id']);
		AmortizationLib::computeTable($eAssetSheet);

		$disposal = \taxReturn\FixedAssetLib::getAssetDisposal($eAssetSheet, $this->findFinancialYearByYear('2026'));

		$this->assertEquals(
			[8.2, 0.0, -8.2],
			[$disposal['reintegrated'], $disposal['excessRemaining'], $disposal['excess']],
			'la cession lit le solde de la part sortie, pas celui que le plan a gardé'
		);

	}

	/** Le bien au fiscal plus lent entré dans le logiciel avec 30 de dérogatoire au 145. */
	private function assetWithOpeningExcess(\financialYear\FinancialYear $eFinancialYear): Asset {

		$eAsset = self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
		// Le dérogatoire repris se saisit à la reprise d'une fiche, que ce décor n'a pas : il est posé tel quel.
		Asset::model()->update($eAsset, ['excessAmortization' => 30.0, 'excessRecovery' => 0.0]);

		return $eAsset;

	}

	/**
	 * Le registre de l'exercice calcule le plan de chaque fiche, et celui d'une fiche sortie au fiscal plus lent lit le
	 * solde du 145 à la veille de sa sortie (`AmortizationLib::fillExcessOperations()`) : une seule lecture pour
	 * toutes les fiches, autant de requêtes pour une fiche sortie que pour trois.
	 */
	public function testRegisterQueriesSlowerFiscalSold(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$countRegister = function(int $sold) use($eFinancialYear): int {

			for($i = 0; $i < $sold; $i++) {
				$eAsset = self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
				AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->input(1000.0), simulate: FALSE);
			}

			$eFinancialYearRead = $this->findFinancialYearByYear('2026');

			return $this->countQueries(fn() => AmortizationLib::getByFinancialYear($eFinancialYearRead, 'asset'));

		};

		$queriesOne = $countRegister(1);
		$queriesThree = $countRegister(2);

		$this->assertEquals($queriesOne, $queriesThree, 'autant de requêtes pour une fiche sortie que pour trois');

	}

	/**
	 * L'aperçu de la cession (`calculateDispose`) n'écrit rien : la fiche que la page a lue porte déjà ses
	 * amortissements, et la sortie simulée, totale ou partielle, ne la relit pas (`AssetLib::dispose()`,
	 * `getAmortizationAtDisposal()`). Le relevé des requêtes (`Database::getStatements()`) ne garde que celles qui
	 * sont rejouées : la lecture des amortissements de la fiche ne doit pas y paraître. Une fiche neuve par cas, pour
	 * que sa lecture ne soit pas déjà au relevé. Au livre des recettes, la sortie totale n'écrit aucune OD, mais la
	 * partielle lit encore le cumul.
	 *
	 * Les dépréciations à reprendre se lisent de même sur la collection de la fiche, jamais par
	 * `DepreciationLib::getByAsset()` : sa requête est jouée une fois avant la sortie, pour que le relevé
	 * la garde si la sortie la rejoue.
	 */
	public function testDisposalSimulationReadsTheAssetOnceEachRegime(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			foreach(['totale' => NULL, 'partielle' => 600.0] as $case => $disposedValue) {

				$this->setRegime($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, TRUE);

				$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);

				$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

				\Database::setServerTiming(TRUE);

				try {

					$eAssetRead = AssetLib::getById($eAsset['id']);

					DepreciationLib::getByAsset($eAssetRead);

					if($disposedValue === NULL) {
						AssetLib::dispose($eAssetRead, $this->input(1000.0), simulate: TRUE);
					} else {
						AssetLib::disposePartially($eAssetRead, $disposedValue, $this->input(500.0), simulate: TRUE);
					}

					$statements = \Database::getStatements();

				} finally {
					\Database::setServerTiming(FALSE);
				}

				$replayed = array_filter($statements, fn(array $statement) => preg_match('/`assetAmortization`.*`asset` IN \('.$eAsset['id'].'\)/s', $statement['statement']) === 1);

				$this->assertEquals([], array_column($replayed, 'executions'), $regime.', sortie '.$case.' simulée : les amortissements de la fiche se lisent une fois');

				$replayedDepreciation = array_filter($statements, fn(array $statement) => preg_match('/`assetDepreciation`.*`asset` = '.$eAsset['id'].'\b/s', $statement['statement']) === 1);

				$this->assertEquals([], array_column($replayedDepreciation, 'executions'), $regime.', sortie '.$case.' simulée : les dépréciations de la fiche ne se relisent pas');

			}

		});

	}

	/**
	 * Le panneau Céder et son aperçu lisent la fiche une fois : l'élément des actions (`$data->e`) est la fiche que
	 * la page vient de lire (`asset/index.p.php`, `getElement()`), et non une seconde lecture par `getById()`. Une
	 * mise au rebut, qui ne demande ni montant ni dotation de sortie à l'aperçu, ne lit rien d'autre de la fiche. Une
	 * fiche neuve par page, pour que sa lecture ne soit pas déjà au relevé.
	 */
	public function testDisposalPanelReadsTheAssetOnce(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eUser = $this->getUser();
		\user\ConnectionLib::setOnline($eUser);

		// La page demande le droit de consulter la comptabilité, que le cas ne juge pas : un membre qui le tient, posé
		// dans le cache de `MemberLib` pour que le droit se lise par la chaîne du produit.
		$memberCache = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cMemberInitial = $memberCache->getValue();

		$memberCache->setValue(NULL, [$eUser['id'] => new \Collection([$this->eStructure['id'] => new \structure\Member([
			'structure' => $this->eStructure['id'],
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => \structure\Role::FULL,
				'accountingAnalyze' => FALSE,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		])])] + $cMemberInitial);

		$pages = [
			'le panneau' => fn(Asset $eAsset) => $this->runPage('dispose', 'GET', ['id' => $eAsset['id']]),
			'l\'aperçu d\'une mise au rebut' => fn(Asset $eAsset) => $this->runPage('calculateDispose', 'POST', [
				'id' => $eAsset['id'],
				'disposalReason' => Asset::SCRAPPING,
				'endedDate' => self::ENDED_DATE,
				'amountSold' => '',
			]),
		];

		try {

			foreach($pages as $page => $run) {

				$eAsset = self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);

				\Database::setServerTiming(TRUE);

				try {
					$action = $run($eAsset);
					$statements = \Database::getStatements();
				} finally {
					\Database::setServerTiming(FALSE);
				}

				$this->assertEquals(\ViewAction::class, get_class($action), $page.' : la page s\'affiche');

				$replayed = array_filter($statements, fn(array $statement) => preg_match('/`assetAmortization`.*`asset` IN \('.$eAsset['id'].'\)/s', $statement['statement']) === 1);

				$this->assertEquals([], array_column($replayed, 'executions'), $page.' : les amortissements de la fiche se lisent une fois');

			}

		} finally {
			$memberCache->setValue(NULL, $cMemberInitial);
		}

	}

	/** La page exécutée pour de vrai (`Page::execute()`), avec la requête qu'un navigateur aurait posée. */
	private function runPage(string $action, string $method, array $input): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		$input = array_map(fn(mixed $value) => (string)$value, $input) + ['structure' => (string)static::STRUCTURE];

		$_GET = ($method === 'GET') ? $input : [];
		$_POST = ($method === 'POST') ? $input : [];
		$_REQUEST = $input;

		ob_start();

		try {
			\Page::execute([['asset/index', $action, [], NULL]], new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		throw new \Exception('asset/index:'.$action.' n\'a levé aucune action');

	}

	/**
	 * La cession au cadre E (`FixedAssetLib::getAssetDisposal()`), que le détail de la liasse affiche ligne à ligne :
	 * l'excédent comptable que le 145 ne reprend pas se réintègre (BOI-BIC-AMT-10-40-10 § 40) et se rend à part
	 * (`reintegrated`), le dérogatoire du registre aussi (`excessRemaining`), et `excess`, que les totaux lisent, est
	 * leur différence. Les deux profils sortent le 30/06/2026 : le bien au fiscal plus lent, et le bien à seule valeur
	 * résiduelle, sans part réintégrée.
	 */
	public function testTaxReturnDisposal(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAssetSlower = self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
		AssetLib::dispose(AssetLib::getById($eAssetSlower['id']), $this->input(1000.0), simulate: FALSE);

		$this->assertEquals(
			// (1 200 − 200) / 3 × 179 / 360 ; 165,74 − 119,33 que le 145 ne reprend pas ; aucun dérogatoire ; 1 200 − 119,33
			[165.74, 46.41, 0.0, -46.41, 1080.67],
			$this->readTaxReturnDisposal($eAssetSlower, $eFinancialYear),
			'le fiscal plus lent : l\'excédent comptable réintégré à part, aucun dérogatoire'
		);

		$eAssetResidual = self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0]);
		AssetLib::dispose(AssetLib::getById($eAssetResidual['id']), $this->input(1000.0), simulate: FALSE);

		$this->assertEquals(
			// (1 200 − 200) / 5 × 179 / 360 ; aucune part réintégrée ; 119,33 − 99,44
			[99.44, 0.0, 19.89, 19.89, 1080.67],
			$this->readTaxReturnDisposal($eAssetResidual, $eFinancialYear),
			'la seule valeur résiduelle : le dérogatoire, sans part réintégrée'
		);

	}

	/**
	 * Le bien au fiscal plus lent, 2026 tenu au livre des recettes, vendu le 30/06/2026 : l'amortissement réputé
	 * remplace l'économique de 2026 (`FixedAssetLib::getReputed()`), et avec lui l'excédent qu'il aurait réintégré. Le
	 * détail ne réintègre rien et ne porte aucun dérogatoire ; la valeur nette fiscale retranche les seuls réputés.
	 */
	public function testTaxReturnDisposalReputed(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->setRegime($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, TRUE);

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);

		$this->setRegime($eFinancialYear, \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->input(1000.0), simulate: FALSE);

		$disposal = \taxReturn\FixedAssetLib::getAssetDisposal(AssetLib::getById($eAsset['id']), $this->findFinancialYearByYear('2026'));

		$this->assertEquals(
			// 1 200 / 5 × 179 / 360 réputés, l'économique de 2026 remplacé ; 1 200 − 119,33
			[119.33, 0.0, 0.0, 0.0, 0.0, 1080.67],
			[$disposal['reputed'], $disposal['economic'], $disposal['reintegrated'], $disposal['excessRemaining'], $disposal['excess'], $disposal['netValue']],
			'la période réputée ne réintègre rien, et rien ne paraît deux fois'
		);

	}

	/**
	 * Le bien au fiscal plus lent doté par la clôture de 2026, vendu le 30/06/2027, dont la clôture a repris 93,33 au 145
	 * sans dotation avant elle, comme le faisait le code d'avant la borne de la reprise : le décor pose cette reprise à
	 * la main (`writeRecoveryBeforeBound()`), le code ne l'écrit plus.
	 */
	public function testTaxReturnDisposalExcessDebited(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
		AmortizationLib::amortize($eFinancialYear, AssetLib::getById($eAsset['id']), endDate: NULL, eJournalCode: \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN), simulate: FALSE);
		$this->writeRecoveryBeforeBound($eFinancialYear, $eAsset, 93.33);
		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['endedDate' => '2027-06-30'] + $this->input(600.0), simulate: FALSE);

		$this->assertEquals(
			// 333,33 + 165,74 ; seuls les 165,74 − 119,33 de la période de sortie se réintègrent, l'excédent de 2026 étant
			// passé par le 145 ; le 145 débiteur tel que le journal le porte ; 1 200 − (499,07 − 46,41) − (−93,33)
			[499.07, 46.41, -93.33, -139.74, 840.67],
			$this->readTaxReturnDisposal($eAsset, $this->findFinancialYearByYear('2027')),
			'le dérogatoire débiteur lu au journal, la réintégration limitée à la période de sortie, la même valeur nette fiscale'
		);

	}

	/** Ce que le détail de la cession affiche : économique, réintégré, dérogatoire du registre, leur `excess`, valeur nette fiscale. */
	private function readTaxReturnDisposal(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		$disposal = \taxReturn\FixedAssetLib::getAssetDisposal(AssetLib::getById($eAsset['id']), $eFinancialYear);

		return [$disposal['economic'], $disposal['reintegrated'], $disposal['excessRemaining'], $disposal['excess'], $disposal['netValue']];

	}

	/**
	 * Le bien au fiscal plus rapide repris de `testShorterFiscalDurationResumedSold`, sous les quatre régimes de
	 * l'exercice de sortie. Au réel, la période reprend 119,33 au 145 et la sortie le reste, 360,67, que le tableau
	 * montre sur la ligne de la sortie. Au livre des recettes la sortie n'écrit rien (`AssetLib::dispose()`). La valeur
	 * nette fiscale est nulle partout : le plan fiscal de 36 mois depuis le 01/01/2023 est soldé à la sortie.
	 */
	public function testShorterFiscalDurationResumedSoldEachRegime(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$this->setRegime($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = self::asset($this->findFinancialYearByYear('2026'), [
				'value' => 1200.0,
				'fiscalDuration' => 36,
				'acquisitionDate' => '2023-01-01',
				'startDate' => '2023-01-01',
				'resumeDate' => $eFinancialYear['startDate'],
				'economicAmortization' => 720.0,
			]);

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eFinancialYearRegime = $this->findFinancialYearByYear('2026');

			AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->input(1000.0), simulate: FALSE);

			$journal = $this->readJournal($eAsset);

			$eAssetSheet = AssetLib::getById($eAsset['id']);
			AssetLib::prepareSummary($eAssetSheet, $eFinancialYearRegime);

			$this->assertEquals(
				// 119,33 de la période, puis 480 − 119,33 ; rien au livre des recettes
				$isAccounting ? [480.0, 360.67, 0.0, 1000.0] : [0.0, 0.0, 0.0, 1000.0],
				[$journal['145 debit'], $eAssetSheet['excessRecoveredOnDisposal'], $eAssetSheet['disposalFiscal']['netValue'], $eAssetSheet['disposalFiscal']['result']],
				$regime.' : reprises au 145, ligne de la sortie, valeur nette fiscale 1 200 − 1 200 et résultat fiscal 1 000'
			);

		});

	}

	/**
	 * Le bien de `testShorterFiscalDurationSoldNextYear` (60 mois en comptabilité, 12 au fiscal, 2026 ouvert et non doté),
	 * vendu 1 000 le 30/06/2027 sous les quatre régimes de 2027. Au réel, la sortie dote d'abord 2026 (240, et 960 au
	 * 145), la période reprend 119,33 et la sortie le reste, 840,67. Au livre des recettes la sortie n'écrit rien.
	 */
	public function testShorterFiscalDurationSoldNextYearEachRegime(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYearNext = $this->findFinancialYearByYear('2027');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $eFinancialYearNext) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$this->setRegime($eFinancialYearNext, \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = self::asset($eFinancialYear, [
				'value' => 1200.0,
				'fiscalDuration' => 12,
			]);

			$this->setRegime($eFinancialYearNext, $accountingMode, $hasVat);

			AssetLib::dispose(AssetLib::getById($eAsset['id']), ['endedDate' => '2027-06-30'] + $this->input(1000.0), simulate: FALSE);

			$journal = $this->readJournal($eAsset);

			$eAssetSheet = AssetLib::getById($eAsset['id']);
			AssetLib::prepareSummary($eAssetSheet, $this->findFinancialYearByYear('2027'));

			$this->assertEquals(
				// 960 au crédit pour 2026, puis 119,33 et 840,67 au débit ; rien au livre des recettes
				$isAccounting ? [960.0, 960.0, 840.67] : [0.0, 0.0, 0.0],
				[$journal['145 credit'], $journal['145 debit'], $eAssetSheet['excessRecoveredOnDisposal']],
				$regime.' : dotation de 2026, reprises au 145 et ligne de la sortie'
			);

			$this->assertEquals(
				[0.0, 1000.0],
				[$eAssetSheet['disposalFiscal']['netValue'], $eAssetSheet['disposalFiscal']['result']],
				$regime.' : le plan fiscal de 12 mois est soldé, valeur nette fiscale nulle et résultat fiscal 1 000'
			);

		});

	}

	/**
	 * Le régime ne change pas en cours d'exercice dans le produit : le cas le pose à chaque tour, comme
	 * `ClosingDisposalNetValueTest::setRegime()`. FinancialYearLib mémoïse les exercices, d'où la purge.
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
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, $eFinancialYear['startDate']);

	}

	/**
	 * 60 mois en comptabilité et 36 en fiscal depuis le 01/01/2023, repris au 01/01/2026 avec un cumul de 720, vendu
	 * 1 000 : le plan fiscal est soldé, la période de sortie reprend au 145 l'amortissement comptable de la période, puis
	 * la sortie reprend le reste. La reprise de la période se lit sur le 145 de la veille, sans les écritures de la
	 * sortie elle-même (`AmortizationLib::getExcessBalance()`, `before`).
	 */
	public function testShorterFiscalDurationResumedSold(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'fiscalDuration' => 36,
			'acquisitionDate' => '2023-01-01',
			'startDate' => '2023-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 720.0,
		]);

		// 1 200 − 720
		$this->assertEquals(480.0, (float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery'], 'la fiche entre avec trois années de dérogatoire');

		$this->assertRecoveredDisposal($eAsset, self::ENDED_DATE, 1000.0, [
			// 1 200 / 5 × 179 / 360
			'economic' => 119.33,
			'fiscal' => 0.0,
			// l'amortissement comptable de la période, sur les 480 du 145
			'excessRecovery' => 119.33,
			// la reprise de la période, puis le reste : 480 − 119,33
			'excessDebits' => [119.33, 360.67],
			// 1 200 − 720 − 119,33, et 1 000 − 360,67
			'netValue' => 360.67,
			'result' => 639.33,
			// 1 200 − 839,33 − 360,67 de dérogatoire non repris par la période
			'fiscalNetValue' => 0.0,
			'fiscalResult' => 1000.0,
		]);

	}

	/**
	 * 60 mois en comptabilité et 12 en fiscal, mis en service le 01/01/2026, vendu 1 000 le 30/06/2027, l'exercice 2026
	 * ouvert et non doté. La sortie dote d'abord 2026 (`AssetLib::amortizeBeforeDisposal()`) : 240 en comptabilité,
	 * 1 200 au fiscal, 960 au 145. La reprise de la période de sortie compte ce dérogatoire, que le panneau ne connaît
	 * que par la simulation et le tableau que par le plan (`AmortizationLib::getExcessAvailableOnDisposal()`).
	 */
	public function testShorterFiscalDurationSoldNextYear(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'fiscalDuration' => 12,
		]);

		$this->assertEquals([], AmortizationLib::getAmortizedIds($eFinancialYear), 'l\'exercice 2026 n\'a doté aucune fiche');

		$this->assertRecoveredDisposal($eAsset, '2027-06-30', 1000.0, [
			// 1 200 / 5 × 179 / 360
			'economic' => 119.33,
			'fiscal' => 0.0,
			'excessRecovery' => 119.33,
			// la reprise de la période, puis le reste : 960 − 119,33
			'excessDebits' => [119.33, 840.67],
			// 1 200 − 240 − 119,33, et 1 000 − 840,67
			'netValue' => 840.67,
			'result' => 159.33,
			// 1 200 − 359,33 − 840,67
			'fiscalNetValue' => 0.0,
			'fiscalResult' => 1000.0,
		]);

	}

	/**
	 * Le panneau Céder, puis le journal, le tableau et la fiche d'une sortie dont la période reprend du dérogatoire : les
	 * reprises au débit du 145, une par écriture, la reprise de la période au tableau, les valeurs nettes et les
	 * résultats, les mêmes avant et après la sortie.
	 */
	private function assertRecoveredDisposal(Asset $eAsset, string $endedDate, float $amountSold, array $expected): void {

		$input = ['endedDate' => $endedDate] + $this->input($amountSold);
		$eFinancialYearDisposal = \financialYear\FinancialYearLib::getByDate($endedDate);
		$start = mb_substr($endedDate, 0, 4).'-01-01';

		$this->assertEquals(
			[$expected['economic'], $expected['fiscal']],
			[AmortizationLib::computeAmortizationUntil($eAsset, $endedDate, 'economic'), AmortizationLib::computeAmortizationUntil($eAsset, $endedDate, 'fiscal')],
			'chaque plan donne sa dotation de la période de sortie'
		);

		$excessDebits = fn(\Collection $cOperation) => $cOperation
			->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::EXCESS_AMORTIZATION_CLASS) and $e['type'] === \journal\Operation::DEBIT)
			->getColumn('amount');

		$eAssetPanel = AssetLib::getById($eAsset['id']);
		$cOperationSimulated = AssetLib::dispose($eAssetPanel, $input, simulate: TRUE);
		$disposal = AssetLib::getDisposalResult($cOperationSimulated, Asset::SALE, $amountSold);
		$disposalFiscal = AssetLib::getFiscalDisposal($eAssetPanel, $eFinancialYearDisposal);
		$periodPanel = $this->findPeriod(AmortizationLib::computeTable($eAssetPanel), $start);

		$this->assertEquals(
			[$expected['excessDebits'], $expected['excessRecovery'], $expected['netValue'], $expected['result'], $expected['fiscalNetValue'], $expected['fiscalResult']],
			[
				array_map(fn($amount) => round((float)$amount, 2), $excessDebits($cOperationSimulated)),
				round($periodPanel['excessRecovery'], 2),
				$disposal['netValue'], $disposal['result'], $disposalFiscal['netValue'], $disposalFiscal['result'],
			],
			'le panneau annonce les reprises du 145, la reprise de la période, les valeurs nettes et les résultats'
		);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, simulate: FALSE);

		$cOperationWritten = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eAsset)
			->getCollection()
			->getColumnCollection('operation');

		$eAssetSheet = AssetLib::getById($eAsset['id']);
		$period = $this->findPeriod(AmortizationLib::computeTable($eAssetSheet), $start);

		AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

		$this->assertEquals(
			[$expected['excessDebits'], $expected['excessRecovery'], $expected['netValue'], $expected['result'], $expected['fiscalNetValue'], $expected['fiscalResult']],
			[
				array_map(fn($amount) => round((float)$amount, 2), $excessDebits($cOperationWritten)),
				round($period['excessRecovery'], 2),
				$eAssetSheet['netValue'], $eAssetSheet['disposalResult'], $eAssetSheet['disposalFiscal']['netValue'], $eAssetSheet['disposalFiscal']['result'],
			],
			'le journal, le tableau et la fiche sortie disent ce que le panneau annonçait'
		);

		// La reprise de la période sur sa ligne, le reste du 145 sur la ligne de la sortie
		$this->assertEquals(
			[$expected['excessDebits'][1], $this->sumExcessDebits($cOperationSimulated)],
			[$eAssetSheet['excessRecoveredOnDisposal'], round($period['excessRecovery'] + $eAssetSheet['excessRecoveredOnDisposal'], 2)],
			'la ligne de la sortie reprend le reste du 145, et les deux lignes ce que le panneau reprend'
		);

	}

	/**
	 * Le panneau Céder, puis le journal, le tableau et la fiche d'un bien dont le fiscal amortit moins vite : la période
	 * de sortie ne mouvemente pas le 145, qui garde le solde qu'il avait la veille.
	 */
	private function assertSlowerFiscalDisposal(Asset $eAsset, string $endedDate, float $amountSold, array $expected): void {

		$input = ['endedDate' => $endedDate] + $this->input($amountSold);

		$this->assertEquals(
			[$expected['economic'], $expected['fiscal']],
			[AmortizationLib::computeAmortizationUntil($eAsset, $endedDate, 'economic'), AmortizationLib::computeAmortizationUntil($eAsset, $endedDate, 'fiscal')],
			'chaque plan donne sa dotation de la période de sortie'
		);

		$this->assertEquals($expected['excessBefore'], AmortizationLib::getExcessBalance($eAsset), 'le 145 de la fiche avant la sortie');

		$eFinancialYearDisposal = \financialYear\FinancialYearLib::getByDate($endedDate);

		$eAssetPanel = AssetLib::getById($eAsset['id']);
		$cOperationSimulated = AssetLib::dispose($eAssetPanel, $input, simulate: TRUE);
		$disposal = AssetLib::getDisposalResult($cOperationSimulated, Asset::SALE, $amountSold);
		$disposalFiscal = AssetLib::getFiscalDisposal($eAssetPanel, $eFinancialYearDisposal);

		$this->assertEquals(
			[0.0, $expected['netValue'], $expected['result'], $expected['fiscalNetValue'], $expected['fiscalResult']],
			[
				round($cOperationSimulated->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::EXCESS_AMORTIZATION_CLASS))->sum('amount'), 2),
				$disposal['netValue'], $disposal['result'], $disposalFiscal['netValue'], $disposalFiscal['result'],
			],
			'le panneau n\'annonce aucun mouvement du 145, et annonce les valeurs nettes et les résultats'
		);

		$journalBefore = $this->readJournal($eAsset);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, simulate: FALSE);

		$journal = $this->readJournal($eAsset);

		$this->assertEquals(
			[
				round($journalBefore['6811 debit'] + $expected['economic'], 2),
				$journalBefore['excessCharge debit'], $journalBefore['145 credit'], $journalBefore['145 debit'], $journalBefore['excessProduct credit'],
			],
			[$journal['6811 debit'], $journal['excessCharge debit'], $journal['145 credit'], $journal['145 debit'], $journal['excessProduct credit']],
			'la sortie dote la période sans écriture de dérogatoire'
		);
		$this->assertEquals($expected['excessBefore'], AmortizationLib::getExcessBalance($eAsset), 'le 145 de la fiche garde son solde de la veille');

		$eAssetSheet = AssetLib::getById($eAsset['id']);
		$period = $this->findPeriod(AmortizationLib::computeTable($eAssetSheet), mb_substr($endedDate, 0, 4).'-01-01');

		$this->assertEquals(
			[$expected['economic'], $expected['fiscal'], 0.0, 0.0],
			[$period['amortizationValue'], $period['fiscalAmortizationValue'], (float)$period['excessDotation'], (float)$period['excessRecovery']],
			'le tableau de la fiche ne montre aucune reprise de dérogatoire'
		);

		AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

		$this->assertEquals(
			[$expected['netValue'], $expected['result'], $expected['fiscalNetValue'], $expected['fiscalResult']],
			[$eAssetSheet['netValue'], $eAssetSheet['disposalResult'], $eAssetSheet['disposalFiscal']['netValue'], $eAssetSheet['disposalFiscal']['result']],
			'la fiche sortie dit ce que le panneau annonçait'
		);

		$this->assertEquals(0.0, $eAssetSheet['excessRecoveredOnDisposal'], 'la sortie ne reprend rien au 145, le tableau n\'a pas de ligne de sortie');

	}

	/**
	 * Témoin : un plan fiscal égal à l'économique, sans dérogatoire (`isExcess` faux). Le plan fiscal y rend la dotation
	 * économique, aucune écriture ne touche le 145, et la fiche ne montre pas de valeur nette fiscale à part.
	 */
	public function testSamePlanUnchanged(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
		]);

		$this->assertFalse($eAsset['isExcess'], 'mêmes modes, mêmes durées, même base : pas de plan fiscal distinct');

		// 1 200 / 5 × 179 / 360
		$this->assertEquals(
			[119.33, 119.33],
			[AmortizationLib::computeAmortizationUntil($eAsset, self::ENDED_DATE, 'economic'), AmortizationLib::computeAmortizationUntil($eAsset, self::ENDED_DATE, 'fiscal')],
			'les deux plans donnent la même dotation de sortie'
		);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->input(1000.0), simulate: FALSE);

		$journal = $this->readJournal($eAsset);

		$this->assertEquals(0.0, $journal['excessCharge debit'] + $journal['145 credit'] + $journal['145 debit'], 'aucune écriture de dérogatoire');
		$this->assertEquals(119.33, $journal['6811 debit'], 'la dotation de la période');

		$eAssetSheet = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

		// 1 200 − 119,33
		$this->assertEquals([1080.67, 1080.67, NULL], [$eAssetSheet['netValue'], $eAssetSheet['disposalFiscal']['netValue'], $eAssetSheet['fiscalNetValue']], 'la valeur nette fiscale égale la comptable, la fiche ne la répète pas');
		$this->assertEquals(0.0, $eAssetSheet['excessRecoveredOnDisposal'], 'sans dérogatoire, le tableau n\'a pas de ligne de sortie');

	}

	/**
	 * Le panneau Céder avant la sortie, puis le journal, le tableau et la fiche après : les mêmes montants, ceux de
	 * `$expected`. `$depreciation` est le solde de dépréciation de la fiche, que la sortie reprend au 7816 et que la
	 * valeur nette comptable déduit, pas le 657 (PCG art. 214-6 et 1221-65). `$transfer` est le transfert de la période de
	 * sortie du 29 au 28 (avis CNC 2006-12) : le 657 le compte dans les amortissements, et le 7816 ne reprend que le reste.
	 */
	private function assertDisposal(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, float $amountSold, array $expected, float $depreciation = 0.0, float $transfer = 0.0): void {

		$this->assertEquals(
			[$expected['economic'], $expected['fiscal']],
			[
				AmortizationLib::computeAmortizationUntil($eAsset, self::ENDED_DATE, 'economic'),
				AmortizationLib::computeAmortizationUntil($eAsset, self::ENDED_DATE, 'fiscal'),
			],
			'chaque plan donne sa dotation de la période de sortie'
		);

		// Le panneau Céder (`index.p.php`) : la sortie simulée, puis la fiche qu'elle a sortie en mémoire.
		$eAssetPanel = AssetLib::getById($eAsset['id']);
		$cOperationSimulated = AssetLib::dispose($eAssetPanel, $this->input($amountSold), simulate: TRUE);
		$disposal = AssetLib::getDisposalResult($cOperationSimulated, Asset::SALE, $amountSold);
		$disposalFiscal = AssetLib::getFiscalDisposal($eAssetPanel, $eFinancialYear);

		$this->assertEquals([$expected['netValue'], $expected['result']], [$disposal['netValue'], $disposal['result']], 'le panneau annonce la valeur nette et le résultat');
		$this->assertEquals(
			[$expected['fiscalNetValue'], $expected['fiscalResult'], $expected['fiscalNetValue']],
			[$disposalFiscal['netValue'], $disposalFiscal['result'], AssetLib::getFiscalNetValue($disposalFiscal, $disposal['netValue'])],
			'le panneau annonce la valeur nette fiscale et le résultat fiscal'
		);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->input($amountSold), simulate: FALSE);

		$journal = $this->readJournal($eAsset);
		$excessResumed = round((float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery'], 2);

		$this->assertEquals(
			[$expected['economic'], $expected['excessDotation'], $expected['excessDotation'], $expected['excessRecovery'], $expected['excessRecovery']],
			[$journal['6811 debit'], $journal['excessCharge debit'], $journal['145 credit'], $journal['145 debit'], $journal['excessProduct credit']],
			'le journal dote la période en amortissement et en dérogatoire, puis reprend tout le 145'
		);
		$this->assertEquals(0.0, round($excessResumed + $journal['145 credit'] - $journal['145 debit'], 2), 'le 145 de la fiche est soldé après la sortie');
		$this->assertEquals(
			[round($expected['netValue'] + $depreciation - $transfer, 2), $depreciation, round($depreciation - $transfer, 2)],
			[$journal['657 debit'], $journal['29 debit'], $journal['depreciationProduct credit']],
			'le 657 reçoit la valeur moins les amortissements, la dépréciation est reprise'
		);

		$eAssetSheet = AssetLib::getById($eAsset['id']);
		$period = $this->getPeriod2026(AmortizationLib::computeTable($eAssetSheet));

		$this->assertEquals(
			[$expected['economic'], $expected['fiscal'], $expected['excessDotation'], 0],
			// `computeTable()` rend l'écart des deux dotations sans l'arrondir, l'écran l'affiche au centime.
			[$period['amortizationValue'], $period['fiscalAmortizationValue'], round($period['excessDotation'], 2), $period['excessRecovery']],
			'le tableau de la fiche montre la dotation, l\'amortissement fiscal et le dérogatoire de la période'
		);

		// Le tableau compte depuis la base amortissable, valeur résiduelle exclue : sa valeur de fin est la valeur nette
		// de la fiche moins la résiduelle, dépréciation déduite des deux côtés.
		$this->assertEquals(
			[round((float)$eAsset['economicAmortization'] + $expected['economic'], 2), round($expected['netValue'] - (float)$eAsset['residualValue'], 2)],
			[$period['amortizationValueCumulated'], $period['endValue']],
			'la période de sortie part du cumul repris et finit sur la valeur nette, moins la résiduelle'
		);

		AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

		$this->assertEquals(
			[$expected['netValue'], $expected['result'], $expected['fiscalNetValue'], $expected['fiscalResult']],
			[$eAssetSheet['netValue'], $eAssetSheet['disposalResult'], $eAssetSheet['fiscalNetValue'], $eAssetSheet['disposalFiscal']['result']],
			'la fiche sortie dit ce que le panneau annonçait'
		);

		// La période de sortie dote, la sortie reprend tout le 145 : le tableau le montre sur la ligne de la sortie
		$this->assertEquals(
			[$expected['excessRecovery'], $expected['excessRecovery']],
			[$eAssetSheet['excessRecoveredOnDisposal'], $this->sumExcessDebits($cOperationSimulated)],
			'la ligne de la sortie reprend ce que le journal et le panneau reprennent au 145'
		);

	}

	/** Les reprises au débit du 145 d'une suite d'écritures. */
	private function sumExcessDebits(\Collection $cOperation): float {

		return round($cOperation->find(fn($e) => (
			\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::EXCESS_AMORTIZATION_CLASS) and
			$e['type'] === \journal\Operation::DEBIT
		))->sum('amount'), 2);

	}

	private function input(float $amountSold): array {

		return [
			'disposalReason' => Asset::SALE,
			'endedDate' => self::ENDED_DATE,
			'amountSold' => $amountSold,
		];

	}

	/**
	 * Les montants que la sortie a écrits pour la fiche, par compte et par sens. La charge et le produit du
	 * dérogatoire se lisent par les constantes de compte du plan (`AccountSetting`), que le cas suit sans les juger.
	 */
	private function readJournal(Asset $eAsset): array {

		$classes = [
			'6811' => '6811',
			'excessCharge' => \account\AccountSetting::EXCESS_AMORTIZATION_CHARGE_CLASS,
			'145' => (string)\account\AccountSetting::EXCESS_AMORTIZATION_CLASS,
			'excessProduct' => \account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS,
			'657' => '657',
			'29' => (string)\account\AccountSetting::ASSET_DEPRECIATION_CLASS,
			'depreciationProduct' => \account\AccountSetting::RECOVERY_NORMAL_ON_ASSET_DEPRECIATION,
		];

		$journal = array_fill_keys(['6811 debit', 'excessCharge debit', '145 credit', '145 debit', 'excessProduct credit', '657 debit', '29 debit', 'depreciationProduct credit'], 0.0);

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

	private function getPeriod2026(array $table): array {

		return $this->findPeriod($table, '2026-01-01');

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
