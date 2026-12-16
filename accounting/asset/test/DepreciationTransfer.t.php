<?php
namespace asset;

/**
 * Le transfert annuel d'une dépréciation du 29 au 28 (avis CNC 2006-12, « Suivi des dépréciations », sous PCG, art. 214-18).
 *
 * Une dépréciation abaisse la base du plan comptable (PCG art. 214-17), pas celle du plan fiscal. Chaque clôture
 * transfère du 29 au 28 l'écart entre l'annuité du plan sans dépréciation et l'annuité réelle : le 29 est repris au
 * 7876 et le 28 doté par le 6871, en résultat exceptionnel, neutre. Le 28 rejoint ainsi le fiscal sans dérogatoire, et
 * la dépréciation n'est déduite qu'une fois.
 *
 * Décor : F5, 2025 clos, 2026 et 2027 ouverts. Un bien de 1 000 € sur dix ans, mis en service le 01/01/2021, repris au
 * 01/01/2026 avec 500 € amortis, déprécié de 200 € à la clôture de 2025 : le plan repart de 300 € sur cinq ans, soit
 * 60 € par an au lieu de 100 €, et chaque clôture transfère 40 €.
 *
 * Lancement : dev/test package=asset file=DepreciationTransfer
 */
class DepreciationTransferTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const VALUE = 1000.0;
	const DEPRECIATION = 200.0;
	const ANNUITY = 100.0;
	const ANNUITY_DEPRECIATED = 60.0;

	/**
	 * La clôture de 2026 écrit 40 € du 29 au 7876 et 40 € du 6871 au 28, en plus de la dotation de 60 €. Au livre des
	 * recettes, la clôture n'écrit rien.
	 */
	public function testClosingTransfersTheGapEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$eAsset = $this->createDepreciatedAsset($accountingMode, $hasVat);

			AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));

			$transfer = self::ANNUITY - self::ANNUITY_DEPRECIATED;
			$journal = $this->readJournal($eAsset);

			$this->assertEquals(
				$isAccounting ? [$transfer, $transfer, $transfer, self::ANNUITY_DEPRECIATED + $transfer] : [0.0, 0.0, 0.0, 0.0],
				[$journal['29 debit'], $journal['7876 credit'], $journal['6871 debit'], $journal['28 credit']],
				$regime.' : le transfert de 2026 passe du 29 au 28, et le 28 reçoit aussi la dotation'
			);

			$this->assertEquals(
				$isAccounting ? [$transfer] : [],
				$this->readAmortizations($eAsset, Amortization::TRANSFER),
				$regime.' : la clôture garde le transfert sur la fiche'
			);

		});

	}

	/**
	 * Sur toute la vie du bien, le 28 cumule la valeur entière et le 145 reste nul : 500 € repris, cinq annuités de 60 €
	 * et cinq transferts de 40 €. Avant le transfert, la dépréciation ouvrait le dérogatoire, et le 145 recevait 200 € que
	 * le fiscal déduisait une seconde fois.
	 */
	public function testTransferStopsTheDoubleDeductionEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eAsset = $this->createDepreciatedAsset($accountingMode, $hasVat);

			$this->assertFalse($eAsset['isExcess'], $regime.' : la dépréciation n\'ouvre pas le dérogatoire');

			$table = AmortizationLib::computeTable($eAsset);

			$annuities = round(array_sum(array_column($table, 'amortizationValue')), 2);
			$transfers = round(array_sum(array_column($table, 'depreciationTransfer')), 2);
			$excess = round(array_sum(array_map(fn($period) => ($period['excessDotation'] ?? 0) - ($period['excessRecovery'] ?? 0), $table)), 2);

			$this->assertEquals(
				[5 * self::ANNUITY_DEPRECIATED, 5 * (self::ANNUITY - self::ANNUITY_DEPRECIATED), 0.0],
				[$annuities, $transfers, $excess],
				$regime.' : cinq annuités dépréciées, cinq transferts, aucun dérogatoire'
			);

			$this->assertEquals(self::VALUE, round(500.0 + $annuities + $transfers + $excess, 2), $regime.' : le 28 et le 145 cumulent la valeur du bien, une fois');

		});

	}

	/** Une clôture rejouée ne transfère pas une seconde fois : la ligne TRANSFER de l'exercice fait foi. */
	public function testClosingReplayedDoesNotTransferTwiceEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$eAsset = $this->createDepreciatedAsset($accountingMode, $hasVat);

			AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));
			AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));

			$transfer = self::ANNUITY - self::ANNUITY_DEPRECIATED;
			$journal = $this->readJournal($eAsset);

			$this->assertEquals(
				$isAccounting ? [$transfer, $transfer] : [0.0, 0.0],
				[$journal['29 debit'], $journal['6871 debit']],
				$regime.' : le transfert de 2026 n\'est écrit qu\'une fois'
			);

			$this->assertEquals($isAccounting ? [$transfer] : [], $this->readAmortizations($eAsset, Amortization::TRANSFER), $regime.' : une seule ligne de transfert');

		});

	}

	/**
	 * Cédé le 30/06/2027 après la clôture de 2026 : la période de sortie, 179 jours de l'année commerciale comme son
	 * annuité, transfère (100 − 60) × 179 / 360 au 28, et la sortie ne reprend au 7816 que ce qui reste au 29,
	 * 200 − 40 − 19,89. Le 29 finit soldé.
	 */
	public function testDisposalRecoversOnlyTheRemaining29EachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$eAsset = $this->createDepreciatedAsset($accountingMode, $hasVat);

			AssetLib::amortizeAll($this->findFinancialYearByYear('2026'));

			AssetLib::dispose(AssetLib::getById($eAsset['id']), [
				'disposalReason' => Asset::SALE,
				'endedDate' => '2027-06-30',
				'amountSold' => 300.0,
			], simulate: FALSE);

			$transfer2026 = self::ANNUITY - self::ANNUITY_DEPRECIATED;
			$transfer2027 = round(round(self::ANNUITY * 179 / 360, 2) - round(self::ANNUITY_DEPRECIATED * 179 / 360, 2), 2);
			$remaining = round(self::DEPRECIATION - $transfer2026 - $transfer2027, 2);

			$journal = $this->readJournal($eAsset);

			$this->assertEquals(
				$isAccounting ? [$remaining, round($transfer2026 + $transfer2027, 2), self::DEPRECIATION] : [0.0, 0.0, 0.0],
				[$journal['7816 credit'], $journal['7876 credit'], $journal['29 debit']],
				$regime.' : la sortie reprend au 7816 ce que les deux transferts laissent au 29, et le 29 est soldé'
			);

		});

	}

	/**
	 * Le plafond de reprise est le solde du 29, transferts compris : à la clôture de 2027, 200 − 40 − 40 = 120 €, l'écart
	 * entre la valeur nette du plan d'origine, 1 000 − 700 = 300 €, et celle du plan déprécié, 1 000 − 620 − 200 = 180 €.
	 */
	public function testRecoveryCeilingIsThe29BalanceEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eAsset = $this->createDepreciatedAsset($accountingMode, $hasVat);

			$balance = round(self::DEPRECIATION - 2 * (self::ANNUITY - self::ANNUITY_DEPRECIATED), 2);
			$gap = round((self::VALUE - 500.0 - 2 * self::ANNUITY) - (self::VALUE - 500.0 - 2 * self::ANNUITY_DEPRECIATED - self::DEPRECIATION), 2);

			$this->assertEquals([$balance, $gap], [DepreciationLib::getRecoverableAmount($eAsset, $this->findFinancialYearByYear('2027')), $balance], $regime.' : on reprend au plus le solde du 29, qui est l\'écart entre les deux plans');

		});

	}

	/**
	 * La fiche se saisit en comptabilité complète, la dépréciation de 2025 sans build() : l'écran ne la prend plus sur un
	 * exercice clos. Le régime du cas se pose ensuite sur 2026 et 2027.
	 */
	private function createDepreciatedAsset(string $accountingMode, bool $hasVat): Asset {

		$this->setRegime($this->findFinancialYearByYear('2026'), \financialYear\FinancialYear::ACCOUNTING, TRUE);
		$this->setRegime($this->findFinancialYearByYear('2027'), \financialYear\FinancialYear::ACCOUNTING, TRUE);

		\user\ConnectionLib::setOnline($this->getUser());

		$eAsset = self::asset($this->findFinancialYearByYear('2026'), [
			'value' => self::VALUE,
			'acquisitionDate' => '2021-01-01',
			'startDate' => '2021-01-01',
			'economicDuration' => 120,
			'fiscalDuration' => 120,
			'resumeDate' => '2026-01-01',
			'economicAmortization' => 500.0,
		]);

		DepreciationLib::create(new Depreciation([
			'asset' => AssetLib::getById($eAsset['id']),
			'financialYear' => $this->findFinancialYearByYear('2025'),
			'amount' => self::DEPRECIATION,
			'type' => Depreciation::NORMAL,
			'way' => Depreciation::DOTATION,
			'reason' => 'Sinistre',
		]));

		$this->setRegime($this->findFinancialYearByYear('2026'), $accountingMode, $hasVat);
		$this->setRegime($this->findFinancialYearByYear('2027'), $accountingMode, $hasVat);

		return AssetLib::getById($eAsset['id']);

	}

	/** Les montants des lignes d'un type que les clôtures ont gardées sur la fiche. */
	private function readAmortizations(Asset $eAsset, string $type): array {

		return array_map(
			fn($e) => (float)$e['amount'],
			Amortization::model()
				->select(['amount'])
				->whereAsset($eAsset)
				->whereType($type)
				->getCollection()
				->getArrayCopy()
		);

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

		$journal = array_fill_keys(['29 debit', '7816 credit', '7876 credit', '6871 debit', '28 credit'], 0.0);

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
