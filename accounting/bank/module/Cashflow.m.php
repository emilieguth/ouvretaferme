<?php
namespace bank;

abstract class CashflowElement extends \Element {

	use \FilterElement;

	private static ?CashflowModel $model = NULL;

	const DEBIT = 'debit';
	const CREDIT = 'credit';
	const OTHER = 'other';

	const WAITING = 'waiting';
	const ALLOCATED = 'allocated';
	const DELETED = 'deleted';

	const PARTIAL = 'partial';
	const TOTAL = 'total';

	const IGNORED = 'ignored';

	const NOT_REQUIRED = 'not-required';
	const MISSING = 'missing';

	const LOST = 'lost';
	const NOT_RECEIVED = 'not-received';

	public static function getSelection(): array {
		return Cashflow::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CashflowModel {
		if(self::$model === NULL) {
			self::$model = new CashflowModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Cashflow::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CashflowModel extends \ModuleModel {

	protected string $module = 'bank\Cashflow';
	protected string $package = 'bank';
	protected string $table = 'bankCashflow';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'date' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'bookingDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'type' => ['enum', [\bank\Cashflow::DEBIT, \bank\Cashflow::CREDIT, \bank\Cashflow::OTHER], 'cast' => 'enum'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'fitid' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'name' => ['text24', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'memo' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'remittance' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'account' => ['element32', 'bank\BankAccount', 'null' => TRUE, 'cast' => 'element'],
			'import' => ['element32', 'bank\Import', 'cast' => 'element'],
			'status' => ['enum', [\bank\Cashflow::WAITING, \bank\Cashflow::ALLOCATED, \bank\Cashflow::DELETED], 'cast' => 'enum'],
			'reconciliationStatus' => ['enum', [\bank\Cashflow::PARTIAL, \bank\Cashflow::TOTAL], 'null' => TRUE, 'cast' => 'enum'],
			'isSuggestionCalculated' => ['bool', 'cast' => 'bool'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'cashStatus' => ['enum', [\bank\Cashflow::WAITING, \bank\Cashflow::IGNORED], 'cast' => 'enum'],
			'proofStatus' => ['enum', [\bank\Cashflow::NOT_REQUIRED, \bank\Cashflow::MISSING], 'null' => TRUE, 'cast' => 'enum'],
			'proofReason' => ['enum', [\bank\Cashflow::LOST, \bank\Cashflow::NOT_RECEIVED, \bank\Cashflow::OTHER], 'null' => TRUE, 'cast' => 'enum'],
			'proofReasonText' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'suggestedMethod' => ['element32', 'payment\Method', 'null' => TRUE, 'cast' => 'element'],
			'suggestedThirdParty' => ['element32', 'thirdParty\ThirdParty', 'null' => TRUE, 'cast' => 'element'],
			'thirdPartyIban' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'transactionCode' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'fingerprint' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'isSuggestedMethodEdited' => ['bool', 'cast' => 'bool'],
			'declined' => ['bool', 'cast' => 'bool'],
			'apiOrder' => ['int16', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'date', 'bookingDate', 'type', 'amount', 'fitid', 'name', 'memo', 'remittance', 'account', 'import', 'status', 'reconciliationStatus', 'isSuggestionCalculated', 'createdAt', 'updatedAt', 'createdBy', 'cashStatus', 'proofStatus', 'proofReason', 'proofReasonText', 'suggestedMethod', 'suggestedThirdParty', 'thirdPartyIban', 'transactionCode', 'fingerprint', 'isSuggestedMethodEdited', 'declined', 'apiOrder'
		]);

		$this->propertiesToModule += [
			'account' => 'bank\BankAccount',
			'import' => 'bank\Import',
			'createdBy' => 'user\User',
			'suggestedMethod' => 'payment\Method',
			'suggestedThirdParty' => 'thirdParty\ThirdParty',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['account', 'transactionCode'],
			['account', 'date'],
			['fingerprint']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['account', 'fitid']
		]);

		$this->searchConstraints = array_merge($this->searchConstraints, [
			['memo', 'name']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Cashflow::WAITING;

			case 'isSuggestionCalculated' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			case 'cashStatus' :
				return Cashflow::WAITING;

			case 'isSuggestedMethodEdited' :
				return FALSE;

			case 'declined' :
				return FALSE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'remittance' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'reconciliationStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'cashStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'proofStatus' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'proofReason' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'remittance' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): CashflowModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CashflowModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CashflowModel {
		return $this->where('id', ...$data);
	}

	public function whereDate(...$data): CashflowModel {
		return $this->where('date', ...$data);
	}

	public function whereBookingDate(...$data): CashflowModel {
		return $this->where('bookingDate', ...$data);
	}

	public function whereType(...$data): CashflowModel {
		return $this->where('type', ...$data);
	}

	public function whereAmount(...$data): CashflowModel {
		return $this->where('amount', ...$data);
	}

	public function whereFitid(...$data): CashflowModel {
		return $this->where('fitid', ...$data);
	}

	public function whereName(...$data): CashflowModel {
		return $this->where('name', ...$data);
	}

	public function whereMemo(...$data): CashflowModel {
		return $this->where('memo', ...$data);
	}

	public function whereRemittance(...$data): CashflowModel {
		return $this->where('remittance', ...$data);
	}

	public function whereAccount(...$data): CashflowModel {
		return $this->where('account', ...$data);
	}

	public function whereImport(...$data): CashflowModel {
		return $this->where('import', ...$data);
	}

	public function whereStatus(...$data): CashflowModel {
		return $this->where('status', ...$data);
	}

	public function whereReconciliationStatus(...$data): CashflowModel {
		return $this->where('reconciliationStatus', ...$data);
	}

	public function whereIsSuggestionCalculated(...$data): CashflowModel {
		return $this->where('isSuggestionCalculated', ...$data);
	}

	public function whereCreatedAt(...$data): CashflowModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): CashflowModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereCreatedBy(...$data): CashflowModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereCashStatus(...$data): CashflowModel {
		return $this->where('cashStatus', ...$data);
	}

	public function whereProofStatus(...$data): CashflowModel {
		return $this->where('proofStatus', ...$data);
	}

	public function whereProofReason(...$data): CashflowModel {
		return $this->where('proofReason', ...$data);
	}

	public function whereProofReasonText(...$data): CashflowModel {
		return $this->where('proofReasonText', ...$data);
	}

	public function whereSuggestedMethod(...$data): CashflowModel {
		return $this->where('suggestedMethod', ...$data);
	}

	public function whereSuggestedThirdParty(...$data): CashflowModel {
		return $this->where('suggestedThirdParty', ...$data);
	}

	public function whereThirdPartyIban(...$data): CashflowModel {
		return $this->where('thirdPartyIban', ...$data);
	}

	public function whereTransactionCode(...$data): CashflowModel {
		return $this->where('transactionCode', ...$data);
	}

	public function whereFingerprint(...$data): CashflowModel {
		return $this->where('fingerprint', ...$data);
	}

	public function whereIsSuggestedMethodEdited(...$data): CashflowModel {
		return $this->where('isSuggestedMethodEdited', ...$data);
	}

	public function whereDeclined(...$data): CashflowModel {
		return $this->where('declined', ...$data);
	}

	public function whereApiOrder(...$data): CashflowModel {
		return $this->where('apiOrder', ...$data);
	}


}


abstract class CashflowCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Cashflow {

		$e = new Cashflow();

		if(empty($id)) {
			Cashflow::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Cashflow::getSelection();
		}

		if(Cashflow::model()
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
			$properties = Cashflow::getSelection();
		}

		if($sort !== NULL) {
			Cashflow::model()->sort($sort);
		}

		return Cashflow::model()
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

	public static function getNewElement(array $properties = []): Cashflow {

		return new Cashflow($properties);

	}

	public static function create(Cashflow $e): void {

		Cashflow::model()->insert($e);

	}

	public static function update(Cashflow $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Cashflow::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Cashflow $e, array $properties): void {

		self::$affected = Cashflow::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Cashflow $e): void {

		$e->expects(['id']);

		self::$affected = Cashflow::model()->delete($e);

	}

}


class CashflowPage extends \ModulePage {

	protected string $module = 'bank\Cashflow';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CashflowLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CashflowLib::getPropertiesUpdate()
		);
	}

}
?>