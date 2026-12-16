<?php
namespace reference;

abstract class MapDecorUploadElement extends \Element {

	use \FilterElement;

	private static ?MapDecorUploadModel $model = NULL;

	const WAITING = 'waiting';
	const EXAMINED = 'examined';

	public static function getSelection(): array {
		return MapDecorUpload::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MapDecorUploadModel {
		if(self::$model === NULL) {
			self::$model = new MapDecorUploadModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('MapDecorUpload::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MapDecorUploadModel extends \ModuleModel {

	protected string $module = 'reference\MapDecorUpload';
	protected string $package = 'reference';
	protected string $table = 'referenceMapDecorUpload';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'upload' => ['element32', 'map\DecorUpload', 'cast' => 'element'],
			'shared' => ['bool', 'cast' => 'bool'],
			'status' => ['enum', [\reference\MapDecorUpload::WAITING, \reference\MapDecorUpload::EXAMINED], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'examinedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'upload', 'shared', 'status', 'createdAt', 'examinedAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'upload' => 'map\DecorUpload',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['status']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure', 'upload']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'shared' :
				return FALSE;

			case 'status' :
				return MapDecorUpload::WAITING;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): MapDecorUploadModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MapDecorUploadModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MapDecorUploadModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): MapDecorUploadModel {
		return $this->where('structure', ...$data);
	}

	public function whereUpload(...$data): MapDecorUploadModel {
		return $this->where('upload', ...$data);
	}

	public function whereShared(...$data): MapDecorUploadModel {
		return $this->where('shared', ...$data);
	}

	public function whereStatus(...$data): MapDecorUploadModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): MapDecorUploadModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereExaminedAt(...$data): MapDecorUploadModel {
		return $this->where('examinedAt', ...$data);
	}


}


abstract class MapDecorUploadCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): MapDecorUpload {

		$e = new MapDecorUpload();

		if(empty($id)) {
			MapDecorUpload::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = MapDecorUpload::getSelection();
		}

		if(MapDecorUpload::model()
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
			$properties = MapDecorUpload::getSelection();
		}

		if($sort !== NULL) {
			MapDecorUpload::model()->sort($sort);
		}

		return MapDecorUpload::model()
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

	public static function getNewElement(array $properties = []): MapDecorUpload {

		return new MapDecorUpload($properties);

	}

	public static function create(MapDecorUpload $e): void {

		MapDecorUpload::model()->insert($e);

	}

	public static function update(MapDecorUpload $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = MapDecorUpload::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, MapDecorUpload $e, array $properties): void {

		self::$affected = MapDecorUpload::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(MapDecorUpload $e): void {

		$e->expects(['id']);

		self::$affected = MapDecorUpload::model()->delete($e);

	}

}


class MapDecorUploadPage extends \ModulePage {

	protected string $module = 'reference\MapDecorUpload';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MapDecorUploadLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MapDecorUploadLib::getPropertiesUpdate()
		);
	}

}
?>