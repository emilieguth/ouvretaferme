<?php
namespace shop;

class DateLib extends DateCrud {

	const COLLECTION_MAX = 366;

	// La plus longue période d'une série de dates, en années : la boutique, le bureau de l'AMAP et le
	// producteur la lisent tous ici. Le refus `Date::periodEnd.long` (`ui/Alert.u.php`) la dit en
	// toutes lettres et change avec elle.
	const PERIOD_YEARS = 2;

	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		return function(Date $eDate) {

			$eDate->expects([
				'shop' => ['hasPoint', 'shared']
			]);

			$eShop = $eDate['shop'];

			$properties = ['continuous'];

			if($eDate['continuous'] !== TRUE) {

				$properties = array_merge($properties, [
					'orderStartAt', 'orderEndAt',
					'deliveryDate',
				]);

			}

			$properties[] = 'source';

			if($eDate['continuous'] !== TRUE or $eShop->isPersonal()) {
				$properties[] = 'catalogs';
				$properties[] = 'productsList';
			}

			if($eDate['shop']['hasPoint']) {
				$properties[] = 'points';
			}

			return $properties;

		};

	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return function(Date $eDate) {

			$eDate->expects([
				'shop' => ['hasPoint']
			]);

			$properties = ['orderStartAt', 'orderEndAt'];

			if($eDate['deliveryDate'] !== NULL) {

				$properties = array_merge($properties, [
					'deliveryDate', 'description'
				]);

			}

			if($eDate['shop']->isPersonal()) {
				$properties[] = 'catalogs';
			}

			if(
				$eDate['shop']['hasPoint'] and
				$eDate->isExpired() === FALSE
			) {
				$properties[] = 'points';
			}

			return $properties;

		};

	}

	public static function getAlwaysByShop(Shop $eShop): Date {

		return Date::model()
			->select(Date::model()->getProperties())
			->whereShop($eShop)
			->whereDeliveryDate(NULL)
			->get();

	}

	private static function getLastByWeekday(Shop $eShop, array $properties): \Collection {

		$datesLast = Date::model()
			->select([
				'lastDeliveryDate' => new \Sql('MAX(deliveryDate)')
			])
			->whereShop($eShop)
			->whereDeliveryDate('!=', NULL)
			->group(new \Sql('WEEKDAY(deliveryDate)'))
			->getCollection()
			->getColumn('lastDeliveryDate');

		return Date::model()
			->select($properties)
			->whereShop($eShop)
			->whereDeliveryDate('IN', $datesLast)
			->sort(['deliveryDate' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

	}

	public static function getPointsByShop(Shop $eShop, \Collection $ccPoint): array {

		$pointsActive = $ccPoint->linearize()->getIds();

		if(count($pointsActive) === 1) {
			return array_fill(1, 7, $pointsActive);
		}

		$points = [];

		foreach(self::getLastByWeekday($eShop, ['deliveryDate', 'points']) as $eDate) {

			$weekday = (int)date('N', strtotime($eDate['deliveryDate']));

			$points[$weekday] ??= array_values(array_intersect($eDate['points'], $pointsActive));

		}

		for($weekday = 1; $weekday <= 7; $weekday++) {
			$points[$weekday] ??= [];
		}

		ksort($points);

		return $points;

	}

	public static function getWindowsByShop(Shop $eShop): array {

		$cDate = self::getLastByWeekday($eShop, ['deliveryDate', 'orderStartAt', 'orderEndAt']);

		$windows = [];
		$windowLatest = NULL;
		$recentFrom = NULL;

		foreach($cDate as $eDate) {

			if($eDate['orderStartAt'] === NULL or $eDate['orderEndAt'] === NULL) {
				continue;
			}

			$weekday = (int)date('N', strtotime($eDate['deliveryDate']));

			if(array_key_exists($weekday, $windows)) {
				continue;
			}

			$recentFrom ??= new \DateTimeImmutable($eDate['deliveryDate'])->modify('-27 days')->format('Y-m-d');

			$delivery = new \DateTimeImmutable($eDate['deliveryDate']);

			$windows[$weekday] = [
				'orderStartDays' => $delivery->diff(new \DateTimeImmutable(substr($eDate['orderStartAt'], 0, 10)))->days,
				'orderStartHour' => substr($eDate['orderStartAt'], 11, 5),
				'orderEndDays' => $delivery->diff(new \DateTimeImmutable(substr($eDate['orderEndAt'], 0, 10)))->days,
				'orderEndHour' => substr($eDate['orderEndAt'], 11, 5),
				'recent' => ($eDate['deliveryDate'] >= $recentFrom)
			];

			$windowLatest ??= ['recent' => FALSE] + $windows[$weekday];

		}

		$windowLatest ??= [
			'orderStartDays' => 3,
			'orderStartHour' => '08:00',
			'orderEndDays' => 1,
			'orderEndHour' => '23:59',
			'recent' => FALSE
		];

		for($weekday = 1; $weekday <= 7; $weekday++) {

			$windows[$weekday] ??= $windowLatest;
			$windows[$weekday]['orderStartWeekday'] = self::getWeekdayBefore($weekday, $windows[$weekday]['orderStartDays']);
			$windows[$weekday]['orderEndWeekday'] = self::getWeekdayBefore($weekday, $windows[$weekday]['orderEndDays']);

		}

		ksort($windows);

		return $windows;

	}

	public static function getWeekdayBefore(int $weekday, int $daysBefore): int {
		return (($weekday - $daysBefore - 1) % 7 + 7) % 7 + 1;
	}

	public static function isPeriodValid(mixed $periodStart, mixed $periodEnd): bool {
		return (self::getPeriodFailure($periodStart, $periodEnd) === NULL);
	}

	/** Le dernier jour d'une période qui commence à `$periodStart`, la veille du même jour `PERIOD_YEARS` ans plus tard. */
	public static function getPeriodEndMax(string $periodStart): string {
		return new \DateTimeImmutable($periodStart)->modify('+'.self::PERIOD_YEARS.' years -1 day')->format('Y-m-d');
	}

	/**
	 * Ce qui refuse une période, chaque cause sous sa clé de `Date` : une borne absente ou mal formée
	 * (`periodEnd.check`), une fin avant le début (`periodEnd.order`), une période de plus de
	 * `PERIOD_YEARS` ans (`periodEnd.long`, dont le message dit la fin la plus lointaine). NULL pour une
	 * période admise.
	 */
	public static function getPeriodFailure(mixed $periodStart, mixed $periodEnd): ?string {

		if(\Filter::check('date', $periodStart) === FALSE or \Filter::check('date', $periodEnd) === FALSE) {
			return 'periodEnd.check';
		} else if($periodEnd < $periodStart) {
			return 'periodEnd.order';
		} else if($periodEnd > self::getPeriodEndMax($periodStart)) {
			return 'periodEnd.long';
		} else {
			return NULL;
		}

	}

	/**
	 * La période d'une série de dates, que `prepareCollection()` refuse invalide ou commencée. Un aperçu
	 * qui compte les dates avant l'envoi passe par elle, pour dire le même refus avant le clic au lieu
	 * de compter des dates que l'envoi ne créera pas.
	 */
	public static function checkPeriod(mixed $periodStart, mixed $periodEnd): bool {

		$failure = self::getPeriodFailure($periodStart, $periodEnd);

		if($failure !== NULL) {
			Date::fail($failure, ($failure === 'periodEnd.long') ? [self::getPeriodEndMax($periodStart)] : []);
			return FALSE;
		}

		if($periodStart < \Clock::date()) {
			Date::fail('periodStart.expired', wrapper: 'periodEnd');
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Un jour du même jour de la semaine que `$dayFirst`, et pas avant lui, tombe-t-il sur le rythme qui part de
	 * `$dayFirst` : toutes les une à quatre semaines, ou chaque mois au même rang (le 3e mardi) ? Un mois sans
	 * cinquième occurrence du jour prend sa dernière. Les abonnements suivent le même rythme
	 * (`\pass\OfferLib::getRhythmDates()`).
	 */
	public static function isOnRhythm(\DateTimeImmutable $dayFirst, \DateTimeImmutable $day, string $frequency): bool {

		$weeks = intdiv($dayFirst->diff($day)->days, 7);
		$rank = (int)ceil((int)$day->format('j') / 7);
		$rankFirst = (int)ceil((int)$dayFirst->format('j') / 7);

		return match($frequency) {
			\series\Repeat::W1 => TRUE,
			\series\Repeat::W2 => ($weeks % 2 === 0),
			\series\Repeat::W3 => ($weeks % 3 === 0),
			\series\Repeat::W4 => ($weeks % 4 === 0),
			\series\Repeat::M1 => ($rank === $rankFirst or ($rank < $rankFirst and (int)$day->format('j') + 7 > (int)$day->format('t'))),
		};

	}

	// $windowsEnd : [jour de la semaine => ['orderEndDays' => …, 'orderEndHour' => …]], comme le panneau les poste.
	// Une période refusée ne porte aucune date : `periodFailure` dit pourquoi (`getPeriodFailure()`), et
	// `periodEndMax` la fin la plus lointaine qu'un refus `periodEnd.long` nomme.
	public static function getCalendarByShop(Shop $eShop, string $periodStart, string $periodEnd, string $frequency, array $days, array $windowsEnd = [], array $datesUnchecked = []): array {

		$days = array_intersect($days, range(1, 7));

		$dates = [];
		$months = [];

		$periodFailure = self::getPeriodFailure($periodStart, $periodEnd);
		$isPeriodValid = ($periodFailure === NULL);

		if($isPeriodValid and $days !== []) {

			$daysFirst = [];

			for(
				$day = new \DateTimeImmutable($periodStart);
				$day->format('Y-m-d') <= $periodEnd;
				$day = $day->modify('+1 day')
			) {

				$weekday = (int)$day->format('N');

				if(in_array($weekday, $days) === FALSE) {
					continue;
				}

				$dayFirst = $daysFirst[$weekday] ??= $day;

				if(self::isOnRhythm($dayFirst, $day, $frequency)) {
					$dates[] = $day->format('Y-m-d');
				}

			}

		}

		$datesOccupied = self::getOccupiedByShop($eShop, $dates);
		$datesOpen = [];
		$datesClosed = [];
		$datesChecked = [];

		foreach($dates as $date) {

			$day = new \DateTimeImmutable($date);
			$weekday = (int)$day->format('N');

			$isOccupied = in_array($date, $datesOccupied);
			$isClosed = self::isOrderClosed(self::getWindowAt($date, $windowsEnd[$weekday]['orderEndDays'] ?? NULL, $windowsEnd[$weekday]['orderEndHour'] ?? NULL));
			$isUnchecked = in_array($date, $datesUnchecked);

			// Une date occupée ne se change pas ici, sauf quand l'appelant la rend modifiable
			// (`isEditable`) : elle se décoche alors pour être annulée, ou se coche pour être rétablie
			// quand elle l'est déjà (`isCanceled`).
			$months[$day->format('Y-m')][$date] = [
				'weekday' => $weekday,
				'day' => (int)$day->format('j'),
				'isOccupied' => $isOccupied,
				'isClosed' => ($isOccupied === FALSE and $isClosed),
				'isUnchecked' => $isUnchecked,
				'isEditable' => FALSE,
				'isCanceled' => FALSE
			];

			if($isOccupied) {
				continue;
			}

			if($isClosed) {
				$datesClosed[] = $date;
				continue;
			}

			$datesOpen[] = $date;

			if($isUnchecked === FALSE) {
				$datesChecked[] = $date;
			}

		}

		return [
			'periodStart' => $periodStart,
			'periodEnd' => $periodEnd,
			'isPeriodValid' => $isPeriodValid,
			'periodFailure' => $periodFailure,
			'periodEndMax' => ($periodFailure === 'periodEnd.long') ? self::getPeriodEndMax($periodStart) : NULL,
			'frequency' => $frequency,
			'days' => $days,
			'months' => $months,
			'dates' => $dates,
			'datesOccupied' => $datesOccupied,
			'datesOpen' => $datesOpen,
			'datesClosed' => $datesClosed,
			'datesChecked' => $datesChecked
		];

	}

	public static function getOccupiedByShop(Shop $eShop, array $dates): array {

		if($dates === []) {
			return [];
		}

		return Date::model()
			->whereShop($eShop)
			->whereDeliveryDate('IN', $dates)
			->getColumn('deliveryDate');

	}

	public static function prepareCollection(Shop $eShop, array $input, ?string $origin = NULL): \Collection {

		$eShop->expects(['structure', 'type', 'hasPoint', 'shared']);

		$cDate = new \Collection();

		$periodStart = $input['periodStart'] ?? NULL;
		$periodEnd = $input['periodEnd'] ?? NULL;

		if(self::checkPeriod($periodStart, $periodEnd) === FALSE) {
			return $cDate;
		}

		$days = array_unique(array_map(fn($day) => var_filter($day, 'int'), var_filter($input['days'] ?? NULL, 'array')));

		if(
			$days === [] or
			array_diff($days, range(1, 7)) !== []
		) {
			Date::fail('days.check');
			return $cDate;
		}

		$dates = array_unique(var_filter($input['dates'] ?? NULL, 'array'), SORT_REGULAR);

		if(count($dates) > self::COLLECTION_MAX) {
			Date::fail('dates.max', [count($dates) - self::COLLECTION_MAX]);
			return $cDate;
		}

		foreach($dates as $date) {

			if(
				\Filter::check('date', $date) === FALSE or
				$date < $periodStart or
				$date > $periodEnd or
				in_array((int)date('N', strtotime($date)), $days) === FALSE
			) {
				Date::fail('dates.check');
				return $cDate;
			}

		}

		$dates = array_diff($dates, self::getOccupiedByShop($eShop, $dates));
		sort($dates);

		if($dates === []) {
			Date::fail('dates.empty');
			return $cDate;
		}

		// Fail::log() ne dédoublonne pas : une fenêtre fausse ne se signale qu'une fois par jour de la semaine,
		// et une erreur dont le message ne nomme pas le jour arrête la boucle
		$weekdaysFailed = [];

		foreach($dates as $date) {

			$weekday = (int)date('N', strtotime($date));

			if(in_array($weekday, $weekdaysFailed)) {
				continue;
			}

			$eDate = new Date([
				'shop' => $eShop,
				'structure' => $eShop['structure'],
				'type' => $eShop['type'],
				'continuous' => FALSE
			]);

			$l = new \PropertyList('create', origin: $origin)->setWrapper(fn(string $property) => match($property) {
				'orderStartAt' => 'orderStartHour['.$weekday.']',
				'orderEndAt', 'deliveryDate' => 'orderEndHour['.$weekday.']',
				default => $property
			});

			$eDate->build(self::getPropertiesCreate()($eDate), [
				'continuous' => FALSE,
				'orderStartAt' => self::getWindowAt($date, $input['orderStartDays'][$weekday] ?? NULL, $input['orderStartHour'][$weekday] ?? NULL),
				'orderEndAt' => self::getWindowAt($date, $input['orderEndDays'][$weekday] ?? NULL, $input['orderEndHour'][$weekday] ?? NULL),
				'deliveryDate' => $date,
				'source' => 'date-catalog',
				'catalogs' => $input['catalogs'] ?? NULL,
				'points' => $input['points'][$weekday] ?? NULL
			], $l);

			$invalid = $l->getInvalid();

			if(array_intersect($invalid, ['catalogs', 'points']) !== []) {
				break;
			}

			if($invalid !== []) {
				$weekdaysFailed[] = $weekday;
				continue;
			}

			if(self::isOrderClosed($eDate['orderEndAt'])) {
				Date::fail('orderEndAt.expired', [$date, $weekday], wrapper: 'orderEndHour['.$weekday.']');
				$weekdaysFailed[] = $weekday;
				continue;
			}

			$cDate->append($eDate);

		}

		return $cDate;

	}

	public static function prepareShopCollection(\Collection $cDate): void {

		$eShop = ShopLib::getById($cDate->first()['shop']);

		$cDate->validateProperty('shop', $eShop);

		foreach($cDate as $eDate) {
			$eDate['shop'] = $eShop;
		}

		self::applyHasSales($cDate);
		self::applyHasDistribution($cDate);

	}

	public static function applyHasSales(\Collection $cDate): void {

		$datesSold = \selling\Sale::model()
			->whereShopDate('IN', $cDate)
			->group('shopDate')
			->getColumn('shopDate')
			->getIds();

		foreach($cDate as $eDate) {
			$eDate['hasSales'] = in_array($eDate['id'], $datesSold);
		}

	}

	/**
	 * Le jumeau d'`applyHasSales()` pour le calendrier d'une AMAP. Une sélection déléguée part en requête
	 * séparée, sans l'alias `m1` qu'une condition corrélée demanderait, donc le drapeau ne peut pas venir
	 * de `Date::getSelection()`.
	 *
	 * Il se pose dans les lectures qui alimentent l'écran d'une boutique, et non depuis la page comme
	 * `applyHasSales()` : la roue d'une livraison le lit en lecture comme en sélection, sur les dates à
	 * venir comme sur celles des mois dépliés, et un appelant qui l'oublierait rendrait un geste que
	 * `delete()` refuse.
	 *
	 * Pas de `group()` ici, là où les ventes en ont besoin : `amapDistribution` porte `UNIQUE(shopDate)`.
	 */
	public static function applyHasDistribution(\Collection $cDate): void {

		$datesDistributed = \amap\Distribution::model()
			->whereShopDate('IN', $cDate)
			->getColumn('shopDate')
			->getIds();

		foreach($cDate as $eDate) {
			$eDate['hasDistribution'] = in_array($eDate['id'], $datesDistributed);
		}

	}

	public static function getWindowsByCollection(\Collection $cDate): array {

		$windows = [];

		foreach($cDate as $eDate) {

			$weekday = (int)date('N', strtotime($eDate['deliveryDate']));
			$delivery = new \DateTimeImmutable($eDate['deliveryDate']);

			$window = [
				'orderStartDays' => $delivery->diff(new \DateTimeImmutable(substr($eDate['orderStartAt'], 0, 10)))->days,
				'orderStartHour' => substr($eDate['orderStartAt'], 11, 5),
				'orderEndDays' => $delivery->diff(new \DateTimeImmutable(substr($eDate['orderEndAt'], 0, 10)))->days,
				'orderEndHour' => substr($eDate['orderEndAt'], 11, 5),
			];

			if(array_key_exists($weekday, $windows)) {
				$windows[$weekday] = array_map(fn($value, $valueNew) => ($value === $valueNew) ? $value : NULL, $windows[$weekday], $window);
				$windows[$weekday] = array_combine(array_keys($window), $windows[$weekday]);
			} else {
				$windows[$weekday] = $window;
			}

		}

		foreach($windows as $weekday => $window) {
			$windows[$weekday]['orderStartWeekday'] = ($window['orderStartDays'] === NULL) ? NULL : self::getWeekdayBefore($weekday, $window['orderStartDays']);
			$windows[$weekday]['orderEndWeekday'] = ($window['orderEndDays'] === NULL) ? NULL : self::getWeekdayBefore($weekday, $window['orderEndDays']);
		}

		ksort($windows);

		return $windows;

	}

	public static function getCatalogsByCollection(\Collection $cDate): ?array {

		$catalogs = [];

		foreach($cDate as $eDate) {

			$catalogsDate = $eDate['catalogs'];

			if($catalogsDate !== NULL) {
				sort($catalogsDate);
			}

			$catalogs[] = json_encode($catalogsDate);

		}

		$catalogs = array_unique($catalogs);

		return (count($catalogs) === 1) ? $cDate->first()['catalogs'] : NULL;

	}

	public static function prepareOrderCollection(\Collection $cDate, array $input): void {

		// Une fenêtre fausse l'est pour toutes les livraisons de son jour : elle ne se signale qu'une fois
		$weekdaysFailed = [];

		foreach($cDate as $eDate) {

			$weekday = (int)date('N', strtotime($eDate['deliveryDate']));

			if(in_array($weekday, $weekdaysFailed)) {
				continue;
			}

			$l = new \PropertyList('update')->setWrapper(fn(string $property) => match($property) {
				'orderStartAt' => 'orderStartHour['.$weekday.']',
				'orderEndAt' => 'orderEndHour['.$weekday.']',
				default => $property
			});

			$eDate->build(['orderStartAt', 'orderEndAt'], [
				'orderStartAt' => self::getWindowAt($eDate['deliveryDate'], $input['orderStartDays'][$weekday] ?? NULL, $input['orderStartHour'][$weekday] ?? NULL),
				'orderEndAt' => self::getWindowAt($eDate['deliveryDate'], $input['orderEndDays'][$weekday] ?? NULL, $input['orderEndHour'][$weekday] ?? NULL),
			], $l);

			if($l->getInvalid() !== []) {
				$weekdaysFailed[] = $weekday;
			}

		}

	}

	public static function updateOrderCollection(\Collection $cDate): void {

		Date::model()->beginTransaction();

			foreach($cDate as $eDate) {
				self::update($eDate, ['orderStartAt', 'orderEndAt']);
			}

		Date::model()->commit();

	}

	public static function prepareCatalogsCollection(\Collection $cDate, array $input): void {

		foreach($cDate as $eDate) {

			$l = new \PropertyList('update', origin: 'collection');

			$eDate->build(['catalogs'], $input, $l);

			// Les mêmes catalogues sont refusés pour toutes les livraisons
			if($l->getInvalid() !== []) {
				break;
			}

		}

	}

	public static function updateCatalogsCollection(\Collection $cDate): void {

		Date::model()->beginTransaction();

			foreach($cDate as $eDate) {
				self::update($eDate, ['catalogs']);
			}

		Date::model()->commit();

	}

	public static function deleteCollection(\Collection $cDate): void {

		Date::model()->beginTransaction();

			foreach($cDate as $eDate) {
				self::delete($eDate);
			}

		Date::model()->commit();

	}

	// Le calendrier et l'envoi en décident de la même façon, à l'heure du serveur
	private static function isOrderClosed(?string $orderEndAt): bool {
		return ($orderEndAt !== NULL and $orderEndAt <= \Clock::datetime());
	}

	// En jours du calendrier et non en secondes, qu'un changement d'heure fausserait d'une heure
	public static function getWindowAt(string $date, mixed $days, mixed $hour): ?string {

		$days = var_filter($days, '?int');

		if(
			$days === NULL or
			$days < 0 or
			\Filter::check('time', $hour) === FALSE
		) {
			return NULL;
		}

		return new \DateTimeImmutable($date)->modify('-'.$days.' days')->format('Y-m-d').' '.substr($hour, 0, 5).':00';

	}

	public static function getUpcomingByShop(Shop $eShop): \Collection {

		$cDate = Date::model()
			->select(Date::model()->getProperties())
			->select([
				'sales' => self::delegateSales()
			])
			->whereShop($eShop)
			->where('deliveryDate IS NULL OR deliveryDate >= CURRENT_DATE')
			->sort(['deliveryDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		self::applyHasDistribution($cDate);

		return $cDate;

	}

	public static function getByIdAndShop(int $id, Shop $eShop, \structure\Structure $eStructureBound = new \structure\Structure()): Date {

		$eDate = new Date();

		Date::model()
			->select(Date::model()->getProperties())
			->select([
				'sales' => self::delegateSales($eStructureBound)
			])
			->whereId($id)
			->whereShop($eShop)
			->get($eDate);

		if($eDate->notEmpty()) {
			self::applyHasDistribution(new \Collection([$eDate['id'] => $eDate]));
		}

		return $eDate;

	}

	/**
	 * Les livraisons à venir, dans l'ordre de `getUpcomingByShop()`, puis les `$past` dernières passées, de
	 * la plus récente à la plus ancienne. Une seule lecture, pour que les ventes et les distributions ne
	 * soient comptées qu'une fois : la sous-requête rend la date de la plus ancienne passée retenue, et
	 * plusieurs livraisons ce jour-là en font lire davantage, d'où le découpage qui suit.
	 */
	public static function getRecentByShop(Shop $eShop, int $past, \structure\Structure $eStructureBound = new \structure\Structure()): array {

		$pastFrom = new DateModel()
			->select(['deliveryDate'])
			->whereShop($eShop)
			->whereDeliveryDate('<', new \Sql('CURRENT_DATE'))
			->sort(['deliveryDate' => SORT_DESC, 'id' => SORT_DESC])
			->getSql(offset: $past - 1, number: 1);

		$cDate = Date::model()
			->select(Date::model()->getProperties())
			->select([
				'sales' => self::delegateSales($eStructureBound),
				'past' => new \Sql('deliveryDate IS NOT NULL AND deliveryDate < CURRENT_DATE', 'bool')
			])
			->whereShop($eShop)
			->where('deliveryDate IS NULL OR deliveryDate >= CURRENT_DATE OR deliveryDate >= COALESCE('.$pastFrom.', \'1000-01-01\')')
			->sort(['deliveryDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		self::applyHasDistribution($cDate);

		$cDateUpcoming = $cDate->find(fn(Date $eDate) => $eDate['past'] === FALSE, clone: FALSE);
		$cDatePast = $cDate->find(fn(Date $eDate) => $eDate['past'], clone: FALSE)->reverse(preserveKeys: TRUE);

		// slice() ne borne pas la longueur au nombre d'éléments
		return [$cDateUpcoming, $cDatePast->slice(0, min($past, $cDatePast->count()), preserveKeys: TRUE)];

	}

	public static function getPastMonthsByShop(Shop $eShop, bool $hasVat, \structure\Structure $eStructureBound = new \structure\Structure()): array {

		$month = 'DATE_FORMAT(m1.deliveryDate, \'%Y-%m\')';

		$cDate = Date::model()
			->select([
				'month' => new \Sql($month),
				'dates' => new \Sql('COUNT(*)', 'int'),
				'types' => new \Sql('GROUP_CONCAT(DISTINCT m1.type)')
			])
			->whereShop($eShop)
			->whereDeliveryDate('<', new \Sql('CURRENT_DATE'))
			->group(new \Sql($month))
			->sort(new \Sql($month.' DESC'))
			->getCollection();

		if($cDate->empty()) {
			return [];
		}

		$isValid = 'm1.preparationStatus IN (\''.\selling\Sale::CONFIRMED.'\', \''.\selling\Sale::PREPARED.'\', \''.\selling\Sale::DELIVERED.'\')';
		$amount = $hasVat ?
			'IF(m2.type = \''.Date::PRIVATE.'\', m1.priceIncludingVat, m1.priceExcludingVat)' :
			'm1.priceExcludingVat';

		$cSale = \selling\Sale::model()
			->join(Date::model(), 'm1.shopDate = m2.id')
			->select([
				'month' => new \Sql('DATE_FORMAT(m2.deliveryDate, \'%Y-%m\')'),
				'countValid' => new \Sql('SUM('.$isValid.')', 'int'),
				'amountValid' => new \Sql('SUM(IF('.$isValid.', '.$amount.', 0))', 'float')
			])
			->where('m1.profile', \selling\Sale::SALE)
			->where('m1.structure', $eStructureBound, if: $eStructureBound->notEmpty())
			->where('m2.shop', $eShop)
			->where('m2.deliveryDate', '<', new \Sql('CURRENT_DATE'))
			->group(new \Sql('DATE_FORMAT(m2.deliveryDate, \'%Y-%m\')'))
			->getCollection(NULL, NULL, 'month');

		$months = [];

		foreach($cDate as $eDate) {

			$types = explode(',', $eDate['types']);

			$months[$eDate['month']] = [
				'dates' => $eDate['dates'],
				'type' => (count($types) === 1) ? $types[0] : NULL,
				'countValid' => $cSale[$eDate['month']]['countValid'] ?? 0,
				'amountValid' => $cSale[$eDate['month']]['amountValid'] ?? 0.0
			];

		}

		return $months;

	}

	public static function getPastByMonths(Shop $eShop, array $months, \structure\Structure $eStructureBound = new \structure\Structure()): \Collection {

		$ccDate = new \Collection()->setDepth(2);

		if($months === []) {
			return $ccDate;
		}

		$periods = array_map(function(string $month) {
			$start = Date::model()->format($month.'-01');
			return '(m1.deliveryDate BETWEEN '.$start.' AND LAST_DAY('.$start.'))';
		}, $months);

		$cDate = Date::model()
			->select(Date::model()->getProperties())
			->select([
				'sales' => self::delegateSales($eStructureBound)
			])
			->whereShop($eShop)
			->where(new \Sql(implode(' OR ', $periods)))
			->whereDeliveryDate('<', new \Sql('CURRENT_DATE'))
			->sort(['deliveryDate' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

		self::applyHasDistribution($cDate);

		foreach($cDate as $eDate) {

			$month = substr($eDate['deliveryDate'], 0, 7);

			if($ccDate->offsetExists($month) === FALSE) {
				$ccDate[$month] = new \Collection();
			}

			$ccDate[$month][$eDate['id']] = $eDate;

		}

		return $ccDate;

	}

	private static function delegateSales(\structure\Structure $eStructureBound = new \structure\Structure()): \selling\SaleModel {

		return self::countSales()
			->whereProfile(\selling\Sale::SALE)
			->whereStructure($eStructureBound, if: $eStructureBound->notEmpty())
			->group('shopDate')
			->delegateArray('shopDate', callback: fn($value) => $value ?? self::getSalesEmpty());

	}

	public static function applySales(Date $eDate, \structure\Structure $eStructureBound = new \structure\Structure()): void {

		$sales = self::countSales()
			->whereProfile(\selling\Sale::SALE)
			->whereStructure($eStructureBound, if: $eStructureBound->notEmpty())
			->whereShopDate($eDate)
			->get()
			->getArrayCopy();

		if($sales['count'] === 0) {
			$sales = self::getSalesEmpty();
		}

		$eDate['sales'] = $sales;

	}

	public static function applySummary(Date $eDate, \structure\Structure $eStructure, bool $hasVat, \structure\Structure $eStructureBound = new \structure\Structure()): void {

		$eDate->expects(['shop', 'type', 'deliveryDate', 'sales']);

		$valid = [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED];

		if($eDate['deliveryDate'] === NULL) {
			$cDateHistory = new \Collection();
		} else {
			$cDateHistory = Date::model()
				->select(['id', 'type', 'deliveryDate'])
				->select([
					'sales' => self::delegateSales($eStructureBound)
				])
				->whereShop($eDate['shop'])
				->where(new \Sql('m1.deliveryDate < '.Date::model()->format($eDate['deliveryDate']).' OR (m1.deliveryDate = '.Date::model()->format($eDate['deliveryDate']).' AND m1.id <= '.$eDate['id'].')'))
				->sort(['deliveryDate' => SORT_DESC, 'id' => SORT_DESC])
				->getCollection(0, 10, 'id');
		}

		$eDatePrevious = ($cDateHistory->count() > 1) ? $cDateHistory->slice(1, 1)->first() : new Date();

		foreach($cDateHistory as $eDateHistory) {
			$eDateHistory['amountValid'] = round($eDateHistory->getAmountValid($hasVat), 2);
		}

		$eDate['eDatePrevious'] = $eDatePrevious;
		$eDate['cDateHistory'] = $cDateHistory->reverse(preserveKeys: TRUE);

		$amount = $eDate->getAmountValid($hasVat);

		if($eDatePrevious->empty()) {
			$eDate['variations'] = NULL;
		} else {

			$amountPrevious = $eDatePrevious->getAmountValid($hasVat);

			$eDate['variations'] = [
				'sales' => $eDate['sales']['countValid'] - $eDatePrevious['sales']['countValid'],
				'amount' => ($amountPrevious > 0) ? round(($amount - $amountPrevious) / $amountPrevious * 100, 1) : NULL,
				'basket' => ($eDatePrevious['sales']['countValid'] > 0) ? round(($eDate->getAverageBasket($hasVat) / $eDatePrevious->getAverageBasket($hasVat) - 1) * 100, 1) : NULL,
			];

		}

		// Un client déjà venu a passé, dans la même boutique, une vente valide sur une autre date avant celle-ci
		$mSaleBefore = new \selling\SaleModel()
			->where('s1.shop', new \Sql('m1.shop'))
			->where('s1.customer', new \Sql('m1.customer'))
			->where('s1.shopDate', '!=', new \Sql('m1.shopDate'))
			->where('s1.createdAt', '<', new \Sql('m1.createdAt'))
			->where('s1.profile', \selling\Sale::SALE)
			->where('s1.preparationStatus', 'IN', $valid);

		$customers = \selling\Sale::model()
			->select([
				'customers' => new \Sql('COUNT(DISTINCT m1.customer)', 'int'),
				'customersReturning' => new \Sql('COUNT(DISTINCT IF('.$mSaleBefore->existsSql().', m1.customer, NULL))', 'int')
			])
			->whereShopDate($eDate)
			->whereStructure($eStructureBound, if: $eStructureBound->notEmpty())
			->whereProfile(\selling\Sale::SALE)
			->wherePreparationStatus('IN', $valid)
			->get();

		$eDate['customers'] = $customers['customers'];
		$eDate['customersReturning'] = $customers['customersReturning'];
		$eDate['customersNew'] = $customers['customers'] - $customers['customersReturning'];

		// Le filtre se pose sur le singleton que getSummaryByDate() construit ensuite : sans lui, un
		// panier composé et ses ingrédients comptent tous les deux dans la part du chiffre d'affaires
		\selling\AnalyzeLib::filterItemComposition($eStructure);

		$cItem = \selling\ItemLib::getSummaryByDate($eStructureBound, $eDate)
			->sort(['price' => SORT_DESC]);

		$eDate['cItemSummary'] = $cItem;

		// Même regroupement que ChartUi::buildPie(), qui ne rassemble les suivants qu'au-delà de sept produits
		if($cItem->count() > 7) {
			$eDate['cItemSummaryTop'] = $cItem->slice(0, 6, preserveKeys: TRUE);
			$eDate['itemsOther'] = [
				'count' => $cItem->count() - 6,
				'price' => $cItem->slice(6)->sum('price')
			];
		} else {
			$eDate['cItemSummaryTop'] = $cItem;
			$eDate['itemsOther'] = NULL;
		}

	}

	// Les clés de countSales(), à zéro : une date sans vente se lit comme les autres
	private static function getSalesEmpty(): array {

		return [
			'count' => 0,
			'countValid' => 0,
			'countConfirmed' => 0,
			'listConfirmed' => NULL,
			'amountIncludingVat' => 0.0,
			'amountValidIncludingVat' => 0.0,
			'amountValidExcludingVat' => 0.0
		];

	}

	public static function countSales(): \selling\SaleModel {

		$isValid = 'preparationStatus IN (\''.\selling\Sale::CONFIRMED.'\', \''.\selling\Sale::PREPARED.'\', \''.\selling\Sale::DELIVERED.'\')';

		return \selling\Sale::model()
				->select([
					'count' => new \Sql('COUNT(*)', 'int'),
					'countValid' => new \Sql('SUM('.$isValid.')', 'int'),
					'countConfirmed' => new \Sql('SUM(preparationStatus = \''.\selling\Sale::CONFIRMED.'\')', 'int'),
					'listConfirmed' => new \Sql('GROUP_CONCAT(IF(preparationStatus = \''.\selling\Sale::CONFIRMED.'\', id, NULL))'),
					// Une vente vidée de ses articles reste valide avec un prix NULL (SaleLib::recalculate()), et SUM() rend NULL quand
					// toutes les lignes le sont
					'amountIncludingVat' => new \Sql('COALESCE(SUM(priceIncludingVat), 0)', 'float'),
					'amountValidIncludingVat' => new \Sql('COALESCE(SUM(IF('.$isValid.', priceIncludingVat, 0)), 0)', 'float'),
					'amountValidExcludingVat' => new \Sql('COALESCE(SUM(IF('.$isValid.', priceExcludingVat, 0)), 0)', 'float'),
				]);

	}

	public static function create(Date $e): void {

		switch($e['source']) {

			case 'date-direct' :

				$e->expects(['cOffer']);

				$e['catalogs'] = NULL;

				break;

		}

		Date::model()->beginTransaction();

			Date::model()->insert($e);

			if($e['source'] === 'date-direct') {

				foreach($e['cOffer'] as $eOffer) {
					$eOffer['date'] = $e;
					$eOffer['type'] = $e['type'];
					$eOffer['structure'] = $e['structure'];
				}

				\catalog\OfferLib::createCollection($e, $e['cOffer']);

			}

		Shop::model()->commit();

	}

	public static function createCollection(\Collection $cDate): void {

		Date::model()->beginTransaction();

			foreach($cDate as $eDate) {
				self::create($eDate);
			}

		Date::model()->commit();

	}

	public static function updatePoint(Date $eDate, Point $ePoint, bool $status, \Collection $ccPoint): void {

		$points = $eDate['points'];

		if($status) {
			if(in_array($ePoint['id'], $points) === FALSE) {
				$points[] = $ePoint['id'];
			}
		} else {
			array_delete($points, $ePoint['id']);
		}

		if(array_intersect($points, $ccPoint->getIds()) === []) {
			Date::fail('points.check');
			return;
		}

		if($points !== $eDate['points']) {

			$eDate['points'] = $points;

			Date::model()->update($eDate, $eDate->extracts(['points']));

		}

	}

	public static function countPoints(Date $eDate, \Collection $ccPoint): int {

		$eDate->expects(['points']);

		return count(array_intersect($eDate['points'], $ccPoint->getIds()));

	}

	public static function update(Date $e, array $properties): void {

		Date::model()->beginTransaction();

			parent::update($e, $properties);

			// Une date qui prend un catalogue ne garde pas en double les produits choisis un par un qu'il
			// contient : le catalogue les vend à leur place, avec son stock
			if(
				in_array('catalogs', $properties) and
				$e['catalogs'] !== NULL
			) {
				\catalog\OfferLib::deleteCollection(\catalog\OfferLib::getDirectInCatalogs($e, $e['catalogs']));
			}

			if(
				in_array('deliveryDate', $properties) and
				$e['deliveryDate'] !== NULL
			) {
				SaleLib::updateDeliveredAtByDate($e);
			}

		Date::model()->commit();

	}

	public static function updateCatalog(Date $eDate, \catalog\Catalog $eCatalog, bool $status): void {

		$catalogs = $eDate['catalogs'];

		if($status) {
			if(in_array($eCatalog['id'], $catalogs) === FALSE) {
				$catalogs[] = $eCatalog['id'];
			}
		} else {
			array_delete($catalogs, $eCatalog['id']);
		}

		if($catalogs !== $eDate['catalogs']) {

			$eDate['catalogs'] = array_merge($catalogs);

			Date::model()
				->select(['catalogs'])
				->update($eDate);

		}

	}

	public static function deleteCatalogsByShop(Shop $eShop, \Collection $cCatalog): void {

		foreach($cCatalog as $eCatalog) {

			Date::model()
				->whereShop($eShop)
				->where('JSON_CONTAINS(catalogs, \''.$eCatalog['id'].'\')')
				->update([
					'catalogs' => new \Sql(Date::model()->pdo()->api->jsonRemove('catalogs', $eCatalog['id']))
				]);

		}

	}

	public static function delete(Date $e): void {

		if(\selling\Sale::model()
			->whereShopDate($e)
			->exists()) {
			throw new \NotExpectedAction('Existing sales.');
		}

		// La distribution d'une AMAP se retire du calendrier, elle ne se supprime pas : la ligne porte le
		// créneau du collectif et les dates d'envoi de ses e-mails, que la date de boutique ne sait pas
		// reprendre. `deleteCollection()` boucle ici, le geste groupé reçoit donc la même garde.
		if(\amap\Distribution::model()
			->whereShopDate($e)
			->exists()) {
			throw new \NotExpectedAction('Existing distribution.');
		}

		Date::model()->beginTransaction();

			\catalog\Offer::model()
				->whereDate($e)
				->delete();

			Date::model()->delete($e);

		Date::model()->commit();

	}

	public static function setSort(\structure\Structure $eStructure, string $sort): string {

		if(in_array($sort, [\structure\Member::CUSTOMER, \structure\Member::POINT])) {
			return \structure\MemberLib::setView('viewShopSort', $eStructure, $sort);
		} else {
			return $eStructure->getView('viewShopSort');
		}

	}

	public static function calculateStructureSelected(Shop $eShop, \structure\Structure $eStructure, bool $hasRequest, int $structureRequested): \structure\Structure {

		if($eShop['shared'] === FALSE) {
			return new \structure\Structure();
		}

		if($eShop->canSelectStructure($eStructure) === FALSE) {
			return $eStructure;
		}

		$eShop->expects(['cShare']);

		$eShare = $hasRequest ?
			($eShop['cShare'][$structureRequested] ?? new Share()) :
			($eShop['cShare'][$eStructure['id']] ?? new Share());

		return $eShare->empty() ? new \structure\Structure() : $eShare['structure'];

	}

	// find() clone par défaut : calculatePresent() et calculateUnfolded() rendent l'instance de cDateUpcoming, sur laquelle la page pose ensuite hasSales et la gestion
	public static function calculatePresent(Shop $eShop): Date {

		$eShop->expects(['cDateUpcoming']);

		return $eShop['cDateUpcoming']->find(fn(Date $eDate) => $eDate['deliveryDate'] !== NULL, limit: 1, clone: FALSE, default: new Date());

	}

	/**
	 * Les dernières livraisons datées, à venir comprises : les à venir sont toutes après les passées, donc
	 * les plus lointaines d'abord, puis les passées, que la lecture a déjà triées dans le même ordre.
	 */
	public static function calculateLast(Shop $eShop, int $number): \Collection {

		$eShop->expects(['cDateUpcoming', 'cDatePast']);

		$cDate = $eShop['cDateUpcoming']
			->find(fn(Date $eDate) => $eDate['deliveryDate'] !== NULL)
			->reverse(preserveKeys: TRUE)
			->mergeCollection($eShop['cDatePast'], reindex: FALSE);

		// slice() ne borne pas la longueur au nombre d'éléments
		return $cDate->slice(0, min($number, $cDate->count()), preserveKeys: TRUE);

	}

	public static function calculateUnfolded(Shop $eShop, Date $eDateRequested): Date {

		$eShop->expects(['cDateUpcoming', 'eDatePastLast']);

		if($eDateRequested->notEmpty()) {
			return $eDateRequested;
		}

		$eDatePresent = self::calculatePresent($eShop);

		if($eDatePresent->notEmpty()) {
			return $eDatePresent;
		}

		return $eShop['cDateUpcoming']->find(fn(Date $eDate) => (
			$eDate['deliveryDate'] === NULL and
			$eDate['status'] === Date::ACTIVE
		), limit: 1, clone: FALSE, default: $eShop['eDatePastLast']);

	}

	public static function loadSales(Shop $eShop, Date $eDate, \structure\Structure $eStructureSelected, string $sort, int $page, ?string $sales = NULL, \structure\Structure $eStructureBound = new \structure\Structure()): void {

		$eDate['eStructureSelected'] = $eStructureSelected;
		$eDate['salesFilter'] = $sales;

		self::applySales($eDate, $eStructureBound);

		$eDate['page'] = $page;
		$eDate['number'] = 200;

		// Le filtre se pose sur le singleton Sale::model() juste avant chaque requête : la lecture le consomme
		self::applySalesFilter($sales);
		$eDate['cxSale'] = \selling\SaleLib::getByDate($eShop, $eDate, $eStructureSelected, $sort, $eDate['page'], $eDate['number']);
		$count = $eDate['cxSale']->countByDepth();

		if($count < $eDate['number']) {
			$eDate['nSale'] = $count + $eDate['page'] * $eDate['number'];
		} else {
			self::applySalesFilter($sales);
			$eDate['nSale'] = \selling\SaleLib::countByDate($eDate, $eStructureSelected);
		}

		$eDate['structure'] = $eShop['structure'];
		$eDate['shop'] = $eShop;

	}

	public static function applySalesFigures(Date $eDate, \structure\Structure $eStructureSelected, array $sales): void {

		foreach($sales as $filter) {

			$property = match($filter) {
				Date::SALES_ALL => 'salesAll',
				Date::SALES_WEEK => 'salesWeek',
				Date::SALES_TO_DELIVER => 'salesToDeliver'
			};

			$eDate[$property] = self::getSalesFigures($eDate, $eStructureSelected, $filter);

		}

	}

	private static function getSalesFigures(Date $eDate, \structure\Structure $eStructureSelected, string $sales): array {

		self::applySalesFilter($sales);

		$figures = self::countSales()
			->whereProfile(\selling\Sale::SALE)
			->whereShopDate($eDate)
			->whereStructure($eStructureSelected, if: $eStructureSelected->notEmpty())
			->get()
			->getArrayCopy();

		return ($figures['count'] === 0) ? self::getSalesEmpty() : $figures;

	}

	public static function applySalesFilter(?string $sales): void {

		if($sales === NULL) {
			return;
		}

		$mSale = \selling\Sale::model();

		match($sales) {
			Date::SALES_ALL => $mSale->where('m1.preparationStatus', 'IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED]),
			Date::SALES_WEEK => $mSale
				->where('m1.preparationStatus', 'IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
				->where('m1.createdAt', '>=', date('Y-m-d H:i:s', \Clock::shift('-7 days'))),
			Date::SALES_TO_DELIVER => $mSale->where('m1.preparationStatus', 'IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED]),
		};

	}

	public static function loadManagement(\structure\Structure $eStructure, Shop $eShop, Date $eDate, \structure\Structure $eStructureSelected, string $sort, int $page, ?string $sales = NULL, \structure\Structure $eStructureBound = new \structure\Structure()): void {

		if(
			$eShop->isShared() and
			$eDate['deliveryDate'] === NULL
		) {
			\shop\ShopLib::applySharedCatalogs($eShop, $eDate);
		}

		self::loadSales($eShop, $eDate, $eStructureSelected, $sort, $page, $sales, $eStructureBound);

		$eDate['cCatalog'] = $eDate['catalogs'] ?
			\catalog\CatalogLib::getByIds($eDate['catalogs']) :
			new \Collection();

		$cOffer = \catalog\OfferLib::getByDate($eDate);

		// Les restrictions ne nomment que les clients et les groupes de la structure qui ouvre l'écran : celle qui anime une
		// boutique collective ne lit pas les fiches de ses producteurs (shop/api/Share_0_1beta.a.php), et lit le nombre de
		// clients et de groupes auxquels leurs offres se restreignent (OfferUi::getLimits()). Avant la fusion des produits
		// vendus hors offre, dont les listes d'exclusion valent NULL.
		$cOfferOwned = $cOffer->find(fn($eOffer) => $eOffer['structure']->is($eStructure));
		$eDate['cCustomer'] = \selling\CustomerLib::getRestrictedByCollection($cOfferOwned);
		$eDate['cCustomerGroup'] = \selling\CustomerGroupLib::getRestrictedByCollection($cOfferOwned);

		// Uniquement les boutiques avec un seul producteur et des dates de livraison
		if($eDate['deliveryDate'] !== NULL) {
			$cOffer->mergeCollection(\catalog\OfferLib::aggregateBySales($eDate, $cOffer));
		}

		$cOffer->sort(['product' => ['name']], natural: TRUE);

		if($eShop['shared']) {

			$eDate['cStructure'] = $eShop['cShare']->getColumnCollection('structure', index: 'structure');

			if($eDate['eStructureSelected']->notEmpty()) {
				$cOffer->filter(fn($eProduct) => $eProduct['structure']->is($eDate['eStructureSelected']));
			}

		} else {

			$eDate['cStructure'] = $eDate['catalogs'] ?
				\structure\StructureLib::getByIds($eDate['cCatalog']->getColumnCollection('structure'), index: 'id') :
				new \Collection([
					$eStructure['id'] => $eStructure
				]);

		}

		if($eDate->isPast()) {
			$cOffer->filter(fn($eProduct) => $eProduct['sold'] > 0);
		}

		// Les familles se rangent après les filtres et le compte : la porteuse d'une famille n'est pas une
		// offre en vente, et n'a pas de ventes à elle que le filtre des dates passées pourrait lire.
		$eDate['nProduct'] = $cOffer->count();

		$cOffer = \catalog\OfferLib::reorderVariants($cOffer, \catalog\OfferLib::getFamilyProducts($cOffer));
		$cOffer->sort(['product' => ['name']], natural: TRUE);

		// Après le rangement des familles, que le compte descend comme la boutique. Une vente passée ne
		// prend plus de commande : aucun produit n'y manque.
		$eDate['nProductVatRateMissing'] = $eDate->isPast() ? 0 : \catalog\OfferLib::countVatRateMissing($cOffer);

		\catalog\OfferLib::applyIndexing($eShop, $eDate, $cOffer);

		$eDate['cCategory'] = $eShop->isShared() ?
			\product\CategoryLib::getByStructures($eShop['cShare']->getColumnCollection('structure')) :
			\product\CategoryLib::getByStructure($eShop['structure']);

		$eDate['ccPoint'] = \shop\PointLib::getByDate($eDate);
		

	}

	public static function getMostRelevantByShop(Shop $eShop, bool $one = FALSE, bool $withSales = FALSE): Date|\Collection {

		return self::getMostRelevantByShops(new \Collection([$eShop['id'] => $eShop]), $one, $withSales)[$eShop['id']];

	}

	/**
	 * La livraison qui attend les produits de l'accueil : une date qui n'est pas close, la prochaine
	 * à venir, puis la vente en continu, puis la dernière passée, la plus récente d'un même jour. Vide
	 * quand chaque date est close.
	 */
	public static function getForWelcome(Shop $eShop): Date {

		return Date::model()
			->select(Date::getSelection())
			->whereShop($eShop)
			->whereStatus('!=', Date::CLOSED)
			->sort(new \Sql('CASE WHEN deliveryDate >= CURRENT_DATE THEN 0 WHEN deliveryDate IS NULL THEN 1 ELSE 2 END, IF(deliveryDate >= CURRENT_DATE, deliveryDate, NULL) ASC, deliveryDate DESC, id DESC'))
			->get();

	}

	public static function getMostRelevantByShops(\Collection $cShop, bool $one = FALSE, bool $withSales = FALSE, \structure\Structure $eStructureBound = new \structure\Structure()): \Collection {

		// Une sélection neuve par requête : la délégation des ventes porte le singleton Sale::model(),
		// dont la première requête exécutée consomme la configuration
		$select = function() use($withSales, $eStructureBound): array {

			$select = Date::getSelection();

			if($withSales) {
				$select['sales'] = self::delegateSales($eStructureBound);
			}

			return $select;

		};

		$ccDate = new \Collection()->setDepth(2);

		foreach($cShop as $eShop) {
			$ccDate[$eShop['id']] = new \Collection();
		}

		$cDate = new \Collection();

		if($cShop->notEmpty()) {

			$cDate->mergeCollection(Date::model()
				->select($select())
				->whereShop('IN', $cShop)
				->whereStatus(Date::ACTIVE)
				->whereDeliveryDate('>=', new \Sql('CURRENT_DATE'))
				->sort([
					'deliveryDate' => SORT_ASC,
					'id' => SORT_ASC
				])
				->getCollection());

			$cDate->mergeCollection(Date::model()
				->select($select())
				->whereShop('IN', $cShop)
				->whereStatus(Date::ACTIVE)
				->whereDeliveryDate(NULL)
				->getCollection());

		}

		foreach($cDate as $eDate) {
			$ccDate[$eDate['shop']['id']][$eDate['id']] = $eDate;
		}

		// Pas de date ouverte ou à venir : chercher la dernière
		$cShopPast = $cShop->find(fn(Shop $eShop) => $ccDate[$eShop['id']]->empty());

		if($cShopPast->notEmpty()) {

			$cDatePast = Date::model()
				->select($select())
				->whereShop('IN', $cShopPast)
				->where(
					new \Sql('(m1.shop, m1.deliveryDate)'),
					'IN',
					new DateModel()
						->select(['shop', 'deliveryDate' => new \Sql('MAX(deliveryDate)', 'date')])
						->whereShop('IN', $cShopPast)
						->whereDeliveryDate('<', new \Sql('CURRENT_DATE'))
						->group('shop')
						->getSql()
				)
				->sort(['id' => SORT_DESC])
				->getCollection();

			foreach($cDatePast as $eDate) {

				// Deux dates livrées le même jour atteignent toutes deux le maximum : la plus récente l'emporte
				if($ccDate[$eDate['shop']['id']]->empty()) {
					$ccDate[$eDate['shop']['id']][$eDate['id']] = $eDate;
				}

			}

		}

		$cDateRelevant = new \Collection();

		foreach($ccDate as $shopId => $cDateShop) {

			if($one) {
				$cDateRelevant[$shopId] = $cDateShop->find(fn(Date $eDate) => $eDate['deliveryDate'] !== NULL and $eDate['isOrderable'], limit: 1, clone: FALSE, default: fn() => $cDateShop->first() ?? new Date());
			} else {
				$cDateRelevant[$shopId] = $cDateShop;
			}

		}

		return $cDateRelevant;

	}

	public static function getSelected(\Collection $cDate, ?int $dateId): Date {

		if($dateId !== NULL and $cDate->offsetExists($dateId)) {
			return $cDate[$dateId];
		}

		return $cDate->find(fn(Date $eDate) => $eDate->acceptOrder(), limit: 1, clone: FALSE, default: fn() => $cDate->first() ?? new Date());

	}

	public static function findDelivery(\Collection $cDate): \Collection {
		return $cDate->find(fn(Date $eDate) => $eDate['deliveryDate'] !== NULL, clone: FALSE);
	}

	public static function findDeliveryByState(\Collection $cDate): \Collection {

		$cDateDelivery = self::findDelivery($cDate);

		return new \Collection([
			'orderable' => $cDateDelivery->find(fn(Date $eDate) => $eDate['isOrderable'], clone: FALSE),
			'soon' => $cDateDelivery->find(fn(Date $eDate) => ($eDate['isOrderable'] === FALSE and $eDate['isSoonOpen']), clone: FALSE),
			'closed' => $cDateDelivery->find(fn(Date $eDate) => ($eDate['isOrderable'] or $eDate['isSoonOpen']) === FALSE, clone: FALSE),
		]);

	}

	public static function findVisible(Shop $eShop, \Collection $cDate, Date $eDateSelected): \Collection {

		$eDateNext = $cDate
			->find(fn(Date $eDate) => $eDate['deliveryDate'] !== NULL and $eDate['isSoonOpen'], clone: FALSE)
			->sort(['orderStartAt' => SORT_ASC, 'deliveryDate' => SORT_ASC, 'id' => SORT_ASC])
			->first() ?? new Date();

		return $cDate->find(function(Date $eDate) use($eShop, $eDateSelected, $eDateNext) {

			if($eDate->is($eDateSelected)) {
				return TRUE;
			}

			if($eDate['deliveryDate'] === NULL) {
				return ($eDate->acceptOrder() or $eDate->acceptOrderSoon());
			}

			if($eDate['isOrderable']) {
				return TRUE;
			}

			return match($eShop['datesNotOpen']) {
				Shop::NEXT => $eDate->is($eDateNext),
				Shop::ALL => $eDate['isSoonOpen'],
				Shop::HIDE => FALSE
			};

		}, clone: FALSE);

	}

	/**
	 * Ne laisse sur chaque livraison que les catalogues de la liste, les autres la quittant.
	 *
	 * Une livraison qui n'en garde aucun reste une livraison à catalogue, sans produit : elle reste
	 * ouverte, et sa propriétaire choisit ensuite ce qu'elle y remet. La rendre directe (`catalogs`
	 * à `NULL`) reviendrait à changer son mode sans qu'on le lui ait demandé.
	 */
	public static function updateCatalogsOwned(\Collection $cDate, array $catalogs): void {

		Date::model()->beginTransaction();

			foreach($cDate as $eDate) {

				if($eDate->isDirect()) {
					continue;
				}

				$kept = array_values(array_intersect($eDate['catalogs'], $catalogs));

				if($kept === $eDate['catalogs']) {
					continue;
				}

				$eDate['catalogs'] = $kept;

				Date::model()
					->select(['catalogs'])
					->update($eDate);

			}

		Date::model()->commit();

	}

	/**
	 * Fait passer des dates du régime direct à celui des catalogues.
	 *
	 * `catalogs` vaut NULL sur une date dont les produits ont été choisis un par un, et un tableau
	 * dès qu'elle suit des catalogues : c'est cette distinction que `updateCatalog()` suppose déjà
	 * faite. Une boutique collective ne connaît que le second régime.
	 */
	public static function updateCatalogsFromDirect(\Collection $cDate): void {

		Date::model()->beginTransaction();

			foreach($cDate as $eDate) {

				if($eDate->isDirect() === FALSE) {
					continue;
				}

				$eDate['catalogs'] = [];

				Date::model()
					->select(['catalogs'])
					->update($eDate);

			}

		Date::model()->commit();

	}

	public static function getUpcomingActiveByShop(Shop $eShop): \Collection {

		return Date::model()
			->select(Date::getSelection())
			->whereShop($eShop)
			->whereStatus(Date::ACTIVE)
			->where('deliveryDate IS NULL OR deliveryDate >= CURRENT_DATE')
			->sort(['deliveryDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function getFutureByShop(Shop $eShop): Date|\Collection {

		return Date::model()
			->select(Date::getSelection())
			->whereShop($eShop)
			->whereStatus(Date::ACTIVE)
			->where('orderEndAt > NOW()')
			->sort([
				'deliveryDate' => SORT_ASC
			])
			->getCollection(index: 'id');

	}

	/**
	 * Rattache la livraison à la campagne qui vient de l'annoncer, et rend FALSE si une autre exécution
	 * du cron l'a rattachée entre-temps : la condition et l'écriture sont atomiques, une lecture
	 * préalable laisserait annoncer deux fois la même livraison.
	 */
	public static function updateOpenCampaign(Date $e, \selling\Campaign $eCampaign): bool {

		$affected = Date::model()
			->whereOpenCampaign(NULL)
			->update($e, [
				'openCampaign' => $eCampaign
			]);

		if($affected === 0) {
			return FALSE;
		}

		$e['openCampaign'] = $eCampaign;

		return TRUE;

	}

	/**
	 * Marque les dates dont les commandes viennent de finir, puis l'annonce : aux abonnements aux webhooks dans
	 * la transaction de la marque, par notification et par e-mail après elle.
	 *
	 * ⚠️ Aucune levée n'est retenue ici. Une levée qui défait la transaction (interblocage, connexion perdue) sort
	 * de la passe sans marque ni événement, et la passe suivante reprend la date, dans sa fenêtre de six heures.
	 * Les dates suivantes de la collection ne sont alors pas traitées par cette passe et attendent elles aussi la
	 * suivante (accepté le 2026-11-23).
	 *
	 * La date d'une AMAP ne passe pas par ici : chaque contrat en commande par date y ferme à son délai, plus tôt ou
	 * plus tard que la date. amap l'annonce à chaque producteur à la plus tardive de ses fermetures, ses ventes nées,
	 * puis à l'AMAP et aux autres producteurs à la dernière fermeture de la date
	 * (`\amap\SaleLib::createDueByDistributions()`), par `emitOrdersClosed()`, `markEndEmailed()` et `sendEndEmail()`.
	 */
	public static function end(): void {

		// Seule la liste se lit sur tout le parc, et chaque date se relit puis se traite sous sa structure
		// (`runInStructure()`)
		$cDateEnded = Date::model()
			->select(['id', 'structure'])
			->whereDeliveryDate('!=', NULL)
			->where('orderEndAt BETWEEN NOW() - INTERVAL 6 HOUR AND NOW() - INTERVAL 10 MINUTE')
			->where('orderEndAt != orderEndEmailedAt OR orderEndEmailedAt IS NULL')
			->getCollection();

		foreach($cDateEnded as $eDateEnded) {
			\structure\StructureLib::runInStructure($eDateEnded['structure'], migrate: FALSE, closure: fn() => self::endDate($eDateEnded));
		}

	}

	private static function endDate(Date $eDateEnded): void {

		$eDate = Date::model()
			->select(self::getEndSelection())
			->whereDeliveryDate('!=', NULL)
			->where('orderEndAt BETWEEN NOW() - INTERVAL 6 HOUR AND NOW() - INTERVAL 10 MINUTE')
			->where('orderEndAt != orderEndEmailedAt OR orderEndEmailedAt IS NULL')
			->whereId($eDateEnded['id'])
			->get();

		if($eDate->empty()) {
			return;
		}

		if(
			$eDate['shop']['status'] === Shop::DELETED or
			$eDate['structure']->isAmap()
		) {
			return;
		}

		// La marque de la date et l'événement de la fin des commandes se valident ensemble : une passe
		// interrompue entre les deux laisserait une date marquée dont personne n'a rien su
		Date::model()->beginTransaction();

		// `orderEndEmailedAt` ne garde que le jour, et la sélection reprend donc la date à chaque passe de sa
		// fenêtre : c'est cette écriture, qui ne touche aucune ligne sur un jour inchangé, qui arrête la seconde
		if(
			Date::model()->update($eDate, [
				'orderEndEmailedAt' => $eDate['orderEndAt']
			]) === 0
		) {
			Date::model()->commit();
			return;
		}

		$cShare = $eDate['shop']['shared']
			? ShareLib::getByShop($eDate['shop'])
			: new \Collection();

		$cStructure = self::getStructuresByShare($eDate, $cShare);

		self::emitOrdersClosed($eDate, $cStructure);

		Date::model()->commit();

		NotificationLib::dateEnded($eDate, $cStructure);

		if($eDate['shop']['emailEndDate'] === FALSE) {
			return;
		}

		if($eDate['shop']['shared']) {

			self::sendEndEmail($eDate, new \structure\Structure(), $eDate['shop']['email'] ?? $eDate['structure']['legalEmail']);

			foreach($cShare as $eShare) {

				$to = $eShare['structure']['legalEmail'];
				self::sendEndEmail($eDate, $eShare['structure'], $to);

			}

		} else {

			$to = $eDate['shop']['email'] ?? $eDate['structure']['legalEmail'];
			self::sendEndEmail($eDate, $eDate['structure'], $to);

		}

	}

	/**
	 * Les structures qui vendent à une date : celle qui tient la boutique, et chaque participante d'une boutique
	 * collective (`$cShare`, vide sinon), indexées par identifiant. La structure qui tient une boutique collective
	 * en est aussi participante (`ShopLib::share()`) : la clé ne l'écrit qu'une fois.
	 */
	public static function getStructuresByShare(Date $eDate, \Collection $cShare): \Collection {

		$eDate->expects(['structure']);

		$cStructure = new \Collection();
		$cStructure[$eDate['structure']['id']] = $eDate['structure'];

		foreach($cShare as $eShare) {
			$cStructure[$eShare['structure']['id']] = $eShare['structure'];
		}

		return $cStructure;

	}

	/**
	 * Ce qu'une annonce de la fin des commandes lit de la date : sa boutique, ses réglages d'envoi et la structure qui
	 * la tient, que l'e-mail nomme (`MailUi::getOrderEnd()`).
	 */
	public static function getEndSelection(): array {

		return Date::getSelection() + [
			'shop' => ['name', 'shared', 'email', 'emailEndDate', 'status'],
			'structure' => \structure\StructureElement::getSelection()
		];

	}

	/**
	 * Annonce aux abonnements aux webhooks la fin des commandes d'une date à chaque structure de `$cStructure`, qui
	 * relisent toutes la date par `shopDate/{id}`. Appelée dans une transaction, avec la marque qui empêche une seconde
	 * annonce : celle de `end()`, celle de `markEndEmailed()`, ou, pour un producteur d'AMAP, celle de sa désignation
	 * sur la date (`\amap\DistributionHolderLib::reserveOrderEndEmail()`). Le type d'événement reste écrit par shop seul.
	 */
	public static function emitOrdersClosed(Date $eDate, \Collection $cStructure): void {

		foreach($cStructure as $eStructure) {
			\api\WebhookEventLib::emit($eStructure['id'], ApiObserverLib::WEBHOOK_DATE_ORDERS_CLOSED, 'shopDate', $eDate['id']);
		}

	}

	/**
	 * Marque une fois la fin des commandes d'une date qu'`end()` n'annonce pas, celle d'une AMAP, et l'annonce dans la
	 * même transaction aux abonnements des structures de `$cStructure` (`emitOrdersClosed()`). Rend `FALSE` quand la
	 * date était déjà marquée : deux passes qui se chevauchent n'annoncent qu'une fois, et une date marquée par
	 * l'ancien `end()` ne repart pas. La marque garde le jour de l'envoi, la fermeture de la date ne disant plus quand
	 * l'annonce part.
	 */
	public static function markEndEmailed(Date $eDate, \Collection $cStructure): bool {

		$eDate->expects(['id']);

		Date::model()->beginTransaction();

		$eDate['orderEndEmailedAt'] = \Clock::date();

		$marked = (Date::model()
			->select(['orderEndEmailedAt'])
			->whereOrderEndEmailedAt(NULL)
			->update($eDate) === 1);

		if($marked) {
			self::emitOrdersClosed($eDate, $cStructure);
		}

		Date::model()->commit();

		return $marked;

	}

	public static function sendEndEmail(Date $eDate, \structure\Structure $eStructure, string $to): void {

		[$sales, $cItem] = self::getEndSummary($eDate, $eStructure);

		new \mail\SendLib()
			->setTo($to)
			->setContent(...MailUi::getOrderEnd($eDate, $eStructure, $sales, $cItem))
			->send();

	}

	/**
	 * Ce que la fin des commandes d'une date compte : le nombre et le montant des ventes, et les
	 * produits commandés, pour toutes les structures de la date ou pour `$eStructure` seule. L'e-mail de
	 * la boutique le lit, et l'AMAP sans boutique en ligne pour le récapitulatif de la veille
	 * (`\amap\SaleLib::announceEndedByDistributions()`).
	 *
	 * @return array{0: array{number: int, priceExcludingVat: ?float, priceIncludingVat: ?float}, 1: \Collection}
	 */
	public static function getEndSummary(Date $eDate, \structure\Structure $eStructure): array {

		$sales = \selling\Sale::model()
			->select([
				'number' => new \Sql('COUNT(*)', 'int'),
				'priceExcludingVat' => new \Sql('SUM(COALESCE(priceExcludingVat, 0.0))', 'float'),
				'priceIncludingVat' => new \Sql('SUM(COALESCE(priceIncludingVat, 0.0))', 'float')
			])
			->whereShopDate($eDate)
			->whereStructure($eStructure, if: $eStructure->notEmpty())
			->whereProfile(\selling\Sale::SALE)
			->wherePreparationStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
			->get()
			->getArrayCopy();

		return [$sales, \selling\ItemLib::getSummaryByDate($eStructure, $eDate)];

	}

	public static function finish(): void {

		// Seule la liste se lit sur tout le parc, et chaque date se relit puis se ferme sous sa structure
		// (`runInStructure()`)
		$cDateFinished = Date::model()
			->select(['id', 'structure'])
			->whereDeliveryDate('<', new \Sql('CURRENT_DATE'))
			// MySQL n'ouvre aucun intervalle d'index pour un != sur un ENUM, même forcé : l'IN garde ce cron en range
			->whereStatus('IN', [Date::ACTIVE, Date::INACTIVE])
			->getCollection();

		foreach($cDateFinished as $eDateFinished) {
			\structure\StructureLib::runInStructure($eDateFinished['structure'], migrate: FALSE, closure: fn() => self::finishDate($eDateFinished));
		}

	}

	private static function finishDate(Date $eDateFinished): void {

		$eDate = Date::model()
			->select(Date::getSelection() + [
				'shop' => ['shared']
			])
			->whereDeliveryDate('<', new \Sql('CURRENT_DATE'))
			->whereStatus('IN', [Date::ACTIVE, Date::INACTIVE])
			->whereId($eDateFinished['id'])
			->get();

		if($eDate->empty()) {
			return;
		}

		// SharedPaymentLib::expire() attrape elle-même une erreur du prestataire de la carte : la prise ne sert qu'à
		// celle qui naîtrait hors d'elle, pour que le créneau se ferme quand même
		try {
			self::expireOpen($eDate);
		} catch(\payment\PartnerException $e) {
			trigger_error('Shared card attempts of date #'.$eDate['id'].' not expired: '.$e->getMessage(), E_USER_WARNING);
		}

		self::close($eDate, FALSE);

	}

	/**
	 * Une commande collective dont une part de carte reste ouverte se tranche d'abord, sous son propre verrou et hors de
	 * la transaction du créneau (`expireOpen()`). Celle qui reste au panier n'est pas annulée, ni une vente collective
	 * dont la tentative n'a pas encore expiré : le passage de `SaleLib::cancelExpired()` les reprend. Un appelant qui
	 * ferme le créneau sous sa propre transaction a tranché avant de l'ouvrir, et passe `$expire` à FALSE.
	 */
	public static function close(Date $eDate, bool $expire = TRUE): void {

		if($expire) {
			self::expireOpen($eDate);
		}

		Date::model()->beginTransaction();

			$affected = Date::model()
				->whereStatus('!=', Date::CLOSED)
				->update($eDate, [
					'status' => Date::CLOSED
				]);

			if($affected > 0) {

				$kept = SharedPaymentLib::getKeptByDate($eDate);

				$cSale = \selling\Sale::model()
					->select(\selling\Sale::getSelection())
					->whereShopDate($eDate)
					->wherePreparationStatus('IN', [\selling\Sale::BASKET, \selling\Sale::EXPIRED])
					->whereId('NOT IN', $kept, if: $kept !== [])
					->getCollection();

				[$cSale] = SaleLib::keepSubscriptionDue($cSale);

				\selling\SaleLib::updatePreparationStatusCollection($cSale, \selling\Sale::CANCELED);

			}

		Date::model()->commit();

	}

	/**
	 * Tranche les commandes collectives du créneau dont une part de carte reste ouverte (`SharedPaymentLib::expire()`),
	 * hors de toute transaction : chacune appelle le prestataire sous son propre verrou et valide ce qu'elle a fait.
	 */
	public static function expireOpen(Date $eDate): void {

		foreach(SharedPaymentLib::getOpenByDate($eDate) as $eSaleShared) {
			SharedPaymentLib::expire($eSaleShared);
		}

	}

}
