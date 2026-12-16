<?php
namespace asset;

/**
 * La part conservée d'une cession partielle faite dans l'exercice de mise en service du bien. Sa `resumeDate` est la
 * date de la cession, et son cumul repris couvre l'exercice jusqu'à ce jour : la première période de son plan ne court
 * qu'à partir d'elle (`AmortizationLib::isResumedIn()`). Le prorata depuis la mise en service amortissait une seconde
 * fois le premier semestre que le bien entier avait déjà amorti, en linéaire comme en dégressif.
 *
 * Une reprise ordinaire, dont la `resumeDate` tombe à l'ouverture d'un exercice (`Asset::resumeDate.notOpen`), garde
 * sa première période.
 *
 * Sur F5, exercice 2026 du décor. Tout vit dans la transaction du test.
 *
 * Lancement : dev/test package=asset file=PartialDisposalFirstYear
 */
class PartialDisposalFirstYearTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * Le bien de référence (1 200, résiduelle 200, 36 mois au comptable et 60 au fiscal, en service le 01/01/2026),
	 * moitié vendue le 30/06/2026. La part conservée amortit en 2026 les 181 jours du 30/06 au 31/12 : 500 / 3 × 181 / 360
	 * = 83,80 au comptable, 600 / 5 × 181 / 360 = 60,33 au fiscal.
	 */
	public function testReference(): void {

		$eAssetKept = $this->keptPart(['value' => 1200.0, 'residualValue' => 200.0, 'economicDuration' => 36]);

		$period = $this->findPeriod(AmortizationLib::computeTable($eAssetKept), '2026-01-01');

		$this->assertEquals([83.8, 60.33], [$period['amortizationValue'], $period['fiscalAmortizationValue']], 'la première période de la part conservée court depuis la cession');

	}

	/**
	 * 1 200, sans résiduelle, 36 mois des deux côtés, en service le 01/01/2026, moitié vendue le 30/06/2026 : 600 / 3
	 * × 181 / 360 = 100,555…, 100,56 en 2026 au centime. Sans volet fiscal, le plan n'a que la colonne comptable.
	 */
	public function testWithoutFiscal(): void {

		$eAssetKept = $this->keptPart(['value' => 1200.0, 'residualValue' => 0.0, 'economicDuration' => 36, 'fiscalDuration' => 36]);

		$period = $this->findPeriod(AmortizationLib::computeTable($eAssetKept), '2026-01-01');

		$this->assertEquals(100.56, $period['amortizationValue'], 'la première période de la part conservée court depuis la cession');

	}

	/**
	 * Une reprise ordinaire au 01/01/2026 d'un bien en service le 01/07/2025 : 1 200, sans résiduelle, 36 mois des deux
	 * côtés, 200 repris. Sa première période est l'exercice 2026 entier, 400.
	 */
	public function testOrdinaryResumption(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), [
			'value' => 1200.0, 'residualValue' => 0.0, 'economicDuration' => 36, 'fiscalDuration' => 36,
			'acquisitionDate' => '2025-07-01', 'startDate' => '2025-07-01', 'resumeDate' => '2026-01-01', 'economicAmortization' => 200.0,
		]);

		$period = $this->findPeriod(AmortizationLib::computeTable(AssetLib::getById($eAsset['id'])), '2026-01-01');

		$this->assertEquals(400.0, $period['amortizationValue'], 'la reprise ordinaire garde son exercice entier');

	}

	/**
	 * Une reprise ordinaire en dégressif à l'ouverture de l'exercice d'acquisition : 1 200, sans résiduelle, 36 mois
	 * des deux côtés, acquis, mis en service et repris le 01/01/2026. Le formulaire l'accepte, le dégressif amortissant
	 * dès le mois d'acquisition (`Asset::isResumeObsolete()`). La création recalcule le cumul repris (0, aucun exercice
	 * avant la reprise) ; le formulaire de modification y porte ensuite 50. La reprise tombe à l'ouverture de
	 * l'exercice, pas après : la première période reste l'annuité entière, 1 200 × 41,67 % = 500,04, sans retrancher
	 * le cumul repris, que le plan ajoute déjà.
	 */
	public function testOrdinaryResumptionDegressive(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0, 'residualValue' => 0.0, 'economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 36, 'fiscalDuration' => 36,
			'acquisitionDate' => '2026-01-01', 'startDate' => '2026-01-01', 'resumeDate' => '2026-01-01',
		]);

		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYear;

		$eAssetRead = AssetLib::getById($eAsset['id']);

		$fw = new \FailWatch();

		$eAssetRead->build(AssetLib::getPropertiesUpdate(), [
			'acquisitionDate' => $eAssetRead['acquisitionDate'],
			'acquisitionVat' => '1',
			'accountNumber' => $eAssetRead['accountNumber'],
			'accountLabel' => $eAssetRead['accountLabel'],
			'value' => $eAssetRead['value'],
			'residualValue' => $eAssetRead['residualValue'],
			'economicMode' => $eAssetRead['economicMode'],
			'fiscalMode' => $eAssetRead['fiscalMode'],
			'startDate' => $eAssetRead['startDate'],
			'description' => $eAssetRead['description'],
			'economicDuration' => $eAssetRead['economicDuration'],
			'economicDurationScale' => 'month',
			'fiscalDuration' => $eAssetRead['fiscalDuration'],
			'fiscalDurationScale' => 'month',
			'isExcess' => '0',
			'economicAmortization' => '50',
			'excessAmortization' => '0',
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('modification refusée : '.json_encode($fw->get())));

		AssetLib::update($eAssetRead, AssetLib::getPropertiesUpdate());

		$eAssetUpdated = AssetLib::getById($eAsset['id']);

		$period = $this->findPeriod(AmortizationLib::computeTable($eAssetUpdated), '2026-01-01');

		$this->assertEquals([50.0, 500.04], [(float)$eAssetUpdated['economicAmortization'], $period['amortizationValue']], 'la reprise ordinaire en dégressif garde son annuité entière');

	}

	/**
	 * Le bien de référence en dégressif au comptable (taux 41,67 %), moitié vendue le 30/06/2026. La cession arrête le
	 * cumul repris au 31/05, mois de cession exclu : 500 × 41,67 % × 5 / 12 = 86,82. La part conservée reçoit en 2026
	 * le reste de sa quote-part de l'annuité, 208,35 - 86,82 = 121,53, et son cumul de fin d'exercice, 208,35, est la
	 * moitié de celui du bien entier : 2027 en amortit la moitié de l'annuité, 145,83.
	 */
	public function testDegressive(): void {

		$eAssetKept = $this->keptPart(['value' => 1200.0, 'residualValue' => 200.0, 'economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 36]);

		$table = AmortizationLib::computeTable($eAssetKept);

		$this->assertEquals(
			[86.82, 121.53, 145.83],
			[(float)$eAssetKept['economicAmortization'], $this->findPeriod($table, '2026-01-01')['amortizationValue'], $this->findPeriod($table, '2027-01-01')['amortizationValue']],
			'la première période dégressive de la part conservée ne recompte pas les mois repris'
		);

	}

	/** La part conservée du bien `$profile`, en service le 01/01/2026, dont la moitié est vendue le 30/06/2026. */
	private function keptPart(array $profile): Asset {

		if($this->requireUser() === FALSE) {
			return new Asset();
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), $profile + ['acquisitionDate' => '2026-01-01', 'startDate' => '2026-01-01']);

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), $profile['value'] / 2, ['disposalReason' => Asset::SALE, 'endedDate' => '2026-06-30', 'amountSold' => 300.0], simulate: FALSE);

		$eAssetKept = AssetLib::getById(Asset::model()->select('id')->whereSplitFrom($eAsset)->get()['id']);

		$this->assertEquals('2026-06-30', $eAssetKept['resumeDate'], 'la part conservée reprend à la date de la cession');

		return $eAssetKept;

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
