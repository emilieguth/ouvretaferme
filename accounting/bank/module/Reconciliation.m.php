<?php
namespace bank;

abstract class ReconciliationElement extends \Element {

	use \FilterElement;

	private static ?ReconciliationModel $model = NULL;

	const INVOICE = 'invoice';
	const SALE = 'sale';
	const CASH = 'cash';
	const WALLET = 'wallet';
	const INVOICING = 'invoicing';

	const WAITING = 'waiting';
	const VALID = 'valid';
	const IGNORED = 'ignored';

	public static function getSelection(): array {
		return Reconciliation::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ReconciliationModel {
		if(self::$model === NULL) {
			self::$model = new ReconciliationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Reconciliation::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ReconciliationModel extends \ModuleModel {

	protected string $module = 'bank\Reconciliation';
	protected string $package = 'bank';
	protected string $table = 'bankReconciliation';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'cashflow' => ['element32', 'bank\Cashflow', 'cast' => 'element'],
			'source' => ['enum', [\bank\Reconciliation::INVOICE, \bank\Reconciliation::SALE, \bank\Reconciliation::CASH, \bank\Reconciliation::WALLET, \bank\Reconciliation::INVOICING], 'cast' => 'enum'],
			'payment' => ['element32', 'payment\Payment', 'null' => TRUE, 'cast' => 'element'],
			'isPaymentCreated' => ['bool', 'cast' => 'bool'],
			'isPaymentUpdatable' => ['bool', 'cast' => 'bool'],
			'paymentMethod' => ['element32', 'payment\Method', 'null' => TRUE, 'cast' => 'element'],
			'invoice' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'null' => TRUE, 'cast' => 'element'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'cash' => ['element32', 'cash\Cash', 'null' => TRUE, 'cast' => 'element'],
			'cashStatus' => ['enum', [\bank\Reconciliation::WAITING, \bank\Reconciliation::VALID, \bank\Reconciliation::IGNORED], 'cast' => 'enum'],
			'wallet' => ['element32', 'payment\Wallet', 'null' => TRUE, 'cast' => 'element'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'paidAt' => ['date', 'cast' => 'string'],
			'accountingHash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'cashflow', 'source', 'payment', 'isPaymentCreated', 'isPaymentUpdatable', 'paymentMethod', 'invoice', 'invoicing', 'sale', 'cash', 'cashStatus', 'wallet', 'amount', 'paidAt', 'accountingHash', 'createdAt'
		]);

		$this->propertiesToModule += [
			'cashflow' => 'bank\Cashflow',
			'payment' => 'payment\Payment',
			'paymentMethod' => 'payment\Method',
			'invoice' => 'selling\Invoice',
			'invoicing' => 'invoicing\Invoicing',
			'sale' => 'selling\Sale',
			'cash' => 'cash\Cash',
			'wallet' => 'payment\Wallet',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['cashflow'],
			['invoice'],
			['sale'],
			['cash'],
			['wallet'],
			['accountingHash']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'isPaymentCreated' :
				return FALSE;

			case 'isPaymentUpdatable' :
				return TRUE;

			case 'cashStatus' :
				return Reconciliation::WAITING;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'source' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'cashStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ReconciliationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ReconciliationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ReconciliationModel {
		return $this->where('id', ...$data);
	}

	public function whereCashflow(...$data): ReconciliationModel {
		return $this->where('cashflow', ...$data);
	}

	public function whereSource(...$data): ReconciliationModel {
		return $this->where('source', ...$data);
	}

	public function wherePayment(...$data): ReconciliationModel {
		return $this->where('payment', ...$data);
	}

	public function whereIsPaymentCreated(...$data): ReconciliationModel {
		return $this->where('isPaymentCreated', ...$data);
	}

	public function whereIsPaymentUpdatable(...$data): ReconciliationModel {
		return $this->where('isPaymentUpdatable', ...$data);
	}

	public function wherePaymentMethod(...$data): ReconciliationModel {
		return $this->where('paymentMethod', ...$data);
	}

	public function whereInvoice(...$data): ReconciliationModel {
		return $this->where('invoice', ...$data);
	}

	public function whereInvoicing(...$data): ReconciliationModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereSale(...$data): ReconciliationModel {
		return $this->where('sale', ...$data);
	}

	public function whereCash(...$data): ReconciliationModel {
		return $this->where('cash', ...$data);
	}

	public function whereCashStatus(...$data): ReconciliationModel {
		return $this->where('cashStatus', ...$data);
	}

	public function whereWallet(...$data): ReconciliationModel {
		return $this->where('wallet', ...$data);
	}

	public function whereAmount(...$data): ReconciliationModel {
		return $this->where('amount', ...$data);
	}

	public function wherePaidAt(...$data): ReconciliationModel {
		return $this->where('paidAt', ...$data);
	}

	public function whereAccountingHash(...$data): ReconciliationModel {
		return $this->where('accountingHash', ...$data);
	}

	public function whereCreatedAt(...$data): ReconciliationModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ReconciliationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Reconciliation {

		$e = new Reconciliation();

		if(empty($id)) {
			Reconciliation::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Reconciliation::getSelection();
		}

		if(Reconciliation::model()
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
			$properties = Reconciliation::getSelection();
		}

		if($sort !== NULL) {
			Reconciliation::model()->sort($sort);
		}

		return Reconciliation::model()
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

	public static function getNewElement(array $properties = []): Reconciliation {

		return new Reconciliation($properties);

	}

	public static function create(Reconciliation $e): void {

		Reconciliation::model()->insert($e);

	}

	public static function update(Reconciliation $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Reconciliation::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Reconciliation $e, array $properties): void {

		self::$affected = Reconciliation::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Reconciliation $e): void {

		$e->expects(['id']);

		self::$affected = Reconciliation::model()->delete($e);

	}

}


class ReconciliationPage extends \ModulePage {

	protected string $module = 'bank\Reconciliation';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ReconciliationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ReconciliationLib::getPropertiesUpdate()
		);
	}

}
?>
