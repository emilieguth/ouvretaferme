<?php
namespace quotation;

abstract class RespondentElement extends \Element {

	use \FilterElement;

	private static ?RespondentModel $model = NULL;

	const PRIVATE = 'private';
	const PRO = 'pro';

	const COUNTRY = 'country';
	const REGION = 'region';
	const DEPARTMENT = 'department';
	const COMMUNITY = 'community';
	const COMMUNITY_DEPARTMENT = 'community-department';

	const YES = 'yes';
	const NO = 'no';

	public static function getSelection(): array {
		return Respondent::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): RespondentModel {
		if(self::$model === NULL) {
			self::$model = new RespondentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Respondent::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class RespondentModel extends \ModuleModel {

	protected string $module = 'quotation\Respondent';
	protected string $package = 'quotation';
	protected string $table = 'quotationRespondent';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'date' => ['date', 'cast' => 'string'],
			'structure' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'response' => ['element32', 'quotation\Response', 'null' => TRUE, 'cast' => 'element'],
			'type' => ['enum', [\quotation\Respondent::PRIVATE, \quotation\Respondent::PRO], 'cast' => 'enum'],
			'level' => ['enum', [\quotation\Respondent::COUNTRY, \quotation\Respondent::REGION, \quotation\Respondent::DEPARTMENT, \quotation\Respondent::COMMUNITY, \quotation\Respondent::COMMUNITY_DEPARTMENT], 'cast' => 'enum'],
			'area' => ['text8', 'min' => 2, 'max' => 12, 'collate' => 'general', 'cast' => 'string'],
			'organic' => ['enum', [\quotation\Respondent::YES, \quotation\Respondent::NO], 'null' => TRUE, 'cast' => 'enum'],
			'quotations' => ['json', 'cast' => 'array'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'date', 'structure', 'response', 'type', 'level', 'area', 'organic', 'quotations', 'createdAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'response' => 'quotation\Response',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['date', 'level', 'area']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['date', 'structure', 'type', 'level', 'area'],
			['date', 'response', 'type', 'level', 'area']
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

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'level' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'organic' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'quotations' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'quotations' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): RespondentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): RespondentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): RespondentModel {
		return $this->where('id', ...$data);
	}

	public function whereDate(...$data): RespondentModel {
		return $this->where('date', ...$data);
	}

	public function whereStructure(...$data): RespondentModel {
		return $this->where('structure', ...$data);
	}

	public function whereResponse(...$data): RespondentModel {
		return $this->where('response', ...$data);
	}

	public function whereType(...$data): RespondentModel {
		return $this->where('type', ...$data);
	}

	public function whereLevel(...$data): RespondentModel {
		return $this->where('level', ...$data);
	}

	public function whereArea(...$data): RespondentModel {
		return $this->where('area', ...$data);
	}

	public function whereOrganic(...$data): RespondentModel {
		return $this->where('organic', ...$data);
	}

	public function whereQuotations(...$data): RespondentModel {
		return $this->where('quotations', ...$data);
	}

	public function whereCreatedAt(...$data): RespondentModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class RespondentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Respondent {

		$e = new Respondent();

		if(empty($id)) {
			Respondent::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Respondent::getSelection();
		}

		if(Respondent::model()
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
			$properties = Respondent::getSelection();
		}

		if($sort !== NULL) {
			Respondent::model()->sort($sort);
		}

		return Respondent::model()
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

	public static function getNewElement(array $properties = []): Respondent {

		return new Respondent($properties);

	}

	public static function create(Respondent $e): void {

		Respondent::model()->insert($e);

	}

	public static function update(Respondent $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Respondent::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Respondent $e, array $properties): void {

		self::$affected = Respondent::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Respondent $e): void {

		$e->expects(['id']);

		self::$affected = Respondent::model()->delete($e);

	}

}


class RespondentPage extends \ModulePage {

	protected string $module = 'quotation\Respondent';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? RespondentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? RespondentLib::getPropertiesUpdate()
		);
	}

}
?>