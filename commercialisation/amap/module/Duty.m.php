<?php
namespace amap;

abstract class DutyElement extends \Element {

	use \FilterElement;

	private static ?DutyModel $model = NULL;

	public static function getSelection(): array {
		return Duty::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DutyModel {
		if(self::$model === NULL) {
			self::$model = new DutyModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Duty::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DutyModel extends \ModuleModel {

	protected string $module = 'amap\Duty';
	protected string $package = 'amap';
	protected string $table = 'amapDuty';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'distribution' => ['element32', 'amap\Distribution', 'cast' => 'element'],
			'point' => ['element32', 'shop\Point', 'null' => TRUE, 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => 50, 'collate' => 'general', 'cast' => 'string'],
			'places' => ['int8', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'remindedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'distribution', 'point', 'name', 'places', 'remindedAt'
		]);

		$this->propertiesToModule += [
			'distribution' => 'amap\Distribution',
			'point' => 'shop\Point',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['distribution']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'places' :
				return 1;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): DutyModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DutyModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DutyModel {
		return $this->where('id', ...$data);
	}

	public function whereDistribution(...$data): DutyModel {
		return $this->where('distribution', ...$data);
	}

	public function wherePoint(...$data): DutyModel {
		return $this->where('point', ...$data);
	}

	public function whereName(...$data): DutyModel {
		return $this->where('name', ...$data);
	}

	public function wherePlaces(...$data): DutyModel {
		return $this->where('places', ...$data);
	}

	public function whereRemindedAt(...$data): DutyModel {
		return $this->where('remindedAt', ...$data);
	}


}


abstract class DutyCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Duty {

		$e = new Duty();

		if(empty($id)) {
			Duty::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Duty::getSelection();
		}

		if(Duty::model()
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
			$properties = Duty::getSelection();
		}

		if($sort !== NULL) {
			Duty::model()->sort($sort);
		}

		return Duty::model()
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

	public static function getNewElement(array $properties = []): Duty {

		return new Duty($properties);

	}

	public static function create(Duty $e): void {

		Duty::model()->insert($e);

	}

	public static function update(Duty $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Duty::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Duty $e, array $properties): void {

		self::$affected = Duty::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Duty $e): void {

		$e->expects(['id']);

		self::$affected = Duty::model()->delete($e);

	}

}


class DutyPage extends \ModulePage {

	protected string $module = 'amap\Duty';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DutyLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DutyLib::getPropertiesUpdate()
		);
	}

}
?>