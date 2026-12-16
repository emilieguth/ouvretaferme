<?php
namespace loan;

abstract class ReadingElement extends \Element {

	use \FilterElement;

	private static ?ReadingModel $model = NULL;

	const CREATE = 'create';
	const REALIGN = 'realign';

	const PROCESSING = 'processing';
	const READ = 'read';
	const UNREADABLE = 'unreadable';
	const INTERRUPTED = 'interrupted';
	const CANCELLED = 'cancelled';

	public static function getSelection(): array {
		return Reading::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ReadingModel {
		if(self::$model === NULL) {
			self::$model = new ReadingModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Reading::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ReadingModel extends \ModuleModel {

	protected string $module = 'loan\Reading';
	protected string $package = 'loan';
	protected string $table = 'loanReading';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'loan' => ['element32', 'loan\Loan', 'null' => TRUE, 'cast' => 'element'],
			'purpose' => ['enum', [\loan\Reading::CREATE, \loan\Reading::REALIGN], 'cast' => 'enum'],
			'filename' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'proof' => ['element32', 'proof\Proof', 'null' => TRUE, 'cast' => 'element'],
			'status' => ['enum', [\loan\Reading::PROCESSING, \loan\Reading::READ, \loan\Reading::UNREADABLE, \loan\Reading::INTERRUPTED, \loan\Reading::CANCELLED], 'cast' => 'enum'],
			'values' => ['json', 'cast' => 'array'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'loan', 'purpose', 'filename', 'hash', 'proof', 'status', 'values', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'loan' => 'loan\Loan',
			'proof' => 'proof\Proof',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['loan'],
			['proof']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Reading::PROCESSING;

			case 'values' :
				return [];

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

			case 'purpose' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'values' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'values' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): ReadingModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ReadingModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ReadingModel {
		return $this->where('id', ...$data);
	}

	public function whereLoan(...$data): ReadingModel {
		return $this->where('loan', ...$data);
	}

	public function wherePurpose(...$data): ReadingModel {
		return $this->where('purpose', ...$data);
	}

	public function whereFilename(...$data): ReadingModel {
		return $this->where('filename', ...$data);
	}

	public function whereHash(...$data): ReadingModel {
		return $this->where('hash', ...$data);
	}

	public function whereProof(...$data): ReadingModel {
		return $this->where('proof', ...$data);
	}

	public function whereStatus(...$data): ReadingModel {
		return $this->where('status', ...$data);
	}

	public function whereValues(...$data): ReadingModel {
		return $this->where('values', ...$data);
	}

	public function whereCreatedAt(...$data): ReadingModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ReadingModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ReadingCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Reading {

		$e = new Reading();

		if(empty($id)) {
			Reading::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Reading::getSelection();
		}

		if(Reading::model()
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
			$properties = Reading::getSelection();
		}

		if($sort !== NULL) {
			Reading::model()->sort($sort);
		}

		return Reading::model()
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

	public static function getNewElement(array $properties = []): Reading {

		return new Reading($properties);

	}

	public static function create(Reading $e): void {

		Reading::model()->insert($e);

	}

	public static function update(Reading $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Reading::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Reading $e, array $properties): void {

		self::$affected = Reading::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Reading $e): void {

		$e->expects(['id']);

		self::$affected = Reading::model()->delete($e);

	}

}


class ReadingPage extends \ModulePage {

	protected string $module = 'loan\Reading';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ReadingLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ReadingLib::getPropertiesUpdate()
		);
	}

}
?>