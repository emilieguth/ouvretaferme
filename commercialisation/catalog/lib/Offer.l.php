<?php
namespace catalog;

class OfferLib extends OfferCrud {

	/**
	 * Ce que la tête de famille tient pour toute sa famille dans un catalogue.
	 *
	 * Un seul rattachement et non un par champ : une sous-ligne porte
	 * `variantOf` ou ne le porte pas. Ces valeurs lui sont recopiées à chaque écriture de la tête,
	 * comme ProductLib::synchronizeDependencies() recopie déjà le prix d'un produit sur ses offres —
	 * la sous-ligne porte donc physiquement ce qu'elle affiche, aucun chemin de lecture ne change, et
	 * celle qui se détache garde ce qu'elle avait.
	 *
	 * Trois colonnes en sont volontairement absentes. `available`, le stock personnalisé du
	 * catalogue, se compte par format et non par famille. `packaging`, parce qu'un colisage de
	 * 500 g n'est pas celui d'un 250 g. `status`, parce qu'il faut pouvoir éteindre une
	 * variante seule après l'avoir ajoutée — l'interrupteur de la tête est un geste explicite qui
	 * cascade (catalog/page/offer.p.php), pas une valeur qui redescend à chaque enregistrement.
	 */
	const FAMILY_PROPERTIES = [
		'price', 'priceInitial', 'priceSource', 'priceSteps',
		'promotion', 'promotionCustom',
		'limitCustomers', 'limitGroups', 'excludeCustomers', 'excludeGroups',
		'limitShops', 'excludeShops'
	];

	/**
	 * Les limitations de commande, qui vivent sur la ligne qui se vend et jamais sur la tête.
	 *
	 * Un minimum, un maximum et une période bornent une quantité commandée : la tête n'en prend
	 * aucune, elle ne se vend pas. Deux variantes d'une même famille n'ont d'ailleurs pas le même
	 * seuil, un colis de 500 g et un de 250 g ne se commandant pas par les mêmes multiples
	 *. Le ciblage clients et le choix des boutiques restent à la
	 * famille, eux : ils disent à qui et où elle se montre, pas combien on en prend.
	 */
	const ORDER_LIMIT_PROPERTIES = ['limitMin', 'limitMax', 'limitStartAt', 'limitEndAt'];

	/**
	 * Les quatre colonnes du prix, que la tête ne tient que si le régime du contenant rend le prix
	 * commun à la famille.
	 */
	const PRICE_PROPERTIES = ['price', 'priceInitial', 'priceSource', 'priceSteps'];

	/**
	 * Ce que cette tête tient réellement pour sa famille.
	 *
	 * En « prix propre à chaque variante », la tête ne porte aucun prix : le
	 * régime du contenant gouverne le catalogue, et dans celui-là le prix n'est pas commun. La tête
	 * garde tout le reste : promotion, limites, ciblage, boutiques.
	 */
	public static function getFamilyProperties(Offer $eOfferFamily): array {

		if($eOfferFamily->holdsFamilyPrice()) {
			return self::FAMILY_PROPERTIES;
		}

		return array_values(array_diff(self::FAMILY_PROPERTIES, self::PRICE_PROPERTIES));

	}

	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		return function(Offer $eOffer) use($origin) {

			// l'api ne permet que la création d'offres simples rattachées à un catalogue
			if($origin === 'api') {
				return ['catalog', 'product', 'price', 'priceInitial', 'packaging', 'promotion', 'promotionCustom', 'limitMin', 'limitMax', 'limitStartAt', 'limitEndAt'];
			}

			throw new \UnsupportedException();

		};

	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		// Fermeture locale et non méthode : ModuleApi rebinde celle qu'on rend sur son propre objet
		// (Closure::call(), framework/core/Api.php:581), et `self::` y désignerait la classe d'API
		// appelante — « Call to undefined method Offer_0_1betaApi::… ».
		//
		// Ce que le prix d'une ligne fait construire, quand cette ligne le détient. Une ligne au prix
		// de son produit n'a rien à construire : la valeur vient du produit, et Offer::price.source
		// refuse déjà de la lire hors du régime OFFER.
		$getPriceProperties = function(Offer $eOffer) use($origin): array {

			if($eOffer['priceSource'] !== Offer::OFFER) {
				return [];
			}

			// priceDiscount est un champ virtuel de confort pour l'UI interne (cf Offer::build()) ;
			// l'API publique expose directement price/priceInitial.
			$properties = ['price', ($origin === 'api') ? 'priceInitial' : 'priceDiscount'];

			// La base de saisie précède les prix qu'elle convertit
			if($origin !== 'api') {
				array_unshift($properties, 'priceInput');
			}

			// Les paliers suivent le prix : une offre revenue au prix du produit reprend aussi ses
			// paliers, et n'a donc pas de table à elle à construire. Hors API pour la même raison que
			// `limitGroups` : une propriété ajoutée à la liste refuserait tous les appelants
			// existants, qui ne la portent pas dans leur corps.
			if($origin !== 'api') {
				$properties[] = 'priceSteps';
			}

			return $properties;

		};

		return function(Offer $eOffer) use($origin, $getPriceProperties) {

			// Une sous-ligne rattachée ne construit rien de ce que sa famille détient : la tête le
			// lui recopie à chaque écriture, et le lui laisser modifier rendrait le « = » de l'écran
			// faux jusque-là. Restriction de la liste, jamais élargissement : l'API ne peut pas s'y
			// casser, elle n'exige que ce qui y figure.
			if($eOffer['variantOf']->notEmpty()) {

				$properties = ($eOffer['type'] === Offer::PRO) ? ['packaging'] : [];

				// Sauf le prix, quand sa famille n'en tient aucun : le rattachement ne le porte pas, la
				// sous-ligne le détient et l'édite.
				if($eOffer->hasOwnPrice()) {
					$properties = array_merge($properties, $getPriceProperties($eOffer));
				}

				$properties[] = 'limitMin';
				$properties[] = 'limitMax';

				if($eOffer['catalog']->notEmpty()) {
					$properties[] = 'limitStartAt';
					$properties[] = 'limitEndAt';
				}

				return $properties;

			}

			$properties = ['promotion', 'promotionCustom'];

			// Hors API, comme `priceSteps` : une propriété ajoutée à la liste refuserait tous les
			// appelants existants, qui ne la portent pas dans leur corps.
			if($origin !== 'api' and $eOffer->acceptUpdateVariants()) {
				$properties[] = 'variantsList';
			}

			// Une tête ne borne aucune quantité : ce qui se commande, c'est la variante.
			if($eOffer->isFamily() === FALSE) {
				$properties[] = 'limitMin';
				$properties[] = 'limitMax';
			}

			// limitGroups/limitCustomers/excludeGroups/excludeCustomers (ciblage clients/groupes)
			// dépendent de selling\Customer/CustomerGroup, non exposés par l'API publique — hors
			// périmètre pour l'instant. 'status' n'est modifiable que via l'API (en interne, c'est
			// une action dédiée doUpdateStatus, cf offer.p.php).
			if($origin === 'api') {
				$properties[] = 'status';
			} else {
				$properties[] = 'limitGroups';
				$properties[] = 'excludeGroups';
				$properties[] = 'limitCustomers';
				$properties[] = 'excludeCustomers';
				$properties[] = 'limitShops';
				$properties[] = 'excludeShops';
			}

			// Le colisage vit sur la ligne qui se vend : un colis de 500 g n'est pas celui d'un 250 g,
			// et une tête de famille n'en a aucun à porter — enregistré sur elle, il n'était affiché
			// ni propagé nulle part.
			if($eOffer['type'] === Offer::PRO and $eOffer->isFamily() === FALSE) {
				$properties[] = 'packaging';
			}

			// Une tête qui ne tient pas le prix de sa famille n'en a aucun à régler : le champ serait
			// offert pour être jeté, et le prix du contenant est celui d'avant l'activation des
			// variantes, qu'aucune de ses variantes ne pratique. C'est la même question que celle du
			// panneau, et elle n'a qu'un endroit où on y répond.
			if($eOffer->hasOwnPrice()) {
				$properties = array_merge($properties, $getPriceProperties($eOffer));
			}

			if($eOffer['catalog']->notEmpty() and $eOffer->isFamily() === FALSE) {
				$properties[] = 'limitStartAt';
				$properties[] = 'limitEndAt';
			}

			return $properties;

		};

	}

	public static function getDirectInCatalogs(\shop\Date $eDate, array $catalogs): \Collection {

		if($catalogs === []) {
			return new \Collection();
		}

		// La citation part de new OfferModel() : Offer::model() est le singleton de la requête qui la cite
		$mOfferCatalog = new OfferModel()
			->whereCatalog('IN', $catalogs)
			->where('s1.product', new \Sql('m1.product'));

		// Lues pour être supprimées : l'espèce des produits, qui vit dans la base de chaque producteur d'une boutique
		// collective, ne sert à rien ici
		return Offer::model()
			->select(Offer::getSelectionWithoutPlant())
			->whereDate($eDate)
			->whereCatalog(NULL)
			->where($mOfferCatalog->existsSql())
			->getCollection();

	}

	public static function getForCopy(\shop\Shop $eShop, \shop\Date $eDate): \Collection {

		$eShop->expects(['type']);

		if($eDate->isDirect() === FALSE) {
			return new \Collection();
		}

		// La boutique a changé de grille tarifaire par rapport à la date copiée
		if($eShop['type'] !== $eDate['type']) {

			$cProduct = Offer::model()
				->whereDate($eDate)
				->getColumn('product');

			$cOfferShop = new \Collection();

			foreach($cProduct as $eProduct) {

				$cOfferShop[] = new Offer([
					'product' => $eProduct,
					'price' => NULL
				]);

			}

			return $cOfferShop;

		} else {
			return self::getByDate($eDate);
		}

	}

	/**
	 * Le compteur de l'onglet de chaque catalogue. Même définition que countByCatalog() : ce qui se
	 * vend, sans les têtes de famille.
	 */
	public static function countCatalogsByStructure(\structure\Structure $eStructure): array {

		return Offer::model()
			->select([
				'catalog',
				'count' => new \Sql('COUNT(*)', 'int')
			])
			->join(\product\Product::model(), 'm1.product = m2.id', 'LEFT')
			->where('m1.structure', $eStructure)
			->where('m1.catalog', '!=', NULL)
			->where('m2.variants IS NULL OR m2.variants = 0')
			->group('m1.catalog')
			->getCollection()
			->makeArray(function($eOffer, ?int &$key) {
				$key = $eOffer['catalog']['id'];
				return $eOffer['count'];
			});

	}

	/**
	 * Ce que « N produits » annonce : les lignes que le producteur peut vendre depuis ce catalogue.
	 *
	 * Sans les têtes de famille : elles portent un contenant, qui ne se vend pas.
	 * La jointure et non un `whereProduct('NOT IN', …)` : la liste des contenants grossit sans borne,
	 * et aucune colonne de `productOffer` ne distingue une tête.
	 */
	public static function countByCatalog(Catalog $eCatalog): int {

		return Offer::model()
			->join(\product\Product::model(), 'm1.product = m2.id', 'LEFT')
			->where('m1.catalog', $eCatalog)
			->where('m2.variants IS NULL OR m2.variants = 0')
			->count();

	}

	public static function excludeExisting(\shop\Date|Catalog $e, \Collection $cProduct): void {

		if($e instanceof \shop\Date) {
			$cProductExisting = self::getColumnByDate($e, 'product');
		} else {
			$cProductExisting = self::getColumnByCatalog($e, 'product');
		}

		if($cProductExisting === []) {
			return;
		}

		foreach($cProductExisting as $eProductExisting) {
			if($eProductExisting->exists()) {
				$cProduct->offsetUnset($eProductExisting['id']);
			}
		}

	}

	public static function aggregateBySales(\shop\Date $eDate, \Collection $cOfferExclude = new \Collection()): \Collection {

		$eDate->expects(['type', 'cxSale']);

		$cProductExclude = new \Collection();

		foreach($cOfferExclude as $eOfferExclude) {
			$cProductExclude[] = $eOfferExclude['product'];
		}

		$cItem = \selling\Item::model()
			->select([
				'product' => \product\ProductElement::getSelection() + [
					'unit' => \product\Unit::getSelection(),
					'stockExpired' => new \Sql('stockUpdatedAt IS NOT NULL AND stockUpdatedAt < NOW() - INTERVAL 7 DAY', 'bool')
				],
				'structure',
				'packaging',
				'price' => new \Sql('SUM(price) / SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
				'sold' => new \Sql('SUM(number)', 'float'),
			])
			->where('sale', 'IN', $eDate['cxSale'])
			->where('product', 'NOT IN', $cProductExclude, if: $cProductExclude->notEmpty())
			->where('number > 0')
			->whereIngredientOf(NULL)
			->whereStatus('NOT IN', [\selling\Sale::EXPIRED, \selling\Sale::CANCELED])
			->group(['structure', 'product', 'packaging'])
			->getCollection();

		// Les ventes d'une boutique collective portent les produits de plusieurs producteurs
		\product\ProductLib::fillPlants($cItem->getColumnCollection('product'), \product\Product::PLANT_SELECTION);

		$cOffer = new \Collection();

		foreach($cItem as $eItem) {

			$cOffer[] = new Offer([
				'structure' => $eItem['structure'],
				'product' => $eItem['product'],
				'type' => $eDate['type'],
				'packaging' => $eItem['packaging'],
				'price' => round($eItem['price'], 2),
				'priceInitial' => NULL,
				'sold' => round($eItem['sold'], 2),
				'catalog' => new Catalog(),
				'date' => new \shop\Date(),
				'promotion' => Offer::NONE,
				'limitMax' => NULL,
				'limitMin' => NULL,
				'limitCustomers' => [],
				'limitGroups' => [],
				'limitShops' => [],
				'limitStartAt' => NULL,
				'limitEndAt' => NULL,
				'excludeCustomers' => NULL,
				'excludeGroups' => NULL,
				'excludeShops' => [],
				'available' => NULL,
				'preparation' => ['delay' => NULL, 'closed' => FALSE, 'eDateNext' => new \shop\Date()],
				'status' => Offer::INACTIVE,
			]);

		}

		return $cOffer;

	}

	public static function getColumnByDate(\shop\Date $eDate, string $column, ?\Closure $apply = NULL): array|\Collection {

		if($apply) {
			$apply(Offer::model());
		}

		$data = Offer::model()
			->select($column)
			->whereDate($eDate)
			->getColumn($column);

		if($eDate->isCatalog()) {

			if($apply) {
				$apply(Offer::model());
			}

			$newData = Offer::model()
				->select(OfferElement::getSelection())
				->whereCatalog('IN', $eDate['catalogs'])
				->getColumn($column);

			if($newData instanceof \Collection) {
				$data->mergeCollection($newData);
			} else {
				$data = array_merge($data, $newData);
			}

		}

		return $data;

	}

	/**
	 * Deux catalogues d'une même vente peuvent proposer le même produit : il ne s'affiche et ne se
	 * vend qu'une fois, le panier et la vente comptant par produit. Une offre active l'emporte sur une
	 * inactive, que la gestion lit aussi ; puis l'offre posée sur la vente, puis celle du premier
	 * catalogue de la vente.
	 */
	private static function keepOneOfferByProduct(\shop\Date $eDate, \Collection $cOffer): \Collection {

		// Le catalogue d'une offre est toujours dans la liste de la vente : la requête les borne par elle (`getColumnByDate()`)
		$rank = fn(Offer $eOffer): array => [
			($eOffer['status'] === Offer::ACTIVE) ? 0 : 1,
			$eOffer['catalog']->empty() ? -1 : array_search($eOffer['catalog']['id'], $eDate['catalogs'], TRUE)
		];

		$cOfferKept = new \Collection();

		foreach($cOffer as $eOffer) {

			if($eOffer['product']->empty()) {
				continue;
			}

			$productId = $eOffer['product']['id'];

			if(
				$cOfferKept->offsetExists($productId) === FALSE or
				$rank($eOffer) < $rank($cOfferKept[$productId])
			) {
				$cOfferKept[$productId] = $eOffer;
			}

		}

		return $cOffer->find(fn(Offer $eOffer) => (
			$eOffer['product']->empty() or
			$cOfferKept[$eOffer['product']['id']]->is($eOffer)
		));

	}

	public static function getByDate(\shop\Date $eDate, \selling\Customer $eCustomer = new \selling\Customer(), \Collection $cSaleExclude = new \Collection(), bool $withIngredients = FALSE, bool $public = FALSE, \Collection $cDateNext = new \Collection(), bool $withFamily = FALSE, \user\User $eUser = new \user\User()): \Collection {

		$eDate->expects([
			'shop' => ['shared']
		]);

		$eShop = $eDate['shop'];

		if($eShop->isShared()) {

			$eShop->expects(['cShare']);

		}

		// Une boutique partagée se lit par le compte et non par sa fiche chez le propriétaire : cette
		// fiche ne nait qu'à la première commande, alors que les tarifs et les réservations du client
		// sont portés par ses fiches chez les producteurs.
		if(
			$eShop->isShared() and
			$eUser->exists()
		) {

			$cCustomer = \selling\CustomerLib::getByUserAndStructures(
				$eUser,
				$eShop['cShare']->getColumnCollection('structure')
			);

		} else if($eCustomer->notEmpty()) {

			if(
				$eShop->isShared() and
				$eShop['structure']->is($eCustomer['structure'])
			) {

				$cCustomer = \selling\CustomerLib::getByUserAndStructures(
					$eCustomer['user'],
					$eShop['cShare']->getColumnCollection('structure')
				);

			} else {
				$eCustomer->expects(['groups']);
				$cCustomer = new \Collection([$eCustomer]);
			}

		} else {
			$cCustomer = new \Collection();
		}

		$ids = self::getColumnByDate($eDate, 'id', function(OfferModel $m) use($eShop, $eDate, $cCustomer, $public) {

			$referenceDate = $eDate['deliveryDate'] ?? \Clock::date();

			$m
				->whereStatus(Offer::ACTIVE, if: $public)
				->where('limitStartAt IS NULL OR '.$m->format($referenceDate).' >= limitStartAt')
				->where('limitEndAt IS NULL OR '.$m->format($referenceDate).' <= limitEndAt');

			// Hors du `if($public)` volontairement : ce filtre ne dépend pas de qui regarde mais de la
			// boutique affichée, et la boutique est le point de départ de la requête, jamais absente.
			// Une gamme qui changerait selon le lecteur n'en serait plus une (décision du 06/09).
			// L'exclusion s'applique après l'autorisation : une boutique nommée des deux côtés reste
			// interdite, même si le panneau interdit d'en arriver là.
			$m
				->where(fn() => 'JSON_LENGTH(limitShops) = 0 OR JSON_CONTAINS(limitShops, \''.$eShop['id'].'\')')
				->where(fn() => 'JSON_LENGTH(excludeShops) = 0 OR JSON_CONTAINS(excludeShops, \''.$eShop['id'].'\') = 0');


			if($public) {

				if($cCustomer->notEmpty()) {

					$customersIds = $cCustomer->getIds();
					$customersGroups = array_merge(...$cCustomer->getColumn('groups'));

					$m
						->or(
							fn() => $this->where(fn() => 'JSON_LENGTH(limitCustomers) = 0 AND JSON_LENGTH(limitGroups) = 0'),
							fn() => $this->where(fn() => 'JSON_OVERLAPS(limitCustomers, "['.implode(', ', $customersIds).']")'),
							fn() => $this->where(fn() => 'JSON_OVERLAPS(limitGroups, "['.implode(', ', $customersGroups).']")')
						)
						->where(fn() => 'JSON_LENGTH(excludeCustomers) = 0 OR JSON_OVERLAPS(excludeCustomers, "['.implode(', ', $customersIds).']") = 0')
						->where(fn() => 'JSON_LENGTH(excludeGroups) = 0 OR JSON_OVERLAPS(excludeGroups, "['.implode(', ', $customersGroups).']") = 0');

				} else {

					$m
						->where(fn() => 'JSON_LENGTH(limitCustomers) = 0')
						->where(fn() => 'JSON_LENGTH(limitGroups) = 0');

				}

			}

		});

		if($ids === []) {
			return new \Collection();
		}

		if($cCustomer->empty()) {
			$cGrid = new \Collection();
		} else {
			$cGrid = \selling\GridLib::calculateByCustomers($cCustomer);
		}

		// Une boutique collective porte les offres de plusieurs producteurs
		$cOffer = Offer::model()
			->select(Offer::getSelectionWithoutPlant())
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, 'id');

		\product\ProductLib::fillPlants($cOffer->getColumnCollection('product'), \product\Product::PLANT_SELECTION);

		// Prises avant le retrait ci-dessous, qui fait disparaître les lignes de tête.
		$ccOfferFamilyHead = self::getFamilyHeads($cOffer);

		// Un contenant ne se vend jamais : sa ligne de catalogue tient la famille, elle ne porte
		// ni prix ni colis dès que chaque variante porte les siens. Publiée telle quelle, elle
		// s'affiche à 0 € devant les variantes qu'elle est censée regrouper.
		// Le retrait se fait ici et pas dans la requête : une boutique partagée tire ses offres de
		// plusieurs structures, et `variants` est déjà chargée par la sélection.
		// `find()` et non `filter()`, qui muterait la collection en place.
		$cOffer = $cOffer->find(fn(Offer $eOffer) => (
			$eOffer['product']->empty() or
			$eOffer['product']['variants'] === 0
		));

		$cOffer = self::keepOneOfferByProduct($eDate, $cOffer);

		if($withIngredients) {

			$cProductComposition = $cOffer
				->find(fn($eOffer) => (
					$eOffer['product']->notEmpty() and
					($eOffer['product']->isComposed()) and
					($public === FALSE or $eOffer['product']['compositionVisibility'] === \product\Product::PUBLIC)
				), clone: FALSE)
				->getColumnCollection('product');

			if($cProductComposition->notEmpty()) {

				$referenceDate = $eDate['deliveryDate'] ?? \Clock::date();

				\product\Product::model()
					->select([
						'cItemIngredient' => new \selling\SaleLib()->delegateIngredients($referenceDate, 'id')
					])
					->get($cProductComposition);

			}

		}

		self::applySold($eDate, $cOffer, $cSaleExclude);
		self::applyGrid($cOffer, $cGrid);
		self::applyPreparation($eDate, $cOffer, $cDateNext);

		// L'écran gestionnaire d'une date (shop\DateLib::loadManagement()) filtre et compte les offres
		// qu'il reçoit, et ne range ses familles qu'ensuite : il ne pose pas $withFamily.
		if($withFamily) {
			$cOfferOrdered = self::reorderVariants($cOffer, self::getFamilyProducts($cOffer), $ccOfferFamilyHead);
		} else {
			$cOfferOrdered = $cOffer;
		}

		$order = [];

		// On place en premier les produits composés pour des raisons d'affichage
		if(
			$withIngredients and
			$eDate['type'] === \shop\Date::PRIVATE and
			$public
		) {

			$order[] = function($e1, $e2) {

				$n1 = ($e1['product']['cItemIngredient'] ?? new \Collection())->count();
				$n2 = ($e2['product']['cItemIngredient'] ?? new \Collection())->count();

				return ($n1 === $n2) ? 0 : (($n1 > $n2) ? -1 : 1);

			};

		}

		$order[] = function($e1, $e2) {
			if($e1['promotion'] !== Offer::NONE) {
				return -1;
			} else if($e2['promotion'] !== Offer::NONE) {
				return 1;
			} else {
				return 0;
			}
		};

		$order['product'] = ['name'];

		$cOfferOrdered->sort($order, natural: TRUE);

		return $cOfferOrdered;

	}

	/**
	 * Le nombre de produits de ces offres que la boutique ne propose pas faute de taux de TVA
	 * (`findAvailable()`), variantes des familles comprises. Un produit offert
	 * deux fois se compte une fois : c'est lui qu'il faut paramétrer. Une offre inactive ne compte pas :
	 * la boutique ne la propose pas, taux ou non, et l'écran ne pose son badge que sur une offre active
	 * (`OfferUi::getAvailabilityTemplate()`).
	 */
	public static function countVatRateMissing(\Collection $cOffer): int {

		return count(self::getVatRateMissing($cOffer));

	}

	/** @return array<int, true> par identifiant de produit */
	private static function getVatRateMissing(\Collection $cOffer): array {

		$products = [];

		foreach($cOffer as $eOffer) {

			// Le porteur d'une famille n'est pas une offre en base et n'a pas de statut : ce sont ses variantes qui en ont un.
			if($eOffer->isFamily()) {
				$products += self::getVatRateMissing($eOffer['cOfferVariant']);
			} else if($eOffer['status'] !== Offer::ACTIVE) {
				continue;
			} else if($eOffer['product']->acceptVatRate() === FALSE) {
				$products[$eOffer['product']['id']] = TRUE;
			}

		}

		return $products;

	}

	public static function findAvailable(\shop\Shop $eShop, \Collection $cOffer, \Collection $cItemExisting, \shop\Date $eDate = new \shop\Date()): array|\Collection {

		$cOfferAvailable = new \Collection();

		foreach($cOffer as $key => $eOffer) {

			if($eOffer->isFamily()) {

				$eOffer['cOfferVariant'] = self::findAvailable($eShop, $eOffer['cOfferVariant'], $cItemExisting, $eDate);

				if($eOffer['cOfferVariant']->notEmpty()) {

					// L'état de préparation d'une famille s'agrège ici et non dans applyPreparation() : la
					// porteuse ne connaît ses variantes qu'après reorderVariants(), et leur état ne se
					// connaît lui-même qu'après le tour de boucle qui précède.
					// Réduite à un format disponible, la famille se rend en carte ordinaire : la mise en
					// avant de la tête voyage sur cette ligne, sinon le tri de getByDate() hisse une carte
					// qui n'en montre aucune.
					if($eOffer['cOfferVariant']->count() === 1) {

						$eOfferVariantAlone = $eOffer['cOfferVariant']->first();

						if($eOfferVariantAlone['promotion'] === Offer::NONE) {
							$eOfferVariantAlone['promotion'] = $eOffer['promotion'];
							$eOfferVariantAlone['promotionCustom'] = $eOffer['promotionCustom'];
						}

					}

					$cOfferAvailable[] = $eOffer->merge([
						'reallyAvailable' => NULL,
						'preparation' => self::getPreparationFromVariants($eOffer['cOfferVariant'])
					]);

				}

			} else {

				// Un produit sans taux de TVA chez un assujetti ne se vend pas (`Product::acceptVatRate()`) :
				// il n'est pas proposé, comme une rupture masquée, et une famille qu'il vide tombe avec lui
				// par sa branche.
				if($eOffer['product']->acceptVatRate() === FALSE) {
					continue;
				}

				$reallyAvailable = OfferLib::getReallyAvailable($eOffer, $eOffer['product'], $cItemExisting, $eDate);

				if(
					($eShop['outOfStock'] === \shop\Shop::SHOW) or
					($eShop['outOfStock'] === \shop\Shop::HIDE and $reallyAvailable['display'] !== 0.0)
				) {
					$cOfferAvailable[] = $eOffer->merge([
						'reallyAvailable' => $reallyAvailable
					]);
				}

			}

		}

		return $cOfferAvailable;

	}

	/**
	 * L'état de préparation d'une famille, tiré de celui de ses variantes.
	 *
	 * Une famille ne ferme que lorsque **toutes** ses variantes sont éteintes : une seule encore
	 * commandable, et « Trop tard » mentirait sur une carte où l'on peut encore agir. Sa date de retour
	 * est la plus proche des leurs, le premier moment où elle redevient commandable.
	 *
	 * Elle ne porte aucun délai : ses variantes peuvent en avoir de différents, et aucun nombre unique
	 * ne serait vrai. La carte de la famille ne dit donc pas « à commander tant de jours à l'avance »
	 * — c'est `delay` à NULL qui l'y empêche.
	 */
	public static function getPreparationFromVariants(\Collection $cOfferVariant): array {

		$closed = ($cOfferVariant->contains(fn(Offer $eOfferVariant) => $eOfferVariant->isPreparationOff() === FALSE) === FALSE);

		$eDateNext = new \shop\Date();

		if($closed) {

			foreach($cOfferVariant as $eOfferVariant) {

				$eDateVariant = $eOfferVariant['preparation']['eDateNext'];

				if(
					$eDateVariant->notEmpty() and
					(
						$eDateNext->empty() or
						$eDateVariant['deliveryDate'] < $eDateNext['deliveryDate']
					)
				) {
					$eDateNext = $eDateVariant;
				}

			}

		}

		return [
			'delay' => NULL,
			'closed' => $closed,
			'eDateNext' => $eDateNext
		];

	}

	public static function getColumnByCatalog(Catalog $eCatalog, string $column): array|\Collection {

		return Offer::model()
			->select($column)
			->whereCatalog($eCatalog)
			->getColumn($column);

	}

	public static function getByCatalog(Catalog $eCatalog, bool $onlyActive = TRUE, bool $reorderVariants = FALSE, bool $withFamily = FALSE): \Collection {

		return self::getByCatalogs(
			new \Collection([$eCatalog]),
			$onlyActive,
			$reorderVariants,
			$withFamily
		);

	}

	public static function getForDuplicateByCatalog($eCatalog): \Collection {

		return Offer::model()
			->select(Offer::getSelection())
			->whereCatalog($eCatalog)
			->getCollection();

	}

	/**
	 * $withFamily n'est vrai que pour les deux écrans du catalogue, qui montrent la famille en tant
	 * que telle. Partout ailleurs le défaut vaut : une tête de famille porte un contenant, qui ne
	 * se vend jamais, et n'a donc rien à faire dans une liste de produits à vendre.
	 */
	public static function getByCatalogs(\Collection $cCatalog, bool $onlyActive = TRUE, bool $reorderVariants = FALSE, bool $withFamily = FALSE): \Collection {

		$cOffer = Offer::model()
			->select(Offer::getSelection())
			->whereCatalog('IN', $cCatalog)
			->whereStatus(Offer::ACTIVE, if: $onlyActive)
			->getCollection(NULL, NULL, 'id');

		// En PHP et non en SQL : aucune colonne ne distingue une tête, seul `product.variants` le
		// fait, et la sélection le porte déjà — une jointure sur `product` coûterait une passe sur
		// toute la table pour un catalogue qui compte 23 offres en médiane. `find()` et non `filter()`,
		// qui mute la collection en place.
		if($withFamily === FALSE) {
			$cOffer = $cOffer->find(fn($eOffer) => $eOffer->isFamily() === FALSE);
		}

		$cOffer->setColumn('sold', NULL);
		$cOffer->setColumn('variant', FALSE);

		// Le rangement en sous-lignes ne vaut que pour les deux écrans du catalogue, qui montrent la
		// hiérarchie. Un appelant qui lit une liste plate — CatalogLib::synchronizePrices() — doit
		// garder les sous-lignes au premier niveau, sinon sa boucle ne les voit plus et elle annonce le
		// succès sans les avoir touchées. Sans $withFamily, les têtes sont déjà écartées et il n'y a
		// rien à ranger.
		if($withFamily and $reorderVariants) {
			$cOfferOrdered = self::reorderVariants($cOffer);
		} else {
			$cOfferOrdered = $cOffer;
		}

		return $cOfferOrdered->sort(['product' => ['name']], natural: TRUE);

	}

	/**
	 * Range les sous-lignes d'une famille sous leur tête : l'écran reçoit une liste de premier niveau
	 * et n'a rien à regrouper lui-même.
	 *
	 * $cProductFamily ouvre le mode sans tête, celui de la boutique : getByDate() retire la tête de
	 * toute liste vendable et une porteuse d'affichage prend sa place (getFamilyCarrier()).
	 * $ccOfferFamilyHead porte ces têtes retirées, par contenant puis par catalogue : c'est d'elles
	 * que la porteuse tient la mise en avant, qu'une variante rattachée avant le mécanisme n'a
	 * jamais reçue.
	 */
	public static function reorderVariants(\Collection $cOffer, \Collection $cProductFamily = new \Collection(), \Collection $ccOfferFamilyHead = new \Collection()): \Collection {

		// Indexées par le contenant et non par leur id : une sous-ligne se range sous sa famille
		// d'après `product.variantOf` et non d'après la colonne `variantOf` de son offre, si bien
		// qu'une variante détachée reste affichée dans sa famille.
		$cOfferFamily = new \Collection();
		$cOfferCarrier = new \Collection();

		foreach($cOffer as $eOffer) {

			if($eOffer->isFamily()) {

				$eOffer['cOfferVariant'] = new \Collection();
				$cOfferFamily[$eOffer['product']['id']] = $eOffer;

			}

		}

		foreach($cOffer as $eOffer) {

			if(
				$eOffer['product']->notEmpty() and
				$eOffer['product']['variantOf']->notEmpty() and
				$cOfferFamily->offsetExists($eOffer['product']['variantOf']['id']) === FALSE and
				$cProductFamily->offsetExists($eOffer['product']['variantOf']['id'])
			) {

				$principal = $eOffer['product']['variantOf']['id'];

				// Provisoire avec le catalogue : la passe qui suit le tri les arrête ensemble.
				$eOfferFamilyHead = self::getFamilyHead($ccOfferFamilyHead, $principal, $eOffer['catalog']);

				$cOfferFamily[$principal] = self::getFamilyCarrier($cProductFamily[$principal], $eOffer, $eOfferFamilyHead);
				$cOfferCarrier[$principal] = $cOfferFamily[$principal];

			}

		}

		if($cOfferFamily->empty()) {
			return $cOffer;
		}

		$cOfferOrdered = new \Collection();

		foreach($cOffer as $eOffer) {

			if(
				$eOffer['product']->notEmpty() and
				$eOffer['product']['variantOf']->notEmpty() and
				$cOfferFamily->offsetExists($eOffer['product']['variantOf']['id'])
			) {

				$eOfferFamily = $cOfferFamily[$eOffer['product']['variantOf']['id']];

				$eOffer['variant'] = TRUE;
				$eOfferFamily['cOfferVariant'][] = $eOffer;

				continue;

			}

			$cOfferOrdered[] = $eOffer;

		}

		// Les porteuses ne viennent pas de $cOffer et n'ont pas traversé la boucle ci-dessus.
		foreach($cOfferCarrier as $eOfferCarrier) {
			$cOfferOrdered[] = $eOfferCarrier;
		}

		// L'ordre est celui de la fiche produit, pas l'alphabétique du reste du catalogue.
		foreach($cOfferFamily as $eOfferFamily) {
			$eOfferFamily['cOfferVariant']->sort(['product' => ['variantPosition']]);
		}

		// Après le tri et sur les seules porteuses : avant, `catalog` était celui de la variante que la
		// requête avait rendue en premier, et la tête qui parle pour la carte est celle du catalogue
		// que la carte occupe.
		foreach($cOfferCarrier as $eOfferCarrier) {

			$eOfferVariantFirst = $eOfferCarrier['cOfferVariant']->first();
			$eOfferFamilyHead = self::getFamilyHead($ccOfferFamilyHead, $eOfferCarrier['product']['id'], $eOfferVariantFirst['catalog']);

			$eOfferCarrier['catalog'] = $eOfferVariantFirst['catalog'];
			$eOfferCarrier['promotion'] = $eOfferFamilyHead['promotion'];
			$eOfferCarrier['promotionCustom'] = $eOfferFamilyHead['promotionCustom'];

		}

		return $cOfferOrdered;

	}

	/**
	 * La porteuse d'affichage d'une famille : l'entrée de premier niveau qui tient la carte dans une
	 * liste de boutique. Ce n'est pas une tête de famille : pas d'id, aucun prix, aucun passage par
	 * create() ni update().
	 *
	 * `catalog` porte celui de la première variante et non un élément vide : applyIndexing() en tire
	 * le rayon de la carte, un catalogue vide la rangerait dans « Autres », et Collection::reindex()
	 * lève sur une clé absente. Celui de la première parce qu'une carte occupe un seul rayon et que
	 * l'ordre de la famille est le seul qui ne dépende pas de celui où la requête a rendu les lignes.
	 *
	 * `promotion` et `promotionCustom` viennent de la tête, provisoires ici et arrêtées par la même
	 * passe que `catalog` une fois la famille triée. `preparation` s'agrège dans findAvailable().
	 */
	private static function getFamilyCarrier(\product\Product $eProductFamily, Offer $eOfferVariant, Offer $eOfferFamilyHead): Offer {

		return new Offer([
			'product' => $eProductFamily,
			'structure' => $eOfferVariant['structure'],
			'type' => $eOfferVariant['type'],
			'catalog' => $eOfferVariant['catalog'],
			'promotion' => $eOfferFamilyHead['promotion'],
			'promotionCustom' => $eOfferFamilyHead['promotionCustom'],
			'cOfferVariant' => new \Collection()
		]);

	}

	/**
	 * Par contenant puis par catalogue : une famille peut avoir une ligne de tête dans chacun des
	 * catalogues d'un même créneau, et indexer par le seul contenant ferait décider le rang auquel
	 * la requête a rendu les lignes.
	 */
	private static function getFamilyHeads(\Collection $cOffer): \Collection {

		$ccOfferFamilyHead = new \Collection();

		foreach($cOffer as $eOffer) {

			if(
				$eOffer['product']->notEmpty() and
				$eOffer['product']['variants'] > 0
			) {

				$principal = $eOffer['product']['id'];

				if($ccOfferFamilyHead->offsetExists($principal) === FALSE) {
					$ccOfferFamilyHead[$principal] = new \Collection();
				}

				$ccOfferFamilyHead[$principal][self::getCatalogKey($eOffer['catalog'])] = $eOffer;

			}

		}

		return $ccOfferFamilyHead;

	}

	/**
	 * Le défaut est posé ici et non lu sous garde chez l'appelant : le tri de getByDate() lit
	 * `promotion` sur chaque entrée de premier niveau.
	 */
	private static function getFamilyHead(\Collection $ccOfferFamilyHead, int $principal, Catalog $eCatalog): Offer {

		$catalogKey = self::getCatalogKey($eCatalog);

		if($ccOfferFamilyHead->offsetExists($principal)) {

			$cOfferFamilyHead = $ccOfferFamilyHead[$principal];

			if($cOfferFamilyHead->offsetExists($catalogKey)) {
				return $cOfferFamilyHead[$catalogKey];
			}

			// Repli sur la tête d'un autre catalogue du créneau, quand la famille n'en a qu'une : au-delà,
			// aucun choix ne se justifie et la carte n'en montre aucune, plutôt que d'en tirer une au rang.
			if($cOfferFamilyHead->count() === 1) {
				return $cOfferFamilyHead->first();
			}

		}

		return new Offer(['promotion' => Offer::NONE, 'promotionCustom' => NULL]);

	}

	/**
	 * Un créneau qui ne tire pas ses offres d'un catalogue laisse la colonne vide, et lire `id` sur
	 * l'élément vide lève une notice PHP, qui casse le JSON d'une réponse ajax en dev.
	 */
	private static function getCatalogKey(Catalog $eCatalog): int {

		return $eCatalog->empty() ? 0 : $eCatalog['id'];

	}

	/**
	 * `Product::getSelection()` entière : applyIndexing() indexe par des chemins reçus en argument
	 * (`['product', 'category']`, `['product', 'structure']`) et Collection::reindex() lève sur une
	 * clé absente. La sous-sélection `variantOf` ne suffit pas non plus, elle ne porte pas `unit`.
	 */
	public static function getFamilyProducts(\Collection $cOffer): \Collection {

		$productIds = [];

		foreach($cOffer as $eOffer) {

			if(
				$eOffer['product']->notEmpty() and
				$eOffer['product']['variantOf']->notEmpty()
			) {
				$productIds[] = $eOffer['product']['variantOf']['id'];
			}

		}

		if($productIds === []) {
			return new \Collection();
		}

		// Les familles d'une boutique collective sont celles de plusieurs producteurs
		$cProduct = \product\Product::model()
			->select(\product\Product::getSelectionWithoutPlant())
			->whereId('IN', array_unique($productIds))
			->whereStatus('!=', \product\Product::DELETED)
			->getCollection(index: 'id');

		\product\ProductLib::fillPlants($cProduct, \product\Product::PLANT_SELECTION);

		return $cProduct;

	}

	public static function getForApi(\Collection $cCatalog): array {

		$cOffer = Offer::model()
			->select([
				// `variants` demandé en clair : `product` nu rend un élément qui ne porte que son
				// id, et isFamily() lèverait dessus.
				'product' => ['variants'], 'catalog',
				'price', 'priceInitial', 'priceSteps'
			])
			->whereCatalog('IN', $cCatalog)
			->whereStatus(Offer::ACTIVE)
			->sort([
				'catalog' => SORT_ASC,
				'product' => SORT_ASC
			])
			->getCollection()
			->find(fn($eOffer) => $eOffer->isFamily() === FALSE);

		return $cOffer->makeArray(
			fn($eOffer) => [
				'catalog' => $eOffer['catalog']['id'],
				'product' => $eOffer['product']['id'],
				'price' => $eOffer['price'],
				'priceInitial' => $eOffer['priceInitial'],
				// Ceux qui s'appliquent, pas ceux qui sont écrits : la saisie de vente propose le
				// même prix que la boutique, et un palier périmé n'est proposé nulle part.
				'priceSteps' => $eOffer->getEffectivePriceSteps(),
			]
		);

	}

	public static function exportAsSelling(\Collection $cOffer): \Collection {

		$cProduct = new \Collection();

		foreach($cOffer as $eOffer) {

			$eProduct = $eOffer['product'];
			$eProduct['offer'] = $eOffer;
			$eProduct['packaging'] = $eOffer['packaging'];
			$eProduct[$eOffer['type'].'Price'] = $eOffer['price'];
			$eProduct[$eOffer['type'].'PriceInitial'] = $eOffer['priceInitial'];

			$cProduct[] = $eProduct;

		}

		return $cProduct;

	}

	public static function applySold(\shop\Date $eDate, \Collection $cOffer, \Collection $cSaleExclude = new \Collection()): void {

		if($eDate['deliveryDate'] === NULL) {
			return;
		}

		$cItem = \shop\SaleLib::getProductsByDate($eDate, $cSaleExclude);

		foreach($cOffer as $eOffer) {

			$productId = $eOffer['product']['id'];

			if($cItem->offsetExists($productId) === FALSE) {
				$sold = 0.0;
			} else {
				$sold = round($cItem[$productId]['quantity'], 4);
			}

			$eOffer['sold'] = $sold;

		}

	}

	public static function applyGrid(\Collection $cOffer, \Collection $cGrid): void {

		foreach($cOffer as $eOffer) {

			\selling\GridLib::applyToProduct($eOffer, $cGrid[$eOffer['product']['id']] ?? new \selling\Grid());

			// Une grille de prix personnalisée porte **toute** la politique de prix de ce client : si
			// elle pose des paliers, ce sont les siens ; sinon il n'y en a pas, et ceux du produit ne
			// reviennent jamais. La règle s'écrit une fois, ici —
			// tout ce qui la lit ensuite, du prix figé de la ligne de vente aux pastilles de la
			// carte, n'a plus la question à se poser.
			//
			// Une grille sans paliers rend donc exactement le comportement d'avant, quand la table
			// était vidée sans condition : les grilles existantes ne changent pas de comportement.
			if($eOffer['grid']->notEmpty()) {
				$eOffer['priceSteps'] = $eOffer['grid']['priceSteps'];
			}

		}

	}

	/**
	 * Range sur chaque offre l'état de son délai de préparation pour cette livraison.
	 *
	 * Posée ici, sur le chemin que tous les appelants de `getByDate()` empruntent, et non dans
	 * l'écran public : le tunnel de commande relit la même collection pour refuser un panier
	 * envoyé après la limite.
	 *
	 * `$cDateNext` sert la seule phrase que la carte ajoute, « vous pourrez l'avoir pour le … » :
	 * elle demande les autres livraisons de la boutique, que seule la page publique charge.
	 * Sans elle, la règle s'applique quand même et la carte se tait sur le retour.
	 */
	public static function applyPreparation(\shop\Date $eDate, \Collection $cOffer, \Collection $cDateNext = new \Collection()): void {

		$now = \Clock::datetime();
		$cDateCandidate = self::getPreparationCandidates($eDate, $cDateNext);

		foreach($cOffer as $eOffer) {

			$delay = $eOffer->getPreparationDelay();
			$closed = $eOffer->isPreparationClosed($eDate);

			$eOffer['preparation'] = [
				'delay' => $delay,
				'closed' => $closed,
				'eDateNext' => $closed ?
					self::getPreparationNext($eOffer, $cDateCandidate, $now) :
					new \shop\Date()
			];

		}

	}

	/**
	 * Les livraisons qui pourraient accueillir un produit fermé sur celle qu'on regarde, de la
	 * plus proche à la plus lointaine.
	 *
	 * Une livraison sans date n'annonce rien au client : elle est écartée ici plutôt que dans la
	 * boucle, où la question se reposerait pour chaque offre.
	 */
	private static function getPreparationCandidates(\shop\Date $eDate, \Collection $cDateNext): \Collection {

		return $cDateNext
			->find(fn(\shop\Date $eDateCandidate) => (
				$eDateCandidate->is($eDate) === FALSE and
				$eDateCandidate['status'] === \shop\Date::ACTIVE and
				$eDateCandidate['deliveryDate'] !== NULL and
				$eDateCandidate['deliveryDate'] >= \Clock::date()
			))
			->sort(['deliveryDate' => SORT_ASC]);

	}

	/**
	 * La première livraison dont la date laisse encore le délai tenable.
	 *
	 * La borne se demande à l'offre plutôt que de se recalculer ici : deux calculs jumeaux
	 * proposeraient un jour une livraison de retour sur laquelle le produit est déjà fermé.
	 */
	private static function getPreparationNext(Offer $eOffer, \Collection $cDateCandidate, string $now): \shop\Date {

		foreach($cDateCandidate as $eDateCandidate) {

			if($eOffer->getPreparationEndAt($eDateCandidate) > $now) {
				return $eDateCandidate;
			}

		}

		return new \shop\Date();

	}

	public static function applyIndexing(\shop\Shop $eShop, \shop\Date $eDate, \Collection $cOffer): void {

		$eDate['productsApproximate'] = (
			$eShop->isApproximate() and
			$cOffer->contains(fn($eOffer) => (
				$eOffer['product']['unit']->notEmpty() and
				$eOffer['product']['unit']['approximate'])
			)
		);

		if($eShop['shared']) {

			$index = $eShop['sharedGroup'] ?? 'product';

			switch($index) {

				case 'product' :
					$eDate['cOffer'] = $cOffer;

					if($eShop['preserveCategory']) {
						$eDate['ccOffer'] = $cOffer->reindex(['product', 'category']);
					}
					break;

				case 'structure' :
					$eDate['ccOffer'] = $cOffer->reindex(['product', 'structure']);

					if($eShop['preserveCategory']) {

						$eDate['cccOffer'] = new \Collection();
						foreach($eDate['ccOffer'] as $structure => $cOfferByStructure) {
							$eDate['cccOffer'][$structure] = $cOfferByStructure->reindex(['product', 'category']);

						}

					}
					break;

				case 'department' :
					$eShop->expects(['ccRange']);

					$eDate['ccOffer'] = $cOffer->reindex(function($eOffer) use($eShop) {

						if($eOffer['catalog']->empty()) {
							return NULL;
						}

						$eRange = $eShop['ccRange'][$eOffer['structure']['id']][$eOffer['catalog']['id']] ?? new \shop\Range();

						if($eRange->empty() or $eRange['department']->empty()) {
							return NULL;
						} else {
							return $eRange['department']['id'];
						}
					});

					if($eShop['preserveCategory']) {

						$eDate['cccOffer'] = new \Collection();
						foreach($eDate['ccOffer'] as $structure => $cOfferByStructure) {
							$eDate['cccOffer'][$structure] = $cOfferByStructure->reindex(['product', 'category']);

						}

					}
					break;

			}

		} else {

			if($eShop['preserveCategory']) {
				$index = 'category';
				$eDate['ccOffer'] = $cOffer->reindex(['product', 'category']);
			} else {
				$index = 'product';
				$eDate['cOffer'] = $cOffer;
			}

		}

		$eDate['productsIndex'] = $index;
		$eDate['productsEmpty'] = $cOffer->empty();

		// La recherche n'est pas un réglage de la boutique : elle apparaît quand le
		// catalogue du jour est assez fourni pour qu'on s'y perde, et disparaît
		// sinon. Les entrées du menu, elles, dépendent de Shop.customTabs. Ne sont
		// comptés que les produits proposés à la vente, les déclinaisons vivant à
		// l'intérieur de leur produit.
		$eDate['hasMenu'] = ($cOffer->count() > \shop\ShopSetting::MENU_MIN_PRODUCTS);

	}

	public static function prepareCollection(\shop\Date|Catalog $e, \Collection $cProduct, array $products, array $input): \Collection {

		if($e instanceof \shop\Date) {

			$e->expects([
				'shop',
				'type'
			]);

			$base = [
				'catalog' => new Catalog(),
				'date' => $e,
				'shop' => $e['shop'],
				'type' => $e['type'],
				'structure' => $e['structure'],
			];

		} else {

			$base = [
				'catalog' => $e,
				'date' => new \shop\Date(),
				'shop' => new \shop\Shop(),
				'type' => $e['type'],
				'structure' => $e['structure'],
			];

		}

		$cOffer = new \Collection();

		foreach($products as $index => $product) {

			$product = (int)$product;

			if($cProduct->offsetExists($product) === FALSE) {
				continue;
			}

			$eProduct = $cProduct->offsetGet($product);

			$eOffer = new Offer([
				'product' => $eProduct,
				'packaging' => ($base['type'] === Offer::PRO) ? $eProduct['proPackaging'] : NULL,
			] + $base);

			$eOffer->buildIndex(['priceInput', 'available', 'price', 'priceDiscount'], $input, $index, new \PropertyList('create'));

			// L'élément est complété plutôt que lu sous garde : createFamilies() fait naître la tête
			// d'une famille à partir de la première de ces lignes, et lit donc toute la table de
			// famille sur un élément que buildIndex() n'a pas rempli.
			foreach([...self::FAMILY_PROPERTIES, 'status'] as $property) {

				if($eOffer->offsetExists($property) === FALSE) {
					$eOffer[$property] = Offer::model()->getDefaultValue($property);
				}

			}

			$cOffer->append($eOffer);

		}

		if($cOffer->empty()) {
			Offer::fail('empty');
		}

		return $cOffer;

	}

	public static function create(Offer $e): void {

		Offer::model()->beginTransaction();

			self::doCreate($e);

			// La ligne qui entre seule sous une tête déjà posée prend ce que sa famille tient. Le sens
			// inverse n'existe pas : `variantOf` est une clé étrangère vers l'offre de tête, une
			// sous-ligne ne peut donc pas précéder la sienne.
			if($e['variantOf']->notEmpty()) {

				// Relue : getFamilyProperties() interroge le régime et le canal de son contenant.
				$eOfferFamily = self::getById($e['variantOf']['id']);

				self::propagateFamily($eOfferFamily, self::getFamilyProperties($eOfferFamily), $e);

			}

			if($e['catalog']->notEmpty()) {
				CatalogLib::recalculate($e['catalog']);
			}

		Offer::model()->commit();

	}

	public static function createCollection(\shop\Date|Catalog $eMaster, \Collection $c): void {

		if($c->empty()) {
			return;
		}

		Offer::model()->beginTransaction();

			// Seul un catalogue a des têtes de famille : sur un créneau de boutique, une variante
			// entre comme un produit ordinaire (Offer::product.check y refuse le contenant).
			if($eMaster instanceof Catalog) {
				self::createFamilies($eMaster, $c);
			}

			foreach($c as $e) {
				self::doCreate($e);
			}

			if($eMaster instanceof Catalog) {
				CatalogLib::recalculate($eMaster);
			}

		Offer::model()->commit();

	}

	/**
	 * Les catalogues d'une structure dans lesquels une offre a encore un sens.
	 *
	 * Un catalogue supprimé garde ses offres, il ne les perd pas : y écrire une ligne neuve peuple
	 * une tombe que l'écran ne montre jamais. Partagé par les deux chemins qui font entrer une
	 * famille dans des catalogues qu'ils n'ont pas choisis eux-mêmes.
	 */
	private static function getActiveCatalogIds(\structure\Structure $eStructure): array {

		return new CatalogModel()
			->select('id')
			->whereStructure($eStructure)
			->whereStatus(Catalog::ACTIVE)
			->getColumn('id');

	}

	/**
	 * Donne une tête aux catalogues où les variantes d'un contenant ont déjà une offre.
	 *
	 * Appelée par VariantLib::enable() : le produit garde son id en devenant sa première variante,
	 * ses offres de catalogue restent donc les siennes, et il ne leur manque que la famille au-dessus
	 *.
	 */
	public static function createByPrincipal(\product\Product $eProductPrincipal): void {

		$eProductPrincipal->expects(['id', 'structure']);

		// Les catalogues supprimés sont écartés : y faire naître une tête peuplerait des tombes que
		// l'écran ne montre jamais : un catalogue supprimé garde ses offres, il ne les perd pas.
		$cOfferVariant = Offer::model()
			->select(Offer::getSelection())
			->whereCatalog('IN', self::getActiveCatalogIds($eProductPrincipal['structure']))
			->whereProduct('IN', new \product\ProductModel()
				->select('id')
				->whereVariantOf($eProductPrincipal)
				->getColumn('id'))
			->getCollection();

		if($cOfferVariant->empty()) {
			return;
		}

		// Relues avant la boucle pour rendre la méthode idempotente : `doCreate()` insère en
		// `add-ignore`, l'UNIQUE (catalog, product) refuse alors en silence, l'auto-increment est brûlé
		// et l'élément repart avec un id qui ne désigne aucune ligne, que `update()` relit ensuite en
		// élément vide, jusqu'au fatal.
		$cOfferFamilyExisting = Offer::model()
			->select(Offer::getSelection())
			->whereProduct($eProductPrincipal)
			->whereCatalog('IN', self::getActiveCatalogIds($eProductPrincipal['structure']))
			->getCollection(index: 'catalog');

		Offer::model()->beginTransaction();

			$cOfferFamily = new \Collection();

			foreach($cOfferFamilyExisting as $catalog => $eOfferFamilyExisting) {
				$cOfferFamily[$catalog] = $eOfferFamilyExisting;
			}

			foreach($cOfferVariant as $eOffer) {

				$catalog = $eOffer['catalog']['id'];

				// La tête hérite de l'offre qui était là, et non l'inverse : c'est la ligne du
				// producteur qui devient celle de la famille, avec son prix, sa promotion, ses
				// limites, sa période et son statut. Recopier une tête neuve sur elle effaçait tout
				// ce que ces colonnes portaient, et « désactiver les variantes » ne le rendait pas.
				// Le rattachement se pose alors par construction, sans rien comparer.
				if($cOfferFamily->offsetExists($catalog) === FALSE) {
					$cOfferFamily[$catalog] = self::createFamilyFrom($eOffer, $eProductPrincipal);
				}

				if($eOffer['variantOf']->notEmpty()) {
					continue;
				}

				$eOffer['variantOf'] = $cOfferFamily[$catalog];

				self::update($eOffer, ['variantOf']);

			}

			foreach($cOfferFamily as $eOfferFamily) {
				CatalogLib::recalculate($eOfferFamily['catalog']);
			}

		Offer::model()->commit();

	}

	/**
	 * La tête qui naît au-dessus d'une offre déjà au catalogue : elle reprend cette offre trait pour
	 * trait, seul le produit change.
	 */
	private static function createFamilyFrom(Offer $eOfferVariant, \product\Product $eProductPrincipal): Offer {

		$eOfferFamily = new Offer([
			'structure' => $eOfferVariant['structure'],
			'type' => $eOfferVariant['type'],
			'catalog' => $eOfferVariant['catalog'],
			'date' => new \shop\Date(),
			'shop' => new \shop\Shop(),
			'product' => $eProductPrincipal,
			'packaging' => NULL,
			'available' => NULL,
			'status' => $eOfferVariant['status'],
			'variantOf' => new Offer(),

			// Une tête ne borne aucune quantité : elle ne se vend pas. Écrites en clair et non
			// dérivées d'ORDER_LIMIT_PROPERTIES, le test-sentinelle lisant le source de cette
			// fabrique pour vérifier que chaque colonne de ligne y est décidée.
			'limitMin' => NULL,
			'limitMax' => NULL,
			'limitStartAt' => NULL,
			'limitEndAt' => NULL
		] + $eOfferVariant->extracts(self::FAMILY_PROPERTIES));

		self::doCreate($eOfferFamily);

		return $eOfferFamily;

	}

	/**
	 * Donne sa tête de famille à chaque offre de variante qui entre au catalogue, en la créant si la
	 * famille n'en a pas encore.
	 *
	 * Le producteur ne choisit jamais un contenant — ProductLib::getForType() ne le propose pas —,
	 * la tête arrive avec les variantes. Elle est insérée avant elles : `variantOf` est un id, qui
	 * n'existe pas avant l'insertion.
	 */
	private static function createFamilies(Catalog $eCatalog, \Collection $cOffer): void {

		$productPrincipalIds = [];

		foreach($cOffer as $eOffer) {

			if(
				$eOffer['product']->empty() or
				$eOffer['product']['variantOf']->empty()
			) {
				continue;
			}

			$productPrincipalIds[] = $eOffer['product']['variantOf']['id'];

		}

		if($productPrincipalIds === []) {
			return;
		}

		$cOfferFamily = Offer::model()
			->select(Offer::getSelection())
			->whereCatalog($eCatalog)
			->whereProduct('IN', array_unique($productPrincipalIds))
			->getCollection(index: 'product');

		// Les prix du contenant sont relus parce que doCreate() en déduit le `priceSource` de la
		// tête, et lui en recopie les paliers quand elle suit le produit ; la sous-sélection
		// `variantOf` de Product::getSelection() ne porte que le nom et les régimes.
		$cProductPrincipal = \product\Product::model()
			->select(['id', 'name', 'variants', 'priceMode', 'privatePrice', 'privatePriceInitial', 'privatePriceSteps', 'proPrice', 'proPriceInitial', 'proPriceSteps'])
			->whereId('IN', array_unique($productPrincipalIds))
			->getCollection(index: 'id');

		foreach($cOffer as $eOffer) {

			if(
				$eOffer['product']->empty() or
				$eOffer['product']['variantOf']->empty()
			) {
				continue;
			}

			$principal = $eOffer['product']['variantOf']['id'];

			// La tête naît de la première ligne de sa famille qui entre, et non du contenant : c'est
			// le prix que le producteur vient de taper dans le panneau qui devient celui de la
			// famille. Née du contenant, elle annonçait un prix que ses propres sous-lignes ne
			// portaient pas, et aucune ne se rattachait. C'est la même fabrique que pour une famille
			// qui naît au-dessus d'une offre déjà présente.
			if($cOfferFamily->offsetExists($principal) === FALSE) {
				$cOfferFamily[$principal] = self::createFamilyFrom($eOffer, $cProductPrincipal[$principal]);
			}

			$eOfferFamily = $cOfferFamily[$principal];

			// Le « = » de l'écran est un constat, jamais une promesse : une ligne rattachée porte
			// **toutes** les valeurs que sa famille tient, pas seulement son prix. Quand la famille
			// tient le prix, le seul champ que le producteur ait pu saisir ici est justement lui :
			// celle qui en a tapé un autre entre détachée et le garde, comme « Grosse » sur la
			// planche. Quand la famille ne le tient pas, le prix saisi n'est plus un désaccord avec
			// elle, et la ligne prend sa tête pour tout le reste.
			if(
				$eOfferFamily->holdsFamilyPrice() === FALSE or
				(
					$eOffer['price'] === $eOfferFamily['price'] and
					$eOffer['priceInitial'] === $eOfferFamily['priceInitial']
				)
			) {

				$eOffer['variantOf'] = $eOfferFamily;

				foreach(self::getFamilyProperties($eOfferFamily) as $property) {
					$eOffer[$property] = $eOfferFamily[$property];
				}

			}

		}

	}

	/**
	 * Fait entrer une variante née après coup dans les catalogues où sa famille est déjà présente
	 *.
	 *
	 * Le statut vient de la question posée à sa création : elle rejoint les catalogues, en vente ou
	 * non. Elle naît rattachée à sa famille, donc aux limites de la famille — et à son prix quand
	 * le régime du contenant le rend commun, au sien sinon.
	 */
	public static function createByVariant(\product\Product $eProductVariant, string $status): void {

		$eProductVariant->expects(['id', 'structure', 'variantOf', 'privatePrice', 'privatePriceInitial', 'privatePriceSteps', 'proPrice', 'proPriceInitial', 'proPriceSteps', 'proPackaging']);

		$cOfferFamily = Offer::model()
			->select(Offer::getSelection())
			->whereCatalog('IN', self::getActiveCatalogIds($eProductVariant['structure']))
			->whereProduct($eProductVariant['variantOf'])
			->getCollection();

		foreach($cOfferFamily as $eOfferFamily) {

			// Sans prix sur ce canal et sans prix de famille à reprendre, la variante n'a rien à
			// porter dans ce catalogue : `price` est NOT NULL, et la ligne serait une offre à zéro
			// que personne n'a décidée.
			if(
				$eOfferFamily->holdsFamilyPrice() === FALSE and
				$eProductVariant[$eOfferFamily['type'].'Price'] === NULL
			) {
				continue;
			}

			$eOffer = new Offer([
				'structure' => $eProductVariant['structure'],
				'type' => $eOfferFamily['type'],
				'catalog' => $eOfferFamily['catalog'],
				'date' => new \shop\Date(),
				'shop' => new \shop\Shop(),
				'product' => $eProductVariant,
				'packaging' => match($eOfferFamily['type']) {
					Offer::PRO => $eProductVariant['proPackaging'],
					Offer::PRIVATE => NULL
				},
				'available' => NULL,
				'variantOf' => $eOfferFamily,
				'status' => $status,

				// Une variante neuve démarre sans limitation de commande : elles ne descendent plus
				// de la tête, chaque format ayant ses propres multiples.
				'limitMin' => NULL,
				'limitMax' => NULL,
				'limitStartAt' => NULL,
				'limitEndAt' => NULL
			] + $eOfferFamily->extracts(self::getFamilyProperties($eOfferFamily))
			  + self::getPriceFromProduct($eProductVariant, $eOfferFamily['type']));

			self::create($eOffer);

		}

	}

	/**
	 * Recopie sur les sous-lignes rattachées ce que leur tête porte. $eOfferVariant borne l'écriture
	 * à une seule ligne : c'est celle qui vient de prendre sa tête.
	 */
	public static function propagateFamily(Offer $eOfferFamily, array $properties, Offer $eOfferVariant = new Offer()): void {

		$eOfferFamily->expects(['id', ...$properties]);

		// Écriture de masse, donc un tableau de valeurs : `->select($properties)->update($e)`, la
		// forme majoritaire du dépôt, ajouterait « AND id = <id> » par getUpdateCondition() et ne
		// toucherait qu'une ligne.
		Offer::model()
			->whereVariantOf($eOfferFamily)
			->whereId($eOfferVariant, if: $eOfferVariant->notEmpty())
			->update($eOfferFamily->extracts($properties));

	}

	public static function getByFamily(Offer $eOfferFamily): \Collection {

		return Offer::model()
			->select(Offer::getSelection())
			->whereVariantOf($eOfferFamily)
			->getCollection();

	}

	/**
	 * Les variantes d'une famille vues depuis sa tête dans un catalogue, avec l'offre qu'elles y ont
	 * (`eOffer`) et la raison qui l'interdit (`unofferable`) : la seule dérivation, que le panneau
	 * montre et sur laquelle updateVariants() agit.
	 */
	public static function getVariantsByFamily(Offer $eOfferFamily): \Collection {

		$eOfferFamily->expects(['catalog', 'type', 'structure', 'product']);

		$cProductVariant = \product\VariantLib::getByVariantOf($eOfferFamily['product']);

		$cOfferExisting = Offer::model()
			->select(Offer::getSelection())
			->whereCatalog($eOfferFamily['catalog'])
			->whereProduct('IN', $cProductVariant->getIds())
			->getCollection(index: 'product');

		$hasVat = $eOfferFamily['structure']->hasVat();

		foreach($cProductVariant as $eProductVariant) {

			$eProductVariant['eOffer'] = $cOfferExisting->offsetExists($eProductVariant['id']) ?
				$cOfferExisting[$eProductVariant['id']]:
				new Offer();

			$eProductVariant['unofferable'] = self::getUnofferable($eProductVariant, $eOfferFamily['type'], $hasVat);

		}

		return $cProductVariant;

	}

	/** Les conditions de ProductLib::getForType(), plus le prix; NULL quand le catalogue peut la prendre. */
	private static function getUnofferable(\product\Product $eProduct, string $type, bool $hasVat): ?string {

		if($eProduct['status'] !== \product\Product::ACTIVE) {
			return 'status';
		}

		if($eProduct[$type] === FALSE) {
			return 'channel';
		}

		$price = match($type) {
			Offer::PRIVATE => $eProduct['privatePrice'] ?? $eProduct->calcPrivateMagicPrice($hasVat),
			Offer::PRO => $eProduct['proPrice'] ?? $eProduct->calcProMagicPrice($hasVat)
		};

		return ($price === NULL) ? 'price' : NULL;

	}

	/**
	 * Aligne les offres d'une famille dans son catalogue sur la liste des variantes voulues; une
	 * variante que le catalogue ne peut pas prendre garde son état, quoi que la liste en dise.
	 *
	 * Les lignes sont préparées avant la transaction : un refus de build() lève une FailAction
	 * qu'aucun rollBackEverything() ne rattrape.
	 */
	public static function updateVariants(Offer $eOfferFamily, array $productIds): void {

		$cProductVariant = self::getVariantsByFamily($eOfferFamily);

		$hasVat = $eOfferFamily['structure']->hasVat();

		$products = [];
		$input = ['price' => [], 'priceDiscount' => []];
		$cOfferRemove = new \Collection();

		foreach($cProductVariant as $eProductVariant) {

			if($eProductVariant['unofferable'] !== NULL) {
				continue;
			}

			$wanted = in_array($eProductVariant['id'], $productIds, TRUE);
			$eOffer = $eProductVariant['eOffer'];

			if($wanted and $eOffer->empty()) {

				[$price, $priceInitial] = match($eOfferFamily['type']) {
					Offer::PRIVATE => [$eProductVariant['privatePrice'] ?? $eProductVariant->calcPrivateMagicPrice($hasVat), $eProductVariant['privatePriceInitial']],
					Offer::PRO => [$eProductVariant['proPrice'] ?? $eProductVariant->calcProMagicPrice($hasVat), $eProductVariant['proPriceInitial']]
				};

				$products[$eProductVariant['id']] = $eProductVariant['id'];
				$input['price'][$eProductVariant['id']] = (string)($priceInitial ?? $price);

				if($priceInitial !== NULL) {
					$input['priceDiscount'][$eProductVariant['id']] = (string)$price;
				}

			} else if($wanted === FALSE and $eOffer->notEmpty()) {
				$cOfferRemove->append($eOffer);
			}

		}

		$eCatalog = CatalogLib::getById($eOfferFamily['catalog']['id']);

		$cOfferCreate = ($products !== []) ?
			self::prepareCollection($eCatalog, $cProductVariant, $products, $input):
			new \Collection();

		Offer::model()->beginTransaction();

			self::createCollection($eCatalog, $cOfferCreate);

			foreach($cOfferRemove as $eOffer) {
				self::delete($eOffer);
			}

		Offer::model()->commit();

	}

	/** Les têtes de famille que ce produit porte, une par catalogue. Vide pour un produit ordinaire. */
	public static function getFamilyByProduct(\product\Product $eProduct): \Collection {

		return Offer::model()
			->select(Offer::getSelection())
			->whereCatalog('!=', NULL)
			->whereProduct($eProduct)
			->getCollection()
			->find(fn($eOffer) => $eOffer->isFamily());

	}

	/**
	 * D'où vient le prix que cette ligne porte, déduit de son propre produit.
	 *
	 * ⚠️ À rejouer à **chaque** changement de propriétaire du prix, et pas seulement à la naissance :
	 * le drapeau désigne le produit de la ligne, or prendre sa tête, la perdre ou quitter sa famille
	 * change la valeur portée sans changer le produit. Une ligne restée sur l'ancien drapeau dit
	 * suivre un prix qu'elle ne porte pas, et rien ne le signale — c'est le défaut trouvé au
	 * catalogue 1405 le 2026-09-07.
	 */
	private static function preparePriceSource(Offer $e): void {

		$e->expects(['type', 'product', 'price', 'priceInitial']);

		$e['priceSource'] = (
			$e['price'] !== $e['product'][$e['type'].'Price'] or
			$e['priceInitial'] !== $e['product'][$e['type'].'PriceInitial']
		) ? Offer::OFFER : Offer::PRODUCT;

	}

	/**
	 * Une tête qui ne tient pas le prix de sa famille n'en porte aucun.
	 *
	 * `price` est NOT NULL, la ligne porte donc zéro ; c'est le drapeau vide qui dit qu'aucune source
	 * ne la gouverne.
	 */
	private static function prepareNoPrice(Offer $e): void {

		$e['price'] = 0;
		$e['priceInitial'] = NULL;
		$e['priceSteps'] = [];
		$e['priceSource'] = NULL;

	}

	/**
	 * Le prix qu'une sous-ligne prend quand sa famille n'en tient aucun : celui de son propre produit,
	 * comme n'importe quelle offre qui entre au catalogue.
	 */
	private static function getPriceFromProduct(\product\Product $eProduct, string $type): array {

		return [
			'price' => $eProduct[$type.'Price'],
			'priceInitial' => $eProduct[$type.'PriceInitial'],
			'priceSteps' => $eProduct[$type.'PriceSteps']
		];

	}

	public static function doCreate(Offer $e): void {

		$e->expects(['catalog']);

		// doCreate() accepte un élément construit à la main, hors build() : la copie d'un créneau et
		// la duplication d'un catalogue n'ont pas de raison de connaître cette colonne.
		$e['variantOf'] ??= new Offer();
		$e['priceSource'] ??= NULL;

		if($e->isFamily() and $e->holdsFamilyPrice() === FALSE) {

			self::prepareNoPrice($e);

		// L'offre d'un catalogue dupliqué qui tient son prix le garde avec ses paliers, même égal à
		// celui du produit : la source ne se déduit que pour une ligne qui n'en déclare pas d'autre.
		} else if(
			$e['priceSource'] !== Offer::OFFER and
			($e['variantOf']->empty() or $e->followsFamilyPrice() === FALSE)
		) {

			self::preparePriceSource($e);

			// Le drapeau ne compare que le prix : une ligne qui suit le produit prend aussi ses
			// paliers, que `synchronizeByProduct()` ne lui redescendra qu'au prochain prix enregistré.
			if($e['priceSource'] === Offer::PRODUCT) {
				$e['priceSteps'] = $e['product'][$e['type'].'PriceSteps'];
			}

		}

		Offer::model()
			->option('add-ignore')
			->insert($e);

	}

	public static function delete(Offer $e): void {

		$e->expects(['id', 'catalog', 'product', 'variantOf']);

		Offer::model()->beginTransaction();

			// Relevées avant la suppression : doDelete() détache tout ce qui pointe encore sur la
			// ligne qu'il retire, et la liste serait vide après lui.
			$cOfferVariant = $e->isFamily() ? self::getByFamily($e) : new \Collection();

			self::doDelete($e);

			if($e->isFamily()) {

				// « Retirer la famille du catalogue est une seule suppression » (planche B) : la
				// tête emporte ses sous-lignes rattachées. Une variante qui s'était détachée garde
				// sa ligne : elle ne suivait plus la famille, elle ne la suit pas dans sa sortie.
				foreach($cOfferVariant as $eOfferVariant) {
					self::doDelete($eOfferVariant);
				}

			} else if(
				$e['catalog']->notEmpty() and
				$e['product']->notEmpty() and
				$e['product']['variantOf']->notEmpty()
			) {

				// Une tête ne tient plus rien quand la dernière ligne de sa famille quitte le
				// catalogue, et elle ne se vend pas : elle part avec. La question se pose sur le
				// **produit** et non sur le rattachement : une sous-ligne détachée appartient encore à sa
				// famille à l'écran, et c'est elle qui laissait derrière elle une tête « 0 variante
				// sur 1 » que rien ne savait retirer.
				self::deleteEmptyFamily($e['product']['variantOf'], $e['catalog']);

			}

			if($e['catalog']->notEmpty()) {
				CatalogLib::recalculate($e['catalog']);
			}

		Offer::model()->commit();

	}

	private static function doDelete(Offer $e): void {

		$e->expects(['id']);

		// Aucune ligne ne survit à sa tête en la nommant encore. La clé étrangère de `variantOf` ne
		// protège de rien ici, et delete() n'est pas le seul chemin qui retire une tête :
		// ProductLib::delete() en supprime par collection, et VariantLib::disable() y passe avec un
		// contenant dont `variants` vaut déjà 0, donc que isFamily() ne reconnaît plus. Un pointeur
		// pendant rendait ensuite un 500 sur la corbeille de la sous-ligne.
		self::detach(self::getByFamily($e));

		Offer::model()->delete($e);

	}

	/**
	 * Détache ces sous-lignes de leur tête.
	 *
	 * Elles gardent tout ce qu'elles portent — prix, limites, statut — mais ce
	 * prix est désormais le leur, et le drapeau doit redire d'où il vient : sans ce recalcul, une
	 * ligne annonce suivre le prix de son produit en portant celui d'une famille qu'elle a quittée.
	 */
	private static function detach(\Collection $cOffer): void {

		if($cOffer->empty()) {
			return;
		}

		// Écriture de masse, donc un tableau de valeurs : `->select($properties)->update($e)`
		// ajouterait « AND id = <id> » par getUpdateCondition() et ne toucherait qu'une ligne.
		Offer::model()
			->whereId('IN', $cOffer)
			->update(['variantOf' => NULL]);

		foreach($cOffer as $eOffer) {
			$eOffer['variantOf'] = new Offer();
		}

		self::synchronizePriceSource($cOffer);

	}

	/** Rend à chacune de ces lignes le drapeau de son propre prix. */
	private static function synchronizePriceSource(\Collection $cOffer): void {

		foreach($cOffer as $eOffer) {

			self::preparePriceSource($eOffer);

			Offer::model()
				->select('priceSource')
				->update($eOffer);

		}

	}

	/**
	 * Les offres d'un produit qui vient d'être écrit suivent sa fiche : elles reprennent son prix sur
	 * le canal écrit.
	 */
	public static function synchronizeByProduct(\product\Product $e, array $properties): void {

		// Une sous-ligne dont le prix appartient à sa famille reste hors des deux écritures de masse
		// qui suivent : deux propriétaires sur la même colonne, et le « = » de l'écran cesse d'être
		// vrai. Sinon — « prix propre à chaque variante », ou contenant sans prix sur ce canal — le
		// rattachement ne porte pas le prix et la sous-ligne suit son produit comme n'importe quelle
		// offre.
		//
		// Le contenant est relu en base et non lu sur l'élément : `variantOf` n'est qu'un id dans une
		// sélection restreinte (`base/product/lib/Csv.l.php:167`), et la lecture d'une sous-propriété
		// absente rend NULL avec un avertissement — donc « prix par variante » en silence, et une
		// notice qui casse le JSON d'un formulaire ajax. Même relecture que VariantLib::prepareUpdate().
		$eProductPrincipal = $e['variantOf'];

		if($eProductPrincipal->notEmpty()) {
			\product\Product::model()->select('priceMode', 'privatePrice', 'proPrice')->get($eProductPrincipal);
		}

		$followsFamilyPrice = fn(string $type) => (
			$eProductPrincipal->notEmpty() and
			$eProductPrincipal['priceMode'] === \product\Product::SHARED and
			$eProductPrincipal[$type.'Price'] !== NULL
		);

		// Une offre posée sur une livraison suit son produit comme une offre de catalogue tant que la
		// livraison n'est pas passée (`Date::isPast()`) : passée, elle garde les prix auxquels elle a
		// vendu. Le cadenas fermé de la livraison annonce le prix du produit, et le doit.
		$whereFollowsProduct = fn(OfferModel $mOffer) => $mOffer->or(
			fn() => $this->whereCatalog('!=', NULL),
			fn() => $this->whereDate('IN', new \shop\DateModel()
				->select('id')
				->or(
					fn() => $this->whereDeliveryDate(NULL),
					fn() => $this->whereDeliveryDate('>=', \Clock::date())
				)
				->getSql())
		);

		if(
			in_array('privatePrice', $properties) and
			$e['privatePrice'] !== NULL
		) {

			$values = [
				'price' => $e['privatePrice'],
				'priceInitial' => $e['privatePriceInitial']
			];

			// Lire la propriété sur un élément qui ne l'a pas construite lève une notice et écrit un
			// tableau vide sur toutes les offres du catalogue : l'import CSV passe par là sans paliers.
			if(in_array('privatePriceSteps', $properties)) {
				$values['priceSteps'] = $e['privatePriceSteps'];
			}

			$whereFollowsProduct(Offer::model())
				->whereProduct($e)
				->wherePriceSource(Offer::PRODUCT)
				->whereType(Offer::PRIVATE)
				->whereVariantOf(NULL, if: $followsFamilyPrice(Offer::PRIVATE))
				->update($values);

		}

		if(
			in_array('proPrice', $properties) and
			$e['proPrice'] !== NULL
		) {

			$values = [
				'price' => $e['proPrice'],
				'priceInitial' => $e['proPriceInitial']
			];

			// Lire la propriété sur un élément qui ne l'a pas construite lève une notice et écrit un
			// tableau vide sur toutes les offres du catalogue : l'import CSV passe par là sans paliers.
			if(in_array('proPriceSteps', $properties)) {
				$values['priceSteps'] = $e['proPriceSteps'];
			}

			$whereFollowsProduct(Offer::model())
				->whereProduct($e)
				->wherePriceSource(Offer::PRODUCT)
				->whereType(Offer::PRO)
				->whereVariantOf(NULL, if: $followsFamilyPrice(Offer::PRO))
				->update($values);

		}

		// Quand le produit écrit est un contenant, ce sont ses têtes d'offre qui viennent de bouger,
		// et leurs familles doivent suivre.
		//
		// ⚠️ Le réalignement complet, et non la seule descente du prix : ce qu'une tête tient dépend
		// aussi du **canal**, et ouvrir ou fermer un canal sur un contenant se fait ici. Descendre le
		// prix sans réaligner la tête laissait, à l'ouverture d'un canal, le zéro périmé de la tête
		// se poser sur des sous-lignes que la même écriture venait de rendre dépendantes ; et à la
		// fermeture, une tête qui affichait encore un prix commun qui n'existait plus.
		if(
			in_array('privatePrice', $properties) or
			in_array('proPrice', $properties)
		) {
			self::synchronizeFamilyPrice($e);
		}

	}

	public static function existsByProduct(\product\Product $eProduct): bool {

		return Offer::model()
			->whereProduct($eProduct)
			->exists();

	}

	public static function deleteByProduct(\product\Product $eProduct): void {

		$cOffer = Offer::model()
			->select(['id', 'catalog', 'variantOf', 'product' => ['variants', 'variantOf']])
			->whereProduct($eProduct)
			->getCollection();

		self::deleteCollection($cOffer);

	}

	/**
	 * Réaligne les têtes d'offre d'un contenant sur ce qu'il porte : le prix commun de sa famille, ou
	 * rien.
	 *
	 * Deux choses en décident, et elles changent en deux endroits différents : le **régime**
	 * (`VariantLib::unifyPrices()` / `separatePrices()`) et le **prix du contenant sur le canal du
	 * catalogue** (`self::synchronizeByProduct()`, qui voit un canal s'ouvrir ou se fermer).
	 * Les deux appellent donc ici. Une tête laissée dans l'autre état afficherait un prix commun qui
	 * n'existe plus, ou descendrait sur sa famille un zéro qu'elle porte encore.
	 */
	public static function synchronizeFamilyPrice(\product\Product $eProductPrincipal): void {

		foreach(self::getFamilyByProduct($eProductPrincipal) as $eOfferFamily) {

			$eOfferFamily['oldPriceSource'] = $eOfferFamily['priceSource'];

			$eProduct = $eOfferFamily['product'];
			$type = $eOfferFamily['type'];

			// holdsFamilyPrice() pose les deux questions d'un coup, le régime et le canal : une tête
			// qui répondrait VRAI sans prix à porter écrirait un zéro sur toute sa famille.
			if($eOfferFamily->holdsFamilyPrice() === FALSE) {

				self::prepareNoPrice($eOfferFamily);

			} else if($eOfferFamily['priceSource'] !== Offer::OFFER) {

				// La tête suit le prix de son contenant : soit elle le suivait déjà, soit elle vient
				// d'en recevoir un — un canal qui s'ouvre, un régime qui devient commun.
				$eOfferFamily['price'] = $eProduct[$type.'Price'];
				$eOfferFamily['priceInitial'] = $eProduct[$type.'PriceInitial'];
				$eOfferFamily['priceSteps'] = $eProduct[$type.'PriceSteps'];

				self::preparePriceSource($eOfferFamily);

			}

			// Sinon la tête porte un prix de catalogue que le producteur a tapé : un geste sur la
			// fiche du contenant ne le lui reprend pas. Elle le redescend seulement sur sa famille,
			// ce dont update() se charge.

			// update() redescend ensuite le prix sur les sous-lignes rattachées quand la tête le
			// tient, et rien quand elle ne le tient plus : celles-là gardent la valeur qu'elles
			// portaient, qui devient la leur.
			self::update($eOfferFamily, self::PRICE_PROPERTIES);

			if($eOfferFamily['priceSource'] === NULL) {
				self::synchronizePriceSource(self::getByFamily($eOfferFamily));
			}

		}

	}

	/**
	 * Un produit qui quitte sa famille emmène ses offres avec lui : elles se détachent et gardent
	 * tout, et ne sortent pas du catalogue. La tête qu'il laisse sans aucune
	 * ligne s'en va.
	 */
	public static function detachByProduct(\product\Product $eProduct, \product\Product $eProductPrincipal): void {

		$cOffer = Offer::model()
			->select(Offer::getSelection())
			->whereProduct($eProduct)
			->whereCatalog('!=', NULL)
			->getCollection();

		self::detach($cOffer->find(fn($eOffer) => $eOffer['variantOf']->notEmpty()));

		foreach($cOffer as $eOffer) {
			self::deleteEmptyFamily($eProductPrincipal, $eOffer['catalog']);
		}

	}

	/**
	 * Retire la tête d'une famille qui n'a plus aucune ligne dans ce catalogue.
	 *
	 * Rien à recalculer chez les autres : une tête sans ligne n'en rattache aucune.
	 */
	private static function deleteEmptyFamily(\product\Product $eProductPrincipal, Catalog $eCatalog): void {

		$variantIds = new \product\ProductModel()
			->select('id')
			->whereVariantOf($eProductPrincipal)
			->getColumn('id');

		if(
			$variantIds !== [] and
			Offer::model()
				->whereCatalog($eCatalog)
				->whereProduct('IN', $variantIds)
				->exists()
		) {
			return;
		}

		$eOfferFamily = Offer::model()
			->select(Offer::getSelection())
			->whereCatalog($eCatalog)
			->whereProduct($eProductPrincipal)
			->get();

		if($eOfferFamily->notEmpty()) {
			self::doDelete($eOfferFamily);
		}

	}

	public static function deleteCollection(\Collection $cOffer): void {

		foreach($cOffer as $eOffer) {
			self::delete($eOffer);
		}

	}

	public static function getClone(Offer $eOffer): Offer {

		$propertiesExclude = [
			'id', 'createdAt'
		];

		$propertiesKeep = array_diff(
			Offer::model()->getProperties(),
			$propertiesExclude
		);

		$eOffer->expects($propertiesKeep);

		return new Offer($eOffer->extracts($propertiesKeep));

	}

	public static function getOfferByProduct(\shop\Date $eDate, \product\Product $eProduct): Offer {

		return Offer::model()
			->select('id')
			->whereDate($eDate)
			->whereProduct($eProduct)
			->whereCatalog(NULL)
			->get();

	}

	public static function getCatalogByProduct(array $catalogs, \product\Product $eProduct): Catalog {

		$eCatalog = Offer::model()
			->whereCatalog('IN', $catalogs)
			->whereProduct($eProduct)
			->getValue('catalog') ?? new Catalog();

		if($eCatalog->notEmpty()) {
			return CatalogLib::getById($eCatalog);
		} else {
			return $eCatalog;
		}

	}

	public static function associateItems(\selling\Sale $e, ?array $catalogs): void {

		$eDate = $e['shopDate'];

		if($eDate->empty()) {
			throw new \UnsupportedException();
		}

		$cItem = \selling\Item::model()
			->select('id', 'product')
			->whereSale($e)
			->whereIngredientOf(NULL)
			->whereProduct('!=', NULL)
			->getCollection();

		if($cItem->empty()) {
			return;
		}

		$cProduct = $cItem->getColumnCollection('product');

		if($catalogs) {

			$cItemNotFound = new \Collection();

			$cOffer = Offer::model()
				->select('id', 'product')
				->whereCatalog('IN', $catalogs)
				->whereProduct('IN', $cProduct)
				->getCollection(index: 'product');

			foreach($cItem as $eItem) {

				$eCatalog = $cOffer[$eItem['product']['id']]['catalog'] ?? new Catalog();

				if($eCatalog->notEmpty()) {

					\selling\Item::model()->update($eItem, [
						'catalog' => $eCatalog,
						'offer' => new Offer()
					]);

				} else {
					$cItemNotFound[] = $eItem;
				}

			}

		} else {
			$cItemNotFound = $cItem;
		}

		$cOffer = Offer::model()
			->select('id', 'product')
			->whereDate($eDate)
			->whereProduct('IN', $cProduct)
			->whereCatalog(NULL)
			->getCollection(index: 'product');

		foreach($cItemNotFound as $eItem) {

			$eOffer = $cOffer[$eItem['product']['id']] ?? new Offer();

			\selling\Item::model()->update($eItem, [
				'catalog' => new Catalog(),
				'offer' => $eOffer
			]);

		}

	}

	public static function getReallyAvailable(Offer $eOffer, \product\Product $eProduct, \Collection $cItem, \shop\Date $eDate = new \shop\Date()): array {

		$eOffer->expects([
			'catalog', 'product',
			'available'
		]);

		$eProduct->expects(['id']);

		$offerAvailable = $eOffer->getAvailable();

		if($cItem->notEmpty()) {
			$eItem = $cItem->find(fn($eItem) => $eProduct->is($eItem['product']), limit: 1);
			$number = $eItem->empty() ? 0 : $eItem['number'];
		} else {
			$number = 0;
		}

		if($offerAvailable !== NULL) {
			$displayAvailable = round($number + $offerAvailable, 4);
		}  else {
			$displayAvailable = NULL;
		}

		if($eOffer['limitMax'] !== NULL) {

			if($displayAvailable === NULL) {
				$orderAvailable = $eOffer['limitMax'];
			} else {
				$orderAvailable = min($eOffer['limitMax'], $displayAvailable);
			}

			$orderAvailable = round($orderAvailable, 4);

		} else {
			$orderAvailable = $displayAvailable;
		}

		// Le délai de préparation ferme l'ajout, il ne retire rien : ce qui est déjà commandé reste
		// commandable, à la baisse comme au retrait, et rien de plus ne s'ajoute. C'est la borne que
		// `limitMax` pose déjà, avec une valeur qui change dans le temps au lieu d'être saisie.
		//
		// La livraison est facultative parce que tous les appelants n'en regardent pas une : une
		// offre lue par catalogue n'a aucune fermeture à respecter, et c'est la réponse juste.
		if(
			$eDate->notEmpty() and
			$eOffer->isPreparationClosed($eDate)
		) {
			$orderAvailable = ($orderAvailable === NULL) ? $number : min($orderAvailable, $number);
		}

		return [
			'display' => $displayAvailable,
			'order' => $orderAvailable,
			'ordered' => $number
		];

	}

	public static function addAvailable(\Collection $cItem): void {
		self::setAvailable($cItem, '+');
	}

	public static function removeAvailable(\Collection $cItem): void {
		self::setAvailable($cItem, '-');
	}

	private static function setAvailable(\Collection $cItem, string $sign): void {

		$cItem->expects([
			'catalog', 'structure', 'product', 'offer', 'sale', 'structure',
			'number', 'packaging'
		]);

		foreach($cItem as $eItem) {

			if($eItem['product']->empty()) {
				continue;
			}

			if($eItem['catalog']->notEmpty()) {

				$eCatalog = $eItem['catalog'];
				$eCatalog->expects(['availability']);

				switch($eCatalog['availability']) {

					case Catalog::CUSTOM :

						Offer::model()
							->whereAvailable('!=', NULL)
							->whereCatalog($eItem['catalog'])
							->whereProduct($eItem['product'])
							->update([
								'available' => new \Sql('available '.$sign.' '.$eItem['number'])
							]);

						break;

					case Catalog::STOCK :

						$eProduct = $eItem['product'];

						if($eProduct['stock'] !== NULL) {

							$eStock = new \product\Stock();

							$eProduct['structure'] = $eItem['structure'];

							if($eItem['packaging'] !== NULL) {
								$number = $eItem['number'] * $eItem['packaging'];
							} else {
								$number = $eItem['number'];
							}

							$fw = new \FailWatch();

							\selling\StockSale::model()->beginTransaction();

								match($sign) {
									'+' => \product\StockLib::increment($eProduct, $number, $eStock),
									'-' => \product\StockLib::decrement($eProduct, $number, $eStock),
								};

								// Une quantité nulle ou un solde refusé n'écrit aucun mouvement, et n'a donc aucune vente à rattacher.
								if($eStock->notEmpty()) {

									\selling\StockSaleLib::create(new \selling\StockSale([
										'structure' => $eItem['structure'],
										'stock' => $eStock,
										'sale' => $eItem['sale']
									]));

								}

							\selling\StockSale::model()->commit();

							$fw->validate();

						}

						break;

				}

			} else if($eItem['offer']->notEmpty()) {

				Offer::model()
					->whereAvailable('!=', NULL)
					->update($eItem['offer'], [
						'available' => new \Sql('available '.$sign.' '.$eItem['number'])
					]);

			}

		}

	}

	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		foreach(['limitCustomers', 'excludeCustomers'] as $property) {

			$cOffer = Offer::model()
				->select(['id', $property])
				->whereStructure($eCustomerFrom['structure'])
				->where(new \Sql('JSON_CONTAINS('.$property.', "'.$eCustomerFrom['id'].'")'))
				->getCollection();

			foreach($cOffer as $eOffer) {

				$customers = array_values(array_unique(array_map(
					fn($customer) => ($customer === $eCustomerFrom['id']) ? $eCustomerTo['id'] : $customer,
					$eOffer[$property]
				)));

				Offer::model()->update($eOffer, [$property => $customers]);

			}

		}

	}

	/**
	 * Retire une boutique des deux listes d'offres qui la nomment.
	 *
	 * Appelée par `ShopLib::delete()`. Sans elle, une liste d'autorisation garderait l'identifiant
	 * d'une boutique disparue et continuerait d'exclure toutes les autres.
	 */
	public static function dissociateShop(\shop\Shop $eShop): void {

		$eShop->expects(['id', 'structure']);

		// Une boutique partagée montre les catalogues de plusieurs structures : les offres qui la
		// nomment ne sont donc pas toutes celles de la sienne. Sans cette liste, la requête serait
		// soit incomplète, soit non bornée et balaierait toute la table.
		$structures = array_merge(
			[$eShop['structure']['id']],
			\shop\Range::model()->whereShop($eShop)->getColumn('structure')->getIds()
		);

		foreach(['limitShops', 'excludeShops'] as $property) {

			// Une écriture de masse garde un tableau de valeurs : `update()` sur un élément porteur
			// d'un id ajouterait `AND id = <id>` et ne toucherait qu'une ligne.
			Offer::model()
				->whereStructure('IN', $structures)
				->where('JSON_CONTAINS('.Offer::model()->field($property).', \''.$eShop['id'].'\')')
				->update([
					$property => new \Sql(Offer::model()->pdo()->api->jsonRemove($property, $eShop['id']))
				]);

		}

	}

	public static function update(Offer $e, array $properties): void {

		if(array_delete($properties, 'priceDiscount')) {
			$properties[] = 'priceInitial';
		}

		array_delete($properties, 'priceInput');

		$hasVariantsList = array_delete($properties, 'variantsList');

		Offer::model()->beginTransaction();

			if(
				in_array('priceSource', $properties) and
				$e['priceSource'] !== $e['oldPriceSource'] and
				$e['priceSource'] === Offer::PRODUCT
			) {

				$eProduct = $e['product'];

				\product\Product::model()
					->select($e['type'].'Price', $e['type'].'PriceInitial', $e['type'].'PriceSteps')
					->get($eProduct);

				if($eProduct[$e['type'].'Price'] !== NULL) {

					$e['price'] = $eProduct[$e['type'].'Price'];
					$e['priceInitial'] = $eProduct[$e['type'].'PriceInitial'];
					$e['priceSteps'] = $eProduct[$e['type'].'PriceSteps'];

					$properties[] = 'price';
					$properties[] = 'priceInitial';
					$properties[] = 'priceSteps';

				} else {

					// Le produit n'a pas de prix sur ce canal : le verrou ne peut pas se refermer,
					// et il ne reste peut-être plus rien à écrire. Sortir d'ici par `return`
					// laisserait le compteur de transaction à 1 pour le reste de la requête et
					// perdrait tout ce que l'appelant écrit ensuite — mesuré sur la synchronisation
					// des prix d'un catalogue.
					array_delete($properties, 'priceSource');

				}

			}

			if($properties !== []) {
				parent::update($e, $properties);
			}

			if($e->isFamily()) {

				$propertiesPropagated = array_values(array_intersect($properties, self::getFamilyProperties($e)));

				// L'interrupteur « En vente » de la tête sort ou remet toute la famille. C'est un
				// geste explicite du producteur, et non une valeur qui redescend à chaque
				// enregistrement : `status` reste hors de FAMILY_PROPERTIES pour qu'une variante
				// puisse rester éteinte seule, et ne cascade que par ce chemin.
				if(in_array('status', $properties)) {
					$propertiesPropagated[] = 'status';
				}

				if($propertiesPropagated !== []) {
					self::propagateFamily($e, $propertiesPropagated);
				}

			} else if(in_array('variantOf', $properties) and $e['variantOf']->notEmpty()) {

				// La sous-ligne qui vient de prendre sa tête reprend tout ce que sa famille tient,
				// sans quoi elle afficherait « = » en valant autre chose. La tête est relue :
				// getFamilyProperties() interroge le régime et le canal de son contenant, que
				// l'élément posé par l'appelant ne porte pas nécessairement.
				$eOfferFamily = self::getById($e['variantOf']['id']);

				self::propagateFamily($eOfferFamily, self::getFamilyProperties($eOfferFamily), $e);

			}

		Offer::model()->commit();

		// Après le commit et non dedans : updateVariants() construit les lignes qui entrent, et un
		// refus de build() lève une FailAction qu'aucun rollBackEverything() ne rattrape.
		if($hasVariantsList) {
			self::updateVariants($e, $e['variantsList']);
		}

	}

}
?>
