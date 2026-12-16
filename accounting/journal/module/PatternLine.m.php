<?php
namespace journal;

abstract class PatternLineElement extends \Element {

	use \FilterElement;

	private static ?PatternLineModel $model = NULL;

	const DEBIT = 'debit';
	const CREDIT = 'credit';

	const FULL = 'full';
	const PERCENTAGE = 'percentage';
	const REMAINING = 'remaining';
	const VAT_COMPLEMENT = 'vat-complement';
	const FIXED_AMOUNT = 'fixed-amount';

	const VAT_STD = 'vat-std';
	const VAT_STD_COLLECTED = 'vat-std-collected';
	const VAT_STD_DEDUCTIBLE = 'vat-std-deductible';
	const VAT_AUTO_LIQUIDATION = 'vat-auto-liquidation';
	const VAT_0 = 'vat-0';
	const VAT_0_EXPORT = 'vat-0-export';
	const VAT_0_INTRACOM = 'vat-0-intracom';
	const VAT_HCA = 'vat-hca';
	const VAT_HC = 'vat-hc';
	const VAT_NON_DEDUCTIBLE = 'vat-non-deductible';

	public static function getSelection(): array {
		return PatternLine::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PatternLineModel {
		if(self::$model === NULL) {
			self::$model = new PatternLineModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('PatternLine::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PatternLineModel extends \ModuleModel {

	protected string $module = 'journal\PatternLine';
	protected string $package = 'journal';
	protected string $table = 'journalPatternLine';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'pattern' => ['element32', 'journal\Pattern', 'cast' => 'element'],
			'position' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'accountNumber' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'accountLabel' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'description' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'type' => ['enum', [\journal\PatternLine::DEBIT, \journal\PatternLine::CREDIT], 'cast' => 'enum'],
			'amountMode' => ['enum', [\journal\PatternLine::FULL, \journal\PatternLine::PERCENTAGE, \journal\PatternLine::REMAINING, \journal\PatternLine::VAT_COMPLEMENT, \journal\PatternLine::FIXED_AMOUNT], 'cast' => 'enum'],
			'amountValue' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0.01, 'max' => 100, 'null' => TRUE, 'cast' => 'float'],
			'amountFixed' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.01, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'vatRate' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 100, 'null' => TRUE, 'cast' => 'float'],
			'vatCoefficient' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 100, 'null' => TRUE, 'cast' => 'float'],
			'vatRule' => ['enum', [\journal\PatternLine::VAT_STD, \journal\PatternLine::VAT_STD_COLLECTED, \journal\PatternLine::VAT_STD_DEDUCTIBLE, \journal\PatternLine::VAT_AUTO_LIQUIDATION, \journal\PatternLine::VAT_0, \journal\PatternLine::VAT_0_EXPORT, \journal\PatternLine::VAT_0_INTRACOM, \journal\PatternLine::VAT_HCA, \journal\PatternLine::VAT_HC, \journal\PatternLine::VAT_NON_DEDUCTIBLE], 'null' => TRUE, 'cast' => 'enum'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'pattern', 'position', 'accountNumber', 'accountLabel', 'description', 'type', 'amountMode', 'amountValue', 'amountFixed', 'vatRate', 'vatCoefficient', 'vatRule'
		]);

		$this->propertiesToModule += [
			'pattern' => 'journal\Pattern',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['pattern'],
			['accountNumber']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'amountMode' :
				return PatternLine::FULL;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'amountMode' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'vatRule' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): PatternLineModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PatternLineModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PatternLineModel {
		return $this->where('id', ...$data);
	}

	public function wherePattern(...$data): PatternLineModel {
		return $this->where('pattern', ...$data);
	}

	public function wherePosition(...$data): PatternLineModel {
		return $this->where('position', ...$data);
	}

	public function whereAccountNumber(...$data): PatternLineModel {
		return $this->where('accountNumber', ...$data);
	}

	public function whereAccountLabel(...$data): PatternLineModel {
		return $this->where('accountLabel', ...$data);
	}

	public function whereDescription(...$data): PatternLineModel {
		return $this->where('description', ...$data);
	}

	public function whereType(...$data): PatternLineModel {
		return $this->where('type', ...$data);
	}

	public function whereAmountMode(...$data): PatternLineModel {
		return $this->where('amountMode', ...$data);
	}

	public function whereAmountValue(...$data): PatternLineModel {
		return $this->where('amountValue', ...$data);
	}

	public function whereAmountFixed(...$data): PatternLineModel {
		return $this->where('amountFixed', ...$data);
	}

	public function whereVatRate(...$data): PatternLineModel {
		return $this->where('vatRate', ...$data);
	}

	public function whereVatCoefficient(...$data): PatternLineModel {
		return $this->where('vatCoefficient', ...$data);
	}

	public function whereVatRule(...$data): PatternLineModel {
		return $this->where('vatRule', ...$data);
	}


}


abstract class PatternLineCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): PatternLine {

		$e = new PatternLine();

		if(empty($id)) {
			PatternLine::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PatternLine::getSelection();
		}

		if(PatternLine::model()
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
			$properties = PatternLine::getSelection();
		}

		if($sort !== NULL) {
			PatternLine::model()->sort($sort);
		}

		return PatternLine::model()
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

	public static function getNewElement(array $properties = []): PatternLine {

		return new PatternLine($properties);

	}

	public static function create(PatternLine $e): void {

		PatternLine::model()->insert($e);

	}

	public static function update(PatternLine $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = PatternLine::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, PatternLine $e, array $properties): void {

		self::$affected = PatternLine::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(PatternLine $e): void {

		$e->expects(['id']);

		self::$affected = PatternLine::model()->delete($e);

	}

}


class PatternLinePage extends \ModulePage {

	protected string $module = 'journal\PatternLine';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PatternLineLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PatternLineLib::getPropertiesUpdate()
		);
	}

}
?>