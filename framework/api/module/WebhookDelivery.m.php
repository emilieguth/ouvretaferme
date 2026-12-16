<?php
namespace api;

abstract class WebhookDeliveryElement extends \Element {

	use \FilterElement;

	private static ?WebhookDeliveryModel $model = NULL;

	const EVENT = 'event';
	const VERIFY = 'verify';
	const TEST = 'test';

	const PENDING = 'pending';
	const SUCCESS = 'success';
	const FAILED = 'failed';
	const SKIPPED = 'skipped';

	const ADDRESS = 'address';
	const DNS = 'dns';
	const CONNECT = 'connect';
	const TLS = 'tls';
	const TIMEOUT = 'timeout';
	const ACCESS = 'access';
	const STRUCTURE = 'structure';
	const SECRET = 'secret';
	const CHALLENGE = 'challenge';
	const SUBSCRIPTION = 'subscription';

	public static function getSelection(): array {
		return WebhookDelivery::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): WebhookDeliveryModel {
		if(self::$model === NULL) {
			self::$model = new WebhookDeliveryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('WebhookDelivery::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class WebhookDeliveryModel extends \ModuleModel {

	protected string $module = 'api\WebhookDelivery';
	protected string $package = 'api';
	protected string $table = 'apiWebhookDelivery';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'webhook' => ['element32', 'api\Webhook', 'cast' => 'element'],
			'event' => ['element32', 'api\WebhookEvent', 'null' => TRUE, 'cast' => 'element'],
			'reference' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'kind' => ['enum', [\api\WebhookDelivery::EVENT, \api\WebhookDelivery::VERIFY, \api\WebhookDelivery::TEST], 'cast' => 'enum'],
			'messageId' => ['textFixed', 'min' => 32, 'max' => 32, 'charset' => 'ascii', 'unique' => TRUE, 'cast' => 'string'],
			'host' => ['text8', 'min' => 1, 'max' => 255, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\api\WebhookDelivery::PENDING, \api\WebhookDelivery::SUCCESS, \api\WebhookDelivery::FAILED, \api\WebhookDelivery::SKIPPED], 'cast' => 'enum'],
			'tries' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'nextTryAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'code' => ['int16', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'time' => ['float32', 'null' => TRUE, 'cast' => 'float'],
			'error' => ['enum', [\api\WebhookDelivery::ADDRESS, \api\WebhookDelivery::DNS, \api\WebhookDelivery::CONNECT, \api\WebhookDelivery::TLS, \api\WebhookDelivery::TIMEOUT, \api\WebhookDelivery::ACCESS, \api\WebhookDelivery::STRUCTURE, \api\WebhookDelivery::SECRET, \api\WebhookDelivery::CHALLENGE, \api\WebhookDelivery::SUBSCRIPTION], 'null' => TRUE, 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'sentAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'resentAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'webhook', 'event', 'reference', 'kind', 'messageId', 'host', 'status', 'tries', 'nextTryAt', 'code', 'time', 'error', 'createdAt', 'sentAt', 'resentAt'
		]);

		$this->propertiesToModule += [
			'webhook' => 'api\Webhook',
			'event' => 'api\WebhookEvent',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['webhook'],
			['webhook', 'sentAt'],
			['reference'],
			['status', 'nextTryAt'],
			['event']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['messageId']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'kind' :
				return WebhookDelivery::EVENT;

			case 'status' :
				return WebhookDelivery::PENDING;

			case 'tries' :
				return 0;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'kind' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'error' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): WebhookDeliveryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): WebhookDeliveryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): WebhookDeliveryModel {
		return $this->where('id', ...$data);
	}

	public function whereWebhook(...$data): WebhookDeliveryModel {
		return $this->where('webhook', ...$data);
	}

	public function whereEvent(...$data): WebhookDeliveryModel {
		return $this->where('event', ...$data);
	}

	public function whereReference(...$data): WebhookDeliveryModel {
		return $this->where('reference', ...$data);
	}

	public function whereKind(...$data): WebhookDeliveryModel {
		return $this->where('kind', ...$data);
	}

	public function whereMessageId(...$data): WebhookDeliveryModel {
		return $this->where('messageId', ...$data);
	}

	public function whereHost(...$data): WebhookDeliveryModel {
		return $this->where('host', ...$data);
	}

	public function whereStatus(...$data): WebhookDeliveryModel {
		return $this->where('status', ...$data);
	}

	public function whereTries(...$data): WebhookDeliveryModel {
		return $this->where('tries', ...$data);
	}

	public function whereNextTryAt(...$data): WebhookDeliveryModel {
		return $this->where('nextTryAt', ...$data);
	}

	public function whereCode(...$data): WebhookDeliveryModel {
		return $this->where('code', ...$data);
	}

	public function whereTime(...$data): WebhookDeliveryModel {
		return $this->where('time', ...$data);
	}

	public function whereError(...$data): WebhookDeliveryModel {
		return $this->where('error', ...$data);
	}

	public function whereCreatedAt(...$data): WebhookDeliveryModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereSentAt(...$data): WebhookDeliveryModel {
		return $this->where('sentAt', ...$data);
	}

	public function whereResentAt(...$data): WebhookDeliveryModel {
		return $this->where('resentAt', ...$data);
	}


}


abstract class WebhookDeliveryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): WebhookDelivery {

		$e = new WebhookDelivery();

		if(empty($id)) {
			WebhookDelivery::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = WebhookDelivery::getSelection();
		}

		if(WebhookDelivery::model()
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
			$properties = WebhookDelivery::getSelection();
		}

		if($sort !== NULL) {
			WebhookDelivery::model()->sort($sort);
		}

		return WebhookDelivery::model()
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

	public static function getNewElement(array $properties = []): WebhookDelivery {

		return new WebhookDelivery($properties);

	}

	public static function create(WebhookDelivery $e): void {

		WebhookDelivery::model()->insert($e);

	}

	public static function update(WebhookDelivery $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = WebhookDelivery::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, WebhookDelivery $e, array $properties): void {

		self::$affected = WebhookDelivery::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(WebhookDelivery $e): void {

		$e->expects(['id']);

		self::$affected = WebhookDelivery::model()->delete($e);

	}

}


class WebhookDeliveryPage extends \ModulePage {

	protected string $module = 'api\WebhookDelivery';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? WebhookDeliveryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? WebhookDeliveryLib::getPropertiesUpdate()
		);
	}

}
?>