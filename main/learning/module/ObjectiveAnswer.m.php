<?php
namespace learning;

abstract class ObjectiveAnswerElement extends \Element {

	use \FilterElement;

	private static ?ObjectiveAnswerModel $model = NULL;

	const BEFORE = 'before';
	const AFTER = 'after';

	public static function getSelection(): array {
		return ObjectiveAnswer::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ObjectiveAnswerModel {
		if(self::$model === NULL) {
			self::$model = new ObjectiveAnswerModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ObjectiveAnswer::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ObjectiveAnswerModel extends \ModuleModel {

	protected string $module = 'learning\ObjectiveAnswer';
	protected string $package = 'learning';
	protected string $table = 'learningObjectiveAnswer';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'dateEnrollment' => ['element32', 'learning\DateEnrollment', 'cast' => 'element'],
			'objective' => ['element32', 'learning\Objective', 'cast' => 'element'],
			'moment' => ['enum', [\learning\ObjectiveAnswer::BEFORE, \learning\ObjectiveAnswer::AFTER], 'cast' => 'enum'],
			'rating' => ['int8', 'min' => 1, 'max' => 4, 'cast' => 'int'],
			'label' => ['text8', 'min' => 1, 'max' => 250, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'dateEnrollment', 'objective', 'moment', 'rating', 'label', 'createdAt'
		]);

		$this->propertiesToModule += [
			'dateEnrollment' => 'learning\DateEnrollment',
			'objective' => 'learning\Objective',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['objective']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['dateEnrollment', 'objective', 'moment']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'moment' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ObjectiveAnswerModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ObjectiveAnswerModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ObjectiveAnswerModel {
		return $this->where('id', ...$data);
	}

	public function whereDateEnrollment(...$data): ObjectiveAnswerModel {
		return $this->where('dateEnrollment', ...$data);
	}

	public function whereObjective(...$data): ObjectiveAnswerModel {
		return $this->where('objective', ...$data);
	}

	public function whereMoment(...$data): ObjectiveAnswerModel {
		return $this->where('moment', ...$data);
	}

	public function whereRating(...$data): ObjectiveAnswerModel {
		return $this->where('rating', ...$data);
	}

	public function whereLabel(...$data): ObjectiveAnswerModel {
		return $this->where('label', ...$data);
	}

	public function whereCreatedAt(...$data): ObjectiveAnswerModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ObjectiveAnswerCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ObjectiveAnswer {

		$e = new ObjectiveAnswer();

		if(empty($id)) {
			ObjectiveAnswer::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ObjectiveAnswer::getSelection();
		}

		if(ObjectiveAnswer::model()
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
			$properties = ObjectiveAnswer::getSelection();
		}

		if($sort !== NULL) {
			ObjectiveAnswer::model()->sort($sort);
		}

		return ObjectiveAnswer::model()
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

	public static function getNewElement(array $properties = []): ObjectiveAnswer {

		return new ObjectiveAnswer($properties);

	}

	public static function create(ObjectiveAnswer $e): void {

		ObjectiveAnswer::model()->insert($e);

	}

	public static function update(ObjectiveAnswer $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ObjectiveAnswer::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ObjectiveAnswer $e, array $properties): void {

		self::$affected = ObjectiveAnswer::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ObjectiveAnswer $e): void {

		$e->expects(['id']);

		self::$affected = ObjectiveAnswer::model()->delete($e);

	}

}


class ObjectiveAnswerPage extends \ModulePage {

	protected string $module = 'learning\ObjectiveAnswer';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ObjectiveAnswerLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ObjectiveAnswerLib::getPropertiesUpdate()
		);
	}

}
?>