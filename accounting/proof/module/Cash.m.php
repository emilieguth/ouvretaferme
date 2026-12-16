<?php
namespace proof;

abstract class CashElement extends \Element {

	use \FilterElement;

	private static ?CashModel $model = NULL;

	public static function getSelection(): array {
		return Cash::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CashModel {
		if(self::$model === NULL) {
			self::$model = new CashModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Cash::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CashModel extends \ModuleModel {

	protected string $module = 'proof\Cash';
	protected string $package = 'proof';
	protected string $table = 'proofCash';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'proof' => ['element32', 'proof\Proof', 'cast' => 'element'],
			'cash' => ['element32', 'cash\Cash', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'proof', 'cash', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'proof' => 'proof\Proof',
			'cash' => 'cash\Cash',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['cash']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['proof', 'cash']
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

	public function select(...$fields): CashModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CashModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CashModel {
		return $this->where('id', ...$data);
	}

	public function whereProof(...$data): CashModel {
		return $this->where('proof', ...$data);
	}

	public function whereCash(...$data): CashModel {
		return $this->where('cash', ...$data);
	}

	public function whereCreatedAt(...$data): CashModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): CashModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class CashCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Cash {

		$e = new Cash();

		if(empty($id)) {
			Cash::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Cash::getSelection();
		}

		if(Cash::model()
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
			$properties = Cash::getSelection();
		}

		if($sort !== NULL) {
			Cash::model()->sort($sort);
		}

		return Cash::model()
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

	public static function getNewElement(array $properties = []): Cash {

		return new Cash($properties);

	}

	public static function create(Cash $e): void {

		Cash::model()->insert($e);

	}

	public static function update(Cash $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Cash::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Cash $e, array $properties): void {

		self::$affected = Cash::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Cash $e): void {

		$e->expects(['id']);

		self::$affected = Cash::model()->delete($e);

	}

}


class CashPage extends \ModulePage {

	protected string $module = 'proof\Cash';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CashLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CashLib::getPropertiesUpdate()
		);
	}

}
?>