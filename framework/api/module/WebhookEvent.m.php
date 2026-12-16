<?php
namespace api;

abstract class WebhookEventElement extends \Element {

	use \FilterElement;

	private static ?WebhookEventModel $model = NULL;

	public static function getSelection(): array {
		return WebhookEvent::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): WebhookEventModel {
		if(self::$model === NULL) {
			self::$model = new WebhookEventModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('WebhookEvent::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class WebhookEventModel extends \ModuleModel {

	protected string $module = 'api\WebhookEvent';
	protected string $package = 'api';
	protected string $table = 'apiWebhookEvent';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'reference' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'type' => ['text8', 'min' => 1, 'max' => 50, 'charset' => 'ascii', 'cast' => 'string'],
			'resource' => ['text8', 'min' => 1, 'max' => 50, 'charset' => 'ascii', 'cast' => 'string'],
			'element' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'reference', 'type', 'resource', 'element', 'createdAt'
		]);

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['reference'],
			['reference', 'resource', 'element']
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

	public function select(...$fields): WebhookEventModel {
		return parent::select(...$fields);
	}

	public function where(...$data): WebhookEventModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): WebhookEventModel {
		return $this->where('id', ...$data);
	}

	public function whereReference(...$data): WebhookEventModel {
		return $this->where('reference', ...$data);
	}

	public function whereType(...$data): WebhookEventModel {
		return $this->where('type', ...$data);
	}

	public function whereResource(...$data): WebhookEventModel {
		return $this->where('resource', ...$data);
	}

	public function whereElement(...$data): WebhookEventModel {
		return $this->where('element', ...$data);
	}

	public function whereCreatedAt(...$data): WebhookEventModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class WebhookEventCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): WebhookEvent {

		$e = new WebhookEvent();

		if(empty($id)) {
			WebhookEvent::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = WebhookEvent::getSelection();
		}

		if(WebhookEvent::model()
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
			$properties = WebhookEvent::getSelection();
		}

		if($sort !== NULL) {
			WebhookEvent::model()->sort($sort);
		}

		return WebhookEvent::model()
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

	public static function getNewElement(array $properties = []): WebhookEvent {

		return new WebhookEvent($properties);

	}

	public static function create(WebhookEvent $e): void {

		WebhookEvent::model()->insert($e);

	}

	public static function update(WebhookEvent $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = WebhookEvent::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, WebhookEvent $e, array $properties): void {

		self::$affected = WebhookEvent::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(WebhookEvent $e): void {

		$e->expects(['id']);

		self::$affected = WebhookEvent::model()->delete($e);

	}

}


class WebhookEventPage extends \ModulePage {

	protected string $module = 'api\WebhookEvent';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? WebhookEventLib::getPropertiesCreate(),
		   $propertiesUpdate ?? WebhookEventLib::getPropertiesUpdate()
		);
	}

}
?>