<?php
namespace bank;

abstract class ImportElement extends \Element {

	use \FilterElement;

	private static ?ImportModel $model = NULL;

	const PROCESSING = 'processing';
	const FULL = 'full';
	const PARTIAL = 'partial';
	const NONE = 'none';
	const ERROR = 'error';
	const REFUSED = 'refused';

	const NOT_STATEMENT = 'not-statement';
	const BALANCE = 'balance';
	const TOTALS = 'totals';
	const PERIOD = 'period';
	const ACCOUNT = 'account';
	const SEVERAL_ACCOUNTS = 'several-accounts';
	const CURRENCY = 'currency';
	const UNREADABLE = 'unreadable';
	const INTERRUPTED = 'interrupted';
	const INACTIVE_ACCOUNT = 'inactive-account';
	const CARD_STATEMENT = 'card-statement';

	const WAITING = 'waiting';
	const DONE = 'done';

	const OFX = 'ofx';
	const ENABLE_BANKING = 'enable-banking';
	const PDF = 'pdf';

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

	protected string $module = 'bank\Import';
	protected string $package = 'bank';
	protected string $table = 'bankImport';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'filename' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'startDate' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'endDate' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'result' => ['json', 'cast' => 'array'],
			'status' => ['enum', [\bank\Import::PROCESSING, \bank\Import::FULL, \bank\Import::PARTIAL, \bank\Import::NONE, \bank\Import::ERROR, \bank\Import::REFUSED], 'cast' => 'enum'],
			'refusal' => ['enum', [\bank\Import::NOT_STATEMENT, \bank\Import::BALANCE, \bank\Import::TOTALS, \bank\Import::PERIOD, \bank\Import::ACCOUNT, \bank\Import::SEVERAL_ACCOUNTS, \bank\Import::CURRENCY, \bank\Import::UNREADABLE, \bank\Import::INTERRUPTED, \bank\Import::INACTIVE_ACCOUNT, \bank\Import::CARD_STATEMENT], 'null' => TRUE, 'cast' => 'enum'],
			'bankId' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'accountId' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'account' => ['element32', 'bank\BankAccount', 'null' => TRUE, 'cast' => 'element'],
			'reconciliation' => ['enum', [\bank\Import::WAITING, \bank\Import::PROCESSING, \bank\Import::DONE], 'cast' => 'enum'],
			'ofx' => ['text24', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'raw' => ['text24', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'source' => ['enum', [\bank\Import::OFX, \bank\Import::ENABLE_BANKING, \bank\Import::PDF], 'cast' => 'enum'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'fileHash' => ['textFixed', 'min' => 40, 'max' => 40, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'automatic' => ['bool', 'cast' => 'bool'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'processedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'filename', 'startDate', 'endDate', 'result', 'status', 'refusal', 'bankId', 'accountId', 'account', 'reconciliation', 'ofx', 'raw', 'source', 'hash', 'fileHash', 'automatic', 'createdAt', 'processedAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'account' => 'bank\BankAccount',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['account', 'fileHash']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'result' :
				return [];

			case 'reconciliation' :
				return Import::WAITING;

			case 'source' :
				return Import::OFX;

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

			case 'result' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'refusal' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'reconciliation' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'source' :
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

	public function whereFilename(...$data): ImportModel {
		return $this->where('filename', ...$data);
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

	public function whereStatus(...$data): ImportModel {
		return $this->where('status', ...$data);
	}

	public function whereRefusal(...$data): ImportModel {
		return $this->where('refusal', ...$data);
	}

	public function whereBankId(...$data): ImportModel {
		return $this->where('bankId', ...$data);
	}

	public function whereAccountId(...$data): ImportModel {
		return $this->where('accountId', ...$data);
	}

	public function whereAccount(...$data): ImportModel {
		return $this->where('account', ...$data);
	}

	public function whereReconciliation(...$data): ImportModel {
		return $this->where('reconciliation', ...$data);
	}

	public function whereOfx(...$data): ImportModel {
		return $this->where('ofx', ...$data);
	}

	public function whereRaw(...$data): ImportModel {
		return $this->where('raw', ...$data);
	}

	public function whereSource(...$data): ImportModel {
		return $this->where('source', ...$data);
	}

	public function whereHash(...$data): ImportModel {
		return $this->where('hash', ...$data);
	}

	public function whereFileHash(...$data): ImportModel {
		return $this->where('fileHash', ...$data);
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

	protected string $module = 'bank\Import';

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