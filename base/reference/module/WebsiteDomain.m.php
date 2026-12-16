<?php
namespace reference;

abstract class WebsiteDomainElement extends \Element {

	use \FilterElement;

	private static ?WebsiteDomainModel $model = NULL;

	const PENDING = 'pending';
	const CONFIGURED_UNSECURED = 'configured-unsecured';
	const PINGED_UNSECURED = 'pinged-unsecured';
	const FAILURE_UNSECURED = 'failure-unsecured';
	const CERTIFICATE_CREATED = 'certificate-created';
	const FAILURE_CERTIFICATE_CREATED = 'failure-certificate-created';
	const CONFIGURED_SECURED = 'configured-secured';
	const PINGED_SECURED = 'pinged-secured';
	const FAILURE_SECURED = 'failure-secured';

	const ACTIVE = 'active';
	const INACTIVE = 'inactive';

	public static function getSelection(): array {
		return WebsiteDomain::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): WebsiteDomainModel {
		if(self::$model === NULL) {
			self::$model = new WebsiteDomainModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('WebsiteDomain::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class WebsiteDomainModel extends \ModuleModel {

	protected string $module = 'reference\WebsiteDomain';
	protected string $package = 'reference';
	protected string $table = 'referenceWebsiteDomain';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'unique' => TRUE, 'cast' => 'element'],
			'internalDomain' => ['text8', 'min' => 1, 'max' => NULL, 'unique' => TRUE, 'cast' => 'string'],
			'domain' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'domainStatus' => ['enum', [\reference\WebsiteDomain::PENDING, \reference\WebsiteDomain::CONFIGURED_UNSECURED, \reference\WebsiteDomain::PINGED_UNSECURED, \reference\WebsiteDomain::FAILURE_UNSECURED, \reference\WebsiteDomain::CERTIFICATE_CREATED, \reference\WebsiteDomain::FAILURE_CERTIFICATE_CREATED, \reference\WebsiteDomain::CONFIGURED_SECURED, \reference\WebsiteDomain::PINGED_SECURED, \reference\WebsiteDomain::FAILURE_SECURED], 'null' => TRUE, 'cast' => 'enum'],
			'domainTry' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'status' => ['enum', [\reference\WebsiteDomain::ACTIVE, \reference\WebsiteDomain::INACTIVE], 'cast' => 'enum'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'internalDomain', 'domain', 'domainStatus', 'domainTry', 'status'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['domainStatus']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure'],
			['internalDomain'],
			['domain']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'domainTry' :
				return 0;

			case 'status' :
				return WebsiteDomain::ACTIVE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'domainStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): WebsiteDomainModel {
		return parent::select(...$fields);
	}

	public function where(...$data): WebsiteDomainModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): WebsiteDomainModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): WebsiteDomainModel {
		return $this->where('structure', ...$data);
	}

	public function whereInternalDomain(...$data): WebsiteDomainModel {
		return $this->where('internalDomain', ...$data);
	}

	public function whereDomain(...$data): WebsiteDomainModel {
		return $this->where('domain', ...$data);
	}

	public function whereDomainStatus(...$data): WebsiteDomainModel {
		return $this->where('domainStatus', ...$data);
	}

	public function whereDomainTry(...$data): WebsiteDomainModel {
		return $this->where('domainTry', ...$data);
	}

	public function whereStatus(...$data): WebsiteDomainModel {
		return $this->where('status', ...$data);
	}


}


abstract class WebsiteDomainCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): WebsiteDomain {

		$e = new WebsiteDomain();

		if(empty($id)) {
			WebsiteDomain::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = WebsiteDomain::getSelection();
		}

		if(WebsiteDomain::model()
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
			$properties = WebsiteDomain::getSelection();
		}

		if($sort !== NULL) {
			WebsiteDomain::model()->sort($sort);
		}

		return WebsiteDomain::model()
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

	public static function getNewElement(array $properties = []): WebsiteDomain {

		return new WebsiteDomain($properties);

	}

	public static function create(WebsiteDomain $e): void {

		WebsiteDomain::model()->insert($e);

	}

	public static function update(WebsiteDomain $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = WebsiteDomain::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, WebsiteDomain $e, array $properties): void {

		self::$affected = WebsiteDomain::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(WebsiteDomain $e): void {

		$e->expects(['id']);

		self::$affected = WebsiteDomain::model()->delete($e);

	}

}


class WebsiteDomainPage extends \ModulePage {

	protected string $module = 'reference\WebsiteDomain';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? WebsiteDomainLib::getPropertiesCreate(),
		   $propertiesUpdate ?? WebsiteDomainLib::getPropertiesUpdate()
		);
	}

}
?>