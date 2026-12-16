<?php
namespace amap;

abstract class ProducerElement extends \Element {

	use \FilterElement;

	private static ?ProducerModel $model = NULL;

	const ACTIVE = 'active';
	const ARCHIVED = 'archived';

	const CUSTOMER = 1;
	const REFERENT = 2;

	const NONE = 'none';
	const REQUESTED = 'requested';
	const GRANTED = 'granted';
	const REFUSED = 'refused';

	const W1 = 'w1';
	const W2 = 'w2';
	const W3 = 'w3';
	const W4 = 'w4';
	const M1 = 'm1';

	public static function getSelection(): array {
		return Producer::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProducerModel {
		if(self::$model === NULL) {
			self::$model = new ProducerModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Producer::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProducerModel extends \ModuleModel {

	protected string $module = 'amap\Producer';
	protected string $package = 'amap';
	protected string $table = 'amapProducer';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'amap' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'producer' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'status' => ['enum', [\amap\Producer::ACTIVE, \amap\Producer::ARCHIVED], 'cast' => 'enum'],
			'description' => ['editor24', 'null' => TRUE, 'cast' => 'string'],
			'photo' => ['textFixed', 'min' => 30, 'max' => 30, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'customerGroup' => ['element32', 'selling\CustomerGroup', 'null' => TRUE, 'cast' => 'element'],
			'absenceBy' => ['set', [\amap\Producer::CUSTOMER, \amap\Producer::REFERENT], 'cast' => 'set'],
			'manage' => ['enum', [\amap\Producer::NONE, \amap\Producer::REQUESTED, \amap\Producer::GRANTED, \amap\Producer::REFUSED], 'cast' => 'enum'],
			'manageRequestedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'manageRequestedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'manageAnsweredAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'manageAnsweredBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'contentAnnouncedDays' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'emailSubscription' => ['bool', 'cast' => 'bool'],
			'datesFrequency' => ['enum', [\amap\Producer::W1, \amap\Producer::W2, \amap\Producer::W3, \amap\Producer::W4, \amap\Producer::M1], 'null' => TRUE, 'cast' => 'enum'],
			'datesStartAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'datesEndAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'amap', 'producer', 'user', 'status', 'description', 'photo', 'customerGroup', 'absenceBy', 'manage', 'manageRequestedAt', 'manageRequestedBy', 'manageAnsweredAt', 'manageAnsweredBy', 'contentAnnouncedDays', 'emailSubscription', 'datesFrequency', 'datesStartAt', 'datesEndAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'amap' => 'structure\Structure',
			'producer' => 'structure\Structure',
			'user' => 'user\User',
			'customerGroup' => 'selling\CustomerGroup',
			'manageRequestedBy' => 'user\User',
			'manageAnsweredBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['producer', 'status']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['amap', 'producer']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Producer::ACTIVE;

			case 'absenceBy' :
				return new \Set(Producer::CUSTOMER);

			case 'manage' :
				return Producer::NONE;

			case 'emailSubscription' :
				return FALSE;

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

			case 'manage' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'datesFrequency' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ProducerModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProducerModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProducerModel {
		return $this->where('id', ...$data);
	}

	public function whereAmap(...$data): ProducerModel {
		return $this->where('amap', ...$data);
	}

	public function whereProducer(...$data): ProducerModel {
		return $this->where('producer', ...$data);
	}

	public function whereUser(...$data): ProducerModel {
		return $this->where('user', ...$data);
	}

	public function whereStatus(...$data): ProducerModel {
		return $this->where('status', ...$data);
	}

	public function whereDescription(...$data): ProducerModel {
		return $this->where('description', ...$data);
	}

	public function wherePhoto(...$data): ProducerModel {
		return $this->where('photo', ...$data);
	}

	public function whereCustomerGroup(...$data): ProducerModel {
		return $this->where('customerGroup', ...$data);
	}

	public function whereAbsenceBy(...$data): ProducerModel {
		return $this->where('absenceBy', ...$data);
	}

	public function whereManage(...$data): ProducerModel {
		return $this->where('manage', ...$data);
	}

	public function whereManageRequestedAt(...$data): ProducerModel {
		return $this->where('manageRequestedAt', ...$data);
	}

	public function whereManageRequestedBy(...$data): ProducerModel {
		return $this->where('manageRequestedBy', ...$data);
	}

	public function whereManageAnsweredAt(...$data): ProducerModel {
		return $this->where('manageAnsweredAt', ...$data);
	}

	public function whereManageAnsweredBy(...$data): ProducerModel {
		return $this->where('manageAnsweredBy', ...$data);
	}

	public function whereContentAnnouncedDays(...$data): ProducerModel {
		return $this->where('contentAnnouncedDays', ...$data);
	}

	public function whereEmailSubscription(...$data): ProducerModel {
		return $this->where('emailSubscription', ...$data);
	}

	public function whereDatesFrequency(...$data): ProducerModel {
		return $this->where('datesFrequency', ...$data);
	}

	public function whereDatesStartAt(...$data): ProducerModel {
		return $this->where('datesStartAt', ...$data);
	}

	public function whereDatesEndAt(...$data): ProducerModel {
		return $this->where('datesEndAt', ...$data);
	}

	public function whereCreatedAt(...$data): ProducerModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ProducerCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Producer {

		$e = new Producer();

		if(empty($id)) {
			Producer::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Producer::getSelection();
		}

		if(Producer::model()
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
			$properties = Producer::getSelection();
		}

		if($sort !== NULL) {
			Producer::model()->sort($sort);
		}

		return Producer::model()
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

	public static function getNewElement(array $properties = []): Producer {

		return new Producer($properties);

	}

	public static function create(Producer $e): void {

		Producer::model()->insert($e);

	}

	public static function update(Producer $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Producer::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Producer $e, array $properties): void {

		self::$affected = Producer::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Producer $e): void {

		$e->expects(['id']);

		self::$affected = Producer::model()->delete($e);

	}

}


class ProducerPage extends \ModulePage {

	protected string $module = 'amap\Producer';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProducerLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProducerLib::getPropertiesUpdate()
		);
	}

}
?>