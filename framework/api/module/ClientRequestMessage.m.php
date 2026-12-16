<?php
namespace api;

abstract class ClientRequestMessageElement extends \Element {

	use \FilterElement;

	private static ?ClientRequestMessageModel $model = NULL;

	const REQUESTER = 'requester';
	const TEAM = 'team';

	public static function getSelection(): array {
		return ClientRequestMessage::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ClientRequestMessageModel {
		if(self::$model === NULL) {
			self::$model = new ClientRequestMessageModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ClientRequestMessage::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ClientRequestMessageModel extends \ModuleModel {

	protected string $module = 'api\ClientRequestMessage';
	protected string $package = 'api';
	protected string $table = 'apiClientRequestMessage';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'request' => ['element32', 'api\ClientRequest', 'cast' => 'element'],
			'side' => ['enum', [\api\ClientRequestMessage::REQUESTER, \api\ClientRequestMessage::TEAM], 'cast' => 'enum'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'content' => ['text16', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'request', 'side', 'user', 'content', 'createdAt'
		]);

		$this->propertiesToModule += [
			'request' => 'api\ClientRequest',
			'user' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['request', 'createdAt']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'user' :
				return \user\ConnectionLib::getOnline();

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'side' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ClientRequestMessageModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ClientRequestMessageModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ClientRequestMessageModel {
		return $this->where('id', ...$data);
	}

	public function whereRequest(...$data): ClientRequestMessageModel {
		return $this->where('request', ...$data);
	}

	public function whereSide(...$data): ClientRequestMessageModel {
		return $this->where('side', ...$data);
	}

	public function whereUser(...$data): ClientRequestMessageModel {
		return $this->where('user', ...$data);
	}

	public function whereContent(...$data): ClientRequestMessageModel {
		return $this->where('content', ...$data);
	}

	public function whereCreatedAt(...$data): ClientRequestMessageModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ClientRequestMessageCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ClientRequestMessage {

		$e = new ClientRequestMessage();

		if(empty($id)) {
			ClientRequestMessage::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ClientRequestMessage::getSelection();
		}

		if(ClientRequestMessage::model()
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
			$properties = ClientRequestMessage::getSelection();
		}

		if($sort !== NULL) {
			ClientRequestMessage::model()->sort($sort);
		}

		return ClientRequestMessage::model()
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

	public static function getNewElement(array $properties = []): ClientRequestMessage {

		return new ClientRequestMessage($properties);

	}

	public static function create(ClientRequestMessage $e): void {

		ClientRequestMessage::model()->insert($e);

	}

	public static function update(ClientRequestMessage $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ClientRequestMessage::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ClientRequestMessage $e, array $properties): void {

		self::$affected = ClientRequestMessage::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ClientRequestMessage $e): void {

		$e->expects(['id']);

		self::$affected = ClientRequestMessage::model()->delete($e);

	}

}


class ClientRequestMessagePage extends \ModulePage {

	protected string $module = 'api\ClientRequestMessage';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ClientRequestMessageLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ClientRequestMessageLib::getPropertiesUpdate()
		);
	}

}
?>