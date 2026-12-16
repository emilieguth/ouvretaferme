<?php
namespace pass;

class OfferLib extends OfferCrud {

	/**
	 * Le nombre avant les dates, que l'étape `dates.count` compare, le type avant le rythme, qu'il efface sur un
	 * nombre de livraisons, et la période et le délai après les dates, que `startsDelay.open` lit par `getStarts()`.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'type', 'deliveries', 'frequency', 'weekday', 'dates', 'startsStartAt', 'startsEndAt', 'startsDelay', 'price', 'paymentMode', 'shops'];
	}

	/**
	 * « Modifier l'abonnement », dans l'ordre de la création : les abonnés en cours gardent leur prix et leur contenu,
	 * figés à la souscription, et les livraisons comme le mode de règlement ne changent que sur une offre jamais
	 * souscrite (`Offer::acceptUpdateDeliveries()`, `Offer::acceptUpdatePaymentMode()`).
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return function(Offer $e): array {

			$properties = ['name'];

			if($e->acceptUpdateDeliveries()) {
				$properties = array_merge($properties, ['type', 'deliveries', 'frequency', 'weekday', 'dates']);
			}

			$properties = array_merge($properties, ['startsStartAt', 'startsEndAt', 'startsDelay', 'price']);

			if($e->acceptUpdatePaymentMode()) {
				$properties[] = 'paymentMode';
			}

			// Après le mode de règlement, que l'étape `shops.wallet` lit
			$properties[] = 'shops';

			return $properties;

		};

	}

	/**
	 * `subscribed` : un abonnement de l'offre existe, résilié ou terminé compris ; `passesActive` : le nombre
	 * d'abonnés en cours, que le panneau et la confirmation d'« Archiver » disent.
	 */
	public static function fillPasses(Offer $e): void {

		$e['subscribed'] = Pass::model()
			->whereOffer($e)
			->exists();

		$e['passesActive'] = Pass::model()
			->whereOffer($e)
			->whereStatus(Pass::ACTIVE)
			->count();

	}

	public static function getByStructure(\structure\Structure $eStructure): \Collection {

		return Offer::model()
			->select(Offer::getSelection() + [
				'cOfferProduct' => OfferProduct::model()
					->select(OfferProduct::getSelection())
					->delegateCollection('offer')
			])
			->whereStructure($eStructure)
			->whereStatus(Offer::ACTIVE)
			->sort(['createdAt' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les boutiques où une offre de la structure peut se vendre en ligne : ses boutiques pour particuliers, hors
	 * boutiques collectives, où le client ne paie qu'une structure. `passRefused` dit pourquoi une boutique ne le peut
	 * pas : sans la carte, ou une carte encaissée par SumUp, que l'abonnement ne sait pas payer.
	 */
	public static function getShops(\structure\Structure $eStructure): \Collection {

		$cShop = \shop\Shop::model()
			->select(['id', 'name', 'fqn', 'paymentCard'])
			->whereStructure($eStructure)
			->whereType(\shop\Shop::PRIVATE)
			->whereShared(FALSE)
			->whereStatus('!=', \shop\Shop::DELETED)
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

		$cardPartner = $cShop->empty() ? NULL : \payment\ConfigurationLib::getCardPartner($eStructure);

		foreach($cShop as $eShop) {

			if($eShop['paymentCard'] === FALSE or $cardPartner === NULL) {
				$eShop['passRefused'] = Offer::REFUSED_CARD;
			} else if($cardPartner !== \payment\Configuration::STRIPE) {
				$eShop['passRefused'] = Offer::REFUSED_PARTNER;
			} else {
				$eShop['passRefused'] = NULL;
			}

		}

		return $cShop;

	}

	/**
	 * Les offres qu'une boutique vend en ligne, avec leur contenu, celles que le client peut souscrire aujourd'hui. La
	 * boutique est celle de la page, jamais une valeur postée : la liste des boutiques est relue à l'écriture.
	 */
	public static function getByShop(\shop\Shop $eShop): \Collection {

		$eShop->expects(['id', 'structure']);

		// L'unité s'ajoute au produit que la sélection de la ligne porte déjà : `+` garderait le produit sans elle
		$selectionOfferProduct = OfferProduct::getSelection();
		$selectionOfferProduct['product']['unit'] = \product\Unit::getSelection();

		// La structure des offres est celle de la boutique (`whereStructure()`) : elles reçoivent la sienne
		$selectionOffer = Offer::getSelection();
		unset($selectionOffer['structure']);

		$cOffer = Offer::model()
			->select($selectionOffer + [
				'cOfferProduct' => OfferProduct::model()
					->select($selectionOfferProduct)
					->delegateCollection('offer', 'id')
			])
			->whereStructure($eShop['structure'])
			->whereStatus(Offer::ACTIVE)
			->wherePaymentMode(Offer::SUBSCRIPTION)
			->where(fn() => 'JSON_CONTAINS(shops, \''.(int)$eShop['id'].'\')')
			->sort(['createdAt' => SORT_ASC])
			->getCollection(index: 'id');

		foreach($cOffer as $eOffer) {
			$eOffer['structure'] = $eShop['structure'];
		}

		return $cOffer->find(fn(Offer $eOffer) => $eOffer->acceptSubscribe());

	}

	/**
	 * Les offres que la boutique vend en ligne, chacune avec ce que la souscription propose (`fillPublic()`), sans celles
	 * qui n'ont plus de livraison à proposer. Rien quand la boutique ne peut pas les faire payer : la liste de
	 * l'offre l'en écarte à l'écriture, et la boutique a pu perdre la carte depuis.
	 */
	public static function getPublicByShop(\shop\Shop $eShop): \Collection {

		$eShop->expects(['id', 'structure']);

		if(PassSetting::isActive($eShop['structure']) === FALSE) {
			return new \Collection();
		}

		// Les boutiques pour particuliers, non partagées : une autre n'en fait pas partie
		$cShop = self::getShops($eShop['structure']);

		if(
			$cShop->offsetExists($eShop['id']) === FALSE or
			$cShop[$eShop['id']]['passRefused'] !== NULL
		) {
			return new \Collection();
		}

		$cOffer = self::getByShop($eShop);

		foreach($cOffer as $eOffer) {
			self::fillPublic($eOffer);
		}

		return $cOffer->find(fn(Offer $eOffer) => $eOffer['publicDeliveries'] > 0);

	}

	/**
	 * Ce que la souscription en ligne propose de l'offre : ses premières livraisons possibles (`getStarts()`), chacune
	 * avec le nombre de livraisons qui en suivent, la dernière et le prix au prorata (`getProratedPrice()`), puis ce que
	 * donne la première (`publicStart`). Un carnet n'a pas de date : ses livraisons et son prix sont ceux de l'offre.
	 */
	public static function fillPublic(Offer $e): void {

		$e['publicStarts'] = [];
		$e['publicStart'] = NULL;

		if($e->isCount()) {

			$e['publicDeliveries'] = $e['deliveries'];
			$e['publicPrice'] = $e['price'];
			$e['publicDates'] = [];

			return;

		}

		foreach(self::getStarts($e) as $start) {

			$dates = self::getDates($e, $start);

			$e['publicStarts'][$start] = [
				'dates' => $dates,
				'price' => self::getProratedPrice($e, count($dates)),
			];

		}

		self::fillPublicStart($e, NULL);

	}

	/**
	 * La première livraison que la page de souscription coche, avec ses livraisons et son prix : `$start`, celle du
	 * panier que le client revient modifier (`PassLib::createBasket()` la garde dans `deliveredAt`), tant que l'offre la
	 * propose encore, et la première proposée sinon. Un carnet n'a pas de date : il garde ce que `fillPublic()` a posé.
	 */
	public static function fillPublicStart(Offer $e, ?string $start): void {

		$e->expects(['type', 'price', 'publicStarts']);

		if($e->isCount()) {
			return;
		}

		if(
			$start === NULL or
			array_key_exists($start, $e['publicStarts']) === FALSE
		) {
			$start = array_key_first($e['publicStarts']);
		}

		$e['publicStart'] = $start;
		$e['publicDates'] = ($start === NULL) ? [] : $e['publicStarts'][$start]['dates'];
		$e['publicDeliveries'] = count($e['publicDates']);
		$e['publicPrice'] = ($start === NULL) ? $e['price'] : $e['publicStarts'][$start]['price'];

	}

	/**
	 * Une boutique supprimée sort de la liste des offres qui la nomment (`\shop\ShopLib::delete()`). Les identifiants
	 * vivent dans du json qu'aucune clé étrangère ne protège : sans cette reprise, une boutique qui reprendrait un jour
	 * le même identifiant hériterait des offres. Seules les boutiques de la structure de l'offre y entrent
	 * (`getShops()`), d'où la borne.
	 */
	public static function dissociateShop(\shop\Shop $eShop): void {

		$eShop->expects(['id', 'structure']);

		// Une écriture de masse garde un tableau de valeurs : `update()` sur un élément porteur d'un id ajouterait
		// `AND id = <id>` et ne toucherait qu'une ligne.
		Offer::model()
			->whereStructure($eShop['structure'])
			->where('JSON_CONTAINS('.Offer::model()->field('shops').', \''.(int)$eShop['id'].'\')')
			->update([
				'shops' => new \Sql(Offer::model()->pdo()->api->jsonRemove('shops', $eShop['id']))
			]);

	}

	// Les offres archivées, que la console range sous les actives quand des abonnés y sont en cours, dans un pli sinon.
	public static function getArchivedByStructure(\structure\Structure $eStructure): \Collection {

		return Offer::model()
			->select(Offer::getSelection())
			->whereStructure($eStructure)
			->whereStatus(Offer::ARCHIVED)
			->sort(['createdAt' => SORT_ASC])
			->getCollection(index: 'id');

	}

	// L'offre avec son contenu, que la souscription fige.
	public static function getWithProducts(int $id): Offer {

		return Offer::model()
			->select(Offer::getSelection() + [
				'cOfferProduct' => OfferProduct::model()
					->select(OfferProduct::getSelection())
					->delegateCollection('offer', 'id')
			])
			->whereId($id)
			->get();

	}

	/**
	 * Les produits qu'une offre peut contenir : ceux que la structure vend aux particuliers à un prix, hors frais de
	 * livraison, cotisation et autre abonnement, dans l'ordre du catalogue.
	 */
	public static function getProducts(\structure\Structure $eStructure): \Collection {

		return self::filterProducts(\product\Product::model(), $eStructure)
			->select(\product\Product::getSelectionWithoutPlant())
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function countProducts(\structure\Structure $eStructure): int {

		return self::filterProducts(\product\Product::model(), $eStructure)->count();

	}

	// Les produits qui peuvent entrer dans une offre, par leur identifiant : la recherche du contenu s'y borne, jusque
	// dans sa lecture des variantes, que des conditions posées sur le modèle n'atteindraient pas
	public static function getProductIds(\structure\Structure $eStructure): array {

		return self::filterProducts(\product\Product::model(), $eStructure)
			->select('id')
			->getColumn('id');

	}

	// Un produit que la recherche du contenu ajoute, s'il peut entrer dans une offre
	public static function getProduct(\structure\Structure $eStructure, int $id): \product\Product {

		return self::filterProducts(\product\Product::model(), $eStructure)
			->select(\product\Product::getSelectionWithoutPlant())
			->whereId($id)
			->get();

	}

	// Le produit d'une offre, celui du contenu d'une offre et celui figé dans un abonnement
	public static function isProductUsed(\product\Product $eProduct): bool {

		return (
			Offer::model()
				->whereProduct($eProduct)
				->exists() or
			OfferProduct::model()
				->whereProduct($eProduct)
				->exists() or
			PassProduct::model()
				->whereProduct($eProduct)
				->exists()
		);

	}

	// Un bien que la structure vend aux particuliers à un prix : ni service, ni frais de livraison, ni abonnement.
	public static function filterProducts(\product\ProductModel $mProduct, \structure\Structure $eStructure): \product\ProductModel {

		return $mProduct
			->whereStructure($eStructure)
			->whereStatus(\product\Product::ACTIVE)
			->whereVariants(0)
			->whereProfile('NOT IN', [\product\Product::SERVICE, \product\Product::SHIPPING, \product\Product::PASS])
			->wherePrivate(TRUE)
			->wherePrivatePrice('!=', NULL);

	}

	/**
	 * Le contenu coché, chaque produit avec sa quantité par livraison : `$products` est la liste des produits cochés,
	 * `$numbers` la quantité de chacun, par identifiant. Un produit qui n'est pas de la structure ou ne se vend pas est
	 * refusé par l'étape `owned`, sauf s'il est déjà dans le contenu de l'offre.
	 */
	public static function buildProducts(Offer $e, array $products, array $numbers): \Collection {

		$e->expects(['structure']);

		$cOfferProduct = new \Collection();

		foreach(array_unique(array_map(intval(...), $products)) as $productId) {

			// L'offre vide à la création : l'étape `owned` ne relit le contenu que d'une offre en base
			$eOfferProduct = new OfferProduct([
				'structure' => $e['structure'],
				'offer' => $e->exists() ? $e : new Offer(),
			]);

			$eOfferProduct->buildIndex(['product', 'number'], [
				'product' => [$productId => $productId],
				'number' => [$productId => $numbers[$productId] ?? NULL],
			], $productId);

			// Le produit relu par l'étape `owned`, avec son prix et son taux
			if(($eOfferProduct['product'] ?? new \product\Product())->notEmpty()) {
				$eOfferProduct['product'] = \product\ProductLib::getById($productId, \product\Product::getSelection());
			}

			$cOfferProduct[$productId] = $eOfferProduct;

		}

		if($cOfferProduct->empty()) {
			Offer::fail('products.check');
		}

		return $cOfferProduct;

	}

	/**
	 * Le produit `PASS` de l'offre, `SPECIAL` comme la cotisation d'une AMAP : il ne se modifie pas depuis le
	 * catalogue et ne se vend que par la souscription. Son taux est celui du premier produit du contenu ; chaque ligne
	 * de la souscription porte le taux de ses produits (`PassLib::buildSale()`).
	 */
	public static function create(Offer $e): void {

		$e->expects(['structure', 'name', 'cOfferProduct']);

		$eProductFirst = $e['cOfferProduct']->first()['product'];

		Offer::model()->beginTransaction();

			$eProduct = new \product\Product([
				'name' => $e['name'],
				'structure' => $e['structure'],
				'profile' => \product\Product::PASS,
				'unit' => NULL,
				'private' => TRUE,
				'pro' => FALSE,
				'vat' => $eProductFirst['vat'],
				'organic' => \product\Product::NO,
				'qualities' => new \Set(),
				'status' => \product\Product::SPECIAL,
				'discountable' => FALSE,
				'duplicateOf' => new \product\Product()
			]);

			\product\ProductLib::create($eProduct);

			$e['product'] = $eProduct;

			parent::create($e);

			foreach($e['cOfferProduct'] as $eOfferProduct) {
				$eOfferProduct['offer'] = $e;
				OfferProductLib::create($eOfferProduct);
			}

		Offer::model()->commit();

	}

	/**
	 * Renommer l'offre renomme son produit d'abonnement, que la souscription et l'avoir lisent : une vente, une facture
	 * ou un avoir déjà émis gardent le nom copié sur leurs lignes. `cOfferProduct` dans `$properties` remplace le
	 * contenu, que les abonnés en cours ont figé dans le leur (`PassProduct`).
	 */
	public static function update(Offer $e, array $properties): void {

		$content = array_delete($properties, 'cOfferProduct');

		// Une offre jamais souscrite dont les livraisons changent ne garde que les dates fermées qui restent des dates
		// de livraison : la console nommerait les autres sous l'offre
		if(in_array('type', $properties, TRUE)) {

			$e->expects(['closedDates']);

			if($e->isCount()) {
				$closedDates = [];
			} else if($e->isList()) {
				$closedDates = array_values(array_intersect($e->getClosedDates(), $e['dates']));
			} else {
				$closedDates = array_values(array_filter($e->getClosedDates(), fn(string $date) => ((int)date('N', strtotime($date)) === $e['weekday'])));
			}

			$e['closedDates'] = ($closedDates === []) ? NULL : $closedDates;
			$properties[] = 'closedDates';

		}

		Offer::model()->beginTransaction();

			parent::update($e, $properties);

			if(in_array('name', $properties, TRUE)) {

				$e->expects(['product']);

				$eProduct = \product\ProductLib::getById($e['product']['id'], ['id', 'name', 'variantOf', 'variants']);
				$eProduct['name'] = $e['name'];

				\product\ProductLib::update($eProduct, ['name']);

			}

			if($content) {

				$e->expects(['cOfferProduct']);

				$cOfferProductOld = OfferProduct::model()
					->select(['id'])
					->whereOffer($e)
					->getCollection();

				foreach($cOfferProductOld as $eOfferProductOld) {
					OfferProductLib::delete($eOfferProductOld);
				}

				foreach($e['cOfferProduct'] as $eOfferProduct) {
					$eOfferProduct['offer'] = $e;
					OfferProductLib::create($eOfferProduct);
				}

			}

		Offer::model()->commit();

	}

	/**
	 * Les dates d'un rythme à partir de `$from`, `$number` au plus : le premier jour de la semaine de l'offre, puis
	 * le rythme de la boutique (`\shop\DateLib::isOnRhythm()`), dont les fréquences sont celles de l'offre.
	 */
	public static function getRhythmDates(Offer $e, string $from, int $number): array {

		$e->expects(['frequency', 'weekday']);

		$dayFirst = new \DateTimeImmutable($from);

		while((int)$dayFirst->format('N') !== $e['weekday']) {
			$dayFirst = $dayFirst->modify('+1 day');
		}

		$dates = [];

		for($day = $dayFirst; count($dates) < $number; $day = $day->modify('+7 days')) {

			if(\shop\DateLib::isOnRhythm($dayFirst, $day, $e['frequency'])) {
				$dates[] = $day->format('Y-m-d');
			}

		}

		return $dates;

	}

	/**
	 * Les dates d'un abonné qui commence à `$startAt` : le nombre de l'offre sur son rythme, les dates fermées sautées,
	 * ou les dates restantes de sa liste. Un nombre de livraisons n'en a aucune.
	 */
	public static function getDates(Offer $e, string $startAt): array {

		$e->expects(['type', 'frequency', 'deliveries', 'dates', 'closedDates']);

		$closedDates = $e->getClosedDates();

		if($e->isCount()) {
			return [];
		} else if($e->isList()) {

			$dates = array_values(array_filter($e['dates'], fn(string $date) => $date >= $startAt));
			$datesOpen = array_values(array_diff($dates, $closedDates));

			// Une date fermée d'une liste passe à la première date ouverte qui la suit, que la fermeture garde toujours
			// (`getClosable()`) : l'abonné reçoit autant de livraisons, deux le même jour s'il le faut.
			return array_map(
				fn(string $date) => in_array($date, $closedDates, TRUE) ?
					current(array_filter($datesOpen, fn(string $dateOpen) => $dateOpen > $date)) :
					$date,
				$dates
			);

		} else {
			return array_slice(self::filterOpen($e, self::getRhythmDates($e, $startAt, $e['deliveries'] + count($closedDates))), 0, $e['deliveries']);
		}

	}

	// Les dates qui ne sont pas fermées, dans leur ordre
	public static function filterOpen(Offer $e, array $dates): array {
		return array_values(array_diff($dates, $e->getClosedDates()));
	}

	// La première date où une livraison de la date fermée `$dateClosed` peut passer : le lendemain, jamais avant aujourd'hui, pour qu'une vente ne prenne pas une date passée
	public static function getTargetFrom(string $dateClosed): string {
		return max(\Clock::date(), date('Y-m-d', strtotime($dateClosed.' + 1 day')));
	}

	/**
	 * Sur une liste, la date où passent les livraisons de la date fermée `$dateClosed` : la première date de la liste
	 * à partir de `getTargetFrom()` qui n'est pas fermée, même si l'abonné y a déjà une livraison. NULL quand aucune
	 * ne suit, et la date ne peut alors pas être fermée (`getClosable()`).
	 */
	public static function getListTarget(Offer $e, string $dateClosed): ?string {

		$e->expects(['dates', 'closedDates']);

		$from = self::getTargetFrom($dateClosed);

		return self::filterOpen($e, array_filter($e['dates'], fn(string $date) => $date >= $from))[0] ?? NULL;

	}

	/**
	 * Les dates qu'on peut fermer, chacune avec le nombre d'abonnés qui ont une livraison à faire ce jour-là : celles
	 * d'une livraison à faire, passées comprises, puis le jour de l'offre chaque semaine pendant six mois, ou les dates
	 * à venir de sa liste. Un rythme de plusieurs semaines se compte depuis la première livraison de chaque abonné,
	 * d'où chaque semaine. Une date fermée ne l'est pas deux fois, et une date d'une liste reste ouverte quand aucune
	 * date ouverte et à venir de la liste ne la suit, où ses livraisons passeraient (`getListTarget()`).
	 *
	 * @return array<string, int>
	 */
	public static function getClosable(Offer $e): array {

		$e->expects(['type', 'frequency', 'weekday', 'dates', 'closedDates']);

		if($e->isCount()) {
			return [];
		}

		$cDelivery = Delivery::model()
			->select([
				'date',
				'passes' => new \Sql('COUNT(DISTINCT m1.pass)', 'int'),
			])
			->join(Pass::model(), 'm1.pass = m2.id')
			->where('m1.structure', $e['structure'])
			->where('m2.offer', $e)
			// Comme la fermeture, qui ne reporte pas la livraison d'un abonnement résilié (`Delivery::acceptMove()`)
			->where('m2.canceledAt IS NULL')
			->where('m1.status', Delivery::PLANNED)
			->where('m1.date IS NOT NULL')
			->group(new \Sql('m1.date'))
			->getCollection();

		$dates = [];

		foreach($cDelivery as $eDelivery) {
			$dates[$eDelivery['date']] = $eDelivery['passes'];
		}

		if($e->isList()) {
			$calendar = array_filter($e['dates'], fn(string $date) => $date >= \Clock::date());
		} else {
			// Le jour de l'offre chaque semaine, quel que soit son rythme
			$calendar = self::getRhythmDates(new Offer(['frequency' => Offer::W1, 'weekday' => $e['weekday']]), \Clock::date(), 26);
		}

		foreach($calendar as $date) {
			$dates[$date] ??= 0;
		}

		foreach($e->getClosedDates() as $date) {
			unset($dates[$date]);
		}

		if($e->isList()) {
			$dates = array_filter($dates, fn(string $date) => self::getListTarget($e, $date) !== NULL, ARRAY_FILTER_USE_KEY);
		}

		ksort($dates);

		return $dates;

	}

	/**
	 * Les premières livraisons qu'un abonné neuf peut choisir, quatre au plus, à partir d'aujourd'hui. Sur un rythme,
	 * le délai les repousse et la période les borne : la première au plus tôt aujourd'hui plus le délai et au plus tôt
	 * le début, aucune après la fin. Une date fermée n'est jamais proposée. Le renouvellement d'un abonnement passe
	 * `$after`, sa dernière livraison : le carnet neuf commence après elle.
	 */
	public static function getStarts(Offer $e, ?string $after = NULL): array {

		$e->expects(['type', 'frequency', 'dates', 'closedDates', 'startsStartAt', 'startsEndAt', 'startsDelay']);

		if($e->isCount()) {
			return [];
		} else if($e->isList()) {
			return array_slice(self::filterOpen($e, array_filter($e['dates'], fn(string $date) => (
				$date >= \Clock::date() and
				($after === NULL or $date > $after)
			))), 0, 4);
		} else {

			$from = date('Y-m-d', strtotime(\Clock::date().' + '.($e['startsDelay'] ?? 0).' days'));

			if($e['startsStartAt'] !== NULL and $e['startsStartAt'] > $from) {
				$from = $e['startsStartAt'];
			}

			if($after !== NULL and $after >= $from) {
				$from = date('Y-m-d', strtotime($after.' + 1 day'));
			}

			return array_slice(array_values(array_filter(
				self::filterOpen($e, self::getRhythmDates($e, $from, 4 + count($e->getClosedDates()))),
				fn(string $date) => ($e['startsEndAt'] === NULL or $date <= $e['startsEndAt'])
			)), 0, 4);

		}

	}

	/**
	 * Le prix d'un abonné qui reçoit `$deliveries` des livraisons de l'offre : celui de l'offre, au prorata sur une
	 * liste de dates qu'il prend en cours, à l'euro comme la maquette le propose.
	 */
	public static function getProratedPrice(Offer $e, int $deliveries): float {

		$e->expects(['type', 'frequency', 'deliveries', 'price']);

		if($e->isList() === FALSE or $deliveries === $e['deliveries']) {
			return $e['price'];
		}

		return (float)round($e['price'] * $deliveries / $e['deliveries']);

	}

	// La valeur du contenu d'une livraison, aux prix particuliers d'aujourd'hui.
	public static function getContentValue(\Collection $cOfferProduct): float {

		$value = 0.0;

		foreach($cOfferProduct as $eOfferProduct) {
			$value += $eOfferProduct['product']['privatePrice'] * $eOfferProduct['number'];
		}

		return round($value, 2);

	}

}
?>
