<?php
namespace amap;

abstract class DistributionElement extends \Element {

	use \FilterElement;

	private static ?DistributionModel $model = NULL;

	const ACTIVE = 'active';
	const CANCELED = 'canceled';

	public static function getSelection(): array {
		return Distribution::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DistributionModel {
		if(self::$model === NULL) {
			self::$model = new DistributionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Distribution::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DistributionModel extends \ModuleModel {

	protected string $module = 'amap\Distribution';
	protected string $package = 'amap';
	protected string $table = 'amapDistribution';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'amap' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'shopDate' => ['element32', 'shop\Date', 'unique' => TRUE, 'cast' => 'element'],
			'status' => ['enum', [\amap\Distribution::ACTIVE, \amap\Distribution::CANCELED], 'cast' => 'enum'],
			'canceledAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'movedFrom' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'movedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'slotStart' => ['time', 'null' => TRUE, 'cast' => 'string'],
			'slotEnd' => ['time', 'null' => TRUE, 'cast' => 'string'],
			'dutyAlertEmailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'distributionEmailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'paymentEmailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'unpaidEmailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'amap', 'shopDate', 'status', 'canceledAt', 'movedFrom', 'movedAt', 'slotStart', 'slotEnd', 'dutyAlertEmailedAt', 'distributionEmailedAt', 'paymentEmailedAt', 'unpaidEmailedAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'amap' => 'structure\Structure',
			'shopDate' => 'shop\Date',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['amap', 'status']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['shopDate']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Distribution::ACTIVE;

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

	public function select(...$fields): DistributionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DistributionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DistributionModel {
		return $this->where('id', ...$data);
	}

	public function whereAmap(...$data): DistributionModel {
		return $this->where('amap', ...$data);
	}

	public function whereShopDate(...$data): DistributionModel {
		return $this->where('shopDate', ...$data);
	}

	public function whereStatus(...$data): DistributionModel {
		return $this->where('status', ...$data);
	}

	public function whereCanceledAt(...$data): DistributionModel {
		return $this->where('canceledAt', ...$data);
	}

	public function whereMovedFrom(...$data): DistributionModel {
		return $this->where('movedFrom', ...$data);
	}

	public function whereMovedAt(...$data): DistributionModel {
		return $this->where('movedAt', ...$data);
	}

	public function whereSlotStart(...$data): DistributionModel {
		return $this->where('slotStart', ...$data);
	}

	public function whereSlotEnd(...$data): DistributionModel {
		return $this->where('slotEnd', ...$data);
	}

	public function whereDutyAlertEmailedAt(...$data): DistributionModel {
		return $this->where('dutyAlertEmailedAt', ...$data);
	}

	public function whereDistributionEmailedAt(...$data): DistributionModel {
		return $this->where('distributionEmailedAt', ...$data);
	}

	public function wherePaymentEmailedAt(...$data): DistributionModel {
		return $this->where('paymentEmailedAt', ...$data);
	}

	public function whereUnpaidEmailedAt(...$data): DistributionModel {
		return $this->where('unpaidEmailedAt', ...$data);
	}

	public function whereCreatedAt(...$data): DistributionModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class DistributionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Distribution {

		$e = new Distribution();

		if(empty($id)) {
			Distribution::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Distribution::getSelection();
		}

		if(Distribution::model()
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
			$properties = Distribution::getSelection();
		}

		if($sort !== NULL) {
			Distribution::model()->sort($sort);
		}

		return Distribution::model()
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

	public static function getNewElement(array $properties = []): Distribution {

		return new Distribution($properties);

	}

	public static function create(Distribution $e): void {

		Distribution::model()->insert($e);

	}

	public static function update(Distribution $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Distribution::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Distribution $e, array $properties): void {

		self::$affected = Distribution::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Distribution $e): void {

		$e->expects(['id']);

		self::$affected = Distribution::model()->delete($e);

	}

}


class DistributionPage extends \ModulePage {

	protected string $module = 'amap\Distribution';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DistributionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DistributionLib::getPropertiesUpdate()
		);
	}

}
?>