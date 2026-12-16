<?php
namespace asset;

abstract class AllocationElement extends \Element {

	use \FilterElement;

	private static ?AllocationModel $model = NULL;

	public static function getSelection(): array {
		return Allocation::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AllocationModel {
		if(self::$model === NULL) {
			self::$model = new AllocationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Allocation::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AllocationModel extends \ModuleModel {

	protected string $module = 'asset\Allocation';
	protected string $package = 'asset';
	protected string $table = 'assetAllocation';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'grant' => ['element32', 'asset\Asset', 'cast' => 'element'],
			'asset' => ['element32', 'asset\Asset', 'cast' => 'element'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.01, 'max' => 99999999.99, 'cast' => 'float'],
			'amountRecovered' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0, 'max' => 99999999.99, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'grant', 'asset', 'amount', 'amountRecovered', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'grant' => 'asset\Asset',
			'asset' => 'asset\Asset',
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['grant', 'asset']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'amountRecovered' :
				return 0;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): AllocationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AllocationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AllocationModel {
		return $this->where('id', ...$data);
	}

	public function whereGrant(...$data): AllocationModel {
		return $this->where('grant', ...$data);
	}

	public function whereAsset(...$data): AllocationModel {
		return $this->where('asset', ...$data);
	}

	public function whereAmount(...$data): AllocationModel {
		return $this->where('amount', ...$data);
	}

	public function whereAmountRecovered(...$data): AllocationModel {
		return $this->where('amountRecovered', ...$data);
	}

	public function whereCreatedAt(...$data): AllocationModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): AllocationModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class AllocationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Allocation {

		$e = new Allocation();

		if(empty($id)) {
			Allocation::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Allocation::getSelection();
		}

		if(Allocation::model()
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
			$properties = Allocation::getSelection();
		}

		if($sort !== NULL) {
			Allocation::model()->sort($sort);
		}

		return Allocation::model()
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

	public static function getNewElement(array $properties = []): Allocation {

		return new Allocation($properties);

	}

	public static function create(Allocation $e): void {

		Allocation::model()->insert($e);

	}

	public static function update(Allocation $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Allocation::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Allocation $e, array $properties): void {

		self::$affected = Allocation::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Allocation $e): void {

		$e->expects(['id']);

		self::$affected = Allocation::model()->delete($e);

	}

}


class AllocationPage extends \ModulePage {

	protected string $module = 'asset\Allocation';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AllocationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AllocationLib::getPropertiesUpdate()
		);
	}

}
?>