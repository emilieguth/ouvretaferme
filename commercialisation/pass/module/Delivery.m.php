<?php
namespace pass;

abstract class DeliveryElement extends \Element {

	use \FilterElement;

	private static ?DeliveryModel $model = NULL;

	const PLANNED = 'planned';
	const DONE = 'done';
	const CANCELED = 'canceled';

	public static function getSelection(): array {
		return Delivery::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DeliveryModel {
		if(self::$model === NULL) {
			self::$model = new DeliveryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Delivery::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DeliveryModel extends \ModuleModel {

	protected string $module = 'pass\Delivery';
	protected string $package = 'pass';
	protected string $table = 'passDelivery';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'pass' => ['element32', 'pass\Pass', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'position' => ['int16', 'min' => 1, 'max' => 200, 'cast' => 'int'],
			'date' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'dateInitial' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'dateClosed' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\pass\Delivery::PLANNED, \pass\Delivery::DONE, \pass\Delivery::CANCELED], 'cast' => 'enum'],
			'doneAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'doneBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'element'],
			'creditNote' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'pass', 'structure', 'position', 'date', 'dateInitial', 'dateClosed', 'status', 'doneAt', 'doneBy', 'sale', 'creditNote'
		]);

		$this->propertiesToModule += [
			'pass' => 'pass\Pass',
			'structure' => 'structure\Structure',
			'doneBy' => 'user\User',
			'sale' => 'selling\Sale',
			'creditNote' => 'selling\Sale',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'date'],
			['pass', 'position']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['sale']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Delivery::PLANNED;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): DeliveryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DeliveryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DeliveryModel {
		return $this->where('id', ...$data);
	}

	public function wherePass(...$data): DeliveryModel {
		return $this->where('pass', ...$data);
	}

	public function whereStructure(...$data): DeliveryModel {
		return $this->where('structure', ...$data);
	}

	public function wherePosition(...$data): DeliveryModel {
		return $this->where('position', ...$data);
	}

	public function whereDate(...$data): DeliveryModel {
		return $this->where('date', ...$data);
	}

	public function whereDateInitial(...$data): DeliveryModel {
		return $this->where('dateInitial', ...$data);
	}

	public function whereDateClosed(...$data): DeliveryModel {
		return $this->where('dateClosed', ...$data);
	}

	public function whereStatus(...$data): DeliveryModel {
		return $this->where('status', ...$data);
	}

	public function whereDoneAt(...$data): DeliveryModel {
		return $this->where('doneAt', ...$data);
	}

	public function whereDoneBy(...$data): DeliveryModel {
		return $this->where('doneBy', ...$data);
	}

	public function whereSale(...$data): DeliveryModel {
		return $this->where('sale', ...$data);
	}

	public function whereCreditNote(...$data): DeliveryModel {
		return $this->where('creditNote', ...$data);
	}


}


abstract class DeliveryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Delivery {

		$e = new Delivery();

		if(empty($id)) {
			Delivery::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Delivery::getSelection();
		}

		if(Delivery::model()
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
			$properties = Delivery::getSelection();
		}

		if($sort !== NULL) {
			Delivery::model()->sort($sort);
		}

		return Delivery::model()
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

	public static function getNewElement(array $properties = []): Delivery {

		return new Delivery($properties);

	}

	public static function create(Delivery $e): void {

		Delivery::model()->insert($e);

	}

	public static function update(Delivery $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Delivery::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Delivery $e, array $properties): void {

		self::$affected = Delivery::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Delivery $e): void {

		$e->expects(['id']);

		self::$affected = Delivery::model()->delete($e);

	}

}


class DeliveryPage extends \ModulePage {

	protected string $module = 'pass\Delivery';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DeliveryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DeliveryLib::getPropertiesUpdate()
		);
	}

}
?>