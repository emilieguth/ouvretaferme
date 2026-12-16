<?php
namespace amap;

abstract class SubscriptionDistributionElement extends \Element {

	use \FilterElement;

	private static ?SubscriptionDistributionModel $model = NULL;

	const KEPT = 'kept';
	const ABSENT = 'absent';
	const DEDUCTED = 'deducted';

	public static function getSelection(): array {
		return SubscriptionDistribution::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SubscriptionDistributionModel {
		if(self::$model === NULL) {
			self::$model = new SubscriptionDistributionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('SubscriptionDistribution::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SubscriptionDistributionModel extends \ModuleModel {

	protected string $module = 'amap\SubscriptionDistribution';
	protected string $package = 'amap';
	protected string $table = 'amapSubscriptionDistribution';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'subscription' => ['element32', 'amap\Subscription', 'cast' => 'element'],
			'distribution' => ['element32', 'amap\Distribution', 'cast' => 'element'],
			'status' => ['enum', [\amap\SubscriptionDistribution::KEPT, \amap\SubscriptionDistribution::ABSENT, \amap\SubscriptionDistribution::DEDUCTED], 'cast' => 'enum'],
			'deductedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'number' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'postponedTo' => ['element32', 'amap\Distribution', 'null' => TRUE, 'cast' => 'element'],
			'saleCreatedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'collectedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'collectedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'subscription', 'distribution', 'status', 'deductedAt', 'number', 'postponedTo', 'saleCreatedAt', 'collectedAt', 'collectedBy'
		]);

		$this->propertiesToModule += [
			'subscription' => 'amap\Subscription',
			'distribution' => 'amap\Distribution',
			'postponedTo' => 'amap\Distribution',
			'collectedBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['distribution'],
			['postponedTo']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['subscription', 'distribution']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return SubscriptionDistribution::KEPT;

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

	public function select(...$fields): SubscriptionDistributionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SubscriptionDistributionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SubscriptionDistributionModel {
		return $this->where('id', ...$data);
	}

	public function whereSubscription(...$data): SubscriptionDistributionModel {
		return $this->where('subscription', ...$data);
	}

	public function whereDistribution(...$data): SubscriptionDistributionModel {
		return $this->where('distribution', ...$data);
	}

	public function whereStatus(...$data): SubscriptionDistributionModel {
		return $this->where('status', ...$data);
	}

	public function whereDeductedAt(...$data): SubscriptionDistributionModel {
		return $this->where('deductedAt', ...$data);
	}

	public function whereNumber(...$data): SubscriptionDistributionModel {
		return $this->where('number', ...$data);
	}

	public function wherePostponedTo(...$data): SubscriptionDistributionModel {
		return $this->where('postponedTo', ...$data);
	}

	public function whereSaleCreatedAt(...$data): SubscriptionDistributionModel {
		return $this->where('saleCreatedAt', ...$data);
	}

	public function whereCollectedAt(...$data): SubscriptionDistributionModel {
		return $this->where('collectedAt', ...$data);
	}

	public function whereCollectedBy(...$data): SubscriptionDistributionModel {
		return $this->where('collectedBy', ...$data);
	}


}


abstract class SubscriptionDistributionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): SubscriptionDistribution {

		$e = new SubscriptionDistribution();

		if(empty($id)) {
			SubscriptionDistribution::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = SubscriptionDistribution::getSelection();
		}

		if(SubscriptionDistribution::model()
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
			$properties = SubscriptionDistribution::getSelection();
		}

		if($sort !== NULL) {
			SubscriptionDistribution::model()->sort($sort);
		}

		return SubscriptionDistribution::model()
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

	public static function getNewElement(array $properties = []): SubscriptionDistribution {

		return new SubscriptionDistribution($properties);

	}

	public static function create(SubscriptionDistribution $e): void {

		SubscriptionDistribution::model()->insert($e);

	}

	public static function update(SubscriptionDistribution $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = SubscriptionDistribution::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, SubscriptionDistribution $e, array $properties): void {

		self::$affected = SubscriptionDistribution::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(SubscriptionDistribution $e): void {

		$e->expects(['id']);

		self::$affected = SubscriptionDistribution::model()->delete($e);

	}

}


class SubscriptionDistributionPage extends \ModulePage {

	protected string $module = 'amap\SubscriptionDistribution';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SubscriptionDistributionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SubscriptionDistributionLib::getPropertiesUpdate()
		);
	}

}
?>