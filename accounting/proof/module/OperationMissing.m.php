<?php
namespace proof;

abstract class OperationMissingElement extends \Element {

	use \FilterElement;

	private static ?OperationMissingModel $model = NULL;

	const LOST = 'lost';
	const NOT_RECEIVED = 'not-received';
	const OTHER = 'other';

	public static function getSelection(): array {
		return OperationMissing::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): OperationMissingModel {
		if(self::$model === NULL) {
			self::$model = new OperationMissingModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('OperationMissing::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class OperationMissingModel extends \ModuleModel {

	protected string $module = 'proof\OperationMissing';
	protected string $package = 'proof';
	protected string $table = 'proofOperationMissing';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'unique' => TRUE, 'cast' => 'string'],
			'reason' => ['enum', [\proof\OperationMissing::LOST, \proof\OperationMissing::NOT_RECEIVED, \proof\OperationMissing::OTHER], 'cast' => 'enum'],
			'reasonText' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'hash', 'reason', 'reasonText', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['hash']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'reason' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): OperationMissingModel {
		return parent::select(...$fields);
	}

	public function where(...$data): OperationMissingModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): OperationMissingModel {
		return $this->where('id', ...$data);
	}

	public function whereHash(...$data): OperationMissingModel {
		return $this->where('hash', ...$data);
	}

	public function whereReason(...$data): OperationMissingModel {
		return $this->where('reason', ...$data);
	}

	public function whereReasonText(...$data): OperationMissingModel {
		return $this->where('reasonText', ...$data);
	}

	public function whereCreatedAt(...$data): OperationMissingModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): OperationMissingModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class OperationMissingCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): OperationMissing {

		$e = new OperationMissing();

		if(empty($id)) {
			OperationMissing::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = OperationMissing::getSelection();
		}

		if(OperationMissing::model()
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
			$properties = OperationMissing::getSelection();
		}

		if($sort !== NULL) {
			OperationMissing::model()->sort($sort);
		}

		return OperationMissing::model()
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

	public static function getNewElement(array $properties = []): OperationMissing {

		return new OperationMissing($properties);

	}

	public static function create(OperationMissing $e): void {

		OperationMissing::model()->insert($e);

	}

	public static function update(OperationMissing $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = OperationMissing::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, OperationMissing $e, array $properties): void {

		self::$affected = OperationMissing::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(OperationMissing $e): void {

		$e->expects(['id']);

		self::$affected = OperationMissing::model()->delete($e);

	}

}


class OperationMissingPage extends \ModulePage {

	protected string $module = 'proof\OperationMissing';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? OperationMissingLib::getPropertiesCreate(),
		   $propertiesUpdate ?? OperationMissingLib::getPropertiesUpdate()
		);
	}

}
?>