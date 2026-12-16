<?php
namespace taxReturn;

/**
 * Ce que le 2147 lit au registre des immobilisations au-delà des soldes : les mises en service d'immobilisations en
 * cours de l'exercice (AssetLib::getPutInService()), virements de poste à poste du cadre B.
 *
 * Décor : l'exercice 2026 de F5 (`FixtureLib`), où chaque cas pose ses fiches dans la transaction d'AccountingTest.
 * La mise en service additionne toutes celles de l'exercice, et se juge donc par différence.
 *
 * Lancement : dev/test package=taxReturn file=Form2143Movement
 */
class Form2143MovementTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const IN_PROGRESS = '2313';
	const BUILDING = '2131';

	public function setUp(): void {
		parent::setUp();
		$_POST = [];
	}

	public function tearDown(): void {
		$_POST = [];
		parent::tearDown();
	}

	/** Une mise en service compte sous le compte de l'immobilisation en cours, à la valeur de la fiche née, une fois. */
	public function testPutInService(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$inProgressLabel = \account\AccountLabelLib::pad(self::IN_PROGRESS);

		$before = \asset\AssetLib::getPutInService($eFinancialYear)[$inProgressLabel] ?? 0.0;
		$beforeNext = \asset\AssetLib::getPutInService($this->financialYearByYear('2027'))[$inProgressLabel] ?? 0.0;

		$eAssetInProgress = $this->createInProgress(8000.0);

		$this->assertEquals($before, \asset\AssetLib::getPutInService($eFinancialYear)[$inProgressLabel] ?? 0.0, 'une immobilisation en cours qui attend ne compte pas');

		$eAsset = $this->getBuilding(8000.0, '2026-06-01');
		$eAsset['eAssetInProgress'] = $eAssetInProgress;
		\asset\AssetLib::create($eAsset);

		$this->assertEquals(round($before + 8000.0, 2), \asset\AssetLib::getPutInService($eFinancialYear)[$inProgressLabel], 'sa mise en service compte sous le 2313, à la valeur de la fiche née');

		$this->assertEquals($beforeNext, \asset\AssetLib::getPutInService($this->financialYearByYear('2027'))[$inProgressLabel] ?? 0.0, 'et seulement dans l\'exercice de la date d\'achat de la fiche née');

	}

	/**
	 * Une immobilisation en cours qui attend sa mise en service. Elle s'écrit sans build() : la fiche n'a ni pièce
	 * d'achat ni amortissement à valider, seul son statut WAITING compte, et le formulaire ne crée une immobilisation en
	 * cours que depuis l'écriture qui la paie, que ce cas n'a pas besoin de poser.
	 */
	private function createInProgress(float $value): \asset\Asset {

		$eAsset = new \asset\Asset([
			'accountNumber' => self::IN_PROGRESS,
			'accountLabel' => \account\AccountLabelLib::pad(self::IN_PROGRESS),
			'value' => $value,
			'residualValue' => 0.0,
			'description' => 'Hangar en construction',
			'economicMode' => \asset\Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'isGrant' => FALSE,
			'acquisitionVat' => FALSE,
			'status' => \asset\Asset::WAITING,
			'createdBy' => \asset\AssetFixtureTest::getUserByStructure($this->eStructure),
		]);

		\asset\Asset::model()->insert($eAsset);

		return $eAsset;

	}

	private function getBuilding(float $value, string $date): \asset\Asset {

		return new \asset\Asset([
			'accountNumber' => self::BUILDING,
			'accountLabel' => \account\AccountLabelLib::pad(self::BUILDING),
			'value' => $value,
			'residualValue' => 0.0,
			'description' => 'Hangar',
			'economicMode' => \asset\Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'isGrant' => FALSE,
			'resumeDate' => NULL,
			'acquisitionDate' => $date,
			'startDate' => $date,
			'createdBy' => \asset\AssetFixtureTest::getUserByStructure($this->eStructure),
		]);

	}

}
?>
