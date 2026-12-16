<?php
namespace selling;

abstract class MarketDeviceSetAsideElement extends \Element {

	use \FilterElement;

	private static ?MarketDeviceSetAsideModel $model = NULL;

	const AFTER_CLOSE = 'after-close';
	const SERVICE_RETURNED = 'service-returned';
	const SEAL_INVALID = 'seal-invalid';
	const SEQUENCE_REUSED = 'sequence-reused';
	const MISMATCH = 'mismatch';
	const ITEM_UNKNOWN = 'item-unknown';
	const METHOD_DELETED = 'method-deleted';
	const REFUSED = 'refused';
	const CARD_UNPAID = 'card-unpaid';
	const CORRECTION_REFUSED = 'correction-refused';
	const CARD_UNREADABLE = 'card-unreadable';
	const WALLET_REFUSED = 'wallet-refused';
	const SECRET_MISSING = 'secret-missing';
	const SERVICE_UNANSWERED = 'service-unanswered';
	const UNSEALED_DONE = 'unsealed-done';

	const WAITING = 'waiting';
	const RESUMED = 'resumed';
	const DISMISSED = 'dismissed';

	public static function getSelection(): array {
		return MarketDeviceSetAside::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MarketDeviceSetAsideModel {
		if(self::$model === NULL) {
			self::$model = new MarketDeviceSetAsideModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('MarketDeviceSetAside::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MarketDeviceSetAsideModel extends \ModuleModel {

	protected string $module = 'selling\MarketDeviceSetAside';
	protected string $package = 'selling';
	protected string $table = 'sellingMarketDeviceSetAside';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'market' => ['element32', 'selling\Sale', 'cast' => 'element'],
			'marketDevice' => ['element32', 'selling\MarketDevice', 'null' => TRUE, 'cast' => 'element'],
			'sequence' => ['int32', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'reason' => ['enum', [\selling\MarketDeviceSetAside::AFTER_CLOSE, \selling\MarketDeviceSetAside::SERVICE_RETURNED, \selling\MarketDeviceSetAside::SEAL_INVALID, \selling\MarketDeviceSetAside::SEQUENCE_REUSED, \selling\MarketDeviceSetAside::MISMATCH, \selling\MarketDeviceSetAside::ITEM_UNKNOWN, \selling\MarketDeviceSetAside::METHOD_DELETED, \selling\MarketDeviceSetAside::REFUSED, \selling\MarketDeviceSetAside::CARD_UNPAID, \selling\MarketDeviceSetAside::CORRECTION_REFUSED, \selling\MarketDeviceSetAside::CARD_UNREADABLE, \selling\MarketDeviceSetAside::WALLET_REFUSED, \selling\MarketDeviceSetAside::SECRET_MISSING, \selling\MarketDeviceSetAside::SERVICE_UNANSWERED, \selling\MarketDeviceSetAside::UNSEALED_DONE], 'cast' => 'enum'],
			'key' => ['textFixed', 'min' => 32, 'max' => 32, 'charset' => 'ascii', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'content' => ['json', 'cast' => 'array'],
			'sha256' => ['textFixed', 'min' => 64, 'max' => 64, 'charset' => 'ascii', 'cast' => 'string'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'status' => ['enum', [\selling\MarketDeviceSetAside::WAITING, \selling\MarketDeviceSetAside::RESUMED, \selling\MarketDeviceSetAside::DISMISSED], 'cast' => 'enum'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'ticket' => ['bool', 'cast' => 'bool'],
			'handledAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'handledBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'market', 'marketDevice', 'sequence', 'reason', 'key', 'content', 'sha256', 'user', 'status', 'sale', 'ticket', 'handledAt', 'handledBy', 'createdAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'market' => 'selling\Sale',
			'marketDevice' => 'selling\MarketDevice',
			'user' => 'user\User',
			'sale' => 'selling\Sale',
			'handledBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['market'],
			['structure', 'status']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['marketDevice', 'sequence', 'sha256'],
			['key']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'user' :
				return \user\ConnectionLib::getOnline();

			case 'status' :
				return MarketDeviceSetAside::WAITING;

			case 'ticket' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'reason' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'content' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'content' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): MarketDeviceSetAsideModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MarketDeviceSetAsideModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MarketDeviceSetAsideModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): MarketDeviceSetAsideModel {
		return $this->where('structure', ...$data);
	}

	public function whereMarket(...$data): MarketDeviceSetAsideModel {
		return $this->where('market', ...$data);
	}

	public function whereMarketDevice(...$data): MarketDeviceSetAsideModel {
		return $this->where('marketDevice', ...$data);
	}

	public function whereSequence(...$data): MarketDeviceSetAsideModel {
		return $this->where('sequence', ...$data);
	}

	public function whereReason(...$data): MarketDeviceSetAsideModel {
		return $this->where('reason', ...$data);
	}

	public function whereKey(...$data): MarketDeviceSetAsideModel {
		return $this->where('key', ...$data);
	}

	public function whereContent(...$data): MarketDeviceSetAsideModel {
		return $this->where('content', ...$data);
	}

	public function whereSha256(...$data): MarketDeviceSetAsideModel {
		return $this->where('sha256', ...$data);
	}

	public function whereUser(...$data): MarketDeviceSetAsideModel {
		return $this->where('user', ...$data);
	}

	public function whereStatus(...$data): MarketDeviceSetAsideModel {
		return $this->where('status', ...$data);
	}

	public function whereSale(...$data): MarketDeviceSetAsideModel {
		return $this->where('sale', ...$data);
	}

	public function whereTicket(...$data): MarketDeviceSetAsideModel {
		return $this->where('ticket', ...$data);
	}

	public function whereHandledAt(...$data): MarketDeviceSetAsideModel {
		return $this->where('handledAt', ...$data);
	}

	public function whereHandledBy(...$data): MarketDeviceSetAsideModel {
		return $this->where('handledBy', ...$data);
	}

	public function whereCreatedAt(...$data): MarketDeviceSetAsideModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class MarketDeviceSetAsideCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): MarketDeviceSetAside {

		$e = new MarketDeviceSetAside();

		if(empty($id)) {
			MarketDeviceSetAside::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = MarketDeviceSetAside::getSelection();
		}

		if(MarketDeviceSetAside::model()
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
			$properties = MarketDeviceSetAside::getSelection();
		}

		if($sort !== NULL) {
			MarketDeviceSetAside::model()->sort($sort);
		}

		return MarketDeviceSetAside::model()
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

	public static function getNewElement(array $properties = []): MarketDeviceSetAside {

		return new MarketDeviceSetAside($properties);

	}

	public static function create(MarketDeviceSetAside $e): void {

		MarketDeviceSetAside::model()->insert($e);

	}

	public static function update(MarketDeviceSetAside $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = MarketDeviceSetAside::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, MarketDeviceSetAside $e, array $properties): void {

		self::$affected = MarketDeviceSetAside::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(MarketDeviceSetAside $e): void {

		$e->expects(['id']);

		self::$affected = MarketDeviceSetAside::model()->delete($e);

	}

}


class MarketDeviceSetAsidePage extends \ModulePage {

	protected string $module = 'selling\MarketDeviceSetAside';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MarketDeviceSetAsideLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MarketDeviceSetAsideLib::getPropertiesUpdate()
		);
	}

}
?>