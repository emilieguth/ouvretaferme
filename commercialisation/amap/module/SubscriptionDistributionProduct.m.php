<?php
namespace amap;

abstract class SubscriptionDistributionProductElement extends \Element {

	use \FilterElement;

	private static ?SubscriptionDistributionProductModel $model = NULL;

	public static function getSelection(): array {
		return SubscriptionDistributionProduct::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SubscriptionDistributionProductModel {
		if(self::$model === NULL) {
			self::$model = new SubscriptionDistributionProductModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('SubscriptionDistributionProduct::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SubscriptionDistributionProductModel extends \ModuleModel {

	protected string $module = 'amap\SubscriptionDistributionProduct';
	protected string $package = 'amap';
	protected string $table = 'amapSubscriptionDistributionProduct';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'subscriptionDistribution' => ['element32', 'amap\SubscriptionDistribution', 'cast' => 'element'],
			'product' => ['element32', 'product\Product', 'cast' => 'element'],
			'unitPrice' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => -999999.9999, 'max' => 999999.9999, 'cast' => 'float'],
			'number' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'cast' => 'float'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'subscriptionDistribution', 'product', 'unitPrice', 'number'
		]);

		$this->propertiesToModule += [
			'subscriptionDistribution' => 'amap\SubscriptionDistribution',
			'product' => 'product\Product',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['product']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['subscriptionDistribution', 'product']
		]);

	}

	public function select(...$fields): SubscriptionDistributionProductModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SubscriptionDistributionProductModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SubscriptionDistributionProductModel {
		return $this->where('id', ...$data);
	}

	public function whereSubscriptionDistribution(...$data): SubscriptionDistributionProductModel {
		return $this->where('subscriptionDistribution', ...$data);
	}

	public function whereProduct(...$data): SubscriptionDistributionProductModel {
		return $this->where('product', ...$data);
	}

	public function whereUnitPrice(...$data): SubscriptionDistributionProductModel {
		return $this->where('unitPrice', ...$data);
	}

	public function whereNumber(...$data): SubscriptionDistributionProductModel {
		return $this->where('number', ...$data);
	}


}


abstract class SubscriptionDistributionProductCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): SubscriptionDistributionProduct {

		$e = new SubscriptionDistributionProduct();

		if(empty($id)) {
			SubscriptionDistributionProduct::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = SubscriptionDistributionProduct::getSelection();
		}

		if(SubscriptionDistributionProduct::model()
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
			$properties = SubscriptionDistributionProduct::getSelection();
		}

		if($sort !== NULL) {
			SubscriptionDistributionProduct::model()->sort($sort);
		}

		return SubscriptionDistributionProduct::model()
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

	public static function getNewElement(array $properties = []): SubscriptionDistributionProduct {

		return new SubscriptionDistributionProduct($properties);

	}

	public static function create(SubscriptionDistributionProduct $e): void {

		SubscriptionDistributionProduct::model()->insert($e);

	}

	public static function update(SubscriptionDistributionProduct $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = SubscriptionDistributionProduct::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, SubscriptionDistributionProduct $e, array $properties): void {

		self::$affected = SubscriptionDistributionProduct::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(SubscriptionDistributionProduct $e): void {

		$e->expects(['id']);

		self::$affected = SubscriptionDistributionProduct::model()->delete($e);

	}

}


class SubscriptionDistributionProductPage extends \ModulePage {

	protected string $module = 'amap\SubscriptionDistributionProduct';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SubscriptionDistributionProductLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SubscriptionDistributionProductLib::getPropertiesUpdate()
		);
	}

}
?>