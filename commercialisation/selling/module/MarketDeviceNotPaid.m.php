<?php
namespace selling;

abstract class MarketDeviceNotPaidElement extends \Element {

	use \FilterElement;

	private static ?MarketDeviceNotPaidModel $model = NULL;

	public static function getSelection(): array {
		return MarketDeviceNotPaid::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MarketDeviceNotPaidModel {
		if(self::$model === NULL) {
			self::$model = new MarketDeviceNotPaidModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('MarketDeviceNotPaid::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MarketDeviceNotPaidModel extends \ModuleModel {

	protected string $module = 'selling\MarketDeviceNotPaid';
	protected string $package = 'selling';
	protected string $table = 'sellingMarketDeviceNotPaid';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'key' => ['textFixed', 'min' => 32, 'max' => 32, 'charset' => 'ascii', 'unique' => TRUE, 'cast' => 'string'],
			'sha256' => ['textFixed', 'min' => 64, 'max' => 64, 'charset' => 'ascii', 'cast' => 'string'],
			'sale' => ['element32', 'selling\Sale', 'cast' => 'element'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'key', 'sha256', 'sale', 'user', 'createdAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'sale' => 'selling\Sale',
			'user' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['key']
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

	public function select(...$fields): MarketDeviceNotPaidModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MarketDeviceNotPaidModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MarketDeviceNotPaidModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): MarketDeviceNotPaidModel {
		return $this->where('structure', ...$data);
	}

	public function whereKey(...$data): MarketDeviceNotPaidModel {
		return $this->where('key', ...$data);
	}

	public function whereSha256(...$data): MarketDeviceNotPaidModel {
		return $this->where('sha256', ...$data);
	}

	public function whereSale(...$data): MarketDeviceNotPaidModel {
		return $this->where('sale', ...$data);
	}

	public function whereUser(...$data): MarketDeviceNotPaidModel {
		return $this->where('user', ...$data);
	}

	public function whereCreatedAt(...$data): MarketDeviceNotPaidModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class MarketDeviceNotPaidCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): MarketDeviceNotPaid {

		$e = new MarketDeviceNotPaid();

		if(empty($id)) {
			MarketDeviceNotPaid::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = MarketDeviceNotPaid::getSelection();
		}

		if(MarketDeviceNotPaid::model()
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
			$properties = MarketDeviceNotPaid::getSelection();
		}

		if($sort !== NULL) {
			MarketDeviceNotPaid::model()->sort($sort);
		}

		return MarketDeviceNotPaid::model()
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

	public static function getNewElement(array $properties = []): MarketDeviceNotPaid {

		return new MarketDeviceNotPaid($properties);

	}

	public static function create(MarketDeviceNotPaid $e): void {

		MarketDeviceNotPaid::model()->insert($e);

	}

	public static function update(MarketDeviceNotPaid $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = MarketDeviceNotPaid::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, MarketDeviceNotPaid $e, array $properties): void {

		self::$affected = MarketDeviceNotPaid::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(MarketDeviceNotPaid $e): void {

		$e->expects(['id']);

		self::$affected = MarketDeviceNotPaid::model()->delete($e);

	}

}


class MarketDeviceNotPaidPage extends \ModulePage {

	protected string $module = 'selling\MarketDeviceNotPaid';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MarketDeviceNotPaidLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MarketDeviceNotPaidLib::getPropertiesUpdate()
		);
	}

}
?>