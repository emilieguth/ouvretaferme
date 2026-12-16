<?php
namespace amap;

abstract class SubscriptionRequestElement extends \Element {

	use \FilterElement;

	private static ?SubscriptionRequestModel $model = NULL;

	const CHANGE = 'change';
	const CANCEL = 'cancel';
	const STOP = 'stop';

	const WAITING = 'waiting';
	const ACCEPTED = 'accepted';
	const REFUSED = 'refused';
	const WITHDRAWN = 'withdrawn';

	public static function getSelection(): array {
		return SubscriptionRequest::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SubscriptionRequestModel {
		if(self::$model === NULL) {
			self::$model = new SubscriptionRequestModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('SubscriptionRequest::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SubscriptionRequestModel extends \ModuleModel {

	protected string $module = 'amap\SubscriptionRequest';
	protected string $package = 'amap';
	protected string $table = 'amapSubscriptionRequest';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'subscription' => ['element32', 'amap\Subscription', 'cast' => 'element'],
			'type' => ['enum', [\amap\SubscriptionRequest::CHANGE, \amap\SubscriptionRequest::CANCEL, \amap\SubscriptionRequest::STOP], 'cast' => 'enum'],
			'status' => ['enum', [\amap\SubscriptionRequest::WAITING, \amap\SubscriptionRequest::ACCEPTED, \amap\SubscriptionRequest::REFUSED, \amap\SubscriptionRequest::WITHDRAWN], 'cast' => 'enum'],
			'product' => ['element32', 'product\Product', 'null' => TRUE, 'cast' => 'element'],
			'parts' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'distribution' => ['element32', 'amap\Distribution', 'cast' => 'element'],
			'subscriptionNew' => ['element32', 'amap\Subscription', 'null' => TRUE, 'cast' => 'element'],
			'refusedReason' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'answeredAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'answeredBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'subscription', 'type', 'status', 'product', 'parts', 'distribution', 'subscriptionNew', 'refusedReason', 'createdAt', 'createdBy', 'answeredAt', 'answeredBy'
		]);

		$this->propertiesToModule += [
			'subscription' => 'amap\Subscription',
			'product' => 'product\Product',
			'distribution' => 'amap\Distribution',
			'subscriptionNew' => 'amap\Subscription',
			'createdBy' => 'user\User',
			'answeredBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['subscription', 'status'],
			['distribution'],
			['subscriptionNew']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return SubscriptionRequest::WAITING;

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

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): SubscriptionRequestModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SubscriptionRequestModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SubscriptionRequestModel {
		return $this->where('id', ...$data);
	}

	public function whereSubscription(...$data): SubscriptionRequestModel {
		return $this->where('subscription', ...$data);
	}

	public function whereType(...$data): SubscriptionRequestModel {
		return $this->where('type', ...$data);
	}

	public function whereStatus(...$data): SubscriptionRequestModel {
		return $this->where('status', ...$data);
	}

	public function whereProduct(...$data): SubscriptionRequestModel {
		return $this->where('product', ...$data);
	}

	public function whereParts(...$data): SubscriptionRequestModel {
		return $this->where('parts', ...$data);
	}

	public function whereDistribution(...$data): SubscriptionRequestModel {
		return $this->where('distribution', ...$data);
	}

	public function whereSubscriptionNew(...$data): SubscriptionRequestModel {
		return $this->where('subscriptionNew', ...$data);
	}

	public function whereRefusedReason(...$data): SubscriptionRequestModel {
		return $this->where('refusedReason', ...$data);
	}

	public function whereCreatedAt(...$data): SubscriptionRequestModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): SubscriptionRequestModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereAnsweredAt(...$data): SubscriptionRequestModel {
		return $this->where('answeredAt', ...$data);
	}

	public function whereAnsweredBy(...$data): SubscriptionRequestModel {
		return $this->where('answeredBy', ...$data);
	}


}


abstract class SubscriptionRequestCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): SubscriptionRequest {

		$e = new SubscriptionRequest();

		if(empty($id)) {
			SubscriptionRequest::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = SubscriptionRequest::getSelection();
		}

		if(SubscriptionRequest::model()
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
			$properties = SubscriptionRequest::getSelection();
		}

		if($sort !== NULL) {
			SubscriptionRequest::model()->sort($sort);
		}

		return SubscriptionRequest::model()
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

	public static function getNewElement(array $properties = []): SubscriptionRequest {

		return new SubscriptionRequest($properties);

	}

	public static function create(SubscriptionRequest $e): void {

		SubscriptionRequest::model()->insert($e);

	}

	public static function update(SubscriptionRequest $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = SubscriptionRequest::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, SubscriptionRequest $e, array $properties): void {

		self::$affected = SubscriptionRequest::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(SubscriptionRequest $e): void {

		$e->expects(['id']);

		self::$affected = SubscriptionRequest::model()->delete($e);

	}

}


class SubscriptionRequestPage extends \ModulePage {

	protected string $module = 'amap\SubscriptionRequest';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SubscriptionRequestLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SubscriptionRequestLib::getPropertiesUpdate()
		);
	}

}
?>