<?php
namespace plant;

/**
 * Le référentiel partagé se lit par sa liste, et ne se lit ni ne s'écrit par `plant/{id}`, qui ne connaît
 * que la table des espèces des structures.
 *
 * L'espèce commune est celle du décor (`PlantFixtureTest`), posée dans `reference\Plant`, dans la
 * transaction de la méthode.
 *
 * Lancement : dev/test package=plant file=PlantApiGlobal
 */
class PlantApiGlobalTest extends PlantFixtureTest {

	public function testListGlobal(): void {

		$ePlant = $this->getPlantGlobal();

		$response = $this->callApi('GET', 'plantListGlobal', get: ['start' => 1, 'limit' => 20, 'ids' => [$ePlant['id']]]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$ePlant['id']], array_column($response['body']['list'], 'id'), 'l\'espèce commune du décor est dans la liste');

	}

	/** Une espèce de la structure ne sort pas par la liste du référentiel. */
	public function testListGlobalExcludesStructurePlant(): void {

		$response = $this->callApi('GET', 'plantListGlobal', get: ['ids' => [$this->getPlant()['id']]]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(0, $response['body']['count']);

	}

	/** Une espèce du référentiel ne sort pas par la liste de la structure, même nommée. */
	public function testListExcludesModel(): void {

		$response = $this->callApi('GET', 'plantList', get: ['ids' => [$this->getPlantGlobal()['id']]]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(0, $response['body']['count']);

	}

	public function testReadGlobalIsNotFound(): void {

		$response = $this->callApi('GET', 'plant/{id}', get: ['id' => $this->getPlantGlobal()['id']]);

		$this->assertEquals(404, $response['status']);

	}

	public function testUpdateGlobalIsNotFound(): void {

		$ePlant = $this->getPlantGlobal();

		$response = $this->callApi('PUT', 'plant/{id}', body: [
			'name' => 'Culture piratée',
			'color' => '#ff0000',
			'plantsSafetyMargin' => 99,
			'seedsSafetyMargin' => 99
		], get: ['id' => $ePlant['id']]);

		$this->assertEquals(404, $response['status']);

		$this->assertEquals($ePlant['name'], \reference\Plant::model()->whereId($ePlant['id'])->getValue('name'));

	}

	public function testDeleteGlobalIsNotFound(): void {

		$ePlant = $this->getPlantGlobal();

		$response = $this->callApi('DELETE', 'plant/{id}', get: ['id' => $ePlant['id']]);

		$this->assertEquals(404, $response['status']);
		$this->assertTrue(\reference\Plant::model()->whereId($ePlant['id'])->exists());

	}

}
?>
