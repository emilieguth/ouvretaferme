<?php
namespace journal;

abstract class OperationElement extends \Element {

	use \FilterElement;

	private static ?OperationModel $model = NULL;

	const DEBIT = 'debit';
	const CREDIT = 'credit';

	const VAT_STD = 'vat-std';
	const VAT_STD_COLLECTED = 'vat-std-collected';
	const VAT_STD_DEDUCTIBLE = 'vat-std-deductible';
	const VAT_AUTO_LIQUIDATION = 'vat-auto-liquidation';
	const VAT_0 = 'vat-0';
	const VAT_0_EXPORT = 'vat-0-export';
	const VAT_0_INTRACOM = 'vat-0-intracom';
	const VAT_HCA = 'vat-hca';
	const VAT_HC = 'vat-hc';
	const VAT_NON_DEDUCTIBLE = 'vat-non-deductible';

	public static function getSelection(): array {
		return Operation::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): OperationModel {
		if(self::$model === NULL) {
			self::$model = new OperationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Operation::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class OperationModel extends \ModuleModel {

	protected string $module = 'journal\Operation';
	protected string $package = 'journal';
	protected string $table = 'journalOperation';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'number' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'journalCode' => ['element32', 'journal\JournalCode', 'null' => TRUE, 'cast' => 'element'],
			'accountNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'accountLabel' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'thirdParty' => ['element32', 'thirdParty\ThirdParty', 'null' => TRUE, 'cast' => 'element'],
			'date' => ['date', 'cast' => 'string'],
			'occurredAt' => ['date', 'cast' => 'string'],
			'description' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'document' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'documentDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'type' => ['enum', [\journal\Operation::DEBIT, \journal\Operation::CREDIT], 'cast' => 'enum'],
			'vatRate' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => -999.99, 'max' => 999.99, 'cast' => 'float'],
			'vatAccountNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'isOpening' => ['bool', 'cast' => 'bool'],
			'isWithoutProof' => ['bool', 'cast' => 'bool'],
			'operation' => ['element32', 'journal\Operation', 'null' => TRUE, 'cast' => 'element'],
			'paymentDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'paymentMethod' => ['element32', 'payment\Method', 'null' => TRUE, 'cast' => 'element'],
			'lettering' => ['text8', 'min' => 1, 'max' => 16, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'letteredAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'vatRule' => ['enum', [\journal\Operation::VAT_STD, \journal\Operation::VAT_STD_COLLECTED, \journal\Operation::VAT_STD_DEDUCTIBLE, \journal\Operation::VAT_AUTO_LIQUIDATION, \journal\Operation::VAT_0, \journal\Operation::VAT_0_EXPORT, \journal\Operation::VAT_0_INTRACOM, \journal\Operation::VAT_HCA, \journal\Operation::VAT_HC, \journal\Operation::VAT_NON_DEDUCTIBLE], 'null' => TRUE, 'cast' => 'enum'],
			'vatDeclaration' => ['element32', 'vat\Declaration', 'null' => TRUE, 'cast' => 'element'],
			'vatRectifiedAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'import' => ['element32', 'financialYear\Import', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'validatedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'hash', 'number', 'financialYear', 'journalCode', 'accountNumber', 'accountLabel', 'thirdParty', 'date', 'occurredAt', 'description', 'document', 'documentDate', 'amount', 'type', 'vatRate', 'vatAccountNumber', 'isOpening', 'isWithoutProof', 'operation', 'paymentDate', 'paymentMethod', 'lettering', 'letteredAt', 'vatRule', 'vatDeclaration', 'vatRectifiedAt', 'import', 'createdAt', 'updatedAt', 'validatedAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'journalCode' => 'journal\JournalCode',
			'thirdParty' => 'thirdParty\ThirdParty',
			'operation' => 'journal\Operation',
			'paymentMethod' => 'payment\Method',
			'vatDeclaration' => 'vat\Declaration',
			'import' => 'financialYear\Import',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['document'],
			['hash'],
			['financialYear', 'accountLabel'],
			['financialYear', 'thirdParty'],
			['financialYear', 'lettering'],
			['vatDeclaration'],
			['accountNumber'],
			['import']
		]);

		$this->searchConstraints = array_merge($this->searchConstraints, [
			['accountLabel', 'description', 'document']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'vatRate' :
				return 0;

			case 'isOpening' :
				return FALSE;

			case 'isWithoutProof' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'vatRule' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): OperationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): OperationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): OperationModel {
		return $this->where('id', ...$data);
	}

	public function whereHash(...$data): OperationModel {
		return $this->where('hash', ...$data);
	}

	public function whereNumber(...$data): OperationModel {
		return $this->where('number', ...$data);
	}

	public function whereFinancialYear(...$data): OperationModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereJournalCode(...$data): OperationModel {
		return $this->where('journalCode', ...$data);
	}

	public function whereAccountNumber(...$data): OperationModel {
		return $this->where('accountNumber', ...$data);
	}

	public function whereAccountLabel(...$data): OperationModel {
		return $this->where('accountLabel', ...$data);
	}

	public function whereThirdParty(...$data): OperationModel {
		return $this->where('thirdParty', ...$data);
	}

	public function whereDate(...$data): OperationModel {
		return $this->where('date', ...$data);
	}

	public function whereOccurredAt(...$data): OperationModel {
		return $this->where('occurredAt', ...$data);
	}

	public function whereDescription(...$data): OperationModel {
		return $this->where('description', ...$data);
	}

	public function whereDocument(...$data): OperationModel {
		return $this->where('document', ...$data);
	}

	public function whereDocumentDate(...$data): OperationModel {
		return $this->where('documentDate', ...$data);
	}

	public function whereAmount(...$data): OperationModel {
		return $this->where('amount', ...$data);
	}

	public function whereType(...$data): OperationModel {
		return $this->where('type', ...$data);
	}

	public function whereVatRate(...$data): OperationModel {
		return $this->where('vatRate', ...$data);
	}

	public function whereVatAccountNumber(...$data): OperationModel {
		return $this->where('vatAccountNumber', ...$data);
	}

	public function whereIsOpening(...$data): OperationModel {
		return $this->where('isOpening', ...$data);
	}

	public function whereIsWithoutProof(...$data): OperationModel {
		return $this->where('isWithoutProof', ...$data);
	}

	public function whereOperation(...$data): OperationModel {
		return $this->where('operation', ...$data);
	}

	public function wherePaymentDate(...$data): OperationModel {
		return $this->where('paymentDate', ...$data);
	}

	public function wherePaymentMethod(...$data): OperationModel {
		return $this->where('paymentMethod', ...$data);
	}

	public function whereLettering(...$data): OperationModel {
		return $this->where('lettering', ...$data);
	}

	public function whereLetteredAt(...$data): OperationModel {
		return $this->where('letteredAt', ...$data);
	}

	public function whereVatRule(...$data): OperationModel {
		return $this->where('vatRule', ...$data);
	}

	public function whereVatDeclaration(...$data): OperationModel {
		return $this->where('vatDeclaration', ...$data);
	}

	public function whereVatRectifiedAt(...$data): OperationModel {
		return $this->where('vatRectifiedAt', ...$data);
	}

	public function whereImport(...$data): OperationModel {
		return $this->where('import', ...$data);
	}

	public function whereCreatedAt(...$data): OperationModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): OperationModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereValidatedAt(...$data): OperationModel {
		return $this->where('validatedAt', ...$data);
	}

	public function whereCreatedBy(...$data): OperationModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class OperationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Operation {

		$e = new Operation();

		if(empty($id)) {
			Operation::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Operation::getSelection();
		}

		if(Operation::model()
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
			$properties = Operation::getSelection();
		}

		if($sort !== NULL) {
			Operation::model()->sort($sort);
		}

		return Operation::model()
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

	public static function getNewElement(array $properties = []): Operation {

		return new Operation($properties);

	}

	public static function create(Operation $e): void {

		Operation::model()->insert($e);

	}

	public static function update(Operation $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Operation::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Operation $e, array $properties): void {

		self::$affected = Operation::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Operation $e): void {

		$e->expects(['id']);

		self::$affected = Operation::model()->delete($e);

	}

}


class OperationPage extends \ModulePage {

	protected string $module = 'journal\Operation';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? OperationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? OperationLib::getPropertiesUpdate()
		);
	}

}
?>