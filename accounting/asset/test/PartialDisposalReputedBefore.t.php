<?php
namespace asset;

/**
 * La cession partielle d'un bien qui déclare les amortissements de ses années d'avant Ouvretaferme
 * (`fiscalAmortizationBefore`, lot L30 de cession-immo) : la part conservée garde sa part du cumul
 * déclaré et la même date (AssetLib::disposePartially()), et les deux sorties rendent ensemble ce que le
 * bien entier aurait déclaré, années d'avant le premier exercice comprises.
 *
 * Décor : F1, dont 2024 à 2027 sont au réel, et 2021 à 2023 posés au livre des recettes dans la
 * transaction : la structure arrive dans Ouvretaferme en 2021. Le bien de 10 000 €, mis en service le
 * 01/01/2018 sur dix ans, a été amorti au réel en 2018 et 2019, 2 000 € au total, et passe au micro le
 * 01/01/2020. Son réputé vaut 1 000 € par an de 2020 à 2023.
 *
 * Lancement : dev/test package=asset file=PartialDisposalReputedBefore
 */
class PartialDisposalReputedBeforeTest extends AssetFixtureTest {

	const YEARS = ['2021', '2022', '2023'];

	public function setUp(): void {

		parent::setUp();

		// Les écritures portent leur auteur, l'utilisateur connecté, que la ligne de commande n'a pas.
		\user\ConnectionLib::setOnline($this->getUser());

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();

		foreach(self::YEARS as $year) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'status' => \financialYear\FinancialYear::CLOSE,
				'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
				'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS,
				'accountingType' => \financialYear\FinancialYear::CASH,
				'createdBy' => $this->getUser(),
			] + $eFinancialYearLast->extracts(['plan', 'legalCategory']));

			// Hors Lib et hors build() : FinancialYearLib::create() dupliquerait le plan comptable et écrirait au journal de sécurité, dont le réputé ne lit rien. build() refuserait un exercice clos à sa création et un exercice antérieur au premier de la structure : les exercices posés ici sont l'historique au livre qu'une structure apporte à son arrivée.
			\financialYear\FinancialYear::model()->insert($eFinancialYear);

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		// La page connecte l'exercice qu'elle affiche, que la fiche lit pour son résumé
		\structure\Structure::getConnected()['eFinancialYear'] = \financialYear\FinancialYearLib::getOpenFinancialYearByDate('2026-06-30');

	}

	/** Les exercices sont mémoïsés par structure, au-delà de la transaction qui les défait. */
	public function tearDown(): void {

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		parent::tearDown();

	}

	/**
	 * 30 % vendus le 30/06/2026, puis le reste le 30/09/2026 : 600 € et 1 400 € du cumul déclaré, 1 200 € et
	 * 2 800 € de réputé, soit les 2 000 € et les 4 000 € du bien entier. Sans sa part du cumul, la part conservée
	 * se lirait comme une fiche reprise, et ses années 2018 à 2020 ne compteraient nulle part.
	 */
	public function testKeptPartCarriesItsShare(): void {

		if($this->assertEquals('2021-01-01', \financialYear\FinancialYearLib::getFirstFinancialYear()['startDate'], 'le premier exercice de la structure est celui du test') === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input('2026-06-30', 1500.0) + ['disposedValue' => '3000'], sale: FALSE);

		$eAssetKept = Asset::model()
			->select(Asset::getSelection())
			->whereSplitFrom($eAsset['id'])
			->get();

		$this->assertEquals([1400.0, '2020-01-01'], [(float)$eAssetKept['fiscalAmortizationBefore'], $eAssetKept['reputedFrom']], 'la part conservée garde 70 % du cumul déclaré et sa date');
		$this->assertTrue(\taxReturn\FixedAssetLib::isReputedBefore($eAssetKept), 'et se lit comme son bien d\'origine, malgré la reprise qu\'elle porte');
		$this->assertTrue($eAssetKept->acceptFiscalAmortizationBefore(\financialYear\FinancialYearLib::getFirstFinancialYear()), 'son cumul reste modifiable');

		AssetLib::disposeFromInput(AssetLib::getById($eAssetKept['id']), $this->input('2026-09-30', 4000.0), sale: FALSE);

		$disposalSold = $this->getDisposalFiscal($eAsset);
		$disposalKept = $this->getDisposalFiscal($eAssetKept);

		$this->assertEquals([600.0, 1400.0], [$disposalSold['fiscalBefore'], $disposalKept['fiscalBefore']], 'le cumul déclaré, partagé au prorata');
		$this->assertEquals([1200.0, 2800.0], [$disposalSold['reputed'], $disposalKept['reputed']], 'le réputé de 2020 à 2023, partagé de même');
		$this->assertEquals(6000.0, round($disposalSold['fiscalBefore'] + $disposalKept['fiscalBefore'] + $disposalSold['reputed'] + $disposalKept['reputed'], 2), 'les deux sorties rendent le bien entier');
		$this->assertEquals(['2020-01-01', '2020-01-01'], [$disposalSold['reputedFrom'], $disposalKept['reputedFrom']], 'et chacune a sa ligne au cadre E');

	}

	/** Un bien qui ne déclarait rien laisse à sa part conservée un cumul nul à sa mise en service : le réputé courait déjà. */
	public function testKeptPartOfAnUndeclaredAsset(): void {

		if($this->assertEquals('2021-01-01', \financialYear\FinancialYearLib::getFirstFinancialYear()['startDate'], 'le premier exercice de la structure est celui du test') === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(['fiscalAmortizationBefore' => NULL, 'reputedFrom' => NULL]);

		AssetLib::disposeFromInput($eAsset, $this->input('2026-06-30', 1500.0) + ['disposedValue' => '3000'], sale: FALSE);

		$eAssetKept = Asset::model()
			->select(Asset::getSelection())
			->whereSplitFrom($eAsset['id'])
			->get();

		$this->assertEquals([0.0, '2018-01-01'], [(float)$eAssetKept['fiscalAmortizationBefore'], $eAssetKept['reputedFrom']]);

		AssetLib::disposeFromInput(AssetLib::getById($eAssetKept['id']), $this->input('2026-09-30', 4000.0), sale: FALSE);

		$disposalSold = $this->getDisposalFiscal($eAsset);
		$disposalKept = $this->getDisposalFiscal($eAssetKept);

		$this->assertEquals([1800.0, 4200.0], [$disposalSold['reputed'], $disposalKept['reputed']], 'le réputé de 2018 à 2023, partagé au prorata');
		$this->assertEquals([NULL, NULL], [$disposalSold['reputedFrom'], $disposalKept['reputedFrom']], 'sans ligne au cadre E pour un cumul qui ne couvre aucune année');

	}

	private function createAsset(array $values = []): Asset {

		$eAsset = new Asset($values + [
			'accountNumber' => '215', 'accountLabel' => '21540000',
			'description' => 'Machine amortie au réel avant le micro',
			'value' => 10000.0, 'residualValue' => 0.0,
			'acquisitionDate' => '2018-01-01', 'startDate' => '2018-01-01', 'acquisitionVat' => TRUE,
			'economicMode' => Asset::LINEAR, 'economicDuration' => 120,
			'fiscalMode' => Asset::LINEAR, 'fiscalDuration' => 120,
			'isExcess' => FALSE, 'isGrant' => FALSE,
			'excessAmortization' => 0.0, 'excessRecovery' => 0.0,
			'resumeDate' => NULL,
			'economicAmortization' => 0.0,
			'fiscalAmortizationBefore' => 2000.0,
			'reputedFrom' => '2020-01-01',
			'status' => Asset::ONGOING,
			'createdBy' => $this->getUser(),
		]);

		// Hors Lib et hors build() : AssetLib::create() calculerait les dotations des exercices de F1 au réel, que la cession reprend sans que le réputé en lise rien. Le cumul déclaré et sa date sont ceux que build() accepte pour ce bien (FixedAssetReputedBeforeOtf).
		Asset::model()->insert($eAsset);

		return AssetLib::getById($eAsset['id']);

	}

	private function input(string $endedDate, float $amountSold): array {

		return [
			'disposalReason' => Asset::SALE,
			'endedDate' => $endedDate,
			'amountSold' => (string)$amountSold,
			'vatRate' => '',
		];

	}

	/** La ventilation fiscale de la sortie, que la fiche et le cadre E lisent pareil (`AssetLib::getFiscalDisposal()`). */
	private function getDisposalFiscal(Asset $eAsset): array {

		$eAssetDisposed = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetDisposed, AssetLib::getDisposalFinancialYear($eAssetDisposed));

		return $eAssetDisposed['disposalFiscal'];

	}

}
?>
