<?php
namespace selling;

/**
 * Les produits et les espèces que lit la caisse mobile pour en montrer la catégorie, la photo et l'unité, sous le
 * jeton officiel d'une personne (`ApiData::OFFICIAL_SCOPE_PREFIXES`, main/Lime.s.php). Le vendeur du décor lit le
 * catalogue et tient le stock, comme sur la page. Il ne crée ni ne modifie un produit, une espèce ou leur photo, que
 * la page réserve à qui gère la structure (`ApiData::validateManage()`) : l'administrateur le fait, pour que le refus
 * juge le droit.
 *
 * Lancement : dev/test package=selling file=MarketMobileProductApi
 */
class MarketMobileProductApiTest extends MarketMobileFixtureTest {

	/** Le hash d'une photo : un test n'envoie pas de fichier au stockage, seule sa forme compte pour l'adresse rendue. */
	const VIGNETTE = '0123456789abcdefghij#A9B958001';

	/** Le corps complet d'un produit, que POST product exige propriété par propriété (base/product/test/ProductApi.t.php). */
	const PRODUCT = [
		'unit' => NULL, 'name' => 'Radis', 'category' => NULL, 'profile' => 'other',
		'reference' => NULL, 'compositionVisibility' => NULL, 'plant' => NULL,
		'variety' => NULL, 'packaging' => NULL, 'ingredients' => NULL,
		'frozen' => NULL, 'allergens' => NULL, 'distribution' => 'production', 'origin' => NULL,
		'additional' => NULL, 'description' => NULL, 'organic' => 'no', 'qualities' => [],
		'duplicateOf' => NULL, 'pro' => TRUE, 'private' => FALSE, 'proOrPrivate' => NULL,
		'proPrice' => 15.0, 'proPriceDiscount' => NULL, 'proPackaging' => NULL, 'privatePrice' => NULL,
		'privatePriceDiscount' => NULL, 'vat' => 'FR_VAT_NORMAL', 'proOrPrivatePrice' => NULL,
		'proAccountNumber' => NULL, 'privateAccountNumber' => NULL,
	];

	public function setUp(): void {

		parent::setUp();

		\api\ApiSetting::$devScopes = self::SCOPES_OFFICIAL;

	}

	public function testTheSellerReadsAProductWithItsPhoto(): void {

		$eUser = $this->getSeller(self::SELLER);

		$eProduct = $this->getProduct();
		$eProduct['vignette'] = self::VIGNETTE;

		\product\ProductLib::update($eProduct, ['vignette']);

		$response = $this->callAs($eUser, 'GET', 'product/{id}', get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertTrue(str_contains((string)$response['body']['vignette'], substr(self::VIGNETTE, 0, 20)), 'le produit sort avec l\'adresse de sa photo');
		$this->assertEquals($eProduct['unit']['id'], $response['body']['unit'], 'et son unité, par sa référence');

		$this->assertEquals(200, $this->callAs($eUser, 'GET', 'productCategoryList')['status'], 'les catégories se lisent');
		$this->assertEquals(200, $this->callAs($eUser, 'GET', 'unitList')['status'], 'les unités aussi');

		$eProductForeign = \product\Product::model()
			->select(['id'])
			->whereStructure(\structure\FixtureLib::F2)
			->get();

		$this->assertDecorPresent($eProductForeign->notEmpty(), 'un produit de F2');

		$this->assertRefused('not_found', 404, $this->callAs($eUser, 'GET', 'product/{id}', get: ['id' => $eProductForeign['id']]), 'un produit de F2 n\'existe pas pour ce jeton');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUser, 'GET', 'productList', structure: \structure\FixtureLib::F2), 'et le vendeur ne nomme pas F2, dont il n\'est pas membre');

	}

	public function testTheSellerReadsAPlantWithItsVignette(): void {

		$eUser = $this->getSeller(self::SELLER);

		$ePlant = $this->getPlant();
		$ePlant['vignette'] = self::VIGNETTE;

		\plant\PlantLib::update($ePlant, ['vignette']);

		$response = $this->callAs($eUser, 'GET', 'plant/{id}', get: ['id' => $ePlant['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertTrue(str_contains((string)$response['body']['vignette'], substr(self::VIGNETTE, 0, 20)), 'l\'espèce sort avec l\'adresse de sa vignette');

		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUser, 'GET', 'plant/{id}', get: ['id' => $ePlant['id']], structure: \structure\FixtureLib::F2), 'le vendeur ne nomme pas F2, dont il n\'est pas membre');

	}

	/** Ce que les pages du catalogue et de la bibliothèque réservent à qui gère la structure, et le stock, qui n'en est pas. */
	public function testTheSellerDoesNotDoWhatTheCatalogPagesReserveToTheManager(): void {

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$eProduct = $this->getProduct();
		$ePlant = $this->getPlant();

		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'POST', 'product', body: self::PRODUCT), 'le vendeur ne crée pas de produit');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'PUT', 'product/{id}', get: ['id' => $eProduct['id']], body: ['properties' => ['name'], 'name' => 'Radis']), 'ne le modifie pas');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'DELETE', 'product/{id}/vignette', get: ['id' => $eProduct['id']]), 'ne retire pas sa photo');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'POST', 'productCategory', body: ['name' => 'Légumes']), 'ne crée pas de catégorie');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'PUT', 'plant/{id}', get: ['id' => $ePlant['id']], body: ['properties' => ['name'], 'name' => 'Radis']), 'ne modifie pas d\'espèce');
		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'GET', 'supplierList'), 'et ne lit pas les fournisseurs');

		$response = $this->callAs($eUserSeller, 'PATCH', 'product/{id}/enableStock', get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $response['status'], 'il ouvre le suivi du stock, comme sur la page : '.json_encode($response['body']));

		$response = $this->callAs($eUserAdmin, 'POST', 'product', body: self::PRODUCT);

		$this->assertEquals(201, $response['status'], 'l\'administrateur crée un produit : '.json_encode($response['body']));

		$response = $this->callAs($eUserAdmin, 'PUT', 'product/{id}', get: ['id' => $eProduct['id']], body: ['properties' => ['name'], 'name' => 'Courgette ronde']);

		$this->assertEquals(200, $response['status'], 'le modifie : '.json_encode($response['body']));

		$response = $this->callAs($eUserAdmin, 'DELETE', 'product/{id}/vignette', get: ['id' => $eProduct['id']]);

		$this->assertEquals(200, $response['status'], 'retire sa photo : '.json_encode($response['body']));

		$response = $this->callAs($eUserAdmin, 'POST', 'productCategory', body: ['name' => 'Légumes', 'icon' => NULL]);

		$this->assertEquals(201, $response['status'], 'crée une catégorie : '.json_encode($response['body']));

		$response = $this->callAs($eUserAdmin, 'PUT', 'plant/{id}', get: ['id' => $ePlant['id']], body: ['properties' => ['name'], 'name' => 'Radis rond']);

		$this->assertEquals(200, $response['status'], 'modifie une espèce : '.json_encode($response['body']));
		$this->assertEquals(200, $this->callAs($eUserAdmin, 'GET', 'supplierList')['status'], 'et lit les fournisseurs');

	}

	/** Les unités, les tailles et les variétés ne s'écrivent que par qui gère la structure : créées par l'administrateur, refusées au vendeur. */
	public function testTheUnitsSizesAndVarietiesAreWrittenByTheManagerOnly(): void {

		$eUserSeller = $this->getSeller(self::SELLER);
		$eUserAdmin = $this->getDecorUser(self::ADMIN);

		$ePlant = $this->getPlant();

		$writes = [
			'unit' => [
				['singular' => 'cagette test', 'plural' => 'cagettes test', 'short' => 'ctt', 'type' => \product\Unit::INTEGER, 'approximate' => FALSE],
				'singular', 'caisse test',
			],
			'plantSize' => [
				['plant' => $ePlant['id'], 'name' => 'Calibre test', 'comment' => NULL, 'yield' => NULL],
				'name', 'Gros calibre test',
			],
			'plantVariety' => [
				['plant' => $ePlant['id'], 'name' => 'Variété test', 'supplierSeed' => NULL, 'supplierPlant' => NULL, 'weightSeed1000' => NULL, 'numberPlantKilogram' => NULL],
				'name', 'Variété ronde test',
			],
		];

		foreach($writes as $resource => [$create, $property, $value]) {

			$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'POST', $resource, body: $create), 'le vendeur ne crée pas de '.$resource);

			$response = $this->callAs($eUserAdmin, 'POST', $resource, body: $create);

			$this->assertEquals(201, $response['status'], 'l\'administrateur crée '.$resource.' : '.json_encode($response['body']));

			$get = ['id' => $response['body']['id']];
			$update = ['properties' => [$property], $property => $value];

			$this->assertEquals(200, $this->callAs($eUserSeller, 'GET', $resource.'/{id}', get: $get)['status'], 'le vendeur lit '.$resource);
			$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'PUT', $resource.'/{id}', get: $get, body: $update), 'ne modifie pas '.$resource);
			$this->assertRefused('user_not_allowed', 403, $this->callAs($eUserSeller, 'DELETE', $resource.'/{id}', get: $get), 'et ne supprime pas '.$resource);

			$response = $this->callAs($eUserAdmin, 'PUT', $resource.'/{id}', get: $get, body: $update);

			$this->assertEquals(200, $response['status'], 'l\'administrateur modifie '.$resource.' : '.json_encode($response['body']));

			$response = $this->callAs($eUserAdmin, 'DELETE', $resource.'/{id}', get: $get);

			$this->assertEquals(200, $response['status'], 'et le supprime : '.json_encode($response['body']));

		}

	}

}
?>
