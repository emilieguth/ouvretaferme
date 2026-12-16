<?php
namespace quotation;

abstract class ReferenceDailyElement extends \Element {

	use \FilterElement;

	private static ?ReferenceDailyModel $model = NULL;

	const PRIVATE = 'private';
	const PRO = 'pro';

	const COUNTRY = 'country';
	const REGION = 'region';
	const DEPARTMENT = 'department';
	const COMMUNITY = 'community';
	const COMMUNITY_DEPARTMENT = 'community-department';

	const YES = 'yes';
	const NO = 'no';

	public static function getSelection(): array {
		return ReferenceDaily::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ReferenceDailyModel {
		if(self::$model === NULL) {
			self::$model = new ReferenceDailyModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ReferenceDaily::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ReferenceDailyModel extends \ModuleModel {

	protected string $module = 'quotation\ReferenceDaily';
	protected string $package = 'quotation';
	protected string $table = 'quotationReferenceDaily';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'date' => ['date', 'cast' => 'string'],
			'structure' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'response' => ['element32', 'quotation\Response', 'null' => TRUE, 'cast' => 'element'],
			'quotation' => ['element32', 'quotation\Quotation', 'cast' => 'element'],
			'type' => ['enum', [\quotation\ReferenceDaily::PRIVATE, \quotation\ReferenceDaily::PRO], 'cast' => 'enum'],
			'level' => ['enum', [\quotation\ReferenceDaily::COUNTRY, \quotation\ReferenceDaily::REGION, \quotation\ReferenceDaily::DEPARTMENT, \quotation\ReferenceDaily::COMMUNITY, \quotation\ReferenceDaily::COMMUNITY_DEPARTMENT], 'cast' => 'enum'],
			'area' => ['text8', 'min' => 2, 'max' => 12, 'collate' => 'general', 'cast' => 'string'],
			'organic' => ['enum', [\quotation\ReferenceDaily::YES, \quotation\ReferenceDaily::NO], 'null' => TRUE, 'cast' => 'enum'],
			'membership' => ['bool', 'cast' => 'bool'],
			'active' => ['bool', 'cast' => 'bool'],
			'productPrice' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'itemPrice' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'itemQuantity' => ['decimal', 'digits' => 12, 'decimal' => 2, 'min' => 0.0, 'max' => 9999999999.99, 'null' => TRUE, 'cast' => 'float'],
			'forecastPrice' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'date', 'structure', 'response', 'quotation', 'type', 'level', 'area', 'organic', 'membership', 'active', 'productPrice', 'itemPrice', 'itemQuantity', 'forecastPrice', 'createdAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'response' => 'quotation\Response',
			'quotation' => 'quotation\Quotation',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['date'],
			['date', 'quotation', 'type', 'area']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['date', 'structure', 'quotation', 'type', 'level', 'area'],
			['date', 'response', 'quotation', 'type', 'level', 'area']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'membership' :
				return FALSE;

			case 'active' :
				return FALSE;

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

	public function select(...$fields): ReferenceDailyModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ReferenceDailyModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ReferenceDailyModel {
		return $this->where('id', ...$data);
	}

	public function whereDate(...$data): ReferenceDailyModel {
		return $this->where('date', ...$data);
	}

	public function whereStructure(...$data): ReferenceDailyModel {
		return $this->where('structure', ...$data);
	}

	public function whereResponse(...$data): ReferenceDailyModel {
		return $this->where('response', ...$data);
	}

	public function whereQuotation(...$data): ReferenceDailyModel {
		return $this->where('quotation', ...$data);
	}

	public function whereType(...$data): ReferenceDailyModel {
		return $this->where('type', ...$data);
	}

	public function whereLevel(...$data): ReferenceDailyModel {
		return $this->where('level', ...$data);
	}

	public function whereArea(...$data): ReferenceDailyModel {
		return $this->where('area', ...$data);
	}

	public function whereOrganic(...$data): ReferenceDailyModel {
		return $this->where('organic', ...$data);
	}

	public function whereMembership(...$data): ReferenceDailyModel {
		return $this->where('membership', ...$data);
	}

	public function whereActive(...$data): ReferenceDailyModel {
		return $this->where('active', ...$data);
	}

	public function whereProductPrice(...$data): ReferenceDailyModel {
		return $this->where('productPrice', ...$data);
	}

	public function whereItemPrice(...$data): ReferenceDailyModel {
		return $this->where('itemPrice', ...$data);
	}

	public function whereItemQuantity(...$data): ReferenceDailyModel {
		return $this->where('itemQuantity', ...$data);
	}

	public function whereForecastPrice(...$data): ReferenceDailyModel {
		return $this->where('forecastPrice', ...$data);
	}

	public function whereCreatedAt(...$data): ReferenceDailyModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ReferenceDailyCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ReferenceDaily {

		$e = new ReferenceDaily();

		if(empty($id)) {
			ReferenceDaily::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ReferenceDaily::getSelection();
		}

		if(ReferenceDaily::model()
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
			$properties = ReferenceDaily::getSelection();
		}

		if($sort !== NULL) {
			ReferenceDaily::model()->sort($sort);
		}

		return ReferenceDaily::model()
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

	public static function getNewElement(array $properties = []): ReferenceDaily {

		return new ReferenceDaily($properties);

	}

	public static function create(ReferenceDaily $e): void {

		ReferenceDaily::model()->insert($e);

	}

	public static function update(ReferenceDaily $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ReferenceDaily::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ReferenceDaily $e, array $properties): void {

		self::$affected = ReferenceDaily::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ReferenceDaily $e): void {

		$e->expects(['id']);

		self::$affected = ReferenceDaily::model()->delete($e);

	}

}


class ReferenceDailyPage extends \ModulePage {

	protected string $module = 'quotation\ReferenceDaily';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ReferenceDailyLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ReferenceDailyLib::getPropertiesUpdate()
		);
	}

}
?>