<?php
namespace cash;

abstract class TransactionElement extends \Element {

	use \FilterElement;

	private static ?TransactionModel $model = NULL;

	const STRIPE = 'stripe';
	const SUMUP = 'sumup';

	const DEBIT = 'debit';
	const CREDIT = 'credit';

	const INVOICING = 'invoicing';
	const SELL_INVOICE = 'sell-invoice';
	const SELL_SALE = 'sell-sale';
	const WALLET = 'wallet';
	const BANK_CASHFLOW = 'bank-cashflow';
	const TRANSFER = 'transfer';
	const FEE = 'fee';
	const DISPUTE = 'dispute';
	const UNCLASSIFIED = 'unclassified';
	const REFUND_FAILURE = 'refund-failure';

	const OPEN = 'open';
	const WON = 'won';
	const LOST = 'lost';

	const WAITING = 'waiting';
	const RECONCILED = 'reconciled';

	const TIME = 'time';
	const CANCELED = 'canceled';
	const CARD = 'card';
	const SUM = 'sum';
	const GROUP = 'group';

	public static function getSelection(): array {
		return Transaction::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): TransactionModel {
		if(self::$model === NULL) {
			self::$model = new TransactionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Transaction::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class TransactionModel extends \ModuleModel {

	protected string $module = 'cash\Transaction';
	protected string $package = 'cash';
	protected string $table = 'cashTransaction';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'register' => ['element32', 'cash\Register', 'cast' => 'element'],
			'partner' => ['enum', [\cash\Transaction::STRIPE, \cash\Transaction::SUMUP], 'cast' => 'enum'],
			'import' => ['element32', 'cash\Import', 'cast' => 'element'],
			'parent' => ['element32', 'cash\Transaction', 'null' => TRUE, 'cast' => 'element'],
			'paymentExternalId' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'externalId' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'balanceId' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'date' => ['datetime', 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'fee' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'type' => ['enum', [\cash\Transaction::DEBIT, \cash\Transaction::CREDIT], 'cast' => 'enum'],
			'description' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'source' => ['enum', [\cash\Transaction::INVOICING, \cash\Transaction::SELL_INVOICE, \cash\Transaction::SELL_SALE, \cash\Transaction::WALLET, \cash\Transaction::BANK_CASHFLOW, \cash\Transaction::TRANSFER, \cash\Transaction::FEE, \cash\Transaction::DISPUTE, \cash\Transaction::UNCLASSIFIED, \cash\Transaction::REFUND_FAILURE], 'null' => TRUE, 'cast' => 'enum'],
			'dispute' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'disputeStatus' => ['enum', [\cash\Transaction::OPEN, \cash\Transaction::WON, \cash\Transaction::LOST], 'null' => TRUE, 'cast' => 'enum'],
			'payment' => ['element32', 'payment\Payment', 'null' => TRUE, 'cast' => 'element'],
			'invoice' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'null' => TRUE, 'cast' => 'element'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'wallet' => ['element32', 'payment\Wallet', 'null' => TRUE, 'cast' => 'element'],
			'cashflow' => ['element32', 'bank\Cashflow', 'null' => TRUE, 'cast' => 'element'],
			'status' => ['enum', [\cash\Transaction::WAITING, \cash\Transaction::RECONCILED], 'cast' => 'enum'],
			'reconciliation' => ['enum', [\cash\Transaction::TIME, \cash\Transaction::CANCELED, \cash\Transaction::CARD, \cash\Transaction::SUM, \cash\Transaction::GROUP], 'null' => TRUE, 'cast' => 'enum'],
			'canceledPayment' => ['element32', 'payment\Payment', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'register', 'partner', 'import', 'parent', 'paymentExternalId', 'externalId', 'balanceId', 'date', 'amount', 'fee', 'type', 'description', 'source', 'dispute', 'disputeStatus', 'payment', 'invoice', 'invoicing', 'sale', 'wallet', 'cashflow', 'status', 'reconciliation', 'canceledPayment', 'createdAt'
		]);

		$this->propertiesToModule += [
			'register' => 'cash\Register',
			'import' => 'cash\Import',
			'parent' => 'cash\Transaction',
			'payment' => 'payment\Payment',
			'invoice' => 'selling\Invoice',
			'invoicing' => 'invoicing\Invoicing',
			'sale' => 'selling\Sale',
			'wallet' => 'payment\Wallet',
			'cashflow' => 'bank\Cashflow',
			'canceledPayment' => 'payment\Payment',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['import'],
			['parent'],
			['payment'],
			['cashflow'],
			['register', 'reconciliation'],
			['register', 'dispute'],
			['canceledPayment']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['register', 'externalId']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Transaction::WAITING;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'partner' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'source' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'disputeStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'reconciliation' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): TransactionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): TransactionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): TransactionModel {
		return $this->where('id', ...$data);
	}

	public function whereRegister(...$data): TransactionModel {
		return $this->where('register', ...$data);
	}

	public function wherePartner(...$data): TransactionModel {
		return $this->where('partner', ...$data);
	}

	public function whereImport(...$data): TransactionModel {
		return $this->where('import', ...$data);
	}

	public function whereParent(...$data): TransactionModel {
		return $this->where('parent', ...$data);
	}

	public function wherePaymentExternalId(...$data): TransactionModel {
		return $this->where('paymentExternalId', ...$data);
	}

	public function whereExternalId(...$data): TransactionModel {
		return $this->where('externalId', ...$data);
	}

	public function whereBalanceId(...$data): TransactionModel {
		return $this->where('balanceId', ...$data);
	}

	public function whereDate(...$data): TransactionModel {
		return $this->where('date', ...$data);
	}

	public function whereAmount(...$data): TransactionModel {
		return $this->where('amount', ...$data);
	}

	public function whereFee(...$data): TransactionModel {
		return $this->where('fee', ...$data);
	}

	public function whereType(...$data): TransactionModel {
		return $this->where('type', ...$data);
	}

	public function whereDescription(...$data): TransactionModel {
		return $this->where('description', ...$data);
	}

	public function whereSource(...$data): TransactionModel {
		return $this->where('source', ...$data);
	}

	public function whereDispute(...$data): TransactionModel {
		return $this->where('dispute', ...$data);
	}

	public function whereDisputeStatus(...$data): TransactionModel {
		return $this->where('disputeStatus', ...$data);
	}

	public function wherePayment(...$data): TransactionModel {
		return $this->where('payment', ...$data);
	}

	public function whereInvoice(...$data): TransactionModel {
		return $this->where('invoice', ...$data);
	}

	public function whereInvoicing(...$data): TransactionModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereSale(...$data): TransactionModel {
		return $this->where('sale', ...$data);
	}

	public function whereWallet(...$data): TransactionModel {
		return $this->where('wallet', ...$data);
	}

	public function whereCashflow(...$data): TransactionModel {
		return $this->where('cashflow', ...$data);
	}

	public function whereStatus(...$data): TransactionModel {
		return $this->where('status', ...$data);
	}

	public function whereReconciliation(...$data): TransactionModel {
		return $this->where('reconciliation', ...$data);
	}

	public function whereCanceledPayment(...$data): TransactionModel {
		return $this->where('canceledPayment', ...$data);
	}

	public function whereCreatedAt(...$data): TransactionModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class TransactionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Transaction {

		$e = new Transaction();

		if(empty($id)) {
			Transaction::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Transaction::getSelection();
		}

		if(Transaction::model()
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
			$properties = Transaction::getSelection();
		}

		if($sort !== NULL) {
			Transaction::model()->sort($sort);
		}

		return Transaction::model()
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

	public static function getNewElement(array $properties = []): Transaction {

		return new Transaction($properties);

	}

	public static function create(Transaction $e): void {

		Transaction::model()->insert($e);

	}

	public static function update(Transaction $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Transaction::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Transaction $e, array $properties): void {

		self::$affected = Transaction::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Transaction $e): void {

		$e->expects(['id']);

		self::$affected = Transaction::model()->delete($e);

	}

}


class TransactionPage extends \ModulePage {

	protected string $module = 'cash\Transaction';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? TransactionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? TransactionLib::getPropertiesUpdate()
		);
	}

}
?>