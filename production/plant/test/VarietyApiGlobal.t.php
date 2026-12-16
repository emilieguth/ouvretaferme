<?php
namespace plant;

/**
 * Pendant de PlantApiGlobal pour les variétés : le référentiel partagé se lit par sa liste, et ne
 * se lit ni ne s'écrit par `plantVariety/{id}`, qui ne connaît que la table des variétés.
 *
 * La variété commune est celle du décor (`PlantFixtureTest`), posée dans `reference\PlantVariety`, dans la
 * transaction de la méthode : le cas prenait avant cela la première du référentiel par
 * identifiant. Les deux variétés que le produit désigne par une constante restent lues, et se
 * déclarent.
 *
 * Lancement : dev/test package=plant file=VarietyApiGlobal
 */
class VarietyApiGlobalTest extends PlantFixtureTest {

	public function testListGlobal(): void {

		$eVariety = $this->getVarietyGlobal();

		$response = $this->callApi('GET', 'plantVarietyListGlobal', get: ['start' => 1, 'limit' => 20, 'ids' => [$eVariety['id']]]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eVariety['id']], array_column($response['body']['list'], 'id'), 'la variété commune du décor est dans la liste du référentiel');

		foreach($response['body']['list'] as $variety) {

			// `reference\PlantVariety` ne porte ni fournisseurs ni reference.
			$this->assertFalse(array_key_exists('reference', $variety));
			$this->assertFalse(array_key_exists('supplierSeed', $variety));
			$this->assertTrue(array_key_exists('tags', $variety));

		}

	}

	/** Une variété de la structure ne sort pas par la liste du référentiel. */
	public function testListGlobalExcludesStructureVariety(): void {

		$eVariety = $this->getVariety();

		$response = $this->callApi('GET', 'plantVarietyListGlobal', get: ['ids' => [$eVariety['id']]]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(0, $response['body']['count']);

	}

	/**
	 * VARIETY_MIX et VARIETY_UNKNOWN sont écartées de plantVarietyListGlobal, elles ne doivent pas
	 * revenir par la liste des variétés de la structure.
	 */
	public function testListExcludesSpecialVarieties(): void {

		$response = $this->callApi('GET', 'plantVarietyListGlobal', get: ['ids' => [PlantSetting::VARIETY_MIX, PlantSetting::VARIETY_UNKNOWN]]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(0, $response['body']['count']);
		$this->assertEquals([], $response['body']['list']);

	}

	/** Refus décidé le 2026-11-03 : la liste du référentiel couvre le besoin. */
	public function testReadGlobalIsRejected(): void {

		$eVariety = $this->getVarietyGlobal();

		$response = $this->callApi('GET', 'plantVariety/{id}', get: ['id' => $eVariety['id']]);

		$this->assertEquals(404, $response['status']);

	}

	/**
	 * Une tranche cite ces deux variétés : la lecture par id les rend, la liste du référentiel non.
	 */
	public function testReadSpecialVarieties(): void {

		if($this->requireVarietyUnknown() === FALSE) {
			return;
		}

		$response = $this->callApi('GET', 'plantVariety/{id}', get: ['id' => PlantSetting::VARIETY_UNKNOWN]);

		$this->assertEquals(200, $response['status']);

	}

	public function testUpdateGlobalIsRejected(): void {

		$eVariety = $this->getVarietyGlobal();

		$response = $this->callApi('PUT', 'plantVariety/{id}', body: [
			'properties' => ['name'],
			'name' => 'Variété piratée'
		], get: ['id' => $eVariety['id']]);

		$this->assertDiffer(200, $response['status']);

		$eReloaded = \reference\PlantVariety::model()->select(['name'])->whereId($eVariety['id'])->get();

		$this->assertEquals($eVariety['name'], $eReloaded['name']);

	}

	public function testDeleteGlobalIsRejected(): void {

		$eVariety = $this->getVarietyGlobal();

		$response = $this->callApi('DELETE', 'plantVariety/{id}', get: ['id' => $eVariety['id']]);

		$this->assertDiffer(200, $response['status']);
		$this->assertTrue(\reference\PlantVariety::model()->whereId($eVariety['id'])->exists());

	}

}
?>
