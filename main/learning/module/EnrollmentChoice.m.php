<?php
namespace learning;

abstract class EnrollmentChoiceElement extends \Element {

	use \FilterElement;

	private static ?EnrollmentChoiceModel $model = NULL;

	public static function getSelection(): array {
		return EnrollmentChoice::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): EnrollmentChoiceModel {
		if(self::$model === NULL) {
			self::$model = new EnrollmentChoiceModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('EnrollmentChoice::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class EnrollmentChoiceModel extends \ModuleModel {

	protected string $module = 'learning\EnrollmentChoice';
	protected string $package = 'learning';
	protected string $table = 'learningEnrollmentChoice';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'question' => ['element32', 'learning\EnrollmentQuestion', 'cast' => 'element'],
			'label' => ['text8', 'min' => 1, 'max' => 250, 'cast' => 'string'],
			'position' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'question', 'label', 'position'
		]);

		$this->propertiesToModule += [
			'question' => 'learning\EnrollmentQuestion',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['question']
		]);

	}

	public function select(...$fields): EnrollmentChoiceModel {
		return parent::select(...$fields);
	}

	public function where(...$data): EnrollmentChoiceModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): EnrollmentChoiceModel {
		return $this->where('id', ...$data);
	}

	public function whereQuestion(...$data): EnrollmentChoiceModel {
		return $this->where('question', ...$data);
	}

	public function whereLabel(...$data): EnrollmentChoiceModel {
		return $this->where('label', ...$data);
	}

	public function wherePosition(...$data): EnrollmentChoiceModel {
		return $this->where('position', ...$data);
	}


}


abstract class EnrollmentChoiceCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): EnrollmentChoice {

		$e = new EnrollmentChoice();

		if(empty($id)) {
			EnrollmentChoice::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = EnrollmentChoice::getSelection();
		}

		if(EnrollmentChoice::model()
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
			$properties = EnrollmentChoice::getSelection();
		}

		if($sort !== NULL) {
			EnrollmentChoice::model()->sort($sort);
		}

		return EnrollmentChoice::model()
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

	public static function getNewElement(array $properties = []): EnrollmentChoice {

		return new EnrollmentChoice($properties);

	}

	public static function create(EnrollmentChoice $e): void {

		EnrollmentChoice::model()->insert($e);

	}

	public static function update(EnrollmentChoice $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = EnrollmentChoice::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, EnrollmentChoice $e, array $properties): void {

		self::$affected = EnrollmentChoice::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(EnrollmentChoice $e): void {

		$e->expects(['id']);

		self::$affected = EnrollmentChoice::model()->delete($e);

	}

}


class EnrollmentChoicePage extends \ModulePage {

	protected string $module = 'learning\EnrollmentChoice';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? EnrollmentChoiceLib::getPropertiesCreate(),
		   $propertiesUpdate ?? EnrollmentChoiceLib::getPropertiesUpdate()
		);
	}

}
?>