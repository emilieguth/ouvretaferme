<?php
namespace company;

abstract class DictionaryItemStructureElement extends \Element {

	use \FilterElement;

	private static ?DictionaryItemStructureModel $model = NULL;

	public static function getSelection(): array {
		return DictionaryItemStructure::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DictionaryItemStructureModel {
		if(self::$model === NULL) {
			self::$model = new DictionaryItemStructureModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DictionaryItemStructure::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DictionaryItemStructureModel extends \ModuleModel {

	protected string $module = 'company\DictionaryItemStructure';
	protected string $package = 'company';
	protected string $table = 'companyDictionaryItemStructure';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'item' => ['element32', 'company\DictionaryItem', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'nature' => ['text8', 'min' => 1, 'max' => 40, 'charset' => 'ascii', 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'item', 'structure', 'nature', 'createdAt', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'item' => 'company\DictionaryItem',
			'structure' => 'structure\Structure',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['item', 'structure']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): DictionaryItemStructureModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DictionaryItemStructureModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DictionaryItemStructureModel {
		return $this->where('id', ...$data);
	}

	public function whereItem(...$data): DictionaryItemStructureModel {
		return $this->where('item', ...$data);
	}

	public function whereStructure(...$data): DictionaryItemStructureModel {
		return $this->where('structure', ...$data);
	}

	public function whereNature(...$data): DictionaryItemStructureModel {
		return $this->where('nature', ...$data);
	}

	public function whereCreatedAt(...$data): DictionaryItemStructureModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): DictionaryItemStructureModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class DictionaryItemStructureCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DictionaryItemStructure {

		$e = new DictionaryItemStructure();

		if(empty($id)) {
			DictionaryItemStructure::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DictionaryItemStructure::getSelection();
		}

		if(DictionaryItemStructure::model()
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
			$properties = DictionaryItemStructure::getSelection();
		}

		if($sort !== NULL) {
			DictionaryItemStructure::model()->sort($sort);
		}

		return DictionaryItemStructure::model()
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

	public static function getNewElement(array $properties = []): DictionaryItemStructure {

		return new DictionaryItemStructure($properties);

	}

	public static function create(DictionaryItemStructure $e): void {

		DictionaryItemStructure::model()->insert($e);

	}

	public static function update(DictionaryItemStructure $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DictionaryItemStructure::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DictionaryItemStructure $e, array $properties): void {

		self::$affected = DictionaryItemStructure::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DictionaryItemStructure $e): void {

		$e->expects(['id']);

		self::$affected = DictionaryItemStructure::model()->delete($e);

	}

}


class DictionaryItemStructurePage extends \ModulePage {

	protected string $module = 'company\DictionaryItemStructure';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DictionaryItemStructureLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DictionaryItemStructureLib::getPropertiesUpdate()
		);
	}

}
?>