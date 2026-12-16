<?php
namespace selling;

abstract class ItemElement extends \Element {

	use \FilterElement;

	private static ?ItemModel $model = NULL;

	const PRIVATE = 'private';
	const PRO = 'pro';

	const SALE = 'sale';
	const SALE_MARKET = 'sale-market';
	const MARKET = 'market';
	const PURCHASE = 'purchase';
	const COMPOSITION = 'composition';
	const SHARED = 'shared';
	const PASS = 'pass';

	const PRODUCTION = 'production';
	const RESALE = 'resale';

	const GOOD = 'good';
	const SERVICE = 'service';
	const SILENT = 'silent';

	const NO = 'no';
	const YES = 'yes';
	const CONVERSION = 'conversion';

	const DEMETER = 1;
	const NATURE_PROGRES = 2;
	const BIO_COHERENCE = 4;
	const IGP = 8;
	const AOP = 16;
	const STG = 32;
	const LABEL_ROUGE = 64;

	const UNIT_PRICE = 'unit-price';
	const NUMBER = 'number';
	const PRICE = 'price';

	const FREE = 'free';
	const ADJUSTABLE = 'adjustable';
	const LOCKED = 'locked';

	const S = 's';
	const Z = 'z';
	const E = 'e';
	const AE = 'ae';
	const K = 'k';
	const G = 'g';
	const O = 'o';

	public static function getSelection(): array {
		return Item::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ItemModel {
		if(self::$model === NULL) {
			self::$model = new ItemModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Item::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ItemModel extends \ModuleModel {

	protected string $module = 'selling\Item';
	protected string $package = 'selling';
	protected string $table = 'sellingItem';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'reference' => ['text8', 'min' => 1, 'max' => NULL, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'sale' => ['element32', 'selling\Sale', 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'type' => ['enum', [\selling\Item::PRIVATE, \selling\Item::PRO], 'cast' => 'enum'],
			'profile' => ['enum', [\selling\Item::SALE, \selling\Item::SALE_MARKET, \selling\Item::MARKET, \selling\Item::PURCHASE, \selling\Item::COMPOSITION, \selling\Item::SHARED, \selling\Item::PASS], 'cast' => 'enum'],
			'distribution' => ['enum', [\selling\Item::PRODUCTION, \selling\Item::RESALE], 'null' => TRUE, 'cast' => 'enum'],
			'additional' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'origin' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'shop' => ['element32', 'shop\Shop', 'null' => TRUE, 'cast' => 'element'],
			'shopDate' => ['element32', 'shop\Date', 'null' => TRUE, 'cast' => 'element'],
			'subscription' => ['element32', 'amap\Subscription', 'null' => TRUE, 'cast' => 'element'],
			'catalog' => ['element32', 'catalog\Catalog', 'null' => TRUE, 'cast' => 'element'],
			'offer' => ['element32', 'catalog\Offer', 'null' => TRUE, 'cast' => 'element'],
			'product' => ['element32', 'product\Product', 'null' => TRUE, 'cast' => 'element'],
			'productVariantOf' => ['element32', 'product\Product', 'null' => TRUE, 'cast' => 'element'],
			'composition' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'ingredientOf' => ['element32', 'selling\Item', 'null' => TRUE, 'cast' => 'element'],
			'customized' => ['bool', 'cast' => 'bool'],
			'nature' => ['enum', [\selling\Item::GOOD, \selling\Item::SERVICE, \selling\Item::SILENT], 'cast' => 'enum'],
			'organic' => ['enum', [\selling\Item::NO, \selling\Item::YES, \selling\Item::CONVERSION], 'cast' => 'enum'],
			'qualities' => ['set', [\selling\Item::DEMETER, \selling\Item::NATURE_PROGRES, \selling\Item::BIO_COHERENCE, \selling\Item::IGP, \selling\Item::AOP, \selling\Item::STG, \selling\Item::LABEL_ROUGE], 'cast' => 'set'],
			'parent' => ['element32', 'selling\Item', 'null' => TRUE, 'cast' => 'element'],
			'packaging' => ['decimal', 'digits' => 8, 'decimal' => 4, 'min' => 0.0001, 'max' => 9999.9999, 'null' => TRUE, 'cast' => 'float'],
			'unit' => ['element32', 'product\Unit', 'null' => TRUE, 'cast' => 'element'],
			'unitPrice' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => -999999.9999, 'max' => 999999.9999, 'cast' => 'float'],
			'unitPriceInitial' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => -999999.9999, 'max' => 999999.9999, 'null' => TRUE, 'cast' => 'float'],
			'discountable' => ['bool', 'cast' => 'bool'],
			'number' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => -999999.9999, 'max' => 999999.9999, 'null' => TRUE, 'cast' => 'float'],
			'price' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'priceInitial' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'netPriceIncludingVat' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => -999999.9999, 'max' => 999999.9999, 'null' => TRUE, 'cast' => 'float'],
			'netPriceExcludingVat' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => -999999.9999, 'max' => 999999.9999, 'null' => TRUE, 'cast' => 'float'],
			'locked' => ['enum', [\selling\Item::UNIT_PRICE, \selling\Item::NUMBER, \selling\Item::PRICE], 'cast' => 'enum'],
			'customerControl' => ['enum', [\selling\Item::FREE, \selling\Item::ADJUSTABLE, \selling\Item::LOCKED], 'cast' => 'enum'],
			'vatRate' => ['decimal', 'digits' => 4, 'decimal' => 2, 'min' => 0.0, 'max' => 99.99, 'null' => TRUE, 'cast' => 'float'],
			'vatCode' => ['enum', [\selling\Item::S, \selling\Item::Z, \selling\Item::E, \selling\Item::AE, \selling\Item::K, \selling\Item::G, \selling\Item::O], 'null' => TRUE, 'cast' => 'enum'],
			'prepared' => ['bool', 'cast' => 'bool'],
			'accountNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', Sale::model()->getPropertyEnum('preparationStatus'), 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'deliveredAt' => ['date', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'reference', 'sale', 'customer', 'type', 'profile', 'distribution', 'additional', 'origin', 'structure', 'shop', 'shopDate', 'subscription', 'catalog', 'offer', 'product', 'productVariantOf', 'composition', 'ingredientOf', 'customized', 'nature', 'organic', 'qualities', 'parent', 'packaging', 'unit', 'unitPrice', 'unitPriceInitial', 'discountable', 'number', 'price', 'priceInitial', 'netPriceIncludingVat', 'netPriceExcludingVat', 'locked', 'customerControl', 'vatRate', 'vatCode', 'prepared', 'accountNumber', 'status', 'createdAt', 'deliveredAt'
		]);

		$this->propertiesToModule += [
			'sale' => 'selling\Sale',
			'customer' => 'selling\Customer',
			'structure' => 'structure\Structure',
			'shop' => 'shop\Shop',
			'shopDate' => 'shop\Date',
			'subscription' => 'amap\Subscription',
			'catalog' => 'catalog\Catalog',
			'offer' => 'catalog\Offer',
			'product' => 'product\Product',
			'productVariantOf' => 'product\Product',
			'composition' => 'selling\Sale',
			'ingredientOf' => 'selling\Item',
			'parent' => 'selling\Item',
			'unit' => 'product\Unit',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'customer'],
			['structure', 'deliveredAt'],
			['product'],
			['productVariantOf'],
			['sale'],
			['shopDate'],
			['ingredientOf'],
			['parent'],
			['subscription'],
			['structure', 'status', 'deliveredAt', 'profile', 'customer', 'product', 'productVariantOf', 'unit', 'type', 'composition', 'ingredientOf', 'number', 'packaging', 'netPriceExcludingVat']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'profile' :
				return Item::SALE;

			case 'customized' :
				return FALSE;

			case 'nature' :
				return Item::GOOD;

			case 'discountable' :
				return TRUE;

			case 'locked' :
				return Item::PRICE;

			case 'customerControl' :
				return Item::FREE;

			case 'vatCode' :
				return Item::S;

			case 'prepared' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'profile' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'distribution' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'nature' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'organic' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'locked' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'customerControl' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'vatCode' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ItemModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ItemModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ItemModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): ItemModel {
		return $this->where('name', ...$data);
	}

	public function whereReference(...$data): ItemModel {
		return $this->where('reference', ...$data);
	}

	public function whereSale(...$data): ItemModel {
		return $this->where('sale', ...$data);
	}

	public function whereCustomer(...$data): ItemModel {
		return $this->where('customer', ...$data);
	}

	public function whereType(...$data): ItemModel {
		return $this->where('type', ...$data);
	}

	public function whereProfile(...$data): ItemModel {
		return $this->where('profile', ...$data);
	}

	public function whereDistribution(...$data): ItemModel {
		return $this->where('distribution', ...$data);
	}

	public function whereAdditional(...$data): ItemModel {
		return $this->where('additional', ...$data);
	}

	public function whereOrigin(...$data): ItemModel {
		return $this->where('origin', ...$data);
	}

	public function whereStructure(...$data): ItemModel {
		return $this->where('structure', ...$data);
	}

	public function whereShop(...$data): ItemModel {
		return $this->where('shop', ...$data);
	}

	public function whereShopDate(...$data): ItemModel {
		return $this->where('shopDate', ...$data);
	}

	public function whereSubscription(...$data): ItemModel {
		return $this->where('subscription', ...$data);
	}

	public function whereCatalog(...$data): ItemModel {
		return $this->where('catalog', ...$data);
	}

	public function whereOffer(...$data): ItemModel {
		return $this->where('offer', ...$data);
	}

	public function whereProduct(...$data): ItemModel {
		return $this->where('product', ...$data);
	}

	public function whereProductVariantOf(...$data): ItemModel {
		return $this->where('productVariantOf', ...$data);
	}

	public function whereComposition(...$data): ItemModel {
		return $this->where('composition', ...$data);
	}

	public function whereIngredientOf(...$data): ItemModel {
		return $this->where('ingredientOf', ...$data);
	}

	public function whereCustomized(...$data): ItemModel {
		return $this->where('customized', ...$data);
	}

	public function whereNature(...$data): ItemModel {
		return $this->where('nature', ...$data);
	}

	public function whereOrganic(...$data): ItemModel {
		return $this->where('organic', ...$data);
	}

	public function whereQualities(...$data): ItemModel {
		return $this->where('qualities', ...$data);
	}

	public function whereParent(...$data): ItemModel {
		return $this->where('parent', ...$data);
	}

	public function wherePackaging(...$data): ItemModel {
		return $this->where('packaging', ...$data);
	}

	public function whereUnit(...$data): ItemModel {
		return $this->where('unit', ...$data);
	}

	public function whereUnitPrice(...$data): ItemModel {
		return $this->where('unitPrice', ...$data);
	}

	public function whereUnitPriceInitial(...$data): ItemModel {
		return $this->where('unitPriceInitial', ...$data);
	}

	public function whereDiscountable(...$data): ItemModel {
		return $this->where('discountable', ...$data);
	}

	public function whereNumber(...$data): ItemModel {
		return $this->where('number', ...$data);
	}

	public function wherePrice(...$data): ItemModel {
		return $this->where('price', ...$data);
	}

	public function wherePriceInitial(...$data): ItemModel {
		return $this->where('priceInitial', ...$data);
	}

	public function whereNetPriceIncludingVat(...$data): ItemModel {
		return $this->where('netPriceIncludingVat', ...$data);
	}

	public function whereNetPriceExcludingVat(...$data): ItemModel {
		return $this->where('netPriceExcludingVat', ...$data);
	}

	public function whereLocked(...$data): ItemModel {
		return $this->where('locked', ...$data);
	}

	public function whereCustomerControl(...$data): ItemModel {
		return $this->where('customerControl', ...$data);
	}

	public function whereVatRate(...$data): ItemModel {
		return $this->where('vatRate', ...$data);
	}

	public function whereVatCode(...$data): ItemModel {
		return $this->where('vatCode', ...$data);
	}

	public function wherePrepared(...$data): ItemModel {
		return $this->where('prepared', ...$data);
	}

	public function whereAccountNumber(...$data): ItemModel {
		return $this->where('accountNumber', ...$data);
	}

	public function whereStatus(...$data): ItemModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): ItemModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereDeliveredAt(...$data): ItemModel {
		return $this->where('deliveredAt', ...$data);
	}


}


abstract class ItemCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Item {

		$e = new Item();

		if(empty($id)) {
			Item::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Item::getSelection();
		}

		if(Item::model()
			->select($properties)
			->whereId($id)
			->get($e) === FALSE) {
				$e->setGhost($id);
		}

		return $e;

	}

	public static function getByIds(mixed $ids, array $properties = [], mixed $sort = NULL, mixed $index = NULL): \Collection {

		if(empty($ids)) {
			return new \Collection();
		}

		if($properties === []) {
			$properties = Item::getSelection();
		}

		if($sort !== NULL) {
			Item::model()->sort($sort);
		}

		return Item::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getCache(mixed $key, \Closure $callback): mixed {
		self::$cache[$key] ??= $callback();
		return self::$cache[$key];
	}

	public static function getAffected(): ?int {
		return self::$affected;
	}

	public static function getNewElement(array $properties = []): Item {

		return new Item($properties);

	}

	public static function create(Item $e): void {

		Item::model()->insert($e);

	}

	public static function update(Item $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Item::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Item $e, array $properties): void {

		self::$affected = Item::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Item $e): void {

		$e->expects(['id']);

		self::$affected = Item::model()->delete($e);

	}

}


class ItemPage extends \ModulePage {

	protected string $module = 'selling\Item';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ItemLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ItemLib::getPropertiesUpdate()
		);
	}

}
?>