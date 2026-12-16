<?php
namespace learning;

abstract class SurveyQuestionElement extends \Element {

	use \FilterElement;

	private static ?SurveyQuestionModel $model = NULL;

	const SINGLE = 'single';
	const MULTIPLE = 'multiple';
	const TEXT = 'text';
	const LONG = 'long';
	const SCALE = 'scale';

	public static function getSelection(): array {
		return SurveyQuestion::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SurveyQuestionModel {
		if(self::$model === NULL) {
			self::$model = new SurveyQuestionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('SurveyQuestion::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SurveyQuestionModel extends \ModuleModel {

	protected string $module = 'learning\SurveyQuestion';
	protected string $package = 'learning';
	protected string $table = 'learningSurveyQuestion';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'date' => ['element32', 'learning\Date', 'cast' => 'element'],
			'question' => ['element32', 'learning\EnrollmentQuestion', 'cast' => 'element'],
			'label' => ['text8', 'min' => 1, 'max' => 250, 'cast' => 'string'],
			'type' => ['enum', [\learning\SurveyQuestion::SINGLE, \learning\SurveyQuestion::MULTIPLE, \learning\SurveyQuestion::TEXT, \learning\SurveyQuestion::LONG, \learning\SurveyQuestion::SCALE], 'cast' => 'enum'],
			'choices' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'scaleLow' => ['text8', 'min' => 1, 'max' => 50, 'null' => TRUE, 'cast' => 'string'],
			'scaleHigh' => ['text8', 'min' => 1, 'max' => 50, 'null' => TRUE, 'cast' => 'string'],
			'other' => ['bool', 'cast' => 'bool'],
			'required' => ['bool', 'cast' => 'bool'],
			'position' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'date', 'question', 'label', 'type', 'choices', 'scaleLow', 'scaleHigh', 'other', 'required', 'position'
		]);

		$this->propertiesToModule += [
			'date' => 'learning\Date',
			'question' => 'learning\EnrollmentQuestion',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['date'],
			['question']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'other' :
				return FALSE;

			case 'required' :
				return TRUE;

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'choices' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'choices' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): SurveyQuestionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SurveyQuestionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SurveyQuestionModel {
		return $this->where('id', ...$data);
	}

	public function whereDate(...$data): SurveyQuestionModel {
		return $this->where('date', ...$data);
	}

	public function whereQuestion(...$data): SurveyQuestionModel {
		return $this->where('question', ...$data);
	}

	public function whereLabel(...$data): SurveyQuestionModel {
		return $this->where('label', ...$data);
	}

	public function whereType(...$data): SurveyQuestionModel {
		return $this->where('type', ...$data);
	}

	public function whereChoices(...$data): SurveyQuestionModel {
		return $this->where('choices', ...$data);
	}

	public function whereScaleLow(...$data): SurveyQuestionModel {
		return $this->where('scaleLow', ...$data);
	}

	public function whereScaleHigh(...$data): SurveyQuestionModel {
		return $this->where('scaleHigh', ...$data);
	}

	public function whereOther(...$data): SurveyQuestionModel {
		return $this->where('other', ...$data);
	}

	public function whereRequired(...$data): SurveyQuestionModel {
		return $this->where('required', ...$data);
	}

	public function wherePosition(...$data): SurveyQuestionModel {
		return $this->where('position', ...$data);
	}


}


abstract class SurveyQuestionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): SurveyQuestion {

		$e = new SurveyQuestion();

		if(empty($id)) {
			SurveyQuestion::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = SurveyQuestion::getSelection();
		}

		if(SurveyQuestion::model()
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
			$properties = SurveyQuestion::getSelection();
		}

		if($sort !== NULL) {
			SurveyQuestion::model()->sort($sort);
		}

		return SurveyQuestion::model()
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

	public static function getNewElement(array $properties = []): SurveyQuestion {

		return new SurveyQuestion($properties);

	}

	public static function create(SurveyQuestion $e): void {

		SurveyQuestion::model()->insert($e);

	}

	public static function update(SurveyQuestion $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = SurveyQuestion::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, SurveyQuestion $e, array $properties): void {

		self::$affected = SurveyQuestion::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(SurveyQuestion $e): void {

		$e->expects(['id']);

		self::$affected = SurveyQuestion::model()->delete($e);

	}

}


class SurveyQuestionPage extends \ModulePage {

	protected string $module = 'learning\SurveyQuestion';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SurveyQuestionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SurveyQuestionLib::getPropertiesUpdate()
		);
	}

}
?>