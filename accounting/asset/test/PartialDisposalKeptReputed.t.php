<?php
namespace asset;

/**
 * La valeur nette fiscale de la part conservée d'une cession partielle quand le régime a changé entre le réel et le
 * micro-BA : la part de sa reprise que le réputé remplace (`AmortizationLib::getAmortizedOn()`) suit les exercices où
 * elle a été amortie et réintégrée.
 *
 * Le bien de 1 200, mis en service le 01/01/2026, s'amortit sur 36 mois en comptabilité et 60 au fiscal ; la moitié est
 * vendue le 30/06/2028. La part conservée, de 600, s'amortit en comptabilité 200 par an et au fiscal 600 / 5 = 120 par
 * an, ce que vaut aussi son linéaire réputé, sur la même durée d'usage. Chaque exercice en retranche donc 120 de son
 * prix de revient :
 * - au réel, les amortissements « déduits pour l'assiette de l'impôt » (article 39 duodecies du CGI, 2, b), soit les
 *   200 de la comptabilité moins les 80 réintégrés (BOI-BIC-AMT-10-40-10 § 40) ;
 * - au micro-BA, « le montant des amortissements linéaires » (BOI-BA-BASE-15-20 § 50), 120.
 * À la clôture de 2028, troisième exercice, la valeur nette fiscale vaut 600 − 3 × 120 = 240, quel que soit l'ordre des
 * régimes. Avant le correctif, la part réintégrée au réel se répartissait au temps et en prêtait la moitié à un
 * exercice au micro, et la part de 2028 dans la reprise revenait à 2026 et 2027 : 150,28 dans le cas du signalement
 * (2026 au réel, 2027 et 2028 au micro).
 *
 * La tenue ne change rien à ces valeurs : le livre des recettes répute ses amortissements comme le micro-BA
 * (`\taxReturn\FixedAssetLib::getFinancialYears()`), et le réputé égale ici le fiscal. Les quatre régimes rendent donc
 * 240 ; la part réintégrée remplacée n'est contrôlée qu'en comptabilité d'engagement, où elle dépend des bascules.
 *
 * Sur F5 : 2025 clos, 2026 et 2027 ouverts ; 2028 à 2030 copient 2027 dans la transaction du test.
 *
 * Lancement : dev/test package=asset file=PartialDisposalKeptReputed
 */
class PartialDisposalKeptReputedTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const YEARS = ['2026', '2027', '2028', '2029', '2030'];

	const VALUE_KEPT = 600.0;

	// 600 − 3 × 600 / 5, posé à la main (article 39 duodecies du CGI, 2, b ; BOI-BA-BASE-15-20 § 50)
	const FISCAL_NET_VALUE_2028 = 240.0;

	/** Le cas du signalement : 2026 au réel, puis le micro-BA. Aucune réintégration n'a eu lieu au micro. */
	public function testRealThenMicro(): void {
		$this->checkSwitch(['2026' => FALSE, '2027' => TRUE, '2028' => TRUE], 0.0);
	}

	/** 2026 au micro, 2027 au réel, 2028 au micro : les 80 réintégrés en 2027 ne reviennent ni à 2026 ni à 2028. */
	public function testMicroRealMicro(): void {
		$this->checkSwitch(['2026' => TRUE, '2027' => FALSE, '2028' => TRUE], 0.0);
	}

	/**
	 * 2026 et 2027 au micro, 2028 au réel, l'année de la cession : la reprise de la part conservée porte les six mois de
	 * 2028 d'avant la cession, que le réputé ne remplace pas, ni leur réintégration.
	 */
	public function testMicroThenReal(): void {
		$this->checkSwitch(['2026' => TRUE, '2027' => TRUE, '2028' => FALSE], 0.0);
	}

	/** Au réel de bout en bout, rien n'est réputé en comptabilité d'engagement. */
	public function testRealOnly(): void {
		$this->checkSwitch(['2026' => FALSE, '2027' => FALSE, '2028' => FALSE], 0.0);
	}

	/**
	 * Le dérogatoire de la reprise suit les exercices qui l'ont doté, comme l'excédent réintégré. Le bien de 1 200
	 * s'amortit en comptabilité en linéaire sur 60 mois, 240 par an, et au fiscal en dégressif sur 60 mois, au taux de
	 * 20 % × 1,75 = 35 % (article 39 A du CGI, 1) : 420 en 2026, puis 780 × 35 % = 273 en 2027. 2026 est au réel,
	 * 2027 au micro-BA, 2028 au réel. La clôture de 2026 dote au 145 l'écart de 180 (BOI-BIC-PVMV-20-10 § 180), celle
	 * de 2027 ne dote pas les 33 de l'année, le micro-BA ne constatant aucun dérogatoire (`Asset::isExcessIn()`). La
	 * part conservée reprend la moitié de ce que chaque exercice a doté : 90 de 2026, rien de 2027. La part de la
	 * reprise que le réputé de 2027 remplace est donc celle de 2027, nulle, et non une part au temps.
	 *
	 * Au livre des recettes, la clôture n'écrit rien au 145 et la part conservée ne reprend aucun dérogatoire : le cas
	 * ne se contrôle qu'en comptabilité d'engagement.
	 */
	public function testDegressiveExcessShare(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->addYears();
		$this->setTaxSystems(['2026' => FALSE, '2027' => TRUE, '2028' => FALSE]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = '2026 réel, 2027 micro, 2028 réel, fiscal dégressif, '.$accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eAssetKept = $this->disposeHalf($accountingMode, $hasVat, ['value' => 1200.0, 'economicDuration' => 60, 'fiscalMode' => Asset::DEGRESSIVE, 'isExcess' => TRUE], $label);

			if(
				$eAssetKept->empty() or
				$accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS
			) {
				return;
			}

			$this->assertEquals(90.0, AmortizationLib::getAmortizedOn($eAssetKept, ['2026-01-01'])['excess'], $label.' : dérogatoire de 2026 dans la reprise, (420 − 240) / 2');
			$this->assertEquals(0.0, AmortizationLib::getAmortizedOn($eAssetKept, ['2027-01-01'])['excess'], $label.' : rien de 2027 dans la reprise, le micro-BA n\'a rien doté');

		});

	}

	/**
	 * Le même bien, 2026 et 2027 au réel, 2028 au micro-BA, la moitié vendue le 30/06/2028. Le 145 porte 180 + 33 = 213
	 * au 31/12/2027. En 2028, l'économique dépasse le fiscal, et le micro-BA reprend le 145 selon le plan
	 * (`Asset::isExcessRecoveryIn()`) : le bien entier reprend 45,40 jusqu'au 30/06, et la part conservée garde
	 * (213 − 45,40) / 2 = 83,80. Sa part de 2028 est négative, la moitié de cette reprise, et c'est elle que le réputé
	 * de 2028 remplace (`FixedAssetLib::getReputed()`).
	 */
	public function testDegressiveRecoveryShareOnMicro(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->addYears();
		$this->setTaxSystems(['2026' => FALSE, '2027' => FALSE, '2028' => TRUE]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = '2026 et 2027 réel, 2028 micro, fiscal dégressif, '.$accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eAssetKept = $this->disposeHalf($accountingMode, $hasVat, ['value' => 1200.0, 'economicDuration' => 60, 'fiscalMode' => Asset::DEGRESSIVE, 'isExcess' => TRUE], $label);

			if(
				$eAssetKept->empty() or
				$accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS
			) {
				return;
			}

			$this->assertEquals(83.8, (float)$eAssetKept['excessAmortization'], $label.' : le 145 de la part conservée, (213 − 45,40) / 2');
			$this->assertEquals(
				[90.0, 16.5, -22.7],
				[
					AmortizationLib::getAmortizedOn($eAssetKept, ['2026-01-01'])['excess'],
					AmortizationLib::getAmortizedOn($eAssetKept, ['2027-01-01'])['excess'],
					AmortizationLib::getAmortizedOn($eAssetKept, ['2028-01-01'])['excess'],
				],
				$label.' : la part de chaque exercice, 2028 négative, la moitié de la reprise jusqu\'au 30/06'
			);

			$reputed = \taxReturn\FixedAssetLib::getReputed($eAssetKept, $this->findFinancialYearByYear('2028')['endDate'], \taxReturn\FixedAssetLib::getFinancialYears());

			$this->assertEquals(-22.7, $reputed['replaced']['excess'], $label.' : le réputé de 2028 remplace la part de 2028');

		});

	}

	/**
	 * @param array $isMicro Le régime de 2026, 2027 et 2028 ; 2029 et 2030 suivent 2028.
	 * @param float $reintegratedReplaced Ce que le réputé remplace de l'excédent réintégré de la reprise, en comptabilité d'engagement.
	 */
	private function checkSwitch(array $isMicro, float $reintegratedReplaced): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$this->addYears();
		$this->setTaxSystems($isMicro);

		$isMicro += ['2029' => $isMicro['2028'], '2030' => $isMicro['2028']];

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($isMicro, $reintegratedReplaced) {

			$label = implode(', ', array_map(fn($year, $micro) => $year.($micro ? ' micro' : ' réel'), array_keys($isMicro), $isMicro)).', '.$accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eAssetKept = $this->disposeHalf($accountingMode, $hasVat, ['value' => 1200.0, 'economicDuration' => 36], $label);

			if($eAssetKept->empty()) {
				return;
			}

			$eFinancialYear = $this->findFinancialYearByYear('2028');

			$disposal = $this->readDisposalAtClosing($eAssetKept, $eFinancialYear);

			$this->assertEquals(self::FISCAL_NET_VALUE_2028, round(self::VALUE_KEPT - $disposal['deducted'], 2), $label.' : valeur nette fiscale du cadre E à la clôture de 2028, 600 − 3 × 120');

			// Le registre ne compte le réputé qu'au micro (`AmortizationLib::getRegisterRow()`)
			if($isMicro['2028']) {
				$row = $this->readRegisterRow($eAssetKept, $eFinancialYear);
				$this->assertEquals(self::FISCAL_NET_VALUE_2028, round($row['fiscalNetValue'], 2), $label.' : valeur nette fiscale du registre de 2028, 600 − 3 × 120');
			}

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
				$reputed = \taxReturn\FixedAssetLib::getReputed($eAssetKept, $eFinancialYear['endDate'], \taxReturn\FixedAssetLib::getFinancialYears());
				$this->assertEquals($reintegratedReplaced, $reputed['replaced']['reintegrated'], $label.' : excédent réintégré de la reprise que le réputé remplace');
			}

		});

	}

	/** Le régime de 2026, 2027 et 2028 ; 2029 et 2030 suivent 2028. */
	private function setTaxSystems(array $isMicro): void {

		$isMicro += ['2029' => $isMicro['2028'], '2030' => $isMicro['2028']];

		foreach($isMicro as $year => $micro) {
			// Sans build() : taxSystem.operations juge le changement de régime sur les écritures de l'exercice, et le décor
			// pose le régime de chaque exercice avant toute écriture, l'impôt vidé au micro comme incomeTax.micro le demande.
			\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear($year), match($micro) {
				TRUE => ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'incomeTax' => NULL],
				FALSE => ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE],
			});
		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Le bien de 1 200 mis en service le 01/01/2026, amorti à la clôture de 2026 et de 2027, dont la moitié est vendue le
	 * 30/06/2028 : la part conservée, relue comme la fiche la lit, ou vide quand la cession ne l'a pas créée.
	 */
	private function disposeHalf(string $accountingMode, bool $hasVat, array $input, string $label): Asset {

		// La fiche se saisit en comptabilité complète : au livre des recettes, une fiche n'a pas de plan dérogatoire.
		$this->setRegimes(\financialYear\FinancialYear::ACCOUNTING, TRUE);
		$eAsset = self::asset($this->findFinancialYearByYear('2026'), $input);
		$this->setRegimes($accountingMode, $hasVat);

		AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
		AssetLib::amortizeAll($this->findFinancialYearByYear('2027'));

		// La page connecte l'exercice qu'elle affiche, que la cession lit
		\structure\Structure::getConnected()['eFinancialYear'] = $this->findFinancialYearByYear('2028');

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SALE, 'endedDate' => '2028-06-30', 'amountSold' => '300', 'vatRate' => '', 'disposedValue' => '600',
		], sale: FALSE);

		$eAssetKept = Asset::model()
			->select(['id'])
			->whereSplitFrom($eAsset['id'])
			->get();

		if($this->assertDecorPresent($eAssetKept->notEmpty(), $label.' : la cession partielle crée la part conservée') === FALSE) {
			return new Asset();
		}

		$eAssetKept = AssetLib::getById($eAssetKept['id']);

		$this->assertEquals(self::VALUE_KEPT, (float)$eAssetKept['value'], $label.' : la part conservée vaut la moitié du bien');

		return $eAssetKept;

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

	/** La tenue et l'assujettissement de chaque tour, sur les cinq exercices. FinancialYearLib mémoïse les exercices, d'où la purge. */
	private function setRegimes(string $accountingMode, bool $hasVat): void {

		foreach(self::YEARS as $year) {

			// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures.
			\financialYear\FinancialYear::model()->update($this->findFinancialYearByYear($year), [
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, '2026-01-01');

	}

	/** Ce que le cadre E retiendrait pour le bien sorti le jour de la clôture (`\taxReturn\FixedAssetLib::classifyAsset()`), sur une copie sortie en mémoire. */
	private function readDisposalAtClosing(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		$eAssetOut = clone $eAsset;
		$eAssetOut['endedDate'] = $eFinancialYear['endDate'];
		$eAssetOut['status'] = Asset::SCRAPPED;
		$eAssetOut['disposalReason'] = Asset::SCRAPPING;
		$eAssetOut['amountSold'] = 0.0;

		return \taxReturn\FixedAssetLib::classifyAsset($eAssetOut, AmortizationLib::getRegisterRow($eAssetOut, $eFinancialYear), \taxReturn\FixedAssetLib::getFinancialYears(), 0.0);

	}

	/** La ligne de la fiche au registre de l'exercice, lue comme le registre la lit. */
	private function readRegisterRow(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		foreach(AmortizationLib::getByFinancialYear($eFinancialYear, 'asset') as $row) {
			if($row['id'] === $eAsset['id']) {
				return $row;
			}
		}

		$this->assertTrue(FALSE, 'la fiche '.$eAsset['id'].' figure au registre de l\'exercice ouvert le '.$eFinancialYear['startDate']);

		return [];

	}

}
?>
