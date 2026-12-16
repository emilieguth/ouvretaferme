<?php
namespace projection;

abstract class ProjectionLineElement extends \Element {

	use \FilterElement;

	private static ?ProjectionLineModel $model = NULL;

	const SALES = 'sales';
	const PRODUCTION_STORED = 'production-stored';
	const GRANTS = 'grants';
	const FLAT_RATE_REFUND = 'flat-rate-refund';
	const OTHER_INCOME = 'other-income';
	const GRANT_SHARE_AND_REVERSALS = 'grant-share-and-reversals';
	const DEDICATED_FUNDS_USE = 'dedicated-funds-use';
	const JOINT_PROFIT_SHARE = 'joint-profit-share';
	const FINANCIAL_INCOME = 'financial-income';
	const FINANCIAL_REVERSALS = 'financial-reversals';
	const EXCEPTIONAL_INCOME = 'exceptional-income';
	const EXCEPTIONAL_REVERSALS = 'exceptional-reversals';
	const PURCHASES = 'purchases';
	const PURCHASES_STOCK_VARIATION = 'purchases-stock-variation';
	const EXTERNAL_SERVICES = 'external-services';
	const TAXES = 'taxes';
	const SALARIES = 'salaries';
	const OPERATOR_REMUNERATION = 'operator-remuneration';
	const OTHER_EXPENSES = 'other-expenses';
	const LIVESTOCK_SOLD_VALUE = 'livestock-sold-value';
	const DEPRECIATION = 'depreciation';
	const DEDICATED_FUNDS_REPORT = 'dedicated-funds-report';
	const JOINT_LOSS_SHARE = 'joint-loss-share';
	const FINANCIAL_EXPENSES = 'financial-expenses';
	const FINANCIAL_PROVISIONS = 'financial-provisions';
	const EXCEPTIONAL_EXPENSES = 'exceptional-expenses';
	const ASSETS_SOLD_VALUE = 'assets-sold-value';
	const EXCEPTIONAL_PROVISIONS = 'exceptional-provisions';
	const EMPLOYEE_PROFIT_SHARING = 'employee-profit-sharing';
	const INCOME_TAX = 'income-tax';
	const OPENING_BALANCE = 'opening-balance';
	const OPERATOR_DRAWINGS = 'operator-drawings';
	const OPERATOR_CONTRIBUTIONS = 'operator-contributions';
	const INVESTMENT_GRANTS = 'investment-grants';
	const VAT_PREVIOUS = 'vat-previous';

	public static function getSelection(): array {
		return ProjectionLine::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProjectionLineModel {
		if(self::$model === NULL) {
			self::$model = new ProjectionLineModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ProjectionLine::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProjectionLineModel extends \ModuleModel {

	protected string $module = 'projection\ProjectionLine';
	protected string $package = 'projection';
	protected string $table = 'projectionProjectionLine';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'projection' => ['element32', 'projection\Projection', 'cast' => 'element'],
			'line' => ['enum', [\projection\ProjectionLine::SALES, \projection\ProjectionLine::PRODUCTION_STORED, \projection\ProjectionLine::GRANTS, \projection\ProjectionLine::FLAT_RATE_REFUND, \projection\ProjectionLine::OTHER_INCOME, \projection\ProjectionLine::GRANT_SHARE_AND_REVERSALS, \projection\ProjectionLine::DEDICATED_FUNDS_USE, \projection\ProjectionLine::JOINT_PROFIT_SHARE, \projection\ProjectionLine::FINANCIAL_INCOME, \projection\ProjectionLine::FINANCIAL_REVERSALS, \projection\ProjectionLine::EXCEPTIONAL_INCOME, \projection\ProjectionLine::EXCEPTIONAL_REVERSALS, \projection\ProjectionLine::PURCHASES, \projection\ProjectionLine::PURCHASES_STOCK_VARIATION, \projection\ProjectionLine::EXTERNAL_SERVICES, \projection\ProjectionLine::TAXES, \projection\ProjectionLine::SALARIES, \projection\ProjectionLine::OPERATOR_REMUNERATION, \projection\ProjectionLine::OTHER_EXPENSES, \projection\ProjectionLine::LIVESTOCK_SOLD_VALUE, \projection\ProjectionLine::DEPRECIATION, \projection\ProjectionLine::DEDICATED_FUNDS_REPORT, \projection\ProjectionLine::JOINT_LOSS_SHARE, \projection\ProjectionLine::FINANCIAL_EXPENSES, \projection\ProjectionLine::FINANCIAL_PROVISIONS, \projection\ProjectionLine::EXCEPTIONAL_EXPENSES, \projection\ProjectionLine::ASSETS_SOLD_VALUE, \projection\ProjectionLine::EXCEPTIONAL_PROVISIONS, \projection\ProjectionLine::EMPLOYEE_PROFIT_SHARING, \projection\ProjectionLine::INCOME_TAX, \projection\ProjectionLine::OPENING_BALANCE, \projection\ProjectionLine::OPERATOR_DRAWINGS, \projection\ProjectionLine::OPERATOR_CONTRIBUTIONS, \projection\ProjectionLine::INVESTMENT_GRANTS, \projection\ProjectionLine::VAT_PREVIOUS], 'cast' => 'enum'],
			'month' => ['int8', 'min' => 0, 'max' => 12, 'cast' => 'int'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'variationPercent' => ['decimal', 'digits' => 6, 'decimal' => 2, 'min' => -9999.99, 'max' => 9999.99, 'null' => TRUE, 'cast' => 'float'],
			'computed' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'source' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'isSplitEqual' => ['bool', 'cast' => 'bool'],
			'vatRate' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 100, 'null' => TRUE, 'cast' => 'float'],
			'comment' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'projection', 'line', 'month', 'amount', 'variationPercent', 'computed', 'source', 'isSplitEqual', 'vatRate', 'comment', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'projection' => 'projection\Projection',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['projection', 'line', 'month']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'month' :
				return 0;

			case 'isSplitEqual' :
				return FALSE;

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'line' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ProjectionLineModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProjectionLineModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProjectionLineModel {
		return $this->where('id', ...$data);
	}

	public function whereProjection(...$data): ProjectionLineModel {
		return $this->where('projection', ...$data);
	}

	public function whereLine(...$data): ProjectionLineModel {
		return $this->where('line', ...$data);
	}

	public function whereMonth(...$data): ProjectionLineModel {
		return $this->where('month', ...$data);
	}

	public function whereAmount(...$data): ProjectionLineModel {
		return $this->where('amount', ...$data);
	}

	public function whereVariationPercent(...$data): ProjectionLineModel {
		return $this->where('variationPercent', ...$data);
	}

	public function whereComputed(...$data): ProjectionLineModel {
		return $this->where('computed', ...$data);
	}

	public function whereSource(...$data): ProjectionLineModel {
		return $this->where('source', ...$data);
	}

	public function whereIsSplitEqual(...$data): ProjectionLineModel {
		return $this->where('isSplitEqual', ...$data);
	}

	public function whereVatRate(...$data): ProjectionLineModel {
		return $this->where('vatRate', ...$data);
	}

	public function whereComment(...$data): ProjectionLineModel {
		return $this->where('comment', ...$data);
	}

	public function whereUpdatedAt(...$data): ProjectionLineModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class ProjectionLineCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ProjectionLine {

		$e = new ProjectionLine();

		if(empty($id)) {
			ProjectionLine::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ProjectionLine::getSelection();
		}

		if(ProjectionLine::model()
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
			$properties = ProjectionLine::getSelection();
		}

		if($sort !== NULL) {
			ProjectionLine::model()->sort($sort);
		}

		return ProjectionLine::model()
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

	public static function getNewElement(array $properties = []): ProjectionLine {

		return new ProjectionLine($properties);

	}

	public static function create(ProjectionLine $e): void {

		ProjectionLine::model()->insert($e);

	}

	public static function update(ProjectionLine $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ProjectionLine::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ProjectionLine $e, array $properties): void {

		self::$affected = ProjectionLine::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ProjectionLine $e): void {

		$e->expects(['id']);

		self::$affected = ProjectionLine::model()->delete($e);

	}

}


class ProjectionLinePage extends \ModulePage {

	protected string $module = 'projection\ProjectionLine';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProjectionLineLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProjectionLineLib::getPropertiesUpdate()
		);
	}

}
?>