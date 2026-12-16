<?php
namespace learning;

abstract class ObjectiveElement extends \Element {

	use \FilterElement;

	private static ?ObjectiveModel $model = NULL;

	public static function getSelection(): array {
		return Objective::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ObjectiveModel {
		if(self::$model === NULL) {
			self::$model = new ObjectiveModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Objective::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ObjectiveModel extends \ModuleModel {

	protected string $module = 'learning\Objective';
	protected string $package = 'learning';
	protected string $table = 'learningObjective';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'course' => ['element32', 'learning\Course', 'cast' => 'element'],
			'label' => ['text8', 'min' => 1, 'max' => 250, 'cast' => 'string'],
			'position' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'course', 'label', 'position', 'createdAt'
		]);

		$this->propertiesToModule += [
			'course' => 'learning\Course',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['course']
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

	public function select(...$fields): ObjectiveModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ObjectiveModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ObjectiveModel {
		return $this->where('id', ...$data);
	}

	public function whereCourse(...$data): ObjectiveModel {
		return $this->where('course', ...$data);
	}

	public function whereLabel(...$data): ObjectiveModel {
		return $this->where('label', ...$data);
	}

	public function wherePosition(...$data): ObjectiveModel {
		return $this->where('position', ...$data);
	}

	public function whereCreatedAt(...$data): ObjectiveModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ObjectiveCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Objective {

		$e = new Objective();

		if(empty($id)) {
			Objective::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Objective::getSelection();
		}

		if(Objective::model()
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
			$properties = Objective::getSelection();
		}

		if($sort !== NULL) {
			Objective::model()->sort($sort);
		}

		return Objective::model()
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

	public static function getNewElement(array $properties = []): Objective {

		return new Objective($properties);

	}

	public static function create(Objective $e): void {

		Objective::model()->insert($e);

	}

	public static function update(Objective $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Objective::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Objective $e, array $properties): void {

		self::$affected = Objective::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Objective $e): void {

		$e->expects(['id']);

		self::$affected = Objective::model()->delete($e);

	}

}


class ObjectivePage extends \ModulePage {

	protected string $module = 'learning\Objective';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ObjectiveLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ObjectiveLib::getPropertiesUpdate()
		);
	}

}
?>