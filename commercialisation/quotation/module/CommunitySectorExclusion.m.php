<?php
namespace quotation;

abstract class CommunitySectorExclusionElement extends \Element {

	use \FilterElement;

	private static ?CommunitySectorExclusionModel $model = NULL;

	public static function getSelection(): array {
		return CommunitySectorExclusion::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CommunitySectorExclusionModel {
		if(self::$model === NULL) {
			self::$model = new CommunitySectorExclusionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CommunitySectorExclusion::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CommunitySectorExclusionModel extends \ModuleModel {

	protected string $module = 'quotation\CommunitySectorExclusion';
	protected string $package = 'quotation';
	protected string $table = 'quotationCommunitySectorExclusion';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'sector' => ['element32', 'quotation\Sector', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'sector', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'sector' => 'quotation\Sector',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['sector']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['community', 'sector']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): CommunitySectorExclusionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CommunitySectorExclusionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CommunitySectorExclusionModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): CommunitySectorExclusionModel {
		return $this->where('community', ...$data);
	}

	public function whereSector(...$data): CommunitySectorExclusionModel {
		return $this->where('sector', ...$data);
	}

	public function whereCreatedAt(...$data): CommunitySectorExclusionModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): CommunitySectorExclusionModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class CommunitySectorExclusionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CommunitySectorExclusion {

		$e = new CommunitySectorExclusion();

		if(empty($id)) {
			CommunitySectorExclusion::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CommunitySectorExclusion::getSelection();
		}

		if(CommunitySectorExclusion::model()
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
			$properties = CommunitySectorExclusion::getSelection();
		}

		if($sort !== NULL) {
			CommunitySectorExclusion::model()->sort($sort);
		}

		return CommunitySectorExclusion::model()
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

	public static function getNewElement(array $properties = []): CommunitySectorExclusion {

		return new CommunitySectorExclusion($properties);

	}

	public static function create(CommunitySectorExclusion $e): void {

		CommunitySectorExclusion::model()->insert($e);

	}

	public static function update(CommunitySectorExclusion $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CommunitySectorExclusion::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CommunitySectorExclusion $e, array $properties): void {

		self::$affected = CommunitySectorExclusion::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CommunitySectorExclusion $e): void {

		$e->expects(['id']);

		self::$affected = CommunitySectorExclusion::model()->delete($e);

	}

}


class CommunitySectorExclusionPage extends \ModulePage {

	protected string $module = 'quotation\CommunitySectorExclusion';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CommunitySectorExclusionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CommunitySectorExclusionLib::getPropertiesUpdate()
		);
	}

}
?>