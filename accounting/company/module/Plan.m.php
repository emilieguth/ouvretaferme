<?php
namespace company;

abstract class PlanElement extends \Element {

	use \FilterElement;

	private static ?PlanModel $model = NULL;

	const AGRICULTURAL = 'agricultural';
	const ASSOCIATION = 'association';
	const GENERAL = 'general';

	public static function getSelection(): array {
		return Plan::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PlanModel {
		if(self::$model === NULL) {
			self::$model = new PlanModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Plan::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PlanModel extends \ModuleModel {

	protected string $module = 'company\Plan';
	protected string $package = 'company';
	protected string $table = 'companyPlan';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'year' => ['int16', 'cast' => 'int'],
			'isActive' => ['bool', 'cast' => 'bool'],
			'type' => ['enum', [\company\Plan::AGRICULTURAL, \company\Plan::ASSOCIATION, \company\Plan::GENERAL], 'cast' => 'enum'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'year', 'isActive', 'type'
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'isActive' :
				return TRUE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): PlanModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PlanModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PlanModel {
		return $this->where('id', ...$data);
	}

	public function whereYear(...$data): PlanModel {
		return $this->where('year', ...$data);
	}

	public function whereIsActive(...$data): PlanModel {
		return $this->where('isActive', ...$data);
	}

	public function whereType(...$data): PlanModel {
		return $this->where('type', ...$data);
	}


}


abstract class PlanCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Plan {

		$e = new Plan();

		if(empty($id)) {
			Plan::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Plan::getSelection();
		}

		if(Plan::model()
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
			$properties = Plan::getSelection();
		}

		if($sort !== NULL) {
			Plan::model()->sort($sort);
		}

		return Plan::model()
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

	public static function getNewElement(array $properties = []): Plan {

		return new Plan($properties);

	}

	public static function create(Plan $e): void {

		Plan::model()->insert($e);

	}

	public static function update(Plan $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Plan::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Plan $e, array $properties): void {

		self::$affected = Plan::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Plan $e): void {

		$e->expects(['id']);

		self::$affected = Plan::model()->delete($e);

	}

}


class PlanPage extends \ModulePage {

	protected string $module = 'company\Plan';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PlanLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PlanLib::getPropertiesUpdate()
		);
	}

}
?>