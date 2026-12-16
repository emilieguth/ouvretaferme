<?php
namespace quotation;

abstract class SectorElement extends \Element {

	use \FilterElement;

	private static ?SectorModel $model = NULL;

	const VEGETABLE = 'vegetable';
	const FRUIT = 'fruit';
	const SMALL_FRUIT = 'small-fruit';
	const AROMATIC = 'aromatic';
	const NURSERY = 'nursery';
	const MUSHROOM = 'mushroom';

	public static function getSelection(): array {
		return Sector::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SectorModel {
		if(self::$model === NULL) {
			self::$model = new SectorModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Sector::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SectorModel extends \ModuleModel {

	protected string $module = 'quotation\Sector';
	protected string $package = 'quotation';
	protected string $table = 'quotationSector';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'sector' => ['enum', [\quotation\Sector::VEGETABLE, \quotation\Sector::FRUIT, \quotation\Sector::SMALL_FRUIT, \quotation\Sector::AROMATIC, \quotation\Sector::NURSERY, \quotation\Sector::MUSHROOM], 'null' => TRUE, 'unique' => TRUE, 'cast' => 'enum'],
			'name' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'cast' => 'string'],
			'production' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'position' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'sector', 'name', 'production', 'position', 'createdAt'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['community']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['sector'],
			['community', 'name']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'position' :
				return 0;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'sector' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): SectorModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SectorModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SectorModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): SectorModel {
		return $this->where('community', ...$data);
	}

	public function whereSector(...$data): SectorModel {
		return $this->where('sector', ...$data);
	}

	public function whereName(...$data): SectorModel {
		return $this->where('name', ...$data);
	}

	public function whereProduction(...$data): SectorModel {
		return $this->where('production', ...$data);
	}

	public function wherePosition(...$data): SectorModel {
		return $this->where('position', ...$data);
	}

	public function whereCreatedAt(...$data): SectorModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class SectorCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Sector {

		$e = new Sector();

		if(empty($id)) {
			Sector::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Sector::getSelection();
		}

		if(Sector::model()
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
			$properties = Sector::getSelection();
		}

		if($sort !== NULL) {
			Sector::model()->sort($sort);
		}

		return Sector::model()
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

	public static function getNewElement(array $properties = []): Sector {

		return new Sector($properties);

	}

	public static function create(Sector $e): void {

		Sector::model()->insert($e);

	}

	public static function update(Sector $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Sector::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Sector $e, array $properties): void {

		self::$affected = Sector::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Sector $e): void {

		$e->expects(['id']);

		self::$affected = Sector::model()->delete($e);

	}

}


class SectorPage extends \ModulePage {

	protected string $module = 'quotation\Sector';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SectorLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SectorLib::getPropertiesUpdate()
		);
	}

}
?>