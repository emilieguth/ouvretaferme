<?php
namespace reference;

abstract class WebsiteDesignElement extends \Element {

	use \FilterElement;

	private static ?WebsiteDesignModel $model = NULL;

	public static function getSelection(): array {
		return WebsiteDesign::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): WebsiteDesignModel {
		if(self::$model === NULL) {
			self::$model = new WebsiteDesignModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('WebsiteDesign::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class WebsiteDesignModel extends \ModuleModel {

	protected string $module = 'reference\WebsiteDesign';
	protected string $package = 'reference';
	protected string $table = 'referenceWebsiteDesign';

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

	public function select(...$fields): WebsiteDesignModel {
		return parent::select(...$fields);
	}

	public function where(...$data): WebsiteDesignModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): WebsiteDesignModel {
		return $this->where('id', ...$data);
	}

	public function whereFqn(...$data): WebsiteDesignModel {
		return $this->where('fqn', ...$data);
	}

	public function whereName(...$data): WebsiteDesignModel {
		return $this->where('name', ...$data);
	}

	public function whereFree(...$data): WebsiteDesignModel {
		return $this->where('free', ...$data);
	}


}


abstract class WebsiteDesignCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): WebsiteDesign {

		$e = new WebsiteDesign();

		if(empty($id)) {
			WebsiteDesign::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = WebsiteDesign::getSelection();
		}

		if(WebsiteDesign::model()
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
			$properties = WebsiteDesign::getSelection();
		}

		if($sort !== NULL) {
			WebsiteDesign::model()->sort($sort);
		}

		return WebsiteDesign::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getByFqn(string $fqn, array $properties = []): WebsiteDesign {

		$e = new WebsiteDesign();

		if(empty($fqn)) {
			WebsiteDesign::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = WebsiteDesign::getSelection();
		}

		if(WebsiteDesign::model()
			->select($properties)
			->whereFqn($fqn)
			->get($e) === FALSE) {
				$e->setGhost($fqn);
		}

		return $e;

	}

	public static function getByFqns(array $fqns, array $properties = []): \Collection {

		if(empty($fqns)) {
			WebsiteDesign::model()->reset();
			return new \Collection();
		}

		if($properties === []) {
			$properties = WebsiteDesign::getSelection();
		}

		return WebsiteDesign::model()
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

	public static function getNewElement(array $properties = []): WebsiteDesign {

		return new WebsiteDesign($properties);

	}

	public static function create(WebsiteDesign $e): void {

		WebsiteDesign::model()->insert($e);

	}

	public static function update(WebsiteDesign $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = WebsiteDesign::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, WebsiteDesign $e, array $properties): void {

		self::$affected = WebsiteDesign::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(WebsiteDesign $e): void {

		$e->expects(['id']);

		self::$affected = WebsiteDesign::model()->delete($e);

	}

}


class WebsiteDesignPage extends \ModulePage {

	protected string $module = 'reference\WebsiteDesign';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? WebsiteDesignLib::getPropertiesCreate(),
		   $propertiesUpdate ?? WebsiteDesignLib::getPropertiesUpdate()
		);
	}

}
?>