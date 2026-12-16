<?php
namespace external;

abstract class LineElement extends \Element {

	use \FilterElement;

	private static ?LineModel $model = NULL;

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

	protected string $module = 'external\Line';
	protected string $package = 'external';
	protected string $table = 'externalLine';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'document' => ['element32', 'external\Document', 'cast' => 'element'],
			'position' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'number' => ['text8', 'min' => 1, 'max' => 20, 'null' => TRUE, 'cast' => 'string'],
			'label' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'quantity' => ['decimal', 'digits' => 10, 'decimal' => 3, 'min' => 0.0, 'max' => 9999999.999, 'null' => TRUE, 'cast' => 'float'],
			'unit' => ['element32', 'product\Unit', 'null' => TRUE, 'cast' => 'element'],
			'packaging' => ['decimal', 'digits' => 10, 'decimal' => 3, 'min' => 0.001, 'max' => 9999999.999, 'null' => TRUE, 'cast' => 'float'],
			'unitPrinted' => ['text8', 'min' => 1, 'max' => 50, 'null' => TRUE, 'cast' => 'string'],
			'amountIncludingVat' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'amountExcludingVatPrinted' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'vatAmount' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'unitPrice' => ['decimal', 'digits' => 10, 'decimal' => 4, 'min' => 0.0, 'max' => 999999.9999, 'null' => TRUE, 'cast' => 'float'],
			'quantitySale' => ['decimal', 'digits' => 10, 'decimal' => 3, 'min' => 0.0, 'max' => 9999999.999, 'null' => TRUE, 'cast' => 'float'],
			'vatRate' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => -999.99, 'max' => 999.99, 'null' => TRUE, 'cast' => 'float'],
			'vatDeduced' => ['bool', 'cast' => 'bool'],
			'quantityPassages' => ['bool', 'cast' => 'bool'],
			'product' => ['element32', 'product\Product', 'null' => TRUE, 'cast' => 'element'],
			'productSuggested' => ['element32', 'product\Product', 'null' => TRUE, 'cast' => 'element'],
			'free' => ['bool', 'cast' => 'bool'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'document', 'position', 'number', 'label', 'quantity', 'unit', 'packaging', 'unitPrinted', 'amountIncludingVat', 'amountExcludingVatPrinted', 'vatAmount', 'unitPrice', 'quantitySale', 'vatRate', 'vatDeduced', 'quantityPassages', 'product', 'productSuggested', 'free'
		]);

		$this->propertiesToModule += [
			'document' => 'external\Document',
			'unit' => 'product\Unit',
			'product' => 'product\Product',
			'productSuggested' => 'product\Product',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['document']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'vatDeduced' :
				return FALSE;

			case 'quantityPassages' :
				return FALSE;

			case 'free' :
				return FALSE;

			default :
				return parent::getDefaultValue($property);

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

	public function whereDocument(...$data): LineModel {
		return $this->where('document', ...$data);
	}

	public function wherePosition(...$data): LineModel {
		return $this->where('position', ...$data);
	}

	public function whereNumber(...$data): LineModel {
		return $this->where('number', ...$data);
	}

	public function whereLabel(...$data): LineModel {
		return $this->where('label', ...$data);
	}

	public function whereQuantity(...$data): LineModel {
		return $this->where('quantity', ...$data);
	}

	public function whereUnit(...$data): LineModel {
		return $this->where('unit', ...$data);
	}

	public function wherePackaging(...$data): LineModel {
		return $this->where('packaging', ...$data);
	}

	public function whereUnitPrinted(...$data): LineModel {
		return $this->where('unitPrinted', ...$data);
	}

	public function whereAmountIncludingVat(...$data): LineModel {
		return $this->where('amountIncludingVat', ...$data);
	}

	public function whereAmountExcludingVatPrinted(...$data): LineModel {
		return $this->where('amountExcludingVatPrinted', ...$data);
	}

	public function whereVatAmount(...$data): LineModel {
		return $this->where('vatAmount', ...$data);
	}

	public function whereUnitPrice(...$data): LineModel {
		return $this->where('unitPrice', ...$data);
	}

	public function whereQuantitySale(...$data): LineModel {
		return $this->where('quantitySale', ...$data);
	}

	public function whereVatRate(...$data): LineModel {
		return $this->where('vatRate', ...$data);
	}

	public function whereVatDeduced(...$data): LineModel {
		return $this->where('vatDeduced', ...$data);
	}

	public function whereQuantityPassages(...$data): LineModel {
		return $this->where('quantityPassages', ...$data);
	}

	public function whereProduct(...$data): LineModel {
		return $this->where('product', ...$data);
	}

	public function whereProductSuggested(...$data): LineModel {
		return $this->where('productSuggested', ...$data);
	}

	public function whereFree(...$data): LineModel {
		return $this->where('free', ...$data);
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

	protected string $module = 'external\Line';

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