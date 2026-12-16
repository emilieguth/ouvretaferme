<?php
namespace taxReturn;

abstract class EntryElement extends \Element {

	use \FilterElement;

	private static ?EntryModel $model = NULL;

	public static function getSelection(): array {
		return Entry::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): EntryModel {
		if(self::$model === NULL) {
			self::$model = new EntryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Entry::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class EntryModel extends \ModuleModel {

	protected string $module = 'taxReturn\Entry';
	protected string $package = 'taxReturn';
	protected string $table = 'taxReturnEntry';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'code' => ['text8', 'min' => 1, 'max' => 20, 'cast' => 'string'],
			'key' => ['text8', 'min' => 1, 'max' => 20, 'null' => TRUE, 'cast' => 'string'],
			'associate' => ['element32', 'taxReturn\Associate', 'null' => TRUE, 'cast' => 'element'],
			'label' => ['text8', 'min' => 1, 'max' => 200, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'value' => ['int32', 'null' => TRUE, 'cast' => 'int'],
			'workforce' => ['decimal', 'digits' => 6, 'decimal' => 2, 'min' => 0, 'max' => 9999.99, 'null' => TRUE, 'cast' => 'float'],
			'text' => ['text8', 'min' => 1, 'max' => 255, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'computed' => ['int32', 'null' => TRUE, 'cast' => 'int'],
			'computedText' => ['text8', 'min' => 1, 'max' => 255, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'updatedBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'code', 'key', 'associate', 'label', 'value', 'workforce', 'text', 'computed', 'computedText', 'createdAt', 'createdBy', 'updatedAt', 'updatedBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'associate' => 'taxReturn\Associate',
			'createdBy' => 'user\User',
			'updatedBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['financialYear', 'associate']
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

			case 'updatedBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): EntryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): EntryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): EntryModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): EntryModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereCode(...$data): EntryModel {
		return $this->where('code', ...$data);
	}

	public function whereKey(...$data): EntryModel {
		return $this->where('key', ...$data);
	}

	public function whereAssociate(...$data): EntryModel {
		return $this->where('associate', ...$data);
	}

	public function whereLabel(...$data): EntryModel {
		return $this->where('label', ...$data);
	}

	public function whereValue(...$data): EntryModel {
		return $this->where('value', ...$data);
	}

	public function whereWorkforce(...$data): EntryModel {
		return $this->where('workforce', ...$data);
	}

	public function whereText(...$data): EntryModel {
		return $this->where('text', ...$data);
	}

	public function whereComputed(...$data): EntryModel {
		return $this->where('computed', ...$data);
	}

	public function whereComputedText(...$data): EntryModel {
		return $this->where('computedText', ...$data);
	}

	public function whereCreatedAt(...$data): EntryModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): EntryModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereUpdatedAt(...$data): EntryModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereUpdatedBy(...$data): EntryModel {
		return $this->where('updatedBy', ...$data);
	}


}


abstract class EntryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Entry {

		$e = new Entry();

		if(empty($id)) {
			Entry::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Entry::getSelection();
		}

		if(Entry::model()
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
			$properties = Entry::getSelection();
		}

		if($sort !== NULL) {
			Entry::model()->sort($sort);
		}

		return Entry::model()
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

	public static function getNewElement(array $properties = []): Entry {

		return new Entry($properties);

	}

	public static function create(Entry $e): void {

		Entry::model()->insert($e);

	}

	public static function update(Entry $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Entry::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Entry $e, array $properties): void {

		self::$affected = Entry::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Entry $e): void {

		$e->expects(['id']);

		self::$affected = Entry::model()->delete($e);

	}

}


class EntryPage extends \ModulePage {

	protected string $module = 'taxReturn\Entry';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? EntryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? EntryLib::getPropertiesUpdate()
		);
	}

}
?>