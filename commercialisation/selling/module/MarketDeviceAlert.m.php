<?php
namespace selling;

abstract class MarketDeviceAlertElement extends \Element {

	use \FilterElement;

	private static ?MarketDeviceAlertModel $model = NULL;

	const SEQUENCE_GAP = 'sequence-gap';
	const CHAIN_BROKEN = 'chain-broken';
	const AFTER_CLOSE = 'after-close';
	const SEQUENCE_REUSED = 'sequence-reused';
	const TICKET_CANCELED = 'ticket-canceled';

	public static function getSelection(): array {
		return MarketDeviceAlert::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MarketDeviceAlertModel {
		if(self::$model === NULL) {
			self::$model = new MarketDeviceAlertModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('MarketDeviceAlert::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MarketDeviceAlertModel extends \ModuleModel {

	protected string $module = 'selling\MarketDeviceAlert';
	protected string $package = 'selling';
	protected string $table = 'sellingMarketDeviceAlert';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'market' => ['element32', 'selling\Sale', 'cast' => 'element'],
			'marketDevice' => ['element32', 'selling\MarketDevice', 'cast' => 'element'],
			'reason' => ['enum', [\selling\MarketDeviceAlert::SEQUENCE_GAP, \selling\MarketDeviceAlert::CHAIN_BROKEN, \selling\MarketDeviceAlert::AFTER_CLOSE, \selling\MarketDeviceAlert::SEQUENCE_REUSED, \selling\MarketDeviceAlert::TICKET_CANCELED], 'cast' => 'enum'],
			'sequenceExpected' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'sequenceReceived' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'chainHashExpected' => ['textFixed', 'min' => 64, 'max' => 64, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'detectedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'market', 'marketDevice', 'reason', 'sequenceExpected', 'sequenceReceived', 'chainHashExpected', 'detectedAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'market' => 'selling\Sale',
			'marketDevice' => 'selling\MarketDevice',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['market'],
			['marketDevice']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'detectedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'reason' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): MarketDeviceAlertModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MarketDeviceAlertModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MarketDeviceAlertModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): MarketDeviceAlertModel {
		return $this->where('structure', ...$data);
	}

	public function whereMarket(...$data): MarketDeviceAlertModel {
		return $this->where('market', ...$data);
	}

	public function whereMarketDevice(...$data): MarketDeviceAlertModel {
		return $this->where('marketDevice', ...$data);
	}

	public function whereReason(...$data): MarketDeviceAlertModel {
		return $this->where('reason', ...$data);
	}

	public function whereSequenceExpected(...$data): MarketDeviceAlertModel {
		return $this->where('sequenceExpected', ...$data);
	}

	public function whereSequenceReceived(...$data): MarketDeviceAlertModel {
		return $this->where('sequenceReceived', ...$data);
	}

	public function whereChainHashExpected(...$data): MarketDeviceAlertModel {
		return $this->where('chainHashExpected', ...$data);
	}

	public function whereDetectedAt(...$data): MarketDeviceAlertModel {
		return $this->where('detectedAt', ...$data);
	}


}


abstract class MarketDeviceAlertCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): MarketDeviceAlert {

		$e = new MarketDeviceAlert();

		if(empty($id)) {
			MarketDeviceAlert::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = MarketDeviceAlert::getSelection();
		}

		if(MarketDeviceAlert::model()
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
			$properties = MarketDeviceAlert::getSelection();
		}

		if($sort !== NULL) {
			MarketDeviceAlert::model()->sort($sort);
		}

		return MarketDeviceAlert::model()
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

	public static function getNewElement(array $properties = []): MarketDeviceAlert {

		return new MarketDeviceAlert($properties);

	}

	public static function create(MarketDeviceAlert $e): void {

		MarketDeviceAlert::model()->insert($e);

	}

	public static function update(MarketDeviceAlert $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = MarketDeviceAlert::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, MarketDeviceAlert $e, array $properties): void {

		self::$affected = MarketDeviceAlert::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(MarketDeviceAlert $e): void {

		$e->expects(['id']);

		self::$affected = MarketDeviceAlert::model()->delete($e);

	}

}


class MarketDeviceAlertPage extends \ModulePage {

	protected string $module = 'selling\MarketDeviceAlert';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MarketDeviceAlertLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MarketDeviceAlertLib::getPropertiesUpdate()
		);
	}

}
?>