<?php
namespace taxReturn;

abstract class DepositElement extends \Element {

	use \FilterElement;

	private static ?DepositModel $model = NULL;

	public static function getSelection(): array {
		return Deposit::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DepositModel {
		if(self::$model === NULL) {
			self::$model = new DepositModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Deposit::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DepositModel extends \ModuleModel {

	protected string $module = 'taxReturn\Deposit';
	protected string $package = 'taxReturn';
	protected string $table = 'taxReturnDeposit';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'depositedOn' => ['date', 'cast' => 'string'],
			'photo' => ['json', 'cast' => 'array'],
			'withdrawnAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'updatedBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'depositedOn', 'photo', 'withdrawnAt', 'createdAt', 'createdBy', 'updatedAt', 'updatedBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'createdBy' => 'user\User',
			'updatedBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['financialYear']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			case 'updatedAt' :
				return new \Sql('NOW()');

			case 'updatedBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'photo' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'photo' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): DepositModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DepositModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DepositModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): DepositModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereDepositedOn(...$data): DepositModel {
		return $this->where('depositedOn', ...$data);
	}

	public function wherePhoto(...$data): DepositModel {
		return $this->where('photo', ...$data);
	}

	public function whereWithdrawnAt(...$data): DepositModel {
		return $this->where('withdrawnAt', ...$data);
	}

	public function whereCreatedAt(...$data): DepositModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): DepositModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereUpdatedAt(...$data): DepositModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereUpdatedBy(...$data): DepositModel {
		return $this->where('updatedBy', ...$data);
	}


}


abstract class DepositCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Deposit {

		$e = new Deposit();

		if(empty($id)) {
			Deposit::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Deposit::getSelection();
		}

		if(Deposit::model()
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
			$properties = Deposit::getSelection();
		}

		if($sort !== NULL) {
			Deposit::model()->sort($sort);
		}

		return Deposit::model()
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

	public static function getNewElement(array $properties = []): Deposit {

		return new Deposit($properties);

	}

	public static function create(Deposit $e): void {

		Deposit::model()->insert($e);

	}

	public static function update(Deposit $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Deposit::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Deposit $e, array $properties): void {

		self::$affected = Deposit::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Deposit $e): void {

		$e->expects(['id']);

		self::$affected = Deposit::model()->delete($e);

	}

}


class DepositPage extends \ModulePage {

	protected string $module = 'taxReturn\Deposit';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DepositLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DepositLib::getPropertiesUpdate()
		);
	}

}
?>