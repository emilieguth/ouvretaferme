<?php
namespace invoicing;

abstract class InvoicingElement extends \Element {

	use \FilterElement;

	private static ?InvoicingModel $model = NULL;

	const IN = 'in';
	const OUT = 'out';

	const FINAL = 'final';
	const DEPOSIT = 'deposit';

	const PAID = 'paid';
	const PARTIAL_PAID = 'partial-paid';
	const OVERPAID = 'overpaid';
	const NOT_PAID = 'not-paid';
	const NEVER_PAID = 'never-paid';
	const FAILED = 'failed';

	const PERIOD = 'period';
	const PAYMENT = 'payment';

	const WAITING = 'waiting';
	const SYNCHRONIZED = 'synchronized';
	const ERROR = 'error';

	const NOW = 'now';
	const PROCESSING = 'processing';
	const FAIL = 'fail';
	const SUCCESS = 'success';

	const NO = 'no';
	const SENDING = 'sending';
	const SENT = 'sent';

	public static function getSelection(): array {
		return Invoicing::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): InvoicingModel {
		if(self::$model === NULL) {
			self::$model = new InvoicingModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Invoicing::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class InvoicingModel extends \ModuleModel {

	protected string $module = 'invoicing\Invoicing';
	protected string $package = 'invoicing';
	protected string $table = 'invoicing';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'partnerId' => ['int64', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'partner' => ['int32', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'direction' => ['enum', [\invoicing\Invoicing::IN, \invoicing\Invoicing::OUT], 'null' => TRUE, 'cast' => 'enum'],
			'processingRule' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'profile' => ['enum', [\invoicing\Invoicing::FINAL, \invoicing\Invoicing::DEPOSIT], 'cast' => 'enum'],
			'number' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'date' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'comment' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'paymentDueDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'periodStartDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'periodEndDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'deposits' => ['json', 'cast' => 'array'],
			'depositsReference' => ['json', 'cast' => 'array'],
			'type' => ['int16', 'null' => TRUE, 'cast' => 'int'],
			'purchaseOrderReference' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'notes' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'buyer' => ['element32', 'thirdParty\ThirdParty', 'null' => TRUE, 'cast' => 'element'],
			'buyerElectronicAddress' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'buyerReference' => ['text32', 'null' => TRUE, 'cast' => 'string'],
			'buyerCountry' => ['element32', 'user\Country', 'null' => TRUE, 'cast' => 'element'],
			'seller' => ['element32', 'thirdParty\ThirdParty', 'null' => TRUE, 'cast' => 'element'],
			'sellerCountry' => ['element32', 'user\Country', 'null' => TRUE, 'cast' => 'element'],
			'sellerElectronicAddress' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'priceExcludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'priceIncludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'netPriceIncludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'depositOf' => ['element32', 'invoicing\Invoicing', 'null' => TRUE, 'cast' => 'element'],
			'depositOfReference' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'paymentDepositAmount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'paymentAmount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'paymentStatus' => ['enum', [\invoicing\Invoicing::PAID, \invoicing\Invoicing::PARTIAL_PAID, \invoicing\Invoicing::OVERPAID, \invoicing\Invoicing::NOT_PAID, \invoicing\Invoicing::NEVER_PAID, \invoicing\Invoicing::FAILED], 'null' => TRUE, 'cast' => 'enum'],
			'paidAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'pdpPaymentAmount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'pdpPaymentStatus' => ['enum', [\invoicing\Invoicing::PAID, \invoicing\Invoicing::PARTIAL_PAID, \invoicing\Invoicing::OVERPAID, \invoicing\Invoicing::NOT_PAID, \invoicing\Invoicing::NEVER_PAID, \invoicing\Invoicing::FAILED], 'null' => TRUE, 'cast' => 'enum'],
			'pdpPaidAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'amountDueForPayment' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'allowances' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'charges' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'hasVat' => ['bool', 'cast' => 'bool'],
			'vatByRate' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'vat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'vatDueDateCode' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'vatDueDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'vatDeductionChoice' => ['enum', [\invoicing\Invoicing::PERIOD, \invoicing\Invoicing::PAYMENT], 'null' => TRUE, 'cast' => 'enum'],
			'pdpStatus' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'pdpStatusAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'pdpPendingStatus' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'pdpPendingStatusAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\invoicing\Invoicing::WAITING, \invoicing\Invoicing::SYNCHRONIZED, \invoicing\Invoicing::ERROR], 'cast' => 'enum'],
			'content' => ['element32', 'invoicing\PdfContent', 'null' => TRUE, 'cast' => 'element'],
			'generation' => ['enum', [\invoicing\Invoicing::WAITING, \invoicing\Invoicing::NOW, \invoicing\Invoicing::PROCESSING, \invoicing\Invoicing::FAIL, \invoicing\Invoicing::SUCCESS], 'null' => TRUE, 'cast' => 'enum'],
			'generationAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'notificationStatus' => ['enum', [\invoicing\Invoicing::NO, \invoicing\Invoicing::WAITING, \invoicing\Invoicing::SENDING, \invoicing\Invoicing::SENT], 'null' => TRUE, 'cast' => 'enum'],
			'notificationAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'synchronizedAt' => ['datetime', 'cast' => 'string'],
			'invoice' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'accountingHash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'raw' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'rawUbl' => ['text32', 'null' => TRUE, 'cast' => 'string'],
			'visible' => ['bool', 'cast' => 'bool'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'partnerId', 'partner', 'direction', 'processingRule', 'profile', 'number', 'date', 'comment', 'paymentDueDate', 'periodStartDate', 'periodEndDate', 'deposits', 'depositsReference', 'type', 'purchaseOrderReference', 'notes', 'buyer', 'buyerElectronicAddress', 'buyerReference', 'buyerCountry', 'seller', 'sellerCountry', 'sellerElectronicAddress', 'priceExcludingVat', 'priceIncludingVat', 'netPriceIncludingVat', 'depositOf', 'depositOfReference', 'paymentDepositAmount', 'paymentAmount', 'paymentStatus', 'paidAt', 'pdpPaymentAmount', 'pdpPaymentStatus', 'pdpPaidAt', 'amountDueForPayment', 'allowances', 'charges', 'hasVat', 'vatByRate', 'vat', 'vatDueDateCode', 'vatDueDate', 'vatDeductionChoice', 'pdpStatus', 'pdpStatusAt', 'pdpPendingStatus', 'pdpPendingStatusAt', 'status', 'content', 'generation', 'generationAt', 'createdAt', 'notificationStatus', 'notificationAt', 'synchronizedAt', 'invoice', 'accountingHash', 'raw', 'rawUbl', 'visible'
		]);

		$this->propertiesToModule += [
			'buyer' => 'thirdParty\ThirdParty',
			'buyerCountry' => 'user\Country',
			'seller' => 'thirdParty\ThirdParty',
			'sellerCountry' => 'user\Country',
			'depositOf' => 'invoicing\Invoicing',
			'content' => 'invoicing\PdfContent',
			'invoice' => 'selling\Invoice',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['seller', 'direction']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['partner', 'partnerId'],
			['accountingHash']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'profile' :
				return Invoicing::FINAL;

			case 'deposits' :
				return [];

			case 'depositsReference' :
				return [];

			case 'notes' :
				return [];

			case 'allowances' :
				return [];

			case 'charges' :
				return [];

			case 'synchronizedAt' :
				return new \Sql('NOW()');

			case 'raw' :
				return [];

			case 'visible' :
				return TRUE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'direction' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'profile' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'deposits' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'depositsReference' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'notes' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'paymentStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'pdpPaymentStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'allowances' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'charges' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'vatByRate' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'vatDeductionChoice' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'generation' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'notificationStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'raw' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'deposits' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'depositsReference' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'notes' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'allowances' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'charges' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'vatByRate' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'raw' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): InvoicingModel {
		return parent::select(...$fields);
	}

	public function where(...$data): InvoicingModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): InvoicingModel {
		return $this->where('id', ...$data);
	}

	public function wherePartnerId(...$data): InvoicingModel {
		return $this->where('partnerId', ...$data);
	}

	public function wherePartner(...$data): InvoicingModel {
		return $this->where('partner', ...$data);
	}

	public function whereDirection(...$data): InvoicingModel {
		return $this->where('direction', ...$data);
	}

	public function whereProcessingRule(...$data): InvoicingModel {
		return $this->where('processingRule', ...$data);
	}

	public function whereProfile(...$data): InvoicingModel {
		return $this->where('profile', ...$data);
	}

	public function whereNumber(...$data): InvoicingModel {
		return $this->where('number', ...$data);
	}

	public function whereDate(...$data): InvoicingModel {
		return $this->where('date', ...$data);
	}

	public function whereComment(...$data): InvoicingModel {
		return $this->where('comment', ...$data);
	}

	public function wherePaymentDueDate(...$data): InvoicingModel {
		return $this->where('paymentDueDate', ...$data);
	}

	public function wherePeriodStartDate(...$data): InvoicingModel {
		return $this->where('periodStartDate', ...$data);
	}

	public function wherePeriodEndDate(...$data): InvoicingModel {
		return $this->where('periodEndDate', ...$data);
	}

	public function whereDeposits(...$data): InvoicingModel {
		return $this->where('deposits', ...$data);
	}

	public function whereDepositsReference(...$data): InvoicingModel {
		return $this->where('depositsReference', ...$data);
	}

	public function whereType(...$data): InvoicingModel {
		return $this->where('type', ...$data);
	}

	public function wherePurchaseOrderReference(...$data): InvoicingModel {
		return $this->where('purchaseOrderReference', ...$data);
	}

	public function whereNotes(...$data): InvoicingModel {
		return $this->where('notes', ...$data);
	}

	public function whereBuyer(...$data): InvoicingModel {
		return $this->where('buyer', ...$data);
	}

	public function whereBuyerElectronicAddress(...$data): InvoicingModel {
		return $this->where('buyerElectronicAddress', ...$data);
	}

	public function whereBuyerReference(...$data): InvoicingModel {
		return $this->where('buyerReference', ...$data);
	}

	public function whereBuyerCountry(...$data): InvoicingModel {
		return $this->where('buyerCountry', ...$data);
	}

	public function whereSeller(...$data): InvoicingModel {
		return $this->where('seller', ...$data);
	}

	public function whereSellerCountry(...$data): InvoicingModel {
		return $this->where('sellerCountry', ...$data);
	}

	public function whereSellerElectronicAddress(...$data): InvoicingModel {
		return $this->where('sellerElectronicAddress', ...$data);
	}

	public function wherePriceExcludingVat(...$data): InvoicingModel {
		return $this->where('priceExcludingVat', ...$data);
	}

	public function wherePriceIncludingVat(...$data): InvoicingModel {
		return $this->where('priceIncludingVat', ...$data);
	}

	public function whereNetPriceIncludingVat(...$data): InvoicingModel {
		return $this->where('netPriceIncludingVat', ...$data);
	}

	public function whereDepositOf(...$data): InvoicingModel {
		return $this->where('depositOf', ...$data);
	}

	public function whereDepositOfReference(...$data): InvoicingModel {
		return $this->where('depositOfReference', ...$data);
	}

	public function wherePaymentDepositAmount(...$data): InvoicingModel {
		return $this->where('paymentDepositAmount', ...$data);
	}

	public function wherePaymentAmount(...$data): InvoicingModel {
		return $this->where('paymentAmount', ...$data);
	}

	public function wherePaymentStatus(...$data): InvoicingModel {
		return $this->where('paymentStatus', ...$data);
	}

	public function wherePaidAt(...$data): InvoicingModel {
		return $this->where('paidAt', ...$data);
	}

	public function wherePdpPaymentAmount(...$data): InvoicingModel {
		return $this->where('pdpPaymentAmount', ...$data);
	}

	public function wherePdpPaymentStatus(...$data): InvoicingModel {
		return $this->where('pdpPaymentStatus', ...$data);
	}

	public function wherePdpPaidAt(...$data): InvoicingModel {
		return $this->where('pdpPaidAt', ...$data);
	}

	public function whereAmountDueForPayment(...$data): InvoicingModel {
		return $this->where('amountDueForPayment', ...$data);
	}

	public function whereAllowances(...$data): InvoicingModel {
		return $this->where('allowances', ...$data);
	}

	public function whereCharges(...$data): InvoicingModel {
		return $this->where('charges', ...$data);
	}

	public function whereHasVat(...$data): InvoicingModel {
		return $this->where('hasVat', ...$data);
	}

	public function whereVatByRate(...$data): InvoicingModel {
		return $this->where('vatByRate', ...$data);
	}

	public function whereVat(...$data): InvoicingModel {
		return $this->where('vat', ...$data);
	}

	public function whereVatDueDateCode(...$data): InvoicingModel {
		return $this->where('vatDueDateCode', ...$data);
	}

	public function whereVatDueDate(...$data): InvoicingModel {
		return $this->where('vatDueDate', ...$data);
	}

	public function whereVatDeductionChoice(...$data): InvoicingModel {
		return $this->where('vatDeductionChoice', ...$data);
	}

	public function wherePdpStatus(...$data): InvoicingModel {
		return $this->where('pdpStatus', ...$data);
	}

	public function wherePdpStatusAt(...$data): InvoicingModel {
		return $this->where('pdpStatusAt', ...$data);
	}

	public function wherePdpPendingStatus(...$data): InvoicingModel {
		return $this->where('pdpPendingStatus', ...$data);
	}

	public function wherePdpPendingStatusAt(...$data): InvoicingModel {
		return $this->where('pdpPendingStatusAt', ...$data);
	}

	public function whereStatus(...$data): InvoicingModel {
		return $this->where('status', ...$data);
	}

	public function whereContent(...$data): InvoicingModel {
		return $this->where('content', ...$data);
	}

	public function whereGeneration(...$data): InvoicingModel {
		return $this->where('generation', ...$data);
	}

	public function whereGenerationAt(...$data): InvoicingModel {
		return $this->where('generationAt', ...$data);
	}

	public function whereCreatedAt(...$data): InvoicingModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereNotificationStatus(...$data): InvoicingModel {
		return $this->where('notificationStatus', ...$data);
	}

	public function whereNotificationAt(...$data): InvoicingModel {
		return $this->where('notificationAt', ...$data);
	}

	public function whereSynchronizedAt(...$data): InvoicingModel {
		return $this->where('synchronizedAt', ...$data);
	}

	public function whereInvoice(...$data): InvoicingModel {
		return $this->where('invoice', ...$data);
	}

	public function whereAccountingHash(...$data): InvoicingModel {
		return $this->where('accountingHash', ...$data);
	}

	public function whereRaw(...$data): InvoicingModel {
		return $this->where('raw', ...$data);
	}

	public function whereRawUbl(...$data): InvoicingModel {
		return $this->where('rawUbl', ...$data);
	}

	public function whereVisible(...$data): InvoicingModel {
		return $this->where('visible', ...$data);
	}


}


abstract class InvoicingCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Invoicing {

		$e = new Invoicing();

		if(empty($id)) {
			Invoicing::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Invoicing::getSelection();
		}

		if(Invoicing::model()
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
			$properties = Invoicing::getSelection();
		}

		if($sort !== NULL) {
			Invoicing::model()->sort($sort);
		}

		return Invoicing::model()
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

	public static function getNewElement(array $properties = []): Invoicing {

		return new Invoicing($properties);

	}

	public static function create(Invoicing $e): void {

		Invoicing::model()->insert($e);

	}

	public static function update(Invoicing $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Invoicing::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Invoicing $e, array $properties): void {

		self::$affected = Invoicing::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Invoicing $e): void {

		$e->expects(['id']);

		self::$affected = Invoicing::model()->delete($e);

	}

}


class InvoicingPage extends \ModulePage {

	protected string $module = 'invoicing\Invoicing';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? InvoicingLib::getPropertiesCreate(),
		   $propertiesUpdate ?? InvoicingLib::getPropertiesUpdate()
		);
	}

}
?>