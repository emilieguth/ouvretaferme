<?php
namespace amap;

abstract class DutyExemptionElement extends \Element {

	use \FilterElement;

	private static ?DutyExemptionModel $model = NULL;

	public static function getSelection(): array {
		return DutyExemption::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DutyExemptionModel {
		if(self::$model === NULL) {
			self::$model = new DutyExemptionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DutyExemption::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DutyExemptionModel extends \ModuleModel {

	protected string $module = 'amap\DutyExemption';
	protected string $package = 'amap';
	protected string $table = 'amapDutyExemption';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'amap' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'unique' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'amap', 'customer', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'amap' => 'structure\Structure',
			'customer' => 'selling\Customer',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['amap']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['customer']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): DutyExemptionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DutyExemptionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DutyExemptionModel {
		return $this->where('id', ...$data);
	}

	public function whereAmap(...$data): DutyExemptionModel {
		return $this->where('amap', ...$data);
	}

	public function whereCustomer(...$data): DutyExemptionModel {
		return $this->where('customer', ...$data);
	}

	public function whereCreatedAt(...$data): DutyExemptionModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): DutyExemptionModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class DutyExemptionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DutyExemption {

		$e = new DutyExemption();

		if(empty($id)) {
			DutyExemption::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DutyExemption::getSelection();
		}

		if(DutyExemption::model()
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
			$properties = DutyExemption::getSelection();
		}

		if($sort !== NULL) {
			DutyExemption::model()->sort($sort);
		}

		return DutyExemption::model()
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

	public static function getNewElement(array $properties = []): DutyExemption {

		return new DutyExemption($properties);

	}

	public static function create(DutyExemption $e): void {

		DutyExemption::model()->insert($e);

	}

	public static function update(DutyExemption $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DutyExemption::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DutyExemption $e, array $properties): void {

		self::$affected = DutyExemption::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DutyExemption $e): void {

		$e->expects(['id']);

		self::$affected = DutyExemption::model()->delete($e);

	}

}


class DutyExemptionPage extends \ModulePage {

	protected string $module = 'amap\DutyExemption';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DutyExemptionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DutyExemptionLib::getPropertiesUpdate()
		);
	}

}
?>