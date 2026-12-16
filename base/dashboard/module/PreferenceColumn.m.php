<?php
namespace dashboard;

abstract class PreferenceColumnElement extends \Element {

	use \FilterElement;

	private static ?PreferenceColumnModel $model = NULL;

	const TODO = 'todo';
	const FOLLOW = 'follow';
	const REVIEW = 'review';

	public static function getSelection(): array {
		return PreferenceColumn::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PreferenceColumnModel {
		if(self::$model === NULL) {
			self::$model = new PreferenceColumnModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('PreferenceColumn::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PreferenceColumnModel extends \ModuleModel {

	protected string $module = 'dashboard\PreferenceColumn';
	protected string $package = 'dashboard';
	protected string $table = 'dashboardPreferenceColumn';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'column' => ['enum', [\dashboard\PreferenceColumn::TODO, \dashboard\PreferenceColumn::FOLLOW, \dashboard\PreferenceColumn::REVIEW], 'cast' => 'enum'],
			'title' => ['text8', 'min' => 1, 'max' => 40, 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'user', 'structure', 'column', 'title', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'user' => 'user\User',
			'structure' => 'structure\Structure',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['user', 'structure', 'column']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'column' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): PreferenceColumnModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PreferenceColumnModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PreferenceColumnModel {
		return $this->where('id', ...$data);
	}

	public function whereUser(...$data): PreferenceColumnModel {
		return $this->where('user', ...$data);
	}

	public function whereStructure(...$data): PreferenceColumnModel {
		return $this->where('structure', ...$data);
	}

	public function whereColumn(...$data): PreferenceColumnModel {
		return $this->where('column', ...$data);
	}

	public function whereTitle(...$data): PreferenceColumnModel {
		return $this->where('title', ...$data);
	}

	public function whereUpdatedAt(...$data): PreferenceColumnModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class PreferenceColumnCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): PreferenceColumn {

		$e = new PreferenceColumn();

		if(empty($id)) {
			PreferenceColumn::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PreferenceColumn::getSelection();
		}

		if(PreferenceColumn::model()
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
			$properties = PreferenceColumn::getSelection();
		}

		if($sort !== NULL) {
			PreferenceColumn::model()->sort($sort);
		}

		return PreferenceColumn::model()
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

	public static function getNewElement(array $properties = []): PreferenceColumn {

		return new PreferenceColumn($properties);

	}

	public static function create(PreferenceColumn $e): void {

		PreferenceColumn::model()->insert($e);

	}

	public static function update(PreferenceColumn $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = PreferenceColumn::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, PreferenceColumn $e, array $properties): void {

		self::$affected = PreferenceColumn::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(PreferenceColumn $e): void {

		$e->expects(['id']);

		self::$affected = PreferenceColumn::model()->delete($e);

	}

}


class PreferenceColumnPage extends \ModulePage {

	protected string $module = 'dashboard\PreferenceColumn';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PreferenceColumnLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PreferenceColumnLib::getPropertiesUpdate()
		);
	}

}
?>