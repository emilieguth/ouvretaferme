<?php
namespace amap;

abstract class ContractWaitingElement extends \Element {

	use \FilterElement;

	private static ?ContractWaitingModel $model = NULL;

	const LISTED = 'listed';
	const OFFERED = 'offered';
	const TAKEN = 'taken';
	const DECLINED = 'declined';
	const LEFT = 'left';
	const EXPIRED = 'expired';

	public static function getSelection(): array {
		return ContractWaiting::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ContractWaitingModel {
		if(self::$model === NULL) {
			self::$model = new ContractWaitingModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ContractWaiting::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ContractWaitingModel extends \ModuleModel {

	protected string $module = 'amap\ContractWaiting';
	protected string $package = 'amap';
	protected string $table = 'amapContractWaiting';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'contract' => ['element32', 'amap\Contract', 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'membershipRequest' => ['element32', 'amap\MembershipRequest', 'null' => TRUE, 'cast' => 'element'],
			'status' => ['enum', [\amap\ContractWaiting::LISTED, \amap\ContractWaiting::OFFERED, \amap\ContractWaiting::TAKEN, \amap\ContractWaiting::DECLINED, \amap\ContractWaiting::LEFT, \amap\ContractWaiting::EXPIRED], 'cast' => 'enum'],
			'listedAt' => ['datetime', 'cast' => 'string'],
			'offeredUntil' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'leftAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'contract', 'customer', 'membershipRequest', 'status', 'listedAt', 'offeredUntil', 'createdBy', 'leftAt'
		]);

		$this->propertiesToModule += [
			'contract' => 'amap\Contract',
			'customer' => 'selling\Customer',
			'membershipRequest' => 'amap\MembershipRequest',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['contract', 'status'],
			['customer'],
			['status', 'offeredUntil']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return ContractWaiting::LISTED;

			case 'listedAt' :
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

	public function select(...$fields): ContractWaitingModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ContractWaitingModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ContractWaitingModel {
		return $this->where('id', ...$data);
	}

	public function whereContract(...$data): ContractWaitingModel {
		return $this->where('contract', ...$data);
	}

	public function whereCustomer(...$data): ContractWaitingModel {
		return $this->where('customer', ...$data);
	}

	public function whereMembershipRequest(...$data): ContractWaitingModel {
		return $this->where('membershipRequest', ...$data);
	}

	public function whereStatus(...$data): ContractWaitingModel {
		return $this->where('status', ...$data);
	}

	public function whereListedAt(...$data): ContractWaitingModel {
		return $this->where('listedAt', ...$data);
	}

	public function whereOfferedUntil(...$data): ContractWaitingModel {
		return $this->where('offeredUntil', ...$data);
	}

	public function whereCreatedBy(...$data): ContractWaitingModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereLeftAt(...$data): ContractWaitingModel {
		return $this->where('leftAt', ...$data);
	}


}


abstract class ContractWaitingCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ContractWaiting {

		$e = new ContractWaiting();

		if(empty($id)) {
			ContractWaiting::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ContractWaiting::getSelection();
		}

		if(ContractWaiting::model()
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
			$properties = ContractWaiting::getSelection();
		}

		if($sort !== NULL) {
			ContractWaiting::model()->sort($sort);
		}

		return ContractWaiting::model()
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

	public static function getNewElement(array $properties = []): ContractWaiting {

		return new ContractWaiting($properties);

	}

	public static function create(ContractWaiting $e): void {

		ContractWaiting::model()->insert($e);

	}

	public static function update(ContractWaiting $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ContractWaiting::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ContractWaiting $e, array $properties): void {

		self::$affected = ContractWaiting::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ContractWaiting $e): void {

		$e->expects(['id']);

		self::$affected = ContractWaiting::model()->delete($e);

	}

}


class ContractWaitingPage extends \ModulePage {

	protected string $module = 'amap\ContractWaiting';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ContractWaitingLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ContractWaitingLib::getPropertiesUpdate()
		);
	}

}
?>