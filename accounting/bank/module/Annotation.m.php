<?php
namespace bank;

abstract class AnnotationElement extends \Element {

	use \FilterElement;

	private static ?AnnotationModel $model = NULL;

	public static function getSelection(): array {
		return Annotation::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AnnotationModel {
		if(self::$model === NULL) {
			self::$model = new AnnotationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Annotation::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AnnotationModel extends \ModuleModel {

	protected string $module = 'bank\Annotation';
	protected string $package = 'bank';
	protected string $table = 'bankAnnotation';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'cashflow' => ['element32', 'bank\Cashflow', 'cast' => 'element'],
			'text' => ['text16', 'min' => 1, 'max' => 1000, 'collate' => 'general', 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
			'updatedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'cashflow', 'text', 'createdAt', 'createdBy', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'cashflow' => 'bank\Cashflow',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['cashflow']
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

	public function select(...$fields): AnnotationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AnnotationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AnnotationModel {
		return $this->where('id', ...$data);
	}

	public function whereCashflow(...$data): AnnotationModel {
		return $this->where('cashflow', ...$data);
	}

	public function whereText(...$data): AnnotationModel {
		return $this->where('text', ...$data);
	}

	public function whereCreatedAt(...$data): AnnotationModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): AnnotationModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereUpdatedAt(...$data): AnnotationModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class AnnotationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Annotation {

		$e = new Annotation();

		if(empty($id)) {
			Annotation::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Annotation::getSelection();
		}

		if(Annotation::model()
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
			$properties = Annotation::getSelection();
		}

		if($sort !== NULL) {
			Annotation::model()->sort($sort);
		}

		return Annotation::model()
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

	public static function getNewElement(array $properties = []): Annotation {

		return new Annotation($properties);

	}

	public static function create(Annotation $e): void {

		Annotation::model()->insert($e);

	}

	public static function update(Annotation $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Annotation::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Annotation $e, array $properties): void {

		self::$affected = Annotation::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Annotation $e): void {

		$e->expects(['id']);

		self::$affected = Annotation::model()->delete($e);

	}

}


class AnnotationPage extends \ModulePage {

	protected string $module = 'bank\Annotation';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AnnotationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AnnotationLib::getPropertiesUpdate()
		);
	}

}
?>