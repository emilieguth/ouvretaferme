<?php
namespace taxReturn;

/**
 * La part non déductible des dépréciations d'immobilisations (BOI-BIC-PROV-40-10-10 § 430), du registre jusqu'à la
 * liasse : réintégrée l'exercice de la dotation, à la ligne du cadre C de la 2139 (HK), au cadre C du 2033-D (322) et
 * en 7N de la 2151-bis (WJ), puis déduite l'exercice de sa reprise, sur une ligne de FR, en 350 et en 7O (WS).
 *
 * Décor : F5, 2025 clos, 2026 et 2027 ouverts. Un bien de 1 000 € sur dix ans, mis en service le 01/01/2021, repris au
 * 01/01/2026 avec 500 € amortis, déprécié de 20 € à la clôture de 2026, dont 8 € non déductibles. Fin 2026, il vaut
 * 500 − 100 = 400 € ; la base du plan repart de 400 − 12 = 388 € sur quatre ans, soit 97 € par an, et la clôture de
 * 2027 reprend 97 × 8 / 388 = 2 € de la part non déductible. La structure peut porter d'autres dépréciations : chaque
 * montant se lit par différence avec la liasse d'avant la fiche.
 *
 * Lancement : dev/test package=taxReturn file=NonDeductibleDepreciation
 */
class NonDeductibleDepreciationTest extends \asset\AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const DEPRECIATION = 20.0;
	const NON_DEDUCTIBLE = 8.0;

	public function testDotationThenRecoveryEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);
			$before = ['2026' => $this->read('2026', TRUE), '2027' => $this->read('2027', TRUE)];

			$this->createDepreciatedAsset();
			$this->setRegime($accountingMode, $hasVat);

			$dotation = (int)self::NON_DEDUCTIBLE;
			$nextBase = (1000 - 500 - 100) - (int)(self::DEPRECIATION - self::NON_DEDUCTIBLE);
			$recovery = intdiv(intdiv($nextBase, 4) * $dotation, $nextBase);

			$after = $this->read('2026', $hasVat);

			$this->assertEquals(
				['HK' => $dotation, 'FR' => 0, '322' => $dotation, '350' => 0, 'WJ' => $dotation, 'WS' => 0],
				$this->difference($before['2026'], $after),
				$regime.' : la dotation réintégrée l\'exercice où elle se passe'
			);

			$after = $this->read('2027', $hasVat);

			$this->assertEquals(
				['HK' => 0, 'FR' => $recovery, '322' => 0, '350' => $recovery, 'WJ' => 0, 'WS' => $recovery],
				$this->difference($before['2027'], $after),
				$regime.' : la reprise du plan déduite l\'exercice suivant'
			);

		});

	}

	/**
	 * Ce que la liasse de l'exercice porte de la part non déductible, aux trois formulaires : la ligne pré-calculée et
	 * le total qu'elle compose, une ligne absente comptant pour zéro.
	 */
	private function read(string $year, bool $hasVat): array {

		$eStructure = $this->getStructure();
		$eFinancialYear = $this->financialYearByYear($year);
		$ancillary = TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear));

		$result = TaxReturnLib::refreshEntries($eFinancialYear, TaxReturnLib::getData($eStructure, $eFinancialYear, $hasVat, $ancillary))['result'];
		$data2033 = TaxReturnLib::refreshEntries2033($eFinancialYear, TaxReturnLib::getData2033($eStructure, $eFinancialYear, $hasVat));
		$result2143 = TaxReturnLib::refreshEntries2143($eFinancialYear, TaxReturnLib::getData2143($eStructure, $eFinancialYear, $hasVat, $ancillary))['result'];

		$line = fn(array $result, string $group, string $key) => (int)(ResultLib::getPrecomputedLine($result, $group, $key)['value'] ?? 0);
		$line2033 = array_values(array_filter($data2033['lines'][Result2033Lib::PROVISIONS], fn(array $line) => $line['key'] === ResultLib::DEPRECIATION_NOT_DEDUCTIBLE));

		return [
			'HK' => $line($result, ResultLib::PROVISIONS, ResultLib::DEPRECIATION_NOT_DEDUCTIBLE),
			'FR' => $line($result, ResultLib::DEDUCTIONS, ResultLib::DEPRECIATION_RECOVERED),
			'322' => (int)($line2033[0]['value'] ?? 0),
			'350' => (int)$data2033['toFill']['350']['value'],
			'WJ' => (int)$result2143['cases']['7N']['value'],
			'WS' => (int)$result2143['cases']['7O']['value'],
			'totals' => [
				'HK' => (int)$result['cases']['HK']['value'],
				'FR' => (int)$result['cases']['FR']['value'],
				'322' => (int)$data2033['taxReturn']['cases']['322'],
				'WJ' => (int)$result2143['cases']['WJ']['value'],
				'WS' => (int)$result2143['cases']['WS']['value'],
			],
		];

	}

	/**
	 * Ce que la fiche ajoute à chaque ligne, après avoir vérifié que chaque total bouge de ce que bouge sa ligne :
	 * HK, FR, 322, WJ (par YU) et WS (par YV), 350 n'ayant pas d'autre total que lui-même.
	 */
	private function difference(array $before, array $after): array {

		$lines = array_diff_key($after, ['totals' => TRUE]);
		$difference = array_map(fn(string $code) => $after[$code] - $before[$code], array_combine(array_keys($lines), array_keys($lines)));

		foreach($after['totals'] as $code => $total) {
			$this->assertEquals($difference[$code], $total - $before['totals'][$code], $code.' bouge de ce que bouge sa ligne');
		}

		return $difference;

	}

	/**
	 * La fiche se saisit en comptabilité complète, la dépréciation à la clôture de 2026 sans build() : le cas pose la
	 * part non déductible qu'il éprouve, que l'écran laisse à la structure.
	 */
	private function createDepreciatedAsset(): void {

		\user\ConnectionLib::setOnline($this->getUser());

		$eFinancialYear = $this->financialYearByYear('2026');

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1000.0,
			'acquisitionDate' => '2021-01-01',
			'startDate' => '2021-01-01',
			'economicDuration' => 120,
			'fiscalDuration' => 120,
			'resumeDate' => '2026-01-01',
			'economicAmortization' => 500.0,
		]);

		\asset\DepreciationLib::create(new \asset\Depreciation([
			'asset' => \asset\AssetLib::getById($eAsset['id']),
			'financialYear' => $eFinancialYear,
			'amount' => self::DEPRECIATION,
			'nonDeductible' => self::NON_DEDUCTIBLE,
			'type' => \asset\Depreciation::NORMAL,
			'way' => \asset\Depreciation::DOTATION,
			'reason' => 'Sinistre',
		]));

	}

	/** `getData()` lit l'identité de la structure (dénomination, adresse, SIRET), que l'élément d'AccountingTest ne charge pas */
	private function getStructure(): \structure\Structure {

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

	}

	/** Le régime ne change pas en cours d'exercice dans le produit : le cas le pose à chaque tour, sans build(). */
	private function setRegime(string $accountingMode, bool $hasVat): void {

		foreach(['2026', '2027'] as $year) {
			\financialYear\FinancialYear::model()->update($this->financialYearByYear($year), [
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
