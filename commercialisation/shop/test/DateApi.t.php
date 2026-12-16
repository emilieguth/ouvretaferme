<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';
require_once __DIR__.'/ShareFixture.php';

/**
 * Test bout-en-bout de l'API publique shop\Date (commercialisation/shop/api/Date_0_1beta.a.php),
 * les dates de vente d'une boutique.
 *
 * Une date de vente appartient toujours à la structure qui tient la boutique. La structure de
 * référence en ouvre donc sur ses propres boutiques, et lit sans les écrire celles de la boutique
 * collective qu'elle a rejointe, tenue par la seconde structure du décor.
 *
 * Lancement : dev/test package=shop file=DateApi
 */
class DateApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;
	use ShareFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	/**
	 * Boutiques, points, catalogues, dates et participation vivent dans la base commune : tout se pose
	 * dans la transaction du test, la boutique collective chez la seconde structure du décor.
	 */
	private function createShop(\structure\Structure $eStructure, bool $shared, bool $hasPoint = FALSE): Shop {

		// Créée hors requête, avant que le premier appel n'ait posé l'utilisateur en ligne :
		// createdBy resterait nul, que la colonne refuse (cf ApiData::authorized())
		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique API '.uniqid(),
			'fqn' => 'test-api-date-'.uniqid(),
			'structure' => $eStructure,
			'type' => Shop::PRIVATE,
			'shared' => $shared,
			'hasPoint' => $hasPoint,
			'customDisplay' => Shop::LINE,
			'productInput' => Shop::PLUS_MINUS
		]);

		// La boutique est une ligne de sa structure, qui l'écrit et la relit
		return $this->inStructure($eStructure, function() use($eShop) {

			ShopLib::create($eShop);

			return Shop::model()
				->select(Shop::getSelection())
				->whereId($eShop['id'])
				->get();

		});

	}

	private function createCatalog(): void {

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue API '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		\catalog\CatalogLib::create($eCatalog);
		// CatalogLib::getByStructure() passe par le cache par structure de CatalogCrud : vidé pour voir le catalogue créé
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

	}

	/** Une date de la boutique, livrée dans dix jours. */
	private function createDate(Shop $eShop, string $status = Date::ACTIVE): Date {

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $eShop['structure'],
			'status' => $status,
			'orderStartAt' => date('Y-m-d H:i:s', \Clock::shift('+1 day')),
			'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift('+7 days')),
			'deliveryDate' => date('Y-m-d', \Clock::shift('+10 days')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		// La date est une ligne de la structure qui tient la boutique, qui l'écrit et la relit
		return $this->inStructure($eShop['structure'], function() use($eDate) {

			// Sans build() : il jugerait l'ordre des bornes de commande et la livraison que saisit le gérant ; le test les pose dans l'ordre, et éprouve ce qu'on fait de la date, pas sa saisie
			DateLib::create($eDate);

			return Date::model()
				->select(Date::getSelection())
				->whereId($eDate['id'])
				->get();

		});

	}

	/** Une boutique personnelle à points de retrait, avec un point et de quoi remplir un catalogue. */
	private function getOwnShop(): Shop {

		$eShop = $this->createShop($this->eStructure, FALSE, hasPoint: TRUE);

		$ePoint = new Point([
			'structure' => $this->eStructure,
			'name' => 'Point API '.uniqid(),
			'type' => Point::PLACE,
			'status' => Point::ACTIVE,
		]);

		// Sans build() : il jugerait le nom, le lieu, l'adresse et les créneaux que saisit le gérant ; le test pose un mode complet et éprouve son usage, pas sa saisie
		PointLib::create($ePoint);

		$this->createCatalog();

		return $eShop;

	}

	/** Une boutique collective de la seconde structure du décor, rejointe par la structure de référence, avec une date ouverte. */
	private function getJoinedShop(): Shop {

		$eShop = $this->createShop(\structure\StructureLib::getById(\structure\FixtureLib::F2), TRUE);

		$this->joinAsProducer($eShop, $this->eStructure);

		$this->createDate($eShop);

		return $eShop;

	}

	/** Une date close d'une boutique de la structure de référence. */
	private function getClosedDate(): Date {
		return $this->createDate($this->createShop($this->eStructure, FALSE), Date::CLOSED);
	}

	public function testList(): void {

		$this->createDate($this->createShop($this->eStructure, FALSE));

		$response = $this->callApi('GET', 'shopDateList', get: ['limit' => 5]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0);

	}

	public function testRead(): void {

		$eDate = $this->createDate($this->createShop($this->eStructure, FALSE));

		$this->assertTrue($eDate->notEmpty(), 'la date du décor n\'a pas été écrite');

		$response = $this->callApi('GET', 'shopDate/{id}', get: ['id' => $eDate['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('isOrderable', $response['body']));

	}

	/** Les dates de vente d'une boutique collective se lisent par les producteurs qui y vendent. */
	public function testReadJoinedShopDate(): void {

		$eShop = $this->getJoinedShop();

		$eDate = Date::model()
			->select('id')
			->whereShop($eShop)
			->get();

		$this->assertTrue($eDate->notEmpty(), 'la boutique rejointe n\'a aucune date');

		$response = $this->callApi('GET', 'shopDate/{id}', get: ['id' => $eDate['id']]);

		$this->assertEquals(200, $response['status']);

	}

	/** Mais ils ne s'écrivent pas : ouvrir les commandes est le geste de l'animateur. */
	public function testUpdateJoinedShopDateIsRefused(): void {

		$eShop = $this->getJoinedShop();

		$eDate = Date::model()
			->select('id')
			->whereShop($eShop)
			->whereStatus('!=', Date::CLOSED)
			->get();

		$this->assertTrue($eDate->notEmpty(), 'la boutique rejointe n\'a aucune date ouverte');

		$response = $this->callApi('PUT', 'shopDate/{id}', [
			'properties' => ['orderEndAt'],
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+10 days'))
		], get: ['id' => $eDate['id']]);

		$this->assertEquals(403, $response['status']);
		$this->assertEquals('accept_update', $response['body'][0]['code']);

	}

	/**
	 * Le jour d'une date qu'une distribution porte ne change que par la distribution : l'API passe par la même
	 * étape que la page (`Date::deliveryDate.distributed`), et le refus est dit au lieu d'un succès qui laisserait
	 * le jour en place. Une date sans distribution se déplace.
	 */
	public function testUpdateDistributedDayIsRefused(): void {

		$eShop = $this->createShop($this->eStructure, FALSE);
		$eDate = $this->createDate($eShop);
		$eDateFree = $this->createDate($eShop);

		// Sans `build()` : une distribution naît du calendrier d'une AMAP, jamais d'un formulaire qui la décrit. Le
		// cas n'éprouve que `Date::deliveryDate.distributed`, qui lit la seule existence d'une distribution sur la date.
		\amap\DistributionLib::create(new \amap\Distribution([
			'amap' => $this->eStructure,
			'shopDate' => $eDate
		]));

		$deliveryDate = date('Y-m-d', \Clock::shift('+11 days'));

		$response = $this->callApi('PUT', 'shopDate/{id}', [
			'properties' => ['deliveryDate'],
			'deliveryDate' => $deliveryDate
		], get: ['id' => $eDate['id']]);

		$this->assertEquals(400, $response['status'], 'le jour d\'une date distribuée change par l\'API');
		$this->assertEquals('Date::deliveryDate.distributed', $response['body'][0]['code']);
		$this->assertEquals($eDate['deliveryDate'], DateLib::getById($eDate['id'])['deliveryDate'], 'le jour d\'une date distribuée est écrit');

		$response = $this->callApi('PUT', 'shopDate/{id}', [
			'properties' => ['deliveryDate'],
			'deliveryDate' => $deliveryDate
		], get: ['id' => $eDateFree['id']]);

		$this->assertEquals(200, $response['status'], 'le jour d\'une date libre ne change plus par l\'API');
		$this->assertEquals($deliveryDate, DateLib::getById($eDateFree['id'])['deliveryDate'], 'le jour d\'une date libre n\'est pas écrit');

	}

	/**
	 * Une date close ne veut plus être modifiée, même par la structure qui la tient : la règle est
	 * dans Date::acceptUpdate(), et c'est ModuleApi::update() qui l'appelle. Rien dans la ressource
	 * ne la répète, ce test vérifie donc que la chaîne fonctionne de bout en bout.
	 */
	public function testUpdateClosedDateIsRefused(): void {

		$eDate = $this->getClosedDate();

		$this->assertTrue($eDate->notEmpty(), 'la date close du décor n\'a pas été écrite');

		$response = $this->callApi('PUT', 'shopDate/{id}', [
			'properties' => ['orderEndAt'],
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+10 days'))
		], get: ['id' => $eDate['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('accept_update', $response['body'][0]['code']);

	}

	/**
	 * Le partage des rôles entre les deux familles de méthodes : acceptWrite() ne parle que de l'état
	 * de la date, canWrite() que des droits du demandeur. Les trois verbes d'écriture héritent du
	 * premier, et la création est la seule à en être coupée, faute de statut sur un élément à naître.
	 */
	public function testAcceptWrite(): void {

		$eDateClosed = $this->getClosedDate();

		$this->assertTrue($eDateClosed->notEmpty(), 'la date close du décor n\'a pas été écrite');

		$this->assertFalse($eDateClosed->acceptWrite());
		$this->assertFalse($eDateClosed->acceptUpdate());
		$this->assertFalse($eDateClosed->acceptDelete());

		// Datée : acceptDelete() distingue désormais les deux, la ligne En continu ne se supprime pas
		$eDateActive = $this->createDate($this->createShop($this->eStructure, FALSE));

		$this->assertTrue($eDateActive->notEmpty(), 'aucune date de vente datée et active sur la structure de référence');

		$this->assertTrue($eDateActive->acceptWrite());
		$this->assertTrue($eDateActive->acceptUpdate());
		$this->assertTrue($eDateActive->acceptDelete());
		$this->assertTrue($eDateActive->acceptCopy(), 'une date datée se copie');

		// Une date à naître n'a pas de statut : acceptCreate() ne doit pas aller le chercher
		$this->assertTrue(new Date(['structure' => $this->eStructure])->acceptCreate());

	}

	/**
	 * La ligne En continu porte les commandes de toute la boutique et rien ne la recrée à
	 * l'identique : elle s'écrit et se ferme, elle ne se supprime pas.
	 */
	public function testContinuousIsNotDeletable(): void {

		$eShop = $this->createEmptyShop();

		$response = $this->callApi('POST', 'shopDate', [
			'shop' => $eShop['id'],
			'source' => 'date-catalog',
			'catalogs' => $this->getCatalogIds($eShop),
			'continuous' => TRUE
		]);

		$this->assertEquals(201, $response['status']);

		$eDate = Date::model()
			->select(Date::getSelection())
			->whereId($response['body']['id'])
			->get();

		$this->assertEquals(NULL, $eDate['deliveryDate']);

		$this->assertTrue($eDate->acceptWrite(), 'la ligne En continu se paramètre');
		$this->assertTrue($eDate->acceptUpdate());
		$this->assertFalse($eDate->acceptDelete(), 'la ligne En continu ne se supprime pas');
		$this->assertFalse($eDate->acceptCopy(), 'la ligne En continu ne se copie pas : elle n\'a pas de date à partir de laquelle compter');

	}

	/**
	 * Les gardes d'affichage de Date.u.php sont passées de canWrite() à assertWrite()/assertUpdate(),
	 * qui posent la même question en deux morceaux. Ce test n'éprouve pas le résultat, qui dépend d'un
	 * membre connecté que l'API n'a pas, mais que le rendu traverse bien les nouvelles méthodes.
	 */
	public function testMenuRendering(): void {

		$eDate = $this->getClosedDate();

		$eShop = ShopLib::getById($eDate['shop']);

		$html = new DateUi()->getMenu($this->eStructure, $eShop, $eDate, 0, FALSE);

		$this->assertTrue(is_string($html));
		$this->assertFalse(str_contains($html, 'doUpdateStatus'), 'la roue propose de mettre en ligne sans membre connecté');

	}

	public function testCreate(): void {

		$eShop = $this->getOwnShop();
		$this->assertTrue($eShop->notEmpty(), 'aucune boutique personnelle exploitable');

		$cCatalog = \catalog\CatalogLib::getForShop($eShop, $eShop['type']);

		$body = [
			'shop' => $eShop['id'],
			'source' => 'date-catalog',
			'catalogs' => [$cCatalog->first()['id']],
			'orderStartAt' => date('Y-m-d H:i:s'),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+7 days')),
			'deliveryDate' => date('Y-m-d', strtotime('+10 days'))
		];

		if($eShop['hasPoint']) {

			$cPoint = Point::model()
				->select('id')
				->whereStructure($this->eStructure)
				->whereStatus(Point::ACTIVE)
				->getCollection(0, 1);

			$this->assertTrue($cPoint->notEmpty(), 'le point du décor n\'a pas été écrit');

			$body['points'] = $cPoint->getIds();

		}

		$response = $this->callApi('POST', 'shopDate', $body);

		$this->assertEquals(201, $response['status']);
		$this->assertEquals($eShop['id'], $response['body']['shop']);
		$this->assertEquals(Date::ACTIVE, $response['body']['status']);

	}

	/** Le mode produit par produit lit les quantités dans $_POST : l'API le refuse plutôt que de l'ignorer. */
	public function testCreateDirectSourceIsRefused(): void {

		$eShop = $this->getOwnShop();

		$response = $this->callApi('POST', 'shopDate', [
			'shop' => $eShop['id'],
			'source' => 'date-direct',
			'catalogs' => [],
			'orderStartAt' => date('Y-m-d H:i:s'),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+7 days')),
			'deliveryDate' => date('Y-m-d', strtotime('+10 days'))
		]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('source_not_allowed', $response['body'][0]['code']);

	}

	/** Une date de vente ne s'ouvre que sur une boutique que l'on possède. */
	public function testCreateOnJoinedShopIsRefused(): void {

		$eShop = $this->getJoinedShop();

		$response = $this->callApi('POST', 'shopDate', [
			'shop' => $eShop['id'],
			'source' => 'date-catalog',
			'catalogs' => [],
			'orderStartAt' => date('Y-m-d H:i:s'),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+7 days')),
			'deliveryDate' => date('Y-m-d', strtotime('+10 days'))
		]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_shop', $response['body'][0]['code']);

	}

	/**
	 * Une boutique neuve, sans aucune date de vente, et un catalogue pour la remplir : les tests de la
	 * ligne En continu ont besoin de partir d'une boutique qui n'en porte pas.
	 */
	private function createEmptyShop(): Shop {

		$this->createCatalog();

		return $this->createShop($this->eStructure, FALSE);

	}

	private function getCatalogIds(Shop $eShop): array {

		$cCatalog = \catalog\CatalogLib::getForShop($eShop, $eShop['type']);

		if($cCatalog->empty()) {
			throw new \Exception('Le catalogue du décor n\'a pas été écrit : la ligne En continu ne peut pas se monter');
		}

		return [$cCatalog->first()['id']];

	}

	/**
	 * La ligne En continu se demande par 'continuous', et non plus en omettant les dates : avant le
	 * 2026-09-12 c'est le mode de la boutique qui en décidait.
	 */
	public function testCreateContinuous(): void {

		$eShop = $this->createEmptyShop();

		$response = $this->callApi('POST', 'shopDate', [
			'shop' => $eShop['id'],
			'source' => 'date-catalog',
			'catalogs' => $this->getCatalogIds($eShop),
			'continuous' => TRUE
		]);

		$this->assertEquals(201, $response['status']);
		$this->assertEquals(NULL, $response['body']['deliveryDate']);
		$this->assertEquals(NULL, $response['body']['orderStartAt']);
		$this->assertEquals(NULL, $response['body']['orderEndAt']);

	}

	/**
	 * Sans 'continuous', les trois clés de date redeviennent exigibles : c'est la rupture assumée du
	 * lot, et elle doit se voir plutôt que de créer une ligne En continu par mégarde.
	 */
	public function testCreateWithoutContinuousStillRequiresDates(): void {

		$eShop = $this->createEmptyShop();

		$response = $this->callApi('POST', 'shopDate', [
			'shop' => $eShop['id'],
			'source' => 'date-catalog',
			'catalogs' => $this->getCatalogIds($eShop)
		]);

		$this->assertEquals(400, $response['status']);

		$codes = array_column($response['body'], 'code');

		foreach(['Date::deliveryDate.missing', 'Date::orderStartAt.missing', 'Date::orderEndAt.missing'] as $code) {
			$this->assertTrue(in_array($code, $codes), 'le corps sans date remonte '.$code.', trouvé : '.implode(', ', $codes));
		}

	}

	/** Une boutique ne vend En continu que d'une seule façon : la seconde ligne est refusée. */
	public function testCreateSecondContinuousIsRefused(): void {

		$eShop = $this->createEmptyShop();

		$body = [
			'shop' => $eShop['id'],
			'source' => 'date-catalog',
			'catalogs' => $this->getCatalogIds($eShop),
			'continuous' => TRUE
		];

		$this->assertEquals(201, $this->callApi('POST', 'shopDate', $body)['status']);

		$response = $this->callApi('POST', 'shopDate', $body);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Date::continuous.unique', $response['body'][0]['code']);

	}

}
?>
