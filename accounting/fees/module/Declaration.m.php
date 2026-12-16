<?php
namespace fees;

abstract class DeclarationElement extends \Element {

	use \FilterElement;

	private static ?DeclarationModel $model = NULL;

	const DRAFT = 'draft';
	const DECLARED = 'declared';

	public static function getSelection(): array {
		return Declaration::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DeclarationModel {
		if(self::$model === NULL) {
			self::$model = new DeclarationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Declaration::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DeclarationModel extends \ModuleModel {

	protected string $module = 'fees\Declaration';
	protected string $package = 'fees';
	protected string $table = 'feesDeclaration';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'year' => ['int16', 'min' => 2025, 'max' => NULL, 'unique' => TRUE, 'cast' => 'int'],
			'status' => ['enum', [\fees\Declaration::DRAFT, \fees\Declaration::DECLARED], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'year', 'status', 'createdAt'
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['year']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Declaration::DRAFT;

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

	public function select(...$fields): DeclarationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DeclarationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DeclarationModel {
		return $this->where('id', ...$data);
	}

	public function whereYear(...$data): DeclarationModel {
		return $this->where('year', ...$data);
	}

	public function whereStatus(...$data): DeclarationModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): DeclarationModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class DeclarationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Declaration {

		$e = new Declaration();

		if(empty($id)) {
			Declaration::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Declaration::getSelection();
		}

		if(Declaration::model()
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
			$properties = Declaration::getSelection();
		}

		if($sort !== NULL) {
			Declaration::model()->sort($sort);
		}

		return Declaration::model()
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

	public static function getNewElement(array $properties = []): Declaration {

		return new Declaration($properties);

	}

	public static function create(Declaration $e): void {

		Declaration::model()->insert($e);

	}

	public static function update(Declaration $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Declaration::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Declaration $e, array $properties): void {

		self::$affected = Declaration::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Declaration $e): void {

		$e->expects(['id']);

		self::$affected = Declaration::model()->delete($e);

	}

}


class DeclarationPage extends \ModulePage {

	protected string $module = 'fees\Declaration';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DeclarationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DeclarationLib::getPropertiesUpdate()
		);
	}

}
?>