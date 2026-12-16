<?php
namespace journal;

abstract class PatternThirdPartyElement extends \Element {

	use \FilterElement;

	private static ?PatternThirdPartyModel $model = NULL;

	public static function getSelection(): array {
		return PatternThirdParty::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): PatternThirdPartyModel {
		if(self::$model === NULL) {
			self::$model = new PatternThirdPartyModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('PatternThirdParty::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class PatternThirdPartyModel extends \ModuleModel {

	protected string $module = 'journal\PatternThirdParty';
	protected string $package = 'journal';
	protected string $table = 'journalPatternThirdParty';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'pattern' => ['element32', 'journal\Pattern', 'cast' => 'element'],
			'thirdParty' => ['element32', 'thirdParty\ThirdParty', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'pattern', 'thirdParty'
		]);

		$this->propertiesToModule += [
			'pattern' => 'journal\Pattern',
			'thirdParty' => 'thirdParty\ThirdParty',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['thirdParty']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['pattern', 'thirdParty']
		]);

	}

	public function select(...$fields): PatternThirdPartyModel {
		return parent::select(...$fields);
	}

	public function where(...$data): PatternThirdPartyModel {
		return parent::where(...$data);
	}

	public function wherePattern(...$data): PatternThirdPartyModel {
		return $this->where('pattern', ...$data);
	}

	public function whereThirdParty(...$data): PatternThirdPartyModel {
		return $this->where('thirdParty', ...$data);
	}


}


abstract class PatternThirdPartyCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): PatternThirdParty {

		$e = new PatternThirdParty();

		if(empty($id)) {
			PatternThirdParty::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = PatternThirdParty::getSelection();
		}

		if(PatternThirdParty::model()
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
			$properties = PatternThirdParty::getSelection();
		}

		if($sort !== NULL) {
			PatternThirdParty::model()->sort($sort);
		}

		return PatternThirdParty::model()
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

	public static function getNewElement(array $properties = []): PatternThirdParty {

		return new PatternThirdParty($properties);

	}

	public static function create(PatternThirdParty $e): void {

		PatternThirdParty::model()->insert($e);

	}

	public static function update(PatternThirdParty $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = PatternThirdParty::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, PatternThirdParty $e, array $properties): void {

		self::$affected = PatternThirdParty::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(PatternThirdParty $e): void {

		$e->expects(['id']);

		self::$affected = PatternThirdParty::model()->delete($e);

	}

}


class PatternThirdPartyPage extends \ModulePage {

	protected string $module = 'journal\PatternThirdParty';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? PatternThirdPartyLib::getPropertiesCreate(),
		   $propertiesUpdate ?? PatternThirdPartyLib::getPropertiesUpdate()
		);
	}

}
?>