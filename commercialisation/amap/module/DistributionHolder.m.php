<?php
namespace amap;

abstract class DistributionHolderElement extends \Element {

	use \FilterElement;

	private static ?DistributionHolderModel $model = NULL;

	const PROPOSED = 'proposed';
	const ACTIVE = 'active';
	const POSTPONED = 'postponed';
	const CANCELED = 'canceled';
	const REFUSED = 'refused';

	public static function getSelection(): array {
		return DistributionHolder::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DistributionHolderModel {
		if(self::$model === NULL) {
			self::$model = new DistributionHolderModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DistributionHolder::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DistributionHolderModel extends \ModuleModel {

	protected string $module = 'amap\DistributionHolder';
	protected string $package = 'amap';
	protected string $table = 'amapDistributionHolder';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'distribution' => ['element32', 'amap\Distribution', 'cast' => 'element'],
			'producer' => ['element32', 'amap\Producer', 'cast' => 'element'],
			'status' => ['enum', [\amap\DistributionHolder::PROPOSED, \amap\DistributionHolder::ACTIVE, \amap\DistributionHolder::POSTPONED, \amap\DistributionHolder::CANCELED, \amap\DistributionHolder::REFUSED], 'cast' => 'enum'],
			'canceledAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'message' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'contentQuantities' => ['bool', 'cast' => 'bool'],
			'orderEndEmailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'distribution', 'producer', 'status', 'canceledAt', 'message', 'contentQuantities', 'orderEndEmailedAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'distribution' => 'amap\Distribution',
			'producer' => 'amap\Producer',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['producer']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['distribution', 'producer']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return DistributionHolder::ACTIVE;

			case 'contentQuantities' :
				return TRUE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): DistributionHolderModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DistributionHolderModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DistributionHolderModel {
		return $this->where('id', ...$data);
	}

	public function whereDistribution(...$data): DistributionHolderModel {
		return $this->where('distribution', ...$data);
	}

	public function whereProducer(...$data): DistributionHolderModel {
		return $this->where('producer', ...$data);
	}

	public function whereStatus(...$data): DistributionHolderModel {
		return $this->where('status', ...$data);
	}

	public function whereCanceledAt(...$data): DistributionHolderModel {
		return $this->where('canceledAt', ...$data);
	}

	public function whereMessage(...$data): DistributionHolderModel {
		return $this->where('message', ...$data);
	}

	public function whereContentQuantities(...$data): DistributionHolderModel {
		return $this->where('contentQuantities', ...$data);
	}

	public function whereOrderEndEmailedAt(...$data): DistributionHolderModel {
		return $this->where('orderEndEmailedAt', ...$data);
	}

	public function whereCreatedAt(...$data): DistributionHolderModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class DistributionHolderCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DistributionHolder {

		$e = new DistributionHolder();

		if(empty($id)) {
			DistributionHolder::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DistributionHolder::getSelection();
		}

		if(DistributionHolder::model()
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
			$properties = DistributionHolder::getSelection();
		}

		if($sort !== NULL) {
			DistributionHolder::model()->sort($sort);
		}

		return DistributionHolder::model()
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

	public static function getNewElement(array $properties = []): DistributionHolder {

		return new DistributionHolder($properties);

	}

	public static function create(DistributionHolder $e): void {

		DistributionHolder::model()->insert($e);

	}

	public static function update(DistributionHolder $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DistributionHolder::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DistributionHolder $e, array $properties): void {

		self::$affected = DistributionHolder::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DistributionHolder $e): void {

		$e->expects(['id']);

		self::$affected = DistributionHolder::model()->delete($e);

	}

}


class DistributionHolderPage extends \ModulePage {

	protected string $module = 'amap\DistributionHolder';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DistributionHolderLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DistributionHolderLib::getPropertiesUpdate()
		);
	}

}
?>