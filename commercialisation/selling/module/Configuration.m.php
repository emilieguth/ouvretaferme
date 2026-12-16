<?php
namespace selling;

abstract class ConfigurationElement extends \Element {

	use \FilterElement;

	private static ?ConfigurationModel $model = NULL;

	const ALL = 'all';
	const PRIVATE = 'private';
	const PRO = 'pro';
	const DISABLED = 'disabled';

	const EMAIL = 1;
	const PHONE = 2;
	const WEBSITE = 4;

	const ADDITIONAL = 1;
	const PACKAGING = 2;
	const FROZEN = 4;
	const REFERENCE = 8;

	const NUMBER = 'number';
	const PRICE = 'price';

	const CATEGORY = 'category';

	const SIZE_57 = 'size-57';
	const SIZE_80 = 'size-80';

	const GRID_2X2 = 'grid-2x2';
	const GRID_3X2 = 'grid-3x2';
	const GRID_3X3 = 'grid-3x3';

	const PAID = 'paid';
	const NOT_PAID = 'not-paid';

	public static function getSelection(): array {
		return Configuration::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ConfigurationModel {
		if(self::$model === NULL) {
			self::$model = new ConfigurationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Configuration::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ConfigurationModel extends \ModuleModel {

	protected string $module = 'selling\Configuration';
	protected string $package = 'selling';
	protected string $table = 'sellingConfiguration';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'unique' => TRUE, 'cast' => 'element'],
			'documentSales' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'documentInvoices' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'documentCustomers' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'defaultVat' => ['int16', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'defaultVatShipping' => ['int16', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'paymentMode' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'documentCopy' => ['bool', 'cast' => 'bool'],
			'documentTarget' => ['enum', [\selling\Configuration::ALL, \selling\Configuration::PRIVATE, \selling\Configuration::PRO, \selling\Configuration::DISABLED], 'cast' => 'enum'],
			'documentContacts' => ['set', [\selling\Configuration::EMAIL, \selling\Configuration::PHONE, \selling\Configuration::WEBSITE], 'cast' => 'set'],
			'documentItemDetails' => ['set', [\selling\Configuration::ADDITIONAL, \selling\Configuration::PACKAGING, \selling\Configuration::FROZEN, \selling\Configuration::REFERENCE], 'cast' => 'set'],
			'orderFormDelivery' => ['bool', 'cast' => 'bool'],
			'orderFormPaymentCondition' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'orderFormHeader' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'orderFormFooter' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'deliveryNoteHeader' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'deliveryNoteFooter' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'defaultElectronicAddress' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'invoiceDue' => ['bool', 'cast' => 'bool'],
			'invoiceDueDays' => ['int16', 'min' => 0, 'max' => 360, 'null' => TRUE, 'cast' => 'int'],
			'invoiceDueMonth' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'invoiceSecondReminderDays' => ['int16', 'min' => 1, 'max' => 360, 'null' => TRUE, 'cast' => 'int'],
			'invoicePrefix' => ['text8', 'min' => 1, 'max' => 15, 'cast' => 'string'],
			'invoicePaymentCondition' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'invoiceHeader' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'invoiceFooter' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'invoiceCollection' => ['text16', 'cast' => 'string'],
			'invoiceLateFees' => ['text16', 'cast' => 'string'],
			'invoiceDiscount' => ['text16', 'cast' => 'string'],
			'invoiceVatArticle293' => ['bool', 'cast' => 'bool'],
			'marketSaleClosing' => ['int16', 'min' => 7, 'max' => 365, 'cast' => 'int'],
			'marketSalePaymentMethod' => ['element32', 'payment\Method', 'null' => TRUE, 'cast' => 'element'],
			'marketSaleDefaultDecimal' => ['enum', [\selling\Configuration::NUMBER, \selling\Configuration::PRICE], 'cast' => 'enum'],
			'marketSaleGroup' => ['enum', [\selling\Configuration::CATEGORY], 'null' => TRUE, 'cast' => 'enum'],
			'marketReceiptRollSize' => ['enum', [\selling\Configuration::SIZE_57, \selling\Configuration::SIZE_80], 'cast' => 'enum'],
			'marketRound' => ['bool', 'cast' => 'bool'],
			'marketRoundAuto' => ['bool', 'cast' => 'bool'],
			'pdfNaturalOrder' => ['bool', 'cast' => 'bool'],
			'pdfGrid' => ['enum', [\selling\Configuration::GRID_2X2, \selling\Configuration::GRID_3X2, \selling\Configuration::GRID_3X3], 'cast' => 'enum'],
			'emailDefaultTime' => ['time', 'null' => TRUE, 'cast' => 'string'],
			'walletHasAccounts' => ['bool', 'cast' => 'bool'],
			'walletCustomerAccountNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'walletGiftVoucherAccountNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'walletPublic' => ['bool', 'cast' => 'bool'],
			'walletShopNegative' => ['bool', 'cast' => 'bool'],
			'walletShopAutoCreate' => ['bool', 'cast' => 'bool'],
			'walletShopPaymentStatus' => ['enum', [\selling\Configuration::PAID, \selling\Configuration::NOT_PAID], 'cast' => 'enum'],
			'walletOnline' => ['bool', 'cast' => 'bool'],
			'walletOnlineDefault' => ['int16', 'min' => 1, 'max' => 1000, 'cast' => 'int'],
			'walletOnlineMin' => ['int16', 'min' => 1, 'max' => 1000, 'cast' => 'int'],
			'walletOnlineMax' => ['int16', 'min' => 1, 'max' => 1000, 'cast' => 'int'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'documentSales', 'documentInvoices', 'documentCustomers', 'defaultVat', 'defaultVatShipping', 'paymentMode', 'documentCopy', 'documentTarget', 'documentContacts', 'documentItemDetails', 'orderFormDelivery', 'orderFormPaymentCondition', 'orderFormHeader', 'orderFormFooter', 'deliveryNoteHeader', 'deliveryNoteFooter', 'defaultElectronicAddress', 'invoiceDue', 'invoiceDueDays', 'invoiceDueMonth', 'invoiceSecondReminderDays', 'invoicePrefix', 'invoicePaymentCondition', 'invoiceHeader', 'invoiceFooter', 'invoiceCollection', 'invoiceLateFees', 'invoiceDiscount', 'invoiceVatArticle293', 'marketSaleClosing', 'marketSalePaymentMethod', 'marketSaleDefaultDecimal', 'marketSaleGroup', 'marketReceiptRollSize', 'marketRound', 'marketRoundAuto', 'pdfNaturalOrder', 'pdfGrid', 'emailDefaultTime', 'walletHasAccounts', 'walletCustomerAccountNumber', 'walletGiftVoucherAccountNumber', 'walletPublic', 'walletShopNegative', 'walletShopAutoCreate', 'walletShopPaymentStatus', 'walletOnline', 'walletOnlineDefault', 'walletOnlineMin', 'walletOnlineMax'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'marketSalePaymentMethod' => 'payment\Method',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'documentSales' :
				return 0;

			case 'documentInvoices' :
				return 0;

			case 'documentCustomers' :
				return 0;

			case 'documentCopy' :
				return FALSE;

			case 'documentTarget' :
				return Configuration::PRO;

			case 'documentContacts' :
				return new \Set(0);

			case 'documentItemDetails' :
				return new \Set(Configuration::ADDITIONAL | Configuration::PACKAGING | Configuration::FROZEN | Configuration::REFERENCE);

			case 'orderFormDelivery' :
				return TRUE;

			case 'invoiceDue' :
				return TRUE;

			case 'invoiceDueDays' :
				return 30;

			case 'invoicePrefix' :
				return \selling\SellingSetting::INVOICE;

			case 'invoiceVatArticle293' :
				return FALSE;

			case 'marketSaleClosing' :
				return 30;

			case 'marketSaleDefaultDecimal' :
				return Configuration::PRICE;

			case 'marketSaleGroup' :
				return Configuration::CATEGORY;

			case 'marketReceiptRollSize' :
				return Configuration::SIZE_57;

			case 'marketRound' :
				return FALSE;

			case 'marketRoundAuto' :
				return FALSE;

			case 'pdfNaturalOrder' :
				return FALSE;

			case 'pdfGrid' :
				return Configuration::GRID_2X2;

			case 'walletHasAccounts' :
				return FALSE;

			case 'walletPublic' :
				return FALSE;

			case 'walletShopNegative' :
				return FALSE;

			case 'walletShopAutoCreate' :
				return FALSE;

			case 'walletShopPaymentStatus' :
				return Configuration::NOT_PAID;

			case 'walletOnline' :
				return FALSE;

			case 'walletOnlineDefault' :
				return 100;

			case 'walletOnlineMin' :
				return 10;

			case 'walletOnlineMax' :
				return 1000;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'documentTarget' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'marketSaleDefaultDecimal' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'marketSaleGroup' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'marketReceiptRollSize' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'pdfGrid' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'walletShopPaymentStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ConfigurationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ConfigurationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ConfigurationModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): ConfigurationModel {
		return $this->where('structure', ...$data);
	}

	public function whereDocumentSales(...$data): ConfigurationModel {
		return $this->where('documentSales', ...$data);
	}

	public function whereDocumentInvoices(...$data): ConfigurationModel {
		return $this->where('documentInvoices', ...$data);
	}

	public function whereDocumentCustomers(...$data): ConfigurationModel {
		return $this->where('documentCustomers', ...$data);
	}

	public function whereDefaultVat(...$data): ConfigurationModel {
		return $this->where('defaultVat', ...$data);
	}

	public function whereDefaultVatShipping(...$data): ConfigurationModel {
		return $this->where('defaultVatShipping', ...$data);
	}

	public function wherePaymentMode(...$data): ConfigurationModel {
		return $this->where('paymentMode', ...$data);
	}

	public function whereDocumentCopy(...$data): ConfigurationModel {
		return $this->where('documentCopy', ...$data);
	}

	public function whereDocumentTarget(...$data): ConfigurationModel {
		return $this->where('documentTarget', ...$data);
	}

	public function whereDocumentContacts(...$data): ConfigurationModel {
		return $this->where('documentContacts', ...$data);
	}

	public function whereDocumentItemDetails(...$data): ConfigurationModel {
		return $this->where('documentItemDetails', ...$data);
	}

	public function whereOrderFormDelivery(...$data): ConfigurationModel {
		return $this->where('orderFormDelivery', ...$data);
	}

	public function whereOrderFormPaymentCondition(...$data): ConfigurationModel {
		return $this->where('orderFormPaymentCondition', ...$data);
	}

	public function whereOrderFormHeader(...$data): ConfigurationModel {
		return $this->where('orderFormHeader', ...$data);
	}

	public function whereOrderFormFooter(...$data): ConfigurationModel {
		return $this->where('orderFormFooter', ...$data);
	}

	public function whereDeliveryNoteHeader(...$data): ConfigurationModel {
		return $this->where('deliveryNoteHeader', ...$data);
	}

	public function whereDeliveryNoteFooter(...$data): ConfigurationModel {
		return $this->where('deliveryNoteFooter', ...$data);
	}

	public function whereDefaultElectronicAddress(...$data): ConfigurationModel {
		return $this->where('defaultElectronicAddress', ...$data);
	}

	public function whereInvoiceDue(...$data): ConfigurationModel {
		return $this->where('invoiceDue', ...$data);
	}

	public function whereInvoiceDueDays(...$data): ConfigurationModel {
		return $this->where('invoiceDueDays', ...$data);
	}

	public function whereInvoiceDueMonth(...$data): ConfigurationModel {
		return $this->where('invoiceDueMonth', ...$data);
	}

	public function whereInvoiceSecondReminderDays(...$data): ConfigurationModel {
		return $this->where('invoiceSecondReminderDays', ...$data);
	}

	public function whereInvoicePrefix(...$data): ConfigurationModel {
		return $this->where('invoicePrefix', ...$data);
	}

	public function whereInvoicePaymentCondition(...$data): ConfigurationModel {
		return $this->where('invoicePaymentCondition', ...$data);
	}

	public function whereInvoiceHeader(...$data): ConfigurationModel {
		return $this->where('invoiceHeader', ...$data);
	}

	public function whereInvoiceFooter(...$data): ConfigurationModel {
		return $this->where('invoiceFooter', ...$data);
	}

	public function whereInvoiceCollection(...$data): ConfigurationModel {
		return $this->where('invoiceCollection', ...$data);
	}

	public function whereInvoiceLateFees(...$data): ConfigurationModel {
		return $this->where('invoiceLateFees', ...$data);
	}

	public function whereInvoiceDiscount(...$data): ConfigurationModel {
		return $this->where('invoiceDiscount', ...$data);
	}

	public function whereInvoiceVatArticle293(...$data): ConfigurationModel {
		return $this->where('invoiceVatArticle293', ...$data);
	}

	public function whereMarketSaleClosing(...$data): ConfigurationModel {
		return $this->where('marketSaleClosing', ...$data);
	}

	public function whereMarketSalePaymentMethod(...$data): ConfigurationModel {
		return $this->where('marketSalePaymentMethod', ...$data);
	}

	public function whereMarketSaleDefaultDecimal(...$data): ConfigurationModel {
		return $this->where('marketSaleDefaultDecimal', ...$data);
	}

	public function whereMarketSaleGroup(...$data): ConfigurationModel {
		return $this->where('marketSaleGroup', ...$data);
	}

	public function whereMarketReceiptRollSize(...$data): ConfigurationModel {
		return $this->where('marketReceiptRollSize', ...$data);
	}

	public function whereMarketRound(...$data): ConfigurationModel {
		return $this->where('marketRound', ...$data);
	}

	public function whereMarketRoundAuto(...$data): ConfigurationModel {
		return $this->where('marketRoundAuto', ...$data);
	}

	public function wherePdfNaturalOrder(...$data): ConfigurationModel {
		return $this->where('pdfNaturalOrder', ...$data);
	}

	public function wherePdfGrid(...$data): ConfigurationModel {
		return $this->where('pdfGrid', ...$data);
	}

	public function whereEmailDefaultTime(...$data): ConfigurationModel {
		return $this->where('emailDefaultTime', ...$data);
	}

	public function whereWalletHasAccounts(...$data): ConfigurationModel {
		return $this->where('walletHasAccounts', ...$data);
	}

	public function whereWalletCustomerAccountNumber(...$data): ConfigurationModel {
		return $this->where('walletCustomerAccountNumber', ...$data);
	}

	public function whereWalletGiftVoucherAccountNumber(...$data): ConfigurationModel {
		return $this->where('walletGiftVoucherAccountNumber', ...$data);
	}

	public function whereWalletPublic(...$data): ConfigurationModel {
		return $this->where('walletPublic', ...$data);
	}

	public function whereWalletShopNegative(...$data): ConfigurationModel {
		return $this->where('walletShopNegative', ...$data);
	}

	public function whereWalletShopAutoCreate(...$data): ConfigurationModel {
		return $this->where('walletShopAutoCreate', ...$data);
	}

	public function whereWalletShopPaymentStatus(...$data): ConfigurationModel {
		return $this->where('walletShopPaymentStatus', ...$data);
	}

	public function whereWalletOnline(...$data): ConfigurationModel {
		return $this->where('walletOnline', ...$data);
	}

	public function whereWalletOnlineDefault(...$data): ConfigurationModel {
		return $this->where('walletOnlineDefault', ...$data);
	}

	public function whereWalletOnlineMin(...$data): ConfigurationModel {
		return $this->where('walletOnlineMin', ...$data);
	}

	public function whereWalletOnlineMax(...$data): ConfigurationModel {
		return $this->where('walletOnlineMax', ...$data);
	}


}


abstract class ConfigurationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Configuration {

		$e = new Configuration();

		if(empty($id)) {
			Configuration::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Configuration::getSelection();
		}

		if(Configuration::model()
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
			$properties = Configuration::getSelection();
		}

		if($sort !== NULL) {
			Configuration::model()->sort($sort);
		}

		return Configuration::model()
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

	public static function getNewElement(array $properties = []): Configuration {

		return new Configuration($properties);

	}

	public static function create(Configuration $e): void {

		Configuration::model()->insert($e);

	}

	public static function update(Configuration $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Configuration::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Configuration $e, array $properties): void {

		self::$affected = Configuration::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Configuration $e): void {

		$e->expects(['id']);

		self::$affected = Configuration::model()->delete($e);

	}

}


class ConfigurationPage extends \ModulePage {

	protected string $module = 'selling\Configuration';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ConfigurationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ConfigurationLib::getPropertiesUpdate()
		);
	}

}
?>