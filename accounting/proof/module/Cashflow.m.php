<?php
namespace proof;

abstract class CashflowElement extends \Element {

	use \FilterElement;

	private static ?CashflowModel $model = NULL;

	public static function getSelection(): array {
		return Cashflow::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CashflowModel {
		if(self::$model === NULL) {
			self::$model = new CashflowModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Cashflow::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CashflowModel extends \ModuleModel {

	protected string $module = 'proof\Cashflow';
	protected string $package = 'proof';
	protected string $table = 'proofCashflow';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'proof' => ['element32', 'proof\Proof', 'cast' => 'element'],
			'cashflow' => ['element32', 'bank\Cashflow', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'proof', 'cashflow', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'proof' => 'proof\Proof',
			'cashflow' => 'bank\Cashflow',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['cashflow']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['proof', 'cashflow']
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

	public function select(...$fields): CashflowModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CashflowModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CashflowModel {
		return $this->where('id', ...$data);
	}

	public function whereProof(...$data): CashflowModel {
		return $this->where('proof', ...$data);
	}

	public function whereCashflow(...$data): CashflowModel {
		return $this->where('cashflow', ...$data);
	}

	public function whereCreatedAt(...$data): CashflowModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): CashflowModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class CashflowCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Cashflow {

		$e = new Cashflow();

		if(empty($id)) {
			Cashflow::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Cashflow::getSelection();
		}

		if(Cashflow::model()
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
			$properties = Cashflow::getSelection();
		}

		if($sort !== NULL) {
			Cashflow::model()->sort($sort);
		}

		return Cashflow::model()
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

	public static function getNewElement(array $properties = []): Cashflow {

		return new Cashflow($properties);

	}

	public static function create(Cashflow $e): void {

		Cashflow::model()->insert($e);

	}

	public static function update(Cashflow $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Cashflow::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Cashflow $e, array $properties): void {

		self::$affected = Cashflow::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Cashflow $e): void {

		$e->expects(['id']);

		self::$affected = Cashflow::model()->delete($e);

	}

}


class CashflowPage extends \ModulePage {

	protected string $module = 'proof\Cashflow';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CashflowLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CashflowLib::getPropertiesUpdate()
		);
	}

}
?>