<?php
namespace learning;

abstract class SurveyAnswerElement extends \Element {

	use \FilterElement;

	private static ?SurveyAnswerModel $model = NULL;

	public static function getSelection(): array {
		return SurveyAnswer::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SurveyAnswerModel {
		if(self::$model === NULL) {
			self::$model = new SurveyAnswerModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('SurveyAnswer::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SurveyAnswerModel extends \ModuleModel {

	protected string $module = 'learning\SurveyAnswer';
	protected string $package = 'learning';
	protected string $table = 'learningSurveyAnswer';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'response' => ['element32', 'learning\SurveyResponse', 'cast' => 'element'],
			'question' => ['element32', 'learning\SurveyQuestion', 'cast' => 'element'],
			'value' => ['text16', 'min' => 1, 'max' => 2000, 'cast' => 'string'],
			'other' => ['text8', 'min' => 1, 'max' => 250, 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'response', 'question', 'value', 'other'
		]);

		$this->propertiesToModule += [
			'response' => 'learning\SurveyResponse',
			'question' => 'learning\SurveyQuestion',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['response'],
			['question']
		]);

	}

	public function select(...$fields): SurveyAnswerModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SurveyAnswerModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SurveyAnswerModel {
		return $this->where('id', ...$data);
	}

	public function whereResponse(...$data): SurveyAnswerModel {
		return $this->where('response', ...$data);
	}

	public function whereQuestion(...$data): SurveyAnswerModel {
		return $this->where('question', ...$data);
	}

	public function whereValue(...$data): SurveyAnswerModel {
		return $this->where('value', ...$data);
	}

	public function whereOther(...$data): SurveyAnswerModel {
		return $this->where('other', ...$data);
	}


}


abstract class SurveyAnswerCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): SurveyAnswer {

		$e = new SurveyAnswer();

		if(empty($id)) {
			SurveyAnswer::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = SurveyAnswer::getSelection();
		}

		if(SurveyAnswer::model()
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
			$properties = SurveyAnswer::getSelection();
		}

		if($sort !== NULL) {
			SurveyAnswer::model()->sort($sort);
		}

		return SurveyAnswer::model()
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

	public static function getNewElement(array $properties = []): SurveyAnswer {

		return new SurveyAnswer($properties);

	}

	public static function create(SurveyAnswer $e): void {

		SurveyAnswer::model()->insert($e);

	}

	public static function update(SurveyAnswer $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = SurveyAnswer::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, SurveyAnswer $e, array $properties): void {

		self::$affected = SurveyAnswer::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(SurveyAnswer $e): void {

		$e->expects(['id']);

		self::$affected = SurveyAnswer::model()->delete($e);

	}

}


class SurveyAnswerPage extends \ModulePage {

	protected string $module = 'learning\SurveyAnswer';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SurveyAnswerLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SurveyAnswerLib::getPropertiesUpdate()
		);
	}

}
?>