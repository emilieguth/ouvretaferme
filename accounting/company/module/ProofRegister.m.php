<?php
namespace company;

abstract class ProofRegisterElement extends \Element {

	use \FilterElement;

	private static ?ProofRegisterModel $model = NULL;

	const PDF = 'pdf';
	const JPEG = 'jpeg';
	const PNG = 'png';

	const READING = 'reading';
	const READ = 'read';
	const UNREADABLE = 'unreadable';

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

	const DIRECTION = 1;
	const DATE = 2;
	const AMOUNT = 4;
	const CURRENCY = 8;
	const NUMBER = 16;
	const SIREN = 32;

	const TO_ATTACH = 'to-attach';
	const SUGGESTED = 'suggested';
	const SUGGESTION_REJECTED = 'suggestion-rejected';
	const CASHFLOW = 'cashflow';
	const CASH = 'cash';
	const OPERATION = 'operation';
	const INVOICING = 'invoicing';
	const DUPLICATE = 'duplicate';
	const DISCARDED = 'discarded';
	const DELETED = 'deleted';

	const ACTIVE = 'active';

	public static function getSelection(): array {
		return ProofRegister::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProofRegisterModel {
		if(self::$model === NULL) {
			self::$model = new ProofRegisterModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ProofRegister::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProofRegisterModel extends \ModuleModel {

	protected string $module = 'company\ProofRegister';
	protected string $package = 'company';
	protected string $table = 'companyProofRegister';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'proof' => ['int32', 'cast' => 'int'],
			'type' => ['enum', [\company\ProofRegister::PDF, \company\ProofRegister::JPEG, \company\ProofRegister::PNG], 'cast' => 'enum'],
			'files' => ['int8', 'min' => 1, 'max' => 15, 'cast' => 'int'],
			'size' => ['int32', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'depositedAt' => ['datetime', 'cast' => 'string'],
			'depositedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'reading' => ['enum', [\company\ProofRegister::READING, \company\ProofRegister::READ, \company\ProofRegister::UNREADABLE], 'null' => TRUE, 'cast' => 'enum'],
			'readAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'readDirection' => ['enum', [\company\ProofRegister::IN, \company\ProofRegister::OUT], 'null' => TRUE, 'cast' => 'enum'],
			'readDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'readAmount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'readCurrency' => ['textFixed', 'min' => 3, 'max' => 3, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'readNumber' => ['text8', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'readSiren' => ['textFixed', 'min' => 9, 'max' => 9, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'direction' => ['enum', [\company\ProofRegister::IN, \company\ProofRegister::OUT], 'null' => TRUE, 'cast' => 'enum'],
			'nature' => ['enum', [\company\ProofRegister::INVOICE, \company\ProofRegister::CREDIT_NOTE, \company\ProofRegister::RECEIPT, \company\ProofRegister::OTHER, \company\ProofRegister::CASH_WITHDRAWAL, \company\ProofRegister::CASH_DEPOSIT, \company\ProofRegister::PAYMENT_NOTICE, \company\ProofRegister::SOCIAL_CONTRIBUTION, \company\ProofRegister::PAYMENT_SCHEDULE, \company\ProofRegister::TAX_PAYMENT, \company\ProofRegister::CHEQUE_DEPOSIT, \company\ProofRegister::REMINDER, \company\ProofRegister::PAYOUT_STATEMENT, \company\ProofRegister::PAYSLIP, \company\ProofRegister::BANK_STATEMENT], 'null' => TRUE, 'cast' => 'enum'],
			'date' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'currency' => ['textFixed', 'min' => 3, 'max' => 3, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'number' => ['text8', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'siren' => ['textFixed', 'min' => 9, 'max' => 9, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'thirdPartyName' => ['text8', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'corrected' => ['set', [\company\ProofRegister::DIRECTION, \company\ProofRegister::DATE, \company\ProofRegister::AMOUNT, \company\ProofRegister::CURRENCY, \company\ProofRegister::NUMBER, \company\ProofRegister::SIREN], 'cast' => 'set'],
			'outcome' => ['enum', [\company\ProofRegister::TO_ATTACH, \company\ProofRegister::SUGGESTED, \company\ProofRegister::SUGGESTION_REJECTED, \company\ProofRegister::CASHFLOW, \company\ProofRegister::CASH, \company\ProofRegister::OPERATION, \company\ProofRegister::INVOICING, \company\ProofRegister::DUPLICATE, \company\ProofRegister::DISCARDED, \company\ProofRegister::DELETED], 'cast' => 'enum'],
			'suggestionAccepted' => ['bool', 'cast' => 'bool'],
			'attachedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'outcomeAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\company\ProofRegister::ACTIVE, \company\ProofRegister::DISCARDED, \company\ProofRegister::DELETED], 'cast' => 'enum'],
			'erasedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'deletedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'excluded' => ['bool', 'cast' => 'bool'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'proof', 'type', 'files', 'size', 'depositedAt', 'depositedBy', 'reading', 'readAt', 'readDirection', 'readDate', 'readAmount', 'readCurrency', 'readNumber', 'readSiren', 'direction', 'nature', 'date', 'amount', 'currency', 'number', 'siren', 'thirdPartyName', 'corrected', 'outcome', 'suggestionAccepted', 'attachedAt', 'outcomeAt', 'status', 'erasedAt', 'deletedAt', 'excluded', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'depositedBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure', 'proof']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'corrected' :
				return new \Set(0);

			case 'outcome' :
				return ProofRegister::TO_ATTACH;

			case 'suggestionAccepted' :
				return FALSE;

			case 'status' :
				return ProofRegister::ACTIVE;

			case 'excluded' :
				return FALSE;

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'reading' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'readDirection' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'direction' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'nature' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'outcome' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ProofRegisterModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProofRegisterModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProofRegisterModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): ProofRegisterModel {
		return $this->where('structure', ...$data);
	}

	public function whereProof(...$data): ProofRegisterModel {
		return $this->where('proof', ...$data);
	}

	public function whereType(...$data): ProofRegisterModel {
		return $this->where('type', ...$data);
	}

	public function whereFiles(...$data): ProofRegisterModel {
		return $this->where('files', ...$data);
	}

	public function whereSize(...$data): ProofRegisterModel {
		return $this->where('size', ...$data);
	}

	public function whereDepositedAt(...$data): ProofRegisterModel {
		return $this->where('depositedAt', ...$data);
	}

	public function whereDepositedBy(...$data): ProofRegisterModel {
		return $this->where('depositedBy', ...$data);
	}

	public function whereReading(...$data): ProofRegisterModel {
		return $this->where('reading', ...$data);
	}

	public function whereReadAt(...$data): ProofRegisterModel {
		return $this->where('readAt', ...$data);
	}

	public function whereReadDirection(...$data): ProofRegisterModel {
		return $this->where('readDirection', ...$data);
	}

	public function whereReadDate(...$data): ProofRegisterModel {
		return $this->where('readDate', ...$data);
	}

	public function whereReadAmount(...$data): ProofRegisterModel {
		return $this->where('readAmount', ...$data);
	}

	public function whereReadCurrency(...$data): ProofRegisterModel {
		return $this->where('readCurrency', ...$data);
	}

	public function whereReadNumber(...$data): ProofRegisterModel {
		return $this->where('readNumber', ...$data);
	}

	public function whereReadSiren(...$data): ProofRegisterModel {
		return $this->where('readSiren', ...$data);
	}

	public function whereDirection(...$data): ProofRegisterModel {
		return $this->where('direction', ...$data);
	}

	public function whereNature(...$data): ProofRegisterModel {
		return $this->where('nature', ...$data);
	}

	public function whereDate(...$data): ProofRegisterModel {
		return $this->where('date', ...$data);
	}

	public function whereAmount(...$data): ProofRegisterModel {
		return $this->where('amount', ...$data);
	}

	public function whereCurrency(...$data): ProofRegisterModel {
		return $this->where('currency', ...$data);
	}

	public function whereNumber(...$data): ProofRegisterModel {
		return $this->where('number', ...$data);
	}

	public function whereSiren(...$data): ProofRegisterModel {
		return $this->where('siren', ...$data);
	}

	public function whereThirdPartyName(...$data): ProofRegisterModel {
		return $this->where('thirdPartyName', ...$data);
	}

	public function whereCorrected(...$data): ProofRegisterModel {
		return $this->where('corrected', ...$data);
	}

	public function whereOutcome(...$data): ProofRegisterModel {
		return $this->where('outcome', ...$data);
	}

	public function whereSuggestionAccepted(...$data): ProofRegisterModel {
		return $this->where('suggestionAccepted', ...$data);
	}

	public function whereAttachedAt(...$data): ProofRegisterModel {
		return $this->where('attachedAt', ...$data);
	}

	public function whereOutcomeAt(...$data): ProofRegisterModel {
		return $this->where('outcomeAt', ...$data);
	}

	public function whereStatus(...$data): ProofRegisterModel {
		return $this->where('status', ...$data);
	}

	public function whereErasedAt(...$data): ProofRegisterModel {
		return $this->where('erasedAt', ...$data);
	}

	public function whereDeletedAt(...$data): ProofRegisterModel {
		return $this->where('deletedAt', ...$data);
	}

	public function whereExcluded(...$data): ProofRegisterModel {
		return $this->where('excluded', ...$data);
	}

	public function whereUpdatedAt(...$data): ProofRegisterModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class ProofRegisterCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ProofRegister {

		$e = new ProofRegister();

		if(empty($id)) {
			ProofRegister::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ProofRegister::getSelection();
		}

		if(ProofRegister::model()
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
			$properties = ProofRegister::getSelection();
		}

		if($sort !== NULL) {
			ProofRegister::model()->sort($sort);
		}

		return ProofRegister::model()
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

	public static function getNewElement(array $properties = []): ProofRegister {

		return new ProofRegister($properties);

	}

	public static function create(ProofRegister $e): void {

		ProofRegister::model()->insert($e);

	}

	public static function update(ProofRegister $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ProofRegister::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ProofRegister $e, array $properties): void {

		self::$affected = ProofRegister::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ProofRegister $e): void {

		$e->expects(['id']);

		self::$affected = ProofRegister::model()->delete($e);

	}

}


class ProofRegisterPage extends \ModulePage {

	protected string $module = 'company\ProofRegister';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProofRegisterLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProofRegisterLib::getPropertiesUpdate()
		);
	}

}
?>