<?php
namespace reference;

abstract class PlantCriterionElement extends \Element {

	use \FilterElement;

	private static ?PlantCriterionModel $model = NULL;

	const PRODUCTION = 'production';
	const RESISTANCE = 'resistance';
	const WORK = 'work';
	const QUALITY = 'quality';

	const ACTIVE = 'active';
	const INACTIVE = 'inactive';

	public static function getSelection(): array {
		return PlantCriterion::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PlantCriterionModel {
		if(self::$model === NULL) {
			self::$model = new PlantCriterionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('PlantCriterion::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PlantCriterionModel extends \ModuleModel {

	protected string $module = 'reference\PlantCriterion';
	protected string $package = 'reference';
	protected string $table = 'referencePlantCriterion';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => 50, 'collate' => 'general', 'unique' => TRUE, 'cast' => 'string'],
			'type' => ['enum', [\reference\PlantCriterion::PRODUCTION, \reference\PlantCriterion::RESISTANCE, \reference\PlantCriterion::WORK, \reference\PlantCriterion::QUALITY], 'cast' => 'enum'],
			'status' => ['enum', [\reference\PlantCriterion::ACTIVE, \reference\PlantCriterion::INACTIVE], 'cast' => 'enum'],
			'createdAt' => ['date', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'type', 'status', 'createdAt'
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['name']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return PlantCriterion::ACTIVE;

			case 'createdAt' :
				return new \Sql('CURDATE()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): PlantCriterionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PlantCriterionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PlantCriterionModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): PlantCriterionModel {
		return $this->where('name', ...$data);
	}

	public function whereType(...$data): PlantCriterionModel {
		return $this->where('type', ...$data);
	}

	public function whereStatus(...$data): PlantCriterionModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): PlantCriterionModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class PlantCriterionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): PlantCriterion {

		$e = new PlantCriterion();

		if(empty($id)) {
			PlantCriterion::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PlantCriterion::getSelection();
		}

		if(PlantCriterion::model()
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
			$properties = PlantCriterion::getSelection();
		}

		if($sort !== NULL) {
			PlantCriterion::model()->sort($sort);
		}

		return PlantCriterion::model()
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

	public static function getNewElement(array $properties = []): PlantCriterion {

		return new PlantCriterion($properties);

	}

	public static function create(PlantCriterion $e): void {

		PlantCriterion::model()->insert($e);

	}

	public static function update(PlantCriterion $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = PlantCriterion::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, PlantCriterion $e, array $properties): void {

		self::$affected = PlantCriterion::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(PlantCriterion $e): void {

		$e->expects(['id']);

		self::$affected = PlantCriterion::model()->delete($e);

	}

}


class PlantCriterionPage extends \ModulePage {

	protected string $module = 'reference\PlantCriterion';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PlantCriterionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PlantCriterionLib::getPropertiesUpdate()
		);
	}

}
?>