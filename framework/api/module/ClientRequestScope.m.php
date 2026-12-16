<?php
namespace api;

abstract class ClientRequestScopeElement extends \Element {

	use \FilterElement;

	private static ?ClientRequestScopeModel $model = NULL;

	public static function getSelection(): array {
		return ClientRequestScope::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ClientRequestScopeModel {
		if(self::$model === NULL) {
			self::$model = new ClientRequestScopeModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ClientRequestScope::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ClientRequestScopeModel extends \ModuleModel {

	protected string $module = 'api\ClientRequestScope';
	protected string $package = 'api';
	protected string $table = 'apiClientRequestScope';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'request' => ['element32', 'api\ClientRequest', 'cast' => 'element'],
			'scope' => ['element32', 'api\Scope', 'cast' => 'element'],
			'reason' => ['text16', 'min' => 1, 'max' => 500, 'collate' => 'general', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'request', 'scope', 'reason'
		]);

		$this->propertiesToModule += [
			'request' => 'api\ClientRequest',
			'scope' => 'api\Scope',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['request', 'scope']
		]);

	}

	public function select(...$fields): ClientRequestScopeModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ClientRequestScopeModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ClientRequestScopeModel {
		return $this->where('id', ...$data);
	}

	public function whereRequest(...$data): ClientRequestScopeModel {
		return $this->where('request', ...$data);
	}

	public function whereScope(...$data): ClientRequestScopeModel {
		return $this->where('scope', ...$data);
	}

	public function whereReason(...$data): ClientRequestScopeModel {
		return $this->where('reason', ...$data);
	}


}


abstract class ClientRequestScopeCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ClientRequestScope {

		$e = new ClientRequestScope();

		if(empty($id)) {
			ClientRequestScope::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ClientRequestScope::getSelection();
		}

		if(ClientRequestScope::model()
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
			$properties = ClientRequestScope::getSelection();
		}

		if($sort !== NULL) {
			ClientRequestScope::model()->sort($sort);
		}

		return ClientRequestScope::model()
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

	public static function getNewElement(array $properties = []): ClientRequestScope {

		return new ClientRequestScope($properties);

	}

	public static function create(ClientRequestScope $e): void {

		ClientRequestScope::model()->insert($e);

	}

	public static function update(ClientRequestScope $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ClientRequestScope::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ClientRequestScope $e, array $properties): void {

		self::$affected = ClientRequestScope::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ClientRequestScope $e): void {

		$e->expects(['id']);

		self::$affected = ClientRequestScope::model()->delete($e);

	}

}


class ClientRequestScopePage extends \ModulePage {

	protected string $module = 'api\ClientRequestScope';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ClientRequestScopeLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ClientRequestScopeLib::getPropertiesUpdate()
		);
	}

}
?>