<?php
namespace reference;

abstract class ToolboxFertilizationMaterialElement extends \Element {

	use \FilterElement;

	private static ?ToolboxFertilizationMaterialModel $model = NULL;

	public static function getSelection(): array {
		return ToolboxFertilizationMaterial::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ToolboxFertilizationMaterialModel {
		if(self::$model === NULL) {
			self::$model = new ToolboxFertilizationMaterialModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ToolboxFertilizationMaterial::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ToolboxFertilizationMaterialModel extends \ModuleModel {

	protected string $module = 'reference\ToolboxFertilizationMaterial';
	protected string $package = 'reference';
	protected string $table = 'referenceToolboxFertilizationMaterial';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'nitrogen' => ['decimal', 'digits' => 6, 'decimal' => 2, 'min' => 0, 'max' => 9999.99, 'null' => TRUE, 'cast' => 'float'],
			'phosphate' => ['decimal', 'digits' => 6, 'decimal' => 2, 'min' => 0, 'max' => 9999.99, 'null' => TRUE, 'cast' => 'float'],
			'potash' => ['decimal', 'digits' => 6, 'decimal' => 2, 'min' => 0, 'max' => 9999.99, 'null' => TRUE, 'cast' => 'float'],
			'availableNitrogen' => ['decimal', 'digits' => 4, 'decimal' => 3, 'min' => 0, 'max' => 1, 'null' => TRUE, 'cast' => 'float'],
			'availablePhosphate' => ['decimal', 'digits' => 3, 'decimal' => 2, 'min' => 0, 'max' => 1, 'null' => TRUE, 'cast' => 'float'],
			'source' => ['element32', 'reference\ToolboxFertilizationSource', 'cast' => 'element'],
			'position' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'nitrogen', 'phosphate', 'potash', 'availableNitrogen', 'availablePhosphate', 'source', 'position'
		]);

		$this->propertiesToModule += [
			'source' => 'reference\ToolboxFertilizationSource',
		];

	}

	public function select(...$fields): ToolboxFertilizationMaterialModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ToolboxFertilizationMaterialModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ToolboxFertilizationMaterialModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): ToolboxFertilizationMaterialModel {
		return $this->where('name', ...$data);
	}

	public function whereNitrogen(...$data): ToolboxFertilizationMaterialModel {
		return $this->where('nitrogen', ...$data);
	}

	public function wherePhosphate(...$data): ToolboxFertilizationMaterialModel {
		return $this->where('phosphate', ...$data);
	}

	public function wherePotash(...$data): ToolboxFertilizationMaterialModel {
		return $this->where('potash', ...$data);
	}

	public function whereAvailableNitrogen(...$data): ToolboxFertilizationMaterialModel {
		return $this->where('availableNitrogen', ...$data);
	}

	public function whereAvailablePhosphate(...$data): ToolboxFertilizationMaterialModel {
		return $this->where('availablePhosphate', ...$data);
	}

	public function whereSource(...$data): ToolboxFertilizationMaterialModel {
		return $this->where('source', ...$data);
	}

	public function wherePosition(...$data): ToolboxFertilizationMaterialModel {
		return $this->where('position', ...$data);
	}


}


abstract class ToolboxFertilizationMaterialCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ToolboxFertilizationMaterial {

		$e = new ToolboxFertilizationMaterial();

		if(empty($id)) {
			ToolboxFertilizationMaterial::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ToolboxFertilizationMaterial::getSelection();
		}

		if(ToolboxFertilizationMaterial::model()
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
			$properties = ToolboxFertilizationMaterial::getSelection();
		}

		if($sort !== NULL) {
			ToolboxFertilizationMaterial::model()->sort($sort);
		}

		return ToolboxFertilizationMaterial::model()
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

	public static function getNewElement(array $properties = []): ToolboxFertilizationMaterial {

		return new ToolboxFertilizationMaterial($properties);

	}

	public static function create(ToolboxFertilizationMaterial $e): void {

		ToolboxFertilizationMaterial::model()->insert($e);

	}

	public static function update(ToolboxFertilizationMaterial $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ToolboxFertilizationMaterial::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ToolboxFertilizationMaterial $e, array $properties): void {

		self::$affected = ToolboxFertilizationMaterial::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ToolboxFertilizationMaterial $e): void {

		$e->expects(['id']);

		self::$affected = ToolboxFertilizationMaterial::model()->delete($e);

	}

}


class ToolboxFertilizationMaterialPage extends \ModulePage {

	protected string $module = 'reference\ToolboxFertilizationMaterial';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ToolboxFertilizationMaterialLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ToolboxFertilizationMaterialLib::getPropertiesUpdate()
		);
	}

}
?>