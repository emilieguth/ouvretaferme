<?php
namespace amap;

abstract class SubscriptionPaymentElement extends \Element {

	use \FilterElement;

	private static ?SubscriptionPaymentModel $model = NULL;

	public static function getSelection(): array {
		return SubscriptionPayment::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SubscriptionPaymentModel {
		if(self::$model === NULL) {
			self::$model = new SubscriptionPaymentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('SubscriptionPayment::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SubscriptionPaymentModel extends \ModuleModel {

	protected string $module = 'amap\SubscriptionPayment';
	protected string $package = 'amap';
	protected string $table = 'amapSubscriptionPayment';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'subscription' => ['element32', 'amap\Subscription', 'cast' => 'element'],
			'position' => ['int8', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'dueAt' => ['date', 'cast' => 'string'],
			'postponedFrom' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'amountCalled' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'paidAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'paidBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'wallet' => ['element32', 'payment\Wallet', 'null' => TRUE, 'cast' => 'element'],
			'checkReceivedAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'checkReceivedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'subscription', 'position', 'dueAt', 'postponedFrom', 'amount', 'amountCalled', 'paidAt', 'paidBy', 'wallet', 'checkReceivedAt', 'checkReceivedBy'
		]);

		$this->propertiesToModule += [
			'subscription' => 'amap\Subscription',
			'paidBy' => 'user\User',
			'wallet' => 'payment\Wallet',
			'checkReceivedBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['subscription', 'position']
		]);

	}

	public function select(...$fields): SubscriptionPaymentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SubscriptionPaymentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SubscriptionPaymentModel {
		return $this->where('id', ...$data);
	}

	public function whereSubscription(...$data): SubscriptionPaymentModel {
		return $this->where('subscription', ...$data);
	}

	public function wherePosition(...$data): SubscriptionPaymentModel {
		return $this->where('position', ...$data);
	}

	public function whereDueAt(...$data): SubscriptionPaymentModel {
		return $this->where('dueAt', ...$data);
	}

	public function wherePostponedFrom(...$data): SubscriptionPaymentModel {
		return $this->where('postponedFrom', ...$data);
	}

	public function whereAmount(...$data): SubscriptionPaymentModel {
		return $this->where('amount', ...$data);
	}

	public function whereAmountCalled(...$data): SubscriptionPaymentModel {
		return $this->where('amountCalled', ...$data);
	}

	public function wherePaidAt(...$data): SubscriptionPaymentModel {
		return $this->where('paidAt', ...$data);
	}

	public function wherePaidBy(...$data): SubscriptionPaymentModel {
		return $this->where('paidBy', ...$data);
	}

	public function whereWallet(...$data): SubscriptionPaymentModel {
		return $this->where('wallet', ...$data);
	}

	public function whereCheckReceivedAt(...$data): SubscriptionPaymentModel {
		return $this->where('checkReceivedAt', ...$data);
	}

	public function whereCheckReceivedBy(...$data): SubscriptionPaymentModel {
		return $this->where('checkReceivedBy', ...$data);
	}


}


abstract class SubscriptionPaymentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): SubscriptionPayment {

		$e = new SubscriptionPayment();

		if(empty($id)) {
			SubscriptionPayment::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = SubscriptionPayment::getSelection();
		}

		if(SubscriptionPayment::model()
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
			$properties = SubscriptionPayment::getSelection();
		}

		if($sort !== NULL) {
			SubscriptionPayment::model()->sort($sort);
		}

		return SubscriptionPayment::model()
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

	public static function getNewElement(array $properties = []): SubscriptionPayment {

		return new SubscriptionPayment($properties);

	}

	public static function create(SubscriptionPayment $e): void {

		SubscriptionPayment::model()->insert($e);

	}

	public static function update(SubscriptionPayment $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = SubscriptionPayment::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, SubscriptionPayment $e, array $properties): void {

		self::$affected = SubscriptionPayment::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(SubscriptionPayment $e): void {

		$e->expects(['id']);

		self::$affected = SubscriptionPayment::model()->delete($e);

	}

}


class SubscriptionPaymentPage extends \ModulePage {

	protected string $module = 'amap\SubscriptionPayment';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SubscriptionPaymentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SubscriptionPaymentLib::getPropertiesUpdate()
		);
	}

}
?>