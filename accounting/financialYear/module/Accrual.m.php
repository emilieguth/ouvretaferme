<?php
namespace financialYear;

abstract class AccrualElement extends \Element {

	use \FilterElement;

	private static ?AccrualModel $model = NULL;

	const SUPPLIER = 'supplier';
	const CUSTOMER = 'customer';

	public static function getSelection(): array {
		return Accrual::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AccrualModel {
		if(self::$model === NULL) {
			self::$model = new AccrualModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Accrual::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AccrualModel extends \ModuleModel {

	protected string $module = 'financialYear\Accrual';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearAccrual';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'type' => ['enum', [\financialYear\Accrual::SUPPLIER, \financialYear\Accrual::CUSTOMER], 'cast' => 'enum'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'null' => TRUE, 'cast' => 'element'],
			'invoice' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'amountExcludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'vat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'type', 'invoicing', 'invoice', 'sale', 'amountExcludingVat', 'vat', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'invoicing' => 'invoicing\Invoicing',
			'invoice' => 'selling\Invoice',
			'sale' => 'selling\Sale',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['financialYear'],
			['invoicing'],
			['invoice'],
			['sale']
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

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): AccrualModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AccrualModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AccrualModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): AccrualModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereType(...$data): AccrualModel {
		return $this->where('type', ...$data);
	}

	public function whereInvoicing(...$data): AccrualModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereInvoice(...$data): AccrualModel {
		return $this->where('invoice', ...$data);
	}

	public function whereSale(...$data): AccrualModel {
		return $this->where('sale', ...$data);
	}

	public function whereAmountExcludingVat(...$data): AccrualModel {
		return $this->where('amountExcludingVat', ...$data);
	}

	public function whereVat(...$data): AccrualModel {
		return $this->where('vat', ...$data);
	}

	public function whereCreatedAt(...$data): AccrualModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): AccrualModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class AccrualCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Accrual {

		$e = new Accrual();

		if(empty($id)) {
			Accrual::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Accrual::getSelection();
		}

		if(Accrual::model()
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
			$properties = Accrual::getSelection();
		}

		if($sort !== NULL) {
			Accrual::model()->sort($sort);
		}

		return Accrual::model()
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

	public static function getNewElement(array $properties = []): Accrual {

		return new Accrual($properties);

	}

	public static function create(Accrual $e): void {

		Accrual::model()->insert($e);

	}

	public static function update(Accrual $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Accrual::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Accrual $e, array $properties): void {

		self::$affected = Accrual::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Accrual $e): void {

		$e->expects(['id']);

		self::$affected = Accrual::model()->delete($e);

	}

}


class AccrualPage extends \ModulePage {

	protected string $module = 'financialYear\Accrual';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AccrualLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AccrualLib::getPropertiesUpdate()
		);
	}

}
?>