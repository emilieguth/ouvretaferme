<?php
namespace proof;

abstract class ProofElement extends \Element {

	use \FilterElement;

	private static ?ProofModel $model = NULL;

	const PDF = 'pdf';
	const JPEG = 'jpeg';
	const PNG = 'png';

	const ACTIVE = 'active';
	const DELETED = 'deleted';

	const READING = 'reading';
	const READ = 'read';
	const UNREADABLE = 'unreadable';
	const LOCKED = 'locked';

	const IN = 'in';
	const OUT = 'out';

	const INVOICE = 'invoice';
	const CREDIT_NOTE = 'credit-note';
	const RECEIPT = 'receipt';
	const OTHER = 'other';
	const CASH_WITHDRAWAL = 'cash-withdrawal';
	const CASH_DEPOSIT = 'cash-deposit';
	const PAYMENT_NOTICE = 'payment-notice';
	const SOCIAL_CONTRIBUTION = 'social-contribution';
	const PAYMENT_SCHEDULE = 'payment-schedule';
	const TAX_PAYMENT = 'tax-payment';
	const CHEQUE_DEPOSIT = 'cheque-deposit';
	const REMINDER = 'reminder';
	const PAYOUT_STATEMENT = 'payout-statement';
	const PAYSLIP = 'payslip';
	const BANK_STATEMENT = 'bank-statement';

	const TRANSFER = 'transfer';
	const DIRECT_DEBIT = 'direct-debit';
	const CARD = 'card';
	const CHECK = 'check';
	const CASH = 'cash';
	const BILL_EXCHANGE = 'bill-exchange';

	const THIRD_PARTY = 1;
	const NUMBER = 2;
	const DATE = 4;
	const DUE_DATE = 8;
	const AMOUNT = 16;
	const VAT = 32;
	const CURRENCY = 64;
	const DIRECTION = 128;
	const NATURE = 256;
	const PAYMENT_METHOD = 512;

	const SIREN = 2;
	const VAT_NUMBER = 8;
	const AMOUNT_DUE = 64;
	const INSTALLMENTS = 128;

	const INSURANCE = 'insurance';
	const PAYROLL = 'payroll';
	const LOAN = 'loan';
	const LEASE = 'lease';

	const ACCOUNT = 'account';
	const REAL_SERVICE = 'real-service';
	const TEST = 'test';
	const SIZE = 'size';
	const FORMAT = 'format';
	const PAGES = 'pages';
	const FILES = 'files';
	const IMPORTED = 'imported';

	const STRUCTURE = 'structure';
	const DEPOSITOR = 'depositor';

	public static function getSelection(): array {
		return Proof::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProofModel {
		if(self::$model === NULL) {
			self::$model = new ProofModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Proof::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProofModel extends \ModuleModel {

	protected string $module = 'proof\Proof';
	protected string $package = 'proof';
	protected string $table = 'proof';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'fileName' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'type' => ['enum', [\proof\Proof::PDF, \proof\Proof::JPEG, \proof\Proof::PNG], 'cast' => 'enum'],
			'size' => ['int32', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'files' => ['int8', 'min' => 1, 'max' => 15, 'cast' => 'int'],
			'status' => ['enum', [\proof\Proof::ACTIVE, \proof\Proof::DELETED], 'cast' => 'enum'],
			'erasedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'retentionDate' => ['date', 'cast' => 'string'],
			'expiresAt' => ['date', 'cast' => 'string'],
			'reading' => ['enum', [\proof\Proof::READING, \proof\Proof::READ, \proof\Proof::UNREADABLE, \proof\Proof::LOCKED], 'null' => TRUE, 'cast' => 'enum'],
			'readAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'readHash' => ['textFixed', 'min' => 40, 'max' => 40, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'direction' => ['enum', [\proof\Proof::IN, \proof\Proof::OUT], 'cast' => 'enum'],
			'nature' => ['enum', [\proof\Proof::INVOICE, \proof\Proof::CREDIT_NOTE, \proof\Proof::RECEIPT, \proof\Proof::OTHER, \proof\Proof::CASH_WITHDRAWAL, \proof\Proof::CASH_DEPOSIT, \proof\Proof::PAYMENT_NOTICE, \proof\Proof::SOCIAL_CONTRIBUTION, \proof\Proof::PAYMENT_SCHEDULE, \proof\Proof::TAX_PAYMENT, \proof\Proof::CHEQUE_DEPOSIT, \proof\Proof::REMINDER, \proof\Proof::PAYOUT_STATEMENT, \proof\Proof::PAYSLIP, \proof\Proof::BANK_STATEMENT], 'null' => TRUE, 'cast' => 'enum'],
			'thirdPartyName' => ['text8', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'thirdPartyNameDoubtful' => ['text8', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'siren' => ['textFixed', 'min' => 9, 'max' => 9, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'siret' => ['textFixed', 'min' => 14, 'max' => 14, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'vatNumber' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'number' => ['text8', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'numberKey' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'date' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'dueDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'amountDueForPayment' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'installments' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'vatByRate' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'vatAutoLiquidation' => ['bool', 'cast' => 'bool'],
			'currency' => ['textFixed', 'min' => 3, 'max' => 3, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'paymentMethod' => ['enum', [\proof\Proof::TRANSFER, \proof\Proof::DIRECT_DEBIT, \proof\Proof::CARD, \proof\Proof::CHECK, \proof\Proof::CASH, \proof\Proof::BILL_EXCHANGE], 'null' => TRUE, 'cast' => 'enum'],
			'text' => ['text24', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'thirdParty' => ['element32', 'thirdParty\ThirdParty', 'null' => TRUE, 'cast' => 'element'],
			'associate' => ['element32', 'thirdParty\ThirdParty', 'null' => TRUE, 'cast' => 'element'],
			'edited' => ['set', [\proof\Proof::THIRD_PARTY, \proof\Proof::NUMBER, \proof\Proof::DATE, \proof\Proof::DUE_DATE, \proof\Proof::AMOUNT, \proof\Proof::VAT, \proof\Proof::CURRENCY, \proof\Proof::DIRECTION, \proof\Proof::NATURE, \proof\Proof::PAYMENT_METHOD], 'cast' => 'set'],
			'doubted' => ['set', [\proof\Proof::THIRD_PARTY, \proof\Proof::SIREN, \proof\Proof::VAT_NUMBER, \proof\Proof::AMOUNT, \proof\Proof::VAT, \proof\Proof::DATE, \proof\Proof::AMOUNT_DUE, \proof\Proof::INSTALLMENTS], 'cast' => 'set'],
			'duplicateOf' => ['element32', 'proof\Proof', 'null' => TRUE, 'cast' => 'element'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'null' => TRUE, 'cast' => 'element'],
			'folder' => ['enum', [\proof\Proof::INSURANCE, \proof\Proof::PAYROLL, \proof\Proof::LOAN, \proof\Proof::LEASE], 'null' => TRUE, 'cast' => 'enum'],
			'customFolder' => ['element32', 'proof\Folder', 'null' => TRUE, 'cast' => 'element'],
			'email' => ['element32', 'proof\Email', 'null' => TRUE, 'cast' => 'element'],
			'bankImport' => ['element32', 'bank\Import', 'null' => TRUE, 'cast' => 'element'],
			'bankImportRefusal' => ['enum', [\proof\Proof::ACCOUNT, \proof\Proof::REAL_SERVICE, \proof\Proof::TEST, \proof\Proof::SIZE, \proof\Proof::FORMAT, \proof\Proof::LOCKED, \proof\Proof::UNREADABLE, \proof\Proof::PAGES, \proof\Proof::FILES, \proof\Proof::IMPORTED], 'null' => TRUE, 'cast' => 'enum'],
			'payer' => ['enum', [\proof\Proof::STRUCTURE, \proof\Proof::DEPOSITOR], 'null' => TRUE, 'cast' => 'enum'],
			'deletedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'fileName', 'name', 'type', 'size', 'files', 'status', 'erasedAt', 'retentionDate', 'expiresAt', 'reading', 'readAt', 'readHash', 'direction', 'nature', 'thirdPartyName', 'thirdPartyNameDoubtful', 'siren', 'siret', 'vatNumber', 'number', 'numberKey', 'date', 'dueDate', 'amount', 'amountDueForPayment', 'installments', 'vatByRate', 'vatAutoLiquidation', 'currency', 'paymentMethod', 'text', 'thirdParty', 'associate', 'edited', 'doubted', 'duplicateOf', 'invoicing', 'folder', 'customFolder', 'email', 'bankImport', 'bankImportRefusal', 'payer', 'deletedAt', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'thirdParty' => 'thirdParty\ThirdParty',
			'associate' => 'thirdParty\ThirdParty',
			'duplicateOf' => 'proof\Proof',
			'invoicing' => 'invoicing\Invoicing',
			'customFolder' => 'proof\Folder',
			'email' => 'proof\Email',
			'bankImport' => 'bank\Import',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['status'],
			['reading'],
			['thirdPartyName'],
			['siren'],
			['vatNumber'],
			['thirdParty', 'numberKey'],
			['invoicing'],
			['duplicateOf'],
			['folder'],
			['customFolder'],
			['email'],
			['bankImport'],
			['createdBy']
		]);

		$this->searchConstraints = array_merge($this->searchConstraints, [
			['text']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'files' :
				return 1;

			case 'status' :
				return Proof::ACTIVE;

			case 'direction' :
				return Proof::IN;

			case 'vatAutoLiquidation' :
				return FALSE;

			case 'edited' :
				return new \Set(0);

			case 'doubted' :
				return new \Set(0);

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

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'reading' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'direction' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'nature' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'installments' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'vatByRate' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'paymentMethod' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'folder' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'bankImportRefusal' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'payer' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'installments' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'vatByRate' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): ProofModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProofModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProofModel {
		return $this->where('id', ...$data);
	}

	public function whereFileName(...$data): ProofModel {
		return $this->where('fileName', ...$data);
	}

	public function whereName(...$data): ProofModel {
		return $this->where('name', ...$data);
	}

	public function whereType(...$data): ProofModel {
		return $this->where('type', ...$data);
	}

	public function whereSize(...$data): ProofModel {
		return $this->where('size', ...$data);
	}

	public function whereFiles(...$data): ProofModel {
		return $this->where('files', ...$data);
	}

	public function whereStatus(...$data): ProofModel {
		return $this->where('status', ...$data);
	}

	public function whereErasedAt(...$data): ProofModel {
		return $this->where('erasedAt', ...$data);
	}

	public function whereRetentionDate(...$data): ProofModel {
		return $this->where('retentionDate', ...$data);
	}

	public function whereExpiresAt(...$data): ProofModel {
		return $this->where('expiresAt', ...$data);
	}

	public function whereReading(...$data): ProofModel {
		return $this->where('reading', ...$data);
	}

	public function whereReadAt(...$data): ProofModel {
		return $this->where('readAt', ...$data);
	}

	public function whereReadHash(...$data): ProofModel {
		return $this->where('readHash', ...$data);
	}

	public function whereDirection(...$data): ProofModel {
		return $this->where('direction', ...$data);
	}

	public function whereNature(...$data): ProofModel {
		return $this->where('nature', ...$data);
	}

	public function whereThirdPartyName(...$data): ProofModel {
		return $this->where('thirdPartyName', ...$data);
	}

	public function whereThirdPartyNameDoubtful(...$data): ProofModel {
		return $this->where('thirdPartyNameDoubtful', ...$data);
	}

	public function whereSiren(...$data): ProofModel {
		return $this->where('siren', ...$data);
	}

	public function whereSiret(...$data): ProofModel {
		return $this->where('siret', ...$data);
	}

	public function whereVatNumber(...$data): ProofModel {
		return $this->where('vatNumber', ...$data);
	}

	public function whereNumber(...$data): ProofModel {
		return $this->where('number', ...$data);
	}

	public function whereNumberKey(...$data): ProofModel {
		return $this->where('numberKey', ...$data);
	}

	public function whereDate(...$data): ProofModel {
		return $this->where('date', ...$data);
	}

	public function whereDueDate(...$data): ProofModel {
		return $this->where('dueDate', ...$data);
	}

	public function whereAmount(...$data): ProofModel {
		return $this->where('amount', ...$data);
	}

	public function whereAmountDueForPayment(...$data): ProofModel {
		return $this->where('amountDueForPayment', ...$data);
	}

	public function whereInstallments(...$data): ProofModel {
		return $this->where('installments', ...$data);
	}

	public function whereVatByRate(...$data): ProofModel {
		return $this->where('vatByRate', ...$data);
	}

	public function whereVatAutoLiquidation(...$data): ProofModel {
		return $this->where('vatAutoLiquidation', ...$data);
	}

	public function whereCurrency(...$data): ProofModel {
		return $this->where('currency', ...$data);
	}

	public function wherePaymentMethod(...$data): ProofModel {
		return $this->where('paymentMethod', ...$data);
	}

	public function whereText(...$data): ProofModel {
		return $this->where('text', ...$data);
	}

	public function whereThirdParty(...$data): ProofModel {
		return $this->where('thirdParty', ...$data);
	}

	public function whereAssociate(...$data): ProofModel {
		return $this->where('associate', ...$data);
	}

	public function whereEdited(...$data): ProofModel {
		return $this->where('edited', ...$data);
	}

	public function whereDoubted(...$data): ProofModel {
		return $this->where('doubted', ...$data);
	}

	public function whereDuplicateOf(...$data): ProofModel {
		return $this->where('duplicateOf', ...$data);
	}

	public function whereInvoicing(...$data): ProofModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereFolder(...$data): ProofModel {
		return $this->where('folder', ...$data);
	}

	public function whereCustomFolder(...$data): ProofModel {
		return $this->where('customFolder', ...$data);
	}

	public function whereEmail(...$data): ProofModel {
		return $this->where('email', ...$data);
	}

	public function whereBankImport(...$data): ProofModel {
		return $this->where('bankImport', ...$data);
	}

	public function whereBankImportRefusal(...$data): ProofModel {
		return $this->where('bankImportRefusal', ...$data);
	}

	public function wherePayer(...$data): ProofModel {
		return $this->where('payer', ...$data);
	}

	public function whereDeletedAt(...$data): ProofModel {
		return $this->where('deletedAt', ...$data);
	}

	public function whereCreatedAt(...$data): ProofModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ProofModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ProofCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Proof {

		$e = new Proof();

		if(empty($id)) {
			Proof::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Proof::getSelection();
		}

		if(Proof::model()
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
			$properties = Proof::getSelection();
		}

		if($sort !== NULL) {
			Proof::model()->sort($sort);
		}

		return Proof::model()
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

	public static function getNewElement(array $properties = []): Proof {

		return new Proof($properties);

	}

	public static function create(Proof $e): void {

		Proof::model()->insert($e);

	}

	public static function update(Proof $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Proof::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Proof $e, array $properties): void {

		self::$affected = Proof::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Proof $e): void {

		$e->expects(['id']);

		self::$affected = Proof::model()->delete($e);

	}

}


class ProofPage extends \ModulePage {

	protected string $module = 'proof\Proof';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProofLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProofLib::getPropertiesUpdate()
		);
	}

}
?>