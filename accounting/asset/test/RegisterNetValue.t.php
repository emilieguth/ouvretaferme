<?php
namespace asset;

/**
 * Les deux valeurs nettes du registre des immobilisations (`AmortizationLib::getRegisterRow()`).
 *
 * La valeur nette comptable est celle de la fiche et de l'écran de clôture (`AssetLib::getNetValue()`) : la valeur
 * entière, valeur résiduelle comprise, moins les amortissements et les dépréciations (PCG art. 214-6). La valeur nette
 * fiscale part du prix de revient entier (BOI-BIC-AMT-10-30-20 § 20) et retranche ce que le fiscal a déduit :
 * l'économique, moins l'excédent réintégré, plus ce qui en a été déduit (BOI-BIC-AMT-10-40-10 § 40), puis le
 * dérogatoire non apuré.
 *
 * Sur F5 : 2025 clos, 2026 et 2027 ouverts ; 2028 à 2030 copient 2027 dans la transaction du test. Chaque exercice est
 * doté par `AssetLib::amortizeAll()`, l'écriture de la clôture. Montants posés à la main dans chaque cas.
 *
 * Lancement : dev/test package=asset file=RegisterNetValue
 */
class RegisterNetValueTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const YEARS = ['2026', '2027', '2028', '2029', '2030'];

	/**
	 * 1 200, valeur résiduelle 200, 36 mois en comptabilité et 60 au fiscal, mis en service le 01/01/2026. La comptabilité
	 * amortit 333,33 trois ans et laisse le centime restant à 2029, comme tout plan linéaire du produit ; le fiscal 240
	 * par an jusqu'en 2030. L'excédent réintégré, 280 en tout, se déduit en 2029 et 2030. La clôture de 2029 n'écrit rien
	 * au 145 (cumul fiscal 960, comptable 1 000), celle de 2030 y dote les 200 que la comptabilité n'amortit jamais
	 * (cumul fiscal 1 200).
	 *
	 * Valeur nette comptable : 1 200 − cumul, soit 866,67, 533,34, 200,01, puis 200. Valeur nette fiscale : 1 200 − 240
	 * par an, soit 960, 720, 480, 240 et 0 ; en 2030, 1 200 − (1 000 − 280 + 280) − 200.
	 *
	 * Le registre suit le régime d'imposition, que les quatre tours gardent au réel, et non la tenue : ses valeurs sont
	 * les mêmes au livre des recettes, où la clôture n'écrit rien. Le micro-BA est le cas suivant.
	 */
	public function testSlowerFiscalWithResidualEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->addYears();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			// La fiche se saisit en comptabilité complète : au livre des recettes, une fiche n'a pas de plan dérogatoire.
			$this->setRegimes(\financialYear\FinancialYear::ACCOUNTING, TRUE);
			$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
			$this->setRegimes($accountingMode, $hasVat);

			$values = [];

			foreach(self::YEARS as $year) {

				$eFinancialYear = $this->findFinancialYearByYear($year);
				AssetLib::amortizeAll($eFinancialYear);

				$row = $this->readRegisterRow($eAsset, $eFinancialYear);

				$values[$year] = [round($row['netFinancialValue'], 2), round($row['fiscalNetValue'], 2), round($row['excess']['endFinancialYearValue'], 2)];

				$this->assertEquals(
					round($row['acquisitionValue'] - $row['economic']['endFinancialYearValue'] - $row['depreciation']['endFinancialYearValue'], 2),
					round($row['netFinancialValue'], 2),
					$regime.', '.$year.' : valeur brute − amortissements cumulés − dépréciations = valeur nette comptable'
				);

				if($isAccounting) {
					$this->assertEquals(AssetLib::getNetValue(AssetLib::getById($eAsset['id'])), round($row['netFinancialValue'], 2), $regime.', '.$year.' : le registre et la fiche disent la même valeur nette comptable');
				}

			}

			$this->assertEquals(
				[
					'2026' => [866.67, 960.0, 0.0],
					'2027' => [533.34, 720.0, 0.0],
					'2028' => [200.01, 480.0, 0.0],
					'2029' => [200.0, 240.0, 0.0],
					'2030' => [200.0, 0.0, 200.0],
				],
				$values,
				$regime.' : valeur nette comptable, valeur nette fiscale et 145 du registre de chaque exercice'
			);

			if($isAccounting) {

				$journal = $this->readExcessByYear($eAsset);

				$this->assertEquals(
					[0.0, 200.0, 0.0],
					[$journal['2029'], $journal['2030'], round(array_sum($journal) - $journal['2030'], 2)],
					$regime.' : la clôture de 2029 n\'écrit rien au 145, celle de 2030 y dote 200, les précédentes rien'
				);

			}

		});

	}

	/**
	 * Le même bien au micro-BA, les cinq exercices : l'abattement est réputé couvrir le linéaire, rien ne se réintègre
	 * ni ne se dote au 145 (`Asset::isExcessIn()`), et la valeur nette fiscale est le prix de revient moins le linéaire
	 * réputé sur la durée d'usage (BOI-BA-BASE-15-20 § 50) : 1 200 − 240 par an, jusqu'à 0 en 2030.
	 */
	public function testSlowerFiscalWithResidualMicro(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->addYears();

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);

		foreach(self::YEARS as $year) {
			// Sans build() : taxSystem.operations juge le changement de régime sur les écritures de l'exercice, et le décor
			// pose le micro-BA avant toute dotation de la fiche, l'impôt vidé comme incomeTax.micro le demande.
			\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear($year), ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'incomeTax' => NULL]);
		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$values = [];

		foreach(self::YEARS as $year) {

			$eFinancialYear = $this->findFinancialYearByYear($year);
			AssetLib::amortizeAll($eFinancialYear);

			$row = $this->readRegisterRow($eAsset, $eFinancialYear);
			$values[$year] = [round($row['netFinancialValue'], 2), round($row['fiscalNetValue'], 2), round($row['excess']['endFinancialYearValue'], 2)];

		}

		$this->assertEquals(
			[
				'2026' => [866.67, 960.0, 0.0],
				'2027' => [533.34, 720.0, 0.0],
				'2028' => [200.01, 480.0, 0.0],
				'2029' => [200.0, 240.0, 0.0],
				'2030' => [200.0, 0.0, 0.0],
			],
			$values,
			'au micro-BA, la valeur nette fiscale retranche du prix de revient le linéaire réputé'
		);

		// Les deux valeurs diffèrent : l'écran et le document imprimé ouvrent la colonne de la valeur nette fiscale
		$this->assertTrue(AmortizationUi::hasDistinctFiscalNetValue([$this->readRegisterRow($eAsset, $this->findFinancialYearByYear('2026'))]));

	}

	/**
	 * Une fiche reprise au premier exercice de F5 (01/01/2025), mise en service le 01/01/2022, au micro-BA : 10 000 sur
	 * dix ans, 1 000 par an de linéaire réputé. Les années 2022 à 2024, qu'aucun exercice de Ouvretaferme ne couvre,
	 * gardent le cumul repris de la fiche, 2 500, au cadre E (`\taxReturn\FixedAssetLib::isReputedBefore()`, décidé le
	 * 21/10/2026) ; seules 2025 et 2026 se comptent en réputé. La valeur nette fiscale du registre de 2026 vaut donc
	 * 10 000 − 2 500 − 2 000 = 5 500, et non 10 000 − 5 000 de linéaire depuis la mise en service.
	 *
	 * Puis le même bien au fiscal dégressif, avec 1 000 au 145 repris : le cumul repris des années d'avant compte aussi
	 * ce dérogatoire, et la valeur nette fiscale vaut 10 000 − 2 500 − 1 000 − 2 000 = 4 500.
	 *
	 * Dans les deux cas, elle égale la valeur que le cadre E retiendrait pour le bien sorti le jour de la clôture
	 * (`\taxReturn\FixedAssetLib::classifyAsset()`), sur une copie sortie en mémoire.
	 */
	public function testResumedBeforeFirstFinancialYearMicro(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->assertEquals('2025-01-01', \financialYear\FinancialYearLib::getFirstFinancialYear()['startDate'], 'le premier exercice de F5 est celui où la fiche est reprise');

		// Sans build() : une reprise se date dans un exercice ouvert (Asset::resumeDate.notOpen), et l'écran ne rouvre pas
		// un exercice clos. Le cas est celui d'une structure qui reprend ses fiches à son premier exercice, encore ouvert.
		\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$cAsset = [];

		foreach([Asset::LINEAR => 0.0, Asset::DEGRESSIVE => 1000.0] as $fiscalMode => $excess) {

			$eAsset = self::asset($this->findFinancialYearByYear('2026'), [
				'value' => 10000.0, 'acquisitionDate' => '2022-01-01', 'startDate' => '2022-01-01',
				'economicDuration' => 120, 'fiscalDuration' => 120, 'fiscalMode' => $fiscalMode,
				'resumeDate' => '2025-01-01',
			]);

			// La création reprend le cumul du plan rejoué (`AmortizationLib::resume()`) : la fiche le corrige ensuite, comme
			// une structure qui saisit le cumul de son ancien tableau.
			$fw = new \FailWatch();
			$eAsset->build(['economicAmortization', 'excessAmortization'], ['economicAmortization' => 2500.0, 'excessAmortization' => $excess]);
			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('cumul repris refusé : '.json_encode($fw->get())));

			AssetLib::update($eAsset, ['economicAmortization', 'excessAmortization']);

			$cAsset[$fiscalMode] = AssetLib::getById($eAsset['id']);

		}

		foreach(['2025', '2026', '2027'] as $year) {
			// Sans build() : comme au cas du micro-BA, le décor pose le régime après la saisie des fiches, l'impôt vidé
			// comme incomeTax.micro le demande.
			\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear($year), ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'incomeTax' => NULL]);
		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$values = [];

		foreach($cAsset as $fiscalMode => $eAsset) {

			$row = $this->readRegisterRow($eAsset, $eFinancialYear);
			$disposal = $this->readDisposalAtClosing($eAsset, $eFinancialYear);

			$values[$fiscalMode] = [round($row['fiscalNetValue'], 2), round(10000.0 - $disposal['deducted'], 2), $disposal['reputed']];

		}

		$this->assertEquals(
			[
				Asset::LINEAR => [5500.0, 5500.0, 2000.0],
				Asset::DEGRESSIVE => [4500.0, 4500.0, 2000.0],
			],
			$values,
			'valeur nette fiscale du registre de 2026, valeur du cadre E pour le bien sorti à la clôture, réputé de 2025 et 2026'
		);

	}

	/**
	 * Un bien de 10 000 mis en service le 01/01/2022, dix ans de durée d'usage, amorti au réel de 2022 à 2024 hors de
	 * Ouvretaferme, 4 500 déduits en dégressif, puis au micro-BA dès le premier exercice de F5 (01/01/2025). La fiche
	 * déclare ce cumul (`fiscalAmortizationBefore`) jusqu'au 01/01/2025 (`reputedFrom`) : les années 2022 à 2024 comptent
	 * ces 4 500 (`fiscalBefore`), et le réputé ne court que sur 2025 et 2026, 1 000 par an. La valeur nette fiscale du
	 * registre de 2026 vaut 10 000 − 4 500 − 2 000 = 3 500, et non 10 000 − 5 000 de linéaire depuis la mise en service.
	 *
	 * Elle égale la valeur que le cadre E retiendrait pour le bien sorti le jour de la clôture.
	 */
	public function testDeclaredBeforeMicro(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		foreach(['2025', '2026', '2027'] as $year) {
			// Sans build() : le décor pose le micro-BA avant la saisie de la fiche, dont le cumul déclaré demande un premier
			// exercice réputé (`Asset::isFiscalAmortizationBeforeDeclarable()`), l'impôt vidé comme incomeTax.micro le demande.
			\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear($year), ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'incomeTax' => NULL]);
		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$eAsset = self::asset($eFinancialYear, [
			'value' => 10000.0, 'acquisitionDate' => '2022-01-01', 'startDate' => '2022-01-01',
			'economicDuration' => 120, 'fiscalDuration' => 120,
			'fiscalAmortizationBefore' => 4500.0, 'reputedFrom' => '2025-01-01',
		]);

		$row = $this->readRegisterRow($eAsset, $eFinancialYear);
		$disposal = $this->readDisposalAtClosing($eAsset, $eFinancialYear);

		$this->assertEquals(
			[3500.0, 3500.0, 4500.0, 2000.0],
			[round($row['fiscalNetValue'], 2), round(10000.0 - $disposal['deducted'], 2), $disposal['fiscalBefore'], $disposal['reputed']],
			'valeur nette fiscale du registre de 2026, valeur du cadre E pour le bien sorti à la clôture, cumul déclaré, réputé de 2025 et 2026'
		);

	}

	/**
	 * La part conservée d'une cession partielle au micro-BA, seule fiche qui porte un excédent réintégré repris
	 * (`AssetLib::disposePartially()`). Le bien de 1 200, mis en service le 01/01/2026, 36 mois en comptabilité et 60 au
	 * fiscal, passe 2026 au réel : 400 amortis, 240 déduits, 160 réintégrés. 2027 et 2028 sont au micro-BA, où rien ne se
	 * réintègre. La moitié est vendue le 30/06/2028.
	 *
	 * La part conservée, de 600, reprend au 30/06/2028 la moitié du cumul du bien entier, 499,45, et la moitié du
	 * réintégré, 80. Le registre de 2028 l'amortit jusqu'au bout, 600, et la valeur nette fiscale avant le réputé vaut
	 * 600 − (600 − 80) = 80. Le réputé de 2027 et 2028 vaut 120 par an, 240. Les années qu'il remplace sortent de la
	 * fiche par la part de la reprise qu'elles ont constatée (`AmortizationLib::getResumedShare()`) : l'économique de
	 * 2027 et 2028, 400, et du réintégré rien, puisque seul 2026 en a réintégré. La valeur nette fiscale vaut donc
	 * 80 + 400 − 0 − 240 = 240, soit le prix de revient de la part, moins les 120 déduits en 2026 pour sa moitié, moins le
	 * réputé (CGI art. 39 duodecies 2 b, BOI-BA-BASE-15-20 § 50), celle du cadre E pour la part sortie à la clôture.
	 */
	public function testKeptPartReintegratedMicro(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->addYears();

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'economicDuration' => 36]);

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));

		foreach(['2027', '2028', '2029', '2030'] as $year) {
			// Sans build() : taxSystem.operations juge le changement de régime sur les écritures de l'exercice, et le décor
			// pose le micro-BA après la clôture de 2026 au réel, l'impôt vidé comme incomeTax.micro le demande.
			\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear($year), ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'incomeTax' => NULL]);
		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

		$eFinancialYear = $this->findFinancialYearByYear('2028');

		// La page connecte l'exercice qu'elle affiche, que la cession lit
		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYear;

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SALE, 'endedDate' => '2028-06-30', 'amountSold' => '300', 'vatRate' => '', 'disposedValue' => '600',
		], sale: FALSE);

		$eAssetKept = Asset::model()
			->select(Asset::getSelection())
			->whereSplitFrom($eAsset['id'])
			->get();

		$eAssetKept = AssetLib::getById($eAssetKept['id']);

		$row = $this->readRegisterRow($eAssetKept, $eFinancialYear);
		$disposal = $this->readDisposalAtClosing($eAssetKept, $eFinancialYear);
		$reputed = \taxReturn\FixedAssetLib::getReputed($eAssetKept, $eFinancialYear['endDate'], \taxReturn\FixedAssetLib::getFinancialYears());

		$this->assertEquals(
			[80.0, 0.0, 240.0, 240.0, 240.0],
			[(float)$eAssetKept['reintegratedAmortization'], $reputed['replaced']['reintegrated'], $reputed['reputed'], round($row['fiscalNetValue'], 2), round(600.0 - $disposal['deducted'], 2)],
			'réintégré repris, part remplacée par le réputé, réputé de 2027 et 2028, valeur nette fiscale du registre de 2028 et du cadre E'
		);

	}

	/**
	 * Une subvention d'équipement de 1 200, reprise sur 36 mois en comptabilité et saisie avec 60 mois au fiscal, au
	 * micro-BA : elle n'a pas de valeur nette fiscale réputée (BOI-BA-BASE-15-20 § 50 vise le prix de revient d'un élément
	 * d'actif cédé, BOI-BA-BASE-15-10 § 250 l'exclut des recettes). Sa ligne garde la valeur de ses cumuls,
	 * 1 200 − 400 = 800, et non 1 200 − 240 de linéaire réputé sur 60 mois, et un registre qui n'a qu'elle n'ouvre pas la
	 * colonne de la valeur nette fiscale.
	 */
	public function testGrantMicro(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$eAssetGrant = self::asset($eFinancialYear, ['accountNumber' => '131', 'accountLabel' => '13100000', 'economicDuration' => 36]);

		// Sans build() : comme au cas du micro-BA, le décor pose le régime après la saisie de la subvention, l'impôt vidé
		// comme incomeTax.micro le demande.
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'incomeTax' => NULL]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$row = $this->readRegisterRow($eAssetGrant, $eFinancialYear, 'grant');

		$this->assertEquals(
			[60, 800.0, 800.0, FALSE],
			[(int)$eAssetGrant['fiscalDuration'], round($row['netFinancialValue'], 2), round($row['fiscalNetValue'], 2), AmortizationUi::hasDistinctFiscalNetValue([$row])],
			'durée d\'usage saisie, valeur nette comptable et valeur nette fiscale de la subvention au micro-BA, colonne de la valeur nette fiscale'
		);

	}

	/**
	 * Un dérogatoire ordinaire avec valeur résiduelle : 1 200, valeur résiduelle 200, 60 mois en comptabilité (200 par
	 * an) et 36 au fiscal (400 par an), mis en service le 01/01/2026. Le 145 monte à 200, 400, 600, puis la reprise le
	 * ramène à 400 et 200 : les 200 que la comptabilité n'amortit pas y restent. La valeur nette fiscale vaut
	 * 1 200 − 200 − 200 = 800, puis 400, et 0 dès la fin du plan fiscal ; elle ne passe jamais sous 0. Avant, elle
	 * partait de la base comptable (1 000) et finissait à −200.
	 */
	public function testOrdinaryExcessWithResidual(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->addYears();

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 60, 'fiscalDuration' => 36]);

		$values = [];

		foreach(self::YEARS as $year) {

			$eFinancialYear = $this->findFinancialYearByYear($year);
			AssetLib::amortizeAll($eFinancialYear);

			$row = $this->readRegisterRow($eAsset, $eFinancialYear);
			$values[$year] = [round($row['netFinancialValue'], 2), round($row['fiscalNetValue'], 2), round($row['excess']['endFinancialYearValue'], 2)];

		}

		$this->assertEquals(
			[
				'2026' => [1000.0, 800.0, 200.0],
				'2027' => [800.0, 400.0, 400.0],
				'2028' => [600.0, 0.0, 600.0],
				'2029' => [400.0, 0.0, 400.0],
				'2030' => [200.0, 0.0, 200.0],
			],
			$values,
			'valeur nette comptable, valeur nette fiscale et 145 de chaque exercice : la valeur nette fiscale finit à 0, jamais en dessous'
		);

	}

	/**
	 * Le bien au fiscal plus lent vendu 500 le 30/06/2028 : la valeur nette fiscale du registre de 2027 (720), moins
	 * l'annuité fiscale de la période de sortie (119,33, au prorata des jours), égale celle que la cession retient au
	 * cadre E (`\taxReturn\FixedAssetLib::getAssetDisposal()`), où la sortie déduit le réintégré qui reste.
	 */
	public function testDisposalMatchesTaxReturn(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->addYears();

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
		AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

		$row = $this->readRegisterRow($eAsset, $this->findFinancialYearByYear('2027'));

		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::SALE, 'endedDate' => '2028-06-30', 'amountSold' => 500.0], simulate: FALSE);

		$disposal = \taxReturn\FixedAssetLib::getAssetDisposal(AssetLib::getById($eAsset['id']), $this->findFinancialYearByYear('2028'));

		$period = array_find(AmortizationLib::computeTable(AssetLib::getById($eAsset['id'])), fn($period) => $period['financialYear']['startDate'] === '2028-01-01');

		$this->assertEquals(
			[720.0, 119.33, 600.67, 600.67],
			[round($row['fiscalNetValue'], 2), round($period['fiscalAmortizationValue'], 2), $disposal['netValue'], round($row['fiscalNetValue'] - $period['fiscalAmortizationValue'], 2)],
			'le registre de 2027 dit 720, la cession de 2028 retient 720 − 119,33'
		);

		$rowDisposal = $this->readRegisterRow($eAsset, $this->findFinancialYearByYear('2028'));

		$this->assertEquals([0.0, 0.0], [round($rowDisposal['netFinancialValue'], 2), round($rowDisposal['fiscalNetValue'], 2)], 'sorti en 2028, le registre de 2028 ne lui donne plus de valeur nette');

	}

	/**
	 * La colonne de la valeur nette fiscale du registre, imprimé (`AmortizationUi::getPdfColumns()`) comme à l'écran : elle paraît
	 * pour le bien au fiscal plus lent, dont la valeur nette fiscale diffère sans aucun mouvement au 145, et le bloc du
	 * dérogatoire reste fermé. Pour un bien dont les deux plans se confondent, une seule colonne de valeur nette.
	 */
	public function testPdfColumnsFiscalNetValue(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$eAssetSlower = self::asset($eFinancialYear, ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);
		$eAssetPlain = self::asset($eFinancialYear, ['value' => 1200.0]);

		AssetLib::amortizeAll($eFinancialYear);

		$rowSlower = $this->readRegisterRow($eAssetSlower, $eFinancialYear);
		$rowPlain = $this->readRegisterRow($eAssetPlain, $eFinancialYear);

		// Le registre à l'écran ouvre sa colonne sur la même donnée (`AmortizationUi::getDepreciationTable()`)
		$this->assertEquals(
			[TRUE, FALSE],
			[AmortizationUi::hasDistinctFiscalNetValue([$rowSlower]), AmortizationUi::hasDistinctFiscalNetValue([$rowPlain])],
			'les deux valeurs nettes diffèrent pour le seul bien au fiscal plus lent'
		);

		$columnsSlower = AmortizationUi::getPdfColumns([$rowSlower]);
		$columnsPlain = AmortizationUi::getPdfColumns([$rowPlain]);

		$this->assertEquals(
			[TRUE, FALSE, FALSE, FALSE],
			[isset($columnsSlower['fiscalNet']), isset($columnsSlower['excessEnd']), isset($columnsPlain['fiscalNet']), isset($columnsPlain['excessEnd'])],
			'la valeur nette fiscale paraît seule pour le bien au fiscal plus lent, et ne paraît pas pour le bien sans écart'
		);

		$this->assertTrue($columnsSlower['net'] !== $columnsPlain['net'], 'la colonne de la valeur nette ne porte pas le même titre quand les deux valeurs diffèrent');

	}

	/**
	 * Les exercices 2028 à 2030, copies de 2027, avec le plan comptable dupliqué par
	 * `AccountLib::duplicateForFinancialYear()`. Tout vit dans la transaction du test.
	 */
	private function addYears(): void {

		$eFinancialYearModel = $this->findFinancialYearByYear('2027');

		foreach(['2028', '2029', '2030'] as $year) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => $year.'-01-01', 'endDate' => $year.'-12-31', 'status' => \financialYear\FinancialYear::OPEN,
				'incomeTax' => NULL,
				'createdBy' => $this->getUser(),
			] + $eFinancialYearModel->extracts(['plan', 'legalCategory', 'accountingMode', 'accountingType', 'taxSystem']));

			// Sans build() : les valeurs recopiées de 2027 l'ont passé à sa création, seules les dates changent, et elles
			// ne chevauchent aucun exercice de F5 (startDate.overlap, endDate.overlap).
			\financialYear\FinancialYear::model()->insert($eFinancialYear);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);
			\account\AccountLib::duplicateForFinancialYear($eFinancialYear);

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Le régime ne change pas en cours d'exercice dans le produit : le cas le pose sur les cinq exercices à chaque tour,
	 * comme `ExcessRecoveryBoundTest::setRegime()`. FinancialYearLib mémoïse les exercices, d'où la purge.
	 */
	private function setRegimes(string $accountingMode, bool $hasVat): void {

		foreach(self::YEARS as $year) {

			// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures.
			\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear($year), [
				'accountingMode' => $accountingMode,
				'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : \financialYear\FinancialYear::ACCRUAL,
			]);

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, '2026-01-01');

	}

	/** Le 145 que le journal crédite pour la fiche, par année, net de ce qu'il débite. */
	private function readExcessByYear(Asset $eAsset): array {

		$years = array_fill_keys(self::YEARS, 0.0);

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount', 'date']])
			->whereAsset($eAsset)
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];

			if(str_starts_with($eOperation['accountLabel'], (string)\account\AccountSetting::EXCESS_AMORTIZATION_CLASS)) {
				$sign = ($eOperation['type'] === \journal\OperationElement::CREDIT) ? 1 : -1;
				$year = mb_substr($eOperation['date'], 0, 4);
				$years[$year] = round($years[$year] + $sign * (float)$eOperation['amount'], 2);
			}

		}

		return $years;

	}

	/**
	 * Ce que le cadre E retiendrait pour le bien sorti le jour de la clôture (`\taxReturn\FixedAssetLib::classifyAsset()`),
	 * sur une copie sortie en mémoire : la valeur nette fiscale du registre doit l'égaler.
	 */
	private function readDisposalAtClosing(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		$eAssetOut = clone $eAsset;
		$eAssetOut['endedDate'] = $eFinancialYear['endDate'];
		$eAssetOut['status'] = Asset::SCRAPPED;
		$eAssetOut['disposalReason'] = Asset::SCRAPPING;
		$eAssetOut['amountSold'] = 0.0;

		return \taxReturn\FixedAssetLib::classifyAsset($eAssetOut, AmortizationLib::getRegisterRow($eAssetOut, $eFinancialYear), \taxReturn\FixedAssetLib::getFinancialYears(), 0.0);

	}

	/** La ligne de la fiche au registre de l'exercice, lue comme le registre la lit, parmi les fiches ou parmi les subventions. */
	private function readRegisterRow(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $type = 'asset'): array {

		foreach(AmortizationLib::getByFinancialYear($eFinancialYear, $type) as $row) {
			if($row['id'] === $eAsset['id']) {
				return $row;
			}
		}

		$this->assertTrue(FALSE, 'la fiche '.$eAsset['id'].' figure au registre de l\'exercice ouvert le '.$eFinancialYear['startDate']);

		return [];

	}

}
?>
