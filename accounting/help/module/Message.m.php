<?php
namespace help;

abstract class MessageElement extends \Element {

	use \FilterElement;

	private static ?MessageModel $model = NULL;

	const STRUCTURE = 'structure';
	const TEAM = 'team';

	public static function getSelection(): array {
		return Message::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MessageModel {
		if(self::$model === NULL) {
			self::$model = new MessageModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Message::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MessageModel extends \ModuleModel {

	protected string $module = 'help\Message';
	protected string $package = 'help';
	protected string $table = 'helpMessage';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'accountingHelp' => ['element32', 'company\AccountingHelp', 'cast' => 'element'],
			'side' => ['enum', [\help\Message::STRUCTURE, \help\Message::TEAM], 'cast' => 'enum'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'content' => ['text16', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'sentAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'sentBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'updatedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'accountingHelp', 'side', 'user', 'content', 'sentAt', 'sentBy', 'updatedBy', 'createdAt', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'accountingHelp' => 'company\AccountingHelp',
			'user' => 'user\User',
			'sentBy' => 'user\User',
			'updatedBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['accountingHelp', 'sentAt']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'user' :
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

			case 'side' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): MessageModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MessageModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MessageModel {
		return $this->where('id', ...$data);
	}

	public function whereAccountingHelp(...$data): MessageModel {
		return $this->where('accountingHelp', ...$data);
	}

	public function whereSide(...$data): MessageModel {
		return $this->where('side', ...$data);
	}

	public function whereUser(...$data): MessageModel {
		return $this->where('user', ...$data);
	}

	public function whereContent(...$data): MessageModel {
		return $this->where('content', ...$data);
	}

	public function whereSentAt(...$data): MessageModel {
		return $this->where('sentAt', ...$data);
	}

	public function whereSentBy(...$data): MessageModel {
		return $this->where('sentBy', ...$data);
	}

	public function whereUpdatedBy(...$data): MessageModel {
		return $this->where('updatedBy', ...$data);
	}

	public function whereCreatedAt(...$data): MessageModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): MessageModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class MessageCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Message {

		$e = new Message();

		if(empty($id)) {
			Message::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Message::getSelection();
		}

		if(Message::model()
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
			$properties = Message::getSelection();
		}

		if($sort !== NULL) {
			Message::model()->sort($sort);
		}

		return Message::model()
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

	public static function getNewElement(array $properties = []): Message {

		return new Message($properties);

	}

	public static function create(Message $e): void {

		Message::model()->insert($e);

	}

	public static function update(Message $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Message::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Message $e, array $properties): void {

		self::$affected = Message::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Message $e): void {

		$e->expects(['id']);

		self::$affected = Message::model()->delete($e);

	}

}


class MessagePage extends \ModulePage {

	protected string $module = 'help\Message';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MessageLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MessageLib::getPropertiesUpdate()
		);
	}

}
?>