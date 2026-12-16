<?php
namespace quotation;

abstract class CollectStructureElement extends \Element {

	use \FilterElement;

	private static ?CollectStructureModel $model = NULL;

	public static function getSelection(): array {
		return CollectStructure::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CollectStructureModel {
		if(self::$model === NULL) {
			self::$model = new CollectStructureModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CollectStructure::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CollectStructureModel extends \ModuleModel {

	protected string $module = 'quotation\CollectStructure';
	protected string $package = 'quotation';
	protected string $table = 'quotationCollectStructure';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'collect' => ['element32', 'quotation\Collect', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'answeredAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'automatic' => ['bool', 'cast' => 'bool'],
			'excluded' => ['bool', 'cast' => 'bool'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'collect', 'structure', 'answeredAt', 'automatic', 'excluded', 'createdAt'
		]);

		$this->propertiesToModule += [
			'collect' => 'quotation\Collect',
			'structure' => 'structure\Structure',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['collect', 'structure']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'automatic' :
				return FALSE;

			case 'excluded' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): CollectStructureModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CollectStructureModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CollectStructureModel {
		return $this->where('id', ...$data);
	}

	public function whereCollect(...$data): CollectStructureModel {
		return $this->where('collect', ...$data);
	}

	public function whereStructure(...$data): CollectStructureModel {
		return $this->where('structure', ...$data);
	}

	public function whereAnsweredAt(...$data): CollectStructureModel {
		return $this->where('answeredAt', ...$data);
	}

	public function whereAutomatic(...$data): CollectStructureModel {
		return $this->where('automatic', ...$data);
	}

	public function whereExcluded(...$data): CollectStructureModel {
		return $this->where('excluded', ...$data);
	}

	public function whereCreatedAt(...$data): CollectStructureModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class CollectStructureCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CollectStructure {

		$e = new CollectStructure();

		if(empty($id)) {
			CollectStructure::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CollectStructure::getSelection();
		}

		if(CollectStructure::model()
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
			$properties = CollectStructure::getSelection();
		}

		if($sort !== NULL) {
			CollectStructure::model()->sort($sort);
		}

		return CollectStructure::model()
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

	public static function getNewElement(array $properties = []): CollectStructure {

		return new CollectStructure($properties);

	}

	public static function create(CollectStructure $e): void {

		CollectStructure::model()->insert($e);

	}

	public static function update(CollectStructure $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CollectStructure::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CollectStructure $e, array $properties): void {

		self::$affected = CollectStructure::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CollectStructure $e): void {

		$e->expects(['id']);

		self::$affected = CollectStructure::model()->delete($e);

	}

}


class CollectStructurePage extends \ModulePage {

	protected string $module = 'quotation\CollectStructure';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CollectStructureLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CollectStructureLib::getPropertiesUpdate()
		);
	}

}
?>