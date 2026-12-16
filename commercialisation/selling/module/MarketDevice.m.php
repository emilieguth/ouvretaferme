<?php
namespace selling;

abstract class MarketDeviceElement extends \Element {

	use \FilterElement;

	private static ?MarketDeviceModel $model = NULL;

	const OPEN = 'open';
	const RETURNED = 'returned';

	public static function getSelection(): array {
		return MarketDevice::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MarketDeviceModel {
		if(self::$model === NULL) {
			self::$model = new MarketDeviceModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('MarketDevice::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MarketDeviceModel extends \ModuleModel {

	protected string $module = 'selling\MarketDevice';
	protected string $package = 'selling';
	protected string $table = 'sellingMarketDevice';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'market' => ['element32', 'selling\Sale', 'cast' => 'element'],
			'key' => ['textFixed', 'min' => 36, 'max' => 36, 'charset' => 'ascii', 'cast' => 'string'],
			'secret' => ['textFixed', 'min' => 64, 'max' => 64, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'status' => ['enum', [\selling\MarketDevice::OPEN, \selling\MarketDevice::RETURNED], 'cast' => 'enum'],
			'sequence' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'chainHash' => ['textFixed', 'min' => 64, 'max' => 64, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'pending' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'lastSeenAt' => ['datetime', 'cast' => 'string'],
			'signaledAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'returnedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'returnedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'closedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'closedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'closedSequence' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'closedPending' => ['int16', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'lostAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'lostBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'market', 'key', 'secret', 'user', 'status', 'sequence', 'chainHash', 'pending', 'createdAt', 'lastSeenAt', 'signaledAt', 'returnedAt', 'returnedBy', 'closedAt', 'closedBy', 'closedSequence', 'closedPending', 'lostAt', 'lostBy'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'market' => 'selling\Sale',
			'user' => 'user\User',
			'returnedBy' => 'user\User',
			'closedBy' => 'user\User',
			'lostBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'status']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['market', 'key']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'user' :
				return \user\ConnectionLib::getOnline();

			case 'status' :
				return MarketDevice::OPEN;

			case 'sequence' :
				return 0;

			case 'pending' :
				return 0;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'lastSeenAt' :
				return new \Sql('NOW()');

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

	public function select(...$fields): MarketDeviceModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MarketDeviceModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MarketDeviceModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): MarketDeviceModel {
		return $this->where('structure', ...$data);
	}

	public function whereMarket(...$data): MarketDeviceModel {
		return $this->where('market', ...$data);
	}

	public function whereKey(...$data): MarketDeviceModel {
		return $this->where('key', ...$data);
	}

	public function whereSecret(...$data): MarketDeviceModel {
		return $this->where('secret', ...$data);
	}

	public function whereUser(...$data): MarketDeviceModel {
		return $this->where('user', ...$data);
	}

	public function whereStatus(...$data): MarketDeviceModel {
		return $this->where('status', ...$data);
	}

	public function whereSequence(...$data): MarketDeviceModel {
		return $this->where('sequence', ...$data);
	}

	public function whereChainHash(...$data): MarketDeviceModel {
		return $this->where('chainHash', ...$data);
	}

	public function wherePending(...$data): MarketDeviceModel {
		return $this->where('pending', ...$data);
	}

	public function whereCreatedAt(...$data): MarketDeviceModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereLastSeenAt(...$data): MarketDeviceModel {
		return $this->where('lastSeenAt', ...$data);
	}

	public function whereSignaledAt(...$data): MarketDeviceModel {
		return $this->where('signaledAt', ...$data);
	}

	public function whereReturnedAt(...$data): MarketDeviceModel {
		return $this->where('returnedAt', ...$data);
	}

	public function whereReturnedBy(...$data): MarketDeviceModel {
		return $this->where('returnedBy', ...$data);
	}

	public function whereClosedAt(...$data): MarketDeviceModel {
		return $this->where('closedAt', ...$data);
	}

	public function whereClosedBy(...$data): MarketDeviceModel {
		return $this->where('closedBy', ...$data);
	}

	public function whereClosedSequence(...$data): MarketDeviceModel {
		return $this->where('closedSequence', ...$data);
	}

	public function whereClosedPending(...$data): MarketDeviceModel {
		return $this->where('closedPending', ...$data);
	}

	public function whereLostAt(...$data): MarketDeviceModel {
		return $this->where('lostAt', ...$data);
	}

	public function whereLostBy(...$data): MarketDeviceModel {
		return $this->where('lostBy', ...$data);
	}


}


abstract class MarketDeviceCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): MarketDevice {

		$e = new MarketDevice();

		if(empty($id)) {
			MarketDevice::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = MarketDevice::getSelection();
		}

		if(MarketDevice::model()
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
			$properties = MarketDevice::getSelection();
		}

		if($sort !== NULL) {
			MarketDevice::model()->sort($sort);
		}

		return MarketDevice::model()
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

	public static function getNewElement(array $properties = []): MarketDevice {

		return new MarketDevice($properties);

	}

	public static function create(MarketDevice $e): void {

		MarketDevice::model()->insert($e);

	}

	public static function update(MarketDevice $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = MarketDevice::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, MarketDevice $e, array $properties): void {

		self::$affected = MarketDevice::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(MarketDevice $e): void {

		$e->expects(['id']);

		self::$affected = MarketDevice::model()->delete($e);

	}

}


class MarketDevicePage extends \ModulePage {

	protected string $module = 'selling\MarketDevice';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MarketDeviceLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MarketDeviceLib::getPropertiesUpdate()
		);
	}

}
?>