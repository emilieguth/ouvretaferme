<?php
namespace company;

abstract class ProofAddressElement extends \Element {

	use \FilterElement;

	private static ?ProofAddressModel $model = NULL;

	public static function getSelection(): array {
		return ProofAddress::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProofAddressModel {
		if(self::$model === NULL) {
			self::$model = new ProofAddressModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ProofAddress::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProofAddressModel extends \ModuleModel {

	protected string $module = 'company\ProofAddress';
	protected string $package = 'company';
	protected string $table = 'companyProofAddress';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => 30, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'code' => ['textFixed', 'min' => 8, 'max' => 8, 'charset' => 'ascii', 'unique' => TRUE, 'cast' => 'string'],
			'expiresAt' => ['datetime', 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'name', 'code', 'expiresAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['code']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): ProofAddressModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProofAddressModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProofAddressModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): ProofAddressModel {
		return $this->where('structure', ...$data);
	}

	public function whereName(...$data): ProofAddressModel {
		return $this->where('name', ...$data);
	}

	public function whereCode(...$data): ProofAddressModel {
		return $this->where('code', ...$data);
	}

	public function whereExpiresAt(...$data): ProofAddressModel {
		return $this->where('expiresAt', ...$data);
	}

	public function whereCreatedAt(...$data): ProofAddressModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ProofAddressCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ProofAddress {

		$e = new ProofAddress();

		if(empty($id)) {
			ProofAddress::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ProofAddress::getSelection();
		}

		if(ProofAddress::model()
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
			$properties = ProofAddress::getSelection();
		}

		if($sort !== NULL) {
			ProofAddress::model()->sort($sort);
		}

		return ProofAddress::model()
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

	public static function getNewElement(array $properties = []): ProofAddress {

		return new ProofAddress($properties);

	}

	public static function create(ProofAddress $e): void {

		ProofAddress::model()->insert($e);

	}

	public static function update(ProofAddress $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ProofAddress::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ProofAddress $e, array $properties): void {

		self::$affected = ProofAddress::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ProofAddress $e): void {

		$e->expects(['id']);

		self::$affected = ProofAddress::model()->delete($e);

	}

}


class ProofAddressPage extends \ModulePage {

	protected string $module = 'company\ProofAddress';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProofAddressLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProofAddressLib::getPropertiesUpdate()
		);
	}

}
?>