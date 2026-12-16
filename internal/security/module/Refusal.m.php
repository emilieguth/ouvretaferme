<?php
namespace security;

abstract class RefusalElement extends \Element {

	use \FilterElement;

	private static ?RefusalModel $model = NULL;

	public static function getSelection(): array {
		return Refusal::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): RefusalModel {
		if(self::$model === NULL) {
			self::$model = new RefusalModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Refusal::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class RefusalModel extends \ModuleModel {

	protected string $module = 'security\Refusal';
	protected string $package = 'security';
	protected string $table = 'securityRefusal';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'module' => ['text8', 'min' => 1, 'max' => 100, 'null' => TRUE, 'cast' => 'string'],
			'hour' => ['datetime', 'cast' => 'string'],
			'count' => ['int32', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'user', 'structure', 'module', 'hour', 'count'
		]);

		$this->propertiesToModule += [
			'user' => 'user\User',
			'structure' => 'structure\Structure',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['user', 'structure', 'module', 'hour']
		]);

	}

	public function select(...$fields): RefusalModel {
		return parent::select(...$fields);
	}

	public function where(...$data): RefusalModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): RefusalModel {
		return $this->where('id', ...$data);
	}

	public function whereUser(...$data): RefusalModel {
		return $this->where('user', ...$data);
	}

	public function whereStructure(...$data): RefusalModel {
		return $this->where('structure', ...$data);
	}

	public function whereModule(...$data): RefusalModel {
		return $this->where('module', ...$data);
	}

	public function whereHour(...$data): RefusalModel {
		return $this->where('hour', ...$data);
	}

	public function whereCount(...$data): RefusalModel {
		return $this->where('count', ...$data);
	}


}


abstract class RefusalCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Refusal {

		$e = new Refusal();

		if(empty($id)) {
			Refusal::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Refusal::getSelection();
		}

		if(Refusal::model()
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
			$properties = Refusal::getSelection();
		}

		if($sort !== NULL) {
			Refusal::model()->sort($sort);
		}

		return Refusal::model()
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

	public static function getNewElement(array $properties = []): Refusal {

		return new Refusal($properties);

	}

	public static function create(Refusal $e): void {

		Refusal::model()->insert($e);

	}

	public static function update(Refusal $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Refusal::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Refusal $e, array $properties): void {

		self::$affected = Refusal::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Refusal $e): void {

		$e->expects(['id']);

		self::$affected = Refusal::model()->delete($e);

	}

}


class RefusalPage extends \ModulePage {

	protected string $module = 'security\Refusal';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? RefusalLib::getPropertiesCreate(),
		   $propertiesUpdate ?? RefusalLib::getPropertiesUpdate()
		);
	}

}
?>