<?php
namespace asset;

abstract class AncillaryElement extends \Element {

	use \FilterElement;

	private static ?AncillaryModel $model = NULL;

	const COMMERCIAL_SALES = 'commercial-sales';
	const COMMERCIAL_FURNISHED = 'commercial-furnished';
	const COMMERCIAL_FURNISHED_CLASSIFIED = 'commercial-furnished-classified';
	const COMMERCIAL_SERVICES = 'commercial-services';
	const NON_COMMERCIAL = 'non-commercial';

	public static function getSelection(): array {
		return Ancillary::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AncillaryModel {
		if(self::$model === NULL) {
			self::$model = new AncillaryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Ancillary::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AncillaryModel extends \ModuleModel {

	protected string $module = 'asset\Ancillary';
	protected string $package = 'asset';
	protected string $table = 'assetAncillary';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'asset' => ['element32', 'asset\Asset', 'cast' => 'element'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'incomeCategory' => ['enum', [\asset\Ancillary::COMMERCIAL_SALES, \asset\Ancillary::COMMERCIAL_FURNISHED, \asset\Ancillary::COMMERCIAL_FURNISHED_CLASSIFIED, \asset\Ancillary::COMMERCIAL_SERVICES, \asset\Ancillary::NON_COMMERCIAL], 'cast' => 'enum'],
			'partPercent' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0.01, 'max' => 100, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'asset', 'financialYear', 'incomeCategory', 'partPercent', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'asset' => 'asset\Asset',
			'financialYear' => 'financialYear\FinancialYear',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['asset']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['financialYear', 'asset']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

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

			case 'incomeCategory' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): AncillaryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AncillaryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AncillaryModel {
		return $this->where('id', ...$data);
	}

	public function whereAsset(...$data): AncillaryModel {
		return $this->where('asset', ...$data);
	}

	public function whereFinancialYear(...$data): AncillaryModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereIncomeCategory(...$data): AncillaryModel {
		return $this->where('incomeCategory', ...$data);
	}

	public function wherePartPercent(...$data): AncillaryModel {
		return $this->where('partPercent', ...$data);
	}

	public function whereCreatedAt(...$data): AncillaryModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): AncillaryModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class AncillaryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Ancillary {

		$e = new Ancillary();

		if(empty($id)) {
			Ancillary::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Ancillary::getSelection();
		}

		if(Ancillary::model()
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
			$properties = Ancillary::getSelection();
		}

		if($sort !== NULL) {
			Ancillary::model()->sort($sort);
		}

		return Ancillary::model()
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

	public static function getNewElement(array $properties = []): Ancillary {

		return new Ancillary($properties);

	}

	public static function create(Ancillary $e): void {

		Ancillary::model()->insert($e);

	}

	public static function update(Ancillary $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Ancillary::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Ancillary $e, array $properties): void {

		self::$affected = Ancillary::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Ancillary $e): void {

		$e->expects(['id']);

		self::$affected = Ancillary::model()->delete($e);

	}

}


class AncillaryPage extends \ModulePage {

	protected string $module = 'asset\Ancillary';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AncillaryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AncillaryLib::getPropertiesUpdate()
		);
	}

}
?>