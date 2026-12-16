<?php
namespace journal;

abstract class PatternElement extends \Element {

	use \FilterElement;

	private static ?PatternModel $model = NULL;

	const ACTIVE = 'active';
	const INACTIVE = 'inactive';

	public static function getSelection(): array {
		return Pattern::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PatternModel {
		if(self::$model === NULL) {
			self::$model = new PatternModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Pattern::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PatternModel extends \ModuleModel {

	protected string $module = 'journal\Pattern';
	protected string $package = 'journal';
	protected string $table = 'journalPattern';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'document' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'privateShare' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0.01, 'max' => 100, 'null' => TRUE, 'cast' => 'float'],
			'privateAccountNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'privateAccountLabel' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'used' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'isDefault' => ['bool', 'cast' => 'bool'],
			'status' => ['enum', [\journal\Pattern::ACTIVE, \journal\Pattern::INACTIVE], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'document', 'privateShare', 'privateAccountNumber', 'privateAccountLabel', 'used', 'isDefault', 'status', 'createdAt', 'updatedAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'createdBy' => 'user\User',
		];

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'used' :
				return 0;

			case 'isDefault' :
				return FALSE;

			case 'status' :
				return Pattern::ACTIVE;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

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

	public function select(...$fields): PatternModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PatternModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PatternModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): PatternModel {
		return $this->where('name', ...$data);
	}

	public function whereDocument(...$data): PatternModel {
		return $this->where('document', ...$data);
	}

	public function wherePrivateShare(...$data): PatternModel {
		return $this->where('privateShare', ...$data);
	}

	public function wherePrivateAccountNumber(...$data): PatternModel {
		return $this->where('privateAccountNumber', ...$data);
	}

	public function wherePrivateAccountLabel(...$data): PatternModel {
		return $this->where('privateAccountLabel', ...$data);
	}

	public function whereUsed(...$data): PatternModel {
		return $this->where('used', ...$data);
	}

	public function whereIsDefault(...$data): PatternModel {
		return $this->where('isDefault', ...$data);
	}

	public function whereStatus(...$data): PatternModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): PatternModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): PatternModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereCreatedBy(...$data): PatternModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class PatternCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Pattern {

		$e = new Pattern();

		if(empty($id)) {
			Pattern::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Pattern::getSelection();
		}

		if(Pattern::model()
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
			$properties = Pattern::getSelection();
		}

		if($sort !== NULL) {
			Pattern::model()->sort($sort);
		}

		return Pattern::model()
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

	public static function getNewElement(array $properties = []): Pattern {

		return new Pattern($properties);

	}

	public static function create(Pattern $e): void {

		Pattern::model()->insert($e);

	}

	public static function update(Pattern $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Pattern::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Pattern $e, array $properties): void {

		self::$affected = Pattern::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Pattern $e): void {

		$e->expects(['id']);

		self::$affected = Pattern::model()->delete($e);

	}

}


class PatternPage extends \ModulePage {

	protected string $module = 'journal\Pattern';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PatternLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PatternLib::getPropertiesUpdate()
		);
	}

}
?>