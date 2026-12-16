<?php
namespace user;

abstract class MailCodeElement extends \Element {

	use \FilterElement;

	private static ?MailCodeModel $model = NULL;

	const PORTABILITY = 'portability';
	const CLOSE = 'close';

	const USED = 'used';
	const FAILURES = 'failures';
	const RESENT = 'resent';
	const REQUESTED = 'requested';

	public static function getSelection(): array {
		return MailCode::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MailCodeModel {
		if(self::$model === NULL) {
			self::$model = new MailCodeModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('MailCode::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MailCodeModel extends \ModuleModel {

	protected string $module = 'user\MailCode';
	protected string $package = 'user';
	protected string $table = 'userMailCode';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'purpose' => ['enum', [\user\MailCode::PORTABILITY, \user\MailCode::CLOSE], 'cast' => 'enum'],
			'reference' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'code' => ['text8', 'min' => 1, 'max' => 255, 'cast' => 'string'],
			'failures' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'expiresAt' => ['datetime', 'cast' => 'string'],
			'closedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'closedBy' => ['enum', [\user\MailCode::USED, \user\MailCode::FAILURES, \user\MailCode::RESENT, \user\MailCode::REQUESTED], 'null' => TRUE, 'cast' => 'enum'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'user', 'purpose', 'reference', 'code', 'failures', 'createdAt', 'expiresAt', 'closedAt', 'closedBy'
		]);

		$this->propertiesToModule += [
			'user' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['user', 'purpose', 'createdAt'],
			['purpose', 'reference']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'failures' :
				return 0;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'purpose' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'closedBy' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): MailCodeModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MailCodeModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MailCodeModel {
		return $this->where('id', ...$data);
	}

	public function whereUser(...$data): MailCodeModel {
		return $this->where('user', ...$data);
	}

	public function wherePurpose(...$data): MailCodeModel {
		return $this->where('purpose', ...$data);
	}

	public function whereReference(...$data): MailCodeModel {
		return $this->where('reference', ...$data);
	}

	public function whereCode(...$data): MailCodeModel {
		return $this->where('code', ...$data);
	}

	public function whereFailures(...$data): MailCodeModel {
		return $this->where('failures', ...$data);
	}

	public function whereCreatedAt(...$data): MailCodeModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereExpiresAt(...$data): MailCodeModel {
		return $this->where('expiresAt', ...$data);
	}

	public function whereClosedAt(...$data): MailCodeModel {
		return $this->where('closedAt', ...$data);
	}

	public function whereClosedBy(...$data): MailCodeModel {
		return $this->where('closedBy', ...$data);
	}


}


abstract class MailCodeCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): MailCode {

		$e = new MailCode();

		if(empty($id)) {
			MailCode::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = MailCode::getSelection();
		}

		if(MailCode::model()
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
			$properties = MailCode::getSelection();
		}

		if($sort !== NULL) {
			MailCode::model()->sort($sort);
		}

		return MailCode::model()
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

	public static function getNewElement(array $properties = []): MailCode {

		return new MailCode($properties);

	}

	public static function create(MailCode $e): void {

		MailCode::model()->insert($e);

	}

	public static function update(MailCode $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = MailCode::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, MailCode $e, array $properties): void {

		self::$affected = MailCode::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(MailCode $e): void {

		$e->expects(['id']);

		self::$affected = MailCode::model()->delete($e);

	}

}


class MailCodePage extends \ModulePage {

	protected string $module = 'user\MailCode';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MailCodeLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MailCodeLib::getPropertiesUpdate()
		);
	}

}
?>