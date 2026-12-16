<?php
namespace map;

/**
 * Le scope d'usage `production.parcel` : les zones, parcelles et planches, les pluviomètres et leurs
 * relevés, les compteurs d'eau et leurs relevés, et rien d'autre de la production.
 *
 * Ces ressources resserrent leur domaine par `scopeUsage` (`framework/core/Api.php`), et
 * `ApiRoute::validateScope()` les ouvre aussi au scope du domaine dans le même mode, que portent les
 * clés personnelles et les jetons émis avant l'usage. L'englobement ne va que dans ce sens : un scope
 * d'usage n'ouvre aucune route du domaine.
 *
 * La clé de dev porte d'ordinaire tous les scopes personnels : `ApiSetting::$devScopes` la limite le
 * temps d'une méthode, et `tearDown()` la rend. Chaque refus est précédé d'un cas accepté sur la même
 * clé, pour qu'un 403 ne dise pas seulement que tout est refusé.
 *
 * L'inventaire des routes de la production est dans `production/series/test/UsageScopeApi.t.php`.
 *
 * Lancement : dev/test package=map file=ParcelScopeApi
 */
class ParcelScopeApiTest extends \dev\ApiTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	protected function getTransactionModel(): \ModuleModel {
		return new ZoneModel();
	}

	public function tearDown(): void {

		\api\ApiSetting::$devScopes = NULL;

		parent::tearDown();

	}

	/** Les sept listes de l'usage, avec les arguments qu'elles exigent */
	private function getParcelLists(): array {

		$season = \Clock::year();

		return [
			['zoneList', ['season' => $season]],
			['plotList', ['season' => $season]],
			['bedList', ['season' => $season]],
			['gaugeList', []],
			['rainList', []],
			['waterMeterList', []],
			['waterReadingList', []],
		];

	}

	private function createZone(): array {

		return $this->callApi('POST', 'zone', body: [
			'name' => 'zzTest zone du scope',
			'area' => 5000,
			'coordinates' => NULL,
			'seasonFirst' => NULL
		]);

	}

	/**
	 * `production.parcel:read` lit les sept ressources, et reçoit 403 `scope_not_allowed` sur le reste
	 * de la production comme sur l'écriture de l'usage.
	 */
	public function testParcelReadReadsOnlyParcel(): void {

		\api\ApiSetting::$devScopes = ['production:read', 'production:write'];

		$create = $this->createZone();
		$this->assertEquals(201, $create['status'], 'production:write crée une zone : '.json_encode($create['body']));
		$zoneId = $create['body']['id'];

		\api\ApiSetting::$devScopes = ['production.parcel:read'];

		foreach($this->getParcelLists() as [$route, $get]) {
			$response = $this->callApi('GET', $route, get: $get);
			$this->assertEquals(200, $response['status'], 'production.parcel:read, '.$route.' : '.json_encode($response['body']));
		}

		$read = $this->callApi('GET', 'zone/{id}', get: ['id' => $zoneId]);
		$this->assertEquals(200, $read['status'], 'production.parcel:read relit la zone : '.json_encode($read['body']));
		$this->assertEquals('zzTest zone du scope', $read['body']['name'] ?? NULL, 'la zone relue est celle créée');

		foreach([
			['GET', 'seriesList', [], []],
			['GET', 'plantList', [], []],
			['GET', 'equipmentList', [], []],
			['GET', 'taskList', [], []],
			['GET', 'toolList', [], []],
			['POST', 'zone', [], ['name' => 'zzTest zone refusée', 'area' => 5000, 'coordinates' => NULL, 'seasonFirst' => NULL]],
		] as [$method, $route, $get, $body]) {

			$response = $this->callApi($method, $route, body: $body, get: $get);

			$this->assertEquals(403, $response['status'], 'production.parcel:read : '.$method.' '.$route);
			$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, 'production.parcel:read : '.$method.' '.$route.' ('.json_encode($response['body']).')');

		}

		$this->assertEquals(0, Zone::model()->whereStructure($this->eStructure)->whereName('zzTest zone refusée')->count(), 'aucune zone écrite par le refus');

	}

	/**
	 * `production.parcel:write` écrit l'usage et rien d'autre de la production : un scope d'usage n'ouvre
	 * jamais la route d'un autre usage, en lecture comme en écriture. Le refus cite le scope de la route.
	 */
	public function testParcelWriteWritesOnlyParcel(): void {

		\api\ApiSetting::$devScopes = ['production.parcel:read', 'production.parcel:write'];

		$create = $this->createZone();
		$this->assertEquals(201, $create['status'], 'production.parcel:write crée une zone : '.json_encode($create['body']));

		foreach([
			['GET', 'seriesList', [], [], 'production.crops:read'],
			['POST', 'plant', [], ['name' => 'zzTest espèce refusée'], 'production.library:write'],
		] as [$method, $route, $get, $body, $scope]) {

			$response = $this->callApi($method, $route, body: $body, get: $get);

			$this->assertEquals(403, $response['status'], 'production.parcel:* : '.$method.' '.$route);
			$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, 'production.parcel:* : '.$method.' '.$route.' ('.json_encode($response['body']).')');
			$this->assertEquals("Cette route demande l'accès ".$scope, $response['body'][0]['message'] ?? NULL, 'le refus cite le scope de la route');

		}

		$this->assertEquals(0, \plant\Plant::model()->whereStructure($this->eStructure)->whereName('zzTest espèce refusée')->count(), 'aucune espèce écrite par le refus');

	}

	/**
	 * Le scope du domaine rend sur les sept listes les mêmes corps que le scope d'usage : une clé
	 * personnelle et un jeton émis avant l'usage n'y perdent rien.
	 */
	public function testDomainScopeStillReadsParcel(): void {

		\api\ApiSetting::$devScopes = ['production:read', 'production:write'];

		$create = $this->createZone();
		$this->assertEquals(201, $create['status'], 'production:write crée une zone : '.json_encode($create['body']));

		foreach($this->getParcelLists() as [$route, $get]) {

			\api\ApiSetting::$devScopes = ['production:read'];
			$domain = $this->callApi('GET', $route, get: $get);

			\api\ApiSetting::$devScopes = ['production.parcel:read'];
			$usage = $this->callApi('GET', $route, get: $get);

			$this->assertEquals(200, $domain['status'], 'production:read, '.$route.' : '.json_encode($domain['body']));
			$this->assertEquals($usage['body'], $domain['body'], 'production:read et production.parcel:read rendent le même corps sur '.$route);

		}

		\api\ApiSetting::$devScopes = ['production:write'];

		$response = $this->callApi('GET', 'zoneList', get: ['season' => \Clock::year()]);
		$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, 'production:write seul ne lit pas : '.json_encode($response['body']));

		\api\ApiSetting::$devScopes = ['production:read'];

		$this->assertEquals(1, $this->callApi('GET', 'zoneList', get: ['season' => \Clock::year(), 'ids' => [$create['body']['id']]])['body']['count'] ?? NULL, 'la zone créée est dans la liste comparée');

	}

}
?>
