<?php
namespace asset;

/**
 * L'excédent comptable réintégré et pas encore déduit d'un bien au fiscal plus lent, partagé par la cession partielle
 * (`AssetLib::disposePartially()`, colonne `reintegratedAmortization` de la part conservée). La règle est déduite du
 * BOI-BIC-AMT-10-40-10 § 40 et du BOI-BIC-PVMV-10-20 § 30 : chaque part garde le réintégré qui lui revient, la part
 * cédée le déduit à sa sortie, la part conservée sur la suite de son plan, et rien ne se perd ni ne se compte deux fois.
 *
 * Le bien de référence vaut 1 200, résiduelle 200, 36 mois au comptable et 60 au fiscal, mis en service le
 * 01/01/2026 : la comptabilité amortit 333,33 par an, le fiscal 240, et l'excédent de 93,33 se réintègre chaque année.
 *
 * Chaque vie se juge sur deux comptes :
 * - le fiscal admis de la part conservée égale sa base : son cumul fiscal repris (économique repris moins la colonne)
 *   plus les annuités fiscales de son plan ;
 * - chaque euro réintégré est déduit une fois. Réintégré : FN de chaque exercice, période de sortie de chaque fiche
 *   sortie comprise, au nom de la fiche qui sort. Déduit : FR de chaque exercice, où chaque sortie déduit ce que le cadre
 *   E retranche de sa valeur nette fiscale (décidé le 2026-12-01).
 *
 * Sur F5, exercices civils de 2026 à 2031 au réel, 2026 et 2027 venant du décor. Tout vit dans la transaction du test.
 *
 * Lancement : dev/test package=asset file=PartialDisposalReintegrated
 */
class PartialDisposalReintegratedTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const REFERENCE = ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36];

	const YEARS = ['2026', '2027', '2028', '2029', '2030', '2031'];

	/** FN et FR que les fiches du décor portent seules, lus avant les fiches du cas (`readExcessTotal()`). */
	private array $excessDecor = [0.0, 0.0];

	/**
	 * Moitié vendue le 30/06/2027, 2026 clos. La part conservée reçoit 0,5 × (93,33 réintégrés en 2026 + 46,41 sur la
	 * période de sortie) = 69,87, la moitié de ce qu'une vente totale du même bien le même jour déduirait au cadre E.
	 * Son cumul fiscal repris vaut 249,54 − 69,87 = 179,67, la moitié des 359,33 du bien entier. Son plan finit
	 * le 31/12/2030 : 179,67 + 60,33 + 120 + 120 + 120 = 600, sa base.
	 *
	 * FN 2026 réintègre 93,33 au nom du bien entier. FN 2027 réintègre 69,88 : la période de sortie entière (46,41) au
	 * nom de la fiche d'origine, qui l'a amortie, puis la propre période de la part conservée (23,47) à son nom, sans
	 * sa moitié de la période de sortie, déjà réintégrée et gardée dans sa colonne (décidé le 2026-12-01). FR 2027 déduit
	 * les 69,87 que le cadre E de la part cédée retranche de sa valeur nette fiscale, puis 120 en 2029 et 20 en 2030.
	 */
	public function testReferenceLife(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		// Les fiches du décor de F5 ont leur propre FN en 2027, que la liasse compte aussi
		$this->excessDecor = $this->readExcessTotal('2027');

		$eAsset = $this->assetClosed(self::REFERENCE, ['2026']);
		$eAssetKept = $this->disposePartially($eAsset, 600.0, '2027-06-30');

		$this->assertEquals([69.87, 249.54, 0.0], [$eAssetKept['reintegratedAmortization'], $eAssetKept['economicAmortization'], $eAssetKept['excessAmortization']], 'la part conservée reçoit la moitié du réintégré non déduit');
		// Lu avant assertShared(), dont la vente totale du bien jumeau porte son propre FN en 2027
		$this->assertEquals([69.88, 69.87], array_map(fn($amounts) => round($amounts, 2), $this->readExcessTotal('2027')), 'la liasse de 2027 porte en FN les 69,88 des deux fiches de plus que le décor, et déduit en FR les 69,87 de la part cédée');

		$this->assertShared($eAsset, $eAssetKept, self::REFERENCE, ['2026'], '2027-06-30');

		$this->closeAll($eAssetKept, ['2027', '2028', '2029', '2030']);

		$this->assertEquals(600.0, $this->getFiscalAdmitted($eAssetKept), 'le fiscal admis de la part conservée égale sa base');

		$this->assertEquals(
			[
				'2026' => [[$eAsset['id'], 93.33, 0.0]],
				'2027' => [[$eAsset['id'], 46.41, 69.87], [$eAssetKept['id'], 23.47, 0.0]],
				'2028' => [[$eAssetKept['id'], 46.66, 0.0]],
				'2029' => [[$eAssetKept['id'], 0.0, 120.0]],
				'2030' => [[$eAssetKept['id'], 0.0, 20.0]],
			],
			$this->readExcessReintegrationByYear([$eAsset, $eAssetKept], ['2026', '2027', '2028', '2029', '2030']),
			'FN compte la période de sortie au nom du bien entier, puis la part conservée seule, et FR déduit le reste'
		);

		$this->assertEquals(69.87, $this->readDisposalReintegrated($eAsset, '2027'), 'le cadre E de la part cédée déduit sa moitié');
		$this->assertEquals(0.0, $this->getBalance([$eAsset, $eAssetKept], ['2026', '2027', '2028', '2029', '2030']), 'chaque euro réintégré est déduit une fois');

	}

	/**
	 * La part conservée du cas de référence, sortie le 30/06/2029 par une vente, une mise au rebut, puis un sinistre :
	 * le cadre E déduit ce que FR n'a pas déduit, colonne comprise, quelle que soit la sortie.
	 */
	public function testKeptPartDisposed(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		foreach([Asset::SALE, Asset::SCRAPPING, Asset::LOSS] as $reason) {

			$eAsset = $this->assetClosed(self::REFERENCE, ['2026']);
			$eAssetKept = $this->disposePartially($eAsset, 600.0, '2027-06-30');

			$this->closeAll($eAssetKept, ['2027', '2028']);
			$this->dispose($eAssetKept, $reason, '2029-06-30');

			// 69,87 repris, plus 23,47 et 46,66 réintégrés par la part conservée, moins rien de déduit avant 2029
			$this->assertEquals(140.0, $this->readDisposalReintegrated($eAssetKept, '2029'), $reason.' : le cadre E de la part conservée déduit sa colonne et ce que FR n\'a pas déduit');
			$this->assertEquals(0.0, $this->getBalance([$eAsset, $eAssetKept], ['2026', '2027', '2028', '2029']), $reason.' : chaque euro réintégré est déduit une fois');

		}

	}

	/**
	 * Les trois liasses de l'exercice de la sortie et de la vie du bien (décidé le 2026-12-01). Le résultat comptable
	 * de l'exercice de la sortie porte la moins-value comptable, et la plus-value fiscale retranche en plus de la valeur
	 * nette fiscale le réintégré non déduit (`reintegratedOnDisposal`) : la 350 de la 2033-B, FR de la 2139-B et WZ
	 * de la 2143 le déduisent, et chaque euro réintégré est déduit une fois sur la vie du bien.
	 *
	 * Vente totale du bien de référence le 30/06/2027, 2026 clos : 318 = 46 (46,41 de la période de sortie), la 350
	 * déduit les 139,74 du cadre E, arrondis à 140. Sur la vie, FN réintègre 93 + 46 = 139 et FR déduit 140 : chaque
	 * liasse arrondit à l'euro le total de son exercice, et les 139,74 réintégrés sont déduits au centime.
	 */
	public function testTaxReturns(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$years = ['2026', '2027', '2028', '2029', '2030'];
		$decor = $this->readTaxReturns($years);

		// Vente totale
		$eAsset = $this->assetClosed(self::REFERENCE, ['2026']);
		$this->dispose($eAsset, Asset::SALE, '2027-06-30');

		$sale = $this->readTaxReturns($years, $decor);

		$this->assertEquals(['318' => 46, '350' => 140], $sale['2027']['2033'], '2033 de 2027 : 318 réintègre la période de sortie, la 350 déduit le réintégré que le cadre E retranche');
		$this->assertEquals([139, 140], $this->sumTaxReturns($sale, '2033'), '2033 : 93 + 46 réintégrés, 140 déduits, chaque exercice arrondi à l\'euro');
		$this->assertEquals([139, 140], $this->sumTaxReturns($sale, '2139'), '2139 : FN et FR');
		$this->assertEquals([139, 140], $this->sumTaxReturns($sale, '2143'), '2143 : WF et WZ');
		$this->assertEquals(0.0, $this->getBalance([$eAsset], $years), 'vente totale : au centime, chaque euro réintégré est déduit une fois');

		$this->assertTrue(str_contains($this->readDeductionLines('2027'), \util\TextUi::money(139.74)), 'le panneau de FR de 2027 montre à part, au centime, la déduction de la sortie');

	}

	/**
	 * Sinistre du bien de référence le 30/06/2027, 2026 clos, indemnité accordée le 15/03/2028. La plus-value se
	 * réalise à l'accord (BOI-BIC-PVMV-20-30-10 § 380) : 2027 réintègre la période de sortie et ne déduit rien de
	 * l'excédent, 2028 relit la sortie comme une cession ordinaire et déduit les 139,74, arrondis à 140, en plus de la
	 * valeur nette passée en charge en 2027 (`lossDeducted`). Déduire aussi en 2027 compterait deux fois le même
	 * réintégré (`FixedAssetLib::getExcessReintegration()`, `isIndemnityAfter`).
	 */
	public function testLossIndemnifiedLater(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$this->setClock('2030-06-15 12:00:00');

		$years = ['2027', '2028'];
		$decor = $this->readTaxReturns($years);

		$eAsset = $this->assetClosed(self::REFERENCE, ['2026']);
		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => Asset::LOSS, 'endedDate' => '2027-06-30', 'amountSold' => 300.0, 'indemnityDate' => '2028-03-15'], simulate: FALSE);

		// La date d'accord écrite sans build(), comme DisposalFiscalPlanTest l'écrit : seul le chemin web la pose à la
		// sortie (disposeFromInput()), et sa règle (Asset::indemnityDate.financialYear) est éprouvée par LossIndemnityTest.
		Asset::model()->update(AssetLib::getById($eAsset['id']), ['indemnityDate' => '2028-03-15']);

		$read = $this->readTaxReturns($years, $decor);

		$this->assertEquals(
			['2033' => ['318' => 46, '350' => 0], '2139' => ['FN' => 46, 'FR' => 0], '2143' => ['WF' => 46, 'WZ' => 0]],
			$read['2027'],
			'2027 réintègre la période de sortie et ne déduit pas l\'excédent, l\'indemnité venant en 2028'
		);

		$this->assertEquals(
			['2033' => ['318' => 0, '350' => 140], '2139' => ['FN' => 0, 'FR' => 140], '2143' => ['WF' => 0, 'WZ' => 841]],
			$read['2028'],
			'2028 déduit l\'excédent avec la valeur nette passée en charge, 701 + 140 en WZ'
		);

	}

	/**
	 * Moitié du bien de référence vendue le 30/06/2027, la part conservée close jusqu'en 2030 : FR 2027 déduit les
	 * 69,87 de la part cédée, puis la part conservée déduit les siens sur la suite de son plan.
	 */
	public function testTaxReturnsPartial(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$years = ['2026', '2027', '2028', '2029', '2030'];
		$decor = $this->readTaxReturns($years);

		$eAsset = $this->assetClosed(self::REFERENCE, ['2026']);
		$eAssetKept = $this->disposePartially($eAsset, 600.0, '2027-06-30');
		$this->closeAll($eAssetKept, ['2027', '2028', '2029', '2030']);

		$cut = $this->readTaxReturns($years, $decor);

		$this->assertEquals(['318' => 70, '350' => 70], $cut['2027']['2033'], '2033 de 2027 en coupe : 69,88 réintégrés, 69,87 déduits pour la part cédée');

		$this->assertEquals(
			['2026' => [93, 0], '2027' => [70, 70], '2028' => [47, 0], '2029' => [0, 120], '2030' => [0, 20]],
			array_map(fn($forms) => array_values($forms['2139']), $cut),
			'coupe : FR 2027 déduit la part cédée, 2029 et 2030 la part conservée'
		);

		foreach(['2033', '2139', '2143'] as $form) {
			$this->assertEquals([210, 210], $this->sumTaxReturns($cut, $form), $form.' en coupe : 93 + 70 + 47 réintégrés, 70 + 120 + 20 déduits');
		}

		$this->assertEquals(0.0, $this->getBalance([$eAsset, $eAssetKept], $years), 'coupe : au centime, chaque euro réintégré est déduit une fois');

	}

	/**
	 * Une structure sans cession : la 350 et FR ne déduisent que la suite du plan, comme sans la règle de la sortie.
	 * Le bien de référence, jamais sorti, réintègre 93,33 par an de 2026 à 2028 et déduit 240 en 2029 et 40 en 2030.
	 */
	public function testTaxReturnsWithoutDisposal(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$years = ['2026', '2027', '2028', '2029', '2030'];
		$decor = $this->readTaxReturns($years);

		$eAsset = $this->assetClosed(self::REFERENCE, $years);

		$life = $this->readTaxReturns($years, $decor);

		$this->assertEquals(
			['2026' => [93, 0], '2027' => [93, 0], '2028' => [93, 0], '2029' => [0, 240], '2030' => [0, 40]],
			array_map(fn($forms) => array_values($forms['2139']), $life),
			'sans cession : FR ne déduit que la suite du plan, en 2029 et 2030'
		);

		foreach(['2033', '2139', '2143'] as $form) {
			$this->assertEquals([279, 280], $this->sumTaxReturns($life, $form), $form.' sans cession : 93 × 3 réintégrés, 240 + 40 déduits, chaque exercice arrondi à l\'euro');
		}

		foreach($years as $year) {

			$eFinancialYear = $this->findFinancialYearByYear($year);
			$amortizations = AmortizationLib::getByAssets(AssetLib::getAssetsByFinancialYear($eFinancialYear), $eFinancialYear);

			$this->assertEquals(
				\taxReturn\FixedAssetLib::getExcessReintegration($amortizations, $eFinancialYear, []),
				$this->getExcessReintegration($eFinancialYear),
				$year.' : sans cession, la liasse lit ce que la suite du plan seule déduit'
			);

		}

		$this->assertEquals(0.0, $this->getBalance([$eAsset], $years), 'sans cession, chaque euro réintégré est déduit une fois');

		$this->assertFalse(str_contains($this->readDeductionLines('2029'), '/immobilisation/'.$eAsset['id']), 'sans cession, le panneau de FR ne détaille aucune sortie');

	}

	/**
	 * La cession partielle au dernier exercice du plan comptable (le 30/06/2028), puis pendant le rattrapage du fiscal
	 * (le 30/06/2029), où la période de sortie du bien entier déduit au lieu de réintégrer. Cette déduction ne passe
	 * pas en FR au titre de la période : la part cédée la déduit à sa sortie, et la part conservée la garde dans sa
	 * colonne.
	 */
	public function testDisposedLate(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		foreach(['2028-06-30' => ['2026', '2027'], '2029-06-30' => ['2026', '2027', '2028']] as $date => $closed) {

			$eAsset = $this->assetClosed(self::REFERENCE, $closed);
			$eAssetKept = $this->disposePartially($eAsset, 600.0, $date);

			$this->assertShared($eAsset, $eAssetKept, self::REFERENCE, $closed, $date);

			$this->closeAll($eAssetKept, array_filter(['2028', '2029', '2030'], fn($year) => $year >= mb_substr($date, 0, 4)));

			$this->assertEquals(600.0, $this->getFiscalAdmitted($eAssetKept), $date.' : le fiscal admis de la part conservée égale sa base');
			$this->assertEquals(0.0, $this->getBalance([$eAsset, $eAssetKept], ['2026', '2027', '2028', '2029', '2030']), $date.' : chaque euro réintégré est déduit une fois');

		}

	}

	/**
	 * Les mêmes comptes sur des plans dégressifs : comptable dégressif sur 36 mois et fiscal linéaire sur 60, puis
	 * comptable linéaire sur 36 mois et fiscal dégressif sur 60.
	 */
	public function testDegressive(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$profiles = [
			'comptable dégressif plus court' => ['value' => 1200.0, 'residualValue' => 200.0, 'economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 36],
			'fiscal dégressif plus long' => ['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36, 'fiscalMode' => Asset::DEGRESSIVE],
		];

		foreach($profiles as $name => $profile) {

			$eAsset = $this->assetClosed($profile, ['2026']);
			$eAssetKept = $this->disposePartially($eAsset, 600.0, '2027-06-30');

			$this->assertShared($eAsset, $eAssetKept, $profile, ['2026'], '2027-06-30');

			$this->closeAll($eAssetKept, ['2027', '2028', '2029', '2030']);

			$this->assertEquals(600.0, $this->getFiscalAdmitted($eAssetKept), $name.' : le fiscal admis de la part conservée égale sa base');
			$this->assertEquals(0.0, $this->getBalance([$eAsset, $eAssetKept], ['2026', '2027', '2028', '2029', '2030']), $name.' : chaque euro réintégré est déduit une fois');

		}

	}

	/**
	 * La moitié vendue le 30/06/2027, puis le tiers de la part conservée le 30/06/2028. La seconde part conservée
	 * reçoit les deux tiers de ce que la première n'avait pas déduit, colonne comprise, et la seconde part cédée le
	 * tiers, ramené à sa part par `projectPartialDisposal()`. Les trois parts déduisent ensemble ce qui a été réintégré.
	 */
	public function testChain(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$eAsset = $this->assetClosed(self::REFERENCE, ['2026']);
		$eAssetKept = $this->disposePartially($eAsset, 600.0, '2027-06-30');

		$this->close($eAssetKept, '2027');
		$eAssetKeptSecond = $this->disposePartially($eAssetKept, 200.0, '2028-06-30');

		// 69,87 repris, 23,47 réintégrés en 2027, 23,20 sur la période de sortie de 2028
		$this->assertEquals(
			[116.54, 38.85, 77.69],
			[
				round($this->readDisposalReintegrated($eAssetKept, '2028') + $eAssetKeptSecond['reintegratedAmortization'], 2),
				$this->readDisposalReintegrated($eAssetKept, '2028'),
				$eAssetKeptSecond['reintegratedAmortization'],
			],
			'le tiers à la seconde part cédée, les deux tiers à la seconde part conservée'
		);

		$this->closeAll($eAssetKeptSecond, ['2028', '2029', '2030']);

		$this->assertEquals(400.0, $this->getFiscalAdmitted($eAssetKeptSecond), 'le fiscal admis de la seconde part conservée égale sa base');
		$this->assertEquals(0.0, $this->getBalance([$eAsset, $eAssetKept, $eAssetKeptSecond], ['2026', '2027', '2028', '2029', '2030']), 'chaque euro réintégré est déduit une fois');

	}

	/**
	 * Le plan réintègre selon le régime fiscal de l'exercice, pas selon sa tenue (`Asset::isExcessIn()`) : au réel, la
	 * colonne reçoit 69,87 en comptabilité comme au livre des recettes, avec ou sans TVA.
	 */
	public function testEachRegime(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// La fiche se saisit en comptabilité complète : au livre des recettes, une fiche n'a pas de plan dérogatoire.
			$this->setRegimes(\financialYear\FinancialYear::ACCOUNTING, TRUE);
			$eAsset = self::asset($this->findFinancialYearByYear('2026'), self::REFERENCE);
			$this->setRegimes($accountingMode, $hasVat);

			$this->close($eAsset, '2026');
			$eAssetKept = $this->disposePartially($eAsset, 600.0, '2027-06-30');

			$this->assertEquals(69.87, $eAssetKept['reintegratedAmortization'], $regime.' : la colonne reçoit ce que le plan a réintégré');

		});

	}

	/**
	 * Une fiche sans écart entre ses deux plans, 1 200 sur 60 mois des deux côtés, moitié vendue le 30/06/2027 : la
	 * colonne reste à 0 et le plan de la part conservée est celui d'avant la colonne, mesuré sur l'arbre d'avant elle.
	 */
	public function testWithoutGap(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$eAsset = $this->assetClosed([], ['2026']);
		$eAssetKept = $this->disposePartially($eAsset, 600.0, '2027-06-30');

		$this->assertEquals(0.0, $eAssetKept['reintegratedAmortization'], 'rien à partager');

		$plan = [];
		foreach(AmortizationLib::computeTable($eAssetKept) as $period) {
			$plan[$period['financialYear']['startDate']] = [$period['amortizationValue'], $period['reintegrated'], $period['reintegratedDeducted']];
		}

		// Mesuré : la branche sans volet fiscal de `computeTable()` rend le plan économique sans lire la colonne
		$this->assertEquals(
			['2027-01-01' => [60.33, 0.0, 0.0], '2028-01-01' => [120.0, 0.0, 0.0], '2029-01-01' => [120.0, 0.0, 0.0], '2030-01-01' => [120.0, 0.0, 0.0]],
			$plan,
			'le plan de la part conservée'
		);

	}

	/**
	 * Le cumul fiscal repris d'une part conservée retranche sa colonne : le montant déjà amorti, dérogatoire compris,
	 * ne descend pas sous elle. 69,87 passe, 69,86 est refusé.
	 */
	public function testBuildBelowReintegrated(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$eAsset = $this->assetClosed(self::REFERENCE, ['2026']);
		$eAssetKept = $this->disposePartially($eAsset, 600.0, '2027-06-30');

		\structure\Structure::getConnected()['eFinancialYear'] = $this->findFinancialYearByYear('2027');

		$fails = [];

		foreach(['69.87', '69.86'] as $economicAmortization) {

			$fw = new \FailWatch();
			AssetLib::getById($eAssetKept['id'])->build(['economicAmortization'], ['economicAmortization' => $economicAmortization]);
			$fails[$economicAmortization] = array_map(fn(array $fail) => $fail[1], $fw->get());

		}

		$this->assertEquals(['69.87' => [], '69.86' => ['Asset::economicAmortization.reintegrated']], $fails, 'le montant déjà amorti ne descend pas sous la colonne');

	}

	/**
	 * La part conservée du cas de référence, retouchée par le formulaire avant toute clôture : durée et mode fiscaux
	 * alignés sur le comptable, résiduelle à 0. Plus rien ne sépare ses deux plans, mais sa colonne reste à déduire, et
	 * la fiche garde son volet fiscal pour la déduire (`AssetLib::hasFiscalDivergence()`). Sans lui, la moitié conservée
	 * du réintégré de 2026 et de la période de sortie, 46,66, n'était jamais déduite.
	 */
	public function testRetouchedKeptPart(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$eAsset = $this->assetClosed(self::REFERENCE, ['2026']);
		$eAssetKept = $this->disposePartially($eAsset, 600.0, '2027-06-30');

		\structure\Structure::getConnected()['eFinancialYear'] = $this->findFinancialYearByYear('2027');

		$eAssetKept = AssetLib::getById($eAssetKept['id']);

		$fw = new \FailWatch();
		$eAssetKept->build(AssetLib::getPropertiesUpdate(), [
			'acquisitionDate' => $eAssetKept['acquisitionDate'],
			'acquisitionVat' => $eAssetKept['acquisitionVat'],
			'accountNumber' => $eAssetKept['accountNumber'],
			'accountLabel' => $eAssetKept['accountLabel'],
			'value' => $eAssetKept['value'],
			'residualValue' => 0.0,
			'economicMode' => Asset::LINEAR,
			'fiscalMode' => Asset::LINEAR,
			'startDate' => $eAssetKept['startDate'],
			'description' => $eAssetKept['description'],
			'economicDuration' => 36,
			'economicDurationScale' => 'month',
			'fiscalDuration' => 36,
			'fiscalDurationScale' => 'month',
			'isExcess' => FALSE,
			'economicAmortization' => $eAssetKept['economicAmortization'],
			'excessAmortization' => $eAssetKept['excessAmortization'],
		]);

		$this->assertEquals([], $fw->get(), 'le formulaire accepte la retouche');

		AssetLib::update($eAssetKept, AssetLib::getPropertiesUpdate());

		$eAssetKept = AssetLib::getById($eAssetKept['id']);

		$this->assertEquals([TRUE, 69.87, 36, 0.0], [$eAssetKept['isExcess'], $eAssetKept['reintegratedAmortization'], $eAssetKept['fiscalDuration'], $eAssetKept['residualValue']], 'la fiche retouchée garde son volet fiscal et sa colonne');

		$this->closeAll($eAssetKept, ['2027', '2028', '2029', '2030']);

		$this->assertEquals(600.0, $this->getFiscalAdmitted($eAssetKept), 'le fiscal admis de la part conservée égale sa base');
		$this->assertEquals(0.0, $this->getBalance([$eAsset, $eAssetKept], ['2026', '2027', '2028', '2029', '2030']), 'chaque euro réintégré est déduit une fois');

	}

	/**
	 * Le profil où la part cédée, lue sur sa propre projection, dépassait de 0,01 le bien entier : 1 200, résiduelle 200,
	 * 36 mois des deux côtés, dégressif au comptable et linéaire au fiscal, mis en service au 01/01 ou au 01/07/2026, et
	 * moitié vendue à la fin du plan comptable ou trois mois après. Le bien entier n'a plus rien à déduire, et la colonne
	 * prenait le reste, −0,01. Les deux parts se lisent maintenant sur le bien entier (`AssetLib::getReintegratedKept()`) :
	 * chacune reste entre 0 et lui, et leur somme le vaut.
	 */
	public function testSharedWithinWhole(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$cases = [
			'01/01/2026, fin du plan' => ['2026-01-01', '2028-12-31', ['2026', '2027']],
			'01/01/2026, trois mois après' => ['2026-01-01', '2029-03-31', ['2026', '2027', '2028']],
			'01/07/2026, fin du plan' => ['2026-07-01', '2029-06-30', ['2026', '2027', '2028']],
			'01/07/2026, trois mois après' => ['2026-07-01', '2029-09-30', ['2026', '2027', '2028']],
		];

		foreach($cases as $name => [$startDate, $endedDate, $closed]) {

			$profile = ['value' => 1200.0, 'residualValue' => 200.0, 'economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 36, 'fiscalDuration' => 36, 'acquisitionDate' => $startDate, 'startDate' => $startDate];

			$eAsset = $this->assetClosed($profile, $closed);
			$eAssetKept = $this->disposePartially($eAsset, 600.0, $endedDate);

			$whole = $this->sellTwin($profile, $closed, $endedDate);
			$disposed = $this->readDisposalReintegrated($eAsset, mb_substr($endedDate, 0, 4));
			$kept = (float)$eAssetKept['reintegratedAmortization'];

			$this->assertTrue($kept >= 0.0 and $kept <= $whole and $disposed >= 0.0 and $disposed <= $whole, $name.' : chaque part entre 0 et le bien entier ('.$disposed.' cédée, '.$kept.' conservée, '.$whole.' en tout)');
			$this->assertEquals($whole, round($disposed + $kept, 2), $name.' : les deux parts font le bien entier');

		}

	}

	/**
	 * Le registre de l'exercice de la coupe ne relit pas la fiche d'origine pour chaque part conservée : la fiche
	 * d'origine, sortie dans l'exercice, porte la période de sortie entière. Le registre de 2027 est compté avec 0, 1
	 * et 2 parts conservées nées dans l'exercice. La première part ajoute une requête, celle qui lit d'un coup les
	 * fiches d'origine (`splitFrom`), que l'ORM ne fait pas quand aucune fiche n'en a ; la seconde n'en ajoute aucune.
	 * Le nombre de fiches ne change rien au compte : 17 requêtes avec 2 fiches sans coupe comme avec 3, mesuré le
	 * 2026-12-01.
	 */
	public function testRegisterQueries(): void {

		if($this->prepare() === FALSE) {
			return;
		}

		$eFinancialYear = $this->findFinancialYearByYear('2027');

		$count = function() use($eFinancialYear): int {
			return $this->countQueries(fn() => AmortizationLib::getByFinancialYear($eFinancialYear, 'asset'));
		};

		$eAssetFirst = $this->assetClosed(self::REFERENCE, ['2026']);
		$eAssetSecond = $this->assetClosed(self::REFERENCE, ['2026']);

		// Le premier passage charge des réglages que les suivants trouvent en mémoire
		$count();

		$queriesNone = $count();

		$this->disposePartially($eAssetFirst, 600.0, '2027-06-30');
		$queriesOne = $count();

		$this->disposePartially($eAssetSecond, 600.0, '2027-06-30');
		$queriesTwo = $count();

		$this->assertEquals(
			[$queriesNone, $queriesNone + 1, $queriesNone + 1],
			[$queriesNone, $queriesOne, $queriesTwo],
			'requêtes du registre avec 0, 1 et 2 parts conservées dans l\'exercice de leur coupe ('.$queriesNone.', '.$queriesOne.', '.$queriesTwo.')'
		);

	}

	/**
	 * Ce que la 2033, la 2139 et la 2143 de chaque exercice réintègrent et déduisent de l'excédent, moins ce que lit
	 * `$decor`. La 2033 : 318, et la part de la 350 qui vient de l'excédent, la 350 moins ce que les cessions y
	 * portent sans lui (`FixedAsset2033Lib::getPrecomputed()`). La 2139 : FN, et la ligne de FR qui le déduit. La
	 * 2143 : WF, et WZ, qui ne porte dans ces cas que cette déduction.
	 */
	private function readTaxReturns(array $years, array $decor = []): array {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$read = [];

		foreach($years as $year) {

			$eFinancialYear = $this->findFinancialYearByYear($year);
			$ancillary = \taxReturn\TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear));

			$data2033 = \taxReturn\TaxReturnLib::getData2033($eStructure, $eFinancialYear, TRUE);
			$data2139 = \taxReturn\TaxReturnLib::getData($eStructure, $eFinancialYear, TRUE, $ancillary);
			$data2143 = \taxReturn\TaxReturnLib::getData2143($eStructure, $eFinancialYear, TRUE, $ancillary);

			$withoutExcess = \taxReturn\FixedAsset2033Lib::getPrecomputed($data2033['fixedAssets2033']['disposals'], ['reintegrated' => NULL, 'deducted' => NULL, 'assets' => []]);
			$deductions = array_column($data2139['result']['lines'][\taxReturn\ResultLib::DEDUCTIONS], 'value', 'key');

			$read[$year] = [
				'2033' => ['318' => (int)$data2033['toFill']['318']['value'], '350' => (int)$data2033['toFill']['350']['value'] - $withoutExcess['350']],
				'2139' => ['FN' => (int)$data2139['result']['cases']['FN']['value'], 'FR' => (int)($deductions[\taxReturn\ResultLib::REINTEGRATED_DEDUCTED] ?? 0)],
				'2143' => ['WF' => (int)$data2143['result']['cases']['WF']['value'], 'WZ' => (int)$data2143['result']['cases']['WZ']['value']],
			];

			foreach($decor[$year] ?? [] as $form => $cases) {
				foreach($cases as $code => $value) {
					$read[$year][$form][$code] -= $value;
				}
			}

		}

		return $read;

	}

	/** Le panneau de FR de la 2139 de l'exercice, comme l'écran de la liasse le rend. */
	private function readDeductionLines(string $year): string {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eFinancialYear = $this->findFinancialYearByYear($year);
		$ancillary = \taxReturn\TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear));
		$data = \taxReturn\TaxReturnLib::getData($eStructure, $eFinancialYear, TRUE, $ancillary);

		return new \taxReturn\LineUi()->getLines($eStructure, $eFinancialYear, \taxReturn\ResultLib::DEDUCTIONS, $data['result'], FALSE);

	}

	/** Le total, sur les exercices lus, de ce que `$form` réintègre puis de ce qu'il déduit. */
	private function sumTaxReturns(array $read, string $form): array {

		$sums = [0, 0];

		foreach($read as $forms) {
			$values = array_values($forms[$form]);
			$sums = [$sums[0] + $values[0], $sums[1] + $values[1]];
		}

		return $sums;

	}

	/** Les exercices de 2028 à 2031 à côté de ceux du décor, au réel comme 2027. */
	private function prepare(): bool {

		if($this->requireUser() === FALSE) {
			return FALSE;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eFinancialYearModel = $this->findFinancialYearByYear('2027');

		foreach(['2028', '2029', '2030', '2031'] as $year) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => $year.'-01-01', 'endDate' => $year.'-12-31', 'status' => \financialYear\FinancialYear::OPEN,
				'taxSystem' => $eFinancialYearModel['taxSystem'], 'incomeTax' => $eFinancialYearModel['incomeTax'],
				'createdBy' => $this->getUser(),
			] + $eFinancialYearModel->extracts(['plan', 'legalCategory', 'accountingMode', 'accountingType']));

			// Sans build() : les valeurs recopiées de 2027 l'ont passé à sa création, seules les dates changent, et elles
			// ne chevauchent aucun exercice de F5 (startDate.overlap, endDate.overlap).
			\financialYear\FinancialYear::model()->insert($eFinancialYear);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);
			\account\AccountLib::duplicateForFinancialYear($eFinancialYear);

		}

		return TRUE;

	}

	/** Une fiche neuve en service le 01/01/2026, close sur `$years`. */
	private function assetClosed(array $profile, array $years): Asset {

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), $profile);
		$this->closeAll($eAsset, $years);

		return AssetLib::getById($eAsset['id']);

	}

	/**
	 * La part cédée au cadre E et la part conservée dans sa colonne se partagent, au centime près, ce qu'une vente
	 * totale du même bien à la même date déduirait au cadre E.
	 */
	private function assertShared(Asset $eAsset, Asset $eAssetKept, array $profile, array $years, string $endedDate): void {

		$this->assertEquals(
			$this->sellTwin($profile, $years, $endedDate),
			round($this->readDisposalReintegrated($eAsset, mb_substr($endedDate, 0, 4)) + $eAssetKept['reintegratedAmortization'], 2),
			$endedDate.' : les deux parts se partagent ce qu\'une vente totale déduirait'
		);

	}

	/** Ce qu'une vente totale du même bien à la même date déduit au cadre E. */
	private function sellTwin(array $profile, array $years, string $endedDate): float {

		$eAsset = $this->assetClosed($profile, $years);
		$this->dispose($eAsset, Asset::SALE, $endedDate);

		return $this->readDisposalReintegrated($eAsset, mb_substr($endedDate, 0, 4));

	}

	/** La clôture d'un exercice pour la seule fiche, comme `AssetLib::amortizeAll()` l'écrit. */
	private function close(Asset $eAsset, string $year): void {

		AmortizationLib::amortize($this->findFinancialYearByYear($year), AssetLib::getById($eAsset['id']), endDate: NULL, eJournalCode: \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN), simulate: FALSE);

	}

	private function closeAll(Asset $eAsset, array $years): void {

		foreach($years as $year) {
			$this->close($eAsset, $year);
		}

	}

	/** La cession de `$disposedValue` au prix de 300, et la part conservée qu'elle crée. */
	private function disposePartially(Asset $eAsset, float $disposedValue, string $endedDate): Asset {

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), $disposedValue, ['disposalReason' => Asset::SALE, 'endedDate' => $endedDate, 'amountSold' => 300.0], simulate: FALSE);

		return AssetLib::getById(Asset::model()->select('id')->whereSplitFrom($eAsset)->get()['id']);

	}

	private function dispose(Asset $eAsset, string $reason, string $endedDate): void {

		AssetLib::dispose(AssetLib::getById($eAsset['id']), ['disposalReason' => $reason, 'endedDate' => $endedDate, 'amountSold' => ($reason === Asset::SCRAPPING) ? 0.0 : 300.0], simulate: FALSE);

	}

	/** Le cumul fiscal repris de la fiche, plus les annuités fiscales de son plan. */
	private function getFiscalAdmitted(Asset $eAsset): float {

		$eAsset = AssetLib::getById($eAsset['id']);
		$admitted = (float)$eAsset['economicAmortization'] + (float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery'] - (float)$eAsset['reintegratedAmortization'];

		foreach(AmortizationLib::computeTable($eAsset) as $period) {
			$admitted += $period['fiscalAmortizationValue'];
		}

		return round($admitted, 2);

	}

	/** FN et FR de chaque exercice, pour les fiches données, comme la liasse les lit (`getExcessReintegration()`). */
	private function readExcessReintegrationByYear(array $assets, array $years): array {

		$ids = array_map(fn($eAsset) => $eAsset['id'], $assets);
		$read = [];

		foreach($years as $year) {

			$eFinancialYear = $this->findFinancialYearByYear($year);
			$excess = $this->getExcessReintegration($eFinancialYear);

			$read[$year] = array_values(array_map(
				fn($asset) => [$asset['id'], $asset['reintegrated'], $asset['deducted']],
				array_filter($excess['assets'], fn($asset) => in_array($asset['id'], $ids, TRUE))
			));

		}

		return $read;

	}

	/** FN et FR de l'exercice comme la liasse les lit, cessions du cadre E comprises. */
	private function getExcessReintegration(\financialYear\FinancialYear $eFinancialYear): array {

		$amortizations = AmortizationLib::getByAssets(AssetLib::getAssetsByFinancialYear($eFinancialYear), $eFinancialYear);

		return \taxReturn\FixedAssetLib::getExcessReintegration($amortizations, $eFinancialYear, \taxReturn\FixedAssetLib::getDisposals($eFinancialYear, $amortizations));

	}

	/**
	 * FN et FR de l'exercice, sommés sur toutes les fiches comme la liasse les somme avant de les arrondir à l'euro
	 * (`getExcessReintegration()`), moins ceux du décor quand ils ont été lus.
	 */
	private function readExcessTotal(string $year): array {

		$eFinancialYear = $this->findFinancialYearByYear($year);
		$excess = $this->getExcessReintegration($eFinancialYear);

		return [
			array_sum(array_column($excess['assets'], 'reintegrated')) - $this->excessDecor[0],
			array_sum(array_column($excess['assets'], 'deducted')) - $this->excessDecor[1],
		];

	}

	/** Ce que le cadre E de la sortie déduit du réintégré (`FixedAssetLib::classifyAsset()`). */
	private function readDisposalReintegrated(Asset $eAsset, string $year): float {

		return \taxReturn\FixedAssetLib::getAssetDisposal(AssetLib::getById($eAsset['id']), $this->findFinancialYearByYear($year))['reintegrated'];

	}

	/**
	 * Le réintégré moins le déduit, sur les fiches et les exercices donnés. Réintégré : FN, période de sortie comprise.
	 * Déduit : FR, où chaque sortie déduit ce que le cadre E retranche de sa valeur nette fiscale.
	 */
	private function getBalance(array $assets, array $years): float {

		$balance = 0.0;

		foreach($this->readExcessReintegrationByYear($assets, $years) as $read) {
			foreach($read as [, $reintegrated, $deducted]) {
				$balance += $reintegrated - $deducted;
			}
		}

		return round($balance, 2);

	}

	/** Le régime de chaque exercice du cas, comme `ExcessRecoveryBoundTest::setRegime()`. */
	private function setRegimes(string $accountingMode, bool $hasVat): void {

		foreach(['2026', '2027'] as $year) {

			// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures,
			// et la porte de l'assujettissement ne se rouvre pas sur un exercice qui a sa réponse.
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

}
?>
