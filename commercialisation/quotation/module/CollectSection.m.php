<?php
namespace quotation;

abstract class CollectSectionElement extends \Element {

	use \FilterElement;

	private static ?CollectSectionModel $model = NULL;

	public static function getSelection(): array {
		return CollectSection::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CollectSectionModel {
		if(self::$model === NULL) {
			self::$model = new CollectSectionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CollectSection::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CollectSectionModel extends \ModuleModel {

	protected string $module = 'quotation\CollectSection';
	protected string $package = 'quotation';
	protected string $table = 'quotationCollectSection';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'collect' => ['element32', 'quotation\Collect', 'cast' => 'element'],
			'section' => ['element32', 'structure\Section', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'collect', 'section', 'createdAt'
		]);

		$this->propertiesToModule += [
			'collect' => 'quotation\Collect',
			'section' => 'structure\Section',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['section']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['collect', 'section']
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

	public function select(...$fields): CollectSectionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CollectSectionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CollectSectionModel {
		return $this->where('id', ...$data);
	}

	public function whereCollect(...$data): CollectSectionModel {
		return $this->where('collect', ...$data);
	}

	public function whereSection(...$data): CollectSectionModel {
		return $this->where('section', ...$data);
	}

	public function whereCreatedAt(...$data): CollectSectionModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class CollectSectionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CollectSection {

		$e = new CollectSection();

		if(empty($id)) {
			CollectSection::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CollectSection::getSelection();
		}

		if(CollectSection::model()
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
			$properties = CollectSection::getSelection();
		}

		if($sort !== NULL) {
			CollectSection::model()->sort($sort);
		}

		return CollectSection::model()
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

	public static function getNewElement(array $properties = []): CollectSection {

		return new CollectSection($properties);

	}

	public static function create(CollectSection $e): void {

		CollectSection::model()->insert($e);

	}

	public static function update(CollectSection $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CollectSection::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CollectSection $e, array $properties): void {

		self::$affected = CollectSection::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CollectSection $e): void {

		$e->expects(['id']);

		self::$affected = CollectSection::model()->delete($e);

	}

}


class CollectSectionPage extends \ModulePage {

	protected string $module = 'quotation\CollectSection';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CollectSectionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CollectSectionLib::getPropertiesUpdate()
		);
	}

}
?>