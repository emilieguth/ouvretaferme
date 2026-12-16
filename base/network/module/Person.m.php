<?php
namespace network;

abstract class PersonElement extends \Element {

	use \FilterElement;

	private static ?PersonModel $model = NULL;

	const ACTIVE = 'active';
	const INACTIVE = 'inactive';

	public static function getSelection(): array {
		return Person::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PersonModel {
		if(self::$model === NULL) {
			self::$model = new PersonModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Person::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PersonModel extends \ModuleModel {

	protected string $module = 'network\Person';
	protected string $package = 'network';
	protected string $table = 'networkPerson';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'firstName' => ['text8', 'min' => 1, 'max' => \user\UserSetting::NAME_SIZE_MAX, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'lastName' => ['text8', 'min' => 1, 'max' => \user\UserSetting::NAME_SIZE_MAX, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'email' => ['email', 'null' => TRUE, 'cast' => 'string'],
			'user' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'status' => ['enum', [\network\Person::ACTIVE, \network\Person::INACTIVE], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'firstName', 'lastName', 'email', 'user', 'status', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'user' => 'user\User',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['email'],
			['user']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['community', 'email'],
			['community', 'user']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Person::ACTIVE;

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

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): PersonModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PersonModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PersonModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): PersonModel {
		return $this->where('community', ...$data);
	}

	public function whereFirstName(...$data): PersonModel {
		return $this->where('firstName', ...$data);
	}

	public function whereLastName(...$data): PersonModel {
		return $this->where('lastName', ...$data);
	}

	public function whereEmail(...$data): PersonModel {
		return $this->where('email', ...$data);
	}

	public function whereUser(...$data): PersonModel {
		return $this->where('user', ...$data);
	}

	public function whereStatus(...$data): PersonModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): PersonModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): PersonModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class PersonCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Person {

		$e = new Person();

		if(empty($id)) {
			Person::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Person::getSelection();
		}

		if(Person::model()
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
			$properties = Person::getSelection();
		}

		if($sort !== NULL) {
			Person::model()->sort($sort);
		}

		return Person::model()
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

	public static function getNewElement(array $properties = []): Person {

		return new Person($properties);

	}

	public static function create(Person $e): void {

		Person::model()->insert($e);

	}

	public static function update(Person $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Person::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Person $e, array $properties): void {

		self::$affected = Person::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Person $e): void {

		$e->expects(['id']);

		self::$affected = Person::model()->delete($e);

	}

}


class PersonPage extends \ModulePage {

	protected string $module = 'network\Person';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PersonLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PersonLib::getPropertiesUpdate()
		);
	}

}
?>