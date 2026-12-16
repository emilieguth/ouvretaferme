<?php
namespace quotation;

abstract class SuggestionElement extends \Element {

	use \FilterElement;

	private static ?SuggestionModel $model = NULL;

	const PRIVATE = 'private';
	const PRO = 'pro';

	public static function getSelection(): array {
		return Suggestion::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SuggestionModel {
		if(self::$model === NULL) {
			self::$model = new SuggestionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Suggestion::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SuggestionModel extends \ModuleModel {

	protected string $module = 'quotation\Suggestion';
	protected string $package = 'quotation';
	protected string $table = 'quotationSuggestion';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'response' => ['element32', 'quotation\Response', 'null' => TRUE, 'cast' => 'element'],
			'quotation' => ['element32', 'quotation\Quotation', 'cast' => 'element'],
			'type' => ['enum', [\quotation\Suggestion::PRIVATE, \quotation\Suggestion::PRO], 'cast' => 'enum'],
			'startsAt' => ['date', 'cast' => 'string'],
			'endsAt' => ['date', 'cast' => 'string'],
			'price' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.01, 'max' => 99999999.99, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'response', 'quotation', 'type', 'startsAt', 'endsAt', 'price', 'createdAt', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'response' => 'quotation\Response',
			'quotation' => 'quotation\Quotation',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['quotation', 'type', 'startsAt', 'endsAt'],
			['structure', 'quotation', 'type', 'endsAt'],
			['response', 'quotation', 'type', 'endsAt'],
			['endsAt']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): SuggestionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SuggestionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SuggestionModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): SuggestionModel {
		return $this->where('structure', ...$data);
	}

	public function whereResponse(...$data): SuggestionModel {
		return $this->where('response', ...$data);
	}

	public function whereQuotation(...$data): SuggestionModel {
		return $this->where('quotation', ...$data);
	}

	public function whereType(...$data): SuggestionModel {
		return $this->where('type', ...$data);
	}

	public function whereStartsAt(...$data): SuggestionModel {
		return $this->where('startsAt', ...$data);
	}

	public function whereEndsAt(...$data): SuggestionModel {
		return $this->where('endsAt', ...$data);
	}

	public function wherePrice(...$data): SuggestionModel {
		return $this->where('price', ...$data);
	}

	public function whereCreatedAt(...$data): SuggestionModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): SuggestionModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class SuggestionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Suggestion {

		$e = new Suggestion();

		if(empty($id)) {
			Suggestion::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Suggestion::getSelection();
		}

		if(Suggestion::model()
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
			$properties = Suggestion::getSelection();
		}

		if($sort !== NULL) {
			Suggestion::model()->sort($sort);
		}

		return Suggestion::model()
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

	public static function getNewElement(array $properties = []): Suggestion {

		return new Suggestion($properties);

	}

	public static function create(Suggestion $e): void {

		Suggestion::model()->insert($e);

	}

	public static function update(Suggestion $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Suggestion::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Suggestion $e, array $properties): void {

		self::$affected = Suggestion::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Suggestion $e): void {

		$e->expects(['id']);

		self::$affected = Suggestion::model()->delete($e);

	}

}


class SuggestionPage extends \ModulePage {

	protected string $module = 'quotation\Suggestion';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SuggestionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SuggestionLib::getPropertiesUpdate()
		);
	}

}
?>