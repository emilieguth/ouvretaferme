<?php
namespace projection;

abstract class ProjectionElement extends \Element {

	use \FilterElement;

	private static ?ProjectionModel $model = NULL;

	const REEL_NORMAL = 'reel-normal';
	const REEL_SIMPLIFIE = 'reel-simplifie';
	const SIMPLIFIE_AGRICOLE = 'simplifie-agricole';

	const MONTHLY = 'monthly';
	const QUARTERLY = 'quarterly';
	const ANNUALLY = 'annually';

	const REFUND = 'refund';
	const CARRY = 'carry';

	public static function getSelection(): array {
		return Projection::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProjectionModel {
		if(self::$model === NULL) {
			self::$model = new ProjectionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Projection::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProjectionModel extends \ModuleModel {

	protected string $module = 'projection\Projection';
	protected string $package = 'projection';
	protected string $table = 'projection';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'startDate' => ['date', 'unique' => TRUE, 'cast' => 'string'],
			'endDate' => ['date', 'cast' => 'string'],
			'vatSystem' => ['enum', [\projection\Projection::REEL_NORMAL, \projection\Projection::REEL_SIMPLIFIE, \projection\Projection::SIMPLIFIE_AGRICOLE], 'null' => TRUE, 'cast' => 'enum'],
			'vatFrequency' => ['enum', [\projection\Projection::MONTHLY, \projection\Projection::QUARTERLY, \projection\Projection::ANNUALLY], 'null' => TRUE, 'cast' => 'enum'],
			'vatCredit' => ['enum', [\projection\Projection::REFUND, \projection\Projection::CARRY], 'null' => TRUE, 'cast' => 'enum'],
			'vatDeposit' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'startDate', 'endDate', 'vatSystem', 'vatFrequency', 'vatCredit', 'vatDeposit', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['startDate']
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

	public function encode(string $property, $value) {

		switch($property) {

			case 'vatSystem' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'vatFrequency' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'vatCredit' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ProjectionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProjectionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProjectionModel {
		return $this->where('id', ...$data);
	}

	public function whereStartDate(...$data): ProjectionModel {
		return $this->where('startDate', ...$data);
	}

	public function whereEndDate(...$data): ProjectionModel {
		return $this->where('endDate', ...$data);
	}

	public function whereVatSystem(...$data): ProjectionModel {
		return $this->where('vatSystem', ...$data);
	}

	public function whereVatFrequency(...$data): ProjectionModel {
		return $this->where('vatFrequency', ...$data);
	}

	public function whereVatCredit(...$data): ProjectionModel {
		return $this->where('vatCredit', ...$data);
	}

	public function whereVatDeposit(...$data): ProjectionModel {
		return $this->where('vatDeposit', ...$data);
	}

	public function whereCreatedAt(...$data): ProjectionModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ProjectionModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ProjectionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Projection {

		$e = new Projection();

		if(empty($id)) {
			Projection::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Projection::getSelection();
		}

		if(Projection::model()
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
			$properties = Projection::getSelection();
		}

		if($sort !== NULL) {
			Projection::model()->sort($sort);
		}

		return Projection::model()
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

	public static function getNewElement(array $properties = []): Projection {

		return new Projection($properties);

	}

	public static function create(Projection $e): void {

		Projection::model()->insert($e);

	}

	public static function update(Projection $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Projection::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Projection $e, array $properties): void {

		self::$affected = Projection::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Projection $e): void {

		$e->expects(['id']);

		self::$affected = Projection::model()->delete($e);

	}

}


class ProjectionPage extends \ModulePage {

	protected string $module = 'projection\Projection';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProjectionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProjectionLib::getPropertiesUpdate()
		);
	}

}
?>