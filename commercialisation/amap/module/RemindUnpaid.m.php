<?php
namespace amap;

abstract class RemindUnpaidElement extends \Element {

	use \FilterElement;

	private static ?RemindUnpaidModel $model = NULL;

	public static function getSelection(): array {
		return RemindUnpaid::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): RemindUnpaidModel {
		if(self::$model === NULL) {
			self::$model = new RemindUnpaidModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('RemindUnpaid::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class RemindUnpaidModel extends \ModuleModel {

	protected string $module = 'amap\RemindUnpaid';
	protected string $package = 'amap';
	protected string $table = 'amapRemindUnpaid';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'sale' => ['element32', 'selling\Sale', 'unique' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'sale', 'createdAt'
		]);

		$this->propertiesToModule += [
			'sale' => 'selling\Sale',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['sale']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): RemindUnpaidModel {
		return parent::select(...$fields);
	}

	public function where(...$data): RemindUnpaidModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): RemindUnpaidModel {
		return $this->where('id', ...$data);
	}

	public function whereSale(...$data): RemindUnpaidModel {
		return $this->where('sale', ...$data);
	}

	public function whereCreatedAt(...$data): RemindUnpaidModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class RemindUnpaidCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): RemindUnpaid {

		$e = new RemindUnpaid();

		if(empty($id)) {
			RemindUnpaid::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = RemindUnpaid::getSelection();
		}

		if(RemindUnpaid::model()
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
			$properties = RemindUnpaid::getSelection();
		}

		if($sort !== NULL) {
			RemindUnpaid::model()->sort($sort);
		}

		return RemindUnpaid::model()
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

	public static function getNewElement(array $properties = []): RemindUnpaid {

		return new RemindUnpaid($properties);

	}

	public static function create(RemindUnpaid $e): void {

		RemindUnpaid::model()->insert($e);

	}

	public static function update(RemindUnpaid $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = RemindUnpaid::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, RemindUnpaid $e, array $properties): void {

		self::$affected = RemindUnpaid::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(RemindUnpaid $e): void {

		$e->expects(['id']);

		self::$affected = RemindUnpaid::model()->delete($e);

	}

}


class RemindUnpaidPage extends \ModulePage {

	protected string $module = 'amap\RemindUnpaid';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? RemindUnpaidLib::getPropertiesCreate(),
		   $propertiesUpdate ?? RemindUnpaidLib::getPropertiesUpdate()
		);
	}

}
?>