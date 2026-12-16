<?php
namespace proof;

abstract class AssetElement extends \Element {

	use \FilterElement;

	private static ?AssetModel $model = NULL;

	public static function getSelection(): array {
		return Asset::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AssetModel {
		if(self::$model === NULL) {
			self::$model = new AssetModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Asset::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AssetModel extends \ModuleModel {

	protected string $module = 'proof\Asset';
	protected string $package = 'proof';
	protected string $table = 'proofAsset';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'proof' => ['element32', 'proof\Proof', 'cast' => 'element'],
			'asset' => ['element32', 'asset\Asset', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'proof', 'asset', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'proof' => 'proof\Proof',
			'asset' => 'asset\Asset',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['asset']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['proof', 'asset']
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

	public function select(...$fields): AssetModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AssetModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AssetModel {
		return $this->where('id', ...$data);
	}

	public function whereProof(...$data): AssetModel {
		return $this->where('proof', ...$data);
	}

	public function whereAsset(...$data): AssetModel {
		return $this->where('asset', ...$data);
	}

	public function whereCreatedAt(...$data): AssetModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): AssetModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class AssetCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Asset {

		$e = new Asset();

		if(empty($id)) {
			Asset::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Asset::getSelection();
		}

		if(Asset::model()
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
			$properties = Asset::getSelection();
		}

		if($sort !== NULL) {
			Asset::model()->sort($sort);
		}

		return Asset::model()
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

	public static function getNewElement(array $properties = []): Asset {

		return new Asset($properties);

	}

	public static function create(Asset $e): void {

		Asset::model()->insert($e);

	}

	public static function update(Asset $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Asset::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Asset $e, array $properties): void {

		self::$affected = Asset::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Asset $e): void {

		$e->expects(['id']);

		self::$affected = Asset::model()->delete($e);

	}

}


class AssetPage extends \ModulePage {

	protected string $module = 'proof\Asset';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AssetLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AssetLib::getPropertiesUpdate()
		);
	}

}
?>