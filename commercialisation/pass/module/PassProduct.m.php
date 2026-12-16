<?php
namespace pass;

abstract class PassProductElement extends \Element {

	use \FilterElement;

	private static ?PassProductModel $model = NULL;

	public static function getSelection(): array {
		return PassProduct::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PassProductModel {
		if(self::$model === NULL) {
			self::$model = new PassProductModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('PassProduct::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PassProductModel extends \ModuleModel {

	protected string $module = 'pass\PassProduct';
	protected string $package = 'pass';
	protected string $table = 'passPassProduct';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'pass' => ['element32', 'pass\Pass', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'product' => ['element32', 'product\Product', 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'number' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'cast' => 'float'],
			'unitPrice' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => -999999.9999, 'max' => 999999.9999, 'cast' => 'float'],
			'vatRate' => ['decimal', 'digits' => 4, 'decimal' => 2, 'min' => 0.0, 'max' => 99.99, 'cast' => 'float'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'pass', 'structure', 'product', 'name', 'number', 'unitPrice', 'vatRate'
		]);

		$this->propertiesToModule += [
			'pass' => 'pass\Pass',
			'structure' => 'structure\Structure',
			'product' => 'product\Product',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['pass'],
			['product']
		]);

	}

	public function select(...$fields): PassProductModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PassProductModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PassProductModel {
		return $this->where('id', ...$data);
	}

	public function wherePass(...$data): PassProductModel {
		return $this->where('pass', ...$data);
	}

	public function whereStructure(...$data): PassProductModel {
		return $this->where('structure', ...$data);
	}

	public function whereProduct(...$data): PassProductModel {
		return $this->where('product', ...$data);
	}

	public function whereName(...$data): PassProductModel {
		return $this->where('name', ...$data);
	}

	public function whereNumber(...$data): PassProductModel {
		return $this->where('number', ...$data);
	}

	public function whereUnitPrice(...$data): PassProductModel {
		return $this->where('unitPrice', ...$data);
	}

	public function whereVatRate(...$data): PassProductModel {
		return $this->where('vatRate', ...$data);
	}


}


abstract class PassProductCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): PassProduct {

		$e = new PassProduct();

		if(empty($id)) {
			PassProduct::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PassProduct::getSelection();
		}

		if(PassProduct::model()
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
			$properties = PassProduct::getSelection();
		}

		if($sort !== NULL) {
			PassProduct::model()->sort($sort);
		}

		return PassProduct::model()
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

	public static function getNewElement(array $properties = []): PassProduct {

		return new PassProduct($properties);

	}

	public static function create(PassProduct $e): void {

		PassProduct::model()->insert($e);

	}

	public static function update(PassProduct $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = PassProduct::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, PassProduct $e, array $properties): void {

		self::$affected = PassProduct::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(PassProduct $e): void {

		$e->expects(['id']);

		self::$affected = PassProduct::model()->delete($e);

	}

}


class PassProductPage extends \ModulePage {

	protected string $module = 'pass\PassProduct';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PassProductLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PassProductLib::getPropertiesUpdate()
		);
	}

}
?>