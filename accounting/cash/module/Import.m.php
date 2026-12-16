<?php
namespace cash;

abstract class ImportElement extends \Element {

	use \FilterElement;

	private static ?ImportModel $model = NULL;

	const STRIPE = 'stripe';
	const SUMUP = 'sumup';

	const PROCESSING = 'processing';
	const FULL = 'full';
	const PARTIAL = 'partial';
	const NONE = 'none';
	const ERROR = 'error';

	public static function getSelection(): array {
		return Import::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ImportModel {
		if(self::$model === NULL) {
			self::$model = new ImportModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Import::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ImportModel extends \ModuleModel {

	protected string $module = 'cash\Import';
	protected string $package = 'cash';
	protected string $table = 'cashImport';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'register' => ['element32', 'cash\Register', 'cast' => 'element'],
			'partner' => ['enum', [\cash\Import::STRIPE, \cash\Import::SUMUP], 'cast' => 'enum'],
			'startDate' => ['datetime', 'cast' => 'string'],
			'endDate' => ['datetime', 'cast' => 'string'],
			'result' => ['json', 'cast' => 'array'],
			'raw' => ['text24', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'rawPayouts' => ['text24', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\cash\Import::PROCESSING, \cash\Import::FULL, \cash\Import::PARTIAL, \cash\Import::NONE, \cash\Import::ERROR], 'cast' => 'enum'],
			'automatic' => ['bool', 'cast' => 'bool'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'processedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'register', 'partner', 'startDate', 'endDate', 'result', 'raw', 'rawPayouts', 'status', 'automatic', 'createdAt', 'processedAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'register' => 'cash\Register',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['register']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'result' :
				return [];

			case 'status' :
				return Import::PROCESSING;

			case 'automatic' :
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

			case 'partner' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'result' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'result' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): ImportModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ImportModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ImportModel {
		return $this->where('id', ...$data);
	}

	public function whereRegister(...$data): ImportModel {
		return $this->where('register', ...$data);
	}

	public function wherePartner(...$data): ImportModel {
		return $this->where('partner', ...$data);
	}

	public function whereStartDate(...$data): ImportModel {
		return $this->where('startDate', ...$data);
	}

	public function whereEndDate(...$data): ImportModel {
		return $this->where('endDate', ...$data);
	}

	public function whereResult(...$data): ImportModel {
		return $this->where('result', ...$data);
	}

	public function whereRaw(...$data): ImportModel {
		return $this->where('raw', ...$data);
	}

	public function whereRawPayouts(...$data): ImportModel {
		return $this->where('rawPayouts', ...$data);
	}

	public function whereStatus(...$data): ImportModel {
		return $this->where('status', ...$data);
	}

	public function whereAutomatic(...$data): ImportModel {
		return $this->where('automatic', ...$data);
	}

	public function whereCreatedAt(...$data): ImportModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereProcessedAt(...$data): ImportModel {
		return $this->where('processedAt', ...$data);
	}

	public function whereCreatedBy(...$data): ImportModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ImportCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Import {

		$e = new Import();

		if(empty($id)) {
			Import::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Import::getSelection();
		}

		if(Import::model()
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
			$properties = Import::getSelection();
		}

		if($sort !== NULL) {
			Import::model()->sort($sort);
		}

		return Import::model()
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

	public static function getNewElement(array $properties = []): Import {

		return new Import($properties);

	}

	public static function create(Import $e): void {

		Import::model()->insert($e);

	}

	public static function update(Import $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Import::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Import $e, array $properties): void {

		self::$affected = Import::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Import $e): void {

		$e->expects(['id']);

		self::$affected = Import::model()->delete($e);

	}

}


class ImportPage extends \ModulePage {

	protected string $module = 'cash\Import';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ImportLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ImportLib::getPropertiesUpdate()
		);
	}

}
?>