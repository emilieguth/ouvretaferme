<?php
namespace financialYear;

abstract class ReconciliationElement extends \Element {

	use \FilterElement;

	private static ?ReconciliationModel $model = NULL;

	const MANUAL = 'manual';
	const EXTRACTED = 'extracted';

	public static function getSelection(): array {
		return Reconciliation::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ReconciliationModel {
		if(self::$model === NULL) {
			self::$model = new ReconciliationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Reconciliation::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ReconciliationModel extends \ModuleModel {

	protected string $module = 'financialYear\Reconciliation';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearReconciliation';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'checkKey' => ['text8', 'cast' => 'string'],
			'accountLabel' => ['text8', 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'source' => ['enum', [\financialYear\Reconciliation::MANUAL, \financialYear\Reconciliation::EXTRACTED], 'cast' => 'enum'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'checkKey', 'accountLabel', 'amount', 'source', 'hash', 'createdAt', 'updatedAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['financialYear', 'checkKey', 'accountLabel']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'source' :
				return Reconciliation::MANUAL;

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

			case 'source' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ReconciliationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ReconciliationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ReconciliationModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): ReconciliationModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereCheckKey(...$data): ReconciliationModel {
		return $this->where('checkKey', ...$data);
	}

	public function whereAccountLabel(...$data): ReconciliationModel {
		return $this->where('accountLabel', ...$data);
	}

	public function whereAmount(...$data): ReconciliationModel {
		return $this->where('amount', ...$data);
	}

	public function whereSource(...$data): ReconciliationModel {
		return $this->where('source', ...$data);
	}

	public function whereHash(...$data): ReconciliationModel {
		return $this->where('hash', ...$data);
	}

	public function whereCreatedAt(...$data): ReconciliationModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): ReconciliationModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereCreatedBy(...$data): ReconciliationModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ReconciliationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Reconciliation {

		$e = new Reconciliation();

		if(empty($id)) {
			Reconciliation::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Reconciliation::getSelection();
		}

		if(Reconciliation::model()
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
			$properties = Reconciliation::getSelection();
		}

		if($sort !== NULL) {
			Reconciliation::model()->sort($sort);
		}

		return Reconciliation::model()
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

	public static function getNewElement(array $properties = []): Reconciliation {

		return new Reconciliation($properties);

	}

	public static function create(Reconciliation $e): void {

		Reconciliation::model()->insert($e);

	}

	public static function update(Reconciliation $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Reconciliation::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Reconciliation $e, array $properties): void {

		self::$affected = Reconciliation::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Reconciliation $e): void {

		$e->expects(['id']);

		self::$affected = Reconciliation::model()->delete($e);

	}

}


class ReconciliationPage extends \ModulePage {

	protected string $module = 'financialYear\Reconciliation';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ReconciliationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ReconciliationLib::getPropertiesUpdate()
		);
	}

}
?>