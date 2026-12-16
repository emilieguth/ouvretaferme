<?php
namespace amap;

abstract class VolunteerElement extends \Element {

	use \FilterElement;

	private static ?VolunteerModel $model = NULL;

	public static function getSelection(): array {
		return Volunteer::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): VolunteerModel {
		if(self::$model === NULL) {
			self::$model = new VolunteerModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Volunteer::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class VolunteerModel extends \ModuleModel {

	protected string $module = 'amap\Volunteer';
	protected string $package = 'amap';
	protected string $table = 'amapVolunteer';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'duty' => ['element32', 'amap\Duty', 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'duty', 'customer', 'createdAt'
		]);

		$this->propertiesToModule += [
			'duty' => 'amap\Duty',
			'customer' => 'selling\Customer',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['customer']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['duty', 'customer']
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

	public function select(...$fields): VolunteerModel {
		return parent::select(...$fields);
	}

	public function where(...$data): VolunteerModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): VolunteerModel {
		return $this->where('id', ...$data);
	}

	public function whereDuty(...$data): VolunteerModel {
		return $this->where('duty', ...$data);
	}

	public function whereCustomer(...$data): VolunteerModel {
		return $this->where('customer', ...$data);
	}

	public function whereCreatedAt(...$data): VolunteerModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class VolunteerCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Volunteer {

		$e = new Volunteer();

		if(empty($id)) {
			Volunteer::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Volunteer::getSelection();
		}

		if(Volunteer::model()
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
			$properties = Volunteer::getSelection();
		}

		if($sort !== NULL) {
			Volunteer::model()->sort($sort);
		}

		return Volunteer::model()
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

	public static function getNewElement(array $properties = []): Volunteer {

		return new Volunteer($properties);

	}

	public static function create(Volunteer $e): void {

		Volunteer::model()->insert($e);

	}

	public static function update(Volunteer $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Volunteer::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Volunteer $e, array $properties): void {

		self::$affected = Volunteer::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Volunteer $e): void {

		$e->expects(['id']);

		self::$affected = Volunteer::model()->delete($e);

	}

}


class VolunteerPage extends \ModulePage {

	protected string $module = 'amap\Volunteer';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? VolunteerLib::getPropertiesCreate(),
		   $propertiesUpdate ?? VolunteerLib::getPropertiesUpdate()
		);
	}

}
?>