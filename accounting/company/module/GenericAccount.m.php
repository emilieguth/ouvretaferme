<?php
namespace company;

abstract class GenericAccountElement extends \Element {

	use \FilterElement;

	private static ?GenericAccountModel $model = NULL;

	const ACTIVE = 'active';
	const INACTIVE = 'inactive';
	const DELETED = 'deleted';

	const AGRICULTURAL = 'agricultural';
	const ASSOCIATION = 'association';
	const GENERAL = 'general';

	public static function getSelection(): array {
		return GenericAccount::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): GenericAccountModel {
		if(self::$model === NULL) {
			self::$model = new GenericAccountModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('GenericAccount::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class GenericAccountModel extends \ModuleModel {

	protected string $module = 'company\GenericAccount';
	protected string $package = 'company';
	protected string $table = 'companyGenericAccount';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'class' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'description' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'visible' => ['bool', 'cast' => 'bool'],
			'vatClass' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'vatRate' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => -999.99, 'max' => 999.99, 'null' => TRUE, 'cast' => 'float'],
			'journalCode' => ['element32', 'company\JournalCode', 'null' => TRUE, 'cast' => 'element'],
			'deletedAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\company\GenericAccount::ACTIVE, \company\GenericAccount::INACTIVE, \company\GenericAccount::DELETED], 'cast' => 'enum'],
			'type' => ['enum', [\company\GenericAccount::AGRICULTURAL, \company\GenericAccount::ASSOCIATION, \company\GenericAccount::GENERAL], 'cast' => 'enum'],
			'plan' => ['element32', 'company\Plan', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'class', 'description', 'visible', 'vatClass', 'vatRate', 'journalCode', 'deletedAt', 'status', 'type', 'plan'
		]);

		$this->propertiesToModule += [
			'journalCode' => 'company\JournalCode',
			'plan' => 'company\Plan',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['id'],
			['class']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['plan', 'class']
		]);

		$this->searchConstraints = array_merge($this->searchConstraints, [
			['description']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'visible' :
				return TRUE;

			case 'status' :
				return GenericAccount::ACTIVE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): GenericAccountModel {
		return parent::select(...$fields);
	}

	public function where(...$data): GenericAccountModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): GenericAccountModel {
		return $this->where('id', ...$data);
	}

	public function whereClass(...$data): GenericAccountModel {
		return $this->where('class', ...$data);
	}

	public function whereDescription(...$data): GenericAccountModel {
		return $this->where('description', ...$data);
	}

	public function whereVisible(...$data): GenericAccountModel {
		return $this->where('visible', ...$data);
	}

	public function whereVatClass(...$data): GenericAccountModel {
		return $this->where('vatClass', ...$data);
	}

	public function whereVatRate(...$data): GenericAccountModel {
		return $this->where('vatRate', ...$data);
	}

	public function whereJournalCode(...$data): GenericAccountModel {
		return $this->where('journalCode', ...$data);
	}

	public function whereDeletedAt(...$data): GenericAccountModel {
		return $this->where('deletedAt', ...$data);
	}

	public function whereStatus(...$data): GenericAccountModel {
		return $this->where('status', ...$data);
	}

	public function whereType(...$data): GenericAccountModel {
		return $this->where('type', ...$data);
	}

	public function wherePlan(...$data): GenericAccountModel {
		return $this->where('plan', ...$data);
	}


}


abstract class GenericAccountCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): GenericAccount {

		$e = new GenericAccount();

		if(empty($id)) {
			GenericAccount::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = GenericAccount::getSelection();
		}

		if(GenericAccount::model()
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
			$properties = GenericAccount::getSelection();
		}

		if($sort !== NULL) {
			GenericAccount::model()->sort($sort);
		}

		return GenericAccount::model()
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

	public static function getNewElement(array $properties = []): GenericAccount {

		return new GenericAccount($properties);

	}

	public static function create(GenericAccount $e): void {

		GenericAccount::model()->insert($e);

	}

	public static function update(GenericAccount $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = GenericAccount::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, GenericAccount $e, array $properties): void {

		self::$affected = GenericAccount::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(GenericAccount $e): void {

		$e->expects(['id']);

		self::$affected = GenericAccount::model()->delete($e);

	}

}


class GenericAccountPage extends \ModulePage {

	protected string $module = 'company\GenericAccount';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? GenericAccountLib::getPropertiesCreate(),
		   $propertiesUpdate ?? GenericAccountLib::getPropertiesUpdate()
		);
	}

}
?>