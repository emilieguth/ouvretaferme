<?php
namespace amap;

abstract class SubscriptionInvitationElement extends \Element {

	use \FilterElement;

	private static ?SubscriptionInvitationModel $model = NULL;

	const ALTERNATE = 'alternate';
	const EITHER = 'either';

	const HOLDER = 'holder';
	const HALF = 'half';

	const SENT = 'sent';
	const ASKED = 'asked';
	const ACCEPTED = 'accepted';
	const DECLINED = 'declined';
	const CANCELED = 'canceled';

	public static function getSelection(): array {
		return SubscriptionInvitation::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SubscriptionInvitationModel {
		if(self::$model === NULL) {
			self::$model = new SubscriptionInvitationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('SubscriptionInvitation::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SubscriptionInvitationModel extends \ModuleModel {

	protected string $module = 'amap\SubscriptionInvitation';
	protected string $package = 'amap';
	protected string $table = 'amapSubscriptionInvitation';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'subscription' => ['element32', 'amap\Subscription', 'cast' => 'element'],
			'email' => ['email', 'cast' => 'string'],
			'pickup' => ['enum', [\amap\SubscriptionInvitation::ALTERNATE, \amap\SubscriptionInvitation::EITHER], 'cast' => 'enum'],
			'payment' => ['enum', [\amap\SubscriptionInvitation::HOLDER, \amap\SubscriptionInvitation::HALF], 'cast' => 'enum'],
			'household' => ['bool', 'cast' => 'bool'],
			'token' => ['textFixed', 'min' => 30, 'max' => 30, 'charset' => 'ascii', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\amap\SubscriptionInvitation::SENT, \amap\SubscriptionInvitation::ASKED, \amap\SubscriptionInvitation::ACCEPTED, \amap\SubscriptionInvitation::DECLINED, \amap\SubscriptionInvitation::CANCELED], 'cast' => 'enum'],
			'customer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'membershipRequest' => ['element32', 'amap\MembershipRequest', 'null' => TRUE, 'cast' => 'element'],
			'expiresAt' => ['date', 'cast' => 'string'],
			'answeredAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'subscription', 'email', 'pickup', 'payment', 'household', 'token', 'status', 'customer', 'membershipRequest', 'expiresAt', 'answeredAt', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'subscription' => 'amap\Subscription',
			'customer' => 'selling\Customer',
			'membershipRequest' => 'amap\MembershipRequest',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['subscription', 'status'],
			['customer'],
			['membershipRequest'],
			['email']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['token']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'household' :
				return FALSE;

			case 'status' :
				return SubscriptionInvitation::SENT;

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

			case 'pickup' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'payment' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): SubscriptionInvitationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SubscriptionInvitationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SubscriptionInvitationModel {
		return $this->where('id', ...$data);
	}

	public function whereSubscription(...$data): SubscriptionInvitationModel {
		return $this->where('subscription', ...$data);
	}

	public function whereEmail(...$data): SubscriptionInvitationModel {
		return $this->where('email', ...$data);
	}

	public function wherePickup(...$data): SubscriptionInvitationModel {
		return $this->where('pickup', ...$data);
	}

	public function wherePayment(...$data): SubscriptionInvitationModel {
		return $this->where('payment', ...$data);
	}

	public function whereHousehold(...$data): SubscriptionInvitationModel {
		return $this->where('household', ...$data);
	}

	public function whereToken(...$data): SubscriptionInvitationModel {
		return $this->where('token', ...$data);
	}

	public function whereStatus(...$data): SubscriptionInvitationModel {
		return $this->where('status', ...$data);
	}

	public function whereCustomer(...$data): SubscriptionInvitationModel {
		return $this->where('customer', ...$data);
	}

	public function whereMembershipRequest(...$data): SubscriptionInvitationModel {
		return $this->where('membershipRequest', ...$data);
	}

	public function whereExpiresAt(...$data): SubscriptionInvitationModel {
		return $this->where('expiresAt', ...$data);
	}

	public function whereAnsweredAt(...$data): SubscriptionInvitationModel {
		return $this->where('answeredAt', ...$data);
	}

	public function whereCreatedAt(...$data): SubscriptionInvitationModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): SubscriptionInvitationModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class SubscriptionInvitationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): SubscriptionInvitation {

		$e = new SubscriptionInvitation();

		if(empty($id)) {
			SubscriptionInvitation::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = SubscriptionInvitation::getSelection();
		}

		if(SubscriptionInvitation::model()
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
			$properties = SubscriptionInvitation::getSelection();
		}

		if($sort !== NULL) {
			SubscriptionInvitation::model()->sort($sort);
		}

		return SubscriptionInvitation::model()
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

	public static function getNewElement(array $properties = []): SubscriptionInvitation {

		return new SubscriptionInvitation($properties);

	}

	public static function create(SubscriptionInvitation $e): void {

		SubscriptionInvitation::model()->insert($e);

	}

	public static function update(SubscriptionInvitation $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = SubscriptionInvitation::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, SubscriptionInvitation $e, array $properties): void {

		self::$affected = SubscriptionInvitation::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(SubscriptionInvitation $e): void {

		$e->expects(['id']);

		self::$affected = SubscriptionInvitation::model()->delete($e);

	}

}


class SubscriptionInvitationPage extends \ModulePage {

	protected string $module = 'amap\SubscriptionInvitation';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SubscriptionInvitationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SubscriptionInvitationLib::getPropertiesUpdate()
		);
	}

}
?>