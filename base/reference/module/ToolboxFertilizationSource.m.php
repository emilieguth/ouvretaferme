<?php
namespace reference;

abstract class ToolboxFertilizationSourceElement extends \Element {

	use \FilterElement;

	private static ?ToolboxFertilizationSourceModel $model = NULL;

	public static function getSelection(): array {
		return ToolboxFertilizationSource::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ToolboxFertilizationSourceModel {
		if(self::$model === NULL) {
			self::$model = new ToolboxFertilizationSourceModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ToolboxFertilizationSource::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ToolboxFertilizationSourceModel extends \ModuleModel {

	protected string $module = 'reference\ToolboxFertilizationSource';
	protected string $package = 'reference';
	protected string $table = 'referenceToolboxFertilizationSource';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'unique' => TRUE, 'cast' => 'string'],
			'url' => ['url', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'url'
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['name']
		]);

	}

	public function select(...$fields): ToolboxFertilizationSourceModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ToolboxFertilizationSourceModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ToolboxFertilizationSourceModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): ToolboxFertilizationSourceModel {
		return $this->where('name', ...$data);
	}

	public function whereUrl(...$data): ToolboxFertilizationSourceModel {
		return $this->where('url', ...$data);
	}


}


abstract class ToolboxFertilizationSourceCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ToolboxFertilizationSource {

		$e = new ToolboxFertilizationSource();

		if(empty($id)) {
			ToolboxFertilizationSource::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ToolboxFertilizationSource::getSelection();
		}

		if(ToolboxFertilizationSource::model()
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
			$properties = ToolboxFertilizationSource::getSelection();
		}

		if($sort !== NULL) {
			ToolboxFertilizationSource::model()->sort($sort);
		}

		return ToolboxFertilizationSource::model()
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

	public static function getNewElement(array $properties = []): ToolboxFertilizationSource {

		return new ToolboxFertilizationSource($properties);

	}

	public static function create(ToolboxFertilizationSource $e): void {

		ToolboxFertilizationSource::model()->insert($e);

	}

	public static function update(ToolboxFertilizationSource $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ToolboxFertilizationSource::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ToolboxFertilizationSource $e, array $properties): void {

		self::$affected = ToolboxFertilizationSource::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ToolboxFertilizationSource $e): void {

		$e->expects(['id']);

		self::$affected = ToolboxFertilizationSource::model()->delete($e);

	}

}


class ToolboxFertilizationSourcePage extends \ModulePage {

	protected string $module = 'reference\ToolboxFertilizationSource';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ToolboxFertilizationSourceLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ToolboxFertilizationSourceLib::getPropertiesUpdate()
		);
	}

}
?>