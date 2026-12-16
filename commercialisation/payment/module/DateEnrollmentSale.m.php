<?php
namespace payment;

abstract class DateEnrollmentSaleElement extends \Element {

	use \FilterElement;

	private static ?DateEnrollmentSaleModel $model = NULL;

	public static function getSelection(): array {
		return DateEnrollmentSale::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DateEnrollmentSaleModel {
		if(self::$model === NULL) {
			self::$model = new DateEnrollmentSaleModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DateEnrollmentSale::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DateEnrollmentSaleModel extends \ModuleModel {

	protected string $module = 'payment\DateEnrollmentSale';
	protected string $package = 'payment';
	protected string $table = 'paymentDateEnrollmentSale';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'dateEnrollment' => ['element32', 'learning\DateEnrollment', 'cast' => 'element'],
			'sale' => ['element32', 'selling\Sale', 'unique' => TRUE, 'cast' => 'element'],
			'customerCreated' => ['bool', 'cast' => 'bool'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'dateEnrollment', 'sale', 'customerCreated', 'createdAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'dateEnrollment' => 'learning\DateEnrollment',
			'sale' => 'selling\Sale',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['dateEnrollment']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['sale']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'customerCreated' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): DateEnrollmentSaleModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DateEnrollmentSaleModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DateEnrollmentSaleModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): DateEnrollmentSaleModel {
		return $this->where('structure', ...$data);
	}

	public function whereDateEnrollment(...$data): DateEnrollmentSaleModel {
		return $this->where('dateEnrollment', ...$data);
	}

	public function whereSale(...$data): DateEnrollmentSaleModel {
		return $this->where('sale', ...$data);
	}

	public function whereCustomerCreated(...$data): DateEnrollmentSaleModel {
		return $this->where('customerCreated', ...$data);
	}

	public function whereCreatedAt(...$data): DateEnrollmentSaleModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class DateEnrollmentSaleCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DateEnrollmentSale {

		$e = new DateEnrollmentSale();

		if(empty($id)) {
			DateEnrollmentSale::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DateEnrollmentSale::getSelection();
		}

		if(DateEnrollmentSale::model()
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
			$properties = DateEnrollmentSale::getSelection();
		}

		if($sort !== NULL) {
			DateEnrollmentSale::model()->sort($sort);
		}

		return DateEnrollmentSale::model()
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

	public static function getNewElement(array $properties = []): DateEnrollmentSale {

		return new DateEnrollmentSale($properties);

	}

	public static function create(DateEnrollmentSale $e): void {

		DateEnrollmentSale::model()->insert($e);

	}

	public static function update(DateEnrollmentSale $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DateEnrollmentSale::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DateEnrollmentSale $e, array $properties): void {

		self::$affected = DateEnrollmentSale::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DateEnrollmentSale $e): void {

		$e->expects(['id']);

		self::$affected = DateEnrollmentSale::model()->delete($e);

	}

}


class DateEnrollmentSalePage extends \ModulePage {

	protected string $module = 'payment\DateEnrollmentSale';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DateEnrollmentSaleLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DateEnrollmentSaleLib::getPropertiesUpdate()
		);
	}

}
?>