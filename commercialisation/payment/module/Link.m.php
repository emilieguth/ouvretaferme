<?php
namespace payment;

abstract class LinkElement extends \Element {

	use \FilterElement;

	private static ?LinkModel $model = NULL;

	const SALE = 'sale';
	const INVOICE = 'invoice';
	const WALLET = 'wallet';

	const STRIPE = 'stripe';
	const SUMUP = 'sumup';

	const ACTIVE = 'active';
	const PAID = 'paid';
	const INACTIVE = 'inactive';
	const EXPIRED = 'expired';

	public static function getSelection(): array {
		return Link::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): LinkModel {
		if(self::$model === NULL) {
			self::$model = new LinkModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Link::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class LinkModel extends \ModuleModel {

	protected string $module = 'payment\Link';
	protected string $package = 'payment';
	protected string $table = 'paymentLink';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'source' => ['enum', [\payment\Link::SALE, \payment\Link::INVOICE, \payment\Link::WALLET], 'cast' => 'enum'],
			'partner' => ['enum', [\payment\Link::STRIPE, \payment\Link::SUMUP], 'cast' => 'enum'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'invoice' => ['element32', 'selling\Invoice', 'null' => TRUE, 'cast' => 'element'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'null' => TRUE, 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'amountIncludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'paymentLinkId' => ['text8', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'checkoutId' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'url' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'redirectUrl' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'validUntil' => ['date', 'cast' => 'string'],
			'status' => ['enum', [\payment\Link::ACTIVE, \payment\Link::PAID, \payment\Link::INACTIVE, \payment\Link::EXPIRED], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'sentToClientAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'paidAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'source', 'partner', 'sale', 'invoice', 'invoicing', 'customer', 'structure', 'amountIncludingVat', 'paymentLinkId', 'checkoutId', 'url', 'redirectUrl', 'validUntil', 'status', 'createdAt', 'sentToClientAt', 'paidAt'
		]);

		$this->propertiesToModule += [
			'sale' => 'selling\Sale',
			'invoice' => 'selling\Invoice',
			'invoicing' => 'invoicing\Invoicing',
			'customer' => 'selling\Customer',
			'structure' => 'structure\Structure',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure'],
			['customer'],
			['sale'],
			['invoice']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['paymentLinkId']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'partner' :
				return Link::STRIPE;

			case 'status' :
				return Link::ACTIVE;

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

			case 'partner' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): LinkModel {
		return parent::select(...$fields);
	}

	public function where(...$data): LinkModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): LinkModel {
		return $this->where('id', ...$data);
	}

	public function whereSource(...$data): LinkModel {
		return $this->where('source', ...$data);
	}

	public function wherePartner(...$data): LinkModel {
		return $this->where('partner', ...$data);
	}

	public function whereSale(...$data): LinkModel {
		return $this->where('sale', ...$data);
	}

	public function whereInvoice(...$data): LinkModel {
		return $this->where('invoice', ...$data);
	}

	public function whereInvoicing(...$data): LinkModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereCustomer(...$data): LinkModel {
		return $this->where('customer', ...$data);
	}

	public function whereStructure(...$data): LinkModel {
		return $this->where('structure', ...$data);
	}

	public function whereAmountIncludingVat(...$data): LinkModel {
		return $this->where('amountIncludingVat', ...$data);
	}

	public function wherePaymentLinkId(...$data): LinkModel {
		return $this->where('paymentLinkId', ...$data);
	}

	public function whereCheckoutId(...$data): LinkModel {
		return $this->where('checkoutId', ...$data);
	}

	public function whereUrl(...$data): LinkModel {
		return $this->where('url', ...$data);
	}

	public function whereRedirectUrl(...$data): LinkModel {
		return $this->where('redirectUrl', ...$data);
	}

	public function whereValidUntil(...$data): LinkModel {
		return $this->where('validUntil', ...$data);
	}

	public function whereStatus(...$data): LinkModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): LinkModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereSentToClientAt(...$data): LinkModel {
		return $this->where('sentToClientAt', ...$data);
	}

	public function wherePaidAt(...$data): LinkModel {
		return $this->where('paidAt', ...$data);
	}


}


abstract class LinkCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Link {

		$e = new Link();

		if(empty($id)) {
			Link::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Link::getSelection();
		}

		if(Link::model()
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
			$properties = Link::getSelection();
		}

		if($sort !== NULL) {
			Link::model()->sort($sort);
		}

		return Link::model()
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

	public static function getNewElement(array $properties = []): Link {

		return new Link($properties);

	}

	public static function create(Link $e): void {

		Link::model()->insert($e);

	}

	public static function update(Link $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Link::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Link $e, array $properties): void {

		self::$affected = Link::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Link $e): void {

		$e->expects(['id']);

		self::$affected = Link::model()->delete($e);

	}

}


class LinkPage extends \ModulePage {

	protected string $module = 'payment\Link';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? LinkLib::getPropertiesCreate(),
		   $propertiesUpdate ?? LinkLib::getPropertiesUpdate()
		);
	}

}
?>