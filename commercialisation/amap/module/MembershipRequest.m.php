<?php
namespace amap;

abstract class MembershipRequestElement extends \Element {

	use \FilterElement;

	private static ?MembershipRequestModel $model = NULL;

	const WAITING = 'waiting';
	const ACCEPTED = 'accepted';
	const REFUSED = 'refused';

	public static function getSelection(): array {
		return MembershipRequest::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MembershipRequestModel {
		if(self::$model === NULL) {
			self::$model = new MembershipRequestModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('MembershipRequest::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MembershipRequestModel extends \ModuleModel {

	protected string $module = 'amap\MembershipRequest';
	protected string $package = 'amap';
	protected string $table = 'amapMembershipRequest';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'amap' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'firstName' => ['text8', 'min' => 1, 'max' => 30, 'collate' => 'general', 'cast' => 'string'],
			'lastName' => ['text8', 'min' => 1, 'max' => 30, 'collate' => 'general', 'cast' => 'string'],
			'email' => ['email', 'cast' => 'string'],
			'phone' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'fields' => ['json', 'cast' => 'array'],
			'contracts' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'amount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.0, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'priceName' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'method' => ['element32', 'payment\Method', 'null' => TRUE, 'cast' => 'element'],
			'status' => ['enum', [\amap\MembershipRequest::WAITING, \amap\MembershipRequest::ACCEPTED, \amap\MembershipRequest::REFUSED], 'cast' => 'enum'],
			'customer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'membership' => ['element32', 'amap\Membership', 'null' => TRUE, 'cast' => 'element'],
			'sale' => ['element32', 'selling\Sale', 'null' => TRUE, 'cast' => 'element'],
			'refusedReason' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'refusedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'token' => ['textFixed', 'min' => 30, 'max' => 30, 'charset' => 'ascii', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'sentAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'confirmedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'amap', 'firstName', 'lastName', 'email', 'phone', 'fields', 'contracts', 'amount', 'priceName', 'method', 'status', 'customer', 'membership', 'sale', 'refusedReason', 'refusedAt', 'token', 'sentAt', 'confirmedAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'amap' => 'structure\Structure',
			'method' => 'payment\Method',
			'customer' => 'selling\Customer',
			'membership' => 'amap\Membership',
			'sale' => 'selling\Sale',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['amap', 'status', 'createdAt'],
			['customer'],
			['email']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['token']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'fields' :
				return [];

			case 'status' :
				return MembershipRequest::WAITING;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'fields' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'contracts' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'fields' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'contracts' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): MembershipRequestModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MembershipRequestModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MembershipRequestModel {
		return $this->where('id', ...$data);
	}

	public function whereAmap(...$data): MembershipRequestModel {
		return $this->where('amap', ...$data);
	}

	public function whereFirstName(...$data): MembershipRequestModel {
		return $this->where('firstName', ...$data);
	}

	public function whereLastName(...$data): MembershipRequestModel {
		return $this->where('lastName', ...$data);
	}

	public function whereEmail(...$data): MembershipRequestModel {
		return $this->where('email', ...$data);
	}

	public function wherePhone(...$data): MembershipRequestModel {
		return $this->where('phone', ...$data);
	}

	public function whereFields(...$data): MembershipRequestModel {
		return $this->where('fields', ...$data);
	}

	public function whereContracts(...$data): MembershipRequestModel {
		return $this->where('contracts', ...$data);
	}

	public function whereAmount(...$data): MembershipRequestModel {
		return $this->where('amount', ...$data);
	}

	public function wherePriceName(...$data): MembershipRequestModel {
		return $this->where('priceName', ...$data);
	}

	public function whereMethod(...$data): MembershipRequestModel {
		return $this->where('method', ...$data);
	}

	public function whereStatus(...$data): MembershipRequestModel {
		return $this->where('status', ...$data);
	}

	public function whereCustomer(...$data): MembershipRequestModel {
		return $this->where('customer', ...$data);
	}

	public function whereMembership(...$data): MembershipRequestModel {
		return $this->where('membership', ...$data);
	}

	public function whereSale(...$data): MembershipRequestModel {
		return $this->where('sale', ...$data);
	}

	public function whereRefusedReason(...$data): MembershipRequestModel {
		return $this->where('refusedReason', ...$data);
	}

	public function whereRefusedAt(...$data): MembershipRequestModel {
		return $this->where('refusedAt', ...$data);
	}

	public function whereToken(...$data): MembershipRequestModel {
		return $this->where('token', ...$data);
	}

	public function whereSentAt(...$data): MembershipRequestModel {
		return $this->where('sentAt', ...$data);
	}

	public function whereConfirmedAt(...$data): MembershipRequestModel {
		return $this->where('confirmedAt', ...$data);
	}

	public function whereCreatedAt(...$data): MembershipRequestModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class MembershipRequestCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): MembershipRequest {

		$e = new MembershipRequest();

		if(empty($id)) {
			MembershipRequest::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = MembershipRequest::getSelection();
		}

		if(MembershipRequest::model()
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
			$properties = MembershipRequest::getSelection();
		}

		if($sort !== NULL) {
			MembershipRequest::model()->sort($sort);
		}

		return MembershipRequest::model()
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

	public static function getNewElement(array $properties = []): MembershipRequest {

		return new MembershipRequest($properties);

	}

	public static function create(MembershipRequest $e): void {

		MembershipRequest::model()->insert($e);

	}

	public static function update(MembershipRequest $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = MembershipRequest::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, MembershipRequest $e, array $properties): void {

		self::$affected = MembershipRequest::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(MembershipRequest $e): void {

		$e->expects(['id']);

		self::$affected = MembershipRequest::model()->delete($e);

	}

}


class MembershipRequestPage extends \ModulePage {

	protected string $module = 'amap\MembershipRequest';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MembershipRequestLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MembershipRequestLib::getPropertiesUpdate()
		);
	}

}
?>