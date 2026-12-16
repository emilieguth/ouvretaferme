<?php
namespace invoicing;

abstract class OutgoingEventElement extends \Element {

	use \FilterElement;

	private static ?OutgoingEventModel $model = NULL;

	const WAITING = 'waiting';
	const SENDING = 'sending';
	const SENT = 'sent';
	const FAILED = 'failed';
	const ABANDONED = 'abandoned';
	const IGNORED = 'ignored';

	public static function getSelection(): array {
		return OutgoingEvent::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): OutgoingEventModel {
		if(self::$model === NULL) {
			self::$model = new OutgoingEventModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('OutgoingEvent::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class OutgoingEventModel extends \ModuleModel {

	protected string $module = 'invoicing\OutgoingEvent';
	protected string $package = 'invoicing';
	protected string $table = 'invoicingOutgoingEvent';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'cast' => 'element'],
			'partner' => ['int32', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'invoicingPartnerId' => ['int64', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'statusCode' => ['text8', 'charset' => 'ascii', 'cast' => 'string'],
			'payment' => ['element32', 'payment\Payment', 'null' => TRUE, 'cast' => 'element'],
			'options' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'attachmentHash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'attachmentFilename' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\invoicing\OutgoingEvent::WAITING, \invoicing\OutgoingEvent::SENDING, \invoicing\OutgoingEvent::SENT, \invoicing\OutgoingEvent::FAILED, \invoicing\OutgoingEvent::ABANDONED, \invoicing\OutgoingEvent::IGNORED], 'cast' => 'enum'],
			'attempts' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'lastError' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'superpdpEventId' => ['int64', 'null' => TRUE, 'cast' => 'int'],
			'lastTriedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'nextTryAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'user' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'invoicing', 'partner', 'invoicingPartnerId', 'statusCode', 'payment', 'options', 'attachmentHash', 'attachmentFilename', 'status', 'attempts', 'lastError', 'superpdpEventId', 'lastTriedAt', 'nextTryAt', 'createdAt', 'user'
		]);

		$this->propertiesToModule += [
			'invoicing' => 'invoicing\Invoicing',
			'payment' => 'payment\Payment',
			'user' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['status', 'nextTryAt'],
			['invoicing']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return OutgoingEvent::WAITING;

			case 'attempts' :
				return 0;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'user' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'options' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'options' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): OutgoingEventModel {
		return parent::select(...$fields);
	}

	public function where(...$data): OutgoingEventModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): OutgoingEventModel {
		return $this->where('id', ...$data);
	}

	public function whereInvoicing(...$data): OutgoingEventModel {
		return $this->where('invoicing', ...$data);
	}

	public function wherePartner(...$data): OutgoingEventModel {
		return $this->where('partner', ...$data);
	}

	public function whereInvoicingPartnerId(...$data): OutgoingEventModel {
		return $this->where('invoicingPartnerId', ...$data);
	}

	public function whereStatusCode(...$data): OutgoingEventModel {
		return $this->where('statusCode', ...$data);
	}

	public function wherePayment(...$data): OutgoingEventModel {
		return $this->where('payment', ...$data);
	}

	public function whereOptions(...$data): OutgoingEventModel {
		return $this->where('options', ...$data);
	}

	public function whereAttachmentHash(...$data): OutgoingEventModel {
		return $this->where('attachmentHash', ...$data);
	}

	public function whereAttachmentFilename(...$data): OutgoingEventModel {
		return $this->where('attachmentFilename', ...$data);
	}

	public function whereStatus(...$data): OutgoingEventModel {
		return $this->where('status', ...$data);
	}

	public function whereAttempts(...$data): OutgoingEventModel {
		return $this->where('attempts', ...$data);
	}

	public function whereLastError(...$data): OutgoingEventModel {
		return $this->where('lastError', ...$data);
	}

	public function whereSuperpdpEventId(...$data): OutgoingEventModel {
		return $this->where('superpdpEventId', ...$data);
	}

	public function whereLastTriedAt(...$data): OutgoingEventModel {
		return $this->where('lastTriedAt', ...$data);
	}

	public function whereNextTryAt(...$data): OutgoingEventModel {
		return $this->where('nextTryAt', ...$data);
	}

	public function whereCreatedAt(...$data): OutgoingEventModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUser(...$data): OutgoingEventModel {
		return $this->where('user', ...$data);
	}


}


abstract class OutgoingEventCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): OutgoingEvent {

		$e = new OutgoingEvent();

		if(empty($id)) {
			OutgoingEvent::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = OutgoingEvent::getSelection();
		}

		if(OutgoingEvent::model()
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
			$properties = OutgoingEvent::getSelection();
		}

		if($sort !== NULL) {
			OutgoingEvent::model()->sort($sort);
		}

		return OutgoingEvent::model()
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

	public static function getNewElement(array $properties = []): OutgoingEvent {

		return new OutgoingEvent($properties);

	}

	public static function create(OutgoingEvent $e): void {

		OutgoingEvent::model()->insert($e);

	}

	public static function update(OutgoingEvent $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = OutgoingEvent::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, OutgoingEvent $e, array $properties): void {

		self::$affected = OutgoingEvent::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(OutgoingEvent $e): void {

		$e->expects(['id']);

		self::$affected = OutgoingEvent::model()->delete($e);

	}

}


class OutgoingEventPage extends \ModulePage {

	protected string $module = 'invoicing\OutgoingEvent';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? OutgoingEventLib::getPropertiesCreate(),
		   $propertiesUpdate ?? OutgoingEventLib::getPropertiesUpdate()
		);
	}

}
?>