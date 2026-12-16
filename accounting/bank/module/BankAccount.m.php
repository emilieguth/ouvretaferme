<?php
namespace bank;

abstract class BankAccountElement extends \Element {

	use \FilterElement;

	private static ?BankAccountModel $model = NULL;

	const INITIALIZING = 'initializing';
	const ACTIVE = 'active';
	const INACTIVE = 'inactive';

	public static function getSelection(): array {
		return BankAccount::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): BankAccountModel {
		if(self::$model === NULL) {
			self::$model = new BankAccountModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('BankAccount::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class BankAccountModel extends \ModuleModel {

	protected string $module = 'bank\BankAccount';
	protected string $package = 'bank';
	protected string $table = 'bankBankAccount';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'bankId' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'accountId' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'unique' => TRUE, 'cast' => 'string'],
			'accountNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'iban' => ['text8', 'min' => 15, 'max' => 34, 'null' => TRUE, 'cast' => 'string'],
			'bic' => ['text8', 'min' => 8, 'max' => 11, 'null' => TRUE, 'cast' => 'string'],
			'paymentConfirmedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'paymentConfirmedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'description' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'unique' => TRUE, 'cast' => 'string'],
			'isDefault' => ['bool', 'cast' => 'bool'],
			'enableBankingSessionId' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'enableBankingAccountId' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'enableBankingIban' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'aspspName' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'aspspCountry' => ['element32', 'user\Country', 'null' => TRUE, 'cast' => 'element'],
			'enableBankingAccessValidUntil' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'enableBankingConnectedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'enableBankingImportFrom' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'enableBankingBalance' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'enableBankingBalanceType' => ['text8', 'min' => 4, 'max' => 4, 'null' => TRUE, 'cast' => 'string'],
			'enableBankingBalanceLastChangeDate' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'enableBankingBalanceLastUpdate' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\bank\BankAccount::INITIALIZING, \bank\BankAccount::ACTIVE, \bank\BankAccount::INACTIVE], 'cast' => 'enum'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'bankId', 'accountId', 'accountNumber', 'iban', 'bic', 'paymentConfirmedAt', 'paymentConfirmedBy', 'description', 'isDefault', 'enableBankingSessionId', 'enableBankingAccountId', 'enableBankingIban', 'aspspName', 'aspspCountry', 'enableBankingAccessValidUntil', 'enableBankingConnectedAt', 'enableBankingImportFrom', 'enableBankingBalance', 'enableBankingBalanceType', 'enableBankingBalanceLastChangeDate', 'enableBankingBalanceLastUpdate', 'status'
		]);

		$this->propertiesToModule += [
			'paymentConfirmedBy' => 'user\User',
			'aspspCountry' => 'user\Country',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['accountId'],
			['description']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'isDefault' :
				return FALSE;

			case 'status' :
				return BankAccount::ACTIVE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): BankAccountModel {
		return parent::select(...$fields);
	}

	public function where(...$data): BankAccountModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): BankAccountModel {
		return $this->where('id', ...$data);
	}

	public function whereBankId(...$data): BankAccountModel {
		return $this->where('bankId', ...$data);
	}

	public function whereAccountId(...$data): BankAccountModel {
		return $this->where('accountId', ...$data);
	}

	public function whereAccountNumber(...$data): BankAccountModel {
		return $this->where('accountNumber', ...$data);
	}

	public function whereIban(...$data): BankAccountModel {
		return $this->where('iban', ...$data);
	}

	public function whereBic(...$data): BankAccountModel {
		return $this->where('bic', ...$data);
	}

	public function wherePaymentConfirmedAt(...$data): BankAccountModel {
		return $this->where('paymentConfirmedAt', ...$data);
	}

	public function wherePaymentConfirmedBy(...$data): BankAccountModel {
		return $this->where('paymentConfirmedBy', ...$data);
	}

	public function whereDescription(...$data): BankAccountModel {
		return $this->where('description', ...$data);
	}

	public function whereIsDefault(...$data): BankAccountModel {
		return $this->where('isDefault', ...$data);
	}

	public function whereEnableBankingSessionId(...$data): BankAccountModel {
		return $this->where('enableBankingSessionId', ...$data);
	}

	public function whereEnableBankingAccountId(...$data): BankAccountModel {
		return $this->where('enableBankingAccountId', ...$data);
	}

	public function whereEnableBankingIban(...$data): BankAccountModel {
		return $this->where('enableBankingIban', ...$data);
	}

	public function whereAspspName(...$data): BankAccountModel {
		return $this->where('aspspName', ...$data);
	}

	public function whereAspspCountry(...$data): BankAccountModel {
		return $this->where('aspspCountry', ...$data);
	}

	public function whereEnableBankingAccessValidUntil(...$data): BankAccountModel {
		return $this->where('enableBankingAccessValidUntil', ...$data);
	}

	public function whereEnableBankingConnectedAt(...$data): BankAccountModel {
		return $this->where('enableBankingConnectedAt', ...$data);
	}

	public function whereEnableBankingImportFrom(...$data): BankAccountModel {
		return $this->where('enableBankingImportFrom', ...$data);
	}

	public function whereEnableBankingBalance(...$data): BankAccountModel {
		return $this->where('enableBankingBalance', ...$data);
	}

	public function whereEnableBankingBalanceType(...$data): BankAccountModel {
		return $this->where('enableBankingBalanceType', ...$data);
	}

	public function whereEnableBankingBalanceLastChangeDate(...$data): BankAccountModel {
		return $this->where('enableBankingBalanceLastChangeDate', ...$data);
	}

	public function whereEnableBankingBalanceLastUpdate(...$data): BankAccountModel {
		return $this->where('enableBankingBalanceLastUpdate', ...$data);
	}

	public function whereStatus(...$data): BankAccountModel {
		return $this->where('status', ...$data);
	}


}


abstract class BankAccountCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): BankAccount {

		$e = new BankAccount();

		if(empty($id)) {
			BankAccount::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = BankAccount::getSelection();
		}

		if(BankAccount::model()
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
			$properties = BankAccount::getSelection();
		}

		if($sort !== NULL) {
			BankAccount::model()->sort($sort);
		}

		return BankAccount::model()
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

	public static function getNewElement(array $properties = []): BankAccount {

		return new BankAccount($properties);

	}

	public static function create(BankAccount $e): void {

		BankAccount::model()->insert($e);

	}

	public static function update(BankAccount $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = BankAccount::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, BankAccount $e, array $properties): void {

		self::$affected = BankAccount::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(BankAccount $e): void {

		$e->expects(['id']);

		self::$affected = BankAccount::model()->delete($e);

	}

}


class BankAccountPage extends \ModulePage {

	protected string $module = 'bank\BankAccount';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? BankAccountLib::getPropertiesCreate(),
		   $propertiesUpdate ?? BankAccountLib::getPropertiesUpdate()
		);
	}

}
?>
