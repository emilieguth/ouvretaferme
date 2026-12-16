<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';
require_once __DIR__.'/ShareFixture.php';

/**
 * Test bout-en-bout de l'API publique shop\Department (commercialisation/shop/api/Department_0_1beta.a.php),
 * les rayons d'une boutique collective.
 *
 * Les boutiques, collectives comme personnelles, et la participation de la structure de référence
 * à une boutique de la seconde structure du décor sont fabriquées dans la transaction du test.
 *
 * Lancement : dev/test package=shop file=DepartmentApi
 */
class DepartmentApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;
	use ShareFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new DepartmentModel();
	}

	private function createSharedShop(\structure\Structure $eStructure = new \structure\Structure()): Shop {

		// La boutique est créée hors requête, avant que le premier appel n'ait posé l'utilisateur en
		// ligne : createdBy resterait nul, que la colonne refuse (cf ApiData::authorized())
		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique collective de test',
			'fqn' => 'test-api-collective-'.uniqid(),
			'structure' => $eStructure->empty() ? $this->eStructure : $eStructure,
			'type' => Shop::PRIVATE,
			'shared' => TRUE,
			'sharedGroup' => Shop::DEPARTMENT,
			'customDisplay' => Shop::LINE,
			'productInput' => Shop::PLUS_MINUS
		]);

		// La boutique est une ligne de sa structure, qui l'écrit
		$this->inStructure($eShop['structure'], fn() => ShopLib::create($eShop));

		return $eShop;

	}

	private function createPersonalShop(): Shop {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique personnelle de test',
			'fqn' => 'test-api-personal-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => FALSE,
			'hasPoint' => FALSE
		]);

		// Sans build() : il jugerait l'adresse (fqn), le paiement et le partage que règle le gérant ; le test fixe des valeurs uniques et valides, et éprouve ce qu'on fait de la boutique, pas sa saisie
		ShopLib::create($eShop);

		return $eShop;

	}

	public function testCreate(): void {

		$eShop = $this->createSharedShop();

		$response = $this->callApi('POST', 'shopDepartment', [
			'shop' => $eShop['id'],
			'name' => 'Légumes',
			'icon' => 'panier'
		]);

		$this->assertEquals(201, $response['status']);
		$this->assertEquals('Légumes', $response['body']['name']);
		$this->assertEquals($eShop['id'], $response['body']['shop']);
		$this->assertEquals(1, $response['body']['position']);

	}

	/** Les rayons regroupent les producteurs d'un étal commun : une boutique personnelle n'en a pas. */
	public function testCreateOnPersonalShop(): void {

		$eShop = $this->createPersonalShop();

		$response = $this->callApi('POST', 'shopDepartment', [
			'shop' => $eShop['id'],
			'name' => 'Rayon impossible',
			'icon' => 'panier'
		]);

		// la règle est portée par Department::acceptCreate(), que ModuleApi::create() relaie
		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_create', $response['body'][0]['code']);

	}

	/** Un rayon ne s'ajoute qu'à une boutique que l'on anime, pas à une boutique que l'on a rejointe. */
	public function testCreateOnJoinedShop(): void {

		// La boutique et la participation vivent dans la base commune : la seconde structure du décor
		// anime sans que sa base soit connectée, dans la transaction du test.
		$eShop = $this->createSharedShop(\structure\StructureLib::getById(\structure\FixtureLib::F2));
		$this->joinAsProducer($eShop, $this->eStructure);

		$this->assertTrue(ShareLib::getByShop($eShop)->offsetExists($this->eStructure['id']), 'la structure de référence ne participe pas à la boutique de la seconde structure');

		$response = $this->callApi('POST', 'shopDepartment', [
			'shop' => $eShop['id'],
			'name' => 'Rayon chez le voisin',
			'icon' => 'panier'
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_shop', $response['body'][0]['code']);

	}

	public function testUpdate(): void {

		$eShop = $this->createSharedShop();

		$create = $this->callApi('POST', 'shopDepartment', [
			'shop' => $eShop['id'],
			'name' => 'Fruits',
			'icon' => 'panier'
		]);

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('PUT', 'shopDepartment/{id}', [
			'properties' => ['name'],
			'name' => 'Fruits de saison'
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals('Fruits de saison', $response['body']['name']);

	}

	public function testDelete(): void {

		$eShop = $this->createSharedShop();

		$create = $this->callApi('POST', 'shopDepartment', [
			'shop' => $eShop['id'],
			'name' => 'Rayon éphémère',
			'icon' => 'panier'
		]);

		$response = $this->callApi('DELETE', 'shopDepartment/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);

		$read = $this->callApi('GET', 'shopDepartment/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(404, $read['status']);

	}

	/** Les rayons sortent sous la boutique, pour l'animateur seul. */
	public function testListByShop(): void {

		$eShop = $this->createSharedShop();

		$this->callApi('POST', 'shopDepartment', [
			'shop' => $eShop['id'],
			'name' => 'Crèmerie',
			'icon' => 'panier'
		]);

		$response = $this->callApi('GET', 'shop/{id}/departmentsList', get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, $response['body']['count']);

	}

}
?>
