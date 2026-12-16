<?php
namespace proof;

abstract class SuggestionElement extends \Element {

	use \FilterElement;

	private static ?SuggestionModel $model = NULL;

	const CASHFLOW = 'cashflow';
	const CASH = 'cash';
	const OPERATION = 'operation';

	const PROPOSED = 'proposed';
	const REJECTED = 'rejected';
	const ACCEPTED = 'accepted';

	public static function getSelection(): array {
		return Suggestion::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SuggestionModel {
		if(self::$model === NULL) {
			self::$model = new SuggestionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Suggestion::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SuggestionModel extends \ModuleModel {

	protected string $module = 'proof\Suggestion';
	protected string $package = 'proof';
	protected string $table = 'proofSuggestion';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'proof' => ['element32', 'proof\Proof', 'cast' => 'element'],
			'source' => ['enum', [\proof\Suggestion::CASHFLOW, \proof\Suggestion::CASH, \proof\Suggestion::OPERATION], 'cast' => 'enum'],
			'cashflow' => ['element32', 'bank\Cashflow', 'null' => TRUE, 'cast' => 'element'],
			'cash' => ['element32', 'cash\Cash', 'null' => TRUE, 'cast' => 'element'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\proof\Suggestion::PROPOSED, \proof\Suggestion::REJECTED, \proof\Suggestion::ACCEPTED], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'proof', 'source', 'cashflow', 'cash', 'hash', 'status', 'createdAt'
		]);

		$this->propertiesToModule += [
			'proof' => 'proof\Proof',
			'cashflow' => 'bank\Cashflow',
			'cash' => 'cash\Cash',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['cashflow'],
			['cash'],
			['hash']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['proof', 'cashflow'],
			['proof', 'cash'],
			['proof', 'hash']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Suggestion::PROPOSED;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'source' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): SuggestionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SuggestionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SuggestionModel {
		return $this->where('id', ...$data);
	}

	public function whereProof(...$data): SuggestionModel {
		return $this->where('proof', ...$data);
	}

	public function whereSource(...$data): SuggestionModel {
		return $this->where('source', ...$data);
	}

	public function whereCashflow(...$data): SuggestionModel {
		return $this->where('cashflow', ...$data);
	}

	public function whereCash(...$data): SuggestionModel {
		return $this->where('cash', ...$data);
	}

	public function whereHash(...$data): SuggestionModel {
		return $this->where('hash', ...$data);
	}

	public function whereStatus(...$data): SuggestionModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): SuggestionModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class SuggestionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Suggestion {

		$e = new Suggestion();

		if(empty($id)) {
			Suggestion::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Suggestion::getSelection();
		}

		if(Suggestion::model()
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
			$properties = Suggestion::getSelection();
		}

		if($sort !== NULL) {
			Suggestion::model()->sort($sort);
		}

		return Suggestion::model()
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

	public static function getNewElement(array $properties = []): Suggestion {

		return new Suggestion($properties);

	}

	public static function create(Suggestion $e): void {

		Suggestion::model()->insert($e);

	}

	public static function update(Suggestion $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Suggestion::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Suggestion $e, array $properties): void {

		self::$affected = Suggestion::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Suggestion $e): void {

		$e->expects(['id']);

		self::$affected = Suggestion::model()->delete($e);

	}

}


class SuggestionPage extends \ModulePage {

	protected string $module = 'proof\Suggestion';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SuggestionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SuggestionLib::getPropertiesUpdate()
		);
	}

}
?>