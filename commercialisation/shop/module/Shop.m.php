<?php
namespace shop;

abstract class ShopElement extends \Element {

	use \FilterElement;

	private static ?ShopModel $model = NULL;

	const PRIVATE = 'private';
	const PRO = 'pro';

	const STRUCTURE = 'structure';
	const DEPARTMENT = 'department';
	const PRODUCT = 'product';

	const SALE = 'sale';
	const CUSTOMER = 'customer';

	const LINE = 'line';
	const GRID = 'grid';

	const PLUS_MINUS = 'plus-minus';
	const TEXT = 'text';

	const SHOW = 'show';
	const HIDE = 'hide';

	const NEXT = 'next';
	const ALL = 'all';

	const OPEN = 'open';
	const CLOSED = 'closed';
	const DELETED = 'deleted';

	public static function getSelection(): array {
		return Shop::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ShopModel {
		if(self::$model === NULL) {
			self::$model = new ShopModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Shop::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ShopModel extends \ModuleModel {

	protected string $module = 'shop\Shop';
	protected string $package = 'shop';
	protected string $table = 'shop';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'fqn' => ['fqn', 'unique' => TRUE, 'cast' => 'string'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'logo' => ['textFixed', 'min' => 30, 'max' => 30, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'banner' => ['textFixed', 'min' => 30, 'max' => 30, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'email' => ['email', 'null' => TRUE, 'cast' => 'string'],
			'type' => ['enum', [\shop\Shop::PRIVATE, \shop\Shop::PRO], 'cast' => 'enum'],
			'shared' => ['bool', 'cast' => 'bool'],
			'sharedGroup' => ['enum', [\shop\Shop::STRUCTURE, \shop\Shop::DEPARTMENT, \shop\Shop::PRODUCT], 'null' => TRUE, 'cast' => 'enum'],
			'sharedExport' => ['enum', [\shop\Shop::SALE, \shop\Shop::CUSTOMER], 'null' => TRUE, 'cast' => 'enum'],
			'openingFrequencySeveral' => ['bool', 'cast' => 'bool'],
			'openingDelivery' => ['editor24', 'null' => TRUE, 'cast' => 'string'],
			'hasPoint' => ['bool', 'cast' => 'bool'],
			'hasPayment' => ['bool', 'cast' => 'bool'],
			'paymentCard' => ['bool', 'cast' => 'bool'],
			'paymentTransfer' => ['bool', 'cast' => 'bool'],
			'paymentTransferHow' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'paymentOffline' => ['bool', 'cast' => 'bool'],
			'paymentOfflineHow' => ['text8', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'string'],
			'paymentWallet' => ['bool', 'cast' => 'bool'],
			'paymentMethod' => ['element32', 'payment\Method', 'null' => TRUE, 'cast' => 'element'],
			'description' => ['editor24', 'null' => TRUE, 'cast' => 'string'],
			'terms' => ['editor24', 'null' => TRUE, 'cast' => 'string'],
			'termsField' => ['bool', 'cast' => 'bool'],
			'limitCustomers' => ['json', 'cast' => 'array'],
			'limitGroups' => ['json', 'cast' => 'array'],
			'orderMin' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'shipping' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'null' => TRUE, 'cast' => 'float'],
			'shippingUntil' => ['int32', 'min' => 0, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'customColor' => ['color', 'cast' => 'string'],
			'customBackground' => ['color', 'cast' => 'string'],
			'customTitleFont' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'customFont' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'customTabs' => ['bool', 'cast' => 'bool'],
			'customDisplay' => ['enum', [\shop\Shop::LINE, \shop\Shop::GRID], 'cast' => 'enum'],
			'customDesign' => ['element32', 'shop\Design', 'cast' => 'element'],
			'embedOnly' => ['bool', 'cast' => 'bool'],
			'embedUrl' => ['url', 'null' => TRUE, 'cast' => 'string'],
			'anonymous' => ['bool', 'cast' => 'bool'],
			'approximate' => ['bool', 'cast' => 'bool'],
			'productInput' => ['enum', [\shop\Shop::PLUS_MINUS, \shop\Shop::TEXT], 'cast' => 'enum'],
			'outOfStock' => ['enum', [\shop\Shop::SHOW, \shop\Shop::HIDE], 'cast' => 'enum'],
			'datesNotOpen' => ['enum', [\shop\Shop::NEXT, \shop\Shop::ALL, \shop\Shop::HIDE], 'cast' => 'enum'],
			'accurateStock' => ['bool', 'cast' => 'bool'],
			'preserveCategory' => ['bool', 'cast' => 'bool'],
			'comment' => ['bool', 'cast' => 'bool'],
			'commentCaption' => ['text8', 'null' => TRUE, 'cast' => 'string'],
			'emailNewSale' => ['bool', 'cast' => 'bool'],
			'emailEndDate' => ['bool', 'cast' => 'bool'],
			'emailOpen' => ['bool', 'cast' => 'bool'],
			'emailOpenWeekday' => ['int8', 'min' => 1, 'max' => 7, 'null' => TRUE, 'cast' => 'int'],
			'emailOpenTime' => ['time', 'null' => TRUE, 'cast' => 'string'],
			'emailOpenAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\shop\Shop::OPEN, \shop\Shop::CLOSED, \shop\Shop::DELETED], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'name', 'fqn', 'structure', 'logo', 'banner', 'email', 'type', 'shared', 'sharedGroup', 'sharedExport', 'openingFrequencySeveral', 'openingDelivery', 'hasPoint', 'hasPayment', 'paymentCard', 'paymentTransfer', 'paymentTransferHow', 'paymentOffline', 'paymentOfflineHow', 'paymentWallet', 'paymentMethod', 'description', 'terms', 'termsField', 'limitCustomers', 'limitGroups', 'orderMin', 'shipping', 'shippingUntil', 'customColor', 'customBackground', 'customTitleFont', 'customFont', 'customTabs', 'customDisplay', 'customDesign', 'embedOnly', 'embedUrl', 'anonymous', 'approximate', 'productInput', 'outOfStock', 'datesNotOpen', 'accurateStock', 'preserveCategory', 'comment', 'commentCaption', 'emailNewSale', 'emailEndDate', 'emailOpen', 'emailOpenWeekday', 'emailOpenTime', 'emailOpenAt', 'status', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'paymentMethod' => 'payment\Method',
			'customDesign' => 'shop\Design',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure', 'name'],
			['emailOpen']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['fqn']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'openingFrequencySeveral' :
				return FALSE;

			case 'hasPoint' :
				return TRUE;

			case 'hasPayment' :
				return TRUE;

			case 'paymentCard' :
				return FALSE;

			case 'paymentTransfer' :
				return FALSE;

			case 'paymentOffline' :
				return TRUE;

			case 'paymentWallet' :
				return FALSE;

			case 'termsField' :
				return FALSE;

			case 'limitCustomers' :
				return [];

			case 'limitGroups' :
				return [];

			case 'customColor' :
				return \shop\ShopSetting::COLOR_DEFAULT;

			case 'customBackground' :
				return \shop\ShopSetting::BACKGROUND_DEFAULT;

			case 'customTabs' :
				return FALSE;

			case 'customDesign' :
				return \shop\ShopSetting::DESIGN_DEFAULT_ID;

			case 'embedOnly' :
				return FALSE;

			case 'anonymous' :
				return FALSE;

			case 'approximate' :
				return FALSE;

			case 'outOfStock' :
				return Shop::SHOW;

			case 'datesNotOpen' :
				return Shop::NEXT;

			case 'accurateStock' :
				return FALSE;

			case 'preserveCategory' :
				return TRUE;

			case 'comment' :
				return FALSE;

			case 'emailNewSale' :
				return FALSE;

			case 'emailEndDate' :
				return TRUE;

			case 'emailOpen' :
				return FALSE;

			case 'status' :
				return Shop::OPEN;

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

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'sharedGroup' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'sharedExport' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'limitCustomers' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'limitGroups' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'customDisplay' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'productInput' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'outOfStock' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'datesNotOpen' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'limitCustomers' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'limitGroups' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): ShopModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ShopModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ShopModel {
		return $this->where('id', ...$data);
	}

	public function whereName(...$data): ShopModel {
		return $this->where('name', ...$data);
	}

	public function whereFqn(...$data): ShopModel {
		return $this->where('fqn', ...$data);
	}

	public function whereStructure(...$data): ShopModel {
		return $this->where('structure', ...$data);
	}

	public function whereLogo(...$data): ShopModel {
		return $this->where('logo', ...$data);
	}

	public function whereBanner(...$data): ShopModel {
		return $this->where('banner', ...$data);
	}

	public function whereEmail(...$data): ShopModel {
		return $this->where('email', ...$data);
	}

	public function whereType(...$data): ShopModel {
		return $this->where('type', ...$data);
	}

	public function whereShared(...$data): ShopModel {
		return $this->where('shared', ...$data);
	}

	public function whereSharedGroup(...$data): ShopModel {
		return $this->where('sharedGroup', ...$data);
	}

	public function whereSharedExport(...$data): ShopModel {
		return $this->where('sharedExport', ...$data);
	}

	public function whereOpeningFrequencySeveral(...$data): ShopModel {
		return $this->where('openingFrequencySeveral', ...$data);
	}

	public function whereOpeningDelivery(...$data): ShopModel {
		return $this->where('openingDelivery', ...$data);
	}

	public function whereHasPoint(...$data): ShopModel {
		return $this->where('hasPoint', ...$data);
	}

	public function whereHasPayment(...$data): ShopModel {
		return $this->where('hasPayment', ...$data);
	}

	public function wherePaymentCard(...$data): ShopModel {
		return $this->where('paymentCard', ...$data);
	}

	public function wherePaymentTransfer(...$data): ShopModel {
		return $this->where('paymentTransfer', ...$data);
	}

	public function wherePaymentTransferHow(...$data): ShopModel {
		return $this->where('paymentTransferHow', ...$data);
	}

	public function wherePaymentOffline(...$data): ShopModel {
		return $this->where('paymentOffline', ...$data);
	}

	public function wherePaymentOfflineHow(...$data): ShopModel {
		return $this->where('paymentOfflineHow', ...$data);
	}

	public function wherePaymentWallet(...$data): ShopModel {
		return $this->where('paymentWallet', ...$data);
	}

	public function wherePaymentMethod(...$data): ShopModel {
		return $this->where('paymentMethod', ...$data);
	}

	public function whereDescription(...$data): ShopModel {
		return $this->where('description', ...$data);
	}

	public function whereTerms(...$data): ShopModel {
		return $this->where('terms', ...$data);
	}

	public function whereTermsField(...$data): ShopModel {
		return $this->where('termsField', ...$data);
	}

	public function whereLimitCustomers(...$data): ShopModel {
		return $this->where('limitCustomers', ...$data);
	}

	public function whereLimitGroups(...$data): ShopModel {
		return $this->where('limitGroups', ...$data);
	}

	public function whereOrderMin(...$data): ShopModel {
		return $this->where('orderMin', ...$data);
	}

	public function whereShipping(...$data): ShopModel {
		return $this->where('shipping', ...$data);
	}

	public function whereShippingUntil(...$data): ShopModel {
		return $this->where('shippingUntil', ...$data);
	}

	public function whereCustomColor(...$data): ShopModel {
		return $this->where('customColor', ...$data);
	}

	public function whereCustomBackground(...$data): ShopModel {
		return $this->where('customBackground', ...$data);
	}

	public function whereCustomTitleFont(...$data): ShopModel {
		return $this->where('customTitleFont', ...$data);
	}

	public function whereCustomFont(...$data): ShopModel {
		return $this->where('customFont', ...$data);
	}

	public function whereCustomTabs(...$data): ShopModel {
		return $this->where('customTabs', ...$data);
	}

	public function whereCustomDisplay(...$data): ShopModel {
		return $this->where('customDisplay', ...$data);
	}

	public function whereCustomDesign(...$data): ShopModel {
		return $this->where('customDesign', ...$data);
	}

	public function whereEmbedOnly(...$data): ShopModel {
		return $this->where('embedOnly', ...$data);
	}

	public function whereEmbedUrl(...$data): ShopModel {
		return $this->where('embedUrl', ...$data);
	}

	public function whereAnonymous(...$data): ShopModel {
		return $this->where('anonymous', ...$data);
	}

	public function whereApproximate(...$data): ShopModel {
		return $this->where('approximate', ...$data);
	}

	public function whereProductInput(...$data): ShopModel {
		return $this->where('productInput', ...$data);
	}

	public function whereOutOfStock(...$data): ShopModel {
		return $this->where('outOfStock', ...$data);
	}

	public function whereDatesNotOpen(...$data): ShopModel {
		return $this->where('datesNotOpen', ...$data);
	}

	public function whereAccurateStock(...$data): ShopModel {
		return $this->where('accurateStock', ...$data);
	}

	public function wherePreserveCategory(...$data): ShopModel {
		return $this->where('preserveCategory', ...$data);
	}

	public function whereComment(...$data): ShopModel {
		return $this->where('comment', ...$data);
	}

	public function whereCommentCaption(...$data): ShopModel {
		return $this->where('commentCaption', ...$data);
	}

	public function whereEmailNewSale(...$data): ShopModel {
		return $this->where('emailNewSale', ...$data);
	}

	public function whereEmailEndDate(...$data): ShopModel {
		return $this->where('emailEndDate', ...$data);
	}

	public function whereEmailOpen(...$data): ShopModel {
		return $this->where('emailOpen', ...$data);
	}

	public function whereEmailOpenWeekday(...$data): ShopModel {
		return $this->where('emailOpenWeekday', ...$data);
	}

	public function whereEmailOpenTime(...$data): ShopModel {
		return $this->where('emailOpenTime', ...$data);
	}

	public function whereEmailOpenAt(...$data): ShopModel {
		return $this->where('emailOpenAt', ...$data);
	}

	public function whereStatus(...$data): ShopModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): ShopModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ShopModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ShopCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Shop {

		$e = new Shop();

		if(empty($id)) {
			Shop::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Shop::getSelection();
		}

		if(Shop::model()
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
			$properties = Shop::getSelection();
		}

		if($sort !== NULL) {
			Shop::model()->sort($sort);
		}

		return Shop::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getByFqn(string $fqn, array $properties = []): Shop {

		$e = new Shop();

		if(empty($fqn)) {
			Shop::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Shop::getSelection();
		}

		if(Shop::model()
			->select($properties)
			->whereFqn($fqn)
			->get($e) === FALSE) {
				$e->setGhost($fqn);
		}

		return $e;

	}

	public static function getByFqns(array $fqns, array $properties = []): \Collection {

		if(empty($fqns)) {
			Shop::model()->reset();
			return new \Collection();
		}

		if($properties === []) {
			$properties = Shop::getSelection();
		}

		return Shop::model()
			->select($properties)
			->whereFqn('IN', $fqns)
			->getCollection(NULL, NULL, 'fqn');

	}

	public static function getCache(mixed $key, \Closure $callback): mixed {
		self::$cache[$key] ??= $callback();
		return self::$cache[$key];
	}

	public static function getAffected(): ?int {
		return self::$affected;
	}

	public static function getNewElement(array $properties = []): Shop {

		return new Shop($properties);

	}

	public static function create(Shop $e): void {

		Shop::model()->insert($e);

	}

	public static function update(Shop $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Shop::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Shop $e, array $properties): void {

		self::$affected = Shop::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Shop $e): void {

		$e->expects(['id']);

		self::$affected = Shop::model()->delete($e);

	}

}


class ShopPage extends \ModulePage {

	protected string $module = 'shop\Shop';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ShopLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ShopLib::getPropertiesUpdate()
		);
	}

}
?>