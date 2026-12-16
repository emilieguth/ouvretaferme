<?php
namespace bank;

abstract class EmptyPeriodElement extends \Element {

	use \FilterElement;

	private static ?EmptyPeriodModel $model = NULL;

	public static function getSelection(): array {
		return EmptyPeriod::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): EmptyPeriodModel {
		if(self::$model === NULL) {
			self::$model = new EmptyPeriodModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('EmptyPeriod::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class EmptyPeriodModel extends \ModuleModel {

	protected string $module = 'bank\EmptyPeriod';
	protected string $package = 'bank';
	protected string $table = 'bankEmptyPeriod';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'account' => ['element32', 'bank\BankAccount', 'cast' => 'element'],
			'startDate' => ['date', 'cast' => 'string'],
			'endDate' => ['date', 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'account', 'startDate', 'endDate', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'account' => 'bank\BankAccount',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['account']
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

	public function select(...$fields): EmptyPeriodModel {
		return parent::select(...$fields);
	}

	public function where(...$data): EmptyPeriodModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): EmptyPeriodModel {
		return $this->where('id', ...$data);
	}

	public function whereAccount(...$data): EmptyPeriodModel {
		return $this->where('account', ...$data);
	}

	public function whereStartDate(...$data): EmptyPeriodModel {
		return $this->where('startDate', ...$data);
	}

	public function whereEndDate(...$data): EmptyPeriodModel {
		return $this->where('endDate', ...$data);
	}

	public function whereCreatedAt(...$data): EmptyPeriodModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): EmptyPeriodModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class EmptyPeriodCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): EmptyPeriod {

		$e = new EmptyPeriod();

		if(empty($id)) {
			EmptyPeriod::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = EmptyPeriod::getSelection();
		}

		if(EmptyPeriod::model()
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
			$properties = EmptyPeriod::getSelection();
		}

		if($sort !== NULL) {
			EmptyPeriod::model()->sort($sort);
		}

		return EmptyPeriod::model()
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

	public static function getNewElement(array $properties = []): EmptyPeriod {

		return new EmptyPeriod($properties);

	}

	public static function create(EmptyPeriod $e): void {

		EmptyPeriod::model()->insert($e);

	}

	public static function update(EmptyPeriod $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = EmptyPeriod::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, EmptyPeriod $e, array $properties): void {

		self::$affected = EmptyPeriod::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(EmptyPeriod $e): void {

		$e->expects(['id']);

		self::$affected = EmptyPeriod::model()->delete($e);

	}

}


class EmptyPeriodPage extends \ModulePage {

	protected string $module = 'bank\EmptyPeriod';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? EmptyPeriodLib::getPropertiesCreate(),
		   $propertiesUpdate ?? EmptyPeriodLib::getPropertiesUpdate()
		);
	}

}
?>