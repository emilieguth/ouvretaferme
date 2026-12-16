<?php
namespace toolbox;

/**
 * Test bout-en-bout de la ressource toolbox\FertilizationCrop
 * (production/toolbox/api/FertilizationCrop_0_1beta.a.php) : les cultures du référentiel des besoins
 * en fertilisation, avec leurs rendements et la fiabilité de chacun. Le décor est celui de
 * `FertilizationFixtureTest`.
 *
 * Lancement : dev/test package=toolbox file=FertilizationCropApi
 */
class FertilizationCropApiTest extends FertilizationFixtureTest {

	public function testCropList(): void {

		[$eToolboxFertilizationCrop, $eToolboxFertilizationYieldExceeded, $eToolboxFertilizationYieldMedium, , $eToolboxFertilizationSource, $ePlant] = $this->createReference();

		$response = $this->callApi('GET', 'fertilizationCropList', get: ['plant' => $ePlant['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(1, $response['body']['count'] ?? NULL, 'le filtre plant rend la culture de l\'espèce');

		$crop = $response['body']['list'][0] ?? [];

		$this->assertEquals([
			'id' => $eToolboxFertilizationCrop['id'],
			'plant' => $ePlant['id'],
			'plantFqn' => $ePlant['fqn'],
			'plantName' => $ePlant['name'],
			'exportedNitrogen' => 2.0,
			'exportedPhosphate' => 1.0,
			'exportedPotash' => 5.0,
			'exportedNitrogenSource' => $eToolboxFertilizationSource['id'],
			'exportedPhosphateSource' => $eToolboxFertilizationSource['id'],
			'exportedPotashSource' => NULL,
		], array_diff_key($crop, ['yields' => TRUE]), 'la culture rend exactement ces champs, l\'espèce par son id, son code et son nom, l\'exporté par tonne et ses sources par leur id');

		$this->assertEquals([
			[
				'id' => $eToolboxFertilizationYieldMedium['id'],
				'name' => NULL,
				'yield' => 20.0,
				'nitrogen' => 150.0,
				'phosphate' => NULL,
				'potash' => 250.0,
				'source' => $eToolboxFertilizationSource['id'],
				'confidence' => ['mobilized' => FertilizationLib::CONFIDENCE_MEDIUM, 'exported' => FertilizationLib::CONFIDENCE_MEDIUM, 'exceeded' => []],
			],
			[
				'id' => $eToolboxFertilizationYieldExceeded['id'],
				'name' => 'Plein champ',
				'yield' => 40.0,
				'nitrogen' => 150.0,
				'phosphate' => 60.0,
				'potash' => 150.0,
				'source' => $eToolboxFertilizationSource['id'],
				'confidence' => ['mobilized' => FertilizationLib::CONFIDENCE_MEDIUM, 'exported' => FertilizationLib::CONFIDENCE_LOW, 'exceeded' => ['potash']],
			],
		], $crop['yields'] ?? NULL, 'les rendements dans l\'ordre du référentiel, chacun avec sa fiabilité, l\'exporté de 200 kg de K2O dépassant les 150 mobilisés');

	}

	/** Aucune structure ne borne la liste : elle rend le référentiel entier. */
	public function testCropListIsTheWholeReference(): void {

		$this->createReference();

		$response = $this->callApi('GET', 'fertilizationCropList', get: ['limit' => 1]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(\reference\ToolboxFertilizationCrop::model()->count(), $response['body']['count'] ?? NULL, 'la liste compte toutes les cultures du référentiel');

	}

	/** Le filtre sait ne rien trouver : sans ce contrôle, un filtre qui ne s'applique pas rendrait tout. */
	public function testCropListFilterWithoutCrop(): void {

		$this->createReference();

		$response = $this->callApi('GET', 'fertilizationCropList', get: ['plant' => $this->createPlant()['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(0, $response['body']['count'] ?? NULL, 'une espèce sans culture au référentiel ne rend rien');

	}

	public function testNoOtherRoute(): void {

		[$eToolboxFertilizationCrop] = $this->createReference();

		$this->assertNoOtherRoute('fertilizationCrop', $eToolboxFertilizationCrop);

		$this->assertTrue(\reference\ToolboxFertilizationCrop::model()->whereId($eToolboxFertilizationCrop['id'])->exists(), 'la culture est restée');

	}

	public function testScope(): void {
		$this->assertScope('fertilizationCropList');
	}

}
?>
