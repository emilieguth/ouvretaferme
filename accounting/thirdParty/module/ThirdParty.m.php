<?php
namespace thirdParty;

abstract class ThirdPartyElement extends \Element {

	use \FilterElement;

	private static ?ThirdPartyModel $model = NULL;

	const NATURAL = 'natural';
	const LEGAL = 'legal';

	public static function getSelection(): array {
		return ThirdParty::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ThirdPartyModel {
		if(self::$model === NULL) {
			self::$model = new ThirdPartyModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ThirdParty::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ThirdPartyModel extends \ModuleModel {

	protected string $module = 'thirdParty\ThirdParty';
	protected string $package = 'thirdParty';
	protected string $table = 'thirdParty';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'legalName' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'unique' => TRUE, 'cast' => 'string'],
			'type' => ['enum', [\thirdParty\ThirdParty::NATURAL, \thirdParty\ThirdParty::LEGAL], 'null' => TRUE, 'cast' => 'enum'],
			'lastName' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'firstNames' => ['text8', 'min' => 1, 'max' => 200, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'siret' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'siren' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'vatNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'supplierAccountNumber' => ['text8', 'min' => 8, 'max' => 10, 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'customerAccountNumber' => ['text8', 'min' => 8, 'max' => 10, 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'electronicAddresses' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'memos' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'fingerprints' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'roles' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'normalizedName' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'legalStreet1' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'legalStreet2' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'legalPostcode' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'legalCity' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'legalCityCode' => ['text8', 'min' => 5, 'max' => 5, 'null' => TRUE, 'cast' => 'string'],
			'profession' => ['text8', 'min' => 1, 'max' => 30, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'country' => ['element32', 'user\Country', 'null' => TRUE, 'cast' => 'element'],
			'contactName' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'contactEmail' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'contactPhone' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'user' => ['element32', 'user\User', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'element'],
			'hasSupplierVatOnPayment' => ['bool', 'cast' => 'bool'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'legalName', 'name', 'type', 'lastName', 'firstNames', 'siret', 'siren', 'vatNumber', 'supplierAccountNumber', 'customerAccountNumber', 'electronicAddresses', 'memos', 'fingerprints', 'roles', 'normalizedName', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCityCode', 'profession', 'country', 'contactName', 'contactEmail', 'contactPhone', 'user', 'hasSupplierVatOnPayment'
		]);

		$this->propertiesToModule += [
			'country' => 'user\Country',
			'user' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['siren']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['name'],
			['legalName'],
			['siret'],
			['supplierAccountNumber'],
			['customerAccountNumber'],
			['user']
		]);

		$this->searchConstraints = array_merge($this->searchConstraints, [
			['name']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'electronicAddresses' :
				return [];

			case 'memos' :
				return [];

			case 'fingerprints' :
				return [];

			case 'roles' :
				return [];

			case 'normalizedName' :
				return [];

			case 'hasSupplierVatOnPayment' :
				return FALSE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'electronicAddresses' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'memos' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'fingerprints' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'roles' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'normalizedName' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'electronicAddresses' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'memos' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'fingerprints' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'roles' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'normalizedName' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): ThirdPartyModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ThirdPartyModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ThirdPartyModel {
		return $this->where('id', ...$data);
	}

	public function whereLegalName(...$data): ThirdPartyModel {
		return $this->where('legalName', ...$data);
	}

	public function whereName(...$data): ThirdPartyModel {
		return $this->where('name', ...$data);
	}

	public function whereType(...$data): ThirdPartyModel {
		return $this->where('type', ...$data);
	}

	public function whereLastName(...$data): ThirdPartyModel {
		return $this->where('lastName', ...$data);
	}

	public function whereFirstNames(...$data): ThirdPartyModel {
		return $this->where('firstNames', ...$data);
	}

	public function whereSiret(...$data): ThirdPartyModel {
		return $this->where('siret', ...$data);
	}

	public function whereSiren(...$data): ThirdPartyModel {
		return $this->where('siren', ...$data);
	}

	public function whereVatNumber(...$data): ThirdPartyModel {
		return $this->where('vatNumber', ...$data);
	}

	public function whereSupplierAccountNumber(...$data): ThirdPartyModel {
		return $this->where('supplierAccountNumber', ...$data);
	}

	public function whereCustomerAccountNumber(...$data): ThirdPartyModel {
		return $this->where('customerAccountNumber', ...$data);
	}

	public function whereElectronicAddresses(...$data): ThirdPartyModel {
		return $this->where('electronicAddresses', ...$data);
	}

	public function whereMemos(...$data): ThirdPartyModel {
		return $this->where('memos', ...$data);
	}

	public function whereFingerprints(...$data): ThirdPartyModel {
		return $this->where('fingerprints', ...$data);
	}

	public function whereRoles(...$data): ThirdPartyModel {
		return $this->where('roles', ...$data);
	}

	public function whereNormalizedName(...$data): ThirdPartyModel {
		return $this->where('normalizedName', ...$data);
	}

	public function whereLegalStreet1(...$data): ThirdPartyModel {
		return $this->where('legalStreet1', ...$data);
	}

	public function whereLegalStreet2(...$data): ThirdPartyModel {
		return $this->where('legalStreet2', ...$data);
	}

	public function whereLegalPostcode(...$data): ThirdPartyModel {
		return $this->where('legalPostcode', ...$data);
	}

	public function whereLegalCity(...$data): ThirdPartyModel {
		return $this->where('legalCity', ...$data);
	}

	public function whereLegalCityCode(...$data): ThirdPartyModel {
		return $this->where('legalCityCode', ...$data);
	}

	public function whereProfession(...$data): ThirdPartyModel {
		return $this->where('profession', ...$data);
	}

	public function whereCountry(...$data): ThirdPartyModel {
		return $this->where('country', ...$data);
	}

	public function whereContactName(...$data): ThirdPartyModel {
		return $this->where('contactName', ...$data);
	}

	public function whereContactEmail(...$data): ThirdPartyModel {
		return $this->where('contactEmail', ...$data);
	}

	public function whereContactPhone(...$data): ThirdPartyModel {
		return $this->where('contactPhone', ...$data);
	}

	public function whereUser(...$data): ThirdPartyModel {
		return $this->where('user', ...$data);
	}

	public function whereHasSupplierVatOnPayment(...$data): ThirdPartyModel {
		return $this->where('hasSupplierVatOnPayment', ...$data);
	}


}


abstract class ThirdPartyCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ThirdParty {

		$e = new ThirdParty();

		if(empty($id)) {
			ThirdParty::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ThirdParty::getSelection();
		}

		if(ThirdParty::model()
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
			$properties = ThirdParty::getSelection();
		}

		if($sort !== NULL) {
			ThirdParty::model()->sort($sort);
		}

		return ThirdParty::model()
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

	public static function getNewElement(array $properties = []): ThirdParty {

		return new ThirdParty($properties);

	}

	public static function create(ThirdParty $e): void {

		ThirdParty::model()->insert($e);

	}

	public static function update(ThirdParty $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ThirdParty::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ThirdParty $e, array $properties): void {

		self::$affected = ThirdParty::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ThirdParty $e): void {

		$e->expects(['id']);

		self::$affected = ThirdParty::model()->delete($e);

	}

}


class ThirdPartyPage extends \ModulePage {

	protected string $module = 'thirdParty\ThirdParty';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ThirdPartyLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ThirdPartyLib::getPropertiesUpdate()
		);
	}

}
?>