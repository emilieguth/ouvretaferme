<?php
namespace financialYear;

abstract class SelfConsumptionReversalElement extends \Element {

	use \FilterElement;

	private static ?SelfConsumptionReversalModel $model = NULL;

	const ENTERED = 'entered';
	const ALREADY_RETURNED = 'already-returned';

	public static function getSelection(): array {
		return SelfConsumptionReversal::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SelfConsumptionReversalModel {
		if(self::$model === NULL) {
			self::$model = new SelfConsumptionReversalModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('SelfConsumptionReversal::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SelfConsumptionReversalModel extends \ModuleModel {

	protected string $module = 'financialYear\SelfConsumptionReversal';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearSelfConsumptionReversal';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'unique' => TRUE, 'cast' => 'element'],
			'status' => ['enum', [\financialYear\SelfConsumptionReversal::ENTERED, \financialYear\SelfConsumptionReversal::ALREADY_RETURNED], 'cast' => 'enum'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.01, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'date' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'status', 'amount', 'date', 'hash', 'createdAt', 'updatedAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['hash']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['financialYear']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): SelfConsumptionReversalModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SelfConsumptionReversalModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SelfConsumptionReversalModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): SelfConsumptionReversalModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereStatus(...$data): SelfConsumptionReversalModel {
		return $this->where('status', ...$data);
	}

	public function whereAmount(...$data): SelfConsumptionReversalModel {
		return $this->where('amount', ...$data);
	}

	public function whereDate(...$data): SelfConsumptionReversalModel {
		return $this->where('date', ...$data);
	}

	public function whereHash(...$data): SelfConsumptionReversalModel {
		return $this->where('hash', ...$data);
	}

	public function whereCreatedAt(...$data): SelfConsumptionReversalModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): SelfConsumptionReversalModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereCreatedBy(...$data): SelfConsumptionReversalModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class SelfConsumptionReversalCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): SelfConsumptionReversal {

		$e = new SelfConsumptionReversal();

		if(empty($id)) {
			SelfConsumptionReversal::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = SelfConsumptionReversal::getSelection();
		}

		if(SelfConsumptionReversal::model()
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
			$properties = SelfConsumptionReversal::getSelection();
		}

		if($sort !== NULL) {
			SelfConsumptionReversal::model()->sort($sort);
		}

		return SelfConsumptionReversal::model()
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

	public static function getNewElement(array $properties = []): SelfConsumptionReversal {

		return new SelfConsumptionReversal($properties);

	}

	public static function create(SelfConsumptionReversal $e): void {

		SelfConsumptionReversal::model()->insert($e);

	}

	public static function update(SelfConsumptionReversal $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = SelfConsumptionReversal::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, SelfConsumptionReversal $e, array $properties): void {

		self::$affected = SelfConsumptionReversal::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(SelfConsumptionReversal $e): void {

		$e->expects(['id']);

		self::$affected = SelfConsumptionReversal::model()->delete($e);

	}

}


class SelfConsumptionReversalPage extends \ModulePage {

	protected string $module = 'financialYear\SelfConsumptionReversal';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SelfConsumptionReversalLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SelfConsumptionReversalLib::getPropertiesUpdate()
		);
	}

}
?>