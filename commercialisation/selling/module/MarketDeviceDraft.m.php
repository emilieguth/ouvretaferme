<?php
namespace selling;

abstract class MarketDeviceDraftElement extends \Element {

	use \FilterElement;

	private static ?MarketDeviceDraftModel $model = NULL;

	const OPEN = 'open';
	const TRANSFERRED = 'transferred';

	public static function getSelection(): array {
		return MarketDeviceDraft::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): MarketDeviceDraftModel {
		if(self::$model === NULL) {
			self::$model = new MarketDeviceDraftModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('MarketDeviceDraft::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class MarketDeviceDraftModel extends \ModuleModel {

	protected string $module = 'selling\MarketDeviceDraft';
	protected string $package = 'selling';
	protected string $table = 'sellingMarketDeviceDraft';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'market' => ['element32', 'selling\Sale', 'cast' => 'element'],
			'marketDevice' => ['element32', 'selling\MarketDevice', 'cast' => 'element'],
			'draft' => ['int64', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'revision' => ['int32', 'min' => 1, 'max' => NULL, 'cast' => 'int'],
			'status' => ['enum', [\selling\MarketDeviceDraft::OPEN, \selling\MarketDeviceDraft::TRANSFERRED], 'cast' => 'enum'],
			'startedAt' => ['datetime', 'cast' => 'string'],
			'customer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'total' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => -999999.99, 'max' => 999999.99, 'cast' => 'float'],
			'content' => ['json', 'cast' => 'array'],
			'transferredFrom' => ['element32', 'selling\MarketDevice', 'null' => TRUE, 'cast' => 'element'],
			'transferredDraft' => ['int64', 'min' => 1, 'max' => NULL, 'null' => TRUE, 'cast' => 'int'],
			'transferredAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'market', 'marketDevice', 'draft', 'revision', 'status', 'startedAt', 'customer', 'total', 'content', 'transferredFrom', 'transferredDraft', 'transferredAt', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'market' => 'selling\Sale',
			'marketDevice' => 'selling\MarketDevice',
			'customer' => 'selling\Customer',
			'transferredFrom' => 'selling\MarketDevice',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['market'],
			['transferredFrom', 'transferredDraft']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['marketDevice', 'draft']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return MarketDeviceDraft::OPEN;

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'content' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'content' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): MarketDeviceDraftModel {
		return parent::select(...$fields);
	}

	public function where(...$data): MarketDeviceDraftModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): MarketDeviceDraftModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): MarketDeviceDraftModel {
		return $this->where('structure', ...$data);
	}

	public function whereMarket(...$data): MarketDeviceDraftModel {
		return $this->where('market', ...$data);
	}

	public function whereMarketDevice(...$data): MarketDeviceDraftModel {
		return $this->where('marketDevice', ...$data);
	}

	public function whereDraft(...$data): MarketDeviceDraftModel {
		return $this->where('draft', ...$data);
	}

	public function whereRevision(...$data): MarketDeviceDraftModel {
		return $this->where('revision', ...$data);
	}

	public function whereStatus(...$data): MarketDeviceDraftModel {
		return $this->where('status', ...$data);
	}

	public function whereStartedAt(...$data): MarketDeviceDraftModel {
		return $this->where('startedAt', ...$data);
	}

	public function whereCustomer(...$data): MarketDeviceDraftModel {
		return $this->where('customer', ...$data);
	}

	public function whereTotal(...$data): MarketDeviceDraftModel {
		return $this->where('total', ...$data);
	}

	public function whereContent(...$data): MarketDeviceDraftModel {
		return $this->where('content', ...$data);
	}

	public function whereTransferredFrom(...$data): MarketDeviceDraftModel {
		return $this->where('transferredFrom', ...$data);
	}

	public function whereTransferredDraft(...$data): MarketDeviceDraftModel {
		return $this->where('transferredDraft', ...$data);
	}

	public function whereTransferredAt(...$data): MarketDeviceDraftModel {
		return $this->where('transferredAt', ...$data);
	}

	public function whereUpdatedAt(...$data): MarketDeviceDraftModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class MarketDeviceDraftCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): MarketDeviceDraft {

		$e = new MarketDeviceDraft();

		if(empty($id)) {
			MarketDeviceDraft::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = MarketDeviceDraft::getSelection();
		}

		if(MarketDeviceDraft::model()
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
			$properties = MarketDeviceDraft::getSelection();
		}

		if($sort !== NULL) {
			MarketDeviceDraft::model()->sort($sort);
		}

		return MarketDeviceDraft::model()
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

	public static function getNewElement(array $properties = []): MarketDeviceDraft {

		return new MarketDeviceDraft($properties);

	}

	public static function create(MarketDeviceDraft $e): void {

		MarketDeviceDraft::model()->insert($e);

	}

	public static function update(MarketDeviceDraft $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = MarketDeviceDraft::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, MarketDeviceDraft $e, array $properties): void {

		self::$affected = MarketDeviceDraft::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(MarketDeviceDraft $e): void {

		$e->expects(['id']);

		self::$affected = MarketDeviceDraft::model()->delete($e);

	}

}


class MarketDeviceDraftPage extends \ModulePage {

	protected string $module = 'selling\MarketDeviceDraft';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? MarketDeviceDraftLib::getPropertiesCreate(),
		   $propertiesUpdate ?? MarketDeviceDraftLib::getPropertiesUpdate()
		);
	}

}
?>