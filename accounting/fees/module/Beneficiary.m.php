<?php
namespace fees;

abstract class BeneficiaryElement extends \Element {

	use \FilterElement;

	private static ?BeneficiaryModel $model = NULL;

	public static function getSelection(): array {
		return Beneficiary::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): BeneficiaryModel {
		if(self::$model === NULL) {
			self::$model = new BeneficiaryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Beneficiary::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class BeneficiaryModel extends \ModuleModel {

	protected string $module = 'fees\Beneficiary';
	protected string $package = 'fees';
	protected string $table = 'feesBeneficiary';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'declaration' => ['element32', 'fees\Declaration', 'cast' => 'element'],
			'thirdParty' => ['element32', 'thirdParty\ThirdParty', 'cast' => 'element'],
			'dsn' => ['bool', 'cast' => 'bool'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'declaration', 'thirdParty', 'dsn'
		]);

		$this->propertiesToModule += [
			'declaration' => 'fees\Declaration',
			'thirdParty' => 'thirdParty\ThirdParty',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['declaration', 'thirdParty']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'dsn' :
				return FALSE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): BeneficiaryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): BeneficiaryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): BeneficiaryModel {
		return $this->where('id', ...$data);
	}

	public function whereDeclaration(...$data): BeneficiaryModel {
		return $this->where('declaration', ...$data);
	}

	public function whereThirdParty(...$data): BeneficiaryModel {
		return $this->where('thirdParty', ...$data);
	}

	public function whereDsn(...$data): BeneficiaryModel {
		return $this->where('dsn', ...$data);
	}


}


abstract class BeneficiaryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Beneficiary {

		$e = new Beneficiary();

		if(empty($id)) {
			Beneficiary::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Beneficiary::getSelection();
		}

		if(Beneficiary::model()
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
			$properties = Beneficiary::getSelection();
		}

		if($sort !== NULL) {
			Beneficiary::model()->sort($sort);
		}

		return Beneficiary::model()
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

	public static function getNewElement(array $properties = []): Beneficiary {

		return new Beneficiary($properties);

	}

	public static function create(Beneficiary $e): void {

		Beneficiary::model()->insert($e);

	}

	public static function update(Beneficiary $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Beneficiary::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Beneficiary $e, array $properties): void {

		self::$affected = Beneficiary::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Beneficiary $e): void {

		$e->expects(['id']);

		self::$affected = Beneficiary::model()->delete($e);

	}

}


class BeneficiaryPage extends \ModulePage {

	protected string $module = 'fees\Beneficiary';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? BeneficiaryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? BeneficiaryLib::getPropertiesUpdate()
		);
	}

}
?>