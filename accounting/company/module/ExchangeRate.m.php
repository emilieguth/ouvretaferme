<?php
namespace company;

abstract class ExchangeRateElement extends \Element {

	use \FilterElement;

	private static ?ExchangeRateModel $model = NULL;

	public static function getSelection(): array {
		return ExchangeRate::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ExchangeRateModel {
		if(self::$model === NULL) {
			self::$model = new ExchangeRateModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ExchangeRate::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ExchangeRateModel extends \ModuleModel {

	protected string $module = 'company\ExchangeRate';
	protected string $package = 'company';
	protected string $table = 'companyExchangeRate';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'currency' => ['textFixed', 'min' => 3, 'max' => 3, 'charset' => 'ascii', 'cast' => 'string'],
			'date' => ['date', 'min' => '1999-01-04', 'max' => \Clock::date(), 'cast' => 'string'],
			'rate' => ['decimal', 'digits' => 13, 'decimal' => 6, 'min' => 0.000001, 'max' => 9999999.999999, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'currency', 'date', 'rate', 'createdAt'
		]);

		\Clock::watch(ExchangeRate::class, ExchangeRate::resetModel(...));

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['currency', 'date']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): ExchangeRateModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ExchangeRateModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ExchangeRateModel {
		return $this->where('id', ...$data);
	}

	public function whereCurrency(...$data): ExchangeRateModel {
		return $this->where('currency', ...$data);
	}

	public function whereDate(...$data): ExchangeRateModel {
		return $this->where('date', ...$data);
	}

	public function whereRate(...$data): ExchangeRateModel {
		return $this->where('rate', ...$data);
	}

	public function whereCreatedAt(...$data): ExchangeRateModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ExchangeRateCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ExchangeRate {

		$e = new ExchangeRate();

		if(empty($id)) {
			ExchangeRate::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ExchangeRate::getSelection();
		}

		if(ExchangeRate::model()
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
			$properties = ExchangeRate::getSelection();
		}

		if($sort !== NULL) {
			ExchangeRate::model()->sort($sort);
		}

		return ExchangeRate::model()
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

	public static function getNewElement(array $properties = []): ExchangeRate {

		return new ExchangeRate($properties);

	}

	public static function create(ExchangeRate $e): void {

		ExchangeRate::model()->insert($e);

	}

	public static function update(ExchangeRate $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ExchangeRate::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ExchangeRate $e, array $properties): void {

		self::$affected = ExchangeRate::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ExchangeRate $e): void {

		$e->expects(['id']);

		self::$affected = ExchangeRate::model()->delete($e);

	}

}


class ExchangeRatePage extends \ModulePage {

	protected string $module = 'company\ExchangeRate';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ExchangeRateLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ExchangeRateLib::getPropertiesUpdate()
		);
	}

}
?>