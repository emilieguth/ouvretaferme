<?php
namespace selling;

/**
 * La page Paniers (chantier panier, lot B1) : les paniers de la structure, les compositions de celui
 * qu'on choisit, et la prochaine livraison où il part, qui mène au total à récolter.
 *
 * Maquette validée « panier-navigable » (écrans paniers, paniers-1, paniers-3).
 */
class BasketLib {

	// Les compositions d'une page, dans Paniers comme sur la fiche du produit, toutes dépliées (retours du 2026-12-05)
	const COMPOSITIONS = 10;

	public static function getByStructure(\structure\Structure $eStructure): \Collection {

		return \product\ProductLib::getBasketsByStructure($eStructure);

	}

	/**
	 * Les paniers actifs, par nom, dont les compositions sont du type du catalogue : un panier aux particuliers se
	 * compose pour eux, même s'il se vend aussi aux pros (`Sale::$type` d'une composition, `SalePage::create()`).
	 */
	public static function getByCatalog(\catalog\Catalog $eCatalog): \Collection {

		$eCatalog->expects(['structure', 'type']);

		return self::getByStructure($eCatalog['structure'])->find(
			fn(\product\Product $eProduct) => ($eProduct['private'] ? Sale::PRIVATE : Sale::PRO) === $eCatalog['type']
		);

	}

	/**
	 * Les produits composés que le passage au type Panier (migration/2026-12-05-panier-type.md)
	 * convertit, principaux non supprimés, actifs ou désactivés (décidé le 2026-12-05) :
	 * - ceux dont la famille compte trois compositions ou plus ;
	 * - ceux dont le nom contient le mot « panier », sans égard à la casse (collation de `product.name`), et dont la
	 *   famille a au moins une composition où la moitié des lignes ou plus portent un produit d'une espèce. Un nom seul
	 *   ne suffit pas : un produit composé sans légumes nommé panier est souvent un coffret.
	 */
	public static function getCompositionsToConvert(): \Collection {
		return self::getBasketsByRule([\product\Product::COMPOSITION]);
	}

	/**
	 * Les principaux des profils donnés que la règle de `getCompositionsToConvert()` prend pour des paniers.
	 */
	public static function getBasketsByRule(array $profiles): \Collection {

		$cSale = Sale::model()
			->select([
				'id',
				'compositionOf'
			])
			->whereCompositionOf('!=', NULL)
			->getCollection();

		// Les compositions dont la moitié des lignes au moins portent un produit d'une espèce ; une ligne sans
		// produit n'en porte aucune, d'où la jointure externe
		$salesPlant = Item::model()
			->select([
				'sale'
			])
			->join(\product\Product::model(), 'm2.id = m1.product', 'LEFT')
			->where('m1.profile', Item::COMPOSITION)
			->where('m1.ingredientOf IS NULL')
			->group(new \Sql('m1.sale'))
			->having('SUM(m2.plant IS NOT NULL) * 2 >= COUNT(*)')
			->getColumn('sale')
			->getIds();

		$salesPlant = array_flip($salesPlant);

		// Le nombre de compositions de chaque produit composé, et s'il en a une surtout faite de légumes
		$compositions = [];
		$plants = [];

		foreach($cSale as $eSale) {

			$productId = $eSale['compositionOf']['id'];

			$compositions[$productId] = ($compositions[$productId] ?? 0) + 1;

			if(array_key_exists($eSale['id'], $salesPlant)) {
				$plants[$productId] = TRUE;
			}

		}

		$cProduct = \product\Product::model()
			->select(['id', 'variantOf'])
			->whereProfile('IN', $profiles)
			->whereStatus('!=', \product\Product::DELETED)
			->whereId('IN', array_keys($compositions) ?: [0])
			->getCollection();

		// Le compte de chaque famille, sous l'identifiant de son principal
		$families = [];
		$familiesPlant = [];

		foreach($cProduct as $eProduct) {

			$principalId = $eProduct['variantOf']->empty() ? $eProduct['id'] : $eProduct['variantOf']['id'];

			$families[$principalId] = ($families[$principalId] ?? 0) + $compositions[$eProduct['id']];

			if(array_key_exists($eProduct['id'], $plants)) {
				$familiesPlant[$principalId] = TRUE;
			}

		}

		$idsByCompositions = array_keys(array_filter($families, fn(int $count) => $count >= 3));

		return \product\Product::model()
			->select(['id', 'structure', 'profile', 'variantOf', 'variants', 'priceMode'])
			->or(
				fn() => $this->whereId('IN', $idsByCompositions ?: [0]),
				fn() => $this
					->whereId('IN', array_keys($familiesPlant) ?: [0])
					->where('name REGEXP '.\product\Product::model()->format('\\bpanier\\b'))
			)
			->whereProfile('IN', $profiles)
			->whereVariantOf(NULL)
			->whereStatus('!=', \product\Product::DELETED)
			->getCollection(index: 'id');

	}

	/**
	 * Le panier demandé s'il est parmi ceux de la structure, le premier par nom sinon.
	 */
	public static function getSelected(\Collection $cProduct, ?int $id): \product\Product {

		if($id !== NULL and $cProduct->offsetExists($id)) {
			return $cProduct[$id];
		}

		return $cProduct->first();

	}

	/**
	 * Les compositions du produit, comme la fiche du produit et la page Paniers les montrent, par pages
	 * de `COMPOSITIONS` (retour du 2026-12-05) : toutes sur la fiche, dans Paniers celles qui valent encore à
	 * partir de `$from`, à venir comprises (retour du 2026-12-06).
	 * `compositionsFound` les compte toutes, `compositionsPage` nomme la page, et la prochaine livraison
	 * suit (`fillNextDelivery()`). Chaque composition de la
	 * page lit ses lignes, sa jauge et son ardoise.
	 */
	public static function fillCompositions(\product\Product $eProduct, ?string $from = NULL, int $page = 0): void {

		$eProduct['compositionsPage'] = $page;

		if($eProduct->isComposed()) {
			$eProduct['cSaleComposition'] = self::getCompositionsPage($eProduct, $from, $page);
			$eProduct['compositionsFound'] = $eProduct['cSaleComposition']->getFound();
		} else {
			$eProduct['cSaleComposition'] = new \Collection();
			$eProduct['compositionsFound'] = 0;
		}

		self::fillNextDelivery($eProduct);

		self::fillCompositionsDisplay($eProduct);

	}

	private static function fillCompositionsDisplay(\product\Product $eProduct): void {

		$cSale = $eProduct['cSaleComposition'];

		if($cSale->notEmpty()) {
			SaleLib::fillItems($cSale);
		}

		foreach($cSale as $eSale) {
			GridLib::applyPriceStepsByCustomer($eSale['cItem'], $eSale['customer'], $eSale['type']);
			$eSale['compositionGauge'] = CompositionLib::getGaugeBySale($eSale, $eProduct);
		}

		CompositionLib::fillSlate($cSale);

		self::fillUpcomingDeliveries($eProduct);

	}

	/**
	 * Une page des compositions, de la plus récente à la plus ancienne. Avec `$from`, celles qui valent
	 * encore ce jour-là ou après, de leur date jusqu'à la composition suivante.
	 */
	private static function getCompositionsPage(\product\Product $eProduct, ?string $from, int $page): \Collection {

		if($from !== NULL) {
			Sale::model()->where('compositionEndAt IS NULL OR compositionEndAt >= '.Sale::model()->format($from));
		}

		$cSale = Sale::model()
			->select(Sale::getSelection())
			->option('count')
			->whereCompositionOf($eProduct)
			->whereProfile(Sale::COMPOSITION)
			->sort(['deliveredAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection($page * self::COMPOSITIONS, self::COMPOSITIONS);

		return $cSale;

	}

	/**
	 * Les livraisons à venir de chaque composition, aujourd'hui compris, de sa date jusqu'à sa fin
	 * (`compositionEndAt`), avec les paniers vendus ce jour-là et les ventes qui les portent, dont la liste
	 * des ventes filtre les identifiants (`ids`) : `compositionDeliveries`, indexé par date dans l'ordre des
	 * livraisons, `number` et `sales`, vide sans livraison à venir. Les ventes comptées sont celles de
	 * `getNextDelivery()`, et un colis compte pour les paniers qu'il porte.
	 */
	public static function fillUpcomingDeliveries(\product\Product $eProduct): void {

		$eProduct->expects(['structure', 'cSaleComposition']);

		$deliveries = self::filterDelivered($eProduct['structure'])
			->select([
				'deliveredAt',
				'number' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
				// JSON_ARRAYAGG et non GROUP_CONCAT, que `group_concat_max_len` coupe sans erreur à 1 024 octets, comme dans ItemLib::getSummaryByDate()
				'sales' => new \Sql('JSON_ARRAYAGG(sale)')
			])
			->whereProduct($eProduct)
			->whereDeliveredAt('>=', \Clock::date())
			->group('deliveredAt')
			->sort(['deliveredAt' => SORT_ASC])
			->getCollection(index: 'deliveredAt')
			->makeArray(function($eItem) {
				$sales = array_unique(json_decode($eItem['sales'], TRUE));
				sort($sales);
				return ['number' => $eItem['number'], 'sales' => implode(',', $sales)];
			}, preserveKeys: TRUE);

		foreach($eProduct['cSaleComposition'] as $eSale) {

			$eSale['compositionDeliveries'] = array_filter($deliveries, fn(string $date) => (
				$date >= $eSale['deliveredAt'] and
				($eSale['compositionEndAt'] === NULL or $date <= $eSale['compositionEndAt'])
			), ARRAY_FILTER_USE_KEY);

		}

	}

	/**
	 * La prochaine livraison où le panier part, aujourd'hui compris, et la composition que portent les
	 * lignes de ce jour-là, NULL sans elle (`compositionId`). Un tableau vide quand aucune vente à venir
	 * ne porte le panier.
	 *
	 * Les ventes comptées sont confirmées, préparées ou livrées, ventes et marchés, comme celles du
	 * total à récolter. Une ligne de panier se reconnaît à son produit, jamais à sa composition : une
	 * ligne vendue avant que la composition existe n'en porte aucune.
	 */
	public static function getNextDelivery(\product\Product $eProduct): array {

		$eProduct->expects(['structure']);

		$date = self::filterDelivered($eProduct['structure'])
			->whereProduct($eProduct)
			->whereDeliveredAt('>=', \Clock::date())
			->getValue(new \Sql('MIN(deliveredAt)'));

		if($date === NULL) {
			return [];
		}

		// Les lignes d'un même jour portent la même composition, ou aucune
		$compositionId = self::filterDelivered($eProduct['structure'])
			->whereProduct($eProduct)
			->whereDeliveredAt($date)
			->getValue(new \Sql('MAX(composition)', 'int'));

		return [
			'date' => $date,
			'compositionId' => $compositionId
		];

	}

	/**
	 * La prochaine livraison du panier, et la composition qui y sera livrée : celle que portent les
	 * lignes du jour, qui partira vraiment. Sans elle, la plus récente qui commence ce jour-là ou avant
	 * et ne finit pas avant, comme le produit la choisit pour une ligne neuve
	 * (`SaleLib::delegateIngredients()`). Les compositions arrivent de la plus récente à la plus ancienne.
	 * Un produit composé qui n'est pas un panier n'a pas de livraison à annoncer.
	 */
	public static function fillNextDelivery(\product\Product $eProduct): void {

		$eProduct->expects(['cSaleComposition']);

		$eProduct['nextDelivery'] = $eProduct->isBasket() ? self::getNextDelivery($eProduct) : [];
		$eProduct['eSaleDelivered'] = new Sale();

		if($eProduct['nextDelivery'] === []) {
			return;
		}

		$date = $eProduct['nextDelivery']['date'];
		$composition = $eProduct['nextDelivery']['compositionId'];

		foreach($eProduct['cSaleComposition'] as $eSale) {

			$delivered = ($composition !== NULL) ?
				($eSale['id'] === $composition) :
				($eSale['deliveredAt'] <= $date and ($eSale['compositionEndAt'] === NULL or $eSale['compositionEndAt'] >= $date));

			if($delivered) {
				$eProduct['eSaleDelivered'] = $eSale;
				break;
			}

		}

	}

	/**
	 * Les lignes de panier qui partent en livraison. La ligne d'un avoir, en nombre négatif, ne livre rien : elle n'ouvre
	 * pas de livraison et ne retire aucun panier à celles du jour (glaçon du 2026-12-05).
	 */
	private static function filterDelivered(\structure\Structure $eStructure): ItemModel {

		return Item::model()
			->whereStructure($eStructure)
			->whereIngredientOf(NULL)
			->whereStatus('IN', [Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED])
			->whereProfile('IN', [Sale::SALE, Sale::MARKET])
			->whereNumber('>', 0);

	}

}
?>
