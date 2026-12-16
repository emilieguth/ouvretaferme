<?php
namespace company;

abstract class NatureAccountElement extends \Element {

	use \FilterElement;

	private static ?NatureAccountModel $model = NULL;

	public static function getSelection(): array {
		return NatureAccount::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): NatureAccountModel {
		if(self::$model === NULL) {
			self::$model = new NatureAccountModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('NatureAccount::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class NatureAccountModel extends \ModuleModel {

	protected string $module = 'company\NatureAccount';
	protected string $package = 'company';
	protected string $table = 'companyNatureAccount';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'nature' => ['text8', 'min' => 1, 'max' => 40, 'charset' => 'ascii', 'cast' => 'string'],
			'accountNumber' => ['text8', 'min' => 1, 'max' => 8, 'charset' => 'ascii', 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'nature', 'accountNumber', 'createdAt', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure', 'nature']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): NatureAccountModel {
		return parent::select(...$fields);
	}

	public function where(...$data): NatureAccountModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): NatureAccountModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): NatureAccountModel {
		return $this->where('structure', ...$data);
	}

	public function whereNature(...$data): NatureAccountModel {
		return $this->where('nature', ...$data);
	}

	public function whereAccountNumber(...$data): NatureAccountModel {
		return $this->where('accountNumber', ...$data);
	}

	public function whereCreatedAt(...$data): NatureAccountModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): NatureAccountModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class NatureAccountCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): NatureAccount {

		$e = new NatureAccount();

		if(empty($id)) {
			NatureAccount::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = NatureAccount::getSelection();
		}

		if(NatureAccount::model()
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
			$properties = NatureAccount::getSelection();
		}

		if($sort !== NULL) {
			NatureAccount::model()->sort($sort);
		}

		return NatureAccount::model()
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

	public static function getNewElement(array $properties = []): NatureAccount {

		return new NatureAccount($properties);

	}

	public static function create(NatureAccount $e): void {

		NatureAccount::model()->insert($e);

	}

	public static function update(NatureAccount $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = NatureAccount::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, NatureAccount $e, array $properties): void {

		self::$affected = NatureAccount::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(NatureAccount $e): void {

		$e->expects(['id']);

		self::$affected = NatureAccount::model()->delete($e);

	}

}


class NatureAccountPage extends \ModulePage {

	protected string $module = 'company\NatureAccount';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? NatureAccountLib::getPropertiesCreate(),
		   $propertiesUpdate ?? NatureAccountLib::getPropertiesUpdate()
		);
	}

}
?>