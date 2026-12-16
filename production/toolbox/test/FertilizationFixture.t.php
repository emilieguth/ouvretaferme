<?php
namespace toolbox;

/**
 * Le décor des tests du référentiel des besoins en fertilisation exposé par l'API
 * (`FertilizationCropApi`, `FertilizationMaterialApi`, `FertilizationSourceApi`), monté par le test et
 * non emprunté à la base : le référentiel n'a qu'un auteur, le script
 * `toolbox/configure/fertilizationReference`, qui le vide et le repose, et un cas qui lirait ses lignes
 * changerait de mesure à chaque reprise.
 *
 * Chaque cas pose sa culture, ses deux rendements, sa matière et sa source dans la transaction de la
 * méthode, sur une espèce de référence neuve, et les retrouve par leur id.
 */
abstract class FertilizationFixtureTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \reference\ToolboxFertilizationCropModel();
	}

	public function tearDown(): void {

		\api\ApiSetting::$devScopes = NULL;

		parent::tearDown();

	}

	/**
	 * Le décor : une source, une culture qui exporte 2, 1 et 5 kg par tonne, et deux rendements. Celui
	 * de 40 t/ha exporte 200 kg de K2O pour 150 mobilisés, donc un exporté peu fiable ; celui de 20 t/ha
	 * reste sous le mobilisé. Le second vient avant le premier dans l'ordre du référentiel.
	 *
	 * Sans build() : le référentiel n'a aucune saisie à valider, son seul auteur est le script
	 * `toolbox/configure/fertilizationReference`, et le décor veut ces valeurs exactement.
	 *
	 * @return array{\reference\ToolboxFertilizationCrop, \reference\ToolboxFertilizationYield, \reference\ToolboxFertilizationYield, \reference\ToolboxFertilizationMaterial, \reference\ToolboxFertilizationSource, \reference\Plant}
	 */
	protected function createReference(): array {

		$ePlant = $this->createPlant();

		$eToolboxFertilizationSource = new \reference\ToolboxFertilizationSource([
			'name' => 'Source du décor '.uniqid(),
			'url' => 'https://example.org/fertilisation.pdf',
		]);

		\reference\ToolboxFertilizationSourceLib::create($eToolboxFertilizationSource);

		$eToolboxFertilizationCrop = new \reference\ToolboxFertilizationCrop([
			'plant' => $ePlant,
			'exportedNitrogen' => 2.0,
			'exportedPhosphate' => 1.0,
			'exportedPotash' => 5.0,
			'exportedNitrogenSource' => $eToolboxFertilizationSource,
			'exportedPhosphateSource' => $eToolboxFertilizationSource,
			'exportedPotashSource' => new \reference\ToolboxFertilizationSource(),
		]);

		\reference\ToolboxFertilizationCropLib::create($eToolboxFertilizationCrop);

		$eToolboxFertilizationYieldExceeded = new \reference\ToolboxFertilizationYield([
			'crop' => $eToolboxFertilizationCrop,
			'name' => 'Plein champ',
			'yield' => 40.0,
			'nitrogen' => 150.0,
			'phosphate' => 60.0,
			'potash' => 150.0,
			'source' => $eToolboxFertilizationSource,
			'position' => 1,
		]);

		\reference\ToolboxFertilizationYieldLib::create($eToolboxFertilizationYieldExceeded);

		$eToolboxFertilizationYieldMedium = new \reference\ToolboxFertilizationYield([
			'crop' => $eToolboxFertilizationCrop,
			'name' => NULL,
			'yield' => 20.0,
			'nitrogen' => 150.0,
			'phosphate' => NULL,
			'potash' => 250.0,
			'source' => $eToolboxFertilizationSource,
			'position' => 0,
		]);

		\reference\ToolboxFertilizationYieldLib::create($eToolboxFertilizationYieldMedium);

		$eToolboxFertilizationMaterial = new \reference\ToolboxFertilizationMaterial([
			'name' => 'Matière du décor '.uniqid(),
			'nitrogen' => 6.0,
			'phosphate' => 3.0,
			'potash' => NULL,
			'availableNitrogen' => 0.2,
			'availablePhosphate' => NULL,
			'source' => $eToolboxFertilizationSource,
			'position' => 0,
		]);

		\reference\ToolboxFertilizationMaterialLib::create($eToolboxFertilizationMaterial);

		return [$eToolboxFertilizationCrop, $eToolboxFertilizationYieldExceeded, $eToolboxFertilizationYieldMedium, $eToolboxFertilizationMaterial, $eToolboxFertilizationSource, $ePlant];

	}

	protected function createPlant(): \reference\Plant {

		$name = 'Espèce de fertilisation du décor '.uniqid();

		// Sans build() : le référentiel des espèces n'a aucune saisie à valider, et le décor veut ces valeurs exactement.
		$ePlant = new \reference\Plant([
			'name' => $name,
			'fqn' => toFqn($name),
			'storage' => 0,
			'cycle' => \reference\Plant::ANNUAL,
		]);

		\reference\PlantLib::create($ePlant);

		return $ePlant;

	}

	/** Le référentiel ne s'écrit ni ne se lit élément par élément : aucune route ne l'expose ainsi. */
	protected function assertNoOtherRoute(string $route, \Element $e): void {

		$created = $this->callApi('POST', $route, body: ['name' => 'Écriture refusée']);
		$this->assertEquals(404, $created['status'], 'POST '.$route.' : '.json_encode($created['body']));
		$this->assertEquals('unknown_route', $created['body'][0]['code'] ?? NULL, 'POST '.$route);

		foreach(['GET', 'PUT', 'DELETE'] as $method) {

			$response = $this->callApi($method, $route.'/{id}', body: ($method === 'PUT') ? ['name' => 'Écriture refusée'] : [], get: ['id' => $e['id']]);
			$this->assertEquals(404, $response['status'], $method.' '.$route.'/{id} : '.json_encode($response['body']));
			$this->assertEquals('unknown_route', $response['body'][0]['code'] ?? NULL, $method.' '.$route.'/{id}');

		}

	}

	/**
	 * La liste s'ouvre par `production.reference:read` comme par `production:read`, et se ferme à un
	 * scope d'un autre domaine comme à un autre usage du même. Les refus suivent les cas acceptés sur
	 * la même liste, pour qu'un 403 ne dise pas seulement que tout est refusé.
	 */
	protected function assertScope(string $route): void {

		foreach(['production.reference:read', 'production:read'] as $scope) {

			\api\ApiSetting::$devScopes = [$scope];
			$response = $this->callApi('GET', $route, get: ['limit' => 1]);

			$this->assertEquals(200, $response['status'], $scope.' lit '.$route.' : '.json_encode($response['body']));

		}

		foreach(['commercialisation:read', 'production.library:read'] as $scope) {

			\api\ApiSetting::$devScopes = [$scope];
			$response = $this->callApi('GET', $route, get: ['limit' => 1]);

			$this->assertEquals(403, $response['status'], $scope.' ne lit pas '.$route);
			$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, $scope.' sur '.$route.' : '.json_encode($response['body']));

		}

	}

}
?>
