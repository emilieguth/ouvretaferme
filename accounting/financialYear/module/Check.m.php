<?php
namespace financialYear;

abstract class CheckElement extends \Element {

	use \FilterElement;

	private static ?CheckModel $model = NULL;

	public static function getSelection(): array {
		return Check::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CheckModel {
		if(self::$model === NULL) {
			self::$model = new CheckModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Check::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CheckModel extends \ModuleModel {

	protected string $module = 'financialYear\Check';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearCheck';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'checkKey' => ['text8', 'cast' => 'string'],
			'signature' => ['json', 'cast' => 'array'],
			'checkedAt' => ['datetime', 'cast' => 'string'],
			'checkedBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'checkKey', 'signature', 'checkedAt', 'checkedBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'checkedBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['financialYear', 'checkKey']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'checkedAt' :
				return new \Sql('NOW()');

			case 'checkedBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'signature' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'signature' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): CheckModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CheckModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CheckModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): CheckModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereCheckKey(...$data): CheckModel {
		return $this->where('checkKey', ...$data);
	}

	public function whereSignature(...$data): CheckModel {
		return $this->where('signature', ...$data);
	}

	public function whereCheckedAt(...$data): CheckModel {
		return $this->where('checkedAt', ...$data);
	}

	public function whereCheckedBy(...$data): CheckModel {
		return $this->where('checkedBy', ...$data);
	}


}


abstract class CheckCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Check {

		$e = new Check();

		if(empty($id)) {
			Check::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Check::getSelection();
		}

		if(Check::model()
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
			$properties = Check::getSelection();
		}

		if($sort !== NULL) {
			Check::model()->sort($sort);
		}

		return Check::model()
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

	public static function getNewElement(array $properties = []): Check {

		return new Check($properties);

	}

	public static function create(Check $e): void {

		Check::model()->insert($e);

	}

	public static function update(Check $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Check::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Check $e, array $properties): void {

		self::$affected = Check::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Check $e): void {

		$e->expects(['id']);

		self::$affected = Check::model()->delete($e);

	}

}


class CheckPage extends \ModulePage {

	protected string $module = 'financialYear\Check';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CheckLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CheckLib::getPropertiesUpdate()
		);
	}

}
?>