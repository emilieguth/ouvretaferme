<?php
namespace reference;

abstract class ToolboxFertilizationYieldElement extends \Element {

	use \FilterElement;

	private static ?ToolboxFertilizationYieldModel $model = NULL;

	public static function getSelection(): array {
		return ToolboxFertilizationYield::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ToolboxFertilizationYieldModel {
		if(self::$model === NULL) {
			self::$model = new ToolboxFertilizationYieldModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ToolboxFertilizationYield::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ToolboxFertilizationYieldModel extends \ModuleModel {

	protected string $module = 'reference\ToolboxFertilizationYield';
	protected string $package = 'reference';
	protected string $table = 'referenceToolboxFertilizationYield';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'crop' => ['element32', 'reference\ToolboxFertilizationCrop', 'cast' => 'element'],
			'name' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'yield' => ['decimal', 'digits' => 5, 'decimal' => 1, 'min' => 0, 'max' => 9999.9, 'null' => TRUE, 'cast' => 'float'],
			'nitrogen' => ['decimal', 'digits' => 5, 'decimal' => 1, 'min' => 0, 'max' => 9999.9, 'cast' => 'float'],
			'phosphate' => ['decimal', 'digits' => 5, 'decimal' => 1, 'min' => 0, 'max' => 9999.9, 'null' => TRUE, 'cast' => 'float'],
			'potash' => ['decimal', 'digits' => 5, 'decimal' => 1, 'min' => 0, 'max' => 9999.9, 'null' => TRUE, 'cast' => 'float'],
			'source' => ['element32', 'reference\ToolboxFertilizationSource', 'cast' => 'element'],
			'position' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'crop', 'name', 'yield', 'nitrogen', 'phosphate', 'potash', 'source', 'position'
		]);

		$this->propertiesToModule += [
			'crop' => 'reference\ToolboxFertilizationCrop',
			'source' => 'reference\ToolboxFertilizationSource',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['crop']
		]);

	}

	public function select(...$fields): ToolboxFertilizationYieldModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ToolboxFertilizationYieldModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ToolboxFertilizationYieldModel {
		return $this->where('id', ...$data);
	}

	public function whereCrop(...$data): ToolboxFertilizationYieldModel {
		return $this->where('crop', ...$data);
	}

	public function whereName(...$data): ToolboxFertilizationYieldModel {
		return $this->where('name', ...$data);
	}

	public function whereYield(...$data): ToolboxFertilizationYieldModel {
		return $this->where('yield', ...$data);
	}

	public function whereNitrogen(...$data): ToolboxFertilizationYieldModel {
		return $this->where('nitrogen', ...$data);
	}

	public function wherePhosphate(...$data): ToolboxFertilizationYieldModel {
		return $this->where('phosphate', ...$data);
	}

	public function wherePotash(...$data): ToolboxFertilizationYieldModel {
		return $this->where('potash', ...$data);
	}

	public function whereSource(...$data): ToolboxFertilizationYieldModel {
		return $this->where('source', ...$data);
	}

	public function wherePosition(...$data): ToolboxFertilizationYieldModel {
		return $this->where('position', ...$data);
	}


}


abstract class ToolboxFertilizationYieldCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ToolboxFertilizationYield {

		$e = new ToolboxFertilizationYield();

		if(empty($id)) {
			ToolboxFertilizationYield::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ToolboxFertilizationYield::getSelection();
		}

		if(ToolboxFertilizationYield::model()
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
			$properties = ToolboxFertilizationYield::getSelection();
		}

		if($sort !== NULL) {
			ToolboxFertilizationYield::model()->sort($sort);
		}

		return ToolboxFertilizationYield::model()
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

	public static function getNewElement(array $properties = []): ToolboxFertilizationYield {

		return new ToolboxFertilizationYield($properties);

	}

	public static function create(ToolboxFertilizationYield $e): void {

		ToolboxFertilizationYield::model()->insert($e);

	}

	public static function update(ToolboxFertilizationYield $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ToolboxFertilizationYield::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ToolboxFertilizationYield $e, array $properties): void {

		self::$affected = ToolboxFertilizationYield::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ToolboxFertilizationYield $e): void {

		$e->expects(['id']);

		self::$affected = ToolboxFertilizationYield::model()->delete($e);

	}

}


class ToolboxFertilizationYieldPage extends \ModulePage {

	protected string $module = 'reference\ToolboxFertilizationYield';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ToolboxFertilizationYieldLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ToolboxFertilizationYieldLib::getPropertiesUpdate()
		);
	}

}
?>