<?php
namespace selling;

class AnalyzeLib {

	public static function getSearch(\structure\Structure $eStructure): \Search {

		if(get_exists('type')) {
			$type = \structure\Member::GET('type', 'viewSellingType');
			\structure\MemberLib::setView('viewSellingType', $eStructure, $type);
		} else {
			$type = $eStructure->getView('viewSellingType');
		}

		if(get_exists('transaction')) {
			$transaction = \structure\Member::GET('transaction', 'viewSellingTransaction');
			\structure\MemberLib::setView('viewSellingTransaction', $eStructure, $transaction);
		} else {
			$transaction = $eStructure->getView('viewSellingTransaction');
		}

		return new \Search([
			'type' => $type,
			'transaction' => $transaction,
		], REQUEST('sort'));
		
	}

	public static function getStructureMonths(\structure\Structure $eStructure, int $year, \Search $search): \Collection {

		Item::model()->whereStructure($eStructure);

		self::filterItemStats($eStructure);

		return self::getMonths($eStructure, $year, $search);

	}

	/**
	 * Le chiffre d'affaires hors taxes livré entre deux jours inclus, sur les ventes que comptent les
	 * statistiques. Le prévisionnel financier y lit ses ventes des douze derniers mois.
	 *
	 * @return float|null NULL sans aucune vente livrée sur la période.
	 */
	public static function getStructureTurnoverBetween(\structure\Structure $eStructure, string $startDate, string $endDate): ?float {

		$eItem = self::filterStructureTurnoverBetween($eStructure, new ItemModel(), $startDate, $endDate)
			->select([
				'items' => new \Sql('COUNT(*)', 'int'),
				'turnover' => self::getNetTurnoverField(),
			])
			->get();

		return ($eItem['items'] > 0) ? (float)$eItem['turnover'] : NULL;

	}

	/**
	 * Les numéros de compte que portent les articles de ce même chiffre d'affaires. Le prévisionnel les
	 * range dans ses ventes : un article vendu sur un 75 reste une vente, qu'il ne faut pas compter une
	 * seconde fois en autres produits.
	 */
	public static function getStructureAccountNumbersBetween(\structure\Structure $eStructure, string $startDate, string $endDate): array {

		return self::filterStructureTurnoverBetween($eStructure, new ItemModel(), $startDate, $endDate)
			->select('accountNumber')
			->whereAccountNumber('!=', NULL)
			->group('accountNumber')
			->getColumn('accountNumber');

	}

	private static function filterStructureTurnoverBetween(\structure\Structure $eStructure, ItemModel $mItem, string $startDate, string $endDate): ItemModel {

		return self::filterStructureTurnover($eStructure, $mItem)
			->whereDeliveredAt('BETWEEN', new \Sql($mItem->format($startDate).' AND '.$mItem->format($endDate)));

	}

	/**
	 * Le même chiffre d'affaires mois par mois, `AAAA-MM` vers son montant, un mois sans vente livrée
	 * n'ayant pas d'entrée. `firstDate` dit d'où partent les ventes : le premier jour de la période si la
	 * structure en a livré avant, sinon le premier mois vendu de la période, NULL sans aucune vente. Le
	 * prévisionnel financier en tire le profil de ses ventes, où un mois d'avant Ouvretaferme ne vaut
	 * pas un mois sans vente.
	 *
	 * @return array Les clés `months` et `firstDate`.
	 */
	public static function getStructureTurnoverByMonthBetween(\structure\Structure $eStructure, string $startDate, string $endDate): array {

		$month = new \Sql('DATE_FORMAT(deliveredAt, "%Y-%m")', 'string');

		$cItem = self::filterStructureTurnoverBetween($eStructure, new ItemModel(), $startDate, $endDate)
			->select([
				'month' => $month,
				'turnover' => self::getNetTurnoverField(),
			])
			->group($month)
			->getCollection();

		$months = [];

		foreach($cItem as $eItem) {
			$months[$eItem['month']] = (float)$eItem['turnover'];
		}

		ksort($months, SORT_STRING);

		if($months === []) {
			$firstDate = NULL;
		} else if(self::hasStructureTurnoverBefore($eStructure, $startDate)) {
			$firstDate = $startDate;
		} else {
			$firstDate = array_key_first($months).'-01';
		}

		return [
			'months' => $months,
			'firstDate' => $firstDate,
		];

	}

	/** Une vente livrée avant ce jour, comptée comme le chiffre d'affaires du prévisionnel. */
	private static function hasStructureTurnoverBefore(\structure\Structure $eStructure, string $date): bool {

		return self::filterStructureTurnover($eStructure, new ItemModel())
			->whereDeliveredAt('<', $date)
			->exists();

	}

	/** Les articles dont le prévisionnel financier lit le chiffre d'affaires, comme les statistiques les comptent. */
	private static function filterStructureTurnover(\structure\Structure $eStructure, ItemModel $mItem): ItemModel {

		self::filterItemStats($eStructure, mItem: $mItem);
		self::filterItemComposition($eStructure, $mItem);

		return $mItem;

	}

	public static function getCustomerMonths(Customer $eCustomer, int $year): \Collection {

		Item::model()
			->where('m1.structure', $eCustomer['structure'])
			->whereCustomer($eCustomer);

		self::filterItemStats($eCustomer['structure'], defaultProfiles: TRUE);

		return self::getMonths($eCustomer['structure'], $year);

	}

	public static function getProductMonths(\product\Product $eProduct, int $year, \Search $search = new \Search(), bool $family = FALSE): \Collection {

		if($eProduct->isComposed()) {
			$search->set('doNotFilterComposition', TRUE);
		}

		Item::model()
			->select([
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
			])
			->whereProduct($eProduct, if: $family === FALSE)
			->whereProductVariantOf($eProduct, if: $family)
			->where('number != 0');

		self::filterItemStats($eProduct['structure']);

		return self::getMonths($eProduct['structure'], $year, $search);

	}

	public static function getProductsMonths(\structure\Structure $eStructure, \Collection $cProduct, int $year, \Search $search = new \Search()): \Collection {

		if($cProduct->empty()) {
			return new \Collection();
		}

		if($search->get('type')) {
			Item::model()->where('m2.type', $search->get('type'));
		}

		self::filterItemStats($eStructure, TRUE);

		$ccItem = Item::model()
			->select([
				'month' => new \Sql('EXTRACT(MONTH FROM deliveredAt)', 'int'),
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * m1.number)', 'float'),
				'turnover' => self::getNetTurnoverField(),
				'unit' => \product\Unit::getSelection(),
				'average' => new \Sql(self::getNetTurnoverSum().' / SUM(IF(packaging IS NULL, 1, packaging) * m1.number)', 'float')
			])
			->join(Customer::model(), 'm1.customer = m2.id')
			->where('m1.number != 0')
			->where('m1.deliveredAt', 'BETWEEN', self::getYearsBetween($year, $year))
			->whereProduct('IN', $cProduct)
			->group(new \Sql('m1_month, unit'))
			->sort(new \Sql('m1_month DESC'))
			->getCollection(NULL, NULL, ['month', NULL]);

		$cItemMonth = new \Collection();

		foreach($ccItem as $cItem) {

			$eItem = $cItem->first();
			$eItem['turnover'] = $cItem->sum('turnover');
			$eItem['cItem'] = $cItem;

			$cItemMonth[$eItem['month']] = $eItem;

		}

		return $cItemMonth;
	}

	private static function getMonths(\structure\Structure $eStructure, int $year, \Search $search = new \Search()): \Collection {

		$search->filter('type', fn($type) => Item::model()->whereType($type));

		if($search->has('unit')) {
			Item::model()->whereUnit($search->get('unit'));
		}

		if($search->get('doNotFilterComposition') !== TRUE) {
			self::filterItemComposition($eStructure);
		}

		return Item::model()
			->select([
				'month' => new \Sql('EXTRACT(MONTH FROM deliveredAt)', 'int'),
				'products' => new \Sql('COUNT(DISTINCT product)'),
				'customers' => new \Sql('COUNT(DISTINCT customer)'),
				'turnover' => self::getNetTurnoverField(),
				'turnoverPrivate' => new \Sql('ROUND(SUM(IF(type="'.Customer::PRIVATE.'", netPriceExcludingVat, 0)), 2)', 'float'),
				'turnoverPro' => new \Sql('ROUND(SUM(IF(type="'.Customer::PRO.'", netPriceExcludingVat, 0)), 2)', 'float')
			])
			->whereDeliveredAt('BETWEEN', self::getYearsBetween($year, $year))
			->group(new \Sql('month'))
			->sort(new \Sql('month DESC'))
			->getCollection(NULL, NULL, ['month']);

	}

	public static function getStructureWeeks(\structure\Structure $eStructure, int $year, \Search $search): \Collection {

		Item::model()->whereStructure($eStructure);

		self::filterItemStats($eStructure);

		return self::getWeeks($eStructure, $year, $search);

	}

	public static function getCustomerWeeks(Customer $eCustomer, int $year): \Collection {

		Item::model()
			->where('m1.structure', $eCustomer['structure'])
			->whereCustomer($eCustomer);

		self::filterItemStats($eCustomer['structure'], defaultProfiles: TRUE);

		return self::getWeeks($eCustomer['structure'], $year);

	}

	public static function getProductWeeks(\product\Product $eProduct, int $year, \Search $search = new \Search(), bool $family = FALSE): \Collection {

		if($eProduct->isComposed()) {
			$search->set('doNotFilterComposition', TRUE);
		}

		Item::model()
			->whereProduct($eProduct, if: $family === FALSE)
			->whereProductVariantOf($eProduct, if: $family)
			->select([
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
			])
			->where('number != 0');

		self::filterItemStats($eProduct['structure']);

		return self::getWeeks($eProduct['structure'], $year, $search);

	}

	public static function getProductsWeeks(\structure\Structure $eStructure, \Collection $cProduct, int $year, \Search $search = new \Search()): \Collection {

		Item::model()
			->whereProduct('IN', $cProduct)
			->select([
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
			])
			->where('number != 0');

		self::filterItemStats($eStructure);

		return self::getWeeks($eStructure, $year, $search);

	}

	private static function getWeeks(\structure\Structure $eStructure, int $year, \Search $search = new \Search()): \Collection {

		$search->filter('type', fn($type) => Item::model()->whereType($type));

		if($search->has('unit')) {
			Item::model()->whereUnit($search->get('unit'));
		}

		if($search->get('doNotFilterComposition') !== TRUE) {
			self::filterItemComposition($eStructure);
		}

		return Item::model()
			->select([
				'week' => new \Sql('WEEK(deliveredAt, 1)', 'int'),
				'turnover' => self::getNetTurnoverField()
			])
			->whereDeliveredAt('BETWEEN', self::getYearsBetween($year, $year))
			->group(new \Sql('week'))
			->sort(new \Sql('week DESC'))
			->getCollection(NULL, NULL, ['week']);

	}

	public static function getStructureCustomers(\structure\Structure $eStructure, int $year, ?int $month, ?string $week, \Search $search): \Collection {

		Item::model()->where('m1.structure', $eStructure);

		return self::getCustomers($eStructure, $year, $month, $week, $search);

	}

	public static function getShopCustomers(\shop\Shop $eShop, \structure\Structure $eStructure, int $year, ?int $month, ?string $week): \Collection {

		Item::model()->whereShop($eShop);

		return self::getCustomers($eStructure, $year, $month, $week);

	}

	public static function getProductCustomers(\product\Product $eProduct, int $year, \Search $search = new \Search(), bool $family = FALSE): \Collection {

		if($eProduct->isComposed()) {
			$search->set('doNotFilterComposition', TRUE);
		}

		return self::getProductsCustomers($eProduct['structure'], new \Collection([$eProduct]), $year, $search, $family);
	}

	public static function getProductsCustomers(\structure\Structure $eStructure, \Collection $cProduct, int $year, \Search $search = new \Search(), bool $family = FALSE): \Collection {

		Item::model()
			->select([
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * m1.number)', 'float'),
			])
			->whereProduct('IN', $cProduct, if: $family === FALSE)
			->whereProductVariantOf('IN', $cProduct, if: $family)
			->where('m1.number != 0');

		return self::getCustomers($eStructure, $year, NULL, NULL, $search);

	}

	private static function getCustomers(\structure\Structure $eStructure, int $year, ?int $month, ?string $week, \Search $search = new \Search()): \Collection {

		$search->filter('type', fn($type) => Item::model()->where('m2.type', $type));

		if($search->has('unit')) {
			Item::model()->where('m1.unit', $search->get('unit'));
		}

		self::filterItemStats($eStructure, TRUE);

		if($search->get('doNotFilterComposition') !== TRUE) {
			self::filterItemComposition($eStructure);
		}

		return Item::model()
			->select([
				'year' => new \Sql('EXTRACT(YEAR FROM deliveredAt)', 'int'),
				'customer' => ['type', 'name'],
				'turnover' => self::getNetTurnoverField()
			])
			->join(Customer::model(), 'm1.customer = m2.id')
			->where('m1.deliveredAt', 'BETWEEN', self::getYearsBetween($year - 1, $year))
			->where($month ? 'EXTRACT(MONTH FROM deliveredAt) = '.$month : NULL)
			->where(is_week($week) ? 'WEEK(deliveredAt, 1) = '.week_number($week) : NULL)
			->group(['m1_year', 'customer'])
			->sort(new \Sql('m1_turnover DESC'))
			->getCollection(NULL, NULL, ['year', 'customer']);

	}

	public static function getProductUnits(\product\Product $eProduct, int $year, \Search $search = new \Search(), bool $family = FALSE): \Collection {

		$search->filter('type', fn($type) => Item::model()->whereType($type));

		self::filterItemStats($eProduct['structure'], TRUE);

		return Item::model()
			->select([
				'unit' => \product\UnitElement::getSelection(),
				'turnover' => self::getNetTurnoverField()
			])
			->whereProduct($eProduct, if: $family === FALSE)
			->whereProductVariantOf($eProduct, if: $family)
			->whereDeliveredAt('BETWEEN', self::getYearsBetween($year, $year))
			->group(['unit'])
			->sort(['turnover' => SORT_DESC])
			->getCollection(NULL, NULL, ['unit']);
	}

	public static function getProductTypes(\product\Product $eProduct, int $year, \Search $search = new \Search(), bool $family = FALSE): \Collection {
		return self::getProductsTypes($eProduct['structure'], new \Collection([$eProduct]), $year, $search, $family);
	}

	public static function getProductsTypes(\structure\Structure $eStructure, \Collection $cProduct, int $year, \Search $search = new \Search(), bool $family = FALSE): \Collection {

		Item::model()
			->whereProduct('IN', $cProduct, if: $family === FALSE)
			->whereProductVariantOf('IN', $cProduct, if: $family);

		Item::model()
			->select([
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * m1.number)', 'float'),
			])
			->where('m1.number != 0');

		return self::getTypes($eStructure, $year, NULL, NULL, $search);

	}

	private static function getTypes(\structure\Structure $eStructure, int $year, ?int $month, ?string $week, \Search $search = new \Search()): \Collection {

		$search->filter('type', fn($type) => Item::model()->where('m2.type', $type));

		self::filterItemStats($eStructure, TRUE);

		return Item::model()
			->select([
				'year' => new \Sql('EXTRACT(YEAR FROM deliveredAt)', 'int'),
				'type',
				'turnover' => self::getNetTurnoverField()
			])
			->join(Customer::model(), 'm1.customer = m2.id')
			->where('m1.deliveredAt', 'BETWEEN', self::getYearsBetween($year - 1, $year))
			->where($month ? 'EXTRACT(MONTH FROM deliveredAt) = '.$month : NULL)
			->where(is_week($week) ? 'WEEK(deliveredAt, 1) = '.week_number($week) : NULL)
			->group(['m1_year', 'm1_type'])
			->sort(new \Sql('m1_type'))
			->getCollection(NULL, NULL, ['year', 'type']);

	}

	public static function getMonthlyStructureCustomers(\structure\Structure $eStructure, int $year, \Search $search): \Collection {

		Item::model()->where('m1.structure', $eStructure);

		return self::getMonthlyCustomers($eStructure, $year, $search);

	}

	private static function getMonthlyCustomers(\structure\Structure $eStructure, int $year, \Search $search = new \Search()): \Collection {

		$search->filter('type', fn($type) => Item::model()->where('m2.type', $type));

		self::filterItemStats($eStructure, TRUE);

		return Item::model()
			->select([
				'month' => new \Sql('EXTRACT(MONTH FROM deliveredAt)', 'int'),
				'customer',
				'turnover' => self::getNetTurnoverField()
			])
			->join(Customer::model(), 'm1.customer = m2.id')
			->where('m1.deliveredAt', 'BETWEEN', self::getYearsBetween($year, $year))
			->group(['customer', 'm1_month'])
			->sort(new \Sql('m1_turnover DESC'))
			->getCollection(NULL, NULL, ['customer', 'month']);

	}

	public static function getGlobalTurnover(\structure\Structure $eStructure, array $years, ?int $month, ?string $week, \Search $search = new \Search()): \Collection {

		$search->filter('type', fn($type) => Sale::model()->whereType($type));

		self::filterSaleStats($eStructure);

		return Sale::model()
			->select([
				'turnover' => self::getTurnoverField(),
				'year' => new \Sql('EXTRACT(YEAR FROM deliveredAt)', 'int'),
			])
			->whereStructure($eStructure)
			->where(new \Sql('EXTRACT(YEAR FROM deliveredAt)'), 'IN', $years)
			->where($month ? 'EXTRACT(MONTH FROM deliveredAt) = '.$month : NULL)
			->where(is_week($week) ? 'WEEK(deliveredAt, 1) = '.week_number($week) : NULL)
			->group(new \Sql('year'))
			->sort(new \Sql('year DESC'))
			->getCollection(index: 'year');

	}

	public static function getShopTurnover(\shop\Shop $eShop, \structure\Structure $eStructure, array $years, ?int $month, ?string $week): \Collection {

		self::filterSaleStats($eStructure);

		return Sale::model()
			->select([
				'turnover' => self::getTurnoverField(),
				'year' => new \Sql('EXTRACT(YEAR FROM deliveredAt)', 'int'),
			])
			->whereShop($eShop)
			->whereStructure($eStructure)
			->where(new \Sql('EXTRACT(YEAR FROM deliveredAt)'), 'IN', $years)
			->where($month ? 'EXTRACT(MONTH FROM deliveredAt) = '.$month : NULL)
			->where(is_week($week) ? 'WEEK(deliveredAt, 1) = '.week_number($week) : NULL)
			->group(new \Sql('year'))
			->sort(new \Sql('year DESC'))
			->getCollection(index: 'year');

	}

	public static function getCustomerTurnover(Customer $eCustomer, ?int $year = NULL): \Collection {

		if($year !== NULL and \Clock::year() - $year > 2) {
			$min = $year - 2;
			$max = $year + 2;
			Sale::model()->where(new \Sql('EXTRACT(YEAR FROM deliveredAt)'), 'BETWEEN', new \Sql($min.' AND '.$max));
		}

		self::filterSaleStats($eCustomer['structure'], defaultProfiles: TRUE);

		return Sale::model()
			->select([
				'turnover' => self::getTurnoverField(),
				'year' => new \Sql('EXTRACT(YEAR FROM deliveredAt)', 'int'),
			])
			->whereCustomer($eCustomer)
			->group(new \Sql('year'))
			->sort(new \Sql('year DESC'))
			->getCollection(0, 5);

	}

	public static function fillForReport(\structure\Structure $eStructure, \Collection $cProduct, ?string $firstSale, ?string $lastSale): void {

		if($firstSale === NULL and $lastSale === NULL) {

			$cProduct->setColumn('sales', new Item([
				'turnover' => 0.0,
				'quantity' => 0.0
			]));

			return;
		}

		self::filterItemStats($eStructure);
		self::filterItemComposition($eStructure);

		\product\Product::model()
			->select([
				'sales' => Item::model()
					->select([
						'turnover' => new \Sql('ROUND(SUM(netPriceExcludingVat), 2)', 'float'),
						'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
					])
					->whereDeliveredAt('BETWEEN', new \Sql(Item::model()->format($firstSale).' AND '.Item::model()->format($lastSale)), if: $firstSale !== NULL and $lastSale !== NULL)
					->whereDeliveredAt('>=', new \Sql(Item::model()->format($firstSale)), if: $firstSale !== NULL and $lastSale === NULL)
					->whereDeliveredAt('<=', new \Sql(Item::model()->format($lastSale)), if: $firstSale === NULL and $lastSale !== NULL)
					->group('product')
					->delegateElement('product')
			])
			->get($cProduct);

	}

	public static function getProductYear(\structure\Structure $eStructure, \product\Product $eProduct, ?int $year = NULL, \Search $search = new \Search(), bool $family = FALSE): \Collection {

		if($eProduct->isComposed()) {
			$search->set('doNotFilterComposition', TRUE);
		}

		return self::getProductsYear($eStructure, new \Collection([$eProduct]), $year, $search, $family);

	}

	public static function getProductsYear(\structure\Structure $eStructure, \Collection $cProduct, ?int $year = NULL, \Search $search = new \Search(), bool $family = FALSE): \Collection {

		if($cProduct->empty()) {
			return new \Collection();
		}

		if($year !== NULL and \Clock::year() - $year > 2) {
			$min = $year - 2;
			$max = $year + 2;
			Sale::model()->where(new \Sql('EXTRACT(YEAR FROM deliveredAt)'), 'BETWEEN', new \Sql($min.' AND '.$max));
		}

		$search->filter('type', fn($type) => Item::model()->whereType($type));

		if($search->has('unit')) {
			Item::model()->whereUnit($search->get('unit'));
		}

		self::filterItemStats($eStructure);
		self::filterSaleStats($eStructure);

		if($search->get('doNotFilterComposition') !== TRUE) {
			self::filterItemComposition($eStructure);
		}

		$cItemYear = Item::model()
			->select([
				'turnover' => self::getNetTurnoverField(),
				'turnoverGlobal' => new SaleModel()
					->select([
						'year' => new \Sql('EXTRACT(YEAR FROM deliveredAt)', 'float')
					])
					->whereStructure($cProduct->first()['structure'])
					->group(new \Sql('year'))
					->delegateProperty('year', self::getTurnoverField(), propertyParent: 'year'),
				'year' => new \Sql('EXTRACT(YEAR FROM deliveredAt)', 'int'),
			])
			->whereProduct('IN', $cProduct, if: $family === FALSE)
			// Le total d'un principal se lit sur l'axe de famille, indexé depuis L0
			->whereProductVariantOf('IN', $cProduct, if: $family)
			->group(new \Sql('year'))
			->sort(new \Sql('year DESC'))
			->getCollection(0, 5);

		// Une année dont la structure n'a rien vendu, ou seulement des avoirs, n'a pas de part à donner
		foreach($cItemYear as $eItemYear) {
			$eItemYear['share'] = ($eItemYear['turnoverGlobal'] > 0) ? $eItemYear['turnover'] / $eItemYear['turnoverGlobal'] * 100 : NULL;
		}

		return $cItemYear;

	}

	// Le chiffre d'affaires de l'année et de la précédente, posé en `eItemTotal` sur chaque ligne de
	// la liste des produits (\product\ProductLib::getByStructure()).
	public static function getProductListSelection(\structure\Structure $eStructure, string $turnoverProperty): array {

		self::filterItemStats($eStructure);
		self::filterItemComposition($eStructure);

		return [
			'eItemTotal' => Item::model()
				->select([
					$turnoverProperty,
					'all' => new \Sql('ROUND(SUM(netPriceExcludingVat), 2)', 'float'),
					'year' => new \Sql('SUM(IF(EXTRACT(YEAR FROM deliveredAt) = '.\Clock::year().', '.self::getNetTurnoverString().', 0))', 'float'),
					'yearBefore' => new \Sql('SUM(IF(EXTRACT(YEAR FROM deliveredAt) = '.(\Clock::year() - 1).', '.self::getNetTurnoverString().', 0))', 'float'),
				])
				->where(new \Sql('EXTRACT(YEAR FROM deliveredAt)'), 'IN', [\Clock::year(), \Clock::year() - 1])
				->group([$turnoverProperty])
				->delegateElement($turnoverProperty)
		];

	}

	public static function getProductsTurnover(\structure\Structure $eStructure, \Collection $cProduct, int $year, \Search $search = new \Search()): \Collection {

		$search->filter('type', fn($type) => Item::model()->whereType($type));

		self::filterItemStats($eStructure);
		self::filterSaleStats($eStructure);
		self::filterItemComposition($eStructure);

		return Item::model()
			->select([
				'index' => new \Sql('CONCAT(product, "-", COALESCE(unit, 0))'),
				'turnover' => self::getNetTurnoverField(),
				'unit' => \product\UnitElement::getSelection(),
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * number)', 'float'),
				'product'
			])
			->whereProduct('IN', $cProduct)
			->whereDeliveredAt('BETWEEN', self::getYearsBetween($year, $year))
			->group(['product', 'unit'])
			->sort(['turnover' => SORT_DESC])
			->getCollection(index: 'index');

	}

	public static function getStructureProductVariants(\structure\Structure $eStructure, \Collection $cProductPrincipal, ?int $year = NULL, ?int $month = NULL, ?string $week = NULL, \Search $search = new \Search()): \Collection {

		$ccItemVariant = new \Collection();

		if($cProductPrincipal->empty()) {
			return $ccItemVariant;
		}

		Item::model()
			->where('m1.structure', $eStructure)
			->whereProductVariantOf('IN', $cProductPrincipal);

		self::filterItemStats($eStructure, TRUE);

		foreach(self::getProducts($eStructure, $year, $month, $week, $search, family: FALSE) as $key => $eItem) {

			$eProductPrincipal = $eItem['product']['variantOf'];

			if($eProductPrincipal->empty()) {
				continue;
			}

			$keyFamily = self::getProductKey($eProductPrincipal, $eItem['unit']);

			if($ccItemVariant->offsetExists($keyFamily) === FALSE) {
				$ccItemVariant[$keyFamily] = new \Collection();
			}

			$ccItemVariant[$keyFamily][$key] = $eItem;

		}

		return $ccItemVariant;

	}

	public static function getProductKey(\product\Product $eProduct, \product\Unit $eUnit): string {
		return $eProduct['id'].'-'.($eUnit->empty() ? 0 : $eUnit['id']);
	}

	public static function getSaleProducts(Sale $eSale, bool $displayExcludingVat = TRUE): \Collection {

		Item::model()->where('m1.sale', $eSale);

		return self::getProducts($eSale['structure'], field: $displayExcludingVat ? self::getNetTurnoverSum() : 'SUM(IF(m1.profile = "'.Sale::PURCHASE.'", -1, 1) * price)', family: FALSE);

	}

	public static function getStructureProducts(\structure\Structure $eStructure, int $year, ?int $month, ?string $week, \Search $search): \Collection {

		Item::model()->where('m1.structure', $eStructure);

		self::filterItemStats($eStructure, TRUE);

		return self::getProducts($eStructure, $year, $month, $week, $search);

	}

	public static function getShopProducts(\shop\Shop $eShop, \structure\Structure $eStructure, int $year, ?int $month, ?string $week): \Collection {

		Item::model()->whereShop($eShop);

		self::filterItemStats($eStructure, TRUE);

		return self::getProducts($eStructure, $year, $month, $week);

	}

	public static function getCustomerProducts(Customer $eCustomer, int $year, ?int $month = NULL, ?string $week = NULL): \Collection {

		Item::model()
			->where('m1.structure', $eCustomer['structure'])
			->whereCustomer($eCustomer);

		self::filterItemStats($eCustomer['structure'], TRUE, defaultProfiles: TRUE);

		return self::getProducts($eCustomer['structure'], $year, $month, $week);

	}

	/**
	 * Les ventes livrées entre deux jours inclus cumulées par produit et par unité, comme les onglets Produits
	 * et Boutiques de l'analyse des ventes les cumulent sur une année, un mois ou une semaine
	 * (`getStructureProducts()`, `getShopProducts()`), avec une boutique (`$eShop`) ou un marché (`$eSaleMarket`)
	 * pour seul filtre. L'API externe y lit son cumul (`saleItemStats`, `Item_0_1beta.a.php`).
	 *
	 * `$step` découpe le cumul par mois ou par semaine (`SellingSetting::PRODUCTS_STEPS`), une ligne par produit, unité
	 * et pas, pour qu'une évolution dans le temps se lise en une requête. `$eProductPrincipal` et `$ePlant` bornent le
	 * cumul à un produit principal ou aux produits principaux d'une espèce : les lignes cumulent les variantes sur leur
	 * principal (`productVariantOf`), le filtre porte donc sur la même colonne.
	 *
	 * Les profils et l'affichage des paniers ne se lisent pas dans les vues de l'adhésion
	 * (`Sale::getStatsProfiles()`, `viewAnalyzeComposition`) : sous un jeton, ils feraient dépendre le cumul
	 * des réglages d'écran de la personne qui l'a autorisé. `$profiles` vient de `getProductsProfiles()`, et
	 * un panier compte comme un panier, l'affichage par défaut de la page.
	 */
	public static function getProductsBetween(\structure\Structure $eStructure, string $dateFrom, string $dateTo, array $profiles, \shop\Shop $eShop = new \shop\Shop(), Sale $eSaleMarket = new Sale(), ?string $step = NULL, \product\Product $eProductPrincipal = new \product\Product(), \plant\Plant $ePlant = new \plant\Plant()): \Collection {

		$mItem = Item::model();

		$mItem
			->where('m1.deliveredAt', 'BETWEEN', [$dateFrom, $dateTo])
			->where('m1.shop', $eShop, if: $eShop->notEmpty())
			->where('m1.sale', $eSaleMarket, if: $eSaleMarket->notEmpty())
			->where('m1.productVariantOf', $eProductPrincipal, if: $eProductPrincipal->notEmpty());

		if($ePlant->notEmpty()) {

			$mItem->where('m1.productVariantOf', 'IN', new \product\ProductModel()
				->select('id')
				->whereStructure($eStructure)
				->wherePlant($ePlant)
				->getSql());

		}

		self::filterItemStats($eStructure, TRUE, profiles: $profiles);

		return self::getProducts($eStructure, composition: \structure\Member::COMPOSITION, step: $step);

	}

	/**
	 * Une période de `getProductsBetween()` couvre au plus `SellingSetting::PRODUCTS_PERIOD_MAX` jours, bornes comprises.
	 */
	public static function acceptProductsPeriod(string $dateFrom, string $dateTo): bool {
		return (int)new \DateTimeImmutable($dateFrom)->diff(new \DateTimeImmutable($dateTo))->format('%a') < SellingSetting::PRODUCTS_PERIOD_MAX;
	}

	/**
	 * Les profils de vente d'un cumul : `Sale::SALE` pour ce qui n'est pas passé par la caisse, livraisons
	 * d'abonnement comprises, `Sale::MARKET` pour les marchés, et sans choix les trois profils que compte la vue Ventes de la
	 * page. Les achats n'en sont jamais. Sans `$withMarket`, les marchés sortent du cumul.
	 */
	public static function getProductsProfiles(?string $profile, bool $withMarket): array {

		$profiles = match($profile) {
			Sale::SALE => [Sale::SALE, Sale::PASS],
			Sale::MARKET => [Sale::MARKET],
			NULL => [Sale::SALE, Sale::MARKET, Sale::PASS],
		};

		return $withMarket ? $profiles : array_values(array_diff($profiles, [Sale::MARKET]));

	}

	private static function getProducts(\structure\Structure $eStructure, ?int $year = NULL, ?int $month = NULL, ?string $week = NULL, \Search $search = new \Search(), ?string $field = NULL, bool $family = TRUE, ?string $composition = NULL, ?string $step = NULL): \Collection {

		if($search->get('type')) {
			Item::model()->where('m2.type', $search->get('type'));
		}

		if($year !== NULL) {
			Item::model()->where('m1.deliveredAt', 'BETWEEN', self::getYearsBetween($year, $year));
		}

		self::filterItemComposition($eStructure, display: $composition);

		$field ??= self::getNetTurnoverSum();

		$column = $family ? 'productVariantOf' : 'product';

		$cItem = Item::model()
			->select([
				'index' => new \Sql('CONCAT('.$column.', "-", COALESCE(unit, 0))'),
				$column => \product\ProductElement::getSelection(),
				'unit' => \product\Unit::getSelection(),
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * m1.number)', 'float'),
				'turnover' => new \Sql($field, 'float'),
				'average' => new \Sql($field.' / SUM(IF(packaging IS NULL, 1, packaging) * m1.number)', 'float'),
				'containsComposition' => new \Sql('SUM(composition IS NOT NULL) > 0', 'bool'),
				'containsIngredient' => new \Sql('SUM(ingredientOf IS NOT NULL) > 0', 'bool'),
				// Le premier jour du pas, comme une série du bilan d'une formation
				...($step !== NULL ? ['date' => \learning\UsageLib::getStepSql('m1.deliveredAt', $step)] : []),
			])
			->join(Customer::model(), 'm1.customer = m2.id')
			->where('m1.structure', $eStructure)
			->where('m1.number != 0')
			->where($month ? 'EXTRACT(MONTH FROM deliveredAt) = '.$month : NULL)
			->where(is_week($week) ? 'WEEK(deliveredAt, 1) = '.week_number($week) : NULL)
			->where($column, '!=', NULL)
			// Avec un pas, une ligne par produit, unité et pas, du plus ancien pas au plus récent
			->group($step !== NULL ? new \Sql('m1_'.$column.', m1.unit, m1_date') : [$column, 'unit'])
			->sort(new \Sql($step !== NULL ? 'm1_date ASC, m1_turnover DESC' : 'm1_turnover DESC'))
			// La clé d'une ligne découpée prend son pas en PHP : écrit dans la sélection, le pas d'index ne serait pas celui du
			// GROUP BY pour MySQL (only_full_group_by)
			->getCollection(index: $step !== NULL ? [fn(Item $eItem) => $eItem['index'].'-'.$eItem['date']] : 'index');

		if($family) {
			$cItem->setColumn('product', fn($eItem) => $eItem['productVariantOf']);
		}

		return $cItem;

	}

	/**
	 * `$display` choisit la vue pour cette lecture seule, sans changer celle que la personne a choisie
	 * (`viewAnalyzeComposition`) : « Total à récolter » ouvre ainsi le récapitulatif sur ses produits.
	 */
	public static function filterItemComposition(\structure\Structure $eStructure, ?ItemModel $mItem = NULL, ?string $display = NULL) {

		$display ??= $eStructure->getView('viewAnalyzeComposition');

		($mItem ?? Item::model())
			->whereIngredientOf(NULL, if: $display === \structure\Member::COMPOSITION)
			->whereComposition(new Sale(), if: $display === \structure\Member::INGREDIENT);

	}

	public static function filterItemStats(\structure\Structure $eStructure, bool $join = FALSE, ?ItemModel $mItem = NULL, bool $defaultProfiles = FALSE, ?array $profiles = NULL) {

		$mItem ??= Item::model();
		$profiles ??= $defaultProfiles ? [Sale::SALE, Sale::MARKET, Sale::PASS, Sale::PURCHASE] : Sale::getStatsProfiles($eStructure);

		if($join) {

			$mItem
				->where('m1.structure', $eStructure['id'])
				->where('m1.status', Sale::DELIVERED)
				->where('m1.profile', 'IN', $profiles)
				->where('m1.netPriceExcludingVat', '!=', NULL);

		} else {

			$mItem
				->whereStructure($eStructure)
				->whereStatus(Sale::DELIVERED)
				->whereProfile('IN', $profiles)
				->whereNetPriceExcludingVat('!=', NULL);

		}

		$mItem->where(ItemLib::getNotPassSubscriptionSql());

	}

	public static function filterSaleStats(\structure\Structure $eStructure, ?SaleModel $mSale = NULL, bool $defaultProfiles = FALSE) {

		$mSale ??= Sale::model();

		// La souscription d'un abonnement sort, comme ses lignes de `filterItemStats()`
		$mSale
			->whereStructure($eStructure)
			->wherePreparationStatus(Sale::DELIVERED)
			->whereProfile('IN', $defaultProfiles ? [Sale::SALE, Sale::MARKET, Sale::PASS, Sale::PURCHASE] : Sale::getStatsProfiles($eStructure))
			->wherePass(NULL)
			->wherePriceExcludingVat('!=', NULL);

	}

	public static function getMonthlyStructureProducts(\structure\Structure $eStructure, int $year, \Search $search): \Collection {

		Item::model()->where('m1.structure', $eStructure);

		return self::getMonthlyProducts($eStructure, $year, $search);

	}

	public static function getMonthlyShopProducts(\shop\Shop $eShop, \structure\Structure $eStructure, int $year): \Collection {

		Item::model()->whereShop($eShop);

		return self::getMonthlyProducts($eStructure, $year);

	}

	public static function getProductVariants(\product\Product $eProductPrincipal, int $year, \Search $search = new \Search()): \Collection {

		$eStructure = $eProductPrincipal['structure'];

		Item::model()
			->where('m1.structure', $eStructure)
			->whereProductVariantOf($eProductPrincipal);

		if($search->has('unit')) {
			Item::model()->whereUnit($search->get('unit'));
		}

		self::filterItemStats($eStructure, TRUE);

		return self::getProducts($eStructure, $year, search: $search, family: FALSE);

	}

	public static function getMonthlyStructureProductVariants(\structure\Structure $eStructure, \Collection $cProductPrincipal, int $year, \Search $search = new \Search()): \Collection {

		if($cProductPrincipal->empty()) {
			return new \Collection();
		}

		Item::model()
			->where('m1.structure', $eStructure)
			->whereProductVariantOf('IN', $cProductPrincipal);

		return self::getMonthlyProducts($eStructure, $year, $search, family: FALSE);

	}

	private static function getMonthlyProducts(\structure\Structure $eStructure, int $year, \Search $search = new \Search(), bool $family = TRUE): \Collection {

		if($search->get('type')) {
			Item::model()->where('m2.type', $search->get('type'));
		}

		self::filterItemStats($eStructure, TRUE);
		self::filterItemComposition($eStructure);

		$column = $family ? 'productVariantOf' : 'product';

		return Item::model()
			->select([
				'month' => new \Sql('EXTRACT(MONTH FROM deliveredAt)', 'int'),
				$column,
				'unit',
				'quantity' => new \Sql('SUM(IF(packaging IS NULL, 1, packaging) * m1.number)', 'float'),
				'turnover' => self::getNetTurnoverField(),
				'average' => new \Sql(self::getNetTurnoverSum().' / SUM(IF(packaging IS NULL, 1, packaging) * m1.number)', 'float')
			])
			->join(Customer::model(), 'm1.customer = m2.id')
			->where('m1.deliveredAt', 'BETWEEN', self::getYearsBetween($year, $year))
			->where('m1.number != 0')
			->where($column, '!=', NULL)
			->group(new \Sql('m1_'.$column.', m1.unit, m1_month'))
			->getCollection(index: [$column, self::getUnitIndex(), 'month']);

	}

	/**
	 * La clé d'unité des agrégats mensuels, 0 pour une vente sans unité, comme getProductKey().
	 * Indexée par l'unité elle-même, une unité vide prend la clé '' à un niveau intermédiaire, et
	 * au dernier niveau la clé suivante de la liste, qui peut être celle d'une autre unité de la
	 * structure : les deux lignes s'écrasent alors.
	 * getCollection() lie l'index à son modèle : la closure ne dépend donc pas de self.
	 */
	private static function getUnitIndex(): \Closure {
		return fn(Item $eItem) => $eItem['unit']->empty() ? 0 : $eItem['unit']['id'];
	}

	public static function getStructurePlants(\structure\Structure $eStructure, int $year, ?int $month, ?string $week, \Search $search): \Collection {

		Item::model()->where('m1.structure', $eStructure);

		return self::getPlants($eStructure, $year, $month, $week, $search);

	}

	public static function getShopPlants(\shop\Shop $eShop, \structure\Structure $eStructure, int $year, ?int $month, ?string $week): \Collection {

		Item::model()->where('m1.shop', $eShop);

		return self::getPlants($eStructure, $year, $month, $week);

	}

	public static function getPlants(\structure\Structure $eStructure, int $year, ?int $month = NULL, ?string $week = NULL, \Search $search = new \Search()): \Collection {

		if($search->get('type')) {
			Item::model()->where('m3.type', $search->get('type'));
		}

		if($search->get('plant')) {
			Item::model()->where('m2.plant', $search->get('plant'));
		}

		self::filterItemStats($eStructure, TRUE);
		self::filterItemComposition($eStructure);

		$ccItemPlant = Item::model()
			->select([
				'quantity' => new \Sql('SUM(IF(m1.packaging IS NULL, 1, m1.packaging) * m1.number)', 'float'),
				'turnover' => self::getNetTurnoverField(),
				'unit' => \product\Unit::getSelection(),
				'average' => new \Sql(self::getNetTurnoverSum().'  / SUM(IF(m1.packaging IS NULL, 1, m1.packaging) * m1.number)', 'float'),
				'containsComposition' => new \Sql('SUM(composition IS NOT NULL) > 0', 'bool'),
				'containsIngredient' => new \Sql('SUM(ingredientOf IS NOT NULL) > 0', 'bool')
			])
			->join(\product\Product::model()
				->select([
					'plant' => ['vignette', 'fqn', 'name'],
				]), 'm1.product = m2.id')
			->join(Customer::model(), 'm1.customer = m3.id')
			->where('m1.number != 0')
			->where('m1.deliveredAt', 'BETWEEN', self::getYearsBetween($year, $year))
			->where($month ? 'EXTRACT(MONTH FROM deliveredAt) = '.$month : NULL)
			->where(is_week($week) ? 'WEEK(deliveredAt, 1) = '.week_number($week) : NULL)
			->where('m1.product', '!=', NULL)
			->where('m2.plant', '!=', NULL)
			->group(new \Sql('m2_plant, m1_unit'))
			->sort(new \Sql('m1_turnover DESC'))
			->getCollection(NULL, NULL, ['plant', NULL]);

		$cPlant = new \Collection();

		foreach($ccItemPlant as $cItemPlant) {

			$eItemMain = $cItemPlant->first();

			$ePlant = $eItemMain['plant'];
			$ePlant['turnover'] = $cItemPlant->sum('turnover');
			$ePlant['quantity'] = $eItemMain['quantity'];
			$ePlant['average'] = $eItemMain['average'];
			$ePlant['cItem'] = $cItemPlant;

			$cPlant[$ePlant['id']] = $ePlant;

		}

		$cPlant->sort(['turnover' => SORT_DESC]);

		return $cPlant;

	}

	/**
	 * Les ventes par catégorie de produit, une ligne par catégorie avec ses volumes par unité, comme `getPlants()` par
	 * espèce. Les produits sans catégorie se rangent sous la clé 0, avec une catégorie vide.
	 */
	public static function getStructureCategories(\structure\Structure $eStructure, int $year, ?int $month, ?string $week, \Search $search): \Collection {

		if($search->get('type')) {
			Item::model()->where('m3.type', $search->get('type'));
		}

		self::filterItemStats($eStructure, TRUE);
		self::filterItemComposition($eStructure);

		$cItem = Item::model()
			->select([
				'quantity' => new \Sql('SUM(IF(m1.packaging IS NULL, 1, m1.packaging) * m1.number)', 'float'),
				'turnover' => self::getNetTurnoverField(),
				'unit' => \product\Unit::getSelection(),
				'average' => new \Sql(self::getNetTurnoverSum().'  / SUM(IF(m1.packaging IS NULL, 1, m1.packaging) * m1.number)', 'float'),
			])
			->join(\product\Product::model()
				->select([
					'category' => ['name', 'icon', 'position'],
				]), 'm1.product = m2.id')
			->join(Customer::model(), 'm1.customer = m3.id')
			->where('m1.number != 0')
			->where('m1.deliveredAt', 'BETWEEN', self::getYearsBetween($year, $year))
			->where($month ? 'EXTRACT(MONTH FROM deliveredAt) = '.$month : NULL)
			->where(is_week($week) ? 'WEEK(deliveredAt, 1) = '.week_number($week) : NULL)
			->where('m1.product', '!=', NULL)
			->group(new \Sql('m2_category, m1_unit'))
			->sort(new \Sql('m1_turnover DESC'))
			->getCollection();

		$cItemCategory = new \Collection();

		foreach($cItem as $eItem) {

			$eCategory = $eItem['category'];
			$key = $eCategory->empty() ? 0 : $eCategory['id'];

			if($cItemCategory->offsetExists($key) === FALSE) {
				$cItemCategory[$key] = new Item([
					'category' => $eCategory,
					// Les produits sans catégorie ferment la liste quand elle suit l'ordre des catégories
					'position' => $eCategory->empty() ? PHP_INT_MAX : $eCategory['position'],
					'turnover' => 0.0,
					'cItem' => new \Collection(),
				]);
			}

			$cItemCategory[$key]['turnover'] += $eItem['turnover'];
			$cItemCategory[$key]['cItem'][] = $eItem;

		}

		$cItemCategory->sort(['turnover' => SORT_DESC]);

		return $cItemCategory;

	}

	public static function getMonthlyStructurePlants(\structure\Structure $eStructure, int $year, \Search $search): \Collection {

		Item::model()->where('m1.structure', $eStructure);

		return self::getMonthlyPlants($eStructure, $year, $search);

	}

	public static function getMonthlyShopPlants(\shop\Shop $eShop, \structure\Structure $eStructure, int $year): \Collection {

		Item::model()
			->where('m1.structure', $eStructure)
			->where('m1.shop', $eShop);

		return self::getMonthlyPlants($eStructure, $year);

	}

	/**
	 * Les ventes livrées de chaque espèce entre deux dates, par canal, par unité vendue et par mois, que le prévisionnel
	 * financier compare à ses objectifs : `[['plant' => id d'espèce, 'type' => Sale::PRIVATE|Sale::PRO, 'unit' =>
	 * \product\Unit, 'month' => AAAA-MM, 'amount' => montant HT, 'amountIncludingVat' => montant TTC, 'volume' => float], …]`. Le
	 * montant TTC d'un article qui n'en porte pas est son montant HT.
	 *
	 * Les profils sont ceux de la structure et non ceux que le lecteur a choisis pour ses analyses, et les ingrédients
	 * d'un panier comptent pour leur espèce : le prévisionnel compare la même chose à chaque lecture, quel que soit le
	 * lecteur. Les achats n'en sont pas, ce sont des ventes de l'autre sens.
	 */
	public static function getStructurePlantsByMonthBetween(\structure\Structure $eStructure, string $startDate, string $endDate): array {

		$mItem = new ItemModel();

		self::filterItemStats($eStructure, TRUE, $mItem, defaultProfiles: TRUE);

		$cItem = $mItem
			->select([
				'type',
				'unit' => \product\Unit::getSelection(),
				'month' => new \Sql('DATE_FORMAT(m1.deliveredAt, "%Y-%m")', 'string'),
				'volume' => new \Sql('SUM(IF(m1.packaging IS NULL, 1, m1.packaging) * m1.number)', 'float'),
				'amount' => self::getNetTurnoverField(),
				// Sans le signe de getNetTurnoverField() : la requête écarte les achats
				'amountIncludingVat' => new \Sql('ROUND(SUM(COALESCE(m1.netPriceIncludingVat, m1.netPriceExcludingVat)), 2)', 'float'),
			])
			->join(\product\Product::model()
				->select([
					'plant',
				]), 'm1.product = m2.id')
			->where('m1.profile', '!=', Sale::PURCHASE)
			->where('m1.number != 0')
			->where('m1.deliveredAt', 'BETWEEN', new \Sql($mItem->format($startDate).' AND '.$mItem->format($endDate)))
			->where('m2.plant', '!=', NULL)
			->group(new \Sql('m2_plant, m1_type, m1_unit, m1_month'))
			->getCollection();

		$sales = [];

		foreach($cItem as $eItem) {

			$sales[] = [
				'plant' => $eItem['plant']['id'],
				'type' => $eItem['type'],
				'unit' => $eItem['unit'],
				'month' => $eItem['month'],
				'amount' => (float)$eItem['amount'],
				'amountIncludingVat' => (float)$eItem['amountIncludingVat'],
				'volume' => (float)$eItem['volume'],
			];

		}

		return $sales;

	}

	public static function getMonthlyPlants(\structure\Structure $eStructure, int $year, \Search $search = new \Search()): \Collection {

		if($search->get('type')) {
			Item::model()->where('m3.type', $search->get('type'));
		}

		self::filterItemStats($eStructure, TRUE);

		$cccItemPlant = Item::model()
			->select([
				'month' => new \Sql('EXTRACT(MONTH FROM deliveredAt)', 'int'),
				'quantity' => new \Sql('SUM(IF(m1.packaging IS NULL, 1, m1.packaging) * m1.number)', 'float'),
				'turnover' => self::getNetTurnoverField(),
				'average' => new \Sql(self::getNetTurnoverSum().' / SUM(IF(m1.packaging IS NULL, 1, m1.packaging) * m1.number)', 'float')
			])
			->join(\product\Product::model()
				->select([
					'plant',
					'unit' => \product\Unit::getSelection(),
				]), 'm1.product = m2.id')
			->join(Customer::model(), 'm1.customer = m3.id')
			->where('m1.number != 0')
			->where('m1.deliveredAt', 'BETWEEN', self::getYearsBetween($year, $year))
			->where('m1.product', '!=', NULL)
			->where('m2.plant', '!=', NULL)
			->group(new \Sql('m2_plant, m2_unit, m1_month'))
			->getCollection(NULL, NULL, ['plant', 'month', self::getUnitIndex()]);

		return $cccItemPlant;

	}

	/**
	 * Les années de la structure, ventes et achats ensemble : le cache sert tous ses membres, et l'écran d'une année
	 * sans vente garde le filtre qui ramène aux achats, qu'une liste vide retirerait.
	 */
	public static function getYears(\structure\Structure $eStructure): array {

		$key = 'structure-sales-'.$eStructure['id'].'-'.\Clock::date();

		$output = \Cache::redis()->get($key);

		if($output === FALSE) {

			self::filterSaleStats($eStructure, defaultProfiles: TRUE);

			$cSale = Sale::model()
				->select([
					'year' => new \Sql('EXTRACT(YEAR FROM deliveredAt)', 'int'),
					'sales' => new \Sql('COUNT(*)', 'int')
				])
				->group(new \Sql('year'))
				->sort(new \Sql('year DESC'))
				->getCollection();

			if($cSale->empty()) {
				return [
					[],
					[]
				];
			}

			$output = [
				$cSale->getColumn('year'),
				$cSale->makeArray(function($eSale, ?int &$keys) {
					$keys = $eSale['year'];
					return $eSale['sales'];
				})
			];

			\Cache::redis()->set($key, $output, 86400);

		}

		return $output;

	}

	/**
	 * Les années d'une lecture des articles, en plage sur `deliveredAt` : un index lit une plage de dates,
	 * pas `EXTRACT(YEAR FROM deliveredAt)`.
	 */
	private static function getYearsBetween(int $yearFrom, int $yearTo): \Sql {

		$mItem = Item::model();

		return new \Sql($mItem->format($yearFrom.'-01-01').' AND '.$mItem->format($yearTo.'-12-31'));

	}

	public static function getNetTurnoverField(): \Sql {
		return new \Sql(self::getNetTurnoverSum(), 'float');
	}

	public static function getNetTurnoverSum(): string {
		return 'ROUND(SUM('.self::getNetTurnoverString().'), 2)';
	}

	public static function getNetTurnoverString(): string {
		return 'IF(m1.profile = "'.Sale::PURCHASE.'", -1, 1) * netPriceExcludingVat';
	}

	public static function getTurnoverField(): \Sql {
		return new \Sql(self::getTurnoverSum(), 'float');
	}

	public static function getTurnoverSum(): string {
		return 'SUM('.self::getTurnoverString().')';
	}

	public static function getTurnoverString(): string {
		return 'IF(m1.profile = "'.Sale::PURCHASE.'", -1, 1) * priceExcludingVat';
	}

	public static function getExportInvoices(\structure\Structure $eStructure, int $year): array {

		$cInvoice = Invoice::model()
			->select([
				'id', 'document',
				'structure',
				'number',
				'customer' => ['name', 'siret', 'vatNumber'],
				'priceIncludingVat', 'priceExcludingVat',
				'vat', 'vatByRate',
				'date', 'dueDate',
				'cPayment' => \payment\Payment::model()
					->select(\payment\Payment::getSelection())
					->whereStatus(\payment\Payment::PAID)
					->delegateCollection('invoice', 'id'),
				'paymentStatus',
			])
			->whereStructure($eStructure)
			->whereStatus('NOT IN', [Invoice::DRAFT, Invoice::CONFIRMED, Invoice::CANCELED])
			->whereGeneration(Invoice::SUCCESS)
			->where('EXTRACT(YEAR FROM date) = '.$year)
			->sort(['document' => SORT_ASC])
			->getCollection();

		$vatRates = $cInvoice->reduce(function($eInvoice, $vatRates) {

			if($eInvoice['vatByRate']) {
				return array_merge($vatRates, array_column($eInvoice['vatByRate'], 'vatRate'));
			} else {
				return $vatRates;
			}

		}, []);

		$vatRates = array_unique($vatRates);
		sort($vatRates);

		$data = $cInvoice->makeArray(function(Invoice $eInvoice) use($eStructure, $vatRates) {

				$data = [
					$eInvoice['number'],
					$eInvoice['customer']->getName(),
					$eInvoice['customer']['siret'],
					$eInvoice['customer']['vatNumber'],
					\util\DateUi::numeric($eInvoice['date']),
					$eInvoice['dueDate'] === NULL ? '' : \util\DateUi::numeric($eInvoice['dueDate']),
					$eInvoice['cPayment']->empty() ? '' : $eInvoice['cPayment']->first()['method']['name'],
					match($eInvoice['paymentStatus']) {
						Invoice::PAID => 'paid',
						Invoice::NOT_PAID => 'not_paid',
						Invoice::NEVER_PAID => 'never_paid',
						Invoice::PARTIAL_PAID => 'partial_paid',
						Invoice::OVERPAID => 'overpaid',
						Invoice::FAILED => 'failed',
						NULL => ''
					},
					\util\TextUi::csvNumber($eInvoice['priceExcludingVat']),
				];

				if($vatRates) {

					$vatList = [];
					foreach($eInvoice['vatByRate'] as ['vat' => $vat, 'vatRate' => $vatRate]) {
						$vatList[(string)$vatRate] = $vat;
					}

					foreach($vatRates as $rate) {
						if(isset($vatList[(string)$rate])) {
							$data[] = \util\TextUi::csvNumber($vatList[(string)$rate]);
						} else {
							$data[] = '';
						}
					}

					$data[] = \util\TextUi::csvNumber($eInvoice['priceIncludingVat']);

				}

				$data[] = \Lime::getUrl().InvoiceUi::url($eInvoice);

				return $data;
			});

		return [$data, $vatRates];

	}

	public static function getExportSales(\structure\Structure $eStructure, int $year): array {

		return Sale::model()
			->select([
				'id',
				'document',
				'items', 'discountPercent', 'discountValue',
				'type',
				'invoice' => ['number'],
				'customer' => ['name'],
				'priceIncludingVat', 'priceExcludingVat', 'vat',
				'shop' => ['name'],
				'deliveredAt',
				'cPayment' => \payment\Payment::model()
					->select(\payment\Payment::getSelection())
					->whereStatus(\payment\Payment::PAID)
					->delegateCollection('sale', 'id'),
			])
			->whereStructure($eStructure)
			->wherePreparationStatus(Sale::DELIVERED)
			// Les ventes des statistiques (`filterSaleStats()`), la souscription d'un abonnement dehors
			->whereProfile('IN', [Sale::SALE, Sale::MARKET, Sale::PASS])
			->wherePass(NULL)
			->wherePriceExcludingVat('!=', NULL)
			->where('EXTRACT(YEAR FROM deliveredAt) = '.$year)
			->sort('id')
			->getCollection()
			->makeArray(function($eSale) use($eStructure) {

				$data = [
					$eSale['document'],
					$eSale['invoice']->notEmpty() ? $eSale['invoice']['number'] : '',
					$eSale['customer']->notEmpty() ? $eSale['customer']->getName() : '',
					CustomerUi::getType($eSale),
					\util\DateUi::numeric($eSale['deliveredAt']),
					$eSale['items'],
					$eSale['shop']->empty() ? '' : $eSale['shop']['name'],
					$eSale['cPayment']->empty() ? '' : $eSale['cPayment']->first()['method']['name'],
					\util\TextUi::csvNumber($eSale['priceExcludingVat']),
				];

				if($eStructure->conf()['hasVat']) {
					$data[] = \util\TextUi::csvNumber($eSale['vat']);
					$data[] = \util\TextUi::csvNumber($eSale['priceIncludingVat']);
				}

				return $data;
			});

	}

	public static function getExportItems(\structure\Structure $eStructure, int $year): array {

		// Ajout des articles
		$data = Item::model()
			->select([
				'id',
				'name',
				'product' => \product\ProductElement::getSelection() + ['variantOf' => ['proAccountNumber', 'privateAccountNumber']],
				'composition',
				'ingredientOf',
				'sale' => ['document',  'type', 'invoice' => ['number']],
				'customer' => ['type', 'name'],
				'quantity' => new \Sql('IF(packaging IS NULL, 1, packaging) * number', 'float'),
				'type', 'price', 'netPriceExcludingVat', 'netPriceIncludingVat', 'vatRate',
				'unit' => \product\Unit::getSelection(),
				'deliveredAt',
				'accountNumber'
			])
			->whereStructure($eStructure)
			->whereStatus(Sale::DELIVERED)
			->whereProfile('IN', [Sale::MARKET, Sale::SALE, Sale::PASS])
			->whereNetPriceExcludingVat('!=', NULL)
			->where('number != 0')
			->whereDeliveredAt('BETWEEN', self::getYearsBetween($year, $year))
			->where(ItemLib::getNotPassSubscriptionSql())
			->sort('id')
			->getCollection()
			->makeArray(function($eItem) use($eStructure) {

				$data = [
					$eItem['sale']['document'],
					$eItem['sale']['invoice']['number'] ?? '',
					$eItem['id'],
					$eItem['name'],
					$eItem['product']->empty() ? '' : $eItem['product']['id'],
					$eItem['ingredientOf']->notEmpty() ? 'ingredient' : ($eItem['composition']->notEmpty() ? 'composed' : 'simple'),
				];

				if($eStructure->hasAccounting()) {

					if($eItem['accountNumber'] !== NULL) {

						$data[] = \account\AccountLabelLib::pad($eItem['accountNumber']);

					// On remonte sur le produit si possible
					} else if($eItem['product']->notEmpty()) {

						$eProductAccount = $eItem->getAccountProduct();

						if($eItem['type'] === Item::PRO) {

							if($eProductAccount['proAccountNumber']) {

								$data[] = \account\AccountLabelLib::pad($eProductAccount['proAccountNumber']);

							} else if($eProductAccount['privateAccountNumber']) {

								$data[] = \account\AccountLabelLib::pad($eProductAccount['privateAccountNumber']);

							} else {
								$data[] = '';
							}

						} else {

							if($eProductAccount['privateAccountNumber']) {

								$data[] = \account\AccountLabelLib::pad($eProductAccount['privateAccountNumber']);

							} else {
								$data[] = '';
							}

						}

					} else {
						$data[] = '';
					}
				}

				$data = array_merge($data, [$eItem['customer']->notEmpty() ? $eItem['customer']->getName() : '',
					CustomerUi::getType($eItem['sale']),
					\util\DateUi::numeric($eItem['deliveredAt']),
					\util\TextUi::csvNumber($eItem['quantity']),
					\product\UnitUi::getSingular($eItem['unit'], noWrap: FALSE),
					\util\TextUi::csvNumber($eItem['price']),
				]);

				if($eStructure->conf()['hasVat']) {
					$data[] = \util\TextUi::csvNumber($eItem['vatRate']);
					$data[] = \util\TextUi::csvNumber($eItem['netPriceExcludingVat']);
				}
				$data[] = \util\TextUi::csvNumber($eItem['netPriceIncludingVat']);

				return $data;
			});

		return $data;

	}

	public static function getExportCustomers(\structure\Structure $eStructure): array {

		$data = Customer::model()
			->select(Customer::getSelection() + [
				'contact' => \mail\Contact::model()
					->select(\mail\ContactElement::getSelection())
					->whereStructure($eStructure)
					->delegateElement('email', propertyParent: 'email')
			])
			->whereStructure($eStructure)
			->or(
				fn() => $this->whereType(Customer::PRO),
				fn() => $this
					->whereType(Customer::PRIVATE)
					->whereDestination(Customer::INDIVIDUAL)
			)
			->whereStatus(Customer::ACTIVE)
			->sort('name')
			->getCollection()
			->makeArray(function($eCustomer) use($eStructure) {

				$cGroup = $eCustomer['cGroup?']();

				return [
					$eCustomer['number'],
					CustomerUi::getCategory($eCustomer),
					$eCustomer['type'] === Customer::PRIVATE ? $eCustomer['firstName'] : '',
					$eCustomer['type'] === Customer::PRIVATE ? $eCustomer['lastName'] : '',
					$eCustomer['type'] === Customer::PRO ? $eCustomer['commercialName'] : '',
					$eCustomer['type'] === Customer::PRO ? $eCustomer['legalName'] : '',
					$eCustomer['user']->empty() ? 'no' : 'yes',
					$eCustomer['email'],
					$eCustomer['phone'],
					$cGroup->notEmpty() ? implode(', ', $cGroup->getColumn('name')) : '',
					$eCustomer['type'] === Customer::PRO ? $eCustomer['contactName'] : '',
					$eCustomer['type'] === Customer::PRO ? $eCustomer['siret'] : '',
					$eCustomer['type'] === Customer::PRO ? $eCustomer['vatNumber'] : '',
					$eCustomer['invoiceStreet1'],
					$eCustomer['invoiceStreet2'],
					$eCustomer['invoicePostcode'],
					$eCustomer['invoiceCity'],
					$eCustomer['invoiceCountry']->notEmpty() ? \user\Country::ask($eCustomer['invoiceCountry'])['name'] : '',
					$eCustomer['deliveryStreet1'],
					$eCustomer['deliveryStreet2'],
					$eCustomer['deliveryPostcode'],
					$eCustomer['deliveryCity'],
					$eCustomer['deliveryCountry']->notEmpty() ? \user\Country::ask($eCustomer['deliveryCountry'])['name'] : '',
					$eCustomer['discount'],
					($eCustomer['contact']->getOptIn() === NULL) ? s("?") : ($eCustomer['contact']->getOptIn() ? 'yes' : 'no'),
				];
			});

		return $data;

	}

}
?>
