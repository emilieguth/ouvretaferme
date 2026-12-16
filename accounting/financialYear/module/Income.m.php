<?php
namespace financialYear;

abstract class IncomeElement extends \Element {

	use \FilterElement;

	private static ?IncomeModel $model = NULL;

	const AGRICULTURAL = 'agricultural';
	const COMMERCIAL_SALES = 'commercial-sales';
	const COMMERCIAL_FURNISHED = 'commercial-furnished';
	const COMMERCIAL_FURNISHED_CLASSIFIED = 'commercial-furnished-classified';
	const COMMERCIAL_SERVICES = 'commercial-services';
	const NON_COMMERCIAL = 'non-commercial';

	public static function getSelection(): array {
		return Income::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): IncomeModel {
		if(self::$model === NULL) {
			self::$model = new IncomeModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Income::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class IncomeModel extends \ModuleModel {

	protected string $module = 'financialYear\Income';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearIncome';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'year' => ['int16', 'min' => 2000, 'max' => NULL, 'cast' => 'int'],
			'incomeCategory' => ['enum', [\financialYear\Income::AGRICULTURAL, \financialYear\Income::COMMERCIAL_SALES, \financialYear\Income::COMMERCIAL_FURNISHED, \financialYear\Income::COMMERCIAL_FURNISHED_CLASSIFIED, \financialYear\Income::COMMERCIAL_SERVICES, \financialYear\Income::NON_COMMERCIAL], 'cast' => 'enum'],
			'amountExcludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'cast' => 'float'],
			'amountIncludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'cast' => 'float'],
			'amountTaxableIncludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'amountSubsidy' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'year', 'incomeCategory', 'amountExcludingVat', 'amountIncludingVat', 'amountTaxableIncludingVat', 'amountSubsidy', 'createdAt', 'updatedAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['year', 'incomeCategory']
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

	public function encode(string $property, $value) {

		switch($property) {

			case 'incomeCategory' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): IncomeModel {
		return parent::select(...$fields);
	}

	public function where(...$data): IncomeModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): IncomeModel {
		return $this->where('id', ...$data);
	}

	public function whereYear(...$data): IncomeModel {
		return $this->where('year', ...$data);
	}

	public function whereIncomeCategory(...$data): IncomeModel {
		return $this->where('incomeCategory', ...$data);
	}

	public function whereAmountExcludingVat(...$data): IncomeModel {
		return $this->where('amountExcludingVat', ...$data);
	}

	public function whereAmountIncludingVat(...$data): IncomeModel {
		return $this->where('amountIncludingVat', ...$data);
	}

	public function whereAmountTaxableIncludingVat(...$data): IncomeModel {
		return $this->where('amountTaxableIncludingVat', ...$data);
	}

	public function whereAmountSubsidy(...$data): IncomeModel {
		return $this->where('amountSubsidy', ...$data);
	}

	public function whereCreatedAt(...$data): IncomeModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): IncomeModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereCreatedBy(...$data): IncomeModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class IncomeCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Income {

		$e = new Income();

		if(empty($id)) {
			Income::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Income::getSelection();
		}

		if(Income::model()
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
			$properties = Income::getSelection();
		}

		if($sort !== NULL) {
			Income::model()->sort($sort);
		}

		return Income::model()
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

	public static function getNewElement(array $properties = []): Income {

		return new Income($properties);

	}

	public static function create(Income $e): void {

		Income::model()->insert($e);

	}

	public static function update(Income $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Income::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Income $e, array $properties): void {

		self::$affected = Income::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Income $e): void {

		$e->expects(['id']);

		self::$affected = Income::model()->delete($e);

	}

}


class IncomePage extends \ModulePage {

	protected string $module = 'financialYear\Income';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? IncomeLib::getPropertiesCreate(),
		   $propertiesUpdate ?? IncomeLib::getPropertiesUpdate()
		);
	}

}
?>