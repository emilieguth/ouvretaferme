<?php
namespace quotation;

abstract class CollectPriceElement extends \Element {

	use \FilterElement;

	private static ?CollectPriceModel $model = NULL;

	const PRIVATE = 'private';
	const PRO = 'pro';

	const ALL = 'all';
	const YES = 'yes';
	const NO = 'no';

	public static function getSelection(): array {
		return CollectPrice::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CollectPriceModel {
		if(self::$model === NULL) {
			self::$model = new CollectPriceModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CollectPrice::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CollectPriceModel extends \ModuleModel {

	protected string $module = 'quotation\CollectPrice';
	protected string $package = 'quotation';
	protected string $table = 'quotationCollectPrice';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'collect' => ['element32', 'quotation\Collect', 'cast' => 'element'],
			'quotation' => ['element32', 'quotation\Quotation', 'cast' => 'element'],
			'type' => ['enum', [\quotation\CollectPrice::PRIVATE, \quotation\CollectPrice::PRO], 'cast' => 'enum'],
			'area' => ['text8', 'min' => 2, 'max' => 12, 'collate' => 'general', 'cast' => 'string'],
			'organic' => ['enum', [\quotation\CollectPrice::ALL, \quotation\CollectPrice::YES, \quotation\CollectPrice::NO], 'cast' => 'enum'],
			'outside' => ['bool', 'cast' => 'bool'],
			'productPrice' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'cast' => 'float'],
			'productMedian' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'productStructures' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'productLow' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'productHigh' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'productLowest' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'productHighest' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'collect', 'quotation', 'type', 'area', 'organic', 'outside', 'productPrice', 'productMedian', 'productStructures', 'productLow', 'productHigh', 'productLowest', 'productHighest', 'createdAt'
		]);

		$this->propertiesToModule += [
			'collect' => 'quotation\Collect',
			'quotation' => 'quotation\Quotation',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['collect', 'outside', 'quotation', 'type', 'area', 'organic']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'organic' :
				return CollectPrice::ALL;

			case 'outside' :
				return FALSE;

			case 'productStructures' :
				return 0;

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

			case 'organic' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): CollectPriceModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CollectPriceModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CollectPriceModel {
		return $this->where('id', ...$data);
	}

	public function whereCollect(...$data): CollectPriceModel {
		return $this->where('collect', ...$data);
	}

	public function whereQuotation(...$data): CollectPriceModel {
		return $this->where('quotation', ...$data);
	}

	public function whereType(...$data): CollectPriceModel {
		return $this->where('type', ...$data);
	}

	public function whereArea(...$data): CollectPriceModel {
		return $this->where('area', ...$data);
	}

	public function whereOrganic(...$data): CollectPriceModel {
		return $this->where('organic', ...$data);
	}

	public function whereOutside(...$data): CollectPriceModel {
		return $this->where('outside', ...$data);
	}

	public function whereProductPrice(...$data): CollectPriceModel {
		return $this->where('productPrice', ...$data);
	}

	public function whereProductMedian(...$data): CollectPriceModel {
		return $this->where('productMedian', ...$data);
	}

	public function whereProductStructures(...$data): CollectPriceModel {
		return $this->where('productStructures', ...$data);
	}

	public function whereProductLow(...$data): CollectPriceModel {
		return $this->where('productLow', ...$data);
	}

	public function whereProductHigh(...$data): CollectPriceModel {
		return $this->where('productHigh', ...$data);
	}

	public function whereProductLowest(...$data): CollectPriceModel {
		return $this->where('productLowest', ...$data);
	}

	public function whereProductHighest(...$data): CollectPriceModel {
		return $this->where('productHighest', ...$data);
	}

	public function whereCreatedAt(...$data): CollectPriceModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class CollectPriceCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CollectPrice {

		$e = new CollectPrice();

		if(empty($id)) {
			CollectPrice::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CollectPrice::getSelection();
		}

		if(CollectPrice::model()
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
			$properties = CollectPrice::getSelection();
		}

		if($sort !== NULL) {
			CollectPrice::model()->sort($sort);
		}

		return CollectPrice::model()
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

	public static function getNewElement(array $properties = []): CollectPrice {

		return new CollectPrice($properties);

	}

	public static function create(CollectPrice $e): void {

		CollectPrice::model()->insert($e);

	}

	public static function update(CollectPrice $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CollectPrice::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CollectPrice $e, array $properties): void {

		self::$affected = CollectPrice::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CollectPrice $e): void {

		$e->expects(['id']);

		self::$affected = CollectPrice::model()->delete($e);

	}

}


class CollectPricePage extends \ModulePage {

	protected string $module = 'quotation\CollectPrice';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CollectPriceLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CollectPriceLib::getPropertiesUpdate()
		);
	}

}
?>