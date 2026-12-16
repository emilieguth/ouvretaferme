<?php
namespace catalog;

abstract class OfferElement extends \Element {

	use \FilterElement;

	private static ?OfferModel $model = NULL;

	const PRIVATE = 'private';
	const PRO = 'pro';

	const NONE = 'none';
	const BASIC = 'basic';
	const NEW = 'new';
	const WEEK = 'week';
	const MONTH = 'month';
	const CUSTOM = 'custom';

	const OFFER = 'offer';
	const PRODUCT = 'product';

	const ACTIVE = 'active';
	const INACTIVE = 'inactive';

	public static function getSelection(): array {
		return Offer::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): OfferModel {
		if(self::$model === NULL) {
			self::$model = new OfferModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Offer::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class OfferModel extends \ModuleModel {

	protected string $module = 'catalog\Offer';
	protected string $package = 'catalog';
	protected string $table = 'catalogOffer';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'type' => ['enum', [\catalog\Offer::PRIVATE, \catalog\Offer::PRO], 'cast' => 'enum'],
			'shop' => ['element32', 'shop\Shop', 'null' => TRUE, 'cast' => 'element'],
			'date' => ['element32', 'shop\Date', 'null' => TRUE, 'cast' => 'element'],
			'catalog' => ['element32', 'catalog\Catalog', 'null' => TRUE, 'cast' => 'element'],
			'product' => ['element32', 'product\Product', 'null' => TRUE, 'cast' => 'element'],
			'variantOf' => ['element32', 'catalog\Offer', 'null' => TRUE, 'cast' => 'element'],
			'packaging' => ['decimal', 'digits' => 8, 'decimal' => 4, 'min' => 0.0001, 'max' => 9999.9999, 'null' => TRUE, 'cast' => 'float'],
			'promotion' => ['enum', [\catalog\Offer::NONE, \catalog\Offer::BASIC, \catalog\Offer::NEW, \catalog\Offer::WEEK, \catalog\Offer::MONTH, \catalog\Offer::CUSTOM], 'cast' => 'enum'],
			'promotionCustom' => ['text8', 'min' => 1, 'max' => 20, 'null' => TRUE, 'cast' => 'string'],
			'priceSource' => ['enum', [\catalog\Offer::OFFER, \catalog\Offer::PRODUCT], 'null' => TRUE, 'cast' => 'enum'],
			'price' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => -999999.9999, 'max' => 999999.9999, 'cast' => 'float'],
			'priceInitial' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => -999999.9999, 'max' => 999999.9999, 'null' => TRUE, 'cast' => 'float'],
			'priceSteps' => ['json', 'cast' => 'array'],
			'limitMin' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => 0.0, 'max' => 999999.9999, 'null' => TRUE, 'cast' => 'float'],
			'limitMax' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => 0.0, 'max' => 999999.9999, 'null' => TRUE, 'cast' => 'float'],
			'limitCustomers' => ['json', 'cast' => 'array'],
			'limitGroups' => ['json', 'cast' => 'array'],
			'limitShops' => ['json', 'cast' => 'array'],
			'limitStartAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'limitEndAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'excludeCustomers' => ['json', 'cast' => 'array'],
			'excludeGroups' => ['json', 'cast' => 'array'],
			'excludeShops' => ['json', 'cast' => 'array'],
			'available' => ['decimal', 'digits' => 11, 'decimal' => 4, 'min' => 0.0, 'max' => 999999, 'null' => TRUE, 'cast' => 'float'],
			'status' => ['enum', [\catalog\Offer::ACTIVE, \catalog\Offer::INACTIVE], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'type', 'shop', 'date', 'catalog', 'product', 'variantOf', 'packaging', 'promotion', 'promotionCustom', 'priceSource', 'price', 'priceInitial', 'priceSteps', 'limitMin', 'limitMax', 'limitCustomers', 'limitGroups', 'limitShops', 'limitStartAt', 'limitEndAt', 'excludeCustomers', 'excludeGroups', 'excludeShops', 'available', 'status', 'createdAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'shop' => 'shop\Shop',
			'date' => 'shop\Date',
			'catalog' => 'catalog\Catalog',
			'product' => 'product\Product',
			'variantOf' => 'catalog\Offer',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure'],
			['product'],
			['variantOf'],
			['catalog'],
			['date']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['date', 'product'],
			['catalog', 'product']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'promotion' :
				return Offer::NONE;

			case 'priceSteps' :
				return [];

			case 'limitCustomers' :
				return [];

			case 'limitGroups' :
				return [];

			case 'limitShops' :
				return [];

			case 'excludeCustomers' :
				return [];

			case 'excludeGroups' :
				return [];

			case 'excludeShops' :
				return [];

			case 'status' :
				return Offer::ACTIVE;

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

			case 'promotion' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'priceSource' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'priceSteps' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'limitCustomers' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'limitGroups' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'limitShops' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'excludeCustomers' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'excludeGroups' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'excludeShops' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'priceSteps' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'limitCustomers' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'limitGroups' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'limitShops' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'excludeCustomers' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'excludeGroups' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'excludeShops' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): OfferModel {
		return parent::select(...$fields);
	}

	public function where(...$data): OfferModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): OfferModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): OfferModel {
		return $this->where('structure', ...$data);
	}

	public function whereType(...$data): OfferModel {
		return $this->where('type', ...$data);
	}

	public function whereShop(...$data): OfferModel {
		return $this->where('shop', ...$data);
	}

	public function whereDate(...$data): OfferModel {
		return $this->where('date', ...$data);
	}

	public function whereCatalog(...$data): OfferModel {
		return $this->where('catalog', ...$data);
	}

	public function whereProduct(...$data): OfferModel {
		return $this->where('product', ...$data);
	}

	public function whereVariantOf(...$data): OfferModel {
		return $this->where('variantOf', ...$data);
	}

	public function wherePackaging(...$data): OfferModel {
		return $this->where('packaging', ...$data);
	}

	public function wherePromotion(...$data): OfferModel {
		return $this->where('promotion', ...$data);
	}

	public function wherePromotionCustom(...$data): OfferModel {
		return $this->where('promotionCustom', ...$data);
	}

	public function wherePriceSource(...$data): OfferModel {
		return $this->where('priceSource', ...$data);
	}

	public function wherePrice(...$data): OfferModel {
		return $this->where('price', ...$data);
	}

	public function wherePriceInitial(...$data): OfferModel {
		return $this->where('priceInitial', ...$data);
	}

	public function wherePriceSteps(...$data): OfferModel {
		return $this->where('priceSteps', ...$data);
	}

	public function whereLimitMin(...$data): OfferModel {
		return $this->where('limitMin', ...$data);
	}

	public function whereLimitMax(...$data): OfferModel {
		return $this->where('limitMax', ...$data);
	}

	public function whereLimitCustomers(...$data): OfferModel {
		return $this->where('limitCustomers', ...$data);
	}

	public function whereLimitGroups(...$data): OfferModel {
		return $this->where('limitGroups', ...$data);
	}

	public function whereLimitShops(...$data): OfferModel {
		return $this->where('limitShops', ...$data);
	}

	public function whereLimitStartAt(...$data): OfferModel {
		return $this->where('limitStartAt', ...$data);
	}

	public function whereLimitEndAt(...$data): OfferModel {
		return $this->where('limitEndAt', ...$data);
	}

	public function whereExcludeCustomers(...$data): OfferModel {
		return $this->where('excludeCustomers', ...$data);
	}

	public function whereExcludeGroups(...$data): OfferModel {
		return $this->where('excludeGroups', ...$data);
	}

	public function whereExcludeShops(...$data): OfferModel {
		return $this->where('excludeShops', ...$data);
	}

	public function whereAvailable(...$data): OfferModel {
		return $this->where('available', ...$data);
	}

	public function whereStatus(...$data): OfferModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): OfferModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class OfferCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Offer {

		$e = new Offer();

		if(empty($id)) {
			Offer::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Offer::getSelection();
		}

		if(Offer::model()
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
			$properties = Offer::getSelection();
		}

		if($sort !== NULL) {
			Offer::model()->sort($sort);
		}

		return Offer::model()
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

	public static function getNewElement(array $properties = []): Offer {

		return new Offer($properties);

	}

	public static function create(Offer $e): void {

		Offer::model()->insert($e);

	}

	public static function update(Offer $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Offer::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Offer $e, array $properties): void {

		self::$affected = Offer::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Offer $e): void {

		$e->expects(['id']);

		self::$affected = Offer::model()->delete($e);

	}

}


class OfferPage extends \ModulePage {

	protected string $module = 'catalog\Offer';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? OfferLib::getPropertiesCreate(),
		   $propertiesUpdate ?? OfferLib::getPropertiesUpdate()
		);
	}

}
?>