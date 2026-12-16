<?php
namespace shop;

class ShopLib extends ShopCrud {

	use \Notifiable;

	const START_PLACES_MAX = 10;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['fqn', 'name', 'type', 'email', 'description', 'shared'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {
		return function($eShop) {

			$properties = ['fqn', 'name', 'type', 'email', 'description', 'openingDelivery', 'openingFrequencySeveral', 'orderMin', 'shipping', 'shippingUntil', 'limitCustomers', 'limitGroups', 'hasPoint', 'comment', 'commentCaption'];

			if(
				$eShop->isCardProposed() === FALSE and
				$eShop['paymentWallet'] === FALSE
			) {
				$properties[] = 'approximate';
			}
			if($eShop->acceptAnonymous()) {
				$properties[] = 'anonymous';
			}

			$properties[] = 'outOfStock';
			$properties[] = 'datesNotOpen';
			$properties[] = 'accurateStock';
			$properties[] = 'preserveCategory';
			$properties[] = 'productInput';

			if(
				$eShop->acceptCustomTabs() and
				$eShop->acceptFeature(\structure\Structure::FEATURE_DESIGN)
			) {
				$properties[] = 'customTabs';
			}

			if($eShop['shared']) {
				$properties[] = 'sharedGroup';
				$properties[] = 'sharedExport';
				array_delete($properties, 'shipping');
				array_delete($properties, 'shippingUntil');
			}

			return $properties;

		};
	}

	public static function getPropertiesCustomize(): array {

		return ['customDesign', 'customBackground', 'customColor', 'customFont', 'customTitleFont', 'customDisplay'];

	}

	// Une page lit la même porte trois fois (barre, menu, apparence) : indexée par la structure qui porte la boutique, puis par boutique et par fonction.
	// Une souscription ne s'achète jamais dans la requête qui affiche la boutique, seul un départ de participante la vide (ShareLib::clearCache()).
	private static array $featureCache = [];

	// Indexée par la structure porteuse : ses participantes, puis par date et par offre, ce qu'elle en hérite. Même cycle que featureCache.
	private static array $sharedCache = [];

	public static function clearFeatureCache(Shop $eShop): void {
		unset(self::$featureCache[$eShop['structure']['id']][$eShop['id']]);
		unset(self::$sharedCache[$eShop['structure']['id']]);
	}

	/**
	 * Une structure de type boutique tient aussi, toutes fonctions, le forfait d'une participante de ses boutiques
	 * collectives (décidé le 2026-11-17), à la règle de la boutique (`acceptFeature()`) : souscription payée ou offerte,
	 * en cours ou prise d'avance. Une boutique fermée fait hériter, une boutique supprimée non. Une porteuse d'un autre
	 * type n'hérite pas : la production et la comptabilité d'une ferme ne s'ouvrent pas par le forfait d'une autre.
	 */
	public static function hasSharedSoftware(\structure\Structure $eStructure, string $software, string $date): bool {

		if(\structure\StructureSetting::hasSubscriptionPackage() === FALSE) {
			return FALSE;
		}

		$cStructure = self::getSharedParticipants($eStructure);

		if($cStructure->empty()) {
			return FALSE;
		}

		$structureId = $eStructure['id'];

		self::$sharedCache[$structureId]['software'][$date][$software] ??= self::notify('hasSharedSoftware', $cStructure, $software, $date)[0];

		return self::$sharedCache[$structureId]['software'][$date][$software];

	}

	// Les participantes actives des boutiques collectives d'une structure de type boutique, dont elle hérite le forfait (hasSharedSoftware()), avec leur nom pour la page d'abonnement qui les cite. Aucune pour une structure d'un autre type, sans requête.
	public static function getSharedParticipants(\structure\Structure $eStructure): \Collection {

		$eStructure->expects(['id', 'type']);

		if($eStructure->isShop() === FALSE) {
			return new \Collection();
		}

		return self::$sharedCache[$eStructure['id']]['cStructure'] ??= self::getParticipantsHolding(Share::model()
			->select(['structure' => ['name', 'status']])
			->whereShop('IN', new ShopModel()
				->select('id')
				->whereStructure($eStructure)
				->whereShared(TRUE)
				->whereStatus('!=', Shop::DELETED)
				->getSql())
			->getCollection()
			->getColumnCollection('structure'));

	}

	// Une participante fermée ne fait plus hériter, même quand sa participation et sa souscription courent encore (décidé le 2026-11-17).
	private static function getParticipantsHolding(\Collection $cStructure): \Collection {
		return $cStructure->find(fn(\structure\Structure $eStructure) => $eStructure->active());
	}

	/**
	 * Une boutique collective hérite du forfait le plus élevé de ses membres (décidé le 2026-11-13). La porteuse
	 * garde sa règle, gratuités comprises ; une participante, comme la porteuse, ne la fait monter que par une
	 * souscription payée ou offerte, en cours ou prise d'avance (hasCollectiveSoftware()).
	 */
	public static function acceptFeature(Shop $eShop, string $feature): bool {

		$eShop->expects(['id', 'structure', 'shared']);

		$structureId = $eShop['structure']['id'];

		if(array_key_exists($feature, self::$featureCache[$structureId][$eShop['id']] ?? []) === FALSE) {

			$eStructure = \structure\StructureLib::getById($eShop['structure']);

			$accept = (
				$eStructure->acceptFeature($feature) or
				self::hasCollectiveSoftware($eShop, $eStructure, $feature)
			);

			self::$featureCache[$structureId][$eShop['id']][$feature] = $accept;

		}

		return self::$featureCache[$structureId][$eShop['id']][$feature];

	}

	/**
	 * L'offre que la boutique tient d'elle-même ouvre-t-elle la fonctionnalité, sans la gratuité de toutes les
	 * structures (\structure\StructureLib::holdsFeatureOffer()) ? Celle de la porteuse, ou, boutique collective, une
	 * ligne d'une participante comme pour acceptFeature() : là où une participante ouvre la fonctionnalité, l'écran ne
	 * la marque pas d'une offre à prendre.
	 */
	public static function holdsFeatureOffer(Shop $eShop, string $feature): bool {

		$eShop->expects(['id', 'structure', 'shared']);

		$eStructure = \structure\StructureLib::getById($eShop['structure']);

		return (
			\structure\StructureLib::holdsFeatureOffer($eStructure, $feature) or
			self::hasCollectiveSoftware($eShop, $eStructure, $feature)
		);

	}

	// Une boutique collective : une souscription payée ou offerte de la porteuse ou d'une participante active, en cours ou prise d'avance, qui ouvre la fonctionnalité. La porteuse n'a pas toujours sa ligne de participation : elle s'ajoute aux structures lues.
	private static function hasCollectiveSoftware(Shop $eShop, \structure\Structure $eStructure, string $feature): bool {

		if($eShop->isShared() === FALSE or \structure\StructureSetting::hasSubscriptionPackage() === FALSE) {
			return FALSE;
		}

		$cStructure = self::getParticipantsHolding(ShareLib::getByShop($eShop)->getColumnCollection('structure'));
		$cStructure[$eStructure['id']] = $eStructure;

		$date = \Clock::date();

		return self::notify('hasCollectiveSoftware', $cStructure, $feature, $date)[0];

	}

	// La porteuse ne l'ouvre pas non plus quand la boutique ne l'ouvre pas : son refus porte le message de la fonction.
	public static function validateFeature(Shop $eShop, string $feature): void {

		if(self::acceptFeature($eShop, $feature)) {
			return;
		}

		\structure\StructureLib::validateFeature(\structure\StructureLib::getById($eShop['structure']), $feature);

	}

	public static function getByStructure(\structure\Structure $eStructure, ?string $type = NULL): \Collection {

		return Shop::model()
			->select(Shop::getSelection())
			->whereStructure($eStructure)
			->whereStatus('!=', Shop::DELETED)
			->whereType($type, if: $type !== NULL)
			->sort(['name' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * La boutique d'une AMAP. Elle naît avec la structure (`\amap\ConfigurationLib::createForStructure()`)
	 * et l'AMAP n'en ouvre jamais de seconde (`Shop::acceptCreateShared()`), donc la collection tient en
	 * un élément ; la première par id reste la réponse si une reprise en a laissé deux.
	 */
	public static function getByAmap(\structure\Structure $eStructure): Shop {

		return Shop::model()
			->select(Shop::getSelection())
			->whereStructure($eStructure)
			->whereStatus('!=', Shop::DELETED)
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * L'adresse d'une boutique créée sans formulaire. `ShopLib::create()` traduit un doublon en
	 * `Shop::fail('fqn.duplicate')`, qui n'a nulle part où s'afficher quand personne n'a saisi
	 * d'adresse : l'unicité se fabrique donc avant l'insertion, jamais en rattrapant après.
	 */
	public static function prepareFqn(string $fqn): string {

		$suffix = 1;
		$candidate = $fqn;

		while(Shop::model()->whereFqn($candidate)->exists()) {
			$suffix++;
			$candidate = $fqn.'-'.$suffix;
		}

		return $candidate;

	}

	public static function getList(\structure\Structure $eStructure, bool $withDeleted = FALSE, bool $withDate = FALSE): \Collection {

		$cShare = Share::model()
			->select(Share::getSelection())
			->whereStructure($eStructure)
			->getCollection(index: 'shop');

		$cShop = Shop::model()
			->select(Shop::getSelection() + [
				// La barre des ventes de la boutique mène « Livré » au formulaire des informations légales quand elles manquent (SaleUi::getBatch())
				'structure' => ['type', 'name', 'isLegal', 'siret', 'legalName', 'legalCity', 'legalCountry'],
				'share' => fn(Shop $eShop) => $cShare[$eShop['id']] ?? new Share()
			])
			->or(
				fn() => $this->whereStructure($eStructure),
				fn() => $this->whereId('IN', $cShare->getColumnCollection('shop')),
			)
			->whereStatus('!=', Shop::DELETED, if: $withDeleted === FALSE)
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

		if($withDate) {

			$cDate = DateLib::getMostRelevantByShops($cShop->find(fn(Shop $eShop) => $eShop->isStructureBound($eStructure) === FALSE), one: TRUE, withSales: TRUE);
			$cDate->mergeCollection(DateLib::getMostRelevantByShops($cShop->find(fn(Shop $eShop) => $eShop->isStructureBound($eStructure)), one: TRUE, withSales: TRUE, eStructureBound: $eStructure), reindex: FALSE);

		} else {
			$cDate = new \Collection();
		}

		$ccShop = new \Collection([
			'selling' => new \Collection(),
			'admin' => new \Collection(),
		])->setDepth(2);

		foreach($cShop as $eShop) {

			if($withDate) {
				$eShop['date'] = $cDate[$eShop['id']];
			}

			if($eShop['structure']->is($eStructure) and $eShop['shared']) {
				$ccShop['admin'][$eShop['id']] = $eShop;
			}

			if($eShop['share']->notEmpty() or $eShop['shared'] === FALSE) {
				$ccShop['selling'][$eShop['id']] = $eShop;
			}

		}

		return $ccShop;

	}

	/**
	 * Les identifiants des boutiques qu'une structure voit : les siennes et celles qu'elle a rejointes.
	 * Même union que getList(), réduite aux identifiants, pour cadrer les requêtes qui en dépendent.
	 */
	public static function getVisibleIdsByStructure(\structure\Structure $eStructure): array {

		$cShare = new ShareModel()
			->select('shop')
			->whereStructure($eStructure)
			->getColumn('shop');

		// Instances neuves plutôt que les singletons : la méthode est appelée pour cadrer d'autres
		// requêtes, et Shop::model() écraserait celle qui est en train de se construire
		return new ShopModel()
			->select('id')
			->or(
				fn() => $this->whereStructure($eStructure),
				fn() => $this->whereId('IN', $cShare),
			)
			->whereStatus('!=', Shop::DELETED)
			->getColumn('id');

	}

	public static function getByCustomers(\Collection $cCustomer, string $last = '1 YEAR'): \Collection {

		$cShop = \selling\Sale::model()
			->select([
				'shop' => Shop::getSelection() + [
					'structure' => ['name', 'logo', 'url', 'type']
				]
			])
			->whereCustomer('IN', $cCustomer)
			->whereShop('!=', NULL)
			->where('createdAt > NOW() - INTERVAL '.$last)
			->group('shop')
			->getColumn('shop')
			->find(fn(Shop $eShop) => $eShop['status'] === Shop::OPEN);

		$cDate = DateLib::getMostRelevantByShops($cShop, one: TRUE);

		foreach($cShop as $eShop) {
			$eShop['date'] = $cDate[$eShop['id']];
		}

		return $cShop
			->find(fn(Shop $eShop) => $eShop['date']->notEmpty())
			->sort('name');

	}

	public static function applySharedCatalogs(Shop $eShop, Date $eDate): void {

		$eDate['catalogs'] = [];
		$eShop['ccRange']->map(function(Range $eShopRange) use ($eDate) {
			if($eShopRange['status'] === Range::AUTO) {
				$eDate['catalogs'][] = $eShopRange['catalog']['id'];
			}
		}, depth: 2);

	}

	public static function create(Shop $e): void {

		$e->expects(['structure', 'shared']);

		Shop::model()->beginTransaction();

		try {

			switch($e['type']) {

				case Shop::PRIVATE :
					$e['customDisplay'] = Shop::GRID;
					$e['productInput'] = Shop::PLUS_MINUS;
					break;

				case Shop::PRO :
					$e['customDisplay'] = Shop::LINE;
					$e['productInput'] = Shop::TEXT;
					break;

			}

			Redirect::model()
				->whereFqn($e['fqn'])
				->delete();

			Shop::model()->insert($e);

			if($e['shared']) {
				self::updateShared($e);
			}

			if($e['structure']->conf(\structure\Feature::class)['hasShops'] === FALSE) {

				self::updateHasShop($e['structure'], TRUE);

			}

			Shop::model()->commit();

		} catch(\DuplicateException $e) {

			Shop::model()->rollBack();

			Shop::fail('fqn.duplicate');

		}


	}

	/**
	 * Chaque marche se mesure sur ce qui a été fait une fois, pas sur l'état du jour : une boutique
	 * sans livraison à venir ne revoit pas l'accueil à chaque saison. Seule une date close ne reçoit
	 * plus les produits de l'accueil (`DateLib::getForWelcome()`).
	 */
	public static function getWelcome(Shop $eShop): ?string {

		if(Date::model()->whereShop($eShop)->exists() === FALSE) {
			return Shop::WELCOME_DATE;
		}

		$hasProducts = (
			new DateModel()
				->whereShop($eShop)
				->where('JSON_LENGTH(catalogs) > 0')
				->exists() or
			\catalog\Offer::model()
				->whereDate('IN', new DateModel()->select('id')->whereShop($eShop)->getSql())
				->exists() or
			Range::model()
				->whereShop($eShop)
				->exists() or
			Department::model()
				->whereShop($eShop)
				->where('JSON_LENGTH(catalogs) > 0')
				->exists()
		);

		if($hasProducts) {
			return NULL;
		}

		// Une boutique dont chaque date est close n'a plus de livraison où ajouter les produits
		return DateLib::getForWelcome($eShop)->notEmpty() ? Shop::WELCOME_PRODUCTS : NULL;

	}

	public static function getForStart(\structure\Structure $eStructure): Shop {

		$eShop = new Shop([
			'structure' => $eStructure,
			'hasPoint' => Shop::model()->getDefaultValue('hasPoint'),
		]);

		$eShop['shared'] = ($eShop->acceptCreateNotShared() === FALSE);

		$ccPoint = PointLib::getByStructure($eStructure);

		// Les modes que la mise en route peut créer, indexés par leur mode, ou par leur type pour un point
		// de retrait qui n'en a pas : l'index nomme la tuile, ses champs et ses refus.
		$cPointCreate = new \Collection();

		foreach([
			Point::PLACE => [Point::PLACE, NULL],
			Point::TOUR => [Point::HOME, Point::TOUR],
			Point::SHIPPING => [Point::HOME, Point::SHIPPING],
		] as $index => [$type, $mode]) {

			$ePoint = new Point([
				'structure' => $eStructure,
				'type' => $type,
				'mode' => $mode,
				'slotStart' => NULL,
				'slotEnd' => NULL
			]);

			if($ePoint->acceptCreate()) {
				$cPointCreate[$index] = $ePoint;
			}

		}

		$eShop['eDate'] = new Date([
			'shop' => $eShop,
			'structure' => $eStructure,
			'continuous' => FALSE,
			'ccPoint' => $ccPoint,
			'cPointCreate' => $cPointCreate,
			'points' => [],
		]);

		return $eShop;

	}

	/**
	 * Les modes de la première date : ceux que la structure a déjà et qu'elle coche, plus ceux que ses
	 * tuiles créent. Ne rien choisir est refusé par `prepareStartPoints()`, sauf à passer l'étape.
	 */
	public static function prepareStartDatePoints(Date $eDate, array $points, array $types, array $input): \Collection {

		if($points !== []) {

			$eDate->build(['points'], ['points' => $points], new \PropertyList('create', origin: 'start'));

			if($types === []) {
				return new \Collection();
			}

		}

		return self::prepareStartPoints($eDate, $types, $input);

	}

	/**
	 * Les modes de livraison que crée la mise en route, un par série de champs des tuiles cochées,
	 * construits chacun sur sa série. Les informations aux clients restent au panneau des modes.
	 * « Plus tard » ou une tuile hors des modes proposés n'en créent aucun, et ne rien cocher est
	 * refusé : la date n'aurait aucun mode, et la boutique ne serait pas pour autant ouverte sans elle.
	 *
	 * L'index d'une série est `<type>-<rang>` (`StartUi::getPointFields()`) ; seul son type est
	 * vérifié, le rang ne servant qu'à nommer ses champs et ses refus.
	 */
	public static function prepareStartPoints(Date $eDate, array $types, array $input): \Collection {

		$eDate->expects(['cPointCreate']);

		$cPoint = new \Collection();

		if($types === []) {
			Date::fail('pointCreate.empty');
			return $cPoint;
		}

		$places = 0;

		foreach(array_keys($input['name'] ?? []) as $index) {

			if(preg_match('/^([a-z]+)-[0-9]+$/', $index, $match) === 0) {
				continue;
			}

			$type = $match[1];

			if(
				in_array($type, $types, TRUE) === FALSE or
				$eDate['cPointCreate']->offsetExists($type) === FALSE
			) {
				continue;
			}

			if($type === Point::PLACE) {

				$places++;

				if($places > self::START_PLACES_MAX) {
					Date::fail('pointCreate.max');
					break;
				}

			}

			$ePoint = new Point($eDate['cPointCreate'][$type]->getArrayCopy());
			$ePoint->buildIndex(array_diff(PointLib::getPropertiesCreate()($ePoint), ['description']), $input, $index, new \PropertyList('create'));

			$cPoint[$index] = $ePoint;

		}

		return $cPoint;

	}

	/**
	 * La boutique, les modes de livraison que la mise en route crée et la première date partent
	 * ensemble ou pas du tout. Les modes créés sont ceux de la date, et une boutique sans choix du mode
	 * de livraison n'en donne aucun à sa date.
	 */
	public static function start(Shop $eShop, Date $eDate, \Collection $cPoint = new \Collection()): void {

		Shop::model()->beginTransaction();

			self::create($eShop);

			// Une adresse déjà prise annule toute la transaction dans `create()` (`rollBack()` remet la
			// pile à zéro) et laisse l'id à NULL : un mode ou une date écrits ensuite partiraient seuls.
			if($eShop->exists() === FALSE) {
				Shop::model()->commit();
				return;
			}

			foreach($cPoint as $index => $ePoint) {

				// Un nom déjà pris, par un mode supprimé ou par une autre série du parcours : le refus se
				// pose sur la série, pas sur le nom de la boutique.
				PointLib::create($ePoint, wrapper: 'name['.$index.']');

				if($ePoint->exists() === FALSE) {
					Shop::model()->rollBack();
					return;
				}

			}

			if($eDate->notEmpty()) {

				if($eShop['hasPoint'] === FALSE) {
					$eDate['points'] = [];
				} else {
					$eDate['points'] = array_merge($eDate['points'], $cPoint->getIds());
				}

				DateLib::create($eDate);

			}

		Shop::model()->commit();

	}

	public static function updateShared(Shop $e): void {

		$e['shared'] = TRUE;
		$e['sharedGroup'] = Shop::PRODUCT;
		$e['hasPayment'] = FALSE;
		$e['paymentOffline'] = FALSE;
		$e['paymentCard'] = FALSE;
		$e['customTabs'] = TRUE;

		self::update($e, ['shared', 'sharedGroup', 'hasPayment', 'paymentOffline', 'paymentCard', 'customTabs']);

	}

	public static function updateNotShared(Shop $e): void {

		$e['shared'] = FALSE;
		$e['sharedGroup'] = Shop::PRODUCT;
		$e['hasPayment'] = FALSE;
		$e['paymentOffline'] = FALSE;
		$e['paymentCard'] = FALSE;
		$e['customTabs'] = TRUE;

		self::update($e, ['shared', 'sharedGroup', 'hasPayment', 'paymentOffline', 'paymentCard', 'customTabs']);

	}

	/**
	 * Les deux bascules coupent le paiement de la boutique : une commande dont le client est en train
	 * de payer par carte reviendrait de Stripe sur une boutique qui ne propose plus ce paiement.
	 */
	public static function countWaitingCardPayment(Shop $e): int {

		return \selling\Sale::model()
			->whereShop($e)
			->wherePreparationStatus(\selling\Sale::BASKET)
			->where(new \payment\PaymentModel()
				->whereSale(new \Sql('m1.id'))
				->whereStatus(\payment\Payment::NOT_PAID)
				->where('s1.onlineCheckoutId IS NOT NULL')
				->existsSql())
			->count();

	}

	/**
	 * Ce que la bascule va changer, compté sur les livraisons encore à venir : leur nombre, les
	 * catalogues déjà associés et les produits choisis un par un, qui seront effacés.
	 *
	 * Le panneau l'affiche, l'action le rejoue : les deux partent de la même liste de dates.
	 */
	public static function getShareSummary(Shop $e): array {

		$cDate = DateLib::getUpcomingActiveByShop($e);

		$catalogs = [];

		foreach($cDate as $eDate) {

			if($eDate->hasCatalog()) {
				$catalogs = array_merge($catalogs, $eDate['catalogs']);
			}

		}

		return [
			'cDate' => $cDate,
			'dates' => $cDate->count(),
			'cCatalog' => \catalog\CatalogLib::getByIds(array_values(array_unique($catalogs))),
			'hasCatalogToShare' => self::hasCatalogToShare($e),
			// Une livraison sur catalogue porte aussi les siens, que le lot « hors catalogue » marque
			// comme tels : ils s'effacent au même titre que ceux d'une livraison sans catalogue.
			'outCatalogOffers' => \catalog\Offer::model()->whereDate('IN', $cDate)->count(),
			'waitingCard' => self::countWaitingCardPayment($e)
		];

	}

	/**
	 * Rend collective une boutique personnelle, livraisons en cours comprises.
	 *
	 * La propriétaire y devient un producteur comme un autre : sans sa participation ni ses
	 * catalogues rattachés, ses propres produits quitteraient la boutique à l'instant de la bascule,
	 * une boutique collective ne lisant que les catalogues des participations.
	 *
	 * `sharedCustomer` est posé sur les commandes déjà passées, que la liste d'une livraison groupe
	 * par cette colonne : sans elle, elles tomberaient toutes sous un même client anonyme. Leur
	 * `shopShared` reste faux, et c'est lui qui dit qu'elles sont d'avant la bascule.
	 *
	 * Les produits choisis un par un sont effacés : une boutique collective ne vend que les
	 * catalogues des participations, et rien ne porterait plus ceux-là. Le panneau l'annonce, et
	 * `Shop::acceptShareCatalog()`, deuxième garde de `doShare`, refuse la bascule à une boutique
	 * dont aucune livraison à venir ne tient de catalogue, qui n'y perdrait que des produits.
	 */
	public static function share(Shop $e): void {

		$summary = self::getShareSummary($e);
		$cDate = $summary['cDate'];

		Shop::model()->beginTransaction();

			self::updateShared($e);
			self::joinShared($e, $e['structure']);

			$cCatalog = $summary['cCatalog'];

			if($summary['outCatalogOffers'] > 0) {

				// Lues pour être supprimées, sur les dates d'une boutique qui devient collective : l'espèce des produits ne sert à rien ici
				\catalog\OfferLib::deleteCollection(
					\catalog\Offer::model()
						->select(\catalog\Offer::getSelectionWithoutPlant())
						->whereDate('IN', $cDate)
						->getCollection()
				);

			}

			DateLib::updateCatalogsFromDirect($cDate);

			foreach($cCatalog as $eCatalog) {

				RangeLib::create(new Range([
					'shop' => $e,
					'structure' => $e['structure'],
					'catalog' => $eCatalog,
					'status' => Range::AUTO,
					'department' => new Department(),
					'cDate' => $cDate
				]));

			}

			\selling\SaleLib::updateSharedCustomerByDates($cDate);

		Shop::model()->commit();

	}

	/**
	 * Ce que le retour en boutique personnelle va changer, compté sur les livraisons encore à venir :
	 * les producteurs qui quittent la boutique, les livraisons qui n'auront plus aucun produit, et les
	 * commandes de ces producteurs, qui restent dans les livraisons sans entrer dans les totaux.
	 *
	 * Le panneau l'affiche, l'action le rejoue : les deux partent de la même liste de dates et du
	 * même partage entre les catalogues de la propriétaire et ceux des invités.
	 */
	public static function getUnshareSummary(Shop $e): array {

		$cDate = DateLib::getUpcomingActiveByShop($e);

		$cShare = ShareLib::getByShop($e)->find(fn(Share $eShare) => $eShare['structure']->is($e['structure']) === FALSE);

		$catalogsOwned = \catalog\Catalog::model()
			->whereStructure($e['structure'])
			->getColumn('id');

		$emptied = 0;

		foreach($cDate as $eDate) {

			if($eDate->isDirect()) {
				continue;
			}

			if(array_intersect($eDate['catalogs'], $catalogsOwned) === []) {
				$emptied++;
			}

		}

		return [
			'cDate' => $cDate,
			'cShare' => $cShare,
			'catalogsOwned' => $catalogsOwned,
			'producers' => $cShare->count(),
			'emptied' => $emptied,
			'waitingCard' => self::countWaitingCardPayment($e),
			'pending' => $cShare->empty() ? 0 : \selling\Sale::model()
				->whereShopDate('IN', $cDate)
				->whereProfile(\selling\Sale::SALE)
				->whereStructure('IN', $cShare->getColumnCollection('structure'))
				->wherePreparationStatus('IN', [\selling\Sale::DRAFT, \selling\Sale::BASKET, \selling\Sale::CONFIRMED, \selling\Sale::PREPARED])
				->count()
		];

	}

	/**
	 * Rend personnelle une boutique collective, livraisons en cours comprises.
	 *
	 * Une boutique personnelle lit les catalogues posés sur ses livraisons, une collective ceux des
	 * participations : le retour retire donc toutes les participations, et avec elles les catalogues
	 * des producteurs invités. La propriétaire est la seule dont les catalogues restent servis, et sa
	 * participation part sans sa cascade, sinon la boutique se viderait de ses propres produits.
	 *
	 * Les livraisons passées gardent leurs catalogues : elles sont le compte-rendu de ce qui a été
	 * vendu, et une livraison vidée après coup ne dirait plus ce que ses commandes portaient. Seules
	 * les livraisons à venir sont réécrites, la ligne En continu comprise, qui en fait partie.
	 *
	 * Les commandes déjà passées ne sont pas touchées : elles gardent le régime sous lequel elles
	 * l'ont été (`\selling\Sale::isSharedRegime()`), leurs clients ne les modifient plus, et celles
	 * des producteurs invités restent lisibles dans les livraisons.
	 */
	public static function unshare(Shop $e): void {

		$summary = self::getUnshareSummary($e);

		Shop::model()->beginTransaction();

			self::updateNotShared($e);

			$cRange = Range::model()
				->select(RangeElement::getSelection())
				->whereShop($e)
				->getCollection();

			foreach($cRange as $eRange) {
				RangeLib::dissociate($eRange, FALSE);
			}

			DateLib::updateCatalogsOwned($summary['cDate'], $summary['catalogsOwned']);

			foreach(ShareLib::getByShop($e) as $eShare) {

				ShareLib::deleteKeepingCatalogs($eShare);

				self::updateHasShop($eShare['structure']);

			}

			ShareLib::clearCache($e);

		Shop::model()->commit();

	}

	/**
	 * Une boutique collective ne vend que les catalogues des participations : une livraison dont les
	 * produits sont choisis un par un n'aurait plus rien pour les porter, et la bascule les efface.
	 * Elle n'est donc offerte qu'à une boutique dont au moins une livraison à venir tient déjà un
	 * catalogue, l'écran renvoyant les autres vers `shop/range:create`.
	 *
	 * Une boutique sans aucune livraison à venir n'a rien à convertir et bascule sans condition :
	 * c'est le cas de 1 276 des 1 789 boutiques personnelles vivantes du parc au 21/09/2026.
	 */
	public static function hasCatalogToShare(Shop $e): bool {

		$cDate = DateLib::getUpcomingActiveByShop($e);

		return (
			$cDate->empty() or
			$cDate->contains(fn(Date $eDate) => $eDate->hasCatalog())
		);

	}

	public static function joinShared(Shop $e, \structure\Structure $eStructure): void {

		$eShare = new Share([
			'shop' => $e,
			'structure' => $eStructure
		]);

		try {

			ShareLib::create($eShare);

			// Refusée au plafond (`ShareLib::create()`), la participation n'existe pas et rien ne la suit
			if($eShare->exists() === FALSE) {
				return;
			}

			ShareLib::clearCache($e);

			self::updateHasShop($eStructure, TRUE);

			NotificationLib::shareJoined($e, $eShare);

		} catch(\DuplicateException) {
		}

	}

	public static function leaveShared(Shop $e, \structure\Structure $eStructure): void {

		$cShare = ShareLib::getByShop($e);

		if($cShare->offsetExists($eStructure['id']) === FALSE) {
			return;
		}

		$eShare = $cShare[$eStructure['id']];

		// Avant le retrait, pas après : `ShareLib::delete()` finit par renuméroter les positions en
		// relisant `getByShop()`, qui mémoïse sa collection le temps de la requête. Un cache tiède y
		// fait encore compter la participation qu'on retire, et les survivantes gardent un trou.
		ShareLib::clearCache($e);

		ShareLib::delete($eShare);

		self::updateHasShop($eStructure);

	}

	/**
	 * Les boutiques qui servent ce catalogue.
	 *
	 * Le rattachement réel passe par les dates : une `shop\Date` déclare dans `catalogs` ce qu'elle
	 * vend, et c'est ce lien qui décide si une boutique peut montrer une offre. Un `Range` l'ajoute
	 * pour une boutique partagée, qui n'a pas encore forcément de date.
	 *
	 * ⚠️ Ce n'est PAS l'inverse de `CatalogLib::getForShop()`, qui rend les catalogues *proposables*
	 * à une boutique au moment d'y créer une date, donc tous ceux de la structure. S'en servir ici
	 * rendait les six boutiques de la ferme 7 pour n'importe lequel de ses catalogues, y compris
	 * pour un catalogue qu'une seule sert (défaut relevé en recette le 2026-09-06).
	 */
	public static function getByCatalog(\catalog\Catalog $eCatalog): \Collection {

		$eCatalog->expects(['id', 'structure']);

		$shops = array_unique(array_merge(
			Date::model()
				->whereStructure($eCatalog['structure'])
				->where(new \Sql('JSON_CONTAINS(catalogs, "'.$eCatalog['id'].'")'))
				->getColumn('shop')
				->getIds(),
			Range::model()
				->whereCatalog($eCatalog)
				->getColumn('shop')
				->getIds()
		));

		if($shops === []) {
			return new \Collection();
		}

		return Shop::model()
			->select(Shop::getSelection())
			->whereId('IN', $shops)
			->whereStatus('!=', Shop::DELETED)
			->sort(['name' => SORT_ASC])
			->getCollection();

	}

	public static function getForRestrictions(array $shops): \Collection {
		return self::getByIds($shops, sort: ['name' => SORT_ASC]);
	}

	/**
	 * Les boutiques que les restrictions d'une collection d'offres désignent, indexées par id.
	 *
	 * Jumelle de `CustomerLib::getRestrictedByCollection()`, pour la liste d'un catalogue, qui
	 * nomme les boutiques autorisées et interdites de chacune de ses lignes.
	 */
	public static function getRestrictedByCollection(\Collection $cOffer): \Collection {

		$shops = array_merge(...$cOffer->getColumn('limitShops'), ...$cOffer->getColumn('excludeShops'));

		return Shop::model()
			->select(Shop::getSelection())
			->whereId('IN', $shops)
			->sort(['name' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Ne garder que les identifiants de boutique qui peuvent réellement servir ce catalogue.
	 *
	 * Même office que `CustomerLib::buildCollection()` : ce qui est posté est filtré avant d'être
	 * écrit, jamais cru sur parole.
	 */
	public static function buildCollectionByCatalog(\Element $e, mixed &$shops): bool {

		$e->expects(['catalog']);

		if($e['catalog']->empty()) {
			$shops = [];
			return TRUE;
		}

		$shops = self::getByCatalog($e['catalog'])
			->find(fn(Shop $eShop) => in_array($eShop['id'], (array)($shops ?? [])))
			->getIds();

		return TRUE;

	}

	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		foreach(['limitCustomers'] as $property) {

			$cShop = Shop::model()
				->select(['id', $property])
				->whereStructure($eCustomerFrom['structure'])
				->where(new \Sql('JSON_CONTAINS('.$property.', "'.$eCustomerFrom['id'].'")'))
				->getCollection();

			foreach($cShop as $eShop) {

				$customers = array_values(array_unique(array_map(
					fn($customer) => ($customer === $eCustomerFrom['id']) ? $eCustomerTo['id'] : $customer,
					$eShop[$property]
				)));

				Shop::model()->update($eShop, [$property => $customers]);

			}

		}

	}

	/**
	 * Marque l'envoi de l'e-mail d'ouverture des ventes traité, et rend FALSE si une autre exécution du
	 * cron l'a marqué entre-temps : la condition et l'écriture sont atomiques, une lecture préalable
	 * laisserait passer deux envois.
	 */
	public static function updateEmailOpenAt(Shop $e, string $sendAt): bool {

		$affected = Shop::model()
			->where('emailOpenAt IS NULL OR emailOpenAt < '.Shop::model()->format($sendAt))
			->update($e, [
				'emailOpenAt' => $sendAt
			]);

		if($affected === 0) {
			return FALSE;
		}

		$e['emailOpenAt'] = $sendAt;

		return TRUE;

	}

	public static function update(Shop $e, array $properties): void {

		Shop::model()->beginTransaction();

		// L'activation relit les producteurs sous le verrou de leur entrée (`ShareLib::create()`) : sans lui, un producteur
		// non relié entré entre la vérification de `build()` et cette écriture laisserait la carte à oui
		if(
			in_array('paymentCard', $properties) and
			$e['paymentCard'] and
			$e->isShared()
		) {

			Shop::model()
				->select('id')
				->whereId($e)
				->getForUpdate();

			ShareLib::clearCache($e);

			if(ShareLib::isCardLinked($e) === FALSE) {

				Shop::model()->commit();

				Shop::fail('paymentCard.sharedLinked');

				return;

			}

		}

		if(in_array('fqn', $properties)) {

			$e->expects(['oldFqn']);

			if($e['fqn'] !== $e['oldFqn']) {

				Redirect::model()
					->whereFqn($e['fqn'])
					->delete();

				// Ajoute l'ancienne adresse à la liste des redirections
				$eRedirect = new Redirect([
					'shop' => $e,
					'fqn' => $e['oldFqn']
				]);

				Redirect::model()
					->option('add-replace')
					->insert($eRedirect);

			}

		}

		OpenLib::prepareUpdate($e, $properties);

		if(in_array('hasPayment', $properties)) {

			if($e['hasPayment']) {

				$e['paymentMethod'] = new \payment\Method();
				$properties[] = 'paymentMethod';

			}

		}

		try {

			parent::update($e, $properties);

			Shop::model()->commit();

			// Le partage change les participations mémoïsées et le forfait que la boutique hérite (`acceptFeature()`)
			if(in_array('shared', $properties)) {
				ShareLib::clearCache($e);
			}

		} catch(\DuplicateException $e) {

			Shop::model()->rollBack();

			Shop::fail('fqn.duplicate');

		}

	}

	public static function getAroundByStructure(\structure\Structure $eStructure, string $type, string $period = '8 DAY'): \Collection {

		$cShop = self::getList($eStructure)['selling'];

		Shop::model()
			->select([
				'id', 'name',
				'cDate' => Date::model()
					->select(Date::getSelection())
					->where('deliveryDate IS NULL OR deliveryDate > NOW() - INTERVAL '.$period)
					->whereType($type)
					->sort(['deliveryDate' => SORT_ASC, 'id' => SORT_ASC])
					->delegateCollection('shop')
			])
			->whereType($type)
			->sort('name')
			->get($cShop);

		return $cShop;

	}

	/**
	 * Les boutiques d'une structure qui s'arrête : à sa fermeture, ou à la fin d'une AMAP fermée
	 * (`amap\CloseLib::finish()`), que la nuit reprend tant que sa connexion à Stripe reste. Une
	 * boutique déjà supprimée n'est pas reprise.
	 */
	public static function deleteByStructure(\structure\Structure $eStructure): void {

		$cShop = Shop::model()
			->select(Shop::getSelection())
			->whereStructure($eStructure)
			->whereStatus('!=', Shop::DELETED)
			->getCollection();

		// La fermeture de la structure a déjà dénoué ses commandes avant sa transaction (`SharedPaymentLib::expireByStructure()`)
		foreach($cShop as $eShop) {
			self::delete($eShop, expire: FALSE);
		}

	}

	/**
	 * `$expire` à FALSE quand l'appelant a déjà tranché les tentatives de carte avant sa propre transaction.
	 */
	public static function delete(Shop $e, bool $expire = TRUE): void {

		$e->expects(['structure']);

		// Les tentatives de carte des créneaux encore ouverts se tranchent avant la transaction, qui ferme ces créneaux
		if($expire) {

			$cDateOpen = Date::model()
				->select('id')
				->whereShop($e)
				->whereStatus('!=', Date::CLOSED)
				->getCollection();

			foreach($cDateOpen as $eDate) {
				DateLib::expireOpen($eDate);
			}

		}

		Shop::model()->beginTransaction();

			Redirect::model()
				->whereShop($e)
				->delete();

			Range::model()
				->whereShop($e)
				->delete();

			Share::model()
				->whereShop($e)
				->delete();

			Department::model()
				->whereShop($e)
				->delete();

			// Une invitation en attente se lit sur l'accueil de l'invité, avec le nom de sa boutique :
			// elle ne peut pas survivre à la boutique qu'elle propose de rejoindre.
			foreach(ShopInviteLib::getProducersByShop($e) as $eInvite) {

				$eInvite['status'] = \structure\Invite::INVALID;

				\structure\InviteLib::update($eInvite, ['status']);

			}

			if(Date::model()
				->whereShop($e)
				->exists()) {

				// La ligne reste pour l'historique de ses créneaux, mais fqn est unique : l'adresse
				// redevient libre pour une prochaine boutique.
				$e['status'] = Shop::DELETED;
				$e['fqn'] = 'deleted-'.$e['id'];

				Shop::model()
					->select(['status', 'fqn'])
					->update($e);

				$cDate = Date::model()
					->select(Date::getSelection() + [
						'shop' => ['shared']
					])
					->whereShop($e)
					->whereStatus('!=', Date::CLOSED)
					->getCollection();

				foreach($cDate as $eDate) {
					DateLib::close($eDate, expire: FALSE);
				}

			} else {
				Shop::model()->delete($e);
			}

			// Ces identifiants vivent dans du json qu'aucune clé étrangère ne protège : sans cette
			// reprise, une autorisation continuerait de désigner une boutique disparue, donc
			// d'exclure toutes les autres sans que rien ne le dise.
			\catalog\OfferLib::dissociateShop($e);

			// Les packages qui tiennent quelque chose d'une boutique le reprennent dans la même transaction, identifiants gardés en json comme lignes qui la désignent
			self::notify('deleted', $e);

			self::updateHasShop($e['structure']);

		Shop::model()->commit();

		ShareLib::clearCache($e);

	}

	public static function createUser(\user\User $eUser, \selling\Sale $eSale): void {

		$fw = new \FailWatch();

		if(POST('password') !== '') {

			$input = [
				'type' => $eUser['type']
			] + $_POST;

			\user\SignUpLib::match(\user\UserAuth::BASIC, $eUser, $input, ['phone']);
			\user\SignUpLib::matchBasicPassword('create', $eUser, $_POST);

			$fw->validate();

			\user\SignUpLib::create($eUser, FALSE);

			$fw->validate();

			\user\ConnectionLib::logInUser($eUser, TRUE);

		} else {

			$eUser->build(['email', 'phone', 'firstName', 'lastName'], $_POST);

			if(
				$eSale['shopPoint']->notEmpty() and
				$eSale['shopPoint']['type'] === \shop\Point::HOME
			) {
				$eUser->build(['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry'], $_POST);
			}

			$fw->validate();

		}

	}

	/**
	 * Un autre hôte qui sert les boutiques en refuse une qu'il ne sert pas, ou la renvoie à son adresse courante.
	 * Une boutique vide désigne une route que cet hôte ne sert pas. Appelée en tête de chaque page publique de la
	 * boutique, que l'hôte atteint toutes.
	 */
	public static function validateHost(Shop $eShop): void {

		if(\structure\StructureSetting::hasCommercialisationApp()) {
			self::notify('validateHost', $eShop);
		}

	}

	/**
	 * Ce qu'un autre hôte qui sert les boutiques doit savoir pour rendre leurs adresses (`ShopUi::url()`), chargé par
	 * la page qui affiche ou redirige vers ces boutiques sans passer par `validateHost()`.
	 */
	public static function loadUrls(\Collection $cShop): void {

		if(\structure\StructureSetting::hasCommercialisationApp()) {
			self::notify('loadUrls', $cShop);
		}

	}

	public static function getUser(): \user\User {

		$eUserOnline = \user\ConnectionLib::getOnline();

		if($eUserOnline->notEmpty()) {
			return $eUserOnline;
		} else {

			return new \user\User([
				'type' => \user\User::PRIVATE,
				'visibility' => \user\User::PUBLIC,
				'firstName' => NULL,
				'lastName' => NULL,
				'email' => NULL,
				'phone' => NULL,
				'deliveryCountry' => new \user\Country(),
				'deliveryStreet1' => NULL,
				'deliveryStreet2' => NULL,
				'deliveryPostcode' => NULL,
				'deliveryCity' => NULL,
			]);

		}

	}

	public static function getOrAutocreateCustomer(\user\User $eUser, \structure\Structure $eStructure): \selling\Customer {

		if($eUser->exists()) {
			return \selling\CustomerLib::getOrAttachByStructure($eUser, $eStructure);
		} else {
			return \selling\CustomerLib::getOrAutocreateAnonymousByStructure($eUser, $eStructure);
		}

	}

	protected static function updateHasShop(\structure\Structure $eStructure, ?bool $newValue = NULL): void {

		\structure\FeatureLib::updateFeature($eStructure, 'hasShops', $newValue ?? (
			Shop::model()
				->whereStructure($eStructure)
				->whereStatus('!=', Shop::DELETED)
				->exists() or
			Share::model()
				->whereStructure($eStructure)
				->exists()
			));

	}

	/**
	 * Ce que d'autres packages vendent sur la page de la boutique hors de ses dates, chacun sous sa clé, que
	 * `ShopUi::getPublicOffers()` leur rend pour l'affichage.
	 */
	public static function getPublicOffers(Shop $eShop): array {

		$offers = [];

		foreach(self::notify('getPublicOffers', $eShop) as $output) {
			$offers += $output;
		}

		return $offers;

	}

	/**
	 * Le paiement par carte se règle dès qu'un prestataire est relié. Une connexion Stripe perdue compte : le réglage
	 * reste en place et reprend à la reconnexion.
	 */
	public static function hasCardPartner(\structure\Structure $eStructure): bool {

		return (
			\payment\PartnerLib::isLinked($eStructure, \payment\Link::STRIPE) or
			\payment\PartnerLib::isPayable($eStructure, \payment\Link::SUMUP)
		);

	}

	/**
	 * Une écriture de masse, d'où le tableau de valeurs : toutes les boutiques personnelles de la structure. La carte
	 * d'une boutique collective n'est pas encaissée par le prestataire de la structure qui la tient.
	 */
	public static function disableCard(\structure\Structure $eStructure): void {

		Shop::model()
			->whereStructure($eStructure)
			->whereShared(FALSE)
			->update([
				'paymentCard' => FALSE
			]);

	}

	/**
	 * Une écriture de masse, d'où le tableau de valeurs : les boutiques collectives où la structure participe, quand elle
	 * cesse de pouvoir recevoir la carte (`stripe\Stripe::isConnectedAccount()`). L'organisatrice la réactive elle-même
	 * une fois le compte relié de nouveau (décidé le 2026-11-17).
	 */
	public static function disableSharedCard(\structure\Structure $eStructure): void {

		Shop::model()
			->whereShared(TRUE)
			->wherePaymentCard(TRUE)
			->whereId('IN', Share::model()
				->select('shop')
				->whereStructure($eStructure)
				->getSql())
			->update([
				'paymentCard' => FALSE
			]);

	}

	// La carte d'une seule boutique collective, quand l'entrée ou le départ d'un producteur fait tomber la règle
	public static function disableCardOf(Shop $eShop): void {

		$eShop['paymentCard'] = FALSE;

		self::update($eShop, ['paymentCard']);

	}

	/**
	 * Les modes de règlement proposés pour cette commande, et le minimum de la carte quand elle en est retirée pour son
	 * montant (`SaleLib::isCardBelowMinimum()`), NULL sinon. `:doCreatePayment` lit `getPayments()` : la carte postée
	 * sous ce montant y est refusée par un message, et non comme un mode que la boutique n'a pas.
	 */
	public static function getPaymentsForSale(Shop $eShop, Point $ePoint, \selling\Sale $eSale): array {

		[$payments, $cardPartner] = self::getPaymentsWithCardPartner($eShop, $ePoint, $eSale['customer']);

		$amountMin = SaleLib::getCardAmountMin($cardPartner);

		if(
			in_array(\payment\MethodLib::ONLINE_CARD, $payments, TRUE) === FALSE or
			SaleLib::isCardBelowMinimum($eSale, $amountMin) === FALSE
		) {
			return [$payments, NULL];
		}

		$payments = array_values(array_filter($payments, fn(?string $payment) => $payment !== \payment\MethodLib::ONLINE_CARD));

		return [$payments, $amountMin];

	}

	public static function getPayments(Shop $eShop, Point $ePoint, \selling\Customer $eCustomer): array {
		return self::getPaymentsWithCardPartner($eShop, $ePoint, $eCustomer)[0];
	}

	/**
	 * Les modes de règlement, et le prestataire de la carte lu quand la boutique propose la carte, NULL sinon : chaque
	 * lecture du prestataire interroge les connexions, et la page de paiement en tire aussi le minimum de la carte.
	 */
	private static function getPaymentsWithCardPartner(Shop $eShop, Point $ePoint, \selling\Customer $eCustomer): array {

		$payments = [];
		$isOffline = FALSE;

		if($ePoint->empty()) {

			if(
				$eCustomer->acceptWallet() and
				$eShop['paymentWallet']
			) {
				$payments[] = \payment\MethodLib::WALLET;
			}
			if($eShop['paymentCard']) {
				$payments[] = \payment\MethodLib::ONLINE_CARD;
			}
			if($eShop['paymentTransfer']) {
				$payments[] = \payment\MethodLib::TRANSFER;
			}
			if($eShop['paymentOffline']) {
				$isOffline = TRUE;
			}

		} else {

			if(
				$eCustomer->acceptWallet() and (
					$ePoint['paymentWallet'] or
					($ePoint['paymentWallet'] === NULL and $eShop['paymentWallet'])
				)
			) {
				$payments[] = \payment\MethodLib::WALLET;
			}
			if(
				$ePoint['paymentCard'] or
				($ePoint['paymentCard'] === NULL and $eShop['paymentCard'])
			) {
				$payments[] = \payment\MethodLib::ONLINE_CARD;
			}
			if(
				$ePoint['paymentTransfer'] or
				($ePoint['paymentTransfer'] === NULL and $eShop['paymentTransfer'])
			) {
				$payments[] = \payment\MethodLib::TRANSFER;
			}
			if(
				$ePoint['paymentOffline'] or
				($ePoint['paymentOffline'] === NULL and $eShop['paymentOffline'])
			) {
				$isOffline = TRUE;
			}

		}

		$cardPartner = NULL;

		foreach($payments as $key => $payment) {

			if($payment !== \payment\MethodLib::ONLINE_CARD) {
				continue;
			}

			// Le paiement d'une commande de boutique collective encaisserait toute la commande sur le prestataire de
			// l'organisatrice : sa carte, partagée entre les producteurs, passe par un autre chemin
			if($eShop->isShared() === FALSE) {
				$cardPartner = \payment\ConfigurationLib::getCardPartner($eShop['structure']);
			}

			if($cardPartner === NULL) {
				unset($payments[$key]);
			}

		}

		if($payments) {

			$payments = \payment\Method::model()
				->whereStructure($eShop['structure'])
				->whereFqn('IN', $payments)
				->or(
					fn() => $this->where(fn() => 'JSON_LENGTH(limitCustomers) = 0 AND JSON_LENGTH(limitGroups) = 0'),
					fn() => $this->where(fn() => 'JSON_CONTAINS(limitCustomers, \''.$eCustomer['id'].'\')'),
					fn() => $this->where(fn() => 'JSON_OVERLAPS(limitGroups, "['.implode(', ', $eCustomer['groups']).']")')
				)
				->where(fn() => 'JSON_LENGTH(excludeCustomers) = 0 OR JSON_CONTAINS(excludeCustomers, \''.$eCustomer['id'].'\') = 0')
				->where(fn() => 'JSON_LENGTH(excludeGroups) = 0 OR JSON_OVERLAPS(excludeGroups, "['.implode(', ', $eCustomer['groups']).']") = 0')
				->sort(['name' => SORT_ASC])
				->getColumn('fqn');

		}

		if($isOffline) {
			$payments[] = NULL;
		}

		return [$payments, $cardPartner];

	}

}
