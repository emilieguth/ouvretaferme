<?php
namespace proof;

abstract class EmailElement extends \Element {

	use \FilterElement;

	private static ?EmailModel $model = NULL;

	public static function getSelection(): array {
		return Email::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): EmailModel {
		if(self::$model === NULL) {
			self::$model = new EmailModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Email::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class EmailModel extends \ModuleModel {

	protected string $module = 'proof\Email';
	protected string $package = 'proof';
	protected string $table = 'proofEmail';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'messageKey' => ['textFixed', 'min' => 40, 'max' => 40, 'charset' => 'ascii', 'unique' => TRUE, 'cast' => 'string'],
			'fromName' => ['text8', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'fromEmail' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'subject' => ['text8', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'messageKey', 'fromName', 'fromEmail', 'subject', 'createdAt'
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['messageKey']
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

	public function select(...$fields): EmailModel {
		return parent::select(...$fields);
	}

	public function where(...$data): EmailModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): EmailModel {
		return $this->where('id', ...$data);
	}

	public function whereMessageKey(...$data): EmailModel {
		return $this->where('messageKey', ...$data);
	}

	public function whereFromName(...$data): EmailModel {
		return $this->where('fromName', ...$data);
	}

	public function whereFromEmail(...$data): EmailModel {
		return $this->where('fromEmail', ...$data);
	}

	public function whereSubject(...$data): EmailModel {
		return $this->where('subject', ...$data);
	}

	public function whereCreatedAt(...$data): EmailModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class EmailCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Email {

		$e = new Email();

		if(empty($id)) {
			Email::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Email::getSelection();
		}

		if(Email::model()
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
			$properties = Email::getSelection();
		}

		if($sort !== NULL) {
			Email::model()->sort($sort);
		}

		return Email::model()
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

	public static function getNewElement(array $properties = []): Email {

		return new Email($properties);

	}

	public static function create(Email $e): void {

		Email::model()->insert($e);

	}

	public static function update(Email $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Email::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Email $e, array $properties): void {

		self::$affected = Email::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Email $e): void {

		$e->expects(['id']);

		self::$affected = Email::model()->delete($e);

	}

}


class EmailPage extends \ModulePage {

	protected string $module = 'proof\Email';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? EmailLib::getPropertiesCreate(),
		   $propertiesUpdate ?? EmailLib::getPropertiesUpdate()
		);
	}

}
?>