<?php
namespace amap;

abstract class ContractExclusionElement extends \Element {

	use \FilterElement;

	private static ?ContractExclusionModel $model = NULL;

	public static function getSelection(): array {
		return ContractExclusion::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ContractExclusionModel {
		if(self::$model === NULL) {
			self::$model = new ContractExclusionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ContractExclusion::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ContractExclusionModel extends \ModuleModel {

	protected string $module = 'amap\ContractExclusion';
	protected string $package = 'amap';
	protected string $table = 'amapContractExclusion';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'contract' => ['element32', 'amap\Contract', 'cast' => 'element'],
			'distribution' => ['element32', 'amap\Distribution', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'contract', 'distribution', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'contract' => 'amap\Contract',
			'distribution' => 'amap\Distribution',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['distribution']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['contract', 'distribution']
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

	public function select(...$fields): ContractExclusionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ContractExclusionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ContractExclusionModel {
		return $this->where('id', ...$data);
	}

	public function whereContract(...$data): ContractExclusionModel {
		return $this->where('contract', ...$data);
	}

	public function whereDistribution(...$data): ContractExclusionModel {
		return $this->where('distribution', ...$data);
	}

	public function whereCreatedAt(...$data): ContractExclusionModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ContractExclusionModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ContractExclusionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ContractExclusion {

		$e = new ContractExclusion();

		if(empty($id)) {
			ContractExclusion::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ContractExclusion::getSelection();
		}

		if(ContractExclusion::model()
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
			$properties = ContractExclusion::getSelection();
		}

		if($sort !== NULL) {
			ContractExclusion::model()->sort($sort);
		}

		return ContractExclusion::model()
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

	public static function getNewElement(array $properties = []): ContractExclusion {

		return new ContractExclusion($properties);

	}

	public static function create(ContractExclusion $e): void {

		ContractExclusion::model()->insert($e);

	}

	public static function update(ContractExclusion $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ContractExclusion::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ContractExclusion $e, array $properties): void {

		self::$affected = ContractExclusion::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ContractExclusion $e): void {

		$e->expects(['id']);

		self::$affected = ContractExclusion::model()->delete($e);

	}

}


class ContractExclusionPage extends \ModulePage {

	protected string $module = 'amap\ContractExclusion';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ContractExclusionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ContractExclusionLib::getPropertiesUpdate()
		);
	}

}
?>