<?php
namespace vat;

abstract class DeclarationElement extends \Element {

	use \FilterElement;

	private static ?DeclarationModel $model = NULL;

	const DRAFT = 'draft';
	const DECLARED = 'declared';
	const ACCOUNTED = 'accounted';
	const PAID = 'paid';

	const CA3 = 'ca3';
	const CA12 = 'ca12';
	const CA12A = 'ca12a';

	const BANK = 'bank';
	const IMPUTATION = 'imputation';

	const TRANSFER = 'transfer';
	const CESSATION = 'cessation';
	const DEATH = 'death';
	const VAT_GROUP = 'vat-group';

	public static function getSelection(): array {
		return Declaration::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DeclarationModel {
		if(self::$model === NULL) {
			self::$model = new DeclarationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Declaration::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DeclarationModel extends \ModuleModel {

	protected string $module = 'vat\Declaration';
	protected string $package = 'vat';
	protected string $table = 'vatDeclaration';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'from' => ['date', 'cast' => 'string'],
			'to' => ['date', 'cast' => 'string'],
			'limit' => ['date', 'cast' => 'string'],
			'status' => ['enum', [\vat\Declaration::DRAFT, \vat\Declaration::DECLARED, \vat\Declaration::ACCOUNTED, \vat\Declaration::PAID], 'cast' => 'enum'],
			'associates' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'cerfa' => ['enum', [\vat\Declaration::CA3, \vat\Declaration::CA12, \vat\Declaration::CA12A], 'cast' => 'enum'],
			'cerfaYear' => ['int16', 'min' => 2000, 'max' => 2100, 'null' => TRUE, 'cast' => 'int'],
			'data' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'collectedData' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'expertMode' => ['bool', 'cast' => 'bool'],
			'refundApplicant' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'refundQuality' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'refundMethod' => ['enum', [\vat\Declaration::BANK, \vat\Declaration::IMPUTATION], 'null' => TRUE, 'cast' => 'enum'],
			'refundBankAccount' => ['element32', 'bank\BankAccount', 'null' => TRUE, 'cast' => 'element'],
			'refundIban' => ['text8', 'min' => 15, 'max' => 34, 'null' => TRUE, 'cast' => 'string'],
			'refundBic' => ['text8', 'min' => 8, 'max' => 11, 'null' => TRUE, 'cast' => 'string'],
			'refundFirst' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'refundEvent' => ['enum', [\vat\Declaration::TRANSFER, \vat\Declaration::CESSATION, \vat\Declaration::DEATH, \vat\Declaration::VAT_GROUP], 'null' => TRUE, 'cast' => 'enum'],
			'refundEventDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'refundPlace' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'refundAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'refundReceived' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
			'updatedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'updatedBy' => ['element32', 'user\User', 'cast' => 'element'],
			'declaredAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'declaredBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'accountedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'accountedBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'accountedWithOperations' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'liquidatedByClosing' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'paidAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'paidBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'from', 'to', 'limit', 'status', 'associates', 'cerfa', 'cerfaYear', 'data', 'collectedData', 'expertMode', 'refundApplicant', 'refundQuality', 'refundMethod', 'refundBankAccount', 'refundIban', 'refundBic', 'refundFirst', 'refundEvent', 'refundEventDate', 'refundPlace', 'refundAt', 'refundReceived', 'financialYear', 'createdAt', 'createdBy', 'updatedAt', 'updatedBy', 'declaredAt', 'declaredBy', 'accountedAt', 'accountedBy', 'accountedWithOperations', 'liquidatedByClosing', 'paidAt', 'paidBy'
		]);

		$this->propertiesToModule += [
			'refundBankAccount' => 'bank\BankAccount',
			'financialYear' => 'financialYear\FinancialYear',
			'createdBy' => 'user\User',
			'updatedBy' => 'user\User',
			'declaredBy' => 'user\User',
			'accountedBy' => 'user\User',
			'paidBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['financialYear']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['from', 'to']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Declaration::DRAFT;

			case 'data' :
				return [];

			case 'expertMode' :
				return FALSE;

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

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'cerfa' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'data' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'collectedData' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'refundMethod' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'refundEvent' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'data' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'collectedData' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): DeclarationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DeclarationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DeclarationModel {
		return $this->where('id', ...$data);
	}

	public function whereFrom(...$data): DeclarationModel {
		return $this->where('from', ...$data);
	}

	public function whereTo(...$data): DeclarationModel {
		return $this->where('to', ...$data);
	}

	public function whereLimit(...$data): DeclarationModel {
		return $this->where('limit', ...$data);
	}

	public function whereStatus(...$data): DeclarationModel {
		return $this->where('status', ...$data);
	}

	public function whereAssociates(...$data): DeclarationModel {
		return $this->where('associates', ...$data);
	}

	public function whereCerfa(...$data): DeclarationModel {
		return $this->where('cerfa', ...$data);
	}

	public function whereCerfaYear(...$data): DeclarationModel {
		return $this->where('cerfaYear', ...$data);
	}

	public function whereData(...$data): DeclarationModel {
		return $this->where('data', ...$data);
	}

	public function whereCollectedData(...$data): DeclarationModel {
		return $this->where('collectedData', ...$data);
	}

	public function whereExpertMode(...$data): DeclarationModel {
		return $this->where('expertMode', ...$data);
	}

	public function whereRefundApplicant(...$data): DeclarationModel {
		return $this->where('refundApplicant', ...$data);
	}

	public function whereRefundQuality(...$data): DeclarationModel {
		return $this->where('refundQuality', ...$data);
	}

	public function whereRefundMethod(...$data): DeclarationModel {
		return $this->where('refundMethod', ...$data);
	}

	public function whereRefundBankAccount(...$data): DeclarationModel {
		return $this->where('refundBankAccount', ...$data);
	}

	public function whereRefundIban(...$data): DeclarationModel {
		return $this->where('refundIban', ...$data);
	}

	public function whereRefundBic(...$data): DeclarationModel {
		return $this->where('refundBic', ...$data);
	}

	public function whereRefundFirst(...$data): DeclarationModel {
		return $this->where('refundFirst', ...$data);
	}

	public function whereRefundEvent(...$data): DeclarationModel {
		return $this->where('refundEvent', ...$data);
	}

	public function whereRefundEventDate(...$data): DeclarationModel {
		return $this->where('refundEventDate', ...$data);
	}

	public function whereRefundPlace(...$data): DeclarationModel {
		return $this->where('refundPlace', ...$data);
	}

	public function whereRefundAt(...$data): DeclarationModel {
		return $this->where('refundAt', ...$data);
	}

	public function whereRefundReceived(...$data): DeclarationModel {
		return $this->where('refundReceived', ...$data);
	}

	public function whereFinancialYear(...$data): DeclarationModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereCreatedAt(...$data): DeclarationModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): DeclarationModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereUpdatedAt(...$data): DeclarationModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereUpdatedBy(...$data): DeclarationModel {
		return $this->where('updatedBy', ...$data);
	}

	public function whereDeclaredAt(...$data): DeclarationModel {
		return $this->where('declaredAt', ...$data);
	}

	public function whereDeclaredBy(...$data): DeclarationModel {
		return $this->where('declaredBy', ...$data);
	}

	public function whereAccountedAt(...$data): DeclarationModel {
		return $this->where('accountedAt', ...$data);
	}

	public function whereAccountedBy(...$data): DeclarationModel {
		return $this->where('accountedBy', ...$data);
	}

	public function whereAccountedWithOperations(...$data): DeclarationModel {
		return $this->where('accountedWithOperations', ...$data);
	}

	public function whereLiquidatedByClosing(...$data): DeclarationModel {
		return $this->where('liquidatedByClosing', ...$data);
	}

	public function wherePaidAt(...$data): DeclarationModel {
		return $this->where('paidAt', ...$data);
	}

	public function wherePaidBy(...$data): DeclarationModel {
		return $this->where('paidBy', ...$data);
	}


}


abstract class DeclarationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Declaration {

		$e = new Declaration();

		if(empty($id)) {
			Declaration::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Declaration::getSelection();
		}

		if(Declaration::model()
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
			$properties = Declaration::getSelection();
		}

		if($sort !== NULL) {
			Declaration::model()->sort($sort);
		}

		return Declaration::model()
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

	public static function getNewElement(array $properties = []): Declaration {

		return new Declaration($properties);

	}

	public static function create(Declaration $e): void {

		Declaration::model()->insert($e);

	}

	public static function update(Declaration $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Declaration::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Declaration $e, array $properties): void {

		self::$affected = Declaration::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Declaration $e): void {

		$e->expects(['id']);

		self::$affected = Declaration::model()->delete($e);

	}

}


class DeclarationPage extends \ModulePage {

	protected string $module = 'vat\Declaration';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DeclarationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DeclarationLib::getPropertiesUpdate()
		);
	}

}
?>