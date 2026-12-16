<?php
namespace plant;

/**
 * Test bout-en-bout de l'API publique plant\Plant (production/plant/api/Plant_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * L'espèce lue est celle du décor (`PlantFixtureTest`), posée dans la transaction de la
 * méthode : le cas de la vignette cherchait avant cela une espèce de la structure qui en portait
 * une, et passait sans rien vérifier quand il n'en trouvait pas.
 *
 * Lancement : dev/test package=plant file=PlantApi
 */
class PlantApiTest extends PlantFixtureTest {

	public function testList(): void {

		$ePlant = $this->getPlant();

		$response = $this->callApi('GET', 'plantList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

		$filtered = $this->callApi('GET', 'plantList', get: ['ids' => [$ePlant['id']]]);

		$this->assertEquals(200, $filtered['status']);
		$this->assertEquals(1, $filtered['body']['count']);
		$this->assertEquals([$ePlant['id']], array_column($filtered['body']['list'], 'id'), 'l\'espèce du décor est dans la liste');

	}

	public function testCreateReadUpdateDelete(): void {

		$create = $this->callApi('POST', 'plant', body: [
			'name' => 'Test API Plant',
			'color' => '#123456',
			'family' => NULL,
			'cycle' => 'annual',
			'plantsSafetyMargin' => 10,
			'seedsSafetyMargin' => 5
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals('Test API Plant', $create['body']['name'] ?? NULL);
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'plant/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals('Test API Plant', $read['body']['name'] ?? NULL);

		// PlantLib::getPropertiesUpdate() n'autorise 'cycle'/'family' que si Plant::isOwner() est vrai
		// (utilisateur avec droits "manage" sur la structure) ; l'utilisateur système de l'API
		// (\user\UserSetting::$apiUserId) ne les a pas forcément : ces deux champs ne passent donc
		// qu'avec la valeur relue, et une autre est refusée (testPropertyNotWritten()).
		$update = $this->callApi('PUT', 'plant/{id}', body: [
			'name' => 'Test API Plant 2',
			'color' => '#654321',
			'family' => NULL,
			'cycle' => 'annual',
			'plantsSafetyMargin' => 20,
			'seedsSafetyMargin' => 15
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('Test API Plant 2', $update['body']['name'] ?? NULL);
		$this->assertEquals(20, $update['body']['plantsSafetyMargin'] ?? NULL);

		$delete = $this->callApi('DELETE', 'plant/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'plant/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);
		$this->assertEquals('not_found', $readAfterDelete['body'][0]['code'] ?? NULL);

	}

	/**
	 * Une clé connue que la route n'écrit pas se refuse, sauf quand elle reprend la valeur que l'élément
	 * rend déjà : un client renvoie l'élément tel qu'il l'a lu. Une création n'a rien à relire. Avant le
	 * 05/12, `reference` d'un POST plant était acceptée puis ignorée.
	 */
	public function testPropertyNotWritten(): void {

		$body = [
			'name' => 'Test API Plant',
			'color' => '#123456',
			'family' => NULL,
			'cycle' => 'annual',
			'plantsSafetyMargin' => 10,
			'seedsSafetyMargin' => 5
		];

		$refused = $this->callApi('POST', 'plant', body: $body + ['reference' => NULL]);

		$this->assertEquals(400, $refused['status'], 'une création refuse une clé qu\'elle n\'écrit pas');
		$this->assertEquals('property_not_written', $refused['body'][0]['code'] ?? NULL);
		$this->assertTrue(str_contains($refused['body'][0]['message'] ?? '', 'reference'), 'le refus nomme la clé');

		// Le corps du signalement du 05/12, tel que l'intégrateur l'a envoyé
		$reported = $this->callApi('POST', 'plant', body: [
			'name' => 'Essai référence',
			'color' => '#4a7a2c',
			'family' => NULL,
			'cycle' => 'annual',
			'plantsSafetyMargin' => NULL,
			'seedsSafetyMargin' => NULL,
			'reference' => 116
		]);

		$this->assertEquals(400, $reported['status'], 'la référence envoyée à la création est refusée');
		$this->assertEquals('property_not_written', $reported['body'][0]['code'] ?? NULL);
		$this->assertEquals(0, Plant::model()->whereName('Essai référence')->count(), 'le refus ne crée rien');

		// `organ` est une colonne que la lecture ne rend pas : elle n'est pas en lecture seule, la création l'ignore
		$ignored = $this->callApi('POST', 'plant', body: ['name' => 'Test API Plant organ', 'organ' => NULL] + $body);

		$this->assertEquals(201, $ignored['status'], 'une clé connue hors de la lecture reste ignorée');

		$create = $this->callApi('POST', 'plant', body: $body);

		$this->assertEquals(201, $create['status']);

		$id = $create['body']['id'];
		$read = $this->callApi('GET', 'plant/{id}', get: ['id' => $id])['body'];

		$same = $this->callApi('PUT', 'plant/{id}', body: $read, get: ['id' => $id]);

		$this->assertEquals(200, $same['status'], 'l\'élément renvoyé tel qu\'il est lu est accepté');

		$other = $this->callApi('PUT', 'plant/{id}', body: ['status' => Plant::INACTIVE] + $read, get: ['id' => $id]);

		$this->assertEquals(400, $other['status'], 'une autre valeur d\'une clé que la route n\'écrit pas est refusée');
		$this->assertEquals('property_not_written', $other['body'][0]['code'] ?? NULL);
		$this->assertTrue(str_contains($other['body'][0]['message'] ?? '', 'status'), 'le refus nomme la clé');
		$this->assertEquals(Plant::ACTIVE, Plant::model()->select('status')->whereId($id)->get()['status'], 'le refus n\'écrit rien');

		// En modification partielle, une propriété de la liste que `properties` ne nomme pas n'est pas écrite
		$partial = $this->callApi('PUT', 'plant/{id}', body: ['properties' => ['name'], 'name' => 'Test API Plant 2', 'color' => $read['color']], get: ['id' => $id]);

		$this->assertEquals(200, $partial['status'], 'une propriété hors de `properties` renvoyée à l\'identique est acceptée');
		$this->assertEquals('Test API Plant 2', $partial['body']['name'] ?? NULL);

		$partialOther = $this->callApi('PUT', 'plant/{id}', body: ['properties' => ['name'], 'name' => 'Test API Plant 3', 'color' => '#654321'], get: ['id' => $id]);

		$this->assertEquals(400, $partialOther['status'], 'une propriété hors de `properties` avec une autre valeur est refusée');
		$this->assertEquals('property_not_written', $partialOther['body'][0]['code'] ?? NULL);
		$this->assertTrue(str_contains($partialOther['body'][0]['message'] ?? '', 'color'), 'le refus nomme la clé');

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'plant/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testValidationError(): void {

		$response = $this->callApi('POST', 'plant', body: [
			'name' => '',
			'color' => '#123456',
			'family' => NULL,
			'cycle' => 'annual',
			'plantsSafetyMargin' => 10,
			'seedsSafetyMargin' => 5
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

	/**
	 * La correlation 'vignette' doit rendre une URL du bon média, pas un hash brut. La vignette est
	 * posée par la route qui la dépose, puis retirée : le fichier écrit sur le disque ne suit pas la
	 * transaction.
	 */
	public function testVignetteUrl(): void {

		$ePlant = $this->getPlant();

		$put = $this->callApi('PUT', 'plant/{id}/vignette', get: ['id' => $ePlant['id']], body: ['content' => $this->getImage()]);

		$this->assertEquals(200, $put['status']);

		$response = $this->callApi('GET', 'plant/{id}', get: ['id' => $ePlant['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(str_contains($response['body']['vignette'] ?? '', 'plant-vignette/'));

		$delete = $this->callApi('DELETE', 'plant/{id}/vignette', get: ['id' => $ePlant['id']]);

		$this->assertEquals(200, $delete['status']);

	}

}
?>
