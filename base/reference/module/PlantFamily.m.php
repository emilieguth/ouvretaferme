<?php
namespace reference;

abstract class PlantFamilyElement extends \Element {

	use \FilterElement;

	private static ?PlantFamilyModel $model = NULL;

	public static function getSelection(): array {
		return PlantFamily::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PlantFamilyModel {
		if(self::$model === NULL) {
			self::$model = new PlantFamilyModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('PlantFamily::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PlantFamilyModel extends \ModuleModel {

	protected string $module = 'reference\PlantFamily';
	protected string $package = 'reference';
	protected string $table = 'referencePlantFamily';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'fqn' => ['fqn', 'unique' => TRUE, 'cast' => 'string'],
			'color' => ['color', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'fqn', 'color'
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['fqn']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'color' :
				return '#000000';

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): PlantFamilyModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PlantFamilyModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PlantFamilyModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): PlantFamilyModel {
		return $this->where('name', ...$data);
	}

	public function whereFqn(...$data): PlantFamilyModel {
		return $this->where('fqn', ...$data);
	}

	public function whereColor(...$data): PlantFamilyModel {
		return $this->where('color', ...$data);
	}


}


abstract class PlantFamilyCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): PlantFamily {

		$e = new PlantFamily();

		if(empty($id)) {
			PlantFamily::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PlantFamily::getSelection();
		}

		if(PlantFamily::model()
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
			$properties = PlantFamily::getSelection();
		}

		if($sort !== NULL) {
			PlantFamily::model()->sort($sort);
		}

		return PlantFamily::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getByFqn(string $fqn, array $properties = []): PlantFamily {

		$e = new PlantFamily();

		if(empty($fqn)) {
			PlantFamily::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PlantFamily::getSelection();
		}

		if(PlantFamily::model()
			->select($properties)
			->whereFqn($fqn)
			->get($e) === FALSE) {
				$e->setGhost($fqn);
		}

		return $e;

	}

	public static function getByFqns(array $fqns, array $properties = []): \Collection {

		if(empty($fqns)) {
			PlantFamily::model()->reset();
			return new \Collection();
		}

		if($properties === []) {
			$properties = PlantFamily::getSelection();
		}

		return PlantFamily::model()
			->select($properties)
			->whereFqn('IN', $fqns)
			->getCollection(NULL, NULL, 'fqn');

	}

	public static function getCache(mixed $key, \Closure $callback): mixed {
		self::$cache[$key] ??= $callback();
		return self::$cache[$key];
	}

	public static function getAffected(): ?int {
		return self::$affected;
	}

	public static function getNewElement(array $properties = []): PlantFamily {

		return new PlantFamily($properties);

	}

	public static function create(PlantFamily $e): void {

		PlantFamily::model()->insert($e);

	}

	public static function update(PlantFamily $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = PlantFamily::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, PlantFamily $e, array $properties): void {

		self::$affected = PlantFamily::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(PlantFamily $e): void {

		$e->expects(['id']);

		self::$affected = PlantFamily::model()->delete($e);

	}

}


class PlantFamilyPage extends \ModulePage {

	protected string $module = 'reference\PlantFamily';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PlantFamilyLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PlantFamilyLib::getPropertiesUpdate()
		);
	}

}
?>