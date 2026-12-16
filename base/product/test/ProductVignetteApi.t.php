<?php
namespace product;

/**
 * Le dépôt d'une vignette de produit par l'API (PUT et DELETE product/{id}/vignette).
 *
 * L'image arrive en base64 dans le corps, l'API n'ayant pas d'autre transport. Ce qui se vérifie
 * ici tient en une phrase : le format est établi en décodant le fichier, jamais en croyant
 * l'appelant, et rien n'est écrit quand le dépôt est refusé.
 *
 * Lancement : dev/test package=product file=ProductVignetteApi
 */
class ProductVignetteApiTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	/** Une vraie image, produite par le même Imagick que celui du pipeline. */
	private function getImage(int $width = 600, int $height = 600): string {

		$image = new \Imagick();
		$image->newImage($width, $height, new \ImagickPixel('#4a7c2f'));
		$image->setImageFormat('jpeg');

		$content = base64_encode($image->getImageBlob());

		$image->clear();

		return $content;

	}

	public function testPut(): void {

		$eProduct = $this->getProduct();

		$this->assertTrue($eProduct->notEmpty(), 'le décor pose un produit');

		$response = $this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProduct['id']], body: [
			'content' => $this->getImage(),
		]);

		$this->assertEquals(200, $response['status']);

		// La lecture rend une adresse, pas la forme stockée en base
		$vignette = $response['body']['vignette'] ?? NULL;

		$this->assertTrue(is_string($vignette), 'la réponse porte la vignette');
		$this->assertTrue(str_starts_with($vignette, 'http'), 'la vignette sort en adresse');

		$eProductAfter = Product::model()->select(['vignette'])->whereId($eProduct['id'])->get();

		$this->assertTrue($eProductAfter['vignette'] !== NULL, 'le champ est renseigné en base');

	}

	/**
	 * Redéposer prend un hash neuf, et ne réécrit jamais le fichier en place : un autre élément qui
	 * porterait le même hash verrait sinon son image remplacée avec celle-ci, d'une structure à
	 * l'autre au besoin. L'ancienne image part au nettoyage à cinq jours.
	 */
	public function testPutTakesNewHash(): void {

		$eProduct = $this->getProduct();
		$eProductOther = $this->getProductOther();

		$this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProduct['id']], body: ['content' => $this->getImage()]);

		$first = Product::model()->select(['vignette'])->whereId($eProduct['id'])->get()['vignette'];

		// Le décor pose à la main le hash partagé que build() ne pourrait pas poster : c'est
		// précisément l'état que le remplacement ne doit pas propager
		Product::model()->update($eProductOther, ['vignette' => $first]);

		$this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProduct['id']], body: ['content' => $this->getImage(400, 400)]);

		$second = Product::model()->select(['vignette'])->whereId($eProduct['id'])->get()['vignette'];
		$other = Product::model()->select(['vignette'])->whereId($eProductOther['id'])->get()['vignette'];

		$this->assertTrue(substr($first, 0, 19) !== substr($second, 0, 19), 'le remplacement prend un hash neuf');
		$this->assertEquals($first, $other, 'le produit qui partageait le hash garde son image');

	}

	/**
	 * Le cas qui compte le plus : un contenu qui n'est pas une image est refusé parce qu'Imagick ne
	 * sait pas l'ouvrir, et non parce qu'un nom ou un en-tête l'aurait annoncé.
	 */
	public function testPutRejectsNonImage(): void {

		$eProduct = $this->getProduct();

		$before = Product::model()->select(['vignette'])->whereId($eProduct['id'])->get()['vignette'];

		$response = $this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProduct['id']], body: [
			'content' => base64_encode("%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n"),
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('media_invalid_format', $response['body'][0]['code'] ?? NULL);

		$after = Product::model()->select(['vignette'])->whereId($eProduct['id'])->get()['vignette'];

		$this->assertEquals($before, $after, 'un dépôt refusé ne change rien');

	}

	/**
	 * Une installation qui ne reçoit aucun fichier (`MainSetting::$uploadOpen`, fermé sur le bac à sable) refuse
	 * le dépôt avant de le décoder : la garde des pages ne lit que `$_FILES`, où l'API ne pose rien.
	 */
	public function testPutRefusedWhenUploadClosed(): void {

		$eProduct = $this->getProduct();

		$before = Product::model()->select(['vignette'])->whereId($eProduct['id'])->get()['vignette'];

		$uploadOpenInitial = \main\MainSetting::$uploadOpen;
		\main\MainSetting::$uploadOpen = FALSE;

		try {
			$response = $this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProduct['id']], body: ['content' => $this->getImage()]);
		} finally {
			\main\MainSetting::$uploadOpen = $uploadOpenInitial;
		}

		$this->assertEquals(403, $response['status']);
		$this->assertEquals('upload_not_allowed', $response['body'][0]['code'] ?? NULL);

		$after = Product::model()->select(['vignette'])->whereId($eProduct['id'])->get()['vignette'];

		$this->assertEquals($before, $after, 'un dépôt refusé ne change rien');

	}

	public function testPutRejectsInvalidBase64(): void {

		$eProduct = $this->getProduct();

		$response = $this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProduct['id']], body: [
			'content' => 'ceci n\'est pas du base64 !!',
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('media_invalid_encoding', $response['body'][0]['code'] ?? NULL);

	}

	/** Le plafond joue sur la chaîne reçue, avant tout décodage. */
	public function testPutRejectsTooLarge(): void {

		$eProduct = $this->getProduct();

		$taille = (int)((\media\MediaSetting::MAX_API_IMAGE_SIZE * 1024 * 1024 + 1024) * 4 / 3);

		$response = $this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProduct['id']], body: [
			'content' => str_repeat('A', $taille),
		]);

		$this->assertEquals(413, $response['status']);
		$this->assertEquals('media_too_large', $response['body'][0]['code'] ?? NULL);

	}

	public function testPutRejectsMissingContent(): void {

		$eProduct = $this->getProduct();

		$response = $this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProduct['id']], body: ['autre' => 'chose']);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('missing_content', $response['body'][0]['code'] ?? NULL);

	}

	public function testDelete(): void {

		$eProduct = $this->getProduct();

		$this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProduct['id']], body: ['content' => $this->getImage()]);

		$hash = substr(Product::model()->select(['vignette'])->whereId($eProduct['id'])->get()['vignette'], 0, 20);

		$response = $this->callApi('DELETE', 'product/{id}/vignette', get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $response['status']);

		$eMedia = \media\Media::model()->select(['status'])->whereType('product-vignette')->whereHash($hash)->get();

		$this->assertEquals(\media\Media::DELETED, $eMedia['status'], 'le média de la vignette effacée reste actif, donc servi');
		// ?? ne convient pas ici : il se déclenche aussi sur la valeur NULL attendue
		$this->assertTrue(array_key_exists('vignette', $response['body']), 'la réponse porte le champ');
		$this->assertEquals(NULL, $response['body']['vignette']);

		$after = Product::model()->select(['vignette'])->whereId($eProduct['id'])->get()['vignette'];

		$this->assertEquals(NULL, $after, 'le champ est vidé en base');

	}

	/** Supprimer une vignette absente n'est pas une erreur. */
	public function testDeleteWithoutVignette(): void {

		$eProduct = $this->getProduct();

		$this->callApi('DELETE', 'product/{id}/vignette', get: ['id' => $eProduct['id']]);

		$response = $this->callApi('DELETE', 'product/{id}/vignette', get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $response['status']);

	}

	/**
	 * Le cadrage par la structure du jeton vient de getNewModel() : un produit d'une autre structure
	 * n'est pas interdit, il est introuvable, ce qui n'apprend rien à l'appelant sur son existence.
	 */
	public function testOtherStructureIsNotFound(): void {

		$eProductOther = Product::model()
			->select(['id'])
			->whereStructure('!=', $this->eStructure)
			->get();

		$this->assertTrue($eProductOther->notEmpty(), 'la base de dev porte un produit d\'une autre structure');

		$response = $this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProductOther['id']], body: [
			'content' => $this->getImage(),
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('PUT', 'product/{id}/vignette', get: ['id' => 999999999], body: [
			'content' => $this->getImage(),
		]);

		$this->assertEquals(404, $response['status']);

	}

	/**
	 * Le même garde que la route de mise à jour standard : Product::acceptWrite() refuse un produit
	 * supprimé. Une route dédiée qui l'oublierait serait plus permissive que la route qu'elle double.
	 */
	public function testDeletedProductIsRefused(): void {

		$eProduct = $this->getProduct();

		Product::model()->whereId($eProduct['id'])->update(['status' => Product::DELETED]);

		$response = $this->callApi('PUT', 'product/{id}/vignette', get: ['id' => $eProduct['id']], body: [
			'content' => $this->getImage(),
		]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_update', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(\api\AlertUi::getError('Api::accept_update', []), $response['body'][0]['message'] ?? NULL);

	}

}
?>
