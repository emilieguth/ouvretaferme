<?php
namespace quotation;

abstract class ReferenceElement extends \Element {

	use \FilterElement;

	private static ?ReferenceModel $model = NULL;

	const PRIVATE = 'private';
	const PRO = 'pro';

	const COUNTRY = 'country';
	const REGION = 'region';
	const DEPARTMENT = 'department';
	const COMMUNITY = 'community';
	const COMMUNITY_DEPARTMENT = 'community-department';

	const ALL = 'all';
	const YES = 'yes';
	const NO = 'no';

	public static function getSelection(): array {
		return Reference::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ReferenceModel {
		if(self::$model === NULL) {
			self::$model = new ReferenceModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Reference::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ReferenceModel extends \ModuleModel {

	protected string $module = 'quotation\Reference';
	protected string $package = 'quotation';
	protected string $table = 'quotationReference';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'date' => ['date', 'cast' => 'string'],
			'quotation' => ['element32', 'quotation\Quotation', 'cast' => 'element'],
			'type' => ['enum', [\quotation\Reference::PRIVATE, \quotation\Reference::PRO], 'cast' => 'enum'],
			'level' => ['enum', [\quotation\Reference::COUNTRY, \quotation\Reference::REGION, \quotation\Reference::DEPARTMENT, \quotation\Reference::COMMUNITY, \quotation\Reference::COMMUNITY_DEPARTMENT], 'cast' => 'enum'],
			'area' => ['text8', 'min' => 2, 'max' => 12, 'collate' => 'general', 'cast' => 'string'],
			'organic' => ['enum', [\quotation\Reference::ALL, \quotation\Reference::YES, \quotation\Reference::NO], 'cast' => 'enum'],
			'price' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'cast' => 'float'],
			'productPrice' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'productStructures' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'productMedian' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'productLow' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'productHigh' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'itemPrice' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'itemQuantity' => ['decimal', 'digits' => 12, 'decimal' => 2, 'min' => 0.0, 'max' => 9999999999.99, 'null' => TRUE, 'cast' => 'float'],
			'itemStructures' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'itemMedian' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'itemLow' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'itemHigh' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'forecastPrice' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'forecastStructures' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'forecastMedian' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'forecastLow' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'forecastHigh' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'structures' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'productAge' => ['int16', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'confidence' => ['int8', 'min' => 0, 'max' => 100, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'date', 'quotation', 'type', 'level', 'area', 'organic', 'price', 'productPrice', 'productStructures', 'productMedian', 'productLow', 'productHigh', 'itemPrice', 'itemQuantity', 'itemStructures', 'itemMedian', 'itemLow', 'itemHigh', 'forecastPrice', 'forecastStructures', 'forecastMedian', 'forecastLow', 'forecastHigh', 'structures', 'productAge', 'confidence', 'createdAt'
		]);

		$this->propertiesToModule += [
			'quotation' => 'quotation\Quotation',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['quotation', 'type', 'area', 'organic', 'date'],
			['area', 'level', 'type', 'organic', 'quotation', 'date']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['date', 'quotation', 'type', 'area', 'organic']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'organic' :
				return Reference::ALL;

			case 'productStructures' :
				return 0;

			case 'itemStructures' :
				return 0;

			case 'forecastStructures' :
				return 0;

			case 'confidence' :
				return 0;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'level' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'organic' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ReferenceModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ReferenceModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ReferenceModel {
		return $this->where('id', ...$data);
	}

	public function whereDate(...$data): ReferenceModel {
		return $this->where('date', ...$data);
	}

	public function whereQuotation(...$data): ReferenceModel {
		return $this->where('quotation', ...$data);
	}

	public function whereType(...$data): ReferenceModel {
		return $this->where('type', ...$data);
	}

	public function whereLevel(...$data): ReferenceModel {
		return $this->where('level', ...$data);
	}

	public function whereArea(...$data): ReferenceModel {
		return $this->where('area', ...$data);
	}

	public function whereOrganic(...$data): ReferenceModel {
		return $this->where('organic', ...$data);
	}

	public function wherePrice(...$data): ReferenceModel {
		return $this->where('price', ...$data);
	}

	public function whereProductPrice(...$data): ReferenceModel {
		return $this->where('productPrice', ...$data);
	}

	public function whereProductStructures(...$data): ReferenceModel {
		return $this->where('productStructures', ...$data);
	}

	public function whereProductMedian(...$data): ReferenceModel {
		return $this->where('productMedian', ...$data);
	}

	public function whereProductLow(...$data): ReferenceModel {
		return $this->where('productLow', ...$data);
	}

	public function whereProductHigh(...$data): ReferenceModel {
		return $this->where('productHigh', ...$data);
	}

	public function whereItemPrice(...$data): ReferenceModel {
		return $this->where('itemPrice', ...$data);
	}

	public function whereItemQuantity(...$data): ReferenceModel {
		return $this->where('itemQuantity', ...$data);
	}

	public function whereItemStructures(...$data): ReferenceModel {
		return $this->where('itemStructures', ...$data);
	}

	public function whereItemMedian(...$data): ReferenceModel {
		return $this->where('itemMedian', ...$data);
	}

	public function whereItemLow(...$data): ReferenceModel {
		return $this->where('itemLow', ...$data);
	}

	public function whereItemHigh(...$data): ReferenceModel {
		return $this->where('itemHigh', ...$data);
	}

	public function whereForecastPrice(...$data): ReferenceModel {
		return $this->where('forecastPrice', ...$data);
	}

	public function whereForecastStructures(...$data): ReferenceModel {
		return $this->where('forecastStructures', ...$data);
	}

	public function whereForecastMedian(...$data): ReferenceModel {
		return $this->where('forecastMedian', ...$data);
	}

	public function whereForecastLow(...$data): ReferenceModel {
		return $this->where('forecastLow', ...$data);
	}

	public function whereForecastHigh(...$data): ReferenceModel {
		return $this->where('forecastHigh', ...$data);
	}

	public function whereStructures(...$data): ReferenceModel {
		return $this->where('structures', ...$data);
	}

	public function whereProductAge(...$data): ReferenceModel {
		return $this->where('productAge', ...$data);
	}

	public function whereConfidence(...$data): ReferenceModel {
		return $this->where('confidence', ...$data);
	}

	public function whereCreatedAt(...$data): ReferenceModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ReferenceCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Reference {

		$e = new Reference();

		if(empty($id)) {
			Reference::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Reference::getSelection();
		}

		if(Reference::model()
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
			$properties = Reference::getSelection();
		}

		if($sort !== NULL) {
			Reference::model()->sort($sort);
		}

		return Reference::model()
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

	public static function getNewElement(array $properties = []): Reference {

		return new Reference($properties);

	}

	public static function create(Reference $e): void {

		Reference::model()->insert($e);

	}

	public static function update(Reference $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Reference::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Reference $e, array $properties): void {

		self::$affected = Reference::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Reference $e): void {

		$e->expects(['id']);

		self::$affected = Reference::model()->delete($e);

	}

}


class ReferencePage extends \ModulePage {

	protected string $module = 'quotation\Reference';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ReferenceLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ReferenceLib::getPropertiesUpdate()
		);
	}

}
?>