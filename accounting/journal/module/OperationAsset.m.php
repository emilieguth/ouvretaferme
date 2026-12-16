<?php
namespace journal;

abstract class OperationAssetElement extends \Element {

	use \FilterElement;

	private static ?OperationAssetModel $model = NULL;

	const ADD = 'add';
	const MATCH = 'match';
	const AMORTIZATION = 'amortization';
	const DISPOSAL = 'disposal';
	const SETTLEMENT = 'settlement';

	public static function getSelection(): array {
		return OperationAsset::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): OperationAssetModel {
		if(self::$model === NULL) {
			self::$model = new OperationAssetModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('OperationAsset::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class OperationAssetModel extends \ModuleModel {

	protected string $module = 'journal\OperationAsset';
	protected string $package = 'journal';
	protected string $table = 'journalOperationAsset';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'operation' => ['element32', 'journal\Operation', 'cast' => 'element'],
			'asset' => ['element32', 'asset\Asset', 'cast' => 'element'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'mode' => ['enum', [\journal\OperationAsset::ADD, \journal\OperationAsset::MATCH, \journal\OperationAsset::AMORTIZATION, \journal\OperationAsset::DISPOSAL, \journal\OperationAsset::SETTLEMENT], 'cast' => 'enum'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'operation', 'asset', 'amount', 'mode'
		]);

		$this->propertiesToModule += [
			'operation' => 'journal\Operation',
			'asset' => 'asset\Asset',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['asset']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['operation', 'asset']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'mode' :
				return OperationAsset::ADD;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'mode' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): OperationAssetModel {
		return parent::select(...$fields);
	}

	public function where(...$data): OperationAssetModel {
		return parent::where(...$data);
	}

	public function whereOperation(...$data): OperationAssetModel {
		return $this->where('operation', ...$data);
	}

	public function whereAsset(...$data): OperationAssetModel {
		return $this->where('asset', ...$data);
	}

	public function whereAmount(...$data): OperationAssetModel {
		return $this->where('amount', ...$data);
	}

	public function whereMode(...$data): OperationAssetModel {
		return $this->where('mode', ...$data);
	}


}


abstract class OperationAssetCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): OperationAsset {

		$e = new OperationAsset();

		if(empty($id)) {
			OperationAsset::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = OperationAsset::getSelection();
		}

		if(OperationAsset::model()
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
			$properties = OperationAsset::getSelection();
		}

		if($sort !== NULL) {
			OperationAsset::model()->sort($sort);
		}

		return OperationAsset::model()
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

	public static function getNewElement(array $properties = []): OperationAsset {

		return new OperationAsset($properties);

	}

	public static function create(OperationAsset $e): void {

		OperationAsset::model()->insert($e);

	}

	public static function update(OperationAsset $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = OperationAsset::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, OperationAsset $e, array $properties): void {

		self::$affected = OperationAsset::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(OperationAsset $e): void {

		$e->expects(['id']);

		self::$affected = OperationAsset::model()->delete($e);

	}

}


class OperationAssetPage extends \ModulePage {

	protected string $module = 'journal\OperationAsset';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? OperationAssetLib::getPropertiesCreate(),
		   $propertiesUpdate ?? OperationAssetLib::getPropertiesUpdate()
		);
	}

}
?>