<?php
namespace account;

abstract class ConfigurationElement extends \Element {

	use \FilterElement;

	private static ?ConfigurationModel $model = NULL;

	const BANK = 'bank';
	const SELF = 'self';

	public static function getSelection(): array {
		return Configuration::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ConfigurationModel {
		if(self::$model === NULL) {
			self::$model = new ConfigurationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Configuration::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ConfigurationModel extends \ModuleModel {

	protected string $module = 'account\Configuration';
	protected string $package = 'account';
	protected string $table = 'accountConfiguration';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'profileAccountNumber' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'reconciliationDifferenceAmountMax' => ['int8', 'cast' => 'int'],
			'proofMissingThreshold' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'proofAccountShare' => ['int8', 'min' => 0, 'max' => 100, 'cast' => 'int'],
			'proofAccountAmount' => ['int32', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'proofThresholdsUpdatedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'proofThresholdsUpdatedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'hasAncillaryActivity' => ['bool', 'cast' => 'bool'],
			'ancillaryTaxOfficeInformedAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'vatRof' => ['text8', 'min' => 4, 'max' => 6, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'taxReturnRof' => ['text8', 'min' => 3, 'max' => 7, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'vatPaymentMethod' => ['enum', [\account\Configuration::BANK, \account\Configuration::SELF], 'null' => TRUE, 'cast' => 'enum'],
			'vatPaymentBankAccount' => ['element32', 'bank\BankAccount', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'profileAccountNumber', 'reconciliationDifferenceAmountMax', 'proofMissingThreshold', 'proofAccountShare', 'proofAccountAmount', 'proofThresholdsUpdatedAt', 'proofThresholdsUpdatedBy', 'hasAncillaryActivity', 'ancillaryTaxOfficeInformedAt', 'vatRof', 'taxReturnRof', 'vatPaymentMethod', 'vatPaymentBankAccount'
		]);

		$this->propertiesToModule += [
			'proofThresholdsUpdatedBy' => 'user\User',
			'vatPaymentBankAccount' => 'bank\BankAccount',
		];

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'profileAccountNumber' :
				return [];

			case 'reconciliationDifferenceAmountMax' :
				return \bank\BankSetting::DEFAULT_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC;

			case 'proofMissingThreshold' :
				return \proof\ProofSetting::MISSING_THRESHOLD;

			case 'proofAccountShare' :
				return \proof\ProofSetting::ACCOUNT_SHARE;

			case 'proofAccountAmount' :
				return \proof\ProofSetting::ACCOUNT_AMOUNT;

			case 'hasAncillaryActivity' :
				return FALSE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'profileAccountNumber' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'vatPaymentMethod' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'profileAccountNumber' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): ConfigurationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ConfigurationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ConfigurationModel {
		return $this->where('id', ...$data);
	}

	public function whereProfileAccountNumber(...$data): ConfigurationModel {
		return $this->where('profileAccountNumber', ...$data);
	}

	public function whereReconciliationDifferenceAmountMax(...$data): ConfigurationModel {
		return $this->where('reconciliationDifferenceAmountMax', ...$data);
	}

	public function whereProofMissingThreshold(...$data): ConfigurationModel {
		return $this->where('proofMissingThreshold', ...$data);
	}

	public function whereProofAccountShare(...$data): ConfigurationModel {
		return $this->where('proofAccountShare', ...$data);
	}

	public function whereProofAccountAmount(...$data): ConfigurationModel {
		return $this->where('proofAccountAmount', ...$data);
	}

	public function whereProofThresholdsUpdatedAt(...$data): ConfigurationModel {
		return $this->where('proofThresholdsUpdatedAt', ...$data);
	}

	public function whereProofThresholdsUpdatedBy(...$data): ConfigurationModel {
		return $this->where('proofThresholdsUpdatedBy', ...$data);
	}

	public function whereHasAncillaryActivity(...$data): ConfigurationModel {
		return $this->where('hasAncillaryActivity', ...$data);
	}

	public function whereAncillaryTaxOfficeInformedAt(...$data): ConfigurationModel {
		return $this->where('ancillaryTaxOfficeInformedAt', ...$data);
	}

	public function whereVatRof(...$data): ConfigurationModel {
		return $this->where('vatRof', ...$data);
	}

	public function whereTaxReturnRof(...$data): ConfigurationModel {
		return $this->where('taxReturnRof', ...$data);
	}

	public function whereVatPaymentMethod(...$data): ConfigurationModel {
		return $this->where('vatPaymentMethod', ...$data);
	}

	public function whereVatPaymentBankAccount(...$data): ConfigurationModel {
		return $this->where('vatPaymentBankAccount', ...$data);
	}


}


abstract class ConfigurationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Configuration {

		$e = new Configuration();

		if(empty($id)) {
			Configuration::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Configuration::getSelection();
		}

		if(Configuration::model()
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
			$properties = Configuration::getSelection();
		}

		if($sort !== NULL) {
			Configuration::model()->sort($sort);
		}

		return Configuration::model()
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

	public static function getNewElement(array $properties = []): Configuration {

		return new Configuration($properties);

	}

	public static function create(Configuration $e): void {

		Configuration::model()->insert($e);

	}

	public static function update(Configuration $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Configuration::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Configuration $e, array $properties): void {

		self::$affected = Configuration::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Configuration $e): void {

		$e->expects(['id']);

		self::$affected = Configuration::model()->delete($e);

	}

}


class ConfigurationPage extends \ModulePage {

	protected string $module = 'account\Configuration';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ConfigurationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ConfigurationLib::getPropertiesUpdate()
		);
	}

}
?>