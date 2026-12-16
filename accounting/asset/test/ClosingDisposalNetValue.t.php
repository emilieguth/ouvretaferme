<?php
namespace asset;

/**
 * La valeur nette et le résultat qu'annonce l'écran de clôture pour un bien sorti dans l'exercice,
 * contre ce que la sortie a écrit au journal (`AssetLib::dispose()`) : le cumul soldé au 28x, et
 * au 675, 657 ou 6671 la valeur qui sort, moins la dépréciation reprise au 78.
 *
 * Sur F5, exercice 2026 ouvert, 2025 clos : les biens mis en service avant 2026 entrent par une
 * date de reprise au premier jour de 2026. Chaque fiche est saisie par `build()`, sortie par le Lib.
 *
 * Lancement : dev/test package=asset file=ClosingDisposalNetValue
 */
class ClosingDisposalNetValueTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Reprise non soldée : le cumul repris compte dans la valeur nette, comme au 28x. */
	public function testResumedNotFullyAmortized(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		// Trente mois de plan avant la reprise, sur soixante : la moitié de la base est reprise.
		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'acquisitionDate' => '2023-07-01',
			'startDate' => '2023-07-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 600.0,
		]);

		$this->disposeAndCompare($eFinancialYear, $eAsset);

	}

	/**
	 * Dégressif repris en troisième année et sorti dans le premier exercice de l'outil : l'écran annonce le 675
	 * écrit. Le plan n'a qu'une période dans l'outil ; une base de période déjà diminuée d'une dotation de l'outil
	 * est éprouvée par `testDegressiveSecondYearInTool()`.
	 */
	public function testDegressiveThirdYear(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		// Taux de 35 % sur cinq ans : 3 500 puis 2 275 dotés en 2024 et 2025, repris au premier jour de 2026.
		$eAsset = self::asset($eFinancialYear, [
			'value' => 10000.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'economicMode' => Asset::DEGRESSIVE,
			'fiscalMode' => Asset::DEGRESSIVE,
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 5775.0,
		]);

		$this->disposeAndCompare($eFinancialYear, $eAsset);

	}

	/** Dégressif mis en service dans l'outil, sorti en deuxième année. */
	public function testDegressiveSecondYearInTool(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		// 2025 est clos sans dotation dans le décor : le journal ne porte que celle de 2026, et la valeur
		// nette juste reste celle qu'il passe au 675, que la première annuité du plan y soit ou non.
		$eAsset = self::asset($eFinancialYear, [
			'value' => 10000.0,
			'acquisitionDate' => '2025-01-01',
			'startDate' => '2025-01-01',
			'economicMode' => Asset::DEGRESSIVE,
			'fiscalMode' => Asset::DEGRESSIVE,
		], enteredBeforeResumeRule: TRUE);

		$this->disposeAndCompare($eFinancialYear, $eAsset);

	}

	/**
	 * Durée révisée au premier jour de l'exercice de sortie, sur une fiche reprise ce même jour : le plan repart
	 * d'un segment neuf, et l'écran annonce le 675 écrit sur ce segment.
	 */
	public function testRevisedDuration(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 480.0,
		]);

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = AssetLib::getById($eAsset['id']);

		// Les valeurs que la page pose elle-même (`revision.p.php`), puis la saisie par build().
		$eRevision = new Revision([
			'asset' => $eAsset,
			'type' => Revision::DURATION,
			'date' => $eFinancialYear['startDate'],
			'financialYear' => $eFinancialYear,
			'amortizableBase' => RevisionLib::getAmortizableBaseAt($eAsset, $eFinancialYear),
			'durationOld' => (int)$eAsset['economicDuration'],
		]);

		$fw = new \FailWatch();

		$eRevision->build(RevisionLib::getPropertiesCreate(), ['durationNew' => 36, 'reason' => 'Usure']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('révision du décor refusée : '.json_encode($fw->get())));

		RevisionLib::create($eRevision);

		$this->assertTrue($eRevision->exists(), 'la révision est posée');

		$this->disposeAndCompare($eFinancialYear, AssetLib::getById($eAsset['id']));

	}

	/** Cession partielle : la clôture lit la part sortie, comme la sortie l'a écrite. */
	public function testPartialDisposal(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 480.0,
		]);

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::disposePartially($eAsset, 400.0, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => '2026-06-30',
		], simulate: FALSE);

		$this->compare($eFinancialYear, $eAsset, 0.0);

	}

	/**
	 * Valeur résiduelle non nulle, plan soldé : la valeur résiduelle sort avec le bien, au 675 comme à
	 * l'écran de clôture et sur la fiche.
	 */
	public function testResidualValueLeavesWithTheAsset(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
			'acquisitionDate' => '2020-01-01',
			'startDate' => '2020-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 1000.0,
		]);

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => '2026-06-30',
		], simulate: FALSE);

		[$accumulated, $netValue] = $this->readJournal($eAsset);

		$this->assertEquals(1000.0, $accumulated, 'le 28x solde le cumul repris');
		$this->assertEquals(200.0, $netValue, 'le 675 reçoit la valeur résiduelle');

		$eAssetDisposed = $this->getDisposed($eFinancialYear, $eAsset);

		$this->assertEquals(200.0, $eAssetDisposed['disposalNetValue'], 'l\'écran annonce la valeur résiduelle en valeur nette');
		$this->assertEquals(-200.0, $eAssetDisposed['disposalResult'], 'et la perdre en résultat');

		$eAssetSheet = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

		$this->assertEquals([200.0, -200.0], [$eAssetSheet['netValue'], $eAssetSheet['disposalResult']], 'la fiche dit la même valeur nette et le même résultat');

		// Le plan fiscal court sur la valeur entière (`getAmortizableBase()`, 'fiscal') : il a déduit la valeur
		// résiduelle, que la valeur nette comptable garde. La fiche montre donc sa valeur nette fiscale à part.
		$this->assertEquals(0.0, $eAssetSheet['fiscalNetValue'], 'la valeur nette fiscale, nulle, se montre à part');

	}

	/** Valeur résiduelle non nulle sur un bien en service : la fiche la compte dans sa valeur nette, en cours de plan comme à son terme. */
	public function testResidualValueInNetValueOfAnAssetInService(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		// Base de 1 000 sur cinq ans : deux annuités de 200 reprises au premier jour de 2026.
		$eAssetOngoing = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 400.0,
		]);

		$eAssetEnded = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
			'acquisitionDate' => '2020-01-01',
			'startDate' => '2020-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 1000.0,
		]);

		foreach([[$eAssetOngoing, 800.0, 'en cours de plan, valeur moins cumul'], [$eAssetEnded, 200.0, 'au terme du plan, la valeur résiduelle']] as [$eAsset, $expected, $message]) {

			$eAssetSheet = AssetLib::getById($eAsset['id']);
			AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

			$this->assertEquals($expected, $eAssetSheet['netValue'], $message);
			$this->assertEquals([NULL, NULL], [$eAssetSheet['disposalResult'], $eAssetSheet['fiscalNetValue']], $message.' : ni résultat ni ligne fiscale hors sortie');

		}

	}

	/** Cession partielle d'un bien à valeur résiduelle : la part sortie en emporte le prorata, à l'écran comme au 675. */
	public function testPartialDisposalWithResidualValue(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 400.0,
		]);

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::disposePartially($eAsset, 400.0, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => '2026-06-30',
		], simulate: FALSE);

		$this->compare($eFinancialYear, $eAsset, 0.0);

	}

	/**
	 * Un titre déprécié, vendu dans l'exercice : la sortie passe sa valeur entière au 6671 et reprend sa
	 * dépréciation au 7866, l'écran de clôture annonce la différence, comme la fiche.
	 */
	public function testDepreciatedTitleSold(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'accountNumber' => '261',
			'accountLabel' => '26100000',
			'description' => 'Titres',
			'value' => 1000.0,
			'acquisitionDate' => '2023-03-01',
			'startDate' => '2023-03-01',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'resumeDate' => $eFinancialYear['startDate'],
		]);

		\user\ConnectionLib::setOnline($this->getUser());

		$this->depreciate($eAsset, $eFinancialYearClosed, 300.0);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SALE,
			'endedDate' => '2026-06-30',
			'amountSold' => 800.0,
		], simulate: FALSE);

		$cOperation = new \Collection();

		foreach(\journal\OperationAsset::model()->select(['operation' => ['accountLabel', 'type', 'amount']])->whereAsset($eAsset)->getCollection() as $eOperationAsset) {
			$cOperation[] = $eOperationAsset['operation'];
		}

		$this->assertEquals([
			'26100000 credit 1000.00',
			'29610000 debit 300.00',
			'66710000 debit 1000.00',
			'78660000 credit 300.00',
		], $this->describeEntries($cOperation), 'la sortie au 6671 et la reprise de la dépréciation au 7866 : 700 de valeur nette');

		$eAssetDisposed = $this->getDisposed($eFinancialYear, $eAsset);

		$this->assertEquals([700.0, 100.0], [$eAssetDisposed['disposalNetValue'], $eAssetDisposed['disposalResult']], 'l\'écran annonce la valeur moins la dépréciation reprise, et 800 − 700');

		$eAssetSheet = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

		$this->assertEquals([700.0, 100.0], [$eAssetSheet['netValue'], $eAssetSheet['disposalResult']], 'comme la fiche');

	}

	/**
	 * Un bien corporel déprécié, vendu au premier jour de l'exercice : la sortie passe au 657 sa valeur moins ses
	 * amortissements (PCG art. 1221-65) et reprend sa dépréciation au 78 (PCG art. 1212-29). L'écran de clôture
	 * et la fiche annoncent la valeur moins les amortissements et la dépréciation (PCG art. 214-6), soit l'effet
	 * de la sortie sur le résultat : 1 000 − 400 − 100 = 500, et 450 − 500 = −50.
	 */
	public function testDepreciatedTangibleSold(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->requireUser() === FALSE) {
			return;
		}

		// Deux annuités de 200 reprises au premier jour de 2026, vendu le même jour : aucune dotation de sortie.
		$eAsset = self::asset($eFinancialYear, [
			'value' => 1000.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 400.0,
		]);

		\user\ConnectionLib::setOnline($this->getUser());

		$this->depreciate($eAsset, $eFinancialYearClosed, 100.0);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['startDate'],
			'amountSold' => 450.0,
		], simulate: FALSE);

		$cOperation = new \Collection();

		foreach(\journal\OperationAsset::model()->select(['operation' => ['accountLabel', 'type', 'amount']])->whereAsset($eAsset)->getCollection() as $eOperationAsset) {
			$cOperation[] = $eOperationAsset['operation'];
		}

		$this->assertEquals([
			'21540000 credit 1000.00',
			'28154000 debit 400.00',
			'29154000 debit 100.00',
			'65700000 debit 600.00',
			'78160000 credit 100.00',
		], $this->describeEntries($cOperation), 'la sortie passe 600 au 657 et reprend la dépréciation de 100 au 7816');

		$eAssetDisposed = $this->getDisposed($eFinancialYear, $eAsset);

		$this->assertEquals([500.0, -50.0], [$eAssetDisposed['disposalNetValue'], $eAssetDisposed['disposalResult']], 'l\'écran annonce 600 − 100 de valeur nette, et 450 − 500');

		$eAssetSheet = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

		$this->assertEquals([500.0, -50.0], [$eAssetSheet['netValue'], $eAssetSheet['disposalResult']], 'comme la fiche');

	}

	/**
	 * Le panneau Céder annonce, avant la sortie, ce que la fiche dira après (`AssetLib::getDisposalResult()` sur la
	 * simulation, puis `prepareSummary()`). Sur le bien corporel déprécié, la dépréciation reprise au 7816 diminue la
	 * valeur nette comme celle d'un titre (PCG art. 214-6). Sur la fiche à valeur résiduelle reprise, la sortie
	 * reprend aussi le 145 du dérogatoire de la résiduelle, qui n'est pas une dépréciation et laisse la valeur nette
	 * entière.
	 */
	public function testPanelAnnouncesWhatTheSheetSays(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAssetDepreciated = self::asset($eFinancialYear, [
			'value' => 1000.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 400.0,
		]);

		\user\ConnectionLib::setOnline($this->getUser());

		$this->depreciate($eAssetDepreciated, $eFinancialYearClosed, 100.0);

		$eAssetResidual = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
			'acquisitionDate' => '2020-01-01',
			'startDate' => '2020-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 1000.0,
		]);

		$cases = [
			'bien corporel déprécié' => [$eAssetDepreciated, 450.0, [500.0, -50.0]],
			'valeur résiduelle reprise' => [$eAssetResidual, 300.0, [200.0, 100.0]],
		];

		foreach($cases as $case => [$eAsset, $amountSold, $expected]) {

			$input = [
				'disposalReason' => Asset::SALE,
				'endedDate' => $eFinancialYear['startDate'],
				'amountSold' => $amountSold,
			];

			$cOperationSimulated = AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, simulate: TRUE);
			$disposal = AssetLib::getDisposalResult($cOperationSimulated, Asset::SALE, $amountSold);

			$this->assertEquals($expected, [$disposal['netValue'], $disposal['result']], $case.' : le panneau annonce la valeur nette et le résultat');

			AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, simulate: FALSE);

			$eAssetSheet = AssetLib::getById($eAsset['id']);
			AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

			$this->assertEquals([$disposal['netValue'], $disposal['result']], [$eAssetSheet['netValue'], $eAssetSheet['disposalResult']], $case.' : la fiche sortie dit ce que le panneau annonçait');

		}

	}

	/** Un bien corporel déprécié, en service : sa fiche le dit à sa valeur moins ses amortissements et sa dépréciation. */
	public function testDepreciatedTangibleInService(): void {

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

		$this->depreciate($eAsset, $eFinancialYearClosed, 100.0);

		$eAssetSheet = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetSheet, AssetLib::getDisposalFinancialYear($eAssetSheet));

		$this->assertEquals([500.0, NULL], [$eAssetSheet['netValue'], $eAssetSheet['disposalResult']], '1 000 − 400 − 100, sans résultat hors sortie');

	}

	/**
	 * Un bien à valeur résiduelle entre dans le dérogatoire (`ResidualExcessTest`) : sa sortie reprend le 145 de la
	 * fiche, le solde repris à l'entrée dans l'outil plus ce que le journal y a crédité en son nom
	 * (`AmortizationLib::getExcessBalance()`). Après la sortie, ce solde est nul : la reprise égale ce qui a été
	 * crédité, jamais plus. Le cas se joue sur une fiche reprise, dont le 145 vient d'avant l'outil, et sur une fiche
	 * mise en service dans l'outil, dont le 145 est la dotation dérogatoire de la période de sortie
	 * (`DisposalFiscalPlanTest`).
	 */
	public function testResidualExcessRecoveredOnDisposal(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAssetResumed = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
			'acquisitionDate' => '2020-01-01',
			'startDate' => '2020-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 1000.0,
		]);

		$eAssetInTool = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 200.0,
		]);

		\user\ConnectionLib::setOnline($this->getUser());

		$cases = [
			// (240 − 200) × 5 annuités reprises, aucune dotation en 2026 : le plan est soldé
			'reprise' => [$eAssetResumed, 200.0],
			// 1 200 / 5 × 179 / 360 − 1 000 / 5 × 179 / 360, soit 119,33 − 99,44
			'mise en service dans l\'outil' => [$eAssetInTool, 19.89],
		];

		foreach($cases as $case => [$eAsset, $expected]) {

			$this->assertTrue($eAsset['isExcess'], $case.' : la valeur résiduelle ouvre le dérogatoire');

			AssetLib::dispose($eAsset, [
				'disposalReason' => Asset::SCRAPPING,
				'endedDate' => '2026-06-30',
			], simulate: FALSE);

			$credited = (float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery'];
			$debited = 0.0;

			foreach(\journal\OperationAsset::model()->select(['operation' => ['accountLabel', 'type', 'amount']])->whereAsset($eAsset)->getCollection() as $eOperationAsset) {

				$eOperation = $eOperationAsset['operation'];

				if(str_starts_with($eOperation['accountLabel'], \account\AccountSetting::EXCESS_AMORTIZATION_CLASS) === FALSE) {
					continue;
				}

				if($eOperation['type'] === \journal\Operation::CREDIT) {
					$credited += (float)$eOperation['amount'];
				} else {
					$debited += (float)$eOperation['amount'];
				}

			}

			$this->assertEquals([$expected, $expected], [round($credited, 2), round($debited, 2)], $case.' : la sortie reprend le 145 crédité, son solde sur la fiche est nul');

		}

		$this->assertEquals(200.0, (float)$eAssetResumed['excessAmortization'], 'la fiche reprise entre avec le dérogatoire de la valeur résiduelle, que la sortie reprend');

	}

	/**
	 * Un terrain s'annonce à sa valeur entière : ni plan ni dépréciation. Un bien en cours ne sort pas : il se solde
	 * dans le bien fini (`Asset::acceptDispose()`).
	 */
	public function testNotAmortizableAtFullValue(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAssetLand = self::asset($eFinancialYear, [
			'accountNumber' => '211',
			'accountLabel' => '21100000',
			'value' => 5000.0,
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
		]);

		$eAssetInProgress = self::asset($eFinancialYear, [
			'accountNumber' => '231',
			'accountLabel' => '23100000',
			'value' => 3000.0,
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
		]);

		$this->assertFalse($eAssetInProgress->acceptDispose(), 'un bien en cours ne sort pas');

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::dispose(AssetLib::getById($eAssetLand['id']), [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => '2026-06-30',
		], simulate: FALSE);

		$eAssetDisposed = $this->getDisposed($eFinancialYear, $eAssetLand);

		$this->assertEquals([5000.0, -5000.0], [$eAssetDisposed['disposalNetValue'], $eAssetDisposed['disposalResult']], 'l\'écran annonce la valeur entière du terrain');

		[, $netValue] = $this->readJournal($eAssetLand);

		$this->assertEquals(5000.0, $netValue, 'le terrain passe sa valeur entière au 657');

	}

	/**
	 * L'écran de clôture liste les sorties en comptabilité complète, et aucune au livre des recettes, où la sortie
	 * n'écrit rien (`getChecksData()`). La valeur nette annoncée y est celle du 657.
	 */
	public function testEachRegimeListsDisposals(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// La fiche se saisit en comptabilité complète : au livre des recettes, une fiche n'a pas de plan, donc pas
			// de cumul repris.
			$this->setRegime($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = self::asset($this->findFinancialYearByYear('2026'), [
				'value' => 1200.0,
				'acquisitionDate' => '2023-07-01',
				'startDate' => '2023-07-01',
				'resumeDate' => $eFinancialYear['startDate'],
				'economicAmortization' => 600.0,
			]);

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eFinancialYearRegime = $this->findFinancialYearByYear('2026');

			\user\ConnectionLib::setOnline($this->getUser());

			AssetLib::dispose($eAsset, [
				'disposalReason' => Asset::SCRAPPING,
				'endedDate' => '2026-06-30',
			], simulate: FALSE);

			\financialYear\ClosingLib::getChecksData(\structure\Structure::getConnected(), $eFinancialYearRegime);

			$eAssetDisposed = $eFinancialYearRegime['cAssetDisposed']->find(fn($e) => $e->is($eAsset), limit: 1, default: new Asset());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertTrue($eAssetDisposed->empty(), $regime.' : aucune sortie à l\'écran de clôture');
				$this->assertEquals([0.0, 0.0], $this->readJournal($eAsset), $regime.' : la sortie n\'écrit rien');
			} else {
				[, $netValue] = $this->readJournal($eAsset);
				$this->assertTrue($eAssetDisposed->notEmpty(), $regime.' : la sortie est à l\'écran de clôture');
				$this->assertEquals([480.67, $netValue], [$eAssetDisposed['disposalNetValue'], $netValue], $regime.' : à la valeur nette passée au 657');
			}

		});

	}

	/**
	 * Le régime ne change pas en cours d'exercice dans le produit : le cas le pose à chaque tour, comme
	 * `SaleFixtureTest::setRegime()`. FinancialYearLib mémoïse les exercices, d'où la purge.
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

	private function depreciate(Asset $eAsset, \financialYear\FinancialYear $eFinancialYearClosed, float $amount): void {

		// Sans build() : le formulaire de dépréciation n'accepte plus de saisie sur l'exercice clos que le
		// décor vise, et borne le montant par une valeur à la clôture que le décor pose lui-même.
		DepreciationLib::create(new Depreciation([
			'asset' => AssetLib::getById($eAsset['id']),
			'financialYear' => $eFinancialYearClosed,
			'amount' => $amount,
			'type' => Depreciation::NORMAL,
			'way' => Depreciation::DOTATION,
			'reason' => 'Décor',
		]));

	}

	private function disposeAndCompare(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset): void {

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => '2026-06-30',
		], simulate: FALSE);

		$this->compare($eFinancialYear, $eAsset, 0.0);

	}

	/** Ce que l'écran de clôture annonce, contre ce que la sortie a écrit. */
	private function compare(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, float $amountSold): void {

		[$accumulated, $netValue] = $this->readJournal($eAsset);

		$this->assertTrue($accumulated > 0, 'la sortie solde un cumul au 28x');

		$eAssetDisposed = $this->getDisposed($eFinancialYear, $eAsset);

		$this->assertEquals($netValue, round($eAssetDisposed['disposalNetValue'], 2), 'la valeur nette annoncée est celle passée au 675');
		$this->assertEquals(round($amountSold - $netValue, 2), $eAssetDisposed['disposalResult'], 'le résultat annoncé est le prix moins cette valeur');

	}

	/** Le cumul soldé au 28x et la valeur nette passée au 675 ou 657 par la sortie. */
	private function readJournal(Asset $eAsset): array {

		$accumulated = 0.0;
		$netValue = 0.0;

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eAsset)
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];

			if($eOperation['type'] !== \journal\Operation::DEBIT) {
				continue;
			}

			if(str_starts_with($eOperation['accountLabel'], '28')) {
				$accumulated += (float)$eOperation['amount'];
			} else if(str_starts_with($eOperation['accountLabel'], '675') or str_starts_with($eOperation['accountLabel'], '657')) {
				$netValue += (float)$eOperation['amount'];
			}

		}

		return [round($accumulated, 2), round($netValue, 2)];

	}

	private function getDisposed(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset): Asset {

		\financialYear\ClosingLib::getChecksData(\structure\Structure::getConnected(), $eFinancialYear);

		$eAssetDisposed = $eFinancialYear['cAssetDisposed']->find(fn($e) => $e->is($eAsset), limit: 1, default: new Asset());

		$this->assertTrue($eAssetDisposed->notEmpty(), 'la fiche est dans les sorties de l\'exercice');

		return $eAssetDisposed;

	}

}
?>
