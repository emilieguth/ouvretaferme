<?php
namespace payment;

abstract class PaymentElement extends \Element {

	use \FilterElement;

	private static ?PaymentModel $model = NULL;

	const SALE = 'sale';
	const INVOICE = 'invoice';
	const WALLET = 'wallet';
	const INVOICING = 'invoicing';

	const FINAL = 'final';
	const DEPOSIT = 'deposit';

	const NOT_PAID = 'not-paid';
	const PAID = 'paid';
	const FAILED = 'failed';

	const WAITING = 'waiting';
	const VALID = 'valid';
	const IGNORED = 'ignored';

	const AUTOMATIC = 'automatic';
	const NOTHING = 'nothing';

	public static function getSelection(): array {
		return Payment::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PaymentModel {
		if(self::$model === NULL) {
			self::$model = new PaymentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Payment::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PaymentModel extends \ModuleModel {

	protected string $module = 'payment\Payment';
	protected string $package = 'payment';
	protected string $table = 'payment';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'source' => ['enum', [\payment\Payment::SALE, \payment\Payment::INVOICE, \payment\Payment::WALLET, \payment\Payment::INVOICING], 'cast' => 'enum'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'invoice' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'invoiceProfile' => ['enum', [\payment\Payment::FINAL, \payment\Payment::DEPOSIT], 'null' => TRUE, 'cast' => 'enum'],
			'invoiceFinal' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'null' => TRUE, 'cast' => 'element'],
			'wallet' => ['element32', 'payment\Wallet', 'null' => TRUE, 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'amountIncludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'method' => ['element32', 'payment\Method', 'cast' => 'element'],
			'methodName' => ['text8', 'cast' => 'string'],
			'methodWallet' => ['element32', 'payment\Wallet', 'null' => TRUE, 'cast' => 'element'],
			'onlineCheckoutId' => ['text8', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'externalId' => ['text8', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\payment\Payment::NOT_PAID, \payment\Payment::PAID, \payment\Payment::FAILED], 'cast' => 'enum'],
			'cash' => ['element32', 'cash\Cash', 'null' => TRUE, 'cast' => 'element'],
			'register' => ['element32', 'cash\Register', 'null' => TRUE, 'cast' => 'element'],
			'cashStatus' => ['enum', [\payment\Payment::WAITING, \payment\Payment::VALID, \payment\Payment::IGNORED], 'cast' => 'enum'],
			'paidAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'cashflow' => ['element32', 'bank\Cashflow', 'null' => TRUE, 'cast' => 'element'],
			'accountingHash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'accountingDifference' => ['enum', [\payment\Payment::AUTOMATIC, \payment\Payment::NOTHING], 'null' => TRUE, 'cast' => 'enum'],
			'accountingIgnoredAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'partnerId' => ['int64', 'null' => TRUE, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatable' => ['bool', 'cast' => 'bool'],
			'onlineRefunded' => ['bool', 'cast' => 'bool'],
			'locked' => ['bool', 'cast' => 'bool'],
			'closed' => ['bool', 'cast' => 'bool'],
			'closedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'source', 'sale', 'invoice', 'invoiceProfile', 'invoiceFinal', 'invoicing', 'wallet', 'customer', 'structure', 'amountIncludingVat', 'method', 'methodName', 'methodWallet', 'onlineCheckoutId', 'externalId', 'status', 'cash', 'register', 'cashStatus', 'paidAt', 'cashflow', 'accountingHash', 'accountingDifference', 'accountingIgnoredAt', 'partnerId', 'createdAt', 'updatable', 'onlineRefunded', 'locked', 'closed', 'closedAt'
		]);

		$this->propertiesToModule += [
			'sale' => 'selling\Sale',
			'invoice' => 'selling\Invoice',
			'invoiceFinal' => 'selling\Invoice',
			'invoicing' => 'invoicing\Invoicing',
			'wallet' => 'payment\Wallet',
			'customer' => 'selling\Customer',
			'structure' => 'structure\Structure',
			'method' => 'payment\Method',
			'methodWallet' => 'payment\Wallet',
			'cash' => 'cash\Cash',
			'register' => 'cash\Register',
			'cashflow' => 'bank\Cashflow',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure'],
			['sale'],
			['invoice'],
			['invoicing'],
			['invoiceFinal'],
			['accountingHash'],
			['wallet'],
			['structure', 'paidAt'],
			['structure', 'source']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['onlineCheckoutId'],
			['externalId']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'cashStatus' :
				return Payment::WAITING;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatable' :
				return TRUE;

			case 'onlineRefunded' :
				return FALSE;

			case 'locked' :
				return FALSE;

			case 'closed' :
				return FALSE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'source' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'invoiceProfile' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'cashStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'accountingDifference' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): PaymentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PaymentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PaymentModel {
		return $this->where('id', ...$data);
	}

	public function whereSource(...$data): PaymentModel {
		return $this->where('source', ...$data);
	}

	public function whereSale(...$data): PaymentModel {
		return $this->where('sale', ...$data);
	}

	public function whereInvoice(...$data): PaymentModel {
		return $this->where('invoice', ...$data);
	}

	public function whereInvoiceProfile(...$data): PaymentModel {
		return $this->where('invoiceProfile', ...$data);
	}

	public function whereInvoiceFinal(...$data): PaymentModel {
		return $this->where('invoiceFinal', ...$data);
	}

	public function whereInvoicing(...$data): PaymentModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereWallet(...$data): PaymentModel {
		return $this->where('wallet', ...$data);
	}

	public function whereCustomer(...$data): PaymentModel {
		return $this->where('customer', ...$data);
	}

	public function whereStructure(...$data): PaymentModel {
		return $this->where('structure', ...$data);
	}

	public function whereAmountIncludingVat(...$data): PaymentModel {
		return $this->where('amountIncludingVat', ...$data);
	}

	public function whereMethod(...$data): PaymentModel {
		return $this->where('method', ...$data);
	}

	public function whereMethodName(...$data): PaymentModel {
		return $this->where('methodName', ...$data);
	}

	public function whereMethodWallet(...$data): PaymentModel {
		return $this->where('methodWallet', ...$data);
	}

	public function whereOnlineCheckoutId(...$data): PaymentModel {
		return $this->where('onlineCheckoutId', ...$data);
	}

	public function whereExternalId(...$data): PaymentModel {
		return $this->where('externalId', ...$data);
	}

	public function whereStatus(...$data): PaymentModel {
		return $this->where('status', ...$data);
	}

	public function whereCash(...$data): PaymentModel {
		return $this->where('cash', ...$data);
	}

	public function whereRegister(...$data): PaymentModel {
		return $this->where('register', ...$data);
	}

	public function whereCashStatus(...$data): PaymentModel {
		return $this->where('cashStatus', ...$data);
	}

	public function wherePaidAt(...$data): PaymentModel {
		return $this->where('paidAt', ...$data);
	}

	public function whereCashflow(...$data): PaymentModel {
		return $this->where('cashflow', ...$data);
	}

	public function whereAccountingHash(...$data): PaymentModel {
		return $this->where('accountingHash', ...$data);
	}

	public function whereAccountingDifference(...$data): PaymentModel {
		return $this->where('accountingDifference', ...$data);
	}

	public function whereAccountingIgnoredAt(...$data): PaymentModel {
		return $this->where('accountingIgnoredAt', ...$data);
	}

	public function wherePartnerId(...$data): PaymentModel {
		return $this->where('partnerId', ...$data);
	}

	public function whereCreatedAt(...$data): PaymentModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatable(...$data): PaymentModel {
		return $this->where('updatable', ...$data);
	}

	public function whereOnlineRefunded(...$data): PaymentModel {
		return $this->where('onlineRefunded', ...$data);
	}

	public function whereLocked(...$data): PaymentModel {
		return $this->where('locked', ...$data);
	}

	public function whereClosed(...$data): PaymentModel {
		return $this->where('closed', ...$data);
	}

	public function whereClosedAt(...$data): PaymentModel {
		return $this->where('closedAt', ...$data);
	}


}


abstract class PaymentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Payment {

		$e = new Payment();

		if(empty($id)) {
			Payment::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Payment::getSelection();
		}

		if(Payment::model()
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
			$properties = Payment::getSelection();
		}

		if($sort !== NULL) {
			Payment::model()->sort($sort);
		}

		return Payment::model()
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

	public static function getNewElement(array $properties = []): Payment {

		return new Payment($properties);

	}

	public static function create(Payment $e): void {

		Payment::model()->insert($e);

	}

	public static function update(Payment $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Payment::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Payment $e, array $properties): void {

		self::$affected = Payment::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Payment $e): void {

		$e->expects(['id']);

		self::$affected = Payment::model()->delete($e);

	}

}


class PaymentPage extends \ModulePage {

	protected string $module = 'payment\Payment';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PaymentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PaymentLib::getPropertiesUpdate()
		);
	}

}
?>