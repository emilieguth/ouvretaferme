<?php
namespace api;

abstract class RateLimitUserElement extends \Element {

	use \FilterElement;

	private static ?RateLimitUserModel $model = NULL;

	public static function getSelection(): array {
		return RateLimitUser::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): RateLimitUserModel {
		if(self::$model === NULL) {
			self::$model = new RateLimitUserModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('RateLimitUser::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class RateLimitUserModel extends \ModuleModel {

	protected string $module = 'api\RateLimitUser';
	protected string $package = 'api';
	protected string $table = 'apiRateLimitUser';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'calls' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'timestamp' => ['int64', 'cast' => 'int'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'user', 'calls', 'timestamp'
		]);

		$this->propertiesToModule += [
			'user' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['user', 'timestamp']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'calls' :
				return 1;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): RateLimitUserModel {
		return parent::select(...$fields);
	}

	public function where(...$data): RateLimitUserModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): RateLimitUserModel {
		return $this->where('id', ...$data);
	}

	public function whereUser(...$data): RateLimitUserModel {
		return $this->where('user', ...$data);
	}

	public function whereCalls(...$data): RateLimitUserModel {
		return $this->where('calls', ...$data);
	}

	public function whereTimestamp(...$data): RateLimitUserModel {
		return $this->where('timestamp', ...$data);
	}


}


abstract class RateLimitUserCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): RateLimitUser {

		$e = new RateLimitUser();

		if(empty($id)) {
			RateLimitUser::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = RateLimitUser::getSelection();
		}

		if(RateLimitUser::model()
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
			$properties = RateLimitUser::getSelection();
		}

		if($sort !== NULL) {
			RateLimitUser::model()->sort($sort);
		}

		return RateLimitUser::model()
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

	public static function getNewElement(array $properties = []): RateLimitUser {

		return new RateLimitUser($properties);

	}

	public static function create(RateLimitUser $e): void {

		RateLimitUser::model()->insert($e);

	}

	public static function update(RateLimitUser $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = RateLimitUser::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, RateLimitUser $e, array $properties): void {

		self::$affected = RateLimitUser::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(RateLimitUser $e): void {

		$e->expects(['id']);

		self::$affected = RateLimitUser::model()->delete($e);

	}

}


class RateLimitUserPage extends \ModulePage {

	protected string $module = 'api\RateLimitUser';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? RateLimitUserLib::getPropertiesCreate(),
		   $propertiesUpdate ?? RateLimitUserLib::getPropertiesUpdate()
		);
	}

}
?>