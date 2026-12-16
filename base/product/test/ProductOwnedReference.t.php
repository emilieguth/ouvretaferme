<?php
namespace product;

/**
 * La catégorie et l'espèce d'un produit appartiennent à sa structure, comme son unité : les étapes
 * `category` et `plant` de `Product::properties()` comparent les structures, et non plus les droits
 * du compte connecté.
 *
 * Les droits du compte laissaient passer deux cas faux, que ce fichier éprouve. Sous une clé d'API,
 * le compte qui agit n'est membre de rien, et la structure ne pouvait poser ni sa catégorie ni son
 * espèce. Sur le web comme sous une clé, la catégorie d'une ferme école, que tout compte connecté
 * lit (`StructureLib::canSchool()`), passait sur le produit d'une autre structure.
 *
 * Tout se pose dans la transaction, sur la F2, avec la F3 pour seconde structure et la F4 posée en ferme école,
 * où seule une catégorie s'écrit, que le rollback emporte avec le type.
 *
 * Lancement : dev/test package=product file=ProductOwnedReference
 */
class ProductOwnedReferenceTest extends \catalog\CatalogFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	const STRUCTURE_OTHER = \structure\FixtureLib::F3;

	const STRUCTURE_SCHOOL = \structure\FixtureLib::F4;

	const VAT = 'FR_VAT_NORMAL';

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	public function testWebAcceptsOwnCategoryAndPlant(): void {

		$this->setAdminOnline();

		$eProduct = $this->createProduct('Produit du décor');
		$eCategory = $this->createCategory($this->eStructure);
		$ePlant = $this->createPlant($this->eStructure);

		$fw = $this->update($eProduct, ['category' => $eCategory['id'], 'plant' => $ePlant['id']]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eProductReloaded = ProductLib::getById($eProduct['id']);
		$this->assertEquals($eCategory['id'], $eProductReloaded['category']['id']);
		$this->assertEquals($ePlant['id'], $eProductReloaded['plant']['id']);

	}

	public function testWebRefusesForeignCategoryAndPlant(): void {

		$this->setAdminOnline();

		$eProduct = $this->createProduct('Produit du décor');

		$fw = $this->update($eProduct, ['category' => $this->createCategory($this->getStructureOther())['id']]);
		$this->assertTrue($fw->has('Product::category.check'), 'catégorie d\'une autre structure : '.json_encode($fw->get()));

		$fw = $this->update($eProduct, ['plant' => $this->createPlant($this->getStructureOther())['id']]);
		$this->assertTrue($fw->has('Product::plant.check'), 'espèce d\'une autre structure : '.json_encode($fw->get()));

	}

	/**
	 * Le cas que les droits du compte laissaient passer à tout compte connecté.
	 */
	public function testWebRefusesSchoolCategory(): void {

		$eStructureSchool = $this->getStructureSchool();

		if($this->assertDecorPresent($eStructureSchool->notEmpty(), 'la F4 posée en ferme école') === FALSE) {
			return;
		}

		$this->setAdminOnline();

		$eProduct = $this->createProduct('Produit du décor');

		$fw = $this->update($eProduct, ['category' => $this->createCategory($eStructureSchool)['id']]);
		$this->assertTrue($fw->has('Product::category.check'), 'catégorie d\'une ferme école : '.json_encode($fw->get()));

	}

	/**
	 * L'action par lot de la liste des produits (doUpdateCategoryCollection) construit la catégorie
	 * de chaque produit coché, comme ModulePage::doUpdateCollectionProperties() : la même étape la refuse.
	 */
	public function testWebCollectionRefusesForeignCategory(): void {

		$this->setAdminOnline();

		$cProduct = new \Collection([
			$this->createProduct('Produit du décor'),
			$this->createProduct('Autre produit du décor'),
		]);

		$input = ['category' => $this->createCategory($this->getStructureOther())['id']];

		$fw = new \FailWatch();

		foreach($cProduct as $eProduct) {
			$eProduct->build(['category'], $input, new \PropertyList('update'));
		}

		$this->assertTrue($fw->has('Product::category.check'), 'catégorie d\'une autre structure sur deux produits : '.json_encode($fw->get()));

	}

	/**
	 * Sous une clé, le compte qui agit n'est membre d'aucune structure : la structure du jeton pose
	 * pourtant sa catégorie et son espèce.
	 */
	public function testApiAcceptsOwnCategoryAndPlant(): void {

		$eCategory = $this->createCategory($this->eStructure);
		$ePlant = $this->createPlant($this->eStructure);

		$response = $this->callApi('POST', 'product', body: $this->getCreateBody(['category' => $eCategory['id'], 'plant' => $ePlant['id']]));

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertEquals($eCategory['id'], $response['body']['category'] ?? NULL);
		$this->assertEquals($ePlant['id'], $response['body']['plant'] ?? NULL);

	}

	/**
	 * La modification passe par la même étape que la création : un produit créé sans catégorie
	 * reçoit la sienne et refuse celle d'une autre structure.
	 */
	public function testApiUpdateAcceptsOwnRefusesForeignCategory(): void {

		$create = $this->callApi('POST', 'product', body: $this->getCreateBody([]));
		$this->assertEquals(201, $create['status'], json_encode($create['body']));

		$id = $create['body']['id'];

		$eCategory = $this->createCategory($this->eStructure);

		$update = $this->callApi('PUT', 'product/{id}', body: $this->getUpdateBody(['category' => $eCategory['id']]), get: ['id' => $id]);
		$this->assertEquals(200, $update['status'], json_encode($update['body']));
		$this->assertEquals($eCategory['id'], $update['body']['category'] ?? NULL);

		$update = $this->callApi('PUT', 'product/{id}', body: $this->getUpdateBody(['category' => $this->createCategory($this->getStructureOther())['id']]), get: ['id' => $id]);
		$this->assertEquals(400, $update['status'], json_encode($update['body']));

	}

	public function testApiRefusesForeignCategoryAndPlant(): void {

		$cases = [
			'catégorie d\'une autre structure' => ['category' => $this->createCategory($this->getStructureOther())['id']],
			'espèce d\'une autre structure' => ['plant' => $this->createPlant($this->getStructureOther())['id']],
		];

		$eStructureSchool = $this->getStructureSchool();

		if($this->assertDecorPresent($eStructureSchool->notEmpty(), 'la F4 posée en ferme école')) {
			$cases['catégorie d\'une ferme école'] = ['category' => $this->createCategory($eStructureSchool)['id']];
		}

		foreach($cases as $case => $override) {

			$response = $this->callApi('POST', 'product', body: $this->getCreateBody($override));

			$this->assertEquals(400, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertTrue(str_contains(json_encode($response['body']), array_key_first($override)), $case.' : le refus nomme le champ, '.json_encode($response['body']));

		}

	}

	/** Rejoue doUpdateProperties de product.p.php : build() sur les propriétés postées, puis ProductLib::update(). */
	private function update(Product $eProduct, array $input): \FailWatch {

		$fw = new \FailWatch();

		$l = new \PropertyList('update');
		$eProduct->build(array_keys($input), $input, $l);

		if($fw->ok()) {
			ProductLib::update($eProduct, $l->getBuilt());
		}

		return $fw;

	}

	private function getCreateBody(array $override): array {

		return $override + [
			'unit' => NULL, 'name' => 'Produit du décor', 'category' => NULL, 'profile' => Product::PLANT,
			'reference' => NULL, 'compositionVisibility' => NULL, 'plant' => NULL,
			'variety' => NULL, 'packaging' => NULL, 'ingredients' => NULL,
			'frozen' => NULL, 'allergens' => NULL, 'distribution' => Product::PRODUCTION, 'origin' => NULL,
			'additional' => NULL, 'description' => NULL, 'organic' => 'no', 'qualities' => [],
			'duplicateOf' => NULL, 'pro' => TRUE, 'private' => FALSE, 'proOrPrivate' => NULL,
			'proPrice' => 15.0, 'proPriceDiscount' => NULL, 'proPackaging' => NULL, 'privatePrice' => NULL,
			'privatePriceDiscount' => NULL, 'vat' => self::VAT, 'proOrPrivatePrice' => NULL,
			'proAccountNumber' => NULL, 'privateAccountNumber' => NULL
		];

	}

	/** Le corps complet de ProductLib::getPropertiesUpdate('api') pour un produit du profil plant. */
	private function getUpdateBody(array $override): array {

		return $override + [
			'profile' => Product::PLANT, 'distribution' => Product::PRODUCTION, 'pro' => TRUE, 'private' => FALSE,
			'name' => 'Produit du décor', 'category' => NULL, 'reference' => NULL, 'unit' => NULL,
			'plant' => NULL, 'variety' => NULL, 'ingredients' => NULL, 'frozen' => NULL, 'packaging' => NULL,
			'allergens' => NULL, 'origin' => NULL, 'additional' => NULL, 'description' => NULL,
			'organic' => 'no', 'qualities' => [],
			'proPrice' => 15.0, 'proPriceInitial' => NULL, 'proPackaging' => NULL, 'proStep' => NULL,
			'privatePrice' => NULL, 'privatePriceInitial' => NULL, 'privateStep' => NULL,
			'vat' => self::VAT, 'proOrPrivatePrice' => NULL,
			'proAccountNumber' => NULL, 'privateAccountNumber' => NULL,
			'discountable' => TRUE
		];

	}

	private function getStructureOther(): \structure\Structure {
		return new \structure\Structure(['id' => self::STRUCTURE_OTHER]);
	}

	/**
	 * La F4 du décor, posée en ferme école dans la transaction : une installation neuve n'en porte aucune hors du
	 * décor. Sans Lib ni `build()` : une ferme école est posée par le groupe qui l'affilie, jamais postée
	 * (`StructureSetting::PRODUCER_TYPES_CHOSEN`), et l'étape `type` de `build()` la refuse.
	 */
	private function getStructureSchool(): \structure\Structure {

		$eStructureSchool = new \structure\Structure(['id' => self::STRUCTURE_SCHOOL]);

		\structure\Structure::model()->update($eStructureSchool, ['producerType' => \structure\Structure::SCHOOL]);

		return \structure\Structure::model()
			->select(['id'])
			->whereId($eStructureSchool)
			->whereProducerType(\structure\Structure::SCHOOL)
			->get();

	}

	private function createCategory(\structure\Structure $eStructure): Category {

		$eCategory = new Category([
			'structure' => $eStructure,
			'name' => 'Catégorie du décor '.uniqid(),
			'icon' => NULL
		]);

		CategoryLib::create($eCategory);

		return $eCategory;

	}

	private function createPlant(\structure\Structure $eStructure): \plant\Plant {

		$ePlant = new \plant\Plant([
			'structure' => $eStructure,
			'name' => 'Espèce du décor '.uniqid(),
			'cycle' => \plant\Plant::ANNUAL,
			'family' => new \reference\PlantFamily(),
			'color' => '#373737',
		]);

		\plant\PlantLib::create($ePlant);

		return $ePlant;

	}

}
?>
