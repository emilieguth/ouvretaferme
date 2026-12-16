<?php
namespace learning;

abstract class EnrollmentQuestionExclusionElement extends \Element {

	use \FilterElement;

	private static ?EnrollmentQuestionExclusionModel $model = NULL;

	public static function getSelection(): array {
		return EnrollmentQuestionExclusion::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): EnrollmentQuestionExclusionModel {
		if(self::$model === NULL) {
			self::$model = new EnrollmentQuestionExclusionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('EnrollmentQuestionExclusion::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class EnrollmentQuestionExclusionModel extends \ModuleModel {

	protected string $module = 'learning\EnrollmentQuestionExclusion';
	protected string $package = 'learning';
	protected string $table = 'learningEnrollmentQuestionExclusion';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'question' => ['element32', 'learning\EnrollmentQuestion', 'cast' => 'element'],
			'course' => ['element32', 'learning\Course', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'question', 'course', 'createdAt'
		]);

		$this->propertiesToModule += [
			'question' => 'learning\EnrollmentQuestion',
			'course' => 'learning\Course',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['question']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['course', 'question']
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

	public function select(...$fields): EnrollmentQuestionExclusionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): EnrollmentQuestionExclusionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): EnrollmentQuestionExclusionModel {
		return $this->where('id', ...$data);
	}

	public function whereQuestion(...$data): EnrollmentQuestionExclusionModel {
		return $this->where('question', ...$data);
	}

	public function whereCourse(...$data): EnrollmentQuestionExclusionModel {
		return $this->where('course', ...$data);
	}

	public function whereCreatedAt(...$data): EnrollmentQuestionExclusionModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class EnrollmentQuestionExclusionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): EnrollmentQuestionExclusion {

		$e = new EnrollmentQuestionExclusion();

		if(empty($id)) {
			EnrollmentQuestionExclusion::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = EnrollmentQuestionExclusion::getSelection();
		}

		if(EnrollmentQuestionExclusion::model()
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
			$properties = EnrollmentQuestionExclusion::getSelection();
		}

		if($sort !== NULL) {
			EnrollmentQuestionExclusion::model()->sort($sort);
		}

		return EnrollmentQuestionExclusion::model()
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

	public static function getNewElement(array $properties = []): EnrollmentQuestionExclusion {

		return new EnrollmentQuestionExclusion($properties);

	}

	public static function create(EnrollmentQuestionExclusion $e): void {

		EnrollmentQuestionExclusion::model()->insert($e);

	}

	public static function update(EnrollmentQuestionExclusion $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = EnrollmentQuestionExclusion::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, EnrollmentQuestionExclusion $e, array $properties): void {

		self::$affected = EnrollmentQuestionExclusion::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(EnrollmentQuestionExclusion $e): void {

		$e->expects(['id']);

		self::$affected = EnrollmentQuestionExclusion::model()->delete($e);

	}

}


class EnrollmentQuestionExclusionPage extends \ModulePage {

	protected string $module = 'learning\EnrollmentQuestionExclusion';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? EnrollmentQuestionExclusionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? EnrollmentQuestionExclusionLib::getPropertiesUpdate()
		);
	}

}
?>