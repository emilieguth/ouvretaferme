<?php
namespace cash;

abstract class RegisterMethodElement extends \Element {

	use \FilterElement;

	private static ?RegisterMethodModel $model = NULL;

	public static function getSelection(): array {
		return RegisterMethod::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): RegisterMethodModel {
		if(self::$model === NULL) {
			self::$model = new RegisterMethodModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('RegisterMethod::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class RegisterMethodModel extends \ModuleModel {

	protected string $module = 'cash\RegisterMethod';
	protected string $package = 'cash';
	protected string $table = 'cashRegisterMethod';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'register' => ['element32', 'cash\Register', 'cast' => 'element'],
			'paymentMethod' => ['element32', 'payment\Method', 'unique' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'register', 'paymentMethod', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'register' => 'cash\Register',
			'paymentMethod' => 'payment\Method',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['register']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['paymentMethod']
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

	public function select(...$fields): RegisterMethodModel {
		return parent::select(...$fields);
	}

	public function where(...$data): RegisterMethodModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): RegisterMethodModel {
		return $this->where('id', ...$data);
	}

	public function whereRegister(...$data): RegisterMethodModel {
		return $this->where('register', ...$data);
	}

	public function wherePaymentMethod(...$data): RegisterMethodModel {
		return $this->where('paymentMethod', ...$data);
	}

	public function whereCreatedAt(...$data): RegisterMethodModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): RegisterMethodModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class RegisterMethodCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): RegisterMethod {

		$e = new RegisterMethod();

		if(empty($id)) {
			RegisterMethod::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = RegisterMethod::getSelection();
		}

		if(RegisterMethod::model()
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
			$properties = RegisterMethod::getSelection();
		}

		if($sort !== NULL) {
			RegisterMethod::model()->sort($sort);
		}

		return RegisterMethod::model()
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

	public static function getNewElement(array $properties = []): RegisterMethod {

		return new RegisterMethod($properties);

	}

	public static function create(RegisterMethod $e): void {

		RegisterMethod::model()->insert($e);

	}

	public static function update(RegisterMethod $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = RegisterMethod::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, RegisterMethod $e, array $properties): void {

		self::$affected = RegisterMethod::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(RegisterMethod $e): void {

		$e->expects(['id']);

		self::$affected = RegisterMethod::model()->delete($e);

	}

}


class RegisterMethodPage extends \ModulePage {

	protected string $module = 'cash\RegisterMethod';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? RegisterMethodLib::getPropertiesCreate(),
		   $propertiesUpdate ?? RegisterMethodLib::getPropertiesUpdate()
		);
	}

}
?>