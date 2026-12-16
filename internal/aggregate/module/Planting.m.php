<?php
namespace aggregate;

abstract class PlantingElement extends \Element {

	use \FilterElement;

	private static ?PlantingModel $model = NULL;

	public static function getSelection(): array {
		return Planting::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PlantingModel {
		if(self::$model === NULL) {
			self::$model = new PlantingModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Planting::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PlantingModel extends \ModuleModel {

	protected string $module = 'aggregate\Planting';
	protected string $package = 'aggregate';
	protected string $table = 'aggregatePlanting';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'department' => ['text8', 'min' => 2, 'max' => 3, 'charset' => 'ascii', 'cast' => 'string'],
			'plant' => ['element32', 'reference\Plant', 'cast' => 'element'],
			'date' => ['date', 'cast' => 'string'],
			'week' => ['week', 'cast' => 'string'],
			'online' => ['bool', 'cast' => 'bool'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'department', 'plant', 'date', 'week', 'online'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'plant' => 'reference\Plant',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['online', 'week', 'department']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['online', 'structure', 'plant', 'date']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'online' :
				return FALSE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): PlantingModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PlantingModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PlantingModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): PlantingModel {
		return $this->where('structure', ...$data);
	}

	public function whereDepartment(...$data): PlantingModel {
		return $this->where('department', ...$data);
	}

	public function wherePlant(...$data): PlantingModel {
		return $this->where('plant', ...$data);
	}

	public function whereDate(...$data): PlantingModel {
		return $this->where('date', ...$data);
	}

	public function whereWeek(...$data): PlantingModel {
		return $this->where('week', ...$data);
	}

	public function whereOnline(...$data): PlantingModel {
		return $this->where('online', ...$data);
	}


}


abstract class PlantingCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Planting {

		$e = new Planting();

		if(empty($id)) {
			Planting::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Planting::getSelection();
		}

		if(Planting::model()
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
			$properties = Planting::getSelection();
		}

		if($sort !== NULL) {
			Planting::model()->sort($sort);
		}

		return Planting::model()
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

	public static function getNewElement(array $properties = []): Planting {

		return new Planting($properties);

	}

	public static function create(Planting $e): void {

		Planting::model()->insert($e);

	}

	public static function update(Planting $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Planting::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Planting $e, array $properties): void {

		self::$affected = Planting::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Planting $e): void {

		$e->expects(['id']);

		self::$affected = Planting::model()->delete($e);

	}

}


class PlantingPage extends \ModulePage {

	protected string $module = 'aggregate\Planting';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PlantingLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PlantingLib::getPropertiesUpdate()
		);
	}

}
?>
