<?php
namespace external;

abstract class DocumentElement extends \Element {

	use \FilterElement;

	private static ?DocumentModel $model = NULL;

	const BALANCE = 'balance';
	const INVOICE = 'invoice';
	const RECEIPT = 'receipt';
	const ORDER = 'order';
	const OTHER = 'other';

	const READING = 'reading';
	const UNREADABLE = 'unreadable';
	const FAILED = 'failed';
	const READ = 'read';
	const REFUSED = 'refused';
	const IMPORTED = 'imported';
	const ABANDONED = 'abandoned';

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

	const INCLUDING = 'including';
	const EXCLUDING = 'excluding';

	const DOCUMENT = 'document';
	const CATALOG = 'catalog';

	public static function getSelection(): array {
		return Document::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DocumentModel {
		if(self::$model === NULL) {
			self::$model = new DocumentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Document::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DocumentModel extends \ModuleModel {

	protected string $module = 'external\Document';
	protected string $package = 'external';
	protected string $table = 'externalDocument';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'type' => ['enum', [\external\Document::BALANCE, \external\Document::INVOICE, \external\Document::RECEIPT, \external\Document::ORDER, \external\Document::OTHER], 'cast' => 'enum'],
			'customer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'status' => ['enum', [\external\Document::READING, \external\Document::UNREADABLE, \external\Document::FAILED, \external\Document::READ, \external\Document::REFUSED, \external\Document::IMPORTED, \external\Document::ABANDONED], 'cast' => 'enum'],
			'refusal' => ['enum', [\external\Document::SEVERAL, \external\Document::PHOTO_INVOICE, \external\Document::PURCHASE, \external\Document::DRAFT, \external\Document::QUOTE, \external\Document::SPECIMEN, \external\Document::CREDIT_NOTE, \external\Document::DEPOSIT, \external\Document::NOT_CLOSED, \external\Document::SHEET, \external\Document::SHEETS, \external\Document::SHEET_GAP], 'null' => TRUE, 'cast' => 'enum'],
			'scale' => ['text8', 'min' => 1, 'max' => 30, 'null' => TRUE, 'cast' => 'string'],
			'report' => ['text8', 'min' => 1, 'max' => 30, 'null' => TRUE, 'cast' => 'string'],
			'deductedFrom' => ['element32', 'external\Document', 'null' => TRUE, 'cast' => 'element'],
			'sheet' => ['element32', 'external\Document', 'null' => TRUE, 'cast' => 'element'],
			'proof' => ['element32', 'proof\Proof', 'null' => TRUE, 'cast' => 'element'],
			'number' => ['text8', 'min' => 1, 'max' => 50, 'null' => TRUE, 'cast' => 'string'],
			'software' => ['text8', 'min' => 1, 'max' => 50, 'null' => TRUE, 'cast' => 'string'],
			'date' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'dateDeduced' => ['bool', 'cast' => 'bool'],
			'datePhrase' => ['text8', 'min' => 1, 'max' => 100, 'null' => TRUE, 'cast' => 'string'],
			'documentDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'dueDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'taxes' => ['enum', [\external\Document::INCLUDING, \external\Document::EXCLUDING], 'cast' => 'enum'],
			'amountIncludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'vat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'vatRates' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'vatPrinted' => ['bool', 'cast' => 'bool'],
			'seller' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'sellerConfirmed' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'buyer' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'paid' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'cash' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'nonCash' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'tickets' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'commission' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'pricing' => ['enum', [\external\Document::DOCUMENT, \external\Document::CATALOG], 'null' => TRUE, 'cast' => 'enum'],
			'remarks' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'type', 'customer', 'sale', 'status', 'refusal', 'scale', 'report', 'deductedFrom', 'sheet', 'proof', 'number', 'software', 'date', 'dateDeduced', 'datePhrase', 'documentDate', 'dueDate', 'taxes', 'amountIncludingVat', 'vat', 'vatRates', 'vatPrinted', 'seller', 'sellerConfirmed', 'buyer', 'paid', 'cash', 'nonCash', 'tickets', 'commission', 'pricing', 'remarks', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'customer' => 'selling\Customer',
			'sale' => 'selling\Sale',
			'deductedFrom' => 'external\Document',
			'sheet' => 'external\Document',
			'proof' => 'proof\Proof',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['scale', 'report'],
			['type', 'number'],
			['customer', 'date'],
			['status'],
			['sale'],
			['deductedFrom'],
			['sheet'],
			['proof']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'type' :
				return Document::BALANCE;

			case 'status' :
				return Document::READING;

			case 'dateDeduced' :
				return FALSE;

			case 'taxes' :
				return Document::INCLUDING;

			case 'vatPrinted' :
				return TRUE;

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

			case 'refusal' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'taxes' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'vatRates' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'seller' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'buyer' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'pricing' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'remarks' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'vatRates' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'seller' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'buyer' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'remarks' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): DocumentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DocumentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DocumentModel {
		return $this->where('id', ...$data);
	}

	public function whereType(...$data): DocumentModel {
		return $this->where('type', ...$data);
	}

	public function whereCustomer(...$data): DocumentModel {
		return $this->where('customer', ...$data);
	}

	public function whereSale(...$data): DocumentModel {
		return $this->where('sale', ...$data);
	}

	public function whereStatus(...$data): DocumentModel {
		return $this->where('status', ...$data);
	}

	public function whereRefusal(...$data): DocumentModel {
		return $this->where('refusal', ...$data);
	}

	public function whereScale(...$data): DocumentModel {
		return $this->where('scale', ...$data);
	}

	public function whereReport(...$data): DocumentModel {
		return $this->where('report', ...$data);
	}

	public function whereDeductedFrom(...$data): DocumentModel {
		return $this->where('deductedFrom', ...$data);
	}

	public function whereSheet(...$data): DocumentModel {
		return $this->where('sheet', ...$data);
	}

	public function whereProof(...$data): DocumentModel {
		return $this->where('proof', ...$data);
	}

	public function whereNumber(...$data): DocumentModel {
		return $this->where('number', ...$data);
	}

	public function whereSoftware(...$data): DocumentModel {
		return $this->where('software', ...$data);
	}

	public function whereDate(...$data): DocumentModel {
		return $this->where('date', ...$data);
	}

	public function whereDateDeduced(...$data): DocumentModel {
		return $this->where('dateDeduced', ...$data);
	}

	public function whereDatePhrase(...$data): DocumentModel {
		return $this->where('datePhrase', ...$data);
	}

	public function whereDocumentDate(...$data): DocumentModel {
		return $this->where('documentDate', ...$data);
	}

	public function whereDueDate(...$data): DocumentModel {
		return $this->where('dueDate', ...$data);
	}

	public function whereTaxes(...$data): DocumentModel {
		return $this->where('taxes', ...$data);
	}

	public function whereAmountIncludingVat(...$data): DocumentModel {
		return $this->where('amountIncludingVat', ...$data);
	}

	public function whereVat(...$data): DocumentModel {
		return $this->where('vat', ...$data);
	}

	public function whereVatRates(...$data): DocumentModel {
		return $this->where('vatRates', ...$data);
	}

	public function whereVatPrinted(...$data): DocumentModel {
		return $this->where('vatPrinted', ...$data);
	}

	public function whereSeller(...$data): DocumentModel {
		return $this->where('seller', ...$data);
	}

	public function whereSellerConfirmed(...$data): DocumentModel {
		return $this->where('sellerConfirmed', ...$data);
	}

	public function whereBuyer(...$data): DocumentModel {
		return $this->where('buyer', ...$data);
	}

	public function wherePaid(...$data): DocumentModel {
		return $this->where('paid', ...$data);
	}

	public function whereCash(...$data): DocumentModel {
		return $this->where('cash', ...$data);
	}

	public function whereNonCash(...$data): DocumentModel {
		return $this->where('nonCash', ...$data);
	}

	public function whereTickets(...$data): DocumentModel {
		return $this->where('tickets', ...$data);
	}

	public function whereCommission(...$data): DocumentModel {
		return $this->where('commission', ...$data);
	}

	public function wherePricing(...$data): DocumentModel {
		return $this->where('pricing', ...$data);
	}

	public function whereRemarks(...$data): DocumentModel {
		return $this->where('remarks', ...$data);
	}

	public function whereCreatedAt(...$data): DocumentModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): DocumentModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class DocumentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Document {

		$e = new Document();

		if(empty($id)) {
			Document::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Document::getSelection();
		}

		if(Document::model()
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
			$properties = Document::getSelection();
		}

		if($sort !== NULL) {
			Document::model()->sort($sort);
		}

		return Document::model()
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

	public static function getNewElement(array $properties = []): Document {

		return new Document($properties);

	}

	public static function create(Document $e): void {

		Document::model()->insert($e);

	}

	public static function update(Document $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Document::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Document $e, array $properties): void {

		self::$affected = Document::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Document $e): void {

		$e->expects(['id']);

		self::$affected = Document::model()->delete($e);

	}

}


class DocumentPage extends \ModulePage {

	protected string $module = 'external\Document';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DocumentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DocumentLib::getPropertiesUpdate()
		);
	}

}
?>