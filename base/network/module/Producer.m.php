<?php
namespace network;

abstract class ProducerElement extends \Element {

	use \FilterElement;

	private static ?ProducerModel $model = NULL;

	const ACTIVE = 'active';
	const INACTIVE = 'inactive';

	public static function getSelection(): array {
		return Producer::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProducerModel {
		if(self::$model === NULL) {
			self::$model = new ProducerModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Producer::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProducerModel extends \ModuleModel {

	protected string $module = 'network\Producer';
	protected string $package = 'network';
	protected string $table = 'networkProducer';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => NULL, 'collate' => 'general', 'cast' => 'string'],
			'postcode' => ['text8', 'min' => 1, 'max' => 20, 'null' => TRUE, 'cast' => 'string'],
			'country' => ['element32', 'user\Country', 'null' => TRUE, 'cast' => 'element'],
			'structureProducer' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'status' => ['enum', [\network\Producer::ACTIVE, \network\Producer::INACTIVE], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'name', 'postcode', 'country', 'structureProducer', 'status', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'country' => 'user\Country',
			'structureProducer' => 'structure\Structure',
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['community', 'structureProducer']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Producer::ACTIVE;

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

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ProducerModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProducerModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProducerModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): ProducerModel {
		return $this->where('community', ...$data);
	}

	public function whereName(...$data): ProducerModel {
		return $this->where('name', ...$data);
	}

	public function wherePostcode(...$data): ProducerModel {
		return $this->where('postcode', ...$data);
	}

	public function whereCountry(...$data): ProducerModel {
		return $this->where('country', ...$data);
	}

	public function whereStructureProducer(...$data): ProducerModel {
		return $this->where('structureProducer', ...$data);
	}

	public function whereStatus(...$data): ProducerModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): ProducerModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ProducerModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ProducerCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Producer {

		$e = new Producer();

		if(empty($id)) {
			Producer::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Producer::getSelection();
		}

		if(Producer::model()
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
			$properties = Producer::getSelection();
		}

		if($sort !== NULL) {
			Producer::model()->sort($sort);
		}

		return Producer::model()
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

	public static function getNewElement(array $properties = []): Producer {

		return new Producer($properties);

	}

	public static function create(Producer $e): void {

		Producer::model()->insert($e);

	}

	public static function update(Producer $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Producer::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Producer $e, array $properties): void {

		self::$affected = Producer::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Producer $e): void {

		$e->expects(['id']);

		self::$affected = Producer::model()->delete($e);

	}

}


class ProducerPage extends \ModulePage {

	protected string $module = 'network\Producer';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProducerLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProducerLib::getPropertiesUpdate()
		);
	}

}
?>