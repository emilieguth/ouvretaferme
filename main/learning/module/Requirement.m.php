<?php
namespace learning;

abstract class RequirementElement extends \Element {

	use \FilterElement;

	private static ?RequirementModel $model = NULL;

	public static function getSelection(): array {
		return Requirement::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): RequirementModel {
		if(self::$model === NULL) {
			self::$model = new RequirementModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Requirement::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class RequirementModel extends \ModuleModel {

	protected string $module = 'learning\Requirement';
	protected string $package = 'learning';
	protected string $table = 'learningRequirement';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'course' => ['element32', 'learning\Course', 'cast' => 'element'],
			'label' => ['text8', 'min' => 1, 'max' => 250, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'course', 'label', 'createdAt'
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

	public function select(...$fields): RequirementModel {
		return parent::select(...$fields);
	}

	public function where(...$data): RequirementModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): RequirementModel {
		return $this->where('id', ...$data);
	}

	public function whereCourse(...$data): RequirementModel {
		return $this->where('course', ...$data);
	}

	public function whereLabel(...$data): RequirementModel {
		return $this->where('label', ...$data);
	}

	public function whereCreatedAt(...$data): RequirementModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class RequirementCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Requirement {

		$e = new Requirement();

		if(empty($id)) {
			Requirement::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Requirement::getSelection();
		}

		if(Requirement::model()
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
			$properties = Requirement::getSelection();
		}

		if($sort !== NULL) {
			Requirement::model()->sort($sort);
		}

		return Requirement::model()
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

	public static function getNewElement(array $properties = []): Requirement {

		return new Requirement($properties);

	}

	public static function create(Requirement $e): void {

		Requirement::model()->insert($e);

	}

	public static function update(Requirement $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Requirement::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Requirement $e, array $properties): void {

		self::$affected = Requirement::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Requirement $e): void {

		$e->expects(['id']);

		self::$affected = Requirement::model()->delete($e);

	}

}


class RequirementPage extends \ModulePage {

	protected string $module = 'learning\Requirement';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? RequirementLib::getPropertiesCreate(),
		   $propertiesUpdate ?? RequirementLib::getPropertiesUpdate()
		);
	}

}
?>