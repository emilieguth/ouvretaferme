<?php
namespace reference;

abstract class PlantVarietyElement extends \Element {

	use \FilterElement;

	private static ?PlantVarietyModel $model = NULL;

	public static function getSelection(): array {
		return PlantVariety::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PlantVarietyModel {
		if(self::$model === NULL) {
			self::$model = new PlantVarietyModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('PlantVariety::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PlantVarietyModel extends \ModuleModel {

	protected string $module = 'reference\PlantVariety';
	protected string $package = 'reference';
	protected string $table = 'referencePlantVariety';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => 50, 'collate' => 'general', 'cast' => 'string'],
			'fqn' => ['fqn', 'cast' => 'string'],
			'plant' => ['element32', 'reference\Plant', 'cast' => 'element'],
			'tags' => ['json', 'cast' => 'array'],
			'structures' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'createdAt' => ['date', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'fqn', 'plant', 'tags', 'structures', 'createdAt'
		]);

		$this->propertiesToModule += [
			'plant' => 'reference\Plant',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['fqn']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['plant', 'name']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'tags' :
				return [];

			case 'structures' :
				return 0;

			case 'createdAt' :
				return new \Sql('CURDATE()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'tags' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'tags' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): PlantVarietyModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PlantVarietyModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PlantVarietyModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): PlantVarietyModel {
		return $this->where('name', ...$data);
	}

	public function whereFqn(...$data): PlantVarietyModel {
		return $this->where('fqn', ...$data);
	}

	public function wherePlant(...$data): PlantVarietyModel {
		return $this->where('plant', ...$data);
	}

	public function whereTags(...$data): PlantVarietyModel {
		return $this->where('tags', ...$data);
	}

	public function whereStructures(...$data): PlantVarietyModel {
		return $this->where('structures', ...$data);
	}

	public function whereCreatedAt(...$data): PlantVarietyModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class PlantVarietyCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): PlantVariety {

		$e = new PlantVariety();

		if(empty($id)) {
			PlantVariety::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PlantVariety::getSelection();
		}

		if(PlantVariety::model()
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
			$properties = PlantVariety::getSelection();
		}

		if($sort !== NULL) {
			PlantVariety::model()->sort($sort);
		}

		return PlantVariety::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getByFqn(string $fqn, array $properties = []): PlantVariety {

		$e = new PlantVariety();

		if(empty($fqn)) {
			PlantVariety::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PlantVariety::getSelection();
		}

		if(PlantVariety::model()
			->select($properties)
			->whereFqn($fqn)
			->get($e) === FALSE) {
				$e->setGhost($fqn);
		}

		return $e;

	}

	public static function getByFqns(array $fqns, array $properties = []): \Collection {

		if(empty($fqns)) {
			PlantVariety::model()->reset();
			return new \Collection();
		}

		if($properties === []) {
			$properties = PlantVariety::getSelection();
		}

		return PlantVariety::model()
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

	public static function getNewElement(array $properties = []): PlantVariety {

		return new PlantVariety($properties);

	}

	public static function create(PlantVariety $e): void {

		PlantVariety::model()->insert($e);

	}

	public static function update(PlantVariety $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = PlantVariety::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, PlantVariety $e, array $properties): void {

		self::$affected = PlantVariety::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(PlantVariety $e): void {

		$e->expects(['id']);

		self::$affected = PlantVariety::model()->delete($e);

	}

}


class PlantVarietyPage extends \ModulePage {

	protected string $module = 'reference\PlantVariety';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PlantVarietyLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PlantVarietyLib::getPropertiesUpdate()
		);
	}

}
?>