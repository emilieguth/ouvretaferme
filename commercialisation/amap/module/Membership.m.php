<?php
namespace amap;

abstract class MembershipElement extends \Element {

	use \FilterElement;

	private static ?MembershipModel $model = NULL;

	const VALID = 'valid';
	const EXPIRED = 'expired';
	const CANCELED = 'canceled';

	const OFFICE = 'office';
	const FORM = 'form';

	public static function getSelection(): array {
		return Membership::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MembershipModel {
		if(self::$model === NULL) {
			self::$model = new MembershipModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Membership::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MembershipModel extends \ModuleModel {

	protected string $module = 'amap\Membership';
	protected string $package = 'amap';
	protected string $table = 'amapMembership';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'amap' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'cast' => 'element'],
			'amount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.0, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'priceName' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'method' => ['element32', 'payment\Method', 'null' => TRUE, 'cast' => 'element'],
			'startAt' => ['date', 'cast' => 'string'],
			'endAt' => ['date', 'cast' => 'string'],
			'status' => ['enum', [\amap\Membership::VALID, \amap\Membership::EXPIRED, \amap\Membership::CANCELED], 'cast' => 'enum'],
			'source' => ['enum', [\amap\Membership::OFFICE, \amap\Membership::FORM], 'cast' => 'enum'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'renewEmailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'amap', 'customer', 'amount', 'priceName', 'method', 'startAt', 'endAt', 'status', 'source', 'sale', 'renewEmailedAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'amap' => 'structure\Structure',
			'customer' => 'selling\Customer',
			'method' => 'payment\Method',
			'sale' => 'selling\Sale',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['amap', 'status'],
			['status', 'endAt'],
			['customer'],
			['sale']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Membership::VALID;

			case 'source' :
				return Membership::OFFICE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'source' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): MembershipModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MembershipModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MembershipModel {
		return $this->where('id', ...$data);
	}

	public function whereAmap(...$data): MembershipModel {
		return $this->where('amap', ...$data);
	}

	public function whereCustomer(...$data): MembershipModel {
		return $this->where('customer', ...$data);
	}

	public function whereAmount(...$data): MembershipModel {
		return $this->where('amount', ...$data);
	}

	public function wherePriceName(...$data): MembershipModel {
		return $this->where('priceName', ...$data);
	}

	public function whereMethod(...$data): MembershipModel {
		return $this->where('method', ...$data);
	}

	public function whereStartAt(...$data): MembershipModel {
		return $this->where('startAt', ...$data);
	}

	public function whereEndAt(...$data): MembershipModel {
		return $this->where('endAt', ...$data);
	}

	public function whereStatus(...$data): MembershipModel {
		return $this->where('status', ...$data);
	}

	public function whereSource(...$data): MembershipModel {
		return $this->where('source', ...$data);
	}

	public function whereSale(...$data): MembershipModel {
		return $this->where('sale', ...$data);
	}

	public function whereRenewEmailedAt(...$data): MembershipModel {
		return $this->where('renewEmailedAt', ...$data);
	}

	public function whereCreatedAt(...$data): MembershipModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class MembershipCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Membership {

		$e = new Membership();

		if(empty($id)) {
			Membership::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Membership::getSelection();
		}

		if(Membership::model()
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
			$properties = Membership::getSelection();
		}

		if($sort !== NULL) {
			Membership::model()->sort($sort);
		}

		return Membership::model()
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

	public static function getNewElement(array $properties = []): Membership {

		return new Membership($properties);

	}

	public static function create(Membership $e): void {

		Membership::model()->insert($e);

	}

	public static function update(Membership $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Membership::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Membership $e, array $properties): void {

		self::$affected = Membership::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Membership $e): void {

		$e->expects(['id']);

		self::$affected = Membership::model()->delete($e);

	}

}


class MembershipPage extends \ModulePage {

	protected string $module = 'amap\Membership';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MembershipLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MembershipLib::getPropertiesUpdate()
		);
	}

}
?>