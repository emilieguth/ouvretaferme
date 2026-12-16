<?php
namespace taxReturn;

abstract class SubsidiaryElement extends \Element {

	use \FilterElement;

	private static ?SubsidiaryModel $model = NULL;

	public static function getSelection(): array {
		return Subsidiary::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SubsidiaryModel {
		if(self::$model === NULL) {
			self::$model = new SubsidiaryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Subsidiary::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SubsidiaryModel extends \ModuleModel {

	protected string $module = 'taxReturn\Subsidiary';
	protected string $package = 'taxReturn';
	protected string $table = 'taxReturnSubsidiary';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'legalCategory' => ['int16', 'min' => 1000, 'max' => 9999, 'cast' => 'int'],
			'legalName' => ['text8', 'min' => 1, 'max' => 200, 'collate' => 'general', 'cast' => 'string'],
			'siren' => ['text8', 'min' => 9, 'max' => 9, 'cast' => 'string'],
			'share' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 100, 'cast' => 'float'],
			'shares' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'street1' => ['text8', 'min' => 1, 'max' => 200, 'cast' => 'string'],
			'street2' => ['text8', 'min' => 1, 'max' => 200, 'null' => TRUE, 'cast' => 'string'],
			'postcode' => ['text8', 'min' => 1, 'max' => 20, 'cast' => 'string'],
			'city' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'cast' => 'string'],
			'country' => ['element32', 'user\Country', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'updatedBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'legalCategory', 'legalName', 'siren', 'share', 'shares', 'street1', 'street2', 'postcode', 'city', 'country', 'createdAt', 'createdBy', 'updatedAt', 'updatedBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'country' => 'user\Country',
			'createdBy' => 'user\User',
			'updatedBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['financialYear']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			case 'updatedAt' :
				return new \Sql('NOW()');

			case 'updatedBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): SubsidiaryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SubsidiaryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SubsidiaryModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): SubsidiaryModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereLegalCategory(...$data): SubsidiaryModel {
		return $this->where('legalCategory', ...$data);
	}

	public function whereLegalName(...$data): SubsidiaryModel {
		return $this->where('legalName', ...$data);
	}

	public function whereSiren(...$data): SubsidiaryModel {
		return $this->where('siren', ...$data);
	}

	public function whereShare(...$data): SubsidiaryModel {
		return $this->where('share', ...$data);
	}

	public function whereShares(...$data): SubsidiaryModel {
		return $this->where('shares', ...$data);
	}

	public function whereStreet1(...$data): SubsidiaryModel {
		return $this->where('street1', ...$data);
	}

	public function whereStreet2(...$data): SubsidiaryModel {
		return $this->where('street2', ...$data);
	}

	public function wherePostcode(...$data): SubsidiaryModel {
		return $this->where('postcode', ...$data);
	}

	public function whereCity(...$data): SubsidiaryModel {
		return $this->where('city', ...$data);
	}

	public function whereCountry(...$data): SubsidiaryModel {
		return $this->where('country', ...$data);
	}

	public function whereCreatedAt(...$data): SubsidiaryModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): SubsidiaryModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereUpdatedAt(...$data): SubsidiaryModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereUpdatedBy(...$data): SubsidiaryModel {
		return $this->where('updatedBy', ...$data);
	}


}


abstract class SubsidiaryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Subsidiary {

		$e = new Subsidiary();

		if(empty($id)) {
			Subsidiary::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Subsidiary::getSelection();
		}

		if(Subsidiary::model()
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
			$properties = Subsidiary::getSelection();
		}

		if($sort !== NULL) {
			Subsidiary::model()->sort($sort);
		}

		return Subsidiary::model()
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

	public static function getNewElement(array $properties = []): Subsidiary {

		return new Subsidiary($properties);

	}

	public static function create(Subsidiary $e): void {

		Subsidiary::model()->insert($e);

	}

	public static function update(Subsidiary $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Subsidiary::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Subsidiary $e, array $properties): void {

		self::$affected = Subsidiary::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Subsidiary $e): void {

		$e->expects(['id']);

		self::$affected = Subsidiary::model()->delete($e);

	}

}


class SubsidiaryPage extends \ModulePage {

	protected string $module = 'taxReturn\Subsidiary';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SubsidiaryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SubsidiaryLib::getPropertiesUpdate()
		);
	}

}
?>