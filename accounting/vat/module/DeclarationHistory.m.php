<?php
namespace vat;

abstract class DeclarationHistoryElement extends \Element {

	use \FilterElement;

	private static ?DeclarationHistoryModel $model = NULL;

	const DECLARE = 'declare';
	const PAY = 'pay';
	const REOPEN = 'reopen';

	public static function getSelection(): array {
		return DeclarationHistory::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DeclarationHistoryModel {
		if(self::$model === NULL) {
			self::$model = new DeclarationHistoryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DeclarationHistory::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DeclarationHistoryModel extends \ModuleModel {

	protected string $module = 'vat\DeclarationHistory';
	protected string $package = 'vat';
	protected string $table = 'vatDeclarationHistory';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'declaration' => ['element32', 'vat\Declaration', 'cast' => 'element'],
			'action' => ['enum', [\vat\DeclarationHistory::DECLARE, \vat\DeclarationHistory::PAY, \vat\DeclarationHistory::REOPEN], 'cast' => 'enum'],
			'doneAt' => ['datetime', 'cast' => 'string'],
			'doneBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'declaration', 'action', 'doneAt', 'doneBy'
		]);

		$this->propertiesToModule += [
			'declaration' => 'vat\Declaration',
			'doneBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['declaration']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'doneAt' :
				return new \Sql('NOW()');

			case 'doneBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'action' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): DeclarationHistoryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DeclarationHistoryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DeclarationHistoryModel {
		return $this->where('id', ...$data);
	}

	public function whereDeclaration(...$data): DeclarationHistoryModel {
		return $this->where('declaration', ...$data);
	}

	public function whereAction(...$data): DeclarationHistoryModel {
		return $this->where('action', ...$data);
	}

	public function whereDoneAt(...$data): DeclarationHistoryModel {
		return $this->where('doneAt', ...$data);
	}

	public function whereDoneBy(...$data): DeclarationHistoryModel {
		return $this->where('doneBy', ...$data);
	}


}


abstract class DeclarationHistoryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DeclarationHistory {

		$e = new DeclarationHistory();

		if(empty($id)) {
			DeclarationHistory::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DeclarationHistory::getSelection();
		}

		if(DeclarationHistory::model()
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
			$properties = DeclarationHistory::getSelection();
		}

		if($sort !== NULL) {
			DeclarationHistory::model()->sort($sort);
		}

		return DeclarationHistory::model()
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

	public static function getNewElement(array $properties = []): DeclarationHistory {

		return new DeclarationHistory($properties);

	}

	public static function create(DeclarationHistory $e): void {

		DeclarationHistory::model()->insert($e);

	}

	public static function update(DeclarationHistory $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DeclarationHistory::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DeclarationHistory $e, array $properties): void {

		self::$affected = DeclarationHistory::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DeclarationHistory $e): void {

		$e->expects(['id']);

		self::$affected = DeclarationHistory::model()->delete($e);

	}

}


class DeclarationHistoryPage extends \ModulePage {

	protected string $module = 'vat\DeclarationHistory';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DeclarationHistoryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DeclarationHistoryLib::getPropertiesUpdate()
		);
	}

}
?>