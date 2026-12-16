<?php
namespace pass;

abstract class PassElement extends \Element {

	use \FilterElement;

	private static ?PassModel $model = NULL;

	const ACTIVE = 'active';
	const CLOSED = 'closed';
	const CANCELED = 'canceled';

	public static function getSelection(): array {
		return Pass::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PassModel {
		if(self::$model === NULL) {
			self::$model = new PassModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Pass::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PassModel extends \ModuleModel {

	protected string $module = 'pass\Pass';
	protected string $package = 'pass';
	protected string $table = 'pass';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'offer' => ['element32', 'pass\Offer', 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'sale' => ['element32', 'selling\Sale', 'unique' => TRUE, 'cast' => 'element'],
			'price' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.0, 'max' => 999999.99, 'cast' => 'float'],
			'deliveries' => ['int16', 'min' => 1, 'max' => 200, 'cast' => 'int'],
			'payments' => ['int8', 'min' => 1, 'max' => 12, 'cast' => 'int'],
			'startAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\pass\Pass::ACTIVE, \pass\Pass::CLOSED, \pass\Pass::CANCELED], 'cast' => 'enum'],
			'canceledAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'canceledReason' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'canceledBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'walletEmailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'cardExternalId' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'cardConsentAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'cardStoppedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'offer', 'customer', 'sale', 'price', 'deliveries', 'payments', 'startAt', 'status', 'canceledAt', 'canceledReason', 'canceledBy', 'walletEmailedAt', 'cardExternalId', 'cardConsentAt', 'cardStoppedAt', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'offer' => 'pass\Offer',
			'customer' => 'selling\Customer',
			'sale' => 'selling\Sale',
			'canceledBy' => 'user\User',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'status'],
			['offer', 'status'],
			['customer']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['sale']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'payments' :
				return 1;

			case 'status' :
				return Pass::ACTIVE;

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

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): PassModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PassModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PassModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): PassModel {
		return $this->where('structure', ...$data);
	}

	public function whereOffer(...$data): PassModel {
		return $this->where('offer', ...$data);
	}

	public function whereCustomer(...$data): PassModel {
		return $this->where('customer', ...$data);
	}

	public function whereSale(...$data): PassModel {
		return $this->where('sale', ...$data);
	}

	public function wherePrice(...$data): PassModel {
		return $this->where('price', ...$data);
	}

	public function whereDeliveries(...$data): PassModel {
		return $this->where('deliveries', ...$data);
	}

	public function wherePayments(...$data): PassModel {
		return $this->where('payments', ...$data);
	}

	public function whereStartAt(...$data): PassModel {
		return $this->where('startAt', ...$data);
	}

	public function whereStatus(...$data): PassModel {
		return $this->where('status', ...$data);
	}

	public function whereCanceledAt(...$data): PassModel {
		return $this->where('canceledAt', ...$data);
	}

	public function whereCanceledReason(...$data): PassModel {
		return $this->where('canceledReason', ...$data);
	}

	public function whereCanceledBy(...$data): PassModel {
		return $this->where('canceledBy', ...$data);
	}

	public function whereWalletEmailedAt(...$data): PassModel {
		return $this->where('walletEmailedAt', ...$data);
	}

	public function whereCardExternalId(...$data): PassModel {
		return $this->where('cardExternalId', ...$data);
	}

	public function whereCardConsentAt(...$data): PassModel {
		return $this->where('cardConsentAt', ...$data);
	}

	public function whereCardStoppedAt(...$data): PassModel {
		return $this->where('cardStoppedAt', ...$data);
	}

	public function whereCreatedAt(...$data): PassModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): PassModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class PassCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Pass {

		$e = new Pass();

		if(empty($id)) {
			Pass::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Pass::getSelection();
		}

		if(Pass::model()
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
			$properties = Pass::getSelection();
		}

		if($sort !== NULL) {
			Pass::model()->sort($sort);
		}

		return Pass::model()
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

	public static function getNewElement(array $properties = []): Pass {

		return new Pass($properties);

	}

	public static function create(Pass $e): void {

		Pass::model()->insert($e);

	}

	public static function update(Pass $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Pass::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Pass $e, array $properties): void {

		self::$affected = Pass::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Pass $e): void {

		$e->expects(['id']);

		self::$affected = Pass::model()->delete($e);

	}

}


class PassPage extends \ModulePage {

	protected string $module = 'pass\Pass';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PassLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PassLib::getPropertiesUpdate()
		);
	}

}
?>