<?php
namespace selling;

abstract class SaleElement extends \Element {

	use \FilterElement;

	private static ?SaleModel $model = NULL;

	const SALE = 'sale';
	const SALE_MARKET = 'sale-market';
	const MARKET = 'market';
	const PURCHASE = 'purchase';
	const COMPOSITION = 'composition';
	const SHARED = 'shared';
	const PASS = 'pass';

	const INCLUDING = 'including';
	const EXCLUDING = 'excluding';

	const GOOD = 'good';
	const SERVICE = 'service';
	const MIXED = 'mixed';

	const PRIVATE = 'private';
	const PRO = 'pro';

	const NORMAL = 'normal';
	const INTRACOM = 'intracom';
	const EXTRACOM = 'extracom';

	const DRAFT = 'draft';
	const BASKET = 'basket';
	const CONFIRMED = 'confirmed';
	const SELLING = 'selling';
	const PREPARED = 'prepared';
	const DELIVERED = 'delivered';
	const CANCELED = 'canceled';
	const EXPIRED = 'expired';

	const NOT_PAID = 'not-paid';
	const PARTIAL_PAID = 'partial-paid';
	const OVERPAID = 'overpaid';
	const PAID = 'paid';
	const NEVER_PAID = 'never-paid';
	const FAILED = 'failed';

	const TIP = 'tip';
	const WALLET = 'wallet';
	const REFUND = 'refund';
	const GAP = 'gap';

	public static function getSelection(): array {
		return Sale::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SaleModel {
		if(self::$model === NULL) {
			self::$model = new SaleModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Sale::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SaleModel extends \ModuleModel {

	protected string $module = 'selling\Sale';
	protected string $package = 'selling';
	protected string $table = 'sellingSale';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'document' => ['int32', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'profile' => ['enum', [\selling\Sale::SALE, \selling\Sale::SALE_MARKET, \selling\Sale::MARKET, \selling\Sale::PURCHASE, \selling\Sale::COMPOSITION, \selling\Sale::SHARED, \selling\Sale::PASS], 'cast' => 'enum'],
			'taxes' => ['enum', [\selling\Sale::INCLUDING, \selling\Sale::EXCLUDING], 'cast' => 'enum'],
			'organic' => ['bool', 'cast' => 'bool'],
			'conversion' => ['bool', 'cast' => 'bool'],
			'nature' => ['enum', [\selling\Sale::GOOD, \selling\Sale::SERVICE, \selling\Sale::MIXED], 'null' => TRUE, 'cast' => 'enum'],
			'type' => ['enum', [\selling\Sale::PRIVATE, \selling\Sale::PRO], 'cast' => 'enum'],
			'discountPercent' => ['int8', 'min' => 0, 'max' => 100, 'cast' => 'int'],
			'discountPercentCalculated' => ['float32', 'min' => 0, 'max' => 100, 'cast' => 'float'],
			'discountValue' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'cast' => 'float'],
			'discountRound' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'cast' => 'float'],
			'items' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'hasVat' => ['bool', 'cast' => 'bool'],
			'vat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'cast' => 'float'],
			'vatByRate' => ['json', 'cast' => 'array'],
			'vatApplication' => ['enum', [\selling\Sale::NORMAL, \selling\Sale::INTRACOM, \selling\Sale::EXTRACOM], 'cast' => 'enum'],
			'priceInitial' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'priceExcludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'priceIncludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'shippingVatRate' => ['decimal', 'digits' => 4, 'decimal' => 2, 'min' => -99.99, 'max' => 99.99, 'null' => TRUE, 'cast' => 'float'],
			'shipping' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'secured' => ['bool', 'cast' => 'bool'],
			'securedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'closed' => ['bool', 'cast' => 'bool'],
			'closedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'closedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'preparationStatus' => ['enum', [\selling\Sale::COMPOSITION, \selling\Sale::DRAFT, \selling\Sale::BASKET, \selling\Sale::CONFIRMED, \selling\Sale::SELLING, \selling\Sale::PREPARED, \selling\Sale::DELIVERED, \selling\Sale::CANCELED, \selling\Sale::EXPIRED], 'cast' => 'enum'],
			'paymentStatus' => ['enum', [\selling\Sale::NOT_PAID, \selling\Sale::PARTIAL_PAID, \selling\Sale::OVERPAID, \selling\Sale::PAID, \selling\Sale::NEVER_PAID, \selling\Sale::FAILED], 'null' => TRUE, 'cast' => 'enum'],
			'paymentAmount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'paymentDepositAmount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'overpaidAllocation' => ['enum', [\selling\Sale::TIP, \selling\Sale::WALLET, \selling\Sale::REFUND, \selling\Sale::GAP], 'null' => TRUE, 'cast' => 'enum'],
			'overpaidAllocationAmount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'accountingIgnoredAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'accountingHash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'compositionOf' => ['element32', 'product\Product', 'null' => TRUE, 'cast' => 'element'],
			'compositionEndAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'marketSales' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'marketParent' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'marketDevice' => ['element32', 'selling\MarketDevice', 'null' => TRUE, 'cast' => 'element'],
			'marketSequence' => ['int32', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'marketChainHash' => ['textFixed', 'min' => 64, 'max' => 64, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'marketSeal' => ['textFixed', 'min' => 64, 'max' => 64, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'marketSoldAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'soldAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'imported' => ['bool', 'cast' => 'bool'],
			'catalogs' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'sharedParent' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'sharedSales' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'sharedCustomer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'orderFormValidUntil' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'orderFormPaymentCondition' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'orderFormHeader' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'orderFormFooter' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'deliveryNoteDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'deliveryNoteHeader' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'deliveryNoteFooter' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'invoice' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'pass' => ['element32', 'pass\Pass', 'null' => TRUE, 'cast' => 'element'],
			'shop' => ['element32', 'shop\Shop', 'null' => TRUE, 'cast' => 'element'],
			'shopDate' => ['element32', 'shop\Date', 'null' => TRUE, 'cast' => 'element'],
			'shopShared' => ['bool', 'cast' => 'bool'],
			'shopUpdated' => ['bool', 'cast' => 'bool'],
			'shopPoint' => ['element32', 'shop\Point', 'null' => TRUE, 'cast' => 'element'],
			'shopComment' => ['text8', 'min' => 1, 'max' => 250, 'null' => TRUE, 'cast' => 'string'],
			'deliveryStreet1' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'deliveryStreet2' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'deliveryPostcode' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'deliveryCity' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'deliveryCountry' => ['element32', 'user\Country', 'null' => TRUE, 'cast' => 'element'],
			'comment' => ['text24', 'null' => TRUE, 'cast' => 'string'],
			'crc32' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'deliveredAt' => ['date', 'cast' => 'string'],
			'paidAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'expiresAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'duplicateOf' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'statusAt' => ['datetime', 'cast' => 'string'],
			'statusBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'document', 'structure', 'customer', 'profile', 'taxes', 'organic', 'conversion', 'nature', 'type', 'discountPercent', 'discountPercentCalculated', 'discountValue', 'discountRound', 'items', 'hasVat', 'vat', 'vatByRate', 'vatApplication', 'priceInitial', 'priceExcludingVat', 'priceIncludingVat', 'shippingVatRate', 'shipping', 'secured', 'securedAt', 'closed', 'closedAt', 'closedBy', 'preparationStatus', 'paymentStatus', 'paymentAmount', 'paymentDepositAmount', 'overpaidAllocation', 'overpaidAllocationAmount', 'accountingIgnoredAt', 'accountingHash', 'compositionOf', 'compositionEndAt', 'marketSales', 'marketParent', 'marketDevice', 'marketSequence', 'marketChainHash', 'marketSeal', 'marketSoldAt', 'soldAt', 'imported', 'catalogs', 'sharedParent', 'sharedSales', 'sharedCustomer', 'orderFormValidUntil', 'orderFormPaymentCondition', 'orderFormHeader', 'orderFormFooter', 'deliveryNoteDate', 'deliveryNoteHeader', 'deliveryNoteFooter', 'invoice', 'pass', 'shop', 'shopDate', 'shopShared', 'shopUpdated', 'shopPoint', 'shopComment', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry', 'comment', 'crc32', 'createdAt', 'createdBy', 'deliveredAt', 'paidAt', 'expiresAt', 'duplicateOf', 'statusAt', 'statusBy'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'customer' => 'selling\Customer',
			'closedBy' => 'user\User',
			'compositionOf' => 'product\Product',
			'marketParent' => 'selling\Sale',
			'marketDevice' => 'selling\MarketDevice',
			'sharedParent' => 'selling\Sale',
			'sharedCustomer' => 'selling\Customer',
			'invoice' => 'selling\Invoice',
			'pass' => 'pass\Pass',
			'shop' => 'shop\Shop',
			'shopDate' => 'shop\Date',
			'shopPoint' => 'shop\Point',
			'deliveryCountry' => 'user\Country',
			'createdBy' => 'user\User',
			'duplicateOf' => 'selling\Sale',
			'statusBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'deliveredAt'],
			['structure', 'profile'],
			['sharedCustomer'],
			['sharedParent'],
			['customer'],
			['shopDate'],
			['shop'],
			['invoice'],
			['duplicateOf'],
			['accountingHash'],
			['marketParent'],
			['structure', 'createdAt']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['compositionOf', 'deliveredAt'],
			['structure', 'document'],
			['marketDevice', 'marketSequence']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'profile' :
				return Sale::SALE;

			case 'organic' :
				return FALSE;

			case 'conversion' :
				return FALSE;

			case 'discountPercent' :
				return 0;

			case 'discountPercentCalculated' :
				return 0;

			case 'discountValue' :
				return 0;

			case 'discountRound' :
				return 0;

			case 'items' :
				return 0;

			case 'vat' :
				return 0;

			case 'vatByRate' :
				return [];

			case 'vatApplication' :
				return Sale::NORMAL;

			case 'secured' :
				return FALSE;

			case 'closed' :
				return FALSE;

			case 'preparationStatus' :
				return Sale::DRAFT;

			case 'imported' :
				return FALSE;

			case 'shopShared' :
				return FALSE;

			case 'shopUpdated' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			case 'statusAt' :
				return new \Sql('NOW()');

			case 'statusBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'profile' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'taxes' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'nature' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'vatByRate' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'vatApplication' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'preparationStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'paymentStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'overpaidAllocation' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'catalogs' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'vatByRate' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'catalogs' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): SaleModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SaleModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SaleModel {
		return $this->where('id', ...$data);
	}

	public function whereDocument(...$data): SaleModel {
		return $this->where('document', ...$data);
	}

	public function whereStructure(...$data): SaleModel {
		return $this->where('structure', ...$data);
	}

	public function whereCustomer(...$data): SaleModel {
		return $this->where('customer', ...$data);
	}

	public function whereProfile(...$data): SaleModel {
		return $this->where('profile', ...$data);
	}

	public function whereTaxes(...$data): SaleModel {
		return $this->where('taxes', ...$data);
	}

	public function whereOrganic(...$data): SaleModel {
		return $this->where('organic', ...$data);
	}

	public function whereConversion(...$data): SaleModel {
		return $this->where('conversion', ...$data);
	}

	public function whereNature(...$data): SaleModel {
		return $this->where('nature', ...$data);
	}

	public function whereType(...$data): SaleModel {
		return $this->where('type', ...$data);
	}

	public function whereDiscountPercent(...$data): SaleModel {
		return $this->where('discountPercent', ...$data);
	}

	public function whereDiscountPercentCalculated(...$data): SaleModel {
		return $this->where('discountPercentCalculated', ...$data);
	}

	public function whereDiscountValue(...$data): SaleModel {
		return $this->where('discountValue', ...$data);
	}

	public function whereDiscountRound(...$data): SaleModel {
		return $this->where('discountRound', ...$data);
	}

	public function whereItems(...$data): SaleModel {
		return $this->where('items', ...$data);
	}

	public function whereHasVat(...$data): SaleModel {
		return $this->where('hasVat', ...$data);
	}

	public function whereVat(...$data): SaleModel {
		return $this->where('vat', ...$data);
	}

	public function whereVatByRate(...$data): SaleModel {
		return $this->where('vatByRate', ...$data);
	}

	public function whereVatApplication(...$data): SaleModel {
		return $this->where('vatApplication', ...$data);
	}

	public function wherePriceInitial(...$data): SaleModel {
		return $this->where('priceInitial', ...$data);
	}

	public function wherePriceExcludingVat(...$data): SaleModel {
		return $this->where('priceExcludingVat', ...$data);
	}

	public function wherePriceIncludingVat(...$data): SaleModel {
		return $this->where('priceIncludingVat', ...$data);
	}

	public function whereShippingVatRate(...$data): SaleModel {
		return $this->where('shippingVatRate', ...$data);
	}

	public function whereShipping(...$data): SaleModel {
		return $this->where('shipping', ...$data);
	}

	public function whereSecured(...$data): SaleModel {
		return $this->where('secured', ...$data);
	}

	public function whereSecuredAt(...$data): SaleModel {
		return $this->where('securedAt', ...$data);
	}

	public function whereClosed(...$data): SaleModel {
		return $this->where('closed', ...$data);
	}

	public function whereClosedAt(...$data): SaleModel {
		return $this->where('closedAt', ...$data);
	}

	public function whereClosedBy(...$data): SaleModel {
		return $this->where('closedBy', ...$data);
	}

	public function wherePreparationStatus(...$data): SaleModel {
		return $this->where('preparationStatus', ...$data);
	}

	public function wherePaymentStatus(...$data): SaleModel {
		return $this->where('paymentStatus', ...$data);
	}

	public function wherePaymentAmount(...$data): SaleModel {
		return $this->where('paymentAmount', ...$data);
	}

	public function wherePaymentDepositAmount(...$data): SaleModel {
		return $this->where('paymentDepositAmount', ...$data);
	}

	public function whereOverpaidAllocation(...$data): SaleModel {
		return $this->where('overpaidAllocation', ...$data);
	}

	public function whereOverpaidAllocationAmount(...$data): SaleModel {
		return $this->where('overpaidAllocationAmount', ...$data);
	}

	public function whereAccountingIgnoredAt(...$data): SaleModel {
		return $this->where('accountingIgnoredAt', ...$data);
	}

	public function whereAccountingHash(...$data): SaleModel {
		return $this->where('accountingHash', ...$data);
	}

	public function whereCompositionOf(...$data): SaleModel {
		return $this->where('compositionOf', ...$data);
	}

	public function whereCompositionEndAt(...$data): SaleModel {
		return $this->where('compositionEndAt', ...$data);
	}

	public function whereMarketSales(...$data): SaleModel {
		return $this->where('marketSales', ...$data);
	}

	public function whereMarketParent(...$data): SaleModel {
		return $this->where('marketParent', ...$data);
	}

	public function whereMarketDevice(...$data): SaleModel {
		return $this->where('marketDevice', ...$data);
	}

	public function whereMarketSequence(...$data): SaleModel {
		return $this->where('marketSequence', ...$data);
	}

	public function whereMarketChainHash(...$data): SaleModel {
		return $this->where('marketChainHash', ...$data);
	}

	public function whereMarketSeal(...$data): SaleModel {
		return $this->where('marketSeal', ...$data);
	}

	public function whereMarketSoldAt(...$data): SaleModel {
		return $this->where('marketSoldAt', ...$data);
	}

	public function whereSoldAt(...$data): SaleModel {
		return $this->where('soldAt', ...$data);
	}

	public function whereImported(...$data): SaleModel {
		return $this->where('imported', ...$data);
	}

	public function whereCatalogs(...$data): SaleModel {
		return $this->where('catalogs', ...$data);
	}

	public function whereSharedParent(...$data): SaleModel {
		return $this->where('sharedParent', ...$data);
	}

	public function whereSharedSales(...$data): SaleModel {
		return $this->where('sharedSales', ...$data);
	}

	public function whereSharedCustomer(...$data): SaleModel {
		return $this->where('sharedCustomer', ...$data);
	}

	public function whereOrderFormValidUntil(...$data): SaleModel {
		return $this->where('orderFormValidUntil', ...$data);
	}

	public function whereOrderFormPaymentCondition(...$data): SaleModel {
		return $this->where('orderFormPaymentCondition', ...$data);
	}

	public function whereOrderFormHeader(...$data): SaleModel {
		return $this->where('orderFormHeader', ...$data);
	}

	public function whereOrderFormFooter(...$data): SaleModel {
		return $this->where('orderFormFooter', ...$data);
	}

	public function whereDeliveryNoteDate(...$data): SaleModel {
		return $this->where('deliveryNoteDate', ...$data);
	}

	public function whereDeliveryNoteHeader(...$data): SaleModel {
		return $this->where('deliveryNoteHeader', ...$data);
	}

	public function whereDeliveryNoteFooter(...$data): SaleModel {
		return $this->where('deliveryNoteFooter', ...$data);
	}

	public function whereInvoice(...$data): SaleModel {
		return $this->where('invoice', ...$data);
	}

	public function wherePass(...$data): SaleModel {
		return $this->where('pass', ...$data);
	}

	public function whereShop(...$data): SaleModel {
		return $this->where('shop', ...$data);
	}

	public function whereShopDate(...$data): SaleModel {
		return $this->where('shopDate', ...$data);
	}

	public function whereShopShared(...$data): SaleModel {
		return $this->where('shopShared', ...$data);
	}

	public function whereShopUpdated(...$data): SaleModel {
		return $this->where('shopUpdated', ...$data);
	}

	public function whereShopPoint(...$data): SaleModel {
		return $this->where('shopPoint', ...$data);
	}

	public function whereShopComment(...$data): SaleModel {
		return $this->where('shopComment', ...$data);
	}

	public function whereDeliveryStreet1(...$data): SaleModel {
		return $this->where('deliveryStreet1', ...$data);
	}

	public function whereDeliveryStreet2(...$data): SaleModel {
		return $this->where('deliveryStreet2', ...$data);
	}

	public function whereDeliveryPostcode(...$data): SaleModel {
		return $this->where('deliveryPostcode', ...$data);
	}

	public function whereDeliveryCity(...$data): SaleModel {
		return $this->where('deliveryCity', ...$data);
	}

	public function whereDeliveryCountry(...$data): SaleModel {
		return $this->where('deliveryCountry', ...$data);
	}

	public function whereComment(...$data): SaleModel {
		return $this->where('comment', ...$data);
	}

	public function whereCrc32(...$data): SaleModel {
		return $this->where('crc32', ...$data);
	}

	public function whereCreatedAt(...$data): SaleModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): SaleModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereDeliveredAt(...$data): SaleModel {
		return $this->where('deliveredAt', ...$data);
	}

	public function wherePaidAt(...$data): SaleModel {
		return $this->where('paidAt', ...$data);
	}

	public function whereExpiresAt(...$data): SaleModel {
		return $this->where('expiresAt', ...$data);
	}

	public function whereDuplicateOf(...$data): SaleModel {
		return $this->where('duplicateOf', ...$data);
	}

	public function whereStatusAt(...$data): SaleModel {
		return $this->where('statusAt', ...$data);
	}

	public function whereStatusBy(...$data): SaleModel {
		return $this->where('statusBy', ...$data);
	}


}


abstract class SaleCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Sale {

		$e = new Sale();

		if(empty($id)) {
			Sale::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Sale::getSelection();
		}

		if(Sale::model()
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
			$properties = Sale::getSelection();
		}

		if($sort !== NULL) {
			Sale::model()->sort($sort);
		}

		return Sale::model()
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

	public static function getNewElement(array $properties = []): Sale {

		return new Sale($properties);

	}

	public static function create(Sale $e): void {

		Sale::model()->insert($e);

	}

	public static function update(Sale $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Sale::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Sale $e, array $properties): void {

		self::$affected = Sale::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Sale $e): void {

		$e->expects(['id']);

		self::$affected = Sale::model()->delete($e);

	}

}


class SalePage extends \ModulePage {

	protected string $module = 'selling\Sale';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SaleLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SaleLib::getPropertiesUpdate()
		);
	}

}
?>