<?php
namespace reference;

abstract class PhytoElement extends \Element {

	use \FilterElement;

	private static ?PhytoModel $model = NULL;

	const AUTHORIZED = 'authorized';
	const WITHDRAWN = 'withdrawn';

	public static function getSelection(): array {
		return Phyto::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PhytoModel {
		if(self::$model === NULL) {
			self::$model = new PhytoModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Phyto::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PhytoModel extends \ModuleModel {

	protected string $module = 'reference\Phyto';
	protected string $package = 'reference';
	protected string $table = 'referencePhyto';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'amm' => ['text8', 'min' => 1, 'max' => 50, 'charset' => 'ascii', 'unique' => TRUE, 'cast' => 'string'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'otherNames' => ['json', 'cast' => 'array'],
			'functions' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'formulation' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'organic' => ['bool', 'cast' => 'bool'],
			'amateur' => ['bool', 'cast' => 'bool'],
			'substances' => ['json', 'cast' => 'array'],
			'biocontrol' => ['bool', 'cast' => 'bool'],
			'lowRisk' => ['bool', 'cast' => 'bool'],
			'reentryDelay' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'reentryDelayClosed' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'reentryCondition' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\reference\Phyto::AUTHORIZED, \reference\Phyto::WITHDRAWN], 'cast' => 'enum'],
			'usableUntil' => ['date', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'amm', 'name', 'otherNames', 'functions', 'formulation', 'organic', 'amateur', 'substances', 'biocontrol', 'lowRisk', 'reentryDelay', 'reentryDelayClosed', 'reentryCondition', 'status', 'usableUntil'
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['amm']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'otherNames' :
				return [];

			case 'organic' :
				return FALSE;

			case 'amateur' :
				return FALSE;

			case 'substances' :
				return [];

			case 'biocontrol' :
				return FALSE;

			case 'lowRisk' :
				return FALSE;

			case 'status' :
				return Phyto::AUTHORIZED;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'otherNames' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'substances' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'otherNames' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'substances' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): PhytoModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PhytoModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PhytoModel {
		return $this->where('id', ...$data);
	}

	public function whereAmm(...$data): PhytoModel {
		return $this->where('amm', ...$data);
	}

	public function whereName(...$data): PhytoModel {
		return $this->where('name', ...$data);
	}

	public function whereOtherNames(...$data): PhytoModel {
		return $this->where('otherNames', ...$data);
	}

	public function whereFunctions(...$data): PhytoModel {
		return $this->where('functions', ...$data);
	}

	public function whereFormulation(...$data): PhytoModel {
		return $this->where('formulation', ...$data);
	}

	public function whereOrganic(...$data): PhytoModel {
		return $this->where('organic', ...$data);
	}

	public function whereAmateur(...$data): PhytoModel {
		return $this->where('amateur', ...$data);
	}

	public function whereSubstances(...$data): PhytoModel {
		return $this->where('substances', ...$data);
	}

	public function whereBiocontrol(...$data): PhytoModel {
		return $this->where('biocontrol', ...$data);
	}

	public function whereLowRisk(...$data): PhytoModel {
		return $this->where('lowRisk', ...$data);
	}

	public function whereReentryDelay(...$data): PhytoModel {
		return $this->where('reentryDelay', ...$data);
	}

	public function whereReentryDelayClosed(...$data): PhytoModel {
		return $this->where('reentryDelayClosed', ...$data);
	}

	public function whereReentryCondition(...$data): PhytoModel {
		return $this->where('reentryCondition', ...$data);
	}

	public function whereStatus(...$data): PhytoModel {
		return $this->where('status', ...$data);
	}

	public function whereUsableUntil(...$data): PhytoModel {
		return $this->where('usableUntil', ...$data);
	}


}


abstract class PhytoCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Phyto {

		$e = new Phyto();

		if(empty($id)) {
			Phyto::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Phyto::getSelection();
		}

		if(Phyto::model()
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
			$properties = Phyto::getSelection();
		}

		if($sort !== NULL) {
			Phyto::model()->sort($sort);
		}

		return Phyto::model()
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

	public static function getNewElement(array $properties = []): Phyto {

		return new Phyto($properties);

	}

	public static function create(Phyto $e): void {

		Phyto::model()->insert($e);

	}

	public static function update(Phyto $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Phyto::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Phyto $e, array $properties): void {

		self::$affected = Phyto::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Phyto $e): void {

		$e->expects(['id']);

		self::$affected = Phyto::model()->delete($e);

	}

}


class PhytoPage extends \ModulePage {

	protected string $module = 'reference\Phyto';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PhytoLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PhytoLib::getPropertiesUpdate()
		);
	}

}
?>