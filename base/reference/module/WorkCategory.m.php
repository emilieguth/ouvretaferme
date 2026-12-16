<?php
namespace reference;

abstract class WorkCategoryElement extends \Element {

	use \FilterElement;

	private static ?WorkCategoryModel $model = NULL;

	public static function getSelection(): array {
		return WorkCategory::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): WorkCategoryModel {
		if(self::$model === NULL) {
			self::$model = new WorkCategoryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('WorkCategory::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class WorkCategoryModel extends \ModuleModel {

	protected string $module = 'reference\WorkCategory';
	protected string $package = 'reference';
	protected string $table = 'referenceWorkCategory';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'fqn' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'position' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'fqn', 'position'
		]);

	}

	public function select(...$fields): WorkCategoryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): WorkCategoryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): WorkCategoryModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): WorkCategoryModel {
		return $this->where('name', ...$data);
	}

	public function whereFqn(...$data): WorkCategoryModel {
		return $this->where('fqn', ...$data);
	}

	public function wherePosition(...$data): WorkCategoryModel {
		return $this->where('position', ...$data);
	}


}


abstract class WorkCategoryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): WorkCategory {

		$e = new WorkCategory();

		if(empty($id)) {
			WorkCategory::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = WorkCategory::getSelection();
		}

		if(WorkCategory::model()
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
			$properties = WorkCategory::getSelection();
		}

		if($sort !== NULL) {
			WorkCategory::model()->sort($sort);
		}

		return WorkCategory::model()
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

	public static function getNewElement(array $properties = []): WorkCategory {

		return new WorkCategory($properties);

	}

	public static function create(WorkCategory $e): void {

		WorkCategory::model()->insert($e);

	}

	public static function update(WorkCategory $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = WorkCategory::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, WorkCategory $e, array $properties): void {

		self::$affected = WorkCategory::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(WorkCategory $e): void {

		$e->expects(['id']);

		self::$affected = WorkCategory::model()->delete($e);

	}

}


class WorkCategoryPage extends \ModulePage {

	protected string $module = 'reference\WorkCategory';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? WorkCategoryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? WorkCategoryLib::getPropertiesUpdate()
		);
	}

}
?>