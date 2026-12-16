<?php
namespace network;

abstract class ProducerPersonElement extends \Element {

	use \FilterElement;

	private static ?ProducerPersonModel $model = NULL;

	public static function getSelection(): array {
		return ProducerPerson::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProducerPersonModel {
		if(self::$model === NULL) {
			self::$model = new ProducerPersonModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ProducerPerson::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProducerPersonModel extends \ModuleModel {

	protected string $module = 'network\ProducerPerson';
	protected string $package = 'network';
	protected string $table = 'networkProducerPerson';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'person' => ['element32', 'network\Person', 'cast' => 'element'],
			'producer' => ['element32', 'network\Producer', 'cast' => 'element'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'person', 'producer', 'createdAt'
		]);

		$this->propertiesToModule += [
			'person' => 'network\Person',
			'producer' => 'network\Producer',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['producer']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['person', 'producer']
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

	public function select(...$fields): ProducerPersonModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProducerPersonModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProducerPersonModel {
		return $this->where('id', ...$data);
	}

	public function wherePerson(...$data): ProducerPersonModel {
		return $this->where('person', ...$data);
	}

	public function whereProducer(...$data): ProducerPersonModel {
		return $this->where('producer', ...$data);
	}

	public function whereCreatedAt(...$data): ProducerPersonModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ProducerPersonCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ProducerPerson {

		$e = new ProducerPerson();

		if(empty($id)) {
			ProducerPerson::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ProducerPerson::getSelection();
		}

		if(ProducerPerson::model()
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
			$properties = ProducerPerson::getSelection();
		}

		if($sort !== NULL) {
			ProducerPerson::model()->sort($sort);
		}

		return ProducerPerson::model()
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

	public static function getNewElement(array $properties = []): ProducerPerson {

		return new ProducerPerson($properties);

	}

	public static function create(ProducerPerson $e): void {

		ProducerPerson::model()->insert($e);

	}

	public static function update(ProducerPerson $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ProducerPerson::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ProducerPerson $e, array $properties): void {

		self::$affected = ProducerPerson::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ProducerPerson $e): void {

		$e->expects(['id']);

		self::$affected = ProducerPerson::model()->delete($e);

	}

}


class ProducerPersonPage extends \ModulePage {

	protected string $module = 'network\ProducerPerson';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProducerPersonLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProducerPersonLib::getPropertiesUpdate()
		);
	}

}
?>