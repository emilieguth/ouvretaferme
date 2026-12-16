<?php
namespace user;

abstract class UserAutoElement extends \Element {

	use \FilterElement;

	private static ?UserAutoModel $model = NULL;

	const ACTIVE = 'active';
	const DELETED = 'deleted';

	const WEB = 'web';
	const APP = 'app';
	const MOBILE_WEB = 'mobile-web';
	const TABLET_WEB = 'tablet-web';
	const CRAWLER = 'crawler';

	public static function getSelection(): array {
		return UserAuto::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): UserAutoModel {
		if(self::$model === NULL) {
			self::$model = new UserAutoModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('UserAuto::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class UserAutoModel extends \ModuleModel {

	protected string $module = 'user\UserAuto';
	protected string $package = 'user';
	protected string $table = 'userUserAuto';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'key' => ['text8', 'cast' => 'string'],
			'usedAt' => ['datetime', 'cast' => 'string'],
			'expiresAt' => ['datetime', 'cast' => 'string'],
			'status' => ['enum', [\user\UserAuto::ACTIVE, \user\UserAuto::DELETED], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'ip' => ['ipv4', 'null' => TRUE, 'cast' => 'string'],
			'device' => ['enum', [\user\UserAuto::WEB, \user\UserAuto::APP, \user\UserAuto::MOBILE_WEB, \user\UserAuto::TABLET_WEB, \user\UserAuto::CRAWLER], 'null' => TRUE, 'cast' => 'enum'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'user', 'key', 'usedAt', 'expiresAt', 'status', 'createdAt', 'ip', 'device'
		]);

		$this->propertiesToModule += [
			'user' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['user']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'usedAt' :
				return new \Sql('NOW()');

			case 'status' :
				return UserAuto::ACTIVE;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'ip' :
				return getIp();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'ip' :
				return $value === NULL ? NULL : (int)first(unpack('l', pack('l', ip2long($value))));

			case 'device' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'ip' :
				return $value === NULL ? NULL : long2ip($value);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): UserAutoModel {
		return parent::select(...$fields);
	}

	public function where(...$data): UserAutoModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): UserAutoModel {
		return $this->where('id', ...$data);
	}

	public function whereUser(...$data): UserAutoModel {
		return $this->where('user', ...$data);
	}

	public function whereKey(...$data): UserAutoModel {
		return $this->where('key', ...$data);
	}

	public function whereUsedAt(...$data): UserAutoModel {
		return $this->where('usedAt', ...$data);
	}

	public function whereExpiresAt(...$data): UserAutoModel {
		return $this->where('expiresAt', ...$data);
	}

	public function whereStatus(...$data): UserAutoModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): UserAutoModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereIp(...$data): UserAutoModel {
		return $this->where('ip', ...$data);
	}

	public function whereDevice(...$data): UserAutoModel {
		return $this->where('device', ...$data);
	}


}


abstract class UserAutoCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): UserAuto {

		$e = new UserAuto();

		if(empty($id)) {
			UserAuto::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = UserAuto::getSelection();
		}

		if(UserAuto::model()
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
			$properties = UserAuto::getSelection();
		}

		if($sort !== NULL) {
			UserAuto::model()->sort($sort);
		}

		return UserAuto::model()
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

	public static function getNewElement(array $properties = []): UserAuto {

		return new UserAuto($properties);

	}

	public static function create(UserAuto $e): void {

		UserAuto::model()->insert($e);

	}

	public static function update(UserAuto $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = UserAuto::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, UserAuto $e, array $properties): void {

		self::$affected = UserAuto::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(UserAuto $e): void {

		$e->expects(['id']);

		self::$affected = UserAuto::model()->delete($e);

	}

}


class UserAutoPage extends \ModulePage {

	protected string $module = 'user\UserAuto';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? UserAutoLib::getPropertiesCreate(),
		   $propertiesUpdate ?? UserAutoLib::getPropertiesUpdate()
		);
	}

}
?>