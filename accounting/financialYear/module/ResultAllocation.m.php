<?php
namespace financialYear;

abstract class ResultAllocationElement extends \Element {

	use \FilterElement;

	private static ?ResultAllocationModel $model = NULL;

	public static function getSelection(): array {
		return ResultAllocation::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ResultAllocationModel {
		if(self::$model === NULL) {
			self::$model = new ResultAllocationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ResultAllocation::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ResultAllocationModel extends \ModuleModel {

	protected string $module = 'financialYear\ResultAllocation';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearResultAllocation';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'accountLabel' => ['text8', 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0, 'max' => 99999999.99, 'cast' => 'float'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'accountLabel', 'amount', 'hash', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['hash']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['financialYear', 'accountLabel']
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

	public function select(...$fields): ResultAllocationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ResultAllocationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ResultAllocationModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): ResultAllocationModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereAccountLabel(...$data): ResultAllocationModel {
		return $this->where('accountLabel', ...$data);
	}

	public function whereAmount(...$data): ResultAllocationModel {
		return $this->where('amount', ...$data);
	}

	public function whereHash(...$data): ResultAllocationModel {
		return $this->where('hash', ...$data);
	}

	public function whereCreatedAt(...$data): ResultAllocationModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ResultAllocationModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ResultAllocationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ResultAllocation {

		$e = new ResultAllocation();

		if(empty($id)) {
			ResultAllocation::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ResultAllocation::getSelection();
		}

		if(ResultAllocation::model()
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
			$properties = ResultAllocation::getSelection();
		}

		if($sort !== NULL) {
			ResultAllocation::model()->sort($sort);
		}

		return ResultAllocation::model()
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

	public static function getNewElement(array $properties = []): ResultAllocation {

		return new ResultAllocation($properties);

	}

	public static function create(ResultAllocation $e): void {

		ResultAllocation::model()->insert($e);

	}

	public static function update(ResultAllocation $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ResultAllocation::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ResultAllocation $e, array $properties): void {

		self::$affected = ResultAllocation::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ResultAllocation $e): void {

		$e->expects(['id']);

		self::$affected = ResultAllocation::model()->delete($e);

	}

}


class ResultAllocationPage extends \ModulePage {

	protected string $module = 'financialYear\ResultAllocation';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ResultAllocationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ResultAllocationLib::getPropertiesUpdate()
		);
	}

}
?>