<?php
namespace quotation;

abstract class PauseElement extends \Element {

	use \FilterElement;

	private static ?PauseModel $model = NULL;

	public static function getSelection(): array {
		return Pause::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PauseModel {
		if(self::$model === NULL) {
			self::$model = new PauseModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Pause::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PauseModel extends \ModuleModel {

	protected string $module = 'quotation\Pause';
	protected string $package = 'quotation';
	protected string $table = 'quotationPause';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'quotation' => ['element32', 'quotation\Quotation', 'cast' => 'element'],
			'startsAt' => ['date', 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'quotation', 'startsAt', 'createdAt', 'createdBy'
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

	public function select(...$fields): PauseModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PauseModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): PauseModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): PauseModel {
		return $this->where('structure', ...$data);
	}

	public function whereQuotation(...$data): PauseModel {
		return $this->where('quotation', ...$data);
	}

	public function whereStartsAt(...$data): PauseModel {
		return $this->where('startsAt', ...$data);
	}

	public function whereCreatedAt(...$data): PauseModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): PauseModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class PauseCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Pause {

		$e = new Pause();

		if(empty($id)) {
			Pause::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Pause::getSelection();
		}

		if(Pause::model()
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
			$properties = Pause::getSelection();
		}

		if($sort !== NULL) {
			Pause::model()->sort($sort);
		}

		return Pause::model()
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

	public static function getNewElement(array $properties = []): Pause {

		return new Pause($properties);

	}

	public static function create(Pause $e): void {

		Pause::model()->insert($e);

	}

	public static function update(Pause $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Pause::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Pause $e, array $properties): void {

		self::$affected = Pause::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Pause $e): void {

		$e->expects(['id']);

		self::$affected = Pause::model()->delete($e);

	}

}


class PausePage extends \ModulePage {

	protected string $module = 'quotation\Pause';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PauseLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PauseLib::getPropertiesUpdate()
		);
	}

}
?>