<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le panneau « Programmer des dates de livraison » : shop/date:createCollection et doCreateCollection.
 *
 * Le panneau crée d'un seul envoi toutes les dates cochées d'une période, chacune avec la fenêtre de
 * commande de son jour de la semaine, posée en jours avant la livraison et en heure. Ce fichier prouve
 * ce que build() ne sait pas vérifier seul : l'accès à la boutique, la période, les jours, les dates
 * déjà occupées, le plafond, l'atomicité du lot, et le rattachement des erreurs au champ qui les porte.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(), sauf le cas d'annulation du lot qui
 * doit observer un vrai COMMIT et nettoie ce qu'il a écrit.
 *
 * Lancement : dev/test package=shop file=DateCollection
 */
class DateCollectionTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function setUp(): void {

		parent::setUp();

		// Le cache par structure de CatalogCrud survit au rollback de la méthode précédente : sans ce vidage,
		// getForShop() rendrait un catalogue effacé de la base, et la page, qui valide sur le même cache, l'accepterait
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

	}

	/** Une boutique neuve, de la structure de référence par défaut, sans date, et qui ne demande un mode de livraison que si $hasPoint. */
	private function createShop(bool $hasPoint = FALSE, \structure\Structure $eStructure = new \structure\Structure()): Shop {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique programmée '.uniqid(),
			'fqn' => 'test-collection-'.uniqid(),
			'structure' => $eStructure->notEmpty() ? $eStructure : $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => FALSE,
			'hasPoint' => $hasPoint,
			'customDisplay' => Shop::LINE,
			'productInput' => Shop::PLUS_MINUS
		]);

		// La boutique est une ligne de sa structure, qui l'écrit et la relit
		$eShop = $this->inStructure($eShop['structure'], function() use($eShop) {

			ShopLib::create($eShop);

			return ShopLib::getById($eShop['id']);

		});

		// La page exige un membre qui gère la structure, pas l'utilisateur de l'API
		\user\ConnectionLib::setOnline($this->getAdmin());

		return $eShop;

	}

	/** Un catalogue de la structure, posé dans la transaction, du type de la boutique. */
	private function createCatalog(\structure\Structure $eStructure, string $type = \catalog\Catalog::PRIVATE): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $eStructure]);
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue programmé '.uniqid(), 'type' => $type, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		\catalog\CatalogLib::create($eCatalog);
		// CatalogLib::getByStructure() passe par le cache par structure de CatalogCrud : vidé pour voir le catalogue créé
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	private function requireCatalogIds(Shop $eShop): array {

		$cCatalog = \catalog\CatalogLib::getForShop($eShop, $eShop['type']);

		if($cCatalog->empty()) {
			$cCatalog = new \Collection([$this->createCatalog($eShop['structure'], $eShop['type'])]);
		}

		return [$cCatalog->first()['id']];

	}

	/** Les $count prochains jours de la semaine $weekday (1 = lundi), à partir de la semaine prochaine. */
	private function getNextWeekdays(int $weekday, int $count): array {

		$day = new \DateTimeImmutable('+7 days');

		while((int)$day->format('N') !== $weekday) {
			$day = $day->modify('+1 day');
		}

		$dates = [];

		for($i = 0; $i < $count; $i++) {
			$dates[] = $day->modify('+'.($i * 7).' days')->format('Y-m-d');
		}

		return $dates;

	}

	/** L'entrée que poste le panneau, fenêtre identique pour les jours donnés. */
	private function getInput(Shop $eShop, array $days, array $dates, array $window = []): array {

		sort($dates);

		$window += [
			'orderStartDays' => 3,
			'orderStartHour' => '08:00',
			'orderEndDays' => 1,
			'orderEndHour' => '23:59'
		];

		$input = [
			'shop' => $eShop['id'],
			'periodStart' => \Clock::date(),
			'periodEnd' => last($dates),
			'frequency' => \series\Repeat::W1,
			'days' => array_map(strval(...), $days),
			'dates' => $dates,
			'catalogs' => $this->requireCatalogIds($eShop)
		];

		foreach($days as $day) {
			foreach($window as $property => $value) {
				$input[$property][$day] = (string)$value;
			}
		}

		return $input;

	}

	private function countDates(Shop $eShop): int {

		return Date::model()
			->whereShop($eShop)
			->count();

	}

	/** Exécute une action du panneau par la vraie page, constructeur compris. */
	private function runPage(string $action, string $method, array $input): \Action {

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		// shop/date:createCollection suit la convention package/page:action et ne figure pas dans les
		// routes déclarées : getCompatiblePages() ne la trouve pas, getPages() la résout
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

		try {
			\Page::execute($getPages->invoke(NULL, 'shop/date:'.$action), new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			$_GET = [];
			$_POST = [];
			$_REQUEST = [];
			$requestMethod->setValue(NULL, $requestMethodBefore);
		}

		throw new \Exception('L\'action '.$action.' n\'a levé aucune action');

	}

	/**
	 * Une boutique d'une structure qu'on ne gère pas ne s'ouvre pas, ni en lecture ni en écriture.
	 *
	 * Le panneau passe par un constructeur de Page nu, qui ne valide aucune paire can/accept de
	 * lui-même : sans le validate('canWrite') du constructeur, l'id de n'importe quelle boutique suffirait.
	 */
	public function testAccessRefusedOnOtherStructure(): void {

		$eShopOther = $this->createShop(eStructure: \structure\StructureLib::getById(\structure\FixtureLib::F2));

		$this->assertFalse($eShopOther->canWrite(), 'l\'administrateur du décor gère la boutique de la seconde structure : le cas ne se monte pas');

		$countBefore = $this->countDates($eShopOther);

		$this->assertEquals(\NotAllowedAction::class, get_class($this->runPage('createCollection', 'GET', ['shop' => $eShopOther['id']])), 'le panneau s\'ouvre sur une boutique qu\'on ne gère pas');

		$dates = $this->getNextWeekdays(2, 2);

		$this->assertEquals(\NotAllowedAction::class, get_class($this->runPage('doCreateCollection', 'POST', [
			'shop' => $eShopOther['id'],
			'periodStart' => \Clock::date(),
			'periodEnd' => last($dates),
			'days' => ['2'],
			'dates' => $dates,
			'orderStartDays' => [2 => '3'],
			'orderStartHour' => [2 => '08:00'],
			'orderEndDays' => [2 => '1'],
			'orderEndHour' => [2 => '23:59'],
		])), 'le lot se crée sur une boutique qu\'on ne gère pas');

		$this->assertEquals($countBefore, $this->countDates($eShopOther), 'des dates ont été écrites sur la boutique d\'une autre structure');

	}

	/** Le lot entier est créé par la vraie page, et le panneau s'ouvre sur la boutique qu'on gère. */
	public function testCreatesWholeLot(): void {

		$eShop = $this->createShop();

		$this->assertEquals(\ViewAction::class, get_class($this->runPage('createCollection', 'GET', ['shop' => $eShop['id']])), 'le panneau ne s\'ouvre pas sur une boutique qu\'on gère');

		$dates = array_merge($this->getNextWeekdays(2, 3), $this->getNextWeekdays(5, 3));

		$action = $this->runPage('doCreateCollection', 'POST', $this->getInput($eShop, [2, 5], $dates));

		$this->assertEquals(\ReloadAction::class, get_class($action), 'le lot n\'a pas été accepté');
		$this->assertEquals(6, $this->countDates($eShop), 'six dates cochées, six dates créées');

		$cDate = Date::model()
			->select(['deliveryDate', 'orderStartAt', 'orderEndAt', 'catalogs'])
			->whereShop($eShop)
			->getCollection();

		foreach($cDate as $eDate) {
			$this->assertEquals(date('Y-m-d', strtotime($eDate['deliveryDate'].' -3 days')).' 08:00:00', $eDate['orderStartAt']);
			$this->assertEquals(date('Y-m-d', strtotime($eDate['deliveryDate'].' -1 day')).' 23:59:00', $eDate['orderEndAt']);
			$this->assertEquals($this->requireCatalogIds($eShop), $eDate['catalogs']);
		}

	}

	/** Une date déjà occupée, postée malgré le cadenas, est écartée et non recréée. */
	public function testOccupiedDateIsSkipped(): void {

		$eShop = $this->createShop();
		$dates = $this->getNextWeekdays(2, 3);

		$fw = new \FailWatch();
		DateLib::createCollection(DateLib::prepareCollection($eShop, $this->getInput($eShop, [2], [$dates[1]])));
		$this->assertTrue($fw->ok(), (string)$fw);

		$this->assertEquals(1, $this->countDates($eShop));

		$cDate = DateLib::prepareCollection($eShop, $this->getInput($eShop, [2], $dates));
		$this->assertTrue($fw->ok(), (string)$fw);

		$this->assertEquals([$dates[0], $dates[2]], $cDate->getColumn('deliveryDate'), 'la date occupée est reconstruite');

		DateLib::createCollection($cDate);

		$this->assertEquals(3, $this->countDates($eShop));
		$this->assertEquals(1, Date::model()->whereShop($eShop)->whereDeliveryDate($dates[1])->count(), 'la date occupée a été créée deux fois');

		// Toutes occupées : rien à créer, et on le dit
		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $this->getInput($eShop, [2], $dates));
		$this->assertTrue($cDate->empty());
		$this->assertTrue($fw->has('Date::dates.empty'), (string)$fw);

	}

	/**
	 * Un échec au milieu du lot n'en laisse aucune moitié en base.
	 *
	 * La transaction du test est refermée le temps du cas : dans une transaction englobante, aucun
	 * COMMIT intermédiaire ne se verrait, et un createCollection() qui validerait date par date
	 * passerait pour atomique.
	 */
	public function testRollbackOnMidFailure(): void {

		$this->getTransactionModel()->rollBack();

		$eShop = new Shop();
		$eCatalog = new \catalog\Catalog();

		try {

			$eShop = $this->createShop();
			// Posé ici et non par getInput() : hors transaction, le catalogue s'écrit vraiment et se retire avec la boutique
			$eCatalog = $this->createCatalog($this->eStructure);
			$dates = $this->getNextWeekdays(2, 3);

			$cDate = DateLib::prepareCollection($eShop, $this->getInput($eShop, [2], $dates));
			$this->assertEquals(3, $cDate->count());

			// La deuxième date ne peut pas s'écrire : type est NOT NULL
			$cDate->offsetGet(1)['type'] = NULL;

			$failed = FALSE;

			try {
				DateLib::createCollection($cDate);
			} catch(\Throwable) {
				$failed = TRUE;
				Date::model()->rollBack();
			}

			$this->assertTrue($failed, 'la date invalide s\'est écrite : le cas ne prouve rien');
			$this->assertEquals(0, $this->countDates($eShop), 'la première date du lot a été validée avant l\'échec de la deuxième');

		} finally {

			if($eShop->notEmpty()) {
				Date::model()->whereShop($eShop)->delete();
				Shop::model()->delete($eShop);
			}

			if($eCatalog->notEmpty()) {
				\catalog\CatalogLib::delete($eCatalog);
			}

			$this->getTransactionModel()->beginTransaction();

		}

	}

	/**
	 * Plus de 366 dates en un envoi : refusé avant toute lecture, avec le nombre de dates à décocher.
	 *
	 * Une période admet deux ans (`DateLib::PERIOD_YEARS`) : tous les jours d'une période de plus d'un an
	 * franchissent le plafond. Le cas s'ancre sur une année qui traverse un 29 février, où 366 jours
	 * tiennent dans un an et passent, et le 367e est refusé par le plafond et non par la période.
	 */
	public function testCap(): void {

		$eShop = $this->createShop();

		// Le premier 1er mars à venir suivi d'un 29 février
		$year = (int)date('Y');

		while("$year-03-01" < \Clock::date() or checkdate(2, 29, $year + 1) === FALSE) {
			$year++;
		}

		$periodStart = "$year-03-01";
		$periodEnd = ($year + 1).'-02-29';

		$dates = [];

		for($day = new \DateTimeImmutable($periodStart); $day->format('Y-m-d') <= $periodEnd; $day = $day->modify('+1 day')) {
			$dates[] = $day->format('Y-m-d');
		}

		$this->assertEquals(DateLib::COLLECTION_MAX, count($dates), 'l\'année qui traverse un 29 février ne compte pas 366 jours');

		$input = $this->getInput($eShop, range(1, 7), $dates);
		$input['periodStart'] = $periodStart;

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $input);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals(DateLib::COLLECTION_MAX, $cDate->count(), 'une année entière, tous les jours, ne passe pas');

		// Trois jours de plus, dans une période que les deux ans admettent : le plafond refuse et dit combien en décocher
		$input['periodEnd'] = ($year + 1).'-03-03';
		$input['dates'] = array_merge($dates, [($year + 1).'-03-01', ($year + 1).'-03-02', ($year + 1).'-03-03']);

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $input);

		$this->assertTrue($cDate->empty());
		$this->assertEquals([['Date::dates.max', [3]]], array_map(fn(array $fail) => [$fail[1], $fail[2]], $fw->get()), (string)$fw);

		// L'aperçu du même calendrier compte les 369 dates cochées, qu'il dit avant l'envoi
		$calendar = DateLib::getCalendarByShop($eShop, $periodStart, ($year + 1).'-03-03', \series\Repeat::W1, range(1, 7));
		$this->assertEquals([NULL, 369], [$calendar['periodFailure'], count($calendar['datesChecked'])], 'le calendrier de plus d\'un an ne coche pas tous les jours');

		// Le script lit le plafond et le message à remplir sur ces deux attributs
		$html = new DateUi()->getCollectionCalendar($calendar);

		$this->assertEquals(1, preg_match('/id="shop-date-calendar-max"[^>]* data-max="'.DateLib::COLLECTION_MAX.'" data-label="[^"]*\{value\}[^"]*"/', $html), 'le calendrier ne porte pas le plafond que le script compare au compte des dates cochées');

	}

	/**
	 * Le calendrier ne tourne ni sans jour, ni sur une période de plus de deux ans, et chaque refus de la
	 * période a sa cause : une borne absente ou mal formée, une fin avant le début, plus de deux ans.
	 *
	 * La boucle avance jour par jour : sans ces deux bornes, une période de l'an 1 à l'an 9999 tenait un
	 * processus PHP 88 secondes (mesuré par le relecteur), et une boutique sans date s'ouvre sans jour coché.
	 */
	public function testCalendarIsBounded(): void {

		$eShop = $this->createShop();

		$started = microtime(TRUE);

		$calendar = DateLib::getCalendarByShop($eShop, '0001-01-01', '9999-12-31', \series\Repeat::W1, []);
		$this->assertEquals([], $calendar['dates']);
		$this->assertEquals([FALSE, 'periodEnd.long'], [$calendar['isPeriodValid'], $calendar['periodFailure']]);

		$calendar = DateLib::getCalendarByShop($eShop, '0001-01-01', '9999-12-31', \series\Repeat::W1, [8, 0]);
		$this->assertEquals([], $calendar['dates']);

		$start = $this->getNextWeekdays(1, 1)[0];
		$endMax = new \DateTimeImmutable($start)->modify('+2 years -1 day')->format('Y-m-d');
		$end = new \DateTimeImmutable($start)->modify('+2 years')->format('Y-m-d');

		$this->assertEquals($endMax, DateLib::getPeriodEndMax($start), 'la fin la plus lointaine n\'est pas la veille du même jour, deux ans plus tard');

		$calendar = DateLib::getCalendarByShop($eShop, $start, $endMax, \series\Repeat::W1, [1]);
		$this->assertEquals([TRUE, NULL], [$calendar['isPeriodValid'], $calendar['periodFailure']], 'une période de deux ans, bornes comprises, est refusée');
		$this->assertTrue(count($calendar['dates']) >= 104, 'deux ans de lundis comptent moins de 104 dates');

		$calendar = DateLib::getCalendarByShop($eShop, $start, $end, \series\Repeat::W1, [1]);
		$this->assertEquals(['periodEnd.long', $endMax], [$calendar['periodFailure'], $calendar['periodEndMax']], 'une période de deux ans et un jour, bornes comprises, est acceptée');
		$this->assertEquals([], $calendar['dates']);

		$this->assertTrue(microtime(TRUE) - $started < 1, 'le calendrier a tourné sur une période sans borne');

		// Chaque cause a son refus à l'envoi, et le refus de la durée porte la fin la plus lointaine
		foreach([
			[$start, $end, 'Date::periodEnd.long', [$endMax]],
			[$start, new \DateTimeImmutable($start)->modify('-1 day')->format('Y-m-d'), 'Date::periodEnd.order', []],
			[$start, '', 'Date::periodEnd.check', []],
			['2027-02-30', $start, 'Date::periodEnd.check', []]
		] as [$periodStart, $periodEnd, $failure, $arguments]) {

			$input = $this->getInput($eShop, [1], [$start]);
			$input['periodStart'] = $periodStart;
			$input['periodEnd'] = $periodEnd;

			$fw = new \FailWatch();
			DateLib::prepareCollection($eShop, $input);
			$this->assertEquals([[$failure, $arguments]], array_map(fn(array $fail) => [$fail[1], $fail[2]], $fw->get()), $periodStart.' au '.$periodEnd.' : '.$fw);

		}

	}

	/**
	 * La fenêtre relative devient la bonne date absolue par-dessus un changement d'heure.
	 *
	 * Trois jours avant 08:00 se comptent en jours du calendrier : en secondes, la journée de 25 heures
	 * du passage à l'heure d'hiver décalerait l'ouverture à 09:00, celle de 23 heures à 07:00.
	 */
	public function testWindowAcrossDst(): void {

		$eShop = $this->createShop();

		$transitions = new \DateTimeZone(date_default_timezone_get())->getTransitions(strtotime('+1 day'), strtotime('+400 days'));

		$this->assertTrue(count($transitions) >= 2, 'le fuseau '.date_default_timezone_get().' ne change pas d\'heure : le cas ne prouve rien');

		// La première entrée rend l'état au début de l'intervalle, la deuxième le premier changement
		$transition = date('Y-m-d', $transitions[1]['ts']);
		$delivery = date('Y-m-d', strtotime($transition.' +2 days'));
		$weekday = (int)date('N', strtotime($delivery));

		$input = $this->getInput($eShop, [$weekday], [$delivery], ['orderStartDays' => 3, 'orderStartHour' => '08:00', 'orderEndDays' => 1, 'orderEndHour' => '20:30']);

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $input);
		$this->assertTrue($fw->ok(), (string)$fw);

		$this->assertEquals(date('Y-m-d', strtotime($transition.' -1 day')).' 08:00:00', $cDate->first()['orderStartAt'], 'l\'ouverture a glissé d\'une heure sur le changement d\'heure du '.$transition);
		$this->assertEquals(date('Y-m-d', strtotime($transition.' +1 day')).' 20:30:00', $cDate->first()['orderEndAt']);

	}

	/** Une date dont le jour n'est pas coché, ou hors de la période, refuse tout le lot. */
	public function testDayOutsideDaysRefused(): void {

		$eShop = $this->createShop();

		$tuesdays = $this->getNextWeekdays(2, 2);
		$wednesday = $this->getNextWeekdays(3, 1);

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $this->getInput($eShop, [2], array_merge($tuesdays, $wednesday)));

		$this->assertTrue($cDate->empty(), 'un mercredi posté sous des mardis a laissé passer le lot');
		$this->assertTrue($fw->has('Date::dates.check'), (string)$fw);

		$input = $this->getInput($eShop, [2], $tuesdays);
		$input['periodEnd'] = $tuesdays[0];

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $input);

		$this->assertTrue($cDate->empty(), 'une date après la fin de la période a laissé passer le lot');
		$this->assertTrue($fw->has('Date::dates.check'), (string)$fw);

	}

	/**
	 * Une fenêtre fausse s'accroche au champ de son jour, et une seule fois pour tout ce jour.
	 *
	 * Fail::log() ne dédoublonne pas : sans le saut des jours déjà en échec, trois mardis donneraient
	 * trois fois le même message sous la même rangée.
	 */
	public function testWindowErrorOncePerWeekday(): void {

		$eShop = $this->createShop();

		$input = $this->getInput($eShop, [2, 5], array_merge($this->getNextWeekdays(2, 3), $this->getNextWeekdays(5, 2)));
		$input['orderEndHour'][2] = '';

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $input);

		$this->assertEquals([['Date::orderEndAt.required', 'orderEndHour[2]']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'l\'erreur de fenêtre n\'est pas une, ou pas sous le mardi');
		$this->assertTrue(array_filter($fw->format(), fn(array $fail) => $fail[1] === NULL) === [], 'orderEndAt.required n\'a pas de message');
		$this->assertEquals(2, $cDate->count(), 'les vendredis, dont la fenêtre est juste, ne sont plus construits');

		// Une ouverture après la fermeture : orderEndAt.consistency, sous la rangée du vendredi
		$input = $this->getInput($eShop, [5], $this->getNextWeekdays(5, 2), ['orderStartDays' => 1, 'orderStartHour' => '10:00', 'orderEndDays' => 1, 'orderEndHour' => '09:00']);

		$fw = new \FailWatch();
		DateLib::prepareCollection($eShop, $input);

		$this->assertEquals([['Date::orderEndAt.consistency', 'orderEndHour[5]']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()));

	}

	/** Une erreur de catalogues vaut pour tout le lot : elle ne s'affiche qu'une fois. */
	public function testCatalogErrorOncePerLot(): void {

		$eShop = $this->createShop();

		$input = $this->getInput($eShop, [2, 5], array_merge($this->getNextWeekdays(2, 3), $this->getNextWeekdays(5, 3)));
		$input['catalogs'] = [];

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $input);

		$this->assertEquals([['Date::catalogs.source', 'catalogs']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'l\'erreur de catalogues s\'affiche une fois par date');
		$this->assertTrue($cDate->empty());

	}

	/** Une période qui commence hier s'affiche sous le groupe « Période », qui porte le nom de son dernier champ. */
	public function testPeriodStartExpiredOnPeriodEnd(): void {

		$eShop = $this->createShop();

		$input = $this->getInput($eShop, [2], $this->getNextWeekdays(2, 2));
		$input['periodStart'] = date('Y-m-d', strtotime('-1 day'));

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $input);

		$this->assertEquals([['Date::periodStart.expired', 'periodEnd']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()));
		$this->assertTrue($cDate->empty());

		$this->assertTrue(array_filter($fw->format(), fn(array $fail) => $fail[1] === NULL) === [], 'periodStart.expired n\'a pas de message');

	}

	/** Le rythme présélectionne le calendrier, sans jamais sortir des jours cochés. */
	public function testCalendarFollowsFrequency(): void {

		$eShop = $this->createShop();

		$start = $this->getNextWeekdays(2, 1)[0];
		$end = date('Y-m-d', strtotime($start.' +8 weeks'));

		$calendar = DateLib::getCalendarByShop($eShop, $start, $end, \series\Repeat::W1, [2]);
		$this->assertEquals(9, count($calendar['dates']));

		$calendar = DateLib::getCalendarByShop($eShop, $start, $end, \series\Repeat::W2, [2]);
		$this->assertEquals([$start, date('Y-m-d', strtotime($start.' +2 weeks')), date('Y-m-d', strtotime($start.' +4 weeks')), date('Y-m-d', strtotime($start.' +6 weeks')), $end], $calendar['dates']);

		$calendar = DateLib::getCalendarByShop($eShop, $start, $end, \series\Repeat::W1, [2, 5]);
		$this->assertTrue(array_filter($calendar['dates'], fn(string $date) => in_array((int)date('N', strtotime($date)), [2, 5]) === FALSE) === []);

		DateLib::createCollection(DateLib::prepareCollection($eShop, $this->getInput($eShop, [2], [$start])));

		$calendar = DateLib::getCalendarByShop($eShop, $start, $end, \series\Repeat::W1, [2]);
		$this->assertTrue($calendar['months'][substr($start, 0, 7)][$start]['isOccupied']);
		$this->assertEquals(8, count($calendar['datesChecked']));

	}

	/**
	 * Une date dont la commande serait déjà fermée arrive décochée et verrouillée : ni comptée, ni créée.
	 *
	 * Le serveur en décide avec la même comparaison que le refus de l'envoi. Changer la fermeture la
	 * rend de nouveau cochée, et un recalcul ne recoche jamais une date décochée à la main.
	 */
	public function testClosedDateNeitherCountedNorCreated(): void {

		$eShop = $this->createShop();

		$tomorrow = date('Y-m-d', strtotime('+1 day'));
		$weekday = (int)date('N', strtotime($tomorrow));
		$end = date('Y-m-d', strtotime($tomorrow.' +3 weeks'));

		// Fermeture deux jours avant la livraison : celle de demain est déjà passée, pas les suivantes
		$windowsClosed = [$weekday => ['orderEndDays' => '2', 'orderEndHour' => '23:59']];

		$calendar = DateLib::getCalendarByShop($eShop, $tomorrow, $end, \series\Repeat::W1, [$weekday], $windowsClosed);
		$token = $calendar['months'][substr($tomorrow, 0, 7)][$tomorrow];

		$this->assertEquals(4, count($calendar['dates']));
		$this->assertTrue($token['isClosed'], 'la date de demain, fermée hier, n\'est pas verrouillée');
		$this->assertFalse(in_array($tomorrow, $calendar['datesChecked']), 'la date à commande fermée est comptée');
		$this->assertEquals(array_slice($calendar['dates'], 1), $calendar['datesChecked']);

		// Sans jour choisi, l'écran demande les jours ; avec des jours qui ne tombent pas dans la période, il le dit
		$htmlNoDay = new DateUi()->getCollectionCalendar(DateLib::getCalendarByShop($eShop, $tomorrow, $end, \series\Repeat::W1, []));
		$this->assertFalse(str_contains($htmlNoDay, 'name="dates[]"'), 'sans jour choisi, l\'écran propose des dates : '.$htmlNoDay);

		$htmlNoDate = new DateUi()->getCollectionCalendar(DateLib::getCalendarByShop($eShop, $tomorrow, $tomorrow, \series\Repeat::W1, [$weekday === 7 ? 1 : $weekday + 1]));
		$this->assertTrue(str_contains($htmlNoDate, 'name="dates[]"') === FALSE and $htmlNoDate !== $htmlNoDay, 'des jours hors de la période ne disent pas qu\'aucune date n\'y tombe : '.$htmlNoDate);

		// Rendue par l'écran : décochée et verrouillée
		$html = new DateUi()->getCollectionCalendar($calendar);
		$this->assertEquals(1, preg_match('/<input disabled="1"[^>]*value="'.$tomorrow.'"\/>/', $html, $match), 'le jeton de demain n\'est pas verrouillé : '.$html);
		$this->assertFalse(str_contains($match[0], 'checked'), 'le jeton à commande fermée est coché');

		// Ni créée : le panneau envoie les dates cochées, et le lot passe sans elle
		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $this->getInput($eShop, [$weekday], $calendar['datesChecked'], ['orderEndDays' => 2]));
		$this->assertTrue($fw->ok(), (string)$fw);
		DateLib::createCollection($cDate);

		$this->assertEquals(3, $this->countDates($eShop));
		$this->assertEquals(0, Date::model()->whereShop($eShop)->whereDeliveryDate($tomorrow)->count(), 'la date à commande fermée a été créée');

		// La fermeture changée la rend cochée, sauf une date que l'utilisateur avait décochée
		$windowsOpen = [$weekday => ['orderEndDays' => '0', 'orderEndHour' => '23:59']];
		$dateUnchecked = date('Y-m-d', strtotime($tomorrow.' +1 week'));

		$eShopEmpty = $this->createShop();
		$calendar = DateLib::getCalendarByShop($eShopEmpty, $tomorrow, $end, \series\Repeat::W1, [$weekday], $windowsOpen, [$dateUnchecked]);

		$this->assertFalse($calendar['months'][substr($tomorrow, 0, 7)][$tomorrow]['isClosed'], 'une fermeture le jour même à 23:59 laisse la date verrouillée');
		$this->assertTrue(in_array($tomorrow, $calendar['datesChecked']), 'la date redevenue possible ne revient pas cochée');
		$this->assertFalse(in_array($dateUnchecked, $calendar['datesChecked']), 'le recalcul a recoché une date décochée à la main');
		$this->assertEquals(3, count($calendar['datesChecked']));

	}

	/**
	 * Le titre du calendrier compte les dates cochées, celles que le bouton créera, pas toutes celles
	 * de la période.
	 *
	 * Il disait « 4 dates » au-dessus d'un bouton qui en créait 2 : la date à commande fermée et la
	 * date déjà créée étaient comptées sans être proposées. Les deux écartées sont nommées sous le titre.
	 * Il disait aussi « 36 dates » au-dessus d'un bouton qui en créait 29, sept dates décochées à la
	 * main : il porte les deux formes du bouton, que le script réécrit à chaque case.
	 */
	public function testCalendarTitleCountsOpenDates(): void {

		$eShop = $this->createShop();

		$tomorrow = date('Y-m-d', strtotime('+1 day'));
		$weekday = (int)date('N', strtotime($tomorrow));
		$occupied = date('Y-m-d', strtotime($tomorrow.' +1 week'));
		$end = date('Y-m-d', strtotime($tomorrow.' +3 weeks'));

		$fw = new \FailWatch();
		DateLib::createCollection(DateLib::prepareCollection($eShop, $this->getInput($eShop, [$weekday], [$occupied])));
		$this->assertTrue($fw->ok(), (string)$fw);

		$windowsClosed = [$weekday => ['orderEndDays' => '2', 'orderEndHour' => '23:59']];

		$calendar = DateLib::getCalendarByShop($eShop, $tomorrow, $end, \series\Repeat::W1, [$weekday], $windowsClosed);

		$this->assertEquals(4, count($calendar['dates']));
		$this->assertEquals([$tomorrow], $calendar['datesClosed']);
		$this->assertEquals([$occupied], $calendar['datesOccupied']);
		$this->assertEquals(array_slice($calendar['dates'], 2), $calendar['datesOpen']);

		$html = new DateUi()->getCollectionCalendar($calendar);

		$this->assertEquals(2, count($calendar['datesChecked']), 'le titre ne compte pas les deux dates proposées');
		$this->assertEquals(1, preg_match('/id="shop-date-calendar-count" data-label-none="[^"{]+" data-label-singular="[^"]*\{value\}[^"]*" data-label-plural="[^"]*\{value\}[^"]*"/', $html), 'le titre ne porte pas les trois formes que le script réécrit : '.$html);

		$calendarUnchecked = DateLib::getCalendarByShop($eShop, $tomorrow, $end, \series\Repeat::W1, [$weekday], $windowsClosed, [$end]);

		$this->assertEquals(1, count($calendarUnchecked['datesChecked']), 'le titre compte une date décochée, que le bouton ne crée pas');
		$this->assertTrue(str_contains($html, \util\DateUi::textual($tomorrow, \util\DateUi::DAY_MONTH)), 'la date à commande fermée n\'est pas nommée');
		$this->assertTrue(str_contains($html, \util\DateUi::textual($occupied, \util\DateUi::DAY_MONTH)), 'la date déjà créée n\'est pas nommée');

	}

	/** Une date dont la fermeture des commandes est déjà passée n'est pas créée : l'erreur tombe sous son jour. */
	public function testClosedWindowRefused(): void {

		$eShop = $this->createShop();

		$tomorrow = date('Y-m-d', strtotime('+1 day'));
		$weekday = (int)date('N', strtotime($tomorrow));

		// Fermeture deux jours avant la livraison de demain : hier
		$input = $this->getInput($eShop, [$weekday], [$tomorrow], ['orderStartDays' => 3, 'orderEndDays' => 2]);

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $input);

		$this->assertTrue($cDate->empty(), 'une date dont les commandes sont déjà closes a été construite');
		$this->assertEquals([['Date::orderEndAt.expired', 'orderEndHour['.$weekday.']']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()));
		$this->assertTrue(str_contains($fw->format()[0][1] ?? '', \util\DateUi::textual($tomorrow)), 'le refus ne nomme pas la date : '.($fw->format()[0][1] ?? 'aucun message'));

	}

	/** « Chaque mois » partant d'une cinquième occurrence prend la dernière des mois qui n'en ont que quatre. */
	public function testCalendarMonthlyKeepsLastOccurrence(): void {

		$eShop = $this->createShop();

		// Le premier mois à venir qui a cinq mardis, et son cinquième
		$month = new \DateTimeImmutable('first day of next month');

		do {

			$tuesdays = [];

			for($day = $month; $day->format('m') === $month->format('m'); $day = $day->modify('+1 day')) {
				if((int)$day->format('N') === 2) {
					$tuesdays[] = $day->format('Y-m-d');
				}
			}

			$month = $month->modify('+1 month');

		} while(count($tuesdays) < 5);

		$start = $tuesdays[4];
		$end = new \DateTimeImmutable($start)->modify('+6 months')->format('Y-m-d');

		$calendar = DateLib::getCalendarByShop($eShop, $start, $end, \series\Repeat::M1, [2]);

		$this->assertEquals(7, count($calendar['dates']), 'un mois sans cinquième mardi est sauté : '.implode(', ', $calendar['dates']));

		foreach($calendar['dates'] as $date) {
			$this->assertTrue((int)date('j', strtotime($date)) + 7 > (int)date('t', strtotime($date)), $date.' n\'est pas le dernier mardi de son mois');
		}

	}

	/** Un point de retrait neuf de la structure de référence, écrit par le Lib. */
	private function createPoint(string $name): Point {

		$ePoint = new Point([
			'name' => $name.' '.uniqid(),
			'structure' => $this->eStructure,
			'type' => Point::PLACE,
			'place' => $name
		]);

		PointLib::create($ePoint);

		return $ePoint;

	}

	/** Les modes d'une date du lot, triés : owned les rend dans l'ordre de la base. */
	private function getPointsSorted(Date $eDate): array {

		$points = $eDate['points'];
		sort($points);

		return $points;

	}

	/** Chaque jour de la semaine poste ses modes dans points[<jour>][], et chaque date reçoit ceux de son jour. */
	public function testPointsByWeekday(): void {

		$eShop = $this->createShop(hasPoint: TRUE);
		$ePointA = $this->createPoint('Marché');
		$ePointB = $this->createPoint('Ferme');

		$input = $this->getInput($eShop, [2, 5], array_merge($this->getNextWeekdays(2, 2), $this->getNextWeekdays(5, 2)));
		$input['points'] = [
			2 => [(string)$ePointA['id']],
			5 => [(string)$ePointA['id'], (string)$ePointB['id']]
		];

		$fw = new \FailWatch();
		DateLib::createCollection(DateLib::prepareCollection($eShop, $input));
		$this->assertTrue($fw->ok(), (string)$fw);

		$cDate = Date::model()
			->select(['deliveryDate', 'points'])
			->whereShop($eShop)
			->getCollection();

		$this->assertEquals(4, $cDate->count());

		$expected = [$ePointA['id'], $ePointB['id']];
		sort($expected);

		foreach($cDate as $eDate) {

			match((int)date('N', strtotime($eDate['deliveryDate']))) {
				2 => $this->assertEquals([$ePointA['id']], $eDate['points'], 'un mardi n\'a pas les modes du mardi'),
				5 => $this->assertEquals($expected, $this->getPointsSorted($eDate), 'un vendredi n\'a pas les modes du vendredi')
			};

		}

	}

	/**
	 * Un jour sans mode est refusé par owned, sous le groupe des modes, et une seule fois pour tout le lot :
	 * le message ne nomme pas le jour, deux jours vides le répéteraient à l'identique.
	 */
	public function testPointsWeekdayEmptyOnce(): void {

		$eShop = $this->createShop(hasPoint: TRUE);
		$ePointA = $this->createPoint('Marché');

		$input = $this->getInput($eShop, [2, 4, 5], array_merge($this->getNextWeekdays(2, 2), $this->getNextWeekdays(4, 2), $this->getNextWeekdays(5, 2)));
		$input['points'] = [2 => [(string)$ePointA['id']]];

		$fw = new \FailWatch();
		DateLib::prepareCollection($eShop, $input);

		$this->assertEquals([['Date::points.owned', 'points']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'l\'erreur de modes n\'est pas une, ou pas sous le groupe des modes');
		$this->assertTrue(array_filter($fw->format(), fn(array $fail) => $fail[1] === NULL) === [], 'points.owned n\'a pas de message');

	}

	/** Un mode supprimé ou d'une autre structure ne se pose sur aucune date ; mêlé à un mode actif, il est écarté. */
	public function testPointsNotOwnedRefused(): void {

		$eShop = $this->createShop(hasPoint: TRUE);
		$ePointA = $this->createPoint('Marché');
		$ePointDeleted = $this->createPoint('Ancien marché');

		PointLib::delete($ePointDeleted);

		$ePointOther = new Point([
			'name' => 'Marché étranger '.uniqid(),
			'structure' => \structure\StructureLib::getById(\structure\FixtureLib::F2),
			'type' => Point::PLACE,
			'place' => 'Marché étranger'
		]);

		// Sans build() : il jugerait le nom, le lieu, l'adresse et les créneaux que saisit le gérant ; le test pose un mode complet et éprouve son usage, pas sa saisie
		$this->inStructure($ePointOther['structure'], fn() => PointLib::create($ePointOther));

		$dates = $this->getNextWeekdays(2, 2);

		foreach([$ePointDeleted, $ePointOther] as $ePointRefused) {

			$input = $this->getInput($eShop, [2], $dates);
			$input['points'] = [2 => [(string)$ePointRefused['id']]];

			$fw = new \FailWatch();
			$cDate = DateLib::prepareCollection($eShop, $input);

			$this->assertTrue($fw->has('Date::points.owned'), 'le mode '.$ePointRefused['id'].' est accepté seul');
			$this->assertTrue($cDate->empty());

		}

		$input = $this->getInput($eShop, [2], $dates);
		$input['points'] = [2 => [(string)$ePointA['id'], (string)$ePointDeleted['id'], (string)$ePointOther['id']]];

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $input);

		$this->assertTrue($fw->ok(), (string)$fw);

		foreach($cDate as $eDate) {
			$this->assertEquals([$ePointA['id']], $eDate['points'], 'un mode supprimé ou étranger est resté sur la date');
		}

	}

	/**
	 * Une valeur de modes mal formée, qu'aucun écran ne poste mais qu'un POST forgé peut porter, est refusée
	 * par build() sous le groupe des modes. Avant l'étape ids, un tableau imbriqué partait dans whereId('IN')
	 * et levait une PDOException : une erreur 500 au lieu d'un refus.
	 */
	public function testPointsMalformedRefused(): void {

		$eShop = $this->createShop(hasPoint: TRUE);
		$ePointA = $this->createPoint('Marché');

		$malformed = [
			'tableau imbriqué' => [[(string)$ePointA['id']]],
			'clé imbriquée' => ['a' => ['b' => (string)$ePointA['id']]],
			'id suivi de lettres' => [$ePointA['id'].'x'],
			'id négatif' => ['-'.$ePointA['id']],
			'mêlé à un id juste' => [(string)$ePointA['id'], [(string)$ePointA['id']]]
		];

		foreach($malformed as $case => $points) {

			$input = $this->getInput($eShop, [2], $this->getNextWeekdays(2, 2));
			$input['points'] = [2 => $points];

			$fw = new \FailWatch();

			try {
				$cDate = DateLib::prepareCollection($eShop, $input);
			} catch(\Throwable $e) {
				$this->assertTrue(FALSE, $case.' : exception levée au lieu d\'un refus ('.get_class($e).')');
				continue;
			}

			$this->assertEquals([['Date::points.ids', 'points']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), $case.' : pas refusé par points.ids sous le groupe des modes');
			$this->assertTrue(array_filter($fw->format(), fn(array $fail) => $fail[1] === NULL) === [], $case.' : points.ids n\'a pas de message');
			$this->assertTrue($cDate->empty(), $case.' : une date est construite');

		}

	}

	/** Les modes d'un jour décoché sont désactivés à l'écran ; postés quand même, ils ne sont jamais lus. */
	public function testPointsOfUncheckedDayIgnored(): void {

		$eShop = $this->createShop(hasPoint: TRUE);
		$ePointA = $this->createPoint('Marché');
		$ePointB = $this->createPoint('Ferme');

		$input = $this->getInput($eShop, [2], $this->getNextWeekdays(2, 2));
		$input['points'] = [
			2 => [(string)$ePointA['id']],
			5 => [(string)$ePointB['id']]
		];

		$fw = new \FailWatch();
		$cDate = DateLib::prepareCollection($eShop, $input);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals(2, $cDate->count());

		foreach($cDate as $eDate) {
			$this->assertEquals([$ePointA['id']], $eDate['points']);
		}

	}

	/**
	 * Préremplissage arbitré le 13/09/2026 : les modes actifs de la dernière date du même jour, rien pour
	 * un jour jamais livré, et l'unique mode partout quand la structure n'en a qu'un, quel que soit l'historique.
	 */
	public function testPointsPrefill(): void {

		$eShop = $this->createShop(hasPoint: TRUE);
		$ePointA = $this->createPoint('Marché');
		$ePointB = $this->createPoint('Ferme');
		$ePointC = $this->createPoint('Épicerie');

		$tuesdays = $this->getNextWeekdays(2, 2);
		$friday = $this->getNextWeekdays(5, 1)[0];

		$createDate = function(string $deliveryDate, array $points) use($eShop) {

			DateLib::create(new Date([
				'shop' => $eShop,
				'type' => Date::PRIVATE,
				'structure' => $this->eStructure,
				'status' => Date::ACTIVE,
				'orderStartAt' => date('Y-m-d H:i:s', strtotime($deliveryDate.' -3 days')),
				'orderEndAt' => date('Y-m-d H:i:s', strtotime($deliveryDate.' -1 day')),
				'deliveryDate' => $deliveryDate,
				'points' => $points,
				'catalogs' => [],
				'source' => 'date-catalog'
			]));

		};

		// Le mardi le plus récent l'emporte sur le précédent, et son mode supprimé depuis n'est pas repris
		$createDate($tuesdays[0], [$ePointA['id']]);
		$createDate($tuesdays[1], [$ePointB['id'], $ePointC['id']]);

		// Deux dates le même vendredi : la dernière créée l'emporte
		$createDate($friday, [$ePointA['id']]);
		$createDate($friday, [$ePointB['id']]);

		PointLib::delete($ePointC);

		$ccPoint = PointLib::getByStructure($this->eStructure);

		$this->assertTrue($ccPoint->linearize()->count() > 1, 'la structure de référence n\'a qu\'un mode actif : le cas R1 ne se monte pas');

		$points = DateLib::getPointsByShop($eShop, $ccPoint);

		$this->assertEquals([1, 2, 3, 4, 5, 6, 7], array_keys($points));
		$this->assertEquals([$ePointB['id']], $points[2], 'le mardi ne reprend pas les modes actifs du dernier mardi');
		$this->assertEquals([$ePointB['id']], $points[5], 'le vendredi ne reprend pas la dernière date créée');

		foreach([1, 3, 4, 6, 7] as $weekday) {
			$this->assertEquals([], $points[$weekday], 'le jour '.$weekday.', jamais livré, a des modes cochés');
		}

		// Une structure à un seul mode actif le coche tous les jours, y compris le vendredi dont la dernière date porte un autre mode
		$ccPointSingle = new \Collection([Point::PLACE => new \Collection([$ePointA['id'] => $ePointA])])->setDepth(2);

		$this->assertEquals(array_fill(1, 7, [$ePointA['id']]), DateLib::getPointsByShop($eShop, $ccPointSingle), 'le mode unique n\'est pas coché tous les jours');

	}

	/** Le panneau d'une boutique qui demande un mode rend une colonne par jour, désactivée pour un jour décoché, et préremplie. */
	public function testPanelRendersPointsByWeekday(): void {

		$eShop = $this->createShop(hasPoint: TRUE);
		// Sans catalogue, le panneau rend l'écran qui en propose un et non la grille des modes (testPanelWithoutCatalogOffersTwoWays)
		$this->createCatalog($this->eStructure);
		$ePointA = $this->createPoint('Marché');

		$action = $this->runPage('createCollection', 'GET', ['shop' => $eShop['id']]);

		$this->assertEquals(\ViewAction::class, get_class($action), 'le panneau ne s\'ouvre pas sur une boutique qui demande un mode');

		$property = new \ReflectionProperty(\ViewAction::class, 'data');
		$data = $property->getValue($action);

		$panel = new DateUi()->createCollection($data->e, $data->windows, $data->calendar, $data->points);
		$html = $panel->body;

		for($weekday = 1; $weekday <= 7; $weekday++) {
			$this->assertEquals(1, preg_match('/<input[^>]*name="points\['.$weekday.'\]\[\]"[^>]*value="'.$ePointA['id'].'"[^>]*>/', $html, $match), 'la case du jour '.$weekday.' manque');
			$this->assertTrue(str_contains($match[0], 'disabled'), 'la case du jour '.$weekday.', décoché sur une boutique sans date, est postée');
		}

		$this->assertTrue(str_contains($html, 'date-points-days hide'), 'la grille s\'affiche sans aucun jour coché');

		// Date::points.owned part avec le wrapper points : sans lui dans le DOM, l'erreur tombe dans le bandeau du panneau
		$this->assertEquals(1, preg_match('/<div[^>]*data-wrapper="points"/', $html), 'le groupe des modes ne porte pas le wrapper points');

	}

	/**
	 * Sans catalogue, le panneau d'une boutique personnelle ne porte plus le formulaire : il montre ses
	 * deux issues, créer un catalogue ou programmer une seule date. Le cas de la boutique collective ne
	 * bouge pas, son message et ses issues n'étant pas les mêmes.
	 *
	 * La collection vide se pose sur l'élément, comme la page la poserait pour une structure qui n'en a
	 * aucun : le test garde ainsi la main sur le cas, quels que soient les catalogues de la structure.
	 */
	public function testPanelWithoutCatalogOffersTwoWays(): void {

		$eShop = $this->createShop();

		$action = $this->runPage('createCollection', 'GET', ['shop' => $eShop['id']]);

		$property = new \ReflectionProperty(\ViewAction::class, 'data');
		$data = $property->getValue($action);

		$data->e['cCatalog'] = new \Collection();

		$html = new DateUi()->createCollection($data->e, $data->windows, $data->calendar, $data->points)->body;

		$this->assertFalse(str_contains($html, '<form'), 'le panneau sans catalogue porte encore le formulaire');

		// L'adresse est écrite en clair et non par `StructureUi::urlSellingCatalog()` : un contrôle qui
		// appelle la méthode qu'il vérifie resterait vert si elle changeait de cible
		$this->assertTrue(str_contains($html, 'href="/ferme/'.$this->eStructure['id'].'/catalogues"'), 'la création de catalogue ne pointe pas les catalogues de la structure de la boutique');
		$this->assertTrue(str_contains($html, 'href="/shop/date:create?shop='.$eShop['id'].'&continuous=0"'), 'la création d\'une seule date manque');

		// Une boutique collective garde son formulaire : le gérant ne crée pas un catalogue à la place de ses producteurs
		$data->e['shop']['shared'] = TRUE;

		$htmlShared = new DateUi()->createCollection($data->e, $data->windows, $data->calendar, $data->points)->body;

		$this->assertTrue(str_contains($htmlShared, '<form'), 'le panneau d\'une boutique collective sans catalogue perd son formulaire');

	}

}
?>
