<?php
namespace pass;

abstract class OfferElement extends \Element {

	use \FilterElement;

	private static ?OfferModel $model = NULL;

	const DATES = 'dates';
	const COUNT = 'count';

	const W1 = 'w1';
	const W2 = 'w2';
	const W3 = 'w3';
	const W4 = 'w4';
	const M1 = 'm1';

	const SUBSCRIPTION = 'subscription';
	const WALLET = 'wallet';

	const ACTIVE = 'active';
	const ARCHIVED = 'archived';

	public static function getSelection(): array {
		return Offer::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): OfferModel {
		if(self::$model === NULL) {
			self::$model = new OfferModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Offer::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class OfferModel extends \ModuleModel {

	protected string $module = 'pass\Offer';
	protected string $package = 'pass';
	protected string $table = 'passOffer';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => 100, 'cast' => 'string'],
			'type' => ['enum', [\pass\Offer::DATES, \pass\Offer::COUNT], 'cast' => 'enum'],
			'deliveries' => ['int16', 'min' => 1, 'max' => 200, 'cast' => 'int'],
			'frequency' => ['enum', [\pass\Offer::W1, \pass\Offer::W2, \pass\Offer::W3, \pass\Offer::W4, \pass\Offer::M1], 'null' => TRUE, 'cast' => 'enum'],
			'weekday' => ['int8', 'min' => 1, 'max' => 7, 'null' => TRUE, 'cast' => 'int'],
			'startsStartAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'startsEndAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'startsDelay' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'dates' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'closedDates' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'price' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'cast' => 'float'],
			'paymentMode' => ['enum', [\pass\Offer::SUBSCRIPTION, \pass\Offer::WALLET], 'cast' => 'enum'],
			'shops' => ['json', 'cast' => 'array'],
			'product' => ['element32', 'product\Product', 'cast' => 'element'],
			'status' => ['enum', [\pass\Offer::ACTIVE, \pass\Offer::ARCHIVED], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'name', 'type', 'deliveries', 'frequency', 'weekday', 'startsStartAt', 'startsEndAt', 'startsDelay', 'dates', 'closedDates', 'price', 'paymentMode', 'shops', 'product', 'status', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'product' => 'product\Product',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'status'],
			['product']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'paymentMode' :
				return Offer::SUBSCRIPTION;

			case 'shops' :
				return [];

			case 'status' :
				return Offer::ACTIVE;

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

			case 'frequency' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'dates' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'closedDates' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'paymentMode' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'shops' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'dates' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'closedDates' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'shops' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): OfferModel {
		return parent::select(...$fields);
	}

	public function where(...$data): OfferModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): OfferModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): OfferModel {
		return $this->where('structure', ...$data);
	}

	public function whereName(...$data): OfferModel {
		return $this->where('name', ...$data);
	}

	public function whereType(...$data): OfferModel {
		return $this->where('type', ...$data);
	}

	public function whereDeliveries(...$data): OfferModel {
		return $this->where('deliveries', ...$data);
	}

	public function whereFrequency(...$data): OfferModel {
		return $this->where('frequency', ...$data);
	}

	public function whereWeekday(...$data): OfferModel {
		return $this->where('weekday', ...$data);
	}

	public function whereStartsStartAt(...$data): OfferModel {
		return $this->where('startsStartAt', ...$data);
	}

	public function whereStartsEndAt(...$data): OfferModel {
		return $this->where('startsEndAt', ...$data);
	}

	public function whereStartsDelay(...$data): OfferModel {
		return $this->where('startsDelay', ...$data);
	}

	public function whereDates(...$data): OfferModel {
		return $this->where('dates', ...$data);
	}

	public function whereClosedDates(...$data): OfferModel {
		return $this->where('closedDates', ...$data);
	}

	public function wherePrice(...$data): OfferModel {
		return $this->where('price', ...$data);
	}

	public function wherePaymentMode(...$data): OfferModel {
		return $this->where('paymentMode', ...$data);
	}

	public function whereShops(...$data): OfferModel {
		return $this->where('shops', ...$data);
	}

	public function whereProduct(...$data): OfferModel {
		return $this->where('product', ...$data);
	}

	public function whereStatus(...$data): OfferModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): OfferModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): OfferModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class OfferCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Offer {

		$e = new Offer();

		if(empty($id)) {
			Offer::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Offer::getSelection();
		}

		if(Offer::model()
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
			$properties = Offer::getSelection();
		}

		if($sort !== NULL) {
			Offer::model()->sort($sort);
		}

		return Offer::model()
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

	public static function getNewElement(array $properties = []): Offer {

		return new Offer($properties);

	}

	public static function create(Offer $e): void {

		Offer::model()->insert($e);

	}

	public static function update(Offer $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Offer::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Offer $e, array $properties): void {

		self::$affected = Offer::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Offer $e): void {

		$e->expects(['id']);

		self::$affected = Offer::model()->delete($e);

	}

}


class OfferPage extends \ModulePage {

	protected string $module = 'pass\Offer';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? OfferLib::getPropertiesCreate(),
		   $propertiesUpdate ?? OfferLib::getPropertiesUpdate()
		);
	}

}
?>