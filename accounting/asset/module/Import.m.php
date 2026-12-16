<?php
namespace asset;

abstract class ImportElement extends \Element {

	use \FilterElement;

	private static ?ImportModel $model = NULL;

	public static function getSelection(): array {
		return Import::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ImportModel {
		if(self::$model === NULL) {
			self::$model = new ImportModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Import::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ImportModel extends \ModuleModel {

	protected string $module = 'asset\Import';
	protected string $package = 'asset';
	protected string $table = 'assetImport';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'name' => ['text8', 'cast' => 'string'],
			'content' => ['binary32', 'cast' => 'binary'],
			'assets' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'name', 'content', 'assets', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'createdBy' => 'user\User',
		];

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'assets' :
				return 0;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): ImportModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ImportModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ImportModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): ImportModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereName(...$data): ImportModel {
		return $this->where('name', ...$data);
	}

	public function whereContent(...$data): ImportModel {
		return $this->where('content', ...$data);
	}

	public function whereAssets(...$data): ImportModel {
		return $this->where('assets', ...$data);
	}

	public function whereCreatedAt(...$data): ImportModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ImportModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ImportCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Import {

		$e = new Import();

		if(empty($id)) {
			Import::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Import::getSelection();
		}

		if(Import::model()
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
			$properties = Import::getSelection();
		}

		if($sort !== NULL) {
			Import::model()->sort($sort);
		}

		return Import::model()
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

	public static function getNewElement(array $properties = []): Import {

		return new Import($properties);

	}

	public static function create(Import $e): void {

		Import::model()->insert($e);

	}

	public static function update(Import $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Import::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Import $e, array $properties): void {

		self::$affected = Import::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Import $e): void {

		$e->expects(['id']);

		self::$affected = Import::model()->delete($e);

	}

}


class ImportPage extends \ModulePage {

	protected string $module = 'asset\Import';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ImportLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ImportLib::getPropertiesUpdate()
		);
	}

}
?>