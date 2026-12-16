<?php
namespace financialYear;

abstract class DocumentElement extends \Element {

	use \FilterElement;

	private static ?DocumentModel $model = NULL;

	const WAITING = 'waiting';
	const NOW = 'now';
	const PROCESSING = 'processing';
	const FAIL = 'fail';
	const SUCCESS = 'success';

	public static function getSelection(): array {
		return Document::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DocumentModel {
		if(self::$model === NULL) {
			self::$model = new DocumentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Document::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DocumentModel extends \ModuleModel {

	protected string $module = 'financialYear\Document';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearDocument';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'type' => ['text8', 'cast' => 'string'],
			'generation' => ['enum', [\financialYear\Document::WAITING, \financialYear\Document::NOW, \financialYear\Document::PROCESSING, \financialYear\Document::FAIL, \financialYear\Document::SUCCESS], 'null' => TRUE, 'cast' => 'enum'],
			'generationAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'content' => ['element32', 'financialYear\PdfContent', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'financialYear', 'type', 'generation', 'generationAt', 'content', 'createdAt'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'content' => 'financialYear\PdfContent',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['financialYear', 'type']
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

			case 'generation' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): DocumentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DocumentModel {
		return parent::where(...$data);
	}

	public function whereFinancialYear(...$data): DocumentModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereType(...$data): DocumentModel {
		return $this->where('type', ...$data);
	}

	public function whereGeneration(...$data): DocumentModel {
		return $this->where('generation', ...$data);
	}

	public function whereGenerationAt(...$data): DocumentModel {
		return $this->where('generationAt', ...$data);
	}

	public function whereContent(...$data): DocumentModel {
		return $this->where('content', ...$data);
	}

	public function whereCreatedAt(...$data): DocumentModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class DocumentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Document {

		$e = new Document();

		if(empty($id)) {
			Document::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Document::getSelection();
		}

		if(Document::model()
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
			$properties = Document::getSelection();
		}

		if($sort !== NULL) {
			Document::model()->sort($sort);
		}

		return Document::model()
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

	public static function getNewElement(array $properties = []): Document {

		return new Document($properties);

	}

	public static function create(Document $e): void {

		Document::model()->insert($e);

	}

	public static function update(Document $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Document::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Document $e, array $properties): void {

		self::$affected = Document::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Document $e): void {

		$e->expects(['id']);

		self::$affected = Document::model()->delete($e);

	}

}


class DocumentPage extends \ModulePage {

	protected string $module = 'financialYear\Document';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DocumentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DocumentLib::getPropertiesUpdate()
		);
	}

}
?>