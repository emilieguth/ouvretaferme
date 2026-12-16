<?php
namespace structure;

abstract class ProducerSurveyElement extends \Element {

	use \FilterElement;

	private static ?ProducerSurveyModel $model = NULL;

	const AFOCG = 'afocg';
	const ACCOUNTANT = 'accountant';
	const MANAGEMENT_CENTER = 'management-center';
	const SELF = 'self';
	const OTHER = 'other';

	const CROP = 1;
	const ANIMAL = 2;
	const AGRONOMY = 4;
	const PROCESSING = 8;
	const SALES = 16;
	const ACCOUNTING = 32;
	const STRATEGY = 64;
	const INSTALLATION = 128;
	const SOFTWARE = 256;

	const VIVEA = 1;
	const PERSONAL = 2;

	public static function getSelection(): array {
		return ProducerSurvey::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProducerSurveyModel {
		if(self::$model === NULL) {
			self::$model = new ProducerSurveyModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ProducerSurvey::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProducerSurveyModel extends \ModuleModel {

	protected string $module = 'structure\ProducerSurvey';
	protected string $package = 'structure';
	protected string $table = 'structureProducerSurvey';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'user' => ['element32', 'user\User', 'unique' => TRUE, 'cast' => 'element'],
			'network' => ['bool', 'null' => TRUE, 'cast' => 'bool'],
			'accounting' => ['enum', [\structure\ProducerSurvey::AFOCG, \structure\ProducerSurvey::ACCOUNTANT, \structure\ProducerSurvey::MANAGEMENT_CENTER, \structure\ProducerSurvey::SELF, \structure\ProducerSurvey::OTHER], 'null' => TRUE, 'cast' => 'enum'],
			'training' => ['set', [\structure\ProducerSurvey::CROP, \structure\ProducerSurvey::ANIMAL, \structure\ProducerSurvey::AGRONOMY, \structure\ProducerSurvey::PROCESSING, \structure\ProducerSurvey::SALES, \structure\ProducerSurvey::ACCOUNTING, \structure\ProducerSurvey::STRATEGY, \structure\ProducerSurvey::INSTALLATION, \structure\ProducerSurvey::SOFTWARE], 'null' => TRUE, 'cast' => 'set'],
			'funding' => ['set', [\structure\ProducerSurvey::VIVEA, \structure\ProducerSurvey::PERSONAL], 'null' => TRUE, 'cast' => 'set'],
			'answeredAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'user', 'network', 'accounting', 'training', 'funding', 'answeredAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'user' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['user']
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

			case 'accounting' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ProducerSurveyModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProducerSurveyModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProducerSurveyModel {
		return $this->where('id', ...$data);
	}

	public function whereUser(...$data): ProducerSurveyModel {
		return $this->where('user', ...$data);
	}

	public function whereNetwork(...$data): ProducerSurveyModel {
		return $this->where('network', ...$data);
	}

	public function whereAccounting(...$data): ProducerSurveyModel {
		return $this->where('accounting', ...$data);
	}

	public function whereTraining(...$data): ProducerSurveyModel {
		return $this->where('training', ...$data);
	}

	public function whereFunding(...$data): ProducerSurveyModel {
		return $this->where('funding', ...$data);
	}

	public function whereAnsweredAt(...$data): ProducerSurveyModel {
		return $this->where('answeredAt', ...$data);
	}

	public function whereCreatedAt(...$data): ProducerSurveyModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ProducerSurveyCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ProducerSurvey {

		$e = new ProducerSurvey();

		if(empty($id)) {
			ProducerSurvey::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ProducerSurvey::getSelection();
		}

		if(ProducerSurvey::model()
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
			$properties = ProducerSurvey::getSelection();
		}

		if($sort !== NULL) {
			ProducerSurvey::model()->sort($sort);
		}

		return ProducerSurvey::model()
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

	public static function getNewElement(array $properties = []): ProducerSurvey {

		return new ProducerSurvey($properties);

	}

	public static function create(ProducerSurvey $e): void {

		ProducerSurvey::model()->insert($e);

	}

	public static function update(ProducerSurvey $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ProducerSurvey::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ProducerSurvey $e, array $properties): void {

		self::$affected = ProducerSurvey::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ProducerSurvey $e): void {

		$e->expects(['id']);

		self::$affected = ProducerSurvey::model()->delete($e);

	}

}


class ProducerSurveyPage extends \ModulePage {

	protected string $module = 'structure\ProducerSurvey';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProducerSurveyLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProducerSurveyLib::getPropertiesUpdate()
		);
	}

}
?>