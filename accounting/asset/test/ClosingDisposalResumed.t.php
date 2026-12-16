<?php
namespace asset;

/**
 * La sortie, à l'écran de clôture, d'un bien repris déjà amorti en entier.
 *
 * Une fiche reprise dont le cumul repris couvre toute la base n'a plus rien à doter dans l'outil :
 * `AmortizationLib::computeTable()` lui rend un tableau sans période, et l'écran de clôture ne peut
 * pas y lire la valeur nette de la sortie.
 *
 * Le tableau d'une fiche reprise puis sortie : sa période de sortie part du cumul que le plan porte à
 * l'ouverture de l'exercice, cumul repris compris, et finit sur la valeur nette que la fiche affiche
 * (`AssetLib::getNetValue()`).
 *
 * Sur F5, exercice 2026 ouvert, 2025 clos : la fiche est saisie par `build()` avec sa date de reprise
 * au premier jour de 2026, puis sortie par le Lib.
 *
 * Lancement : dev/test package=asset file=ClosingDisposalResumed
 */
class ClosingDisposalResumedTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Sa valeur nette à la sortie est celle que la fiche porte : la base moins le cumul repris, soit zéro. */
	public function testFullyAmortizedAtResumeDisposalInClosingResult(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		// Mis en service six ans avant la reprise, sur cinq ans : le plan est soldé quand la fiche entre dans l'outil.
		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'acquisitionDate' => '2020-01-01',
			'startDate' => '2020-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 1200.0,
		]);

		$this->assertEquals([], AmortizationLib::computeTable($eAsset), 'le plan repris soldé n\'a aucune période dans l\'outil');

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => '2026-06-30',
		], simulate: FALSE);

		$cOperation = new \Collection();

		foreach(\journal\OperationAsset::model()->select(['operation' => ['accountLabel', 'type', 'amount']])->whereAsset($eAsset)->getCollection() as $eOperationAsset) {
			$cOperation[] = $eOperationAsset['operation'];
		}

		$this->assertEquals(
			['21540000 credit 1200.00', '28154000 debit 1200.00'],
			$this->describeEntries($cOperation),
			'la sortie solde le 2154 par le cumul repris au 28154, sans valeur nette au 675'
		);

		$eStructure = \structure\Structure::getConnected();

		\financialYear\ClosingLib::getChecksData($eStructure, $eFinancialYear);

		$eAssetDisposed = $eFinancialYear['cAssetDisposed']->find(fn($e) => $e->is($eAsset), limit: 1, default: new Asset());

		$this->assertTrue($eAssetDisposed->notEmpty(), 'la fiche est dans les sorties de l\'exercice');
		$this->assertTrue($eAssetDisposed->isAmortizable(), 'la fiche s\'amortit');
		$this->assertEquals(0.0, $eAssetDisposed['disposalNetValue'], 'sa valeur nette est la base moins le cumul repris');
		$this->assertEquals(0.0, $eAssetDisposed['disposalResult'], 'un rebut sans prix a pour résultat la valeur nette perdue, nulle');

		$html = new \ReflectionMethod(\financialYear\FinancialYearUi::class, 'showGainLossOnDisposalAsset')
			->invoke(new \financialYear\FinancialYearUi(), $eStructure, $eFinancialYear);

		$this->assertTrue($html !== '', 'l\'écran se rend');

	}

	/** Vendu, il a pour résultat son prix entier, sa valeur nette étant nulle. */
	public function testFullyAmortizedAtResumeSaleInClosingResult(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'acquisitionDate' => '2020-01-01',
			'startDate' => '2020-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 1200.0,
		]);

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SALE,
			'endedDate' => '2026-06-30',
			'amountSold' => 300.0,
		], simulate: FALSE);

		\financialYear\ClosingLib::getChecksData(\structure\Structure::getConnected(), $eFinancialYear);

		$eAssetDisposed = $eFinancialYear['cAssetDisposed']->find(fn($e) => $e->is($eAsset), limit: 1, default: new Asset());

		$this->assertTrue($eAssetDisposed->notEmpty(), 'la fiche est dans les sorties de l\'exercice');
		$this->assertEquals(0.0, $eAssetDisposed['disposalNetValue'], 'sa valeur nette est nulle');
		$this->assertEquals(300.0, $eAssetDisposed['disposalResult'], 'son résultat est le prix');

	}

	/**
	 * Le tableau d'une fiche reprise à moitié puis mise au rebut : 1 200 sur 60 mois depuis le 01/07/2023, 600 repris
	 * au 01/01/2026, sortie le 30/06/2026. La période de sortie part du cumul repris, et finit sur la valeur nette que
	 * la fiche affiche.
	 */
	public function testResumedHalfScrappedTable(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'acquisitionDate' => '2023-07-01',
			'startDate' => '2023-07-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 600.0,
		]);

		$eAssetDisposed = $this->scrap($eAsset, '2026-06-30');

		$this->assertEquals(
			[
				// 1 200 / 5 × 179 / 360
				119.33,
				// 600 + 119,33
				719.33,
				// 1 200 − 719,33
				480.67,
				480.67,
			],
			$this->describeExit($eAssetDisposed, '2026-01-01'),
			'la période de sortie compte le cumul repris, et finit sur la valeur nette de la fiche'
		);

	}

	/**
	 * La même, sortie le 30/06/2027 : l'exercice 2026 entier sépare la reprise de la sortie, et la sortie le dote avant
	 * elle (`AssetLib::amortizeBeforeDisposal()`).
	 */
	public function testResumedHalfScrappedNextYearTable(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'acquisitionDate' => '2023-07-01',
			'startDate' => '2023-07-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 600.0,
		]);

		$eAssetDisposed = $this->scrap($eAsset, '2027-06-30');

		$period2026 = $this->findPeriod(AmortizationLib::computeTable($eAssetDisposed), '2026-01-01');

		$this->assertEquals(
			[
				// 1 200 / 5
				240.0,
				// 600 + 240
				840.0,
				// 1 200 − 840
				360.0,
			],
			[$period2026['amortizationValue'], $period2026['amortizationValueCumulated'], $period2026['endValue']],
			'l\'exercice entier d\'avant la sortie garde la période du plan'
		);

		$this->assertEquals(
			[
				// 240 × 179 / 360
				119.33,
				// 840 + 119,33
				959.33,
				// 1 200 − 959,33
				240.67,
				240.67,
			],
			$this->describeExit($eAssetDisposed, '2027-01-01'),
			'la période de sortie part du cumul de l\'exercice d\'avant'
		);

	}

	/** Témoin : une fiche née dans l'outil, 1 200 sur 60 mois depuis le 01/01/2026, mise au rebut le 30/06/2026. */
	public function testBornInToolScrappedTable(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAssetDisposed = $this->scrap(self::asset($eFinancialYear, ['value' => 1200.0]), '2026-06-30');

		$this->assertEquals(
			[
				// 1 200 / 5 × 179 / 360
				119.33,
				119.33,
				// 1 200 − 119,33
				1080.67,
				1080.67,
			],
			$this->describeExit($eAssetDisposed, '2026-01-01'),
			'sans reprise, le cumul de sortie est la seule dotation de la période'
		);

	}

	/**
	 * Témoin : un dégressif repris, 10 000 sur 60 mois depuis le 01/01/2024 (taux 20 % × 1,75 = 35 %), 5 775 repris au
	 * 01/01/2026, mis au rebut le 30/06/2026. Sa base de 2026 est déjà nette de la reprise.
	 */
	public function testDegressiveResumedScrappedTable(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'value' => 10000.0,
			'economicMode' => Asset::DEGRESSIVE,
			'fiscalMode' => Asset::DEGRESSIVE,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			// 10 000 × 35 % + 6 500 × 35 %
			'economicAmortization' => 5775.0,
		]);

		$eAssetDisposed = $this->scrap($eAsset, '2026-06-30');

		$this->assertEquals(
			[
				// (10 000 − 5 775) × 35 % × 5 / 12, janvier à mai
				616.15,
				// 5 775 + 616,15
				6391.15,
				// 4 225 − 616,15
				3608.85,
				3608.85,
			],
			$this->describeExit($eAssetDisposed, '2026-01-01'),
			'la valeur de fin du dégressif repris reste celle de la fiche, et son cumul compte la reprise'
		);

	}

	/** Met la fiche au rebut à cette date par le Lib, et la relit. */
	private function scrap(Asset $eAsset, string $endedDate): Asset {

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::dispose(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => $endedDate,
		], simulate: FALSE);

		return AssetLib::getById($eAsset['id']);

	}

	/** La dotation, le cumul et la valeur de fin de la période de sortie, puis la valeur nette de la fiche. */
	private function describeExit(Asset $eAsset, string $start): array {

		$period = $this->findPeriod(AmortizationLib::computeTable($eAsset), $start);

		return [$period['amortizationValue'], $period['amortizationValueCumulated'], $period['endValue'], AssetLib::getNetValue($eAsset)];

	}

	private function findPeriod(array $table, string $start): array {

		foreach($table as $period) {
			if($period['financialYear']['startDate'] === $start) {
				return $period;
			}
		}

		$this->assertTrue(FALSE, 'le tableau a une période ouverte le '.$start);

		return [
			'amortizationValue' => NULL,
			'amortizationValueCumulated' => NULL,
			'endValue' => NULL,
		];

	}

}
?>
