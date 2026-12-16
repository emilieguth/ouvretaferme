<?php
namespace quotation;

abstract class CollectSectorElement extends \Element {

	use \FilterElement;

	private static ?CollectSectorModel $model = NULL;

	public static function getSelection(): array {
		return CollectSector::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CollectSectorModel {
		if(self::$model === NULL) {
			self::$model = new CollectSectorModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CollectSector::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CollectSectorModel extends \ModuleModel {

	protected string $module = 'quotation\CollectSector';
	protected string $package = 'quotation';
	protected string $table = 'quotationCollectSector';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'collect' => ['element32', 'quotation\Collect', 'cast' => 'element'],
			'sector' => ['element32', 'quotation\Sector', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'collect', 'sector', 'createdAt'
		]);

		$this->propertiesToModule += [
			'collect' => 'quotation\Collect',
			'sector' => 'quotation\Sector',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['sector']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['collect', 'sector']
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

	public function select(...$fields): CollectSectorModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CollectSectorModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CollectSectorModel {
		return $this->where('id', ...$data);
	}

	public function whereCollect(...$data): CollectSectorModel {
		return $this->where('collect', ...$data);
	}

	public function whereSector(...$data): CollectSectorModel {
		return $this->where('sector', ...$data);
	}

	public function whereCreatedAt(...$data): CollectSectorModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class CollectSectorCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CollectSector {

		$e = new CollectSector();

		if(empty($id)) {
			CollectSector::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CollectSector::getSelection();
		}

		if(CollectSector::model()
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
			$properties = CollectSector::getSelection();
		}

		if($sort !== NULL) {
			CollectSector::model()->sort($sort);
		}

		return CollectSector::model()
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

	public static function getNewElement(array $properties = []): CollectSector {

		return new CollectSector($properties);

	}

	public static function create(CollectSector $e): void {

		CollectSector::model()->insert($e);

	}

	public static function update(CollectSector $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CollectSector::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CollectSector $e, array $properties): void {

		self::$affected = CollectSector::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CollectSector $e): void {

		$e->expects(['id']);

		self::$affected = CollectSector::model()->delete($e);

	}

}


class CollectSectorPage extends \ModulePage {

	protected string $module = 'quotation\CollectSector';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CollectSectorLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CollectSectorLib::getPropertiesUpdate()
		);
	}

}
?>