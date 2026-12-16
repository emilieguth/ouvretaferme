<?php
namespace amap;

abstract class SubscriptionElement extends \Element {

	use \FilterElement;

	private static ?SubscriptionModel $model = NULL;

	const ALTERNATE = 'alternate';
	const EITHER = 'either';

	const HOLDER = 'holder';
	const HALF = 'half';

	const SALE = 'sale';
	const WALLET = 'wallet';
	const INVOICE = 'invoice';
	const SCHEDULE = 'schedule';

	const MONTHLY = 'monthly';
	const BY_DELIVERY = 'by-delivery';

	const DRAFT = 'draft';
	const SIGNED = 'signed';
	const CANCELED = 'canceled';

	const PRODUCER = 'producer';
	const AMAP = 'amap';

	public static function getSelection(): array {
		return Subscription::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SubscriptionModel {
		if(self::$model === NULL) {
			self::$model = new SubscriptionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Subscription::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SubscriptionModel extends \ModuleModel {

	protected string $module = 'amap\Subscription';
	protected string $package = 'amap';
	protected string $table = 'amapSubscription';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'contract' => ['element32', 'amap\Contract', 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'customerProducer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'customerSecond' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'secondPickup' => ['enum', [\amap\Subscription::ALTERNATE, \amap\Subscription::EITHER], 'null' => TRUE, 'cast' => 'enum'],
			'secondPayment' => ['enum', [\amap\Subscription::HOLDER, \amap\Subscription::HALF], 'null' => TRUE, 'cast' => 'enum'],
			'secondFrom' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'secondLeftName' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'secondLeftAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'product' => ['element32', 'product\Product', 'null' => TRUE, 'cast' => 'element'],
			'unitPrice' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => -999999.9999, 'max' => 999999.9999, 'null' => TRUE, 'cast' => 'float'],
			'number' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'cast' => 'float'],
			'parts' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'shopPoint' => ['element32', 'shop\Point', 'cast' => 'element'],
			'startAt' => ['date', 'cast' => 'string'],
			'endAt' => ['date', 'cast' => 'string'],
			'paymentMode' => ['enum', [\amap\Subscription::SALE, \amap\Subscription::WALLET, \amap\Subscription::INVOICE, \amap\Subscription::SCHEDULE], 'null' => TRUE, 'cast' => 'enum'],
			'invoicing' => ['enum', [\amap\Subscription::MONTHLY, \amap\Subscription::BY_DELIVERY], 'null' => TRUE, 'cast' => 'enum'],
			'paymentCount' => ['int8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'absencesSigned' => ['int16', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'absencesBefore' => ['int16', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'status' => ['enum', [\amap\Subscription::DRAFT, \amap\Subscription::SIGNED, \amap\Subscription::CANCELED], 'cast' => 'enum'],
			'signedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'canceledAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'canceledReason' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'canceledBy' => ['enum', [\amap\Subscription::PRODUCER, \amap\Subscription::AMAP], 'null' => TRUE, 'cast' => 'enum'],
			'acceptConditions' => ['bool', 'cast' => 'bool'],
			'acceptCharter' => ['bool', 'cast' => 'bool'],
			'remindPayment' => ['bool', 'cast' => 'bool'],
			'renewedFrom' => ['element32', 'amap\Subscription', 'null' => TRUE, 'cast' => 'element'],
			'invitedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'declinedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'checksRemindedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'contract', 'customer', 'customerProducer', 'customerSecond', 'secondPickup', 'secondPayment', 'secondFrom', 'secondLeftName', 'secondLeftAt', 'product', 'unitPrice', 'number', 'parts', 'shopPoint', 'startAt', 'endAt', 'paymentMode', 'invoicing', 'paymentCount', 'absencesSigned', 'absencesBefore', 'status', 'signedAt', 'canceledAt', 'canceledReason', 'canceledBy', 'acceptConditions', 'acceptCharter', 'remindPayment', 'renewedFrom', 'invitedAt', 'declinedAt', 'checksRemindedAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'contract' => 'amap\Contract',
			'customer' => 'selling\Customer',
			'customerProducer' => 'selling\Customer',
			'customerSecond' => 'selling\Customer',
			'product' => 'product\Product',
			'shopPoint' => 'shop\Point',
			'renewedFrom' => 'amap\Subscription',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['contract', 'status'],
			['customer'],
			['customerProducer'],
			['customerSecond'],
			['product'],
			['renewedFrom']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'number' :
				return 1;

			case 'status' :
				return Subscription::DRAFT;

			case 'acceptConditions' :
				return FALSE;

			case 'acceptCharter' :
				return FALSE;

			case 'remindPayment' :
				return TRUE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'secondPickup' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'secondPayment' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'paymentMode' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'invoicing' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'canceledBy' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): SubscriptionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SubscriptionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SubscriptionModel {
		return $this->where('id', ...$data);
	}

	public function whereContract(...$data): SubscriptionModel {
		return $this->where('contract', ...$data);
	}

	public function whereCustomer(...$data): SubscriptionModel {
		return $this->where('customer', ...$data);
	}

	public function whereCustomerProducer(...$data): SubscriptionModel {
		return $this->where('customerProducer', ...$data);
	}

	public function whereCustomerSecond(...$data): SubscriptionModel {
		return $this->where('customerSecond', ...$data);
	}

	public function whereSecondPickup(...$data): SubscriptionModel {
		return $this->where('secondPickup', ...$data);
	}

	public function whereSecondPayment(...$data): SubscriptionModel {
		return $this->where('secondPayment', ...$data);
	}

	public function whereSecondFrom(...$data): SubscriptionModel {
		return $this->where('secondFrom', ...$data);
	}

	public function whereSecondLeftName(...$data): SubscriptionModel {
		return $this->where('secondLeftName', ...$data);
	}

	public function whereSecondLeftAt(...$data): SubscriptionModel {
		return $this->where('secondLeftAt', ...$data);
	}

	public function whereProduct(...$data): SubscriptionModel {
		return $this->where('product', ...$data);
	}

	public function whereUnitPrice(...$data): SubscriptionModel {
		return $this->where('unitPrice', ...$data);
	}

	public function whereNumber(...$data): SubscriptionModel {
		return $this->where('number', ...$data);
	}

	public function whereParts(...$data): SubscriptionModel {
		return $this->where('parts', ...$data);
	}

	public function whereShopPoint(...$data): SubscriptionModel {
		return $this->where('shopPoint', ...$data);
	}

	public function whereStartAt(...$data): SubscriptionModel {
		return $this->where('startAt', ...$data);
	}

	public function whereEndAt(...$data): SubscriptionModel {
		return $this->where('endAt', ...$data);
	}

	public function wherePaymentMode(...$data): SubscriptionModel {
		return $this->where('paymentMode', ...$data);
	}

	public function whereInvoicing(...$data): SubscriptionModel {
		return $this->where('invoicing', ...$data);
	}

	public function wherePaymentCount(...$data): SubscriptionModel {
		return $this->where('paymentCount', ...$data);
	}

	public function whereAbsencesSigned(...$data): SubscriptionModel {
		return $this->where('absencesSigned', ...$data);
	}

	public function whereAbsencesBefore(...$data): SubscriptionModel {
		return $this->where('absencesBefore', ...$data);
	}

	public function whereStatus(...$data): SubscriptionModel {
		return $this->where('status', ...$data);
	}

	public function whereSignedAt(...$data): SubscriptionModel {
		return $this->where('signedAt', ...$data);
	}

	public function whereCanceledAt(...$data): SubscriptionModel {
		return $this->where('canceledAt', ...$data);
	}

	public function whereCanceledReason(...$data): SubscriptionModel {
		return $this->where('canceledReason', ...$data);
	}

	public function whereCanceledBy(...$data): SubscriptionModel {
		return $this->where('canceledBy', ...$data);
	}

	public function whereAcceptConditions(...$data): SubscriptionModel {
		return $this->where('acceptConditions', ...$data);
	}

	public function whereAcceptCharter(...$data): SubscriptionModel {
		return $this->where('acceptCharter', ...$data);
	}

	public function whereRemindPayment(...$data): SubscriptionModel {
		return $this->where('remindPayment', ...$data);
	}

	public function whereRenewedFrom(...$data): SubscriptionModel {
		return $this->where('renewedFrom', ...$data);
	}

	public function whereInvitedAt(...$data): SubscriptionModel {
		return $this->where('invitedAt', ...$data);
	}

	public function whereDeclinedAt(...$data): SubscriptionModel {
		return $this->where('declinedAt', ...$data);
	}

	public function whereChecksRemindedAt(...$data): SubscriptionModel {
		return $this->where('checksRemindedAt', ...$data);
	}

	public function whereCreatedAt(...$data): SubscriptionModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class SubscriptionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Subscription {

		$e = new Subscription();

		if(empty($id)) {
			Subscription::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Subscription::getSelection();
		}

		if(Subscription::model()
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
			$properties = Subscription::getSelection();
		}

		if($sort !== NULL) {
			Subscription::model()->sort($sort);
		}

		return Subscription::model()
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

	public static function getNewElement(array $properties = []): Subscription {

		return new Subscription($properties);

	}

	public static function create(Subscription $e): void {

		Subscription::model()->insert($e);

	}

	public static function update(Subscription $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Subscription::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Subscription $e, array $properties): void {

		self::$affected = Subscription::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Subscription $e): void {

		$e->expects(['id']);

		self::$affected = Subscription::model()->delete($e);

	}

}


class SubscriptionPage extends \ModulePage {

	protected string $module = 'amap\Subscription';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SubscriptionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SubscriptionLib::getPropertiesUpdate()
		);
	}

}
?>