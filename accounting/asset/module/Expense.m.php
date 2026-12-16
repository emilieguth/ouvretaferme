<?php
namespace asset;

abstract class ExpenseElement extends \Element {

	use \FilterElement;

	private static ?ExpenseModel $model = NULL;

	public static function getSelection(): array {
		return Expense::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ExpenseModel {
		if(self::$model === NULL) {
			self::$model = new ExpenseModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Expense::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ExpenseModel extends \ModuleModel {

	protected string $module = 'asset\Expense';
	protected string $package = 'asset';
	protected string $table = 'assetExpense';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'asset' => ['element32', 'asset\Asset', 'cast' => 'element'],
			'operation' => ['element32', 'journal\Operation', 'cast' => 'element'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'asset', 'operation', 'amount', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'asset' => 'asset\Asset',
			'operation' => 'journal\Operation',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['operation']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['asset', 'operation']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): ExpenseModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ExpenseModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ExpenseModel {
		return $this->where('id', ...$data);
	}

	public function whereAsset(...$data): ExpenseModel {
		return $this->where('asset', ...$data);
	}

	public function whereOperation(...$data): ExpenseModel {
		return $this->where('operation', ...$data);
	}

	public function whereAmount(...$data): ExpenseModel {
		return $this->where('amount', ...$data);
	}

	public function whereCreatedAt(...$data): ExpenseModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ExpenseModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ExpenseCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Expense {

		$e = new Expense();

		if(empty($id)) {
			Expense::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Expense::getSelection();
		}

		if(Expense::model()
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
			$properties = Expense::getSelection();
		}

		if($sort !== NULL) {
			Expense::model()->sort($sort);
		}

		return Expense::model()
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

	public static function getNewElement(array $properties = []): Expense {

		return new Expense($properties);

	}

	public static function create(Expense $e): void {

		Expense::model()->insert($e);

	}

	public static function update(Expense $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Expense::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Expense $e, array $properties): void {

		self::$affected = Expense::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Expense $e): void {

		$e->expects(['id']);

		self::$affected = Expense::model()->delete($e);

	}

}


class ExpensePage extends \ModulePage {

	protected string $module = 'asset\Expense';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ExpenseLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ExpenseLib::getPropertiesUpdate()
		);
	}

}
?>