<?php
namespace selling;

abstract class CustomerInviteElement extends \Element {

	use \FilterElement;

	private static ?CustomerInviteModel $model = NULL;

	public static function getSelection(): array {
		return CustomerInvite::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CustomerInviteModel {
		if(self::$model === NULL) {
			self::$model = new CustomerInviteModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CustomerInvite::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CustomerInviteModel extends \ModuleModel {

	protected string $module = 'selling\CustomerInvite';
	protected string $package = 'selling';
	protected string $table = 'sellingCustomerInvite';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'invite' => ['element32', 'structure\Invite', 'unique' => TRUE, 'cast' => 'element'],
			'customer' => ['element32', 'selling\Customer', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'invite', 'customer'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'invite' => 'structure\Invite',
			'customer' => 'selling\Customer',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['customer']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['invite']
		]);

	}

	public function select(...$fields): CustomerInviteModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CustomerInviteModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CustomerInviteModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): CustomerInviteModel {
		return $this->where('structure', ...$data);
	}

	public function whereInvite(...$data): CustomerInviteModel {
		return $this->where('invite', ...$data);
	}

	public function whereCustomer(...$data): CustomerInviteModel {
		return $this->where('customer', ...$data);
	}


}


abstract class CustomerInviteCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CustomerInvite {

		$e = new CustomerInvite();

		if(empty($id)) {
			CustomerInvite::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CustomerInvite::getSelection();
		}

		if(CustomerInvite::model()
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
			$properties = CustomerInvite::getSelection();
		}

		if($sort !== NULL) {
			CustomerInvite::model()->sort($sort);
		}

		return CustomerInvite::model()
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

	public static function getNewElement(array $properties = []): CustomerInvite {

		return new CustomerInvite($properties);

	}

	public static function create(CustomerInvite $e): void {

		CustomerInvite::model()->insert($e);

	}

	public static function update(CustomerInvite $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CustomerInvite::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CustomerInvite $e, array $properties): void {

		self::$affected = CustomerInvite::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CustomerInvite $e): void {

		$e->expects(['id']);

		self::$affected = CustomerInvite::model()->delete($e);

	}

}


class CustomerInvitePage extends \ModulePage {

	protected string $module = 'selling\CustomerInvite';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CustomerInviteLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CustomerInviteLib::getPropertiesUpdate()
		);
	}

}
?>