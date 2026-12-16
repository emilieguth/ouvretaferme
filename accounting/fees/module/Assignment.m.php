<?php
namespace fees;

abstract class AssignmentElement extends \Element {

	use \FilterElement;

	private static ?AssignmentModel $model = NULL;

	public static function getSelection(): array {
		return Assignment::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AssignmentModel {
		if(self::$model === NULL) {
			self::$model = new AssignmentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Assignment::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AssignmentModel extends \ModuleModel {

	protected string $module = 'fees\Assignment';
	protected string $package = 'fees';
	protected string $table = 'feesAssignment';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'declaration' => ['element32', 'fees\Declaration', 'cast' => 'element'],
			'operation' => ['element32', 'journal\Operation', 'cast' => 'element'],
			'thirdParty' => ['element32', 'thirdParty\ThirdParty', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'declaration', 'operation', 'thirdParty'
		]);

		$this->propertiesToModule += [
			'declaration' => 'fees\Declaration',
			'operation' => 'journal\Operation',
			'thirdParty' => 'thirdParty\ThirdParty',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['thirdParty']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['declaration', 'operation']
		]);

	}

	public function select(...$fields): AssignmentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AssignmentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AssignmentModel {
		return $this->where('id', ...$data);
	}

	public function whereDeclaration(...$data): AssignmentModel {
		return $this->where('declaration', ...$data);
	}

	public function whereOperation(...$data): AssignmentModel {
		return $this->where('operation', ...$data);
	}

	public function whereThirdParty(...$data): AssignmentModel {
		return $this->where('thirdParty', ...$data);
	}


}


abstract class AssignmentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Assignment {

		$e = new Assignment();

		if(empty($id)) {
			Assignment::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Assignment::getSelection();
		}

		if(Assignment::model()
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
			$properties = Assignment::getSelection();
		}

		if($sort !== NULL) {
			Assignment::model()->sort($sort);
		}

		return Assignment::model()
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

	public static function getNewElement(array $properties = []): Assignment {

		return new Assignment($properties);

	}

	public static function create(Assignment $e): void {

		Assignment::model()->insert($e);

	}

	public static function update(Assignment $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Assignment::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Assignment $e, array $properties): void {

		self::$affected = Assignment::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Assignment $e): void {

		$e->expects(['id']);

		self::$affected = Assignment::model()->delete($e);

	}

}


class AssignmentPage extends \ModulePage {

	protected string $module = 'fees\Assignment';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AssignmentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AssignmentLib::getPropertiesUpdate()
		);
	}

}
?>