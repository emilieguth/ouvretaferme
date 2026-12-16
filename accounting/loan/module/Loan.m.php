<?php
namespace loan;

abstract class LoanElement extends \Element {

	use \FilterElement;

	private static ?LoanModel $model = NULL;

	const PLANNED = 'planned';
	const SIGNED = 'signed';

	const MONTHLY = 'monthly';
	const QUARTERLY = 'quarterly';
	const HALF_YEARLY = 'half-yearly';
	const YEARLY = 'yearly';

	const CONSTANT_PAYMENT = 'constant-payment';
	const CONSTANT_PRINCIPAL = 'constant-principal';
	const BULLET = 'bullet';

	const PARTIAL = 'partial';
	const TOTAL = 'total';

	public static function getSelection(): array {
		return Loan::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): LoanModel {
		if(self::$model === NULL) {
			self::$model = new LoanModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Loan::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class LoanModel extends \ModuleModel {

	protected string $module = 'loan\Loan';
	protected string $package = 'loan';
	protected string $table = 'loan';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => 50, 'cast' => 'string'],
			'status' => ['enum', [\loan\Loan::PLANNED, \loan\Loan::SIGNED], 'cast' => 'enum'],
			'accountLabel' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'capital' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.01, 'max' => 99999999.99, 'cast' => 'float'],
			'releasedAt' => ['date', 'cast' => 'string'],
			'firstDueAt' => ['date', 'cast' => 'string'],
			'dues' => ['int16', 'min' => 1, 'max' => 600, 'cast' => 'int'],
			'frequency' => ['enum', [\loan\Loan::MONTHLY, \loan\Loan::QUARTERLY, \loan\Loan::HALF_YEARLY, \loan\Loan::YEARLY], 'cast' => 'enum'],
			'rate' => ['decimal', 'digits' => 6, 'decimal' => 3, 'min' => 0, 'max' => 20, 'cast' => 'float'],
			'method' => ['enum', [\loan\Loan::CONSTANT_PAYMENT, \loan\Loan::CONSTANT_PRINCIPAL, \loan\Loan::BULLET], 'cast' => 'enum'],
			'deferral' => ['int16', 'min' => 0, 'max' => 60, 'cast' => 'int'],
			'deferralType' => ['enum', [\loan\Loan::PARTIAL, \loan\Loan::TOTAL], 'null' => TRUE, 'cast' => 'enum'],
			'insurance' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'fees' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'knownAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'knownCapital' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'endedAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'bankAccount' => ['element32', 'bank\BankAccount', 'null' => TRUE, 'cast' => 'element'],
			'thirdParty' => ['element32', 'thirdParty\ThirdParty', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'status', 'accountLabel', 'capital', 'releasedAt', 'firstDueAt', 'dues', 'frequency', 'rate', 'method', 'deferral', 'deferralType', 'insurance', 'fees', 'knownAt', 'knownCapital', 'endedAt', 'bankAccount', 'thirdParty', 'createdAt', 'updatedAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'bankAccount' => 'bank\BankAccount',
			'thirdParty' => 'thirdParty\ThirdParty',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['accountLabel'],
			['bankAccount'],
			['thirdParty']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Loan::SIGNED;

			case 'frequency' :
				return Loan::MONTHLY;

			case 'method' :
				return Loan::CONSTANT_PAYMENT;

			case 'deferral' :
				return 0;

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

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'frequency' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'method' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'deferralType' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): LoanModel {
		return parent::select(...$fields);
	}

	public function where(...$data): LoanModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): LoanModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): LoanModel {
		return $this->where('name', ...$data);
	}

	public function whereStatus(...$data): LoanModel {
		return $this->where('status', ...$data);
	}

	public function whereAccountLabel(...$data): LoanModel {
		return $this->where('accountLabel', ...$data);
	}

	public function whereCapital(...$data): LoanModel {
		return $this->where('capital', ...$data);
	}

	public function whereReleasedAt(...$data): LoanModel {
		return $this->where('releasedAt', ...$data);
	}

	public function whereFirstDueAt(...$data): LoanModel {
		return $this->where('firstDueAt', ...$data);
	}

	public function whereDues(...$data): LoanModel {
		return $this->where('dues', ...$data);
	}

	public function whereFrequency(...$data): LoanModel {
		return $this->where('frequency', ...$data);
	}

	public function whereRate(...$data): LoanModel {
		return $this->where('rate', ...$data);
	}

	public function whereMethod(...$data): LoanModel {
		return $this->where('method', ...$data);
	}

	public function whereDeferral(...$data): LoanModel {
		return $this->where('deferral', ...$data);
	}

	public function whereDeferralType(...$data): LoanModel {
		return $this->where('deferralType', ...$data);
	}

	public function whereInsurance(...$data): LoanModel {
		return $this->where('insurance', ...$data);
	}

	public function whereFees(...$data): LoanModel {
		return $this->where('fees', ...$data);
	}

	public function whereKnownAt(...$data): LoanModel {
		return $this->where('knownAt', ...$data);
	}

	public function whereKnownCapital(...$data): LoanModel {
		return $this->where('knownCapital', ...$data);
	}

	public function whereEndedAt(...$data): LoanModel {
		return $this->where('endedAt', ...$data);
	}

	public function whereBankAccount(...$data): LoanModel {
		return $this->where('bankAccount', ...$data);
	}

	public function whereThirdParty(...$data): LoanModel {
		return $this->where('thirdParty', ...$data);
	}

	public function whereCreatedAt(...$data): LoanModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): LoanModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereCreatedBy(...$data): LoanModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class LoanCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Loan {

		$e = new Loan();

		if(empty($id)) {
			Loan::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Loan::getSelection();
		}

		if(Loan::model()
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
			$properties = Loan::getSelection();
		}

		if($sort !== NULL) {
			Loan::model()->sort($sort);
		}

		return Loan::model()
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

	public static function getNewElement(array $properties = []): Loan {

		return new Loan($properties);

	}

	public static function create(Loan $e): void {

		Loan::model()->insert($e);

	}

	public static function update(Loan $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Loan::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Loan $e, array $properties): void {

		self::$affected = Loan::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Loan $e): void {

		$e->expects(['id']);

		self::$affected = Loan::model()->delete($e);

	}

}


class LoanPage extends \ModulePage {

	protected string $module = 'loan\Loan';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? LoanLib::getPropertiesCreate(),
		   $propertiesUpdate ?? LoanLib::getPropertiesUpdate()
		);
	}

}
?>