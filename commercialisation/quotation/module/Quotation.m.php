<?php
namespace quotation;

abstract class QuotationElement extends \Element {

	use \FilterElement;

	private static ?QuotationModel $model = NULL;

	const ACTIVE = 'active';
	const INACTIVE = 'inactive';

	public static function getSelection(): array {
		return Quotation::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): QuotationModel {
		if(self::$model === NULL) {
			self::$model = new QuotationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Quotation::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class QuotationModel extends \ModuleModel {

	protected string $module = 'quotation\Quotation';
	protected string $package = 'quotation';
	protected string $table = 'quotation';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'sector' => ['element32', 'quotation\Sector', 'cast' => 'element'],
			'plant' => ['element32', 'reference\Plant', 'null' => TRUE, 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'cast' => 'string'],
			'unit' => ['element32', 'product\Unit', 'cast' => 'element'],
			'aliases' => ['json', 'cast' => 'array'],
			'seasonMonths' => ['json', 'cast' => 'array'],
			'position' => ['int16', 'min' => 0, 'max' => NULL, 'cast' => 'int'],
			'status' => ['enum', [\quotation\Quotation::ACTIVE, \quotation\Quotation::INACTIVE], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'sector', 'plant', 'name', 'unit', 'aliases', 'seasonMonths', 'position', 'status', 'createdAt', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'sector' => 'quotation\Sector',
			'plant' => 'reference\Plant',
			'unit' => 'product\Unit',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['sector'],
			['community']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['community', 'sector', 'plant', 'name', 'unit']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'aliases' :
				return [];

			case 'seasonMonths' :
				return [];

			case 'position' :
				return 0;

			case 'status' :
				return Quotation::ACTIVE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'aliases' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'seasonMonths' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'aliases' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'seasonMonths' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): QuotationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): QuotationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): QuotationModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): QuotationModel {
		return $this->where('community', ...$data);
	}

	public function whereSector(...$data): QuotationModel {
		return $this->where('sector', ...$data);
	}

	public function wherePlant(...$data): QuotationModel {
		return $this->where('plant', ...$data);
	}

	public function whereName(...$data): QuotationModel {
		return $this->where('name', ...$data);
	}

	public function whereUnit(...$data): QuotationModel {
		return $this->where('unit', ...$data);
	}

	public function whereAliases(...$data): QuotationModel {
		return $this->where('aliases', ...$data);
	}

	public function whereSeasonMonths(...$data): QuotationModel {
		return $this->where('seasonMonths', ...$data);
	}

	public function wherePosition(...$data): QuotationModel {
		return $this->where('position', ...$data);
	}

	public function whereStatus(...$data): QuotationModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): QuotationModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): QuotationModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class QuotationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Quotation {

		$e = new Quotation();

		if(empty($id)) {
			Quotation::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Quotation::getSelection();
		}

		if(Quotation::model()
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
			$properties = Quotation::getSelection();
		}

		if($sort !== NULL) {
			Quotation::model()->sort($sort);
		}

		return Quotation::model()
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

	public static function getNewElement(array $properties = []): Quotation {

		return new Quotation($properties);

	}

	public static function create(Quotation $e): void {

		Quotation::model()->insert($e);

	}

	public static function update(Quotation $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Quotation::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Quotation $e, array $properties): void {

		self::$affected = Quotation::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Quotation $e): void {

		$e->expects(['id']);

		self::$affected = Quotation::model()->delete($e);

	}

}


class QuotationPage extends \ModulePage {

	protected string $module = 'quotation\Quotation';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? QuotationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? QuotationLib::getPropertiesUpdate()
		);
	}

}
?>