<?php
namespace amap;

abstract class ContractElement extends \Element {

	use \FilterElement;

	private static ?ContractModel $model = NULL;

	const SEASON_BASKET = 'season-basket';
	const ORDER_BY_DATE = 'order-by-date';

	const DRAFT = 'draft';
	const OPEN = 'open';
	const ARCHIVED = 'archived';

	const PRODUCER = 'producer';
	const AMAP = 'amap';

	const DENIED = 'denied';
	const PRORATA = 'prorata';

	const POSTPONE = 'postpone';
	const DEDUCT = 'deduct';

	const SALE = 'sale';
	const WALLET = 'wallet';
	const INVOICE = 'invoice';
	const SCHEDULE = 'schedule';

	const MONTHLY = 'monthly';
	const BY_DELIVERY = 'by-delivery';

	public static function getSelection(): array {
		return Contract::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ContractModel {
		if(self::$model === NULL) {
			self::$model = new ContractModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Contract::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ContractModel extends \ModuleModel {

	protected string $module = 'amap\Contract';
	protected string $package = 'amap';
	protected string $table = 'amapContract';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'producer' => ['element32', 'amap\Producer', 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'description' => ['text8', 'min' => 1, 'max' => 80, 'null' => TRUE, 'cast' => 'string'],
			'profile' => ['enum', [\amap\Contract::SEASON_BASKET, \amap\Contract::ORDER_BY_DATE], 'cast' => 'enum'],
			'status' => ['enum', [\amap\Contract::DRAFT, \amap\Contract::OPEN, \amap\Contract::ARCHIVED], 'cast' => 'enum'],
			'source' => ['enum', [\amap\Contract::PRODUCER, \amap\Contract::AMAP], 'cast' => 'enum'],
			'startAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'endAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'places' => ['int16', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'subscriptionEndAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'subscriptionEndClosesOrder' => ['bool', 'cast' => 'bool'],
			'subscriptionDelay' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'subscriptionLate' => ['enum', [\amap\Contract::DENIED, \amap\Contract::PRORATA], 'cast' => 'enum'],
			'distributionsMin' => ['int16', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'distributionsMax' => ['int16', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'absencesMin' => ['int16', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'absencesMax' => ['int16', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'absence' => ['enum', [\amap\Contract::POSTPONE, \amap\Contract::DEDUCT], 'cast' => 'enum'],
			'absenceDelay' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'changeDelay' => ['int8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'saleDelay' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'orderDelay' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'paymentDates' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'paymentCounts' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'paymentMin' => ['int16', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'paymentMethods' => ['json', 'cast' => 'array'],
			'paymentMethodDefault' => ['element32', 'payment\Method', 'null' => TRUE, 'cast' => 'element'],
			'paymentCheckOrder' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'paymentIban' => ['text8', 'min' => 15, 'max' => 34, 'null' => TRUE, 'cast' => 'string'],
			'paymentTransferLabel' => ['text8', 'min' => 1, 'max' => 60, 'null' => TRUE, 'cast' => 'string'],
			'paymentOnline' => ['bool', 'cast' => 'bool'],
			'paymentMode' => ['enum', [\amap\Contract::SALE, \amap\Contract::WALLET, \amap\Contract::INVOICE, \amap\Contract::SCHEDULE], 'cast' => 'enum'],
			'invoicing' => ['enum', [\amap\Contract::MONTHLY, \amap\Contract::BY_DELIVERY], 'cast' => 'enum'],
			'conditions' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'continuationEmailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'duplicatedFrom' => ['element32', 'amap\Contract', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'publishedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'publishedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'producer', 'name', 'description', 'profile', 'status', 'source', 'startAt', 'endAt', 'places', 'subscriptionEndAt', 'subscriptionEndClosesOrder', 'subscriptionDelay', 'subscriptionLate', 'distributionsMin', 'distributionsMax', 'absencesMin', 'absencesMax', 'absence', 'absenceDelay', 'changeDelay', 'saleDelay', 'orderDelay', 'paymentDates', 'paymentCounts', 'paymentMin', 'paymentMethods', 'paymentMethodDefault', 'paymentCheckOrder', 'paymentIban', 'paymentTransferLabel', 'paymentOnline', 'paymentMode', 'invoicing', 'conditions', 'continuationEmailedAt', 'duplicatedFrom', 'createdAt', 'createdBy', 'publishedAt', 'publishedBy'
		]);

		$this->propertiesToModule += [
			'producer' => 'amap\Producer',
			'paymentMethodDefault' => 'payment\Method',
			'duplicatedFrom' => 'amap\Contract',
			'createdBy' => 'user\User',
			'publishedBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['producer', 'status'],
			['duplicatedFrom']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Contract::DRAFT;

			case 'source' :
				return Contract::PRODUCER;

			case 'subscriptionEndClosesOrder' :
				return FALSE;

			case 'subscriptionLate' :
				return Contract::DENIED;

			case 'absence' :
				return Contract::POSTPONE;

			case 'absenceDelay' :
				return 0;

			case 'changeDelay' :
				return 3;

			case 'saleDelay' :
				return 6;

			case 'paymentMethods' :
				return [];

			case 'paymentOnline' :
				return FALSE;

			case 'paymentMode' :
				return Contract::SALE;

			case 'invoicing' :
				return Contract::MONTHLY;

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

			case 'profile' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'source' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'subscriptionLate' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'absence' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'paymentDates' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'paymentCounts' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'paymentMethods' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'paymentMode' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'invoicing' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'paymentDates' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'paymentCounts' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'paymentMethods' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): ContractModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ContractModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ContractModel {
		return $this->where('id', ...$data);
	}

	public function whereProducer(...$data): ContractModel {
		return $this->where('producer', ...$data);
	}

	public function whereName(...$data): ContractModel {
		return $this->where('name', ...$data);
	}

	public function whereDescription(...$data): ContractModel {
		return $this->where('description', ...$data);
	}

	public function whereProfile(...$data): ContractModel {
		return $this->where('profile', ...$data);
	}

	public function whereStatus(...$data): ContractModel {
		return $this->where('status', ...$data);
	}

	public function whereSource(...$data): ContractModel {
		return $this->where('source', ...$data);
	}

	public function whereStartAt(...$data): ContractModel {
		return $this->where('startAt', ...$data);
	}

	public function whereEndAt(...$data): ContractModel {
		return $this->where('endAt', ...$data);
	}

	public function wherePlaces(...$data): ContractModel {
		return $this->where('places', ...$data);
	}

	public function whereSubscriptionEndAt(...$data): ContractModel {
		return $this->where('subscriptionEndAt', ...$data);
	}

	public function whereSubscriptionEndClosesOrder(...$data): ContractModel {
		return $this->where('subscriptionEndClosesOrder', ...$data);
	}

	public function whereSubscriptionDelay(...$data): ContractModel {
		return $this->where('subscriptionDelay', ...$data);
	}

	public function whereSubscriptionLate(...$data): ContractModel {
		return $this->where('subscriptionLate', ...$data);
	}

	public function whereDistributionsMin(...$data): ContractModel {
		return $this->where('distributionsMin', ...$data);
	}

	public function whereDistributionsMax(...$data): ContractModel {
		return $this->where('distributionsMax', ...$data);
	}

	public function whereAbsencesMin(...$data): ContractModel {
		return $this->where('absencesMin', ...$data);
	}

	public function whereAbsencesMax(...$data): ContractModel {
		return $this->where('absencesMax', ...$data);
	}

	public function whereAbsence(...$data): ContractModel {
		return $this->where('absence', ...$data);
	}

	public function whereAbsenceDelay(...$data): ContractModel {
		return $this->where('absenceDelay', ...$data);
	}

	public function whereChangeDelay(...$data): ContractModel {
		return $this->where('changeDelay', ...$data);
	}

	public function whereSaleDelay(...$data): ContractModel {
		return $this->where('saleDelay', ...$data);
	}

	public function whereOrderDelay(...$data): ContractModel {
		return $this->where('orderDelay', ...$data);
	}

	public function wherePaymentDates(...$data): ContractModel {
		return $this->where('paymentDates', ...$data);
	}

	public function wherePaymentCounts(...$data): ContractModel {
		return $this->where('paymentCounts', ...$data);
	}

	public function wherePaymentMin(...$data): ContractModel {
		return $this->where('paymentMin', ...$data);
	}

	public function wherePaymentMethods(...$data): ContractModel {
		return $this->where('paymentMethods', ...$data);
	}

	public function wherePaymentMethodDefault(...$data): ContractModel {
		return $this->where('paymentMethodDefault', ...$data);
	}

	public function wherePaymentCheckOrder(...$data): ContractModel {
		return $this->where('paymentCheckOrder', ...$data);
	}

	public function wherePaymentIban(...$data): ContractModel {
		return $this->where('paymentIban', ...$data);
	}

	public function wherePaymentTransferLabel(...$data): ContractModel {
		return $this->where('paymentTransferLabel', ...$data);
	}

	public function wherePaymentOnline(...$data): ContractModel {
		return $this->where('paymentOnline', ...$data);
	}

	public function wherePaymentMode(...$data): ContractModel {
		return $this->where('paymentMode', ...$data);
	}

	public function whereInvoicing(...$data): ContractModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereConditions(...$data): ContractModel {
		return $this->where('conditions', ...$data);
	}

	public function whereContinuationEmailedAt(...$data): ContractModel {
		return $this->where('continuationEmailedAt', ...$data);
	}

	public function whereDuplicatedFrom(...$data): ContractModel {
		return $this->where('duplicatedFrom', ...$data);
	}

	public function whereCreatedAt(...$data): ContractModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ContractModel {
		return $this->where('createdBy', ...$data);
	}

	public function wherePublishedAt(...$data): ContractModel {
		return $this->where('publishedAt', ...$data);
	}

	public function wherePublishedBy(...$data): ContractModel {
		return $this->where('publishedBy', ...$data);
	}


}


abstract class ContractCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Contract {

		$e = new Contract();

		if(empty($id)) {
			Contract::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Contract::getSelection();
		}

		if(Contract::model()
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
			$properties = Contract::getSelection();
		}

		if($sort !== NULL) {
			Contract::model()->sort($sort);
		}

		return Contract::model()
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

	public static function getNewElement(array $properties = []): Contract {

		return new Contract($properties);

	}

	public static function create(Contract $e): void {

		Contract::model()->insert($e);

	}

	public static function update(Contract $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Contract::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Contract $e, array $properties): void {

		self::$affected = Contract::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Contract $e): void {

		$e->expects(['id']);

		self::$affected = Contract::model()->delete($e);

	}

}


class ContractPage extends \ModulePage {

	protected string $module = 'amap\Contract';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ContractLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ContractLib::getPropertiesUpdate()
		);
	}

}
?>