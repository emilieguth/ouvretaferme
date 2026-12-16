<?php
namespace company;

abstract class DictionaryItemElement extends \Element {

	use \FilterElement;

	private static ?DictionaryItemModel $model = NULL;

	const IN = 'in';
	const OUT = 'out';

	const PENDING = 'pending';
	const CLASSIFIED = 'classified';
	const DISAGREED = 'disagreed';

	public static function getSelection(): array {
		return DictionaryItem::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DictionaryItemModel {
		if(self::$model === NULL) {
			self::$model = new DictionaryItemModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DictionaryItem::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DictionaryItemModel extends \ModuleModel {

	protected string $module = 'company\DictionaryItem';
	protected string $package = 'company';
	protected string $table = 'companyDictionaryItem';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'siren' => ['text8', 'min' => 9, 'max' => 9, 'charset' => 'ascii', 'cast' => 'string'],
			'direction' => ['enum', [\company\DictionaryItem::IN, \company\DictionaryItem::OUT], 'cast' => 'enum'],
			'itemKey' => ['text8', 'min' => 1, 'max' => 255, 'charset' => 'ascii', 'cast' => 'string'],
			'itemName' => ['text16', 'cast' => 'string'],
			'sellerName' => ['text16', 'cast' => 'string'],
			'status' => ['enum', [\company\DictionaryItem::PENDING, \company\DictionaryItem::CLASSIFIED, \company\DictionaryItem::DISAGREED], 'cast' => 'enum'],
			'ranking' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'natureShared' => ['text8', 'min' => 1, 'max' => 40, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'natureDecided' => ['text8', 'min' => 1, 'max' => 40, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'natureRemoved' => ['text8', 'min' => 1, 'max' => 40, 'charset' => 'ascii', 'null' => TRUE, 'cast' => 'string'],
			'natureRemovedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'classifiedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'siren', 'direction', 'itemKey', 'itemName', 'sellerName', 'status', 'ranking', 'natureShared', 'natureDecided', 'natureRemoved', 'natureRemovedAt', 'createdAt', 'classifiedAt'
		]);

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['status']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['siren', 'itemKey', 'direction']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return DictionaryItem::PENDING;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'direction' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'ranking' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'ranking' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): DictionaryItemModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DictionaryItemModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DictionaryItemModel {
		return $this->where('id', ...$data);
	}

	public function whereSiren(...$data): DictionaryItemModel {
		return $this->where('siren', ...$data);
	}

	public function whereDirection(...$data): DictionaryItemModel {
		return $this->where('direction', ...$data);
	}

	public function whereItemKey(...$data): DictionaryItemModel {
		return $this->where('itemKey', ...$data);
	}

	public function whereItemName(...$data): DictionaryItemModel {
		return $this->where('itemName', ...$data);
	}

	public function whereSellerName(...$data): DictionaryItemModel {
		return $this->where('sellerName', ...$data);
	}

	public function whereStatus(...$data): DictionaryItemModel {
		return $this->where('status', ...$data);
	}

	public function whereRanking(...$data): DictionaryItemModel {
		return $this->where('ranking', ...$data);
	}

	public function whereNatureShared(...$data): DictionaryItemModel {
		return $this->where('natureShared', ...$data);
	}

	public function whereNatureDecided(...$data): DictionaryItemModel {
		return $this->where('natureDecided', ...$data);
	}

	public function whereNatureRemoved(...$data): DictionaryItemModel {
		return $this->where('natureRemoved', ...$data);
	}

	public function whereNatureRemovedAt(...$data): DictionaryItemModel {
		return $this->where('natureRemovedAt', ...$data);
	}

	public function whereCreatedAt(...$data): DictionaryItemModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereClassifiedAt(...$data): DictionaryItemModel {
		return $this->where('classifiedAt', ...$data);
	}


}


abstract class DictionaryItemCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DictionaryItem {

		$e = new DictionaryItem();

		if(empty($id)) {
			DictionaryItem::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DictionaryItem::getSelection();
		}

		if(DictionaryItem::model()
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
			$properties = DictionaryItem::getSelection();
		}

		if($sort !== NULL) {
			DictionaryItem::model()->sort($sort);
		}

		return DictionaryItem::model()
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

	public static function getNewElement(array $properties = []): DictionaryItem {

		return new DictionaryItem($properties);

	}

	public static function create(DictionaryItem $e): void {

		DictionaryItem::model()->insert($e);

	}

	public static function update(DictionaryItem $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DictionaryItem::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DictionaryItem $e, array $properties): void {

		self::$affected = DictionaryItem::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DictionaryItem $e): void {

		$e->expects(['id']);

		self::$affected = DictionaryItem::model()->delete($e);

	}

}


class DictionaryItemPage extends \ModulePage {

	protected string $module = 'company\DictionaryItem';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DictionaryItemLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DictionaryItemLib::getPropertiesUpdate()
		);
	}

}
?>