<?php
namespace vat;

abstract class DeclarationPurchaseElement extends \Element {

	use \FilterElement;

	private static ?DeclarationPurchaseModel $model = NULL;

	const VAT_DUE_DATE = 'vat-due-date';
	const VAT_DUE_DATE_CODE = 'vat-due-date-code';
	const BUSINESS_PROCESS = 'business-process';
	const LINE_NATURE = 'line-nature';
	const USER = 'user';

	public static function getSelection(): array {
		return DeclarationPurchase::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DeclarationPurchaseModel {
		if(self::$model === NULL) {
			self::$model = new DeclarationPurchaseModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DeclarationPurchase::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DeclarationPurchaseModel extends \ModuleModel {

	protected string $module = 'vat\DeclarationPurchase';
	protected string $package = 'vat';
	protected string $table = 'vatDeclarationPurchase';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'declaration' => ['element32', 'vat\Declaration', 'cast' => 'element'],
			'invoicing' => ['element32', 'invoicing\Invoicing', 'cast' => 'element'],
			'rightOrigin' => ['enum', [\vat\DeclarationPurchase::VAT_DUE_DATE, \vat\DeclarationPurchase::VAT_DUE_DATE_CODE, \vat\DeclarationPurchase::BUSINESS_PROCESS, \vat\DeclarationPurchase::LINE_NATURE, \vat\DeclarationPurchase::USER], 'cast' => 'enum'],
			'rightDate' => ['date', 'cast' => 'string'],
			'caughtUp' => ['bool', 'cast' => 'bool'],
			'amountExcludingVat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'vat' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'vatAsset' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'vatAccrued' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'declaration', 'invoicing', 'rightOrigin', 'rightDate', 'caughtUp', 'amountExcludingVat', 'vat', 'vatAsset', 'vatAccrued', 'hash', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'declaration' => 'vat\Declaration',
			'invoicing' => 'invoicing\Invoicing',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['invoicing']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['declaration', 'invoicing']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'caughtUp' :
				return FALSE;

			case 'vatAsset' :
				return 0;

			case 'vatAccrued' :
				return 0;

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

			case 'rightOrigin' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): DeclarationPurchaseModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DeclarationPurchaseModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DeclarationPurchaseModel {
		return $this->where('id', ...$data);
	}

	public function whereDeclaration(...$data): DeclarationPurchaseModel {
		return $this->where('declaration', ...$data);
	}

	public function whereInvoicing(...$data): DeclarationPurchaseModel {
		return $this->where('invoicing', ...$data);
	}

	public function whereRightOrigin(...$data): DeclarationPurchaseModel {
		return $this->where('rightOrigin', ...$data);
	}

	public function whereRightDate(...$data): DeclarationPurchaseModel {
		return $this->where('rightDate', ...$data);
	}

	public function whereCaughtUp(...$data): DeclarationPurchaseModel {
		return $this->where('caughtUp', ...$data);
	}

	public function whereAmountExcludingVat(...$data): DeclarationPurchaseModel {
		return $this->where('amountExcludingVat', ...$data);
	}

	public function whereVat(...$data): DeclarationPurchaseModel {
		return $this->where('vat', ...$data);
	}

	public function whereVatAsset(...$data): DeclarationPurchaseModel {
		return $this->where('vatAsset', ...$data);
	}

	public function whereVatAccrued(...$data): DeclarationPurchaseModel {
		return $this->where('vatAccrued', ...$data);
	}

	public function whereHash(...$data): DeclarationPurchaseModel {
		return $this->where('hash', ...$data);
	}

	public function whereCreatedAt(...$data): DeclarationPurchaseModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): DeclarationPurchaseModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class DeclarationPurchaseCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DeclarationPurchase {

		$e = new DeclarationPurchase();

		if(empty($id)) {
			DeclarationPurchase::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DeclarationPurchase::getSelection();
		}

		if(DeclarationPurchase::model()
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
			$properties = DeclarationPurchase::getSelection();
		}

		if($sort !== NULL) {
			DeclarationPurchase::model()->sort($sort);
		}

		return DeclarationPurchase::model()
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

	public static function getNewElement(array $properties = []): DeclarationPurchase {

		return new DeclarationPurchase($properties);

	}

	public static function create(DeclarationPurchase $e): void {

		DeclarationPurchase::model()->insert($e);

	}

	public static function update(DeclarationPurchase $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DeclarationPurchase::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DeclarationPurchase $e, array $properties): void {

		self::$affected = DeclarationPurchase::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DeclarationPurchase $e): void {

		$e->expects(['id']);

		self::$affected = DeclarationPurchase::model()->delete($e);

	}

}


class DeclarationPurchasePage extends \ModulePage {

	protected string $module = 'vat\DeclarationPurchase';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DeclarationPurchaseLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DeclarationPurchaseLib::getPropertiesUpdate()
		);
	}

}
?>