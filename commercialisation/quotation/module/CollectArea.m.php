<?php
namespace quotation;

abstract class CollectAreaElement extends \Element {

	use \FilterElement;

	private static ?CollectAreaModel $model = NULL;

	public static function getSelection(): array {
		return CollectArea::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CollectAreaModel {
		if(self::$model === NULL) {
			self::$model = new CollectAreaModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CollectArea::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CollectAreaModel extends \ModuleModel {

	protected string $module = 'quotation\CollectArea';
	protected string $package = 'quotation';
	protected string $table = 'quotationCollectArea';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'collect' => ['element32', 'quotation\Collect', 'cast' => 'element'],
			'outside' => ['bool', 'cast' => 'bool'],
			'area' => ['text8', 'min' => 2, 'max' => 12, 'collate' => 'general', 'cast' => 'string'],
			'respondents' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'respondentsPrivate' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'respondentsPro' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'collect', 'outside', 'area', 'respondents', 'respondentsPrivate', 'respondentsPro', 'createdAt'
		]);

		$this->propertiesToModule += [
			'collect' => 'quotation\Collect',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['collect', 'outside', 'area']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'outside' :
				return FALSE;

			case 'respondents' :
				return 0;

			case 'respondentsPrivate' :
				return 0;

			case 'respondentsPro' :
				return 0;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): CollectAreaModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CollectAreaModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CollectAreaModel {
		return $this->where('id', ...$data);
	}

	public function whereCollect(...$data): CollectAreaModel {
		return $this->where('collect', ...$data);
	}

	public function whereOutside(...$data): CollectAreaModel {
		return $this->where('outside', ...$data);
	}

	public function whereArea(...$data): CollectAreaModel {
		return $this->where('area', ...$data);
	}

	public function whereRespondents(...$data): CollectAreaModel {
		return $this->where('respondents', ...$data);
	}

	public function whereRespondentsPrivate(...$data): CollectAreaModel {
		return $this->where('respondentsPrivate', ...$data);
	}

	public function whereRespondentsPro(...$data): CollectAreaModel {
		return $this->where('respondentsPro', ...$data);
	}

	public function whereCreatedAt(...$data): CollectAreaModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class CollectAreaCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CollectArea {

		$e = new CollectArea();

		if(empty($id)) {
			CollectArea::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CollectArea::getSelection();
		}

		if(CollectArea::model()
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
			$properties = CollectArea::getSelection();
		}

		if($sort !== NULL) {
			CollectArea::model()->sort($sort);
		}

		return CollectArea::model()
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

	public static function getNewElement(array $properties = []): CollectArea {

		return new CollectArea($properties);

	}

	public static function create(CollectArea $e): void {

		CollectArea::model()->insert($e);

	}

	public static function update(CollectArea $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CollectArea::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CollectArea $e, array $properties): void {

		self::$affected = CollectArea::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CollectArea $e): void {

		$e->expects(['id']);

		self::$affected = CollectArea::model()->delete($e);

	}

}


class CollectAreaPage extends \ModulePage {

	protected string $module = 'quotation\CollectArea';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CollectAreaLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CollectAreaLib::getPropertiesUpdate()
		);
	}

}
?>