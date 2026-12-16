<?php
namespace api;

abstract class WebhookElement extends \Element {

	use \FilterElement;

	private static ?WebhookModel $model = NULL;

	const PENDING = 'pending';
	const ACTIVE = 'active';
	const PAUSED = 'paused';
	const DISABLED = 'disabled';

	const FAILURE = 'failure';
	const GONE = 'gone';
	const TOKEN = 'token';
	const FEATURE = 'feature';

	public static function getSelection(): array {
		return Webhook::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): WebhookModel {
		if(self::$model === NULL) {
			self::$model = new WebhookModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Webhook::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class WebhookModel extends \ModuleModel {

	protected string $module = 'api\Webhook';
	protected string $package = 'api';
	protected string $table = 'apiWebhook';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'reference' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'token' => ['element32', 'api\AccessToken', 'cast' => 'element'],
			'url' => ['url', 'cast' => 'string'],
			'version' => ['text8', 'min' => 1, 'max' => 20, 'charset' => 'ascii', 'cast' => 'string'],
			'types' => ['json', 'cast' => 'array'],
			'secret' => ['text8', 'min' => 1, 'max' => NULL, 'charset' => 'ascii', 'cast' => 'string'],
			'secretPrevious' => ['text8', 'min' => 1, 'max' => NULL, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'secretPreviousUntil' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'challenge' => ['textFixed', 'min' => 64, 'max' => 64, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\api\Webhook::PENDING, \api\Webhook::ACTIVE, \api\Webhook::PAUSED, \api\Webhook::DISABLED], 'cast' => 'enum'],
			'statusAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'disabledReason' => ['enum', [\api\Webhook::FAILURE, \api\Webhook::GONE, \api\Webhook::TOKEN, \api\Webhook::FEATURE], 'null' => TRUE, 'cast' => 'enum'],
			'failingSince' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'lastSuccessAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'timeouts' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'postponedUntil' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'reference', 'token', 'url', 'version', 'types', 'secret', 'secretPrevious', 'secretPreviousUntil', 'challenge', 'status', 'statusAt', 'disabledReason', 'failingSince', 'lastSuccessAt', 'timeouts', 'postponedUntil', 'createdBy', 'createdAt', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'token' => 'api\AccessToken',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['reference'],
			['token']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Webhook::PENDING;

			case 'timeouts' :
				return 0;

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'types' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'disabledReason' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'types' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): WebhookModel {
		return parent::select(...$fields);
	}

	public function where(...$data): WebhookModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): WebhookModel {
		return $this->where('id', ...$data);
	}

	public function whereReference(...$data): WebhookModel {
		return $this->where('reference', ...$data);
	}

	public function whereToken(...$data): WebhookModel {
		return $this->where('token', ...$data);
	}

	public function whereUrl(...$data): WebhookModel {
		return $this->where('url', ...$data);
	}

	public function whereVersion(...$data): WebhookModel {
		return $this->where('version', ...$data);
	}

	public function whereTypes(...$data): WebhookModel {
		return $this->where('types', ...$data);
	}

	public function whereSecret(...$data): WebhookModel {
		return $this->where('secret', ...$data);
	}

	public function whereSecretPrevious(...$data): WebhookModel {
		return $this->where('secretPrevious', ...$data);
	}

	public function whereSecretPreviousUntil(...$data): WebhookModel {
		return $this->where('secretPreviousUntil', ...$data);
	}

	public function whereChallenge(...$data): WebhookModel {
		return $this->where('challenge', ...$data);
	}

	public function whereStatus(...$data): WebhookModel {
		return $this->where('status', ...$data);
	}

	public function whereStatusAt(...$data): WebhookModel {
		return $this->where('statusAt', ...$data);
	}

	public function whereDisabledReason(...$data): WebhookModel {
		return $this->where('disabledReason', ...$data);
	}

	public function whereFailingSince(...$data): WebhookModel {
		return $this->where('failingSince', ...$data);
	}

	public function whereLastSuccessAt(...$data): WebhookModel {
		return $this->where('lastSuccessAt', ...$data);
	}

	public function whereTimeouts(...$data): WebhookModel {
		return $this->where('timeouts', ...$data);
	}

	public function wherePostponedUntil(...$data): WebhookModel {
		return $this->where('postponedUntil', ...$data);
	}

	public function whereCreatedBy(...$data): WebhookModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereCreatedAt(...$data): WebhookModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): WebhookModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class WebhookCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Webhook {

		$e = new Webhook();

		if(empty($id)) {
			Webhook::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Webhook::getSelection();
		}

		if(Webhook::model()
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
			$properties = Webhook::getSelection();
		}

		if($sort !== NULL) {
			Webhook::model()->sort($sort);
		}

		return Webhook::model()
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

	public static function getNewElement(array $properties = []): Webhook {

		return new Webhook($properties);

	}

	public static function create(Webhook $e): void {

		Webhook::model()->insert($e);

	}

	public static function update(Webhook $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Webhook::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Webhook $e, array $properties): void {

		self::$affected = Webhook::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Webhook $e): void {

		$e->expects(['id']);

		self::$affected = Webhook::model()->delete($e);

	}

}


class WebhookPage extends \ModulePage {

	protected string $module = 'api\Webhook';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? WebhookLib::getPropertiesCreate(),
		   $propertiesUpdate ?? WebhookLib::getPropertiesUpdate()
		);
	}

}
?>