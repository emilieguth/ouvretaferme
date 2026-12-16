<?php
namespace proof;

abstract class DistinctElement extends \Element {

	use \FilterElement;

	private static ?DistinctModel $model = NULL;

	const PROOF = 'proof';
	const INVOICING = 'invoicing';

	public static function getSelection(): array {
		return Distinct::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DistinctModel {
		if(self::$model === NULL) {
			self::$model = new DistinctModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Distinct::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DistinctModel extends \ModuleModel {

	protected string $module = 'proof\Distinct';
	protected string $package = 'proof';
	protected string $table = 'proofDistinct';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'proof' => ['element32', 'proof\Proof', 'cast' => 'element'],
			'source' => ['enum', [\proof\Distinct::PROOF, \proof\Distinct::INVOICING], 'cast' => 'enum'],
			'other' => ['element32', 'proof\Proof', 'null' => TRUE, 'cast' => 'element'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'proof', 'source', 'other', 'invoicing', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'proof' => 'proof\Proof',
			'other' => 'proof\Proof',
			'invoicing' => 'invoicing\Invoicing',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['other'],
			['invoicing']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['proof', 'other'],
			['proof', 'invoicing']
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

			case 'source' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): DistinctModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DistinctModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DistinctModel {
		return $this->where('id', ...$data);
	}

	public function whereProof(...$data): DistinctModel {
		return $this->where('proof', ...$data);
	}

	public function whereSource(...$data): DistinctModel {
		return $this->where('source', ...$data);
	}

	public function whereOther(...$data): DistinctModel {
		return $this->where('other', ...$data);
	}

	public function whereInvoicing(...$data): DistinctModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereCreatedAt(...$data): DistinctModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): DistinctModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class DistinctCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Distinct {

		$e = new Distinct();

		if(empty($id)) {
			Distinct::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Distinct::getSelection();
		}

		if(Distinct::model()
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
			$properties = Distinct::getSelection();
		}

		if($sort !== NULL) {
			Distinct::model()->sort($sort);
		}

		return Distinct::model()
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

	public static function getNewElement(array $properties = []): Distinct {

		return new Distinct($properties);

	}

	public static function create(Distinct $e): void {

		Distinct::model()->insert($e);

	}

	public static function update(Distinct $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Distinct::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Distinct $e, array $properties): void {

		self::$affected = Distinct::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Distinct $e): void {

		$e->expects(['id']);

		self::$affected = Distinct::model()->delete($e);

	}

}


class DistinctPage extends \ModulePage {

	protected string $module = 'proof\Distinct';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DistinctLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DistinctLib::getPropertiesUpdate()
		);
	}

}
?>