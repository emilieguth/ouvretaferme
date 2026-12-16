<?php
namespace selling;

abstract class ExternalRegisterElement extends \Element {

	use \FilterElement;

	private static ?ExternalRegisterModel $model = NULL;

	const BALANCE = 'balance';
	const INVOICE = 'invoice';
	const RECEIPT = 'receipt';
	const ORDER = 'order';
	const OTHER = 'other';

	const PHOTO = 'photo';
	const PDF = 'pdf';
	const XLS = 'xls';

	const SEVERAL = 'several';
	const PHOTO_INVOICE = 'photo-invoice';
	const PURCHASE = 'purchase';
	const DRAFT = 'draft';
	const QUOTE = 'quote';
	const SPECIMEN = 'specimen';
	const CREDIT_NOTE = 'credit-note';
	const DEPOSIT = 'deposit';
	const NOT_CLOSED = 'not-closed';
	const SHEET = 'sheet';
	const SHEETS = 'sheets';
	const SHEET_GAP = 'sheet-gap';

	const AMOUNT_GAP = 1;
	const REMAINDER = 2;
	const NUMBERS = 4;
	const WEIGHT = 8;
	const VAT_GAP = 16;

	const DATE = 1;
	const AMOUNT = 2;
	const VAT = 4;
	const CASH = 8;
	const NON_CASH = 16;
	const TICKETS = 32;
	const LINES = 64;

	const READING = 'reading';
	const UNREADABLE = 'unreadable';
	const FAILED = 'failed';
	const REFUSED = 'refused';
	const READ = 'read';
	const ABANDONED = 'abandoned';
	const IMPORTED = 'imported';
	const CREDITED = 'credited';
	const SALE_DELETED = 'sale-deleted';
	const DELETED = 'deleted';

	public static function getSelection(): array {
		return ExternalRegister::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ExternalRegisterModel {
		if(self::$model === NULL) {
			self::$model = new ExternalRegisterModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ExternalRegister::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ExternalRegisterModel extends \ModuleModel {

	protected string $module = 'selling\ExternalRegister';
	protected string $package = 'selling';
	protected string $table = 'sellingExternalRegister';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'document' => ['int32', 'cast' => 'int'],
			'type' => ['enum', [\selling\ExternalRegister::BALANCE, \selling\ExternalRegister::INVOICE, \selling\ExternalRegister::RECEIPT, \selling\ExternalRegister::ORDER, \selling\ExternalRegister::OTHER], 'null' => TRUE, 'cast' => 'enum'],
			'files' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'fileType' => ['enum', [\selling\ExternalRegister::PHOTO, \selling\ExternalRegister::PDF, \selling\ExternalRegister::XLS], 'cast' => 'enum'],
			'depositedAt' => ['datetime', 'cast' => 'string'],
			'depositedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'readAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'refusal' => ['enum', [\selling\ExternalRegister::SEVERAL, \selling\ExternalRegister::PHOTO_INVOICE, \selling\ExternalRegister::PURCHASE, \selling\ExternalRegister::DRAFT, \selling\ExternalRegister::QUOTE, \selling\ExternalRegister::SPECIMEN, \selling\ExternalRegister::CREDIT_NOTE, \selling\ExternalRegister::DEPOSIT, \selling\ExternalRegister::NOT_CLOSED, \selling\ExternalRegister::SHEET, \selling\ExternalRegister::SHEETS, \selling\ExternalRegister::SHEET_GAP], 'null' => TRUE, 'cast' => 'enum'],
			'software' => ['text8', 'min' => 1, 'max' => 50, 'null' => TRUE, 'cast' => 'string'],
			'doubts' => ['set', [\selling\ExternalRegister::AMOUNT_GAP, \selling\ExternalRegister::REMAINDER, \selling\ExternalRegister::NUMBERS, \selling\ExternalRegister::WEIGHT, \selling\ExternalRegister::VAT_GAP], 'cast' => 'set'],
			'readDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'readAmountIncludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'readVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'readCash' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'readNonCash' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'readTickets' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'readLines' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'date' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'amountIncludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'vat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'cash' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'nonCash' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'tickets' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'corrected' => ['set', [\selling\ExternalRegister::DATE, \selling\ExternalRegister::AMOUNT, \selling\ExternalRegister::VAT, \selling\ExternalRegister::CASH, \selling\ExternalRegister::NON_CASH, \selling\ExternalRegister::TICKETS, \selling\ExternalRegister::LINES], 'cast' => 'set'],
			'linesProduct' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'linesFree' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'status' => ['enum', [\selling\ExternalRegister::READING, \selling\ExternalRegister::UNREADABLE, \selling\ExternalRegister::FAILED, \selling\ExternalRegister::REFUSED, \selling\ExternalRegister::READ, \selling\ExternalRegister::ABANDONED, \selling\ExternalRegister::IMPORTED, \selling\ExternalRegister::CREDITED, \selling\ExternalRegister::SALE_DELETED, \selling\ExternalRegister::DELETED], 'cast' => 'enum'],
			'statusAt' => ['datetime', 'cast' => 'string'],
			'filesErasedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'deletedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'excluded' => ['bool', 'cast' => 'bool'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'document', 'type', 'files', 'fileType', 'depositedAt', 'depositedBy', 'readAt', 'refusal', 'software', 'doubts', 'readDate', 'readAmountIncludingVat', 'readVat', 'readCash', 'readNonCash', 'readTickets', 'readLines', 'date', 'amountIncludingVat', 'vat', 'cash', 'nonCash', 'tickets', 'corrected', 'linesProduct', 'linesFree', 'sale', 'status', 'statusAt', 'filesErasedAt', 'deletedAt', 'excluded', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'depositedBy' => 'user\User',
			'sale' => 'selling\Sale',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure', 'document']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'doubts' :
				return new \Set(0);

			case 'corrected' :
				return new \Set(0);

			case 'linesProduct' :
				return 0;

			case 'linesFree' :
				return 0;

			case 'status' :
				return ExternalRegister::READING;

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

			case 'fileType' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'refusal' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'readLines' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'readLines' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): ExternalRegisterModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ExternalRegisterModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ExternalRegisterModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): ExternalRegisterModel {
		return $this->where('structure', ...$data);
	}

	public function whereDocument(...$data): ExternalRegisterModel {
		return $this->where('document', ...$data);
	}

	public function whereType(...$data): ExternalRegisterModel {
		return $this->where('type', ...$data);
	}

	public function whereFiles(...$data): ExternalRegisterModel {
		return $this->where('files', ...$data);
	}

	public function whereFileType(...$data): ExternalRegisterModel {
		return $this->where('fileType', ...$data);
	}

	public function whereDepositedAt(...$data): ExternalRegisterModel {
		return $this->where('depositedAt', ...$data);
	}

	public function whereDepositedBy(...$data): ExternalRegisterModel {
		return $this->where('depositedBy', ...$data);
	}

	public function whereReadAt(...$data): ExternalRegisterModel {
		return $this->where('readAt', ...$data);
	}

	public function whereRefusal(...$data): ExternalRegisterModel {
		return $this->where('refusal', ...$data);
	}

	public function whereSoftware(...$data): ExternalRegisterModel {
		return $this->where('software', ...$data);
	}

	public function whereDoubts(...$data): ExternalRegisterModel {
		return $this->where('doubts', ...$data);
	}

	public function whereReadDate(...$data): ExternalRegisterModel {
		return $this->where('readDate', ...$data);
	}

	public function whereReadAmountIncludingVat(...$data): ExternalRegisterModel {
		return $this->where('readAmountIncludingVat', ...$data);
	}

	public function whereReadVat(...$data): ExternalRegisterModel {
		return $this->where('readVat', ...$data);
	}

	public function whereReadCash(...$data): ExternalRegisterModel {
		return $this->where('readCash', ...$data);
	}

	public function whereReadNonCash(...$data): ExternalRegisterModel {
		return $this->where('readNonCash', ...$data);
	}

	public function whereReadTickets(...$data): ExternalRegisterModel {
		return $this->where('readTickets', ...$data);
	}

	public function whereReadLines(...$data): ExternalRegisterModel {
		return $this->where('readLines', ...$data);
	}

	public function whereDate(...$data): ExternalRegisterModel {
		return $this->where('date', ...$data);
	}

	public function whereAmountIncludingVat(...$data): ExternalRegisterModel {
		return $this->where('amountIncludingVat', ...$data);
	}

	public function whereVat(...$data): ExternalRegisterModel {
		return $this->where('vat', ...$data);
	}

	public function whereCash(...$data): ExternalRegisterModel {
		return $this->where('cash', ...$data);
	}

	public function whereNonCash(...$data): ExternalRegisterModel {
		return $this->where('nonCash', ...$data);
	}

	public function whereTickets(...$data): ExternalRegisterModel {
		return $this->where('tickets', ...$data);
	}

	public function whereCorrected(...$data): ExternalRegisterModel {
		return $this->where('corrected', ...$data);
	}

	public function whereLinesProduct(...$data): ExternalRegisterModel {
		return $this->where('linesProduct', ...$data);
	}

	public function whereLinesFree(...$data): ExternalRegisterModel {
		return $this->where('linesFree', ...$data);
	}

	public function whereSale(...$data): ExternalRegisterModel {
		return $this->where('sale', ...$data);
	}

	public function whereStatus(...$data): ExternalRegisterModel {
		return $this->where('status', ...$data);
	}

	public function whereStatusAt(...$data): ExternalRegisterModel {
		return $this->where('statusAt', ...$data);
	}

	public function whereFilesErasedAt(...$data): ExternalRegisterModel {
		return $this->where('filesErasedAt', ...$data);
	}

	public function whereDeletedAt(...$data): ExternalRegisterModel {
		return $this->where('deletedAt', ...$data);
	}

	public function whereExcluded(...$data): ExternalRegisterModel {
		return $this->where('excluded', ...$data);
	}

	public function whereUpdatedAt(...$data): ExternalRegisterModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class ExternalRegisterCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ExternalRegister {

		$e = new ExternalRegister();

		if(empty($id)) {
			ExternalRegister::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ExternalRegister::getSelection();
		}

		if(ExternalRegister::model()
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
			$properties = ExternalRegister::getSelection();
		}

		if($sort !== NULL) {
			ExternalRegister::model()->sort($sort);
		}

		return ExternalRegister::model()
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

	public static function getNewElement(array $properties = []): ExternalRegister {

		return new ExternalRegister($properties);

	}

	public static function create(ExternalRegister $e): void {

		ExternalRegister::model()->insert($e);

	}

	public static function update(ExternalRegister $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ExternalRegister::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ExternalRegister $e, array $properties): void {

		self::$affected = ExternalRegister::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ExternalRegister $e): void {

		$e->expects(['id']);

		self::$affected = ExternalRegister::model()->delete($e);

	}

}


class ExternalRegisterPage extends \ModulePage {

	protected string $module = 'selling\ExternalRegister';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ExternalRegisterLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ExternalRegisterLib::getPropertiesUpdate()
		);
	}

}
?>