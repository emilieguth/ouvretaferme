<?php
namespace quotation;

abstract class CollectElement extends \Element {

	use \FilterElement;

	private static ?CollectModel $model = NULL;

	const ALL = 'all';
	const YES = 'yes';

	public static function getSelection(): array {
		return Collect::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CollectModel {
		if(self::$model === NULL) {
			self::$model = new CollectModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Collect::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CollectModel extends \ModuleModel {

	protected string $module = 'quotation\Collect';
	protected string $package = 'quotation';
	protected string $table = 'quotationCollect';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'cast' => 'string'],
			'description' => ['text16', 'min' => 1, 'max' => 1000, 'null' => TRUE, 'cast' => 'string'],
			'hash' => ['textFixed', 'min' => 5, 'max' => 5, 'charset' => 'ascii', 'cast' => 'string'],
			'token' => ['textFixed', 'min' => 30, 'max' => 30, 'charset' => 'ascii', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'departments' => ['json', 'cast' => 'array'],
			'organic' => ['enum', [\quotation\Collect::ALL, \quotation\Collect::YES], 'cast' => 'enum'],
			'endsAt' => ['date', 'cast' => 'string'],
			'closedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'arrestedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'requestedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'reportedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'word' => ['text16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'wordAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'wordBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'answered' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'answeredAutomatic' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'total' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'pricesByZone' => ['bool', 'cast' => 'bool'],
			'outside' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'outsideStructures' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'minimum' => ['int8', 'min' => 5, 'max' => 50, 'null' => TRUE, 'cast' => 'int'],
			'trimLow' => ['int8', 'min' => 0, 'max' => 49, 'null' => TRUE, 'cast' => 'int'],
			'trimHigh' => ['int8', 'min' => 0, 'max' => 49, 'null' => TRUE, 'cast' => 'int'],
			'ratioHigh' => ['decimal', 'digits' => 4, 'decimal' => 2, 'min' => 2.0, 'max' => 99.99, 'null' => TRUE, 'cast' => 'float'],
			'ratioLow' => ['decimal', 'digits' => 4, 'decimal' => 2, 'min' => 2.0, 'max' => 99.99, 'null' => TRUE, 'cast' => 'float'],
			'builtAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'rebuilt' => ['bool', 'cast' => 'bool'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'name', 'description', 'hash', 'token', 'departments', 'organic', 'endsAt', 'closedAt', 'arrestedAt', 'requestedAt', 'reportedAt', 'word', 'wordAt', 'wordBy', 'answered', 'answeredAutomatic', 'total', 'pricesByZone', 'outside', 'outsideStructures', 'minimum', 'trimLow', 'trimHigh', 'ratioHigh', 'ratioLow', 'builtAt', 'rebuilt', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'wordBy' => 'user\User',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['community', 'endsAt'],
			['answered', 'endsAt']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['token'],
			['community', 'hash']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'departments' :
				return [];

			case 'organic' :
				return Collect::ALL;

			case 'pricesByZone' :
				return FALSE;

			case 'rebuilt' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'departments' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'organic' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'departments' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): CollectModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CollectModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CollectModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): CollectModel {
		return $this->where('community', ...$data);
	}

	public function whereName(...$data): CollectModel {
		return $this->where('name', ...$data);
	}

	public function whereDescription(...$data): CollectModel {
		return $this->where('description', ...$data);
	}

	public function whereHash(...$data): CollectModel {
		return $this->where('hash', ...$data);
	}

	public function whereToken(...$data): CollectModel {
		return $this->where('token', ...$data);
	}

	public function whereDepartments(...$data): CollectModel {
		return $this->where('departments', ...$data);
	}

	public function whereOrganic(...$data): CollectModel {
		return $this->where('organic', ...$data);
	}

	public function whereEndsAt(...$data): CollectModel {
		return $this->where('endsAt', ...$data);
	}

	public function whereClosedAt(...$data): CollectModel {
		return $this->where('closedAt', ...$data);
	}

	public function whereArrestedAt(...$data): CollectModel {
		return $this->where('arrestedAt', ...$data);
	}

	public function whereRequestedAt(...$data): CollectModel {
		return $this->where('requestedAt', ...$data);
	}

	public function whereReportedAt(...$data): CollectModel {
		return $this->where('reportedAt', ...$data);
	}

	public function whereWord(...$data): CollectModel {
		return $this->where('word', ...$data);
	}

	public function whereWordAt(...$data): CollectModel {
		return $this->where('wordAt', ...$data);
	}

	public function whereWordBy(...$data): CollectModel {
		return $this->where('wordBy', ...$data);
	}

	public function whereAnswered(...$data): CollectModel {
		return $this->where('answered', ...$data);
	}

	public function whereAnsweredAutomatic(...$data): CollectModel {
		return $this->where('answeredAutomatic', ...$data);
	}

	public function whereTotal(...$data): CollectModel {
		return $this->where('total', ...$data);
	}

	public function wherePricesByZone(...$data): CollectModel {
		return $this->where('pricesByZone', ...$data);
	}

	public function whereOutside(...$data): CollectModel {
		return $this->where('outside', ...$data);
	}

	public function whereOutsideStructures(...$data): CollectModel {
		return $this->where('outsideStructures', ...$data);
	}

	public function whereMinimum(...$data): CollectModel {
		return $this->where('minimum', ...$data);
	}

	public function whereTrimLow(...$data): CollectModel {
		return $this->where('trimLow', ...$data);
	}

	public function whereTrimHigh(...$data): CollectModel {
		return $this->where('trimHigh', ...$data);
	}

	public function whereRatioHigh(...$data): CollectModel {
		return $this->where('ratioHigh', ...$data);
	}

	public function whereRatioLow(...$data): CollectModel {
		return $this->where('ratioLow', ...$data);
	}

	public function whereBuiltAt(...$data): CollectModel {
		return $this->where('builtAt', ...$data);
	}

	public function whereRebuilt(...$data): CollectModel {
		return $this->where('rebuilt', ...$data);
	}

	public function whereCreatedAt(...$data): CollectModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): CollectModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class CollectCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Collect {

		$e = new Collect();

		if(empty($id)) {
			Collect::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Collect::getSelection();
		}

		if(Collect::model()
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
			$properties = Collect::getSelection();
		}

		if($sort !== NULL) {
			Collect::model()->sort($sort);
		}

		return Collect::model()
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

	public static function getNewElement(array $properties = []): Collect {

		return new Collect($properties);

	}

	public static function create(Collect $e): void {

		Collect::model()->insert($e);

	}

	public static function update(Collect $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Collect::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Collect $e, array $properties): void {

		self::$affected = Collect::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Collect $e): void {

		$e->expects(['id']);

		self::$affected = Collect::model()->delete($e);

	}

}


class CollectPage extends \ModulePage {

	protected string $module = 'quotation\Collect';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CollectLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CollectLib::getPropertiesUpdate()
		);
	}

}
?>