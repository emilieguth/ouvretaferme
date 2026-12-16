<?php
namespace external;

abstract class MappingElement extends \Element {

	use \FilterElement;

	private static ?MappingModel $model = NULL;

	public static function getSelection(): array {
		return Mapping::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MappingModel {
		if(self::$model === NULL) {
			self::$model = new MappingModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Mapping::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MappingModel extends \ModuleModel {

	protected string $module = 'external\Mapping';
	protected string $package = 'external';
	protected string $table = 'externalMapping';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'number' => ['text8', 'min' => 0, 'max' => 20, 'cast' => 'string'],
			'label' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'product' => ['element32', 'product\Product', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'number', 'label', 'product', 'createdAt', 'createdBy', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'product' => 'product\Product',
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['label', 'number']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): MappingModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MappingModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MappingModel {
		return $this->where('id', ...$data);
	}

	public function whereNumber(...$data): MappingModel {
		return $this->where('number', ...$data);
	}

	public function whereLabel(...$data): MappingModel {
		return $this->where('label', ...$data);
	}

	public function whereProduct(...$data): MappingModel {
		return $this->where('product', ...$data);
	}

	public function whereCreatedAt(...$data): MappingModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): MappingModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereUpdatedAt(...$data): MappingModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class MappingCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Mapping {

		$e = new Mapping();

		if(empty($id)) {
			Mapping::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Mapping::getSelection();
		}

		if(Mapping::model()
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
			$properties = Mapping::getSelection();
		}

		if($sort !== NULL) {
			Mapping::model()->sort($sort);
		}

		return Mapping::model()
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

	public static function getNewElement(array $properties = []): Mapping {

		return new Mapping($properties);

	}

	public static function create(Mapping $e): void {

		Mapping::model()->insert($e);

	}

	public static function update(Mapping $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Mapping::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Mapping $e, array $properties): void {

		self::$affected = Mapping::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Mapping $e): void {

		$e->expects(['id']);

		self::$affected = Mapping::model()->delete($e);

	}

}


class MappingPage extends \ModulePage {

	protected string $module = 'external\Mapping';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MappingLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MappingLib::getPropertiesUpdate()
		);
	}

}
?>