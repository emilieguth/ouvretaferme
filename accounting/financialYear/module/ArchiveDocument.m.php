<?php
namespace financialYear;

abstract class ArchiveDocumentElement extends \Element {

	use \FilterElement;

	private static ?ArchiveDocumentModel $model = NULL;

	public static function getSelection(): array {
		return ArchiveDocument::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ArchiveDocumentModel {
		if(self::$model === NULL) {
			self::$model = new ArchiveDocumentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ArchiveDocument::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ArchiveDocumentModel extends \ModuleModel {

	protected string $module = 'financialYear\ArchiveDocument';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearArchiveDocument';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'archive' => ['element32', 'financialYear\Archive', 'cast' => 'element'],
			'sha256' => ['textFixed', 'min' => 64, 'max' => 64, 'cast' => 'string'],
			'type' => ['text8', 'cast' => 'string'],
			'csv' => ['text24', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'archive', 'sha256', 'type', 'csv'
		]);

		$this->propertiesToModule += [
			'archive' => 'financialYear\Archive',
		];

	}

	public function select(...$fields): ArchiveDocumentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ArchiveDocumentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ArchiveDocumentModel {
		return $this->where('id', ...$data);
	}

	public function whereArchive(...$data): ArchiveDocumentModel {
		return $this->where('archive', ...$data);
	}

	public function whereSha256(...$data): ArchiveDocumentModel {
		return $this->where('sha256', ...$data);
	}

	public function whereType(...$data): ArchiveDocumentModel {
		return $this->where('type', ...$data);
	}

	public function whereCsv(...$data): ArchiveDocumentModel {
		return $this->where('csv', ...$data);
	}


}


abstract class ArchiveDocumentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ArchiveDocument {

		$e = new ArchiveDocument();

		if(empty($id)) {
			ArchiveDocument::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ArchiveDocument::getSelection();
		}

		if(ArchiveDocument::model()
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
			$properties = ArchiveDocument::getSelection();
		}

		if($sort !== NULL) {
			ArchiveDocument::model()->sort($sort);
		}

		return ArchiveDocument::model()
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

	public static function getNewElement(array $properties = []): ArchiveDocument {

		return new ArchiveDocument($properties);

	}

	public static function create(ArchiveDocument $e): void {

		ArchiveDocument::model()->insert($e);

	}

	public static function update(ArchiveDocument $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ArchiveDocument::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ArchiveDocument $e, array $properties): void {

		self::$affected = ArchiveDocument::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ArchiveDocument $e): void {

		$e->expects(['id']);

		self::$affected = ArchiveDocument::model()->delete($e);

	}

}


class ArchiveDocumentPage extends \ModulePage {

	protected string $module = 'financialYear\ArchiveDocument';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ArchiveDocumentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ArchiveDocumentLib::getPropertiesUpdate()
		);
	}

}
?>