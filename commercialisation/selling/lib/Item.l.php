<?php
namespace selling;

class ItemLib extends ItemCrud {

	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		return function(Item $e) use($origin) {

			$e->expects(['sale']);

			$properties = [
				'product', 'nature', 'organic', 'qualities', 'name', 'packaging', 'locked', 'unit',
				'unitPrice', ($origin === 'api') ? 'unitPriceInitial' : 'unitPriceDiscount',
				'number', 'price', 'vatRate'
			];

			// La base de saisie, puis le taux auquel elle convertit, avant le cadenas qu'elle impose et les prix
			if($origin !== 'api') {
				array_delete($properties, 'vatRate');
				array_splice($properties, array_search('locked', $properties), 0, ['unitPriceInput', 'vatRate']);
			}

			if($e['sale']->isMarketSale()) {
				$properties[] = 'parent';
			}

			// Le formulaire d'ajout propose le compte en comptabilité, hors livre des recettes (`ItemUi::create()`), sur
			// une vente qui en porte (`acceptWriteAccounting()`, comme `update()`). La création par l'API garde son
			// contrat publié : le compte s'y pose en modification
			if(
				$origin !== 'api' and
				$e['structure']->hasAccounting() and
				$e->acceptWriteAccounting() and
				$e->acceptUpdateAccounting()
			) {
				$properties[] = 'accountNumber';
			}

			return $properties;

		};

	}

	/**
	 * Ce qu'un caissier saisit sur une ligne de caisse : une quantité, parfois un prix. Tout le reste —
	 * nom, produit, TVA, unité — est repris de l'article du marché par Item::fillFromItem(), et n'a donc
	 * pas à être construit. Partagé par le web (checkNewItems()) et par l'API.
	 */
	public static function getPropertiesCreateMarketSale(?string $origin = NULL): array {

		$properties = [
			'locked', 'number', 'unitPrice',
			($origin === 'api') ? 'unitPriceInitial' : 'unitPriceDiscount',
			'price', 'packaging'
		];

		// La base de saisie, avant le cadenas qu'elle impose et les prix
		if($origin !== 'api') {
			array_unshift($properties, 'unitPriceInput');
		}

		return $properties;

	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {
		return function(Item $e) use($origin) {

			$e->expects([
				'sale' => ['hasVat']
			]);

			$properties = ['name', 'additional'];

			// La base de saisie, puis le taux auquel elle convertit, avant le cadenas qu'elle impose et les prix
			if($origin !== 'api') {
				$properties[] = 'unitPriceInput';
			}

			if($e['sale']['hasVat']) {
				$properties[] = 'vatRate';
			}

			$properties[] = 'locked';

			if($e['nature'] === Item::GOOD) {
				$properties = array_merge($properties, ['origin', 'organic', 'qualities', 'packaging']);
			}

			$properties = array_merge($properties, [
				'number', 'unitPrice',
				($origin === 'api') ? 'unitPriceInitial' : 'unitPriceDiscount',
				'price'
			]);

			$properties[] = 'vatCode';

			// Au livre des recettes, le formulaire ne porte pas le compte et ne doit pas effacer celui déjà posé.
			// L'API garde sa liste, et l'étape `cashReceipts` y refuse un changement. Une composition n'a pas de compte
			// (`acceptWriteAccounting()`), que `update()` refuserait
			if(
				$e['structure']->hasAccounting() and
				$e->acceptWriteAccounting() and
				($origin === 'api' or $e->acceptUpdateAccounting())
			) {
				$properties[] = 'accountNumber';
			}

			return $properties;

		};
	}

	/**
	 * Les lignes d'une vente, sans les ingrédients d'une composition : ceux-ci n'existent que sous
	 * leur ligne parente, comme dans getBySales(), où delegateByIngredientOf() les range.
	 */
	public static function delegateBySale(): ItemModel {

		return Item::model()
			->select(Item::getSelection() + [
				'cItemIngredient' => self::delegateByIngredientOf()
			])
			->whereIngredientOf(NULL)
			->sort(['id' => SORT_ASC])
			->delegateCollection('sale', 'id');

	}

	/**
	 * Une page des articles des ventes des producteurs sous une commande collective, avec leur nombre, hors des
	 * ingrédients d'une composition, qui restent sous l'article qui les porte (`sharedSale/{id}/itemsList`). Comme
	 * les ventes (`SaleLib::getPageBySharedParent()`), la page se borne à la commande.
	 *
	 * @return array{int, \Collection}
	 */
	public static function getPageBySharedParent(Sale $eSaleShared, ?string $preparationStatus, int $position, int $number): array {

		return self::getPage(fn() => new SaleModel()
			->select('id')
			->whereProfile(Sale::SALE)
			->whereSharedParent($eSaleShared)
			->wherePreparationStatus($preparationStatus, if: $preparationStatus !== NULL), $position, $number);

	}

	/**
	 * Comme `getPageBySharedParent()`, pour les articles des ventes d'une date de boutique (`shopDate/{id}/itemsList`).
	 *
	 * @return array{int, \Collection}
	 */
	public static function getPageByShopDate(\shop\Date $eDate, ?string $preparationStatus, int $position, int $number): array {

		return self::getPage(fn() => SaleLib::getModelByShopDate($eDate, $preparationStatus)->select('id'), $position, $number);

	}

	/**
	 * Le nombre des articles des ventes que rend `$mSale` et la page demandée, triée par identifiant, chacun avec ses
	 * ingrédients. `$mSale` rend une requête neuve à chaque appel, chaque requête d'articles la citant.
	 *
	 * @return array{int, \Collection}
	 */
	private static function getPage(\Closure $mSale, int $position, int $number): array {

		$mItem = fn() => new ItemModel()
			->whereProfile(Item::SALE)
			->whereSale('IN', $mSale()->getSql())
			->whereIngredientOf(NULL);

		return [
			$mItem()->count(),
			$mItem()
				->select(Item::getSelection() + ['cItemIngredient' => self::delegateByIngredientOf()])
				->sort(['id' => SORT_ASC])
				->getCollection($position, $number)
		];

	}

	public static function delegateByIngredientOf(): ItemModel {

		// Un ingrédient se décrit comme une ligne de vente : la structure et l'unité y sortent avec leurs
		// libellés, que lit l'API quand le panier vient d'un autre producteur (sharedSale/{id}/itemsList)
		return new ItemModel()
			->select(ItemElement::getSelection() + [
				'structure' => ['name'],
				'unit' => \product\Unit::getSelection(),
			])
			->sort([
				'name' => SORT_ASC,
				'id' => SORT_ASC
			])
			->delegateCollection('ingredientOf', 'id');

	}

	public static function getProductsBySales(\structure\Structure $eStructure, \Collection $cSale, ?string $display = NULL): \Collection {

		AnalyzeLib::filterItemComposition($eStructure, display: $display);

		$ccItem = Item::model()
			->select([
				'sale' => ['document'],
				'product' => \product\ProductElement::getSelection() + ['variantOf' => ['name']],
				'customer' => ['type', 'name'],
				'packaging', 'number',
				'unit' => \product\Unit::getSelection(),
				'containsComposition' => new \Sql('composition IS NOT NULL', 'bool'),
				'containsIngredient' => new \Sql('ingredientOf IS NOT NULL', 'bool')
			])
			->join(\product\Product::model(), 'm2.id = m1.product')
			->where('sale', 'IN', $cSale)
			->sort('sale')
			->getCollection(NULL, NULL, ['product', NULL]);

		$ccItem->sort(function(\Collection $c1, \Collection $c2) {
			return \L::getCollator()->compare(
				$c1->first()['product']->getName(withPrincipal: TRUE),
				$c2->first()['product']->getName(withPrincipal: TRUE)
			);
		});

		$ccItem->map(fn($cItem) => $cItem->sort(['customer' => ['name']]));

		return $ccItem;

	}

	public static function existsByUnit(\product\Unit $eUnit): bool {

		return Item::model()
			->whereStructure($eUnit['structure'])
			->whereUnit($eUnit)
			->exists();

	}

	public static function containsProductIngredient(\product\Product $eProduct): bool {

		return Item::model()
			->whereProduct($eProduct)
			->whereIngredientOf('!=', NULL)
			->exists();

	}

	public static function containsProductsIngredient(\Collection $cProduct): bool {

		return Item::model()
			->whereProduct('IN', $cProduct)
			->whereIngredientOf('!=', NULL)
			->exists();

	}

	public static function getBySaleForDocument(Sale $e, string $type): \Collection {

		if($type === Pdf::DELIVERY_NOTE) {
			Item::model()->whereNature(Item::GOOD);
		}

		return self::getBySales(new \Collection([$e]));

	}

	/**
	 * Une ligne tirée d'un produit prend le taux que porte le produit aujourd'hui, et non celui de la vente copiée : une
	 * vente se duplique souvent de proche en proche, et le taux d'une seule vente se serait recopié sans fin après un
	 * changement de taux du produit ou de redevabilité de la structure. Une ligne sans produit n'a que son propre taux.
	 */
	public static function getBySaleForDuplicate(Sale $e): \Collection {

		$cItem = self::getBySales(new \Collection([$e]))
			->filter(fn($eItem) => (
				$eItem['product']->empty() or
				$eItem['product']->isManipulable()
			))
			->setColumn('grid', new Grid());

		foreach($cItem as $eItem) {

			if($eItem['product']->notEmpty()) {
				$eItem['vatRate'] = \product\ProductSetting::getVatRate($e['structure'], $eItem['product']['vat']);
			}

		}

		return $cItem;

	}

	/** Si la vente porte un panier personnalisé, que sa copie ne reprend pas (`SaleLib::duplicate()`). */
	public static function hasCustomized(Sale $e): bool {

		return Item::model()
			->whereSale($e)
			->whereCustomized(TRUE)
			->exists();

	}

	public static function getBySaleForCreditNote(Sale $e): \Collection {
		return self::getBySales(new \Collection([$e]))
			->filter(fn($eItem) => (
				($eItem['product']->empty() or $eItem['product']->isManipulable()) and
				$eItem['price'] > 0
			))
			->setColumn('grid', new Grid());
	}

	public static function getBySalesForSummary(\structure\Structure $eStructure, \Collection $cSale): \Collection {

		AnalyzeLib::filterItemComposition($eStructure);

		$ccItem = Item::model()
			->select(Item::getSelection() + [
				'customer' => ['type', 'name']
			])
			->where('sale', 'IN', $cSale)
			->sort('sale')
			->getCollection(NULL, NULL, ['sale', NULL]);

		$ccItem->sort(function(\Collection $c1, \Collection $c2) {
			return \L::getCollator()->compare(
				$c1->first()['customer']->empty() ? '' : $c1->first()['customer']->getName(),
				$c2->first()['customer']->empty() ? '' : $c2->first()['customer']->getName()
			);
		});

		$ccItem->map(fn($cItem) => $cItem->sort(['product' => ['name']]));

		return $ccItem;

	}

	public static function getAllBySalesForFec(\Collection $cSale): \Collection {

		if($cSale->empty()) {
			return new \Collection();
		}

		return Item::model()
			->select([
				'id', 'sale', 'structure', 'price', 'netPriceExcludingVat', 'vatRate', 'accountNumber', 'type', 'deliveredAt',
				'product' => ['id', 'proAccountNumber', 'privateAccountNumber', 'profile', 'variantOf' => ['proAccountNumber', 'privateAccountNumber']]
			])
			->whereSale('IN', $cSale)
			->whereIngredientOf(NULL)
			->getCollection(NULL, NULL, ['sale', NULL]);

	}


	private static function applyBySales(\Collection $cSale, bool $withIngredients): ItemModel {

		return Item::model()
			->whereSale('IN', $cSale)
			->whereIngredientOf(NULL, if: $withIngredients === FALSE)
			->sort([
				new \Sql('ingredientOf IS NOT NULL'),
				new \Sql('nature = "'.Item::SILENT.'"'),
				'name' => SORT_ASC,
				'id' => SORT_ASC
			]);

	}

	/**
	 * Avec les ingrédients, $index ne peut être que le nom d'une propriété.
	 */
	public static function getBySales(\Collection $cSale, bool $withIngredients = FALSE, bool $public = FALSE, mixed $index = NULL): \Collection {

		// Les ingrédients se rangent sous leur ligne avant d'indexer : indexés avec elles, un ingrédient
		// remplacerait la ligne principale de même produit sous la même clé
		if($withIngredients) {

			$cItem = self::applyBySales($cSale, TRUE)
				->select(Item::getSelection())
				->getCollection();

			$cItem = self::fillIngredients($cItem, $public);
			self::fillOverpaidFrozen($cItem, $cSale);

			if($index === NULL) {
				return $cItem;
			}

			// Une ligne par clé, comme getCollection() : reindex() regrouperait les lignes en collections
			$cItemIndexed = new \Collection();

			foreach($cItem as $eItem) {
				$key = ($eItem[$index] instanceof \Element) ? ($eItem[$index]->empty() ? '' : $eItem[$index]['id']) : $eItem[$index];
				$cItemIndexed[$key] = $eItem;
			}

			return $cItemIndexed;

		} else {

			$cItem = self::applyBySales($cSale, FALSE)
				->select(Item::getSelection())
				->getCollection(NULL, NULL, $index);

			// Un index en liste range les lignes en collections imbriquées, un niveau par clé
			self::fillOverpaidFrozen($cItem, $cSale, is_array($index) ? count($index) : 1);

			return $cItem;

		}

	}

	/**
	 * Chaque ligne porte sa propre copie de la vente, et `Item::acceptWrite()` demande à chacune si le choix du
	 * trop-perçu est en comptabilité : la réponse se lit une fois par vente et se pose sur toutes ses copies.
	 */
	private static function fillOverpaidFrozen(\Collection $cItem, \Collection $cSale, int $depth = 1): void {

		$frozen = [];

		$cItem->map(function(Item $eItem) use($cSale, &$frozen) {

			$eSale = $eItem['sale'];

			if($eSale['overpaidAllocation'] === NULL) {
				return;
			}

			// Sur la vente de l'appelant, qui garde la réponse pour sa fiche (`OverpaidLib::hasPaymentAccounted()`)
			$frozen[$eSale['id']] ??= \payment\OverpaidLib::hasPaymentAccounted($cSale->find(fn(Sale $eSaleCaller) => $eSaleCaller->is($eSale), limit: 1, clone: FALSE, default: $eSale));
			$eSale['overpaidFrozen'] = $frozen[$eSale['id']];

		}, depth: $depth);

	}

	public static function fillIngredients(\Collection $cItem, bool $public = FALSE): \Collection {

		if($cItem->empty()) {
			return $cItem;
		}

		$cItemIngredient = new \Collection();
		$cItemMain = new \Collection();

		foreach($cItem as $key => $eItem) {

			if($eItem['ingredientOf']->empty()) {

				$cItemMain[$key] = $eItem;
				// Vrai sur la ligne qui montre ses ingrédients, dont une AMAP peut encore taire les quantités à l'adhérent (`\amap\DistributionHolderLib::fillCompositionQuantitiesBySale()`)
				$cItemMain[$key]['compositionQuantities'] = FALSE;

				if($eItem['composition']->notEmpty()) {

					if($public === FALSE or $eItem['product']['compositionVisibility'] === \product\Product::PUBLIC) {
						$cItemIngredient[$eItem['id']] = new \Collection();
						$cItemMain[$key]['cItemIngredient'] = $cItemIngredient[$eItem['id']];
						$cItemMain[$key]['compositionQuantities'] = TRUE;
					} else {
						$cItemMain[$key]['composition'] = new Sale();
					}

				}

			} else {

				if($cItemIngredient->offsetExists($eItem['ingredientOf']['id'])) {
					$cItemIngredient[$eItem['ingredientOf']['id']][] = $eItem;
				}
			}

		}

		return $cItemMain;

	}

	public static function getBySale(Sale $e, bool $withIngredients = FALSE, bool $public = FALSE, mixed $index = NULL): \Collection {
		return self::getBySales(new \Collection([$e]), $withIngredients, $public, $index);
	}

	/**
	 * Les lignes que le client ne mène pas seul : celles que le producteur contrôle, et celles d'une
	 * souscription, quel que soit leur contrôle. Indexées par identifiant : deux souscriptions du même
	 * produit portent deux lignes, et une ligne libre du même produit peut s'y ajouter.
	 */
	public static function getControlledBySales(\Collection $cSale): \Collection {

		if($cSale->empty()) {
			return new \Collection();
		}

		return Item::model()
			->select(['id', 'sale', 'product', 'subscription', 'name', 'number', 'unitPrice', 'unitPriceInitial', 'customerControl'])
			->whereSale('IN', $cSale)
			->or(
				fn() => $this->whereCustomerControl('!=', Item::FREE),
				fn() => $this->whereSubscription('!=', NULL)
			)
			->whereIngredientOf(NULL)
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Seul point de passage pour `cItemMarket` côté rendu de caisse (`MarketUi::displaySale()`
	 * et ses vues) : `applyMarketFamilyGrouping()` y est appliqué une fois pour toutes, plutôt que
	 * laissé à la charge de chaque appelant — un appelant qui l'oublierait romprait `familyCount`
	 * sur chaque élément (`MarketUi::displaySaleItems()`).
	 */
	public static function getBySaleForMarketDisplay(Sale $e): \Collection {

		// Les unités de la ligne et celles de son produit se lisent en une seule requête : chaque sous-sélection
		// `unit` en lancerait une, sur des unités le plus souvent identiques, à chaque rendu de la caisse
		$properties = Item::getSelection();
		unset($properties['unit'], $properties['product']['unit']);

		$cItemMarket = self::applyBySales(new \Collection([$e]), FALSE)
			->select($properties)
			->getCollection();

		$cUnit = new \Collection();

		foreach($cItemMarket as $eItem) {

			$cUnit[] = $eItem['unit'];

			if($eItem['product']->notEmpty()) {
				$cUnit[] = $eItem['product']['unit'];
			}

		}

		\product\Unit::model()
			->select(\product\Unit::getSelection())
			->get($cUnit);

		self::applyMarketFamilyGrouping($cItemMarket);

		return $cItemMarket;

	}

	public static function countBySale(Sale $e): int {

		return Item::model()
			->whereSale($e)
			->whereIngredientOf(NULL)
			->count();

	}

	/**
	 * Retire des articles vendus de la structure les numéros de compte que `$classesKept` ne contient
	 * pas, à la réinitialisation de la comptabilité (`ResetLib::reset()`) : le plan qui les portait est
	 * effacé. Écriture de masse en tableau : le geste retire une valeur de fiche, sans rien changer
	 * d'autre à l'article ni à sa vente.
	 *
	 * Les articles se lisent d'abord, puis s'écrivent par leur id : un `UPDATE` verrouille jusqu'au commit
	 * chaque ligne qu'il parcourt, et MySQL ne lui choisit pas le plan qu'il choisit au `SELECT` du même
	 * critère. Écrire par id borne le verrou aux articles retirés, quel que soit le plan, et la table porte
	 * les articles de toutes les structures.
	 */
	public static function removeAccountNumbers(\structure\Structure $eStructure, array $classesKept): void {

		$ids = Item::model()
			->whereStructure($eStructure)
			->whereAccountNumber('NOT IN', $classesKept)
			->getColumn('id');

		Item::model()
			->whereId('IN', $ids)
			->update(['accountNumber' => NULL]);

	}


	public static function getSalesByProduct(\product\Product $eProduct): \Collection {
		return self::getByProduct($eProduct, [Item::SALE, Item::SALE_MARKET]);
	}

	public static function getPurchasesByProduct(\product\Product $eProduct): \Collection {
		return self::getByProduct($eProduct, [Item::PURCHASE]);
	}

	// La fiche d'un principal montre les articles de toute la famille : l'axe
	// d'agrégation productVariantOf, jamais la ligne du principal, qui ne se
	// vend pas.
	public static function getSalesByProductVariantOf(\product\Product $eProductPrincipal): \Collection {
		return self::getByProduct($eProductPrincipal, [Item::SALE, Item::SALE_MARKET], family: TRUE);
	}

	public static function getPurchasesByProductVariantOf(\product\Product $eProductPrincipal): \Collection {
		return self::getByProduct($eProductPrincipal, [Item::PURCHASE], family: TRUE);
	}

	protected static function getByProduct(\product\Product $eProduct, array $profiles, bool $family = FALSE): \Collection {

		if($eProduct->isComposed() === FALSE) {
			AnalyzeLib::filterItemComposition($eProduct['structure']);
		}

		return Item::model()
			->select([
				'sale' => SaleElement::getSelection(),
				'customer' => ['type', 'name'],
				'quantity' => new \Sql('IF(packaging IS NULL, 1, packaging) * number', 'float'),
				'unit' => \product\Unit::getSelection(),
				'unitPrice',
				'price',
				'deliveredAt'
			])
			->join(Sale::model(), 'm2.id = m1.sale')
			->whereProduct($eProduct, if: $family === FALSE)
			->whereProductVariantOf($eProduct, if: $family)
			->where('m1.profile', 'IN', $profiles)
			->sort(['m1.deliveredAt' => SORT_DESC])
			->getCollection(0, 50);

	}

	public static function getSummaryByDate(\structure\Structure $eStructure, \shop\Date $eDate): \Collection {

		$cItem = Item::model()
			->select([
				'name', 'organic',
				// JSON_ARRAYAGG et non GROUP_CONCAT, que `group_concat_max_len` coupe sans erreur à 1 024 octets, soit
				// une centaine d'articles : ceux d'au-delà manqueraient à la répartition (`fillSummaryDistribution()`)
				'items' => new \Sql('JSON_ARRAYAGG(id)'),
				'unit' => \product\Unit::getSelection(),
				'price' => new \Sql('SUM(price)', 'float'),
				'number' => new \Sql('SUM(number)', 'float'),
				'packaging',
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
				'product' => [
					'vignette',
					'structure' => ['name'],
					'profile',
					'variantOf' => ['name'],
				],
				'composition',
				'containsComposition' => new \Sql('SUM(composition IS NOT NULL) > 0', 'bool'),
				'containsIngredient' => new \Sql('SUM(ingredientOf IS NOT NULL) > 0', 'bool'),
				'cItemIngredient' => new ItemModel()
					->select(Item::getSelection())
					->sort([
						'name' => SORT_ASC,
						'id' => SORT_ASC
					])
					->delegateCollection('sale', propertyParent: 'composition')
			])
			->whereStructure($eStructure, if: $eStructure->notEmpty())
			->whereStatus('IN', [Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED])
			->whereProfile('IN', [Sale::SALE, Sale::MARKET])
			->whereShopDate($eDate)
			->group(['product', 'composition', 'name', 'unit', 'packaging', 'organic'])
			->sort('name')
			->getCollection();

		$cItem->setColumn('deliveredAt', $eDate['deliveryDate']);

		self::applyFamilyGrouping($cItem);
		self::fillSummaryCustomized($cItem);

		return $cItem;

	}

	/**
	 * Ce qu'il reste à livrer entre deux jours inclus, cumulé par produit et par unité, le nom du produit en ordre
	 * alphabétique : la synthèse des ventes d'un jour (`selling/item:summary`, `getProductsBySales()`) sur une période,
	 * réduite aux commandes confirmées ou préparées (`$preparationStatus` pour l'un des deux états). L'API externe y
	 * lit `saleItemSummary` (`Item_0_1beta.a.php`).
	 *
	 * Comptent les commandes des boutiques, les ventes directes et les livraisons d'abonnement, sans la souscription.
	 * Un marché n'a pas de commande avant de se tenir : ses lignes sont les produits proposés, que la clôture remplit
	 * de ce qui s'est vendu (`MarketLib`). La commande d'une boutique collective chez qui la tient (`Sale::SHARED`) ne
	 * porte pas les articles des productrices, que chacune lit dans ses propres ventes.
	 *
	 * Deux écarts à la page : un produit vendu dans deux unités donne deux lignes, quand la page les additionne sous
	 * l'unité de la première ; la période se lit sur la date de l'article, que porte l'index, et non sur celle de la vente.
	 * `$composition` ne vient jamais de la vue de l'adhésion (`viewAnalyzeComposition`) : sous un jeton, le cumul
	 * dépendrait sinon d'un réglage d'écran de la personne qui l'a autorisé.
	 */
	public static function getSummaryBetween(\structure\Structure $eStructure, string $dateFrom, string $dateTo, ?string $preparationStatus, ?string $type, string $composition): \Collection {

		$mItem = Item::model();

		AnalyzeLib::filterItemComposition($eStructure, $mItem, $composition);

		$cItem = $mItem
			->select([
				'product' => \product\ProductElement::getSelection() + ['variantOf' => ['name']],
				'unit' => \product\Unit::getSelection(),
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
			])
			->whereStructure($eStructure)
			->whereStatus('IN', ($preparationStatus === NULL) ? [Sale::CONFIRMED, Sale::PREPARED] : [$preparationStatus])
			->whereDeliveredAt('BETWEEN', [$dateFrom, $dateTo])
			->whereProfile('IN', [Sale::SALE, Sale::PASS])
			->whereType($type, if: $type !== NULL)
			// Une ligne sans produit du catalogue reste hors du cumul, comme sur la page, qui joint le produit
			->whereProduct('!=', NULL)
			->whereNumber('!=', NULL)
			->where(self::getNotPassSubscriptionSql())
			->group(['product', 'unit'])
			->getCollection();

		$cItem->sort(fn(Item $eItem1, Item $eItem2) => \L::getCollator()->compare(
			$eItem1['product']->getName(withPrincipal: TRUE),
			$eItem2['product']->getName(withPrincipal: TRUE)
		));

		return $cItem;

	}

	public static function extractSummaryBySales(\Collection $cSale): \Collection {

		$cItem = Item::model()
			->select([
				'name', 'organic',
				// JSON_ARRAYAGG et non GROUP_CONCAT, que `group_concat_max_len` coupe sans erreur à 1 024 octets, soit
				// une centaine d'articles : ceux d'au-delà manqueraient à la répartition (`fillSummaryDistribution()`)
				'items' => new \Sql('JSON_ARRAYAGG(id)'),
				'unit' => \product\Unit::getSelection(),
				'price' => new \Sql('SUM(price)', 'float'),
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
				'product' => \product\ProductElement::getSelection() + [
					'variantOf' => ['name'],
				],
				'composition',
				'cItemIngredient' => new ItemModel()
					->select(Item::getSelection())
					->sort([
						'name' => SORT_ASC,
						'id' => SORT_ASC
					])
					->delegateCollection('sale', propertyParent: 'composition')
			])
			->whereSale('IN', $cSale)
			->group(['composition', 'product', 'name', 'unit', 'organic'])
			->sort('name')
			->getCollection();

		self::applyFamilyGrouping($cItem);
		self::fillSummaryCustomized($cItem);

		return $cItem;

	}

	/**
	 * Les paniers personnalisés d'une ligne du récapitulatif, qui regroupe les paniers par produit et composition : sous la
	 * composition commune, `cItemCustomized` rend chacun avec sa vente et son contenu (`PdfUi::getItemCustomized()`).
	 */
	private static function fillSummaryCustomized(\Collection $cItemSummary): void {

		$items = [];

		foreach($cItemSummary as $eItemSummary) {

			$eItemSummary['cItemCustomized'] = new \Collection();

			if($eItemSummary['composition']->notEmpty()) {
				foreach(json_decode($eItemSummary['items'], flags: JSON_THROW_ON_ERROR) as $item) {
					$items[$item] = $eItemSummary;
				}
			}

		}

		if($items === []) {
			return;
		}

		$cItemCustomized = Item::model()
			->select([
				'sale' => ['document', 'customer' => ['name']],
				'cItemIngredient' => self::delegateByIngredientOf()
			] + Item::getSelection())
			->whereId('IN', array_keys($items))
			->whereCustomized(TRUE)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cItemCustomized as $eItem) {
			$items[$eItem['id']]['cItemCustomized'][] = $eItem;
		}

	}

	// Range les variantes d'une même famille à la suite pour le récapitulatif PDF, et pose
	// familyId/familyName/familyCount pour que la Ui sache où poser un intitulé de famille sans
	// jamais recompter elle-même : un principal ne se vend jamais, seule sa présence en
	// variantOf signale la famille de la ligne vendue.
	private static function applyFamilyGrouping(\Collection $cItem): void {

		$collator = \L::getCollator();

		$cItem->sort(fn(Item $eItem1, Item $eItem2) => (
			$collator->compare(self::getSummaryFamilySortKey($eItem1), self::getSummaryFamilySortKey($eItem2)) ?:
			$collator->compare($eItem1['name'], $eItem2['name'])
		));

		$counts = [];

		foreach($cItem as $eItem) {

			if($eItem['product']->notEmpty() and $eItem['product']['variantOf']->notEmpty()) {
				$counts[$eItem['product']['variantOf']['id']] ??= 0;
				$counts[$eItem['product']['variantOf']['id']]++;
			}

		}

		foreach($cItem as $eItem) {

			if($eItem['product']->notEmpty() and $eItem['product']['variantOf']->notEmpty()) {
				$eItem['familyId'] = $eItem['product']['variantOf']['id'];
				$eItem['familyName'] = $eItem['product']['variantOf']['name'];
				$eItem['familyCount'] = $counts[$eItem['familyId']];
			} else {
				$eItem['familyId'] = NULL;
				$eItem['familyName'] = NULL;
				$eItem['familyCount'] = 0;
			}

		}

	}

	private static function getSummaryFamilySortKey(Item $eItem): string {

		return ($eItem['product']->notEmpty() and $eItem['product']['variantOf']->notEmpty()) ? $eItem['product']['variantOf']['name'] : $eItem['name'];

	}

	// L2 arbitrage D : la caisse de marché replie les variantes d'une famille sous une seule
	// tuile. Contrairement à applyFamilyGrouping() (le récapitulatif PDF, qui peut se permettre
	// de trier par famille puisqu'il se lit une fois), ici l'ordre de $cItemMarket n'est jamais
	// changé : une tuile déjà repérée par le producteur ne doit pas se déplacer. Les variantes
	// d'une même famille, même dispersées dans la liste, sont retrouvées via familyMembers et
	// c'est la Ui qui décide, à la première rencontrée, de n'émettre qu'une tuile de famille.
	public static function applyMarketFamilyGrouping(\Collection $cItemMarket): void {

		$members = [];

		foreach($cItemMarket as $eItemMarket) {

			if($eItemMarket['product']->notEmpty() and $eItemMarket['product']['variantOf']->notEmpty()) {
				$familyId = $eItemMarket['product']['variantOf']['id'];
				$members[$familyId] ??= new \Collection();
				$members[$familyId][$eItemMarket['id']] = $eItemMarket;
			}

		}

		foreach($cItemMarket as $eItemMarket) {

			if($eItemMarket['product']->notEmpty() and $eItemMarket['product']['variantOf']->notEmpty()) {

				$familyId = $eItemMarket['product']['variantOf']['id'];

				$eItemMarket['familyId'] = $familyId;
				$eItemMarket['familyName'] = $eItemMarket['product']['variantOf']['name'];
				$eItemMarket['familyCount'] = $members[$familyId]->count();
				$eItemMarket['familyMembers'] = $members[$familyId];

			} else {

				$eItemMarket['familyId'] = NULL;
				$eItemMarket['familyName'] = NULL;
				$eItemMarket['familyCount'] = 0;
				$eItemMarket['familyMembers'] = new \Collection();

			}

		}

	}

	public static function fillSummaryDistribution(\Collection $cSale, \Collection $cItemSummary): void {

		$mapping = [];

		foreach($cItemSummary as $eItemSummary) {

			$eItemSummary['distribution'] = [
				'direct' => [],
				'packaging' => []
			];

			foreach(json_decode($eItemSummary['items'], flags: JSON_THROW_ON_ERROR) as $item) {
				$mapping[$item] = $eItemSummary;
			}

		}

		foreach($cSale as $eSale) {

			foreach($eSale['ccItem'] as $cItem) {

				foreach($cItem as $eItem) {

					$eItemSummary = $mapping[$eItem['id']];

					if($eItem['packaging'] !== NULL) {
						$value = (int)round($eItem['packaging'] * 100);
						$eItemSummary['distribution']['packaging'][$value] ??= 0;
						$eItemSummary['distribution']['packaging'][$value] += $eItem['number'];
					} else {
						$value = (int)round($eItem['number'] * 100);
						$eItemSummary['distribution']['direct'][$value] ??= 0;
						$eItemSummary['distribution']['direct'][$value]++;
					}

				}

			}

		}

	}

	public static function getForPastStock(\structure\Structure $eStructure): \Collection {

		return Item::model()
			->select([
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, number, number * packaging))', 'float'),
				'product',
				'deliveredAt'
			])
			->whereStructure($eStructure)
			->whereNumber('!=', NULL)
			->whereStatus('IN', [Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED])
			->whereProfile('IN', [Sale::MARKET, Sale::SALE, Sale::PASS])
			->where(self::getNotPassSubscriptionSql())
			->whereDeliveredAt('IN', [\Clock::date(), date('Y-m-d', \Clock::shift('yesterday'))])
			->group(['deliveredAt', 'product'])
			->getCollection(index: ['product', 'deliveredAt']);

	}

	public static function getForFutureStock(\structure\Structure $eStructure): \Collection {

		$mItem = Item::model();

		self::applyFutureStock($mItem, $eStructure);

		return $mItem
			// Le stock se retire à la date de livraison, pas au geste de livrer : une vente livrée avant sa date
			// reste à retirer du stock à venir.
			->whereStatus('IN', [Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED])
			->whereDeliveredAt('>', \Clock::date())
			->getCollection(index: 'product');

	}

	/**
	 * Ce qui reste à livrer d'aujourd'hui inclus aux `$days` jours suivants. Une vente livrée du jour, et un
	 * marché clôturé le jour même, sont déjà partis : les compter dirait encore à livrer ce que le client a
	 * reçu, jusqu'à minuit.
	 */
	public static function getForComingDays(\structure\Structure $eStructure, int $days): \Collection {

		$mItem = Item::model();

		self::applyFutureStock($mItem, $eStructure);

		return $mItem
			->whereStatus('IN', [Sale::CONFIRMED, Sale::PREPARED])
			->whereDeliveredAt('BETWEEN', new \Sql($mItem->format(\Clock::date()).' AND '.$mItem->format(date('Y-m-d', \Clock::shift('+'.$days.' days')))))
			->getCollection(index: 'product');

	}

	private static function applyFutureStock(ItemModel $mItem, \structure\Structure $eStructure): void {

		$mItem
			->select([
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, number, number * packaging))', 'float'),
				'product'
			])
			->whereStructure($eStructure)
			->whereProfile('IN', [Sale::MARKET, Sale::SALE, Sale::PASS])
			->where(self::getNotPassSubscriptionSql())
			->group('product');

	}

	/**
	 * Les lignes de la souscription d'un abonnement sortent de ce qui se livre et de ce qui se compte : chaque livraison
	 * porte ses produits dans sa vente, et les compter aussi à la souscription les compterait deux fois. Le produit
	 * d'une offre (`Product::PASS`) ne se vend que par la souscription.
	 */
	public static function getNotPassSubscriptionSql(): string {

		return 'NOT '.new \product\ProductModel()
			->whereId(new \Sql('m1.product'))
			->whereProfile(\product\Product::PASS)
			->existsSql();

	}

	public static function fillSold(Sale $eSale): void {

		$eSale->expects(['structure', 'cProduct']);

		if($eSale['cProduct']->empty()) {
			return;
		}

		$days = max(SellingSetting::SOLD_DAYS);

		$cItem = Item::model()
			->select([
				'product',
				'last' => new \Sql('MAX(deliveredAt)')
			])
			->whereStructure($eSale['structure'])
			->whereDeliveredAt('BETWEEN', new \Sql(Item::model()->format(date('Y-m-d', \Clock::shift('-'.($days - 1).' days'))).' AND '.Item::model()->format(\Clock::date())))
			->whereProfile('IN', [Item::SALE, Item::SALE_MARKET])
			->whereStatus('IN', [Sale::CONFIRMED, Sale::SELLING, Sale::PREPARED, Sale::DELIVERED])
			->whereProduct('!=', NULL)
			->whereSale('!=', $eSale, if: $eSale->exists())
			->group('product')
			->getCollection(index: 'product');

		$today = new \DateTime(\Clock::date());

		foreach($eSale['cProduct'] as $eProduct) {

			if($cItem->offsetExists($eProduct['id'])) {
				$eProduct['soldDays'] = new \DateTime($cItem[$eProduct['id']]['last'])->diff($today)->days;
			} else {
				$eProduct['soldDays'] = NULL;
			}

		}

	}

	public static function checkNewItems(Sale $eSale, array $post): \Collection {

		array_expects($post, ['locked']);

		$cItem = ItemLib::getByIds(array_keys($post['locked']), index: 'id');

		$cItemNew = new \Collection();

		foreach($post['locked'] as $key => $locked) {

			if($cItem->offsetExists($key) === FALSE) {
				continue;
			}

			$eItem = $cItem[$key];
			$type = ($post['type'][$key] ?? NULL);

			// Vérifications de sécurité
			if($type === 'parent') {

				if(
					$eSale->isMarketSale() === FALSE or
					$eItem['sale']['id'] !== $eSale['marketParent']['id']
				) {
					continue;
				}

			} else if($type === 'standalone') {

				if($eItem['sale']['id'] !== $eSale['id']) {
					continue;
				}

			} else {
				continue;
			}

			$eItemNew = new Item([
				'id' => ($type === 'parent') ? NULL : $eItem['id'],
				'parent' => ($type === 'parent') ? $eItem : $eItem['parent'],
				'sale' => $eSale,
				'structure' => $eItem['structure'],
				'customer' => $eSale['customer'],
			]);

			$eItemNew->fillFromItem($eItem);

			// La ligne modifiée remplace l'ancienne (`updateSaleCollection()`), et une ligne de souscription
			// d'AMAP doit le rester : c'est par elle que la vente retrouve son contrat et ses moyens de
			// règlement (`\amap\SaleLib`), et que la génération des ventes de la distribution sait le panier
			// déjà vendu, faute de quoi elle l'ajoute une seconde fois. Une ligne reprise d'une vente parente
			// devient une ligne d'une vente de marché, que l'AMAP ne génère pas.
			// Elle garde aussi sa coche de préparation : corriger la quantité pesée d'un article déjà préparé ne
			// le remet pas à préparer.
			// Un panier personnalisé garde de même sa marque et sa composition, que `createIngredients()` ne relit pas
			// pour lui, et ses ingrédients avec elles (`updateSaleCollection()`).
			if($type === 'standalone') {

				$eItemNew['subscription'] = $eItem['subscription'];
				$eItemNew['prepared'] = $eItem['prepared'];
				$eItemNew['customized'] = $eItem['customized'];

				if($eItem['customized']) {
					$eItemNew['composition'] = $eItem['composition'];
				}

			}

			$eItemNew->buildIndex(self::getPropertiesCreateMarketSale(), $post, $key);

			$cItemNew[] = $eItemNew;

		}

		return $cItemNew;

	}

	public static function createCollection(Sale $eSale, \Collection $c, bool $replace = FALSE, \Collection $cItemKept = new \Collection(), bool $round = TRUE): void {

		if($c->empty()) {
			throw new \Exception('Collection must not be empty');
		}

		$c->map(fn($e) => self::prepareCreate($e));

		Item::model()->beginTransaction();

			if($replace) {
				self::deleteCollection($eSale, self::getReplaced($eSale, $cItemKept));
			}

			foreach($c as $e) {
				self::doCreate($e);
			}

			// `$round` à FALSE garde le total qu'un appareil envoie, sans l'arrondi automatique de la structure
			SaleLib::recalculate($eSale, TRUE, round: $round);

			\catalog\OfferLib::removeAvailable($c);

		Item::model()->commit();

	}

	/**
	 * Ce qu'un remplacement efface : toutes les lignes de la vente, sauf la livraison et les lignes de
	 * `$cItemKept` avec leurs ingrédients.
	 *
	 * ⚠️ `ingredientOf NOT IN (…)` est faux sur une ligne sans parent, `NULL` ne se comparant à rien :
	 * la ligne principale se garde donc par un `OR` explicite.
	 */
	public static function getReplaced(Sale $eSale, \Collection $cItemKept = new \Collection()): \Collection {

		$eProductShipping = \product\ProductLib::getShippingByStructure($eSale['structure']);

		return Item::model()
			->select(Item::getSelection())
			->whereSale($eSale)
			->or(
				fn() => $this->whereProduct('!=', $eProductShipping),
				fn() => $this->whereProduct(NULL),
			)
			->whereId('NOT IN', $cItemKept, if: $cItemKept->notEmpty())
			->or(
				fn() => $this->whereIngredientOf(NULL),
				fn() => $this->whereIngredientOf('NOT IN', $cItemKept),
				if: $cItemKept->notEmpty()
			)
			->getCollection();

	}

	public static function create(Item $e): void {

		self::prepareCreate($e);

		Item::model()->beginTransaction();

		// Un article de caisse s'écrit sous le verrou de sa vente, jugée sur la ligne relue : la clôture du marché a
		// pu l'annuler pendant l'attente, et la vente de l'appelant date d'avant. Rien n'est encore écrit, `commit()`
		// ferme la transaction là où `rollBack()` déferait aussi celle d'un appelant. Sur un avoir, l'origine se verrouille
		// avant la vente, et l'article ne rend pas plus que ce qu'elle a vendu
		if($e['sale']->isMarketSale()) {
			SaleLib::lockCreditNoteOrigin($e['sale']);
		}

		if(
			$e['sale']->isMarketSale() and
			(
				MarketLib::lockSale($e['sale']) === FALSE or
				SaleLib::acceptCreditNoteItems($e['sale'], new \Collection([$e])) === FALSE
			)
		) {
			Item::model()->commit();
			return;
		}

		self::doCreate($e);

		$e['sale']['structure'] = $e['structure'];
		SaleLib::recalculate($e['sale'], TRUE);

		Item::model()->commit();

	}

	private static function doCreate(Item $e): void {

		Item::model()->insert($e);

		$eProduct = $e['product'];

		if(
			$eProduct->notEmpty() and
			$eProduct->isComposed() and
			$e['customized'] === FALSE
		) {
			self::createIngredients($e);
		}

	}

	public static function updateSaleCollection(Sale $eSale, \Collection $cItem): void {

		if($cItem->empty()) {
			return;
		}

		// La même vente pour tout le monde
		$cItem->validateProperty('sale', $eSale);

		// Un panier personnalisé recréé garde ses ingrédients : ils suivent le nombre de paniers au prorata, comme à sa
		// modification (`update()`)
		$cItemCustomized = $cItem->find(fn($eItem) => $eItem['id'] !== NULL and $eItem['customized']);

		Item::model()->beginTransaction();

			$cItemCustomizedBefore = Item::model()
				->select(['id', 'number', 'packaging'])
				->whereId('IN', $cItemCustomized)
				->getCollection(index: 'id');

			// Les lignes remplacées se lisent, puis s'effacent par leur clé. Un effacement filtré sur `sale` verrouille
			// aussi l'intervalle de l'index qui suit la vente, et cet intervalle est commun à toutes les ventes sans
			// ligne qui s'y rangent, toutes structures confondues : deux d'entre elles qui y écrivent leur première ligne
			// s'attendent l'une l'autre, en deadlock. La lecture est simple pour la même raison, une lecture verrouillante
			// prendrait le même intervalle
			$cItemReplaced = Item::model()
				->select('id')
				->whereSale($eSale)
				->or(
					fn() => $this->whereId('IN', $cItem->find(fn($eItem) => $eItem['id'] !== NULL)),
					fn() => $this->whereIngredientOf('IN', $cItem->find(fn($eItem) => $eItem['id'] !== NULL and $eItem['customized'] === FALSE)),
					fn() => $this->whereParent('IN', $cItem->find(fn($eItem) => $eItem['parent']->notEmpty())->getColumnCollection('parent'))
				)
				->getCollection();

			if($cItemReplaced->notEmpty()) {

				// Un effacement de masse, sur des clés : chaque ligne n'est qu'un identifiant, sans règle de module à rejouer
				Item::model()
					->whereId('IN', $cItemReplaced)
					->delete();

			}

			if($eSale->isMarketSale()) {

				// On n'enregistre pas les ventes à 0.0 sur la caisse enregistreuse
				$cItemFiltered = $cItem->find(fn($eItem) => (
					($eItem['locked'] === Item::UNIT_PRICE and $eItem['number'] !== NULL and $eItem['price'] !== NULL) or
					($eItem['locked'] === Item::PRICE and $eItem['number'] !== NULL and $eItem['unitPrice'] !== NULL) or
					($eItem['locked'] === Item::NUMBER and $eItem['unitPrice'] !== NULL and $eItem['price'] !== NULL)
				));

				if($cItemFiltered->notEmpty()) {
					ItemLib::createCollection($eSale, $cItemFiltered);
				} else {
					SaleLib::recalculate($eSale, TRUE);
				}

			} else {

				ItemLib::createCollection($eSale, $cItem);

				if($cItemCustomized->notEmpty()) {

					// Les lignes relues, avec le montant que leur création a calculé
					$cItemCustomizedAfter = Item::model()
						->select(['id', 'number', 'packaging', 'price'])
						->whereId('IN', $cItemCustomized)
						->getCollection();

					foreach($cItemCustomizedAfter as $eItem) {
						self::scaleIngredients($eItem, $cItemCustomizedBefore[$eItem['id']]);
						self::spreadIngredients($eItem);
					}

					// Les prix nets des ingrédients suivent leur nouvelle part (`synchronizeIngredientsPricing()`)
					SaleLib::recalculate($eSale, TRUE);

				}

			}

		Item::model()->commit();

	}

	public static function createIngredients(Item $e): void {

		$e->expects(['id', 'deliveredAt']);

		Item::model()
			->select([
				'cItemIngredient' => SaleLib::delegateIngredients($e['deliveredAt'], 'product')
			])
			->get($e);

		if($e['cItemIngredient']->empty()) {
			return;
		}

		Item::model()->update($e, [
			'composition' => $e['cItemIngredient']->first()['sale']
		]);

		$cItemIngredient = new \Collection();
		self::buildIngredients($cItemIngredient, $e, $e['cItemIngredient']);
		Item::model()->insert($cItemIngredient);

	}

	public static function buildIngredients(\Collection $cItemIngredient, Item $eItemComposition, \Collection $cItemCopy): \Collection {

		$ingredientsPrice = $cItemCopy->sum('price');

		foreach($cItemCopy as $eItemCopy) {

			// Les ingrédients se partagent les montants du panier au prorata du prix de chaque ligne de la composition,
			// et jamais d'après les prix nets de ces lignes : la composition les calcule après ses lignes
			// (`SaleLib::recalculate()`), qui les ont encore vides quand elle reconstruit les paniers, et ses arrondis
			// éloigneraient la somme des ingrédients de ce que le panier a encaissé
			$share = ($ingredientsPrice != 0.0) ? $eItemCopy['price'] / $ingredientsPrice : 1 / $cItemCopy->count();

			$copyPrice = $eItemComposition['price'] * $share;
			$copyNetPriceExcludingVat = $eItemComposition['netPriceExcludingVat'] * $share;
			$copyNetPriceIncludingVat = $eItemComposition['netPriceIncludingVat'] * $share;
			$copyPackaging = $eItemCopy['packaging'];
			$copyNumber = $eItemCopy['number'] * $eItemComposition['number'] * ($eItemComposition['packaging'] ?? 1);

			$eItemIngredient = (clone $eItemComposition);
			$eItemIngredient->merge([
			  'id' => NULL,
			  'name' => $eItemCopy['name'],
			  'product' => $eItemCopy['product'],
			  // Le clone part de la ligne « composition » et en garde l'axe : sans cela
			  // l'ingrédient se ventilerait sous le produit du panier. L'axe juste est celui
			  // de la ligne copiée, dont ce clone reprend le produit.
			  'productVariantOf' => $eItemCopy['productVariantOf'],
			  'composition' => new Sale(),
			  'ingredientOf' => $eItemComposition,
			  'nature' => $eItemCopy['nature'],
			  'organic' => $eItemCopy['organic'],
			  'qualities' => $eItemCopy['qualities'],
			  'parent' => new Item(),
			  'packaging' => $eItemCopy['packaging'],
			  'unit' => $eItemCopy['unit'],
			  'unitPrice' => ($copyNumber > 0 and $copyPackaging > 0) ? $copyPrice / $copyNumber / $copyPackaging : $eItemCopy['unitPrice'],
			  'number' => $copyNumber,
			  'price' => $copyPrice,
			  'netPriceIncludingVat' => $copyNetPriceIncludingVat,
			  'netPriceExcludingVat' => $copyNetPriceExcludingVat,
			  'vatRate' => $eItemCopy['vatRate']
			]);

			$cItemIngredient[] = $eItemIngredient;


		}

		return $cItemIngredient;

	}

	public static function update(Item $e, array $properties): void {

		if(in_array('accountNumber', $properties) and $e->acceptWriteAccounting() === FALSE) {
			Item::fail('canNotUpdate');
		}

		// Le compte que le marché portait avant le geste, que ses ventes tiennent de lui
		$eItemMarketBefore = new Item();

		if(in_array('accountNumber', $properties)) {

			$e->expects(['profile']);

			if($e['profile'] === Item::MARKET) {
				$eItemMarketBefore = Item::model()
					->select(['id', 'accountNumber'])
					->whereId($e)
					->get();
			}

		}

		if(in_array('product', $properties)) {
			$properties[] = 'catalog';
		}

		// La liste des articles d'abonnement sans compte, gardée pour la réponse (`\preaccounting\ItemLib::getPassItemsMissing()`)
		if(array_intersect(['accountNumber', 'product'], $properties) !== []) {
			\preaccounting\ItemLib::clearCache();
		}

		if(array_intersect(['unitPrice', 'number', 'packaging', 'vatRate', 'price'], $properties)) {
			self::preparePricing($e, $properties);
		}

		if(in_array('vatRate', $properties) and in_array('vatCode', $properties) === FALSE) {
			self::prepareVatCode($e);
			$properties[] = 'vatCode';
		}

		if(array_delete($properties, 'unitPriceDiscount')) {
			$properties[] = 'unitPriceInitial';
		}

		array_delete($properties, 'unitPriceInput');

		if(
			in_array('vatRate', $properties) and
			in_array('accountNumber', $properties) === FALSE and
			$e->acceptUpdateAccounting()
		) {

			$fw = new \FailWatch();

			$e->build(['accountNumber'], ['accountNumber' => $e->getAccountNumber()]);

			if($fw->ko()) {
				return;
			}

		}

		// Le nombre de paniers d'avant, sur lequel un panier personnalisé ramène les quantités de ses ingrédients
		$eItemBefore = new Item();

		if(
			$e['composition']->notEmpty() and
			$e['customized'] and
			array_intersect(['number', 'packaging'], $properties)
		) {
			$eItemBefore = Item::model()
				->select(['number', 'packaging'])
				->whereId($e)
				->get();
		}

		Item::model()->beginTransaction();

		parent::update($e, $properties);

		// Avant le recalcul de la vente : il aligne les prix nets des ingrédients sur la part que leur donne leur prix
		if(
			$e['composition']->notEmpty() and
			$e['customized']
		) {

			if($eItemBefore->notEmpty()) {
				self::scaleIngredients($e, $eItemBefore);
			}

			self::spreadIngredients($e);

		}

		if(in_array('price', $properties)) {
			$e['sale']['structure'] = $e['structure'];
			SaleLib::recalculate($e['sale'], TRUE);
		}

		if(
			$e['composition']->notEmpty() and
			$e['customized'] === FALSE
		) {
			self::updateIngredients($e);
		}

		if($eItemMarketBefore->notEmpty()) {
			self::synchronizeMarketAccountNumber($e, $eItemMarketBefore['accountNumber']);
		}

		Item::model()->commit();

	}

	/**
	 * Le compte de l'article d'un marché vaut pour les articles que ses ventes en reprennent
	 * (`Item::fillFromItem()`). Un article sans compte, ou au compte que le marché portait, le tient du
	 * marché et le suit ; un autre compte a été posé sur la vente elle-même, et il prime. Un compte retiré
	 * du marché ne retire rien à ses ventes : `build()` lit un compte vide comme un champ non posté, et un
	 * article qui garde un compte se juge ensuite comme une vente qui porte le sien.
	 *
	 * Le compte suit aussi sur les ventes d'un marché déjà importé : la marque d'import est dans le cahier,
	 * que ce package ne lit pas, et l'écriture passée au livre ne bouge pas. Seul change le compte que porte
	 * la vente, comme celui que porte l'article du marché quand on le change après l'import.
	 */
	private static function synchronizeMarketAccountNumber(Item $eItemMarket, ?string $accountNumberBefore): void {

		$cItem = Item::model()
			->select(Item::getSelection())
			->whereParent($eItemMarket)
			->where('m1.accountNumber IS NULL OR m1.accountNumber = ""'.(($accountNumberBefore !== NULL and $accountNumberBefore !== '') ? ' OR m1.accountNumber = '.Item::model()->format($accountNumberBefore) : ''))
			->getCollection()
			->find(fn($eItem) => $eItem->acceptWriteAccounting() and $eItem->acceptUpdateAccounting());

		foreach($cItem as $eItem) {

			$eItem->build(['accountNumber'], ['accountNumber' => $eItemMarket['accountNumber']]);

			self::update($eItem, ['accountNumber']);

		}

	}

	public static function updateIngredients(Item $e): void {

		self::deleteIngredients($e);

		$cItemCopy = Item::model()
			->select(Item::getSelection())
			->whereSale($e['composition'])
			->sort([
				'name' => SORT_ASC,
				'id' => SORT_ASC
			])
			->getCollection();

		$cItemIngredient = new \Collection();
		self::buildIngredients($cItemIngredient, $e, $cItemCopy);
		Item::model()->insert($cItemIngredient);

	}

	/**
	 * La quantité d'un produit du panier, saisie comme elle s'affiche sous la ligne (`ItemUi::getComposition()`) : pour
	 * tous les paniers de la ligne, colisage compris. Une saisie refusée arrête l'action (`FailWatch`).
	 */
	public static function buildIngredientQuantity(Item $eItem, array $input): float {

		$eItemQuantity = new Item([
			'structure' => $eItem['structure'],
			'sale' => $eItem['sale']
		]);

		$fw = new \FailWatch();

		// Un produit à zéro est un produit retiré, qui a sa croix : la règle de `number` le refuserait au nom du prix
		// unitaire verrouillé, qui ne dit rien ici
		$number = $input['number'] ?? NULL;

		if(is_numeric($number) and (float)$number <= 0.0) {
			Item::fail('ingredientNumber', wrapper: 'number');
		} else {
			$eItemQuantity->build(['number'], $input);
		}

		$fw->validate();

		return $eItemQuantity['number'];

	}

	/**
	 * Un panier personnalisé dans sa vente : la structure en retire un produit, en change la quantité ou en ajoute un,
	 * pour cette vente seule. Le premier geste pose `customized`, que la composition respecte ensuite
	 * (`SaleLib::recalculateComposition()`, `update()`), et le prix du panier ne change pas : les ingrédients restants
	 * s'en partagent les montants (`spreadIngredients()`).
	 */
	public static function deleteIngredient(Item $eItem, Item $eItemIngredient): void {

		$eItem->expects(['id', 'composition']);

		Item::model()->beginTransaction();

			self::lockBasket($eItem);

			$ingredients = Item::model()
				->whereIngredientOf($eItem)
				->option('for-update')
				->count();

			// Un panier sans ingrédient ne vend plus rien : c'est sa ligne qui se supprime. Rien n'est encore écrit,
			// `commit()` ferme la transaction là où `rollBack()` déferait aussi celle d'un appelant
			if($ingredients <= 1) {
				Item::model()->commit();
				Item::fail('ingredientLast');
				return;
			}

			Item::model()
				->whereIngredientOf($eItem)
				->delete($eItemIngredient);

			self::customize($eItem);

		Item::model()->commit();

	}

	public static function updateIngredientNumber(Item $eItem, Item $eItemIngredient, float $quantity): void {

		$eItem->expects(['id', 'composition']);
		$eItemIngredient->expects(['id']);

		Item::model()->beginTransaction();

			self::lockBasket($eItem);

			// La quantité et la part d'avant se relisent sous le verrou : celles de la page datent d'avant un autre geste
			$eItemIngredient = Item::model()
				->select(['id', 'number', 'packaging', 'price'])
				->whereIngredientOf($eItem)
				->whereId($eItemIngredient)
				->option('for-update')
				->get();

			if($eItemIngredient->empty()) {
				Item::model()->commit();
				return;
			}

			$number = $quantity / ($eItemIngredient['packaging'] ?? 1);

			// La part du produit dans le prix du panier suit sa quantité
			$price = ($eItemIngredient['number'] > 0) ?
				$eItemIngredient['price'] * $number / $eItemIngredient['number'] :
				$eItemIngredient['price'];

			Item::model()
				->whereIngredientOf($eItem)
				->update($eItemIngredient, [
					'number' => $number,
					'price' => $price
				]);

			self::customize($eItem);

		Item::model()->commit();

	}

	public static function createIngredient(Item $eItem, \product\Product $eProduct, float $quantity): void {

		$eItem->expects(['id', 'composition', 'sale' => ['type', 'hasVat']]);

		// Sa part dans le prix du panier part de son prix de vente, comme une ligne de la composition
		$unitPrice = $eProduct[$eItem['sale']['type'].'Price'] ?? match($eItem['sale']['type']) {
			Customer::PRO => $eProduct->calcProMagicPrice($eItem['sale']['hasVat']),
			Customer::PRIVATE => $eProduct->calcPrivateMagicPrice($eItem['sale']['hasVat']),
		};

		$eItemIngredient = (clone $eItem);
		$eItemIngredient->merge([
			'id' => NULL,
			'name' => $eProduct->getName(withPrincipal: TRUE),
			'product' => $eProduct,
			// Comme une ligne copiée de la composition (`buildIngredients()`) : l'axe du produit, pas celui du panier
			'productVariantOf' => self::getProductVariantOf($eProduct),
			'composition' => new Sale(),
			'ingredientOf' => $eItem,
			'customized' => FALSE,
			'nature' => Item::GOOD,
			'organic' => $eProduct['organic'],
			'qualities' => $eProduct['qualities'],
			'parent' => new Item(),
			'packaging' => NULL,
			'unit' => $eProduct['unit'],
			'unitPrice' => (float)$unitPrice,
			'number' => $quantity,
			'price' => (float)$unitPrice * $quantity,
			'vatRate' => \product\ProductSetting::getVatRate($eItem['structure'], $eProduct['vat'])
		]);

		self::prepareVatRate($eItemIngredient);

		Item::model()->beginTransaction();

			self::lockBasket($eItem);

			// Un produit déjà dans le panier se change par sa quantité : un second envoi du même ajout, d'un autre onglet
			// ou d'un autre appareil, attend le verrou et ne le double pas. Rien n'est encore écrit, `commit()` ferme
			// la transaction là où `rollBack()` déferait aussi celle d'un appelant
			if(
				Item::model()
					->whereIngredientOf($eItem)
					->whereProduct($eProduct)
					->option('for-update')
					->exists()
			) {
				Item::model()->commit();
				Item::fail('ingredientDuplicate');
				return;
			}

			Item::model()->insert($eItemIngredient);

			self::customize($eItem);

		Item::model()->commit();

	}

	/**
	 * Les paniers d'un avoir reprennent le contenu des paniers personnalisés de la vente d'origine, au prorata de ce que
	 * l'avoir rend, à la place de la composition de sa date (`createIngredients()`). Un panier vendu sur plusieurs lignes
	 * de la vente d'origine ne dit pas laquelle l'avoir rend, et garde la composition.
	 */
	public static function copyCustomizedIngredients(Sale $eSale): void {

		$eSale->expects(['id', 'duplicateOf']);

		$cItemOrigin = Item::model()
			->select(Item::getSelection())
			->whereSale($eSale['duplicateOf'])
			->whereIngredientOf(NULL)
			->whereComposition('!=', NULL)
			->getCollection();

		$itemsOrigin = [];

		foreach($cItemOrigin as $eItemOrigin) {
			$itemsOrigin[$eItemOrigin['product']['id']][] = $eItemOrigin;
		}

		$cItem = Item::model()
			->select(Item::getSelection())
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->whereProduct('IN', array_keys($itemsOrigin))
			->getCollection();

		$copied = FALSE;

		foreach($cItem as $eItem) {

			$items = $itemsOrigin[$eItem['product']['id']];

			if(count($items) !== 1 or $items[0]['customized'] === FALSE) {
				continue;
			}

			$eItemOrigin = $items[0];
			$baskets = $eItemOrigin['number'] * ($eItemOrigin['packaging'] ?? 1);

			if($baskets == 0.0) {
				continue;
			}

			// Le contenu d'un panier de la vente d'origine, comme une composition le porte (`buildIngredients()`)
			$cItemCopy = Item::model()
				->select(Item::getSelection())
				->whereIngredientOf($eItemOrigin)
				->sort(['id' => SORT_ASC])
				->getCollection();

			$cItemCopy->map(fn(Item $eItemCopy) => $eItemCopy['number'] = $eItemCopy['number'] / $baskets);

			Item::model()
				->whereIngredientOf($eItem)
				->delete();

			$cItemIngredient = new \Collection();
			self::buildIngredients($cItemIngredient, $eItem, $cItemCopy);
			Item::model()->insert($cItemIngredient);

			Item::model()->update($eItem, [
				'customized' => TRUE,
				'composition' => $eItemOrigin['composition']
			]);

			$copied = TRUE;

		}

		if($copied) {
			SaleLib::recalculate(SaleLib::getById($eSale['id']), TRUE);
		}

	}

	/**
	 * « Revenir à la composition » : le panier reprend les ingrédients de la composition à laquelle il est rattaché.
	 */
	public static function uncustomize(Item $eItem): void {

		$eItem->expects(['id', 'composition', 'customized']);

		Item::model()->beginTransaction();

			$eItem['customized'] = FALSE;

			Item::model()
				->select(['customized'])
				->update($eItem);

			self::updateIngredients($eItem);

		Item::model()->commit();

	}

	/**
	 * Le verrou sur la ligne du panier range à la suite deux gestes sur son contenu lancés ensemble : le second lit ce que
	 * le premier a écrit.
	 */
	private static function lockBasket(Item $eItem): void {

		Item::model()
			->select(['id'])
			->whereId($eItem)
			->option('for-update')
			->get();

	}

	private static function customize(Item $eItem): void {

		if($eItem['customized'] === FALSE) {

			$eItem['customized'] = TRUE;

			Item::model()
				->select(['customized'])
				->update($eItem);

		}

		self::spreadIngredients($eItem);

		// Les prix nets des ingrédients suivent leur nouvelle part (`synchronizeIngredientsPricing()`)
		$eItem['sale']['structure'] = $eItem['structure'];
		SaleLib::recalculate($eItem['sale'], TRUE);

	}

	/**
	 * Le nombre de paniers d'une ligne personnalisée change : ses ingrédients suivent au prorata, sans repartir de la
	 * composition (décidé le 2026-12-05). Un produit vendu à l'unité s'arrondit à l'unité, sans tomber sous une : une
	 * botte ne se coupe pas à la récolte (retour du 2026-12-05). Un produit au poids garde le prorata exact.
	 */
	private static function scaleIngredients(Item $eItem, Item $eItemBefore): void {

		$before = $eItemBefore['number'] * ($eItemBefore['packaging'] ?? 1);
		$after = $eItem['number'] * ($eItem['packaging'] ?? 1);

		if($before == 0.0 or $before == $after) {
			return;
		}

		$cItemIngredient = Item::model()
			->select([
				'id', 'number', 'packaging',
				'unit' => \product\Unit::getSelection()
			])
			->whereIngredientOf($eItem)
			->getCollection();

		foreach($cItemIngredient as $eItemIngredient) {

			$eItemIngredient['number'] = self::getScaledIngredientNumber($eItemIngredient, $after / $before);

			Item::model()
				->select(['number'])
				->update($eItemIngredient);

		}

	}

	/**
	 * Le nombre d'un ingrédient multiplié par `$ratio`, arrondi à l'unité pour un produit vendu à l'unité : l'arrondi
	 * porte sur la quantité affichée, colisage compris (`ItemUi::getComposition()`).
	 */
	public static function getScaledIngredientNumber(Item $eItemIngredient, float $ratio): float {

		$number = $eItemIngredient['number'] * $ratio;

		if($eItemIngredient['unit']->isInteger() === FALSE or $number <= 0.0) {
			return $number;
		}

		$packaging = $eItemIngredient['packaging'] ?? 1;

		return max(1.0, round($number * $packaging)) / $packaging;

	}

	/**
	 * Les ingrédients d'un panier personnalisé se partagent ses montants au prorata de leur prix, comme à leur copie
	 * depuis la composition (`buildIngredients()`) : le prix du panier reste celui que la structure a fixé.
	 */
	private static function spreadIngredients(Item $eItem): void {

		$eItem->expects(['id', 'price']);

		$cItemIngredient = Item::model()
			->select(['id', 'number', 'packaging', 'unitPrice', 'price'])
			->whereIngredientOf($eItem)
			->getCollection();

		$ingredientsPrice = $cItemIngredient->sum('price');
		$ingredients = $cItemIngredient->count();

		// Le montant d'une ligne se garde au centime : chaque produit prend la différence des cumuls arrondis, pour que
		// la somme des produits retombe sur le prix du panier
		$shareCumulated = 0.0;
		$priceCumulated = 0.0;

		foreach($cItemIngredient as $eItemIngredient) {

			$share = ($ingredientsPrice != 0.0) ? $eItemIngredient['price'] / $ingredientsPrice : 1 / $ingredients;

			$shareCumulated += $share;

			$price = round($eItem['price'] * $shareCumulated, 2) - $priceCumulated;
			$priceCumulated += $price;

			$number = $eItemIngredient['number'] * ($eItemIngredient['packaging'] ?? 1);

			$eItemIngredient->merge([
				'price' => $price,
				'unitPrice' => ($number > 0) ? $price / $number : $eItemIngredient['unitPrice']
			]);

			Item::model()
				->select(['price', 'unitPrice'])
				->update($eItemIngredient);

		}

	}

	/**
	 * Les ingrédients de lignes qui n'existent qu'en mémoire, comme celles d'une vente en cours lue sur un autre écran
	 * (`MarketDeviceDraftLib::getSale()`) : ceux qu'`updateIngredients()` écrirait pour chaque ligne composée, construits
	 * depuis sa composition, sans rien écrire. Une composition sans ligne en laisse la liste vide.
	 */
	public static function fillIngredientsFromComposition(\Collection $cItem): void {

		$cSaleComposition = new \Collection();

		foreach($cItem as $eItem) {
			if($eItem['composition']->notEmpty()) {
				$cSaleComposition[$eItem['composition']['id']] = $eItem['composition'];
			}
		}

		if($cSaleComposition->empty()) {
			return;
		}

		$ccItemCopy = Item::model()
			->select(Item::getSelection())
			->whereSale('IN', $cSaleComposition)
			->sort([
				'name' => SORT_ASC,
				'id' => SORT_ASC
			])
			->getCollection(NULL, NULL, ['sale', NULL]);

		foreach($cItem as $eItem) {

			if($eItem['composition']->empty()) {
				continue;
			}

			$cItemCopy = $ccItemCopy->offsetExists($eItem['composition']['id']) ? $ccItemCopy[$eItem['composition']['id']] : new \Collection();

			$eItem['cItemIngredient'] = self::buildIngredients(new \Collection(), $eItem, $cItemCopy);
			$eItem['compositionQuantities'] = TRUE;

		}

	}

	public static function createShipping(Item $e, \product\Product $eProduct): void {

		$e->expects([
			'sale' => ['shipping', 'shippingVatRate'],
			'structure'
		]);

		$e['product'] = $eProduct;
		$e['locked'] = \selling\Item::PRICE;
		$e['number'] = 1;
		$e['packaging'] = NULL;
		$e['unitPrice'] = $e['sale']['shipping'];
		$e['unitPriceInitial'] = NULL;
		$e['vatRate'] = $e['sale']['shippingVatRate'];
		$e['organic'] = Item::NO;

		\selling\ItemLib::create($e);

	}

	public static function deleteShipping(Item $e): void {
		parent::delete($e);
	}

	public static function delete(Item $e): void {

		/* Cette méthode ne remet pas à jour le disponible sur les boutiques */

		$e->expects(['sale', 'subscription']);

		Item::model()->beginTransaction();

			// Même verrou et même jugement que `create()` : une vente de caisse annulée entre-temps garde ses articles
			if(
				$e['sale']->isMarketSale() and
				MarketLib::lockSale($e['sale']) === FALSE
			) {
				Item::model()->commit();
				return;
			}

			parent::delete($e);

			if($e['composition']->notEmpty()) {
				self::deleteIngredients($e);
			}

			$e['sale']['structure'] = $e['structure'];
			SaleLib::recalculate($e['sale'], TRUE);

			if($e['sale']->isMarketSale()) {
				\payment\PaymentMarketLib::fillMethod($e['sale']);
			} else if($e['subscription']->notEmpty()) {
				// La date peut ne plus être servie par aucune vente (`\amap\SaleLib::getSubscriptionsBySales()`)
				\amap\SubscriptionPaymentLib::recalculateBySubscriptions(new \Collection([$e['subscription']]));
			}

		Item::model()->commit();

	}

	/**
	 * `$addAvailable` à FALSE supprime comme la roue de chaque article (`delete()`), qui ne rend pas le
	 * disponible aux boutiques.
	 */
	public static function deleteCollection(Sale $eSale, \Collection $c, bool $addAvailable = TRUE): void {

		$c->expects(['sale', 'subscription']);

		Item::model()->beginTransaction();

			foreach($c as $e) {

				parent::delete($e);

				if($e['composition']->notEmpty()) {
					self::deleteIngredients($e);
				}

			}

			SaleLib::recalculate($eSale, TRUE);

			if($addAvailable) {
				\catalog\OfferLib::addAvailable($c);
			}

			// La date peut ne plus être servie par aucune vente (`\amap\SaleLib::getSubscriptionsBySales()`)
			\amap\SubscriptionPaymentLib::recalculateBySubscriptions($c->getColumnCollection('subscription')->find(fn(\amap\Subscription $eSubscription) => $eSubscription->notEmpty()));

		Item::model()->commit();

	}

	public static function deleteIngredients(Item $e): void {

		$e->expects(['id']);

		if($e['composition']->empty()) {
			throw new \Exception('Invalid call');
		}

		Item::model()
			->whereIngredientOf($e)
			->delete();

	}

	public static function prepareCreate(Item $e): void {

		$e->expects([
			'sale' => [
				'deliveredAt', 'preparationStatus', 'shop', 'shopDate', 'type', 'hasVat', 'profile'
			],
		]);

		if($e['product']->notEmpty()) {

			$e['product']->expects(['profile', 'reference', 'origin', 'additional', 'vat', 'variantOf']);

		}

		// Seule une ligne recréée au pavé reprend la marque de celle qu'elle remplace (`checkNewItems()`)
		$e['customized'] ??= FALSE;
		
		$eSale = $e['sale'];

		$e['profile'] = $eSale['profile'];
		$e['deliveredAt'] = $eSale['deliveredAt'];
		$e['shop'] = $eSale['shop'];
		$e['shopDate'] = $eSale['shopDate'];
		$e['catalog'] ??= new \catalog\Catalog();
		$e['type'] = $eSale['type'];
		$e['status'] = $eSale['preparationStatus'];
		self::prepareDiscountable($e);
		// La composition est affectée à l'étape suivante (`createIngredients()`), sauf au panier personnalisé recréé au pavé,
		// qui garde la sienne
		if($e['customized'] === FALSE) {
			$e['composition'] = new Sale();
		}
		$e['productVariantOf'] = self::getProductVariantOf($e['product']);

		if($e['product']->notEmpty()) {

			$e->fillFromProduct();

		} else {
			$e->expects(['nature']);
		}

		self::prepareVatRate($e);

		// Le compte posé sur l'article du marché vaut pour ses ventes, que l'utilisateur n'a pas à reprendre
		// une par une. La caisse le reprend avec l'article (`Item::fillFromItem()`), la saisie d'une vente du
		// marché ne le porte pas et le lit sur l'article qu'elle désigne. Un article ajouté à la caisse hors des
		// articles du marché n'en désigne aucun, et n'a rien à reprendre
		if($eSale->isMarketSale()) {

			$e->expects(['parent']);

			if($e['parent']->notEmpty()) {
				$e['accountNumber'] ??= Item::model()
					->select(['id', 'accountNumber'])
					->whereId($e['parent'])
					->get()['accountNumber'];
			}

		}

		// Chaque chemin de vente refuse avant d'écrire une ligne sans taux sous TVA (`Product::acceptVatRate()`) :
		// celle-ci compterait comme exonérée sans que personne l'ait dit. La livraison est créée sans taux,
		// que `SaleLib::recalculateShipping()` pose ensuite.
		if(
			$eSale['hasVat'] and
			$e['vatRate'] === NULL and
			$e->isShipping() === FALSE
		) {
			throw new \Exception('Item without VAT rate in a sale with VAT');
		}

		if($eSale['hasVat'] === FALSE) {

			$e['vatCode'] = match($eSale['vatApplication']) {
				Sale::NORMAL => Item::E,
				Sale::INTRACOM => match($e['nature']) {
					Item::GOOD, Item::SILENT => Item::K,
					Item::SERVICE => Item::AE
				},
				Sale::EXTRACOM => match($e['nature']) {
					Item::GOOD, Item::SILENT => Item::G,
					Item::SERVICE => Item::G,
				},
			};

		} else {

			$e['vatCode'] = ((float)$e['vatRate'] === 0.0) ? Item::E : Item::S;

		}

		self::preparePricing($e);

	}

	/**
	 * Le taux d'une ligne change aussi hors du formulaire, seul à contrôler le code : frais de port
	 * recalculés, scripts de redressement. Seuls les couples que refusent vatCode.zero et
	 * vatCode.notZero sont réécrits, EN 16931 les rejetant à l'envoi (BR-E-05, BR-S-05) ; un code
	 * compatible choisi à l'édition reste en place.
	 */
	public static function prepareVatCode(Item $e): void {

		$e->expects(['vatRate', 'vatCode', 'sale' => ['hasVat']]);

		if($e['sale']['hasVat'] === FALSE) {
			return;
		}

		$isExempting = in_array($e['vatCode'], [Item::Z, Item::E, Item::O]);

		if((float)$e['vatRate'] === 0.0 and $isExempting === FALSE) {
			$e['vatCode'] = Item::E;
		} else if((float)$e['vatRate'] !== 0.0 and $isExempting) {
			$e['vatCode'] = Item::S;
		}

	}

	// L'axe d'agrégation d'un article : le produit principal quand la ligne vendue est une
	// variante, la ligne elle-même sinon. C'est lui que lisent les statistiques et les exports.
	public static function getProductVariantOf(\product\Product $eProduct): \product\Product {

		if($eProduct->empty()) {
			return new \product\Product();
		}

		$eProduct->expects(['variantOf']);

		return $eProduct['variantOf']->notEmpty() ? $eProduct['variantOf'] : $eProduct;

	}

	public static function updateProductVariantOf(\product\Product $eProduct): void {

		$eProduct->expects(['id', 'variantOf']);

		// Écriture de masse par le modèle : self::update() retarifierait et recalculerait
		// chaque vente, alors que seul l'axe d'agrégation change.
		Item::model()
			->whereProduct($eProduct)
			->update([
				'productVariantOf' => self::getProductVariantOf($eProduct)
			]);

	}

	public static function preparePricing(Item $e, array &$properties = []): void {

		$e->expects([
			'sale' => ['structure', 'taxes', 'profile'],
			'locked', 'discountable',
			'unitPrice', 'unitPriceInitial', 'number', 'packaging', 'vatRate'
		]);

		if($e['sale']->isMarket()) {

			// Marché en cours, à priori zéro vente à la création
			if($e['sale']['preparationStatus'] === Sale::SELLING) {
				$e['price'] = 0.0;
				$e['priceInitial'] = NULL;
				$e['netPriceIncludingVat'] = 0.0;
				$e['netPriceExcludingVat'] = 0.0;
				$e['number'] = 0.0;
			} else {
				$e['price'] = NULL;
				$e['priceInitial'] = NULL;
				$e['netPriceIncludingVat'] = NULL;
				$e['netPriceExcludingVat'] = NULL;
			}

			$properties[] = 'price';
			$properties[] = 'priceInitial';
			$properties[] = 'netPriceExcludingVat';
			$properties[] = 'netPriceIncludingVat';

		} else {

			switch($e['locked']) {

				case Item::PRICE :

					$e['price'] = $e->calcPrice();

					if(Item::model()->check('price', $e['price']) === FALSE) {
						throw new \FailAction('selling\Item::price.bounds');
					}

					$properties[] = 'price';

					break;

				case Item::NUMBER :

					if($e['unitPrice'] === 0.0) {
						throw new \Exception('Unit price must not be null');
					}

					$number = $e['price'] / $e['unitPrice'];

					if($e['packaging']) {
						$number /= $e['packaging'];
					}

					// Une quantité déduite d'un montant n'est pas une pesée : elle s'arrête au centième, quand la colonne en accepte quatre
					$e['number'] = round($number, 2);

					$properties[] = 'number';

					break;

				case Item::UNIT_PRICE :

					if($e['number'] === 0.0) {
						throw new \Exception('Number must not be null');
					}

					$unitPrice = $e['price'] / $e['number'];

					if($e['packaging']) {
						$unitPrice /= $e['packaging'];
					}

					$e['unitPrice'] = round($unitPrice, 4);

					$properties[] = 'unitPrice';

					break;

			}

			if($e['unitPriceInitial'] === NULL) {

				$e['priceInitial'] = NULL;

			} else {

				$priceInitial = $e['unitPriceInitial'] * $e['number'];

				if($e['packaging']) {
					$priceInitial *= $e['packaging'];
				}

				$e['priceInitial'] = round($priceInitial, 2);

				if(Item::model()->check('priceInitial', $e['priceInitial']) === FALSE) {
					throw new \FailAction('selling\Item::priceInitial.bounds');
				}

			}

			$properties[] = 'priceInitial';
			$properties[] = 'netPriceExcludingVat';
			$properties[] = 'netPriceIncludingVat';

		}

	}

	public static function recalculateShipping(Item $e): void {

		$e->expects(['vatRate', 'sale']);

		ItemLib::recalculateNetPricing($e);
		self::prepareVatCode($e);

		Item::model()
			->select('vatRate', 'vatCode', 'netPriceExcludingVat', 'netPriceIncludingVat')
			->update($e);

	}

	/**
	 * Rééquilibre le prix net des items pour que la somme corresponde au prix de la vente,
	 * ventilés par taux de TVA
	 */
	public static function balanceNetPricing(Sale $eSale, \Collection $cItem): void {

		$itemsByRate = [];
		$originalValues = [];

		foreach($cItem as $eItem) {

			if(isset($itemsByRate[(string)$eItem['vatRate']]) === FALSE) {
				$itemsByRate[(string)$eItem['vatRate']] = [];
			}

			$itemsByRate[(string)$eItem['vatRate']][] = $eItem;

			$originalValues[$eItem['id']] = [
				'netPriceExcludingVat' => $eItem['netPriceExcludingVat'],
				'netPriceIncludingVat' => $eItem['netPriceIncludingVat'],
			];

		}

		foreach($eSale['vatByRate'] as $vatByRate) {

			if(empty($itemsByRate[(string)$vatByRate['vatRate']] ?? [])) {
				continue;
			}

			self::balanceNetPricingField($itemsByRate[(string)$vatByRate['vatRate']], 'netPriceExcludingVat', $vatByRate['amountExcludingVat']);
			self::balanceNetPricingField($itemsByRate[(string)$vatByRate['vatRate']], 'netPriceIncludingVat', $vatByRate['amountIncludingVat']);

		}

		foreach($cItem as $eItem) {

			$originalItemValues = $originalValues[$eItem['id']];

			if(
				round($eItem['netPriceExcludingVat'] ?? 0, 4) === round($originalItemValues['netPriceExcludingVat'] ?? 0, 4) and
				round($eItem['netPriceIncludingVat'] ?? 0, 4) === round($originalItemValues['netPriceIncludingVat'] ?? 0, 4)
			) {
				continue;
			}

			Item::model()
				->select(['netPriceExcludingVat', 'netPriceIncludingVat'])
				->update($eItem);

		}

	}

	/**
	 * Aligne les prix nets des ingrédients de chaque panier sur ceux du panier, une fois ceux-ci définitifs : un
	 * ingrédient garde la part du prix du panier que lui a donnée sa composition (`buildIngredients()`), et reçoit
	 * la même part de ses prix nets.
	 */
	public static function synchronizeIngredientsPricing(\Collection $cItem): void {

		$cItemComposition = $cItem->find(fn($eItem) => $eItem['composition']->notEmpty());

		if($cItemComposition->empty()) {
			return;
		}

		$cItemIngredient = Item::model()
			->select(['id', 'ingredientOf', 'price', 'netPriceExcludingVat', 'netPriceIncludingVat'])
			->whereIngredientOf('IN', $cItemComposition)
			->getCollection();

		$itemsComposition = [];

		foreach($cItemComposition as $eItemComposition) {
			$itemsComposition[$eItemComposition['id']] = $eItemComposition;
		}

		$ingredientsPrice = [];
		$ingredientsCount = [];

		foreach($cItemIngredient as $eItemIngredient) {
			$composition = $eItemIngredient['ingredientOf']['id'];
			$ingredientsPrice[$composition] = ($ingredientsPrice[$composition] ?? 0.0) + (float)$eItemIngredient['price'];
			$ingredientsCount[$composition] = ($ingredientsCount[$composition] ?? 0) + 1;
		}

		foreach($cItemIngredient as $eItemIngredient) {

			$composition = $eItemIngredient['ingredientOf']['id'];
			$eItemComposition = $itemsComposition[$composition];

			$share = ($ingredientsPrice[$composition] != 0.0) ?
				$eItemIngredient['price'] / $ingredientsPrice[$composition] :
				1 / $ingredientsCount[$composition];

			$netPriceExcludingVat = ($eItemComposition['netPriceExcludingVat'] === NULL) ? NULL : round($eItemComposition['netPriceExcludingVat'] * $share, 4);
			$netPriceIncludingVat = ($eItemComposition['netPriceIncludingVat'] === NULL) ? NULL : round($eItemComposition['netPriceIncludingVat'] * $share, 4);

			if(
				$netPriceExcludingVat === ($eItemIngredient['netPriceExcludingVat'] === NULL ? NULL : round($eItemIngredient['netPriceExcludingVat'], 4)) and
				$netPriceIncludingVat === ($eItemIngredient['netPriceIncludingVat'] === NULL ? NULL : round($eItemIngredient['netPriceIncludingVat'], 4))
			) {
				continue;
			}

			$eItemIngredient['netPriceExcludingVat'] = $netPriceExcludingVat;
			$eItemIngredient['netPriceIncludingVat'] = $netPriceIncludingVat;

			Item::model()
				->select(['netPriceExcludingVat', 'netPriceIncludingVat'])
				->update($eItemIngredient);

		}

	}

	protected static function balanceNetPricingField(array $items, string $field, float $target): void {

		// Tri des items par ID croissant
		usort($items, fn($a, $b) => $a['id'] <=> $b['id']);

		// identification des items qui ne tombent pas juste à 2 chiffres après la virgule,
		$candidates = [];

		foreach($items as $eItem) {

			if($eItem[$field] !== NULL and round($eItem[$field] - round($eItem[$field], 2), 4) !== 0.0) {
				$candidates[] = $eItem;
			}

		}

		// arrondi de tous les eItem à 2 décimales.
		$roundedSum = 0.0;

		foreach($items as $eItem) {
			$eItem[$field] = round($eItem[$field] ?? 0, 2);
			$roundedSum = round($roundedSum + $eItem[$field], 2);
		}

		$difference = round($target - $roundedSum, 2);

		if($difference === 0.0 or $candidates === []) {
			return;
		}

		$step = ($difference > 0) ? 0.01 : -0.01;
		$remaining = (int)round(abs($difference) * 100); // en centimes

		// Répartition du reste dans les items concernés jusqu'à ce qu'il ne reste plus de centime à répartir
		while($remaining > 0) {

			foreach($candidates as $eItem) {

				if($remaining <= 0) {
					break;
				}

				$eItem[$field] = round($eItem[$field] + $step, 2);
				$remaining--;

			}

		}

	}

	public static function prepareVatRate(Item $e): void {

		if($e['sale']['hasVat'] === FALSE) {
			$e['vatRate'] = 0.0;
		}

	}

	public static function prepareDiscountable(Item $e): void {
		$e['discountable'] = $e['product']->notEmpty() ? $e['product']['discountable'] : TRUE;
	}

	/**
	 * `$discountPercent` remplace pour cette ligne le pourcentage de la vente : sur un avoir de caisse, l'article vendu
	 * en échange ne prend que la remise de l'avoir, celui qu'il rend la remise de sa vente (`SaleLib::applyDiscount()`).
	 */
	public static function recalculateNetPricing(Item $e, ?float $discountPercent = NULL): void {

		if($e['price'] === NULL) {
			$e['netPriceIncludingVat'] = NULL;
			$e['netPriceExcludingVat'] = NULL;
			return;
		}

		$netPriceIncludingVat = match($e['sale']['taxes']) {
			Sale::INCLUDING => $e['price'],
			Sale::EXCLUDING => $e['price'] * (1 + $e['vatRate'] / 100),
			NULL => $e['price']
		};

		$netPriceExcludingVat = match($e['sale']['taxes']) {
			Sale::INCLUDING => $e['price'] / (1 + $e['vatRate'] / 100),
			Sale::EXCLUDING => $e['price'],
			NULL => $e['price']
		};

		$discountPercent ??= $e['sale']['discountPercentCalculated'];

		if(
			$discountPercent > 0 and
			$e->isInDiscountBase()
		) {

			$netPriceIncludingVat *= (100 - $discountPercent) / 100;
			$netPriceExcludingVat *= (100 - $discountPercent) / 100;

		}

		$e['netPriceExcludingVat'] = round($netPriceExcludingVat, 4);
		$e['netPriceIncludingVat'] = round($netPriceIncludingVat, 4);

	}

	public static function updateNetPricingCollection(\Collection $cItem): void {

		foreach($cItem as $eItem) {

			Item::model()
				->select('netPriceExcludingVat', 'netPriceIncludingVat')
				->update($eItem);

		}

	}

	public static function updateNetPricingFromVat(Sale $eSale, array $vatByItem): void {

		$eSale->expects(['taxes']);

		$cItem = Item::model()
			->select('id', 'price')
			->whereSale($eSale)
			->whereId('IN', array_keys($vatByItem))
			->getCollection();

		if($cItem->count() !== count($vatByItem)) {
			throw new \Exception('Items of sale #'.$eSale['id'].' do not match');
		}

		Item::model()->beginTransaction();

			foreach($cItem as $eItem) {

				$vat = $vatByItem[$eItem['id']];

				$eItem['netPriceIncludingVat'] = match($eSale['taxes']) {
					Sale::INCLUDING => $eItem['price'],
					Sale::EXCLUDING => round($eItem['price'] + $vat, 2)
				};

				$eItem['netPriceExcludingVat'] = match($eSale['taxes']) {
					Sale::INCLUDING => round($eItem['price'] - $vat, 2),
					Sale::EXCLUDING => $eItem['price']
				};

				Item::model()
					->select('netPriceExcludingVat', 'netPriceIncludingVat')
					->update($eItem);

			}

			SaleLib::recalculate($eSale);

		Item::model()->commit();

	}

	public static function isCompatible(Sale $eSale, \product\Product $eProduct): bool {

		$eProduct->expects(['structure']);
		$eSale->expects(['structure']);

		return $eProduct['structure']['id'] === $eSale['structure']['id'];

	}

	public static function generateItemsByGroup(\Collection $cProduct, CustomerGroup $eCustomerGroup, Sale $eSale): int {

		$eSale->expects(['structure', 'type', 'customer']);

		if($eSale->isComposition() === FALSE) {
			$cGrid = GridLib::calculateByGroup($eCustomerGroup);
		} else {
			$cGrid = new \Collection();
		}

		return self::generateItems($cProduct, $eSale, $cGrid);

	}

	public static function generateItemsByCustomers(\Collection $cProduct, \Collection $cCustomer, Sale $eSale): int {

		$eSale->expects(['structure', 'type', 'customer']);

		return self::generateItems($cProduct, $eSale, new \Collection());

	}

	public static function generateItemsByCustomer(\Collection $cProduct, Customer $eCustomer, Sale $eSale): int {

		$eSale->expects(['structure', 'type', 'customer']);

		if($eSale->isComposition() === FALSE) {
			$cGrid = GridLib::calculateByCustomer($eCustomer);
		} else {
			$cGrid = new \Collection();
		}

		return self::generateItems($cProduct, $eSale, $cGrid);

	}

	public static function generateItems(\Collection $cProduct, Sale $eSale, \Collection $cGrid): int {

		$eSale->expects(['structure', 'type', 'customer']);

		$grids = 0;

		foreach($cProduct as $eProduct) {
			$eGrid = $cGrid[$eProduct['id']] ?? new Grid();
			$eProduct['item'] = self::getNew($eSale, $eProduct, $eGrid);
			if($eGrid->notEmpty()) {
				$grids++;
			}
		}

		return $grids;

	}

	public static function getNew(Sale $eSale, \product\Product $eProduct, Grid $eGrid): Item {

		$eSale->expects(['structure', 'customer', 'shop', 'shopDate']);

		$eStructure = $eSale['structure'];

		$eItem = new \selling\Item([
				'sale' => $eSale
			])
			->fillFromSale()
			->merge([
				'name' => $eProduct->empty() ? NULL : $eProduct->getName(withPrincipal: TRUE),
				'product' => $eProduct,
				'vatRate' => \product\ProductSetting::getVatRate($eStructure, $eProduct->empty() ? $eStructure->conf(Configuration::class)['defaultVat'] : $eProduct['vat']),
				'organic' => $eProduct->empty() ? Item::NO : $eProduct['organic'],
				'qualities' => $eProduct->empty() ? new \Set() : $eProduct['qualities'],
				'locked' => \selling\Item::PRICE,
				// Une ligne qui n'existe pas encore n'a pas de quantité, et c'est une valeur, pas une
				// absence : le barème s'en sert pour dire qu'aucun palier ne s'applique.
				'number' => NULL,
				// Ni de montant : deux cases vides, et le pavé n'en verrouille aucune (`ItemUi::getLockedShown()`)
				'price' => NULL,
			]);

		if($eProduct->notEmpty()) {

			$eItem['packaging'] = NULL;
			$eItem['unitPrice'] = NULL;
			$eItem['unit'] = $eProduct['unit'];

			if($eSale['type'] === Customer::PRO) {
				$eItem['packaging'] ??= $eProduct['proPackaging'];
			}

			$eItem['unitPrice'] ??= $eProduct[$eSale['type'].'Price'];
			$eItem['unitPrice'] ??= match($eSale['type']) {
				Customer::PRO => $eProduct->calcProMagicPrice($eSale['hasVat']),
				Customer::PRIVATE => $eProduct->calcPrivateMagicPrice($eSale['hasVat']),
			};
			$eItem['unitPriceInitial'] ??= $eProduct[$eSale['type'].'PriceInitial'];

		} else {

			$eItem['unit'] = new \product\Unit();
			$eItem['unitPrice'] = NULL;
			$eItem['unitPriceInitial'] = NULL;
			$eItem['packaging'] = NULL;

		}

		GridLib::applyToItem($eItem, $eGrid);
		GridLib::applyPriceStepsToItem($eItem, $eGrid, $eSale['type']);

		return $eItem;

	}

	public static function buildFromCatalogs(Sale $eSale, \Collection $cCatalog): \Collection {

		$cOffer = \catalog\OfferLib::getByCatalogs($cCatalog);

		if($cOffer->empty()) {
			return new \Collection();
		}

		$cProduct = $cOffer
			->makeCollection(function($eOffer) {

				$eProduct = $eOffer['product'];
				$eProduct[$eOffer['type'].'Price'] = $eOffer['price'];
				$eProduct[$eOffer['type'].'PriceInitial'] = $eOffer['priceInitial'];

				return $eProduct;

			});

		self::generateItemsByCustomer($cProduct, $eSale['customer'], $eSale);

		$cItemNew = $cProduct->getColumnCollection('item');

		if(
			$eSale->offsetExists('duplicateOf') and
			$eSale['duplicateOf']->notEmpty()
		) {

			$cItemOld = ItemLib::getBySale($eSale['duplicateOf'], index: 'product');

			$cItemNew
				->map(function($eItem) use ($cItemOld) {
					$eItem['number'] = $cItemOld[$eItem['product']['id']]['number'] ?? NULL;
				});

		} else {
			$cItemNew->setColumn('number', 0);
		}

		return $cItemNew;

	}

	public static function buildFromInput(Sale $eSale, array $input, bool $errorIfEmpty, ?string $origin = NULL): \Collection {

		$eSale->expects(['customer', 'structure', 'deliveredAt']);

		if($origin === 'api') {

			$list = $input['productsList'] ?? [];
			$input = [];

			// Le corps JSON vient du client : une liste encodée une seconde fois arrive en chaîne
			if(is_array($list) === FALSE) {
				Sale::fail('productsList.list');
				return new \Collection();
			}

			foreach($list as $position => $item) {

				foreach((array)$item as $property => $value) {
					$input[$property][$position] = $value;
				}

			}

		}

		$count = count((array)($input['product'] ?? []));

		if($count === 0) {

			if($errorIfEmpty) {
				Item::fail('createEmpty');
			}

			return new \Collection();
		}

		$cItem = new \Collection();

		$fw = new \FailWatch();

		$positions = array_keys($input['product'] ?? []);

		$getProperties = self::getPropertiesCreate($origin);

		foreach($positions as $position) {

			// La date de livraison est celle de la vente, que `prepareCreate()` reporte de toute façon : le compte
			// se juge sur l'exercice qui la contient (`Item::acceptUpdateAccounting()`), avant la création
			$eItem = new Item([
				'sale' => $eSale,
				'deliveredAt' => $eSale['deliveredAt']
			])->fillFromSale();

			$eItem->buildIndex($getProperties($eItem), $input, $position, new \PropertyList('create', $origin));

			$cItem[$position] = $eItem;

		}

		if($fw->ok()) {
			self::checkMarketDuplicate($eSale, $cItem);
		}

		return $cItem;

	}

	protected static function checkMarketDuplicate(Sale $eSale, \Collection $cItem) {

		$eSale->expects(['profile']);

		if($eSale->isMarket() === FALSE) {
			return;
		}

		foreach($cItem as $eItem) {

			if($eItem['product']->empty()) {

				if(
					Item::model()
						->whereSale($eSale)
						->whereName($eItem['name'])
						->whereProduct(NULL)
						->exists()) {

					Item::fail('createDuplicateNameMarket', ['name' => $eItem['name']]);

				}

			} else {

				if(
					Item::model()
						->whereSale($eSale)
						->whereProduct($eItem['product'])
						->whereIngredientOf(NULL)
						->exists()) {

					// build() a déjà posé sur l'article le nom que la grille affiche : le relire
					// sur le produit rendrait « Grosse » là où l'écran dit « Courge - Grosse ».
					Item::fail('createDuplicateProductMarket', ['name' => encode($eItem['name'])], 'number['.$eItem['product']['id'].']');

				}

			}

		}

	}


	/**
	 * Le libellé d'un article copié dans la démonstration peut citer le numéro qu'une facture porte dans
	 * la structure d'origine, et ce numéro la désigne chez son client : il devient le numéro que la
	 * facture reçoit dans la démonstration (`DemoLib::anonymizeSales()`).
	 *
	 * @param string[] $numbers Le numéro d'origine de chaque facture, vers son numéro dans la démonstration
	 */
	public static function anonymizeDemoNumbers(\structure\Structure $eStructure, array $numbers): void {

		if($numbers === []) {
			return;
		}

		foreach(Item::model()
			->select('id', 'name')
			->whereStructure($eStructure)
			->where('name REGEXP '.Item::model()->format(self::getNumbersPattern($numbers)))
			->getCollection() as $eItem) {

			$eItem['name'] = self::getNameRenumbered($eItem['name'], $numbers);

			Item::model()
				->select('name')
				->update($eItem);

		}

	}

	/**
	 * Un numéro ne se reconnait qu'entier, sans lettre ni chiffre accolé : `2024-1` ne se lit pas dans la
	 * date `2024-11-05`. L'expression sert la requête comme le remplacement, les deux moteurs lisant les
	 * mêmes échappements et les mêmes assertions de voisinage.
	 */
	public static function getNumbersPattern(array $numbers): string {

		$numbersQuoted = array_map(fn(int|string $number) => preg_quote((string)$number, '/'), array_keys($numbers));

		return '(?<![0-9A-Za-z])('.implode('|', $numbersQuoted).')(?![0-9A-Za-z])';

	}

	public static function getNameRenumbered(string $name, array $numbers): string {

		return preg_replace_callback('/'.self::getNumbersPattern($numbers).'/', fn(array $match) => $numbers[$match[1]], $name);

	}

	/**
	 * Les espèces de référence que la structure a vendues sur douze mois, avec leur prix au
	 * particulier par unité, pour les paniers (`toolbox\CompositionLib::getSales()`) :
	 * `[id d'espèce => [fqn de l'unité => prix]]`. Une espèce vendue sans prix au particulier dans
	 * aucune unité porte un tableau vide.
	 *
	 * L'assiette est celle de la saison des ventes (`SaleProjectionLib::getItems()`),
	 * bornée à la structure : toute vente livrée compte pour dire ce que la structure cultive. Le prix
	 * ne lit que les lignes aux particuliers de prix positif, le total rapporté à la quantité livrée,
	 * comme la médiane de la communauté qu'il précède (`PriceProjectionLib`), pour que
	 * les deux se comparent. L'unité se désigne par son `fqn`, seul commun aux copies des unités que
	 * porte chaque structure.
	 *
	 * Le type du client et le prix se lisent dans les sommes, et non dans le filtre, parce qu'une
	 * même requête dit aussi ce qui est vendu aux professionnels.
	 */
	public static function getPrivatePricesByPlant(\structure\Structure $eStructure): array {

		$mItem = Item::model();

		$cPlantWithoutReference = \plant\PlantLib::getWithoutReferenceByStructures(new \Collection([$eStructure]))[$eStructure['id']];

		$mProduct = \product\Product::model()
			->select(['id'])
			->whereStructure($eStructure)
			->whereProfile(\product\Product::PLANT)
			->where('plant IS NOT NULL')
			->wherePlant('NOT IN', $cPlantWithoutReference, if: $cPlantWithoutReference->notEmpty());

		$priced = 'type = '.$mItem->format(Item::PRIVATE).' AND price > 0';

		$cItem = $mItem
			->select([
				'product' => new \Sql('product', 'int'),
				'unit' => new \Sql('unit', '?int'),
				'amount' => new \Sql('SUM(IF('.$priced.', price, 0))', 'float'),
				'quantity' => new \Sql('SUM(IF('.$priced.', number * COALESCE(packaging, 1), 0))', 'float'),
			])
			->whereStructure($eStructure)
			->whereDeliveredAt('BETWEEN', new \Sql($mItem->format(toDate(\Clock::shift('-12 months'))).' AND '.$mItem->format(\Clock::date())))
			->whereStatus(Sale::DELIVERED)
			->whereProfile('IN', [Item::SALE, Item::MARKET])
			->whereIngredientOf(NULL)
			->whereNumber('>', 0)
			->where('distribution IS NULL OR distribution != '.$mItem->format(Item::RESALE))
			->whereProduct('IN', $mProduct->getSql())
			->group([new \Sql('product'), new \Sql('unit')])
			->getCollection();

		if($cItem->empty()) {
			return [];
		}

		$cProduct = \product\Product::model()
			->select(['id', 'plant' => ['reference']])
			->whereId('IN', array_unique($cItem->getColumn('product')))
			->getCollection(index: 'id');

		$cUnit = \product\Unit::model()
			->select(['id', 'fqn'])
			->whereId('IN', array_unique(array_filter($cItem->getColumn('unit'))))
			->where('fqn IS NOT NULL')
			->getCollection(index: 'id');

		$sums = [];

		foreach($cItem as $eItem) {

			$plantId = $cProduct[$eItem['product']]['plant']['reference']['id'];

			$sums[$plantId] ??= [];

			if(
				$eItem['quantity'] > 0 and
				$eItem['unit'] !== NULL and
				$cUnit->offsetExists($eItem['unit'])
			) {

				$fqn = $cUnit[$eItem['unit']]['fqn'];

				$sums[$plantId][$fqn]['amount'] = ($sums[$plantId][$fqn]['amount'] ?? 0.0) + $eItem['amount'];
				$sums[$plantId][$fqn]['quantity'] = ($sums[$plantId][$fqn]['quantity'] ?? 0.0) + $eItem['quantity'];

			}

		}

		ksort($sums);

		$sales = [];

		foreach($sums as $plantId => $units) {

			ksort($units);

			$sales[$plantId] = array_map(fn(array $sum) => round($sum['amount'] / $sum['quantity'], 2), $units);

		}

		return $sales;

	}

}
?>
