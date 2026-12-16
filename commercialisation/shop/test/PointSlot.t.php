<?php
namespace shop;

/**
 * Le créneau d'un point de retrait d'AMAP, `slotStart` et `slotEnd` (chantier AMAP, lot E1).
 *
 * Ce qui s'y prouve :
 * 1. `Point::acceptSlot()`, le seul endroit qui dise « point sur place d'une AMAP » : vrai sur un
 *    point sur place de l'AMAP, faux sur sa tournée et sur un point sur place d'une ferme ;
 * 2. les deux listes de propriétés du Lib portent le créneau là où `acceptSlot()` le dit, et jamais
 *    pour l'API, même sur le point de l'AMAP : `ModuleApi::convertProperties()` exigerait sinon les
 *    deux clés de toute requête existante. Les listes sont appelées comme le cadriciel les appelle,
 *    par `->call()` sur la page ou sur l'API, qui déplace la portée de classe de la closure : un
 *    `self::` écrit dedans y désignerait la page, et lèverait sur tous les points ;
 * 3. `build()` refuse une borne seule et une fin qui ne suit pas le début, accepte deux bornes
 *    vides, et chaque refus a son message dans `shop/ui/Alert.u.php` ;
 * 4. une heure de début mal formée ne rend qu'un refus, le sien : `skipIfInvalid()` empêche
 *    `slotEnd` d'y ajouter un faux refus `paired` ;
 * 5. les écrans (planche E1, `e1-point` et `e1-points`) : le groupe « Créneau » paraît dans les deux
 *    panneaux d'un point sur place d'AMAP et nulle part ailleurs ; la liste d'une AMAP ne montre que
 *    ses points de retrait, badge du créneau compris, et son état vide appelle l'ajout ; la liste
 *    d'une ferme garde ses deux colonnes ; le panneau de modification donne le créneau sans ses secondes ;
 * 6. `Point::acceptOptions()` (retour de recette du 2026-09-15, « Personnalisation » masquée pour une
 *    AMAP) : les paiements, le minimum de commande et les frais de livraison ne sont listés ni pour la
 *    page ni pour l'API sur un point d'AMAP, donc ni affichés dans le panneau ni écrits par un POST,
 *    et restent listés et affichés sur un point de ferme.
 *
 * Décor : l'AMAP et la ferme semées par `amap\AmapFixtureTest`. Les points sont construits en
 * mémoire ou créés par `PointLib::create()` dans la transaction de la méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=shop file=PointSlot
 */
class PointSlotTest extends \amap\AmapFixtureTest {

	public function setUp(): void {

		$this->forgetSeed();

		Point::model()->beginTransaction();

		// Le cas se joue chez l'AMAP, comme sa page de points, et un point de ferme s'écrit sous la sienne (`createPoint()`)
		$this->openStructure($this->getStructure($this->amap));

	}

	public function tearDown(): void {
		Point::model()->rollBack();
	}

	public function testAcceptSlot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertTrue($this->newPoint($this->amap, Point::PLACE)->acceptSlot(), 'un point sur place d\'une AMAP porte un créneau');
		$this->assertFalse($this->newPoint($this->amap, Point::HOME, Point::TOUR)->acceptSlot(), 'une tournée d\'AMAP n\'en porte pas');
		$this->assertFalse($this->newPoint($this->structureFirst, Point::PLACE)->acceptSlot(), 'un point sur place d\'une ferme n\'en porte pas');

	}

	public function testPropertiesCreate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$ePointAmap = $this->newPoint($this->amap, Point::PLACE);
		$ePointFarm = $this->newPoint($this->structureFirst, Point::PLACE);

		$this->assertEquals(['name', 'description', 'place', 'address', 'slotStart', 'slotEnd'], $this->callPage(PointLib::getPropertiesCreate(), $ePointAmap));
		$this->assertEquals(['name', 'description', 'place', 'address'], $this->callPage(PointLib::getPropertiesCreate(), $ePointFarm));
		$this->assertEquals(['name', 'description', 'place', 'address'], $this->callApi(PointLib::getPropertiesCreate('api'), $ePointAmap), 'l\'API ne reçoit pas le créneau');

	}

	/**
	 * Le point est relu comme `point.p.php` le relit, par `PointLib::getById()`, dont la sélection ne
	 * charge que l'id de la structure : la page lui pose la structure complète, et le test le fait de
	 * même. Sans elle, `acceptSlot()` lève sur `structure.type`.
	 */
	public function testPropertiesUpdate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$ePointAmap = $this->createPoint($this->amap, 'zzTest Salle des fêtes');
		$ePointFarm = $this->createPoint($this->structureFirst, 'zzTest Marché du jeudi');

		$this->assertTrue(in_array('slotEnd', $this->callPage(PointLib::getPropertiesUpdate(), $ePointAmap)), 'la modification d\'un point d\'AMAP porte le créneau');
		$this->assertFalse(in_array('slotStart', $this->callPage(PointLib::getPropertiesUpdate(), $ePointFarm)), 'la modification d\'un point de ferme ne le porte pas');
		$this->assertFalse(in_array('slotStart', $this->callApi(PointLib::getPropertiesUpdate('api'), $ePointAmap)), 'la modification par l\'API ne le porte pas, même sur un point d\'AMAP');

	}

	public function testBuildAcceptsBothOrNone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$ePoint, $failures] = $this->buildSlot('18:00', '19:30');

		$this->assertEquals([], $failures, 'un créneau de 18:00 à 19:30 passe');
		$this->assertEquals('18:00', substr($ePoint['slotStart'], 0, 5));
		$this->assertEquals('19:30', substr($ePoint['slotEnd'], 0, 5));

		[$ePoint, $failures] = $this->buildSlot('', '');

		$this->assertEquals([], $failures, 'un créneau vide passe');
		$this->assertEquals(NULL, $ePoint['slotStart']);
		$this->assertEquals(NULL, $ePoint['slotEnd']);

	}

	public function testBuildRefusesOneBound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		foreach([['18:00', ''], ['', '19:30']] as [$start, $end]) {

			[, $failures] = $this->buildSlot($start, $end);

			$this->assertEquals(['Point::slotEnd.paired'], array_column($failures, 0), 'une seule borne ('.$start.' / '.$end.') est refusée');
			$this->assertTrue(($failures[0][1] ?? NULL) !== NULL, 'le refus a son message');

		}

	}

	public function testBuildRefusesEndBeforeStart(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		foreach([['19:30', '18:00'], ['18:00', '18:00'], ['18:00', '18:00:00']] as [$start, $end]) {

			[, $failures] = $this->buildSlot($start, $end);

			$this->assertEquals(['Point::slotEnd.consistency'], array_column($failures, 0), 'un créneau de '.$start.' à '.$end.' est refusé');
			$this->assertTrue(($failures[0][1] ?? NULL) !== NULL, 'le refus a son message');

		}

	}

	public function testMalformedStartRendsOneFailure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $failures] = $this->buildSlot('25:00', '19:30');

		$this->assertEquals(['Point::slotStart.check'], array_column($failures, 0), 'un début mal formé ne rend que son propre refus');
		$this->assertTrue(($failures[0][1] ?? NULL) !== NULL, 'le refus a son message');

	}

	/**
	 * Une AMAP n'a que des points de retrait : la planche validée n'en montre pas d'autre, et la liste
	 * d'une AMAP n'affiche qu'eux. Une livraison à domicile y serait créée puis introuvable. Le refus est
	 * éprouvé par la page (`validate()`). L'API n'atteint plus `acceptCreate()` sur une AMAP : le jeton
	 * d'une AMAP y est refusé d'entrée (`Structure::acceptApiAccess()`, lot E2), ce que le test constate.
	 */
	public function testAmapRefusesHome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cases = [
			'tournée sur une AMAP' => [$this->newPoint($this->amap, Point::HOME, Point::TOUR), FALSE],
			'expédition sur une AMAP' => [$this->newPoint($this->amap, Point::HOME, Point::SHIPPING), FALSE],
			'point de retrait sur une AMAP' => [$this->newPoint($this->amap, Point::PLACE), TRUE],
			'tournée sur une ferme (témoin)' => [$this->newPoint($this->structureFirst, Point::HOME, Point::TOUR), TRUE],
		];

		foreach($cases as $case => [$ePoint, $expected]) {

			try {
				// Sous la structure du point, comme la page
				$this->inStructure($ePoint['structure'], fn() => $ePoint->validate('acceptCreate'));
				$this->assertTrue($expected, $case.' : acceptée par la page');
			} catch(\NotExpectedAction) {
				$this->assertFalse($expected, $case.' : refusée par la page');
			}

		}

		require_once LIME_DIRECTORY.'/framework/dev/test/Api.t.php';

		$tokenInitial = \api\ApiSetting::$devAccessToken;
		\api\ApiSetting::$devAccessToken = fn() => new \api\AccessToken(['client' => new \api\Client(['isOfficial' => FALSE]), 'reference' => $this->amap, 'user' => (\api\ApiSetting::$devAccessTokenUser)($this->amap)]);

		try {
			$response = $this->callApiRequest('POST', 'point', ['type' => Point::HOME, 'mode' => Point::TOUR, 'name' => 'zzTest tournée', 'zone' => 'Vaugneray']);
		} finally {
			\api\ApiSetting::$devAccessToken = $tokenInitial;
		}

		$this->assertEquals(403, $response['status'], 'l\'API refuse le jeton d\'une AMAP avant toute création');
		$this->assertEquals('structure_not_allowed', $response['body'][0]['code'] ?? NULL);

	}

	public function testPanelsShowSlotOnAmapPlaceOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$ePointAmap = $this->createPoint($this->amap, 'zzTest Salle des fêtes');
		$ePointFarm = $this->createPoint($this->structureFirst, 'zzTest Marché du jeudi');

		$cases = [
			'création sur une AMAP' => [new PointUi()->create($this->newPoint($this->amap, Point::PLACE))->body, TRUE],
			'modification sur une AMAP' => [new PointUi()->update($ePointAmap)->body, TRUE],
			// Le panneau d'un point de ferme se rend sous la ferme, comme sa page
			'création sur une ferme' => [$this->inStructure($ePointFarm['structure'], fn() => new PointUi()->create($this->newPoint($this->structureFirst, Point::PLACE))->body), FALSE],
			'modification sur une ferme' => [$this->inStructure($ePointFarm['structure'], fn() => new PointUi()->update($ePointFarm)->body), FALSE],
		];

		foreach($cases as $case => [$body, $expected]) {
			$this->assertEquals($expected, str_contains($body, 'data-wrapper="slotStart slotEnd"'), $case.' : groupe Créneau '.($expected ? 'attendu' : 'absent'));
		}

	}

	/**
	 * Le champ du créneau reçoit l'heure sans ses secondes (retour de recette du 2026-09-15) : la
	 * colonne `time` rend « 18:00:00 », que Firefox affiche avec ses secondes dans un `<input type="time">`.
	 * Le créneau est écrit par le Lib puis relu en base, pour éprouver la forme réelle de la colonne.
	 */
	public function testUpdatePanelShowsSlotWithoutSeconds(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$ePoint = $this->createPoint($this->amap, 'zzTest Salle des fêtes');
		$ePoint['slotStart'] = '18:00';
		$ePoint['slotEnd'] = '19:30';

		PointLib::update($ePoint, ['slotStart', 'slotEnd']);

		$ePointRead = $this->readPoint($ePoint['id']);

		$this->assertEquals('18:00:00', $ePointRead['slotStart'], 'la base rend les secondes, sans quoi ce test ne prouverait rien');

		$body = new PointUi()->update($ePointRead)->body;

		$this->assertTrue(str_contains($body, 'name="slotStart" type="time" value="18:00"'), 'le début du créneau en heures et minutes');
		$this->assertTrue(str_contains($body, 'name="slotEnd" type="time" value="19:30"'), 'la fin du créneau en heures et minutes');
		$this->assertEquals(0, preg_match('/type="time" value="\d{2}:\d{2}:\d{2}"/', $body), 'aucune heure du panneau ne porte de secondes');

		$ePointEmpty = $this->createPoint($this->amap, 'zzTest Salle sans créneau');
		$bodyEmpty = new PointUi()->update($ePointEmpty)->body;

		$this->assertTrue(str_contains($bodyEmpty, 'name="slotStart" type="time"/>'), 'sans créneau, le champ du début reste vide');
		$this->assertTrue(str_contains($bodyEmpty, 'name="slotEnd" type="time"/>'), 'sans créneau, le champ de la fin reste vide');

	}

	/**
	 * Le point de l'AMAP est celui de la fixture et non le 3719 de la base de dev, qu'aucune fixture ne
	 * garantit : la closure y est appelée comme le cadriciel l'appelle, pour la page et pour l'API.
	 */
	public function testPropertiesUpdateOptions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$options = ['orderMin', 'shipping', 'shippingUntil', 'paymentOffline', 'paymentTransfer', 'paymentWallet', 'paymentCard'];

		$ePointAmap = $this->createPoint($this->amap, 'zzTest Salle des fêtes');
		$ePointFarm = $this->createPoint($this->structureFirst, 'zzTest Marché du jeudi');

		$this->assertFalse($ePointAmap->acceptOptions(), 'un point d\'AMAP n\'a pas de personnalisation');
		$this->assertTrue($ePointFarm->acceptOptions(), 'un point de ferme en a une');

		$this->assertEquals([], array_intersect($options, $this->callPage(PointLib::getPropertiesUpdate(), $ePointAmap)), 'la page ne construit aucune option sur un point d\'AMAP');
		$this->assertEquals([], array_intersect($options, $this->callApi(PointLib::getPropertiesUpdate('api'), $ePointAmap)), 'l\'API non plus');

		$this->assertEquals(['orderMin', 'shipping', 'shippingUntil', 'paymentOffline', 'paymentTransfer', 'paymentWallet', 'name', 'description', 'place', 'address'], $this->callApi(PointLib::getPropertiesUpdate('api'), $ePointFarm), 'un point de ferme garde la liste actuelle (témoin)');

		$bodyAmap = new PointUi()->update($ePointAmap)->body;
		$bodyFarm = new PointUi()->update($ePointFarm)->body;

		$this->assertFalse(str_contains($bodyAmap, 'name="orderMin"'), 'le panneau d\'un point d\'AMAP porte les champs de la personnalisation');
		$this->assertTrue(str_contains($bodyFarm, 'name="orderMin"'), 'le panneau d\'un point de ferme les garde (témoin)');

	}

	/**
	 * Le POST de la page est rejoué comme `ModulePage::doUpdate()` le fait, liste de la page puis
	 * `build()` puis `PointLib::update()`, et n'écrit aucune option sur un point d'AMAP. L'API ne peut
	 * pas en écrire non plus : le jeton d'une AMAP y est refusé d'entrée (`Structure::acceptApiAccess()`,
	 * lot E2), et sa liste reste vide d'options par `testPropertiesUpdateOptions`.
	 */
	public function testAmapPostDoesNotWriteOptions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$ePoint = $this->createPoint($this->amap, 'zzTest Salle des fêtes');

		$input = [
			'name' => 'zzTest Salle modifiée',
			'description' => '',
			'place' => 'zzTest Salle des fêtes',
			'address' => '1 place de la Mairie',
			'slotStart' => '',
			'slotEnd' => '',
			'orderMin' => '50',
			'shipping' => '4',
			'shippingUntil' => '80',
			'paymentOffline' => '1',
			'paymentTransfer' => '1',
		];

		$properties = $this->callPage(PointLib::getPropertiesUpdate(), $ePoint);

		$fw = new \FailWatch();

		$ePoint->build($properties, $input, new \PropertyList('update'));

		$this->assertEquals([], $fw->format(), 'le POST de la page passe');

		PointLib::update($ePoint, $properties);

		$ePointRead = $this->readPoint($ePoint['id']);

		$this->assertEquals('zzTest Salle modifiée', $ePointRead['name'], 'le POST de la page écrit bien, sans quoi les options restées vides ne prouveraient rien');

		foreach(['orderMin', 'shipping', 'shippingUntil', 'paymentOffline', 'paymentTransfer'] as $property) {
			$this->assertEquals(NULL, $ePointRead[$property], 'la page n\'écrit pas '.$property.' sur un point d\'AMAP');
		}

		require_once LIME_DIRECTORY.'/framework/dev/test/Api.t.php';

		$tokenInitial = \api\ApiSetting::$devAccessToken;
		\api\ApiSetting::$devAccessToken = fn() => new \api\AccessToken(['client' => new \api\Client(['isOfficial' => FALSE]), 'reference' => $this->amap, 'user' => (\api\ApiSetting::$devAccessTokenUser)($this->amap)]);

		try {
			$response = $this->callApiRequest('PUT', 'point/{id}', ['properties' => ['orderMin'], 'orderMin' => 50], ['id' => $ePoint['id']]);
		} finally {
			\api\ApiSetting::$devAccessToken = $tokenInitial;
		}

		$this->assertEquals(403, $response['status'], 'l\'API refuse le jeton d\'une AMAP');
		$this->assertEquals('structure_not_allowed', $response['body'][0]['code'] ?? NULL);

		$this->assertEquals(NULL, $this->readPoint($ePoint['id'])['orderMin'], 'en base, le minimum reste vide');

	}

	public function testAmapListShowsPlacesAndSlot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = \structure\StructureLib::getById($this->amap);

		$empty = new PointUi()->getList($eStructureAmap, new \Collection());

		// La classe dit la sorte du bloc, une liste vide et non un appel à agir (règle du 07/12)
		$this->assertTrue(str_contains($empty, 'util-block-empty'), 'une AMAP sans point n\'affiche pas l\'état vide');
		$this->assertTrue(str_contains($empty, 'type=place'), 'le bouton de l\'état vide crée un point de retrait');

		$ePoint = $this->createPoint($this->amap, 'zzTest Salle des fêtes');
		$ePoint['slotStart'] = '18:00:00';
		$ePoint['slotEnd'] = '19:30:00';
		$ePoint['upcomingDistributions'] = 0;
		$ePoint['isDefault'] = TRUE;
		$ePoint['ePointDefaultNext'] = new Point();

		$list = new PointUi()->getList($eStructureAmap, new \Collection([Point::PLACE => new \Collection([$ePoint['id'] => $ePoint])]));

		$this->assertTrue(str_contains($list, '18:00') and str_contains($list, '18:00:00') === FALSE, 'le badge du créneau, en heures et minutes');
		$this->assertFalse(str_contains($list, 'util-block-empty'), 'une AMAP avec un point n\'affiche pas l\'état vide');

		$farm = new PointUi()->getList(\structure\StructureLib::getById($this->structureFirst), new \Collection());

		$this->assertTrue($farm !== $empty, 'une ferme garde ses deux colonnes');

	}

	/**
	 * Le chemin de `dev\\ApiTest::callApi()`, sur la structure du jeton posé par l'appelant : la classe
	 * hérite de la fixture AMAP et ne peut pas hériter aussi de `ApiTest`, qui porte la méthode.
	 */
	private function callApiRequest(string $method, string $route, array $body, array $get = []): array {

		$routeProperty = new \ReflectionProperty(\Route::class, 'requestMethod');
		$routeProperty->setValue(NULL, $method);

		$_GET = $get;

		// Le statut se pose comme Action::setStatusCode() : http_response_code() est sans effet après header('HTTP/…')
		header('HTTP/1.0 200 OK');

		\dev\ApiTestInput::set(json_encode($body));

		try {
			\ApiRoute::run('0.1beta', $route);
			return ['status' => http_response_code(), 'body' => NULL];
		} catch(\JsonAction $action) {
			return ['status' => http_response_code(), 'body' => new \ReflectionProperty($action, 'data')->getValue($action)];
		} finally {
			\dev\ApiTestInput::restore();
		}

	}

	/** Sous la structure du point, comme la page qui le sert. */
	private function callPage(\Closure $properties, Point $ePoint): array {
		return $this->inStructure($ePoint['structure'], fn() => $properties->call(new PointPage(), $ePoint));
	}

	private function callApi(\Closure $properties, Point $ePoint): array {
		return $this->inStructure($ePoint['structure'], fn() => $properties->call(new Point_0_1betaApi(), $ePoint));
	}

	private function newPoint(int $structure, string $type, ?string $mode = NULL): Point {

		return new Point([
			'structure' => \structure\StructureLib::getById($structure),
			'type' => $type,
			'mode' => $mode,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

	}

	private function createPoint(int $structure, string $name): Point {

		$ePoint = $this->newPoint($structure, Point::PLACE);
		$ePoint['name'] = $name;

		$fw = new \FailWatch();

		// Le point est une ligne de sa structure, l'AMAP ou la ferme, qui l'écrit et le relit
		return $this->inStructure($ePoint['structure'], function() use($ePoint, $fw, $name) {

			PointLib::create($ePoint);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du point '.$name.' refusée : '.json_encode($fw->get())));

			return $this->readPoint($ePoint['id']);

		});

	}

	private function readPoint(int $id): Point {

		$ePointRead = PointLib::getById($id);
		$ePointRead['structure'] = \structure\StructureLib::getById($ePointRead['structure']['id']);
		$ePointRead['hasCardPartner'] = ShopLib::hasCardPartner($ePointRead['structure']);

		return $ePointRead;

	}

	/**
	 * @return array{Point, array} le point construit, et chaque refus [nom, message, wrapper] dans l'ordre, doublons compris
	 */
	private function buildSlot(string $start, string $end): array {

		$ePoint = $this->newPoint($this->amap, Point::PLACE);

		$fw = new \FailWatch();

		$ePoint->build(['slotStart', 'slotEnd'], ['slotStart' => $start, 'slotEnd' => $end], new \PropertyList('create'));

		return [$ePoint, $fw->format()];

	}

}
?>
