<?php
namespace learning;

abstract class EnrollmentAnswerElement extends \Element {

	use \FilterElement;

	private static ?EnrollmentAnswerModel $model = NULL;

	public static function getSelection(): array {
		return EnrollmentAnswer::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): EnrollmentAnswerModel {
		if(self::$model === NULL) {
			self::$model = new EnrollmentAnswerModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('EnrollmentAnswer::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class EnrollmentAnswerModel extends \ModuleModel {

	protected string $module = 'learning\EnrollmentAnswer';
	protected string $package = 'learning';
	protected string $table = 'learningEnrollmentAnswer';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'question' => ['element32', 'learning\EnrollmentQuestion', 'cast' => 'element'],
			'dateEnrollment' => ['element32', 'learning\DateEnrollment', 'null' => TRUE, 'cast' => 'element'],
			'enrollment' => ['element32', 'learning\Enrollment', 'null' => TRUE, 'cast' => 'element'],
			'label' => ['text8', 'min' => 1, 'max' => 250, 'cast' => 'string'],
			'value' => ['text16', 'min' => 1, 'max' => 2000, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'question', 'dateEnrollment', 'enrollment', 'label', 'value', 'createdAt'
		]);

		$this->propertiesToModule += [
			'question' => 'learning\EnrollmentQuestion',
			'dateEnrollment' => 'learning\DateEnrollment',
			'enrollment' => 'learning\Enrollment',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['question']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['dateEnrollment', 'question'],
			['enrollment', 'question']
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

	public function select(...$fields): EnrollmentAnswerModel {
		return parent::select(...$fields);
	}

	public function where(...$data): EnrollmentAnswerModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): EnrollmentAnswerModel {
		return $this->where('id', ...$data);
	}

	public function whereQuestion(...$data): EnrollmentAnswerModel {
		return $this->where('question', ...$data);
	}

	public function whereDateEnrollment(...$data): EnrollmentAnswerModel {
		return $this->where('dateEnrollment', ...$data);
	}

	public function whereEnrollment(...$data): EnrollmentAnswerModel {
		return $this->where('enrollment', ...$data);
	}

	public function whereLabel(...$data): EnrollmentAnswerModel {
		return $this->where('label', ...$data);
	}

	public function whereValue(...$data): EnrollmentAnswerModel {
		return $this->where('value', ...$data);
	}

	public function whereCreatedAt(...$data): EnrollmentAnswerModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class EnrollmentAnswerCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): EnrollmentAnswer {

		$e = new EnrollmentAnswer();

		if(empty($id)) {
			EnrollmentAnswer::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = EnrollmentAnswer::getSelection();
		}

		if(EnrollmentAnswer::model()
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
			$properties = EnrollmentAnswer::getSelection();
		}

		if($sort !== NULL) {
			EnrollmentAnswer::model()->sort($sort);
		}

		return EnrollmentAnswer::model()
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

	public static function getNewElement(array $properties = []): EnrollmentAnswer {

		return new EnrollmentAnswer($properties);

	}

	public static function create(EnrollmentAnswer $e): void {

		EnrollmentAnswer::model()->insert($e);

	}

	public static function update(EnrollmentAnswer $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = EnrollmentAnswer::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, EnrollmentAnswer $e, array $properties): void {

		self::$affected = EnrollmentAnswer::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(EnrollmentAnswer $e): void {

		$e->expects(['id']);

		self::$affected = EnrollmentAnswer::model()->delete($e);

	}

}


class EnrollmentAnswerPage extends \ModulePage {

	protected string $module = 'learning\EnrollmentAnswer';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? EnrollmentAnswerLib::getPropertiesCreate(),
		   $propertiesUpdate ?? EnrollmentAnswerLib::getPropertiesUpdate()
		);
	}

}
?>