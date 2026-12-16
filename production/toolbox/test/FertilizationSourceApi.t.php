<?php
namespace toolbox;

/**
 * Test bout-en-bout de la ressource toolbox\FertilizationSource
 * (production/toolbox/api/FertilizationSource_0_1beta.a.php) : les documents dont le référentiel des
 * besoins en fertilisation tire ses valeurs. Le décor est celui de `FertilizationFixtureTest`.
 *
 * Lancement : dev/test package=toolbox file=FertilizationSourceApi
 */
class FertilizationSourceApiTest extends FertilizationFixtureTest {

	public function testSourceList(): void {

		[, , , , $eToolboxFertilizationSource] = $this->createReference();

		$response = $this->callApi('GET', 'fertilizationSourceList', get: ['ids' => [$eToolboxFertilizationSource['id']]]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals([[
			'id' => $eToolboxFertilizationSource['id'],
			'name' => $eToolboxFertilizationSource['name'],
			'url' => 'https://example.org/fertilisation.pdf',
		]], $response['body']['list'] ?? NULL, 'la source rend exactement ces champs');

		$this->assertEquals(\reference\ToolboxFertilizationSource::model()->count(), $this->callApi('GET', 'fertilizationSourceList', get: ['limit' => 1])['body']['count'] ?? NULL, 'la liste compte toutes les sources du référentiel');

	}

	public function testNoOtherRoute(): void {

		[, , , , $eToolboxFertilizationSource] = $this->createReference();

		$this->assertNoOtherRoute('fertilizationSource', $eToolboxFertilizationSource);

		$this->assertEquals($eToolboxFertilizationSource['name'], \reference\ToolboxFertilizationSource::model()->whereId($eToolboxFertilizationSource['id'])->getValue('name'), 'la source est restée telle que le décor l\'a posée');

	}

	public function testScope(): void {
		$this->assertScope('fertilizationSourceList');
	}

}
?>
