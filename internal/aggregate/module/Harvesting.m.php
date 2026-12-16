<?php
namespace aggregate;

abstract class HarvestingElement extends \Element {

	use \FilterElement;

	private static ?HarvestingModel $model = NULL;

	public static function getSelection(): array {
		return Harvesting::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): HarvestingModel {
		if(self::$model === NULL) {
			self::$model = new HarvestingModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Harvesting::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class HarvestingModel extends \ModuleModel {

	protected string $module = 'aggregate\Harvesting';
	protected string $package = 'aggregate';
	protected string $table = 'aggregateHarvesting';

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

	public function select(...$fields): HarvestingModel {
		return parent::select(...$fields);
	}

	public function where(...$data): HarvestingModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): HarvestingModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): HarvestingModel {
		return $this->where('structure', ...$data);
	}

	public function whereDepartment(...$data): HarvestingModel {
		return $this->where('department', ...$data);
	}

	public function wherePlant(...$data): HarvestingModel {
		return $this->where('plant', ...$data);
	}

	public function whereDate(...$data): HarvestingModel {
		return $this->where('date', ...$data);
	}

	public function whereWeek(...$data): HarvestingModel {
		return $this->where('week', ...$data);
	}

	public function whereOnline(...$data): HarvestingModel {
		return $this->where('online', ...$data);
	}


}


abstract class HarvestingCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Harvesting {

		$e = new Harvesting();

		if(empty($id)) {
			Harvesting::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Harvesting::getSelection();
		}

		if(Harvesting::model()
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
			$properties = Harvesting::getSelection();
		}

		if($sort !== NULL) {
			Harvesting::model()->sort($sort);
		}

		return Harvesting::model()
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

	public static function getNewElement(array $properties = []): Harvesting {

		return new Harvesting($properties);

	}

	public static function create(Harvesting $e): void {

		Harvesting::model()->insert($e);

	}

	public static function update(Harvesting $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Harvesting::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Harvesting $e, array $properties): void {

		self::$affected = Harvesting::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Harvesting $e): void {

		$e->expects(['id']);

		self::$affected = Harvesting::model()->delete($e);

	}

}


class HarvestingPage extends \ModulePage {

	protected string $module = 'aggregate\Harvesting';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? HarvestingLib::getPropertiesCreate(),
		   $propertiesUpdate ?? HarvestingLib::getPropertiesUpdate()
		);
	}

}
?>
