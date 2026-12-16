<?php
namespace taxReturn;

abstract class AssociateElement extends \Element {

	use \FilterElement;

	private static ?AssociateModel $model = NULL;

	const NATURAL = 'natural';
	const LEGAL = 'legal';

	const MRS = 'mrs';
	const MR = 'mr';

	const MANAGER = 'manager';
	const PARTNER = 'partner';

	public static function getSelection(): array {
		return Associate::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AssociateModel {
		if(self::$model === NULL) {
			self::$model = new AssociateModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Associate::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AssociateModel extends \ModuleModel {

	protected string $module = 'taxReturn\Associate';
	protected string $package = 'taxReturn';
	protected string $table = 'taxReturnAssociate';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'thirdParty' => ['element32', 'thirdParty\ThirdParty', 'null' => TRUE, 'cast' => 'element'],
			'type' => ['enum', [\taxReturn\Associate::NATURAL, \taxReturn\Associate::LEGAL], 'cast' => 'enum'],
			'title' => ['enum', [\taxReturn\Associate::MRS, \taxReturn\Associate::MR], 'null' => TRUE, 'cast' => 'enum'],
			'lastName' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'usageName' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'firstNames' => ['text8', 'min' => 1, 'max' => 200, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'birthDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'birthCity' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'birthDepartment' => ['text8', 'min' => 1, 'max' => 3, 'null' => TRUE, 'cast' => 'string'],
			'birthCountry' => ['element32', 'user\Country', 'null' => TRUE, 'cast' => 'element'],
			'legalCategory' => ['int16', 'min' => 1000, 'max' => 9999, 'null' => TRUE, 'cast' => 'int'],
			'legalName' => ['text8', 'min' => 1, 'max' => 200, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'siren' => ['text8', 'min' => 9, 'max' => 9, 'null' => TRUE, 'cast' => 'string'],
			'street1' => ['text8', 'min' => 1, 'max' => 200, 'cast' => 'string'],
			'street2' => ['text8', 'min' => 1, 'max' => 200, 'null' => TRUE, 'cast' => 'string'],
			'postcode' => ['text8', 'min' => 1, 'max' => 20, 'cast' => 'string'],
			'city' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'cast' => 'string'],
			'country' => ['element32', 'user\Country', 'cast' => 'element'],
			'quality' => ['enum', [\taxReturn\Associate::MANAGER, \taxReturn\Associate::PARTNER], 'cast' => 'enum'],
			'capitalShare' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 100, 'cast' => 'float'],
			'shares' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'profitShare' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 100, 'cast' => 'float'],
			'compensation' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'interest' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'youngFarmerAllowance' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'updatedBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'thirdParty', 'type', 'title', 'lastName', 'usageName', 'firstNames', 'birthDate', 'birthCity', 'birthDepartment', 'birthCountry', 'legalCategory', 'legalName', 'siren', 'street1', 'street2', 'postcode', 'city', 'country', 'quality', 'capitalShare', 'shares', 'profitShare', 'compensation', 'interest', 'youngFarmerAllowance', 'createdAt', 'createdBy', 'updatedAt', 'updatedBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'thirdParty' => 'thirdParty\ThirdParty',
			'birthCountry' => 'user\Country',
			'country' => 'user\Country',
			'createdBy' => 'user\User',
			'updatedBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['financialYear'],
			['thirdParty']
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

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'title' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'quality' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): AssociateModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AssociateModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AssociateModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): AssociateModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereThirdParty(...$data): AssociateModel {
		return $this->where('thirdParty', ...$data);
	}

	public function whereType(...$data): AssociateModel {
		return $this->where('type', ...$data);
	}

	public function whereTitle(...$data): AssociateModel {
		return $this->where('title', ...$data);
	}

	public function whereLastName(...$data): AssociateModel {
		return $this->where('lastName', ...$data);
	}

	public function whereUsageName(...$data): AssociateModel {
		return $this->where('usageName', ...$data);
	}

	public function whereFirstNames(...$data): AssociateModel {
		return $this->where('firstNames', ...$data);
	}

	public function whereBirthDate(...$data): AssociateModel {
		return $this->where('birthDate', ...$data);
	}

	public function whereBirthCity(...$data): AssociateModel {
		return $this->where('birthCity', ...$data);
	}

	public function whereBirthDepartment(...$data): AssociateModel {
		return $this->where('birthDepartment', ...$data);
	}

	public function whereBirthCountry(...$data): AssociateModel {
		return $this->where('birthCountry', ...$data);
	}

	public function whereLegalCategory(...$data): AssociateModel {
		return $this->where('legalCategory', ...$data);
	}

	public function whereLegalName(...$data): AssociateModel {
		return $this->where('legalName', ...$data);
	}

	public function whereSiren(...$data): AssociateModel {
		return $this->where('siren', ...$data);
	}

	public function whereStreet1(...$data): AssociateModel {
		return $this->where('street1', ...$data);
	}

	public function whereStreet2(...$data): AssociateModel {
		return $this->where('street2', ...$data);
	}

	public function wherePostcode(...$data): AssociateModel {
		return $this->where('postcode', ...$data);
	}

	public function whereCity(...$data): AssociateModel {
		return $this->where('city', ...$data);
	}

	public function whereCountry(...$data): AssociateModel {
		return $this->where('country', ...$data);
	}

	public function whereQuality(...$data): AssociateModel {
		return $this->where('quality', ...$data);
	}

	public function whereCapitalShare(...$data): AssociateModel {
		return $this->where('capitalShare', ...$data);
	}

	public function whereShares(...$data): AssociateModel {
		return $this->where('shares', ...$data);
	}

	public function whereProfitShare(...$data): AssociateModel {
		return $this->where('profitShare', ...$data);
	}

	public function whereCompensation(...$data): AssociateModel {
		return $this->where('compensation', ...$data);
	}

	public function whereInterest(...$data): AssociateModel {
		return $this->where('interest', ...$data);
	}

	public function whereYoungFarmerAllowance(...$data): AssociateModel {
		return $this->where('youngFarmerAllowance', ...$data);
	}

	public function whereCreatedAt(...$data): AssociateModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): AssociateModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereUpdatedAt(...$data): AssociateModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereUpdatedBy(...$data): AssociateModel {
		return $this->where('updatedBy', ...$data);
	}


}


abstract class AssociateCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Associate {

		$e = new Associate();

		if(empty($id)) {
			Associate::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Associate::getSelection();
		}

		if(Associate::model()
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
			$properties = Associate::getSelection();
		}

		if($sort !== NULL) {
			Associate::model()->sort($sort);
		}

		return Associate::model()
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

	public static function getNewElement(array $properties = []): Associate {

		return new Associate($properties);

	}

	public static function create(Associate $e): void {

		Associate::model()->insert($e);

	}

	public static function update(Associate $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Associate::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Associate $e, array $properties): void {

		self::$affected = Associate::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Associate $e): void {

		$e->expects(['id']);

		self::$affected = Associate::model()->delete($e);

	}

}


class AssociatePage extends \ModulePage {

	protected string $module = 'taxReturn\Associate';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AssociateLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AssociateLib::getPropertiesUpdate()
		);
	}

}
?>