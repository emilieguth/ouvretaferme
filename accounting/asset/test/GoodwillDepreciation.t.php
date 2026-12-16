<?php
namespace asset;

/**
 * La dépréciation d'un fonds commercial ne se reprend jamais pendant sa vie (PCG art. 214-19), au 207 comme au 2071, le
 * fonds agricole résiduel : la fiche ne propose pas la reprise (`Asset::acceptRecover()`), et la saisie la refuse
 * (`Depreciation::amount.goodwill`). Sa sortie solde le 29 comme celle de tout bien déprécié (PCG art. 1212-29).
 *
 * Un titre de participation (271), dont la dépréciation se reprend, sert de témoin.
 *
 * Décor : F1, celui de `SaleFixtureTest`, 2025 clos.
 *
 * Lancement : dev/test package=asset file=GoodwillDepreciation
 */
class GoodwillDepreciationTest extends SaleFixtureTest {

	private const VALUE = 1000.0;
	private const DEPRECIATION_CLOSED = 300.0;

	private const GOODWILL = ['207', '2071'];

	public function testRecoverIsNotProposed(): void {

		if($this->getFinancialYearClosed()->empty()) {
			return;
		}

		foreach(self::GOODWILL as $class) {

			$eAsset = $this->createDepreciated($class);

			$this->assertEquals(TRUE, $eAsset->isGoodwill(), $class.' : un fonds commercial');
			$this->assertEquals(FALSE, $eAsset->acceptRecover(), $class.' : la fiche ne propose pas la reprise');

		}

		$eAssetTitle = $this->createDepreciated('271');

		$this->assertEquals(FALSE, $eAssetTitle->isGoodwill(), '271 : pas un fonds commercial');
		$this->assertEquals(TRUE, $eAssetTitle->acceptRecover(), '271 : la fiche propose la reprise');

	}

	public function testRecoverIsRefusedByBuild(): void {

		if($this->getFinancialYearClosed()->empty()) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		foreach(self::GOODWILL as $class) {

			$eAsset = $this->createDepreciated($class);

			$this->assertEquals('asset\\Depreciation::amount.goodwill', $this->getBuildRefusal($eAsset, $eFinancialYear, Depreciation::RECOVERY), $class.' : la reprise est refusée');
			$this->assertEquals(NULL, $this->getBuildRefusal($eAsset, $eFinancialYear, Depreciation::DOTATION), $class.' : une dotation reste acceptée');

		}

		$this->assertEquals(NULL, $this->getBuildRefusal($this->createDepreciated('271'), $eFinancialYear, Depreciation::RECOVERY), '271 : la reprise est acceptée');

	}

	/**
	 * La sortie du fonds solde les 300 € de dépréciation de 2025, sous les quatre régimes : au 29 et au 78 en
	 * comptabilité d'engagement, et la dépréciation reste sur la fiche, au livre des recettes comme ailleurs.
	 */
	public function testEachRegimeDisposalClearsTheDepreciation(): void {

		$eFinancialYearClosed = $this->getFinancialYearClosed();

		if($eFinancialYearClosed->empty()) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYearClosed) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// La fiche et sa dépréciation se posent en comptabilité complète : le livre des recettes refuse la
			// dépréciation (`Depreciation::acceptWrite()`).
			$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, TRUE);

			$eAsset = $this->createDepreciated('207');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input([
				'amountSold' => '800',
				'thirdParty' => (string)$this->eThirdParty()['id'],
			]), sale: $isAccounting);

			$this->assertEquals(
				[[$eFinancialYearClosed['endDate'], self::DEPRECIATION_CLOSED]],
				array_values(DepreciationLib::getByAsset($eAsset)->makeArray(fn($e) => [$e['date'], (float)$e['amount']])),
				$regime.' : la dépréciation de 2025 reste sur la fiche'
			);

			if($isAccounting) {

				$this->assertEquals([
					'29070000 '.\journal\Operation::DEBIT.' 300.00',
					'78160000 '.\journal\Operation::CREDIT.' 300.00',
				], $this->describeDepreciationEntries($eAsset), $regime.' : la sortie solde les 300 € du 29');

			}

		});

	}

	// ----- Le décor -----

	private function getFinancialYearClosed(): \financialYear\FinancialYear {

		if($this->requireDecor() === FALSE) {
			return new \financialYear\FinancialYear();
		}

		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYearClosed->notEmpty(), 'l\'exercice 2025 sur la structure '.static::STRUCTURE) === FALSE) {
			return new \financialYear\FinancialYear();
		}

		return $eFinancialYearClosed;

	}

	/** Une fiche sans plan au compte `$class`, dépréciée de 300 € à la clôture 2025, relue avec 100 € reprenables. */
	private function createDepreciated(string $class): Asset {

		$eAsset = $this->createAsset(acquisitionVat: NULL, input: [
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'description' => 'Fonds '.$class,
			'value' => self::VALUE,
			'acquisitionDate' => '2023-03-01',
			'startDate' => '2023-03-01',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'resumeDate' => $this->eFinancialYear()['startDate'],
		]);

		// Sans build() : le formulaire de dépréciation n'accepte plus de saisie sur l'exercice clos que le décor vise.
		DepreciationLib::create(new Depreciation([
			'asset' => AssetLib::getById($eAsset['id']),
			'financialYear' => $this->findFinancialYearByYear('2025'),
			'amount' => self::DEPRECIATION_CLOSED,
			'type' => Depreciation::NORMAL,
			'way' => Depreciation::DOTATION,
			'reason' => 'Décor',
		]));

		$eAssetLoaded = AssetLib::getById($eAsset['id']);
		$eAssetLoaded['recoverableAmount'] = 100.0;

		return $eAssetLoaded;

	}

	/** Le refus de la saisie à la clôture de l'exercice ouvert, l'élément posé comme le posent les pages `depreciation` et `recovery`. */
	private function getBuildRefusal(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $way): ?string {

		$eDepreciation = new Depreciation([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['endDate'],
			'way' => $way,
		]);

		return $this->getRefusal(function() use($eDepreciation) {

			$fw = new \FailWatch();

			$eDepreciation->build(['amount', 'type', 'reason'], [
				'amount' => '10',
				'type' => Depreciation::NORMAL,
				'reason' => 'Test',
			]);

			$fw->validate();

		});

	}

	/** Les lignes du 29 et du 78 rattachées à la fiche : la dépréciation et sa reprise. */
	private function describeDepreciationEntries(Asset $eAsset): array {

		$entries = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eAsset)
			->getCollection()
			->find(fn($e) => \account\AccountLabelLib::isFromClasses($e['operation']['accountLabel'], ['29', '78']))
			->makeArray(fn($e) => $e['operation']['accountLabel'].' '.$e['operation']['type'].' '.number_format((float)$e['operation']['amount'], 2, '.', ''));

		sort($entries);

		return array_values($entries);

	}

}
?>
