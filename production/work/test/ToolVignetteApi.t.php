<?php
namespace work;

/**
 * Le dépôt d'une vignette d'outil par l'API (PUT et DELETE tool/{id}/vignette).
 *
 * Le pipeline est celui vérifié en détail par product\ProductVignetteApiTest : ce test couvre ce
 * qui est propre à la ressource, c'est-à-dire son cadrage par la structure du jeton.
 *
 * Lancement : dev/test package=work file=ToolVignetteApi
 */
class ToolVignetteApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ToolModel();
	}

	private function getImage(): string {

		$image = new \Imagick();
		$image->newImage(600, 600, new \ImagickPixel('#4a7c2f'));
		$image->setImageFormat('jpeg');

		$content = base64_encode($image->getImageBlob());

		$image->clear();

		return $content;

	}

	/** Un outil de la structure du jeton, posé par l'API dans la transaction de la méthode. */
	private function createTool(): Tool {

		$create = $this->callApi('POST', 'tool', body: [
			'name' => 'Test API Tool vignette',
			'action' => NULL,
			'stock' => NULL,
			'comment' => NULL,
			'routineName' => NULL,
			'routineValue' => NULL
		]);

		$this->assertEquals(201, $create['status'], 'l\'outil du cas se crée');

		return new Tool(['id' => $create['body']['id']]);

	}

	public function testPutAndDelete(): void {

		$eTool = $this->createTool();

		$put = $this->callApi('PUT', 'tool/{id}/vignette', get: ['id' => $eTool['id']], body: ['content' => $this->getImage()]);

		$this->assertEquals(200, $put['status']);
		$this->assertTrue(str_starts_with($put['body']['vignette'] ?? '', 'http'), 'la vignette sort en adresse');

		$delete = $this->callApi('DELETE', 'tool/{id}/vignette', get: ['id' => $eTool['id']]);

		$this->assertEquals(200, $delete['status']);
		$this->assertEquals(NULL, $delete['body']['vignette']);

	}

	/** Le format est établi en décodant le fichier, pas en croyant l'appelant. */
	public function testPutRejectsNonImage(): void {

		$eTool = $this->createTool();

		$response = $this->callApi('PUT', 'tool/{id}/vignette', get: ['id' => $eTool['id']], body: [
			'content' => base64_encode("%PDF-1.4\n1 0 obj\nendobj\n"),
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('media_invalid_format', $response['body'][0]['code'] ?? NULL);

	}

	/** Une installation qui ne reçoit aucun fichier (`MainSetting::$uploadOpen`) refuse le dépôt, sans rien écrire. */
	public function testPutRefusedWhenUploadClosed(): void {

		$eTool = $this->createTool();

		$uploadOpenInitial = \main\MainSetting::$uploadOpen;
		\main\MainSetting::$uploadOpen = FALSE;

		try {
			$response = $this->callApi('PUT', 'tool/{id}/vignette', get: ['id' => $eTool['id']], body: ['content' => $this->getImage()]);
		} finally {
			\main\MainSetting::$uploadOpen = $uploadOpenInitial;
		}

		$this->assertEquals(403, $response['status']);
		$this->assertEquals('upload_not_allowed', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(NULL, Tool::model()->select(['vignette'])->whereId($eTool['id'])->get()['vignette'], 'l\'outil neuf reste sans vignette');

	}

	/**
	 * Un outil vit dans la base de sa structure : celui d'une autre structure porte un numéro que la base
	 * du jeton ne connaît pas, ou qui y désigne un outil de la structure du jeton. Le premier cas est un
	 * numéro absent de la base, qui doit rendre 404.
	 */
	public function testOtherStructureIsNotFound(): void {

		$toolIdAbsent = Tool::model()
			->select(['id' => new \Sql('MAX(id)', 'int')])
			->get()['id'] + 1000;

		$response = $this->callApi('PUT', 'tool/{id}/vignette', get: ['id' => $toolIdAbsent], body: [
			'content' => $this->getImage(),
		]);

		$this->assertEquals(404, $response['status']);

	}

}
?>
