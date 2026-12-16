<?php
namespace reference;

abstract class PlantTagElement extends \Element {

	use \FilterElement;

	private static ?PlantTagModel $model = NULL;

	const VEGETABLE = 'vegetable';
	const FRUIT = 'fruit';
	const SMALL_FRUIT = 'small-fruit';
	const FLOWER = 'flower';
	const AROMATIC = 'aromatic';
	const MUSHROOM = 'mushroom';
	const FIELD = 'field';

	public static function getSelection(): array {
		return PlantTag::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PlantTagModel {
		if(self::$model === NULL) {
			self::$model = new PlantTagModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('PlantTag::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PlantTagModel extends \ModuleModel {

	protected string $module = 'reference\PlantTag';
	protected string $package = 'reference';
	protected string $table = 'referencePlantTag';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'fqn' => ['fqn', 'unique' => TRUE, 'cast' => 'string'],
			'usage' => ['enum', [\reference\PlantTag::VEGETABLE, \reference\PlantTag::FRUIT, \reference\PlantTag::SMALL_FRUIT, \reference\PlantTag::FLOWER, \reference\PlantTag::AROMATIC, \reference\PlantTag::MUSHROOM, \reference\PlantTag::FIELD], 'cast' => 'enum'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'fqn', 'usage', 'name'
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['fqn']
		]);

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'usage' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): PlantTagModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PlantTagModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PlantTagModel {
		return $this->where('id', ...$data);
	}

	public function whereFqn(...$data): PlantTagModel {
		return $this->where('fqn', ...$data);
	}

	public function whereUsage(...$data): PlantTagModel {
		return $this->where('usage', ...$data);
	}

	public function whereName(...$data): PlantTagModel {
		return $this->where('name', ...$data);
	}


}


abstract class PlantTagCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): PlantTag {

		$e = new PlantTag();

		if(empty($id)) {
			PlantTag::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PlantTag::getSelection();
		}

		if(PlantTag::model()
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
			$properties = PlantTag::getSelection();
		}

		if($sort !== NULL) {
			PlantTag::model()->sort($sort);
		}

		return PlantTag::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getByFqn(string $fqn, array $properties = []): PlantTag {

		$e = new PlantTag();

		if(empty($fqn)) {
			PlantTag::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PlantTag::getSelection();
		}

		if(PlantTag::model()
			->select($properties)
			->whereFqn($fqn)
			->get($e) === FALSE) {
				$e->setGhost($fqn);
		}

		return $e;

	}

	public static function getByFqns(array $fqns, array $properties = []): \Collection {

		if(empty($fqns)) {
			PlantTag::model()->reset();
			return new \Collection();
		}

		if($properties === []) {
			$properties = PlantTag::getSelection();
		}

		return PlantTag::model()
			->select($properties)
			->whereFqn('IN', $fqns)
			->getCollection(NULL, NULL, 'fqn');

	}

	public static function getCache(mixed $key, \Closure $callback): mixed {
		self::$cache[$key] ??= $callback();
		return self::$cache[$key];
	}

	public static function getAffected(): ?int {
		return self::$affected;
	}

	public static function getNewElement(array $properties = []): PlantTag {

		return new PlantTag($properties);

	}

	public static function create(PlantTag $e): void {

		PlantTag::model()->insert($e);

	}

	public static function update(PlantTag $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = PlantTag::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, PlantTag $e, array $properties): void {

		self::$affected = PlantTag::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(PlantTag $e): void {

		$e->expects(['id']);

		self::$affected = PlantTag::model()->delete($e);

	}

}


class PlantTagPage extends \ModulePage {

	protected string $module = 'reference\PlantTag';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PlantTagLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PlantTagLib::getPropertiesUpdate()
		);
	}

}
?>