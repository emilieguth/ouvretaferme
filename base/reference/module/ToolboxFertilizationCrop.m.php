<?php
namespace reference;

abstract class ToolboxFertilizationCropElement extends \Element {

	use \FilterElement;

	private static ?ToolboxFertilizationCropModel $model = NULL;

	public static function getSelection(): array {
		return ToolboxFertilizationCrop::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ToolboxFertilizationCropModel {
		if(self::$model === NULL) {
			self::$model = new ToolboxFertilizationCropModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ToolboxFertilizationCrop::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ToolboxFertilizationCropModel extends \ModuleModel {

	protected string $module = 'reference\ToolboxFertilizationCrop';
	protected string $package = 'reference';
	protected string $table = 'referenceToolboxFertilizationCrop';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'plant' => ['element32', 'reference\Plant', 'unique' => TRUE, 'cast' => 'element'],
			'exportedNitrogen' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 999.99, 'null' => TRUE, 'cast' => 'float'],
			'exportedPhosphate' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 999.99, 'null' => TRUE, 'cast' => 'float'],
			'exportedPotash' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 999.99, 'null' => TRUE, 'cast' => 'float'],
			'exportedNitrogenSource' => ['element32', 'reference\ToolboxFertilizationSource', 'null' => TRUE, 'cast' => 'element'],
			'exportedPhosphateSource' => ['element32', 'reference\ToolboxFertilizationSource', 'null' => TRUE, 'cast' => 'element'],
			'exportedPotashSource' => ['element32', 'reference\ToolboxFertilizationSource', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'plant', 'exportedNitrogen', 'exportedPhosphate', 'exportedPotash', 'exportedNitrogenSource', 'exportedPhosphateSource', 'exportedPotashSource'
		]);

		$this->propertiesToModule += [
			'plant' => 'reference\Plant',
			'exportedNitrogenSource' => 'reference\ToolboxFertilizationSource',
			'exportedPhosphateSource' => 'reference\ToolboxFertilizationSource',
			'exportedPotashSource' => 'reference\ToolboxFertilizationSource',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['plant']
		]);

	}

	public function select(...$fields): ToolboxFertilizationCropModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ToolboxFertilizationCropModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ToolboxFertilizationCropModel {
		return $this->where('id', ...$data);
	}

	public function wherePlant(...$data): ToolboxFertilizationCropModel {
		return $this->where('plant', ...$data);
	}

	public function whereExportedNitrogen(...$data): ToolboxFertilizationCropModel {
		return $this->where('exportedNitrogen', ...$data);
	}

	public function whereExportedPhosphate(...$data): ToolboxFertilizationCropModel {
		return $this->where('exportedPhosphate', ...$data);
	}

	public function whereExportedPotash(...$data): ToolboxFertilizationCropModel {
		return $this->where('exportedPotash', ...$data);
	}

	public function whereExportedNitrogenSource(...$data): ToolboxFertilizationCropModel {
		return $this->where('exportedNitrogenSource', ...$data);
	}

	public function whereExportedPhosphateSource(...$data): ToolboxFertilizationCropModel {
		return $this->where('exportedPhosphateSource', ...$data);
	}

	public function whereExportedPotashSource(...$data): ToolboxFertilizationCropModel {
		return $this->where('exportedPotashSource', ...$data);
	}


}


abstract class ToolboxFertilizationCropCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ToolboxFertilizationCrop {

		$e = new ToolboxFertilizationCrop();

		if(empty($id)) {
			ToolboxFertilizationCrop::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ToolboxFertilizationCrop::getSelection();
		}

		if(ToolboxFertilizationCrop::model()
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
			$properties = ToolboxFertilizationCrop::getSelection();
		}

		if($sort !== NULL) {
			ToolboxFertilizationCrop::model()->sort($sort);
		}

		return ToolboxFertilizationCrop::model()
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

	public static function getNewElement(array $properties = []): ToolboxFertilizationCrop {

		return new ToolboxFertilizationCrop($properties);

	}

	public static function create(ToolboxFertilizationCrop $e): void {

		ToolboxFertilizationCrop::model()->insert($e);

	}

	public static function update(ToolboxFertilizationCrop $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ToolboxFertilizationCrop::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ToolboxFertilizationCrop $e, array $properties): void {

		self::$affected = ToolboxFertilizationCrop::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ToolboxFertilizationCrop $e): void {

		$e->expects(['id']);

		self::$affected = ToolboxFertilizationCrop::model()->delete($e);

	}

}


class ToolboxFertilizationCropPage extends \ModulePage {

	protected string $module = 'reference\ToolboxFertilizationCrop';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ToolboxFertilizationCropLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ToolboxFertilizationCropLib::getPropertiesUpdate()
		);
	}

}
?>