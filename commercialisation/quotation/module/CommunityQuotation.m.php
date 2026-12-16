<?php
namespace quotation;

abstract class CommunityQuotationElement extends \Element {

	use \FilterElement;

	private static ?CommunityQuotationModel $model = NULL;

	public static function getSelection(): array {
		return CommunityQuotation::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CommunityQuotationModel {
		if(self::$model === NULL) {
			self::$model = new CommunityQuotationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CommunityQuotation::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CommunityQuotationModel extends \ModuleModel {

	protected string $module = 'quotation\CommunityQuotation';
	protected string $package = 'quotation';
	protected string $table = 'quotationCommunityQuotation';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'quotation' => ['element32', 'quotation\Quotation', 'cast' => 'element'],
			'excluded' => ['bool', 'cast' => 'bool'],
			'seasonMonths' => ['json', 'null' => TRUE, 'cast' => 'array'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'quotation', 'excluded', 'seasonMonths', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'quotation' => 'quotation\Quotation',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['quotation']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['community', 'quotation']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'excluded' :
				return TRUE;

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

			case 'seasonMonths' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'seasonMonths' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): CommunityQuotationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CommunityQuotationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CommunityQuotationModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): CommunityQuotationModel {
		return $this->where('community', ...$data);
	}

	public function whereQuotation(...$data): CommunityQuotationModel {
		return $this->where('quotation', ...$data);
	}

	public function whereExcluded(...$data): CommunityQuotationModel {
		return $this->where('excluded', ...$data);
	}

	public function whereSeasonMonths(...$data): CommunityQuotationModel {
		return $this->where('seasonMonths', ...$data);
	}

	public function whereCreatedAt(...$data): CommunityQuotationModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): CommunityQuotationModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class CommunityQuotationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CommunityQuotation {

		$e = new CommunityQuotation();

		if(empty($id)) {
			CommunityQuotation::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CommunityQuotation::getSelection();
		}

		if(CommunityQuotation::model()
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
			$properties = CommunityQuotation::getSelection();
		}

		if($sort !== NULL) {
			CommunityQuotation::model()->sort($sort);
		}

		return CommunityQuotation::model()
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

	public static function getNewElement(array $properties = []): CommunityQuotation {

		return new CommunityQuotation($properties);

	}

	public static function create(CommunityQuotation $e): void {

		CommunityQuotation::model()->insert($e);

	}

	public static function update(CommunityQuotation $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CommunityQuotation::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CommunityQuotation $e, array $properties): void {

		self::$affected = CommunityQuotation::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CommunityQuotation $e): void {

		$e->expects(['id']);

		self::$affected = CommunityQuotation::model()->delete($e);

	}

}


class CommunityQuotationPage extends \ModulePage {

	protected string $module = 'quotation\CommunityQuotation';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CommunityQuotationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CommunityQuotationLib::getPropertiesUpdate()
		);
	}

}
?>