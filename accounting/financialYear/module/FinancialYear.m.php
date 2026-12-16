<?php
namespace financialYear;

abstract class FinancialYearElement extends \Element {

	use \FilterElement;

	private static ?FinancialYearModel $model = NULL;

	const OPEN = 'open';
	const CLOSE = 'close';

	const MICRO_BA = 'micro-ba';
	const MICRO_ENTREPRISE = 'micro-entreprise';
	const BA_REEL_SIMPLIFIE = 'ba-reel-simplifie';
	const BA_REEL_NORMAL = 'ba-reel-normal';
	const REEL_SIMPLIFIE_GENERAL = 'reel-simplifie-general';
	const REEL_NORMAL_GENERAL = 'reel-normal-general';

	const IR = 'ir';
	const IS = 'is';

	const AGRICULTURAL = 'agricultural';
	const GENERAL = 'general';
	const ASSOCIATION = 'association';

	const REEL_NORMAL = 'reel-normal';
	const REEL_SIMPLIFIE = 'reel-simplifie';
	const SIMPLIFIE_AGRICOLE = 'simplifie-agricole';

	const MONTHLY = 'monthly';
	const QUARTERLY = 'quarterly';
	const ANNUALLY = 'annually';

	const CASH = 'cash';
	const ACCRUAL = 'accrual';

	const ACCOUNTING = 'accounting';
	const CASH_RECEIPTS = 'cash-receipts';

	const TOTAL = 'total';
	const PARTIAL = 'partial';

	const EXEMPTION = 'exemption';
	const SELF_SUPPLY = 'self-supply';

	public static function getSelection(): array {
		return FinancialYear::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): FinancialYearModel {
		if(self::$model === NULL) {
			self::$model = new FinancialYearModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('FinancialYear::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class FinancialYearModel extends \ModuleModel {

	protected string $module = 'financialYear\FinancialYear';
	protected string $package = 'financialYear';
	protected string $table = 'financialYear';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'startDate' => ['date', 'cast' => 'string'],
			'endDate' => ['date', 'cast' => 'string'],
			'status' => ['enum', [\financialYear\FinancialYear::OPEN, \financialYear\FinancialYear::CLOSE], 'cast' => 'enum'],
			'taxSystem' => ['enum', [\financialYear\FinancialYear::MICRO_BA, \financialYear\FinancialYear::MICRO_ENTREPRISE, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL, \financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL, \financialYear\FinancialYear::REEL_NORMAL_GENERAL], 'cast' => 'enum'],
			'taxSystemConfirmedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'incomeTax' => ['enum', [\financialYear\FinancialYear::IR, \financialYear\FinancialYear::IS], 'null' => TRUE, 'cast' => 'enum'],
			'ancillaryAttached' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'plan' => ['enum', [\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::GENERAL, \financialYear\FinancialYear::ASSOCIATION], 'cast' => 'enum'],
			'vatSystem' => ['enum', [\financialYear\FinancialYear::REEL_NORMAL, \financialYear\FinancialYear::REEL_SIMPLIFIE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE], 'null' => TRUE, 'cast' => 'enum'],
			'vatFrequency' => ['enum', [\financialYear\FinancialYear::MONTHLY, \financialYear\FinancialYear::QUARTERLY, \financialYear\FinancialYear::ANNUALLY], 'null' => TRUE, 'cast' => 'enum'],
			'vatOptionDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'vatOptionFinancialYear' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'accountingType' => ['enum', [\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL], 'cast' => 'enum'],
			'legalCategory' => ['int16', 'min' => 1000, 'max' => 9999, 'cast' => 'int'],
			'legalName' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'siret' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'vatNumber' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'legalStreet1' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'legalStreet2' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'legalPostcode' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'legalCity' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'legalCountry' => ['element32', 'user\Country', 'null' => TRUE, 'cast' => 'element'],
			'legalEmail' => ['email', 'null' => TRUE, 'cast' => 'string'],
			'accountingMode' => ['enum', [\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH_RECEIPTS], 'cast' => 'enum'],
			'associates' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'gaecFormat' => ['enum', [\financialYear\FinancialYear::TOTAL, \financialYear\FinancialYear::PARTIAL], 'null' => TRUE, 'cast' => 'enum'],
			'selfConsumptionVat' => ['enum', [\financialYear\FinancialYear::EXEMPTION, \financialYear\FinancialYear::SELF_SUPPLY], 'null' => TRUE, 'cast' => 'enum'],
			'openDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'hasOpeningBalance' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'allocationDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'closeDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'debtBeyondOneYear' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'startDate', 'endDate', 'status', 'taxSystem', 'taxSystemConfirmedAt', 'incomeTax', 'ancillaryAttached', 'plan', 'vatSystem', 'vatFrequency', 'vatOptionDate', 'vatOptionFinancialYear', 'accountingType', 'legalCategory', 'legalName', 'siret', 'vatNumber', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCountry', 'legalEmail', 'accountingMode', 'associates', 'gaecFormat', 'selfConsumptionVat', 'openDate', 'hasOpeningBalance', 'allocationDate', 'closeDate', 'debtBeyondOneYear', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'legalCountry' => 'user\Country',
			'createdBy' => 'user\User',
		];

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return FinancialYear::OPEN;

			case 'plan' :
				return FinancialYear::AGRICULTURAL;

			case 'hasOpeningBalance' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'taxSystem' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'incomeTax' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'plan' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'vatSystem' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'vatFrequency' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'accountingType' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'accountingMode' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'gaecFormat' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'selfConsumptionVat' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): FinancialYearModel {
		return parent::select(...$fields);
	}

	public function where(...$data): FinancialYearModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): FinancialYearModel {
		return $this->where('id', ...$data);
	}

	public function whereStartDate(...$data): FinancialYearModel {
		return $this->where('startDate', ...$data);
	}

	public function whereEndDate(...$data): FinancialYearModel {
		return $this->where('endDate', ...$data);
	}

	public function whereStatus(...$data): FinancialYearModel {
		return $this->where('status', ...$data);
	}

	public function whereTaxSystem(...$data): FinancialYearModel {
		return $this->where('taxSystem', ...$data);
	}

	public function whereTaxSystemConfirmedAt(...$data): FinancialYearModel {
		return $this->where('taxSystemConfirmedAt', ...$data);
	}

	public function whereIncomeTax(...$data): FinancialYearModel {
		return $this->where('incomeTax', ...$data);
	}

	public function whereAncillaryAttached(...$data): FinancialYearModel {
		return $this->where('ancillaryAttached', ...$data);
	}

	public function wherePlan(...$data): FinancialYearModel {
		return $this->where('plan', ...$data);
	}

	public function whereVatSystem(...$data): FinancialYearModel {
		return $this->where('vatSystem', ...$data);
	}

	public function whereVatFrequency(...$data): FinancialYearModel {
		return $this->where('vatFrequency', ...$data);
	}

	public function whereVatOptionDate(...$data): FinancialYearModel {
		return $this->where('vatOptionDate', ...$data);
	}

	public function whereVatOptionFinancialYear(...$data): FinancialYearModel {
		return $this->where('vatOptionFinancialYear', ...$data);
	}

	public function whereAccountingType(...$data): FinancialYearModel {
		return $this->where('accountingType', ...$data);
	}

	public function whereLegalCategory(...$data): FinancialYearModel {
		return $this->where('legalCategory', ...$data);
	}

	public function whereLegalName(...$data): FinancialYearModel {
		return $this->where('legalName', ...$data);
	}

	public function whereSiret(...$data): FinancialYearModel {
		return $this->where('siret', ...$data);
	}

	public function whereVatNumber(...$data): FinancialYearModel {
		return $this->where('vatNumber', ...$data);
	}

	public function whereLegalStreet1(...$data): FinancialYearModel {
		return $this->where('legalStreet1', ...$data);
	}

	public function whereLegalStreet2(...$data): FinancialYearModel {
		return $this->where('legalStreet2', ...$data);
	}

	public function whereLegalPostcode(...$data): FinancialYearModel {
		return $this->where('legalPostcode', ...$data);
	}

	public function whereLegalCity(...$data): FinancialYearModel {
		return $this->where('legalCity', ...$data);
	}

	public function whereLegalCountry(...$data): FinancialYearModel {
		return $this->where('legalCountry', ...$data);
	}

	public function whereLegalEmail(...$data): FinancialYearModel {
		return $this->where('legalEmail', ...$data);
	}

	public function whereAccountingMode(...$data): FinancialYearModel {
		return $this->where('accountingMode', ...$data);
	}

	public function whereAssociates(...$data): FinancialYearModel {
		return $this->where('associates', ...$data);
	}

	public function whereGaecFormat(...$data): FinancialYearModel {
		return $this->where('gaecFormat', ...$data);
	}

	public function whereSelfConsumptionVat(...$data): FinancialYearModel {
		return $this->where('selfConsumptionVat', ...$data);
	}

	public function whereOpenDate(...$data): FinancialYearModel {
		return $this->where('openDate', ...$data);
	}

	public function whereHasOpeningBalance(...$data): FinancialYearModel {
		return $this->where('hasOpeningBalance', ...$data);
	}

	public function whereAllocationDate(...$data): FinancialYearModel {
		return $this->where('allocationDate', ...$data);
	}

	public function whereCloseDate(...$data): FinancialYearModel {
		return $this->where('closeDate', ...$data);
	}

	public function whereDebtBeyondOneYear(...$data): FinancialYearModel {
		return $this->where('debtBeyondOneYear', ...$data);
	}

	public function whereCreatedAt(...$data): FinancialYearModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): FinancialYearModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class FinancialYearCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): FinancialYear {

		$e = new FinancialYear();

		if(empty($id)) {
			FinancialYear::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = FinancialYear::getSelection();
		}

		if(FinancialYear::model()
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
			$properties = FinancialYear::getSelection();
		}

		if($sort !== NULL) {
			FinancialYear::model()->sort($sort);
		}

		return FinancialYear::model()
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

	public static function getNewElement(array $properties = []): FinancialYear {

		return new FinancialYear($properties);

	}

	public static function create(FinancialYear $e): void {

		FinancialYear::model()->insert($e);

	}

	public static function update(FinancialYear $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = FinancialYear::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, FinancialYear $e, array $properties): void {

		self::$affected = FinancialYear::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(FinancialYear $e): void {

		$e->expects(['id']);

		self::$affected = FinancialYear::model()->delete($e);

	}

}


class FinancialYearPage extends \ModulePage {

	protected string $module = 'financialYear\FinancialYear';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? FinancialYearLib::getPropertiesCreate(),
		   $propertiesUpdate ?? FinancialYearLib::getPropertiesUpdate()
		);
	}

}
?>