<?php
namespace invoicing;

abstract class EventElement extends \Element {

	use \FilterElement;

	private static ?EventModel $model = NULL;

	public static function getSelection(): array {
		return Event::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): EventModel {
		if(self::$model === NULL) {
			self::$model = new EventModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Event::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class EventModel extends \ModuleModel {

	protected string $module = 'invoicing\Event';
	protected string $package = 'invoicing';
	protected string $table = 'invoicingEvent';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'partnerId' => ['int64', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'partner' => ['int32', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'cast' => 'element'],
			'statusCode' => ['text8', 'charset' => 'ascii', 'cast' => 'string'],
			'statusText' => ['text8', 'cast' => 'string'],
			'reason' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'details' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'attachmentHash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'attachmentFilename' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'user' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'partnerId', 'partner', 'invoicing', 'statusCode', 'statusText', 'reason', 'details', 'attachmentHash', 'attachmentFilename', 'createdAt', 'user'
		]);

		$this->propertiesToModule += [
			'invoicing' => 'invoicing\Invoicing',
			'user' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['invoicing']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['partner', 'partnerId']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'user' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'details' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'details' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): EventModel {
		return parent::select(...$fields);
	}

	public function where(...$data): EventModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): EventModel {
		return $this->where('id', ...$data);
	}

	public function wherePartnerId(...$data): EventModel {
		return $this->where('partnerId', ...$data);
	}

	public function wherePartner(...$data): EventModel {
		return $this->where('partner', ...$data);
	}

	public function whereInvoicing(...$data): EventModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereStatusCode(...$data): EventModel {
		return $this->where('statusCode', ...$data);
	}

	public function whereStatusText(...$data): EventModel {
		return $this->where('statusText', ...$data);
	}

	public function whereReason(...$data): EventModel {
		return $this->where('reason', ...$data);
	}

	public function whereDetails(...$data): EventModel {
		return $this->where('details', ...$data);
	}

	public function whereAttachmentHash(...$data): EventModel {
		return $this->where('attachmentHash', ...$data);
	}

	public function whereAttachmentFilename(...$data): EventModel {
		return $this->where('attachmentFilename', ...$data);
	}

	public function whereCreatedAt(...$data): EventModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUser(...$data): EventModel {
		return $this->where('user', ...$data);
	}


}


abstract class EventCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Event {

		$e = new Event();

		if(empty($id)) {
			Event::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Event::getSelection();
		}

		if(Event::model()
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
			$properties = Event::getSelection();
		}

		if($sort !== NULL) {
			Event::model()->sort($sort);
		}

		return Event::model()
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

	public static function getNewElement(array $properties = []): Event {

		return new Event($properties);

	}

	public static function create(Event $e): void {

		Event::model()->insert($e);

	}

	public static function update(Event $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Event::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Event $e, array $properties): void {

		self::$affected = Event::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Event $e): void {

		$e->expects(['id']);

		self::$affected = Event::model()->delete($e);

	}

}


class EventPage extends \ModulePage {

	protected string $module = 'invoicing\Event';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? EventLib::getPropertiesCreate(),
		   $propertiesUpdate ?? EventLib::getPropertiesUpdate()
		);
	}

}
?>