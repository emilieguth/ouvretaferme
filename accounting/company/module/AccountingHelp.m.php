<?php
namespace company;

abstract class AccountingHelpElement extends \Element {

	use \FilterElement;

	private static ?AccountingHelpModel $model = NULL;

	const WAITING = 'waiting';
	const PROCESSING = 'processing';
	const INCOMPLETE = 'incomplete';
	const DONE = 'done';

	const ISTEA = 'istea';
	const ISAGRI = 'isagri';
	const QUADRA = 'quadra';
	const CEGID = 'cegid';
	const OTHER = 'other';

	public static function getSelection(): array {
		return AccountingHelp::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AccountingHelpModel {
		if(self::$model === NULL) {
			self::$model = new AccountingHelpModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('AccountingHelp::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AccountingHelpModel extends \ModuleModel {

	protected string $module = 'company\AccountingHelp';
	protected string $package = 'company';
	protected string $table = 'companyAccountingHelp';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'status' => ['enum', [\company\AccountingHelp::WAITING, \company\AccountingHelp::PROCESSING, \company\AccountingHelp::INCOMPLETE, \company\AccountingHelp::DONE], 'cast' => 'enum'],
			'software' => ['enum', [\company\AccountingHelp::ISTEA, \company\AccountingHelp::ISAGRI, \company\AccountingHelp::QUADRA, \company\AccountingHelp::CEGID, \company\AccountingHelp::OTHER], 'null' => TRUE, 'cast' => 'enum'],
			'softwareOther' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'structureReadAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'teamReadAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'structureSentAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'teamSentAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'processingAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'doneAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'statusBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'statusAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'user', 'status', 'software', 'softwareOther', 'structureReadAt', 'teamReadAt', 'structureSentAt', 'teamSentAt', 'createdAt', 'processingAt', 'doneAt', 'statusBy', 'statusAt', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'user' => 'user\User',
			'statusBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'status']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'user' :
				return \user\ConnectionLib::getOnline();

			case 'status' :
				return AccountingHelp::WAITING;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'software' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): AccountingHelpModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AccountingHelpModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AccountingHelpModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): AccountingHelpModel {
		return $this->where('structure', ...$data);
	}

	public function whereUser(...$data): AccountingHelpModel {
		return $this->where('user', ...$data);
	}

	public function whereStatus(...$data): AccountingHelpModel {
		return $this->where('status', ...$data);
	}

	public function whereSoftware(...$data): AccountingHelpModel {
		return $this->where('software', ...$data);
	}

	public function whereSoftwareOther(...$data): AccountingHelpModel {
		return $this->where('softwareOther', ...$data);
	}

	public function whereStructureReadAt(...$data): AccountingHelpModel {
		return $this->where('structureReadAt', ...$data);
	}

	public function whereTeamReadAt(...$data): AccountingHelpModel {
		return $this->where('teamReadAt', ...$data);
	}

	public function whereStructureSentAt(...$data): AccountingHelpModel {
		return $this->where('structureSentAt', ...$data);
	}

	public function whereTeamSentAt(...$data): AccountingHelpModel {
		return $this->where('teamSentAt', ...$data);
	}

	public function whereCreatedAt(...$data): AccountingHelpModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereProcessingAt(...$data): AccountingHelpModel {
		return $this->where('processingAt', ...$data);
	}

	public function whereDoneAt(...$data): AccountingHelpModel {
		return $this->where('doneAt', ...$data);
	}

	public function whereStatusBy(...$data): AccountingHelpModel {
		return $this->where('statusBy', ...$data);
	}

	public function whereStatusAt(...$data): AccountingHelpModel {
		return $this->where('statusAt', ...$data);
	}

	public function whereUpdatedAt(...$data): AccountingHelpModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class AccountingHelpCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): AccountingHelp {

		$e = new AccountingHelp();

		if(empty($id)) {
			AccountingHelp::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = AccountingHelp::getSelection();
		}

		if(AccountingHelp::model()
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
			$properties = AccountingHelp::getSelection();
		}

		if($sort !== NULL) {
			AccountingHelp::model()->sort($sort);
		}

		return AccountingHelp::model()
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

	public static function getNewElement(array $properties = []): AccountingHelp {

		return new AccountingHelp($properties);

	}

	public static function create(AccountingHelp $e): void {

		AccountingHelp::model()->insert($e);

	}

	public static function update(AccountingHelp $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = AccountingHelp::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, AccountingHelp $e, array $properties): void {

		self::$affected = AccountingHelp::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(AccountingHelp $e): void {

		$e->expects(['id']);

		self::$affected = AccountingHelp::model()->delete($e);

	}

}


class AccountingHelpPage extends \ModulePage {

	protected string $module = 'company\AccountingHelp';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AccountingHelpLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AccountingHelpLib::getPropertiesUpdate()
		);
	}

}
?>