<?php
namespace quotation;

abstract class TrackingElement extends \Element {

	use \FilterElement;

	private static ?TrackingModel $model = NULL;

	public static function getSelection(): array {
		return Tracking::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): TrackingModel {
		if(self::$model === NULL) {
			self::$model = new TrackingModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Tracking::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class TrackingModel extends \ModuleModel {

	protected string $module = 'quotation\Tracking';
	protected string $package = 'quotation';
	protected string $table = 'quotationTracking';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'quotation' => ['element32', 'quotation\Quotation', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'quotation', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'quotation' => 'quotation\Quotation',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['quotation']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['structure', 'quotation']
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

	public function select(...$fields): TrackingModel {
		return parent::select(...$fields);
	}

	public function where(...$data): TrackingModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): TrackingModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): TrackingModel {
		return $this->where('structure', ...$data);
	}

	public function whereQuotation(...$data): TrackingModel {
		return $this->where('quotation', ...$data);
	}

	public function whereCreatedAt(...$data): TrackingModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): TrackingModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class TrackingCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Tracking {

		$e = new Tracking();

		if(empty($id)) {
			Tracking::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Tracking::getSelection();
		}

		if(Tracking::model()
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
			$properties = Tracking::getSelection();
		}

		if($sort !== NULL) {
			Tracking::model()->sort($sort);
		}

		return Tracking::model()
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

	public static function getNewElement(array $properties = []): Tracking {

		return new Tracking($properties);

	}

	public static function create(Tracking $e): void {

		Tracking::model()->insert($e);

	}

	public static function update(Tracking $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Tracking::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Tracking $e, array $properties): void {

		self::$affected = Tracking::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Tracking $e): void {

		$e->expects(['id']);

		self::$affected = Tracking::model()->delete($e);

	}

}


class TrackingPage extends \ModulePage {

	protected string $module = 'quotation\Tracking';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? TrackingLib::getPropertiesCreate(),
		   $propertiesUpdate ?? TrackingLib::getPropertiesUpdate()
		);
	}

}
?>