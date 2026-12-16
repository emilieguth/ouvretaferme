<?php
namespace amap;

abstract class ConfigurationElement extends \Element {

	use \FilterElement;

	private static ?ConfigurationModel $model = NULL;

	const MONDAY = 'monday';
	const TUESDAY = 'tuesday';
	const WEDNESDAY = 'wednesday';
	const THURSDAY = 'thursday';
	const FRIDAY = 'friday';
	const SATURDAY = 'saturday';
	const SUNDAY = 'sunday';

	const ANNIVERSARY = 'anniversary';
	const FIXED_DATE = 'fixed-date';

	const MEMBER = 'member';
	const HOUSEHOLD = 'household';

	const ACCEPTED = 'accepted';
	const DISTRIBUTION = 'distribution';

	const FREE = 'free';
	const OFFICE = 'office';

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

	protected string $module = 'amap\Configuration';
	protected string $package = 'amap';
	protected string $table = 'amapConfiguration';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'amap' => ['element32', 'structure\Structure', 'unique' => TRUE, 'cast' => 'element'],
			'day' => ['enum', [\amap\Configuration::MONDAY, \amap\Configuration::TUESDAY, \amap\Configuration::WEDNESDAY, \amap\Configuration::THURSDAY, \amap\Configuration::FRIDAY, \amap\Configuration::SATURDAY, \amap\Configuration::SUNDAY], 'null' => TRUE, 'cast' => 'enum'],
			'pointDefault' => ['element32', 'shop\Point', 'null' => TRUE, 'cast' => 'element'],
			'orderStartDays' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'orderStartTime' => ['time', 'null' => TRUE, 'cast' => 'string'],
			'orderEndDays' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'orderEndTime' => ['time', 'null' => TRUE, 'cast' => 'string'],
			'membershipRenewAt' => ['enum', [\amap\Configuration::ANNIVERSARY, \amap\Configuration::FIXED_DATE], 'cast' => 'enum'],
			'membershipRenewDate' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'membershipPer' => ['enum', [\amap\Configuration::MEMBER, \amap\Configuration::HOUSEHOLD], 'cast' => 'enum'],
			'membershipPaidOn' => ['enum', [\amap\Configuration::ACCEPTED, \amap\Configuration::DISTRIBUTION], 'cast' => 'enum'],
			'membershipMethods' => ['json', 'cast' => 'array'],
			'membershipCheckOrder' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'membershipIban' => ['text8', 'min' => 15, 'max' => 34, 'null' => TRUE, 'cast' => 'string'],
			'membershipTransferLabel' => ['text8', 'min' => 1, 'max' => 60, 'null' => TRUE, 'cast' => 'string'],
			'membershipProduct' => ['element32', 'product\Product', 'cast' => 'element'],
			'formFields' => ['json', 'cast' => 'array'],
			'charter' => ['editor24', 'null' => TRUE, 'cast' => 'string'],
			'charterFile' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'formPayment' => ['bool', 'cast' => 'bool'],
			'formValidation' => ['bool', 'cast' => 'bool'],
			'formCapacity' => ['int16', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'formConfirmDays' => ['int8', 'min' => 1, 'max' => 30, 'cast' => 'int'],
			'formWelcome' => ['editor16', 'min' => 1, 'max' => 2048, 'null' => TRUE, 'cast' => 'string'],
			'dutyMode' => ['enum', [\amap\Configuration::FREE, \amap\Configuration::OFFICE], 'cast' => 'enum'],
			'dutySignupDays' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'dutyRemindDays' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'dutyAlertDays' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'duties' => ['json', 'cast' => 'array'],
			'dutiesRequired' => ['int8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'emailMembership' => ['bool', 'cast' => 'bool'],
			'emailMembershipDays' => ['int8', 'min' => 1, 'max' => 30, 'cast' => 'int'],
			'emailForm' => ['bool', 'cast' => 'bool'],
			'remindDistributionDays' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'remindPaymentDays' => ['int8', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'features' => ['json', 'cast' => 'array'],
			'featuresDefaultAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'startPostponed' => ['json', 'cast' => 'array'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'amap', 'day', 'pointDefault', 'orderStartDays', 'orderStartTime', 'orderEndDays', 'orderEndTime', 'membershipRenewAt', 'membershipRenewDate', 'membershipPer', 'membershipPaidOn', 'membershipMethods', 'membershipCheckOrder', 'membershipIban', 'membershipTransferLabel', 'membershipProduct', 'formFields', 'charter', 'charterFile', 'formPayment', 'formValidation', 'formCapacity', 'formConfirmDays', 'formWelcome', 'dutyMode', 'dutySignupDays', 'dutyRemindDays', 'dutyAlertDays', 'duties', 'dutiesRequired', 'emailMembership', 'emailMembershipDays', 'emailForm', 'remindDistributionDays', 'remindPaymentDays', 'features', 'featuresDefaultAt', 'startPostponed'
		]);

		$this->propertiesToModule += [
			'amap' => 'structure\Structure',
			'pointDefault' => 'shop\Point',
			'membershipProduct' => 'product\Product',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['amap']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'membershipRenewAt' :
				return Configuration::ANNIVERSARY;

			case 'membershipPer' :
				return Configuration::MEMBER;

			case 'membershipPaidOn' :
				return Configuration::DISTRIBUTION;

			case 'membershipMethods' :
				return [];

			case 'formFields' :
				return [];

			case 'formPayment' :
				return FALSE;

			case 'formValidation' :
				return TRUE;

			case 'formConfirmDays' :
				return 7;

			case 'dutyMode' :
				return Configuration::FREE;

			case 'duties' :
				return [];

			case 'emailMembership' :
				return TRUE;

			case 'emailMembershipDays' :
				return 30;

			case 'emailForm' :
				return FALSE;

			case 'features' :
				return [];

			case 'startPostponed' :
				return [];

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'day' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'membershipRenewAt' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'membershipPer' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'membershipPaidOn' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'membershipMethods' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'formFields' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'dutyMode' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'duties' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'features' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'startPostponed' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'membershipMethods' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'formFields' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'duties' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'features' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'startPostponed' :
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

	public function whereAmap(...$data): ConfigurationModel {
		return $this->where('amap', ...$data);
	}

	public function whereDay(...$data): ConfigurationModel {
		return $this->where('day', ...$data);
	}

	public function wherePointDefault(...$data): ConfigurationModel {
		return $this->where('pointDefault', ...$data);
	}

	public function whereOrderStartDays(...$data): ConfigurationModel {
		return $this->where('orderStartDays', ...$data);
	}

	public function whereOrderStartTime(...$data): ConfigurationModel {
		return $this->where('orderStartTime', ...$data);
	}

	public function whereOrderEndDays(...$data): ConfigurationModel {
		return $this->where('orderEndDays', ...$data);
	}

	public function whereOrderEndTime(...$data): ConfigurationModel {
		return $this->where('orderEndTime', ...$data);
	}

	public function whereMembershipRenewAt(...$data): ConfigurationModel {
		return $this->where('membershipRenewAt', ...$data);
	}

	public function whereMembershipRenewDate(...$data): ConfigurationModel {
		return $this->where('membershipRenewDate', ...$data);
	}

	public function whereMembershipPer(...$data): ConfigurationModel {
		return $this->where('membershipPer', ...$data);
	}

	public function whereMembershipPaidOn(...$data): ConfigurationModel {
		return $this->where('membershipPaidOn', ...$data);
	}

	public function whereMembershipMethods(...$data): ConfigurationModel {
		return $this->where('membershipMethods', ...$data);
	}

	public function whereMembershipCheckOrder(...$data): ConfigurationModel {
		return $this->where('membershipCheckOrder', ...$data);
	}

	public function whereMembershipIban(...$data): ConfigurationModel {
		return $this->where('membershipIban', ...$data);
	}

	public function whereMembershipTransferLabel(...$data): ConfigurationModel {
		return $this->where('membershipTransferLabel', ...$data);
	}

	public function whereMembershipProduct(...$data): ConfigurationModel {
		return $this->where('membershipProduct', ...$data);
	}

	public function whereFormFields(...$data): ConfigurationModel {
		return $this->where('formFields', ...$data);
	}

	public function whereCharter(...$data): ConfigurationModel {
		return $this->where('charter', ...$data);
	}

	public function whereCharterFile(...$data): ConfigurationModel {
		return $this->where('charterFile', ...$data);
	}

	public function whereFormPayment(...$data): ConfigurationModel {
		return $this->where('formPayment', ...$data);
	}

	public function whereFormValidation(...$data): ConfigurationModel {
		return $this->where('formValidation', ...$data);
	}

	public function whereFormCapacity(...$data): ConfigurationModel {
		return $this->where('formCapacity', ...$data);
	}

	public function whereFormConfirmDays(...$data): ConfigurationModel {
		return $this->where('formConfirmDays', ...$data);
	}

	public function whereFormWelcome(...$data): ConfigurationModel {
		return $this->where('formWelcome', ...$data);
	}

	public function whereDutyMode(...$data): ConfigurationModel {
		return $this->where('dutyMode', ...$data);
	}

	public function whereDutySignupDays(...$data): ConfigurationModel {
		return $this->where('dutySignupDays', ...$data);
	}

	public function whereDutyRemindDays(...$data): ConfigurationModel {
		return $this->where('dutyRemindDays', ...$data);
	}

	public function whereDutyAlertDays(...$data): ConfigurationModel {
		return $this->where('dutyAlertDays', ...$data);
	}

	public function whereDuties(...$data): ConfigurationModel {
		return $this->where('duties', ...$data);
	}

	public function whereDutiesRequired(...$data): ConfigurationModel {
		return $this->where('dutiesRequired', ...$data);
	}

	public function whereEmailMembership(...$data): ConfigurationModel {
		return $this->where('emailMembership', ...$data);
	}

	public function whereEmailMembershipDays(...$data): ConfigurationModel {
		return $this->where('emailMembershipDays', ...$data);
	}

	public function whereEmailForm(...$data): ConfigurationModel {
		return $this->where('emailForm', ...$data);
	}

	public function whereRemindDistributionDays(...$data): ConfigurationModel {
		return $this->where('remindDistributionDays', ...$data);
	}

	public function whereRemindPaymentDays(...$data): ConfigurationModel {
		return $this->where('remindPaymentDays', ...$data);
	}

	public function whereFeatures(...$data): ConfigurationModel {
		return $this->where('features', ...$data);
	}

	public function whereFeaturesDefaultAt(...$data): ConfigurationModel {
		return $this->where('featuresDefaultAt', ...$data);
	}

	public function whereStartPostponed(...$data): ConfigurationModel {
		return $this->where('startPostponed', ...$data);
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

	protected string $module = 'amap\Configuration';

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