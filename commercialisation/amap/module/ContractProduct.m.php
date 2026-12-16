<?php
namespace amap;

abstract class ContractProductElement extends \Element {

	use \FilterElement;

	private static ?ContractProductModel $model = NULL;

	const FREE = 'free';
	const ADJUSTABLE = 'adjustable';
	const LOCKED = 'locked';

	public static function getSelection(): array {
		return ContractProduct::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ContractProductModel {
		if(self::$model === NULL) {
			self::$model = new ContractProductModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ContractProduct::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ContractProductModel extends \ModuleModel {

	protected string $module = 'amap\ContractProduct';
	protected string $package = 'amap';
	protected string $table = 'amapContractProduct';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'contract' => ['element32', 'amap\Contract', 'cast' => 'element'],
			'product' => ['element32', 'product\Product', 'cast' => 'element'],
			'catalog' => ['element32', 'catalog\Catalog', 'null' => TRUE, 'cast' => 'element'],
			'number' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'orderMin' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'orderMax' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'customerControl' => ['enum', [\amap\ContractProduct::FREE, \amap\ContractProduct::ADJUSTABLE, \amap\ContractProduct::LOCKED], 'cast' => 'enum'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'contract', 'product', 'catalog', 'number', 'orderMin', 'orderMax', 'customerControl'
		]);

		$this->propertiesToModule += [
			'contract' => 'amap\Contract',
			'product' => 'product\Product',
			'catalog' => 'catalog\Catalog',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['product']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['contract', 'product']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'customerControl' :
				return ContractProduct::FREE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'customerControl' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ContractProductModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ContractProductModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ContractProductModel {
		return $this->where('id', ...$data);
	}

	public function whereContract(...$data): ContractProductModel {
		return $this->where('contract', ...$data);
	}

	public function whereProduct(...$data): ContractProductModel {
		return $this->where('product', ...$data);
	}

	public function whereCatalog(...$data): ContractProductModel {
		return $this->where('catalog', ...$data);
	}

	public function whereNumber(...$data): ContractProductModel {
		return $this->where('number', ...$data);
	}

	public function whereOrderMin(...$data): ContractProductModel {
		return $this->where('orderMin', ...$data);
	}

	public function whereOrderMax(...$data): ContractProductModel {
		return $this->where('orderMax', ...$data);
	}

	public function whereCustomerControl(...$data): ContractProductModel {
		return $this->where('customerControl', ...$data);
	}


}


abstract class ContractProductCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ContractProduct {

		$e = new ContractProduct();

		if(empty($id)) {
			ContractProduct::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ContractProduct::getSelection();
		}

		if(ContractProduct::model()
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
			$properties = ContractProduct::getSelection();
		}

		if($sort !== NULL) {
			ContractProduct::model()->sort($sort);
		}

		return ContractProduct::model()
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

	public static function getNewElement(array $properties = []): ContractProduct {

		return new ContractProduct($properties);

	}

	public static function create(ContractProduct $e): void {

		ContractProduct::model()->insert($e);

	}

	public static function update(ContractProduct $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ContractProduct::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ContractProduct $e, array $properties): void {

		self::$affected = ContractProduct::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ContractProduct $e): void {

		$e->expects(['id']);

		self::$affected = ContractProduct::model()->delete($e);

	}

}


class ContractProductPage extends \ModulePage {

	protected string $module = 'amap\ContractProduct';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ContractProductLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ContractProductLib::getPropertiesUpdate()
		);
	}

}
?>