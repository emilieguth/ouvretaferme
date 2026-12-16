<?php
namespace asset;

/**
 * Test bout-en-bout de l'API publique asset\Asset (accounting/asset/api/Asset_0_1beta.a.php).
 *
 * Lancement : dev/test package=asset file=AssetApi
 */
class AssetApiTest extends \dev\ApiTest {

	const ACCOUNT_NUMBER = '21540000';

	protected function getTransactionModel(): \ModuleModel {
		return new AssetModel();
	}

	private function getBody(array $values = []): array {

		return $values + [
			'accountNumber' => self::ACCOUNT_NUMBER,
			'accountLabel' => self::ACCOUNT_NUMBER,
			'description' => 'TEST API immobilisation',
			'value' => 1200.0,
			'residualValue' => 0.0,
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'economicAmortization' => 0,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'acquisitionDate' => date('Y-m-d'),
			'acquisitionVat' => TRUE,
			'startDate' => date('Y-m-d'),
			'resumeDate' => NULL,
		];

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'assetList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testCreateReadUpdate(): void {

		$create = $this->callApi('POST', 'asset', body: $this->getBody());

		$this->assertEquals(201, $create['status']);
		$this->assertEquals('TEST API immobilisation', $create['body']['description'] ?? NULL);
		$this->assertEquals(1200.0, $create['body']['value'] ?? NULL);
		$this->assertFalse(array_key_exists('createdAt', $create['body']));
		$this->assertFalse(array_key_exists('createdBy', $create['body']));

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'asset/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($id, $read['body']['id'] ?? NULL);

		$update = $this->callApi('PUT', 'asset/{id}', body: $this->getBody([
			'description' => 'TEST API immobilisation modifiée',
			'value' => 1500.0
		]), get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('TEST API immobilisation modifiée', $update['body']['description'] ?? NULL);
		$this->assertEquals(1500.0, $update['body']['value'] ?? NULL);

	}

	/** La TVA déduite à l'acquisition se construit à la création comme à la modification. */
	public function testAcquisitionVat(): void {

		$create = $this->callApi('POST', 'asset', body: $this->getBody(['acquisitionVat' => FALSE]));

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(FALSE, $create['body']['acquisitionVat'] ?? NULL);

		$id = $create['body']['id'];

		$update = $this->callApi('PUT', 'asset/{id}', body: $this->getBody(['acquisitionVat' => TRUE]), get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(TRUE, $update['body']['acquisitionVat'] ?? NULL);

		$standalone = $this->callApi('PUT', 'asset/{id}', body: [
			'properties' => ['acquisitionVat'],
			'acquisitionVat' => NULL
		], get: ['id' => $id]);

		$this->assertEquals(200, $standalone['status']);
		$this->assertTrue(array_key_exists('acquisitionVat', $standalone['body']));
		$this->assertEquals(NULL, $standalone['body']['acquisitionVat']);

	}

	/** Le taux de TVA de la vente se lit, NULL tant que la fiche n'est pas vendue. */
	public function testReadExportsSaleVatRate(): void {

		$create = $this->callApi('POST', 'asset', body: $this->getBody());

		$this->assertEquals(201, $create['status']);
		$this->assertTrue(array_key_exists('vatRate', $create['body']), 'le taux est exporté');
		$this->assertEquals(NULL, $create['body']['vatRate'], 'NULL sur une fiche non vendue');

		$id = $create['body']['id'];

		// Sans build() ni le Lib : seul l'export est éprouvé ici, la saisie du taux l'est par SaleWrite.
		Asset::model()->update(new Asset(['id' => $id]), ['vatRate' => 5.5]);

		$read = $this->callApi('GET', 'asset/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals(5.5, $read['body']['vatRate'] ?? NULL, 'le taux posé se relit');

	}

	/** La suppression n'est pas exposée : elle détruirait les écritures comptables de l'immobilisation. */
	/**
	 * Une fiche datée dans un exercice clos se crée avec sa reprise, comme à l'écran : elle reprend un bien acquis
	 * avant l'ouverture de la comptabilité. Elle n'écrit pourtant rien dans cet exercice, ni écriture ni dotation, ses
	 * comptes annuels étant arrêtés (glaçon G1, gestion#C1). Sans la reprise, la création est refusée
	 * (`Asset::startDate.closed`).
	 */
	public function testCreateInClosedFinancialYearWritesNothingThere(): void {

		$eFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereStatus(\financialYear\FinancialYear::CLOSE)
			->sort(['startDate' => SORT_DESC])
			->get();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice clos') === FALSE) {
			return;
		}

		$count = fn() => [
			\journal\Operation::model()->whereFinancialYear($eFinancialYear)->count(),
			Depreciation::model()->whereFinancialYear($eFinancialYear)->count(),
		];

		$before = $count();

		$body = [
			'description' => 'TEST API immobilisation d\'un exercice clos',
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'acquisitionDate' => $eFinancialYear['startDate'],
			'startDate' => $eFinancialYear['startDate'],
		];

		$refused = $this->callApi('POST', 'asset', body: $this->getBody($body));

		$this->assertEquals([400, 'Asset::startDate.closed'], [$refused['status'], $refused['body'][0]['code'] ?? NULL], 'sans reprise, la fiche est refusée');

		$create = $this->callApi('POST', 'asset', body: $this->getBody($body + [
			'resumeDate' => date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 DAY')),
		]));

		$this->assertEquals(201, $create['status'], 'avec la reprise au lendemain de l\'exercice clos, la fiche se crée : '.json_encode($create['body']));
		$this->assertEquals($before, $count(), 'ni écriture ni dotation dans l\'exercice clos');

	}

	public function testDeleteIsNotExposed(): void {

		$response = $this->callApi('DELETE', 'asset/{id}', get: ['id' => 999999999]);

		$this->assertEquals(405, $response['status']);
		$this->assertEquals('method_not_allowed', $response['body'][0]['code'] ?? NULL);

	}

	/** Mise à jour partielle : le corps ne porte que les propriétés listées. */
	public function testUpdateStandalone(): void {

		$create = $this->callApi('POST', 'asset', body: $this->getBody());

		$this->assertEquals(201, $create['status']);

		$id = $create['body']['id'];

		$update = $this->callApi('PUT', 'asset/{id}', body: [
			'properties' => ['description'],
			'description' => 'TEST API description seule'
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('TEST API description seule', $update['body']['description'] ?? NULL);
		$this->assertEquals(1200.0, $update['body']['value'] ?? NULL);

	}

	/** Un terrain dont la dépréciation est écrite au journal refuse sa modification, comme une fiche dotée (lot L21). */
	public function testUpdateRefusedOnBookedDepreciation(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$create = $this->callApi('POST', 'asset', body: $this->getBody([
			'accountNumber' => '21100000',
			'accountLabel' => '21100000',
			'description' => 'TEST API terrain déprécié',
			'acquisitionDate' => $eFinancialYear['startDate'],
			'startDate' => $eFinancialYear['startDate'],
		]));

		$this->assertEquals(201, $create['status']);

		$id = $create['body']['id'];

		\user\ConnectionLib::setOnline(AssetFixtureTest::getUserByStructure($this->eStructure));

		// Sans build() : le formulaire borne le montant par la valeur à la clôture, que le décor ne pose pas.
		DepreciationLib::create(new Depreciation([
			'asset' => AssetLib::getById($id),
			'financialYear' => $eFinancialYear,
			'amount' => 300.0,
			'way' => Depreciation::DOTATION,
			'type' => Depreciation::NORMAL,
			'reason' => 'Décor',
		]));

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		DepreciationLib::write($eFinancialYear, AssetLib::getById($id), $eJournalCode, simulate: FALSE);

		$update = $this->callApi('PUT', 'asset/{id}', body: $this->getBody([
			'accountNumber' => '21100000',
			'accountLabel' => '21100000',
			'value' => 5000.0,
		]), get: ['id' => $id]);

		$this->assertEquals(412, $update['status']);
		$this->assertEquals('accept_update_all', $update['body'][0]['code'] ?? NULL);
		$this->assertEquals(1200.0, AssetLib::getById($id)['value'], 'la valeur reste celle de la dépréciation écrite');

	}

	/**
	 * Une fiche qui déclare des amortissements déduits avant le réputé ne se modifie pas par l'API, qui ne porte pas
	 * ces champs et ne rejugerait pas leurs bornes (`Asset::fiscalAmortizationBefore`).
	 */
	public function testUpdateRefusedOnFiscalAmortizationBefore(): void {

		$create = $this->callApi('POST', 'asset', body: $this->getBody());
		$id = $create['body']['id'];

		// Hors Lib et hors build() : le cumul ne se pose qu'à l'écran, pour une mise en service antérieure au premier
		// exercice réputé, que le décor de l'API ne porte pas. Seule compte ici la présence du cumul sur la fiche.
		Asset::model()->update(new Asset(['id' => $id]), ['fiscalAmortizationBefore' => 300.0, 'reputedFrom' => '2016-01-01']);

		$update = $this->callApi('PUT', 'asset/{id}', body: $this->getBody(['value' => 100.0]), get: ['id' => $id]);

		$this->assertEquals(412, $update['status']);
		$this->assertEquals('fiscal_amortization_before', $update['body'][0]['code'] ?? NULL);
		$this->assertEquals(1200.0, AssetLib::getById($id)['value'], 'la valeur reste sous le cumul déclaré');

	}

	/** Un compte hors classe immobilisation est refusé par la construction. */
	public function testCreateRejectsNonAssetAccount(): void {

		$response = $this->callApi('POST', 'asset', body: $this->getBody([
			'accountNumber' => '60610000',
			'accountLabel' => '60610000'
		]));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

	/** Le plan d'amortissement accompagne la fiche, jamais la liste. */
	public function testReadEmbedsAmortizations(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eAsset = $this->createAsset('215', 12000.0);

		// La dotation s'écrit à la clôture (`AmortizationLib`), qu'un test d'API ne joue pas : la
		// ligne se pose ici par le même chemin que le Lib, comme la fiche au-dessus.
		$eAmortization = new Amortization([
			'asset' => $eAsset,
			'amount' => 2400.0,
			'type' => Amortization::ECONOMIC,
			'date' => $eFinancialYear['endDate'],
			'financialYear' => $eFinancialYear,
		]);

		Amortization::model()->insert($eAmortization);

		$read = $this->callApi('GET', 'asset/{id}', get: ['id' => $eAsset['id']]);

		$this->assertEquals(200, $read['status']);
		$this->assertTrue(is_array($read['body']['amortizations'] ?? NULL));
		$this->assertTrue(is_array($read['body']['depreciations'] ?? NULL));

		$this->assertEquals(1, count($read['body']['amortizations']), 'la seule dotation posée, et rien du parc');

		$amortization = $read['body']['amortizations'][0];

		$this->assertTrue(array_key_exists('amount', $amortization));
		$this->assertTrue(array_key_exists('type', $amortization));
		$this->assertTrue(array_key_exists('financialYear', $amortization));
		// Le rattachement est porté par la fiche qui les contient
		$this->assertFalse(array_key_exists('asset', $amortization));

		$list = $this->callApi('GET', 'assetList', get: ['limit' => 20]);

		$this->assertEquals([$eAsset['id']], array_column($list['body']['list'], 'id'), 'la fiche posée, seule de la structure');

		foreach($list['body']['list'] as $asset) {
			$this->assertFalse(array_key_exists('amortizations', $asset));
			$this->assertFalse(array_key_exists('depreciations', $asset));
		}

	}

	/** Une fiche, subvention ou bien selon la classe de son compte. */
	private function createAsset(string $accountClass, float $value): Asset {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$e = new Asset([
			'accountNumber' => $accountClass,
			'accountLabel' => \account\AccountLabelLib::pad($accountClass),
			'value' => $value,
			'residualValue' => 0.0,
			'description' => 'TEST API affectation',
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => AssetLib::isGrant(\account\AccountLabelLib::pad($accountClass)),
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $eFinancialYear['startDate'],
			'startDate' => $eFinancialYear['startDate'],
			'status' => Asset::ONGOING,
			'createdBy' => AssetFixtureTest::getUserByStructure($this->eStructure),
		]);

		Asset::model()->insert($e); // Sans build() : il contrôlerait les durées, les modes et le compte, ici fixés à des valeurs valides, le cas ne lisant que l'API.

		return AssetLib::getById($e['id']);

	}

	/**
	 * Une affectation se lit des deux côtés : allocations sur la subvention, grants sur le bien
	 * financé. Les deux collections partent de la même table par deux colonnes qui pointent toutes
	 * deux vers asset\Asset, d'où ce test : une seule délégation qui l'emporterait sur l'autre
	 * rendrait l'un des deux sens vide sans la moindre erreur.
	 */
	public function testReadEmbedsAllocationsBothWays(): void {

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 8000.0);

		$eAllocation = new Allocation([
			'grant' => $eGrant,
			'asset' => $eAsset,
			'amount' => 4000.0,
			'createdBy' => $eGrant['createdBy'],
		]);

		AllocationLib::create($eAllocation);

		$grant = $this->callApi('GET', 'asset/{id}', get: ['id' => $eGrant['id']]);

		$this->assertEquals(200, $grant['status']);
		$this->assertEquals(1, count($grant['body']['allocations'] ?? []), 'la subvention voit ce qu\'elle finance');
		$this->assertEquals([], $grant['body']['grants'] ?? NULL, 'une subvention n\'est financée par personne');
		$this->assertEquals(4000.0, $grant['body']['allocations'][0]['amount'] ?? NULL);
		$this->assertEquals($eAsset['id'], $grant['body']['allocations'][0]['asset'] ?? NULL);
		$this->assertEquals(0.0, $grant['body']['allocations'][0]['amountRecovered'] ?? NULL);

		$asset = $this->callApi('GET', 'asset/{id}', get: ['id' => $eAsset['id']]);

		$this->assertEquals(200, $asset['status']);
		$this->assertEquals(1, count($asset['body']['grants'] ?? []), 'le bien voit ce qui le finance');
		$this->assertEquals([], $asset['body']['allocations'] ?? NULL, 'un bien ne finance rien');
		$this->assertEquals($eGrant['id'], $asset['body']['grants'][0]['grant'] ?? NULL);

		$this->assertTrue(is_array($asset['body']['revisions'] ?? NULL), 'les révisions accompagnent la fiche');

		$list = $this->callApi('GET', 'assetList', get: ['limit' => 20]);

		$listIds = array_column($list['body']['list'], 'id');
		sort($listIds);

		$this->assertEquals([$eGrant['id'], $eAsset['id']], $listIds, 'les deux fiches posées, seules de la structure');

		foreach($list['body']['list'] as $item) {
			$this->assertFalse(array_key_exists('allocations', $item));
			$this->assertFalse(array_key_exists('grants', $item));
			$this->assertFalse(array_key_exists('revisions', $item));
		}

	}

	/** Une dotation n'est pas une ressource : elle n'a pas de route à elle. */
	public function testAmortizationRoutesAreNotExposed(): void {

		$list = $this->callApi('GET', 'assetAmortizationList', get: []);
		$read = $this->callApi('GET', 'assetDepreciation/{id}', get: ['id' => 1]);

		$this->assertEquals('unknown_route', $list['body'][0]['code'] ?? NULL);
		$this->assertEquals('unknown_route', $read['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'asset/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
