<?php
namespace asset;

/**
 * Une immobilisation créée par l'API ne se rattache ni à une écriture ni à une immobilisation en cours.
 *
 * Un corps envoyé en `application/x-www-form-urlencoded` garnit `$_POST` avant que l'API ne le lise
 * comme du JSON : une chaîne du corps qui porte `&assetInProgress=<id>&` reste un JSON valide et pose
 * la variable. Le cas la pose directement, puis vérifie que la création n'a pas mis en service
 * l'immobilisation en cours, ce qui passerait deux écritures d'OD.
 *
 * Lancement : dev/test package=asset file=AssetFormBodyApi
 */
class AssetFormBodyApiTest extends \dev\ApiTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const VALUE = 1200.0;

	protected function getTransactionModel(): \ModuleModel {
		return new AssetModel();
	}

	public function setUp(): void {
		parent::setUp();
		$_POST = [];
	}

	public function tearDown(): void {
		$_POST = [];
		parent::tearDown();
	}

	public function testFormBodyDoesNotPutInService(): void {

		$this->setClock('2026-06-15 12:00:00');

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate(\Clock::date());

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert au 2026-06-15 sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAssetInProgress = AssetFixtureTest::asset($eFinancialYear, [
			'accountNumber' => '2313',
			'accountLabel' => '23130000',
			'value' => self::VALUE,
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'description' => 'TEST API immobilisation en cours',
		]);

		$this->assertEquals(Asset::WAITING, $eAssetInProgress['status'], 'l\'immobilisation en cours attend sa mise en service');

		$operations = \journal\Operation::model()->count();

		$_POST['assetInProgress'] = (string)$eAssetInProgress['id'];

		$create = $this->callApi('POST', 'asset', body: [
			'accountNumber' => '2154',
			'accountLabel' => '21540000',
			'description' => 'TEST API immobilisation',
			'value' => self::VALUE,
			'residualValue' => 0.0,
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'economicAmortization' => 0,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'acquisitionDate' => \Clock::date(),
			'acquisitionVat' => TRUE,
			'startDate' => \Clock::date(),
			'resumeDate' => NULL,
		]);

		$this->assertEquals(201, $create['status'], 'la fiche se crée');

		$eAsset = AssetLib::getById($create['body']['id']);

		$this->assertTrue($eAsset['assetInProgress']->empty(), 'la fiche créée ne naît d\'aucune immobilisation en cours');
		$this->assertEquals(Asset::WAITING, AssetLib::getById($eAssetInProgress['id'])['status'], 'l\'immobilisation en cours attend toujours');
		$this->assertEquals($operations, \journal\Operation::model()->count(), 'aucune écriture de mise en service');

	}

}
?>
