<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Les gestes groupés sur des livraisons choisies (point 15 du lot 7) : shop/date:updateOrderCollection,
 * updateCatalogsCollection et leurs écritures, doDeleteCollection. S'y ajoute updateCatalogs, le même
 * panneau des catalogues pour une seule livraison, qu'ouvre le bouton de la ligne En continu.
 *
 * Les dates arrivent en `ids[]`. Ce fichier prouve ce que la page doit refuser d'elle-même, parce que
 * les ids se postent à la main : une date d'une structure qu'on ne gère pas, des dates de deux
 * boutiques, une livraison close, la ligne En continu pour la fenêtre et la suppression, une boutique
 * partagée pour les catalogues, une livraison qui porte des ventes pour la suppression. Chaque refus
 * laisse la base telle quelle.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Les écritures du Lib ouvrent leur
 * propre transaction, que le compteur imbrique dans celle du test.
 *
 * Lancement : dev/test package=shop file=DateBatch
 */
class DateBatchTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function testOrderPanelPrefillsCommonWindow(): void {

		$eShop = $this->createShop();

		$eDateTuesday = $this->createDate($eShop, 2, 1);
		$eDateFriday = $this->createDate($eShop, 5, 1);
		$eDateFridayOther = $this->createDate($eShop, 5, 2, orderStartDays: 5, orderEndHour: '12:00');

		[$action, $data] = $this->runPage('updateOrderCollection', 'GET', ['ids' => [$eDateTuesday['id'], $eDateFriday['id'], $eDateFridayOther['id']]]);

		$this->assertEquals(\ViewAction::class, get_class($action), 'le panneau de la fenêtre ne s\'ouvre pas');

		$this->assertEquals([2, 5], array_keys($data->windows), 'un bloc par jour de semaine des livraisons choisies, dans l\'ordre');

		$this->assertEquals([
			'orderStartDays' => 3,
			'orderStartHour' => '08:00',
			'orderEndDays' => 1,
			'orderEndHour' => '23:59',
			'orderStartWeekday' => 6,
			'orderEndWeekday' => 1
		], $data->windows[2], 'le mardi seul garde sa fenêtre');

		$this->assertEquals([
			'orderStartDays' => NULL,
			'orderStartHour' => '08:00',
			'orderEndDays' => 1,
			'orderEndHour' => NULL,
			'orderStartWeekday' => NULL,
			'orderEndWeekday' => 4
		], $data->windows[5], 'ce que les vendredis ne partagent pas est vide, le reste est prérempli');

		$panel = new DateUi()->updateOrderCollection($data->c, $data->windows);

		$this->assertEquals(3, substr_count($panel->body, 'name="ids[]"'), 'une date postée par livraison choisie');

	}

	public function testUpdateOrderCollection(): void {

		$eShop = $this->createShop();

		$cDate = new \Collection([
			$this->createDate($eShop, 2, 1),
			$this->createDate($eShop, 2, 2),
			$this->createDate($eShop, 5, 1)
		]);

		$action = $this->runPage('doUpdateOrderCollection', 'POST', [
			'ids' => $cDate->getIds(),
			'orderStartDays' => [2 => '4', 5 => '2'],
			'orderStartHour' => [2 => '09:00', 5 => '10:00'],
			'orderEndDays' => [2 => '2', 5 => '0'],
			'orderEndHour' => [2 => '18:00', 5 => '07:00']
		])[0];

		$this->assertEquals(\ReloadAction::class, get_class($action), 'la fenêtre n\'a pas été acceptée');

		foreach($this->readDates($cDate) as $eDate) {

			$weekday = (int)date('N', strtotime($eDate['deliveryDate']));

			[$startAt, $endAt] = match($weekday) {
				2 => ['-4 days 09:00', '-2 days 18:00'],
				5 => ['-2 days 10:00', 'today 07:00']
			};

			$this->assertEquals(date('Y-m-d H:i:s', strtotime($eDate['deliveryDate'].' '.$startAt)), $eDate['orderStartAt'], 'ouverture de la livraison du '.$eDate['deliveryDate']);
			$this->assertEquals(date('Y-m-d H:i:s', strtotime($eDate['deliveryDate'].' '.$endAt)), $eDate['orderEndAt'], 'fermeture de la livraison du '.$eDate['deliveryDate']);

		}

	}

	/** Fail::log() ne dédoublonne pas : deux mardis faux donneraient deux fois le même message sous la même rangée. */
	public function testOrderErrorOncePerWeekday(): void {

		$eShop = $this->createShop();

		$cDate = new \Collection([
			$this->createDate($eShop, 2, 1),
			$this->createDate($eShop, 2, 2),
			$this->createDate($eShop, 5, 1)
		]);

		DateLib::prepareShopCollection($cDate);

		$fw = new \FailWatch();

		DateLib::prepareOrderCollection($cDate, [
			'orderStartDays' => [2 => '3', 5 => '3'],
			'orderStartHour' => [2 => '08:00', 5 => '08:00'],
			'orderEndDays' => [2 => '1', 5 => '1'],
			'orderEndHour' => [2 => '', 5 => '23:59']
		]);

		$this->assertEquals([['Date::orderEndAt.required', 'orderEndHour[2]']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'l\'erreur de fenêtre n\'est pas une, ou pas sous le mardi');

		$cDateBefore = $this->readDates($cDate);

		$action = $this->runPage('doUpdateOrderCollection', 'POST', [
			'ids' => $cDate->getIds(),
			'orderStartDays' => [2 => '1', 5 => '1'],
			'orderStartHour' => [2 => '10:00', 5 => '10:00'],
			'orderEndDays' => [2 => '1', 5 => '1'],
			'orderEndHour' => [2 => '09:00', 5 => '23:59']
		])[0];

		$this->assertEquals(\FailAction::class, get_class($action), 'une ouverture après la fermeture est acceptée');
		$this->assertEquals($cDateBefore->getArrayCopy(), $this->readDates($cDate)->getArrayCopy(), 'une fenêtre refusée pour le mardi a écrit le vendredi');

	}

	public function testUpdateCatalogsCollection(): void {

		$eShop = $this->createShop();
		$catalogs = $this->createCatalogIds($eShop);

		if($catalogs === NULL) {
			return;
		}

		$cDate = new \Collection([
			$this->createDate($eShop, 2, 1),
			$this->createDate($eShop, 5, 1)
		]);

		[$action, $data] = $this->runPage('updateCatalogsCollection', 'GET', ['ids' => $cDate->getIds()]);

		$this->assertEquals(\ViewAction::class, get_class($action), 'le panneau des catalogues ne s\'ouvre pas');
		$this->assertEquals([], $data->e['catalogs'], 'les catalogues communs aux livraisons sont préremplis');

		$action = $this->runPage('doUpdateCatalogsCollection', 'POST', ['ids' => $cDate->getIds(), 'catalogs' => $catalogs])[0];

		$this->assertEquals(\ReloadAction::class, get_class($action), 'les catalogues n\'ont pas été acceptés');

		foreach($this->readDates($cDate) as $eDate) {
			$this->assertEquals($catalogs, $eDate['catalogs'], 'catalogues de la livraison du '.$eDate['deliveryDate']);
		}

		$eDateOther = $this->createDate($eShop, 3, 1);

		$data = $this->runPage('updateCatalogsCollection', 'GET', ['ids' => [...$cDate->getIds(), $eDateOther['id']]])[1];

		$this->assertEquals(NULL, $data->e['catalogs'], 'des livraisons qui n\'ont pas les mêmes catalogues ne préremplissent rien');

		$eCatalogOther = $this->createCatalog(\structure\StructureLib::getById(\structure\FixtureLib::F2));

		$action = $this->runPage('doUpdateCatalogsCollection', 'POST', ['ids' => $cDate->getIds(), 'catalogs' => [$eCatalogOther['id']]])[0];

		$this->assertEquals(\FailAction::class, get_class($action), 'le catalogue #'.$eCatalogOther['id'].' d\'une autre structure est accepté');

		foreach($this->readDates($cDate) as $eDate) {
			$this->assertEquals($catalogs, $eDate['catalogs'], 'un catalogue refusé a écrit la livraison du '.$eDate['deliveryDate']);
		}

		// Aucun catalogue coché est refusé en groupé (décidé le 15/09 : « Refuser »), sans rien écrire
		foreach([
			'liste vide' => ['ids' => $cDate->getIds(), 'catalogs' => []],
			'champ absent' => ['ids' => $cDate->getIds()],
		] as $case => $post) {

			$action = $this->runPage('doUpdateCatalogsCollection', 'POST', $post)[0];

			$this->assertEquals(\FailAction::class, get_class($action), $case.' : aucun catalogue coché est accepté en groupé');

			foreach($this->readDates($cDate) as $eDate) {
				$this->assertEquals($catalogs, $eDate['catalogs'], $case.' : le refus a écrit la livraison du '.$eDate['deliveryDate']);
			}

		}

		// Sur une seule livraison, aucun catalogue reste la vente directe (Date.u.php, champ du formulaire d'une livraison)
		$eDateSingle = $cDate->first();
		$l = new \PropertyList('update');
		$eDateSingle->build(['catalogs'], ['catalogs' => []], $l);

		$this->assertEquals([], $l->getInvalid(), 'une seule livraison sans catalogue est refusée');
		$this->assertEquals(NULL, $eDateSingle['catalogs'], 'une seule livraison sans catalogue ne passe pas en vente directe');

	}

	public function testDeleteCollection(): void {

		$eShop = $this->createShop();

		$cDate = new \Collection([
			$this->createDate($eShop, 2, 1),
			$this->createDate($eShop, 5, 1)
		]);

		$action = $this->runPage('doDeleteCollection', 'POST', ['ids' => $cDate->getIds()])[0];

		$this->assertEquals(\ReloadAction::class, get_class($action), 'la suppression n\'a pas été acceptée');
		$this->assertEquals(0, Date::model()->whereId('IN', $cDate)->count(), 'les livraisons choisies sont toujours là');

	}

	public function testDeleteRefusedWithSales(): void {

		$eShop = $this->createShop();

		// La livraison vide passe la première : sans le refus du lot, elle serait supprimée avant que DateLib::delete() ne bute sur l'autre
		$eDateEmpty = $this->createDate($eShop, 5, 1);
		$eDateSold = $this->createDate($eShop, 2, 1);

		$this->createSale($eShop, $eDateSold, \selling\Sale::DRAFT);

		$action = $this->runPage('doDeleteCollection', 'POST', ['ids' => [$eDateEmpty['id'], $eDateSold['id']]])[0];

		$this->assertEquals(\NotExpectedAction::class, get_class($action), 'une livraison qui porte une vente, même en brouillon, se supprime');
		$this->assertEquals(2, Date::model()->whereId('IN', [$eDateEmpty['id'], $eDateSold['id']])->count(), 'la livraison sans vente a été supprimée avec le refus de l\'autre');

	}

	public function testContinuousRefused(): void {

		$eShop = $this->createShop();

		$eDateContinuous = $this->createDate($eShop, NULL, 0);
		$eDate = $this->createDate($eShop, 2, 1);

		$ids = [$eDate['id'], $eDateContinuous['id']];

		$this->assertEquals(\NotExpectedAction::class, get_class($this->runPage('updateOrderCollection', 'GET', ['ids' => $ids])[0]), 'la ligne En continu ouvre le panneau de la fenêtre');
		$this->assertEquals(\NotExpectedAction::class, get_class($this->runPage('doUpdateOrderCollection', 'POST', $this->getOrderInput($ids))[0]), 'la ligne En continu prend une fenêtre');
		$this->assertEquals(\NotExpectedAction::class, get_class($this->runPage('doDeleteCollection', 'POST', ['ids' => $ids])[0]), 'la ligne En continu se supprime');

		$this->assertEquals(2, Date::model()->whereId('IN', $ids)->count());
		$this->assertEquals(NULL, DateLib::getById($eDateContinuous['id'])['orderStartAt'], 'la ligne En continu a pris une fenêtre');

		$this->assertEquals(\ViewAction::class, get_class($this->runPage('updateCatalogsCollection', 'GET', ['ids' => $ids])[0]), 'les catalogues de la ligne En continu se changent avec ceux des livraisons');

	}

	public function testClosedRefused(): void {

		$eShop = $this->createShop();

		$eDateClosed = $this->createDate($eShop, 2, 1, Date::CLOSED);
		$eDate = $this->createDate($eShop, 5, 1);

		$ids = [$eDate['id'], $eDateClosed['id']];
		$catalogs = $this->createCatalogIds($eShop);

		if($catalogs === NULL) {
			return;
		}

		foreach($this->getRoutes($ids, $catalogs) as [$page, $method, $input]) {
			$this->assertEquals(\NotExpectedAction::class, get_class($this->runPage($page, $method, $input)[0]), $page.' accepte une livraison close');
		}

		$this->assertEquals(2, Date::model()->whereId('IN', $ids)->count(), 'une livraison close a été supprimée');

	}

	public function testCatalogsOrderIgnored(): void {

		$cDate = new \Collection([
			new Date(['catalogs' => [2, 5]]),
			new Date(['catalogs' => [5, 2]])
		]);

		$this->assertEquals([2, 5], DateLib::getCatalogsByCollection($cDate), 'deux livraisons aux mêmes catalogues rangés autrement passent pour différentes');

		$cDate[] = new Date(['catalogs' => NULL]);

		$this->assertEquals(NULL, DateLib::getCatalogsByCollection($cDate), 'une livraison en vente directe partage les catalogues des autres');

	}

	/**
	 * Le bouton « Ajouter un catalogue » de la ligne En continu ouvre un panneau qui ne porte que les
	 * catalogues : une fenêtre de commande postée avec eux ne s'écrit pas.
	 */
	public function testUpdateCatalogsOfOneDate(): void {

		$eShop = $this->createShop();
		$catalogs = $this->createCatalogIds($eShop);

		if($catalogs === NULL) {
			return;
		}

		$eDate = $this->createDate($eShop, NULL, 1);

		[$action, $data] = $this->runPage('updateCatalogs', 'GET', ['id' => $eDate['id']]);

		$this->assertEquals(\ViewAction::class, get_class($action), 'le panneau des catalogues ne s\'ouvre pas');

		$panel = new DateUi()->updateCatalogs($data->e);

		$this->assertTrue(str_contains($panel->body, 'name="catalogs[]"'), 'le panneau ne propose pas les catalogues');
		$this->assertFalse(str_contains($panel->body, 'orderStartAt') or str_contains($panel->body, 'orderEndAt'), 'le panneau propose aussi la fenêtre de commande');

		$action = $this->runPage('doUpdateCatalogs', 'POST', [
			'id' => $eDate['id'],
			'catalogs' => $catalogs,
			'orderEndAt' => '2030-01-01 12:00:00'
		])[0];

		$this->assertEquals(\ReloadAction::class, get_class($action), 'les catalogues n\'ont pas été acceptés');

		$eDateRead = $this->readDates(new \Collection([$eDate]))->first();

		$this->assertEquals($catalogs, $eDateRead['catalogs'], 'les catalogues ne sont pas écrits');
		$this->assertEquals(NULL, $eDateRead['orderEndAt'], 'la fenêtre de commande postée avec les catalogues est écrite');

	}

	public function testSharedShopCatalogsOfOneDateRefused(): void {

		$catalogs = $this->createCatalogIds($this->createShop());

		if($catalogs === NULL) {
			return;
		}

		$eDate = $this->createDate($this->createShop(TRUE), NULL, 1);

		$this->assertEquals(\NotExpectedAction::class, get_class($this->runPage('updateCatalogs', 'GET', ['id' => $eDate['id']])[0]), 'le panneau des catalogues s\'ouvre sur une boutique partagée');
		$this->assertEquals(\NotExpectedAction::class, get_class($this->runPage('doUpdateCatalogs', 'POST', ['id' => $eDate['id'], 'catalogs' => $catalogs])[0]), 'une boutique partagée prend ses catalogues par les livraisons');

		$this->assertEquals([], $this->readDates(new \Collection([$eDate]))->first()['catalogs']);

	}

	public function testSharedShopCatalogsRefused(): void {

		$catalogs = $this->createCatalogIds($this->createShop());

		if($catalogs === NULL) {
			return;
		}

		$eShop = $this->createShop(TRUE);
		$cDate = new \Collection([$this->createDate($eShop, 2, 1)]);

		$this->assertEquals(\NotExpectedAction::class, get_class($this->runPage('updateCatalogsCollection', 'GET', ['ids' => $cDate->getIds()])[0]), 'le panneau des catalogues s\'ouvre sur une boutique partagée');
		$this->assertEquals(\NotExpectedAction::class, get_class($this->runPage('doUpdateCatalogsCollection', 'POST', ['ids' => $cDate->getIds(), 'catalogs' => $catalogs])[0]), 'une boutique partagée prend ses catalogues par les livraisons');

		$this->assertEquals([], $this->readDates($cDate)->first()['catalogs']);

		$this->assertEquals(\ViewAction::class, get_class($this->runPage('updateOrderCollection', 'GET', ['ids' => $cDate->getIds()])[0]), 'la fenêtre d\'une boutique partagée se change');

	}

	public function testTwoShopsRefused(): void {

		$eDate = $this->createDate($this->createShop(), 2, 1);
		$eDateOther = $this->createDate($this->createShop(), 5, 1);

		$ids = [$eDate['id'], $eDateOther['id']];

		foreach($this->getRoutes($ids, []) as [$page, $method, $input]) {
			$this->assertEquals(\NotExpectedAction::class, get_class($this->runPage($page, $method, $input)[0]), $page.' accepte les livraisons de deux boutiques');
		}

		$this->assertEquals(2, Date::model()->whereId('IN', $ids)->count(), 'les livraisons de deux boutiques ont été supprimées');

	}

	/** Les ids d'une boutique qu'on ne gère pas, postés à la main, ne passent aucune route. */
	public function testOtherStructureRefused(): void {

		// La boutique et la livraison de la seconde structure du décor vivent dans la base commune
		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$eShopOther = new Shop([
			'name' => 'Boutique groupée '.uniqid(),
			'fqn' => 'test-groupe-'.uniqid(),
			'structure' => $eStructureOther,
			'type' => Shop::PRIVATE,
			'shared' => FALSE,
			'hasPoint' => FALSE
		]);

		// Sans build() : il jugerait l'adresse (fqn), le paiement et le partage que règle le gérant ; le test fixe des valeurs uniques et valides, et éprouve ce qu'on fait de la boutique, pas sa saisie
		$this->inStructure($eStructureOther, fn() => ShopLib::create($eShopOther));

		$eDateOther = new Date([
			'shop' => $eShopOther,
			'type' => Date::PRIVATE,
			'structure' => $eStructureOther,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', \Clock::shift('+1 day')),
			'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift('+7 days')),
			'deliveryDate' => date('Y-m-d', \Clock::shift('+10 days')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		// La boutique, sa livraison et sa relecture sont des lignes de la seconde structure, qui les écrit et les lit
		$eDateOther = $this->inStructure($eStructureOther, function() use($eDateOther) {

			// Sans build() : il jugerait l'ordre des bornes de commande et la livraison que saisit le gérant ; le test les pose dans l'ordre, et éprouve ce qu'on fait de la date, pas sa saisie
			DateLib::create($eDateOther);

			return Date::model()
				->select(Date::getSelection())
				->whereId($eDateOther['id'])
				->get();

		});

		\user\ConnectionLib::setOnline($this->getAdmin());

		if($eDateOther->empty() or $eDateOther->canWrite()) {
			$this->assertFail('aucune livraison à venir d\'une structure que l\'utilisateur #'.$this->getAdmin()['id'].' ne gère pas');
			return;
		}

		$cDate = new \Collection([$eDateOther]);
		$cDateBefore = $this->readDates($cDate);

		foreach($this->getRoutes([$eDateOther['id']], []) as [$page, $method, $input]) {
			$this->assertEquals(\NotAllowedAction::class, get_class($this->runPage($page, $method, $input)[0]), $page.' accepte la livraison #'.$eDateOther['id'].' d\'une structure qu\'on ne gère pas');
		}

		$this->assertEquals($cDateBefore->getArrayCopy(), $this->readDates($cDate)->getArrayCopy(), 'la livraison d\'une autre structure a changé');

	}

	public function testUnknownIdsRefused(): void {

		foreach($this->getRoutes([], []) as [$page, $method, $input]) {
			$this->assertEquals(\NotExistsAction::class, get_class($this->runPage($page, $method, $input)[0]), $page.' sans livraison');
		}

	}

	/** Les cinq routes, chacune avec une entrée qu'elle accepterait sur des livraisons valides. */
	private function getRoutes(array $ids, array $catalogs): array {

		return [
			['updateOrderCollection', 'GET', ['ids' => $ids]],
			['doUpdateOrderCollection', 'POST', $this->getOrderInput($ids)],
			['updateCatalogsCollection', 'GET', ['ids' => $ids]],
			['doUpdateCatalogsCollection', 'POST', ['ids' => $ids, 'catalogs' => $catalogs]],
			['doDeleteCollection', 'POST', ['ids' => $ids]]
		];

	}

	private function getOrderInput(array $ids): array {

		$input = ['ids' => $ids];

		foreach(range(1, 7) as $weekday) {
			$input['orderStartDays'][$weekday] = '3';
			$input['orderStartHour'][$weekday] = '08:00';
			$input['orderEndDays'][$weekday] = '1';
			$input['orderEndHour'][$weekday] = '23:59';
		}

		return $input;

	}

	private function createShop(bool $shared = FALSE): Shop {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique groupée '.uniqid(),
			'fqn' => 'test-groupe-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => $shared,
			'hasPoint' => FALSE,
			'customDisplay' => Shop::LINE,
			'productInput' => Shop::PLUS_MINUS
		]);

		ShopLib::create($eShop);

		// Les routes exigent un membre qui gère la structure, pas l'utilisateur de l'API
		\user\ConnectionLib::setOnline($this->getAdmin());

		return ShopLib::getById($eShop['id']);

	}

	/** Un catalogue de la structure, posé dans la transaction : le catalogue de la seconde structure du décor sert aux refus. */
	private function createCatalog(\structure\Structure $eStructure): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $eStructure]);
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue groupé '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		// Le catalogue est une ligne de sa structure, qui l'écrit
		$this->inStructure($eStructure, fn() => \catalog\CatalogLib::create($eCatalog));
		// CatalogLib::getByStructure() passe par le cache par structure de CatalogCrud : vidé pour voir le catalogue créé
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	/** Pose un catalogue de la structure et rend celui que la boutique propose. NULL et un échec nommé s'il ne lui est pas proposé : une exception couperait le fichier du bilan. */
	private function createCatalogIds(Shop $eShop): ?array {

		$this->createCatalog($this->eStructure);

		$cCatalog = \catalog\CatalogLib::getForShop($eShop, $eShop['type']);

		if($cCatalog->empty()) {
			$this->assertFail('le catalogue du décor n\'est pas proposé à la boutique : les catalogues ne peuvent pas se tester');
			return NULL;
		}

		return [$cCatalog->first()['id']];

	}

	/**
	 * Une livraison le `$weekday` (1 = lundi) de la `$week`-ième semaine à venir, fenêtre de J-`$orderStartDays`
	 * 08:00 à J-1 `$orderEndHour`. `$weekday` NULL pose la ligne En continu.
	 */
	private function createDate(Shop $eShop, ?int $weekday, int $week, string $status = Date::ACTIVE, int $orderStartDays = 3, string $orderEndHour = '23:59'): Date {

		if($weekday === NULL) {
			$deliveryDate = NULL;
		} else {

			$day = new \DateTimeImmutable('+'.($week * 7).' days');

			while((int)$day->format('N') !== $weekday) {
				$day = $day->modify('+1 day');
			}

			$deliveryDate = $day->format('Y-m-d');

		}

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => $status,
			'orderStartAt' => ($deliveryDate === NULL) ? NULL : date('Y-m-d', strtotime($deliveryDate.' -'.$orderStartDays.' days')).' 08:00:00',
			'orderEndAt' => ($deliveryDate === NULL) ? NULL : date('Y-m-d', strtotime($deliveryDate.' -1 day')).' '.$orderEndHour.':00',
			'deliveryDate' => $deliveryDate,
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		return $eDate;

	}

	private function createSale(Shop $eShop, Date $eDate, string $status): void {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => 'Client',
			'lastName' => 'Groupé '.uniqid(),
			'invoiceCountry' => new \user\Country(['id' => 75]),
			'deliveryCountry' => new \user\Country(['id' => 75])
		]);

		\selling\CustomerLib::create($eCustomer);

		\selling\SaleLib::create(new \selling\Sale([
			'structure' => \structure\StructureLib::getById($this->eStructure['id']),
			'profile' => \selling\Sale::SALE,
			'customer' => $eCustomer,
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => $status,
			'deliveredAt' => $eDate['deliveryDate'],
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopShared' => $eShop['shared'],
			'priceIncludingVat' => 12.0,
			'priceExcludingVat' => 10.0
		]));

	}

	private function readDates(\Collection $cDate): \Collection {

		return Date::model()
			->select(['id', 'deliveryDate', 'orderStartAt', 'orderEndAt', 'catalogs', 'status'])
			->whereId('IN', $cDate)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** Exécute une route par la vraie page, constructeur compris, et rend l'action levée avec la donnée de la page. */
	private function runPage(string $page, string $method, array $input): array {

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		// shop/date:<page> suit la convention package/page:action, absente des routes déclarées :
		// getCompatiblePages() ne la trouve pas, getPages() la résout
		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		if($method === 'GET') {
			$_GET = $input;
		} else {
			$_POST = $input;
		}

		$_REQUEST = $input;

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$data = new \stdClass();

		try {
			\Page::execute($getPages->invoke(NULL, 'shop/date:'.$page), $data);
		} catch(\Action $action) {
			return [$action, $data];
		} finally {
			$_GET = [];
			$_POST = [];
			$_REQUEST = [];
			$requestMethod->setValue(NULL, $requestMethodBefore);
		}

		throw new \Exception('shop/date:'.$page.' n\'a levé aucune action');

	}

}
?>
