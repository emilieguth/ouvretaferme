<?php
namespace financialYear;

abstract class InventoryElement extends \Element {

	use \FilterElement;

	private static ?InventoryModel $model = NULL;

	public static function getSelection(): array {
		return Inventory::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): InventoryModel {
		if(self::$model === NULL) {
			self::$model = new InventoryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Inventory::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class InventoryModel extends \ModuleModel {

	protected string $module = 'financialYear\Inventory';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearInventory';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'accountLabel' => ['text8', 'cast' => 'string'],
			'value' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0, 'max' => 99999999.99, 'cast' => 'float'],
			'variationAccountLabel' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'accountLabel', 'value', 'variationAccountLabel', 'hash', 'createdAt', 'updatedAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['financialYear', 'accountLabel']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): InventoryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): InventoryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): InventoryModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): InventoryModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereAccountLabel(...$data): InventoryModel {
		return $this->where('accountLabel', ...$data);
	}

	public function whereValue(...$data): InventoryModel {
		return $this->where('value', ...$data);
	}

	public function whereVariationAccountLabel(...$data): InventoryModel {
		return $this->where('variationAccountLabel', ...$data);
	}

	public function whereHash(...$data): InventoryModel {
		return $this->where('hash', ...$data);
	}

	public function whereCreatedAt(...$data): InventoryModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): InventoryModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereCreatedBy(...$data): InventoryModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class InventoryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Inventory {

		$e = new Inventory();

		if(empty($id)) {
			Inventory::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Inventory::getSelection();
		}

		if(Inventory::model()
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
			$properties = Inventory::getSelection();
		}

		if($sort !== NULL) {
			Inventory::model()->sort($sort);
		}

		return Inventory::model()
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

	public static function getNewElement(array $properties = []): Inventory {

		return new Inventory($properties);

	}

	public static function create(Inventory $e): void {

		Inventory::model()->insert($e);

	}

	public static function update(Inventory $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Inventory::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Inventory $e, array $properties): void {

		self::$affected = Inventory::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Inventory $e): void {

		$e->expects(['id']);

		self::$affected = Inventory::model()->delete($e);

	}

}


class InventoryPage extends \ModulePage {

	protected string $module = 'financialYear\Inventory';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? InventoryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? InventoryLib::getPropertiesUpdate()
		);
	}

}
?>