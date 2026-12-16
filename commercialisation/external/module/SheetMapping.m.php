<?php
namespace external;

abstract class SheetMappingElement extends \Element {

	use \FilterElement;

	private static ?SheetMappingModel $model = NULL;

	const AMAPJ = 'amapj';

	const MEMBER = 'member';
	const AMAP = 'amap';

	public static function getSelection(): array {
		return SheetMapping::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): SheetMappingModel {
		if(self::$model === NULL) {
			self::$model = new SheetMappingModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('SheetMapping::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class SheetMappingModel extends \ModuleModel {

	protected string $module = 'external\SheetMapping';
	protected string $package = 'external';
	protected string $table = 'externalSheetMapping';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'software' => ['enum', [\external\SheetMapping::AMAPJ], 'cast' => 'enum'],
			'label' => ['text8', 'min' => 1, 'max' => 255, 'collate' => 'general', 'cast' => 'string'],
			'sales' => ['enum', [\external\SheetMapping::MEMBER, \external\SheetMapping::AMAP], 'cast' => 'enum'],
			'customer' => ['element32', 'selling\Customer', 'null' => TRUE, 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'software', 'label', 'sales', 'customer', 'createdAt', 'createdBy', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'customer' => 'selling\Customer',
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['software', 'label']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'software' :
				return SheetMapping::AMAPJ;

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			case 'updatedAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'software' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'sales' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): SheetMappingModel {
		return parent::select(...$fields);
	}

	public function where(...$data): SheetMappingModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): SheetMappingModel {
		return $this->where('id', ...$data);
	}

	public function whereSoftware(...$data): SheetMappingModel {
		return $this->where('software', ...$data);
	}

	public function whereLabel(...$data): SheetMappingModel {
		return $this->where('label', ...$data);
	}

	public function whereSales(...$data): SheetMappingModel {
		return $this->where('sales', ...$data);
	}

	public function whereCustomer(...$data): SheetMappingModel {
		return $this->where('customer', ...$data);
	}

	public function whereCreatedAt(...$data): SheetMappingModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): SheetMappingModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereUpdatedAt(...$data): SheetMappingModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class SheetMappingCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): SheetMapping {

		$e = new SheetMapping();

		if(empty($id)) {
			SheetMapping::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = SheetMapping::getSelection();
		}

		if(SheetMapping::model()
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
			$properties = SheetMapping::getSelection();
		}

		if($sort !== NULL) {
			SheetMapping::model()->sort($sort);
		}

		return SheetMapping::model()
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

	public static function getNewElement(array $properties = []): SheetMapping {

		return new SheetMapping($properties);

	}

	public static function create(SheetMapping $e): void {

		SheetMapping::model()->insert($e);

	}

	public static function update(SheetMapping $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = SheetMapping::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, SheetMapping $e, array $properties): void {

		self::$affected = SheetMapping::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(SheetMapping $e): void {

		$e->expects(['id']);

		self::$affected = SheetMapping::model()->delete($e);

	}

}


class SheetMappingPage extends \ModulePage {

	protected string $module = 'external\SheetMapping';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? SheetMappingLib::getPropertiesCreate(),
		   $propertiesUpdate ?? SheetMappingLib::getPropertiesUpdate()
		);
	}

}
?>