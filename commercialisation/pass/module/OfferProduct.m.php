<?php
namespace pass;

abstract class OfferProductElement extends \Element {

	use \FilterElement;

	private static ?OfferProductModel $model = NULL;

	public static function getSelection(): array {
		return OfferProduct::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): OfferProductModel {
		if(self::$model === NULL) {
			self::$model = new OfferProductModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('OfferProduct::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class OfferProductModel extends \ModuleModel {

	protected string $module = 'pass\OfferProduct';
	protected string $package = 'pass';
	protected string $table = 'passOfferProduct';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'offer' => ['element32', 'pass\Offer', 'cast' => 'element'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'product' => ['element32', 'product\Product', 'cast' => 'element'],
			'number' => ['decimal', 'digits' => 8, 'decimal' => 2, 'min' => 0.01, 'max' => 999999.99, 'cast' => 'float'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'offer', 'structure', 'product', 'number'
		]);

		$this->propertiesToModule += [
			'offer' => 'pass\Offer',
			'structure' => 'structure\Structure',
			'product' => 'product\Product',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['product']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['offer', 'product']
		]);

	}

	public function select(...$fields): OfferProductModel {
		return parent::select(...$fields);
	}

	public function where(...$data): OfferProductModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): OfferProductModel {
		return $this->where('id', ...$data);
	}

	public function whereOffer(...$data): OfferProductModel {
		return $this->where('offer', ...$data);
	}

	public function whereStructure(...$data): OfferProductModel {
		return $this->where('structure', ...$data);
	}

	public function whereProduct(...$data): OfferProductModel {
		return $this->where('product', ...$data);
	}

	public function whereNumber(...$data): OfferProductModel {
		return $this->where('number', ...$data);
	}


}


abstract class OfferProductCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): OfferProduct {

		$e = new OfferProduct();

		if(empty($id)) {
			OfferProduct::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = OfferProduct::getSelection();
		}

		if(OfferProduct::model()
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
			$properties = OfferProduct::getSelection();
		}

		if($sort !== NULL) {
			OfferProduct::model()->sort($sort);
		}

		return OfferProduct::model()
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

	public static function getNewElement(array $properties = []): OfferProduct {

		return new OfferProduct($properties);

	}

	public static function create(OfferProduct $e): void {

		OfferProduct::model()->insert($e);

	}

	public static function update(OfferProduct $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = OfferProduct::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, OfferProduct $e, array $properties): void {

		self::$affected = OfferProduct::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(OfferProduct $e): void {

		$e->expects(['id']);

		self::$affected = OfferProduct::model()->delete($e);

	}

}


class OfferProductPage extends \ModulePage {

	protected string $module = 'pass\OfferProduct';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? OfferProductLib::getPropertiesCreate(),
		   $propertiesUpdate ?? OfferProductLib::getPropertiesUpdate()
		);
	}

}
?>