<?php
namespace reference;

abstract class PlantPathogenElement extends \Element {

	use \FilterElement;

	private static ?PlantPathogenModel $model = NULL;

	public static function getSelection(): array {
		return PlantPathogen::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PlantPathogenModel {
		if(self::$model === NULL) {
			self::$model = new PlantPathogenModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('PlantPathogen::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PlantPathogenModel extends \ModuleModel {

	protected string $module = 'reference\PlantPathogen';
	protected string $package = 'reference';
	protected string $table = 'referencePlantPathogen';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'plant' => ['element32', 'reference\Plant', 'cast' => 'element'],
			'code' => ['text8', 'min' => 1, 'max' => 20, 'cast' => 'string'],
			'name' => ['text8', 'min' => 1, 'max' => 60, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'plant', 'code', 'name'
		]);

		$this->propertiesToModule += [
			'plant' => 'reference\Plant',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['plant', 'code']
		]);

	}

	public function select(...$fields): PlantPathogenModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PlantPathogenModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PlantPathogenModel {
		return $this->where('id', ...$data);
	}

	public function wherePlant(...$data): PlantPathogenModel {
		return $this->where('plant', ...$data);
	}

	public function whereCode(...$data): PlantPathogenModel {
		return $this->where('code', ...$data);
	}

	public function whereName(...$data): PlantPathogenModel {
		return $this->where('name', ...$data);
	}


}


abstract class PlantPathogenCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): PlantPathogen {

		$e = new PlantPathogen();

		if(empty($id)) {
			PlantPathogen::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PlantPathogen::getSelection();
		}

		if(PlantPathogen::model()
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
			$properties = PlantPathogen::getSelection();
		}

		if($sort !== NULL) {
			PlantPathogen::model()->sort($sort);
		}

		return PlantPathogen::model()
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

	public static function getNewElement(array $properties = []): PlantPathogen {

		return new PlantPathogen($properties);

	}

	public static function create(PlantPathogen $e): void {

		PlantPathogen::model()->insert($e);

	}

	public static function update(PlantPathogen $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = PlantPathogen::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, PlantPathogen $e, array $properties): void {

		self::$affected = PlantPathogen::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(PlantPathogen $e): void {

		$e->expects(['id']);

		self::$affected = PlantPathogen::model()->delete($e);

	}

}


class PlantPathogenPage extends \ModulePage {

	protected string $module = 'reference\PlantPathogen';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PlantPathogenLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PlantPathogenLib::getPropertiesUpdate()
		);
	}

}
?>