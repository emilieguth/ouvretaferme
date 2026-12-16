<?php
namespace amap;

abstract class ReferentElement extends \Element {

	use \FilterElement;

	private static ?ReferentModel $model = NULL;

	public static function getSelection(): array {
		return Referent::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ReferentModel {
		if(self::$model === NULL) {
			self::$model = new ReferentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Referent::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ReferentModel extends \ModuleModel {

	protected string $module = 'amap\Referent';
	protected string $package = 'amap';
	protected string $table = 'amapReferent';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'producer' => ['element32', 'amap\Producer', 'cast' => 'element'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'producer', 'user', 'createdAt'
		]);

		$this->propertiesToModule += [
			'producer' => 'amap\Producer',
			'user' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['user']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['producer', 'user']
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

	public function select(...$fields): ReferentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ReferentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ReferentModel {
		return $this->where('id', ...$data);
	}

	public function whereProducer(...$data): ReferentModel {
		return $this->where('producer', ...$data);
	}

	public function whereUser(...$data): ReferentModel {
		return $this->where('user', ...$data);
	}

	public function whereCreatedAt(...$data): ReferentModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ReferentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Referent {

		$e = new Referent();

		if(empty($id)) {
			Referent::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Referent::getSelection();
		}

		if(Referent::model()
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
			$properties = Referent::getSelection();
		}

		if($sort !== NULL) {
			Referent::model()->sort($sort);
		}

		return Referent::model()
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

	public static function getNewElement(array $properties = []): Referent {

		return new Referent($properties);

	}

	public static function create(Referent $e): void {

		Referent::model()->insert($e);

	}

	public static function update(Referent $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Referent::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Referent $e, array $properties): void {

		self::$affected = Referent::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Referent $e): void {

		$e->expects(['id']);

		self::$affected = Referent::model()->delete($e);

	}

}


class ReferentPage extends \ModulePage {

	protected string $module = 'amap\Referent';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ReferentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ReferentLib::getPropertiesUpdate()
		);
	}

}
?>