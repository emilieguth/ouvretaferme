<?php
namespace help;

abstract class YearElement extends \Element {

	use \FilterElement;

	private static ?YearModel $model = NULL;

	const MICRO_BA = 'micro-ba';
	const MICRO_ENTREPRISE = 'micro-entreprise';
	const BA_REEL_SIMPLIFIE = 'ba-reel-simplifie';
	const BA_REEL_NORMAL = 'ba-reel-normal';
	const REEL_SIMPLIFIE_GENERAL = 'reel-simplifie-general';
	const REEL_NORMAL_GENERAL = 'reel-normal-general';

	const ACCOUNTING = 'accounting';
	const CASH_RECEIPTS = 'cash-receipts';

	const CASH = 'cash';
	const ACCRUAL = 'accrual';

	const TOTAL = 'total';
	const PARTIAL = 'partial';

	public static function getSelection(): array {
		return Year::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): YearModel {
		if(self::$model === NULL) {
			self::$model = new YearModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Year::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class YearModel extends \ModuleModel {

	protected string $module = 'help\Year';
	protected string $package = 'help';
	protected string $table = 'helpYear';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'accountingHelp' => ['element32', 'company\AccountingHelp', 'cast' => 'element'],
			'endDate' => ['date', 'cast' => 'string'],
			'taxSystem' => ['enum', [\help\Year::MICRO_BA, \help\Year::MICRO_ENTREPRISE, \help\Year::BA_REEL_SIMPLIFIE, \help\Year::BA_REEL_NORMAL, \help\Year::REEL_SIMPLIFIE_GENERAL, \help\Year::REEL_NORMAL_GENERAL], 'cast' => 'enum'],
			'accountingMode' => ['enum', [\help\Year::ACCOUNTING, \help\Year::CASH_RECEIPTS], 'cast' => 'enum'],
			'accountingType' => ['enum', [\help\Year::CASH, \help\Year::ACCRUAL], 'null' => TRUE, 'cast' => 'enum'],
			'gaecFormat' => ['enum', [\help\Year::TOTAL, \help\Year::PARTIAL], 'null' => TRUE, 'cast' => 'enum'],
			'associates' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'fecArchive' => ['element32', 'help\Year', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'accountingHelp', 'endDate', 'taxSystem', 'accountingMode', 'accountingType', 'gaecFormat', 'associates', 'fecArchive', 'createdAt'
		]);

		$this->propertiesToModule += [
			'accountingHelp' => 'company\AccountingHelp',
			'fecArchive' => 'help\Year',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['accountingHelp']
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

	public function encode(string $property, $value) {

		switch($property) {

			case 'taxSystem' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'accountingMode' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'accountingType' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'gaecFormat' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): YearModel {
		return parent::select(...$fields);
	}

	public function where(...$data): YearModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): YearModel {
		return $this->where('id', ...$data);
	}

	public function whereAccountingHelp(...$data): YearModel {
		return $this->where('accountingHelp', ...$data);
	}

	public function whereEndDate(...$data): YearModel {
		return $this->where('endDate', ...$data);
	}

	public function whereTaxSystem(...$data): YearModel {
		return $this->where('taxSystem', ...$data);
	}

	public function whereAccountingMode(...$data): YearModel {
		return $this->where('accountingMode', ...$data);
	}

	public function whereAccountingType(...$data): YearModel {
		return $this->where('accountingType', ...$data);
	}

	public function whereGaecFormat(...$data): YearModel {
		return $this->where('gaecFormat', ...$data);
	}

	public function whereAssociates(...$data): YearModel {
		return $this->where('associates', ...$data);
	}

	public function whereFecArchive(...$data): YearModel {
		return $this->where('fecArchive', ...$data);
	}

	public function whereCreatedAt(...$data): YearModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class YearCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Year {

		$e = new Year();

		if(empty($id)) {
			Year::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Year::getSelection();
		}

		if(Year::model()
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
			$properties = Year::getSelection();
		}

		if($sort !== NULL) {
			Year::model()->sort($sort);
		}

		return Year::model()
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

	public static function getNewElement(array $properties = []): Year {

		return new Year($properties);

	}

	public static function create(Year $e): void {

		Year::model()->insert($e);

	}

	public static function update(Year $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Year::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Year $e, array $properties): void {

		self::$affected = Year::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Year $e): void {

		$e->expects(['id']);

		self::$affected = Year::model()->delete($e);

	}

}


class YearPage extends \ModulePage {

	protected string $module = 'help\Year';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? YearLib::getPropertiesCreate(),
		   $propertiesUpdate ?? YearLib::getPropertiesUpdate()
		);
	}

}
?>