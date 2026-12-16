<?php
namespace cash;

abstract class CashElement extends \Element {

	use \FilterElement;

	private static ?CashModel $model = NULL;

	const DEBIT = 'debit';
	const CREDIT = 'credit';

	const BANK_MANUAL = 'bank-manual';
	const BANK_CASHFLOW = 'bank-cashflow';
	const PRIVATE = 'private';
	const OTHER = 'other';
	const INITIAL = 'initial';
	const BALANCE = 'balance';
	const WALLET = 'wallet';
	const BUY_MANUAL = 'buy-manual';
	const SELL_MANUAL = 'sell-manual';
	const INVOICING = 'invoicing';
	const SELL_INVOICE = 'sell-invoice';
	const SELL_SALE = 'sell-sale';
	const INITIAL_CORRECTION = 'initial-correction';

	const DRAFT = 'draft';
	const VALID = 'valid';
	const DELETED = 'deleted';

	const NOT_REQUIRED = 'not-required';
	const MISSING = 'missing';

	const LOST = 'lost';
	const NOT_RECEIVED = 'not-received';

	public static function getSelection(): array {
		return Cash::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CashModel {
		if(self::$model === NULL) {
			self::$model = new CashModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Cash::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CashModel extends \ModuleModel {

	protected string $module = 'cash\Cash';
	protected string $package = 'cash';
	protected string $table = 'cash';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'register' => ['element32', 'cash\Register', 'cast' => 'element'],
			'date' => ['date', 'cast' => 'string'],
			'balance' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'amountIncludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'cast' => 'float'],
			'amountExcludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'position' => ['int32', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'type' => ['enum', [\cash\Cash::DEBIT, \cash\Cash::CREDIT], 'cast' => 'enum'],
			'hasVat' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'vat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'vatRate' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => -999.99, 'max' => 999.99, 'null' => TRUE, 'cast' => 'float'],
			'vatAutoLiquidation' => ['bool', 'cast' => 'bool'],
			'description' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'source' => ['enum', [\cash\Cash::BANK_MANUAL, \cash\Cash::BANK_CASHFLOW, \cash\Cash::PRIVATE, \cash\Cash::OTHER, \cash\Cash::INITIAL, \cash\Cash::BALANCE, \cash\Cash::WALLET, \cash\Cash::BUY_MANUAL, \cash\Cash::SELL_MANUAL, \cash\Cash::INVOICING, \cash\Cash::SELL_INVOICE, \cash\Cash::SELL_SALE, \cash\Cash::INITIAL_CORRECTION], 'cast' => 'enum'],
			'cashflow' => ['element32', 'bank\Cashflow', 'null' => TRUE, 'cast' => 'element'],
			'transaction' => ['element32', 'cash\Transaction', 'null' => TRUE, 'cast' => 'element'],
			'invoice' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'null' => TRUE, 'cast' => 'element'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'thirdParty' => ['element32', 'thirdParty\ThirdParty', 'null' => TRUE, 'cast' => 'element'],
			'payment' => ['element32', 'payment\Payment', 'null' => TRUE, 'cast' => 'element'],
			'wallet' => ['element32', 'payment\Wallet', 'null' => TRUE, 'cast' => 'element'],
			'accountNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'accountingHash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\cash\Cash::DRAFT, \cash\Cash::VALID, \cash\Cash::DELETED], 'cast' => 'enum'],
			'proofStatus' => ['enum', [\cash\Cash::NOT_REQUIRED, \cash\Cash::MISSING], 'null' => TRUE, 'cast' => 'enum'],
			'proofReason' => ['enum', [\cash\Cash::LOST, \cash\Cash::NOT_RECEIVED, \cash\Cash::OTHER], 'null' => TRUE, 'cast' => 'enum'],
			'proofReasonText' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'isWithoutProof' => ['bool', 'cast' => 'bool'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'register', 'date', 'balance', 'amountIncludingVat', 'amountExcludingVat', 'position', 'type', 'hasVat', 'vat', 'vatRate', 'vatAutoLiquidation', 'description', 'source', 'cashflow', 'transaction', 'invoice', 'invoicing', 'sale', 'customer', 'thirdParty', 'payment', 'wallet', 'accountNumber', 'accountingHash', 'status', 'proofStatus', 'proofReason', 'proofReasonText', 'isWithoutProof', 'createdAt'
		]);

		$this->propertiesToModule += [
			'register' => 'cash\Register',
			'cashflow' => 'bank\Cashflow',
			'transaction' => 'cash\Transaction',
			'invoice' => 'selling\Invoice',
			'invoicing' => 'invoicing\Invoicing',
			'sale' => 'selling\Sale',
			'customer' => 'selling\Customer',
			'thirdParty' => 'thirdParty\ThirdParty',
			'payment' => 'payment\Payment',
			'wallet' => 'payment\Wallet',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['register'],
			['register', 'transaction'],
			['sale'],
			['invoice'],
			['payment'],
			['accountingHash'],
			['transaction'],
			['cashflow']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'vatAutoLiquidation' :
				return FALSE;

			case 'isWithoutProof' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'source' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'proofStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'proofReason' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): CashModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CashModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CashModel {
		return $this->where('id', ...$data);
	}

	public function whereRegister(...$data): CashModel {
		return $this->where('register', ...$data);
	}

	public function whereDate(...$data): CashModel {
		return $this->where('date', ...$data);
	}

	public function whereBalance(...$data): CashModel {
		return $this->where('balance', ...$data);
	}

	public function whereAmountIncludingVat(...$data): CashModel {
		return $this->where('amountIncludingVat', ...$data);
	}

	public function whereAmountExcludingVat(...$data): CashModel {
		return $this->where('amountExcludingVat', ...$data);
	}

	public function wherePosition(...$data): CashModel {
		return $this->where('position', ...$data);
	}

	public function whereType(...$data): CashModel {
		return $this->where('type', ...$data);
	}

	public function whereHasVat(...$data): CashModel {
		return $this->where('hasVat', ...$data);
	}

	public function whereVat(...$data): CashModel {
		return $this->where('vat', ...$data);
	}

	public function whereVatRate(...$data): CashModel {
		return $this->where('vatRate', ...$data);
	}

	public function whereVatAutoLiquidation(...$data): CashModel {
		return $this->where('vatAutoLiquidation', ...$data);
	}

	public function whereDescription(...$data): CashModel {
		return $this->where('description', ...$data);
	}

	public function whereSource(...$data): CashModel {
		return $this->where('source', ...$data);
	}

	public function whereCashflow(...$data): CashModel {
		return $this->where('cashflow', ...$data);
	}

	public function whereTransaction(...$data): CashModel {
		return $this->where('transaction', ...$data);
	}

	public function whereInvoice(...$data): CashModel {
		return $this->where('invoice', ...$data);
	}

	public function whereInvoicing(...$data): CashModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereSale(...$data): CashModel {
		return $this->where('sale', ...$data);
	}

	public function whereCustomer(...$data): CashModel {
		return $this->where('customer', ...$data);
	}

	public function whereThirdParty(...$data): CashModel {
		return $this->where('thirdParty', ...$data);
	}

	public function wherePayment(...$data): CashModel {
		return $this->where('payment', ...$data);
	}

	public function whereWallet(...$data): CashModel {
		return $this->where('wallet', ...$data);
	}

	public function whereAccountNumber(...$data): CashModel {
		return $this->where('accountNumber', ...$data);
	}

	public function whereAccountingHash(...$data): CashModel {
		return $this->where('accountingHash', ...$data);
	}

	public function whereStatus(...$data): CashModel {
		return $this->where('status', ...$data);
	}

	public function whereProofStatus(...$data): CashModel {
		return $this->where('proofStatus', ...$data);
	}

	public function whereProofReason(...$data): CashModel {
		return $this->where('proofReason', ...$data);
	}

	public function whereProofReasonText(...$data): CashModel {
		return $this->where('proofReasonText', ...$data);
	}

	public function whereIsWithoutProof(...$data): CashModel {
		return $this->where('isWithoutProof', ...$data);
	}

	public function whereCreatedAt(...$data): CashModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class CashCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Cash {

		$e = new Cash();

		if(empty($id)) {
			Cash::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Cash::getSelection();
		}

		if(Cash::model()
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
			$properties = Cash::getSelection();
		}

		if($sort !== NULL) {
			Cash::model()->sort($sort);
		}

		return Cash::model()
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

	public static function getNewElement(array $properties = []): Cash {

		return new Cash($properties);

	}

	public static function create(Cash $e): void {

		Cash::model()->insert($e);

	}

	public static function update(Cash $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Cash::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Cash $e, array $properties): void {

		self::$affected = Cash::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Cash $e): void {

		$e->expects(['id']);

		self::$affected = Cash::model()->delete($e);

	}

}


class CashPage extends \ModulePage {

	protected string $module = 'cash\Cash';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CashLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CashLib::getPropertiesUpdate()
		);
	}

}
?>