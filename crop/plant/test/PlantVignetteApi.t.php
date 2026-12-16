<?php
namespace plant;

/**
 * Le dépôt d'une vignette de culture par l'API (PUT et DELETE plant/{id}/vignette).
 *
 * Le pipeline est celui vérifié en détail par product\ProductVignetteApiTest : ce test couvre ce
 * qui est propre à la ressource, c'est-à-dire son cadrage. Une culture du référentiel commun
 * (structure NULL) se lit mais ne se modifie pas, PlantModel n'ouvrant la structure NULL qu'en GET.
 *
 * L'espèce de la structure et l'espèce commune sont celles du décor (`PlantFixtureTest`), posées
 * dans la transaction de la méthode : le cas prenait avant cela la dernière espèce de la structure
 * et la première du référentiel.
 *
 * Lancement : dev/test package=plant file=PlantVignetteApi
 */
class PlantVignetteApiTest extends PlantFixtureTest {

	public function testPutAndDelete(): void {

		$ePlant = $this->getPlant();

		$put = $this->callApi('PUT', 'plant/{id}/vignette', get: ['id' => $ePlant['id']], body: ['content' => $this->getImage()]);

		$this->assertEquals(200, $put['status']);
		$this->assertTrue(str_starts_with($put['body']['vignette'] ?? '', 'http'), 'la vignette sort en adresse');

		$delete = $this->callApi('DELETE', 'plant/{id}/vignette', get: ['id' => $ePlant['id']]);

		$this->assertEquals(200, $delete['status']);
		$this->assertEquals(NULL, $delete['body']['vignette']);

		$read = $this->callApi('GET', 'plant/{id}', get: ['id' => $ePlant['id']]);

		$this->assertEquals(NULL, $read['body']['vignette'], 'la culture relue n\'a plus de vignette');

	}

	/** Le format est établi en décodant le fichier, pas en croyant l'appelant. */
	public function testPutRejectsNonImage(): void {

		$ePlant = $this->getPlant();

		$response = $this->callApi('PUT', 'plant/{id}/vignette', get: ['id' => $ePlant['id']], body: [
			'content' => base64_encode("%PDF-1.4\n1 0 obj\nendobj\n"),
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('media_invalid_format', $response['body'][0]['code'] ?? NULL);

	}

	/** Une installation qui ne reçoit aucun fichier (`MainSetting::$uploadOpen`) refuse le dépôt, sans rien écrire. */
	public function testPutRefusedWhenUploadClosed(): void {

		$ePlant = $this->getPlant();

		$before = Plant::model()->select(['vignette'])->whereId($ePlant['id'])->get()['vignette'];

		$uploadOpenInitial = \main\MainSetting::$uploadOpen;
		\main\MainSetting::$uploadOpen = FALSE;

		try {
			$response = $this->callApi('PUT', 'plant/{id}/vignette', get: ['id' => $ePlant['id']], body: ['content' => $this->getImage()]);
		} finally {
			\main\MainSetting::$uploadOpen = $uploadOpenInitial;
		}

		$this->assertEquals(403, $response['status']);
		$this->assertEquals('upload_not_allowed', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals($before, Plant::model()->select(['vignette'])->whereId($ePlant['id'])->get()['vignette'], 'un dépôt refusé ne change rien');

	}

	/**
	 * Une culture du référentiel commun n'appartient à personne : lui poser une vignette la changerait
	 * pour toutes les structures, et elle n'a pas de colonne pour la recevoir.
	 */
	public function testCommonPlantIsNotFound(): void {

		$ePlantCommon = $this->getPlantGlobal();

		$put = $this->callApi('PUT', 'plant/{id}/vignette', get: ['id' => $ePlantCommon['id']], body: [
			'content' => $this->getImage(),
		]);

		$this->assertEquals(404, $put['status']);

	}

}
?>
