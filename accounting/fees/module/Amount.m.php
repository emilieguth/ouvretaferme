<?php
namespace fees;

abstract class AmountElement extends \Element {

	use \FilterElement;

	private static ?AmountModel $model = NULL;

	const H = 'h';
	const C = 'c';
	const DA = 'da';
	const DI = 'di';
	const AR = 'ar';
	const UNPROPOSED = 'unproposed';

	const CO = 'co';
	const R = 'r';
	const JP = 'jp';

	public static function getSelection(): array {
		return Amount::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AmountModel {
		if(self::$model === NULL) {
			self::$model = new AmountModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Amount::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AmountModel extends \ModuleModel {

	protected string $module = 'fees\Amount';
	protected string $package = 'fees';
	protected string $table = 'feesAmount';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'beneficiary' => ['element32', 'fees\Beneficiary', 'cast' => 'element'],
			'computedGroup' => ['enum', [\fees\Amount::H, \fees\Amount::C, \fees\Amount::DA, \fees\Amount::DI, \fees\Amount::AR, \fees\Amount::UNPROPOSED], 'cast' => 'enum'],
			'nature' => ['enum', [\fees\Amount::H, \fees\Amount::C, \fees\Amount::CO, \fees\Amount::R, \fees\Amount::JP, \fees\Amount::DA, \fees\Amount::DI, \fees\Amount::AR], 'cast' => 'enum'],
			'amountDeclared' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'beneficiary', 'computedGroup', 'nature', 'amountDeclared'
		]);

		$this->propertiesToModule += [
			'beneficiary' => 'fees\Beneficiary',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['beneficiary', 'computedGroup']
		]);

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'computedGroup' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'nature' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): AmountModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AmountModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AmountModel {
		return $this->where('id', ...$data);
	}

	public function whereBeneficiary(...$data): AmountModel {
		return $this->where('beneficiary', ...$data);
	}

	public function whereComputedGroup(...$data): AmountModel {
		return $this->where('computedGroup', ...$data);
	}

	public function whereNature(...$data): AmountModel {
		return $this->where('nature', ...$data);
	}

	public function whereAmountDeclared(...$data): AmountModel {
		return $this->where('amountDeclared', ...$data);
	}


}


abstract class AmountCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Amount {

		$e = new Amount();

		if(empty($id)) {
			Amount::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Amount::getSelection();
		}

		if(Amount::model()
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
			$properties = Amount::getSelection();
		}

		if($sort !== NULL) {
			Amount::model()->sort($sort);
		}

		return Amount::model()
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

	public static function getNewElement(array $properties = []): Amount {

		return new Amount($properties);

	}

	public static function create(Amount $e): void {

		Amount::model()->insert($e);

	}

	public static function update(Amount $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Amount::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Amount $e, array $properties): void {

		self::$affected = Amount::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Amount $e): void {

		$e->expects(['id']);

		self::$affected = Amount::model()->delete($e);

	}

}


class AmountPage extends \ModulePage {

	protected string $module = 'fees\Amount';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AmountLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AmountLib::getPropertiesUpdate()
		);
	}

}
?>