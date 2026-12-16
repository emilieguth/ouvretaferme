<?php
namespace asset;

/**
 * La part non déductible d'une dépréciation (BOI-BIC-PROV-40-10-10 § 50 et § 60).
 *
 * Seule la part déductible abaisse la base du plan comptable : la part non déductible reste dans la base, et se
 * reprend chaque année du 29 au rythme de l'amortissement, pour l'annuité multipliée par la part non déductible
 * restante et divisée par la base restante. C'est la symétrie de l'avis CNC 2006-12 sous PCG, art. 214-18, qui ne traite que
 * de la part déductible, un usage et non un texte. La reprise va au 7816 pour une dépréciation normale.
 *
 * Décor : F5, 2025 clos, 2026 et 2027 ouverts. Un bien de 1 000 € sur dix ans, mis en service le 01/01/2021, repris au
 * 01/01/2026 avec 500 € amortis, déprécié de 200 € à la clôture de 2025, dont 80 € non déductibles. La base du plan
 * repart de 500 − 120 = 380 € sur cinq ans, soit 76 € par an : chaque clôture transfère 100 − 76 = 24 € au 28 et
 * reprend 76 × 80 / 380 = 16 € de la part non déductible.
 *
 * Lancement : dev/test package=asset file=DepreciationNonDeductible
 */
class DepreciationNonDeductibleTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const DEPRECIATION = 200.0;
	const NON_DEDUCTIBLE = 80.0;

	/** La base du segment que la dépréciation ouvre ne perd que la part déductible : 500 − (200 − 80). */
	public function testNonDeductibleKeepsTheBaseEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eAsset = $this->createDepreciatedAsset($accountingMode, $hasVat, self::NON_DEDUCTIBLE);

			$eRevision = RevisionLib::getByFinancialYearForAsset($eAsset, $this->findFinancialYearByYear('2025'), Revision::DEPRECIATION);

			$this->assertEquals(round(500.0 - (self::DEPRECIATION - self::NON_DEDUCTIBLE), 2), (float)$eRevision['amortizableBase'], $regime.' : la base repart de la valeur nette moins la seule part déductible');

			$this->assertEquals(self::DEPRECIATION, $eAsset->getDepreciationBalance(), $regime.' : le 29 porte la dépréciation entière');

		});

	}

	/**
	 * Chaque clôture reprend 16 € de la part non déductible, au 7816, et transfère 24 € au 28 : en cinq ans, le 29 est
	 * soldé, 80 € repris et 120 € transférés.
	 */
	public function testNonDeductibleReleasedWithAmortizationEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$eAsset = $this->createDepreciatedAsset($accountingMode, $hasVat, self::NON_DEDUCTIBLE);

			$base = round(500.0 - (self::DEPRECIATION - self::NON_DEDUCTIBLE), 2);
			$annuity = round($base / 5, 2);
			$release = round($annuity * self::NON_DEDUCTIBLE / $base, 2);
			$transfer = round(100.0 - $annuity, 2);

			$table = AmortizationLib::computeTable($eAsset);

			$this->assertEquals(
				[5 * $release, 5 * $transfer],
				[round(array_sum(array_column($table, 'depreciationRelease')), 2), round(array_sum(array_column($table, 'depreciationTransfer')), 2)],
				$regime.' : le plan reprend toute la part non déductible et transfère toute la part déductible'
			);

			AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));

			$journal = $this->readJournal($eAsset);

			$this->assertEquals(
				$isAccounting ? [round($release + $transfer, 2), $release, $transfer] : [0.0, 0.0, 0.0],
				[$journal['29 debit'], $journal['7816 credit'], $journal['7876 credit']],
				$regime.' : la clôture de 2026 reprend 16 € au 7816 et transfère 24 €'
			);

			$this->assertEquals(
				round(self::DEPRECIATION - $release - $transfer, 2),
				DepreciationLib::getBalance(AssetLib::getById($eAsset['id']), $this->findFinancialYearByYear('2026')),
				$regime.' : le 29 de la clôture de 2026 a perdu les deux mouvements'
			);

		});

	}

	/**
	 * Le plafond de la part déductible est la valeur nette fiscale, après dérogatoire (BOI-BIC-PROV-40-10-10 § 60) : un
	 * bien de 1 200 € mis en service le 01/01/2026, sur cinq ans en comptabilité et trois au fiscal, vaut 1 200 − 240 =
	 * 960 € au bilan à la clôture de 2026 et 1 200 − 400 = 800 € au fiscal. Au-delà de 800 €, l'écran propose la part non
	 * déductible. Au livre des recettes, la dépréciation est fermée (`testDepreciationRefusedInCashReceiptsEachRegime()`).
	 */
	public function testDeductibleCeilingIsTheFiscalNetValueEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->findFinancialYearByYear('2026'), \financialYear\FinancialYear::ACCOUNTING, TRUE);
			$this->setRegime($this->findFinancialYearByYear('2027'), \financialYear\FinancialYear::ACCOUNTING, TRUE);

			\user\ConnectionLib::setOnline($this->getUser());

			$eAsset = self::asset($this->findFinancialYearByYear('2026'), ['value' => 1200.0, 'economicDuration' => 60, 'fiscalDuration' => 36]);

			$this->setRegime($this->findFinancialYearByYear('2026'), $accountingMode, $hasVat);

			if($accountingMode !== \financialYear\FinancialYear::ACCOUNTING) {
				$this->assertFalse(new Depreciation(['asset' => $eAsset, 'financialYear' => $this->findFinancialYearByYear('2026')])->acceptWrite(), $regime.' : aucune dépréciation à plafonner');
				return;
			}

			$eFinancialYear = $this->findFinancialYearByYear('2026');

			$this->assertEquals(
				[round(1200.0 - 1200.0 / 5, 2), round(1200.0 - 1200.0 / 3, 2)],
				[DepreciationLib::getNetValueAtClosing($eAsset, $eFinancialYear), DepreciationLib::getDeductibleCeilingAtClosing($eAsset, $eFinancialYear)],
				$regime.' : la valeur nette comptable borne la dépréciation, la valeur nette fiscale sa part déductible'
			);

		});

	}

	/** La part non déductible est positive ou nulle, au plus le montant ; laissée vide, elle vaut zéro. */
	public function testNonDeductibleCeilingEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eAsset = $this->createDepreciatedAsset($accountingMode, $hasVat, NULL);

			$fw = $this->buildDotation($eAsset, ['nonDeductible' => '-1'])[0];
			$this->assertTrue($fw->has('Depreciation::nonDeductible.ceiling') or $fw->has('Depreciation::nonDeductible.check'), $regime.' : une part négative est refusée');
			$this->assertTrue($this->buildDotation($eAsset, ['nonDeductible' => '100.01'])[0]->has('Depreciation::nonDeductible.ceiling'), $regime.' : une part au-delà du montant est refusée');

			[$fw, $eDepreciation] = $this->buildDotation($eAsset, ['nonDeductible' => '100']);
			$this->assertTrue($fw->ok(), $regime.' : la dépréciation entière peut être non déductible');
			$this->assertEquals(100.0, $eDepreciation['nonDeductible'], $regime.' : la part saisie est gardée');

			$this->assertTrue($this->buildDotation($eAsset, ['amount' => '', 'nonDeductible' => '10'])[0]->ko(), $regime.' : sans montant, la saisie est refusée sans que la part ne lève d\'erreur PHP');

			[$fw, $eDepreciation] = $this->buildDotation($eAsset, []);
			$this->assertTrue($fw->ok(), $regime.' : le champ laissé vide est accepté');
			$this->assertEquals(0.0, (float)$eDepreciation['nonDeductible'], $regime.' : et vaut zéro');

		});

	}

	/** Au micro, la part ne se construit pas : une saisie postée est ignorée et la dépréciation reste déductible. */
	public function testMicroForcesZeroEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eAsset = $this->createDepreciatedAsset($accountingMode, $hasVat, NULL);

			$this->assertFalse(in_array('nonDeductible', DepreciationLib::getPropertiesCreate('micro'), TRUE), $regime.' : le micro ne construit pas la part');

			[$fw, $eDepreciation] = $this->buildDotation($eAsset, ['nonDeductible' => '40'], 'micro');
			$this->assertTrue($fw->ok(), $regime.' : la saisie est acceptée');

			DepreciationLib::create($eDepreciation);

			$this->assertEquals(0.0, (float)DepreciationLib::getByFinancialYearForAsset($eAsset, $this->findFinancialYearByYear('2026'))['nonDeductible'], $regime.' : la part enregistrée est nulle');

		});

	}

	/** Le livre des recettes n'a pas de clôture qui écrirait la dépréciation : l'écran la refuse, comme la page. */
	public function testDepreciationRefusedInCashReceiptsEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$eAsset = $this->createDepreciatedAsset($accountingMode, $hasVat, NULL);

			$eDepreciation = new Depreciation([
				'asset' => $eAsset,
				'financialYear' => $this->findFinancialYearByYear('2026'),
			]);

			$this->assertEquals($isAccounting, $eDepreciation->acceptWrite(), $regime.' : une dépréciation ne se saisit qu\'en comptabilité');

		});

	}

	/**
	 * La fiche se saisit en comptabilité complète, la dépréciation de 2025 sans build() : l'écran ne la prend plus sur un
	 * exercice clos. Sans part non déductible, la fiche n'a pas de dépréciation. Le régime du cas se pose ensuite sur
	 * 2026 et 2027.
	 */
	private function createDepreciatedAsset(string $accountingMode, bool $hasVat, ?float $nonDeductible): Asset {

		$this->setRegime($this->findFinancialYearByYear('2026'), \financialYear\FinancialYear::ACCOUNTING, TRUE);
		$this->setRegime($this->findFinancialYearByYear('2027'), \financialYear\FinancialYear::ACCOUNTING, TRUE);

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), [
			'value' => 1000.0,
			'acquisitionDate' => '2021-01-01',
			'startDate' => '2021-01-01',
			'economicDuration' => 120,
			'fiscalDuration' => 120,
			'resumeDate' => '2026-01-01',
			'economicAmortization' => 500.0,
		]);

		if($nonDeductible !== NULL) {

			DepreciationLib::create(new Depreciation([
				'asset' => AssetLib::getById($eAsset['id']),
				'financialYear' => $this->findFinancialYearByYear('2025'),
				'amount' => self::DEPRECIATION,
				'nonDeductible' => $nonDeductible,
				'type' => Depreciation::NORMAL,
				'way' => Depreciation::DOTATION,
				'reason' => 'Sinistre',
			]));

		}

		$this->setRegime($this->findFinancialYearByYear('2026'), $accountingMode, $hasVat);
		$this->setRegime($this->findFinancialYearByYear('2027'), $accountingMode, $hasVat);

		return AssetLib::getById($eAsset['id']);

	}

	/**
	 * Une dotation de 100 € sur 2026, construite comme la page la construit, la fiche et l'exercice posés avant le
	 * build. Rend le FailWatch et l'élément.
	 */
	private function buildDotation(Asset $eAsset, array $input, ?string $origin = NULL): array {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$eDepreciation = new Depreciation([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['endDate'],
			'way' => Depreciation::DOTATION,
		]);

		$fw = new \FailWatch();

		$eDepreciation->build(DepreciationLib::getPropertiesCreate($origin), $input + ['amount' => '100', 'type' => Depreciation::NORMAL, 'reason' => 'Sinistre']);

		return [$fw, $eDepreciation];

	}

	/** Le régime ne change pas en cours d'exercice dans le produit : le cas le pose à chaque tour, sans build(). */
	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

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

	/** Les montants écrits pour la fiche, par classe de compte et par sens. */
	private function readJournal(Asset $eAsset): array {

		$journal = array_fill_keys(['29 debit', '7816 credit', '7876 credit'], 0.0);

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eAsset)
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];

			foreach(array_keys($journal) as $key) {

				[$class, $type] = explode(' ', $key);

				if(str_starts_with($eOperation['accountLabel'], $class) and $eOperation['type'] === $type) {
					$journal[$key] = round($journal[$key] + (float)$eOperation['amount'], 2);
				}

			}

		}

		return $journal;

	}

}
?>
