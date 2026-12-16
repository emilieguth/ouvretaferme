<?php
namespace taxReturn;

/**
 * La part d'un cumul repris qui revient aux exercices au micro (\asset\AmortizationLib::getAmortizedOn()), et la
 * valeur nette fiscale qu'elle laisse à la cession (FixedAssetLib::classifyAsset()).
 *
 * Un pulvérisateur de 12 000 €, résiduelle 727,27 €, mis en service le 01/06/2020 sur 33 mois, repris au
 * 01/01/2023 avec un cumul de 11 272,73 € qui couvre 2020 (7 mois), 2021 et 2022 : la forme de la reprise au
 * bilan d'entrée d'un micro-BA tenu en compta complète. 2020 et 2021 sont au réel, 2022 et 2023 au micro.
 *
 * Valeurs posées à la main (BOI-BA-BASE-15-20 § 20 et § 50) :
 * - part de 2022 dans la reprise : 11 272,73 × 12 / 31 = 4 363,637, soit 4 363,64 ;
 * - réputé de 2022 : 12 000 × 12 / 33 = 4 363,64, de 2023 : 12 000 × 2 / 33 = 727,27 ;
 * - déduit à la cession : 11 272,73 − 4 363,64 + 4 363,64 + 727,27 = 12 000,00, valeur nette fiscale 0,00.
 * Répartie au prorata des annuités théoriques arrondies, la part valait 4 363,63, et la valeur nette −0,01.
 *
 * Le test pose 2020 à 2023 dans la transaction, avant les exercices de F1, comme FixedAssetReputedBeforeOtf.t.php.
 * La fiche reste en mémoire. L'assujettissement n'entre dans aucun de ces calculs : la boucle des régimes le
 * parcourt sans le poser.
 *
 * Lancement : dev/test package=taxReturn file=FixedAssetResumedRounding
 */
class FixedAssetResumedRoundingTest extends \account\AccountingTest {

	const YEARS = [
		'2020' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
		'2021' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
		'2022' => \financialYear\FinancialYear::MICRO_BA,
		'2023' => \financialYear\FinancialYear::MICRO_BA,
	];

	public function setUp(): void {

		parent::setUp();

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();
		$eUser = \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get();

		foreach(self::YEARS as $year => $taxSystem) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'status' => \financialYear\FinancialYear::CLOSE,
				'taxSystem' => $taxSystem,
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
				'accountingType' => \financialYear\FinancialYear::CASH,
				'createdBy' => $eUser,
			] + $eFinancialYearLast->extracts(['plan', 'legalCategory']));

			// Hors Lib et hors build() : FinancialYearLib::create() dupliquerait le plan comptable et écrirait au journal de sécurité, dont le réputé ne lit rien. build() refuserait un exercice clos à sa création et un exercice antérieur au premier de la structure : les exercices posés ici sont l'historique qu'une structure apporte à son arrivée.
			\financialYear\FinancialYear::model()->insert($eFinancialYear);

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	public function testResumedShareAtDisposal(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// Hors Lib : une écriture de masse sur un exercice posé par le test, que FinancialYearLib::update() refuserait sur un exercice clos. 2023 reste en compta complète, comme l'exercice qui reprend le bien.
			\financialYear\FinancialYear::model()
				->whereStartDate('2022-01-01')
				->update(['accountingMode' => $accountingMode]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			if($this->assertDecorPresent(\financialYear\FinancialYearLib::getFirstFinancialYear()['startDate'] === '2020-01-01', 'le premier exercice de la structure est celui du test') === FALSE) {
				return;
			}

			$eAsset = $this->getAsset();

			$this->assertEquals(['economic' => 4363.64, 'excess' => 0.0, 'reintegrated' => 0.0], \asset\AmortizationLib::getAmortizedOn($eAsset, ['2022-01-01']), $label.' : 11 272,73 × 12 / 31');
			$this->assertEquals(['economic' => 4363.64, 'excess' => 0.0, 'reintegrated' => 0.0], \asset\AmortizationLib::getAmortizedOn($eAsset, ['2022-01-01', '2023-01-01']), $label.' : 2023 n\'ajoute rien, la reprise a tout amorti');
			$this->assertEquals(['economic' => 6909.09, 'excess' => 0.0, 'reintegrated' => 0.0], \asset\AmortizationLib::getAmortizedOn($eAsset, ['2020-01-01', '2021-01-01']), $label.' : 11 272,73 × 19 / 31');

			$reputed = FixedAssetLib::getReputed($eAsset, '2023-12-31', FixedAssetLib::getFinancialYears());

			$this->assertEquals(5090.91, $reputed['reputed'], $label.' : 4 363,64 en 2022 et 727,27 en 2023');

			$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 11272.73), FixedAssetLib::getFinancialYears(), 0.0);

			$this->assertEquals(12000.00, $disposal['deducted'], $label.' : 11 272,73 − 4 363,64 + 5 090,91');
			$this->assertEquals(0.00, round($disposal['gross'] - $disposal['deducted'], 2), $label.' : la valeur nette fiscale d\'un bien amorti sur toute sa durée');

		});

	}

	/**
	 * La part au temps s'arrête à la fin du plan théorique, comptée en jours commerciaux sur sa durée d'origine, comme
	 * ses annuités. Les valeurs sont celles du rapport des annuités, qui ne sont pas arrondies ici.
	 *
	 * Un bien de 9 000 € mis en service le 31/08/2020 sur 18 mois finit son plan au 01/03/2022 en année commerciale, et
	 * non au 03/03/2022 que donnerait un mois ajouté au calendrier : 120 jours en 2020, 360 en 2021, 60 en 2022, soit
	 * 9 000 × 120 / 540 = 2 000, 6 000 et 1 000 pour une reprise complète au 01/01/2023.
	 *
	 * Un bien de 12 000 € mis en service le 01/01/2020 sur 60 mois, ramenés à 30 au 01/01/2024, repris au 01/01/2023 avec
	 * 7 200 € : la révision vient après la reprise et laisse les années d'avant sur 60 mois, 7 200 × 12 / 36 = 2 400
	 * chacune, et non 2 880, 2 880 et 1 440 sur une durée de 30 mois. La base de la révision est la valeur nette au
	 * 01/01/2024 : 12 000 − 7 200 − 2 400 de 2023.
	 */
	public function testResumedShareBoundedByPlan(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// Hors Lib : une écriture de masse sur un exercice posé par le test, que FinancialYearLib::update() refuserait sur un exercice clos.
			\financialYear\FinancialYear::model()
				->whereStartDate('2022-01-01')
				->update(['accountingMode' => $accountingMode]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$eFinancialYearRevision = $this->financialYearByYear('2024');

			if($this->assertDecorPresent($eFinancialYearRevision->notEmpty(), 'un exercice 2024 qui porte la révision de durée') === FALSE) {
				return;
			}

			$eAsset = $this->getAsset([
				'value' => 9000.0,
				'residualValue' => 0.0,
				'economicDuration' => 18,
				'fiscalDuration' => 18,
				'economicAmortization' => 9000.0,
				'acquisitionDate' => '2020-08-31',
				'startDate' => '2020-08-31',
			]);

			$this->assertEquals(
				[2000.0, 6000.0, 1000.0],
				[
					\asset\AmortizationLib::getAmortizedOn($eAsset, ['2020-01-01'])['economic'],
					\asset\AmortizationLib::getAmortizedOn($eAsset, ['2021-01-01'])['economic'],
					\asset\AmortizationLib::getAmortizedOn($eAsset, ['2022-01-01'])['economic'],
				],
				$label.' : mis en service un 31, le plan finit au 01/03/2022 en année commerciale'
			);

			$eAsset = $this->getAsset([
				'value' => 12000.0,
				'residualValue' => 0.0,
				'economicDuration' => 30,
				'fiscalDuration' => 30,
				'economicAmortization' => 7200.0,
				'acquisitionDate' => '2020-01-01',
				'startDate' => '2020-01-01',
				'cRevision' => new \Collection([
					new \asset\Revision([
						'type' => \asset\Revision::DURATION,
						'date' => '2024-01-01',
						'financialYear' => $eFinancialYearRevision,
						'depreciation' => new \asset\Depreciation(),
						'durationOld' => 60,
						'durationNew' => 30,
						'amortizableBase' => 2400.0,
					]),
				]),
			]);

			$this->assertEquals(
				[2400.0, 2400.0, 2400.0],
				[
					\asset\AmortizationLib::getAmortizedOn($eAsset, ['2020-01-01'])['economic'],
					\asset\AmortizationLib::getAmortizedOn($eAsset, ['2021-01-01'])['economic'],
					\asset\AmortizationLib::getAmortizedOn($eAsset, ['2022-01-01'])['economic'],
				],
				$label.' : une révision de durée après la reprise ne change pas les années d\'avant'
			);

		});

	}

	private function getAsset(array $values = []): \asset\Asset {

		return new \asset\Asset($values + [
			'id' => 1,
			'accountLabel' => '21540000',
			'description' => 'Pulvérisateur',
			'value' => 12000.0,
			'residualValue' => 727.27,
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 33,
			'economicAmortization' => 11272.73,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 33,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'reintegratedAmortization' => 0.0,
			'resumeDate' => '2023-01-01',
			'fiscalAmortizationBefore' => NULL,
			'reputedFrom' => NULL,
			'acquisitionDate' => '2020-06-01',
			'startDate' => '2020-06-01',
			'endedDate' => '2023-12-31',
			'amountSold' => 1000.0,
			'status' => \asset\Asset::SOLD,
			'disposalReason' => \asset\Asset::SALE,
			'splitFrom' => new \asset\Asset(),
			'cRevision' => new \Collection(),
			'cAmortization' => new \Collection(),
		]);

	}

	/** La ligne du registre de l'exercice de cession, réduite à ce que la cession en lit. */
	private function getAmortization(\asset\Asset $eAsset, float $economic): array {

		return [
			'asset' => $eAsset,
			'economic' => ['endFinancialYearValue' => $economic],
			'excess' => ['endFinancialYearValue' => 0.0],
			'reintegrated' => 0.0,
			'reintegratedOnDisposal' => 0.0,
		];

	}

}
?>
