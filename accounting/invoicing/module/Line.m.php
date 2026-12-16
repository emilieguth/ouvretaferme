<?php
namespace invoicing;

abstract class LineElement extends \Element {

	use \FilterElement;

	private static ?LineModel $model = NULL;

	const DETAIL = 'detail';
	const GROUP = 'group';
	const INFORMATION = 'information';

	const GOOD = 'good';
	const SERVICE = 'service';

	const LOCAL = 'local';
	const SHARED = 'shared';
	const VENDOR_LOCAL = 'vendor-local';
	const VENDOR_SHARED = 'vendor-shared';

	public static function getSelection(): array {
		return Line::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): LineModel {
		if(self::$model === NULL) {
			self::$model = new LineModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Line::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class LineModel extends \ModuleModel {

	protected string $module = 'invoicing\Line';
	protected string $package = 'invoicing';
	protected string $table = 'invoicingLine';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'cast' => 'element'],
			'identifier' => ['text8', 'cast' => 'string'],
			'subtype' => ['enum', [\invoicing\Line::DETAIL, \invoicing\Line::GROUP, \invoicing\Line::INFORMATION], 'null' => TRUE, 'cast' => 'enum'],
			'name' => ['text16', 'cast' => 'string'],
			'description' => ['text32', 'cast' => 'string'],
			'sellerIdentifier' => ['text32', 'null' => TRUE, 'cast' => 'string'],
			'buyerIdentifier' => ['text32', 'null' => TRUE, 'cast' => 'string'],
			'buyerOrderReference' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'buyerAccountingReference' => ['text32', 'null' => TRUE, 'cast' => 'string'],
			'initialPriceExcludingVat' => ['decimal', 'digits' => 14, 'decimal' => 6, 'min' => -99999999.999999, 'max' => 99999999.999999, 'null' => TRUE, 'cast' => 'float'],
			'unitPriceExcludingVat' => ['decimal', 'digits' => 14, 'decimal' => 6, 'min' => -99999999.999999, 'max' => 99999999.999999, 'null' => TRUE, 'cast' => 'float'],
			'unitPriceDiscount' => ['decimal', 'digits' => 14, 'decimal' => 6, 'min' => -99999999.999999, 'max' => 99999999.999999, 'null' => TRUE, 'cast' => 'float'],
			'unitCodeQuantity' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'netPriceExcludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'netPriceIncludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'periodStartDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'periodEndDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'packaging' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'allowances' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'attributes' => ['json', 'cast' => 'array'],
			'vatRate' => ['decimal', 'digits' => 4, 'decimal' => 2, 'min' => 0.0, 'max' => 99.99, 'null' => TRUE, 'cast' => 'float'],
			'vatCode' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'vatDueDateCode' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'vatExemptionReason' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'unitVatRate' => ['decimal', 'digits' => 4, 'decimal' => 2, 'min' => 0.0, 'max' => 99.99, 'null' => TRUE, 'cast' => 'float'],
			'vatAmount' => ['decimal', 'digits' => 14, 'decimal' => 6, 'min' => -99999999.999999, 'max' => 99999999.999999, 'null' => TRUE, 'cast' => 'float'],
			'number' => ['decimal', 'digits' => 16, 'decimal' => 4, 'min' => -1000000000000, 'max' => 1000000000000, 'null' => TRUE, 'cast' => 'float'],
			'numberCode' => ['text8', 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'nature' => ['enum', [\invoicing\Line::GOOD, \invoicing\Line::SERVICE], 'cast' => 'enum'],
			'accountNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'proposedAccountNumber' => ['text8', 'min' => 1, 'max' => 8, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'proposedAccountOrigin' => ['enum', [\invoicing\Line::LOCAL, \invoicing\Line::SHARED, \invoicing\Line::VENDOR_LOCAL, \invoicing\Line::VENDOR_SHARED], 'null' => TRUE, 'cast' => 'enum'],
			'dictionaryNature' => ['text8', 'min' => 1, 'max' => 40, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'accountNumberHistory' => ['int16', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'isNotInRaw' => ['bool', 'cast' => 'bool'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'invoicing', 'identifier', 'subtype', 'name', 'description', 'sellerIdentifier', 'buyerIdentifier', 'buyerOrderReference', 'buyerAccountingReference', 'initialPriceExcludingVat', 'unitPriceExcludingVat', 'unitPriceDiscount', 'unitCodeQuantity', 'netPriceExcludingVat', 'netPriceIncludingVat', 'periodStartDate', 'periodEndDate', 'packaging', 'allowances', 'attributes', 'vatRate', 'vatCode', 'vatDueDateCode', 'vatExemptionReason', 'unitVatRate', 'vatAmount', 'number', 'numberCode', 'nature', 'accountNumber', 'proposedAccountNumber', 'proposedAccountOrigin', 'dictionaryNature', 'accountNumberHistory', 'isNotInRaw'
		]);

		$this->propertiesToModule += [
			'invoicing' => 'invoicing\Invoicing',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['invoicing', 'identifier']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'allowances' :
				return [];

			case 'attributes' :
				return [];

			case 'nature' :
				return Line::GOOD;

			case 'isNotInRaw' :
				return FALSE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'subtype' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'allowances' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'attributes' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'nature' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'proposedAccountOrigin' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'allowances' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'attributes' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): LineModel {
		return parent::select(...$fields);
	}

	public function where(...$data): LineModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): LineModel {
		return $this->where('id', ...$data);
	}

	public function whereInvoicing(...$data): LineModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereIdentifier(...$data): LineModel {
		return $this->where('identifier', ...$data);
	}

	public function whereSubtype(...$data): LineModel {
		return $this->where('subtype', ...$data);
	}

	public function whereName(...$data): LineModel {
		return $this->where('name', ...$data);
	}

	public function whereDescription(...$data): LineModel {
		return $this->where('description', ...$data);
	}

	public function whereSellerIdentifier(...$data): LineModel {
		return $this->where('sellerIdentifier', ...$data);
	}

	public function whereBuyerIdentifier(...$data): LineModel {
		return $this->where('buyerIdentifier', ...$data);
	}

	public function whereBuyerOrderReference(...$data): LineModel {
		return $this->where('buyerOrderReference', ...$data);
	}

	public function whereBuyerAccountingReference(...$data): LineModel {
		return $this->where('buyerAccountingReference', ...$data);
	}

	public function whereInitialPriceExcludingVat(...$data): LineModel {
		return $this->where('initialPriceExcludingVat', ...$data);
	}

	public function whereUnitPriceExcludingVat(...$data): LineModel {
		return $this->where('unitPriceExcludingVat', ...$data);
	}

	public function whereUnitPriceDiscount(...$data): LineModel {
		return $this->where('unitPriceDiscount', ...$data);
	}

	public function whereUnitCodeQuantity(...$data): LineModel {
		return $this->where('unitCodeQuantity', ...$data);
	}

	public function whereNetPriceExcludingVat(...$data): LineModel {
		return $this->where('netPriceExcludingVat', ...$data);
	}

	public function whereNetPriceIncludingVat(...$data): LineModel {
		return $this->where('netPriceIncludingVat', ...$data);
	}

	public function wherePeriodStartDate(...$data): LineModel {
		return $this->where('periodStartDate', ...$data);
	}

	public function wherePeriodEndDate(...$data): LineModel {
		return $this->where('periodEndDate', ...$data);
	}

	public function wherePackaging(...$data): LineModel {
		return $this->where('packaging', ...$data);
	}

	public function whereAllowances(...$data): LineModel {
		return $this->where('allowances', ...$data);
	}

	public function whereAttributes(...$data): LineModel {
		return $this->where('attributes', ...$data);
	}

	public function whereVatRate(...$data): LineModel {
		return $this->where('vatRate', ...$data);
	}

	public function whereVatCode(...$data): LineModel {
		return $this->where('vatCode', ...$data);
	}

	public function whereVatDueDateCode(...$data): LineModel {
		return $this->where('vatDueDateCode', ...$data);
	}

	public function whereVatExemptionReason(...$data): LineModel {
		return $this->where('vatExemptionReason', ...$data);
	}

	public function whereUnitVatRate(...$data): LineModel {
		return $this->where('unitVatRate', ...$data);
	}

	public function whereVatAmount(...$data): LineModel {
		return $this->where('vatAmount', ...$data);
	}

	public function whereNumber(...$data): LineModel {
		return $this->where('number', ...$data);
	}

	public function whereNumberCode(...$data): LineModel {
		return $this->where('numberCode', ...$data);
	}

	public function whereNature(...$data): LineModel {
		return $this->where('nature', ...$data);
	}

	public function whereAccountNumber(...$data): LineModel {
		return $this->where('accountNumber', ...$data);
	}

	public function whereProposedAccountNumber(...$data): LineModel {
		return $this->where('proposedAccountNumber', ...$data);
	}

	public function whereProposedAccountOrigin(...$data): LineModel {
		return $this->where('proposedAccountOrigin', ...$data);
	}

	public function whereDictionaryNature(...$data): LineModel {
		return $this->where('dictionaryNature', ...$data);
	}

	public function whereAccountNumberHistory(...$data): LineModel {
		return $this->where('accountNumberHistory', ...$data);
	}

	public function whereIsNotInRaw(...$data): LineModel {
		return $this->where('isNotInRaw', ...$data);
	}


}


abstract class LineCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Line {

		$e = new Line();

		if(empty($id)) {
			Line::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Line::getSelection();
		}

		if(Line::model()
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
			$properties = Line::getSelection();
		}

		if($sort !== NULL) {
			Line::model()->sort($sort);
		}

		return Line::model()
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

	public static function getNewElement(array $properties = []): Line {

		return new Line($properties);

	}

	public static function create(Line $e): void {

		Line::model()->insert($e);

	}

	public static function update(Line $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Line::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Line $e, array $properties): void {

		self::$affected = Line::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Line $e): void {

		$e->expects(['id']);

		self::$affected = Line::model()->delete($e);

	}

}


class LinePage extends \ModulePage {

	protected string $module = 'invoicing\Line';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? LineLib::getPropertiesCreate(),
		   $propertiesUpdate ?? LineLib::getPropertiesUpdate()
		);
	}

}
?>