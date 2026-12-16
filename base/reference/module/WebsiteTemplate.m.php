<?php
namespace reference;

abstract class WebsiteTemplateElement extends \Element {

	use \FilterElement;

	private static ?WebsiteTemplateModel $model = NULL;

	const PRODUCER = 'producer';
	const SHOP = 'shop';
	const AMAP = 'amap';
	const COMMUNITY = 'community';

	public static function getSelection(): array {
		return WebsiteTemplate::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): WebsiteTemplateModel {
		if(self::$model === NULL) {
			self::$model = new WebsiteTemplateModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('WebsiteTemplate::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class WebsiteTemplateModel extends \ModuleModel {

	protected string $module = 'reference\WebsiteTemplate';
	protected string $package = 'reference';
	protected string $table = 'referenceWebsiteTemplate';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'fqn' => ['fqn', 'unique' => TRUE, 'cast' => 'string'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'description' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'defaultUrl' => ['text8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'defaultLabel' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'defaultTitle' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'defaultDescription' => ['text8', 'min' => 1, 'max' => 200, 'null' => TRUE, 'cast' => 'string'],
			'defaultContent' => ['editor24', 'null' => TRUE, 'cast' => 'string'],
			'autocreate' => ['bool', 'cast' => 'bool'],
			'structureType' => ['enum', [\reference\WebsiteTemplate::PRODUCER, \reference\WebsiteTemplate::SHOP, \reference\WebsiteTemplate::AMAP, \reference\WebsiteTemplate::COMMUNITY], 'null' => TRUE, 'cast' => 'enum'],
			'position' => ['int8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'fqn', 'name', 'description', 'defaultUrl', 'defaultLabel', 'defaultTitle', 'defaultDescription', 'defaultContent', 'autocreate', 'structureType', 'position'
		]);

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structureType']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['fqn']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'autocreate' :
				return FALSE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'structureType' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): WebsiteTemplateModel {
		return parent::select(...$fields);
	}

	public function where(...$data): WebsiteTemplateModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): WebsiteTemplateModel {
		return $this->where('id', ...$data);
	}

	public function whereFqn(...$data): WebsiteTemplateModel {
		return $this->where('fqn', ...$data);
	}

	public function whereName(...$data): WebsiteTemplateModel {
		return $this->where('name', ...$data);
	}

	public function whereDescription(...$data): WebsiteTemplateModel {
		return $this->where('description', ...$data);
	}

	public function whereDefaultUrl(...$data): WebsiteTemplateModel {
		return $this->where('defaultUrl', ...$data);
	}

	public function whereDefaultLabel(...$data): WebsiteTemplateModel {
		return $this->where('defaultLabel', ...$data);
	}

	public function whereDefaultTitle(...$data): WebsiteTemplateModel {
		return $this->where('defaultTitle', ...$data);
	}

	public function whereDefaultDescription(...$data): WebsiteTemplateModel {
		return $this->where('defaultDescription', ...$data);
	}

	public function whereDefaultContent(...$data): WebsiteTemplateModel {
		return $this->where('defaultContent', ...$data);
	}

	public function whereAutocreate(...$data): WebsiteTemplateModel {
		return $this->where('autocreate', ...$data);
	}

	public function whereStructureType(...$data): WebsiteTemplateModel {
		return $this->where('structureType', ...$data);
	}

	public function wherePosition(...$data): WebsiteTemplateModel {
		return $this->where('position', ...$data);
	}


}


abstract class WebsiteTemplateCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): WebsiteTemplate {

		$e = new WebsiteTemplate();

		if(empty($id)) {
			WebsiteTemplate::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = WebsiteTemplate::getSelection();
		}

		if(WebsiteTemplate::model()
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
			$properties = WebsiteTemplate::getSelection();
		}

		if($sort !== NULL) {
			WebsiteTemplate::model()->sort($sort);
		}

		return WebsiteTemplate::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getByFqn(string $fqn, array $properties = []): WebsiteTemplate {

		$e = new WebsiteTemplate();

		if(empty($fqn)) {
			WebsiteTemplate::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = WebsiteTemplate::getSelection();
		}

		if(WebsiteTemplate::model()
			->select($properties)
			->whereFqn($fqn)
			->get($e) === FALSE) {
				$e->setGhost($fqn);
		}

		return $e;

	}

	public static function getByFqns(array $fqns, array $properties = []): \Collection {

		if(empty($fqns)) {
			WebsiteTemplate::model()->reset();
			return new \Collection();
		}

		if($properties === []) {
			$properties = WebsiteTemplate::getSelection();
		}

		return WebsiteTemplate::model()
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

	public static function getNewElement(array $properties = []): WebsiteTemplate {

		return new WebsiteTemplate($properties);

	}

	public static function create(WebsiteTemplate $e): void {

		WebsiteTemplate::model()->insert($e);

	}

	public static function update(WebsiteTemplate $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = WebsiteTemplate::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, WebsiteTemplate $e, array $properties): void {

		self::$affected = WebsiteTemplate::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(WebsiteTemplate $e): void {

		$e->expects(['id']);

		self::$affected = WebsiteTemplate::model()->delete($e);

	}

}


class WebsiteTemplatePage extends \ModulePage {

	protected string $module = 'reference\WebsiteTemplate';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? WebsiteTemplateLib::getPropertiesCreate(),
		   $propertiesUpdate ?? WebsiteTemplateLib::getPropertiesUpdate()
		);
	}

}
?>