<?php
namespace toolbox;

/**
 * Test bout-en-bout de la ressource toolbox\FertilizationMaterial
 * (production/toolbox/api/FertilizationMaterial_0_1beta.a.php) : les matières du référentiel des
 * besoins en fertilisation. Le décor est celui de `FertilizationFixtureTest`.
 *
 * Lancement : dev/test package=toolbox file=FertilizationMaterialApi
 */
class FertilizationMaterialApiTest extends FertilizationFixtureTest {

	public function testMaterialList(): void {

		[, , , $eToolboxFertilizationMaterial, $eToolboxFertilizationSource] = $this->createReference();

		$response = $this->callApi('GET', 'fertilizationMaterialList', get: ['ids' => [$eToolboxFertilizationMaterial['id']]]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals([[
			'id' => $eToolboxFertilizationMaterial['id'],
			'name' => $eToolboxFertilizationMaterial['name'],
			'nitrogen' => 6.0,
			'phosphate' => 3.0,
			'potash' => NULL,
			'availableNitrogen' => 0.2,
			'availablePhosphate' => NULL,
			'source' => $eToolboxFertilizationSource['id'],
			'position' => 0,
		]], $response['body']['list'] ?? NULL, 'la matière rend exactement ces champs');

		$this->assertEquals(\reference\ToolboxFertilizationMaterial::model()->count(), $this->callApi('GET', 'fertilizationMaterialList', get: ['limit' => 1])['body']['count'] ?? NULL, 'la liste compte toutes les matières du référentiel');

	}

	public function testNoOtherRoute(): void {

		[, , , $eToolboxFertilizationMaterial] = $this->createReference();

		$this->assertNoOtherRoute('fertilizationMaterial', $eToolboxFertilizationMaterial);

		$this->assertEquals($eToolboxFertilizationMaterial['name'], \reference\ToolboxFertilizationMaterial::model()->whereId($eToolboxFertilizationMaterial['id'])->getValue('name'), 'la matière est restée telle que le décor l\'a posée');

	}

	public function testScope(): void {
		$this->assertScope('fertilizationMaterialList');
	}

}
?>
