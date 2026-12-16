<?php
namespace amap;

abstract class DistributionContentElement extends \Element {

	use \FilterElement;

	private static ?DistributionContentModel $model = NULL;

	public static function getSelection(): array {
		return DistributionContent::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DistributionContentModel {
		if(self::$model === NULL) {
			self::$model = new DistributionContentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DistributionContent::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DistributionContentModel extends \ModuleModel {

	protected string $module = 'amap\DistributionContent';
	protected string $package = 'amap';
	protected string $table = 'amapDistributionContent';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'distribution' => ['element32', 'amap\Distribution', 'cast' => 'element'],
			'contractProduct' => ['element32', 'amap\ContractProduct', 'cast' => 'element'],
			'content' => ['text16', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'distribution', 'contractProduct', 'content', 'createdAt'
		]);

		$this->propertiesToModule += [
			'distribution' => 'amap\Distribution',
			'contractProduct' => 'amap\ContractProduct',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['contractProduct']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['distribution', 'contractProduct']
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

	public function select(...$fields): DistributionContentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DistributionContentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DistributionContentModel {
		return $this->where('id', ...$data);
	}

	public function whereDistribution(...$data): DistributionContentModel {
		return $this->where('distribution', ...$data);
	}

	public function whereContractProduct(...$data): DistributionContentModel {
		return $this->where('contractProduct', ...$data);
	}

	public function whereContent(...$data): DistributionContentModel {
		return $this->where('content', ...$data);
	}

	public function whereCreatedAt(...$data): DistributionContentModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class DistributionContentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DistributionContent {

		$e = new DistributionContent();

		if(empty($id)) {
			DistributionContent::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DistributionContent::getSelection();
		}

		if(DistributionContent::model()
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
			$properties = DistributionContent::getSelection();
		}

		if($sort !== NULL) {
			DistributionContent::model()->sort($sort);
		}

		return DistributionContent::model()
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

	public static function getNewElement(array $properties = []): DistributionContent {

		return new DistributionContent($properties);

	}

	public static function create(DistributionContent $e): void {

		DistributionContent::model()->insert($e);

	}

	public static function update(DistributionContent $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DistributionContent::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DistributionContent $e, array $properties): void {

		self::$affected = DistributionContent::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DistributionContent $e): void {

		$e->expects(['id']);

		self::$affected = DistributionContent::model()->delete($e);

	}

}


class DistributionContentPage extends \ModulePage {

	protected string $module = 'amap\DistributionContent';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DistributionContentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DistributionContentLib::getPropertiesUpdate()
		);
	}

}
?>