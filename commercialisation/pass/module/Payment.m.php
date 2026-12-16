<?php
namespace pass;

abstract class PaymentElement extends \Element {

	use \FilterElement;

	private static ?PaymentModel $model = NULL;

	const PROCESSING = 'processing';
	const PAID = 'paid';
	const FAILED = 'failed';
	const UNKNOWN = 'unknown';

	const DECLINED = 'declined';
	const EXPIRED = 'expired';
	const INSUFFICIENT = 'insufficient';
	const AUTHENTICATION = 'authentication';
	const UNREACHABLE = 'unreachable';
	const OTHER = 'other';

	public static function getSelection(): array {
		return Payment::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PaymentModel {
		if(self::$model === NULL) {
			self::$model = new PaymentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Payment::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PaymentModel extends \ModuleModel {

	protected string $module = 'pass\Payment';
	protected string $package = 'pass';
	protected string $table = 'passPayment';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'pass' => ['element32', 'pass\Pass', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'position' => ['int8', 'min' => 1, 'max' => 12, 'cast' => 'int'],
			'dueAt' => ['date', 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'cast' => 'float'],
			'emailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'remindedAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'secondRemindedAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'card' => ['enum', [\pass\Payment::PROCESSING, \pass\Payment::PAID, \pass\Payment::FAILED, \pass\Payment::UNKNOWN], 'null' => TRUE, 'cast' => 'enum'],
			'cardAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'cardPayment' => ['element32', 'payment\Payment', 'null' => TRUE, 'cast' => 'element'],
			'cardFailure' => ['enum', [\pass\Payment::DECLINED, \pass\Payment::EXPIRED, \pass\Payment::INSUFFICIENT, \pass\Payment::AUTHENTICATION, \pass\Payment::UNREACHABLE, \pass\Payment::OTHER], 'null' => TRUE, 'cast' => 'enum'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'pass', 'structure', 'position', 'dueAt', 'amount', 'emailedAt', 'remindedAt', 'secondRemindedAt', 'card', 'cardAt', 'cardPayment', 'cardFailure'
		]);

		$this->propertiesToModule += [
			'pass' => 'pass\Pass',
			'structure' => 'structure\Structure',
			'cardPayment' => 'payment\Payment',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'dueAt']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['pass', 'position']
		]);

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'card' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'cardFailure' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): PaymentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PaymentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PaymentModel {
		return $this->where('id', ...$data);
	}

	public function wherePass(...$data): PaymentModel {
		return $this->where('pass', ...$data);
	}

	public function whereStructure(...$data): PaymentModel {
		return $this->where('structure', ...$data);
	}

	public function wherePosition(...$data): PaymentModel {
		return $this->where('position', ...$data);
	}

	public function whereDueAt(...$data): PaymentModel {
		return $this->where('dueAt', ...$data);
	}

	public function whereAmount(...$data): PaymentModel {
		return $this->where('amount', ...$data);
	}

	public function whereEmailedAt(...$data): PaymentModel {
		return $this->where('emailedAt', ...$data);
	}

	public function whereRemindedAt(...$data): PaymentModel {
		return $this->where('remindedAt', ...$data);
	}

	public function whereSecondRemindedAt(...$data): PaymentModel {
		return $this->where('secondRemindedAt', ...$data);
	}

	public function whereCard(...$data): PaymentModel {
		return $this->where('card', ...$data);
	}

	public function whereCardAt(...$data): PaymentModel {
		return $this->where('cardAt', ...$data);
	}

	public function whereCardPayment(...$data): PaymentModel {
		return $this->where('cardPayment', ...$data);
	}

	public function whereCardFailure(...$data): PaymentModel {
		return $this->where('cardFailure', ...$data);
	}


}


abstract class PaymentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Payment {

		$e = new Payment();

		if(empty($id)) {
			Payment::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Payment::getSelection();
		}

		if(Payment::model()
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
			$properties = Payment::getSelection();
		}

		if($sort !== NULL) {
			Payment::model()->sort($sort);
		}

		return Payment::model()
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

	public static function getNewElement(array $properties = []): Payment {

		return new Payment($properties);

	}

	public static function create(Payment $e): void {

		Payment::model()->insert($e);

	}

	public static function update(Payment $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Payment::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Payment $e, array $properties): void {

		self::$affected = Payment::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Payment $e): void {

		$e->expects(['id']);

		self::$affected = Payment::model()->delete($e);

	}

}


class PaymentPage extends \ModulePage {

	protected string $module = 'pass\Payment';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PaymentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PaymentLib::getPropertiesUpdate()
		);
	}

}
?>