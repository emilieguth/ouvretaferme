<?php
namespace company;

abstract class DictionaryItemHistoryElement extends \Element {

	use \FilterElement;

	private static ?DictionaryItemHistoryModel $model = NULL;

	const AGRICULTURAL = 'agricultural';
	const GENERAL = 'general';
	const ASSOCIATION = 'association';

	const ACCEPT = 'accept';
	const NATURE = 'nature';
	const ACCOUNT = 'account';
	const DECIDE = 'decide';

	const MODELS = 'models';
	const SHARED = 'shared';
	const DECIDED = 'decided';
	const LOCAL = 'local';
	const USER = 'user';

	public static function getSelection(): array {
		return DictionaryItemHistory::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DictionaryItemHistoryModel {
		if(self::$model === NULL) {
			self::$model = new DictionaryItemHistoryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DictionaryItemHistory::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DictionaryItemHistoryModel extends \ModuleModel {

	protected string $module = 'company\DictionaryItemHistory';
	protected string $package = 'company';
	protected string $table = 'companyDictionaryItemHistory';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'item' => ['element32', 'company\DictionaryItem', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'plan' => ['enum', [\company\DictionaryItemHistory::AGRICULTURAL, \company\DictionaryItemHistory::GENERAL, \company\DictionaryItemHistory::ASSOCIATION], 'null' => TRUE, 'cast' => 'enum'],
			'action' => ['enum', [\company\DictionaryItemHistory::ACCEPT, \company\DictionaryItemHistory::NATURE, \company\DictionaryItemHistory::ACCOUNT, \company\DictionaryItemHistory::DECIDE], 'cast' => 'enum'],
			'natureOrigin' => ['enum', [\company\DictionaryItemHistory::MODELS, \company\DictionaryItemHistory::SHARED, \company\DictionaryItemHistory::DECIDED, \company\DictionaryItemHistory::LOCAL, \company\DictionaryItemHistory::USER], 'cast' => 'enum'],
			'natureBefore' => ['text8', 'min' => 1, 'max' => 40, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'natureAfter' => ['text8', 'min' => 1, 'max' => 40, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'accountNumberProposed' => ['text8', 'min' => 1, 'max' => 8, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'accountNumber' => ['text8', 'min' => 1, 'max' => 8, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'item', 'structure', 'plan', 'action', 'natureOrigin', 'natureBefore', 'natureAfter', 'accountNumberProposed', 'accountNumber', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'item' => 'company\DictionaryItem',
			'structure' => 'structure\Structure',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['item'],
			['structure']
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

	public function encode(string $property, $value) {

		switch($property) {

			case 'plan' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'action' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'natureOrigin' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): DictionaryItemHistoryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DictionaryItemHistoryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DictionaryItemHistoryModel {
		return $this->where('id', ...$data);
	}

	public function whereItem(...$data): DictionaryItemHistoryModel {
		return $this->where('item', ...$data);
	}

	public function whereStructure(...$data): DictionaryItemHistoryModel {
		return $this->where('structure', ...$data);
	}

	public function wherePlan(...$data): DictionaryItemHistoryModel {
		return $this->where('plan', ...$data);
	}

	public function whereAction(...$data): DictionaryItemHistoryModel {
		return $this->where('action', ...$data);
	}

	public function whereNatureOrigin(...$data): DictionaryItemHistoryModel {
		return $this->where('natureOrigin', ...$data);
	}

	public function whereNatureBefore(...$data): DictionaryItemHistoryModel {
		return $this->where('natureBefore', ...$data);
	}

	public function whereNatureAfter(...$data): DictionaryItemHistoryModel {
		return $this->where('natureAfter', ...$data);
	}

	public function whereAccountNumberProposed(...$data): DictionaryItemHistoryModel {
		return $this->where('accountNumberProposed', ...$data);
	}

	public function whereAccountNumber(...$data): DictionaryItemHistoryModel {
		return $this->where('accountNumber', ...$data);
	}

	public function whereCreatedAt(...$data): DictionaryItemHistoryModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): DictionaryItemHistoryModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class DictionaryItemHistoryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DictionaryItemHistory {

		$e = new DictionaryItemHistory();

		if(empty($id)) {
			DictionaryItemHistory::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DictionaryItemHistory::getSelection();
		}

		if(DictionaryItemHistory::model()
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
			$properties = DictionaryItemHistory::getSelection();
		}

		if($sort !== NULL) {
			DictionaryItemHistory::model()->sort($sort);
		}

		return DictionaryItemHistory::model()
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

	public static function getNewElement(array $properties = []): DictionaryItemHistory {

		return new DictionaryItemHistory($properties);

	}

	public static function create(DictionaryItemHistory $e): void {

		DictionaryItemHistory::model()->insert($e);

	}

	public static function update(DictionaryItemHistory $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DictionaryItemHistory::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DictionaryItemHistory $e, array $properties): void {

		self::$affected = DictionaryItemHistory::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DictionaryItemHistory $e): void {

		$e->expects(['id']);

		self::$affected = DictionaryItemHistory::model()->delete($e);

	}

}


class DictionaryItemHistoryPage extends \ModulePage {

	protected string $module = 'company\DictionaryItemHistory';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DictionaryItemHistoryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DictionaryItemHistoryLib::getPropertiesUpdate()
		);
	}

}
?>