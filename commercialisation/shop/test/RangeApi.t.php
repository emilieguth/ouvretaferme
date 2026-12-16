<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';
require_once __DIR__.'/ShareFixture.php';

/**
 * Test bout-en-bout de l'API publique shop\Range (commercialisation/shop/api/Range_0_1beta.a.php),
 * le rattachement d'un catalogue à une boutique collective.
 *
 * C'est le geste du producteur qui participe : il pose ses produits sur l'étal commun. La structure
 * de référence en pose un, sur une boutique de la seconde structure du décor qu'elle rejoint.
 *
 * Lancement : dev/test package=shop file=RangeApi
 */
class RangeApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;
	use ShareFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new RangeModel();
	}

	/**
	 * Boutiques, participation, catalogue et rattachement vivent dans la base commune : tout se pose
	 * dans la transaction du test, la boutique collective chez la seconde structure du décor.
	 */
	private function createShop(\structure\Structure $eStructure, bool $shared): Shop {

		// `createdBy` se date de l'utilisateur en ligne, que la colonne exige
		\user\ConnectionLib::setOnline($this->getAdmin());

		$eShop = new Shop([
			'name' => 'Boutique API '.uniqid(),
			'fqn' => 'test-api-range-'.uniqid(),
			'structure' => $eStructure,
			'type' => Shop::PRIVATE,
			'shared' => $shared,
			'hasPoint' => FALSE
		]);

		// La boutique est une ligne de sa structure, qui l'écrit et la relit
		return $this->inStructure($eStructure, function() use($eShop) {

			// Sans build() : il jugerait l'adresse (fqn), le paiement et le partage que règle le gérant ; le test fixe des valeurs uniques et valides, et éprouve ce qu'on fait de la boutique, pas sa saisie
			ShopLib::create($eShop);

			return Shop::model()
				->select(Shop::getSelection())
				->whereId($eShop['id'])
				->get();

		});

	}

	private function getJoinedShop(): Shop {

		$eShop = $this->createShop(\structure\StructureLib::getById(\structure\FixtureLib::F2), TRUE);

		$this->joinAsProducer($eShop, $this->eStructure);

		return $eShop;

	}

	private function createCatalog(): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue étal '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		\catalog\CatalogLib::create($eCatalog);
		// CatalogLib::getByStructure() passe par le cache par structure de CatalogCrud : vidé pour voir le catalogue créé
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	private function getOwnRange(): Range {

		$eRange = new Range([
			'shop' => $this->getJoinedShop(),
			'structure' => $this->eStructure,
			'catalog' => $this->createCatalog(),
			'status' => Range::MANUAL,
			'cDate' => new \Collection()
		]);

		// Sans build() : il jugerait le catalogue et les dates à rattacher que poste le formulaire ; le test pose une gamme sans date, que l'API doit lire telle quelle
		RangeLib::create($eRange);

		// La boutique est une ligne de l'autre structure : la gamme la porte par son seul identifiant
		return Range::model()
			->select(Range::model()->getProperties())
			->whereId($eRange['id'])
			->get();

	}

	public function testRead(): void {

		$eRange = $this->getOwnRange();
		$this->assertTrue($eRange->notEmpty(), 'le rattachement du décor n\'a pas été écrit');

		$response = $this->callApi('GET', 'shopRange/{id}', get: ['id' => $eRange['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eRange['id'], $response['body']['id']);

	}

	public function testCreate(): void {

		$eShop = $this->getJoinedShop();
		$this->createCatalog();

		$cCatalog = \catalog\CatalogLib::getForRange($this->eStructure, $eShop);

		$this->assertTrue($cCatalog->notEmpty(), 'aucun catalogue disponible pour le rattachement');

		$eCatalog = $cCatalog->first();

		$response = $this->callApi('POST', 'shopRange', [
			'shop' => $eShop['id'],
			'catalog' => $eCatalog['id'],
			'status' => Range::MANUAL,
			'datesList' => []
		]);

		$this->assertEquals(201, $response['status']);
		$this->assertEquals($eCatalog['id'], $response['body']['catalog']);
		$this->assertEquals($eShop['id'], $response['body']['shop']);

	}

	/** On ne pose ses produits que sur un étal que l'on a rejoint. */
	public function testCreateOnNonJoinedShop(): void {

		$eShopForeign = $this->createShop(\structure\StructureLib::getById(\structure\FixtureLib::F2), TRUE);

		$this->assertFalse(in_array($eShopForeign['id'], ShopLib::getVisibleIdsByStructure($this->eStructure)), 'la boutique collective non rejointe est visible de la structure de référence');

		$response = $this->callApi('POST', 'shopRange', [
			'shop' => $eShopForeign['id'],
			'catalog' => 1,
			'status' => Range::MANUAL,
			'datesList' => []
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_shop', $response['body'][0]['code']);

	}

	/** Une boutique personnelle n'a pas d'étal partagé : le rattachement n'y a pas de sens. */
	public function testCreateOnPersonalShop(): void {

		$eShopPersonal = $this->createShop($this->eStructure, FALSE);

		$this->assertFalse($eShopPersonal['shared'], 'la boutique de la structure de référence est collective');

		$response = $this->callApi('POST', 'shopRange', [
			'shop' => $eShopPersonal['id'],
			'catalog' => 1,
			'status' => Range::MANUAL,
			'datesList' => []
		]);

		$this->assertEquals(404, $response['status']);

	}

	public function testUpdateStatus(): void {

		$eRange = $this->getOwnRange();

		$status = ($eRange['status'] === Range::MANUAL) ? Range::AUTO : Range::MANUAL;

		$response = $this->callApi('PUT', 'shopRange/{id}', [
			'properties' => ['status'],
			'status' => $status
		], get: ['id' => $eRange['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($status, $response['body']['status']);

	}

	public function testDelete(): void {

		$eRange = $this->getOwnRange();

		$response = $this->callApi('DELETE', 'shopRange/{id}', get: ['id' => $eRange['id']]);

		$this->assertEquals(200, $response['status']);

		$read = $this->callApi('GET', 'shopRange/{id}', get: ['id' => $eRange['id']]);

		$this->assertEquals(404, $read['status']);

	}

}
?>
