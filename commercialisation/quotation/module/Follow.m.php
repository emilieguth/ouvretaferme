<?php
namespace quotation;

abstract class FollowElement extends \Element {

	use \FilterElement;

	private static ?FollowModel $model = NULL;

	public static function getSelection(): array {
		return Follow::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): FollowModel {
		if(self::$model === NULL) {
			self::$model = new FollowModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Follow::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class FollowModel extends \ModuleModel {

	protected string $module = 'quotation\Follow';
	protected string $package = 'quotation';
	protected string $table = 'quotationFollow';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'sector' => ['element32', 'quotation\Sector', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'sector', 'createdAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'sector' => 'quotation\Sector',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['sector']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure', 'sector']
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

	public function select(...$fields): FollowModel {
		return parent::select(...$fields);
	}

	public function where(...$data): FollowModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): FollowModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): FollowModel {
		return $this->where('structure', ...$data);
	}

	public function whereSector(...$data): FollowModel {
		return $this->where('sector', ...$data);
	}

	public function whereCreatedAt(...$data): FollowModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class FollowCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Follow {

		$e = new Follow();

		if(empty($id)) {
			Follow::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Follow::getSelection();
		}

		if(Follow::model()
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
			$properties = Follow::getSelection();
		}

		if($sort !== NULL) {
			Follow::model()->sort($sort);
		}

		return Follow::model()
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

	public static function getNewElement(array $properties = []): Follow {

		return new Follow($properties);

	}

	public static function create(Follow $e): void {

		Follow::model()->insert($e);

	}

	public static function update(Follow $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Follow::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Follow $e, array $properties): void {

		self::$affected = Follow::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Follow $e): void {

		$e->expects(['id']);

		self::$affected = Follow::model()->delete($e);

	}

}


class FollowPage extends \ModulePage {

	protected string $module = 'quotation\Follow';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? FollowLib::getPropertiesCreate(),
		   $propertiesUpdate ?? FollowLib::getPropertiesUpdate()
		);
	}

}
?>