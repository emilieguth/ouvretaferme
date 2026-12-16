<?php
namespace help;

abstract class FileElement extends \Element {

	use \FilterElement;

	private static ?FileModel $model = NULL;

	const ASSET = 'asset';
	const GRANT = 'grant';
	const FEC = 'fec';
	const FINANCIAL_STATEMENTS = 'financial-statements';
	const ACCOUNTING = 'accounting';
	const OTHER = 'other';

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

	protected string $module = 'help\File';
	protected string $package = 'help';
	protected string $table = 'helpFile';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'accountingHelp' => ['element32', 'company\AccountingHelp', 'cast' => 'element'],
			'year' => ['element32', 'help\Year', 'null' => TRUE, 'cast' => 'element'],
			'message' => ['element32', 'help\Message', 'null' => TRUE, 'cast' => 'element'],
			'copyOf' => ['element32', 'help\File', 'null' => TRUE, 'cast' => 'element'],
			'type' => ['enum', [\help\File::ASSET, \help\File::GRANT, \help\File::FEC, \help\File::FINANCIAL_STATEMENTS, \help\File::ACCOUNTING, \help\File::OTHER], 'cast' => 'enum'],
			'name' => ['text8', 'cast' => 'string'],
			'content' => ['binary32', 'cast' => 'binary'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'accountingHelp', 'year', 'message', 'copyOf', 'type', 'name', 'content', 'createdAt'
		]);

		$this->propertiesToModule += [
			'accountingHelp' => 'company\AccountingHelp',
			'year' => 'help\Year',
			'message' => 'help\Message',
			'copyOf' => 'help\File',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['accountingHelp', 'type'],
			['copyOf'],
			['message'],
			['year']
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

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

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

	public function whereAccountingHelp(...$data): FileModel {
		return $this->where('accountingHelp', ...$data);
	}

	public function whereYear(...$data): FileModel {
		return $this->where('year', ...$data);
	}

	public function whereMessage(...$data): FileModel {
		return $this->where('message', ...$data);
	}

	public function whereCopyOf(...$data): FileModel {
		return $this->where('copyOf', ...$data);
	}

	public function whereType(...$data): FileModel {
		return $this->where('type', ...$data);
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

	protected string $module = 'help\File';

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