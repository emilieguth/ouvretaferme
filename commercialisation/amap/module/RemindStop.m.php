<?php
namespace amap;

abstract class RemindStopElement extends \Element {

	use \FilterElement;

	private static ?RemindStopModel $model = NULL;

	public static function getSelection(): array {
		return RemindStop::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): RemindStopModel {
		if(self::$model === NULL) {
			self::$model = new RemindStopModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('RemindStop::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class RemindStopModel extends \ModuleModel {

	protected string $module = 'amap\RemindStop';
	protected string $package = 'amap';
	protected string $table = 'amapRemindStop';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'amap' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'unique' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'amap', 'customer', 'createdAt'
		]);

		$this->propertiesToModule += [
			'amap' => 'structure\Structure',
			'customer' => 'selling\Customer',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['amap']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['customer']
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

	public function select(...$fields): RemindStopModel {
		return parent::select(...$fields);
	}

	public function where(...$data): RemindStopModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): RemindStopModel {
		return $this->where('id', ...$data);
	}

	public function whereAmap(...$data): RemindStopModel {
		return $this->where('amap', ...$data);
	}

	public function whereCustomer(...$data): RemindStopModel {
		return $this->where('customer', ...$data);
	}

	public function whereCreatedAt(...$data): RemindStopModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class RemindStopCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): RemindStop {

		$e = new RemindStop();

		if(empty($id)) {
			RemindStop::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = RemindStop::getSelection();
		}

		if(RemindStop::model()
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
			$properties = RemindStop::getSelection();
		}

		if($sort !== NULL) {
			RemindStop::model()->sort($sort);
		}

		return RemindStop::model()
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

	public static function getNewElement(array $properties = []): RemindStop {

		return new RemindStop($properties);

	}

	public static function create(RemindStop $e): void {

		RemindStop::model()->insert($e);

	}

	public static function update(RemindStop $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = RemindStop::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, RemindStop $e, array $properties): void {

		self::$affected = RemindStop::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(RemindStop $e): void {

		$e->expects(['id']);

		self::$affected = RemindStop::model()->delete($e);

	}

}


class RemindStopPage extends \ModulePage {

	protected string $module = 'amap\RemindStop';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? RemindStopLib::getPropertiesCreate(),
		   $propertiesUpdate ?? RemindStopLib::getPropertiesUpdate()
		);
	}

}
?>