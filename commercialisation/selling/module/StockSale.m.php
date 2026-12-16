<?php
namespace selling;

abstract class StockSaleElement extends \Element {

	use \FilterElement;

	private static ?StockSaleModel $model = NULL;

	public static function getSelection(): array {
		return StockSale::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): StockSaleModel {
		if(self::$model === NULL) {
			self::$model = new StockSaleModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('StockSale::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class StockSaleModel extends \ModuleModel {

	protected string $module = 'selling\StockSale';
	protected string $package = 'selling';
	protected string $table = 'sellingStockSale';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'stock' => ['element32', 'product\Stock', 'unique' => TRUE, 'cast' => 'element'],
			'sale' => ['element32', 'selling\Sale', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'stock', 'sale'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'stock' => 'product\Stock',
			'sale' => 'selling\Sale',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['sale']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['stock']
		]);

	}

	public function select(...$fields): StockSaleModel {
		return parent::select(...$fields);
	}

	public function where(...$data): StockSaleModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): StockSaleModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): StockSaleModel {
		return $this->where('structure', ...$data);
	}

	public function whereStock(...$data): StockSaleModel {
		return $this->where('stock', ...$data);
	}

	public function whereSale(...$data): StockSaleModel {
		return $this->where('sale', ...$data);
	}


}


abstract class StockSaleCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): StockSale {

		$e = new StockSale();

		if(empty($id)) {
			StockSale::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = StockSale::getSelection();
		}

		if(StockSale::model()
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
			$properties = StockSale::getSelection();
		}

		if($sort !== NULL) {
			StockSale::model()->sort($sort);
		}

		return StockSale::model()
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

	public static function getNewElement(array $properties = []): StockSale {

		return new StockSale($properties);

	}

	public static function create(StockSale $e): void {

		StockSale::model()->insert($e);

	}

	public static function update(StockSale $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = StockSale::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, StockSale $e, array $properties): void {

		self::$affected = StockSale::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(StockSale $e): void {

		$e->expects(['id']);

		self::$affected = StockSale::model()->delete($e);

	}

}


class StockSalePage extends \ModulePage {

	protected string $module = 'selling\StockSale';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? StockSaleLib::getPropertiesCreate(),
		   $propertiesUpdate ?? StockSaleLib::getPropertiesUpdate()
		);
	}

}
?>