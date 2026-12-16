<?php
namespace migration;

abstract class HistoryElement extends \Element {

	use \FilterElement;

	private static ?HistoryModel $model = NULL;

	const PROD = 'prod';
	const SANDBOX = 'sandbox';
	const DEV = 'dev';

	const PLAYED = 'played';
	const ALREADY_PLAYED = 'already-played';
	const SKIPPED = 'skipped';
	const DECLARED = 'declared';
	const DENIED = 'denied';

	const TERMINAL = 'terminal';
	const ORDER = 'order';

	public static function getSelection(): array {
		return History::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): HistoryModel {
		if(self::$model === NULL) {
			self::$model = new HistoryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('History::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class HistoryModel extends \ModuleModel {

	protected string $module = 'migration\History';
	protected string $package = 'migration';
	protected string $table = 'migrationHistory';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'server' => ['enum', [\migration\History::PROD, \migration\History::SANDBOX, \migration\History::DEV], 'cast' => 'enum'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'step' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'state' => ['enum', [\migration\History::PLAYED, \migration\History::ALREADY_PLAYED, \migration\History::SKIPPED, \migration\History::DECLARED, \migration\History::DENIED], 'cast' => 'enum'],
			'blob' => ['text8', 'min' => 40, 'max' => 40, 'null' => TRUE, 'cast' => 'string'],
			'way' => ['enum', [\migration\History::TERMINAL, \migration\History::ORDER], 'null' => TRUE, 'cast' => 'enum'],
			'account' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'server', 'name', 'step', 'state', 'blob', 'way', 'account', 'createdAt'
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['server', 'name', 'step']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'step' :
				return 0;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'server' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'state' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'way' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): HistoryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): HistoryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): HistoryModel {
		return $this->where('id', ...$data);
	}

	public function whereServer(...$data): HistoryModel {
		return $this->where('server', ...$data);
	}

	public function whereName(...$data): HistoryModel {
		return $this->where('name', ...$data);
	}

	public function whereStep(...$data): HistoryModel {
		return $this->where('step', ...$data);
	}

	public function whereState(...$data): HistoryModel {
		return $this->where('state', ...$data);
	}

	public function whereBlob(...$data): HistoryModel {
		return $this->where('blob', ...$data);
	}

	public function whereWay(...$data): HistoryModel {
		return $this->where('way', ...$data);
	}

	public function whereAccount(...$data): HistoryModel {
		return $this->where('account', ...$data);
	}

	public function whereCreatedAt(...$data): HistoryModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class HistoryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): History {

		$e = new History();

		if(empty($id)) {
			History::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = History::getSelection();
		}

		if(History::model()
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
			$properties = History::getSelection();
		}

		if($sort !== NULL) {
			History::model()->sort($sort);
		}

		return History::model()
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

	public static function getNewElement(array $properties = []): History {

		return new History($properties);

	}

	public static function create(History $e): void {

		History::model()->insert($e);

	}

	public static function update(History $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = History::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, History $e, array $properties): void {

		self::$affected = History::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(History $e): void {

		$e->expects(['id']);

		self::$affected = History::model()->delete($e);

	}

}


class HistoryPage extends \ModulePage {

	protected string $module = 'migration\History';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? HistoryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? HistoryLib::getPropertiesUpdate()
		);
	}

}
?>