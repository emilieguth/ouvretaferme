<?php
namespace financialYear;

abstract class SelfConsumptionElement extends \Element {

	use \FilterElement;

	private static ?SelfConsumptionModel $model = NULL;

	public static function getSelection(): array {
		return SelfConsumption::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SelfConsumptionModel {
		if(self::$model === NULL) {
			self::$model = new SelfConsumptionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('SelfConsumption::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SelfConsumptionModel extends \ModuleModel {

	protected string $module = 'financialYear\SelfConsumption';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearSelfConsumption';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'vatRate' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 100, 'cast' => 'float'],
			'periodEnd' => ['date', 'cast' => 'string'],
			'value' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0, 'max' => 99999999.99, 'cast' => 'float'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'customer', 'vatRate', 'periodEnd', 'value', 'hash', 'createdAt', 'updatedAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'customer' => 'selling\Customer',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['hash']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['financialYear', 'customer', 'vatRate', 'periodEnd']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): SelfConsumptionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SelfConsumptionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SelfConsumptionModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): SelfConsumptionModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereCustomer(...$data): SelfConsumptionModel {
		return $this->where('customer', ...$data);
	}

	public function whereVatRate(...$data): SelfConsumptionModel {
		return $this->where('vatRate', ...$data);
	}

	public function wherePeriodEnd(...$data): SelfConsumptionModel {
		return $this->where('periodEnd', ...$data);
	}

	public function whereValue(...$data): SelfConsumptionModel {
		return $this->where('value', ...$data);
	}

	public function whereHash(...$data): SelfConsumptionModel {
		return $this->where('hash', ...$data);
	}

	public function whereCreatedAt(...$data): SelfConsumptionModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): SelfConsumptionModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereCreatedBy(...$data): SelfConsumptionModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class SelfConsumptionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): SelfConsumption {

		$e = new SelfConsumption();

		if(empty($id)) {
			SelfConsumption::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = SelfConsumption::getSelection();
		}

		if(SelfConsumption::model()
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
			$properties = SelfConsumption::getSelection();
		}

		if($sort !== NULL) {
			SelfConsumption::model()->sort($sort);
		}

		return SelfConsumption::model()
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

	public static function getNewElement(array $properties = []): SelfConsumption {

		return new SelfConsumption($properties);

	}

	public static function create(SelfConsumption $e): void {

		SelfConsumption::model()->insert($e);

	}

	public static function update(SelfConsumption $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = SelfConsumption::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, SelfConsumption $e, array $properties): void {

		self::$affected = SelfConsumption::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(SelfConsumption $e): void {

		$e->expects(['id']);

		self::$affected = SelfConsumption::model()->delete($e);

	}

}


class SelfConsumptionPage extends \ModulePage {

	protected string $module = 'financialYear\SelfConsumption';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SelfConsumptionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SelfConsumptionLib::getPropertiesUpdate()
		);
	}

}
?>