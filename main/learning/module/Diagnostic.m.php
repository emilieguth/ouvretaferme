<?php
namespace learning;

abstract class DiagnosticElement extends \Element {

	use \FilterElement;

	private static ?DiagnosticModel $model = NULL;

	const LEVEL_1 = 'level-1';
	const LEVEL_2 = 'level-2';
	const CONCERTATION = 'concertation';
	const CALL = 'call';

	const ANY = 'any';
	const MORNING = 'morning';
	const AFTERNOON = 'afternoon';
	const EVENING = 'evening';

	public static function getSelection(): array {
		return Diagnostic::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DiagnosticModel {
		if(self::$model === NULL) {
			self::$model = new DiagnosticModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Diagnostic::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DiagnosticModel extends \ModuleModel {

	protected string $module = 'learning\Diagnostic';
	protected string $package = 'learning';
	protected string $table = 'learningDiagnostic';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'user' => ['element32', 'user\User', 'cast' => 'element'],
			'answers' => ['json', 'cast' => 'array'],
			'result' => ['enum', [\learning\Diagnostic::LEVEL_1, \learning\Diagnostic::LEVEL_2, \learning\Diagnostic::CONCERTATION, \learning\Diagnostic::CALL], 'cast' => 'enum'],
			'prerequisite' => ['int8', 'min' => 0, 'max' => 100, 'cast' => 'int'],
			'callPhone' => ['text8', 'min' => 1, 'max' => 30, 'null' => TRUE, 'cast' => 'string'],
			'callSlot' => ['enum', [\learning\Diagnostic::ANY, \learning\Diagnostic::MORNING, \learning\Diagnostic::AFTERNOON, \learning\Diagnostic::EVENING], 'null' => TRUE, 'cast' => 'enum'],
			'callNote' => ['text16', 'min' => 1, 'max' => 2000, 'null' => TRUE, 'cast' => 'string'],
			'callAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'user', 'answers', 'result', 'prerequisite', 'callPhone', 'callSlot', 'callNote', 'callAt', 'createdAt'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'user' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['user', 'community'],
			['community']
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

			case 'answers' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'result' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'callSlot' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'answers' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): DiagnosticModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DiagnosticModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DiagnosticModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): DiagnosticModel {
		return $this->where('community', ...$data);
	}

	public function whereUser(...$data): DiagnosticModel {
		return $this->where('user', ...$data);
	}

	public function whereAnswers(...$data): DiagnosticModel {
		return $this->where('answers', ...$data);
	}

	public function whereResult(...$data): DiagnosticModel {
		return $this->where('result', ...$data);
	}

	public function wherePrerequisite(...$data): DiagnosticModel {
		return $this->where('prerequisite', ...$data);
	}

	public function whereCallPhone(...$data): DiagnosticModel {
		return $this->where('callPhone', ...$data);
	}

	public function whereCallSlot(...$data): DiagnosticModel {
		return $this->where('callSlot', ...$data);
	}

	public function whereCallNote(...$data): DiagnosticModel {
		return $this->where('callNote', ...$data);
	}

	public function whereCallAt(...$data): DiagnosticModel {
		return $this->where('callAt', ...$data);
	}

	public function whereCreatedAt(...$data): DiagnosticModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class DiagnosticCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Diagnostic {

		$e = new Diagnostic();

		if(empty($id)) {
			Diagnostic::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Diagnostic::getSelection();
		}

		if(Diagnostic::model()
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
			$properties = Diagnostic::getSelection();
		}

		if($sort !== NULL) {
			Diagnostic::model()->sort($sort);
		}

		return Diagnostic::model()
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

	public static function getNewElement(array $properties = []): Diagnostic {

		return new Diagnostic($properties);

	}

	public static function create(Diagnostic $e): void {

		Diagnostic::model()->insert($e);

	}

	public static function update(Diagnostic $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Diagnostic::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Diagnostic $e, array $properties): void {

		self::$affected = Diagnostic::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Diagnostic $e): void {

		$e->expects(['id']);

		self::$affected = Diagnostic::model()->delete($e);

	}

}


class DiagnosticPage extends \ModulePage {

	protected string $module = 'learning\Diagnostic';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DiagnosticLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DiagnosticLib::getPropertiesUpdate()
		);
	}

}
?>