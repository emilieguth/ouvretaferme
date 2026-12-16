<?php
namespace amap;

abstract class CustomerLinkElement extends \Element {

	use \FilterElement;

	private static ?CustomerLinkModel $model = NULL;

	public static function getSelection(): array {
		return CustomerLink::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CustomerLinkModel {
		if(self::$model === NULL) {
			self::$model = new CustomerLinkModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CustomerLink::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CustomerLinkModel extends \ModuleModel {

	protected string $module = 'amap\CustomerLink';
	protected string $package = 'amap';
	protected string $table = 'amapCustomerLink';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'customer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'producer' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'customerProducer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'customer', 'producer', 'customerProducer', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'customer' => 'selling\Customer',
			'producer' => 'structure\Structure',
			'customerProducer' => 'selling\Customer',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['customerProducer']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['customer', 'producer']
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

	public function select(...$fields): CustomerLinkModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CustomerLinkModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CustomerLinkModel {
		return $this->where('id', ...$data);
	}

	public function whereCustomer(...$data): CustomerLinkModel {
		return $this->where('customer', ...$data);
	}

	public function whereProducer(...$data): CustomerLinkModel {
		return $this->where('producer', ...$data);
	}

	public function whereCustomerProducer(...$data): CustomerLinkModel {
		return $this->where('customerProducer', ...$data);
	}

	public function whereCreatedAt(...$data): CustomerLinkModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): CustomerLinkModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class CustomerLinkCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CustomerLink {

		$e = new CustomerLink();

		if(empty($id)) {
			CustomerLink::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CustomerLink::getSelection();
		}

		if(CustomerLink::model()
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
			$properties = CustomerLink::getSelection();
		}

		if($sort !== NULL) {
			CustomerLink::model()->sort($sort);
		}

		return CustomerLink::model()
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

	public static function getNewElement(array $properties = []): CustomerLink {

		return new CustomerLink($properties);

	}

	public static function create(CustomerLink $e): void {

		CustomerLink::model()->insert($e);

	}

	public static function update(CustomerLink $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CustomerLink::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CustomerLink $e, array $properties): void {

		self::$affected = CustomerLink::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CustomerLink $e): void {

		$e->expects(['id']);

		self::$affected = CustomerLink::model()->delete($e);

	}

}


class CustomerLinkPage extends \ModulePage {

	protected string $module = 'amap\CustomerLink';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CustomerLinkLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CustomerLinkLib::getPropertiesUpdate()
		);
	}

}
?>