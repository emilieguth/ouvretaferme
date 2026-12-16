<?php
namespace reference;

abstract class PlantVarietyNameElement extends \Element {

	use \FilterElement;

	private static ?PlantVarietyNameModel $model = NULL;

	public static function getSelection(): array {
		return PlantVarietyName::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PlantVarietyNameModel {
		if(self::$model === NULL) {
			self::$model = new PlantVarietyNameModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('PlantVarietyName::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PlantVarietyNameModel extends \ModuleModel {

	protected string $module = 'reference\PlantVarietyName';
	protected string $package = 'reference';
	protected string $table = 'referencePlantVarietyName';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'variety' => ['element32', 'reference\PlantVariety', 'cast' => 'element'],
			'plant' => ['element32', 'reference\Plant', 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => 50, 'collate' => 'general', 'cast' => 'string'],
			'searchKey' => ['text8', 'min' => 1, 'max' => 50, 'cast' => 'string'],
			'sortKey' => ['text8', 'min' => 1, 'max' => 50, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'variety', 'plant', 'name', 'searchKey', 'sortKey'
		]);

		$this->propertiesToModule += [
			'variety' => 'reference\PlantVariety',
			'plant' => 'reference\Plant',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['variety'],
			['plant', 'searchKey'],
			['plant', 'sortKey']
		]);

	}

	public function select(...$fields): PlantVarietyNameModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PlantVarietyNameModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PlantVarietyNameModel {
		return $this->where('id', ...$data);
	}

	public function whereVariety(...$data): PlantVarietyNameModel {
		return $this->where('variety', ...$data);
	}

	public function wherePlant(...$data): PlantVarietyNameModel {
		return $this->where('plant', ...$data);
	}

	public function whereName(...$data): PlantVarietyNameModel {
		return $this->where('name', ...$data);
	}

	public function whereSearchKey(...$data): PlantVarietyNameModel {
		return $this->where('searchKey', ...$data);
	}

	public function whereSortKey(...$data): PlantVarietyNameModel {
		return $this->where('sortKey', ...$data);
	}


}


abstract class PlantVarietyNameCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): PlantVarietyName {

		$e = new PlantVarietyName();

		if(empty($id)) {
			PlantVarietyName::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PlantVarietyName::getSelection();
		}

		if(PlantVarietyName::model()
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
			$properties = PlantVarietyName::getSelection();
		}

		if($sort !== NULL) {
			PlantVarietyName::model()->sort($sort);
		}

		return PlantVarietyName::model()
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

	public static function getNewElement(array $properties = []): PlantVarietyName {

		return new PlantVarietyName($properties);

	}

	public static function create(PlantVarietyName $e): void {

		PlantVarietyName::model()->insert($e);

	}

	public static function update(PlantVarietyName $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = PlantVarietyName::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, PlantVarietyName $e, array $properties): void {

		self::$affected = PlantVarietyName::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(PlantVarietyName $e): void {

		$e->expects(['id']);

		self::$affected = PlantVarietyName::model()->delete($e);

	}

}


class PlantVarietyNamePage extends \ModulePage {

	protected string $module = 'reference\PlantVarietyName';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PlantVarietyNameLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PlantVarietyNameLib::getPropertiesUpdate()
		);
	}

}
?>