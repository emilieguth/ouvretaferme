<?php
namespace shop;

abstract class DesignElement extends \Element {

	use \FilterElement;

	private static ?DesignModel $model = NULL;

	public static function getSelection(): array {
		return Design::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DesignModel {
		if(self::$model === NULL) {
			self::$model = new DesignModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Design::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DesignModel extends \ModuleModel {

	protected string $module = 'shop\Design';
	protected string $package = 'shop';
	protected string $table = 'shopDesign';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'fqn' => ['fqn', 'unique' => TRUE, 'cast' => 'string'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'free' => ['bool', 'cast' => 'bool'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'fqn', 'name', 'free'
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['fqn']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'free' :
				return FALSE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): DesignModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DesignModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DesignModel {
		return $this->where('id', ...$data);
	}

	public function whereFqn(...$data): DesignModel {
		return $this->where('fqn', ...$data);
	}

	public function whereName(...$data): DesignModel {
		return $this->where('name', ...$data);
	}

	public function whereFree(...$data): DesignModel {
		return $this->where('free', ...$data);
	}


}


abstract class DesignCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Design {

		$e = new Design();

		if(empty($id)) {
			Design::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Design::getSelection();
		}

		if(Design::model()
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
			$properties = Design::getSelection();
		}

		if($sort !== NULL) {
			Design::model()->sort($sort);
		}

		return Design::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getByFqn(string $fqn, array $properties = []): Design {

		$e = new Design();

		if(empty($fqn)) {
			Design::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Design::getSelection();
		}

		if(Design::model()
			->select($properties)
			->whereFqn($fqn)
			->get($e) === FALSE) {
				$e->setGhost($fqn);
		}

		return $e;

	}

	public static function getByFqns(array $fqns, array $properties = []): \Collection {

		if(empty($fqns)) {
			Design::model()->reset();
			return new \Collection();
		}

		if($properties === []) {
			$properties = Design::getSelection();
		}

		return Design::model()
			->select($properties)
			->whereFqn('IN', $fqns)
			->getCollection(NULL, NULL, 'fqn');

	}

	public static function getCache(mixed $key, \Closure $callback): mixed {
		self::$cache[$key] ??= $callback();
		return self::$cache[$key];
	}

	public static function getAffected(): ?int {
		return self::$affected;
	}

	public static function getNewElement(array $properties = []): Design {

		return new Design($properties);

	}

	public static function create(Design $e): void {

		Design::model()->insert($e);

	}

	public static function update(Design $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Design::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Design $e, array $properties): void {

		self::$affected = Design::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Design $e): void {

		$e->expects(['id']);

		self::$affected = Design::model()->delete($e);

	}

}


class DesignPage extends \ModulePage {

	protected string $module = 'shop\Design';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DesignLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DesignLib::getPropertiesUpdate()
		);
	}

}
?>