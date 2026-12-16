<?php
namespace portability;

abstract class RequestElement extends \Element {

	use \FilterElement;

	private static ?RequestModel $model = NULL;

	public static function getSelection(): array {
		return Request::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): RequestModel {
		if(self::$model === NULL) {
			self::$model = new RequestModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Request::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class RequestModel extends \ModuleModel {

	protected string $module = 'portability\Request';
	protected string $package = 'portability';
	protected string $table = 'portabilityRequest';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'unique' => TRUE, 'cast' => 'element'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'size' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'readyAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'user', 'size', 'createdAt', 'readyAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'user' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): RequestModel {
		return parent::select(...$fields);
	}

	public function where(...$data): RequestModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): RequestModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): RequestModel {
		return $this->where('structure', ...$data);
	}

	public function whereUser(...$data): RequestModel {
		return $this->where('user', ...$data);
	}

	public function whereSize(...$data): RequestModel {
		return $this->where('size', ...$data);
	}

	public function whereCreatedAt(...$data): RequestModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereReadyAt(...$data): RequestModel {
		return $this->where('readyAt', ...$data);
	}


}


abstract class RequestCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Request {

		$e = new Request();

		if(empty($id)) {
			Request::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Request::getSelection();
		}

		if(Request::model()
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
			$properties = Request::getSelection();
		}

		if($sort !== NULL) {
			Request::model()->sort($sort);
		}

		return Request::model()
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

	public static function getNewElement(array $properties = []): Request {

		return new Request($properties);

	}

	public static function create(Request $e): void {

		Request::model()->insert($e);

	}

	public static function update(Request $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Request::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Request $e, array $properties): void {

		self::$affected = Request::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Request $e): void {

		$e->expects(['id']);

		self::$affected = Request::model()->delete($e);

	}

}


class RequestPage extends \ModulePage {

	protected string $module = 'portability\Request';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? RequestLib::getPropertiesCreate(),
		   $propertiesUpdate ?? RequestLib::getPropertiesUpdate()
		);
	}

}
?>