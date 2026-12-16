<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Test bout-en-bout de l'API publique shop\Point (commercialisation/shop/api/Point_0_1beta.a.php),
 * les points de retrait, via \ApiRoute::run() (cf \dev\ApiTest).
 *
 * Lancement : dev/test package=shop file=PointApi
 */
class PointApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new PointModel();
	}

	/** Les points vivent dans la base commune : ils se posent dans la transaction du test. */
	private function createPoint(\structure\Structure $eStructure, string $type = Point::PLACE): Point {

		$ePoint = new Point([
			'structure' => $eStructure,
			'name' => 'Point API '.uniqid(),
			'type' => $type,
			'mode' => match($type) {
				Point::PLACE => NULL,
				Point::HOME => Point::TOUR
			},
			'status' => Point::ACTIVE,
		]);

		// Le point est une ligne de sa structure, qui l'écrit et le relit
		return $this->inStructure($eStructure, function() use($ePoint) {

			// Sans build() : il jugerait le nom, le lieu, l'adresse et les créneaux que saisit le gérant ; le test pose un mode complet et éprouve son usage, pas sa saisie
			PointLib::create($ePoint);

			return Point::model()
				->select(Point::getSelection())
				->whereId($ePoint['id'])
				->get();

		});

	}

	private function getPoint(): Point {
		return $this->createPoint($this->eStructure);
	}

	/**
	 * La règle que l'écran et l'API partagent désormais (PointLib::acceptTypeAndMode()). Les couples
	 * refusés comptent autant que les couples acceptés : la garde de point.p.php instanciait son
	 * exception sans la lever, et ne refusait donc rien.
	 */
	public function testAcceptTypeAndMode(): void {

		$this->assertTrue(PointLib::acceptTypeAndMode(Point::PLACE, NULL));
		$this->assertTrue(PointLib::acceptTypeAndMode(Point::HOME, Point::TOUR));
		$this->assertTrue(PointLib::acceptTypeAndMode(Point::HOME, Point::SHIPPING));

		$this->assertFalse(PointLib::acceptTypeAndMode(Point::PLACE, Point::TOUR));
		$this->assertFalse(PointLib::acceptTypeAndMode(Point::PLACE, Point::SHIPPING));
		$this->assertFalse(PointLib::acceptTypeAndMode(Point::HOME, NULL));
		$this->assertFalse(PointLib::acceptTypeAndMode(NULL, NULL));
		$this->assertFalse(PointLib::acceptTypeAndMode('garage', NULL));

	}

	public function testList(): void {

		$this->getPoint();

		$response = $this->callApi('GET', 'pointList');

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue($response['body']['count'] > 0);

	}

	/** Les moyens de paiement et le lieu sortent, la structure propriétaire non : elle est celle du jeton. */
	public function testListFields(): void {

		$this->getPoint();

		$response = $this->callApi('GET', 'pointList', get: ['limit' => 1]);

		$ePoint = $response['body']['list'][0];

		foreach(['id', 'name', 'type', 'status', 'paymentOffline'] as $field) {
			$this->assertTrue(array_key_exists($field, $ePoint), $field.' manquant');
		}

		$this->assertFalse(array_key_exists('structure', $ePoint));
		$this->assertFalse(array_key_exists('createdAt', $ePoint));

	}

	public function testListFilterType(): void {

		$ePoint = $this->createPoint($this->eStructure, Point::PLACE);
		$this->createPoint($this->eStructure, Point::HOME);

		$response = $this->callApi('GET', 'pointList', get: ['type' => Point::PLACE]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$ePoint['id']], array_column($response['body']['list'], 'id'), 'le filtre garde un point à domicile, ou écarte le point sur place');

		foreach($response['body']['list'] as $ePoint) {
			$this->assertEquals(Point::PLACE, $ePoint['type']);
		}

	}

	public function testRead(): void {

		$ePoint = $this->getPoint();

		$response = $this->callApi('GET', 'point/{id}', get: ['id' => $ePoint['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($ePoint['id'], $response['body']['id']);

	}

	/** Un point qui n'est pas à la structure du jeton n'existe pas pour elle. */
	public function testReadOtherStructure(): void {

		$ePointOther = $this->createPoint(\structure\StructureLib::getById(\structure\FixtureLib::F2));

		$this->assertTrue($ePointOther->notEmpty(), 'le point de la seconde structure n\'a pas été écrit');

		$response = $this->callApi('GET', 'point/{id}', get: ['id' => $ePointOther['id']]);

		$this->assertEquals(404, $response['status']);

	}

	public function testCreatePlace(): void {

		$response = $this->callApi('POST', 'point', [
			'type' => Point::PLACE,
			'name' => 'Point de test API',
			'description' => 'Créé par PointApiTest',
			'place' => 'Place du marché',
			'address' => '1 rue du Test, 63450 Tallende'
		]);

		$this->assertEquals(201, $response['status']);
		$this->assertEquals(Point::PLACE, $response['body']['type']);
		$this->assertEquals('Point de test API', $response['body']['name']);
		$this->assertEquals(Point::ACTIVE, $response['body']['status']);

	}

	public function testCreateHomeTour(): void {

		$response = $this->callApi('POST', 'point', [
			'type' => Point::HOME,
			'mode' => Point::TOUR,
			'name' => 'Tournée de test API',
			'zone' => 'Vallée de la Monne'
		]);

		$this->assertEquals(201, $response['status']);
		$this->assertEquals(Point::TOUR, $response['body']['mode']);

	}

	/** Une livraison à domicile sans mode ne dit pas si elle est expédiée ou tournée. */
	public function testCreateHomeWithoutMode(): void {

		$response = $this->callApi('POST', 'point', [
			'type' => Point::HOME,
			'name' => 'Sans mode'
		]);

		// la cohérence du couple est portée par Point::acceptCreate(), que le socle relaie
		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_create', $response['body'][0]['code']);

	}

	public function testCreatePlaceWithMode(): void {

		$response = $this->callApi('POST', 'point', [
			'type' => Point::PLACE,
			'mode' => Point::TOUR,
			'name' => 'Sur place avec mode',
			'description' => 'Refusé avant toute construction',
			'place' => 'Ici',
			'address' => 'Là'
		]);

		// la cohérence du couple est portée par Point::acceptCreate(), que le socle relaie
		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_create', $response['body'][0]['code']);

	}

	public function testCreateUnknownType(): void {

		$response = $this->callApi('POST', 'point', [
			'type' => 'garage',
			'name' => 'Type inventé'
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('invalid_type', $response['body'][0]['code']);

	}

	public function testUpdate(): void {

		$ePoint = $this->getPoint();

		$this->assertTrue($ePoint->notEmpty(), 'le point du décor n\'a pas été écrit');

		$response = $this->callApi('PUT', 'point/{id}', [
			'properties' => ['name'],
			'name' => 'Nom modifié par API'
		], get: ['id' => $ePoint['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals('Nom modifié par API', $response['body']['name']);

	}

	public function testDelete(): void {

		$create = $this->callApi('POST', 'point', [
			'type' => Point::PLACE,
			'name' => 'Point à supprimer',
			'description' => 'Créé puis supprimé par PointApiTest',
			'place' => 'Nulle part',
			'address' => 'Nulle part'
		]);

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('DELETE', 'point/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);

		$read = $this->callApi('GET', 'point/{id}', get: ['id' => $create['body']['id']]);

		$this->assertEquals(404, $read['status']);

	}

}
?>
