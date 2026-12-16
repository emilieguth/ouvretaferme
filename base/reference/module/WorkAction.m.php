<?php
namespace reference;

abstract class WorkActionElement extends \Element {

	use \FilterElement;

	private static ?WorkActionModel $model = NULL;

	const BY_HARVEST = 'by-harvest';
	const BY_AREA = 'by-area';
	const BY_PLANT = 'by-plant';

	const ACTIVE = 'active';
	const INACTIVE = 'inactive';

	public static function getSelection(): array {
		return WorkAction::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): WorkActionModel {
		if(self::$model === NULL) {
			self::$model = new WorkActionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('WorkAction::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class WorkActionModel extends \ModuleModel {

	protected string $module = 'reference\WorkAction';
	protected string $package = 'reference';
	protected string $table = 'referenceWorkAction';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'favorite' => ['bool', 'cast' => 'bool'],
			'fqn' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'short' => ['text8', 'min' => 1, 'max' => 1, 'null' => TRUE, 'cast' => 'string'],
			'color' => ['color', 'cast' => 'string'],
			'pace' => ['enum', [\reference\WorkAction::BY_HARVEST, \reference\WorkAction::BY_AREA, \reference\WorkAction::BY_PLANT], 'null' => TRUE, 'cast' => 'enum'],
			'soil' => ['bool', 'cast' => 'bool'],
			'categories' => ['json', 'cast' => 'array'],
			'series' => ['bool', 'cast' => 'bool'],
			'status' => ['enum', [\reference\WorkAction::ACTIVE, \reference\WorkAction::INACTIVE], 'cast' => 'enum'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'favorite', 'fqn', 'short', 'color', 'pace', 'soil', 'categories', 'series', 'status'
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'favorite' :
				return FALSE;

			case 'color' :
				return '#AAAAAA';

			case 'soil' :
				return FALSE;

			case 'categories' :
				return [];

			case 'series' :
				return TRUE;

			case 'status' :
				return WorkAction::ACTIVE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'pace' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'categories' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'categories' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): WorkActionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): WorkActionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): WorkActionModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): WorkActionModel {
		return $this->where('name', ...$data);
	}

	public function whereFavorite(...$data): WorkActionModel {
		return $this->where('favorite', ...$data);
	}

	public function whereFqn(...$data): WorkActionModel {
		return $this->where('fqn', ...$data);
	}

	public function whereShort(...$data): WorkActionModel {
		return $this->where('short', ...$data);
	}

	public function whereColor(...$data): WorkActionModel {
		return $this->where('color', ...$data);
	}

	public function wherePace(...$data): WorkActionModel {
		return $this->where('pace', ...$data);
	}

	public function whereSoil(...$data): WorkActionModel {
		return $this->where('soil', ...$data);
	}

	public function whereCategories(...$data): WorkActionModel {
		return $this->where('categories', ...$data);
	}

	public function whereSeries(...$data): WorkActionModel {
		return $this->where('series', ...$data);
	}

	public function whereStatus(...$data): WorkActionModel {
		return $this->where('status', ...$data);
	}


}


abstract class WorkActionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): WorkAction {

		$e = new WorkAction();

		if(empty($id)) {
			WorkAction::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = WorkAction::getSelection();
		}

		if(WorkAction::model()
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
			$properties = WorkAction::getSelection();
		}

		if($sort !== NULL) {
			WorkAction::model()->sort($sort);
		}

		return WorkAction::model()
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

	public static function getNewElement(array $properties = []): WorkAction {

		return new WorkAction($properties);

	}

	public static function create(WorkAction $e): void {

		WorkAction::model()->insert($e);

	}

	public static function update(WorkAction $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = WorkAction::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, WorkAction $e, array $properties): void {

		self::$affected = WorkAction::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(WorkAction $e): void {

		$e->expects(['id']);

		self::$affected = WorkAction::model()->delete($e);

	}

}


class WorkActionPage extends \ModulePage {

	protected string $module = 'reference\WorkAction';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? WorkActionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? WorkActionLib::getPropertiesUpdate()
		);
	}

}
?>