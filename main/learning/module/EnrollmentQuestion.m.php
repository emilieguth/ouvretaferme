<?php
namespace learning;

abstract class EnrollmentQuestionElement extends \Element {

	use \FilterElement;

	private static ?EnrollmentQuestionModel $model = NULL;

	const ENROLLMENT = 'enrollment';
	const SURVEY = 'survey';

	const TEXT = 'text';
	const DATE = 'date';
	const SINGLE = 'single';
	const MULTIPLE = 'multiple';
	const YES_NO = 'yes-no';
	const CHECK = 'check';
	const LONG = 'long';
	const SCALE = 'scale';

	const SATISFACTION = 'satisfaction';
	const RECOMMENDATION = 'recommendation';

	const ACTIVE = 'active';
	const DELETED = 'deleted';

	public static function getSelection(): array {
		return EnrollmentQuestion::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): EnrollmentQuestionModel {
		if(self::$model === NULL) {
			self::$model = new EnrollmentQuestionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('EnrollmentQuestion::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class EnrollmentQuestionModel extends \ModuleModel {

	protected string $module = 'learning\EnrollmentQuestion';
	protected string $package = 'learning';
	protected string $table = 'learningEnrollmentQuestion';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'course' => ['element32', 'learning\Course', 'null' => TRUE, 'cast' => 'element'],
			'kind' => ['enum', [\learning\EnrollmentQuestion::ENROLLMENT, \learning\EnrollmentQuestion::SURVEY], 'cast' => 'enum'],
			'replaces' => ['element32', 'learning\EnrollmentQuestion', 'null' => TRUE, 'cast' => 'element'],
			'label' => ['text8', 'min' => 1, 'max' => 250, 'cast' => 'string'],
			'type' => ['enum', [\learning\EnrollmentQuestion::TEXT, \learning\EnrollmentQuestion::DATE, \learning\EnrollmentQuestion::SINGLE, \learning\EnrollmentQuestion::MULTIPLE, \learning\EnrollmentQuestion::YES_NO, \learning\EnrollmentQuestion::CHECK, \learning\EnrollmentQuestion::LONG, \learning\EnrollmentQuestion::SCALE], 'cast' => 'enum'],
			'scaleLow' => ['text8', 'min' => 1, 'max' => 50, 'null' => TRUE, 'cast' => 'string'],
			'scaleHigh' => ['text8', 'min' => 1, 'max' => 50, 'null' => TRUE, 'cast' => 'string'],
			'other' => ['bool', 'cast' => 'bool'],
			'summary' => ['enum', [\learning\EnrollmentQuestion::SATISFACTION, \learning\EnrollmentQuestion::RECOMMENDATION], 'null' => TRUE, 'cast' => 'enum'],
			'required' => ['bool', 'cast' => 'bool'],
			'position' => ['int8', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'status' => ['enum', [\learning\EnrollmentQuestion::ACTIVE, \learning\EnrollmentQuestion::DELETED], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'course', 'kind', 'replaces', 'label', 'type', 'scaleLow', 'scaleHigh', 'other', 'summary', 'required', 'position', 'status', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'course' => 'learning\Course',
			'replaces' => 'learning\EnrollmentQuestion',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['community', 'status'],
			['course'],
			['replaces']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'kind' :
				return EnrollmentQuestion::ENROLLMENT;

			case 'other' :
				return FALSE;

			case 'required' :
				return TRUE;

			case 'status' :
				return EnrollmentQuestion::ACTIVE;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'kind' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'summary' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): EnrollmentQuestionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): EnrollmentQuestionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): EnrollmentQuestionModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): EnrollmentQuestionModel {
		return $this->where('community', ...$data);
	}

	public function whereCourse(...$data): EnrollmentQuestionModel {
		return $this->where('course', ...$data);
	}

	public function whereKind(...$data): EnrollmentQuestionModel {
		return $this->where('kind', ...$data);
	}

	public function whereReplaces(...$data): EnrollmentQuestionModel {
		return $this->where('replaces', ...$data);
	}

	public function whereLabel(...$data): EnrollmentQuestionModel {
		return $this->where('label', ...$data);
	}

	public function whereType(...$data): EnrollmentQuestionModel {
		return $this->where('type', ...$data);
	}

	public function whereScaleLow(...$data): EnrollmentQuestionModel {
		return $this->where('scaleLow', ...$data);
	}

	public function whereScaleHigh(...$data): EnrollmentQuestionModel {
		return $this->where('scaleHigh', ...$data);
	}

	public function whereOther(...$data): EnrollmentQuestionModel {
		return $this->where('other', ...$data);
	}

	public function whereSummary(...$data): EnrollmentQuestionModel {
		return $this->where('summary', ...$data);
	}

	public function whereRequired(...$data): EnrollmentQuestionModel {
		return $this->where('required', ...$data);
	}

	public function wherePosition(...$data): EnrollmentQuestionModel {
		return $this->where('position', ...$data);
	}

	public function whereStatus(...$data): EnrollmentQuestionModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): EnrollmentQuestionModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): EnrollmentQuestionModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class EnrollmentQuestionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): EnrollmentQuestion {

		$e = new EnrollmentQuestion();

		if(empty($id)) {
			EnrollmentQuestion::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = EnrollmentQuestion::getSelection();
		}

		if(EnrollmentQuestion::model()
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
			$properties = EnrollmentQuestion::getSelection();
		}

		if($sort !== NULL) {
			EnrollmentQuestion::model()->sort($sort);
		}

		return EnrollmentQuestion::model()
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

	public static function getNewElement(array $properties = []): EnrollmentQuestion {

		return new EnrollmentQuestion($properties);

	}

	public static function create(EnrollmentQuestion $e): void {

		EnrollmentQuestion::model()->insert($e);

	}

	public static function update(EnrollmentQuestion $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = EnrollmentQuestion::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, EnrollmentQuestion $e, array $properties): void {

		self::$affected = EnrollmentQuestion::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(EnrollmentQuestion $e): void {

		$e->expects(['id']);

		self::$affected = EnrollmentQuestion::model()->delete($e);

	}

}


class EnrollmentQuestionPage extends \ModulePage {

	protected string $module = 'learning\EnrollmentQuestion';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? EnrollmentQuestionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? EnrollmentQuestionLib::getPropertiesUpdate()
		);
	}

}
?>