<?php
namespace payment;

abstract class WalletElement extends \Element {

	use \FilterElement;

	private static ?WalletModel $model = NULL;

	const INITIAL = 'initial';
	const IN_MANUAL = 'in-manual';
	const IN_GIFT_VOUCHER = 'in-gift-voucher';
	const IN_PAYMENT = 'in-payment';
	const IN_OVERPAID = 'in-overpaid';
	const OUT_SALE = 'out-sale';
	const OUT_INVOICE = 'out-invoice';
	const OUT_MANUAL = 'out-manual';
	const OUT_PAYMENT = 'out-payment';
	const OUT_OVERPAID = 'out-overpaid';

	public static function getSelection(): array {
		return Wallet::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): WalletModel {
		if(self::$model === NULL) {
			self::$model = new WalletModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Wallet::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class WalletModel extends \ModuleModel {

	protected string $module = 'payment\Wallet';
	protected string $package = 'payment';
	protected string $table = 'paymentWallet';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'customer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'balance' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'source' => ['enum', [\payment\Wallet::INITIAL, \payment\Wallet::IN_MANUAL, \payment\Wallet::IN_GIFT_VOUCHER, \payment\Wallet::IN_PAYMENT, \payment\Wallet::IN_OVERPAID, \payment\Wallet::OUT_SALE, \payment\Wallet::OUT_INVOICE, \payment\Wallet::OUT_MANUAL, \payment\Wallet::OUT_PAYMENT, \payment\Wallet::OUT_OVERPAID], 'cast' => 'enum'],
			'payment' => ['element32', 'payment\Payment', 'null' => TRUE, 'cast' => 'element'],
			'accountNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'invoice' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'cashflow' => ['element32', 'bank\Cashflow', 'null' => TRUE, 'cast' => 'element'],
			'description' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'accountingHash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'customer', 'structure', 'balance', 'amount', 'source', 'payment', 'accountNumber', 'sale', 'invoice', 'cashflow', 'description', 'accountingHash', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'customer' => 'selling\Customer',
			'structure' => 'structure\Structure',
			'payment' => 'payment\Payment',
			'sale' => 'selling\Sale',
			'invoice' => 'selling\Invoice',
			'cashflow' => 'bank\Cashflow',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['customer'],
			['accountingHash']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'source' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): WalletModel {
		return parent::select(...$fields);
	}

	public function where(...$data): WalletModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): WalletModel {
		return $this->where('id', ...$data);
	}

	public function whereCustomer(...$data): WalletModel {
		return $this->where('customer', ...$data);
	}

	public function whereStructure(...$data): WalletModel {
		return $this->where('structure', ...$data);
	}

	public function whereBalance(...$data): WalletModel {
		return $this->where('balance', ...$data);
	}

	public function whereAmount(...$data): WalletModel {
		return $this->where('amount', ...$data);
	}

	public function whereSource(...$data): WalletModel {
		return $this->where('source', ...$data);
	}

	public function wherePayment(...$data): WalletModel {
		return $this->where('payment', ...$data);
	}

	public function whereAccountNumber(...$data): WalletModel {
		return $this->where('accountNumber', ...$data);
	}

	public function whereSale(...$data): WalletModel {
		return $this->where('sale', ...$data);
	}

	public function whereInvoice(...$data): WalletModel {
		return $this->where('invoice', ...$data);
	}

	public function whereCashflow(...$data): WalletModel {
		return $this->where('cashflow', ...$data);
	}

	public function whereDescription(...$data): WalletModel {
		return $this->where('description', ...$data);
	}

	public function whereAccountingHash(...$data): WalletModel {
		return $this->where('accountingHash', ...$data);
	}

	public function whereCreatedAt(...$data): WalletModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): WalletModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class WalletCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Wallet {

		$e = new Wallet();

		if(empty($id)) {
			Wallet::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Wallet::getSelection();
		}

		if(Wallet::model()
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
			$properties = Wallet::getSelection();
		}

		if($sort !== NULL) {
			Wallet::model()->sort($sort);
		}

		return Wallet::model()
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

	public static function getNewElement(array $properties = []): Wallet {

		return new Wallet($properties);

	}

	public static function create(Wallet $e): void {

		Wallet::model()->insert($e);

	}

	public static function update(Wallet $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Wallet::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Wallet $e, array $properties): void {

		self::$affected = Wallet::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Wallet $e): void {

		$e->expects(['id']);

		self::$affected = Wallet::model()->delete($e);

	}

}


class WalletPage extends \ModulePage {

	protected string $module = 'payment\Wallet';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? WalletLib::getPropertiesCreate(),
		   $propertiesUpdate ?? WalletLib::getPropertiesUpdate()
		);
	}

}
?>