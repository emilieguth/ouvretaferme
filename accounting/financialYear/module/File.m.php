<?php
namespace financialYear;

abstract class FileElement extends \Element {

	use \FilterElement;

	private static ?FileModel $model = NULL;

	public static function getSelection(): array {
		return File::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): FileModel {
		if(self::$model === NULL) {
			self::$model = new FileModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('File::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class FileModel extends \ModuleModel {

	protected string $module = 'financialYear\File';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearFile';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'type' => ['text8', 'cast' => 'string'],
			'reference' => ['text8', 'cast' => 'string'],
			'name' => ['text8', 'cast' => 'string'],
			'content' => ['binary32', 'cast' => 'binary'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'type', 'reference', 'name', 'content', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['financialYear', 'type', 'reference']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'reference' :
				return "''";

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): FileModel {
		return parent::select(...$fields);
	}

	public function where(...$data): FileModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): FileModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): FileModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereType(...$data): FileModel {
		return $this->where('type', ...$data);
	}

	public function whereReference(...$data): FileModel {
		return $this->where('reference', ...$data);
	}

	public function whereName(...$data): FileModel {
		return $this->where('name', ...$data);
	}

	public function whereContent(...$data): FileModel {
		return $this->where('content', ...$data);
	}

	public function whereCreatedAt(...$data): FileModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): FileModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class FileCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): File {

		$e = new File();

		if(empty($id)) {
			File::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = File::getSelection();
		}

		if(File::model()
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
			$properties = File::getSelection();
		}

		if($sort !== NULL) {
			File::model()->sort($sort);
		}

		return File::model()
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

	public static function getNewElement(array $properties = []): File {

		return new File($properties);

	}

	public static function create(File $e): void {

		File::model()->insert($e);

	}

	public static function update(File $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = File::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, File $e, array $properties): void {

		self::$affected = File::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(File $e): void {

		$e->expects(['id']);

		self::$affected = File::model()->delete($e);

	}

}


class FilePage extends \ModulePage {

	protected string $module = 'financialYear\File';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? FileLib::getPropertiesCreate(),
		   $propertiesUpdate ?? FileLib::getPropertiesUpdate()
		);
	}

}
?>