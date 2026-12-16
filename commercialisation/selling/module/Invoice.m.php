<?php
namespace selling;

abstract class InvoiceElement extends \Element {

	use \FilterElement;

	private static ?InvoiceModel $model = NULL;

	const FINAL = 'final';
	const DEPOSIT = 'deposit';

	const INCLUDING = 'including';
	const EXCLUDING = 'excluding';

	const GOOD = 'good';
	const SERVICE = 'service';
	const MIXED = 'mixed';

	const PAID = 'paid';
	const PARTIAL_PAID = 'partial-paid';
	const OVERPAID = 'overpaid';
	const NOT_PAID = 'not-paid';
	const NEVER_PAID = 'never-paid';
	const FAILED = 'failed';

	const TIP = 'tip';
	const WALLET = 'wallet';
	const REFUND = 'refund';
	const GAP = 'gap';

	const DRAFT = 'draft';
	const CONFIRMED = 'confirmed';
	const GENERATED = 'generated';
	const CANCELED = 'canceled';

	const WAITING = 'waiting';
	const NOW = 'now';
	const PROCESSING = 'processing';
	const FAIL = 'fail';
	const SUCCESS = 'success';

	public static function getSelection(): array {
		return Invoice::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): InvoiceModel {
		if(self::$model === NULL) {
			self::$model = new InvoiceModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Invoice::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class InvoiceModel extends \ModuleModel {

	protected string $module = 'selling\Invoice';
	protected string $package = 'selling';
	protected string $table = 'sellingInvoice';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'document' => ['int32', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'number' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'customer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'customerElectronicAddress' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'profile' => ['enum', [\selling\Invoice::FINAL, \selling\Invoice::DEPOSIT], 'cast' => 'enum'],
			'structureElectronicAddress' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'null' => TRUE, 'cast' => 'element'],
			'sales' => ['json', 'cast' => 'array'],
			'deposits' => ['json', 'cast' => 'array'],
			'taxes' => ['enum', [\selling\Invoice::INCLUDING, \selling\Invoice::EXCLUDING], 'cast' => 'enum'],
			'nature' => ['enum', [\selling\Invoice::GOOD, \selling\Invoice::SERVICE, \selling\Invoice::MIXED], 'null' => TRUE, 'cast' => 'enum'],
			'mentionAutoliquidation' => ['bool', 'cast' => 'bool'],
			'mentionArticle293' => ['bool', 'cast' => 'bool'],
			'mentionArticle262' => ['bool', 'cast' => 'bool'],
			'mentionArticle259' => ['bool', 'cast' => 'bool'],
			'mentionCashChargeability' => ['bool', 'cast' => 'bool'],
			'mentionDebitsOption' => ['bool', 'cast' => 'bool'],
			'organic' => ['bool', 'cast' => 'bool'],
			'conversion' => ['bool', 'cast' => 'bool'],
			'comment' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'content' => ['element32', 'selling\PdfContent', 'null' => TRUE, 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'hasVat' => ['bool', 'cast' => 'bool'],
			'vatByRate' => ['json', 'cast' => 'array'],
			'vat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'cast' => 'float'],
			'priceExcludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'cast' => 'float'],
			'priceIncludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'cast' => 'float'],
			'netPriceIncludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'cast' => 'float'],
			'date' => ['date', 'cast' => 'string'],
			'dueDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'depositOf' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'depositSale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'depositPayment' => ['element32', 'payment\Payment', 'null' => TRUE, 'cast' => 'element'],
			'creditNoteOf' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'paymentStatus' => ['enum', [\selling\Invoice::PAID, \selling\Invoice::PARTIAL_PAID, \selling\Invoice::OVERPAID, \selling\Invoice::NOT_PAID, \selling\Invoice::NEVER_PAID, \selling\Invoice::FAILED], 'null' => TRUE, 'cast' => 'enum'],
			'paymentAmount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'paymentDepositAmount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'overpaidAllocation' => ['enum', [\selling\Invoice::TIP, \selling\Invoice::WALLET, \selling\Invoice::REFUND, \selling\Invoice::GAP], 'null' => TRUE, 'cast' => 'enum'],
			'overpaidAllocationAmount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'accountingHash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'paymentCondition' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'header' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'footer' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\selling\Invoice::DRAFT, \selling\Invoice::CONFIRMED, \selling\Invoice::GENERATED, \selling\Invoice::CANCELED], 'cast' => 'enum'],
			'generation' => ['enum', [\selling\Invoice::WAITING, \selling\Invoice::NOW, \selling\Invoice::PROCESSING, \selling\Invoice::FAIL, \selling\Invoice::SUCCESS], 'null' => TRUE, 'cast' => 'enum'],
			'generationAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'closed' => ['bool', 'cast' => 'bool'],
			'closedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'closedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'emailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'paidAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'remindedAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'secondRemindedAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'document', 'number', 'customer', 'customerElectronicAddress', 'profile', 'structureElectronicAddress', 'invoicing', 'sales', 'deposits', 'taxes', 'nature', 'mentionAutoliquidation', 'mentionArticle293', 'mentionArticle262', 'mentionArticle259', 'mentionCashChargeability', 'mentionDebitsOption', 'organic', 'conversion', 'comment', 'content', 'structure', 'hasVat', 'vatByRate', 'vat', 'priceExcludingVat', 'priceIncludingVat', 'netPriceIncludingVat', 'date', 'dueDate', 'depositOf', 'depositSale', 'depositPayment', 'creditNoteOf', 'paymentStatus', 'paymentAmount', 'paymentDepositAmount', 'overpaidAllocation', 'overpaidAllocationAmount', 'accountingHash', 'paymentCondition', 'header', 'footer', 'status', 'generation', 'generationAt', 'closed', 'closedAt', 'closedBy', 'emailedAt', 'paidAt', 'remindedAt', 'secondRemindedAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'customer' => 'selling\Customer',
			'invoicing' => 'invoicing\Invoicing',
			'content' => 'selling\PdfContent',
			'structure' => 'structure\Structure',
			'depositOf' => 'selling\Invoice',
			'depositSale' => 'selling\Sale',
			'depositPayment' => 'payment\Payment',
			'creditNoteOf' => 'selling\Invoice',
			'closedBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'invoicing'],
			['structure', 'customer'],
			['depositSale'],
			['depositOf'],
			['accountingHash'],
			['customer'],
			['creditNoteOf']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure', 'number']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'profile' :
				return Invoice::FINAL;

			case 'sales' :
				return [];

			case 'deposits' :
				return [];

			case 'mentionAutoliquidation' :
				return FALSE;

			case 'mentionArticle293' :
				return FALSE;

			case 'mentionArticle262' :
				return FALSE;

			case 'mentionArticle259' :
				return FALSE;

			case 'mentionCashChargeability' :
				return FALSE;

			case 'mentionDebitsOption' :
				return FALSE;

			case 'organic' :
				return FALSE;

			case 'conversion' :
				return FALSE;

			case 'closed' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'profile' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'sales' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'deposits' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'taxes' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'nature' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'vatByRate' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'paymentStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'overpaidAllocation' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'generation' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'sales' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'deposits' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'vatByRate' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): InvoiceModel {
		return parent::select(...$fields);
	}

	public function where(...$data): InvoiceModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): InvoiceModel {
		return $this->where('id', ...$data);
	}

	public function whereDocument(...$data): InvoiceModel {
		return $this->where('document', ...$data);
	}

	public function whereNumber(...$data): InvoiceModel {
		return $this->where('number', ...$data);
	}

	public function whereCustomer(...$data): InvoiceModel {
		return $this->where('customer', ...$data);
	}

	public function whereCustomerElectronicAddress(...$data): InvoiceModel {
		return $this->where('customerElectronicAddress', ...$data);
	}

	public function whereProfile(...$data): InvoiceModel {
		return $this->where('profile', ...$data);
	}

	public function whereStructureElectronicAddress(...$data): InvoiceModel {
		return $this->where('structureElectronicAddress', ...$data);
	}

	public function whereInvoicing(...$data): InvoiceModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereSales(...$data): InvoiceModel {
		return $this->where('sales', ...$data);
	}

	public function whereDeposits(...$data): InvoiceModel {
		return $this->where('deposits', ...$data);
	}

	public function whereTaxes(...$data): InvoiceModel {
		return $this->where('taxes', ...$data);
	}

	public function whereNature(...$data): InvoiceModel {
		return $this->where('nature', ...$data);
	}

	public function whereMentionAutoliquidation(...$data): InvoiceModel {
		return $this->where('mentionAutoliquidation', ...$data);
	}

	public function whereMentionArticle293(...$data): InvoiceModel {
		return $this->where('mentionArticle293', ...$data);
	}

	public function whereMentionArticle262(...$data): InvoiceModel {
		return $this->where('mentionArticle262', ...$data);
	}

	public function whereMentionArticle259(...$data): InvoiceModel {
		return $this->where('mentionArticle259', ...$data);
	}

	public function whereMentionCashChargeability(...$data): InvoiceModel {
		return $this->where('mentionCashChargeability', ...$data);
	}

	public function whereMentionDebitsOption(...$data): InvoiceModel {
		return $this->where('mentionDebitsOption', ...$data);
	}

	public function whereOrganic(...$data): InvoiceModel {
		return $this->where('organic', ...$data);
	}

	public function whereConversion(...$data): InvoiceModel {
		return $this->where('conversion', ...$data);
	}

	public function whereComment(...$data): InvoiceModel {
		return $this->where('comment', ...$data);
	}

	public function whereContent(...$data): InvoiceModel {
		return $this->where('content', ...$data);
	}

	public function whereStructure(...$data): InvoiceModel {
		return $this->where('structure', ...$data);
	}

	public function whereHasVat(...$data): InvoiceModel {
		return $this->where('hasVat', ...$data);
	}

	public function whereVatByRate(...$data): InvoiceModel {
		return $this->where('vatByRate', ...$data);
	}

	public function whereVat(...$data): InvoiceModel {
		return $this->where('vat', ...$data);
	}

	public function wherePriceExcludingVat(...$data): InvoiceModel {
		return $this->where('priceExcludingVat', ...$data);
	}

	public function wherePriceIncludingVat(...$data): InvoiceModel {
		return $this->where('priceIncludingVat', ...$data);
	}

	public function whereNetPriceIncludingVat(...$data): InvoiceModel {
		return $this->where('netPriceIncludingVat', ...$data);
	}

	public function whereDate(...$data): InvoiceModel {
		return $this->where('date', ...$data);
	}

	public function whereDueDate(...$data): InvoiceModel {
		return $this->where('dueDate', ...$data);
	}

	public function whereDepositOf(...$data): InvoiceModel {
		return $this->where('depositOf', ...$data);
	}

	public function whereDepositSale(...$data): InvoiceModel {
		return $this->where('depositSale', ...$data);
	}

	public function whereDepositPayment(...$data): InvoiceModel {
		return $this->where('depositPayment', ...$data);
	}

	public function whereCreditNoteOf(...$data): InvoiceModel {
		return $this->where('creditNoteOf', ...$data);
	}

	public function wherePaymentStatus(...$data): InvoiceModel {
		return $this->where('paymentStatus', ...$data);
	}

	public function wherePaymentAmount(...$data): InvoiceModel {
		return $this->where('paymentAmount', ...$data);
	}

	public function wherePaymentDepositAmount(...$data): InvoiceModel {
		return $this->where('paymentDepositAmount', ...$data);
	}

	public function whereOverpaidAllocation(...$data): InvoiceModel {
		return $this->where('overpaidAllocation', ...$data);
	}

	public function whereOverpaidAllocationAmount(...$data): InvoiceModel {
		return $this->where('overpaidAllocationAmount', ...$data);
	}

	public function whereAccountingHash(...$data): InvoiceModel {
		return $this->where('accountingHash', ...$data);
	}

	public function wherePaymentCondition(...$data): InvoiceModel {
		return $this->where('paymentCondition', ...$data);
	}

	public function whereHeader(...$data): InvoiceModel {
		return $this->where('header', ...$data);
	}

	public function whereFooter(...$data): InvoiceModel {
		return $this->where('footer', ...$data);
	}

	public function whereStatus(...$data): InvoiceModel {
		return $this->where('status', ...$data);
	}

	public function whereGeneration(...$data): InvoiceModel {
		return $this->where('generation', ...$data);
	}

	public function whereGenerationAt(...$data): InvoiceModel {
		return $this->where('generationAt', ...$data);
	}

	public function whereClosed(...$data): InvoiceModel {
		return $this->where('closed', ...$data);
	}

	public function whereClosedAt(...$data): InvoiceModel {
		return $this->where('closedAt', ...$data);
	}

	public function whereClosedBy(...$data): InvoiceModel {
		return $this->where('closedBy', ...$data);
	}

	public function whereEmailedAt(...$data): InvoiceModel {
		return $this->where('emailedAt', ...$data);
	}

	public function wherePaidAt(...$data): InvoiceModel {
		return $this->where('paidAt', ...$data);
	}

	public function whereRemindedAt(...$data): InvoiceModel {
		return $this->where('remindedAt', ...$data);
	}

	public function whereSecondRemindedAt(...$data): InvoiceModel {
		return $this->where('secondRemindedAt', ...$data);
	}

	public function whereCreatedAt(...$data): InvoiceModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class InvoiceCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Invoice {

		$e = new Invoice();

		if(empty($id)) {
			Invoice::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Invoice::getSelection();
		}

		if(Invoice::model()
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
			$properties = Invoice::getSelection();
		}

		if($sort !== NULL) {
			Invoice::model()->sort($sort);
		}

		return Invoice::model()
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

	public static function getNewElement(array $properties = []): Invoice {

		return new Invoice($properties);

	}

	public static function create(Invoice $e): void {

		Invoice::model()->insert($e);

	}

	public static function update(Invoice $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Invoice::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Invoice $e, array $properties): void {

		self::$affected = Invoice::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Invoice $e): void {

		$e->expects(['id']);

		self::$affected = Invoice::model()->delete($e);

	}

}


class InvoicePage extends \ModulePage {

	protected string $module = 'selling\Invoice';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? InvoiceLib::getPropertiesCreate(),
		   $propertiesUpdate ?? InvoiceLib::getPropertiesUpdate()
		);
	}

}
?>