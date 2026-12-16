<?php
namespace quotation;

abstract class CollectDailyElement extends \Element {

	use \FilterElement;

	private static ?CollectDailyModel $model = NULL;

	const PRIVATE = 'private';
	const PRO = 'pro';

	const COMMUNITY = 'community';
	const COMMUNITY_DEPARTMENT = 'community-department';
	const DEPARTMENT = 'department';

	const YES = 'yes';
	const NO = 'no';

	public static function getSelection(): array {
		return CollectDaily::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CollectDailyModel {
		if(self::$model === NULL) {
			self::$model = new CollectDailyModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CollectDaily::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CollectDailyModel extends \ModuleModel {

	protected string $module = 'quotation\CollectDaily';
	protected string $package = 'quotation';
	protected string $table = 'quotationCollectDaily';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'collect' => ['element32', 'quotation\Collect', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'response' => ['element32', 'quotation\Response', 'null' => TRUE, 'cast' => 'element'],
			'quotation' => ['element32', 'quotation\Quotation', 'cast' => 'element'],
			'type' => ['enum', [\quotation\CollectDaily::PRIVATE, \quotation\CollectDaily::PRO], 'cast' => 'enum'],
			'level' => ['enum', [\quotation\CollectDaily::COMMUNITY, \quotation\CollectDaily::COMMUNITY_DEPARTMENT, \quotation\CollectDaily::DEPARTMENT], 'cast' => 'enum'],
			'area' => ['text8', 'min' => 2, 'max' => 12, 'collate' => 'general', 'cast' => 'string'],
			'organic' => ['enum', [\quotation\CollectDaily::YES, \quotation\CollectDaily::NO], 'null' => TRUE, 'cast' => 'enum'],
			'active' => ['bool', 'cast' => 'bool'],
			'productPrice' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.0, 'max' => 99999999.99, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'collect', 'structure', 'response', 'quotation', 'type', 'level', 'area', 'organic', 'active', 'productPrice', 'createdAt'
		]);

		$this->propertiesToModule += [
			'collect' => 'quotation\Collect',
			'structure' => 'structure\Structure',
			'response' => 'quotation\Response',
			'quotation' => 'quotation\Quotation',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['collect', 'structure', 'quotation', 'type', 'level', 'area'],
			['collect', 'response', 'quotation', 'type', 'level', 'area']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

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

	public function select(...$fields): CollectDailyModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CollectDailyModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CollectDailyModel {
		return $this->where('id', ...$data);
	}

	public function whereCollect(...$data): CollectDailyModel {
		return $this->where('collect', ...$data);
	}

	public function whereStructure(...$data): CollectDailyModel {
		return $this->where('structure', ...$data);
	}

	public function whereResponse(...$data): CollectDailyModel {
		return $this->where('response', ...$data);
	}

	public function whereQuotation(...$data): CollectDailyModel {
		return $this->where('quotation', ...$data);
	}

	public function whereType(...$data): CollectDailyModel {
		return $this->where('type', ...$data);
	}

	public function whereLevel(...$data): CollectDailyModel {
		return $this->where('level', ...$data);
	}

	public function whereArea(...$data): CollectDailyModel {
		return $this->where('area', ...$data);
	}

	public function whereOrganic(...$data): CollectDailyModel {
		return $this->where('organic', ...$data);
	}

	public function whereActive(...$data): CollectDailyModel {
		return $this->where('active', ...$data);
	}

	public function whereProductPrice(...$data): CollectDailyModel {
		return $this->where('productPrice', ...$data);
	}

	public function whereCreatedAt(...$data): CollectDailyModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class CollectDailyCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CollectDaily {

		$e = new CollectDaily();

		if(empty($id)) {
			CollectDaily::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CollectDaily::getSelection();
		}

		if(CollectDaily::model()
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
			$properties = CollectDaily::getSelection();
		}

		if($sort !== NULL) {
			CollectDaily::model()->sort($sort);
		}

		return CollectDaily::model()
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

	public static function getNewElement(array $properties = []): CollectDaily {

		return new CollectDaily($properties);

	}

	public static function create(CollectDaily $e): void {

		CollectDaily::model()->insert($e);

	}

	public static function update(CollectDaily $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CollectDaily::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CollectDaily $e, array $properties): void {

		self::$affected = CollectDaily::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CollectDaily $e): void {

		$e->expects(['id']);

		self::$affected = CollectDaily::model()->delete($e);

	}

}


class CollectDailyPage extends \ModulePage {

	protected string $module = 'quotation\CollectDaily';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CollectDailyLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CollectDailyLib::getPropertiesUpdate()
		);
	}

}
?>