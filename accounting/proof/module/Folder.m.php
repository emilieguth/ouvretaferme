<?php
namespace proof;

abstract class FolderElement extends \Element {

	use \FilterElement;

	private static ?FolderModel $model = NULL;

	public static function getSelection(): array {
		return Folder::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): FolderModel {
		if(self::$model === NULL) {
			self::$model = new FolderModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Folder::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class FolderModel extends \ModuleModel {

	protected string $module = 'proof\Folder';
	protected string $package = 'proof';
	protected string $table = 'proofFolder';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => 50, 'collate' => 'general', 'unique' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['name']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): FolderModel {
		return parent::select(...$fields);
	}

	public function where(...$data): FolderModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): FolderModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): FolderModel {
		return $this->where('name', ...$data);
	}

	public function whereCreatedAt(...$data): FolderModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): FolderModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class FolderCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Folder {

		$e = new Folder();

		if(empty($id)) {
			Folder::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Folder::getSelection();
		}

		if(Folder::model()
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
			$properties = Folder::getSelection();
		}

		if($sort !== NULL) {
			Folder::model()->sort($sort);
		}

		return Folder::model()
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

	public static function getNewElement(array $properties = []): Folder {

		return new Folder($properties);

	}

	public static function create(Folder $e): void {

		Folder::model()->insert($e);

	}

	public static function update(Folder $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Folder::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Folder $e, array $properties): void {

		self::$affected = Folder::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Folder $e): void {

		$e->expects(['id']);

		self::$affected = Folder::model()->delete($e);

	}

}


class FolderPage extends \ModulePage {

	protected string $module = 'proof\Folder';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? FolderLib::getPropertiesCreate(),
		   $propertiesUpdate ?? FolderLib::getPropertiesUpdate()
		);
	}

}
?>