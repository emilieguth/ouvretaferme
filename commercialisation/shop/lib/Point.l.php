<?php
namespace shop;

class PointLib extends PointCrud {

	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		return function(Point $e) use($origin) {

			$properties = match($e['type']) {
				Point::PLACE => ['name', 'description', 'place', 'address'],
				Point::HOME => match($e['mode']) {
					Point::SHIPPING => ['name', 'description'],
					Point::TOUR => ['name', 'zone']
				}
			};

			return array_merge($properties, PointLib::getPropertiesSlot($e, $origin));

		};

	}

	/**
	 * Un point sur place n'a pas de mode de livraison, une livraison à domicile en a forcément un. Ce
	 * couple décide des champs attendus (getPropertiesCreate()) et se pose donc avant toute
	 * construction, hors de portée de build() : d'où cette règle, que ses appelants partagent.
	 */
	public static function acceptTypeAndMode(?string $type, ?string $mode): bool {

		return match($type) {
			Point::PLACE => $mode === NULL,
			Point::HOME => in_array($mode, [Point::TOUR, Point::SHIPPING], TRUE),
			default => FALSE
		};

	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return function(Point $e) use($origin) {

			return array_merge(PointLib::getPropertiesOptions($e), match($e['type']) {
				Point::PLACE => ['name', 'description', 'place', 'address'],
				Point::HOME => match($e['mode']) {
					Point::SHIPPING => ['name', 'description'],
					Point::TOUR => ['name', 'zone']
				}
			}, PointLib::getPropertiesSlot($e, $origin));

		};

	}

	public static function getPropertiesOptions(Point $e): array {

		if($e->acceptOptions() === FALSE) {
			return [];
		}

		$options = ['orderMin', 'shipping', 'shippingUntil', 'paymentOffline', 'paymentTransfer', 'paymentWallet'];

		if($e['hasCardPartner']) {
			$options[] = 'paymentCard';
		}

		if($e['structure']->conf(\structure\Feature::class)['hasWallet']) {
			$options[] = 'paymentWallet';
		}

		return $options;

	}

	/**
	 * L'API ne reçoit pas le créneau : ModuleApi::convertProperties() exige toute propriété listée
	 * dans le corps de la requête, et chaque création ou modification existante d'un point d'AMAP
	 * serait refusée. L'origine se teste donc avant l'élément.
	 */
	public static function getPropertiesSlot(Point $e, ?string $origin): array {

		if($origin === 'api' or $e->acceptSlot() === FALSE) {
			return [];
		}

		return ['slotStart', 'slotEnd'];

	}

	public static function getSelected(Shop $eShop, \Collection $ccPoint, \selling\Customer $eCustomer, \selling\Sale $eSale): Point {

		if($eSale->notEmpty()) {
			return $ccPoint->find(fn($ePoint) => $eSale['shopPoint']->notEmpty() and $ePoint->is($eSale['shopPoint']), depth: 2, limit: 1, default: new Point());
		} else {

			// On tente de sélectionner le point choisi lors de la précédente commande sur la même boutique
			$ePointLast = $eCustomer->notEmpty() ? \selling\Sale::model()
				->whereShop($eShop)
				->whereCustomer($eCustomer)
				->where('deliveredAt BETWEEN CURDATE() - INTERVAL 30 DAY AND CURDATE()')
				->sort(['deliveredAt' => SORT_DESC])
				->getValue('shopPoint', new Point()) : new Point();

			if($ePointLast->notEmpty()) {

				try {
					return $ccPoint->find(fn($ePoint) => $ePoint->is($ePointLast), depth: 2, limit: 1, default: fn() => throw new \Exception());
				} catch(\Exception) {
					// Pas de point trouvé
				}

			}

			return self::getDefaultSelected($ccPoint);

		}

	}

	public static function getDefaultSelected(\Collection $ccPoint): Point {

		$cPointPlace = ($ccPoint[Point::PLACE] ?? new \Collection());
		$cPointHome = ($ccPoint[Point::HOME] ?? new \Collection());

		if($cPointPlace->count() === 1 and $cPointHome->empty()) {
			return $cPointPlace->first();
		} else if($cPointHome->count() === 1 and $cPointPlace->empty()) {
			return $cPointHome->first();
		} else {
			return new Point();
		}

	}

	public static function getByDate(Date $eDate): \Collection {

		$eDate->expects(['points']);

		return Point::model()
			->select(Point::getSelection())
			->whereId('IN', $eDate['points'])
			->sort([
				'zone' => SORT_ASC,
				'name' => SORT_ASC,
				'type' => SORT_ASC,
				'place' => SORT_ASC
			])
			->getCollection(index: ['type', NULL]);

	}

	public static function applyToDates(\Collection $cDate): void {

		$ids = array_merge(...array_values($cDate->getColumn('points')));

		if($ids === []) {
			$cPoint = new \Collection();
		} else {
			$cPoint = Point::model()
				->select(Point::getSelection())
				->whereId('IN', $ids)
				->sort([
					'zone' => SORT_ASC,
					'name' => SORT_ASC,
					'type' => SORT_ASC,
					'place' => SORT_ASC
				])
				->getCollection(index: 'id');
		}

		foreach($cDate as $eDate) {
			$eDate['cPoint'] = $cPoint->find(fn(Point $ePoint) => in_array($ePoint['id'], $eDate['points']));
		}

	}

	public static function getByStructure(\structure\Structure $eStructure): \Collection {

		return Point::model()
			->select(Point::getSelection())
			->whereStatus(Point::ACTIVE)
			->whereStructure($eStructure)
			->sort([
				'status' => SORT_ASC,
				'zone' => SORT_ASC,
				'name' => SORT_ASC,
				'type' => SORT_ASC,
				'place' => SORT_ASC
			])
			->getCollection(index: ['type', NULL]);

	}

	public static function getAlphabeticalBySale(\selling\Sale $eSale): \Collection {

		return self::getAlphabeticalByStructure(
			$eSale['shopShared'] ?
				$eSale['shop']['structure'] :
				$eSale['structure']
		);

	}

	/**
	 * Les points actifs des dates à venir de la boutique, ceux que propose une vente de la boutique sans date : la
	 * souscription en ligne d'un abonnement, livrée sur plusieurs de ces dates.
	 */
	public static function getUpcomingByShop(Shop $eShop): \Collection {

		$eShop->expects(['structure']);

		$points = array_unique(array_merge(...Date::model()
			->select(['points'])
			->whereShop($eShop)
			->whereStatus(Date::ACTIVE)
			->whereDeliveryDate('>=', \Clock::date())
			->getColumn('points')));

		if($points === []) {
			return new \Collection();
		}

		return Point::model()
			->select(Point::getSelection())
			->whereId('IN', $points)
			->whereStructure($eShop['structure'])
			->whereStatus(Point::ACTIVE)
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function getValidBySale(\selling\Sale $eSale, mixed $point): Point {

		return Point::model()
			->select(\shop\Point::getSelection())
			->whereStatus(Point::ACTIVE)
			->whereId($point)
			->whereStructure(
				$eSale['shopShared'] ?
					$eSale['shop']['structure'] :
					$eSale['structure']
			)
			->get();

	}

	public static function getAlphabeticalByStructure(\structure\Structure $eStructure): \Collection {

		return Point::model()
			->select(Point::getSelection())
			->whereStatus(Point::ACTIVE)
			->whereStructure($eStructure)
			->sort([
				'name' => SORT_ASC,
			])
			->getCollection();

	}

	public static function getUsedByStructure(\structure\Structure $eStructure): array {

		$cDate = Date::model()
			->select(['shop', 'points'])
			->whereStructure($eStructure)
			->whereDeliveryDate('>', new \Sql('NOW() - INTERVAL 1 MONTH'))
			->getCollection();

		$points = [];

		foreach($cDate as $eDate) {

			$eShop = $eDate['shop'];

			foreach($eDate['points'] as $point) {
				$points[$point] ??= [];
				$points[$point][] = $eShop['id'];
			}

		}

		array_walk($points, fn(&$value) => $value = array_unique($value));

		return $points;

	}

	public static function create(Point $e, ?string $wrapper = NULL): void {

		$e->expects(['structure', 'type']);

		try {
			Point::model()->insert($e);
		} catch(\DuplicateException) {
			Point::fail('name.duplicate', wrapper: $wrapper);
		}

	}

	// Une écriture de masse, d'où le tableau de valeurs : chaque point suit de nouveau la carte de sa boutique
	public static function disableCard(\structure\Structure $eStructure): void {

		Point::model()
			->whereStructure($eStructure)
			->update([
				'paymentCard' => NULL
			]);

	}

	public static function update(Point $e, array $properties): void {

		try {
			parent::update($e, $properties);
		} catch(\DuplicateException) {
			Point::fail('name.duplicate');
		}

	}

	public static function delete(Point $ePoint): void {

		$ePoint->expects(['structure']);

		if(
			// Une date a déjà été créée avec ce point
			Date::model()
				->whereStructure($ePoint['structure'])
				->where('JSON_CONTAINS(points, \''.$ePoint['id'].'\')')
				->exists() or
			// Une vente a déjà été créée avec ce point
			\selling\Sale::model()
				->whereStructure($ePoint['structure'])
				->whereShopPoint($ePoint)
				->exists()
		) {

			Point::model()->update($ePoint, [
				'status' => Point::DELETED,
			]);

		} else {
			Point::model()->delete($ePoint);
		}


	}

}
